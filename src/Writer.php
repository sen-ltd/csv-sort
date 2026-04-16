<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * Thin wrapper around fputcsv. Pairs with Reader so a round-trip
 * preserves quoting behavior (PHP quotes only the cells that need it).
 */
final class Writer
{
    /**
     * @param resource $handle
     */
    public function __construct(
        private readonly mixed $handle,
        private readonly string $delimiter = ',',
        private readonly string $enclosure = '"',
        private readonly string $escape = '"',
    ) {
        if (!is_resource($this->handle)) {
            throw new \InvalidArgumentException('Writer expects an open resource');
        }
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @param bool $emitHeader when false, skip the header row entirely
     */
    public function writeAll(array $headers, array $rows, bool $emitHeader = true): void
    {
        if ($emitHeader && $headers !== []) {
            fputcsv($this->handle, $headers, $this->delimiter, $this->enclosure, $this->escape);
        }
        foreach ($rows as $row) {
            fputcsv($this->handle, $row, $this->delimiter, $this->enclosure, $this->escape);
        }
    }
}
