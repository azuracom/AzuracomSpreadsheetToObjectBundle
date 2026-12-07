<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures;

/**
 * Plain object written by the handler (public properties, read and written by the PropertyAccessor).
 */
class Item
{
    public mixed $value = null;

    public ?string $name = null;

    public ?int $quantity = null;

    public ?int $price = null;

    /** @var string[] setter calls in order, to check the write order */
    public array $calls = [];
}
