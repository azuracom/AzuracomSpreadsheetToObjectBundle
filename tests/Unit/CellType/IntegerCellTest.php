<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\IntegerCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class IntegerCellTest extends HandlerTestCase
{
    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function provideValidValues(): iterable
    {
        yield 'number' => [42, 42];
        yield 'numeric string' => ['42', 42];
        yield 'negative' => ['-7', -7];
    }

    #[DataProvider('provideValidValues')]
    public function testReadsCellIntoObject(mixed $cellValue, int $expected): void
    {
        $handler = $this->createCellHandler(IntegerCell::class);

        $item = $this->import($handler, [$cellValue], new Item());

        $this->assertSame($expected, $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testWritesObjectIntoCell(): void
    {
        $item = new Item();
        $item->value = 42;

        $sheet = $this->export($this->createCellHandler(IntegerCell::class), $item);

        $this->assertSame(42, $sheet->getCell('A1')->getValue());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'text' => ['abc'];
        yield 'decimal' => ['1.5'];
    }

    #[DataProvider('provideInvalidValues')]
    public function testInvalidValueAddsErrorAndKeepsObject(string $cellValue): void
    {
        $handler = $this->createCellHandler(IntegerCell::class, ['label' => 'Quantité']);
        $item = new Item();
        $item->value = 3;

        $this->import($handler, [$cellValue], $item);

        $this->assertSame(3, $item->value);
        $this->assertSame(["Ligne 1 colonne A Quantité : Cette valeur n'est pas un entier valide"], $this->getErrorMessages($handler));
        $this->assertSame('A', $handler->getErrors()[0]->getColumn());
        $this->assertSame(1, $handler->getErrors()[0]->getRow());
    }

    public function testComparesAsIntegers(): void
    {
        $cell = $this->createCellHandler(IntegerCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(5, '5'));
        $this->assertTrue($cell->hasChanged(5, 6));
    }
}
