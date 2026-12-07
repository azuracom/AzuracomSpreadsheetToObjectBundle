<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\Spreadsheet;

use Azuracom\SpreadsheetToObjectBundle\CellType\DateTimeCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\IntegerCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\MoneyCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\TextCell;
use Azuracom\SpreadsheetToObjectBundle\Event\Events;
use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\Handler;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\ValidatedItem;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Atomic mode: setDataValues() writes nothing if one cell has an error.
 */
class HandlerAtomicTest extends HandlerTestCase
{
    /**
     * name, price (setter with side effects, like a Sylius unit price recalculating totals) and date.
     */
    private function createRowHandler(array $nameOptions = []): Handler
    {
        return $this->createHandler()
            ->setAtomic(true)
            ->add('name', TextCell::class, $nameOptions)
            ->add('price', MoneyCell::class, ['setter' => static function (Item $item, ?int $price): void {
                $item->price = $price;
                $item->calls[] = 'recalculate totals';
            }])
            ->add('value', DateTimeCell::class, ['format' => 'd/m/Y']);
    }

    private function createItem(): Item
    {
        $item = new Item();
        $item->name = 'Vis';
        $item->price = 100;

        return $item;
    }

    public function testDisabledByDefault(): void
    {
        $this->assertFalse($this->createHandler()->getAtomic());
    }

    public function testValidRowIsWritten(): void
    {
        $handler = $this->createRowHandler();

        $item = $this->import($handler, ['Écrou', '2,50', '04/12/2026'], $this->createItem());

        $this->assertFalse($handler->hasError());
        $this->assertSame('Écrou', $item->name);
        $this->assertSame(250, $item->price);
        $this->assertSame('2026-12-04', $item->value->format('Y-m-d'));
        $this->assertSame(['recalculate totals'], $item->calls);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<int, mixed>}>
     */
    public static function provideInvalidRows(): iterable
    {
        yield 'transformation error after valid cells' => [[], ['Écrou', '2,50', '2026-12-04']];
        yield 'constraint error before valid cells' => [['constraints' => [new Length(max: 3)]], ['Écrou', '2,50', '04/12/2026']];
        yield 'not editable value' => [['allow_update' => false, 'allow_update_error' => true], ['Écrou', '2,50', '04/12/2026']];
    }

    #[DataProvider('provideInvalidRows')]
    public function testRowWithErrorIsNotWrittenAtAll(array $nameOptions, array $row): void
    {
        $handler = $this->createRowHandler($nameOptions);

        $item = $this->import($handler, $row, $this->createItem());

        $this->assertCount(1, $handler->getErrors());
        $this->assertSame('Vis', $item->name);
        $this->assertSame(100, $item->price);
        $this->assertNull($item->value);
        // the setter with side effects was never called
        $this->assertSame([], $item->calls);
    }

    public function testNonAtomicModeWritesValidCellsOfARowWithError(): void
    {
        $handler = $this->createRowHandler()->setAtomic(false);

        $item = $this->import($handler, ['Écrou', '2,50', '2026-12-04'], $this->createItem());

        $this->assertTrue($handler->hasError());
        $this->assertSame('Écrou', $item->name);
        $this->assertSame(['recalculate totals'], $item->calls);
    }

    public function testSetterExceptionIsReportedButPreviousWritesStay(): void
    {
        // the error is only known when writing: values written before it are kept
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->add('name', TextCell::class)
            ->add('quantity', TextCell::class);

        $item = $this->import($handler, ['Vis', 'abc'], new Item());

        $this->assertSame('Vis', $item->name);
        $this->assertNull($item->quantity);
        $this->assertCount(1, $handler->getErrors());
        $this->assertSame('B', $handler->getErrors()[0]->getColumn());
    }

    public function testAllCellErrorsAreReported(): void
    {
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->add('quantity', IntegerCell::class)
            ->add('value', DateTimeCell::class);

        $this->import($handler, ['abc', 'def'], new Item());

        $this->assertSame(['A', 'B'], array_map(static fn ($error): string => $error->getColumn(), $handler->getErrors()));
    }

    public function testRowWithErrorSkipsPostEventsAndObjectValidation(): void
    {
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->add('quantity', IntegerCell::class);
        $events = [];
        $handler->addEventListener(Events::POST_SET_VALUE, static function () use (&$events): void {
            $events[] = Events::POST_SET_VALUE;
        });
        $handler->addEventListener(Events::POST_SET_VALUES, static function () use (&$events): void {
            $events[] = Events::POST_SET_VALUES;
        });
        $item = new ValidatedItem();
        $item->quantity = -1;

        $this->import($handler, ['abc'], $item);

        $this->assertSame([], $events);
        // only the cell error: the object (invalid before the import) is not validated
        $this->assertCount(1, $handler->getErrors());
    }

    public function testObjectValidationAfterValidRow(): void
    {
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->add('quantity', IntegerCell::class);

        $item = $this->import($handler, ['-1'], new ValidatedItem());

        // object constraints are checked after the write: the value stays written
        $this->assertSame(-1, $item->quantity);
        $this->assertCount(1, $handler->getErrors());
    }

    public function testPreviousErrorsDoNotBlockTheRowWithoutAutoReset(): void
    {
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->setAutoReset(false)
            ->add('quantity', IntegerCell::class);

        $this->import($handler, ['abc'], new Item());
        $item = $this->import($handler, ['3'], new Item());

        $this->assertSame(3, $item->quantity);
        $this->assertCount(1, $handler->getErrors());
    }

    public function testTrackChanges(): void
    {
        $handler = $this->createRowHandler()->setTrackChanges(true);

        $this->import($handler, ['Écrou', '1', '04/12/2026'], $this->createItem());

        // price 1 € = 100 cents: unchanged
        $this->assertSame(['name' => "'Vis' => 'Écrou'", 'value' => "'' => '04/12/2026'"], $handler->getChanges());
    }

    public function testOldValuesAreReadBeforeAnyWrite(): void
    {
        // the "product" setter also sets the name, like OrderItem::setProduct() copying the catalog name
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->add('value', TextCell::class, ['setter' => static function (Item $item, ?string $product): void {
                $item->value = $product;
                $item->name = 'Catalogue '.$product;
            }])
            ->add('name', TextCell::class);
        $item = new Item();
        $item->value = 'P1';
        $item->name = 'Libellé';

        $this->import($handler, ['P2', 'Libellé'], $item);

        // the name of the file is unchanged compared to the object before the import: it is not written
        $this->assertSame('Catalogue P2', $item->name);
    }

    public function testHasChangedCallbackForcesTheWrite(): void
    {
        $handler = $this->createHandler()
            ->setAtomic(true)
            ->add('value', TextCell::class, ['setter' => static function (Item $item, ?string $product): void {
                $item->value = $product;
                $item->name = 'Catalogue '.$product;
            }])
            ->add('name', TextCell::class, ['has_changed_callback' => static fn (?string $new): bool => null !== $new]);
        $item = new Item();
        $item->value = 'P1';
        $item->name = 'Libellé';

        $this->import($handler, ['P2', 'Libellé'], $item);

        $this->assertSame('Libellé', $item->name);
    }
}
