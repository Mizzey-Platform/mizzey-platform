<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Payments;

use MizzeySite\Orders\RefundReference;

defined('ABSPATH') || exit;

/**
 * Refunds made from the order screen, counted once. WooCommerce records the refund and asks the gateway to make it;
 * the provider then sends a notice of the same refund, which a gateway can record a second time. The refund takes the
 * order's payment lock, so its notice waits until the refund is saved; the provider's reference for it is kept from
 * the gateway's own order note; and the gate acknowledges that notice without passing it on.
 *
 * Register ids: PAY-05, PAY-07, PAY-08, PAY-17. See specs/028-payments.
 */
final class RefundLedger
{
    public const MADE_HERE = '_mizzey_refund_made_here';
    private const RESERVED = '_mizzey_refund_reserved';
    private const REPORTED = '_mizzey_refund_reported';

    /** Reserve before dispatch, then retain the refund's own reference if the answer is inconclusive. */
    public static function reserve(\WC_Order $order, PaymentEvent $sale, int $cents, ?string $reference = null): void
    {
        $pending = $order->get_meta(self::RESERVED, true) ?: [];
        $pending[$sale->key()] = [
            'provider'  => $sale->provider,
            'cart'      => $sale->signed['provider_order'],
            'currency'  => $sale->currency,
            'amount'    => $cents,
            'reference' => $reference,
        ];
        $order->update_meta_data(self::RESERVED, $pending);
        $order->save_meta_data();
    }

    public static function reserved(\WC_Order $order, string $saleKey): bool
    {
        return isset($order->get_meta(self::RESERVED, true)[$saleKey]);
    }

    public static function release(\WC_Order $order, string $saleKey): void
    {
        $pending = $order->get_meta(self::RESERVED, true) ?: [];
        unset($pending[$saleKey]);
        $order->update_meta_data(self::RESERVED, $pending);
        $order->save_meta_data();
    }

    /** A matching amount alone cannot distinguish a separate dashboard refund from the outstanding request. */
    public static function matchingSale(\WC_Order $order, PaymentEvent $refund): ?string
    {
        $pending = $order->get_meta(self::RESERVED, true);
        if (! is_array($pending) || $refund->outcome !== PaymentEvent::SUCCESS || self::madeHere($order, $refund->reference)) {
            return null;
        }
        $match = null;
        foreach ($pending as $key => $request) {
            if (($request['reference'] ?? null) === $refund->reference
                && $request['provider'] === $refund->provider && $request['cart'] === ($refund->signed['provider_order'] ?? '')
                && $request['currency'] === $refund->currency && $request['amount'] === $refund->amountCents) {
                if ($match !== null || $key === self::saleKey($refund->provider, $refund->reference)) {
                    return null;
                }
                $match = $key;
            }
        }

        return $match;
    }

    public static function saleKey(string $provider, string $reference): string
    {
        return $provider . ':' . PaymentEvent::PAYMENT . ':' . $reference;
    }

    /** A notice and a direct answer for the same refund must agree on which order first claimed it. */
    public static function newReference(\WC_Order $order, string $provider, string $reference): bool
    {
        $key = $provider . ':' . PaymentEvent::REFUND . ':' . $reference;
        if (self::madeHere($order, $reference) || ! PaymentGate::lock('r' . md5($key)) || PaymentRecord::ownerOf($key) !== 0) {
            return false;
        }
        $orders = wc_get_orders([
            'type'       => 'shop_order',
            'status'     => 'any',
            'limit'      => 1,
            'return'     => 'ids',
            'meta_query' => [['key' => self::MADE_HERE, 'value' => $reference]],
        ]);

        return $orders === [];
    }

    /** Refunds learned from the provider, separate from those approved in the original request. */
    public static function reported(\WC_Order $order, string $saleKey): int
    {
        $totals = $order->get_meta(self::REPORTED, true);
        if (isset($totals[$saleKey])) {
            return (int) $totals[$saleKey];
        }

        // Seed the first total from earlier dashboard notices. WooCommerce can already have saved the refund
        // now being requested, so counting all of the order's refunds would subtract that one twice.
        $cents = 0;
        foreach ($order->get_refunds() as $refund) {
            $stamp = RefundReference::of($refund);
            if ($stamp['source'] === RefundReference::BY_DASHBOARD && self::saleKey($order->get_payment_method(), $stamp['payment']) === $saleKey) {
                $cents += (int) round(wc_add_number_precision((float) $refund->get_amount()));
            }
        }

        return $cents;
    }

    public static function report(\WC_Order $order, string $saleKey, PaymentEvent $refund): void
    {
        $totals = $order->get_meta(self::REPORTED, true) ?: [];
        $totals[$saleKey] = self::reported($order, $saleKey) + $refund->amountCents;
        $order->update_meta_data(self::REPORTED, $totals);
        if (self::reserved($order, $saleKey) && self::matchingSale($order, $refund) === $saleKey) {
            self::release($order, $saleKey);
            PaymentRecord::clearFlag($order, 'refund-' . $saleKey);
        }
        self::record($order, $refund->reference);
    }

    public static function register(): void
    {
        add_action('woocommerce_create_refund', [self::class, 'lockOrder'], 0, 2);
        add_filter('woocommerce_new_order_note_data', [self::class, 'captureReference'], 10, 2);
    }

    /**
     * @param mixed $refund
     * @param mixed $args
     * @throws \Exception When another payment request holds the order; `wc_create_refund()` returns it as its error.
     */
    public static function lockOrder($refund, $args): void
    {
        $order = is_array($args) ? wc_get_order((int) ($args['order_id'] ?? 0)) : null;
        if (! $order instanceof \WC_Order || PaymentGate::providerFor($order) === null) {
            return;
        }
        if (! PaymentGate::lock('o' . $order->get_id())) {
            throw new \Exception(esc_html__('A payment update for this order is in progress. Try the refund again in a moment.', 'mizzey-site'));
        }
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function captureReference($data, $args)
    {
        $order = is_array($args) ? wc_get_order((int) ($args['order_id'] ?? 0)) : null;
        if (! is_array($data) || ! $order instanceof \WC_Order) {
            return $data;
        }
        $provider = PaymentGate::providerFor($order);
        $reference = $provider !== null ? $provider->refundReferenceInNote((string) ($data['comment_content'] ?? '')) : null;
        if ($reference !== null && ! self::madeHere($order, $reference)) {
            $order->add_meta_data(self::MADE_HERE, $reference, false);
            $order->save_meta_data();
        }
        if ($reference !== null) {
            RefundReference::fromGateway($order, $reference);
        }

        return $data;
    }

    /** Keep a refund the layer made itself, so the provider's notice of it is acknowledged and not recorded again. */
    public static function record(\WC_Order $order, string $reference): void
    {
        if (! self::madeHere($order, $reference)) {
            $order->add_meta_data(self::MADE_HERE, $reference, false);
            $order->save_meta_data();
        }
    }

    public static function madeHere(\WC_Order $order, string $reference): bool
    {
        foreach ($order->get_meta(self::MADE_HERE, false) as $meta) {
            if ((string) $meta->value === $reference) {
                return true;
            }
        }

        return false;
    }
}
