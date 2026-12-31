<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Api\Data\CustomerOrderShipmentInterface;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\Data\CustomerOrderShipment;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/**
 * The parcels of orders: courier, tracking number and link. They come from Magento's shipments, or
 * from the columns of the order an ERP or another module fills (setting "Where tracking is kept"); the
 * columns are checked for the customer's details before (OrderBuilder), the shipments' tracks here.
 */
class Shipments
{
    /** What the courier has of an order: nothing, some of its products, or all of them. */
    public const HANDED_OVER_NONE = 'none';
    public const HANDED_OVER_PARTLY = 'partly';
    public const HANDED_OVER_ALL = 'all';

    /** AskMerra keeps as many per order. */
    private const MAX_PER_ORDER = 5;

    private const MAX_COURIER = 60;

    public function __construct(
        private readonly Config $config,
        private readonly FieldText $text,
        private readonly OrderResource $orderResource,
        private readonly PersonalData $personalData
    ) {
    }

    /**
     * @param array<int, array> $orders by order id (Orders\OrderFinder)
     * @param array<int, array> $personal the customer's details by order id (PersonalData::of())
     * @return array<int, array{handed_over: string, shipments: CustomerOrderShipmentInterface[]}> by order id;
     *         handed_over is one of HANDED_OVER_*
     */
    public function get(array $orders, int $storeId, array $personal = []): array
    {
        $inFields = $this->config->isTrackingInOrderFields($storeId);
        $trackedIsShipped = $this->config->isTrackedOrderShipped($storeId);
        $links = $this->config->getTrackingLinks($storeId);
        $rows = $this->loadRows(array_keys($orders), !$inFields);
        $waiting = $this->findWithProductsWaiting(array_keys($rows));
        $result = [];

        foreach ($orders as $orderId => $order) {
            $shipments = [];

            foreach ($inFields ? [$order['fields']] : $rows[$orderId] ?? [] as $row) {
                $shipment = $this->build($inFields ? $row : $this->withoutPersonalData($row, $personal[$orderId] ?? []), $links);

                if ($shipment !== null && count($shipments) < self::MAX_PER_ORDER) {
                    $shipments[] = $shipment;
                }
            }

            $result[$orderId] = [
                'handed_over' => match (true) {
                    $trackedIsShipped && $shipments !== [] => self::HANDED_OVER_ALL,
                    !isset($rows[$orderId]) => self::HANDED_OVER_NONE,
                    isset($waiting[$orderId]) => self::HANDED_OVER_PARTLY,
                    default => self::HANDED_OVER_ALL,
                },
                'shipments' => $shipments,
            ];
        }

        return $result;
    }

    /**
     * Which of these orders still have products that need a shipment, counted like Magento's
     * Order\Item::getSimpleQtyToShip(). Bundles are left out: their parts can be shipped one by one,
     * and the bundle's own line does not tell how many of them were.
     *
     * @param int[] $orderIds
     * @return array<int, true> by order id
     */
    private function findWithProductsWaiting(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }

        $connection = $this->orderResource->getConnection();
        $select = $connection->select()
            ->distinct()
            ->from($this->orderResource->getTable('sales_order_item'), ['order_id'])
            ->where('order_id IN (?)', $orderIds, \Zend_Db::INT_TYPE)
            ->where('parent_item_id IS NULL')
            ->where('product_type <> ?', 'bundle')
            ->where('COALESCE(is_virtual, 0) = 0')
            ->where('COALESCE(locked_do_ship, 0) = 0')
            ->where(
                'COALESCE(qty_ordered, 0) - COALESCE(qty_shipped, 0)'
                . ' - COALESCE(qty_refunded, 0) - COALESCE(qty_canceled, 0) > 0'
            );

        return array_fill_keys(array_map('intval', $connection->fetchCol($select)), true);
    }

    /**
     * The Magento shipments of all the orders at once, with their tracks: an order that is not in the
     * result has no shipment.
     *
     * @param int[] $orderIds
     * @return array<int, array[]> by order id
     */
    private function loadRows(array $orderIds, bool $withTracks): array
    {
        if (!$orderIds) {
            return [];
        }

        $connection = $this->orderResource->getConnection();
        $select = $connection->select()
            ->from(['shipment' => $this->orderResource->getTable('sales_shipment')], ['order_id'])
            ->where('shipment.order_id IN (?)', $orderIds, \Zend_Db::INT_TYPE);

        if ($withTracks) {
            $select->joinLeft(
                ['track' => $this->orderResource->getTable('sales_shipment_track')],
                'track.parent_id = shipment.entity_id',
                ['courier' => 'title', 'courier_code' => 'carrier_code', 'tracking_number' => 'track_number']
            )->order(['shipment.entity_id ASC', 'track.entity_id ASC']);
        } else {
            $select->distinct();
        }

        $rows = [];

        foreach ($connection->fetchAll($select) as $row) {
            $rows[(int) $row['order_id']][] = $row;
        }

        return $rows;
    }

    /**
     * A track typed in the admin or written by a courier module, without what holds the customer's own
     * details. Not names: a courier's name comes from a list (Fan Courier is no customer called Fan).
     */
    private function withoutPersonalData(array $row, array $details): array
    {
        foreach (['courier', 'tracking_number'] as $key) {
            if ($this->personalData->isInText($row[$key] ?? null, $details, false)) {
                $row[$key] = null;
            }
        }

        return $row;
    }

    /** @param array<int, array{courier: string, url: string}> $links */
    private function build(array $row, array $links): ?CustomerOrderShipment
    {
        $number = $this->text->toTrackingNumber($row['tracking_number'] ?? null);
        $url = $this->text->toLink($row['tracking_url'] ?? null);

        if ($number === null && $url === null) {
            return null;
        }

        $code = (string) ($row['courier_code'] ?? '');
        $courier = $this->text->toLine($row['courier'] ?? null, self::MAX_COURIER);

        if ($url === null) {
            $url = $this->findLink($links, $code, (string) $courier, (string) $number);
        }

        return new CustomerOrderShipment($courier, $number, $url);
    }

    /**
     * The courier's tracking page from the settings, for a tracking number that came without a link:
     * the first row with the courier's code or a part of its name, or without any courier.
     */
    private function findLink(array $links, string $code, string $courier, string $number): ?string
    {
        foreach ($links as $link) {
            $wanted = $link['courier'];

            if ($wanted === '' || strcasecmp($wanted, $code) === 0 || mb_stripos($courier, $wanted) !== false) {
                return $this->text->toLink(str_replace('{number}', rawurlencode($number), $link['url']));
            }
        }

        return null;
    }
}
