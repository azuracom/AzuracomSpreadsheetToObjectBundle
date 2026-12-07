<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\CollectionCell;
use Azuracom\SpreadsheetToObjectBundle\DataTransformer\IntegerTransformer;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use Doctrine\Common\Collections\ArrayCollection;

class CollectionCellTest extends HandlerTestCase
{
    public function testReadsSeparatedValuesIntoArray(): void
    {
        $handler = $this->createCellHandler(CollectionCell::class);

        $item = $this->import($handler, ['a, b ,c'], new Item());

        $this->assertSame(['a', 'b', 'c'], $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testItemTransformerAndSeparator(): void
    {
        $handler = $this->createCellHandler(CollectionCell::class, ['separator' => '|', 'item_transformer' => new IntegerTransformer()]);

        $this->assertSame([1, 2, 3], $this->import($handler, ['1|2|3'], new Item())->value);
    }

    public function testCollectionClass(): void
    {
        $handler = $this->createCellHandler(CollectionCell::class, ['collection_class' => ArrayCollection::class]);

        $value = $this->import($handler, ['a,b'], new Item())->value;

        $this->assertInstanceOf(ArrayCollection::class, $value);
        $this->assertSame(['a', 'b'], $value->toArray());
    }

    public function testInvalidItemAddsError(): void
    {
        $handler = $this->createCellHandler(CollectionCell::class, ['item_transformer' => new IntegerTransformer()]);

        $this->import($handler, ['1,x'], new Item());

        $this->assertStringContainsString("Cette valeur n'est pas un entier valide", $this->getErrorMessages($handler)[0]);
    }

    public function testWritesJoinedValues(): void
    {
        $item = new Item();
        $item->value = ['a', 'b'];

        $sheet = $this->export($this->createCellHandler(CollectionCell::class, ['separator' => ';']), $item);

        $this->assertSame('a;b', $sheet->getCell('A1')->getValue());
    }

    public function testSameItemsInAnotherOrderAreUnchanged(): void
    {
        $cell = $this->createCellHandler(CollectionCell::class)->get('value');

        $this->assertFalse($cell->hasChanged(['a', 'b'], ['b', 'a']));
        $this->assertTrue($cell->hasChanged(['a', 'b'], ['a', 'c']));
        $this->assertTrue($cell->hasChanged(['a'], ['a', 'b']));
    }

    public function testItemEqualCallback(): void
    {
        $cell = $this->createCellHandler(CollectionCell::class, [
            'item_equal_callback' => static fn (string $a, string $b): bool => strtolower($a) === strtolower($b),
        ])->get('value');

        $this->assertFalse($cell->hasChanged(['A'], ['a']));
    }
}
