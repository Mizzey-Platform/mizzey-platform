<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * What the drawn password reset screens need from WooCommerce's reset (specs/068 slice 3). The reset itself stays
 * WooCommerce's single-use, time-limited link (AUTH-04, AUTH-16); this class only lets the card show it as drawn:
 *
 * - the board draws one password field, while WooCommerce's handler asks for two that match. A form that says it has
 *   one field (ONE) has its password copied into the second before WooCommerce reads them (`wp_loaded`, 19; WooCommerce
 *   handles the form at 20). Nothing else of the request is touched, so the nonce, the key and the policy still decide;
 * - the request takes an email address only, as the board draws it: a username is refused with the drawn correction,
 *   the same whether an account has it or not (emailOnly);
 * - the confirmation names the address as it was typed, for a known and an unknown address alike, so neither the
 *   answer nor the case of the address tells whether an account exists. WooCommerce's redirect carries no address, so
 *   it is kept in this browser's WooCommerce session, never in the URL, and shown once;
 * - the link pages tell an expired link from one that no longer works (used or wrong), which WooCommerce gives the
 *   same notice. linkState() reads WooCommerce's reset cookie and asks WordPress which it is.
 *
 * Register ids: AUTH-04, AUTH-16. See specs/068-email-code-sign-in.
 */
final class PasswordResetForm
{
    public const ONE     = 'mizzey_one_password';
    public const SESSION = 'mizzey_reset_email';

    public static function register(): void
    {
        add_action('wp_loaded', [self::class, 'oneField'], 19);
        add_action('woocommerce_reset_password_notification', [self::class, 'remember'], 10, 1);
        // Early, so a username is refused before WooCommerce looks it up or anything counts it as sent.
        add_action('lostpassword_post', [self::class, 'emailOnly'], 1, 1);
        // Late, so the recovery limit (priority 10) has had its say first.
        add_action('lostpassword_post', [self::class, 'unknownAddress'], 99, 2);
        add_action('after_password_reset', [self::class, 'noSession'], 10, 1);
    }

    /**
     * After a reset on WooCommerce's form, the shopper is not signed in: WooCommerce would sign them in, but the
     * board draws "Your password has been changed" with a Sign in button (as WordPress's own reset does). The
     * session WooCommerce opens next is closed before its cookies are sent; the password change itself is untouched.
     *
     * @param \WP_User $user The account whose password was reset.
     */
    public static function noSession($user): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked the reset form's nonce.
        if (! $user instanceof \WP_User || ! isset($_POST['wc_reset_password'])) {
            return;
        }
        $userId = (int) $user->ID;
        $refuse = static function ($send, $expire = 0, $expiration = 0, $forUser = 0, $scheme = '', $token = '') use ($userId, &$refuse) {
            if ((int) $forUser !== $userId) {
                return $send;
            }
            remove_filter('send_auth_cookies', $refuse, 99);
            if ('' !== (string) $token) {
                \WP_Session_Tokens::get_instance($userId)->destroy((string) $token);
            }
            wp_set_current_user(0);
            return false;
        };
        add_filter('send_auth_cookies', $refuse, 99, 6);
    }

    /**
     * An email address with no account, asked on WooCommerce's lost password form: the same confirmation a known one
     * gets, so the form never tells whether an account exists. Nothing is sent. A refused request (the recovery limit,
     * a login that is not an email, or anything else that set an error) keeps its own answer.
     *
     * @param \WP_Error          $errors   The errors so far.
     * @param \WP_User|false     $userData The account the login matched, or false.
     */
    public static function unknownAddress($errors, $userData): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified its nonce before it asked.
        if ($userData instanceof \WP_User || ! isset($_POST['wc_reset_password'], $_POST['user_login']) || isset($_POST['reset_key'])) {
            return;
        }
        if (! $errors instanceof \WP_Error || $errors->has_errors() || ! function_exists('wc_get_account_endpoint_url')) {
            return;
        }
        // phpcs:enable
        $email = self::typed();
        if ('' === $email) {
            return;
        }
        self::keep($email);
        wp_safe_redirect(add_query_arg('reset-link-sent', 'true', wc_get_account_endpoint_url('lost-password')));
        exit;
    }

    /** The one drawn password field stands for both of WooCommerce's. */
    public static function oneField(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checks the nonce when it handles the form.
        if (isset($_POST[self::ONE], $_POST['password_1'], $_POST['wc_reset_password']) && ! isset($_POST['password_2'])) {
            $_POST['password_2'] = $_POST['password_1']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password is passed on as typed, as WooCommerce reads it.
        }
        // phpcs:enable
    }

    /**
     * On WooCommerce's lost password form, a login that is not an email address is refused with the drawn correction
     * before WooCommerce looks it up, so a username with an account and one without get the same answer.
     *
     * @param \WP_Error $errors The errors so far.
     */
    public static function emailOnly($errors): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified its nonce before it asked.
        if (! $errors instanceof \WP_Error || ! isset($_POST['wc_reset_password'], $_POST['user_login']) || isset($_POST['reset_key'])) {
            return;
        }
        $typed = is_string($_POST['user_login']) ? trim(wp_unslash($_POST['user_login'])) : '';
        // phpcs:enable
        if ('' === $typed || ! is_email($typed)) {
            $errors->add('mizzey_reset_not_email', __('Enter a valid email address, for example name@example.com.', 'mizzey-site'));
        }
    }

    /**
     * Keep the address a reset link was sent to, for this browser's confirmation: the address as typed, normalised as
     * for an address with no account, never the account's own address.
     */
    public static function remember(string $login): void
    {
        $email = self::typed();
        if ('' !== $email && '' !== $login) {
            self::keep($email);
        }
    }

    /** The address this browser last asked a reset link for, or an empty string. It is shown once, then forgotten. */
    public static function requested(): string
    {
        if (! function_exists('WC') || null === WC()->session) {
            return '';
        }
        $email = (string) sanitize_email((string) WC()->session->get(self::SESSION, ''));
        if ('' !== $email) {
            WC()->session->__unset(self::SESSION);
        }
        return $email;
    }

    /** The email address typed on WooCommerce's lost password form, normalised, or an empty string. */
    private static function typed(): string
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified its nonce before it asked.
        if (! isset($_POST['wc_reset_password'], $_POST['user_login']) || ! is_string($_POST['user_login'])) {
            return '';
        }
        $email = sanitize_email(wp_unslash($_POST['user_login']));
        // phpcs:enable
        return is_email($email) ? (string) $email : '';
    }

    /** Keep an address in this browser's WooCommerce session, for the confirmation. */
    private static function keep(string $email): void
    {
        if (! function_exists('WC') || null === WC()->session) {
            return;
        }
        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }
        WC()->session->set(self::SESSION, $email);
        // Stored now, not at WooCommerce's shutdown save: a mail sent after the answer (fastcgi_finish_request)
        // would otherwise let the redirected page load before the address is in the session.
        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }
    }

    /**
     * What the reset link in WooCommerce's cookie is: 'valid' (with its user), 'expired', or 'used' (used, replaced
     * or wrong, which WordPress cannot tell apart), or 'none' when there is no link.
     *
     * @return array{state:string,user:?\WP_User}
     */
    public static function linkState(): array
    {
        $name = 'wp-resetpass-' . COOKIEHASH;
        if (empty($_COOKIE[$name]) || ! str_contains((string) $_COOKIE[$name], ':')) {
            return ['state' => 'none', 'user' => null];
        }
        [$id, $key] = explode(':', sanitize_text_field(wp_unslash((string) $_COOKIE[$name])), 2);
        $user       = get_userdata(absint($id));
        if (! $user instanceof \WP_User) {
            return ['state' => 'used', 'user' => null];
        }
        $checked = check_password_reset_key($key, $user->user_login);
        if ($checked instanceof \WP_User) {
            return ['state' => 'valid', 'user' => $checked];
        }
        return ['state' => 'expired_key' === $checked->get_error_code() ? 'expired' : 'used', 'user' => null];
    }
}
