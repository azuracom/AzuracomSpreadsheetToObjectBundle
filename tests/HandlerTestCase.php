<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests;

use Azuracom\SpreadsheetToObjectBundle\CellType\BooleanCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\CellType;
use Azuracom\SpreadsheetToObjectBundle\CellType\CellTypeInterface;
use Azuracom\SpreadsheetToObjectBundle\CellType\ChoiceCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\CollectionCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\DateTimeCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\DecimalCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\EnumCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\ExcelDateTimeCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\IntegerCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\MoneyCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\PercentCell;
use Azuracom\SpreadsheetToObjectBundle\CellType\TextCell;
use Azuracom\SpreadsheetToObjectBundle\Error\Error;
use Azuracom\SpreadsheetToObjectBundle\Registry\CellTypeRegistry;
use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\Handler;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Validation;

/**
 * Builds a real Handler (registry, validator, dispatcher, translator with the bundle's french messages) and reads or
 * writes in-memory worksheets, the way an import or an export does.
 */
abstract class HandlerTestCase extends TestCase
{
    protected EventDispatcher $dispatcher;

    /**
     * @param CellTypeInterface[] $extraCells cells needing services (EntityCell, AttributeCell), added to the registry
     */
    protected function createHandler(array $extraCells = []): Handler
    {
        $cells = [
            new CellType(),
            new TextCell(),
            new IntegerCell(),
            new DecimalCell(),
            new MoneyCell(),
            new PercentCell(),
            new BooleanCell(),
            new ChoiceCell(),
            new DateTimeCell(),
            new ExcelDateTimeCell(),
            new EnumCell(),
            new CollectionCell(),
            ...$extraCells,
        ];

        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__.'/../translations/messages.fr.yaml', 'fr');

        $this->dispatcher = new EventDispatcher();

        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        return new Handler(new CellTypeRegistry($cells), $validator, $this->dispatcher, $translator);
    }

    /**
     * Handler with one cell named "value", in column A.
     *
     * @param class-string<CellTypeInterface> $type
     * @param CellTypeInterface[]             $extraCells
     */
    protected function createCellHandler(string $type, array $options = [], array $extraCells = []): Handler
    {
        return $this->createHandler($extraCells)->add('value', $type, ['column' => 'A', ...$options]);
    }

    /**
     * @param array<int, array<int, mixed>> $rows rows of cells, from A1 (null = empty cell)
     */
    protected function createSheet(array $rows = []): Worksheet
    {
        $sheet = (new Spreadsheet())->getActiveSheet();
        if ($rows) {
            $sheet->fromArray($rows, null, 'A1', true);
        }

        return $sheet;
    }

    /**
     * Reads one row of the sheet into the handler cells (Handler::setValues()).
     */
    protected function readRow(Handler $handler, Worksheet $sheet, int $rowNumber = 1, string|array|null $keys = null): Handler
    {
        return $handler->setValues($sheet->getRowIterator($rowNumber, $rowNumber)->current(), $keys);
    }

    /**
     * Import: reads a one row file and writes its values on the object.
     *
     * @param array<int, mixed> $row cells of the row, from column A
     */
    protected function import(Handler $handler, array $row, object $data, ?string $key = null): object
    {
        $this->readRow($handler, $this->createSheet([$row]), 1, $key);
        $handler->setDataValues($data, null, $key);

        return $data;
    }

    /**
     * Export: writes the object values in the first row of a new sheet.
     */
    protected function export(Handler $handler, object $data, ?string $key = null): Worksheet
    {
        $sheet = $this->createSheet();
        $handler->setSheetRowContent($sheet, $data, 1, $key);

        return $sheet;
    }

    /**
     * @return string[]
     */
    protected function getErrorMessages(Handler $handler): array
    {
        return array_map(static fn (Error $error): string => $error->getMessage(), $handler->getErrors());
    }
}
