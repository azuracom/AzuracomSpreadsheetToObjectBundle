<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\PercentCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;

class PercentCellTest extends HandlerTestCase
{
    public function testReadsPercentIntoRatio(): void
    {
        $handler = $this->createCellHandler(PercentCell::class);

        $item = $this->import($handler, ['15,5'], new Item());

        $this->assertSame(0.155, $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testWritesRatioAsPercent(): void
    {
        $item = new Item();
        $item->value = 0.25;

        $sheet = $this->export($this->createCellHandler(PercentCell::class), $item);

        $this->assertEquals(25, $sheet->getCell('A1')->getValue());
    }

    public function testInvalidValueAddsError(): void
    {
        $handler = $this->createCellHandler(PercentCell::class);

        $this->import($handler, ['dix'], new Item());

        $this->assertStringContainsString("Cette valeur n'est pas un nombre valide", $this->getErrorMessages($handler)[0]);
    }

    public function testComparesAsFloats(): void
    {
        $cell = $this->createCellHandler(PercentCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(0.1, '0.1'));
        $this->assertTrue($cell->hasChanged(0.1, 0.2));
    }
}
