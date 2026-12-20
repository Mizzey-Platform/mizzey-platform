<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock;

use MizzeySite\Catalogue\CanonicalProduct;

defined('ABSPATH') || exit;

/**
 * No stock figure is shown to a shopper or given by the shop's public data: a status is asked, never a figure. The one
 * figure that stays is the cart's quantity limits on a line already in it. The product page's and Quick Look's stepper
 * offer a fixed most, never the count (ProductBuy::stock()).
 *
 * - **The stock format**: WooCommerce shows no amount outside wp-admin screens and its signed-in routes, which keep the
 *   stored setting. On the command line it reads as no amount too: change it on the settings screen.
 * - **The Store API's products**, in lists and in a cart's suggestions, say the most that may be asked for as if the stock were not counted. Only the answer
 *   changes: the cart's own check of an added item reads the same limit, so the limit itself is not filtered.
 * - **A variation's data** (`wc-ajax=get_variation` and the form's own) holds no most, unless it is sold one by one.
 * - **WooCommerce's messages** that print the figure say the shop's own words instead.
 *
 * Register ids: PLP-03, PDP-06 (AC-6 of specs/066-stage-2-shop-front), CART-10 (specs/018-cart).
 */
final class StockFigures
{
    /** What the Store API says for a product whose stock is not counted. */
    private const NO_LIMIT = 9999;

    /** Routes are matched as WordPress matches them, in any case. */
    private const STORE = '~^/wc/store/~i';

    private const STAFF = '~^/wc(?:/v\d+|-admin|-analytics)/~i';

    /** WooCommerce's messages that print a stock figure, and which of the shop's own words stands in their place. */
    private const MESSAGES = [
        'You cannot add that amount of &quot;%1$s&quot; to the cart because there is not enough stock (%2$s remaining).' => 'lower',
        'The maximum quantity of &quot;%1$s&quot; allowed in the cart is %2$s' => 'limit',
        'Sorry, we do not have enough "%1$s" in stock to fulfill your order (%2$s available). We apologize for any inconvenience caused.' => 'lower',
        'You cannot add that amount to the cart &mdash; we have %1$s in stock and you already have %2$s in your cart.' => 'held',
        '%d left in stock' => 'in',
    ];

    /** How many of WooCommerce's signed-in routes are being answered. */
    private static int $staff = 0;

    public static function register(): void
    {
        add_filter('pre_option_woocommerce_stock_format', [self::class, 'format']);
        add_filter('rest_request_before_callbacks', [self::class, 'staffRequest'], 1, 3);
        add_filter('rest_request_after_callbacks', [self::class, 'answer'], PHP_INT_MAX, 3);
        // The product data a block writes into the page asks the same route without the REST server.
        add_filter('woocommerce_hydration_request_after_callbacks', [self::class, 'answer'], PHP_INT_MAX, 3);
        add_filter('woocommerce_available_variation', [self::class, 'variation'], PHP_INT_MAX, 3);
        add_filter('gettext_woocommerce', [self::class, 'message'], PHP_INT_MAX, 2);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function format($value)
    {
        return self::staffScreen() || self::$staff > 0 ? $value : 'no_amount';
    }

    /**
     * WooCommerce's signed-in routes (the settings screens save through them) read and keep the stored setting.
     *
     * @param mixed $response
     * @param mixed $handler
     * @param mixed $request
     * @return mixed
     */
    public static function staffRequest($response, $handler, $request)
    {
        if ($request instanceof \WP_REST_Request && preg_match(self::STAFF, $request->get_route()) === 1) {
            self::$staff++;
        }

        return $response;
    }

    /**
     * @param mixed $response
     * @param mixed $handler
     * @param mixed $request
     * @return mixed
     */
    public static function answer($response, $handler, $request)
    {
        if (! $request instanceof \WP_REST_Request) {
            return $response;
        }
        if (preg_match(self::STAFF, $request->get_route()) === 1) {
            self::$staff = max(0, self::$staff - 1);
        } elseif ($response instanceof \WP_REST_Response && preg_match(self::STORE, $request->get_route()) === 1) {
            $response->set_data(self::without($response->get_data()));
        }

        return $response;
    }

    /**
     * The answer without the products' figures, wherever a product is in it: a list, a product, a cart's suggestions,
     * the cart inside a checkout's or a refusal's answer.
     *
     * @param mixed $data
     * @return mixed
     */
    private static function without($data)
    {
        if (is_array($data)) {
            return isset($data['add_to_cart']) ? self::item($data) : array_map([self::class, 'without'], $data);
        }
        if ($data instanceof \stdClass) {
            $data = clone $data;
            foreach (get_object_vars($data) as $key => $value) {
                $data->$key = self::without($value);
            }
        }

        return $data;
    }

    /**
     * @param mixed $data
     * @param mixed $parent
     * @param mixed $variation
     * @return mixed
     */
    public static function variation($data, $parent = null, $variation = null)
    {
        if (is_array($data) && ! self::staffScreen() && ! ($variation instanceof \WC_Product && $variation->is_sold_individually())) {
            $data['max_qty'] = '';
        }

        return $data;
    }

    /**
     * @param mixed $translation
     * @param mixed $text
     * @return mixed
     */
    public static function message($translation, $text)
    {
        $words = is_string($text) ? (self::MESSAGES[$text] ?? '') : '';
        if ($words === '' || self::staffScreen()) {
            return $translation;
        }

        return match ($words) {
            /* translators: %s: product name. */
            'lower' => __('We do not have that many of %s. Please choose a lower quantity.', 'mizzey-site'),
            /* translators: %s: product name. */
            'limit' => __('You have reached the limit for %s. Please choose a lower quantity.', 'mizzey-site'),
            /* translators: %2$s: how many the cart already holds. */
            'held'  => __('Your cart already holds %2$s of this product, and we do not have enough to add that many more. Please choose a lower quantity.', 'mizzey-site'),
            default => __('In stock', 'mizzey-site'),
        };
    }

    /**
     * @param mixed $item One product of the Store API's answer.
     * @return mixed
     */
    private static function item($item)
    {
        if (! is_array($item) || ! isset($item['id'], $item['add_to_cart']->maximum) || ! is_object($item['add_to_cart'])) {
            return $item;
        }
        $product = wc_get_product((int) $item['id']);
        if (! $product instanceof \WC_Product || $product->is_sold_individually()) {
            return $item;
        }
        // A translation's most is its original's figure (ProductBuy::cartLimit), even with no stock of its own.
        if (self::counted($product) || self::counted(CanonicalProduct::of($product->get_id()))) {
            $item['add_to_cart']          = clone $item['add_to_cart'];
            $item['add_to_cart']->maximum = self::NO_LIMIT;
        }

        return $item;
    }

    private static function counted(?\WC_Product $product): bool
    {
        return $product !== null && $product->managing_stock() && ! $product->backorders_allowed();
    }

    /** A screen of wp-admin, where staff keep the figures. An AJAX answer is the shop front's. */
    private static function staffScreen(): bool
    {
        return is_admin() && ! wp_doing_ajax();
    }
}
