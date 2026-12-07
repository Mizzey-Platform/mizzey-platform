<?php

/**
 * Customer presentation of 010's statuses, shared by every account and tracking surface.
 * Register ids: ORD-01 to ORD-08, ORD-12, ORD-13. See specs/069, FR-004.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Orders;

defined('ABSPATH') || exit;

final class CustomerStatus
{
    public const ROUTE = ['processing', StatusModel::PREPARING, StatusModel::SHIPPED, StatusModel::OUT_FOR_DELIVERY, 'completed'];

    /**
     * The board's label, line, colour family, icon and step (0 means no timeline).
     * Partial refunds are presentation, never a new WooCommerce status. They keep the fulfilment step.
     *
     * @return array{status:string,label:string,line:string,tone:string,icon:string,step:int}
     */
    public static function get(string $status, bool $partlyRefunded = false): array
    {
        $status = StatusModel::bare($status);
        $status = match ($status) {
            'on-hold' => 'pending',
            StatusModel::COD_COLLECTED => 'completed',
            default => $status,
        };
        [$label, $line, $tone, $icon, $step] = match ($status) {
            'pending' => [_x('Pending payment', 'customer order status', 'mizzey-site'), __('We’re waiting for your payment to be confirmed.', 'mizzey-site'), 'pending', 'status-pending', 0],
            'failed' => [_x('Payment failed', 'customer order status', 'mizzey-site'), __('Your payment didn’t go through, so this order isn’t confirmed.', 'mizzey-site'), 'failed', 'status-failed', 0],
            'processing' => [_x('Confirmed', 'customer order status', 'mizzey-site'), __('Your order is confirmed.', 'mizzey-site'), 'active', 'status-confirmed', 1],
            StatusModel::PREPARING => [_x('Preparing', 'customer order status', 'mizzey-site'), __('We’re preparing your order.', 'mizzey-site'), 'active', 'status-preparing', 2],
            StatusModel::SHIPPED => [_x('Shipped', 'customer order status', 'mizzey-site'), __('Your order is with the carrier.', 'mizzey-site'), 'active', 'status-shipped', 3],
            StatusModel::OUT_FOR_DELIVERY => [_x('Out for delivery', 'customer order status', 'mizzey-site'), __('Your order is with the courier for delivery.', 'mizzey-site'), 'active', 'status-out-for-delivery', 4],
            'completed' => [_x('Delivered', 'customer order status', 'mizzey-site'), __('Your order was delivered.', 'mizzey-site'), 'delivered', 'status-delivered', 5],
            'cancelled' => [_x('Cancelled', 'customer order status', 'mizzey-site'), __('This order was cancelled.', 'mizzey-site'), 'cancelled', 'status-cancelled', 1],
            'refunded' => [_x('Refunded', 'customer order status', 'mizzey-site'), __('This order was refunded in full.', 'mizzey-site'), 'refund', 'status-refunded', 5],
            StatusModel::DELIVERY_FAILED => [_x('Returned to origin', 'customer order status', 'mizzey-site'), __('This order wasn’t delivered, and it has been returned to us.', 'mizzey-site'), 'returned', 'status-returned', 5],
            default => [__('Unknown at the moment', 'mizzey-site'), '', 'pending', 'status-pending', 0],
        };
        if ($partlyRefunded && in_array($status, self::ROUTE, true)) {
            $label = _x('Partly refunded', 'customer order status', 'mizzey-site');
            $line = __('Part of this order was refunded.', 'mizzey-site');
            $tone = 'refund';
            $icon = 'status-partly-refunded';
        }
        return compact('status', 'label', 'line', 'tone', 'icon', 'step');
    }

    /**
     * Pages pass the real order: its refund total decides the label, and 010's dates establish a refund's route.
     * A string is useful for the board's isolated components, where no order history exists.
     *
     * @return array{status:string,label:string,line:string,tone:string,icon:string,step:int,route:list<string>}
     */
    public static function view(\WC_Order|string $order): array
    {
        $view = self::get($order instanceof \WC_Order ? $order->get_status() : $order, $order instanceof \WC_Order && (float) $order->get_total_refunded() > 0);
        if ($order instanceof \WC_Order && 'refunded' === $view['status']) {
            $view['step'] = self::reached($order);
        }
        $view['route'] = 0 === $view['step'] ? [] : self::ROUTE;
        if ('cancelled' === $view['status']) {
            $reached = $order instanceof \WC_Order ? min(4, self::reached($order)) : 1;
            $view['step'] = $reached;
            $view['route'] = [...array_slice(self::ROUTE, 0, $reached), 'cancelled'];
        } elseif (StatusModel::DELIVERY_FAILED === $view['status']) {
            $view['route'][4] = StatusModel::DELIVERY_FAILED;
        } elseif ($order instanceof \WC_Order && 'refunded' === $view['status']) {
            $view['route'] = array_slice(self::ROUTE, 0, $view['step']);
            // A refund after a failed delivery must retain the non-delivery ending, even with stale delivery meta.
            if (null !== StatusModel::enteredAt($order, StatusModel::DELIVERY_FAILED)) {
                $view['step'] = 5;
                $view['route'] = [...array_slice(self::ROUTE, 0, 4), StatusModel::DELIVERY_FAILED];
            }
        }
        return $view;
    }

    /** Dates are evidence of fulfilment, never evidence inferred from a refund. */
    private static function reached(\WC_Order $order): int
    {
        $reached = null !== StatusModel::deliveredAt($order) ? 5 : 0;
        foreach (array_slice(self::ROUTE, 0, 4) as $index => $status) {
            if (null !== StatusModel::enteredAt($order, $status)) {
                $reached = max($reached, $index + 1);
            }
        }
        return $reached;
    }
}
