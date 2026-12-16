<?php

declare(strict_types=1);

namespace AskMerra\Connector\Model\Orders;

use Magento\Sales\Model\Order;

/**
 * Where an order stands, in AskMerra's words (docs/CONNECTOR_SPEC.md, "Orders in the chat").
 *
 * "shipped" means handed to the courier, which is all Magento knows: its "Complete" only says
 * invoiced and shipped. An order is "delivered" only by a status the store says means that.
 */
class StatusMapper
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const COMPLETED = 'completed';
    public const ON_HOLD = 'on_hold';
    public const CANCELED = 'canceled';
    public const REFUNDED = 'refunded';
    public const UNKNOWN = 'unknown';

    /** Orders that can still arrive: an estimated delivery means something for them. */
    private const ON_THE_WAY = [self::PENDING, self::PROCESSING, self::SHIPPED];

    /**
     * @param bool $hasShipping false when no courier is involved: downloads, services, store pickup
     * @param bool $isHandedOver the order has a Magento shipment, or a tracking number that the store
     *                           says means the same
     * @param string[] $deliveredStatuses
     */
    public function map(
        string $state,
        string $status,
        bool $hasShipping,
        bool $isHandedOver,
        array $deliveredStatuses
    ): string {
        if ($status !== '' && in_array($status, $deliveredStatuses, true)) {
            return self::DELIVERED;
        }

        return match ($state) {
            Order::STATE_NEW, Order::STATE_PENDING_PAYMENT, Order::STATE_PAYMENT_REVIEW => self::PENDING,
            Order::STATE_PROCESSING => $hasShipping && $isHandedOver ? self::SHIPPED : self::PROCESSING,
            Order::STATE_COMPLETE => $hasShipping ? self::SHIPPED : self::COMPLETED,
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
