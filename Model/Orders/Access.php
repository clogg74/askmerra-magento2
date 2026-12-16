<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Model\Config;
use Magento\Store\Api\Data\StoreInterface;

/**
 * The answer to the chat widget's question "who is signed in?": whether somebody is, and the token
 * that opens their orders. Never who it is.
 */
class Access
{
    public function __construct(
        private readonly AccessToken $accessToken,
        private readonly Config $config
    ) {
    }

    /**
     * @param int|null $customerId the customer signed in, null for nobody
     * @return array{signed_in: bool, token?: string, expires_in?: int, customer?: string}|null null when the
     *         store view does not offer orders in the chat
     */
    public function get(?int $customerId, StoreInterface $store): ?array
    {
        $storeId = (int) $store->getId();

        if (!$this->config->isOrderAccessEnabled($storeId)) {
            return null;
        }

        if ($customerId === null) {
            return ['signed_in' => false];
        }

        $lifetime = $this->config->getOrderTokenLifetime($storeId) * 60;

        return [
            'signed_in' => true,
            'token' => $this->accessToken->issue($customerId, $storeId, $lifetime),
            'expires_in' => $lifetime,
            'customer' => $this->accessToken->getCustomerReference($customerId, (int) $store->getWebsiteId()),
        ];
    }
}
