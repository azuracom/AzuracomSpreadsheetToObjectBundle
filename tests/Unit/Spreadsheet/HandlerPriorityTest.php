<?php

namespace Azuracom\SpreadsheetToObjectBundle\Tests\Unit\Spreadsheet;

use Azuracom\SpreadsheetToObjectBundle\CellType\TextCell;
use Azuracom\SpreadsheetToObjectBundle\Spreadsheet\Handler;
use Azuracom\SpreadsheetToObjectBundle\Tests\Fixtures\Item;
use Azuracom\SpreadsheetToObjectBundle\Tests\HandlerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

/**
 * "priority" option: order of the writes in setDataValues(), highest first.
 */
class HandlerPriorityTest extends HandlerTestCase
{
    private function addRecordingCell(Handler $handler, string $name, ?int $priority = null): Handler
    {
        return $handler->add($name, TextCell::class, [
            'getter' => false,
            'setter' => static function (Item $item) use ($name): void {
                $item->calls[] = $name;
            },
            ...(null === $priority ? [] : ['priority' => $priority]),
        ]);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideModes(): iterable
    {
        yield 'default mode' => [false];
        yield 'atomic mode' => [true];
    }

    #[DataProvider('provideModes')]
    public function testWritesHighestPriorityFirst(bool $atomic): void
    {
        $handler = $this->createHandler()->setAtomic($atomic);
        $this->addRecordingCell($handler, 'quantity', -10);
        $this->addRecordingCell($handler, 'name');
        $this->addRecordingCell($handler, 'product', 10);
        $this->addRecordingCell($handler, 'price');

        $item = $this->import($handler, ['1', 'a', 'b', '2'], new Item());

        $this->assertSame(['product', 'name', 'price', 'quantity'], $item->calls);
    }

    public function testDefaultPriorityKeepsDeclarationOrder(): void
    {
        $handler = $this->createHandler();
        foreach (['c', 'a', 'b'] as $name) {
            $this->addRecordingCell($handler, $name);
        }

        $item = $this->import($handler, ['1', '2', '3'], new Item());

        $this->assertSame(['c', 'a', 'b'], $item->calls);
        $this->assertSame(0, $handler->get('a')->getOption('priority'));
    }

    public function testPriorityDoesNotChangeColumnsNorExportOrder(): void
    {
        $handler = $this->createHandler()
            ->add('name', TextCell::class, ['priority' => -10])
            ->add('value', TextCell::class, ['priority' => 10]);

        $this->assertSame('A', $handler->get('name')->getColumn());
        $this->assertSame(['name', 'value'], array_map(static fn ($type): string => $type->getName(), $handler->getCellTypes()));
        $this->assertSame(['value', 'name'], array_map(static fn ($type): string => $type->getName(), $handler->getCellTypesByPriority()));
    }

    public function testPriorityMustBeAnInteger(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->createHandler()->add('name', TextCell::class, ['priority' => 'high']);
    }
}
