<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\ChoiceCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;

class ChoiceCellTest extends HandlerTestCase
{
    private const CHOICES = ['France' => 'FR', 'Belgique' => 'BE'];

    public function testReadsChoiceKeyIntoValue(): void
    {
        $handler = $this->createCellHandler(ChoiceCell::class, ['choices' => self::CHOICES]);

        $item = $this->import($handler, ['Belgique'], new Item());

        $this->assertSame('BE', $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testCaseInsensitiveOption(): void
    {
        $handler = $this->createCellHandler(ChoiceCell::class, ['choices' => self::CHOICES, 'case_sensitive' => false]);

        $this->assertSame('FR', $this->import($handler, ['FRANCE'], new Item())->value);
    }

    public function testWritesChoiceKey(): void
    {
        $item = new Item();
        $item->value = 'FR';

        $sheet = $this->export($this->createCellHandler(ChoiceCell::class, ['choices' => self::CHOICES]), $item);

        $this->assertSame('France', $sheet->getCell('A1')->getValue());
    }

    public function testUnknownValueAddsErrorWithChoices(): void
    {
        $handler = $this->createCellHandler(ChoiceCell::class, ['choices' => self::CHOICES]);

        $this->import($handler, ['france'], new Item());

        $this->assertStringContainsString('Valeur "france" n\'est pas dans la liste prédéfinie: "France", "Belgique"', $this->getErrorMessages($handler)[0]);
    }

    public function testCustomNotFoundMessageWithoutValues(): void
    {
        $handler = $this->createCellHandler(ChoiceCell::class, [
            'choices' => self::CHOICES,
            'not_found_message' => 'Pays inconnu',
            'not_found_message_show_values' => false,
        ]);

        $this->import($handler, ['Italie'], new Item());

        $this->assertStringEndsWith(': Pays inconnu', $this->getErrorMessages($handler)[0]);
    }
}
