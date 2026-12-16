<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Framework\App\Area;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Store\Model\App\Emulation;

/** The names of order statuses as a store view shows them under "My Orders". */
class StatusLabels
{
    public function __construct(
        private readonly Emulation $emulation,
        private readonly OrderConfig $orderConfig
    ) {
    }

    /**
     * @param array<int, array{status: string, store_id: int}> $orders by order id (Orders\OrderFinder)
     * @return array<int, string> by order id
     */
    public function get(array $orders): array
    {
        $statuses = [];

        foreach ($orders as $order) {
            $statuses[$order['store_id']][$order['status']] = '';
        }

        foreach ($statuses as $storeId => $labels) {
            // A status without a name of its own for a store view is translated by the language pack
            // of that store view, which is not loaded in an API request.
            $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);

            try {
                foreach (array_keys($labels) as $status) {
                    $statuses[$storeId][$status] = (string) $this->orderConfig->getStatusFrontendLabel((string) $status);
                }
            } finally {
                $this->emulation->stopEnvironmentEmulation();
            }
        }

        return array_map(static fn (array $order) => $statuses[$order['store_id']][$order['status']], $orders);
    }
}
