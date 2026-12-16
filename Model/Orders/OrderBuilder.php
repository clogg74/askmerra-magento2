<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Api\Data\CustomerOrderInterface;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\Data\CustomerOrder;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Orders as the chat shows them: what the settings allow, and never a name, address, phone number,
 * e-mail, amount or payment detail.
 */
class OrderBuilder
{
    private const MAX_STATUS_LABEL = 80;
    private const MAX_ESTIMATED_DELIVERY = 60;

    /**
     * Days a parcel can reasonably be on its way. Later an estimated delivery, often a text without a
     * year, would be taken for this year's, and "handed to the courier" for news.
     */
    private const RECENT_DAYS = 30;

    public function __construct(
        private readonly Config $config,
        private readonly FieldText $text,
        private readonly Items $items,
        private readonly Shipments $shipments,
        private readonly StatusLabels $statusLabels,
        private readonly StatusMapper $statusMapper,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * @param array<int, array> $orders by order id (OrderFinder)
     * @return CustomerOrderInterface[] in the same order
     */
    public function build(array $orders, int $storeId): array
    {
        $deliveredStatuses = $this->config->getDeliveredStatuses($storeId);
        $timezone = new \DateTimeZone($this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, $storeId));
        $shipments = $this->shipments->get($orders, $storeId);
        // Each store view decides about the products of its own orders, wherever the customer asks.
        $withProducts = array_filter(
            $orders,
            fn (array $order) => $this->config->isOrderProductsShown($order['store_id'])
        );
        $items = $this->items->get(array_keys($withProducts), $storeId);
        $labels = $this->config->isStoreStatusShown($storeId) ? $this->getLabels($orders) : [];
        $result = [];

        foreach ($orders as $orderId => $order) {
            $placedAt = new \DateTimeImmutable($order['created_at'], new \DateTimeZone('UTC'));
            $placedOn = $placedAt->setTimezone($timezone)->format('Y-m-d');
            $isRecent = $placedAt > new \DateTimeImmutable('-' . self::RECENT_DAYS . ' days');
            $status = $this->statusMapper->map(
                $order['state'],
                $order['status'],
                $order['has_shipping'],
                $shipments[$orderId]['handed_over'],
                $isRecent,
                $deliveredStatuses
            );

            $result[] = new CustomerOrder(
                $order['number'],
                $status,
                $placedOn,
                $labels[$orderId] ?? null,
                $isRecent && $this->statusMapper->isOnTheWay($status)
                    ? $this->text->toEstimatedDelivery(
                        $order['fields']['estimated_delivery'] ?? null,
                        $placedOn,
                        self::MAX_ESTIMATED_DELIVERY
                    )
                    : null,
                // A label printed before the order was canceled leads nowhere.
                $status === StatusMapper::CANCELED ? [] : $shipments[$orderId]['shipments'],
                $items[$orderId]['items'] ?? [],
                $items[$orderId]['more'] ?? 0
            );
        }

        return $result;
    }

    /**
     * The status in the store's own words: the text an ERP wrote, else the name of the status.
     *
     * @return array<int, string|null> by order id
     */
    private function getLabels(array $orders): array
    {
        $labels = array_map(
            fn (array $order) => $this->text->toLine($order['fields']['status'] ?? null, self::MAX_STATUS_LABEL),
            $orders
        );
        $withoutText = array_filter($orders, static fn (int $id) => $labels[$id] === null, ARRAY_FILTER_USE_KEY);

        foreach ($this->statusLabels->get($withoutText) as $orderId => $label) {
            $labels[$orderId] = $this->text->toLine($label, self::MAX_STATUS_LABEL);
        }

        return $labels;
    }
}
