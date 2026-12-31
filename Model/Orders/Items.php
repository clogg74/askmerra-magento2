<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Api\Data\CustomerOrderItemInterface;
use AskMerra\Connector\Model\Catalog\OrderedProducts;
use AskMerra\Connector\Model\Orders\Data\CustomerOrderItem;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/** The products of orders, as the chat lists them. */
class Items
{
    /** AskMerra keeps as many per order; the others are only counted. */
    private const MAX_PER_ORDER = 20;

    private const MAX_NAME = 200;

    public function __construct(
        private readonly OrderedProducts $orderedProducts,
        private readonly OrderResource $orderResource,
        private readonly FieldText $text
    ) {
    }

    /**
     * @param int[] $orderIds
     * @return array<int, array{items: CustomerOrderItemInterface[], more: int}> by order id
     */
    public function get(array $orderIds, int $storeId): array
    {
        $lines = [];
        $result = [];

        foreach ($this->loadLines($orderIds) as $row) {
            $orderId = (int) $row['order_id'];
            $result[$orderId] ??= ['items' => [], 'more' => 0];

            if (count($lines[$orderId] ?? []) < self::MAX_PER_ORDER) {
                $lines[$orderId][] = $row;
            } else {
                $result[$orderId]['more']++;
            }
        }

        foreach ($this->build($lines, $storeId) as [$orderId, $item]) {
            $result[$orderId]['items'][] = $item;
        }

        return $result;
    }

    /**
     * The lines a customer sees (not a configurable's or bundle's hidden parts) of all the orders at
     * once.
     */
    private function loadLines(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }

        $connection = $this->orderResource->getConnection();
        $select = $connection->select()
            ->from($this->orderResource->getTable('sales_order_item'), [
                'order_id',
                'product_id',
                'sku',
                'name',
                'qty_ordered',
                // Needed only to tell which grouped product a line came from. They also hold what the
                // customer typed into custom options, so the other lines' stay in the database.
                'product_options' => $connection->getCheckSql('product_type = \'grouped\'', 'product_options', 'NULL'),
            ])
            ->where('order_id IN (?)', $orderIds, \Zend_Db::INT_TYPE)
            ->where('parent_item_id IS NULL')
            ->where('qty_ordered > 0')
            ->order('item_id ASC');

        return $connection->fetchAll($select);
    }

    /**
     * @param array<int, array[]> $lines by order id
     * @return array<int, array{int, CustomerOrderItemInterface}> order id and product
     */
    private function build(array $lines, int $storeId): array
    {
        $rows = array_merge(...array_values($lines));
        $products = $this->orderedProducts->identify(array_map(static fn (array $row) => [
            'product_id' => (int) $row['product_id'],
            'sku' => (string) $row['sku'],
            'super_product_config' => json_decode((string) $row['product_options'], true)['super_product_config'] ?? null,
        ], $rows), $storeId);
        $items = [];

        foreach ($rows as $key => $row) {
            $product = $products[$key];

            $items[] = [(int) $row['order_id'], new CustomerOrderItem(
                // The line's own name: what the customer remembers buying. Without control and invisible
                // characters, which could hide or turn around what the chat shows.
                (string) ($this->text->toLine($row['name'], self::MAX_NAME) ?? $row['sku']),
                (float) $row['qty_ordered'],
                $product['product_id'] > 0 && $product['external_id'] !== '' ? $product['external_id'] : null
            )];
        }

        return $items;
    }
}
