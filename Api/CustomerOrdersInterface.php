<?php

declare(strict_types=1);

namespace AskMerra\Connector\Api;

/**
 * The orders of the customer an access token was made for, for the AskMerra chat:
 * POST /rest/V1/askmerra/orders (docs/CONNECTOR_SPEC.md, "Orders in the chat").
 *
 * @api
 */
interface CustomerOrdersInterface
{
    /**
     * The customer's recent orders, or the one with a given number (its last digits are enough).
     *
     * The token is the whole access control: it says whose orders these are, and nothing else does.
     *
     * @param string $token made by this Magento for a signed-in customer (Model\Orders\AccessToken)
     * @param string|null $number
     * @return \AskMerra\Connector\Api\Data\CustomerOrderListInterface
     * @throws \Magento\Framework\Webapi\Exception 401 for a token that is not valid (any more), 404 when the store
     *                                             does not offer this
     */
    public function getList(
        string $token,
        ?string $number = null
    ): \AskMerra\Connector\Api\Data\CustomerOrderListInterface;
}
