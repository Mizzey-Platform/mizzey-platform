<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

use MizzeySite\Storefront\ProductPage;

defined('ABSPATH') || exit;

/**
 * Buy Now when the item is already in the cart (PDP-09, the owner's ruling of 28 November 2026): checkout opens and the
 * item is not added again. A quantity on the page higher than the cart line's raises the line to it; a lower one never
 * lowers it. Another variation is another line.
 *
 * The address of specs/055 stays WooCommerce's own (`?add-to-cart=`), read here just before WooCommerce reads it: a line
 * that already holds enough goes straight to checkout; otherwise only what is missing is left to add, through
 * WooCommerce and the stock source (specs/062) as any add. The result is the quantity asked, so a second press of the
 * same button finds it there and adds nothing.
 *
 * Register ids: PDP-09. See specs/055-product-page and specs/066-stage-2-shop-front, slice 9.
 */
final class BuyNow
{
    public static function register(): void
    {
        // After the cart is loaded (wp_loaded, 10), before WooCommerce's own add-to-cart (wp_loaded, 20).
        add_action('wp_loaded', [self::class, 'handle'], 15);
    }

    // phpcs:disable WordPress.Security.NonceVerification -- an add-to-cart address, as WooCommerce's own.
    public static function handle(): void
    {
        $asked = isset($_REQUEST[ProductPage::BUY_NOW], $_REQUEST['add-to-cart']) && is_string($_REQUEST[ProductPage::BUY_NOW]) ? wp_unslash($_REQUEST[ProductPage::BUY_NOW]) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if ($asked !== '1' || ! is_numeric($_REQUEST['add-to-cart']) || ! function_exists('WC') || ! WC()->cart) {
            return;
        }
        $chosen = [];
        foreach ($_REQUEST as $key => $value) {
            if (is_string($value) && strpos((string) $key, 'attribute_') === 0) {
                $chosen[sanitize_title(wp_unslash((string) $key))] = wp_unslash($value); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
            }
        }
        $missing = self::missing(
            (int) apply_filters('woocommerce_add_to_cart_product_id', absint(wp_unslash($_REQUEST['add-to-cart']))), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own.
            isset($_REQUEST['variation_id']) && is_scalar($_REQUEST['variation_id']) ? absint(wp_unslash($_REQUEST['variation_id'])) : 0,
            $chosen,
            isset($_REQUEST['quantity']) && is_scalar($_REQUEST['quantity']) ? (int) wc_stock_amount(wp_unslash($_REQUEST['quantity'])) : 1, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            WC()->cart
        );
        if ($missing === null) {
            return;
        }
        if ($missing === 0) {
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        }
        $_REQUEST['quantity'] = (string) $missing;
    }
    // phpcs:enable

    /**
     * How many more of the item the cart needs to hold the quantity asked: none when it holds enough, null when the item
     * is not in the cart.
     *
     * @param array<string,string> $chosen
     */
    public static function missing(int $productId, int $variationId, array $chosen, int $quantity, \WC_Cart $cart): ?int
    {
        $product = wc_get_product($variationId > 0 ? $variationId : $productId);
        if (! $product instanceof \WC_Product) {
            return null;
        }
        if ($product instanceof \WC_Product_Variation) {
            $variationId = $product->get_id();
            $productId   = $product->get_parent_id();
        }
        $key  = $cart->find_product_in_cart(CartLines::key($productId, $variationId, $chosen));
        $line = $key !== '' ? $cart->get_cart_item($key) : [];
        if ($line === []) {
            return null;
        }
        $wanted = $product->is_sold_individually() ? 1 : max(1, $quantity);

        return max(0, $wanted - (int) $line['quantity']);
    }
}
