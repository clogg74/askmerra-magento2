<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Log\Logger;
use AskMerra\Connector\Model\Orders\AccessToken;
use AskMerra\Connector\Model\Orders\CustomerOrders;
use AskMerra\Connector\Model\Orders\Data\CustomerOrder;
use AskMerra\Connector\Model\Orders\OrderBuilder;
use AskMerra\Connector\Model\Orders\OrderFinder;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class CustomerOrdersTest extends TestCase
{
    private const ACCESS = ['customer_id' => 4711, 'store_id' => 3];

    public function testTheTokenDecidesWhoseOrders(): void
    {
        $asked = [];
        $finder = $this->createStub(OrderFinder::class);
        $finder->method('find')->willReturnCallback(static function (...$arguments) use (&$asked): array {
            $asked[] = $arguments;

            return [17 => ['number' => '000000017']];
        });

        $list = $this->service(['finder' => $finder])->getList('token', '17');

        self::assertSame([[4711, 3, '17']], $asked);
        self::assertTrue($list->getBuyAgain());
        self::assertSame(['000000017'], array_map(static fn ($order) => $order->getNumber(), $list->getOrders()));
    }

    /** "Does not exist" and "somebody else's" both end here. */
    public function testNothingFound(): void
    {
        $finder = $this->createStub(OrderFinder::class);
        $finder->method('find')->willReturn([]);

        self::assertSame([], $this->service(['finder' => $finder])->getList('token', '99')->getOrders());
    }

    public function testRefusals(): void
    {
        $refusals = [
            'no valid token' => [401, ['access' => null]],
            'the store view is gone' => [401, ['store' => false]],
            'the store does not offer it' => [404, ['enabled' => false]],
            'the customer is gone' => [401, ['customer' => false]],
            // Off is off, whoever asks.
            'off and the customer is gone' => [404, ['enabled' => false, 'customer' => false]],
        ];

        foreach ($refusals as $why => [$httpCode, $with]) {
            $finder = $this->createStub(OrderFinder::class);
            $finder->method('find')->willReturnCallback(static fn () => self::fail("Orders were read: $why"));

            self::assertSame($httpCode, $this->refusal($with + ['finder' => $finder])->getHttpCode(), $why);
        }
    }

    public function testFailureTellsNothingAndIsLogged(): void
    {
        $failure = new \RuntimeException('SELECT ... WHERE customer_id = 4711');
        $finder = $this->createStub(OrderFinder::class);
        $finder->method('find')->willThrowException($failure);
        $logger = $this->createMock(Logger::class);
        $logger->expects(self::once())->method('failure')->with('Orders for the chat', $failure);

        $answer = $this->refusal(['finder' => $finder, 'logger' => $logger]);

        self::assertSame(500, $answer->getHttpCode());
        self::assertStringNotContainsString('4711', $answer->getMessage() . $answer->getStackTrace());
        self::assertNull($answer->getPrevious());
    }

    private function refusal(array $with): WebapiException
    {
        try {
            $this->service($with)->getList('token');
        } catch (WebapiException $e) {
            return $e;
        }

        self::fail('The orders were answered.');
    }

    private function service(array $with): CustomerOrders
    {
        $with += ['access' => self::ACCESS, 'store' => true, 'enabled' => true, 'customer' => true];

        $accessToken = $this->createStub(AccessToken::class);
        $accessToken->method('read')->willReturn($with['access']);
        $config = $this->createStub(Config::class);
        $config->method('isOrderAccessEnabled')->willReturn($with['enabled']);
        $config->method('isBuyAgainEnabled')->willReturn(true);
        $customerResource = $this->createStub(CustomerResource::class);
        $customerResource->method('checkCustomerId')->willReturn($with['customer']);
        $builder = $this->createStub(OrderBuilder::class);
        $builder->method('build')->willReturnCallback(static fn (array $orders) => array_values(
            array_map(static fn (array $order) => new CustomerOrder($order['number'], 'shipped'), $orders)
        ));
        $storeManager = $this->createStub(StoreManagerInterface::class);

        if ($with['store']) {
            $storeManager->method('getStore')->willReturn($this->createStub(StoreInterface::class));
        } else {
            $storeManager->method('getStore')->willThrowException(new NoSuchEntityException());
        }

        return new CustomerOrders(
            $accessToken,
            $config,
            $customerResource,
            $with['logger'] ?? $this->createStub(Logger::class),
            $builder,
            $with['finder'],
            $storeManager
        );
    }
}
