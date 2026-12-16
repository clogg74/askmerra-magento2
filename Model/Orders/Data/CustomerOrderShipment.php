<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders\Data;

use AskMerra\Connector\Api\Data\CustomerOrderShipmentInterface;

class CustomerOrderShipment implements CustomerOrderShipmentInterface
{
    public function __construct(
        private readonly ?string $courier = null,
        private readonly ?string $trackingNumber = null,
        private readonly ?string $trackingUrl = null
    ) {
    }

    public function getCourier(): ?string
    {
        return $this->courier;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->trackingNumber;
    }

    public function getTrackingUrl(): ?string
    {
        return $this->trackingUrl;
    }
}
