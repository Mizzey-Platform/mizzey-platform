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
use MizzeySite\Accounts\InPlace;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Emails\NoticeAddresses;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Security\SignupRoutes;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;
use Throwable;

if (! defined('ABSPATH')) {
    exit;
}

final class OrderReceived
{
    /** The email checks of the revisit gate: five a quarter hour from one network (FR-014; C1-Order-Confirmed, 19 December 2026). */
    public const WINDOW = 15 * MINUTE_IN_SECONDS;
    public const LIMIT = 5;
    /** Set on the first full view: the success motion plays once (FR-010). */
    public const SEEN = '_mizzey_received_seen';
    public const VERIFY = 'mizzey_received_verify';
    public const OFFER = 'mizzey_offer';
    /** Each line's regular price for one, as the cart showed it when the order was placed (AC-8: prices as ordered). */
    public const REGULAR = '_mizzey_regular_price';
    /** The page's own form fields: a post carrying one is a revisit, any other post (a payment page's return) is not. */
    private const OWN = [self::VERIFY, self::OFFER, 'create-account', '_mizzey_retry'];
    /** How long the gate's answer lasts in the visitor's WooCommerce session, never past the session's own end. */
    public const KEPT = 30 * MINUTE_IN_SECONDS;
    /** The session key of the orders whose email the gate accepted, each with the time its answer ends. */
    private const SESSION = 'mizzey_received_verified';

    /**
     * What the posted form came back with, for the frame drawn in answer.
     *
     * @var array{email?:string,email_error?:string,notice?:string,quiet?:bool,offer?:string,password_error?:string,offer_notice?:string}
     */
    public static array $said = [];

    private static ?bool $first = null;

    /** The order whose email the revisit gate accepted on this request, under its limit. */
    private static ?int $verified = null;

    /** Whether this request's gate post was counted already (one try a post). */
    private static bool $checked = false;

    public static function register(): void
    {
        // Before anything reads the posted email: WooCommerce's rule would accept it uncounted.
        add_action('wp', [self::class, 'guard'], 0);
        add_action('wp', [self::class, 'bounce'], 1);
        add_action('template_redirect', [self::class, 'elsewhere'], 1);
        add_action('template_redirect', [self::class, 'handle'], 8);
        add_action('template_redirect', [self::class, 'headers'], 999);
        add_action('woocommerce_checkout_create_order_line_item', [self::class, 'regular'], 10, 4);
        add_filter('woocommerce_hidden_order_itemmeta', [self::class, 'hidden']);
    }

    /** The checkout's order received address only: the same endpoint under another page (the account) is not this page. */
    public static function here(): bool
    {
        return function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-received') && function_exists('is_checkout') && is_checkout();
    }

    /** A request the page answers in place (a fetch): it never spends the first view or the purchase. */
    public static function inPlace(): bool
    {
        return '1' === ($_SERVER[InPlace::HEADER] ?? '');
    }

    /**
     * The frame the order and the visitor call for: 'missing' (no such order for this key), 'none' or 'verify' (not
     * shown), 'return' (the card return frames), 'ended' (cancelled, refunded, failed or returned), 'pending' (a card
     * payment being confirmed) or 'confirmed' (paid, or cash on delivery as placed).
     */
    public static function frame(?\WC_Order $order): string
    {
        if (! $order instanceof \WC_Order) {
            return 'missing';
        }
        $access = self::access($order);
        if ('full' !== $access) {
            return $access;
        }
        if (null !== CheckoutPayment::returned()) {
            return 'return';
        }
        if ($order->has_status(['cancelled', 'refunded', 'failed', StatusModel::DELIVERY_FAILED])) {
            return 'ended';
        }
        $cash = CheckoutPayment::COD === $order->get_payment_method();
        // Not placed yet, cash or card: received and being confirmed, as the purchase event reads it (no purchase).
        if ($order->has_status(['on-hold', 'pending'])) {
            return 'pending';
        }

        return $cash || $order->is_paid() ? 'confirmed' : 'pending';
    }

    /** The order the address names, when its key is right; nothing else is read from it before the access check. */
    public static function order(): ?\WC_Order
    {
        $id = function_exists('get_query_var') ? absint(get_query_var('order-received')) : 0;
        $order = $id > 0 ? wc_get_order($id) : null;
        $key = isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key is the page's own check.
        if (! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || '' === $key || ! hash_equals($order->get_order_key(), $key)
            || $order->has_status(['checkout-draft', 'trash'])) {
            return null;
        }

        return $order;
    }

    /**
     * 'full' when WooCommerce's rule shows the order, or the gate accepted its email under the limit (on this request, or
     * in this visitor's session within KEPT); 'verify' for a guest order not yet shown; 'none' otherwise (a customer's
     * order seen by anyone else). WooCommerce never sees a posted email (guard()), so its rule cannot be asked uncounted.
     * Fails closed if it cannot be read.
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

        if (0 === $order->get_user_id() && 'yes' === get_option('woocommerce_enable_guest_checkout')) {
            return self::passed($order) || isset(self::kept()[$order->get_id()]) ? 'full' : 'verify';
        }

        return 'none';
    }

    /** Whether the gate accepted the order's email on this request (its first full view may be this answer). */
    public static function passed(\WC_Order $order): bool
    {
        return self::$verified === $order->get_id();
    }

    /**
     * The orders the gate accepted in this visitor's WooCommerce session, by id, with the time each answer ends; ended
     * ones are left out.
     *
     * @return array<int,int>
     */
    private static function kept(): array
    {
        $session = self::session();
        $kept = null !== $session ? $session->get(self::SESSION) : null;
        $now = time();

        return is_array($kept) ? array_filter(array_map('intval', $kept), static fn (int $until): bool => $until > $now) : [];
    }

    /** The gate's answer kept in the visitor's session (a guest's session starts here), so Check again, the offer and Try again follow it. */
    private static function keep(\WC_Order $order): void
    {
        $session = self::session();
        if (null === $session) {
            return;
        }
        if (! $session->has_session() && method_exists($session, 'set_customer_session_cookie')) {
            $session->set_customer_session_cookie(true);
        }
        $session->set(self::SESSION, [$order->get_id() => time() + self::KEPT] + self::kept());
    }

    private static function session(): ?\WC_Session
    {
        return function_exists('WC') && WC()->session instanceof \WC_Session ? WC()->session : null;
    }

    /**
     * True once, on the first full view of the order right after it is placed: the success motion. A post of the page's
     * own forms is a revisit; a payment page returning by POST is not. An in-place request spends nothing.
     */
    public static function first(\WC_Order $order): bool
    {
        if (null !== self::$first) {
            return self::$first;
        }
        self::$first = false;
        if (self::inPlace() || '' !== (string) $order->get_meta(self::SEEN)) {
            return false;
        }
        self::$first = ! self::posted();
        $order->update_meta_data(self::SEEN, (string) time());
        $order->save_meta_data();

        return self::$first;
    }

    /** Whether the request posts one of the page's own forms. */
    private static function posted(): bool
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            return false;
        }
        foreach (self::OWN as $name) {
            if (isset($_POST[$name])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only which form was posted.
                return true;
            }
        }

        return false;
    }

    /**
     * The offer of an account after the order (US6.4): 'offer' for a guest's order whose email has no account, '' when
     * there is nothing to offer (an email with an account included: the page says nothing about it). An address the
     * store writes to its own team at gets no offer: SignupRoutes::guard() would refuse the account.
     */
    public static function offer(\WC_Order $order): string
    {
        if (is_user_logged_in() || $order->get_customer_id() > 0 || 'yes' !== get_option('woocommerce_enable_delayed_account_creation', 'yes')) {
            return '';
        }

        return email_exists($order->get_billing_email()) || NoticeAddresses::has($order->get_billing_email()) ? '' : 'offer';
    }

    /**
     * Every post to the page loses its email before anything reads it; only the gate's own post, counted, checks it.
     */
    public static function guard(): void
    {
        // A key that is not one string is no key: WooCommerce's own cart clearing would fail on it (a 500).
        if (self::here() && isset($_GET['key']) && ! is_string($_GET['key'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            unset($_GET['key'], $_REQUEST['key']);
        }
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! self::here() || ! array_key_exists('email', $_POST)) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }
        $email = $_POST['email']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked in verify().
        unset($_POST['email'], $_REQUEST['email']);
        $order = isset($_POST[self::VERIFY]) ? self::order() : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ($order instanceof \WC_Order) {
            self::verify($order, $email);
        }
    }

    /**
     * Any other post (the payment page returning, cross-site, so without the visitor's cookies) is answered 303 to the
     * same address: the GET that follows carries the cookies, and nothing posted is read or kept (the payment's result is
     * the store's own query of the payment page). Nothing is spent on the post: no first view, no purchase.
     */
    public static function bounce(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! self::here() || self::posted()) {
            return;
        }
        $home = (array) wp_parse_url(home_url());
        $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
        $path = wp_unslash((string) ($_SERVER['REQUEST_URI'] ?? '/')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the same address, on the site's own host; wp_safe_redirect sanitises it.
        nocache_headers();
        if (wp_safe_redirect($origin . '/' . ltrim($path, '/'), 303, 'Mizzey')) {
            exit;
        }
    }

    /**
     * The same endpoint under another page (WooCommerce adds it to every page, /my-account/order-received/1/) is not
     * this page: not found, and never stored.
     */
    public static function elsewhere(): void
    {
        global $wp_query;
        if (! function_exists('is_wc_endpoint_url') || ! is_wc_endpoint_url('order-received') || self::here() || ! $wp_query instanceof \WP_Query) {
            return;
        }
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }

    /**
     * The regular price stored on each line is the page's record, not a detail of the line for staff.
     *
     * @param mixed $hidden
     * @return mixed
     */
    public static function hidden($hidden)
    {
        return is_array($hidden) ? array_merge($hidden, [self::REGULAR]) : $hidden;
    }

    /** The page is never stored, by the browser or on the way: it can hold the order and its address. */
    public static function headers(): void
    {
        if (! self::here() || headers_sent()) {
            return;
        }
        nocache_headers();
        header('Cache-Control:no-store,no-cache,must-revalidate,max-age=0,private', true);
        header('Pragma:no-cache', true);
    }

    /** The regular price for one of each line, kept on the line when the order is placed (cash and card alike). */
    public static function regular(mixed $item, mixed $key, mixed $values, mixed $order): void
    {
        $product = is_array($values) ? ($values['data'] ?? null) : null;
        if (! $item instanceof \WC_Order_Item_Product || ! $product instanceof \WC_Product) {
            return;
        }
        $regular = (float) $product->get_regular_price();
        if ($regular <= 0) {
            return;
        }
        $args = ['qty' => 1, 'price' => $regular];
        $taxed = WC()->cart instanceof \WC_Cart ? WC()->cart->display_prices_including_tax() : 'incl' === get_option('woocommerce_tax_display_cart');
        $item->add_meta_data(self::REGULAR, wc_format_decimal($taxed ? wc_get_price_including_tax($product, $args) : wc_get_price_excluding_tax($product, $args)), true);
    }

    /** The posted forms of the page, answered before it is drawn (cookies may be set). */
    public static function handle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! self::here()) {
            return;
        }
        $order = self::order();
        if (! $order instanceof \WC_Order) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the gate and WooCommerce's account creation verify their nonces.
        if (isset($_POST[self::VERIFY])) {
            // Answered in guard(); a gate post without an email is a malformed one.
            if (! self::$checked) {
                self::verify($order, '');
            }
        } elseif ('decline' === ($_POST[self::OFFER] ?? '')) {
            self::$said['offer'] = 'declined';
        } elseif (isset($_POST['create-account'])) {
            self::create($order);
        }
        // phpcs:enable
    }

    /**
     * The revisit gate: a malformed email under the field, a stale form said as such, another email said as not
     * matching, every try counted. At the limit even the right email is refused, said as drawn (C1-Order-Confirmed,
     * 19 December 2026) and Show order goes quiet.
     * The match ignores case, as email addresses are typed.
     */
    private static function verify(\WC_Order $order, mixed $posted): void
    {
        self::$checked = true;
        $email = is_string($posted) ? sanitize_email(wp_unslash($posted)) : '';
        // The email typed stays in the field whatever the answer (C1-Order-Confirmed, 19 December 2026).
        self::$said['email'] = $email;
        if (! self::allowed()) {
            self::$said['email_error'] = __('Too many tries. Wait a few minutes, then try again.', 'mizzey-site');
            self::$said['quiet'] = true;
            return;
        }
        if (! is_email($email)) {
            self::$said['email_error'] = __('Enter the email address you used for the order.', 'mizzey-site');
            return;
        }
        $nonce = isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? sanitize_key(wp_unslash($_POST['_wpnonce'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified here.
        if (false === wp_verify_nonce($nonce, 'wc_verify_email')) {
            // A stale form is not a wrong email: the shopper is never told the email is wrong when it may be right.
            self::$said['notice'] = __('That did not work. Please try again.', 'mizzey-site');
            return;
        }
        $billing = (string) $order->get_billing_email();
        if ('' !== $billing && 0 === strcasecmp($email, $billing)) {
            self::$verified = $order->get_id();
            self::keep($order);
            return;
        }
        if ('full' !== self::access($order)) {
            self::$said['email_error'] = __('That email does not match this order.', 'mizzey-site');
        }
    }

    /**
     * The account offer: every Create an account rule said under the password field (length, easy to guess against
     * the order's own details, the sign-up limit as itself), then WooCommerce's own account creation.
     */
    private static function create(\WC_Order $order): void
    {
        if ('offer' !== self::offer($order) || 'full' !== self::access($order)) {
            return;
        }
        self::$said['offer'] = 'open';
        // phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is used as typed; WooCommerce verifies the nonce.
        if (isset($_POST['password']) && ! is_string($_POST['password'])) {
            unset($_POST['password']);
        }
        $password = (string) wp_unslash($_POST['password'] ?? '');
        // phpcs:enable
        $generated = filter_var(get_option('woocommerce_registration_generate_password', 'no'), FILTER_VALIDATE_BOOLEAN);
        if (! $generated && '' === $password) {
            self::$said['password_error'] = __('Choose a password.', 'mizzey-site');
            return;
        }
        $failed = $generated ? [] : PasswordRules::failed($password, PasswordRules::orderInputs($order));
        if ([] !== $failed) {
            self::$said['password_error'] = PasswordRules::message($failed[0]);
            return;
        }
        // The account is made for the order's own email: the posted one was removed in guard().
        $_POST['email'] = $order->get_billing_email();
        try {
            $make = new \ReflectionMethod(CreateAccount::class, 'process_form_post');
            $make->setAccessible(true);
            $made = PasswordRules::forOrder($order, static fn () => SignupRoutes::insideOrderReceived(static fn () => $make->invoke((new \ReflectionClass(CreateAccount::class))->newInstanceWithoutConstructor(), $order)));
        } catch (Throwable) {
            $made = null;
        } finally {
            unset($_POST['email']);
        }
        if (is_int($made) && $made > 0) {
            self::$said['offer'] = 'done';
            return;
        }
        $code = $made instanceof \WP_Error ? $made->get_error_code() : '';
        if (PasswordRules::CODE === $code) {
            self::$said['password_error'] = $made->get_error_message();
            return;
        }
        self::$said['offer_notice'] = in_array($code, [SignupRoutes::ERROR, PasswordRules::LIMITED], true)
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
