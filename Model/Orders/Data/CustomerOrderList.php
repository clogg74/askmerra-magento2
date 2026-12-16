<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders\Data;

use AskMerra\Connector\Api\Data\CustomerOrderInterface;
use AskMerra\Connector\Api\Data\CustomerOrderListInterface;

class CustomerOrderList implements CustomerOrderListInterface
{
    /** @param CustomerOrderInterface[] $orders */
    public function __construct(
        private readonly array $orders = [],
        private readonly bool $buyAgain = false
    ) {
    }

    public function getBuyAgain(): bool
    {
        return $this->buyAgain;
    }

    public function getOrders(): array
    {
        return $this->orders;
    }
}
