<?php
/**
 * Undo restores through WooCommerce, from a copy of each removed line kept in the session for ten minutes:
 * WooCommerce itself forgets its removed lines on the next page view (072 FR-003).
 */
declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Utilities\QuantityLimits;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Wishlist\Wishlist;

defined('ABSPATH') || exit;

final class CartChanges
{
    private const ORDER = 'mizzey_cart_order';
    private const REMOVED = 'mizzey_cart_removed';
    private const GROUP = 'mizzey_removed_group';
    private const KEEP = 10 * MINUTE_IN_SECONDS;
    private const MOST = 50;

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('woocommerce_remove_cart_item', [self::class, 'remember'], 10, 2);
        add_action('woocommerce_restore_cart_item', [self::class, 'reorder'], 10, 2);
        add_action('wp_loaded', [self::class, 'form'], 16);
    }

    public static function routes(): void
    {
        $write = ['methods' => 'POST', 'permission_callback' => [self::class, 'allowed']];
        register_rest_route('mizzey/v1', '/cart/remove-all', $write + ['callback' => [self::class, 'removeAll']]);
        register_rest_route('mizzey/v1', '/cart/undo', $write + [
            'callback' => [self::class, 'undo'],
            'args' => ['keys' => [
                'required' => true, 'type' => 'array', 'minItems' => 1, 'maxItems' => self::MOST, 'uniqueItems' => true,
                'items' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'],
            ]],
        ]);
    }

    /** Only this visitor's cart, with the same session nonce as the native cart form. */
    public static function allowed(\WP_REST_Request $request): true|\WP_Error
    {
        if (! WC()->cart) {
            wc_load_cart();
        }
        return wp_verify_nonce((string) $request->get_header('X-Mizzey-Nonce'), 'woocommerce-cart')
            ? true : new \WP_Error('mizzey_cart_nonce', __('Please reload the page and try again.', 'mizzey-site'), ['status' => 403]);
    }

    /** Runs while the line is still in the cart: keep a copy of it, without its product object. */
    public static function remember(string $key, \WC_Cart $cart): void
    {
        $kept = self::kept();
        $line = $cart->get_cart_contents()[$key] ?? null;
        if (is_array($line)) {
            unset($line['data']);
            unset($kept[$key]);
            $kept[$key] = ['line' => $line, 'at' => time()];
            $kept = array_slice($kept, -self::MOST, null, true);
        }
        WC()->session->set(self::REMOVED, $kept);
        $known = $cart->get_cart_contents() + $kept;
        $order = array_intersect_key((array) WC()->session->get(self::ORDER, []), $known);
        WC()->session->set(self::ORDER, $order + array_fill_keys(array_keys($known), true));
    }

    /** Before woocommerce_cart_item_restored persists the customer's cart. */
    public static function reorder(string $key, \WC_Cart $cart): void
    {
        $kept = self::kept();
        unset($kept[$key]);
        WC()->session->set(self::REMOVED, $kept);
        $lines = $cart->get_cart_contents();
        $order = array_intersect_key((array) WC()->session->get(self::ORDER, []), $lines);
        $cart->set_cart_contents(array_replace($order, $lines));
    }

    /** The removed lines still within their ten minutes, oldest first. */
    private static function kept(): array
    {
        $kept = WC()->session ? (array) WC()->session->get(self::REMOVED, []) : [];
        $since = time() - self::KEEP;
        return array_filter($kept, static fn ($entry): bool => is_array($entry) && is_array($entry['line'] ?? null) && (int) ($entry['at'] ?? 0) > $since);
    }

    /** The no-script Undo's group while it can still be restored whole; a group that cannot is forgotten. */
    public static function group(): array
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        $keys = WC()->session ? (array) WC()->session->get(self::GROUP, []) : [];
        if (! $keys) {
            return [];
        }
        if (! $cart instanceof \WC_Cart || count(array_intersect_key(self::kept(), array_flip($keys))) !== count($keys)
            || array_intersect_key($cart->get_cart(), array_flip($keys))) {
            WC()->session->set(self::GROUP, null);
            return [];
        }
        return $keys;
    }

    public static function removeAll(): \WP_REST_Response
    {
        $cart = WC()->cart;
        $keys = array_keys($cart->get_cart());
        foreach ($keys as $key) {
            $cart->remove_cart_item($key);
        }
        $cart->calculate_totals();
        return new \WP_REST_Response(['keys' => $keys]);
    }

    public static function undo(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        return self::restore($request['keys']);
    }

    /** Validate the whole group before restoring any line. Never take quantities or options from the request. */
    private static function restore(array $keys): \WP_REST_Response|\WP_Error
    {
        $cart = WC()->cart;
        $current = $cart->get_cart();
        $wanted = array_map(static fn (array $entry): array => $entry['line'], array_intersect_key(self::kept(), array_flip($keys)));
        if (! $wanted || count($wanted) !== count($keys) || array_intersect_key($current, $wanted) || ! self::available($wanted, $cart)) {
            return new \WP_Error('mizzey_cart_changed', __('Something went wrong with your cart. Please try again.', 'mizzey-site'), ['status' => 409]);
        }
        // WooCommerce restores only from its own removed lines, which it clears on other page views.
        $cart->set_removed_cart_contents($wanted + $cart->get_removed_cart_contents());
        foreach ($keys as $key) {
            $cart->restore_cart_item($key);
        }
        $cart->calculate_totals();
        return new \WP_REST_Response(['keys' => $keys]);
    }

    private static function available(array $lines, \WC_Cart $cart): bool
    {
        $limits = new QuantityLimits();
        $gateway = StockGateway::make();
        $wanted = [];
        foreach ($lines as $line) {
            $id = (int) ($line['variation_id'] ?: $line['product_id']);
            $product = wc_get_product($id);
            $identity = StockIdentity::resolve($id)?->id ?? -$id;
            $wanted[$identity] = ($wanted[$identity] ?? 0) + (int) $line['quantity'];
            if (! $product || ! $product->is_purchasable() || ! $product->is_in_stock()
                || is_wp_error($limits->validate_cart_item_quantity($line['quantity'], $line + ['data' => $product]))) {
                return false;
            }
            // Refuse only on a shortfall the stock source states. A silent source leaves WooCommerce's answer above.
            if ($gateway->level($id)->isKnown() && null !== AddToCartStock::problem($id, $wanted[$identity], $cart, $gateway)) {
                return false;
            }
        }
        return true;
    }

    public static function form(): void
    {
        if (! isset($_POST['mizzey_move']) && ! isset($_POST['mizzey_clear']) && ! isset($_POST['mizzey_restore'])) {
            return;
        }
        $nonce = sanitize_text_field(wp_unslash($_POST['woocommerce-cart-nonce'] ?? ''));
        if (! wp_verify_nonce($nonce, 'woocommerce-cart') || ! function_exists('WC') || ! WC()->cart instanceof \WC_Cart) {
            return;
        }
        unset($_REQUEST['update_cart'], $_POST['update_cart']);
        if (isset($_POST['mizzey_clear'])) {
            $keys = self::removeAll()->get_data()['keys'];
            WC()->session->set(self::GROUP, $keys);
            self::back();
        }
        if (isset($_POST['mizzey_move'])) {
            $answer = Wishlist::fromCart(sanitize_key(wp_unslash($_POST['mizzey_move'])));
            if (true === $answer) {
                wc_add_notice(__('Moved to your wishlist', 'mizzey-site'));
            }
        } else {
            $group = self::group();
            $answer = $group ? self::restore($group) : new \WP_Error('mizzey_cart_changed', __('Something went wrong with your cart. Please try again.', 'mizzey-site'));
            WC()->session->set(self::GROUP, null);
        }
        if (is_wp_error($answer)) {
            wc_add_notice($answer->get_error_message(), 'error');
        }
        self::back();
    }

    /** Post, redirect, get: a reload never repeats the change. */
    private static function back(): never
    {
        wp_safe_redirect(wc_get_cart_url());
        exit;
    }
}
