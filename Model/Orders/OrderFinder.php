<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Model\Config;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The orders of one customer that the chat may speak about: placed in a store view of the website the
 * customer is on that offers orders in the chat itself, with a status the storefront shows, within the
 * period of the settings.
 */
class OrderFinder
{
    /** Magento's own "In-Store Pickup Delivery": the customer collects the order, no courier has it. */
    private const STORE_PICKUP = 'instore_pickup';

    public function __construct(
        private readonly Config $config,
        private readonly OrderColumns $orderColumns,
        private readonly OrderConfig $orderConfig,
        private readonly OrderNumber $orderNumber,
        private readonly OrderResource $orderResource,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The recent orders, newest first; or only the one with this number, by the same rules.
     *
     * @return array<int, array{
     *     number: string,
     *     created_at: string,
     *     state: string,
     *     status: string,
     *     store_id: int,
     *     has_shipping: bool,
     *     fields: array<string, string|null>
     * }> by order id; "fields" has what the order columns chosen in the settings hold
     */
    public function find(int $customerId, int $storeId, ?string $number = null): array
    {
        $fields = $this->getFields($storeId);
        $select = $this->select($customerId, $storeId, $fields);

        if ($select === null) {
            return [];
        }

        $rows = $number === null || $number === ''
            ? $this->fetchRecent($select, $this->config->getMaxOrders($storeId))
            : $this->fetchByNumber($select, $this->orderNumber->clean($number));
        $orders = [];

        foreach ($rows as $row) {
            $orders[(int) $row['entity_id']] = [
                'number' => (string) $row['increment_id'],
                'created_at' => (string) $row['created_at'],
                'state' => (string) $row['state'],
                'status' => (string) $row['status'],
                'store_id' => (int) $row['store_id'],
                'has_shipping' => !$row['is_virtual'] && $row['shipping_method'] !== self::STORE_PICKUP,
                'fields' => array_combine(
                    array_keys($fields),
                    array_map(static fn (string $field) => $row['field_' . $field], array_keys($fields))
                ),
            ];
        }

        return $orders;
    }

    /** @param array<string, string> $fields null when there is nothing to look for */
    private function select(int $customerId, int $storeId, array $fields): ?Select
    {
        $statuses = $this->orderConfig->getVisibleOnFrontStatuses();
        $websiteId = $this->storeManager->getStore($storeId)->getWebsiteId();
        $storeIds = array_filter(
            $this->storeManager->getWebsite($websiteId)->getStoreIds(),
            fn ($id) => $this->config->isOrderAccessEnabled((int) $id)
        );

        if (!$statuses || !$storeIds) {
            return null;
        }

        $columns = [
            'entity_id', 'increment_id', 'created_at', 'state', 'status', 'store_id', 'is_virtual', 'shipping_method',
            'original_increment_id', 'relation_child_id',
        ];

        foreach ($fields as $field => $column) {
            $columns['field_' . $field] = $column;
        }

        $select = $this->orderResource->getConnection()->select()
            ->from($this->orderResource->getMainTable(), $columns)
            ->where('customer_id = ?', $customerId, \Zend_Db::INT_TYPE)
            ->where('store_id IN (?)', $storeIds, \Zend_Db::INT_TYPE)
            ->where('status IN (?)', $statuses)
            ->order(['created_at DESC', 'entity_id DESC']);

        $months = $this->config->getOrderPeriod($storeId);

        if ($months !== null) {
            $select->where('created_at >= ?', gmdate('Y-m-d H:i:s', strtotime("-{$months} months")));
        }

        return $select;
    }

    /** Without the orders that were edited in the admin: the one each goes on as is there too. */
    private function fetchRecent(Select $select, int $limit): array
    {
        return $select->getConnection()->fetchAll(
            $select->where('relation_child_id IS NULL OR state <> ?', Order::STATE_CANCELED)->limit($limit)
        );
    }

    private function fetchByNumber(Select $select, string $number): array
    {
        if ($number === '') {
            return [];
        }

        $connection = $select->getConnection();
        $anyNumber = clone $select;
        $condition = $connection->quoteInto('increment_id = ?', $number);

        // Every number that could match by its end; OrderNumber has the rules.
        if (ctype_digit($number)) {
            $condition .= $connection->quoteInto(' OR increment_id LIKE ?', '%' . $number);
        }

        $rows = $connection->fetchAll($select->where($condition));
        $found = $this->orderNumber->find($number, array_column($rows, 'increment_id'));

        if ($found === null) {
            return [];
        }

        $order = $rows[$found];

        if ($order['relation_child_id'] === null || $order['state'] !== Order::STATE_CANCELED) {
            return [$order];
        }

        // Magento cancels an order that is edited in the admin, and goes on with "000000018-1",
        // "000000018-2"... The customer asks about the last of them, not about a canceled order.
        $current = $connection->fetchRow(
            $anyNumber
                ->where('original_increment_id = ?', $order['original_increment_id'] ?: $order['increment_id'])
                ->where('relation_child_id IS NULL')
        );

        return [$current ?: $order];
    }

    /** @return array<string, string> the chosen order columns that exist and may be read */
    private function getFields(int $storeId): array
    {
        $fields = $this->config->getOrderFields($storeId);

        return $fields ? array_intersect($fields, $this->orderColumns->getUsable()) : [];
    }
}
