<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * CLI entrypoint. Takes argv + stream callbacks, returns an exit code.
 * Everything is injected so tests can drive it without touching STDOUT.
 *
 * Exit codes:
 *   0  success
 *   1  file / CSV error, column not found, output write failed
 *   2  bad args
 */
final class Cli
{
    public const EXIT_OK  = 0;
    public const EXIT_IO  = 1;
    public const EXIT_BAD = 2;

    public const VERSION = '0.1.0';

    /**
     * @param list<string> $argv  argv WITHOUT the program name
     * @param callable(string):void $stdout
     * @param callable(string):void $stderr
     */
    public function run(array $argv, callable $stdout, callable $stderr): int
    {
        $opts = $this->parseArgs($argv);
        if (is_int($opts)) {
            if ($opts === self::EXIT_BAD) {
                $stderr("bad arguments — try --help\n");
            }
            return $opts;
        }

        if ($opts['help']) {
            $stdout($this->helpText());
            return self::EXIT_OK;
        }
        if ($opts['version']) {
            $stdout('csv-sort ' . self::VERSION . "\n");
            return self::EXIT_OK;
        }

        if ($opts['file'] === null) {
            $stderr("usage: csv-sort <file.csv> [--key COL,...] [flags]\n");
            return self::EXIT_BAD;
        }

        $path = $opts['file'];
        if (!is_file($path) || !is_readable($path)) {
            $stderr("file not found or unreadable: {$path}\n");
            return self::EXIT_IO;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $stderr("cannot open: {$path}\n");
            return self::EXIT_IO;
        }
        try {
            $reader = new Reader(
                $handle,
                $opts['delim'],
                '"',
                '"',
                $opts['hasHeader'],
            );
            $parsed = $reader->readAll();
        } finally {
            fclose($handle);
        }

        $headers = $parsed['headers'];
        $rows    = $parsed['rows'];

        // Build the type map from --type name=type,... Declared names must
        // exist as column names; declared types must be known. We validate
        // NAMES against headers up front so a typo fails fast instead of
        // silently becoming a string compare.
        try {
            $typeMap = $this->parseTypeMap($opts['typeMap']);
        } catch (\InvalidArgumentException $e) {
            $stderr($e->getMessage() . "\n");
            return self::EXIT_BAD;
        }
        foreach (array_keys($typeMap) as $colName) {
            if (!$this->columnExists($headers, (string) $colName)) {
                $stderr("unknown column in --type: {$colName}\n");
                return self::EXIT_IO;
            }
        }

        // Resolve --key entries (with optional leading `-` for reverse)
        // into concrete (index, type, reverse) SortKey objects.
        try {
            $keys = $this->resolveKeys($opts['keySpec'], $headers, $typeMap);
        } catch (\RuntimeException $e) {
            $stderr($e->getMessage() . "\n");
            return self::EXIT_IO;
        }

        $sorter = new Sorter();
        $sorted = $sorter->sort($rows, $keys, $opts['order']);
        if ($opts['unique']) {
            $sorted = $sorter->unique($sorted, $keys);
        }

        // Write to --out if given, otherwise stdout.
        if ($opts['out'] !== null) {
            $outHandle = fopen($opts['out'], 'wb');
            if ($outHandle === false) {
                $stderr("cannot open for write: {$opts['out']}\n");
                return self::EXIT_IO;
            }
            try {
                $writer = new Writer($outHandle, $opts['delim']);
                $writer->writeAll($headers, $sorted, $opts['hasHeader']);
            } finally {
                fclose($outHandle);
            }
            return self::EXIT_OK;
        }

        // stdout path: collect to an in-memory stream so we go through
        // the injected $stdout callback (which is what tests hook into).
        $mem = fopen('php://memory', 'w+b');
        if ($mem === false) {
            $stderr("cannot open memory stream\n");
            return self::EXIT_IO;
        }
        $writer = new Writer($mem, $opts['delim']);
        $writer->writeAll($headers, $sorted, $opts['hasHeader']);
        rewind($mem);
        $out = stream_get_contents($mem);
        fclose($mem);
        $stdout($out === false ? '' : $out);
        return self::EXIT_OK;
    }

    /**
     * @param list<string> $argv
     * @return array{file:?string,keySpec:list<array{name:string,reverse:bool}>,typeMap:string,order:'asc'|'desc',unique:bool,delim:string,hasHeader:bool,out:?string,help:bool,version:bool}|int
     */
    public function parseArgs(array $argv): array|int
    {
        $file = null;
        $keySpec = [];
        $typeMap = '';
        $order = 'asc';
        $unique = false;
        $delim = ',';
        $hasHeader = true;
        $out = null;
        $help = false;
        $version = false;
        $positional = [];

        $take = static function (array $argv, int &$i): ?string {
            $i++;
            return $argv[$i] ?? null;
        };

        $n = count($argv);
        for ($i = 0; $i < $n; $i++) {
            $a = $argv[$i];
            switch ($a) {
                case '-h':
                case '--help':
                    $help = true;
                    break;
                case '-V':
                case '--version':
                    $version = true;
                    break;
                case '--key':
                    $v = $take($argv, $i);
                    if ($v === null || $v === '') {
                        return self::EXIT_BAD;
                    }
                    foreach (explode(',', $v) as $k) {
                        $k = trim($k);
                        if ($k === '') {
                            continue;
                        }
                        $reverse = false;
                        if ($k[0] === '-') {
                            $reverse = true;
                            $k = substr($k, 1);
                            if ($k === '') {
                                return self::EXIT_BAD;
                            }
                        }
                        $keySpec[] = ['name' => $k, 'reverse' => $reverse];
                    }
                    break;
                case '--type':
                    $v = $take($argv, $i);
                    if ($v === null) {
                        return self::EXIT_BAD;
                    }
                    $typeMap = $typeMap === '' ? $v : $typeMap . ',' . $v;
                    break;
                case '--order':
                    $v = $take($argv, $i);
                    if ($v !== 'asc' && $v !== 'desc') {
                        return self::EXIT_BAD;
                    }
                    $order = $v;
                    break;
                case '--unique':
                    $unique = true;
                    break;
                case '--tabs':
                    $delim = "\t";
                    break;
                case '--delim':
                    $v = $take($argv, $i);
                    if ($v === null || strlen($v) !== 1) {
                        return self::EXIT_BAD;
                    }
                    $delim = $v;
                    break;
                case '--header':
                    $hasHeader = true;
                    break;
                case '--no-header':
                    $hasHeader = false;
                    break;
                case '--out':
                    $v = $take($argv, $i);
                    if ($v === null || $v === '') {
                        return self::EXIT_BAD;
                    }
                    $out = $v;
                    break;
                default:
                    if (str_starts_with($a, '--') || (strlen($a) > 1 && $a[0] === '-')) {
                        return self::EXIT_BAD;
                    }
                    $positional[] = $a;
            }
        }

        if (count($positional) >= 1) {
            $file = $positional[0];
        }
        if (count($positional) > 1) {
            return self::EXIT_BAD;
        }

        return [
            'file' => $file,
            'keySpec' => $keySpec,
            'typeMap' => $typeMap,
            'order' => $order,
            'unique' => $unique,
            'delim' => $delim,
            'hasHeader' => $hasHeader,
            'out' => $out,
            'help' => $help,
            'version' => $version,
        ];
    }

    /**
     * Parse a --type argument "name=int,age=int,price=float" into a map.
     *
     * @return array<string,string>
     */
    public function parseTypeMap(string $spec): array
    {
        $out = [];
        if ($spec === '') {
            return $out;
        }
        foreach (explode(',', $spec) as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }
            $eq = strpos($pair, '=');
            if ($eq === false) {
                throw new \InvalidArgumentException("bad --type pair (expected name=type): {$pair}");
            }
            $name = trim(substr($pair, 0, $eq));
            $type = trim(substr($pair, $eq + 1));
            if ($name === '' || $type === '') {
                throw new \InvalidArgumentException("bad --type pair (empty name or type): {$pair}");
            }
            if (!Comparator::isKnownType($type)) {
                throw new \InvalidArgumentException("unknown --type '{$type}' (use string|int|float|date)");
            }
            $out[$name] = $type;
        }
        return $out;
    }

    /**
     * @param list<array{name:string,reverse:bool}> $keySpec
     * @param list<string> $headers
     * @param array<string,string> $typeMap
     * @return list<SortKey>
     */
    private function resolveKeys(array $keySpec, array $headers, array $typeMap): array
    {
        // Default: sort by the first column as a string when --key not given.
        if ($keySpec === []) {
            if ($headers === []) {
                return [];
            }
            return [new SortKey(0, Comparator::TYPE_STRING, false, $headers[0])];
        }
        $out = [];
        foreach ($keySpec as $spec) {
            $name = $spec['name'];
            $idx = $this->columnIndex($headers, $name);
            if ($idx === null) {
                throw new \RuntimeException("unknown column: {$name}");
            }
            $type = $typeMap[$name] ?? Comparator::TYPE_STRING;
            $out[] = new SortKey($idx, $type, $spec['reverse'], $name);
        }
        return $out;
    }

    /**
     * Resolve a column reference against the header row. Accepts either
     * a case-sensitive name or a 1-indexed numeric reference (common in
     * UNIX sort-land: `--key 2` means "the second column").
     *
     * @param list<string> $headers
     */
    private function columnIndex(array $headers, string $name): ?int
    {
        foreach ($headers as $i => $h) {
            if ($h === $name) {
                return $i;
            }
        }
        if (ctype_digit($name)) {
            $oneIdx = (int) $name;
            if ($oneIdx >= 1 && $oneIdx <= count($headers)) {
                return $oneIdx - 1;
            }
        }
        return null;
    }

    /**
     * @param list<string> $headers
     */
    private function columnExists(array $headers, string $name): bool
    {
        return $this->columnIndex($headers, $name) !== null;
    }

    private function helpText(): string
    {
        return <<<HELP
csv-sort — sort CSV files with proper quoted-comma handling and type-aware keys

Usage:
  csv-sort <file.csv> [--key COL,...] [options]

Options:
  --key COL[,COL...]    sort keys, in order. Prefix a column with `-` to
                        reverse that column only (e.g. --key name,-age).
                        Columns may be named or 1-indexed numbers.
  --type NAME=T,...     declare column types: string|int|float|date
                        (default string). Example: --type age=int,joined=date
  --order asc|desc      global order (default asc). Per-column reverse
                        from --key overrides, xor'd into the result.
  --unique              deduplicate rows by the sort key (keeps the first)
  --tabs                shorthand for --delim \\t
  --delim CHAR          field delimiter (single character, default ',')
  --header              CSV has a header row (default)
  --no-header           CSV has no header — columns become col0, col1, ...
  --out FILE            write sorted CSV to FILE instead of stdout
  -h, --help            print this help
  -V, --version         print version

Exit codes:
  0  success
  1  file / CSV error, column not found
  2  bad args

Examples:
  csv-sort users.csv --key age --type age=int
  csv-sort users.csv --key joined --type joined=date --order desc
  csv-sort users.csv --key name,-age --type age=int
  csv-sort users.csv --key city --unique --out unique.csv

HELP;
    }
}
