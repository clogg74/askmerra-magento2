<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\Shipments;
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
            // state => [not handed over, partly, handed over, nothing to ship]
            'new' => ['pending', 'partly_shipped', 'shipped', 'pending'],
            'pending_payment' => ['pending', 'partly_shipped', 'shipped', 'pending'],
            'payment_review' => ['pending', 'partly_shipped', 'shipped', 'pending'],
            'processing' => ['processing', 'partly_shipped', 'shipped', 'processing'],
            'complete' => ['shipped', 'shipped', 'shipped', 'completed'],
            'holded' => ['on_hold', 'on_hold', 'on_hold', 'on_hold'],
            'canceled' => ['canceled', 'canceled', 'canceled', 'canceled'],
            'closed' => ['refunded', 'refunded', 'refunded', 'refunded'],
            'a_state_of_another_module' => ['unknown', 'unknown', 'unknown', 'unknown'],
            '' => ['unknown', 'unknown', 'unknown', 'unknown'],
        ];

        foreach ($states as $state => [$waiting, $partly, $handedOver, $nothingToShip]) {
            self::assertSame($waiting, $this->map($state, Shipments::HANDED_OVER_NONE), $state);
            self::assertSame($partly, $this->map($state, Shipments::HANDED_OVER_PARTLY), $state);
            self::assertSame($handedOver, $this->map($state, Shipments::HANDED_OVER_ALL), $state);
            self::assertSame(
                $nothingToShip,
                $this->mapper->map($state, 'any', false, Shipments::HANDED_OVER_ALL, true, []),
                $state
            );
        }
    }

    /** Months later "handed to the courier" would sound as if the parcel was still on its way. */
    public function testOldCompleteOrderIsCompleted(): void
    {
        self::assertSame('completed', $this->map('complete', Shipments::HANDED_OVER_ALL, false));
        self::assertSame('completed', $this->map('complete', Shipments::HANDED_OVER_NONE, false));
        // Magento has not closed this one: all that is known is that the courier has it.
        self::assertSame('shipped', $this->map('processing', Shipments::HANDED_OVER_ALL, false));
    }

    /** Magento's "Complete" is never called delivered unless the store says so. */
    public function testDeliveredOnlyByTheStatusesOfTheStore(): void
    {
        $all = Shipments::HANDED_OVER_ALL;
        $none = Shipments::HANDED_OVER_NONE;
        $delivered = ['arrived', 'picked_up'];

        self::assertSame('shipped', $this->mapper->map('complete', 'complete', true, $all, true, []));
        self::assertSame('shipped', $this->mapper->map('complete', 'complete', true, $all, true, $delivered));
        self::assertSame('delivered', $this->mapper->map('complete', 'arrived', true, $all, true, $delivered));
        self::assertSame('delivered', $this->mapper->map('complete', 'arrived', true, $all, false, $delivered));
        self::assertSame('delivered', $this->mapper->map('processing', 'picked_up', true, $none, true, $delivered));
        self::assertSame('unknown', $this->mapper->map('', '', true, $none, true, ['']));
    }

    public function testEstimatedDeliveryOnlyWhileOnTheWay(): void
    {
        foreach (['pending', 'processing', 'partly_shipped', 'shipped'] as $status) {
            self::assertTrue($this->mapper->isOnTheWay($status), $status);
        }

        foreach (['delivered', 'completed', 'on_hold', 'canceled', 'refunded', 'unknown'] as $status) {
            self::assertFalse($this->mapper->isOnTheWay($status), $status);
        }
    }

    private function map(string $state, string $handedOver, bool $isRecent = true): string
    {
        return $this->mapper->map($state, 'any', true, $handedOver, $isRecent, []);
    }
}
