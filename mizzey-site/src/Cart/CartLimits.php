<?php
/** Cart writes share two database windows, including the native cart form (072 FR-012). */
declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils;
use MizzeySite\Promotions\AutomaticPromotions;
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

    /**
     * The session one code attempt of this request was charged to on entry, until it is settled: given back when the
     * code applies or is refused for a reason that is not a failed code, kept when it is (CartChanges::codeError).
     */
    private static ?string $charged = null;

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
        add_action('woocommerce_applied_coupon', [self::class, 'applied']);
    }

    public static function key(string $kind, string $identity): string
    {
        return 'cart_' . $kind . '_' . wp_hash($identity);
    }

    /** One short lock around the checks and writes of every window, never the cart work: 60 when it is busy. */
    private static function locked(callable $work): int
    {
        global $wpdb;
        $lock = substr('mizzey_cart_' . $wpdb->prefix, 0, 64);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) {
            return MINUTE_IN_SECONDS;
        }
        try {
            return (int) $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /**
     * Seconds to wait, 0 when the change may run. A code attempt also checks the code windows and is charged to them
     * at once, so no two attempts pass on one free place. Without $cart only the code windows are checked.
     */
    private static function wait(string $session, bool $code = false, bool $cart = true): int
    {
        $limits = $cart ? [self::key('address', RecoveryLimiter::address()) => [self::ADDRESS, MINUTE_IN_SECONDS]] : [];
        if ($cart && '' !== $session) {
            $limits = [self::key('session', $session) => [self::SESSION, MINUTE_IN_SECONDS]] + $limits;
        }
        if ($code) {
            foreach (self::codeWindows($session) as $key => $length) {
                $limits[$key] = [MINUTE_IN_SECONDS === $length ? self::CODE_MINUTE : self::CODE_HOUR, $length];
            }
        }
        return self::locked(static function () use ($limits, $session, $code): int {
            $now = time();
            $windows = [];
            $retry = 0;
            foreach ($limits as $key => [$limit, $length]) {
                $windows[$key] = WindowCounter::read($key, $now, $length);
                if ($windows[$key]['count'] >= $limit) {
                    $retry = max($retry, $windows[$key]['until'] - $now);
                }
            }
            if (! $retry) {
                foreach ($windows as $key => $window) {
                    WindowCounter::write($key, $window['count'] + 1, $window['until']);
                }
                if ($code) {
                    self::$charged = $session;
                }
            }
            return $retry;
        });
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

    /**
     * Settles the code attempt charged on entry, once: kept when the refusal is a failed code, given back otherwise.
     * Nothing happens when this request was not charged.
     */
    public static function settle(bool $failed): void
    {
        if (null === self::$charged) {
            return;
        }
        $session = self::$charged;
        self::$charged = null;
        if ($failed) {
            return;
        }
        self::locked(static function () use ($session): int {
            $now = time();
            foreach (self::codeWindows($session) as $key => $length) {
                $window = WindowCounter::read($key, $now, $length);
                if ($window['count'] > 0) {
                    WindowCounter::write($key, $window['count'] - 1, $window['until']);
                }
            }
            return 0;
        });
    }

    /** A code the shopper applied gives its attempt back. Automatic promotions apply under their own flag. */
    public static function applied(): void
    {
        if (! class_exists(AutomaticPromotions::class) || ! AutomaticPromotions::busy()) {
            self::settle(false);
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

    /** "apply" for the routes that apply a code, "remove" for the one that removes it by name, "" for the rest. */
    public static function codeRoute(\WP_REST_Request $request): string
    {
        $route = $request->get_route();
        if (preg_match('~^/wc/store/(?:v1/)?cart/apply-coupon/?$~i', $route)
            || ('POST' === $request->get_method() && preg_match('~^/wc/store/(?:v1/)?cart/coupons/?$~i', $route))) {
            return 'apply';
        }
        return preg_match('~^/wc/store/(?:v1/)?cart/remove-coupon/?$~i', $route) ? 'remove' : '';
    }

    private static function limited(int $wait): \WP_REST_Response
    {
        return new \WP_REST_Response(['code' => 'mizzey_cart_limit', 'message' => self::message($wait)], 429, ['Retry-After' => (string) $wait]);
    }

    /**
     * A remove-coupon refused because the code is not in the cart answers like a wrong code: charged to the code
     * windows, or 429 once they are full. Removing an applied code is never held. Returns the 429, or null when charged.
     */
    public static function removal(\WP_REST_Request $request): ?\WP_REST_Response
    {
        $session = self::restSession($request);
        $wait = self::wait($session, true, false);
        self::$charged = null;
        return $wait ? self::limited($wait) : null;
    }

    /** "Please try again later." when the wait is longer than a minute (the hour window), else the minute sentence. */
    private static function message(int $wait = 0): string
    {
        return $wait > MINUTE_IN_SECONDS
            ? __('Please try again later.', 'mizzey-site')
            : __('Please wait a minute before changing your cart again.', 'mizzey-site');
    }

    public static function rest($response, $server, \WP_REST_Request $request)
    {
        if ($response !== null || ! function_exists('WC') || in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true)
            || ! preg_match('~^/(?:wc/store/(?:v1/)?cart(?:/.*)?|mizzey/v1/(?:cart/(?:remove-all|undo)|wishlist/from-cart|wishlist/items/\d+/cart))/?$~i', $request->get_route())) {
            return $response;
        }
        $wait = self::wait(self::restSession($request), 'apply' === self::codeRoute($request));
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
        $wait = self::wait($session, str_ends_with((string) current_action(), 'apply_coupon'));
        if ($wait) {
            header(sprintf('%s: %d', 'Retry-After', $wait));
            wp_send_json(['code' => 'mizzey_cart_limit', 'message' => self::message($wait)], 429);
        }
    }

    public static function form(): void
    {
        $fields = ['update_cart', 'remove_item', 'undo_item', 'apply_coupon', 'remove_coupon', 'proceed', 'mizzey_clear', 'mizzey_move', 'mizzey_restore', 'add-to-cart'];
        if (! array_intersect($fields, array_keys($_REQUEST)) || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        $session = (string) WC()->session->get_customer_id();
        // Charged only when WooCommerce's form handler will try the code (the same test it makes).
        $wait = self::wait($session, ! empty($_POST['apply_coupon']) && ! empty($_POST['coupon_code'])); // phpcs:ignore WordPress.Security.NonceVerification
        // A page cannot carry 429 here: WordPress sets the status of the page it renders. The notice says the same.
        if (! $wait) {
            return;
        }
        // Both WC's early check and its individual branches must see no action, including mixed requests.
        foreach ($fields as $field) {
            unset($_REQUEST[$field], $_POST[$field], $_GET[$field]);
        }
        wc_add_notice(self::message($wait), 'error');
    }
}
