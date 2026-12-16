<?php

declare(strict_types=1);

namespace AskMerra\Connector\Api\Data;

/**
 * The answer with a customer's orders. Magento makes the JSON keys from the method names (buy_again,
 * orders...), here and in the other interfaces of this folder: AskMerra reads them by these names.
 *
 * @api
 */
interface CustomerOrderListInterface
{
    /**
     * Whether the chat offers "Buy again" next to the products the store still sells.
     *
     * @return bool
     */
    public function getBuyAgain(): bool;

    /**
     * Newest first. Empty for a number that doesn't exist and for one that is somebody else's.
     *
     * @return \AskMerra\Connector\Api\Data\CustomerOrderInterface[]
     */
    public function getOrders(): array;
}
