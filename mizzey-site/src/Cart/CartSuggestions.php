<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

defined('ABSPATH') || exit;

/**
 * Suggestions in the cart (CART-08) read the staff's related-products assignment, as D-19 item 3 rules: the products
 * in the cart's items' Upsells field (the Linked products tab), not the Cross-sells field, so staff keep one list.
 *
 * WooCommerce's cart takes its suggestions from `WC_Cart::get_cross_sells()`, which the classic cart's cross-sells and
 * the Store API cart's `cross_sells` (the cart block's suggestions) both read; its filter returns the assigned products
 * here, without those already in the cart, in the order assigned. A cart whose items have nothing assigned suggests
 * nothing: there is no automatic fallback (D-19).
 *
 * Register ids: CART-08. See specs/018-cart.
 */
final class CartSuggestions
{
    public static function register(): void
    {
        add_filter('woocommerce_cart_crosssell_ids', [self::class, 'assigned'], 10, 2);
    }

    /**
     * @param mixed $ids
     * @param mixed $cart
     * @return mixed
     */
    public static function assigned($ids, $cart)
    {
        if (! $cart instanceof \WC_Cart) {
            return $ids;
        }
        $inCart   = [];
        $assigned = [];
        foreach ($cart->get_cart() as $line) {
            $inCart[] = (int) $line['product_id'];
            $inCart[] = (int) $line['variation_id'];
            // Staff set the suggestions on the product in the default language; a translation may have none of its
            // own, so read the original's and show each in the shopper's language.
            $default  = apply_filters('wpml_default_language', null);
            $source   = (int) apply_filters('wpml_object_id', (int) $line['product_id'], 'product', true, $default);
            $product  = wc_get_product($source ?: (int) $line['product_id']);
            if ($product instanceof \WC_Product) {
                foreach ($product->get_upsell_ids() as $id) {
                    $assigned[] = (int) apply_filters('wpml_object_id', (int) $id, 'product', true);
                }
            }
        }

        return array_values(array_diff(array_unique($assigned), $inCart));
    }
}
