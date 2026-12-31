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
use AskMerra\Connector\Model\Orders\PersonalData;
use AskMerra\Connector\Model\Orders\Shipments;
use AskMerra\Connector\Model\Orders\StatusLabels;
use AskMerra\Connector\Model\Orders\StatusMapper;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use PHPUnit\Framework\TestCase;

class OrderBuilderTest extends TestCase
{
    /** What PersonalData finds on every order of these tests (personalData()). */
    private const DETAILS = [
        'names' => ['ion', 'popescu'],
        'places' => ['strada mare 1', 'arad', '310130'],
        'phones' => ['12345678'],
    ];

    /** The order fields Shipments got, by order id. */
    private array $fieldsForShipments = [];

    /** The details Shipments got. */
    private array $detailsForShipments = [];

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

    /** An ERP may write the customer into any column: such a value is left out, as if it were empty. */
    public function testOrderFieldsWithTheCustomersDetailsAreLeftOut(): void
    {
        $ago = gmdate('Y-m-d H:i:s', strtotime('-2 days'));
        $orders = [
            1 => $this->order(['created_at' => $ago, 'state' => 'processing', 'status' => 'processing', 'fields' => [
                'status' => 'Delivered to Ion POPESCU',
                'estimated_delivery' => 'Tomorrow in Arad',
                'tracking_number' => 'RR1',
                'courier' => 'Parcel',
                'tracking_url' => 'https://parcels.example.com/?awb=RR1&pc=310130',
            ]]),
            2 => $this->order(['created_at' => $ago, 'state' => 'processing', 'status' => 'processing', 'fields' => [
                'status' => 'Left our warehouse',
                'estimated_delivery' => 'Friday 18 Dec',
                'tracking_number' => '0712 345 678',
                'courier' => 'ana@example.com',
                'tracking_url' => 'https://parcels.example.com/?awb=RR2',
            ]]),
        ];
        $settings = ['store_status' => true];

        // The store's own name of the status, instead of the ERP's text.
        self::assertSame(['Label of 1', 'Left our warehouse'], $this->values('getStatusLabel', $orders, $settings));
        self::assertSame([null, 'Friday 18 Dec'], $this->values('getEstimatedDelivery', $orders, $settings));
        self::assertSame([
            1 => [
                'status' => null,
                'estimated_delivery' => null,
                'tracking_number' => 'RR1',
                'courier' => 'Parcel',
                // The tracking page of the settings takes its place.
                'tracking_url' => null,
            ],
            2 => [
                'status' => 'Left our warehouse',
                'estimated_delivery' => 'Friday 18 Dec',
                'tracking_number' => null,
                'courier' => null,
                'tracking_url' => 'https://parcels.example.com/?awb=RR2',
            ],
        ], $this->fieldsForShipments);
        self::assertSame([1 => self::DETAILS, 2 => self::DETAILS], $this->detailsForShipments);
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

    /** Every order of Ion Popescu, Strada Mare 1, 310130 Arad, 0712 345 678. */
    private function personalData(array $orderIds): PersonalData
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $calls = 0;
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        // The orders first, then their addresses.
        $connection->method('fetchAll')->willReturnCallback(static function () use ($orderIds, &$calls): array {
            return $calls++ % 2 === 0
                ? array_map(static fn (int $id) => [
                    'entity_id' => (string) $id,
                    'customer_firstname' => 'Ion',
                    'customer_middlename' => null,
                    'customer_lastname' => 'Popescu',
                    'customer_taxvat' => null,
                ], $orderIds)
                : array_map(static fn (int $id) => [
                    'parent_id' => (string) $id,
                    'firstname' => 'Ion',
                    'middlename' => null,
                    'lastname' => 'Popescu',
                    'company' => null,
                    'street' => 'Strada Mare 1',
                    'city' => 'Arad',
                    'postcode' => '310130',
                    'telephone' => '0712 345 678',
                    'fax' => null,
                    'vat_id' => null,
                ], $orderIds);
        });
        $orderResource = $this->createStub(OrderResource::class);
        $orderResource->method('getConnection')->willReturn($connection);
        $orderResource->method('getMainTable')->willReturn('sales_order');
        $orderResource->method('getTable')->willReturnArgument(0);

        return new PersonalData($orderResource);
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
        $shipments->method('get')->willReturnCallback(function (array $orders, int $storeId, array $personal): array {
            $this->fieldsForShipments = array_map(static fn (array $order) => $order['fields'], $orders);
            $this->detailsForShipments = $personal;

            return array_map(
                static fn () => [
                    'handed_over' => Shipments::HANDED_OVER_ALL,
                    'shipments' => [new CustomerOrderShipment('DHL', 'N1', null)],
                ],
                $orders
            );
        });
        $personalData = $this->personalData(array_keys($orders));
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
            $personalData,
            $shipments,
            $statusLabels,
            new StatusMapper(),
            $timezone
        );

        return array_map(static fn ($order) => $order->$getter(), $builder->build($orders, 1));
    }
}
