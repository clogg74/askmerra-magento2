<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Resolver;

use AskMerra\Connector\Model\Log\Logger;
use AskMerra\Connector\Model\Orders\Access;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextInterface;

/** Query.askMerraOrderAccess: who is signed in, for the chat widget on headless storefronts. */
class OrderAccess implements ResolverInterface
{
    public function __construct(
        private readonly Access $access,
        private readonly CustomerSession $customerSession,
        private readonly Logger $logger
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        try {
            return $this->access->get($this->getCustomerId($context), $context->getExtensionAttributes()->getStore());
        } catch (\Throwable $e) {
            $this->logger->failure('Who is signed in, for the chat', $e);

            throw new GraphQlNoSuchEntityException(__('The orders are not available right now.'));
        }
    }

    /**
     * The customer signed in with a customer token or a session, null for nobody. Magento also puts
     * the shopper it only remembers by the cart ("Remember Me") into the session: that is not signed
     * in, as on the storefront.
     */
    private function getCustomerId(ContextInterface $context): ?int
    {
        $isCustomer = (int) $context->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER
            && (int) $context->getUserId() > 0;

        return $isCustomer && !$this->customerSession->getIsCustomerEmulated() ? (int) $context->getUserId() : null;
    }
}
