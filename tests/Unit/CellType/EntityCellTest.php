<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\CellType;

use Azuracom\SpreadsheetToObjectBundle\CellType\EntityCell;
use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\Handler;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Category;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\Stub;

class EntityCellTest extends HandlerTestCase
{
    private EntityRepository&Stub $repository;
    /** @var list<object> */
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->repository = $this->createStub(EntityRepository::class);
        $this->repository->method('findAll')->willReturn([new Category(1, 'cat-1'), new Category(2, 'cat-2')]);
        $this->repository->method('getClassName')->willReturn(Category::class);
    }

    private function createEntityHandler(array $options = []): Handler
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($this->repository);
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        return $this->createCellHandler(EntityCell::class, ['class' => Category::class, 'property' => 'code', ...$options], [new EntityCell($em)]);
    }

    public function testReadsCodeIntoEntityIgnoringCaseAndSpaces(): void
    {
        $handler = $this->createEntityHandler();

        $item = $this->import($handler, [' CAT-2 '], new Item());

        $this->assertInstanceOf(Category::class, $item->value);
        $this->assertSame(2, $item->value->getId());
        $this->assertFalse($handler->hasError());
    }

    public function testFindCallback(): void
    {
        $category = new Category(3, 'cat-3');
        $handler = $this->createEntityHandler([
            'find_callback' => static fn (string $value): ?Category => 'cat-3' === $value ? $category : null,
        ]);

        $this->assertSame($category, $this->import($handler, ['cat-3'], new Item())->value);
    }

    public function testUnknownCodeAddsError(): void
    {
        $handler = $this->createEntityHandler();

        $this->import($handler, ['cat-9'], new Item());

        $this->assertStringContainsString('Valeur "cat-9" introuvable', $this->getErrorMessages($handler)[0]);
    }

    public function testCreateIfNotFound(): void
    {
        $handler = $this->createEntityHandler(['create_if_not_found' => true]);

        $first = $this->import($handler, ['cat-9'], new Item())->value;
        $second = $this->import($handler, ['CAT-9'], new Item())->value;

        $this->assertFalse($handler->hasError());
        $this->assertInstanceOf(Category::class, $first);
        $this->assertSame('cat-9', $first->getCode());
        // created and persisted once, then found like the existing entities
        $this->assertSame($first, $second);
        $this->assertSame([$first], $this->persisted);
    }

    public function testCreateCallback(): void
    {
        $handler = $this->createEntityHandler([
            'property' => static fn (Category $category): string => $category->getCode(),
            'create_if_not_found' => true,
            'create_callback' => static function (Category $category, string $value): bool {
                $category->setCode('new-'.$value);

                return 'refused' !== $value;
            },
        ]);

        $this->assertSame('new-cat-9', $this->import($handler, ['cat-9'], new Item())->value->getCode());

        $this->import($handler, ['refused'], new Item());
        $this->assertStringContainsString('Valeur "refused" introuvable', $this->getErrorMessages($handler)[0]);
        $this->assertCount(1, $this->persisted);
    }

    public function testWritesEntityProperty(): void
    {
        $item = new Item();
        $item->value = new Category(1, 'cat-1');

        $sheet = $this->export($this->createEntityHandler(), $item);

        $this->assertSame('cat-1', $sheet->getCell('A1')->getValue());
    }

    public function testCallableProperty(): void
    {
        $item = new Item();
        $item->value = new Category(1, 'cat-1');

        $sheet = $this->export($this->createEntityHandler(['property' => static fn (Category $category): string => strtoupper($category->getCode())]), $item);

        $this->assertSame('CAT-1', $sheet->getCell('A1')->getValue());
    }

    public function testComparesIds(): void
    {
        $cell = $this->createEntityHandler()->get('value');

        $this->assertFalse($cell->hasChanged(new Category(1, 'a'), new Category(1, 'b')));
        $this->assertTrue($cell->hasChanged(new Category(1, 'a'), new Category(2, 'a')));
    }
}
