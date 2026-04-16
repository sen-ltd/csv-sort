<?php

declare(strict_types=1);

namespace SenLtd\CsvSort\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvSort\Comparator;
use SenLtd\CsvSort\Sorter;
use SenLtd\CsvSort\SortKey;

final class SorterTest extends TestCase
{
    public function testSortByIntColumnAscending(): void
    {
        $rows = [
            ['alice', '30'],
            ['bob',   '25'],
            ['carol', '45'],
        ];
        $sorter = new Sorter();
        $out = $sorter->sort($rows, [new SortKey(1, Comparator::TYPE_INT, false, 'age')]);
        self::assertSame([
            ['bob',   '25'],
            ['alice', '30'],
            ['carol', '45'],
        ], $out);
    }

    public function testGlobalDescendingFlipsOrder(): void
    {
        $rows = [['a', '1'], ['b', '2'], ['c', '3']];
        $sorter = new Sorter();
        $out = $sorter->sort(
            $rows,
            [new SortKey(1, Comparator::TYPE_INT, false, 'n')],
            'desc',
        );
        self::assertSame([['c', '3'], ['b', '2'], ['a', '1']], $out);
    }

    public function testPerColumnReverseOverridesOrderOfThatColumnOnly(): void
    {
        $rows = [
            ['alice', '30'],
            ['alice', '25'],
            ['bob',   '30'],
            ['bob',   '25'],
        ];
        $sorter = new Sorter();
        // name asc, age desc
        $out = $sorter->sort($rows, [
            new SortKey(0, Comparator::TYPE_STRING, false, 'name'),
            new SortKey(1, Comparator::TYPE_INT, true, 'age'),
        ]);
        self::assertSame([
            ['alice', '30'],
            ['alice', '25'],
            ['bob',   '30'],
            ['bob',   '25'],
        ], $out);
    }

    public function testDateSortDescending(): void
    {
        $rows = [
            ['alice', '2024-01-15'],
            ['bob',   '2024-03-01'],
            ['carol', '2023-12-20'],
        ];
        $sorter = new Sorter();
        $out = $sorter->sort(
            $rows,
            [new SortKey(1, Comparator::TYPE_DATE, false, 'joined')],
            'desc',
        );
        self::assertSame([
            ['bob',   '2024-03-01'],
            ['alice', '2024-01-15'],
            ['carol', '2023-12-20'],
        ], $out);
    }

    public function testSortIsStable(): void
    {
        // Same key value → rows must stay in input order.
        $rows = [
            ['x', '1'],
            ['y', '1'],
            ['z', '1'],
        ];
        $sorter = new Sorter();
        $out = $sorter->sort($rows, [new SortKey(1, Comparator::TYPE_INT, false, 'n')]);
        self::assertSame($rows, $out);
    }

    public function testUniqueKeepsFirstOccurrence(): void
    {
        $rows = [
            ['alice', 'Tokyo'],
            ['bob',   'Tokyo'],    // dup by city
            ['carol', 'Osaka'],
            ['dave',  'Osaka'],    // dup by city
        ];
        $sorter = new Sorter();
        $keys = [new SortKey(1, Comparator::TYPE_STRING, false, 'city')];
        $sorted = $sorter->sort($rows, $keys);
        $unique = $sorter->unique($sorted, $keys);
        // Sorted by city: Osaka, Osaka, Tokyo, Tokyo. After unique: 1 of each.
        self::assertCount(2, $unique);
        self::assertSame('Osaka', $unique[0][1]);
        self::assertSame('Tokyo', $unique[1][1]);
        // First-occurrence: carol (first Osaka) and alice (first Tokyo).
        self::assertSame('carol', $unique[0][0]);
        self::assertSame('alice', $unique[1][0]);
    }

    public function testSortWithNoKeysIsIdentity(): void
    {
        $rows = [['b'], ['a'], ['c']];
        $out = (new Sorter())->sort($rows, []);
        self::assertSame($rows, $out);
    }

    public function testUniqueOnEmptyRows(): void
    {
        $out = (new Sorter())->unique([], [new SortKey(0, 'string', false, 'a')]);
        self::assertSame([], $out);
    }
}
