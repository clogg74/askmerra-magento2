<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\StatusMapper;
use PHPUnit\Framework\TestCase;

class StatusMapperTest extends TestCase
{
    private StatusMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new StatusMapper();
    }

    public function testStates(): void
    {
        $states = [
            // state => [not handed over, handed over, nothing to ship]
            'new' => ['pending', 'pending', 'pending'],
            'pending_payment' => ['pending', 'pending', 'pending'],
            'payment_review' => ['pending', 'pending', 'pending'],
            'processing' => ['processing', 'shipped', 'processing'],
            'complete' => ['shipped', 'shipped', 'completed'],
            'holded' => ['on_hold', 'on_hold', 'on_hold'],
            'canceled' => ['canceled', 'canceled', 'canceled'],
            'closed' => ['refunded', 'refunded', 'refunded'],
            'a_state_of_another_module' => ['unknown', 'unknown', 'unknown'],
            '' => ['unknown', 'unknown', 'unknown'],
        ];

        foreach ($states as $state => [$waiting, $handedOver, $nothingToShip]) {
            self::assertSame($waiting, $this->mapper->map($state, 'any', true, false, []), $state);
            self::assertSame($handedOver, $this->mapper->map($state, 'any', true, true, []), $state);
            self::assertSame($nothingToShip, $this->mapper->map($state, 'any', false, true, []), $state);
        }
    }

    /** Magento's "Complete" is never called delivered unless the store says so. */
    public function testDeliveredOnlyByTheStatusesOfTheStore(): void
    {
        self::assertSame('shipped', $this->mapper->map('complete', 'complete', true, true, []));
        self::assertSame('shipped', $this->mapper->map('complete', 'complete', true, true, ['arrived']));
        self::assertSame('delivered', $this->mapper->map('complete', 'arrived', true, true, ['arrived', 'picked_up']));
        self::assertSame('delivered', $this->mapper->map('processing', 'picked_up', true, false, ['arrived', 'picked_up']));
        self::assertSame('unknown', $this->mapper->map('', '', true, false, ['']));
    }

    public function testEstimatedDeliveryOnlyWhileOnTheWay(): void
    {
        foreach (['pending', 'processing', 'shipped'] as $status) {
            self::assertTrue($this->mapper->isOnTheWay($status), $status);
        }

        foreach (['delivered', 'completed', 'on_hold', 'canceled', 'refunded', 'unknown'] as $status) {
            self::assertFalse($this->mapper->isOnTheWay($status), $status);
        }
    }
}
