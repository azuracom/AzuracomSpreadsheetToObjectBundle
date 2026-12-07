<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Sylius\Component\Attribute\Model\AttributeSubjectInterface;
use Sylius\Component\Attribute\Model\AttributeValueInterface;

/**
 * Sylius attribute subject written by AttributeCell.
 */
class Product implements AttributeSubjectInterface
{
    /** @var Collection<int, AttributeValueInterface> */
    private Collection $attributes;

    public function __construct()
    {
        $this->attributes = new ArrayCollection();
    }

    public function getAttributes(): Collection
    {
        return $this->attributes;
    }

    public function getAttributesByLocale(string $localeCode, string $fallbackLocaleCode, ?string $baseLocaleCode = null): Collection
    {
        return $this->attributes->filter(static fn (AttributeValueInterface $value): bool => $value->getLocaleCode() === $localeCode);
    }

    public function addAttribute(AttributeValueInterface $attribute): void
    {
        $attribute->setSubject($this);
        $this->attributes->add($attribute);
    }

    public function removeAttribute(AttributeValueInterface $attribute): void
    {
        $this->attributes->removeElement($attribute);
    }

    public function hasAttribute(AttributeValueInterface $attribute): bool
    {
        return $this->attributes->contains($attribute);
    }

    public function hasAttributeByCodeAndLocale(string $attributeCode, ?string $localeCode = null): bool
    {
        return null !== $this->getAttributeByCodeAndLocale($attributeCode, $localeCode);
    }

    public function getAttributeByCodeAndLocale(string $attributeCode, ?string $localeCode = null): ?AttributeValueInterface
    {
        foreach ($this->attributes as $value) {
            if ($value->getAttribute()->getCode() === $attributeCode && $value->getLocaleCode() === $localeCode) {
                return $value;
            }
        }

        return null;
    }
}
