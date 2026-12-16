<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders\Data;

use AskMerra\Connector\Api\Data\CustomerOrderItemInterface;

class CustomerOrderItem implements CustomerOrderItemInterface
{
    public function __construct(
        private readonly string $name,
        private readonly float $quantity,
        private readonly ?string $externalId = null
    ) {
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getQuantity(): float
    {
        return $this->quantity;
    }
}
