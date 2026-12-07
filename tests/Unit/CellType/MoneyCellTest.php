<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\MoneyCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MoneyCellTest extends HandlerTestCase
{
    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function provideValidValues(): iterable
    {
        yield 'number' => [12.34, 1234];
        yield 'comma' => ['12,34', 1234];
        yield 'integer' => ['12', 1200];
        // float rounding: 19.99 * 100 = 1998.9999999999998
        yield 'float rounding' => ['19.99', 1999];
    }

    #[DataProvider('provideValidValues')]
    public function testReadsCellIntoObjectInCents(mixed $cellValue, int $expected): void
    {
        $handler = $this->createCellHandler(MoneyCell::class);

        $item = $this->import($handler, [$cellValue], new Item());

        $this->assertSame($expected, $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testWritesCentsIntoCell(): void
    {
        $item = new Item();
        $item->value = 1234;

        $sheet = $this->export($this->createCellHandler(MoneyCell::class), $item);

        $this->assertEquals(12.34, $sheet->getCell('A1')->getValue());
    }

    public function testComparesAsIntegers(): void
    {
        $cell = $this->createCellHandler(MoneyCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(1234, '1234'));
        $this->assertTrue($cell->hasChanged(1234, 1235));
    }
}
