<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;

/**
 * The password rule for a new or changed password (specs/068; the owner's ruling of 13 December 2026, replacing the
 * letters-and-numbers rule of 7 December): at least MIN characters, and a zxcvbn score of at least SCORE, where the
 * account's own email address, name and phone number and the word "mizzey" count against the password. No composition
 * rule: a long phrase of plain words passes. A password saved before the rule keeps working (only new ones are judged).
 *
 * The server is the authority. It applies the rule to WooCommerce's registration form, its reset password form, its
 * edit-account form, the order confirmation's account (AUTH-11) and the checkout's account (the Store API's
 * `customer_password`). The score is zxcvbn's, from the PHP port bundled in `lib/` (bjeavons/zxcvbn-php, MIT, a library
 * inside our code, D-24); the theme shows a guide to it live with WordPress's own copy of zxcvbn (the two ports can differ
 * on a few passwords; the server's score decides), loaded on the first
 * focus of the field. WooCommerce's minimum strength setting is only enforced in the browser, which a request that
 * skips the browser never meets. Nothing is sent anywhere.
 *
 * Register ids: AUTH-01, AUTH-14. See specs/068-email-code-sign-in.
 */
final class PasswordRules
{
    public const MIN   = 10;
    public const SCORE = 3;
    public const CODE  = 'mizzey_password_weak';

    /**
     * Only the first this many characters are judged, here and in the theme's meter, because zxcvbn's work grows
     * steeply with the length (a crafted 100-character password took 30 seconds; review of 13 December 2026). So a
     * weak start cannot be fixed by adding characters after it, and the meter gives no "add characters" hint from
     * this length on.
     */
    public const JUDGED = 40;

    /** Registration posts scored per network address in one window, and the window in seconds. */
    public const ADDRESS_POSTS  = 20;
    public const ADDRESS_WINDOW = 600;

    /** The refusal when an address has posted too many registrations in the window. */
    public const LIMITED = 'mizzey_registration_limited';

    public static function register(): void
    {
        // After the signup check and the terms box (priority 10), so a post they refuse is never scored, and before the
        // code step (PHP_INT_MAX) holds the registration.
        add_filter('woocommerce_process_registration_errors', [self::class, 'registration'], 20, 4);
        add_action('validate_password_reset', [self::class, 'reset'], 10, 2);
        add_action('woocommerce_save_account_details_errors', [self::class, 'details'], 10, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'checkout'], 10, 2);
        // After the signup routes' guard (999) and before the token is spent (PHP_INT_MAX).
        add_filter('woocommerce_registration_errors', [self::class, 'created'], 1000, 3);
    }

    /** The password a Store API checkout gives for its new account, kept for created() in the same request. */
    private static ?string $checkout = null;

    /** The details of the account a Store API checkout gives, kept with its password. @var list<string> */
    private static array $checkoutInputs = [];

    /** The order's own details while the order confirmation's offer makes its account (forOrder()). @var list<string>|null */
    private static ?array $orderInputs = null;

    /**
     * What a password does not meet, by name: 'length' (fewer than MIN characters) or 'weak' (a zxcvbn score under
     * SCORE). Empty when it meets the rule. `$inputs` are the account's own details (email, name, phone).
     *
     * @param list<string> $inputs
     * @return list<string>
     */
    public static function failed(string $password, array $inputs = []): array
    {
        $length = function_exists('mb_strlen') ? mb_strlen($password) : strlen($password);
        if ($length < self::MIN) {
            return ['length'];
        }
        return self::score($password, $inputs) < self::SCORE ? ['weak'] : [];
    }

    /**
     * zxcvbn's score of a password, 0 to 4, with the account's own details and "mizzey" counted against it.
     *
     * @param list<string> $inputs
     */
    public static function score(string $password, array $inputs = []): int
    {
        require_once dirname(__DIR__, 2) . '/lib/autoload.php';
        require_once __DIR__ . '/PasswordScorer.php';
        $judged = function_exists('mb_substr') ? mb_substr($password, 0, self::JUDGED) : substr($password, 0, self::JUDGED);
        $result = (new PasswordScorer())->passwordStrength($judged, self::words($inputs));
        return (int) ($result['score'] ?? 0);
    }

    /**
     * The words counted against a password: "mizzey", and each detail given, whole and in parts (an email address also
     * as the part before the @ and its pieces around a + - or _, a name as each word, a phone number as its digits).
     *
     * @param list<string> $inputs
     * @return list<string>
     */
    public static function words(array $inputs): array
    {
        $words = ['mizzey'];
        foreach ($inputs as $input) {
            $input = strtolower(trim((string) $input));
            if ('' === $input) {
                continue;
            }
            $words[] = $input;
            if (str_contains($input, '@')) {
                $local   = (string) strstr($input, '@', true);
                $words[] = $local;
                // A tag or prefix on the address ("nour.hassan+shop", "shop-nour.hassan") leaves the name part whole.
                foreach ((array) preg_split('/[+\-_]+/', $local) as $piece) {
                    if (is_string($piece) && strlen($piece) >= 3) {
                        $words[] = $piece;
                    }
                }
            }
            foreach ((array) preg_split('/[^\p{L}\p{Nd}]+/u', $input) as $part) {
                if (is_string($part) && strlen($part) >= 3) {
                    $words[] = $part;
                }
            }
            $digits = (string) preg_replace('/\D+/', '', $input);
            if (strlen($digits) >= 6) {
                $words[] = $digits;
            }
        }
        return array_values(array_unique(array_filter($words, 'is_string')));
    }

    /**
     * An account's own details, for words(): its email address, first and last name and saved phone number, and any
     * newly posted values given in `$more`.
     *
     * @param list<string> $more
     * @return list<string>
     */
    public static function inputs(?\WP_User $user, array $more = []): array
    {
        $own = [];
        if ($user instanceof \WP_User) {
            $own = [$user->user_email, (string) $user->first_name, (string) $user->last_name, self::fullName((string) $user->first_name, (string) $user->last_name), (string) get_user_meta($user->ID, 'billing_phone', true)];
        }
        return array_values(array_filter(array_map('strval', array_merge($own, $more)), static fn (string $one): bool => '' !== trim($one)));
    }

    /**
     * An order's own details, for words(): its email address, first, last and full name, and phone number, so the
     * account the order confirmation offers is judged against what the shopper gave at checkout.
     *
     * @return list<string>
     */
    public static function orderInputs(\WC_Order $order): array
    {
        $first = (string) $order->get_billing_first_name();
        $last  = (string) $order->get_billing_last_name();
        return self::inputs(null, [(string) $order->get_billing_email(), $first, $last, self::fullName($first, $last), (string) $order->get_billing_phone(), (string) $order->get_shipping_phone()]);
    }

    /**
     * Runs `$run` with the order's details counted by created(), for the account the order confirmation makes (its
     * form posts no billing fields).
     */
    public static function forOrder(\WC_Order $order, callable $run): mixed
    {
        $kept              = self::$orderInputs;
        self::$orderInputs = self::orderInputs($order);
        try {
            return $run();
        } finally {
            self::$orderInputs = $kept;
        }
    }

    /**
     * A first and last name written as one word ("zoyabelkadi"), so a password built on the whole name is matched as one
     * guess rather than two. Empty unless both are given.
     */
    public static function fullName(string $first, string $last): string
    {
        $first = trim($first);
        $last  = trim($last);
        return '' !== $first && '' !== $last ? (string) preg_replace('/\s+/u', '', $first . $last) : '';
    }

    /** The message under the password field for what a password does not meet ('length' or 'weak'). */
    public static function message(string $failed = 'weak'): string
    {
        return 'length' === $failed
            ? __('Use at least 10 characters.', 'mizzey-site')
            : __('This password is easy to guess. Add another word or a few more characters.', 'mizzey-site');
    }

    /**
     * Every message the rule gives, for matching a refusal back to its field.
     *
     * @return list<string>
     */
    public static function messages(): array
    {
        return [self::message('length'), self::message('weak')];
    }

    /** Adds the refusal for a password that does not meet the rule. @param list<string> $inputs */
    private static function judge(\WP_Error $errors, string $password, array $inputs): void
    {
        $failed = self::failed($password, $inputs);
        if ([] !== $failed) {
            $errors->add(self::CODE, self::message($failed[0]));
        }
    }

    /** A posted field as typed, or ''. */
    private static function posted(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only; the form's own handler verified its nonce.
        return isset($_POST[$name]) && is_string($_POST[$name]) ? (string) wp_unslash($_POST[$name]) : '';
    }

    /**
     * Refuses a registration whose password does not meet the rule, judged against the email address and names given. An empty
     * password is left to WooCommerce's own check, and a password WooCommerce generates is not judged.
     *
     * @param mixed $errors
     * @param mixed $username
     * @param mixed $password
     * @param mixed $email
     * @return mixed
     */
    public static function registration($errors, $username = '', $password = '', $email = '')
    {
        if (! $errors instanceof \WP_Error || $errors->has_errors() || 'yes' === get_option('woocommerce_registration_generate_password')) {
            return $errors;
        }
        // WooCommerce passes the posted password slashed: judged as typed.
        $password = is_string($password) ? (string) wp_unslash($password) : '';
        if ('' !== $password) {
            if (! self::admitted()) {
                $errors->add(self::LIMITED, __('Too many sign-ups from your connection. Please wait a few minutes and try again.', 'mizzey-site'));
                return $errors;
            }
            // The names typed on the same form count too (the owner's ruling of 19 December 2026), as on the profile.
            $names = RegistrationForm::postedNames();
            self::judge($errors, $password, self::inputs(null, [is_string($email) ? $email : '', is_string($username) ? $username : '', $names['first'], $names['last'], self::fullName($names['first'], $names['last'])]));
        }
        return $errors;
    }

    /**
     * Refuses a new password on a reset form that does not meet the rule, judged against the account's own details:
     * WooCommerce's (password_1) and WordPress's own wp-login set screen (pass1), so every account that resets through
     * wp-login, staff and shoppers, meets it too. An empty one is left to the form's own check.
     *
     * @param mixed $errors
     * @param mixed $user
     */
    public static function reset($errors, $user = null): void
    {
        $password = isset($_POST['password_1']) ? self::posted('password_1') : self::posted('pass1'); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ($errors instanceof \WP_Error && ! $errors->has_errors() && '' !== $password) {
            self::judge($errors, $password, self::inputs($user instanceof \WP_User ? $user : null));
        }
    }

    /**
     * Refuses a new password on WooCommerce's edit-account form that does not meet the rule, judged against the
     * account's details as saved and as posted. No new password (the form saved without one) is left alone.
     *
     * @param mixed $errors
     * @param mixed $user
     */
    public static function details($errors, $user = null): void
    {
        $password = self::posted('password_1');
        if (! $errors instanceof \WP_Error || $errors->has_errors() || '' === $password) {
            return;
        }
        $saved = is_object($user) && isset($user->ID) ? get_userdata((int) $user->ID) : wp_get_current_user();
        $more  = [self::posted('account_email'), self::posted('account_first_name'), self::posted('account_last_name'), self::fullName(self::posted('account_first_name'), self::posted('account_last_name'))];
        self::judge($errors, $password, self::inputs($saved instanceof \WP_User ? $saved : null, $more));
    }

    /**
     * Counts a registration post, or an account made at the checkout, against its network (IPv6 by /64) and answers
     * whether it may be scored: at most ADDRESS_POSTS in ADDRESS_WINDOW seconds. The count is read and raised under one
     * database lock (as RecoveryLimiter does), kept in the database (WindowCounter), and fails closed when the lock is not free. A refused post does not
     * count. A request with no address (the command line) is not counted.
     */
    private static function admitted(): bool
    {
        $address = RecoveryLimiter::address();
        if ('' === $address) {
            return true;
        }
        global $wpdb;
        $lock = substr('mizzey_registration_' . $wpdb->prefix, 0, 64);
        if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, RecoveryLimiter::LOCK_WAIT))) {
            return false;
        }
        try {
            $key = self::addressKey($address);
            $now = time();
            if (WindowCounter::read($key, $now, self::ADDRESS_WINDOW)['count'] >= self::ADDRESS_POSTS) {
                return false;
            }
            WindowCounter::raise($key, $now, self::ADDRESS_WINDOW);
            return true;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /**
     * Removes the registration count of an address's network (any address of an IPv6 /64 clears that /64). The
     * scenarios use it to leave the runtime as they found it.
     */
    public static function forgetNetwork(string $address): void
    {
        WindowCounter::forget(self::addressKey($address));
    }

    /** Keyed on the network, as TrackOrder does: an IPv6 client is counted by its /64, which one host usually holds. */
    private static function addressKey(string $address): string
    {
        return 'mizzey_registration_' . substr(wp_hash('address|' . SignupService::network($address)), 0, 32);
    }

    /**
     * Keeps the password a Store API checkout request gives for its account (before WooCommerce creates the customer).
     *
     * @param mixed $order
     * @param mixed $request
     */
    public static function checkout($order, $request): void
    {
        $given          = $request instanceof \WP_REST_Request ? $request->get_param('customer_password') : null;
        self::$checkout = is_string($given) && '' !== $given ? $given : null;
        $billing        = $request instanceof \WP_REST_Request ? $request->get_param('billing_address') : null;
        $billing        = is_array($billing) ? $billing : [];
        self::$checkoutInputs = array_values(array_filter(array_map(
            static fn ($one): string => is_string($one) ? $one : '',
            [$billing['email'] ?? '', $billing['first_name'] ?? '', $billing['last_name'] ?? '', $billing['phone'] ?? '']
        )));
        if (is_string($billing['first_name'] ?? null) && is_string($billing['last_name'] ?? null)) {
            self::$checkoutInputs[] = self::fullName($billing['first_name'], $billing['last_name']);
        }
    }

    /**
     * Refuses an account WooCommerce creates outside its registration form with a password that does not meet the
     * rules: the checkout's (kept by checkout()) and the order confirmation's (its form posts `create-account`). A
     * password WooCommerce generates is not judged.
     *
     * @param mixed $errors
     * @param mixed $username
     * @param mixed $email
     * @return mixed
     */
    public static function created($errors, $username = '', $email = '')
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the form's nonce.
        $password = self::$checkout ?? (isset($_POST['create-account'], $_POST['password']) && is_string($_POST['password']) ? (string) wp_unslash($_POST['password']) : '');
        // phpcs:enable
        if ($errors instanceof \WP_Error && ! $errors->has_errors() && '' !== $password) {
            // The same per-network limit as the registration form, before any scoring.
            if (! self::admitted()) {
                $errors->add(self::LIMITED, __('Too many sign-ups from your connection. Please wait a few minutes and try again.', 'mizzey-site'));
                return $errors;
            }
            $inputs = null !== self::$checkout ? self::$checkoutInputs : [self::posted('billing_email'), self::posted('billing_first_name'), self::posted('billing_last_name'), self::fullName(self::posted('billing_first_name'), self::posted('billing_last_name')), self::posted('billing_phone')];
            $inputs = array_merge($inputs, self::$orderInputs ?? []);
            self::judge($errors, $password, self::inputs(null, array_merge($inputs, [is_string($email) ? $email : ''])));
        }
        return $errors;
    }
}
