<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures;

/**
 * Entity found by EntityCell from its code.
 */
class Category
{
    public function __construct(
        private ?int $id = null,
        private ?string $code = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): void
    {
        $this->code = $code;
    }
}
