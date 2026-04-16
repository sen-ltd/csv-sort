<?php

declare(strict_types=1);

namespace SenLtd\CsvSort\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvSort\Reader;

final class ReaderTest extends TestCase
{
    private function readString(string $csv, string $delim = ',', bool $header = true): array
    {
        $h = fopen('php://memory', 'w+b');
        self::assertNotFalse($h);
        fwrite($h, $csv);
        rewind($h);
        $reader = new Reader($h, $delim, '"', '"', $header);
        $result = $reader->readAll();
        fclose($h);
        return $result;
    }

    public function testBasicHeaderAndRows(): void
    {
        $r = $this->readString("a,b,c\n1,2,3\n4,5,6\n");
        self::assertSame(['a', 'b', 'c'], $r['headers']);
        self::assertSame([['1', '2', '3'], ['4', '5', '6']], $r['rows']);
    }

    public function testQuotedCommasArePreservedAsSingleCells(): void
    {
        // The whole reason we're not using `sort -t,` — this row has a
        // quoted field that contains a comma. fgetcsv handles it; naive
        // split-on-comma doesn't.
        $r = $this->readString("name,city\nalice,\"Tokyo, Japan\"\nbob,Osaka\n");
        self::assertSame([['alice', 'Tokyo, Japan'], ['bob', 'Osaka']], $r['rows']);
    }

    public function testQuotedNewlinesInCell(): void
    {
        $csv = "a,b\n\"line1\nline2\",second\n";
        $r = $this->readString($csv);
        self::assertCount(1, $r['rows']);
        self::assertSame("line1\nline2", $r['rows'][0][0]);
        self::assertSame('second', $r['rows'][0][1]);
    }

    public function testEscapedDoubleQuoteInCell(): void
    {
        $csv = "a,b\n\"he said \"\"hi\"\"\",ok\n";
        $r = $this->readString($csv);
        self::assertSame('he said "hi"', $r['rows'][0][0]);
    }

    public function testBomIsStrippedFromFirstHeaderCell(): void
    {
        $csv = "\xEF\xBB\xBFa,b\n1,2\n";
        $r = $this->readString($csv);
        self::assertSame(['a', 'b'], $r['headers']);
    }

    public function testBlankLinesAreSkipped(): void
    {
        $r = $this->readString("a,b\n1,2\n\n3,4\n");
        self::assertCount(2, $r['rows']);
    }

    public function testTabDelimiter(): void
    {
        $r = $this->readString("a\tb\n1\t2\n", "\t");
        self::assertSame(['a', 'b'], $r['headers']);
        self::assertSame([['1', '2']], $r['rows']);
    }

    public function testSemicolonDelimiter(): void
    {
        $r = $this->readString("a;b\n1;2\n", ';');
        self::assertSame(['a', 'b'], $r['headers']);
    }

    public function testNoHeaderSynthesizesColumnNames(): void
    {
        $r = $this->readString("x,y,z\n1,2,3\n", ',', false);
        self::assertSame(['col0', 'col1', 'col2'], $r['headers']);
        // The first line is treated as data, not as a header.
        self::assertCount(2, $r['rows']);
        self::assertSame(['x', 'y', 'z'], $r['rows'][0]);
    }

    public function testEmptyFileReturnsEmptyArrays(): void
    {
        $r = $this->readString('');
        self::assertSame([], $r['headers']);
        self::assertSame([], $r['rows']);
    }
}
