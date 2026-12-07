<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\EnumCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Level;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

class EnumCellTest extends HandlerTestCase
{
    public function testReadsLabelIntoCase(): void
    {
        $handler = $this->createCellHandler(EnumCell::class, ['class' => Level::class]);

        $item = $this->import($handler, ['Haut'], new Item());

        $this->assertSame(Level::High, $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testCustomLabel(): void
    {
        $handler = $this->createCellHandler(EnumCell::class, [
            'class' => Level::class,
            'enum_label' => static fn (Level $level): string => $level->value,
        ]);

        $this->assertSame(Level::Low, $this->import($handler, ['low'], new Item())->value);
    }

    public function testWritesLabel(): void
    {
        $item = new Item();
        $item->value = Level::Low;

        $sheet = $this->export($this->createCellHandler(EnumCell::class, ['class' => Level::class]), $item);

        $this->assertSame('Bas', $sheet->getCell('A1')->getValue());
    }

    public function testUnknownLabelAddsErrorWithLabels(): void
    {
        $handler = $this->createCellHandler(EnumCell::class, ['class' => Level::class]);

        $this->import($handler, ['Moyen'], new Item());

        $this->assertStringContainsString('Valeur "Moyen" n\'est pas dans la liste prédéfinie "Bas", "Haut"', $this->getErrorMessages($handler)[0]);
    }

    public function testClassMustBeAnEnum(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->createCellHandler(EnumCell::class, ['class' => Item::class]);
    }
}
