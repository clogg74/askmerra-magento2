<?php

declare(strict_types=1);

namespace AskMerra\Connector\Api\Data;

/**
 * An ordered product.
 *
 * @api
 */
interface CustomerOrderItemInterface
{
    /**
     * The id the product has in the catalog sent to AskMerra.
     *
     * @return string|null
     */
    public function getExternalId(): ?string;

    /**
     * The product's name when it was ordered.
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Ordered quantity.
     *
     * @return float
     */
    public function getQuantity(): float;
}
