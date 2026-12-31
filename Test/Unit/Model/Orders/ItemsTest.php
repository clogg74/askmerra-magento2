<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Catalog\OrderedProducts;
use AskMerra\Connector\Model\Catalog\TextCleaner;
use AskMerra\Connector\Model\Orders\FieldText;
use AskMerra\Connector\Model\Orders\Items;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use PHPUnit\Framework\TestCase;

class ItemsTest extends TestCase
{
    /** Control and invisible characters could hide or turn around what the chat shows. */
    public function testNamesWithoutControlAndInvisibleCharacters(): void
    {
        $items = $this->items([
            ['order_id' => '1', 'product_id' => '5', 'sku' => 'S-5', 'name' => "\u{202E}Shirt\u{200B}\tblue\n", 'qty_ordered' => '1.0000', 'product_options' => null],
            ['order_id' => '1', 'product_id' => '6', 'sku' => 'MUG-6', 'name' => "\u{200B}\u{0007}", 'qty_ordered' => '2.0000', 'product_options' => null],
            ['order_id' => '2', 'product_id' => '0', 'sku' => 'GONE', 'name' => 'Mug &amp; <b>spoon</b>', 'qty_ordered' => '1.0000', 'product_options' => null],
        ])->get([1, 2], 1);

        $names = array_map(
            static fn (array $order) => array_map(static fn ($item) => $item->getName(), $order['items']),
            $items
        );

        // Without a name left, the SKU.
        self::assertSame([1 => ['Shirt blue', 'MUG-6'], 2 => ['Mug & spoon']], $names);
        self::assertSame(['5', '6'], array_map(static fn ($item) => $item->getExternalId(), $items[1]['items']));
        self::assertNull($items[2]['items'][0]->getExternalId());
    }

    private function items(array $rows): Items
    {
        $select = $this->createStub(Select::class);

        foreach (['from', 'where', 'order'] as $method) {
            $select->method($method)->willReturnSelf();
        }

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn($rows);
        $connection->method('getCheckSql')->willReturn('NULL');
        $orderResource = $this->createStub(OrderResource::class);
        $orderResource->method('getConnection')->willReturn($connection);
        $orderResource->method('getTable')->willReturnArgument(0);
        $orderedProducts = $this->createStub(OrderedProducts::class);
        $orderedProducts->method('identify')->willReturnCallback(static fn (array $lines) => array_map(
            static fn (array $line) => [
                'product_id' => $line['product_id'],
                'external_id' => $line['product_id'] > 0 ? (string) $line['product_id'] : '',
            ],
            $lines
        ));

        return new Items($orderedProducts, $orderResource, new FieldText(new TextCleaner()));
    }
}
