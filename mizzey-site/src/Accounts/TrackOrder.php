<?php
/**
 * Private order lookup for the existing WooCommerce tracking page (069 slice 5, ACCT-07, FR-008).
 * WooCommerce 11.1.0's WC_Shortcode_Order_Tracking has no limit, accepts REQUEST and renders private order details.
 * Keep its nonce, number-resolution filter and CRUD lookup; replace the disclosure and transport at this boundary.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use Corex\Boot;
use Corex\Http\ClientAddress;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Security\Turnstile;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;
use Throwable;

defined('ABSPATH') || exit;

final class TrackOrder
{
    public const NONCE = 'woocommerce-order_tracking';
    public const NONCE_FIELD = 'woocommerce-order-tracking-nonce';
    public const WINDOW = 15 * MINUTE_IN_SECONDS;
    public const LIMIT = 10;

    /** @var array|null Request-local only: never put an order or email in a session, URL or cache. */
    private static ?array $response = null;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'prepare'], -10);
    }

    public static function isPage(): bool
    {
        $page = get_queried_object();
        return is_page() && $page instanceof \WP_Post && has_shortcode($page->post_content, 'woocommerce_order_tracking');
    }

    /** GET always starts blank, including when the address contains native tracking query arguments. */
    public static function current(): array
    {
        return self::$response ?? self::emptyAnswer();
    }

    private static function emptyAnswer(): array
    {
        return ['order' => null, 'errors' => [], 'values' => ['orderid' => '', 'order_email' => ''], 'failed' => false,
            'refused' => false];
    }

    public static function prepare(): void
    {
        if (! self::isPage()) {
            return;
        }
        // Also protects the form nonce. A POST must never be cached by WordPress or an upstream page cache.
        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
        header('Cache-Control:private,no-store,max-age=0', true);
        header('Referrer-Policy:same-origin', true);
        self::$response = null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ! isset($_POST['mizzey_track_order'])) {
            return;
        }
        // Raw values are retained for escaped presentation only. answer() validates its separate lookup values.
        $posted = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in answer().
        self::$response = self::sameOrigin() ? self::answer($posted) : array_replace(self::emptyAnswer(), ['failed' => true]);
    }

    /** Match scheme, host and effective port; never trust forwarding headers supplied by a visitor. */
    private static function origin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        return $scheme . '://' . strtolower($parts['host']) . ':' . ($parts['port'] ?? ('https' === $scheme ? 443 : 80));
    }

    public static function sameOrigin(): bool
    {
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if (is_string($site) && ! in_array($site, ['', 'none', 'same-origin'], true)) {
            return false;
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        return '' === $origin || (is_string($origin) && self::origin($origin) !== ''
            && self::origin($origin) === self::origin((string) get_permalink(get_queried_object_id())));
    }

    /**
     * Both transports call this once, with unslashed form values. Boundary cases: blank, malformed, no record,
     * wrong email, no billing email, drafts and a match. Every well-formed failure resolves once and hashes twice.
     * No capability check: this intentionally public reader proves knowledge of both order number and billing email.
     */
    public static function answer(array $posted): array
    {
        $answer = self::emptyAnswer();
        foreach (array_keys($answer['values']) as $field) {
            $answer['values'][$field] = is_string($posted[$field] ?? null) ? $posted[$field] : '';
        }
        $nonce = is_string($posted[self::NONCE_FIELD] ?? null) ? sanitize_text_field($posted[self::NONCE_FIELD]) : '';
        if (! wp_verify_nonce($nonce, self::NONCE) || ! self::allowed()) {
            return array_replace($answer, ['failed' => true]);
        }
        $number = trim($answer['values']['orderid']);
        $email = trim($answer['values']['order_email']);
        if ('' === $number) {
            $answer['errors']['orderid'] = __('Enter your order number.', 'mizzey-site');
        }
        if ('' === $email || ! is_email($email)) {
            $answer['errors']['order_email'] = __('Enter the email address you used for the order.', 'mizzey-site');
        }
        if ([] !== $answer['errors']) {
            return $answer;
        }
        // The bot check (spec 070 FR-001), once the fields are complete, so a mistyped form keeps the shopper's token.
        if (! Turnstile::verify('track-order', is_string($posted[Turnstile::FIELD] ?? null) ? $posted[Turnstile::FIELD] : null)) {
            // Refused, not missed: the shopper is told to try again, never that the order details were wrong.
            return array_replace($answer, ['failed' => true, 'refused' => true]);
        }
        $answer['order'] = self::match($number, $email);
        $answer['failed'] = null === $answer['order'];
        return $answer;
    }

    private static function match(string $number, string $email): ?\WC_Order
    {
        // An Arabic keyboard types Arabic-Indic digits; the number is matched as ASCII, as the account forms do.
        $number = ltrim(CustomerKey::digits(wc_clean($number)), '#');
        $id = apply_filters('woocommerce_shortcode_order_tracking_order_id', $number);
        // Malformed numbers still take the miss path; never let a numeric prefix resolve an unrelated order.
        $id = (is_int($id) || is_string($id)) && ctype_digit((string) $id) ? (int) $id : 0;
        // A joint native query avoids hydrating an existing order just because the number was right. Wrong number,
        // wrong email, no email and drafts all return no ids through this same query before an object is loaded.
        $hidden = array_map(static fn (string $status): string => 'wc-' . $status, [...StatusModel::STARTING, 'trash']);
        // In WooCommerce 11.1 both stores accept post__in; HPOS remaps it to id (OrdersTableQuery::maybe_remap_args).
        $ids = wc_get_orders(['type' => 'shop_order', 'post__in' => [$id], 'billing_email' => strtolower(sanitize_email($email)),
            'status' => array_values(array_diff(array_keys(wc_get_order_statuses()), $hidden)),
            'limit' => 1, 'return' => 'ids', 'paginate' => false]);
        $order = wc_get_order($ids[0] ?? 0);
        $billing = $order instanceof \WC_Order ? $order->get_billing_email() : '';
        $same = hash_equals(hash('sha256', strtolower($billing)), hash('sha256', strtolower(sanitize_email($email))));
        $eligible = $order instanceof \WC_Order && $id === $order->get_id() && 'shop_order' === $order->get_type()
            && ! in_array($order->get_status(), [...StatusModel::STARTING, 'trash'], true);
        return $same && '' !== $billing && $eligible ? $order : null;
    }

    /** A keyed hash, with the same IPv4/IPv6 network normalization as the existing storefront limits. */
    public static function counter(): string
    {
        return 'mizzey_tracking_' . substr(wp_hash('address|' . SignupService::network(self::address())), 0, 32);
    }

    /**
     * A fixed window, not extended on refusal, kept in the shared database counter so no object cache can reset it
     * (NFR-02). Serialised so concurrent requests cannot bypass ten.
     */
    private static function allowed(): bool
    {
        global $wpdb;
        $key = self::counter();
        $lock = substr($key . '_' . $wpdb->prefix, 0, 64);
        if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, 2))) {
            return false;
        }
        try {
            $window = WindowCounter::read($key, time(), self::WINDOW);
            if ($window['count'] >= self::LIMIT) {
                return false;
            }
            WindowCounter::write($key, $window['count'] + 1, $window['until']);
            return true;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** CoreX resolves trusted proxies just as it does for sign-in and recovery. Unknown addresses share a bucket. */
    private static function address(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                return (string) Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (Throwable) {
                // A connection-address limit remains useful if the container cannot resolve the service.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);
        return false === $address ? '' : (string) $address;
    }
}
