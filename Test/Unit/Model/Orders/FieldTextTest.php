<?php

declare(strict_types=1);

namespace AskMerra\Connector\Test\Unit\Model\Orders;

use AskMerra\Connector\Model\Catalog\TextCleaner;
use AskMerra\Connector\Model\Orders\FieldText;
use PHPUnit\Framework\TestCase;

class FieldTextTest extends TestCase
{
    private FieldText $text;

    protected function setUp(): void
    {
        $this->text = new FieldText(new TextCleaner());
    }

    public function testLine(): void
    {
        $lines = [
            'Parcel Express' => 'Parcel Express',
            "  Parcel Express          \t\r\n" => 'Parcel Express',
            "Parcel\x00\x07 Express\x1F" => 'Parcel Express',
            "\u{FEFF}Parcel\u{00A0}Exp\u{200B}ress" => 'Parcel Express',
            'Smith &amp; Sons' => 'Smith & Sons',
            '<b>Parcel</b> Express' => 'Parcel Express',
            "Parcel \xC3\x28 Express" => 'Parcel ?( Express',
            'Livrată' => 'Livrată',
            '' => null,
            '   ' => null,
            '-' => null,
            ' -- / . ' => null,
            '0' => null,
            '00.00.0000' => null,
            '2' => '2',
        ];

        foreach ($lines as $value => $expected) {
            self::assertSame($expected, $this->text->toLine((string) $value, 60), var_export($value, true));
        }

        self::assertNull($this->text->toLine(null, 60));
        self::assertSame(str_repeat('a', 60), $this->text->toLine(str_repeat('a', 300), 60));
    }

    public function testTrackingNumber(): void
    {
        $numbers = [
            '1Z999AA10123456784' => '1Z999AA10123456784',
            '  80000000000012          ' => '80000000000012',
            'RR 123 456 789 RO' => 'RR 123 456 789 RO',
            '0' => null,
            '000000' => null,
            '-' => null,
            'N/A' => null,
            'null' => null,
            '' => null,
        ];

        foreach ($numbers as $value => $expected) {
            self::assertSame($expected, $this->text->toTrackingNumber((string) $value), (string) $value);
        }

        self::assertNull($this->text->toTrackingNumber(null));
        // Cut short it would be somebody else's parcel.
        self::assertSame(str_repeat('9', 64), $this->text->toTrackingNumber(str_repeat('9', 64)));
        self::assertNull($this->text->toTrackingNumber(str_repeat('9', 65)));
    }

    public function testLink(): void
    {
        $links = [
            'https://track.example.com/?no=12' => 'https://track.example.com/?no=12',
            '   http://track.example.com/12      ' => 'http://track.example.com/12',
            'https://track.example.com/?no=12&amp;lang=ro' => 'https://track.example.com/?no=12&lang=ro',
            'https://track.example.com/?no=12&amp;amp;lang=ro' => 'https://track.example.com/?no=12&lang=ro',
            'https://track.example.com/?no=12&lang=ro' => 'https://track.example.com/?no=12&lang=ro',
            'HTTPS://track.example.com/12' => 'HTTPS://track.example.com/12',
            'https://track.example.com/?no=RR 12' => 'https://track.example.com/?no=RR%2012',
            'javascript:alert(1)' => null,
            ' JavaScript:alert(1)//https://track.example.com' => null,
            'java&#115;cript:alert(1)' => null,
            "java\nscript:alert(1)" => null,
            'data:text/html;base64,PHNjcmlwdD4=' => null,
            'ftp://track.example.com/12' => null,
            '//track.example.com/12' => null,
            'www.example.com/12' => null,
            'https://user:secret@track.example.com/' => null,
            'https://shop.example.com@evil.example/' => null,
            'https://track.example.com/"><script>' => null,
            "https://track.example.com/\x01" => null,
            'https://' => null,
            'https:track' => null,
            "https://track.example.com/\xC3\x28" => 'https://track.example.com/?(',
            '-' => null,
            '' => null,
        ];

        foreach ($links as $value => $expected) {
            self::assertSame($expected, $this->text->toLink((string) $value), var_export($value, true));
        }

        self::assertNull($this->text->toLink(null));
        self::assertNull($this->text->toLink('https://track.example.com/' . str_repeat('a', 2048)));
    }

    public function testEstimatedDelivery(): void
    {
        $values = [
            '2026-12-18' => '2026-12-18',
            '2026-12-18 00:00:00' => '2026-12-18',
            '2026-12-18T10:30:00.000' => '2026-12-18',
            '  Friday, 18 Dec   ' => 'Friday, 18 Dec',
            'vineri 18 dec' => 'vineri 18 dec',
            '18.12 - 20.12' => '18.12 - 20.12',
            // What databases and ERPs write for "no date".
            '0000-00-00' => null,
            '0000-00-00 00:00:00' => null,
            '1753-01-01 00:00:00' => null,
            '1900-01-01' => null,
            '01.01.1753' => null,
            '1/1/1900 12:00:00 AM' => null,
            // Before the order was placed.
            '2026-12-01' => null,
            '-' => null,
            '0' => null,
            '' => null,
        ];

        foreach ($values as $value => $expected) {
            self::assertSame($expected, $this->text->toEstimatedDelivery((string) $value, '2026-12-12', 60), (string) $value);
        }

        self::assertNull($this->text->toEstimatedDelivery(null, '2026-12-12', 60));
    }
}
