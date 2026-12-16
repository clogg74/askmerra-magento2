<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

/**
 * Finds the order a customer means by the number they give: people leave out the zeros at the start,
 * or say only the last digits.
 */
class OrderNumber
{
    /** Fewer digits at the end of a number could be anybody's guess. */
    private const MIN_LAST_DIGITS = 4;

    /** Without the "#" and the spaces people write; '' when it can't be an order number. */
    public function clean(string $number): string
    {
        $number = ltrim((string) preg_replace('/\s+/u', '', $number), '#');

        return preg_match('/^[\p{L}\p{N}._\/-]{1,50}$/u', $number) ? $number : '';
    }

    /**
     * The order with exactly this number, else the one that only has more zeros in front, else the
     * first one that ends with it.
     *
     * @param array<array-key, string> $orderNumbers of one customer, newest order first
     * @return int|string|null key of the order
     */
    public function find(string $number, array $orderNumbers): int|string|null
    {
        $rules = [static fn (string $orderNumber) => strcasecmp($orderNumber, $number) === 0];

        if (ctype_digit($number)) {
            $rules[] = static fn (string $orderNumber) => ltrim($orderNumber, '0') === ltrim($number, '0');

            if (strlen($number) >= self::MIN_LAST_DIGITS) {
                $rules[] = static fn (string $orderNumber) => str_ends_with($orderNumber, $number);
            }
        }

        foreach ($rules as $matches) {
            foreach ($orderNumbers as $key => $orderNumber) {
                if ($matches((string) $orderNumber)) {
                    return $key;
                }
            }
        }

        return null;
    }
}
