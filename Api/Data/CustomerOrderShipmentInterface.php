<?php

declare(strict_types=1);

namespace AskMerra\Connector\Api\Data;

/**
 * A parcel of an order.
 *
 * @api
 */
interface CustomerOrderShipmentInterface
{
    /**
     * The courier's name.
     *
     * @return string|null
     */
    public function getCourier(): ?string;

    /**
     * The courier's number for the parcel.
     *
     * @return string|null
     */
    public function getTrackingNumber(): ?string;

    /**
     * Where the customer follows the parcel (http or https).
     *
     * @return string|null
     */
    public function getTrackingUrl(): ?string;
}
