<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\BooleanCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class BooleanCellTest extends HandlerTestCase
{
    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function provideValidValues(): iterable
    {
        yield 'oui' => ['oui', true];
        yield 'yes' => ['yes', true];
        yield '1' => ['1', true];
        yield 'no' => ['no', false];
        yield '0' => ['0', false];
    }

    #[DataProvider('provideValidValues')]
    public function testReadsCellIntoObject(mixed $cellValue, bool $expected): void
    {
        $handler = $this->createCellHandler(BooleanCell::class);

        $item = $this->import($handler, [$cellValue], new Item());

        $this->assertSame($expected, $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testCustomValues(): void
    {
        $handler = $this->createCellHandler(BooleanCell::class, ['true_values' => ['X'], 'false_values' => ['-']]);

        $this->assertTrue($this->import($handler, ['X'], new Item())->value);
        $this->assertFalse($this->import($handler, ['-'], new Item())->value);
    }

    public function testWritesFirstTrueOrFalseValue(): void
    {
        $handler = $this->createCellHandler(BooleanCell::class, ['true_values' => ['Oui'], 'false_values' => ['Non']]);
        $item = new Item();

        $item->value = true;
        $this->assertSame('Oui', $this->export($handler, $item)->getCell('A1')->getValue());

        $item->value = false;
        $this->assertSame('Non', $this->export($handler, $item)->getCell('A1')->getValue());
    }

    public function testUnknownValueAddsErrorWithAcceptedValues(): void
    {
        $handler = $this->createCellHandler(BooleanCell::class, ['true_values' => ['oui'], 'false_values' => ['non']]);

        $this->import($handler, ['peut-être'], new Item());

        $this->assertStringContainsString('Valeur(s) acceptée(s) pour oui: "oui" - Valeur(s) acceptée(s) pour non: "non"', $this->getErrorMessages($handler)[0]);
    }

    public function testComparesAsIntegers(): void
    {
        $cell = $this->createCellHandler(BooleanCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(true, 1));
        $this->assertTrue($cell->hasChanged(true, false));
    }
}
