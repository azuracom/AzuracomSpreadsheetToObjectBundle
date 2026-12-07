<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\Spreadsheet;

use Azuracom\SpreadsheetToObjectBundle\CellType\IntegerCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\TextCell;
use Azuracom\SpreadsheetToObjectBundle\Event\Events;
use Azuracom\SpreadsheetToObjectBundle\Event\PostSetValueEvent;
use Azuracom\SpreadsheetToObjectBundle\Event\PostSetValuesEvent;
use Azuracom\SpreadsheetToObjectBundle\Event\PreSetValueEvent;
use Azuracom\SpreadsheetToObjectBundle\Event\PreSetValuesEvent;
use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\Handler;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\ValidatedItem;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class HandlerTest extends HandlerTestCase
{
    public function testColumnsAreAssignedInDeclarationOrder(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class)
            ->add('quantity', IntegerCell::class)
            ->add('price', IntegerCell::class, ['cell' => 'E3']);

        $this->assertSame('A', $handler->get('name')->getColumn());
        $this->assertSame('B', $handler->get('quantity')->getColumn());
        $this->assertSame('E', $handler->get('price')->getColumn());
        $this->assertSame('3', (string) $handler->get('price')->getRow());
        $this->assertSame('E', $handler->getLastColumn());
    }

    public function testNumericColumnIsConvertedToLetter(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class, ['column' => 3]);

        $this->assertSame('C', $handler->get('name')->getColumn());
    }

    public function testReadsRowIntoObject(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class)
            ->add('quantity', IntegerCell::class);

        $item = $this->import($handler, ['Vis', '12'], new Item());

        $this->assertSame('Vis', $item->name);
        $this->assertSame(12, $item->quantity);
    }

    public function testFixedRowCellIsReadFromItsRow(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['cell' => 'A1'])
            ->add('quantity', IntegerCell::class, ['column' => 'A']);
        $sheet = $this->createSheet([['Entête'], ['5']]);

        $this->readRow($handler, $sheet, 2);
        $item = new Item();
        $handler->setDataValues($item);

        $this->assertSame('Entête', $item->name);
        $this->assertSame(5, $item->quantity);
    }

    public function testKeysMapCellsToSeveralObjects(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['column' => 'A', 'key' => 'parent'])
            ->add('name', TextCell::class, ['column' => 'B', 'key' => 'child']);
        $this->readRow($handler, $this->createSheet([['Parent', 'Enfant']]));

        $parent = new Item();
        $child = new Item();
        $handler->setDataValues($parent, null, 'parent');
        $handler->setDataValues($child, null, 'child');

        $this->assertSame('Parent', $parent->name);
        $this->assertSame('Enfant', $child->name);
        $this->assertSame('B', $handler->get('name', 'child')->getColumn());
        $this->assertTrue($handler->hasKey('child'));
        $this->assertFalse($handler->hasKey('other'));
    }

    public function testCurrentKeyIsTheDefaultKey(): void
    {
        $handler = $this->createHandler()
            ->setCurrentKey('parent')
            ->add('name', TextCell::class, ['column' => 'A']);

        $this->assertSame('parent', $handler->get('name')->getOption('key'));
        $this->assertNull($handler->setCurrentKey('other')->get('name'));
    }

    public function testSetValuesReadsOnlyGivenKeys(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['column' => 'A', 'key' => 'parent'])
            ->add('name', TextCell::class, ['column' => 'B', 'key' => 'child']);

        $this->readRow($handler, $this->createSheet([['Parent', 'Enfant']]), 1, 'child');

        $this->assertNull($handler->get('name', 'parent')->getValue());
        $this->assertSame('Enfant', $handler->get('name', 'child')->getValue());
    }

    public function testRemove(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class)->remove('name');

        $this->assertNull($handler->get('name'));
    }

    public function testSetterOptions(): void
    {
        $handler = $this->createHandler()
            ->add('ignored', TextCell::class, ['column' => 'A', 'setter' => false])
            ->add('callback', TextCell::class, ['column' => 'B', 'getter' => false, 'setter' => static function (Item $item, ?string $value): void {
                $item->name = strtoupper($value);
            }])
            ->add('array', IntegerCell::class, ['column' => 'C', 'getter' => false, 'setter' => ['setValueFromArray', ['@', 'suffix']]]);

        $item = new class extends Item {
            public function setValueFromArray(int $value, string $suffix): void
            {
                $this->value = $value.$suffix;
            }
        };
        $this->import($handler, ['x', 'vis', '3'], $item);

        $this->assertSame('VIS', $item->name);
        $this->assertSame('3suffix', $item->value);
        $this->assertFalse($handler->hasError());
    }

    public function testUnchangedValueIsNotWritten(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class, ['setter' => static function (Item $item, ?string $value): void {
            $item->calls[] = $value;
        }, 'getter' => static fn (): string => 'Vis']);

        $item = $this->import($handler, ['Vis'], new Item());

        $this->assertSame([], $item->calls);
    }

    public function testAllowUpdate(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['allow_update' => false])
            ->add('quantity', IntegerCell::class, ['allow_update' => static fn (Item $item, ?int $new): bool => $new > 0]);
        $item = new Item();
        $item->name = 'Vis';
        $item->quantity = 3;

        $this->import($handler, ['Écrou', '-1'], $item);

        $this->assertSame('Vis', $item->name);
        $this->assertSame(3, $item->quantity);
        $this->assertFalse($handler->hasError());
    }

    public function testAllowUpdateError(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class, ['allow_update' => false, 'allow_update_error' => true, 'label' => 'Nom']);
        $item = new Item();
        $item->name = 'Vis';

        $this->import($handler, ['Écrou'], $item);

        $this->assertSame('Vis', $item->name);
        $this->assertSame(["Ligne 1 colonne A Nom : cete valeur n'est pas modifiable"], $this->getErrorMessages($handler));
        $this->assertSame((string) Handler::NOT_EDITABLE_CODE, $handler->getErrors()[0]->getCode());
    }

    public function testConstraintErrorRestoresOldValue(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class, ['constraints' => [new Length(max: 3)], 'label' => 'Nom']);
        $item = new Item();
        $item->name = 'Vis';

        $this->import($handler, ['Écrou'], $item);

        $this->assertSame('Vis', $item->name);
        $this->assertCount(1, $handler->getErrors());
        $this->assertStringStartsWith('Ligne 1 colonne A Nom : ', $this->getErrorMessages($handler)[0]);
    }

    public function testConstraintsAreCheckedOnUnchangedValue(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class, ['constraints' => [new NotBlank()]]);

        $this->import($handler, [null], new Item());

        $this->assertTrue($handler->hasError());
    }

    public function testSetterExceptionBecomesError(): void
    {
        // TextCell into an ?int property: the PropertyAccessor throws an InvalidArgumentException
        $handler = $this->createHandler()
            ->add('name', TextCell::class)
            ->add('quantity', TextCell::class, ['label' => 'Quantité']);
        $item = new Item();
        $item->quantity = 3;

        $this->import($handler, ['Vis', 'abc'], $item);

        $this->assertSame('Vis', $item->name);
        $this->assertSame(3, $item->quantity);
        $this->assertCount(1, $handler->getErrors());
        $this->assertStringStartsWith('Ligne 1 colonne B Quantité : ', $this->getErrorMessages($handler)[0]);
    }

    public function testTransformationErrorCode(): void
    {
        $handler = $this->createHandler()->add('quantity', IntegerCell::class, ['transformation_error_code' => 42]);

        $this->import($handler, ['abc'], new Item());

        $this->assertSame('42', $handler->getErrors()[0]->getCode());
    }

    public function testObjectValidationErrorIsMappedToColumn(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['setter' => false])
            ->add('quantity', IntegerCell::class, ['label' => 'Quantité']);

        $this->import($handler, ['Vis', '-1'], new ValidatedItem());

        $this->assertCount(1, $handler->getErrors());
        $this->assertStringStartsWith('Ligne 1 colonne B Quantité : ', $this->getErrorMessages($handler)[0]);
        $this->assertSame('B', $handler->getErrors()[0]->getColumn());
    }

    public function testObjectValidationErrorMatchPath(): void
    {
        $handler = $this->createHandler()->add('description', TextCell::class, [
            'error_match_path' => 'translations\[fr\]',
            'getter' => static fn (): string => 'old',
            'setter' => static function (ValidatedItem $item, ?string $value): void {
                $item->translations['fr'] = (string) $value;
            },
        ]);

        $this->import($handler, [null], new ValidatedItem());

        $this->assertSame('A', $handler->getErrors()[0]->getColumn());
    }

    public function testObjectValidationErrorWithoutColumn(): void
    {
        $handler = $this->createHandler()->add('name', TextCell::class, ['setter' => false]);
        $item = new ValidatedItem();
        $item->quantity = 0;

        $this->import($handler, ['Vis'], $item);

        $this->assertStringStartsWith('Ligne 1 propriété quantity : ', $this->getErrorMessages($handler)[0]);
        $this->assertNull($handler->getErrors()[0]->getColumn());
    }

    public function testTrackChanges(): void
    {
        $handler = $this->createHandler()
            ->setTrackChanges(true)
            ->add('name', TextCell::class, ['label' => 'Nom'])
            ->add('quantity', IntegerCell::class);
        $item = new Item();
        $item->name = 'Vis';
        $item->quantity = 3;

        $this->import($handler, ['Écrou', '3'], $item);

        $this->assertTrue($handler->hasChanged());
        $this->assertSame(['Nom' => "'Vis' => 'Écrou'"], $handler->getChanges());
    }

    public function testErrorsAndChangesAreResetOnEachCall(): void
    {
        $handler = $this->createHandler()->setTrackChanges(true)->add('quantity', IntegerCell::class);

        $this->import($handler, ['abc'], new Item());
        $this->assertTrue($handler->hasError());

        $this->import($handler, ['3'], new Item());
        $this->assertFalse($handler->hasError());
        $this->assertCount(1, $handler->getChanges());
    }

    public function testAutoResetDisabledKeepsErrors(): void
    {
        $handler = $this->createHandler()->setAutoReset(false)->add('quantity', IntegerCell::class);

        $this->import($handler, ['abc'], new Item());
        $this->import($handler, ['3'], new Item());

        $this->assertCount(1, $handler->getErrors());
        $this->assertFalse($handler->resetErrors()->hasError());
    }

    public function testEvents(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class)
            ->add('quantity', IntegerCell::class);
        $events = [];
        $handler->addEventListener(Events::PRE_SET_VALUES, static function (PreSetValuesEvent $event) use (&$events): void {
            $events[] = 'pre_set_values';
        });
        $handler->addEventListener(Events::PRE_SET_VALUE, static function (PreSetValueEvent $event) use (&$events): void {
            $events[] = 'pre_set_value';
            if ('vis' === $event->getValue()) {
                $event->setValue('VIS');
            }
        });
        $cells = [];
        $handler->addEventListener(Events::POST_SET_VALUE, static function (PostSetValueEvent $event) use (&$events, &$cells, $handler): void {
            $events[] = 'post_set_value:'.var_export($event->getValue(), true);
            $cells[] = $event->getCellType()->getName();
            self::assertSame($handler, $event->getHandler());
        });
        $handler->addEventListener(Events::POST_SET_VALUES, static function (PostSetValuesEvent $event) use (&$events): void {
            $events[] = 'post_set_values';
        });

        $item = $this->import($handler, ['vis', 'abc'], new Item());

        $this->assertSame('VIS', $item->name);
        // the invalid quantity does not receive the value of the previous cell
        $this->assertSame([
            'pre_set_values',
            'pre_set_value',
            "post_set_value:'VIS'",
            'post_set_value:NULL',
            'post_set_values',
        ], $events);
        $this->assertSame(['name', 'quantity'], $cells);
    }

    public function testUseCalculatedValue(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['column' => 'A'])
            ->add('value', TextCell::class, ['column' => 'B', 'use_calculated_value' => false]);
        $sheet = $this->createSheet([['=1+1', '=2+2']]);

        $this->readRow($handler, $sheet);
        $this->assertSame(2, $handler->get('name')->getValue());
        $this->assertSame('=2+2', $handler->get('value')->getValue());

        $this->readRow($handler->setUseCalculatedValue(false), $sheet);
        $this->assertSame('=1+1', $handler->get('name')->getValue());
    }

    public function testExportHeaderAndColumns(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['label' => 'Nom', 'column_width' => 80, 'column_comment' => 'Nom du produit', 'column_comment_width' => 200])
            ->add('quantity', IntegerCell::class);
        $sheet = $this->createSheet();

        $handler->setSheetHeader($sheet)->setSheetColumnWidth($sheet)->setSheetHeaderComments($sheet);

        $this->assertSame('Nom', $sheet->getCell('A1')->getValue());
        $this->assertSame('quantity', $sheet->getCell('B1')->getValue());
        $this->assertEqualsWithDelta(80.0, $sheet->getColumnDimension('A')->getWidth('pt'), 1.0);
        $this->assertSame('Nom du produit', $sheet->getComment('A1')->getText()->getPlainText());
        $this->assertSame('200pt', $sheet->getComment('A1')->getWidth());
    }

    public function testExportRowStylesAndCallback(): void
    {
        $handler = $this->createHandler()->add('quantity', IntegerCell::class, [
            'cell_styles' => static fn (Item $item, ?int $value): array => ['font' => ['bold' => $value > 10]],
            'cell_callback' => static function (Cell $cell, Item $item): void {
                $cell->getStyle()->getFont()->setItalic(true);
            },
        ]);
        $item = new Item();
        $item->quantity = 12;

        $sheet = $this->export($handler, $item);

        $this->assertSame(12, $sheet->getCell('A1')->getValue());
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getItalic());
    }

    public function testExportGetterOptions(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['getter' => static fn (Item $item): string => strtoupper($item->name)])
            ->add('quantity', IntegerCell::class, ['getter' => false]);
        $item = new Item();
        $item->name = 'vis';
        $item->quantity = 3;

        $sheet = $this->export($handler, $item);

        $this->assertSame('VIS', $sheet->getCell('A1')->getValue());
        $this->assertNull($sheet->getCell('B1')->getValue());
    }

    public function testExportOnlyCurrentKey(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['column' => 'A', 'key' => 'parent'])
            ->add('name', TextCell::class, ['column' => 'B', 'key' => 'child']);
        $item = new Item();
        $item->name = 'Vis';

        $sheet = $this->export($handler, $item, 'child');

        $this->assertNull($sheet->getCell('A1')->getValue());
        $this->assertSame('Vis', $sheet->getCell('B1')->getValue());
    }

    public function testSortedColumnsAndIterator(): void
    {
        $handler = $this->createHandler()
            ->add('quantity', IntegerCell::class, ['column' => 'C'])
            ->add('name', TextCell::class, ['column' => 'A']);

        $this->assertSame(['name', 'quantity'], array_map(static fn ($type): string => $type->getName(), array_values($handler->getSortedColumns())));
        $this->assertSame(['quantity', 'name'], array_map(static fn ($type): string => $type->getName(), iterator_to_array($handler)));
    }
}
