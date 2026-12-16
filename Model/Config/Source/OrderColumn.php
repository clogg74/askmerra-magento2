<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Config\Source;

use AskMerra\Connector\Model\Orders\OrderColumns;
use Magento\Framework\Data\OptionSourceInterface;

/** The order fields that can hold tracking data: text and date columns without personal data. */
class OrderColumn implements OptionSourceInterface
{
    public function __construct(private readonly OrderColumns $orderColumns)
    {
    }

    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('-- Not used --')]];

        foreach ($this->orderColumns->getUsable() as $column) {
            $options[] = ['value' => $column, 'label' => $column];
        }

        return $options;
    }
}
