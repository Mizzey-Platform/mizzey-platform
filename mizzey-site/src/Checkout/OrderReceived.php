<?php
/**
 * The order received page (specs/074 slice 4, C1 Order confirmed): who may see the order the address names, the
 * revisit gate's email check, and the account offer after the order. The theme draws the frames; this holds the rules.
 *
 * WooCommerce's own rule decides who sees an order (the key, the shopper of a customer's order, a guest within the grace
 * period or with the order's email), read from its order confirmation block so the page can never be looser than it.
 * The account is made by WooCommerce's own delayed account creation, inside the signup check's order-received context.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Checkout;

use Automattic\WooCommerce\Blocks\BlockTypes\OrderConfirmation\CreateAccount;
use Automattic\WooCommerce\Blocks\BlockTypes\OrderConfirmation\Status;
use Corex\Boot;
use Corex\Http\ClientAddress;
use MizzeySite\Security\SignupRoutes;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;
use Throwable;

if (! defined('ABSPATH')) {
    exit;
}

final class OrderReceived
{
    /** The email checks of the revisit gate: ten a quarter hour from one network (FR-014), as order tracking. */
    public const WINDOW = 15 * MINUTE_IN_SECONDS;
    public const LIMIT = 10;
    /** Set on the first full view: the success motion plays once (FR-010). */
    public const SEEN = '_mizzey_received_seen';
    public const VERIFY = 'mizzey_received_verify';
    public const OFFER = 'mizzey_offer';

    /**
     * What the posted form came back with, for the frame drawn in answer.
     *
     * @var array{email_error?:string,notice?:string,offer?:string,password_error?:string,offer_notice?:string}
     */
    public static array $said = [];

    private static ?bool $first = null;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'handle'], 8);
    }

    /** The order the address names, when its key is right; nothing else is read from it before the access check. */
    public static function order(): ?\WC_Order
    {
        $id = function_exists('get_query_var') ? absint(get_query_var('order-received')) : 0;
        $order = $id > 0 ? wc_get_order($id) : null;
        $key = isset($_GET['key']) ? sanitize_text_field(wp_unslash((string) $_GET['key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key is the page's own check.
        if (! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || '' === $key || ! hash_equals($order->get_order_key(), $key)) {
            return null;
        }

        return $order;
    }

    /**
     * 'full' when WooCommerce's rule shows the order; 'verify' for a guest order it would show once the order's email is
     * given; 'none' otherwise (a customer's order seen by anyone else). Fails closed if the rule cannot be read.
     */
    public static function access(\WC_Order $order): string
    {
        try {
            $rule = new \ReflectionMethod(Status::class, 'get_view_order_permissions');
            $rule->setAccessible(true);
            $full = 'full' === $rule->invoke((new \ReflectionClass(Status::class))->newInstanceWithoutConstructor(), $order);
        } catch (Throwable) {
            return 'none';
        }
        if ($full) {
            return 'full';
        }

        return 0 === $order->get_user_id() && 'yes' === get_option('woocommerce_enable_guest_checkout') ? 'verify' : 'none';
    }

    /** True once, on the first full view of the order right after it is placed (no form posted): the success motion. */
    public static function first(\WC_Order $order): bool
    {
        if (null !== self::$first) {
            return self::$first;
        }
        self::$first = false;
        if ('' === (string) $order->get_meta(self::SEEN)) {
            self::$first = 'POST' !== ($_SERVER['REQUEST_METHOD'] ?? 'GET');
            $order->update_meta_data(self::SEEN, (string) time());
            $order->save_meta_data();
        }

        return self::$first;
    }

    /**
     * The offer of an account after the order (US6.4): 'offer' for a guest's order whose email has no account,
     * 'exists' when it has one, '' when there is nothing to offer.
     */
    public static function offer(\WC_Order $order): string
    {
        if (is_user_logged_in() || $order->get_customer_id() > 0 || 'yes' !== get_option('woocommerce_enable_delayed_account_creation', 'yes')) {
            return '';
        }

        return email_exists($order->get_billing_email()) ? 'exists' : 'offer';
    }

    /** The posted forms of the page, answered before it is drawn (cookies may be set). */
    public static function handle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! function_exists('is_wc_endpoint_url') || ! is_wc_endpoint_url('order-received')) {
            return;
        }
        $order = self::order();
        if (! $order instanceof \WC_Order) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce's rule and its account creation verify their nonces.
        if (isset($_POST[self::VERIFY])) {
            self::verify($order);
        } elseif ('decline' === ($_POST[self::OFFER] ?? '')) {
            self::$said['offer'] = 'declined';
        } elseif (isset($_POST['create-account'])) {
            self::create($order);
        }
        // phpcs:enable
    }

    /** The revisit gate: a malformed email under the field, any other miss one neutral notice, every try counted. */
    private static function verify(\WC_Order $order): void
    {
        $email = sanitize_email(wp_unslash((string) ($_POST['email'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (! self::allowed()) {
            // At the limit even the right email is refused, with the same neutral notice as order tracking's limit; WooCommerce's
            // rule must not see the email.
            unset($_POST['email']);
            self::$said['notice'] = __('We couldn’t find an order with these details.', 'mizzey-site');
            return;
        }
        if (! is_email($email)) {
            unset($_POST['email']);
            self::$said['email_error'] = __('Enter the email address you used for the order.', 'mizzey-site');
            return;
        }
        if ('full' !== self::access($order)) {
            self::$said['notice'] = __('We couldn’t find an order with these details.', 'mizzey-site');
        }
    }

    /** The account offer: the password said under its field, then WooCommerce's own account creation. */
    private static function create(\WC_Order $order): void
    {
        if ('offer' !== self::offer($order) || 'full' !== self::access($order)) {
            return;
        }
        self::$said['offer'] = 'open';
        $password = (string) wp_unslash($_POST['password'] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is used as typed.
        $generated = filter_var(get_option('woocommerce_registration_generate_password', 'no'), FILTER_VALIDATE_BOOLEAN);
        if (! $generated && '' === $password) {
            self::$said['password_error'] = __('Choose a password.', 'mizzey-site');
            return;
        }
        if (! $generated && strlen($password) < 8) {
            self::$said['password_error'] = __('Use at least 8 characters.', 'mizzey-site');
            return;
        }
        try {
            $make = new \ReflectionMethod(CreateAccount::class, 'process_form_post');
            $make->setAccessible(true);
            $made = SignupRoutes::insideOrderReceived(static fn () => $make->invoke((new \ReflectionClass(CreateAccount::class))->newInstanceWithoutConstructor(), $order));
        } catch (Throwable) {
            $made = null;
        }
        if (is_int($made) && $made > 0) {
            self::$said['offer'] = 'done';
            return;
        }
        self::$said['offer_notice'] = $made instanceof \WP_Error && SignupRoutes::ERROR === $made->get_error_code()
            ? $made->get_error_message()
            : __('That did not work. Please try again.', 'mizzey-site');
    }

    /** The counter's key: one network, hashed, as order tracking keys it. */
    public static function counter(): string
    {
        return 'mizzey_received_' . substr(wp_hash('address|' . SignupService::network(self::address())), 0, 32);
    }

    /** A fixed window in the shared database counter, serialised so concurrent requests cannot pass the limit. */
    private static function allowed(): bool
    {
        global $wpdb;
        $key = self::counter();
        $lock = substr($key . '_' . $wpdb->prefix, 0, 64);
        if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, 2))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return false;
        }
        try {
            if (WindowCounter::read($key, time(), self::WINDOW)['count'] >= self::LIMIT) {
                return false;
            }
            WindowCounter::raise($key, time(), self::WINDOW);

            return true;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    private static function address(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                return (string) Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (Throwable) {
                // The connection address is still a useful limit if the container cannot resolve the service.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);

        return false === $address ? '' : (string) $address;
    }
}
