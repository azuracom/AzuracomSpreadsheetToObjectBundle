<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\DateTimeCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;

class DateTimeCellTest extends HandlerTestCase
{
    public function testReadsDefaultFormat(): void
    {
        $handler = $this->createCellHandler(DateTimeCell::class);

        $item = $this->import($handler, ['2026-12-04 10:30:00'], new Item());

        $this->assertInstanceOf(\DateTime::class, $item->value);
        $this->assertSame('2026-12-04 10:30:00', $item->value->format('Y-m-d H:i:s'));
        $this->assertFalse($handler->hasError());
    }

    public function testReadsCustomFormat(): void
    {
        $handler = $this->createCellHandler(DateTimeCell::class, ['format' => 'd/m/Y']);

        $item = $this->import($handler, ['04/12/2026'], new Item());

        $this->assertSame('2026-12-04', $item->value->format('Y-m-d'));
    }

    public function testWritesFormattedDate(): void
    {
        $item = new Item();
        $item->value = new \DateTime('2026-12-04 10:30:00');

        $sheet = $this->export($this->createCellHandler(DateTimeCell::class, ['format' => 'd/m/Y']), $item);

        $this->assertSame('04/12/2026', $sheet->getCell('A1')->getValue());
    }

    public function testInvalidDateAddsError(): void
    {
        $handler = $this->createCellHandler(DateTimeCell::class, ['format' => 'd/m/Y']);

        $this->import($handler, ['2026-12-04'], new Item());

        $this->assertStringContainsString("Cette valeur n'est pas une date valide", $this->getErrorMessages($handler)[0]);
    }
}
