<?php
/**
 * Every cart write shares one window per session (072 FR-012) and one per network address (specs/070, FR-005).
 * Saved-for-later writes have their own two: 30 a minute for each account or guest key and 60 for each network address
 * (076 FR-008).
 */
declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\RequestLimits;
use MizzeySite\Security\WindowCounter;

defined('ABSPATH') || exit;

final class CartLimits
{
    private const SESSION = 60;
    /** Failed code attempts, per session and per address: a tighter pair of windows of their own. */
    public const CODE_MINUTE = 10;
    public const CODE_HOUR = 30;
    private const SAVED_OWNER = 30;
    private const SAVED_ADDRESS = 60;
    /** Reads of the saved list per network address a minute: generous, as the mini cart and the cart page both read it. */
    private const SAVED_READS = 120;
    private const SAVED_ROUTE = '~^/mizzey/v1/saved(?:/.*)?$~i';

    /**
     * The session one code attempt of this request was charged to on entry, and the code tried, as WooCommerce formats
     * it, until it is settled: given back when that code applies or is refused for a reason that is not a failed code,
     * kept otherwise (CartChanges::codeError). Another code's refusal, as a held code's during a recalculation, keeps it.
     *
     * @var array{session: string, code: string}|null
     */
    private static ?array $charged = null;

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
        add_filter('rest_endpoints', [self::class, 'endpoints']);
        // WooCommerce's shareable checkout link (CheckoutLink, template_redirect at 10) applies ?coupon= too.
        add_action('template_redirect', [self::class, 'checkoutLink'], 5);
    }

    /**
     * The checkout link's code is charged as the form's is, and settled the same way (applied or refused for a reason
     * that is not a failed code gives it back). Over the windows WooCommerce never serves it: the shopper goes to the
     * cart, where the drawn notice says why, as for the forms.
     * The code is charged only when WooCommerce will try it: coupons on, a code sent and a product to add. A link without
     * one is still a cart change, counted as such.
     */
    public static function checkoutLink(): void
    {
        if (! get_query_var('checkout-link') || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        $code = wc_coupons_enabled() ? self::tried($_GET['coupon'] ?? null) : null; // phpcs:ignore WordPress.Security.NonceVerification
        $products = array_filter(explode(',', wc_clean(wp_unslash((string) ($_GET['products'] ?? '')))), // phpcs:ignore WordPress.Security.NonceVerification
            static fn (string $line): bool => absint(explode(':', $line)[0]) > 0 && (! str_contains($line, ':') || absint(explode(':', $line)[1]) > 0));
        if ([] === $products) {
            return;
        }
        $wait = self::wait((string) WC()->session->get_customer_id(), $code);
        if ($wait) {
            wc_add_notice(self::message($wait), 'error');
            // A guest without a session yet would lose the notice: the session cookie is set before the redirect.
            if (! WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(true);
            }
            wp_safe_redirect(wc_get_cart_url());
            exit;
        }
        if (null === $code) {
            return;
        }
        // No product could be added: WooCommerce sends the shopper back without trying the code, which gives it back.
        add_filter('wp_redirect', static function ($location) use ($code) {
            if (WC()->cart && WC()->cart->is_empty()) {
                self::settle($code, false);
            }
            return $location;
        }, 0);
    }

    /**
     * WordPress validates every sub-request of a batch before any filter runs and answers each in turn, so a check
     * that a code exists in a route's arguments tells real codes apart for free. Only its type is checked here; the
     * handler's own refusal, reworded and counted, is the one answer (CartChanges::codeRefusal()).
     */
    public static function endpoints($endpoints)
    {
        if (! is_array($endpoints)) {
            return $endpoints;
        }
        foreach ($endpoints as $route => $handlers) {
            if (! is_array($handlers) || ! str_starts_with((string) $route, '/wc/store')) {
                continue;
            }
            foreach ($handlers as $i => $handler) {
                foreach (is_array($handler) && is_array($handler['args'] ?? null) ? $handler['args'] : [] as $name => $arg) {
                    $check = is_array($arg) ? ($arg['validate_callback'] ?? null) : null;
                    if (is_array($check) && 'coupon_exists' === ($check[1] ?? null)) {
                        $endpoints[$route][$i]['args'][$name]['validate_callback'] = 'rest_validate_request_arg';
                    }
                }
            }
        }
        return $endpoints;
    }

    /**
     * A code as WooCommerce formats what the shopper sent (wc_format_coupon_code(wp_unslash())), null when nothing
     * was sent: WooCommerce does not try an empty code.
     */
    public static function tried($value): ?string
    {
        return is_scalar($value) && '' !== trim((string) $value) ? (string) wc_format_coupon_code(wp_unslash((string) $value)) : null;
    }

    /**
     * Whether two codes are the same code once WooCommerce has formatted them, however often each was formatted on
     * its way (the cart and WC_Coupon format again). A code that does not settle is never the same: its charge stays.
     */
    private static function same(string $a, string $b): bool
    {
        $a = self::steady($a);
        return null !== $a && '' !== $a && $a === self::steady($b);
    }

    private static function steady(string $code): ?string
    {
        for ($i = 0; $i < 4; $i++) {
            $next = (string) wc_format_coupon_code($code);
            if ($next === $code) {
                return $code;
            }
            $code = $next;
        }
        return null;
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
     * at once, so no two attempts pass on one free place; $code is the code tried, null when the change tries none.
     * Without $cart only the code windows are checked. The network address is the shared service's limit (specs/070),
     * asked after the session's own windows and before they are charged: a browser past its own window uses up nothing
     * of the address's, and an address that is refused charges no session. Without $address it is left out, for a batch
     * whose requests are each counted on their own.
     */
    private static function wait(string $session, ?string $code = null, bool $cart = true, bool $address = true): int
    {
        $limits = $cart && '' !== $session ? [self::key('session', $session) => [self::SESSION, MINUTE_IN_SECONDS]] : [];
        if (null !== $code) {
            foreach (self::codeWindows($session) as $key => $length) {
                $limits[$key] = [MINUTE_IN_SECONDS === $length ? self::CODE_MINUTE : self::CODE_HOUR, $length];
            }
        }
        if ($cart && $address) {
            $own = self::over($limits, time())[0];
            $verdict = $own ? null : RequestLimits::attempt(RequestLimits::CART);
            if (null === $verdict || ! $verdict->allowed) {
                return $verdict->retryAfter ?? $own;
            }
        }
        return self::locked(static function () use ($limits, $session, $code): int {
            $retry = self::charge($limits);
            if (! $retry && null !== $code) {
                self::$charged = ['session' => $session, 'code' => $code];
            }
            return $retry;
        });
    }

    /** The saved-for-later windows: the account or guest key, and the network address. */
    private static function savedWait(): int
    {
        $limits = [
            self::key('saved_owner', SavedForLater::identity()) => [self::SAVED_OWNER, MINUTE_IN_SECONDS],
            self::key('saved_address', RecoveryLimiter::address()) => [self::SAVED_ADDRESS, MINUTE_IN_SECONDS],
        ];
        return self::locked(static fn (): int => self::charge($limits));
    }

    /**
     * Under the lock: seconds to wait when any window is full, else 0 after counting one write in every window.
     *
     * @param array<string, array{0: int, 1: int}> $limits each window's number and length
     */
    private static function charge(array $limits): int
    {
        [$retry, $windows] = self::over($limits, time());
        if (! $retry) {
            foreach ($windows as $key => $window) {
                WindowCounter::write($key, $window['count'] + 1, $window['until']);
            }
        }
        return $retry;
    }

    /**
     * The longest wait of the windows that are full, 0 when none is, and each window as it stands.
     *
     * @param array<string, array{0: int, 1: int}> $limits each window's number and length
     * @return array{0: int, 1: array<string, array{count: int, until: int}>}
     */
    private static function over(array $limits, int $now): array
    {
        $retry = 0;
        $windows = [];
        foreach ($limits as $key => [$limit, $length]) {
            $windows[$key] = WindowCounter::read($key, $now, $length);
            if ($windows[$key]['count'] >= $limit) {
                $retry = max($retry, $windows[$key]['until'] - $now);
            }
        }
        return [$retry, $windows];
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
     * Settles the code attempt charged on entry, once, on the tried code's own answer: kept when the refusal is a
     * failed code, given back otherwise. Nothing happens when this request was not charged or $code is another code.
     */
    public static function settle(string $code, bool $failed): void
    {
        if (null === self::$charged || ! self::same($code, self::$charged['code'])) {
            return;
        }
        $session = self::$charged['session'];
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
    public static function applied($code = ''): void
    {
        if (! class_exists(AutomaticPromotions::class) || ! AutomaticPromotions::busy()) {
            self::settle((string) $code, false);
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
        $wait = self::wait($session, (string) self::tried($request['code']), false);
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

    private static function savedMessage(): string
    {
        return __('Please wait a minute before changing your saved items again.', 'mizzey-site');
    }

    /**
     * The batch's sub-request paths that reach the Store API, however they are spelt: every one of a Store API batch,
     * those naming the Store API in a core batch. Core batches of the block editor (widgets, menus) carry none.
     *
     * @return string[]
     */
    private static function batchStore(\WP_REST_Request $request): array
    {
        $paths = [];
        $store = (bool) preg_match('~^/wc/store~i', $request->get_route());
        $requests = $request->get_param('requests');
        foreach (is_array($requests) ? $requests : [] as $sub) {
            $path = is_array($sub) && is_scalar($sub['path'] ?? null) ? rawurldecode((string) $sub['path']) : '';
            if ($store || false !== stripos($path, 'wc/store')) {
                $paths[] = $path;
            }
        }
        return $paths;
    }

    public static function rest($response, $server, \WP_REST_Request $request)
    {
        if ($response !== null || ! function_exists('WC')) {
            return $response;
        }
        if (in_array($request->get_method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            // WordPress answers HEAD with the GET handler, so a HEAD read is charged as a GET read.
            if ('OPTIONS' === $request->get_method() || ! preg_match(self::SAVED_ROUTE, $request->get_route())) {
                return $response;
            }
            // Reads count by network address only: no session is started for them.
            $wait = self::locked(static fn (): int => self::charge([self::key('saved_reads', RecoveryLimiter::address()) => [self::SAVED_READS, MINUTE_IN_SECONDS]]));
            return $wait ? new \WP_REST_Response(['code' => 'mizzey_saved_limit', 'message' => self::savedMessage()], 429, ['Retry-After' => (string) $wait]) : $response;
        }
        if (preg_match(self::SAVED_ROUTE, $request->get_route())) {
            if (! WC()->session) {
                wc_load_cart();
            }
            $wait = self::savedWait();
            return $wait ? new \WP_REST_Response(['code' => 'mizzey_saved_limit', 'message' => self::savedMessage()], 429, ['Retry-After' => (string) $wait]) : $response;
        }
        // A Store API batch, or a core one carrying a Store API request, is one cart change, and one that carries a code
        // never answers for it (validation runs before this filter reaches its sub-requests): the same refusal whatever
        // the codes, uncounted, as it says nothing.
        if (preg_match('~^/(?:wc/store(?:/v1)?/batch|batch/v1)/?$~i', $request->get_route())) {
            $store = self::batchStore($request);
            if ([] === $store && ! preg_match('~^/wc/store~i', $request->get_route())) {
                return $response;
            }
            $wait = self::wait(self::restSession($request), null, true, false);
            if ($wait) {
                return self::limited($wait);
            }
            return array_filter($store, static fn (string $path): bool => false !== stripos($path, 'coupon')) !== []
                ? new \WP_REST_Response(['code' => 'mizzey_code_refused', 'message' => CartChanges::sentence(0), 'data' => ['status' => 400]], 400)
                : $response;
        }
        if (! preg_match('~^/(?:wc/store/(?:v1/)?cart(?:/.*)?|mizzey/v1/(?:cart/(?:remove-all|undo)|wishlist/from-cart|wishlist/items/\d+/cart))/?$~i', $request->get_route())) {
            return $response;
        }
        $wait = self::wait(self::restSession($request), 'apply' === self::codeRoute($request) ? self::tried($request['code']) : null);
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
        // Charged only when WooCommerce's handler will try the code (it skips an empty one).
        $wait = self::wait($session, str_ends_with((string) current_action(), 'apply_coupon') ? self::tried($_POST['coupon_code'] ?? null) : null); // phpcs:ignore WordPress.Security.NonceVerification
        if ($wait) {
            if (! headers_sent()) {
                header(sprintf('%s: %d', 'Retry-After', $wait));
            }
            wp_send_json(['code' => 'mizzey_cart_limit', 'message' => self::message($wait)], 429);
        }
    }

    public static function form(): void
    {
        if (isset($_POST['mizzey_saved']) && function_exists('WC') && WC()->session && self::savedWait()) {
            if (SavedRoutes::fromAccount()) {
                SavedRoutes::refused(self::savedMessage());
            }
            unset($_REQUEST['mizzey_saved'], $_POST['mizzey_saved'], $_GET['mizzey_saved']);
            wc_add_notice(self::savedMessage(), 'error');
            // No return: a cart action posted with it is still counted, and stopped, by the cart's own window.
        }
        $fields = ['update_cart', 'remove_item', 'undo_item', 'apply_coupon', 'remove_coupon', 'proceed', 'mizzey_clear', 'mizzey_move', 'mizzey_restore', 'add-to-cart', 'order_again'];
        if (! array_intersect($fields, array_keys($_REQUEST)) || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        $session = (string) WC()->session->get_customer_id();
        // Charged only when WooCommerce's form handler will try the code (the same test it makes).
        $wait = self::wait($session, ! empty($_POST['apply_coupon']) && ! empty($_POST['coupon_code']) ? self::tried($_POST['coupon_code']) : null); // phpcs:ignore WordPress.Security.NonceVerification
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
