<?php
/** Cart writes share two database windows, including the native cart form (072 FR-012). */
declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;

defined('ABSPATH') || exit;

final class CartLimits
{
    private const SESSION = 60;
    private const ADDRESS = 240;

    public static function register(): void
    {
        add_filter('rest_pre_dispatch', [self::class, 'rest'], 10, 3);
        // WC_Form_Handler::update_cart_action runs at 20 and can redirect and exit.
        add_action('wp_loaded', [self::class, 'form'], 14);
        // WooCommerce's own AJAX cart writes, both its wc-ajax endpoint and admin-ajax.php, ahead of its handlers.
        foreach (['add_to_cart', 'remove_from_cart', 'apply_coupon', 'remove_coupon'] as $event) {
            foreach (['wc_ajax_', 'wp_ajax_woocommerce_', 'wp_ajax_nopriv_woocommerce_'] as $hook) {
                add_action($hook . $event, [self::class, 'ajax'], 0);
            }
        }
    }

    public static function key(string $kind, string $identity): string
    {
        return 'cart_' . $kind . '_' . wp_hash($identity);
    }

    /** Seconds to wait. One short lock covers both checks and both writes, never the cart work. */
    private static function wait(string $session): int
    {
        global $wpdb;
        // Tests may raise these for their own run; shoppers always meet the defaults.
        $max = (array) apply_filters('mizzey_cart_limits', ['session' => self::SESSION, 'address' => self::ADDRESS]);
        $limits = [self::key('address', RecoveryLimiter::address()) => max(1, (int) ($max['address'] ?? self::ADDRESS))];
        if ('' !== $session) {
            $limits = [self::key('session', $session) => max(1, (int) ($max['session'] ?? self::SESSION))] + $limits;
        }
        $lock = substr('mizzey_cart_' . $wpdb->prefix, 0, 64);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) {
            return MINUTE_IN_SECONDS;
        }
        try {
            $now = time();
            $windows = [];
            $retry = 0;
            foreach ($limits as $key => $limit) {
                $windows[$key] = WindowCounter::read($key, $now, MINUTE_IN_SECONDS);
                if ($windows[$key]['count'] >= $limit) {
                    $retry = max($retry, $windows[$key]['until'] - $now);
                }
            }
            if (! $retry) {
                foreach ($windows as $key => $window) {
                    WindowCounter::write($key, $window['count'] + 1, $window['until']);
                }
            }
            return $retry;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function message(): string
    {
        return __('Please wait a minute before changing your cart again.', 'mizzey-site');
    }

    public static function rest($response, $server, \WP_REST_Request $request)
    {
        if ($response !== null || ! function_exists('WC') || in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true)
            || ! preg_match('~^/(?:wc/store/(?:v1/)?cart(?:/.*)?|mizzey/v1/(?:cart/(?:remove-all|undo)|wishlist/from-cart|wishlist/items/\d+/cart))/?$~i', $request->get_route())) {
            return $response;
        }
        // A Store API Cart-Token selects its own session handler. Do not initialise a cookie cart ahead of it.
        $token = str_starts_with($request->get_route(), '/wc/store/') ? CartTokenUtils::get_request_cart_token() : '';
        $session = $token ? (string) CartTokenUtils::get_cart_token_payload($token)['user_id'] : '';
        if ('' === $session) {
            if (! WC()->session) {
                wc_load_cart();
            }
            $session = (string) WC()->session->get_customer_id();
        }
        $wait = self::wait($session);
        if ($wait) {
            return new \WP_REST_Response(['code' => 'mizzey_cart_limit', 'message' => self::message()], 429, ['Retry-After' => (string) $wait]);
        }
        return $response;
    }

    /** The same windows for WooCommerce's AJAX cart writes: 429 with Retry-After before its handler runs. */
    public static function ajax(): void
    {
        if (! function_exists('WC')) {
            return;
        }
        if (! WC()->session) {
            wc_load_cart();
        }
        $wait = self::wait((string) WC()->session?->get_customer_id());
        if ($wait) {
            header(sprintf('%s: %d', 'Retry-After', $wait));
            wp_send_json(['code' => 'mizzey_cart_limit', 'message' => self::message()], 429);
        }
    }

    public static function form(): void
    {
        $fields = ['update_cart', 'remove_item', 'undo_item', 'apply_coupon', 'remove_coupon', 'proceed', 'mizzey_clear', 'mizzey_move', 'mizzey_restore', 'add-to-cart'];
        if (! array_intersect($fields, array_keys($_REQUEST)) || ! function_exists('WC') || ! WC()->session || ! self::wait((string) WC()->session->get_customer_id())) {
            return;
        }
        // Both WC's early check and its individual branches must see no action, including mixed requests.
        foreach ($fields as $field) {
            unset($_REQUEST[$field], $_POST[$field], $_GET[$field]);
        }
        wc_add_notice(self::message(), 'error');
    }
}
