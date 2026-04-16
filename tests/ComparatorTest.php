<?php

declare(strict_types=1);

namespace SenLtd\CsvSort\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvSort\Comparator;

final class ComparatorTest extends TestCase
{
    public function testStringCompareLexicographic(): void
    {
        self::assertSame(-1, $this->sign(Comparator::compare('alice', 'bob', 'string')));
        self::assertSame(0, Comparator::compare('alice', 'alice', 'string'));
        self::assertSame(1, $this->sign(Comparator::compare('zeta', 'alpha', 'string')));
    }

    public function testStringCompareDoesNotParseNumbers(): void
    {
        // The whole point of type-aware: as strings, "10" sorts BEFORE "2"
        self::assertSame(-1, $this->sign(Comparator::compare('10', '2', 'string')));
    }

    public function testIntCompareParsesNumbers(): void
    {
        // But as ints, 2 < 10.
        self::assertSame(-1, $this->sign(Comparator::compare('2', '10', 'int')));
        self::assertSame(1, $this->sign(Comparator::compare('100', '99', 'int')));
    }

    public function testIntCompareNegative(): void
    {
        self::assertSame(-1, $this->sign(Comparator::compare('-5', '0', 'int')));
        self::assertSame(-1, $this->sign(Comparator::compare('-100', '-5', 'int')));
    }

    public function testIntCompareGarbageGoesToEnd(): void
    {
        // "12abc" isn't a valid int so it sorts AFTER 99.
        self::assertSame(-1, $this->sign(Comparator::compare('99', '12abc', 'int')));
        self::assertSame(1, $this->sign(Comparator::compare('12abc', '99', 'int')));
    }

    public function testIntCompareBothGarbageIsEqual(): void
    {
        self::assertSame(0, Comparator::compare('nope', 'also nope', 'int'));
    }

    public function testIntRejectsFloatStrings(): void
    {
        // "1.0" is not an int; it's a float string. An int column should treat
        // it as unparseable so the user gets a signal that their data is dirty.
        self::assertNull(Comparator::parseInt('1.0'));
        self::assertNull(Comparator::parseInt(' 1 '));
    }

    public function testFloatCompare(): void
    {
        self::assertSame(-1, $this->sign(Comparator::compare('1.5', '1.51', 'float')));
        self::assertSame(1, $this->sign(Comparator::compare('100.0', '99.99', 'float')));
        self::assertSame(0, Comparator::compare('1.5', '1.5', 'float'));
    }

    public function testFloatRejectsGarbage(): void
    {
        self::assertNull(Comparator::parseFloat('12abc'));
        self::assertNull(Comparator::parseFloat(''));
        self::assertSame(12.5, Comparator::parseFloat('12.5'));
    }

    public function testDateCompareIso(): void
    {
        self::assertSame(-1, $this->sign(Comparator::compare('2023-12-20', '2024-01-15', 'date')));
        self::assertSame(1, $this->sign(Comparator::compare('2024-03-01', '2024-01-15', 'date')));
    }

    public function testDateCompareMixedFormats(): void
    {
        // strtotime handles both ISO and human forms; the comparator
        // shouldn't care as long as both parse.
        self::assertSame(-1, $this->sign(Comparator::compare('2023-12-20', '1 March 2024', 'date')));
    }

    public function testDateGarbageGoesToEnd(): void
    {
        self::assertSame(-1, $this->sign(Comparator::compare('2024-01-15', 'not a date', 'date')));
    }

    public function testEmptyStringsAreEqualInEveryType(): void
    {
        self::assertSame(0, Comparator::compare('', '', 'string'));
        self::assertSame(0, Comparator::compare('', '', 'int'));
        self::assertSame(0, Comparator::compare('', '', 'float'));
        self::assertSame(0, Comparator::compare('', '', 'date'));
    }

    public function testEmptyStringSortsAfterRealValuesInNumericTypes(): void
    {
        self::assertSame(1, $this->sign(Comparator::compare('', '42', 'int')));
        self::assertSame(-1, $this->sign(Comparator::compare('42', '', 'int')));
    }

    public function testEmptyStringSortsBeforeAnyStringLexicographically(): void
    {
        // String type is pure strcmp so "" < "a".
        self::assertSame(-1, $this->sign(Comparator::compare('', 'a', 'string')));
    }

    public function testUnknownTypeFallsBackToString(): void
    {
        // Match dispatch defaults to strcmp, so an unknown name still works.
        self::assertSame(-1, $this->sign(Comparator::compare('10', '2', 'bogus')));
    }

    public function testIsKnownType(): void
    {
        self::assertTrue(Comparator::isKnownType('string'));
        self::assertTrue(Comparator::isKnownType('int'));
        self::assertTrue(Comparator::isKnownType('float'));
        self::assertTrue(Comparator::isKnownType('date'));
        self::assertFalse(Comparator::isKnownType('bogus'));
    }

    public function testParseIntPlusSign(): void
    {
        self::assertSame(42, Comparator::parseInt('+42'));
        self::assertNull(Comparator::parseInt('+'));
        self::assertNull(Comparator::parseInt('-'));
    }

    /**
     * Keep comparator results in {-1,0,1} for test ergonomics — the public
     * API is free to return any negative/positive int so we normalize here.
     */
    private function sign(int $n): int
    {
        return $n <=> 0;
    }
}
