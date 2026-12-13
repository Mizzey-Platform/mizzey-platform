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
    /** Failed code attempts, per session and per address: a tighter pair of windows of their own. */
    public const CODE_MINUTE = 10;
    public const CODE_HOUR = 30;

    /** The code a native form or AJAX attempt is applying, so its refusal counts once. */
    private static string $trying = '';

    public static function register(): void
    {
        add_filter('rest_pre_dispatch', [self::class, 'rest'], 10, 3);
        // WC_Form_Handler::update_cart_action runs at 20 and can redirect and exit.
        add_action('wp_loaded', [self::class, 'form'], 14);
        // Every refused Store API code counts, before the refusal is reworded or the page is added.
        add_filter('rest_request_after_callbacks', [self::class, 'refused'], 5, 3);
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
        $limits = [self::key('address', RecoveryLimiter::address()) => self::ADDRESS];
        if ('' !== $session) {
            $limits = [self::key('session', $session) => self::SESSION] + $limits;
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

    /** @return array<string, int> each code window's key and its length */
    private static function codeWindows(string $session): array
    {
        $windows = [];
        $identities = ['address' => RecoveryLimiter::address()] + ('' !== $session ? ['session' => $session] : []);
        foreach ($identities as $kind => $identity) {
            foreach ([MINUTE_IN_SECONDS, HOUR_IN_SECONDS] as $length) {
                $windows[self::key("code_{$kind}_{$length}", $identity)] = $length;
            }
        }
        return $windows;
    }

    /** Seconds to wait before another code attempt, 0 when one may run. */
    public static function codeWait(string $session): int
    {
        $now = time();
        $retry = 0;
        foreach (self::codeWindows($session) as $key => $length) {
            $window = WindowCounter::read($key, $now, $length);
            if ($window['count'] >= (MINUTE_IN_SECONDS === $length ? self::CODE_MINUTE : self::CODE_HOUR)) {
                $retry = max($retry, $window['until'] - $now);
            }
        }
        return $retry;
    }

    /** One failed code attempt raises each of its windows once. */
    public static function codeFailed(string $session): void
    {
        foreach (self::codeWindows($session) as $key => $length) {
            WindowCounter::raise($key, time(), $length);
        }
    }

    /** Called by the code wording when WooCommerce refuses a code: counts once for the code a form or AJAX attempt tried. */
    public static function formFailed(string $code): void
    {
        if ('' !== self::$trying && $code === self::$trying && function_exists('WC') && WC()->session) {
            self::$trying = '';
            self::codeFailed((string) WC()->session->get_customer_id());
        }
    }

    private static function restSession(\WP_REST_Request $request): string
    {
        // A Store API Cart-Token selects its own session handler. Do not initialise a cookie cart ahead of it.
        $token = str_starts_with($request->get_route(), '/wc/store/') ? CartTokenUtils::get_request_cart_token() : '';
        $session = $token ? (string) CartTokenUtils::get_cart_token_payload($token)['user_id'] : '';
        if ('' === $session) {
            if (! WC()->session) {
                wc_load_cart();
            }
            $session = (string) WC()->session->get_customer_id();
        }
        return $session;
    }

    private static function coupon(\WP_REST_Request $request): bool
    {
        return (bool) preg_match('~^/wc/store/(?:v1/)?cart/apply-coupon/?$~i', $request->get_route());
    }

    private static function limited(int $wait): \WP_REST_Response
    {
        return new \WP_REST_Response(['code' => 'mizzey_cart_limit', 'message' => self::message()], 429, ['Retry-After' => (string) $wait]);
    }

    public static function refused($response, $handler, \WP_REST_Request $request)
    {
        if (self::coupon($request) && function_exists('WC') && ($response instanceof \WP_Error
            || ($response instanceof \WP_REST_Response && $response->get_status() >= 400 && 429 !== $response->get_status()))) {
            self::codeFailed(self::restSession($request));
        }
        return $response;
    }

    private static function tried(): string
    {
        return wc_format_coupon_code(wc_clean(wp_unslash((string) ($_REQUEST['coupon_code'] ?? '')))); // phpcs:ignore WordPress.Security.NonceVerification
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
        $session = self::restSession($request);
        $wait = self::wait($session) ?: (self::coupon($request) ? self::codeWait($session) : 0);
        return $wait ? self::limited($wait) : $response;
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
        $session = (string) WC()->session?->get_customer_id();
        $code = str_ends_with((string) current_action(), 'apply_coupon');
        $wait = self::wait($session) ?: ($code ? self::codeWait($session) : 0);
        self::$trying = $code && ! $wait ? self::tried() : '';
        if ($wait) {
            header(sprintf('%s: %d', 'Retry-After', $wait));
            wp_send_json(['code' => 'mizzey_cart_limit', 'message' => self::message()], 429);
        }
    }

    public static function form(): void
    {
        $fields = ['update_cart', 'remove_item', 'undo_item', 'apply_coupon', 'remove_coupon', 'proceed', 'mizzey_clear', 'mizzey_move', 'mizzey_restore', 'add-to-cart'];
        if (! array_intersect($fields, array_keys($_REQUEST)) || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        $session = (string) WC()->session->get_customer_id();
        $code = ! empty($_REQUEST['apply_coupon']);
        $wait = self::wait($session) ?: ($code ? self::codeWait($session) : 0);
        // A page cannot carry 429 here: WordPress sets the status of the page it renders. The notice says the same.
        self::$trying = $code && ! $wait ? self::tried() : '';
        if (! $wait) {
            return;
        }
        // Both WC's early check and its individual branches must see no action, including mixed requests.
        foreach ($fields as $field) {
            unset($_REQUEST[$field], $_POST[$field], $_GET[$field]);
        }
        wc_add_notice(self::message(), 'error');
    }
}
