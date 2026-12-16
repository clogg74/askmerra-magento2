<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Sales\Model\Order\Config as OrderConfig;

/** The order statuses of this installation, the store's own ones included. */
class OrderStatus implements OptionSourceInterface
{
    public function __construct(private readonly OrderConfig $orderConfig)
    {
    }

    public function toOptionArray(): array
    {
        $options = [];

        foreach ($this->orderConfig->getStatuses() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }
}
