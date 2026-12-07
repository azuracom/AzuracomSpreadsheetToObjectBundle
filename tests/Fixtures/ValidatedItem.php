<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Object with its own constraints, validated after all cells are written.
 */
class ValidatedItem
{
    #[Assert\Positive]
    public ?int $quantity = null;

    /** @var array<string, string> */
    #[Assert\All([new Assert\NotBlank()])]
    public array $translations = [];
}
