<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Controller\Orders;

use AskMerra\Connector\Controller\Orders\Access;
use AskMerra\Connector\Model\Log\Logger;
use AskMerra\Connector\Model\Orders\Access as OrderAccess;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class AccessTest extends TestCase
{
    /** The widget's request from the store's own page, as browsers send it. */
    public function testOnlyTheStoresOwnPagesMayAsk(): void
    {
        $cases = [
            [true, 'same-origin', true],
            [true, 'SAME-ORIGIN', true],
            // Browsers before 2020 don't say.
            [true, false, true],
            [true, 'same-site', false],
            [true, 'cross-site', false],
            [true, 'none', false],
            [false, 'same-origin', false],
            [false, false, false],
        ];

        foreach ($cases as [$xhr, $site, $allowed]) {
            $request = $this->createStub(HttpRequest::class);
            $request->method('isXmlHttpRequest')->willReturn($xhr);
            $request->method('getHeader')->willReturnCallback(
                static fn (string $name) => strcasecmp($name, 'Sec-Fetch-Site') === 0 ? $site : false
            );

            self::assertSame($allowed, $this->controller()->validateForCsrf($request), var_export([$xhr, $site], true));
        }

        self::assertFalse($this->controller()->validateForCsrf($this->createStub(RequestInterface::class)));
    }

    private function controller(): Access
    {
        return new Access(
            $this->createStub(ResponseInterface::class),
            $this->createStub(JsonFactory::class),
            $this->createStub(OrderAccess::class),
            $this->createStub(CustomerSession::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(Logger::class)
        );
    }
}
