<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\PersonalData;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use PHPUnit\Framework\TestCase;

class PersonalDataTest extends TestCase
{
    private const ORDER = [
        'entity_id' => '1',
        'customer_firstname' => 'Ana-Maria',
        'customer_middlename' => null,
        'customer_lastname' => 'Ștefănescu',
        'customer_taxvat' => '1850101123456',
    ];

    private const BILLING = [
        'parent_id' => '1',
        'firstname' => 'Ana-Maria',
        'middlename' => '',
        'lastname' => 'van der Berg',
        'company' => 'Acme Logistic SRL',
        'street' => "Strada Florilor 12\nBloc B2, ap. 7",
        'city' => 'Cluj-Napoca',
        'postcode' => '400001',
        'telephone' => '+40 712 345 678',
        'fax' => null,
        'vat_id' => 'RO 1234567',
    ];

    private const SHIPPING = [
        'parent_id' => '1',
        'firstname' => 'Jo',
        'middlename' => null,
        'lastname' => 'Müller',
        'company' => null,
        'street' => 'Hauptstraße 5',
        'city' => 'Arad',
        'postcode' => '1234 AB',
        'telephone' => '0049 30 1234567',
        'fax' => '',
        'vat_id' => null,
    ];

    public function testDetailsOfTheOrderAndItsAddresses(): void
    {
        $details = $this->details();

        self::assertSame(['ana', 'maria', 'stefanescu', 'berg', 'muller'], $details['names']);
        self::assertContains('strada florilor 12', $details['places']);
        self::assertContains('bloc b2 ap 7', $details['places']);
        self::assertContains('cluj napoca', $details['places']);
        self::assertContains('1234 ab', $details['places']);
        self::assertContains('1234ab', $details['places']);
        self::assertContains('ro1234567', $details['places']);
        self::assertContains('1850101123456', $details['places']);
        // By their last 8 digits: the same with or without the country code.
        self::assertSame(['01123456', '12345678', '01234567'], $details['phones']);
        // "Jo" is too short to tell, "van" and "der" are ordinary words.
        self::assertNotContains('jo', $details['names']);
        self::assertNotContains('van', $details['names']);
    }

    public function testTextsWithTheCustomersDetails(): void
    {
        $personal = new PersonalData($this->createStub(OrderResource::class));
        $details = $this->details();

        foreach ([
            'Delivered to STEFANESCU',
            'Livrat lui Stefanescu Ana',
            'Strada  Florilor, 12',
            'Hub Cluj Napoca',
            'Arad',
            'Depot 400001',
            '1234AB',
            'call 0712.345.678',
            '+44 20 7946 0958',
            'anyone@example.com',
            'RO1234567',
            'CNP 1850101123456',
            'Acme Logistic SRL',
        ] as $text) {
            self::assertTrue($personal->isInText($text, $details), $text);
        }

        foreach ([
            'Shipped',
            'In transit, Aradeo hub',
            'AWB 9876543210',
            'Friday 18 Dec',
            'DHL Express',
            'Comanda in curs de livrare',
            '400 001 parcels',
            '',
            '   ',
            null,
        ] as $text) {
            self::assertFalse($personal->isInText($text, $details), (string) $text);
        }

        self::assertFalse($personal->isInText(['Stefanescu'], $details));
    }

    /** A courier's name out of a list is no customer's: Müller Transporte is not about Mr Müller. */
    public function testWithoutNames(): void
    {
        $personal = new PersonalData($this->createStub(OrderResource::class));
        $details = $this->details();

        self::assertFalse($personal->isInText('Müller Transporte', $details, false));
        self::assertTrue($personal->isInText('Müller Transporte', $details));
        self::assertTrue($personal->isInText('0712345678', $details, false));
        self::assertTrue($personal->isInText('Cluj-Napoca', $details, false));
        self::assertTrue($personal->isInText('x@example.com', $details, false));
    }

    public function testLinksWithTheCustomersDetails(): void
    {
        $personal = new PersonalData($this->createStub(OrderResource::class));
        $details = $this->details();

        foreach ([
            'https://parcels.example.com/track?awb=RR1&pc=400001',
            'https://parcels.example.com/track?awb=RR1&amp;zip=1234%20AB',
            'https://parcels.example.com/track?awb=RR1&zip=1234+AB',
            'https://parcels.example.com/track?mail=ana%40example.com',
            'https://parcels.example.com/t/RR1/0712345678',
        ] as $url) {
            self::assertTrue($personal->isInLink($url, $details), $url);
        }

        foreach ([
            'https://parcels.example.com/track?awb=RR1',
            // Names don't count in a link: a courier may be called like the customer.
            'https://muller.example.com/track/RR1',
            'https://www.stefanescu-curier.example.com/?awb=RR1',
            '',
            null,
        ] as $url) {
            self::assertFalse($personal->isInLink($url, $details), (string) $url);
        }
    }

    public function testOrdersWithoutAddressesAndNoOrders(): void
    {
        self::assertSame([], $this->personalData([], [])->of([]));
        self::assertSame(
            [7 => ['names' => [], 'places' => [], 'phones' => []]],
            $this->personalData([], [])->of([7])
        );
    }

    /** @return array{names: string[], places: string[], phones: string[]} */
    private function details(): array
    {
        return $this->personalData([self::ORDER], [self::BILLING, self::SHIPPING])->of([1])[1];
    }

    private function personalData(array $orders, array $addresses): PersonalData
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnOnConsecutiveCalls($orders, $addresses);
        $orderResource = $this->createStub(OrderResource::class);
        $orderResource->method('getConnection')->willReturn($connection);
        $orderResource->method('getMainTable')->willReturn('sales_order');
        $orderResource->method('getTable')->willReturnArgument(0);

        return new PersonalData($orderResource);
    }
}
