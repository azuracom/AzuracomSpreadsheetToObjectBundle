<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\CellType;
use Azuracom\SpreadsheetToObjectBundle\CellType\TextCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class TextCellTest extends HandlerTestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function provideTypes(): iterable
    {
        yield 'TextCell' => [TextCell::class];
        yield 'CellType' => [CellType::class];
    }

    #[DataProvider('provideTypes')]
    public function testReadsCellIntoObject(string $type): void
    {
        $handler = $this->createCellHandler($type);

        $item = $this->import($handler, ['Hello'], new Item());

        $this->assertSame('Hello', $item->value);
        $this->assertFalse($handler->hasError());
    }

    #[DataProvider('provideTypes')]
    public function testWritesObjectIntoCell(string $type): void
    {
        $item = new Item();
        $item->value = 'Hello';

        $sheet = $this->export($this->createCellHandler($type), $item);

        $this->assertSame('Hello', $sheet->getCell('A1')->getValue());
    }

    public function testEmptyCellUsesEmptyData(): void
    {
        $item = new Item();
        $item->value = 'old';

        $this->import($this->createCellHandler(TextCell::class, ['empty_data' => 'default']), [null], $item);

        $this->assertSame('default', $item->value);
    }

    public function testLooseComparisonDetectsNoChange(): void
    {
        $cell = $this->createCellHandler(TextCell::class)->get('value');

        $this->assertFalse($cell->hasChanged('1', 1));
        $this->assertTrue($cell->hasChanged('a', 'b'));
        $this->assertTrue($cell->hasChanged(null, 'b'));
        $this->assertFalse($cell->hasChanged(null, null));
    }
}
