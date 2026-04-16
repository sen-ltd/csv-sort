<?php

declare(strict_types=1);

namespace SenLtd\CsvSort\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvSort\Cli;

final class CliTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/csv-sort-test-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0o755, true);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->tmpDir)) {
            return;
        }
        foreach (scandir($this->tmpDir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            @unlink($this->tmpDir . '/' . $f);
        }
        @rmdir($this->tmpDir);
    }

    private function writeCsv(string $name, string $content): string
    {
        $path = $this->tmpDir . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * @return array{int, string, string}
     */
    private function runCli(array $argv): array
    {
        $cli = new Cli();
        $out = '';
        $err = '';
        $exit = $cli->run(
            $argv,
            static function (string $s) use (&$out): void { $out .= $s; },
            static function (string $s) use (&$err): void { $err .= $s; },
        );
        return [$exit, $out, $err];
    }

    public function testHelp(): void
    {
        [$exit, $out, $err] = $this->runCli(['--help']);
        self::assertSame(0, $exit);
        self::assertStringContainsString('csv-sort', $out);
        self::assertStringContainsString('--key', $out);
        self::assertSame('', $err);
    }

    public function testVersion(): void
    {
        [$exit, $out] = $this->runCli(['--version']);
        self::assertSame(0, $exit);
        self::assertStringContainsString('csv-sort', $out);
    }

    public function testMissingFileArg(): void
    {
        [$exit, , $err] = $this->runCli([]);
        self::assertSame(Cli::EXIT_BAD, $exit);
        self::assertStringContainsString('usage', $err);
    }

    public function testFileNotFound(): void
    {
        [$exit, , $err] = $this->runCli(['/no/such/file.csv']);
        self::assertSame(Cli::EXIT_IO, $exit);
        self::assertStringContainsString('not found', $err);
    }

    public function testSortIntAscending(): void
    {
        $csv = "name,age\nalice,30\nbob,25\ncarol,45\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([$path, '--key', 'age', '--type', 'age=int']);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertSame('name,age', $lines[0]);
        self::assertSame('bob,25', $lines[1]);
        self::assertSame('alice,30', $lines[2]);
        self::assertSame('carol,45', $lines[3]);
    }

    public function testSortStringIsLexicographicAndShowsWhyIntMatters(): void
    {
        $csv = "name,age\nalice,30\nbob,25\ncarol,100\n";
        $path = $this->writeCsv('u.csv', $csv);
        // As a STRING, "100" < "25" < "30" — which is usually the bug.
        [$exit, $out] = $this->runCli([$path, '--key', 'age']);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertSame('carol,100', $lines[1]);
        self::assertSame('bob,25',    $lines[2]);
        self::assertSame('alice,30',  $lines[3]);
    }

    public function testSortDateDescending(): void
    {
        $csv = "name,joined\nalice,2024-01-15\nbob,2024-03-01\ncarol,2023-12-20\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([
            $path, '--key', 'joined', '--type', 'joined=date', '--order', 'desc',
        ]);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertStringStartsWith('bob,',   $lines[1]);
        self::assertStringStartsWith('alice,', $lines[2]);
        self::assertStringStartsWith('carol,', $lines[3]);
    }

    public function testMultiKeyWithPerColumnReverse(): void
    {
        $csv = "name,age\nalice,30\nalice,25\nbob,30\nbob,25\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([
            $path, '--key', 'name,-age', '--type', 'age=int',
        ]);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertSame('alice,30', $lines[1]);
        self::assertSame('alice,25', $lines[2]);
        self::assertSame('bob,30',   $lines[3]);
        self::assertSame('bob,25',   $lines[4]);
    }

    public function testQuotedCommaRoundTrip(): void
    {
        // This is the killer test: a quoted comma MUST survive sort + emit
        // or the tool is worse than useless. It's why we don't shell out
        // to `sort -t,`.
        $csv = "name,city\nalice,\"Tokyo, Japan\"\nbob,Osaka\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([$path, '--key', 'name']);
        self::assertSame(0, $exit);
        self::assertStringContainsString('"Tokyo, Japan"', $out);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertStringStartsWith('alice,', $lines[1]);
        self::assertStringStartsWith('bob,',   $lines[2]);
    }

    public function testUniqueDedupesBySortKey(): void
    {
        $csv = "name,city\nalice,Tokyo\nbob,Tokyo\ncarol,Osaka\ndave,Osaka\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([$path, '--key', 'city', '--unique']);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertCount(3, $lines); // header + 2 unique
        self::assertSame('name,city',    $lines[0]);
        self::assertSame('carol,Osaka',  $lines[1]);
        self::assertSame('alice,Tokyo',  $lines[2]);
    }

    public function testOutFileWritesCsv(): void
    {
        $csv = "name,age\nalice,30\nbob,25\n";
        $path = $this->writeCsv('u.csv', $csv);
        $outPath = $this->tmpDir . '/out.csv';
        [$exit, $stdout] = $this->runCli([
            $path, '--key', 'age', '--type', 'age=int', '--out', $outPath,
        ]);
        self::assertSame(0, $exit);
        self::assertSame('', $stdout);
        self::assertFileExists($outPath);
        $written = file_get_contents($outPath);
        self::assertStringContainsString('bob,25', $written);
    }

    public function testUnknownColumnIsIoError(): void
    {
        $csv = "name,age\nalice,30\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, , $err] = $this->runCli([$path, '--key', 'bogus']);
        self::assertSame(Cli::EXIT_IO, $exit);
        self::assertStringContainsString('unknown column', $err);
    }

    public function testUnknownTypeIsBadArgs(): void
    {
        $csv = "name,age\nalice,30\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, , $err] = $this->runCli([$path, '--type', 'age=bogus']);
        self::assertSame(Cli::EXIT_BAD, $exit);
        self::assertStringContainsString('unknown --type', $err);
    }

    public function testTypeReferencesUnknownColumn(): void
    {
        $csv = "name,age\nalice,30\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, , $err] = $this->runCli([$path, '--type', 'nope=int']);
        self::assertSame(Cli::EXIT_IO, $exit);
        self::assertStringContainsString('unknown column in --type', $err);
    }

    public function testTabsDelimiter(): void
    {
        $csv = "name\tage\nalice\t30\nbob\t25\n";
        $path = $this->writeCsv('u.tsv', $csv);
        [$exit, $out] = $this->runCli([$path, '--tabs', '--key', 'age', '--type', 'age=int']);
        self::assertSame(0, $exit);
        self::assertStringContainsString("bob\t25", $out);
    }

    public function testCustomDelim(): void
    {
        $csv = "name;age\nalice;30\nbob;25\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([$path, '--delim', ';', '--key', 'age', '--type', 'age=int']);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertSame('bob;25', $lines[1]);
    }

    public function testNoHeaderSortsByNumericColumnReference(): void
    {
        $csv = "alice,30\nbob,25\ncarol,45\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([
            $path, '--no-header', '--key', '2', '--type', 'col1=int',
        ]);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertSame('bob,25', $lines[0]);
        self::assertSame('alice,30', $lines[1]);
        self::assertSame('carol,45', $lines[2]);
    }

    public function testBadArgNotAKnownFlag(): void
    {
        [$exit] = $this->runCli(['--zzz-not-real']);
        self::assertSame(Cli::EXIT_BAD, $exit);
    }

    public function testBadOrder(): void
    {
        $csv = "a\n1\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit] = $this->runCli([$path, '--order', 'sideways']);
        self::assertSame(Cli::EXIT_BAD, $exit);
    }

    public function testDefaultKeyIsFirstColumn(): void
    {
        $csv = "name,age\nzeta,1\nalpha,2\nmu,3\n";
        $path = $this->writeCsv('u.csv', $csv);
        [$exit, $out] = $this->runCli([$path]);
        self::assertSame(0, $exit);
        $lines = array_values(array_filter(explode("\n", $out), fn($l) => $l !== ''));
        self::assertSame('alpha,2', $lines[1]);
        self::assertSame('mu,3',    $lines[2]);
        self::assertSame('zeta,1',  $lines[3]);
    }

    public function testFixtureFileEndToEnd(): void
    {
        $fixture = __DIR__ . '/fixtures/users.csv';
        [$exit, $out] = $this->runCli([$fixture, '--key', 'age', '--type', 'age=int']);
        self::assertSame(0, $exit);
        // Quoted commas must survive.
        self::assertStringContainsString('"Tokyo, Japan"', $out);
        self::assertStringContainsString('"Kyoto, Japan"', $out);
    }
}
