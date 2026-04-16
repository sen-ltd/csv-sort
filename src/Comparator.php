<?php

declare(strict_types=1);

namespace SenLtd\CsvSort;

/**
 * Type-aware value comparator. Pure: no I/O, no state beyond what's passed in.
 *
 * The comparator is the heart of csv-sort. Everything else is plumbing
 * (read CSV → look up column index → call compare() → write CSV).
 *
 * Supported types:
 *   string  lexicographic strcmp on the raw cell (default)
 *   int     parsed as base-10 integer; non-parseable values sort AFTER parseable
 *   float   parsed with filter_var FLOAT; same coercion-fail rule as int
 *   date    parsed with strtotime, compared as unix timestamp
 *
 * The "coercion-fail rule" keeps mixed columns well-ordered: if a cell
 * can't be parsed as the declared type it's pushed to the end of the
 * ascending order (or to the front for descending), which surfaces dirty
 * rows predictably instead of silently coercing them to 0.
 */
final class Comparator
{
    public const TYPE_STRING = 'string';
    public const TYPE_INT    = 'int';
    public const TYPE_FLOAT  = 'float';
    public const TYPE_DATE   = 'date';

    public const TYPES = [
        self::TYPE_STRING,
        self::TYPE_INT,
        self::TYPE_FLOAT,
        self::TYPE_DATE,
    ];

    public static function isKnownType(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /**
     * Compare two raw CSV cell strings under the given type.
     * Returns standard -1 / 0 / 1 ordering.
     */
    public static function compare(string $a, string $b, string $type): int
    {
        return match ($type) {
            self::TYPE_INT    => self::compareInt($a, $b),
            self::TYPE_FLOAT  => self::compareFloat($a, $b),
            self::TYPE_DATE   => self::compareDate($a, $b),
            default           => strcmp($a, $b),
        };
    }

    private static function compareInt(string $a, string $b): int
    {
        $ai = self::parseInt($a);
        $bi = self::parseInt($b);
        return self::compareNullable($ai, $bi);
    }

    private static function compareFloat(string $a, string $b): int
    {
        $af = self::parseFloat($a);
        $bf = self::parseFloat($b);
        return self::compareNullable($af, $bf);
    }

    private static function compareDate(string $a, string $b): int
    {
        $at = self::parseDate($a);
        $bt = self::parseDate($b);
        return self::compareNullable($at, $bt);
    }

    /**
     * Parse a cell as a strict base-10 integer. Returns null on failure.
     * Strict means: optional leading `-`, then digits, nothing else.
     * We deliberately DO NOT accept `1.0` or ` 1 ` here — those are dirty
     * for an int column and belong in the coercion-fail bucket.
     */
    public static function parseInt(string $s): ?int
    {
        if ($s === '') {
            return null;
        }
        $t = $s;
        if ($t[0] === '+' || $t[0] === '-') {
            if (strlen($t) === 1) {
                return null;
            }
            $sign = $t[0];
            $rest = substr($t, 1);
        } else {
            $sign = '+';
            $rest = $t;
        }
        if (!ctype_digit($rest)) {
            return null;
        }
        $n = (int) $rest;
        return $sign === '-' ? -$n : $n;
    }

    /**
     * Parse a cell as a float using filter_var, which rejects garbage
     * like "12abc" that (float) would silently truncate to 12.0.
     */
    public static function parseFloat(string $s): ?float
    {
        if ($s === '') {
            return null;
        }
        $v = filter_var($s, FILTER_VALIDATE_FLOAT);
        return $v === false ? null : $v;
    }

    /**
     * Parse a cell as a date → unix timestamp. Accepts anything strtotime
     * accepts (ISO 8601, RFC 2822, common forms). Returns null on failure.
     */
    public static function parseDate(string $s): ?int
    {
        if ($s === '') {
            return null;
        }
        $t = strtotime($s);
        return $t === false ? null : $t;
    }

    /**
     * Compare two nullable scalars. NULLs sort AFTER real values so a
     * column of mostly-valid numbers with a few garbage rows keeps the
     * clean rows together at the top.
     *
     * @param int|float|null $a
     * @param int|float|null $b
     */
    private static function compareNullable(int|float|null $a, int|float|null $b): int
    {
        if ($a === null && $b === null) {
            return 0;
        }
        if ($a === null) {
            return 1;
        }
        if ($b === null) {
            return -1;
        }
        return $a <=> $b;
    }
}
