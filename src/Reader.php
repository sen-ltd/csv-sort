<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * Thin wrapper around fgetcsv. Reads the whole file into memory as a
 * header list and a list of rows. Sort is inherently non-streaming, so
 * there is no generator interface — usort needs the full array anyway.
 */
final class Reader
{
    /**
     * @param resource $handle
     */
    public function __construct(
        private readonly mixed $handle,
        private readonly string $delimiter = ',',
        private readonly string $enclosure = '"',
        private readonly string $escape = '"',
        private readonly bool $hasHeader = true,
    ) {
        if (!is_resource($this->handle)) {
            throw new \InvalidArgumentException('Reader expects an open resource');
        }
    }

    /**
     * @return array{headers:list<string>, rows:list<list<string>>}
     */
    public function readAll(): array
    {
        $headers = [];
        $rows = [];

        $first = true;
        while (($row = fgetcsv($this->handle, 0, $this->delimiter, $this->enclosure, $this->escape)) !== false) {
            if ($row === [null]) {
                // Blank line: PHP returns [null]. Drop it so sort order is clean.
                continue;
            }
            $normalized = [];
            foreach ($row as $cell) {
                $normalized[] = (string) ($cell ?? '');
            }
            if ($first && $this->hasHeader) {
                // Strip UTF-8 BOM from the first cell of the header row only.
                if ($normalized !== [] && str_starts_with($normalized[0], "\xEF\xBB\xBF")) {
                    $normalized[0] = substr($normalized[0], 3);
                }
                $headers = $normalized;
                $first = false;
                continue;
            }
            if ($first && !$this->hasHeader) {
                // No declared header: synthesize col0, col1, ... from first data row width
                // and then fall through to push this row as data.
                $headers = [];
                for ($i = 0, $c = count($normalized); $i < $c; $i++) {
                    $headers[] = 'col' . $i;
                }
                $first = false;
            }
            $rows[] = $normalized;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }
}
