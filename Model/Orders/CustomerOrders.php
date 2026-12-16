<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Api\CustomerOrdersInterface;
use AskMerra\Connector\Api\Data\CustomerOrderListInterface;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Log\Logger;
use AskMerra\Connector\Model\Orders\Data\CustomerOrderList;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * POST /rest/V1/askmerra/orders. Anyone can call it, so it goes only by the token: whose orders,
 * and the store view whose settings apply.
 */
class CustomerOrders implements CustomerOrdersInterface
{
    public function __construct(
        private readonly AccessToken $accessToken,
        private readonly Config $config,
        private readonly CustomerResource $customerResource,
        private readonly Logger $logger,
        private readonly OrderBuilder $orderBuilder,
        private readonly OrderFinder $orderFinder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function getList(#[\SensitiveParameter] string $token, ?string $number = null): CustomerOrderListInterface
    {
        try {
            return $this->find($token, $number);
        } catch (WebapiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Magento would write the message into its own log, and a database error's message holds
            // the query with the customer's id.
            $this->logger->failure('Orders for the chat', $e);

            throw new WebapiException(
                __('The orders are not available right now.'),
                0,
                WebapiException::HTTP_INTERNAL_ERROR
            );
        }
    }

    /** @throws WebapiException */
    private function find(#[\SensitiveParameter] string $token, ?string $number): CustomerOrderListInterface
    {
        $access = $this->accessToken->read($token) ?? throw $this->unauthorized();
        $storeId = $access['store_id'];

        try {
            $this->storeManager->getStore($storeId);
        } catch (NoSuchEntityException) {
            throw $this->unauthorized();
        }

        if (!$this->config->isOrderAccessEnabled($storeId)) {
            throw new WebapiException(
                __('This store does not offer orders in the chat.'),
                0,
                WebapiException::HTTP_NOT_FOUND
            );
        }

        if (!$this->customerResource->checkCustomerId($access['customer_id'])) {
            throw $this->unauthorized();
        }

        $orders = $this->orderFinder->find($access['customer_id'], $storeId, $number);

        return new CustomerOrderList(
            $orders ? $this->orderBuilder->build($orders, $storeId) : [],
            $this->config->isBuyAgainEnabled($storeId)
        );
    }

    private function unauthorized(): WebapiException
    {
        return new WebapiException(
            __('The access token is not valid or has expired.'),
            0,
            WebapiException::HTTP_UNAUTHORIZED
        );
    }
}
