<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures;

use Azuracom\SpreadsheetToObjectBundle\CellType\AttributeCell;
use Sylius\Component\Resource\Factory\FactoryInterface;

/**
 * AttributeCell is abstract: an application extends it with its attribute value factory and locale.
 */
class ProductAttributeCell extends AttributeCell
{
    public function __construct(FactoryInterface $factory, string $locale = 'fr_FR')
    {
        $this->factory = $factory;
        $this->locale = $locale;
    }
}
