<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

use MizzeySite\Cart\CartLines;

/**
 * The mark of the order the Review step shows (specs/074 FR-004): its items with their options, quantities and amounts,
 * the codes, the charges, the delivery and its cost, the total and the currency. The page prints it inside the order
 * summary, so the figures and their mark are always drawn together; Place order sends it back, and CheckoutPayment
 * refuses an order whose cart no longer gives the same one.
 *
 * It is a keyed one-way digest, so it tells the page nothing. The language is no change: an item is named as CartLines
 * names it, the same in both languages, and no words count, the delivery estimate's included.
 */
final class ReviewMark
{
    /** The Store API payment_data key, and the Review form's field. */
    public const KEY = 'mizzey_review';

    /** The mark of a cart whose totals are calculated. */
    public static function of(\WC_Cart $cart): string
    {
        $money = static fn ($amount): string => number_format(round((float) $amount, wc_get_price_decimals()) + 0.0, wc_get_price_decimals(), '.', '');
        $lines = [];
        foreach ($cart->get_cart() as $line) {
            $item = CartLines::key((int) $line['product_id'], (int) ($line['variation_id'] ?? 0), (array) ($line['variation'] ?? []));
            $lines[] = implode('|', [$item, (string) $line['quantity'], $money($line['line_subtotal'] ?? 0), $money($line['line_subtotal_tax'] ?? 0)]);
        }
        $codes = [];
        foreach ($cart->get_applied_coupons() as $code) {
            $codes[] = implode('|', [(string) $code, $money($cart->get_coupon_discount_amount($code)), $money($cart->get_coupon_discount_tax_amount($code))]);
        }
        $fees = array_values(array_map(static fn ($fee): string => $money($fee->total ?? 0) . '|' . $money($fee->tax ?? 0), $cart->get_fees()));
        // The order of the lines is not part of what is bought.
        sort($lines);
        sort($codes);
        sort($fees);
        $delivery = ! $cart->needs_shipping() ? [] : [
            array_values(array_map('strval', array_filter((array) WC()->session?->get('chosen_shipping_methods', []), 'is_scalar'))),
            $money($cart->get_shipping_total()),
            $money($cart->get_shipping_tax()),
        ];

        return hash_hmac('sha256', (string) wp_json_encode([$lines, $codes, $fees, $delivery, $money($cart->get_total('edit')), get_woocommerce_currency()]), wp_salt('nonce'));
    }

    /**
     * Whether the payment data carries the mark of this cart. A request without one was never reviewed.
     *
     * @param array<mixed> $data the Store API's payment_data
     */
    public static function agrees(\WC_Cart $cart, array $data): bool
    {
        foreach ($data as $pair) {
            if (is_array($pair) && self::KEY === ($pair['key'] ?? '')) {
                return is_string($pair['value'] ?? null) && hash_equals(self::of($cart), $pair['value']);
            }
        }

        return false;
    }
}
