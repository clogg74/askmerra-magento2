<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Catalog\TextCleaner;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\Data\CustomerOrderItem;
use AskMerra\Connector\Model\Orders\Data\CustomerOrderShipment;
use AskMerra\Connector\Model\Orders\FieldText;
use AskMerra\Connector\Model\Orders\Items;
use AskMerra\Connector\Model\Orders\OrderBuilder;
use AskMerra\Connector\Model\Orders\Shipments;
use AskMerra\Connector\Model\Orders\StatusLabels;
use AskMerra\Connector\Model\Orders\StatusMapper;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;

class OrderBuilderTest extends TestCase
{
    public function testDateInTheTimeZoneOfTheStore(): void
    {
        $orders = [
            1 => $this->order(['created_at' => '2026-03-01 23:30:00']),
            2 => $this->order(['created_at' => '2026-07-01 20:59:59']),
            3 => $this->order(['created_at' => '2026-07-01 21:00:00']),
        ];

        self::assertSame(
            ['2026-03-02', '2026-07-01', '2026-07-02'],
            $this->values('getPlacedOn', $orders, [])
        );
    }

    /** A text without a year would be read as this year's, however old the order is. */
    public function testEstimatedDeliveryOfRecentOrdersOnTheirWay(): void
    {
        $fields = ['fields' => ['estimated_delivery' => ' Friday 18 Dec ']];
        $ago = static fn (string $time) => gmdate('Y-m-d H:i:s', strtotime($time));
        $orders = [
            1 => $this->order($fields + ['created_at' => $ago('-2 days')]),
            2 => $this->order($fields + ['created_at' => $ago('-31 days')]),
            3 => $this->order($fields + ['created_at' => $ago('-2 days'), 'state' => 'canceled']),
            4 => $this->order($fields + ['created_at' => $ago('-2 days'), 'state' => 'new']),
            5 => $this->order(['created_at' => $ago('-2 days')]),
            6 => $this->order($fields + ['created_at' => $ago('-2 days'), 'status' => 'arrived']),
        ];

        self::assertSame(
            ['Friday 18 Dec', null, null, 'Friday 18 Dec', null, null],
            $this->values('getEstimatedDelivery', $orders, ['delivered' => ['arrived']])
        );
    }

    public function testCompleteOrderIsNoLongerWithTheCourierAfterAMonth(): void
    {
        $orders = [
            1 => $this->order(['created_at' => gmdate('Y-m-d H:i:s', strtotime('-29 days'))]),
            2 => $this->order(['created_at' => gmdate('Y-m-d H:i:s', strtotime('-31 days'))]),
        ];

        self::assertSame(['shipped', 'completed'], $this->values('getStatus', $orders, []));
        // Its parcel can still be looked up.
        self::assertSame([1, 1], array_map('count', $this->values('getShipments', $orders, [])));
    }

    /** The label may have been printed before the order was canceled. */
    public function testNoParcelToTrackForACanceledOrder(): void
    {
        $orders = [1 => $this->order(['state' => 'canceled']), 2 => $this->order(['state' => 'closed'])];

        self::assertSame([0, 1], array_map('count', $this->values('getShipments', $orders, [])));
    }

    public function testStatusNamesOfTheStoreOnlyWhenItWantsThem(): void
    {
        $orders = [
            1 => $this->order(['fields' => ['status' => " Left our\twarehouse  "]]),
            2 => $this->order(['fields' => ['status' => '   ']]),
            3 => $this->order([]),
        ];

        self::assertSame([null, null, null], $this->values('getStatusLabel', $orders, []));
        self::assertSame(
            ['Left our warehouse', 'Label of 2', 'Label of 3'],
            $this->values('getStatusLabel', $orders, ['store_status' => true])
        );
        // AskMerra's own status is always there too.
        self::assertSame(['shipped', 'shipped', 'shipped'], $this->values('getStatus', $orders, ['store_status' => true]));
    }

    public function testProductsOnlyWhenTheStoreWantsThem(): void
    {
        $orders = [1 => $this->order([])];

        self::assertSame([3], $this->values('getMoreItems', $orders, ['products' => true]));
        self::assertCount(1, $this->values('getItems', $orders, ['products' => true])[0]);
        self::assertSame([0], $this->values('getMoreItems', $orders, ['products' => false]));
        self::assertSame([[]], $this->values('getItems', $orders, ['products' => false]));
    }

    public function testKeepsTheOrderOfTheOrders(): void
    {
        $orders = [9 => $this->order(['number' => 'B']), 4 => $this->order(['number' => 'A'])];

        self::assertSame(['B', 'A'], $this->values('getNumber', $orders, []));
        self::assertSame([1, 1], array_map('count', $this->values('getShipments', $orders, [])));
    }

    private function order(array $data): array
    {
        return $data + [
            'number' => '000000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
            'state' => 'complete',
            'status' => 'complete',
            'store_id' => 1,
            'has_shipping' => true,
            'fields' => [],
        ];
    }

    /** @return array what a getter says for each order */
    private function values(string $getter, array $orders, array $settings): array
    {
        $config = $this->createStub(Config::class);
        $config->method('getDeliveredStatuses')->willReturn($settings['delivered'] ?? []);
        $config->method('isOrderProductsShown')->willReturn($settings['products'] ?? false);
        $config->method('isStoreStatusShown')->willReturn($settings['store_status'] ?? false);
        $shipments = $this->createStub(Shipments::class);
        $shipments->method('get')->willReturnCallback(static fn (array $orders) => array_map(
            static fn () => [
                'handed_over' => Shipments::HANDED_OVER_ALL,
                'shipments' => [new CustomerOrderShipment('DHL', 'N1', null)],
            ],
            $orders
        ));
        $items = $this->createStub(Items::class);
        $items->method('get')->willReturnCallback(static fn (array $orderIds) => array_fill_keys(
            $orderIds,
            ['items' => [new CustomerOrderItem('Mug', 1.0, '5')], 'more' => 3]
        ));
        $statusLabels = $this->createStub(StatusLabels::class);
        $statusLabels->method('get')->willReturnCallback(static function (array $orders): array {
            $labels = [];

            foreach (array_keys($orders) as $orderId) {
                $labels[$orderId] = 'Label of ' . $orderId;
            }

            return $labels;
        });
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Bucharest');
        $builder = new OrderBuilder(
            $config,
            new FieldText(new TextCleaner()),
            $items,
            $shipments,
            $statusLabels,
            new StatusMapper(),
            $timezone
        );

        return array_map(static fn ($order) => $order->$getter(), $builder->build($orders, 1));
    }
}
