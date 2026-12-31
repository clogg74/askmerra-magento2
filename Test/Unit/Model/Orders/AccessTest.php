<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\Access;
use AskMerra\Connector\Model\Orders\AccessToken;
use AskMerra\Connector\Model\Orders\PassSecret;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;

class AccessTest extends TestCase
{
    private AccessToken $accessToken;

    protected function setUp(): void
    {
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn('0123456789abcdef0123456789abcdef');
        $passSecret = $this->createStub(PassSecret::class);
        $passSecret->method('get')->willReturn(str_repeat('s', 32));
        $this->accessToken = new AccessToken($deploymentConfig, $this->createStub(ScopeConfigInterface::class), $passSecret);
    }

    public function testNoAnswerWhereTheStoreDoesNotOfferIt(): void
    {
        self::assertNull($this->access(false)->get(null, $this->store(1, 1)));
        self::assertNull($this->access(false)->get(4711, $this->store(1, 1)));
    }

    public function testNobodyIsSignedIn(): void
    {
        self::assertSame(['signed_in' => false], $this->access(true)->get(null, $this->store(1, 1)));
    }

    public function testSignedIn(): void
    {
        $answer = $this->access(true)->get(4711, $this->store(3, 2));

        self::assertSame(['signed_in', 'token', 'expires_in', 'customer'], array_keys($answer));
        self::assertTrue($answer['signed_in']);
        self::assertSame(1200, $answer['expires_in']);
        self::assertSame(['customer_id' => 4711, 'store_id' => 3], $this->accessToken->read($answer['token']));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $answer['customer']);
    }

    /** The widget recognises the same customer in every store view of a website, and nobody else. */
    public function testReferenceOfACustomer(): void
    {
        $access = $this->access(true);
        $reference = $access->get(4711, $this->store(3, 2))['customer'];

        self::assertSame($reference, $access->get(4711, $this->store(4, 2))['customer']);
        self::assertNotSame($reference, $access->get(4711, $this->store(5, 1))['customer']);
        self::assertNotSame($reference, $access->get(4712, $this->store(3, 2))['customer']);
    }

    private function access(bool $isEnabled): Access
    {
        $config = $this->createStub(Config::class);
        $config->method('isOrderAccessEnabled')->willReturn($isEnabled);
        $config->method('getOrderTokenLifetime')->willReturn(20);

        return new Access($this->accessToken, $config);
    }

    private function store(int $id, int $websiteId): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn($id);
        $store->method('getWebsiteId')->willReturn($websiteId);

        return $store;
    }
}
