<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * The password rules of the account card (specs/068, the owner's ruling of 7 December 2026, item 4): at least MIN
 * characters, at least one letter and one number, and not a common password. The server applies them to WooCommerce's
 * registration form, its reset password form, its edit-account form, the order confirmation's account (AUTH-11) and
 * the checkout's account (the Store API's `customer_password`); the theme shows the same rules live under the field.
 *
 * The mechanism is this class, on the server. WooCommerce's minimum strength setting
 * (`woocommerce_min_password_strength`) is only enforced in the browser by the zxcvbn meter, which a request that skips
 * the browser never meets, and WordPress has no password rule of its own (`wp_check_password` only compares a hash).
 * The common list is a short embedded list of the passwords most often leaked that would otherwise pass the other
 * rules, compared without case; nothing is sent anywhere.
 *
 * Register ids: AUTH-01, AUTH-14. See specs/068-email-code-sign-in.
 */
final class PasswordRules
{
    public const MIN  = 8;
    public const CODE = 'mizzey_password_weak';

    /**
     * Common passwords that meet the length and the letter and number rules, compared without case; the theme checks
     * the same list as the shopper types.
     */
    public const COMMON = [
        'password1', 'password12', 'password123', 'password1234', 'passw0rd', 'p@ssw0rd', 'p@ssword1', 'qwerty123',
        'qwerty12', 'qwerty1234', 'qwertyuiop1', 'abc12345', 'abcd1234', 'abc123456', 'a1b2c3d4', '1q2w3e4r', '1q2w3e4r5t',
        'q1w2e3r4', 'q1w2e3r4t5', 'zaq12wsx', '1qaz2wsx', 'iloveyou1', 'welcome1', 'welcome123', 'letmein1', 'admin123',
        'admin1234', 'administrator1', 'monkey123', 'dragon123', 'football1', 'baseball1', 'sunshine1', 'princess1',
        'master123', 'shadow123', 'superman1', 'trustno1a', 'test1234', 'test12345', 'pass1234', 'pass12345', 'user1234',
        'login123', 'changeme1', 'secret123', 'mizzey123', 'mizzey1234', 'egypt123', 'cairo123', 'football123', 'aa123456',
        'asd12345', 'asdf1234', 'zxcv1234', '12345abc', '123456abc', '123456a', '1234567a', '12345678a', 'a12345678',
        'a123456789', '123qwe123', '123qweasd', 'qwe12345', 'qweasd123', 'love1234', 'iloveyou123',
    ];

    public static function register(): void
    {
        // Before the code step (PHP_INT_MAX) holds the registration.
        add_filter('woocommerce_process_registration_errors', [self::class, 'registration'], 10, 3);
        add_action('validate_password_reset', [self::class, 'reset'], 10, 1);
        add_action('woocommerce_save_account_details_errors', [self::class, 'details'], 10, 1);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'checkout'], 10, 2);
        add_filter('woocommerce_registration_errors', [self::class, 'created'], 10, 1);
    }

    /** The password a Store API checkout gives for its new account, kept for created() in the same request. */
    private static ?string $checkout = null;

    /**
     * The rules a password does not meet, by name: 'length', 'mix' (a letter and a number), 'common'. Empty when it
     * meets all three.
     *
     * @return list<string>
     */
    public static function failed(string $password): array
    {
        $failed = [];
        $length = function_exists('mb_strlen') ? mb_strlen($password) : strlen($password);
        if ($length < self::MIN) {
            $failed[] = 'length';
        }
        if (1 !== preg_match('/\p{L}/u', $password) || 1 !== preg_match('/\p{Nd}/u', $password)) {
            $failed[] = 'mix';
        }
        if (self::common($password)) {
            $failed[] = 'common';
        }
        return $failed;
    }

    /** Whether a password is on the common list, or is one character repeated, or a run such as 12345678. */
    public static function common(string $password): bool
    {
        $lower = function_exists('mb_strtolower') ? mb_strtolower($password) : strtolower($password);
        if (in_array($lower, self::COMMON, true)) {
            return true;
        }
        return 1 === preg_match('/^(.)\1+$/u', $lower) || false !== strpos('0123456789012345678901234567890', $lower)
            || false !== strpos('abcdefghijklmnopqrstuvwxyz', $lower);
    }

    /** The message under the password field when a password does not meet the rules. */
    public static function message(): string
    {
        return __('Choose a stronger password: at least 8 characters, with letters and numbers, and not a common password.', 'mizzey-site');
    }

    /**
     * Refuses a registration whose password does not meet the rules. An empty password is left to WooCommerce's own
     * check, and a password WooCommerce generates is not judged.
     *
     * @param mixed $errors
     * @param mixed $username
     * @param mixed $password
     * @return mixed
     */
    public static function registration($errors, $username = '', $password = '')
    {
        if (! $errors instanceof \WP_Error || 'yes' === get_option('woocommerce_registration_generate_password')) {
            return $errors;
        }
        // WooCommerce passes the posted password slashed: judged as typed.
        $password = is_string($password) ? (string) wp_unslash($password) : '';
        if ('' !== $password && [] !== self::failed($password)) {
            $errors->add(self::CODE, self::message());
        }
        return $errors;
    }

    /**
     * Refuses a new password on WooCommerce's reset form that does not meet the rules. An empty one is left to
     * WooCommerce's own check.
     *
     * @param mixed $errors
     */
    public static function reset($errors): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the reset form's nonce.
        $password = isset($_POST['password_1']) && is_string($_POST['password_1']) ? (string) wp_unslash($_POST['password_1']) : '';
        if ($errors instanceof \WP_Error && '' !== $password && [] !== self::failed($password)) {
            $errors->add(self::CODE, self::message());
        }
    }

    /**
     * Refuses a new password on WooCommerce's edit-account form that does not meet the rules. No new password (the
     * form saved without one) is left alone.
     *
     * @param mixed $errors
     */
    public static function details($errors): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the form's nonce.
        $password = isset($_POST['password_1']) && is_string($_POST['password_1']) ? (string) wp_unslash($_POST['password_1']) : '';
        if ($errors instanceof \WP_Error && '' !== $password && [] !== self::failed($password)) {
            $errors->add(self::CODE, self::message());
        }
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
    }

    /**
     * Refuses an account WooCommerce creates outside its registration form with a password that does not meet the
     * rules: the checkout's (kept by checkout()) and the order confirmation's (its form posts `create-account`). A
     * password WooCommerce generates is not judged.
     *
     * @param mixed $errors
     * @return mixed
     */
    public static function created($errors)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the form's nonce.
        $password = self::$checkout ?? (isset($_POST['create-account'], $_POST['password']) && is_string($_POST['password']) ? (string) wp_unslash($_POST['password']) : '');
        // phpcs:enable
        if ($errors instanceof \WP_Error && '' !== $password && [] !== self::failed($password)) {
            $errors->add(self::CODE, self::message());
        }
        return $errors;
    }
}
