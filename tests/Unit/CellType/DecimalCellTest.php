<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\DecimalCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DecimalCellTest extends HandlerTestCase
{
    /**
     * @return iterable<string, array{mixed, float}>
     */
    public static function provideValidValues(): iterable
    {
        yield 'number' => [12.5, 12.5];
        yield 'dot' => ['12.5', 12.5];
        yield 'comma' => ['12,5', 12.5];
        yield 'integer' => ['12', 12.0];
        yield 'negative' => ['-0,25', -0.25];
    }

    #[DataProvider('provideValidValues')]
    public function testReadsCellIntoObject(mixed $cellValue, float $expected): void
    {
        $handler = $this->createCellHandler(DecimalCell::class);

        $item = $this->import($handler, [$cellValue], new Item());

        $this->assertSame($expected, $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testWritesObjectIntoCell(): void
    {
        $item = new Item();
        $item->value = 12.5;

        $sheet = $this->export($this->createCellHandler(DecimalCell::class), $item);

        $this->assertSame(12.5, $sheet->getCell('A1')->getValue());
    }

    public function testInvalidValueAddsError(): void
    {
        $handler = $this->createCellHandler(DecimalCell::class);
        $item = new Item();

        $this->import($handler, ['1.2.3'], $item);

        $this->assertNull($item->value);
        $this->assertStringContainsString("Cette valeur n'est pas un nombre valide", $this->getErrorMessages($handler)[0]);
    }

    public function testComparesAsFloats(): void
    {
        $cell = $this->createCellHandler(DecimalCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(1.5, '1.5'));
        $this->assertTrue($cell->hasChanged(1.5, 1.25));
    }
}
