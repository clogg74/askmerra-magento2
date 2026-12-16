<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use AskMerra\Connector\Model\Catalog\TextCleaner;

/**
 * Text that an ERP or another module wrote on an order, made fit to show. It comes as it is: padded
 * with spaces, "-" or "0" for nothing, links copied out of HTML or not links at all.
 */
class FieldText
{
    private const MAX_TRACKING_NUMBER = 64;
    private const MAX_LINK = 2048;

    /** Years databases and ERPs write for "no date" (1 January 1753, 1900...). */
    private const NO_DATE = '/\b(0000|0001|1753|1899|1900|1970)\b/';

    public function __construct(private readonly TextCleaner $textCleaner)
    {
    }

    /** One line of plain text; null when it says nothing ("-", "0", "00.00.0000"). */
    public function toLine(?string $value, int $maxLength): ?string
    {
        // Control characters end a word, invisible ones (zero-width spaces...) don't.
        $value = preg_replace(['/\p{Cc}+/u', '/\p{Cf}+/u'], [' ', ''], mb_scrub((string) $value, 'UTF-8'));
        $line = $this->textCleaner->toLine($value, $maxLength);

        return $line !== null && preg_match('/\p{L}|[1-9]/u', $line) ? $line : null;
    }

    /** A tracking number, whole or not at all: cut short it could be another parcel's. */
    public function toTrackingNumber(?string $value): ?string
    {
        $number = $this->toLine($value, self::MAX_TRACKING_NUMBER + 1);

        // "N/A", "null"... stand for no number.
        return $number !== null
            && preg_match('/[1-9]/', $number)
            && $number === $this->textCleaner->limit($number, self::MAX_TRACKING_NUMBER)
                ? $number
                : null;
    }

    /** A web address (http or https), or null: the customer opens it. */
    public function toLink(?string $value): ?string
    {
        $link = html_entity_decode(mb_scrub((string) $value, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // "&amp;amp;" was encoded twice.
        $link = str_replace(['&amp;', ' '], ['&', '%20'], trim($link));

        if (strlen($link) > self::MAX_LINK || preg_match('/[\s\p{Cc}\p{Cf}<>"\\\\]/u', $link)) {
            return null;
        }

        $parts = parse_url($link);

        return is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && !isset($parts['pass'])
                ? $link
                : null;
    }

    /**
     * When a parcel should arrive, as the store wrote it ("Friday, 18 Dec"); the day alone when it is
     * a date. Null for "no date" and for a date before the order.
     *
     * @param string $orderedOn YYYY-MM-DD
     */
    public function toEstimatedDelivery(?string $value, string $orderedOn, int $maxLength): ?string
    {
        $text = $this->toLine($value, $maxLength);

        if ($text === null || preg_match(self::NO_DATE, $text)) {
            return null;
        }

        if (!preg_match('/^(\d{4}-\d{2}-\d{2})([ T]\d{2}:\d{2}[\d:.]*)?$/', $text, $date)) {
            return $text;
        }

        return $date[1] >= $orderedOn ? $date[1] : null;
    }
}
