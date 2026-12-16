<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders\Data;

use AskMerra\Connector\Api\Data\CustomerOrderInterface;
use AskMerra\Connector\Api\Data\CustomerOrderItemInterface;
use AskMerra\Connector\Api\Data\CustomerOrderShipmentInterface;

class CustomerOrder implements CustomerOrderInterface
{
    /**
     * @param CustomerOrderShipmentInterface[] $shipments
     * @param CustomerOrderItemInterface[] $items
     */
    public function __construct(
        private readonly string $number,
        private readonly string $status,
        private readonly ?string $placedOn = null,
        private readonly ?string $statusLabel = null,
        private readonly ?string $estimatedDelivery = null,
        private readonly array $shipments = [],
        private readonly array $items = [],
        private readonly int $moreItems = 0
    ) {
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getPlacedOn(): ?string
    {
        return $this->placedOn;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusLabel(): ?string
    {
        return $this->statusLabel;
    }

    public function getEstimatedDelivery(): ?string
    {
        return $this->estimatedDelivery;
    }

    public function getShipments(): array
    {
        return $this->shipments;
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function getMoreItems(): int
    {
        return $this->moreItems;
    }
}
