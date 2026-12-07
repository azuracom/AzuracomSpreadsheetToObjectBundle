<?php

namespace Azuracom\SpreadsheetToObjectBundle\Event;

use Azuracom\SpreadsheetToObjectBundle\CellType\CellTypeInterface;
use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\HandlerInterface;

/**
 * Event dispatched for one cell during setDataValues(): handler and data (as SetValuesEvent), plus the cell and its value.
 */
class SetValueEvent extends SetValuesEvent
{
    public function __construct(
        HandlerInterface $handler,
        mixed $data,
        private CellTypeInterface $cellType,
        private mixed $value
    ) {
        parent::__construct($handler, $data);
    }

    /**
     * Get the value of CellType
     */
    public function getCellType(): CellTypeInterface
    {
        return $this->cellType;
    }

    /**
     * Get the value of value
     */
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * Set the value of value (PRE_SET_VALUE: replaces the value written on the data)
     *
     * @return  self
     */
    public function setValue(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }
}
