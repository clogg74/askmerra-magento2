<?php

declare(strict_types=1);

namespace AskMerra\Connector\Api\Data;

/**
 * An order as the AskMerra chat shows it. Never with names, addresses, phone numbers, e-mails,
 * payment details, amounts or pickup codes.
 *
 * @api
 */
interface CustomerOrderInterface
{
    /**
     * Order number, as the customer knows it.
     *
     * @return string
     */
    public function getNumber(): string;

    /**
     * YYYY-MM-DD, in the store's time zone.
     *
     * @return string|null
     */
    public function getPlacedOn(): ?string;

    /**
     * One of the statuses of Model\Orders\StatusMapper.
     *
     * @return string
     */
    public function getStatus(): string;

    /**
     * The store's own name for the status, when the store chose to show it.
     *
     * @return string|null
     */
    public function getStatusLabel(): ?string;

    /**
     * A date or a short text, while the order is on its way.
     *
     * @return string|null
     */
    public function getEstimatedDelivery(): ?string;

    /**
     * Parcels that have a tracking number or link.
     *
     * @return \AskMerra\Connector\Api\Data\CustomerOrderShipmentInterface[]
     */
    public function getShipments(): array;

    /**
     * The ordered products, at most 20.
     *
     * @return \AskMerra\Connector\Api\Data\CustomerOrderItemInterface[]
     */
    public function getItems(): array;

    /**
     * Products of the order left out of the list.
     *
     * @return int
     */
    public function getMoreItems(): int;
}
