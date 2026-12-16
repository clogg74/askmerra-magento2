<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Sales\Model\Order;

/**
 * Where an order stands, in AskMerra's words (docs/CONNECTOR_SPEC.md, "Orders in the chat").
 *
 * "shipped" means handed to the courier, which is all Magento knows: its "Complete" only says
 * invoiced and shipped. An order is "delivered" only by a status the store says means that. Weeks
 * later "handed to the courier" would sound as if the parcel was still on its way: an order that is
 * complete is then simply "completed".
 */
class StatusMapper
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const PARTLY_SHIPPED = 'partly_shipped';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const COMPLETED = 'completed';
    public const ON_HOLD = 'on_hold';
    public const CANCELED = 'canceled';
    public const REFUNDED = 'refunded';
    public const UNKNOWN = 'unknown';

    /** Orders that can still arrive: an estimated delivery means something for them. */
    private const ON_THE_WAY = [self::PENDING, self::PROCESSING, self::PARTLY_SHIPPED, self::SHIPPED];

    /**
     * @param bool $hasShipping false when no courier is involved: downloads, services, store pickup
     * @param string $handedOver Shipments::HANDED_OVER_*
     * @param bool $isRecent the parcel of a complete order may still be on its way
     * @param string[] $deliveredStatuses
     */
    public function map(
        string $state,
        string $status,
        bool $hasShipping,
        string $handedOver,
        bool $isRecent,
        array $deliveredStatuses
    ): string {
        if ($status !== '' && in_array($status, $deliveredStatuses, true)) {
            return self::DELIVERED;
        }

        // A new order too: with cash on delivery, an ERP may only write the tracking number and never
        // touch the order's state.
        $isOpen = in_array(
            $state,
            [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT, Order::STATE_PAYMENT_REVIEW, Order::STATE_PROCESSING],
            true
        );

        if ($isOpen && $hasShipping && $handedOver !== Shipments::HANDED_OVER_NONE) {
            return $handedOver === Shipments::HANDED_OVER_PARTLY ? self::PARTLY_SHIPPED : self::SHIPPED;
        }

        return match ($state) {
            Order::STATE_NEW, Order::STATE_PENDING_PAYMENT, Order::STATE_PAYMENT_REVIEW => self::PENDING,
            Order::STATE_PROCESSING => self::PROCESSING,
            Order::STATE_COMPLETE => $hasShipping && $isRecent ? self::SHIPPED : self::COMPLETED,
            Order::STATE_HOLDED => self::ON_HOLD,
            Order::STATE_CANCELED => self::CANCELED,
            Order::STATE_CLOSED => self::REFUNDED,
            default => self::UNKNOWN,
        };
    }

    public function isOnTheWay(string $status): bool
    {
        return in_array($status, self::ON_THE_WAY, true);
    }
}
