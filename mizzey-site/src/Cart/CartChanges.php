<?php
/**
 * Undo restores through WooCommerce, from a copy of each removed line kept in the session for ten minutes, with the
 * place it held: WooCommerce's own removed lines have neither the place nor the time (072 FR-003).
 */
declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Utilities\QuantityLimits;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Promotions\PromotionRules;
use MizzeySite\Promotions\PromotionSettings;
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
    /** The most lines one Undo may ask for, and so the most removed lines kept. */
    public const MOST = 50;
    private const DROPPED = 'mizzey_code_dropped';

    /** @var array<string, int> the last WooCommerce error number of each code in this request */
    private static array $reasons = [];

    /** The code WooCommerce's cart last refused because an individual-use code is held ("cannot be combined"). */
    private static ?string $combining = null;

    /** Whether this Store API request asks for the cart page's fragment, which says a dropped code on its code row. */
    private static bool $fragment = false;

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('woocommerce_remove_cart_item', [self::class, 'remember'], 10, 2);
        add_action('woocommerce_restore_cart_item', [self::class, 'reorder'], 10, 2);
        add_action('wp_loaded', [self::class, 'form'], 16);
        // Codes (C3, C4): our sentences instead of WooCommerce's, on the page, the form and the Store API.
        add_filter('woocommerce_coupon_error', [self::class, 'codeError'], 20, 3);
        add_filter('woocommerce_coupon_message', [self::class, 'codeMessage'], 10, 2);
        add_filter('rest_request_after_callbacks', [self::class, 'codeRefusal'], 10, 3);
        add_action('woocommerce_removed_coupon', [self::class, 'codeRemoved']);
        add_filter('rest_pre_dispatch', [self::class, 'fragment'], 5, 3);
        add_filter('rest_request_after_callbacks', [self::class, 'fragmentDone'], 30);
        add_filter('woocommerce_apply_with_individual_use_coupon', [self::class, 'combining'], PHP_INT_MAX, 2);
    }

    /**
     * WooCommerce raises "cannot be combined" on the code it holds, not on the code being applied: remembered here,
     * last, so codeError() settles the attempt of the code that was refused.
     *
     * @param mixed $allow
     * @param mixed $applying
     */
    public static function combining($allow, $applying = null)
    {
        self::$combining = ! $allow && $applying instanceof \WC_Coupon ? $applying->get_code() : null;
        return $allow;
    }

    /** An amount kept left to right inside a sentence, in plain text. */
    private static function amount(float $amount): string
    {
        return "\u{2066}" . html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8') . "\u{2069}";
    }

    /** The drawn sentence for a WooCommerce coupon error number, or one of the promotion rules' own numbers. */
    public static function sentence(int $number, ?\WC_Coupon $coupon = null): string
    {
        $same = __('Your total has not changed.', 'mizzey-site');
        $brands = class_exists(\WC_Brands_Coupons::class) ? \WC_Brands_Coupons::E_WC_COUPON_EXCLUDED_BRANDS : 301;
        $sentence = match ($number) {
            \WC_Coupon::E_WC_COUPON_NOT_EXIST, \WC_Coupon::E_WC_COUPON_INVALID_FILTERED => __('We could not find this code. Check it and try again.', 'mizzey-site'),
            \WC_Coupon::E_WC_COUPON_EXPIRED => __('This code has expired.', 'mizzey-site'),
            \WC_Coupon::E_WC_COUPON_NOT_APPLICABLE, \WC_Coupon::E_WC_COUPON_NOT_VALID_SALE_ITEMS, \WC_Coupon::E_WC_COUPON_EXCLUDED_PRODUCTS,
            \WC_Coupon::E_WC_COUPON_EXCLUDED_CATEGORIES, $brands => __('This code does not apply to the items in your cart.', 'mizzey-site'),
            \WC_Coupon::E_WC_COUPON_USAGE_LIMIT_REACHED, \WC_Coupon::E_WC_COUPON_USAGE_LIMIT_COUPON_STUCK,
            \WC_Coupon::E_WC_COUPON_USAGE_LIMIT_COUPON_STUCK_GUEST => __('This code has been used the maximum number of times.', 'mizzey-site'),
            \WC_Coupon::E_WC_COUPON_ALREADY_APPLIED_INDIV_USE_ONLY, PromotionRules::E_ONE_PROMOTION => __('This code cannot be used with another offer in your cart.', 'mizzey-site'),
            \WC_Coupon::E_WC_COUPON_ALREADY_APPLIED => __('This code is already applied.', 'mizzey-site'),
            /* translators: %s: the smallest order total the code needs */
            \WC_Coupon::E_WC_COUPON_MIN_SPEND_LIMIT_NOT_MET => $coupon ? sprintf(__('Your order needs to reach %s to use this code.', 'mizzey-site'), self::amount((float) $coupon->get_minimum_amount())) : '',
            /* translators: %s: the largest order total the code allows */
            \WC_Coupon::E_WC_COUPON_MAX_SPEND_LIMIT_MET => $coupon ? sprintf(__('This code is for orders up to %s.', 'mizzey-site'), self::amount((float) $coupon->get_maximum_amount())) : '',
            \WC_Coupon::E_WC_COUPON_PLEASE_ENTER => __('Please enter a code.', 'mizzey-site'),
            PromotionRules::E_NOT_YET => __('This code is not active yet.', 'mizzey-site'),
            PromotionRules::E_PAUSED => __('This code is paused.', 'mizzey-site'),
            PromotionRules::E_FIRST_ORDER => __('This code is for a first order only.', 'mizzey-site'),
            PromotionRules::E_MIN_ITEMS => $coupon ? sprintf(
                /* translators: %d: the smallest number of items the code needs */
                _n('This code needs at least %d item in your cart.', 'This code needs at least %d items in your cart.', PromotionSettings::minItems($coupon), 'mizzey-site'),
                PromotionSettings::minItems($coupon)
            ) : '',
            // The welcome discount's template and another customer's own copy say no more than this (BR-001).
            default => '',
        };
        if (null === $coupon && \WC_Coupon::E_WC_COUPON_NOT_EXIST !== $number && \WC_Coupon::E_WC_COUPON_PLEASE_ENTER !== $number) {
            $sentence = '';
        }
        if ('' === $sentence) {
            return __('This code cannot be used.', 'mizzey-site');
        }
        return \WC_Coupon::E_WC_COUPON_PLEASE_ENTER === $number ? $sentence : $sentence . ' ' . $same;
    }

    /**
     * Whether a refusal is a failed code (owner's ruling): not found, expired, used up, not for these items, invalid.
     * A minimum not met, a code already applied, one that cannot be combined and the promotion rules are not.
     */
    public static function failed(int $number): bool
    {
        return in_array($number, [
            \WC_Coupon::E_WC_COUPON_NOT_EXIST, \WC_Coupon::E_WC_COUPON_INVALID_FILTERED, \WC_Coupon::E_WC_COUPON_EXPIRED,
            \WC_Coupon::E_WC_COUPON_USAGE_LIMIT_REACHED, \WC_Coupon::E_WC_COUPON_USAGE_LIMIT_COUPON_STUCK, \WC_Coupon::E_WC_COUPON_USAGE_LIMIT_COUPON_STUCK_GUEST,
            \WC_Coupon::E_WC_COUPON_NOT_APPLICABLE, \WC_Coupon::E_WC_COUPON_NOT_VALID_SALE_ITEMS, \WC_Coupon::E_WC_COUPON_EXCLUDED_PRODUCTS,
            \WC_Coupon::E_WC_COUPON_EXCLUDED_CATEGORIES, class_exists(\WC_Brands_Coupons::class) ? \WC_Brands_Coupons::E_WC_COUPON_EXCLUDED_BRANDS : 301,
        ], true);
    }

    /** Our wording is the storefront's: staff applying a code to an order in wp-admin keep WooCommerce's. */
    private static function storefront(): bool
    {
        if (! is_admin()) {
            return true;
        }
        $action = wp_doing_ajax() ? sanitize_key(wp_unslash((string) ($_REQUEST['action'] ?? ''))) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        return in_array($action, ['woocommerce_apply_coupon', 'woocommerce_remove_coupon', 'woocommerce_update_order_review', 'woocommerce_checkout'], true);
    }

    /** Set while a Store API request asks for the cart page's fragment (X-Mizzey-Cart). */
    public static function fragment($response, $server, \WP_REST_Request $request)
    {
        self::$fragment = '1' === $request->get_header('X-Mizzey-Cart');
        // Each request says its own refusals: a reason left by an earlier one never words this one.
        self::$reasons = [];
        return $response;
    }

    public static function fragmentDone($response)
    {
        self::$fragment = false;
        return $response;
    }

    /** WooCommerce's coupon error text, never shown: our sentence, or a note on the code row when a code drops out. */
    public static function codeError($message, $number, $coupon = null): string
    {
        if (! self::storefront()) {
            return (string) $message;
        }
        $number = (int) $number;
        $coupon = $coupon instanceof \WC_Coupon ? $coupon : null;
        $code = $coupon ? wc_format_coupon_code($coupon->get_code()) : '';
        if (\WC_Coupon::E_WC_COUPON_INVALID_REMOVED === $number) {
            // The cart page and its fragment say it on the code row instead (codeRemoved()); elsewhere, as classic
            // checkout, the refusal keeps a sentence.
            return is_cart() || self::$fragment ? '' : self::removedNote($code, self::$reasons[$code] ?? 0);
        }
        if ('' !== $code) {
            self::$reasons[$code] = $number;
        }
        // The tried code's own refusal settles its attempt (CartLimits::settle() ignores any other code's); automatic
        // promotions are checked on their own. "Cannot be combined" is raised on the held code, for the code refused.
        $automatic = $coupon && class_exists(PromotionSettings::class) && PromotionSettings::automatic($coupon);
        if (! class_exists(AutomaticPromotions::class) || ! AutomaticPromotions::busy()) {
            if (\WC_Coupon::E_WC_COUPON_ALREADY_APPLIED_INDIV_USE_ONLY === $number && null !== self::$combining) {
                CartLimits::settle(self::$combining, false);
                self::$combining = null;
            } elseif (! $automatic) {
                CartLimits::settle($code, self::failed($number));
            }
        }
        return self::sentence($number, $coupon);
    }

    public static function codeMessage($message, $number): string
    {
        if (! self::storefront()) {
            return (string) $message;
        }
        return match ((int) $number) {
            \WC_Coupon::WC_COUPON_SUCCESS => __('Code applied', 'mizzey-site'),
            \WC_Coupon::WC_COUPON_REMOVED => __('Code removed.', 'mizzey-site'),
            default => (string) $message,
        };
    }

    /** What the shopper reads when a code drops out after a change: why, and that the total moved. */
    private static function removedNote(string $code, int $reason): string
    {
        $shown = "\u{2066}" . wc_strtoupper($code) . "\u{2069}";
        return \WC_Coupon::E_WC_COUPON_MIN_SPEND_LIMIT_NOT_MET === $reason
            /* translators: 1: the discount code, 2: the smallest order total the code needs */
            ? sprintf(__('%1$s was removed because your order is now below %2$s. Your total has been updated.', 'mizzey-site'), $shown, self::amount((float) (new \WC_Coupon($code))->get_minimum_amount()))
            /* translators: %s: the discount code */
            : sprintf(__('%s no longer applies to your cart and was removed. Your total has been updated.', 'mizzey-site'), $shown);
    }

    /** A code WooCommerce took off because it stopped applying after a change: kept for the next view of the code row. */
    public static function codeRemoved($code): void
    {
        $code = wc_format_coupon_code((string) $code);
        if (! isset(self::$reasons[$code]) || ! function_exists('WC') || ! WC()->session
            || (class_exists(AutomaticPromotions::class) && (AutomaticPromotions::busy() || in_array($code, AutomaticPromotions::automaticCodes(), true)))) {
            return;
        }
        $reason = self::$reasons[$code];
        unset(self::$reasons[$code]);
        WC()->session->set(self::DROPPED, ['code' => $code, 'note' => self::removedNote($code, $reason)]);
    }

    /** @return array{code: string, note: string}|null the note of a dropped code, said once */
    public static function droppedNote(): ?array
    {
        if (! function_exists('WC') || ! WC()->session) {
            return null;
        }
        $note = WC()->session->get(self::DROPPED);
        WC()->session->set(self::DROPPED, null);
        return is_array($note) ? $note : null;
    }

    /**
     * The Store API refuses some codes with its own words, outside the filter: reworded here, and the attempt settled.
     * Only its coupon refusals: a nonce failure, a missing route or a server error keeps its answer and does not count.
     * remove-coupon with a code not in the cart answers as a wrong code does, so it never tells a real code apart.
     */
    public static function codeRefusal($response, $handler, \WP_REST_Request $request)
    {
        $route = CartLimits::codeRoute($request);
        if ('' === $route || ! function_exists('WC')) {
            return $response;
        }
        // The code this request tried: any answer settles its attempt, and only its own.
        $tried = (string) CartLimits::tried($request['code']);
        if (! $response instanceof \WP_REST_Response) {
            CartLimits::settle($tried, false);
            return $response;
        }
        $data = $response->get_data();
        $error = is_array($data) ? (string) ($data['code'] ?? '') : '';
        $refused = $response->get_status() >= 400 && 429 !== $response->get_status()
            && in_array($error, 'apply' === $route ? ['woocommerce_rest_cart_coupon_error'] : ['woocommerce_rest_cart_coupon_error', 'woocommerce_rest_cart_coupon_invalid_code'], true);
        if (! $refused) {
            CartLimits::settle($tried, false);
            return $response;
        }
        $code = $tried;
        if ('remove' === $route) {
            $limited = CartLimits::removal($request);
            if ($limited) {
                return $limited;
            }
            $response->set_status(400);
            $number = \WC_Coupon::E_WC_COUPON_NOT_EXIST;
            $coupon = null;
        } else {
            $coupon = new \WC_Coupon($code);
            if (isset(self::$reasons[$code])) {
                $number = self::$reasons[$code];
            } elseif (! $coupon->get_id() || ! wc_is_same_coupon($coupon->get_code(), $code)) {
                $number = \WC_Coupon::E_WC_COUPON_NOT_EXIST;
            } elseif (WC()->cart && WC()->cart->has_discount($code)) {
                $number = \WC_Coupon::E_WC_COUPON_ALREADY_APPLIED;
            } else {
                $number = \WC_Coupon::E_WC_COUPON_ALREADY_APPLIED_INDIV_USE_ONLY;
            }
            CartLimits::settle($tried, self::failed($number));
        }
        $response->set_data(['code' => 'mizzey_code_refused', 'message' => self::sentence($number, $coupon), 'data' => ['status' => $response->get_status()]]);
        return $response;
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
        // WooCommerce restores only from its own removed lines, and keeps no more than the newest (RemovedLines).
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
