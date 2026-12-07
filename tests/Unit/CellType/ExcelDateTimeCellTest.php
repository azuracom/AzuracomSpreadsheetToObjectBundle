<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\ExcelDateTimeCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class ExcelDateTimeCellTest extends HandlerTestCase
{
    public function testReadsExcelSerialDate(): void
    {
        $handler = $this->createCellHandler(ExcelDateTimeCell::class);
        $serial = Date::dateTimeToExcel(new \DateTime('2026-12-04 00:00:00'));

        $item = $this->import($handler, [$serial], new Item());

        $this->assertSame('2026-12-04', $item->value->format('Y-m-d'));
        $this->assertFalse($handler->hasError());
    }

    public function testWritesSerialDateWithDateFormat(): void
    {
        $item = new Item();
        $item->value = new \DateTime('2026-12-04 00:00:00');

        $sheet = $this->export($this->createCellHandler(ExcelDateTimeCell::class), $item);

        $this->assertEquals(Date::dateTimeToExcel($item->value), $sheet->getCell('A1')->getValue());
        $this->assertSame(NumberFormat::FORMAT_DATE_DDMMYYYY, $sheet->getStyle('A1')->getNumberFormat()->getFormatCode());
    }

    public function testNonNumericValueAddsError(): void
    {
        $handler = $this->createCellHandler(ExcelDateTimeCell::class);

        $this->import($handler, ['04/12/2026'], new Item());

        $this->assertStringContainsString("Cette valeur n'est pas une date valide", $this->getErrorMessages($handler)[0]);
    }

    public function testComparesTimestamps(): void
    {
        $cell = $this->createCellHandler(ExcelDateTimeCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(new \DateTime('2026-12-04'), new \DateTime('2026-12-04')));
        $this->assertTrue($cell->hasChanged(new \DateTime('2026-12-04'), new \DateTime('2026-12-05')));
    }
}
