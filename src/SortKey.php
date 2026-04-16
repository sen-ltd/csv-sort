<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * A single resolved sort key: column index + declared type + optional
 * per-column reverse flag (set when the user prefixed the column name
 * with `-`, as in `--key name,-age`).
 */
final class SortKey
{
    public function __construct(
        public readonly int $index,
        public readonly string $type,
        public readonly bool $reverse,
        public readonly string $name,
    ) {
    }
}
