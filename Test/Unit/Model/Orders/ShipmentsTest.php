<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Catalog\TextCleaner;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\FieldText;
use AskMerra\Connector\Model\Orders\PersonalData;
use AskMerra\Connector\Model\Orders\Shipments;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use PHPUnit\Framework\TestCase;

class ShipmentsTest extends TestCase
{
    private const LINKS = [
        ['courier' => 'dhl', 'url' => 'https://dhl.example.com/{number}'],
        ['courier' => 'Parcel', 'url' => 'https://parcel.example.com/?no={number}'],
    ];

    public function testTracksOfMagentoShipments(): void
    {
        $result = $this->shipments(['tracking_source' => Config::TRACKING_SHIPMENTS], [
            ['order_id' => '1', 'courier' => ' DHL  Express ', 'courier_code' => 'dhl', 'tracking_number' => '00 12'],
            ['order_id' => '1', 'courier' => 'My PARCEL Service', 'courier_code' => 'custom', 'tracking_number' => 'A/1'],
            ['order_id' => '1', 'courier' => 'Somebody', 'courier_code' => 'custom', 'tracking_number' => 'S1'],
            // A shipment without a track.
            ['order_id' => '2', 'courier' => null, 'courier_code' => null, 'tracking_number' => null],
        ])->get([1 => ['fields' => []], 2 => ['fields' => []], 3 => ['fields' => []]], 1);

        self::assertSame([
            ['DHL Express', '00 12', 'https://dhl.example.com/00%2012'],
            ['My PARCEL Service', 'A/1', 'https://parcel.example.com/?no=A%2F1'],
            ['Somebody', 'S1', null],
        ], $this->toArray($result[1]['shipments']));
        self::assertSame(['all', 'all', 'none'], array_column($result, 'handed_over'));
        self::assertSame([[], []], [$result[2]['shipments'], $result[3]['shipments']]);
    }

    /** Some products have a shipment, others still wait for one. */
    public function testPartlyHandedOver(): void
    {
        $orders = [1 => ['fields' => ['tracking_number' => 'PX1']], 2 => ['fields' => []], 3 => ['fields' => []]];
        $rows = [['order_id' => '1'], ['order_id' => '2']];

        foreach ([Config::TRACKING_SHIPMENTS, Config::TRACKING_FIELDS] as $source) {
            $result = $this->shipments(['tracking_source' => $source], $rows, ['1'])->get($orders, 1);

            self::assertSame(['partly', 'all', 'none'], array_column($result, 'handed_over'), $source);
        }

        // The ERP knows better than Magento's shipments: the store says its number means handed over.
        $result = $this->shipments(
            ['tracking_source' => Config::TRACKING_FIELDS, 'tracked_is_shipped' => true],
            $rows,
            ['1']
        )->get($orders, 1);

        self::assertSame(['all', 'all', 'none'], array_column($result, 'handed_over'));
    }

    public function testOnlyAsManyAsAskMerraKeeps(): void
    {
        $rows = [];

        for ($i = 1; $i <= 7; $i++) {
            $rows[] = ['order_id' => '1', 'courier' => 'DHL', 'courier_code' => 'dhl', 'tracking_number' => 'N' . $i];
        }

        $result = $this->shipments(['tracking_source' => Config::TRACKING_SHIPMENTS], $rows)
            ->get([1 => ['fields' => []]], 1);

        self::assertCount(5, $result[1]['shipments']);
    }

    public function testFieldsAnErpFilled(): void
    {
        $orders = [
            1 => ['fields' => [
                'tracking_number' => '  PX 1 ',
                'courier' => 'PARCEL EXPRESS        ',
                'tracking_url' => 'https://px.example.com/?a=1&amp;b=2',
            ]],
            // No usable link: the tracking page of the settings.
            2 => ['fields' => ['tracking_number' => 'PX2', 'courier' => 'Parcel', 'tracking_url' => 'javascript:alert(1)']],
            // A link alone is enough to track a parcel.
            3 => ['fields' => ['tracking_number' => '0', 'courier' => null, 'tracking_url' => 'https://px.example.com/3']],
            4 => ['fields' => ['tracking_number' => '-', 'courier' => 'Parcel', 'tracking_url' => '']],
            5 => ['fields' => []],
        ];
        $result = $this->shipments(['tracking_source' => Config::TRACKING_FIELDS])->get($orders, 1);

        self::assertSame([
            1 => [['PARCEL EXPRESS', 'PX 1', 'https://px.example.com/?a=1&b=2']],
            2 => [['Parcel', 'PX2', 'https://parcel.example.com/?no=PX2']],
            3 => [[null, null, 'https://px.example.com/3']],
            4 => [],
            5 => [],
        ], array_map(fn (array $order) => $this->toArray($order['shipments']), $result));
    }

    /**
     * A track is typed by hand in the admin: one with the customer's phone, address or an e-mail is
     * not sent. A courier's name that is also the customer's is.
     */
    public function testTracksWithTheCustomersDetailsAreLeftOut(): void
    {
        $details = [1 => ['names' => ['fan'], 'places' => ['400001'], 'phones' => ['12345678']]];
        $result = $this->shipments(['tracking_source' => Config::TRACKING_SHIPMENTS], [
            ['order_id' => '1', 'courier' => 'Fan Courier', 'courier_code' => 'custom', 'tracking_number' => 'FC1'],
            ['order_id' => '1', 'courier' => 'DHL', 'courier_code' => 'dhl', 'tracking_number' => '+40 712 345 678'],
            ['order_id' => '1', 'courier' => 'Call 0712 345 678', 'courier_code' => 'custom', 'tracking_number' => 'S2'],
            ['order_id' => '1', 'courier' => 'Parcel', 'courier_code' => 'custom', 'tracking_number' => 'ana@example.com'],
            ['order_id' => '1', 'courier' => 'Parcel', 'courier_code' => 'custom', 'tracking_number' => '400001'],
        ])->get([1 => ['fields' => []]], 1, $details);

        self::assertSame([
            ['Fan Courier', 'FC1', null],
            [null, 'S2', null],
        ], $this->toArray($result[1]['shipments']));
        self::assertSame('all', $result[1]['handed_over']);
    }

    /** Many stores print the label, and so have a number, before the courier comes. */
    public function testTrackingNumberMeansHandedOverOnlyWhenTheStoreSaysSo(): void
    {
        $orders = [
            1 => ['fields' => ['tracking_number' => 'PX1']],
            2 => ['fields' => ['tracking_number' => '']],
            3 => ['fields' => ['tracking_number' => '']],
        ];
        $shipped = [['order_id' => '3']];

        $results = [[false, ['none', 'none', 'all']], [true, ['all', 'none', 'all']]];

        foreach ($results as [$trackedIsShipped, $expected]) {
            $result = $this->shipments([
                'tracking_source' => Config::TRACKING_FIELDS,
                'tracked_is_shipped' => $trackedIsShipped,
            ], $shipped)->get($orders, 1);

            self::assertSame($expected, array_column($result, 'handed_over'));
        }
    }

    /** @return array<int, array{string|null, string|null, string|null}> */
    private function toArray(array $shipments): array
    {
        return array_map(
            static fn ($shipment) => [$shipment->getCourier(), $shipment->getTrackingNumber(), $shipment->getTrackingUrl()],
            $shipments
        );
    }

    /**
     * @param array $rows what the database has about the orders' shipments
     * @param string[] $waiting ids of the orders with products that still need a shipment
     */
    private function shipments(array $settings, array $rows = [], array $waiting = []): Shipments
    {
        $config = $this->createStub(Config::class);
        $config->method('isTrackingInOrderFields')
            ->willReturn($settings['tracking_source'] === Config::TRACKING_FIELDS);
        $config->method('isTrackedOrderShipped')->willReturn($settings['tracked_is_shipped'] ?? false);
        $config->method('getTrackingLinks')->willReturn(self::LINKS);

        $select = $this->createStub(Select::class);

        foreach (['from', 'where', 'joinLeft', 'order', 'distinct'] as $method) {
            $select->method($method)->willReturnSelf();
        }

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn($rows);
        $connection->method('fetchCol')->willReturn($waiting);
        $orderResource = $this->createStub(OrderResource::class);
        $orderResource->method('getConnection')->willReturn($connection);

        return new Shipments(
            $config,
            new FieldText(new TextCleaner()),
            $orderResource,
            new PersonalData($this->createStub(OrderResource::class))
        );
    }
}
