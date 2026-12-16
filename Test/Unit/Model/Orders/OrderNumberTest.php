<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Orders\OrderNumber;
use PHPUnit\Framework\TestCase;

class OrderNumberTest extends TestCase
{
    private OrderNumber $orderNumber;

    protected function setUp(): void
    {
        $this->orderNumber = new OrderNumber();
    }

    public function testCleansWhatPeopleWrite(): void
    {
        $numbers = [
            '000123456' => '000123456',
            ' #000123456 ' => '000123456',
            '000 123 456' => '000123456',
            "#\u{00A0}123456\n" => '123456',
            'RO-2026/0012' => 'RO-2026/0012',
            '' => '',
            '#' => '',
            '%' => '',
            '00012345_' => '00012345_',
            "1' OR '1'='1" => '',
            "123\0" => '',
            "\xff\xfe" => '',
            '?' => '',
        ];

        foreach ($numbers as $written => $expected) {
            self::assertSame($expected, $this->orderNumber->clean((string) $written), var_export($written, true));
        }

        self::assertSame('', $this->orderNumber->clean(str_repeat('1', 51)));
    }

    public function testFindsTheOrderMeant(): void
    {
        // Newest first.
        $orders = ['a' => '2000123456', 'b' => '000923456', 'c' => '000123456', 'd' => 'WEB-77', 'e' => '123456'];

        // Exactly this number wins over newer orders that only end with it.
        self::assertSame('e', $this->orderNumber->find('123456', $orders));
        self::assertSame('c', $this->orderNumber->find('000123456', $orders));
        self::assertSame('d', $this->orderNumber->find('web-77', $orders));
        // Then the one that only has more zeros in front.
        unset($orders['e']);
        self::assertSame('c', $this->orderNumber->find('123456', $orders));
        // Then the newest one that ends with it.
        self::assertSame('a', $this->orderNumber->find('23456', $orders));
        self::assertSame('a', $this->orderNumber->find('3456', $orders));
    }

    public function testFewDigitsAreOnlyTheWholeNumber(): void
    {
        $orders = ['000001018', '000000018', '000000045'];

        self::assertSame(1, $this->orderNumber->find('18', $orders));
        self::assertSame(1, $this->orderNumber->find('018', $orders));
        self::assertSame(1, $this->orderNumber->find('0018', $orders));
        self::assertNull($this->orderNumber->find('8', $orders));
        self::assertNull($this->orderNumber->find('118', ['000000118118', '2118']));
        self::assertSame(1, $this->orderNumber->find('2118', ['000118118', '000002118']));
    }

    public function testFindsNothingForAnythingElse(): void
    {
        // In the middle, longer, another number, nothing.
        foreach (['1234', '10001234567', '9999', 'A1234567', '%', ''] as $number) {
            self::assertNull($this->orderNumber->find($number, ['0001234567', '000000045']), $number);
        }

        self::assertNull($this->orderNumber->find('000123456', []));
    }
}
