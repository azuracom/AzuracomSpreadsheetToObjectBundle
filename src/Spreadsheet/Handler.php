<?php

namespace Azuracom\SpreadsheetToObjectBundle\Spreadsheet;

use Azuracom\SpreadsheetToObjectBundle\CellType\CellType;
use Azuracom\SpreadsheetToObjectBundle\CellType\CellTypeInterface;
use Azuracom\SpreadsheetToObjectBundle\Error\Error;
use Azuracom\SpreadsheetToObjectBundle\Event\Events;
use Azuracom\SpreadsheetToObjectBundle\Event\PostSetValueEvent;
use Azuracom\SpreadsheetToObjectBundle\Event\PostSetValuesEvent;
use Azuracom\SpreadsheetToObjectBundle\Event\PreSetValueEvent;
use Azuracom\SpreadsheetToObjectBundle\Event\PreSetValuesEvent;
use Azuracom\SpreadsheetToObjectBundle\Registry\CellTypeRegistry;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Row;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Contracts\Translation\TranslatorInterface;

class Handler implements \Iterator, HandlerInterface
{
    const NOT_EDITABLE_CODE = 13;

    /** @var  CellTypeInterface[] */
    protected array $cellTypes = [];


    protected int $lastColumnIndex = 0;

    protected int $position = 0;

    protected int $currentRow = 0;

    protected string $currentKey = 'default';

    protected bool $trackChanges = false;

    protected bool $useCalculatedValue = true;

    protected bool $autoReset = true;

    protected bool $atomic = false;

    /** @var Error[] */
    protected array $errors = [];

    protected array $changes = [];

    public function __construct(
        protected CellTypeRegistry $registry,
        protected ValidatorInterface $validator,
        protected EventDispatcherInterface $dispatcher,
        protected TranslatorInterface $translator
    ) {
    }

    public function add(string $name, ?string $type = null, array $options = []): static
    {
        $type = $type == null ? CellType::class : $type;

        /** @var CellTypeInterface */
        $child = clone $this->registry->getType($type);
        $child->setOwner($this);
        $child->init($name, $options);

        $this->cellTypes[] = $child;

        return $this;
    }

    public function remove(string $name, ?string $key = null): static
    {
        $key = $key ?? $this->getCurrentKey();
        foreach ($this->cellTypes as $index => $child) {
            if ($child->getName() === $name && $child->getOption('key') === $key) {
                unset($this->cellTypes[$index]);
                break;
            }
        }

        return $this;
    }   

    public function getDefaultColumn(): string
    {
        $column = self::int2ExcelColumn($this->lastColumnIndex);
        $this->lastColumnIndex++;

        return $column;
    }

    public function addEventListener(string $eventName, callable $listener, int $priority = 0): static
    {
        $this->dispatcher->addListener($eventName, $listener, $priority);

        return $this;
    }

    public function setValues(Row|Worksheet $worksheetOrRow, string|array|null $keys = null): static
    {
        if (!$worksheetOrRow instanceof Row && !$worksheetOrRow instanceof Worksheet) {
            throw new \Exception(sprintf("Param worksheetOrRow should be instance of %s or %s", Row::class, Worksheet::class));
        }

        if ($worksheetOrRow instanceof Row) {
            $this->currentRow = $worksheetOrRow->getRowIndex();
            /** @var Worksheet */
            $worksheet = $worksheetOrRow->getWorksheet();
        } else {
            /** @var Worksheet */
            $worksheet = $worksheetOrRow;
        }

        $keys = is_string($keys) ? [$keys] : $keys;

        foreach ($this->cellTypes as $type) {
            if (is_array($keys) && !in_array($type->getOption('key'), $keys)) {
                continue;
            }

            $useCalculatedValue = $type->getOption('use_calculated_value') !== null ? 
                $type->getOption('use_calculated_value') : 
                $this->useCalculatedValue;

            $coordinate = $type->getColumn() . $this->getTypeRow($type);
            $cell = $worksheet->getCell($coordinate);
            $type->resetValues();
            $type->setValue($useCalculatedValue ? $cell->getCalculatedValue() : $cell->getValue());
        }

        return $this;
    }

    public function getTypeRow(CellTypeInterface $type): int
    {
        return $type->getOption('row') ? $type->getOption('row') : $this->currentRow;
    }


    public function setSheetHeader(Worksheet $sheet, int $rowNumber = 1): static
    {
        foreach ($this->cellTypes as $type) {
            $sheet->setCellValue($type->getColumn() . $rowNumber,  $this->translator->trans($type->getLabel()));
        }

        return $this;
    }

    public function setSheetHeaderComments(Worksheet $sheet, int $rowNumber = 1): static
    {
        foreach ($this->cellTypes as $type) {
            if ($comment = $type->getOption('column_comment')) {
                $sheet->getComment($type->getColumn() . $rowNumber)->getText()->createText($comment);
            }

            if (($width = $type->getOption('column_comment_width')) !== null) {
                $sheet->getComment($type->getColumn() . $rowNumber)->setWidth($width . 'pt');
            }
        }

        return $this;
    }

    public function setSheetColumnWidth(Worksheet $sheet): static
    {
        foreach ($this->cellTypes as $type) {
            if ($width = $type->getOption('column_width')) {
                $sheet->getColumnDimension($type->getColumn())->setWidth($width, 'pt');
            }
        }

        return $this;
    }

    public function setSheetRowContent(Worksheet $sheet, mixed $data, ?int $rowNumber = null, ?string $key = null): static
    {
        if ($rowNumber) {
            $this->currentRow = $rowNumber;
        }

        $key = $key ?? $this->getCurrentKey();

        foreach ($this->cellTypes as $type) {
            if (!$type->isDataMapped($data, $key)) {
                continue;
            }

            $coordinates = $type->getColumn() . $this->getTypeRow($type);
            $type->resetValues();
            $value = $type->getDataValue($data);
            $cell = $sheet->getCell($coordinates);
            $cell->setValue($value);

            if ($styles = $type->getOption('cell_styles')) {
                $styles = is_callable($styles) ? $styles($data, $value, $type) : $styles;
                $cell->getStyle()->applyFromArray($styles);
            }

            if ($cb = $type->getOption('cell_callback')) {
                $cb($cell, $data, $type);
            }
        }

        return $this;
    }

    public static function int2ExcelColumn(int $num): string
    {
        $numeric = $num % 26;
        $letter = chr(65 + $numeric);
        $num2 = intval($num / 26);
        if ($num2 > 0) {
            return self::int2ExcelColumn($num2 - 1) . $letter;
        } else {
            return $letter;
        }
    }


    public function get(string $name, ?string $key = null): ?CellTypeInterface
    {
        $key = $key ?? $this->getCurrentKey();
        foreach ($this->cellTypes as $child) {
            if ($name === $child->getName() && $child->getOption('key') === $key) {
                return $child;
            }
        }

        return null;
    }

    public function setDataValues(mixed &$data, ?array $validationGroups = null, ?string $key = null): static
    {
        $key = $key ?? $this->getCurrentKey();
        if ($this->autoReset) {
            $this->resetChanges();
            $this->resetErrors();
        }

        if ($this->dispatcher->hasListeners(Events::PRE_SET_VALUES)) {
            $event = new PreSetValuesEvent($this, $data);
            $this->dispatcher->dispatch($event, Events::PRE_SET_VALUES);
            $data = $event->getData();
        }

        //only cells mapped to the current data object with a setter, highest priority first
        $types = array_filter(
            $this->getCellTypesByPriority(),
            fn (CellTypeInterface $type): bool => $type->isDataMapped($data, $key) && $type->getOption('setter') !== false
        );

        if ($this->atomic) {
            //atomic mode: nothing is written if any cell has an error, post set values and object validation are skipped
            if (!$this->setAtomicDataValues($data, $types)) {
                return $this;
            }
        } else {
            foreach ($types as $type) {
                $prepared = $this->prepareDataValue($data, $type);
                if ($prepared['write']) {
                    $changeLabel = $this->trackChanges ? $this->getChangeLabel($data, $type) : null;
                    if ($this->writeDataValue($data, $type, $prepared['new'])) {
                        //reset old value
                        if (!$prepared['valid']) {
                            $this->writeDataValue($data, $type, $prepared['old']);
                        } elseif ($this->trackChanges) {
                            $this->changes[$type->getLabel()] = $changeLabel;
                        }
                    }
                }

                $this->dispatchPostSetValue($data, $type, $prepared['new']);
            }
        }

        if ($this->dispatcher->hasListeners(Events::POST_SET_VALUES)) {
            $event = new PostSetValuesEvent($this, $data);
            $this->dispatcher->dispatch($event, Events::POST_SET_VALUES);
            $data = $event->getData();
        }

        //revalidate full object
        $dataErrors = $this->validator->validate($data, null, $validationGroups);
        foreach ($dataErrors as $error) {
            //try to retrieve column using the propertyPath
            $name =  $error->getPropertyPath();
            $message = null;
            $column = null;
            $row = $this->currentRow;

            foreach ($this->cellTypes as $type) {
                $errorMatchPath = $type->getOption('error_match_path');
                if (
                    ($type->getName() == $name || ($errorMatchPath && preg_match("#$errorMatchPath#", $name))) &&
                    $type->isDataMapped($data, $key)
                ) {
                    $row = $this->getTypeRow($type);
                    $column = $type->getColumn();
                    $columnLabel = $type->getOption('label');

                    $message = $this->translator->trans("azuracom_spreadsheet_to_object.row_handler.error_at_column", [
                        '%row%' => $row,
                        '%column%' => $column,
                        '%column_label%' => $columnLabel,
                        '%error%' =>  $error->getMessage()
                    ]);
                    break;
                }
            }
            if (!$message) {
                $message = $this->translator->trans("azuracom_spreadsheet_to_object.row_handler.error_at_property", [
                    '%row%' => $row,
                    '%property%' => $name,
                    '%error%' =>  $error->getMessage()
                ]);
            }

            $this->errors[] = new Error($message, $error->getCode(), $row, $column);
        }

        return $this;
    }

    /**
     * Two phases write: every cell is read and validated first, then values are written only if no cell has an error.
     *
     * Old values are all read before the first write: a setter with side effects on another cell (e.g. a product
     * setter that also sets a name) does not change what the other cell compares to. Use the "priority" option to
     * order the writes, and "has_changed_callback" to force a write.
     *
     * A setter that throws during the write phase (e.g. a type error) is reported as an error, but the values written
     * before it stay written: atomicity covers what can be checked before writing.
     *
     * @param CellTypeInterface[] $types mapped cells, sorted by priority
     *
     * @return bool false if a cell has an error (data left untouched)
     */
    protected function setAtomicDataValues(mixed &$data, array $types): bool
    {
        $errorCount = count($this->errors);

        $preparedValues = [];
        foreach ($types as $type) {
            $preparedValues[] = [$type, $this->prepareDataValue($data, $type)];
        }

        if (count($this->errors) > $errorCount) {
            return false;
        }

        foreach ($preparedValues as [$type, $prepared]) {
            if ($prepared['write']) {
                $changeLabel = $this->trackChanges ? $this->getChangeLabel($data, $type) : null;
                if ($this->writeDataValue($data, $type, $prepared['new']) && $this->trackChanges) {
                    $this->changes[$type->getLabel()] = $changeLabel;
                }
            }

            $this->dispatchPostSetValue($data, $type, $prepared['new']);
        }

        return true;
    }

    /**
     * Reads, transforms and validates the value of one cell, without writing it. Errors are added to the handler.
     *
     * @return array{new: mixed, old: mixed, write: bool, valid: bool} write: value must be written,
     *                                                                   valid: no constraint error on the value
     */
    protected function prepareDataValue(mixed $data, CellTypeInterface $type): array
    {
        $column = $type->getColumn();
        $columnLabel = $type->getOption('label');
        $labelTranslationDomain = $type->getOption('label_translation_domain');
        $row = $this->getTypeRow($type);
        $newValue = null;
        $oldValue = null;

        //try to catch transformer exception
        try {
            $newValue = $type->getValue();
            if ($this->dispatcher->hasListeners(Events::PRE_SET_VALUE)) {
                $event = new PreSetValueEvent($this, $data, $type, $newValue);
                $this->dispatcher->dispatch($event, Events::PRE_SET_VALUE);
                $newValue = $event->getValue();
            }

            $oldValue = $type->getDataValue($data, false);
            $constraints = $type->getOption('constraints', []);

            if (
                !$type->hasChanged($newValue, $oldValue) &&
                // if any constraints check the value even if not changes to ensure data from file is valid (e.g.: if notBlankConstraint , initial value is null new value is null, but value is not valid because notBlank)
                empty($constraints)
            ) {
                return ['new' => $newValue, 'old' => $oldValue, 'write' => false, 'valid' => true];
            }

            //validate conf contraints
            $valueErrors = $this->validator->validate($newValue, $constraints);
            foreach ($valueErrors as $error) {
                $message = $this->translator->trans("azuracom_spreadsheet_to_object.row_handler.error_at_column", [
                    '%row%' => $row,
                    '%column%' => $column,
                    '%column_label%' => $labelTranslationDomain ? $this->translator->trans($columnLabel, [], $labelTranslationDomain) : $columnLabel,
                    '%error%' => $error->getMessage()
                ]);

                $this->errors[] = new Error($message, $error->getCode(), $row, $column);
            }

            if ($type->dataCanBeUpdated($data, $newValue, $oldValue)) {
                return ['new' => $newValue, 'old' => $oldValue, 'write' => true, 'valid' => count($valueErrors) === 0];
            }

            if ($type->getOption('allow_update_error')) {
                $message = $this->translator->trans("azuracom_spreadsheet_to_object.row_handler.value_not_editable", [
                    '%row%' => $row,
                    '%column%' => $column,
                    '%column_label%' => $columnLabel,
                ]);

                $this->errors[] = new Error($message, self::NOT_EDITABLE_CODE, $row, $column);
            }

            return ['new' => $newValue, 'old' => $oldValue, 'write' => false, 'valid' => count($valueErrors) === 0];
        } catch (\Exception $e) {
            $this->addExceptionError($type, $e);

            return ['new' => $newValue, 'old' => $oldValue, 'write' => false, 'valid' => false];
        }
    }

    /**
     * Calls the setter of the cell; an exception (e.g. type error converted by the PropertyAccessor) becomes an error.
     *
     * @return bool false if the setter failed
     */
    protected function writeDataValue(mixed &$data, CellTypeInterface $type, mixed $value): bool
    {
        try {
            $type->setDataValue($data, $value);

            return true;
        } catch (\Exception $e) {
            $this->addExceptionError($type, $e);

            return false;
        }
    }

    protected function addExceptionError(CellTypeInterface $type, \Exception $e): void
    {
        $row = $this->getTypeRow($type);
        $column = $type->getColumn();

        //transformation exception try to translate error
        $error = $e instanceof TransformationFailedException ?
            $this->translator->trans($e->getMessage(), $e->getInvalidMessageParameters()) :
            $e->getMessage();

        $message = $this->translator->trans("azuracom_spreadsheet_to_object.row_handler.error_at_column", [
            '%row%' => $row,
            '%column%' => $column,
            '%column_label%' => $type->getOption('label'),
            '%error%' => $error
        ]);

        $this->errors[] = new Error($message, $type->getOption('transformation_error_code'), $row, $column);
    }

    /**
     * Change label for trackChanges, to call before the value is written: "'old value' => 'value in file'".
     */
    protected function getChangeLabel(mixed $data, CellTypeInterface $type): string
    {
        try {
            $oldStringValue = $type->getDataValue($data, true);
        } catch (\Exception) {
            //the change label must never block the write
            $oldStringValue = '';
        }
        $newStringValue = $type->getValue(null);

        return "'$oldStringValue' => '$newStringValue'";
    }

    protected function dispatchPostSetValue(mixed $data, CellTypeInterface $type, mixed $newValue): void
    {
        if ($this->dispatcher->hasListeners(Events::POST_SET_VALUE)) {
            $event = new PostSetValueEvent($this, $data, $type, $newValue);
            $this->dispatcher->dispatch($event, Events::POST_SET_VALUE);
        }
    }

    /**
     * Cells sorted by "priority" option, highest first (same convention as Symfony event listeners). Cells with the
     * same priority keep their declaration order.
     *
     * @return CellTypeInterface[]
     */
    public function getCellTypesByPriority(): array
    {
        $types = array_values($this->cellTypes);
        usort(
            $types,
            static fn (CellTypeInterface $a, CellTypeInterface $b): int => $b->getOption('priority', 0) <=> $a->getOption('priority', 0)
        );

        return $types;
    }

    public function getCellTypes(): array
    {
        return $this->cellTypes;
    }

    //iterator stuff
    public function rewind(): void
    {
        $this->position = 0;
    }

    public function current(): mixed
    {
        return $this->cellTypes[$this->position];
    }

    public function key(): mixed
    {
        return $this->position;
    }

    public function next(): void
    {
        ++$this->position;
    }

    public function valid(): bool
    {
        return isset($this->cellTypes[$this->position]);
    }

    /**
     * Get the value of currentKey
     */
    public function getCurrentKey(): string
    {
        return $this->currentKey;
    }

    /**
     * Set the value of currentKey
     *
     * @return  self
     */
    public function setCurrentKey(string $currentKey): static
    {
        $this->currentKey = $currentKey;

        return $this;
    }

    /**
     * @return Error[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get the value of changes
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    public function hasError(): bool
    {
        return count($this->errors) > 0;
    }

    public function hasChanged(): bool
    {
        return count($this->changes) > 0;
    }

    public function hasKey(string|int $key): bool
    {
        foreach ($this->cellTypes as $type) {
            if ($type->getOption('key') === $key) {
                return true;
            }
        }

        return false;
    }


    /**
     * Get the value of trackChanges
     */
    public function getTrackChanges(): bool
    {
        return $this->trackChanges;
    }

    /**
     * Set the value of trackChanges
     *
     * @return  self
     */
    public function setTrackChanges(bool $trackChanges): static
    {
        $this->trackChanges = $trackChanges;

        return $this;
    }


    public function resetChanges(): static
    {
        $this->changes = [];

        return $this;
    }

    public function resetErrors(): static
    {
        $this->errors = [];

        return $this;
    }

    /**
     * Get the value of autoReset
     */
    public function getAutoReset(): bool
    {
        return $this->autoReset;
    }

    /**
     * Set the value of autoReset
     *
     * @return  self
     */
    public function setAutoReset(bool $autoReset): static
    {
        $this->autoReset = $autoReset;

        return $this;
    }

    /**
     * Get the value of atomic
     */
    public function getAtomic(): bool
    {
        return $this->atomic;
    }

    /**
     * Atomic mode: setDataValues() writes nothing if any cell has an error (transformation, cell constraint,
     * not editable value)
     *
     * @return  self
     */
    public function setAtomic(bool $atomic): static
    {
        $this->atomic = $atomic;

        return $this;
    }

    public function getLastColumn(): ?string
    {
        $column = null;
        $maxValue = 0;
        foreach ($this->cellTypes as $CellType) {
            $value = Coordinate::columnIndexFromString($CellType->getColumn());
            if ($value > $maxValue) {
                $maxValue = $value;
                $column = $CellType->getColumn();
            }
        }

        return $column;
    }

    public function getSortedColumns(): array
    {
        $columns = [];
        foreach ($this->cellTypes as $CellType) {
            $index = Coordinate::columnIndexFromString($CellType->getColumn());
            $columns[$index] = $CellType;
        }

        ksort($columns);

        return $columns;
    }

    public function getUseCalculatedValue(): bool
    {
        return $this->useCalculatedValue;
    }

    public function setUseCalculatedValue(bool $useCalculatedValue): static
    {
        $this->useCalculatedValue = $useCalculatedValue;

        return $this;
    }
}
