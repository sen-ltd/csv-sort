<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * Sort rows by one or more (columnIndex, type, reverse) keys.
 *
 * Stability note: PHP's usort has been stable since 8.0, so rows with
 * equal keys keep their input order. We rely on that for the --unique
 * dedupe step, which keeps the first occurrence.
 */
final class Sorter
{
    /**
     * @param list<SortKey> $keys
     * @param list<list<string>> $rows
     * @param 'asc'|'desc' $globalOrder
     * @return list<list<string>>
     */
    public function sort(array $rows, array $keys, string $globalOrder = 'asc'): array
    {
        if ($keys === []) {
            return $rows;
        }
        $globalDir = $globalOrder === 'desc' ? -1 : 1;

        usort($rows, static function (array $a, array $b) use ($keys, $globalDir): int {
            foreach ($keys as $k) {
                $av = $a[$k->index] ?? '';
                $bv = $b[$k->index] ?? '';
                $cmp = Comparator::compare($av, $bv, $k->type);
                if ($cmp !== 0) {
                    $dir = $k->reverse ? -1 : 1;
                    return $cmp * $dir * $globalDir;
                }
            }
            return 0;
        });

        /** @var list<list<string>> $rows */
        return $rows;
    }

    /**
     * Deduplicate rows by the key tuple, keeping the first occurrence.
     * Runs AFTER sort() so duplicates land next to each other, which
     * lets us compare only against the previous kept row instead of an
     * O(n) seen-set lookup. Stable sort guarantees "first occurrence"
     * matches input order.
     *
     * @param list<list<string>> $rows
     * @param list<SortKey> $keys
     * @return list<list<string>>
     */
    public function unique(array $rows, array $keys): array
    {
        if ($keys === [] || $rows === []) {
            return $rows;
        }
        $out = [];
        $lastKey = null;
        foreach ($rows as $row) {
            $fp = [];
            foreach ($keys as $k) {
                $fp[] = $row[$k->index] ?? '';
            }
            $fpStr = implode("\x1f", $fp);
            if ($fpStr !== $lastKey) {
                $out[] = $row;
                $lastKey = $fpStr;
            }
        }
        return $out;
    }
}
