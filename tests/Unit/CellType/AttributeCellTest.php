<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\Handler;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Product;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\ProductAttributeCell;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Sylius\Component\Attribute\AttributeType\CheckboxAttributeType;
use Sylius\Component\Attribute\AttributeType\IntegerAttributeType;
use Sylius\Component\Attribute\AttributeType\SelectAttributeType;
use Sylius\Component\Attribute\AttributeType\TextAttributeType;
use Sylius\Component\Attribute\Model\Attribute;
use Sylius\Component\Attribute\Model\AttributeValue;
use Sylius\Component\Resource\Factory\Factory;

class AttributeCellTest extends HandlerTestCase
{
    private function createAttribute(string $type, string $storageType, array $configuration = []): Attribute
    {
        $attribute = new Attribute();
        $attribute->setCode('attr');
        $attribute->setType($type);
        $attribute->setStorageType($storageType);
        $attribute->setConfiguration($configuration);

        return $attribute;
    }

    private function createAttributeHandler(Attribute $attribute, array $options = []): Handler
    {
        return $this->createCellHandler(
            ProductAttributeCell::class,
            ['attribute' => $attribute, ...$options],
            [new ProductAttributeCell(new Factory(AttributeValue::class))],
        );
    }

    private function addValue(Product $product, Attribute $attribute, mixed $value): AttributeValue
    {
        $attributeValue = new AttributeValue();
        $attributeValue->setAttribute($attribute);
        $attributeValue->setLocaleCode('fr_FR');
        $attributeValue->setValue($value);
        $product->addAttribute($attributeValue);

        return $attributeValue;
    }

    /**
     * @return iterable<string, array{string, string, mixed, mixed}>
     */
    public static function provideTypes(): iterable
    {
        yield 'text' => [TextAttributeType::TYPE, 'text', 'Rouge', 'Rouge'];
        yield 'integer' => [IntegerAttributeType::TYPE, 'integer', '12', 12];
        yield 'checkbox' => [CheckboxAttributeType::TYPE, 'boolean', 'yes', true];
    }

    #[DataProvider('provideTypes')]
    public function testReadsCellIntoNewAttributeValue(string $type, string $storageType, mixed $cellValue, mixed $expected): void
    {
        $attribute = $this->createAttribute($type, $storageType);
        $handler = $this->createAttributeHandler($attribute);

        $product = $this->import($handler, [$cellValue], new Product());

        $value = $product->getAttributeByCodeAndLocale('attr', 'fr_FR');
        $this->assertNotNull($value);
        $this->assertSame($expected, $value->getValue());
        $this->assertFalse($handler->hasError());
    }

    public function testUpdatesExistingAttributeValue(): void
    {
        $attribute = $this->createAttribute(TextAttributeType::TYPE, 'text');
        $product = new Product();
        $existing = $this->addValue($product, $attribute, 'Bleu');

        $this->import($this->createAttributeHandler($attribute), ['Rouge'], $product);

        $this->assertCount(1, $product->getAttributes());
        $this->assertSame($existing, $product->getAttributeByCodeAndLocale('attr', 'fr_FR'));
        $this->assertSame('Rouge', $existing->getValue());
    }

    public function testEmptyCellRemovesAttributeValue(): void
    {
        $attribute = $this->createAttribute(TextAttributeType::TYPE, 'text');
        $product = new Product();
        $this->addValue($product, $attribute, 'Bleu');

        $this->import($this->createAttributeHandler($attribute), [null], $product);

        $this->assertCount(0, $product->getAttributes());
    }

    public function testReadsSelectChoiceIntoKey(): void
    {
        $attribute = $this->createAttribute(SelectAttributeType::TYPE, 'json', [
            'multiple' => false,
            'choices' => ['k1' => ['fr_FR' => 'Rouge'], 'k2' => ['fr_FR' => 'Bleu']],
        ]);

        $product = $this->import($this->createAttributeHandler($attribute), ['bleu'], new Product());

        $this->assertSame(['k2'], $product->getAttributeByCodeAndLocale('attr', 'fr_FR')->getValue());
    }

    public function testUnknownSelectChoiceAddsError(): void
    {
        $attribute = $this->createAttribute(SelectAttributeType::TYPE, 'json', [
            'multiple' => false,
            'choices' => ['k1' => ['fr_FR' => 'Rouge']],
        ]);
        $handler = $this->createAttributeHandler($attribute);

        $this->import($handler, ['Vert'], new Product());

        $this->assertStringContainsString('Valeur "Vert" n\'est pas dans la liste prédéfinie: Rouge', $this->getErrorMessages($handler)[0]);
    }

    public function testCreatesUnknownSelectChoice(): void
    {
        $attribute = $this->createAttribute(SelectAttributeType::TYPE, 'json', ['multiple' => false, 'choices' => []]);
        $handler = $this->createAttributeHandler($attribute, ['create_choice_if_not_found' => true]);

        $product = $this->import($handler, ['Vert'], new Product());

        [$key] = $product->getAttributeByCodeAndLocale('attr', 'fr_FR')->getValue();
        $this->assertSame(['fr_FR' => 'Vert'], $attribute->getConfiguration()['choices'][$key]);
    }

    public function testWritesAttributeValue(): void
    {
        $attribute = $this->createAttribute(IntegerAttributeType::TYPE, 'integer');
        $product = new Product();
        $this->addValue($product, $attribute, 12);

        $sheet = $this->export($this->createAttributeHandler($attribute), $product);

        $this->assertSame(12, $sheet->getCell('A1')->getValue());
    }

    public function testWritesSelectChoiceLabels(): void
    {
        $attribute = $this->createAttribute(SelectAttributeType::TYPE, 'json', [
            'multiple' => true,
            'choices' => ['k1' => ['fr_FR' => 'Rouge'], 'k2' => ['fr_FR' => 'Bleu']],
        ]);
        $product = new Product();
        $this->addValue($product, $attribute, ['k1', 'k2']);

        $sheet = $this->export($this->createAttributeHandler($attribute), $product);

        $this->assertSame('Rouge,Bleu', $sheet->getCell('A1')->getValue());
    }
}
