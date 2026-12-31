<?php

declare(strict_types=1);

namespace AskMerra\Connector\Controller\Orders;

use AskMerra\Connector\Model\Log\Logger;
use AskMerra\Connector\Model\Orders\Access as OrderAccess;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The chat widget asks who is signed in to the store (POST, from the store's own pages). Answers
 * JSON: {signed_in: true, token, expires_in, customer} or {signed_in: false}; 404 when the store
 * view does not offer orders in the chat.
 */
class Access implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly ResponseInterface $response,
        private readonly JsonFactory $jsonFactory,
        private readonly OrderAccess $access,
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager,
        private readonly Logger $logger
    ) {
    }

    public function execute(): Json
    {
        try {
            // Not signed in: also a shopper Magento only remembers by the cart ("Remember Me").
            $customerId = $this->customerSession->isLoggedIn() ? (int) $this->customerSession->getCustomerId() : null;
            $access = $this->access->get($customerId, $this->storeManager->getStore());
        } catch (\Throwable $e) {
            $this->logger->failure('Who is signed in, for the chat', $e);

            return $this->answer(500, ['message' => (string) __('The orders are not available right now.')]);
        }

        return $access === null
            ? $this->answer(404, ['message' => (string) __('This store does not offer orders in the chat.')])
            : $this->answer(200, $access);
    }

    /**
     * No form key: pages from the full page cache may not have one yet. A page of another site can't
     * send this header without the store's permission, nor read the answer. Browsers also say where a
     * request comes from (Sec-Fetch-Site): only the store's own pages may ask.
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        if (!$request instanceof HttpRequest || !$request->isXmlHttpRequest()) {
            return false;
        }

        $site = strtolower((string) $request->getHeader('Sec-Fetch-Site'));

        return $site === '' || $site === 'same-origin';
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        $this->answer(403, ['message' => 'Only the pages of this store may ask, with X-Requested-With: XMLHttpRequest.'])
            ->renderResult($this->response);

        return new InvalidRequestException($this->response);
    }

    /** Never stored by a browser or a cache: the answer is about one person, for a few minutes. */
    private function answer(int $httpCode, array $data): Json
    {
        return $this->jsonFactory->create()
            ->setHttpResponseCode($httpCode)
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true)
            ->setHeader('Pragma', 'no-cache', true)
            ->setData($data);
    }
}
