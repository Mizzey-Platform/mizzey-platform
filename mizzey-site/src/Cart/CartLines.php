<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

use MizzeySite\Catalogue\CanonicalProduct;

defined('ABSPATH') || exit;

/**
 * One item is one cart line (CART-14, "no duplicate line"), whatever path and language added it.
 *
 * WooCommerce names a line from the product, the variation and the chosen options joined in the order they came
 * (`WC_Cart::generate_cart_id()`, 11.1.0). The Store API (the card and the page's Add to Cart) sorts the options, the
 * add-to-cart address (Buy Now, the form without a script) keeps the product's own order, and the two languages have
 * two records, so one variation could stand on two lines. Here a line is named from the item itself: the canonical
 * product and variation (CanonicalProduct), and only the options the variation leaves open, sorted, each in the
 * canonical record's language. A cart that already holds an item twice, or under an older name, is settled as it
 * loads: the lines become one, their quantities added, one for an item sold one at a time. Prices and coupons are
 * never touched: each line is priced by WooCommerce, and the totals are calculated again.
 *
 * A line with data of its own (another plugin's) is not combined: only WooCommerce knows what makes it the same.
 *
 * Register ids: CART-14. See specs/018-cart.
 */
final class CartLines
{
    /**
     * What WooCommerce keeps on every line, and the price the line was added at (072 D6, also on every line); anything
     * else is the line's own data.
     */
    private const COMMON = ['key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax', CartAttention::ADDED];

    /** @var array<string,string> The names given in this request, by what was asked. */
    private static array $keys = [];

    public static function register(): void
    {
        add_filter('woocommerce_cart_id', [self::class, 'id'], 20, 5);
        add_action('woocommerce_cart_loaded_from_session', [self::class, 'settle'], 5);
    }

    /**
     * @param mixed $id
     * @param mixed $productId
     * @param mixed $variationId
     * @param mixed $variation
     * @param mixed $data
     * @return mixed
     */
    public static function id($id, $productId = 0, $variationId = 0, $variation = [], $data = [])
    {
        return is_array($data) && self::hasOwnData($data) ? $id : self::key((int) $productId, (int) $variationId, is_array($variation) ? $variation : []);
    }

    /**
     * Whether a line holds data of its own. `data_hash` is WooCommerce's, and WooCommerce Multilingual names a line
     * again after a language switch with nothing else as its data (`wcml_generate_cart_key()`).
     *
     * @param array<string,mixed> $data
     */
    private static function hasOwnData(array $data): bool
    {
        return array_diff_key($data, array_flip(self::COMMON)) !== [];
    }

    /** @param array<string,mixed> $variation The chosen options, by attribute key. */
    public static function key(int $productId, int $variationId, array $variation): string
    {
        // Asked several times for each line of a request; what names an item does not change within it.
        $asked = $productId . '|' . $variationId . '|' . wp_json_encode($variation);

        return self::$keys[$asked] ??= self::name($productId, $variationId, $variation);
    }

    /** @param array<string,mixed> $variation */
    private static function name(int $productId, int $variationId, array $variation): string
    {
        $parts = [self::canonical($productId)];
        if ($variationId > 0) {
            $parts[] = self::canonical($variationId);
            $open    = [];
            $fixed   = wc_get_product_variation_attributes($variationId);
            foreach ($variation as $key => $value) {
                $key = (string) $key;
                // An option the variation itself fixes says nothing more about the item.
                if ((string) ($fixed[$key] ?? '') === '' && (string) $value !== '') {
                    $open[] = $key . '=' . self::value($key, (string) $value, $productId);
                }
            }
            sort($open);
            array_push($parts, ...$open);
        }

        return md5(implode('_', $parts));
    }

    private static function canonical(int $id): int
    {
        $record = CanonicalProduct::of($id);

        return $record instanceof \WC_Product ? $record->get_id() : $id;
    }

    /** An open option's value, the same in both languages: its term, or its place in the product's own list. */
    private static function value(string $key, string $value, int $productId): string
    {
        $name = substr($key, strlen('attribute_'));
        if (taxonomy_exists($name)) {
            global $wpdb;
            // Asked of the tables: WordPress's own lookup answers in the page's language only.
            $term = (int) $wpdb->get_var($wpdb->prepare("SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s AND t.slug = %s", $name, $value)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

            return $term > 0 ? (string) (int) apply_filters('wpml_object_id', $term, $name, true, apply_filters('wpml_default_language', null)) : $value;
        }
        $at = array_search($value, self::options(wc_get_product($productId), $name), true);

        return $at === false ? $value : (string) (self::options(CanonicalProduct::of($productId), $name)[$at] ?? $value);
    }

    /**
     * A product's own (not shared) options of one attribute.
     *
     * @param mixed $product
     * @return list<string>
     */
    private static function options($product, string $name): array
    {
        $attribute = $product instanceof \WC_Product ? ($product->get_attributes()[$name] ?? null) : null;

        return $attribute instanceof \WC_Product_Attribute && ! $attribute->is_taxonomy() ? array_values(array_map('strval', $attribute->get_options())) : [];
    }

    /**
     * The lines with each item once, under its own name; the first line of an item keeps its place.
     *
     * @param array<string,array<string,mixed>> $lines
     * @return array<string,array<string,mixed>>
     */
    public static function combine(array $lines): array
    {
        $out = [];
        foreach ($lines as $key => $line) {
            if (! is_array($line) || empty($line['product_id'])) {
                $out[$key] = $line;
                continue;
            }
            if (! self::hasOwnData($line)) {
                $key = self::key((int) $line['product_id'], (int) ($line['variation_id'] ?? 0), (array) ($line['variation'] ?? []));
            }
            if (isset($out[$key])) {
                $product               = wc_get_product((int) (($line['variation_id'] ?? 0) ?: $line['product_id']));
                $together              = $out[$key]['quantity'] + ($line['quantity'] ?? 0);
                $out[$key]['quantity'] = $product instanceof \WC_Product && $product->is_sold_individually() ? 1 : $together;
                continue;
            }
            $line['key'] = $key;
            $out[$key]   = $line;
        }

        return $out;
    }

    /**
     * Settle a cart as it loads.
     *
     * @param mixed $cart
     */
    public static function settle($cart): void
    {
        if (! $cart instanceof \WC_Cart || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        $lines   = $cart->get_cart_contents();
        $settled = self::combine($lines);
        if (array_keys($lines) === array_keys($settled)) {
            return;
        }
        $cart->set_cart_contents($settled);
        // With no totals kept, WooCommerce calculates them and saves the cart as it finishes loading.
        WC()->session->set('cart_totals', null);
        // The account's saved cart is settled with it: a later sign-in would otherwise add the old lines again.
        $userId = get_current_user_id();
        if ($userId > 0 && apply_filters('woocommerce_persistent_cart_enabled', true)) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own.
            update_user_meta($userId, '_woocommerce_persistent_cart_' . get_current_blog_id(), ['cart' => $cart->get_cart_for_session()]);
        }
    }
}
