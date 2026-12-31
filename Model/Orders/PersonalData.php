<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/**
 * Keeps the customer's own details out of what leaves the store. An order column holds whatever an ERP
 * or another module wrote in it, whatever the column is called; a tracking number is typed by hand in
 * the admin, and a courier's tracking link may carry the postcode. A text is left out when it holds one
 * of the order's names, its company, street, city, postcode, phone or VAT number, or any e-mail address
 * or phone number written with its country code.
 */
class PersonalData
{
    /** Shorter names and places would match ordinary words. */
    private const MIN_LENGTH = 3;

    /** Phone numbers are compared by their last digits: the same with or without the country code. */
    private const PHONE_DIGITS = 8;

    /** Parts of names that are ordinary words too: van der Berg, de la Cruz. */
    private const NAME_PARTICLES = [
        'van', 'der', 'den', 'von', 'zur', 'del', 'della', 'delle', 'dei', 'des', 'dos', 'das', 'ten', 'ter', 'bin', 'ibn',
        'san', 'santa', 'saint', 'sainte',
    ];

    private const EMAIL = '/[^\s@<>()"\'\/?#&=:]+@[^\s@<>()"\'\/?#&=:]+\.[^\W\d_]{2,}/u';

    /** +40 712 345 678, (+40) 712.345.678 */
    private const INTERNATIONAL_PHONE = '/\+\s?\(?\d(?:[\s().\/-]{0,2}\d){7,}/';

    /** Digits, also written in groups: 0712 345 678. */
    private const DIGITS = '/\d(?:[\s().\/-]{0,2}\d)*/';

    private const NO_DETAILS = ['names' => [], 'places' => [], 'phones' => []];

    private ?\Transliterator $transliterator = null;

    public function __construct(private readonly OrderResource $orderResource)
    {
    }

    /**
     * What the checks look for in the texts of these orders: the customer's name on the order, the names,
     * company, street, city, postcode, phone and VAT number of its billing and shipping addresses.
     *
     * @param int[] $orderIds
     * @return array<int, array{names: string[], places: string[], phones: string[]}> by order id
     */
    public function of(array $orderIds): array
    {
        if (!$orderIds) {
            return [];
        }

        $details = array_fill_keys($orderIds, self::NO_DETAILS);
        $connection = $this->orderResource->getConnection();
        $orders = $connection->fetchAll(
            $connection->select()
                ->from(
                    $this->orderResource->getMainTable(),
                    ['entity_id', 'customer_firstname', 'customer_middlename', 'customer_lastname', 'customer_taxvat']
                )
                ->where('entity_id IN (?)', $orderIds, \Zend_Db::INT_TYPE)
        );

        foreach ($orders as $row) {
            $id = (int) $row['entity_id'];
            $this->addNames($details[$id], [$row['customer_firstname'], $row['customer_middlename'], $row['customer_lastname']]);
            $this->addNumber($details[$id], $row['customer_taxvat']);
        }

        $addresses = $connection->fetchAll(
            $connection->select()
                ->from(
                    $this->orderResource->getTable('sales_order_address'),
                    ['parent_id', 'firstname', 'middlename', 'lastname', 'company', 'street', 'city', 'postcode', 'telephone', 'fax', 'vat_id']
                )
                ->where('parent_id IN (?)', $orderIds, \Zend_Db::INT_TYPE)
        );

        foreach ($addresses as $row) {
            $id = (int) $row['parent_id'];
            $this->addNames($details[$id], [$row['firstname'], $row['middlename'], $row['lastname']]);

            // Magento keeps the lines of the street in one field.
            foreach ([$row['company'], ...explode("\n", (string) $row['street']), $row['city']] as $place) {
                $this->addPlace($details[$id], $place);
            }

            // A postcode is written with and without its space: 1234 AB, 1234AB.
            $this->addNumber($details[$id], $row['postcode']);
            $this->addNumber($details[$id], $row['vat_id']);
            $this->addPhone($details[$id], $row['telephone']);
            $this->addPhone($details[$id], $row['fax']);
        }

        return array_map(
            static fn (array $order): array => array_map(
                static fn (array $list): array => array_values(array_unique($list)),
                $order
            ),
            $details
        );
    }

    /**
     * Whether a text holds one of the order's details, or any e-mail address or phone number with its
     * country code. $withNames false for texts out of a list, such as couriers' names: Fan Courier is
     * not about a customer called Fan.
     *
     * @param array{names: string[], places: string[], phones: string[]} $details of()
     */
    public function isInText(mixed $text, array $details, bool $withNames = true): bool
    {
        if (!is_scalar($text) || trim((string) $text) === '') {
            return false;
        }

        $text = (string) $text;

        return preg_match(self::EMAIL, $text) === 1
            || preg_match(self::INTERNATIONAL_PHONE, $text) === 1
            || $this->holds($text, $details, $withNames);
    }

    /**
     * Whether a link carries one of the order's places or phone numbers (a postcode, for example), or an
     * e-mail address. Not names: a courier called Post has links on post.example.com.
     *
     * @param array{names: string[], places: string[], phones: string[]} $details of()
     */
    public function isInLink(mixed $url, array $details): bool
    {
        if (!is_scalar($url) || trim((string) $url) === '') {
            return false;
        }

        // %20 and + are spaces in a link.
        $text = rawurldecode(str_replace('+', ' ', html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return preg_match(self::EMAIL, $text) === 1 || $this->holds($text, $details, false);
    }

    private function holds(string $text, array $details, bool $withNames): bool
    {
        $details += self::NO_DETAILS;
        // Whole words only: a city "Arad" is not in "Aradeo".
        $words = ' ' . $this->normalize($text) . ' ';

        foreach ($withNames ? array_merge($details['names'], $details['places']) : $details['places'] as $detail) {
            if (str_contains($words, ' ' . $detail . ' ')) {
                return true;
            }
        }

        if ($details['phones'] === [] || !preg_match_all(self::DIGITS, $text, $matches)) {
            return false;
        }

        foreach ($matches[0] as $group) {
            $digits = (string) preg_replace('/\D+/', '', $group);

            foreach ($details['phones'] as $phone) {
                if (str_contains($digits, $phone)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function addNames(array &$details, array $names): void
    {
        foreach ($names as $name) {
            foreach (explode(' ', $this->normalize((string) $name)) as $word) {
                if (mb_strlen($word) >= self::MIN_LENGTH && !in_array($word, self::NAME_PARTICLES, true)) {
                    $details['names'][] = $word;
                }
            }
        }
    }

    private function addPlace(array &$details, mixed $place): void
    {
        $place = $this->normalize((string) $place);

        if (mb_strlen($place) >= self::MIN_LENGTH) {
            $details['places'][] = $place;
        }
    }

    /** A postcode or a VAT number: as written and without spaces; a long one also by its digits. */
    private function addNumber(array &$details, mixed $number): void
    {
        $this->addPlace($details, $number);
        $this->addPlace($details, str_replace(' ', '', $this->normalize((string) $number)));
        $this->addPhone($details, $number);
    }

    private function addPhone(array &$details, mixed $phone): void
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) >= self::PHONE_DIGITS) {
            $details['phones'][] = substr($digits, -self::PHONE_DIGITS);
        }
    }

    /** Lower case, without accents, the words separated by one space. */
    private function normalize(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $this->transliterator ??= \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC; Latin-ASCII') ?: null;
        $ascii = $this->transliterator?->transliterate($text);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(is_string($ascii) ? $ascii : $text)));
    }
}
