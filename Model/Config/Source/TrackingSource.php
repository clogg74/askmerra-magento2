<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Config\Source;

use AskMerra\Connector\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

/** Where the store keeps the couriers' tracking numbers. */
class TrackingSource implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::TRACKING_SHIPMENTS, 'label' => __('Magento shipments')],
            ['value' => Config::TRACKING_FIELDS, 'label' => __('Order fields')],
        ];
    }
}
