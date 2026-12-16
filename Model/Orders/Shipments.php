<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Api\Data\CustomerOrderShipmentInterface;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\Data\CustomerOrderShipment;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/**
 * The parcels of orders: courier, tracking number and link. They come from Magento's shipments, or
 * from the columns of the order an ERP or another module fills (setting "Where tracking is kept").
 */
class Shipments
{
    /** AskMerra keeps as many per order. */
    private const MAX_PER_ORDER = 5;

    private const MAX_COURIER = 60;

    public function __construct(
        private readonly Config $config,
        private readonly FieldText $text,
        private readonly OrderResource $orderResource
    ) {
    }

    /**
     * @param array<int, array> $orders by order id (Orders\OrderFinder)
     * @return array<int, array{handed_over: bool, shipments: CustomerOrderShipmentInterface[]}> by order id
     */
    public function get(array $orders, int $storeId): array
    {
        $inFields = $this->config->isTrackingInOrderFields($storeId);
        $trackedIsShipped = $this->config->isTrackedOrderShipped($storeId);
        $links = $this->config->getTrackingLinks($storeId);
        $rows = $this->loadRows(array_keys($orders), !$inFields);
        $result = [];

        foreach ($orders as $orderId => $order) {
            $shipments = [];

            foreach ($inFields ? [$order['fields']] : $rows[$orderId] ?? [] as $row) {
                $shipment = $this->build($row, $links);

                if ($shipment !== null && count($shipments) < self::MAX_PER_ORDER) {
                    $shipments[] = $shipment;
                }
            }

            $result[$orderId] = [
                'handed_over' => isset($rows[$orderId]) || ($trackedIsShipped && $shipments),
                'shipments' => $shipments,
            ];
        }

        return $result;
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
