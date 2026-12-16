<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Catalog\TextCleaner;
use AskMerra\Connector\Model\Config;
use AskMerra\Connector\Model\Orders\FieldText;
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
        self::assertSame([true, true, false], array_column($result, 'handed_over'));
        self::assertSame([[], []], [$result[2]['shipments'], $result[3]['shipments']]);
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

    /** Many stores print the label, and so have a number, before the courier comes. */
    public function testTrackingNumberMeansHandedOverOnlyWhenTheStoreSaysSo(): void
    {
        $orders = [
            1 => ['fields' => ['tracking_number' => 'PX1']],
            2 => ['fields' => ['tracking_number' => '']],
            3 => ['fields' => ['tracking_number' => '']],
        ];
        $shipped = [['order_id' => '3']];

        foreach ([[false, [false, false, true]], [true, [true, false, true]]] as [$trackedIsShipped, $expected]) {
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

    /** @param array $rows what the database has about the orders' shipments */
    private function shipments(array $settings, array $rows = []): Shipments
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
        $orderResource = $this->createStub(OrderResource::class);
        $orderResource->method('getConnection')->willReturn($connection);

        return new Shipments($config, new FieldText(new TextCleaner()), $orderResource);
    }
}
