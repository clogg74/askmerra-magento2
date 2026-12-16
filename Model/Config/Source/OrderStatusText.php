<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Config\Source;

use AskMerra\Connector\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

/** Whose words the chat uses for an order's status. */
class OrderStatusText implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::STATUS_TEXT_CLEAR, 'label' => __('Clear wording by AskMerra')],
            ['value' => Config::STATUS_TEXT_STORE, 'label' => __('The store\'s own status names')],
        ];
    }
}
