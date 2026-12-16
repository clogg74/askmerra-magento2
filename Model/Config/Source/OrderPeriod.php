<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Config\Source;

use AskMerra\Connector\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

/** How old the orders in the chat may be. */
class OrderPeriod implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => '3', 'label' => __('3 months')],
            ['value' => '6', 'label' => __('6 months')],
            ['value' => '12', 'label' => __('12 months')],
            ['value' => '24', 'label' => __('24 months')],
            ['value' => Config::PERIOD_ALL, 'label' => __('No limit')],
        ];
    }
}
