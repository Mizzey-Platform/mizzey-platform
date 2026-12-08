<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * The two fields the Create an account tab adds to WooCommerce's registration form (specs/068 slice 3): the optional
 * name and the required terms box. The theme only prints them; this class owns what they mean.
 *
 * The terms box is checked by the server, so a registration posted without it (a request that skips the browser) is
 * refused with the drawn message and makes no account. The check runs only for WooCommerce's registration form
 * (`woocommerce_process_registration_errors`), not for accounts made at the checkout or by Google, where the box is not
 * offered. The consent is kept on the account (CONSENT_META) with the time and each policy's version. The name is kept as plain text, cut to NAME_MAX characters, as the account's first name; name() gives the
 * same value to a held registration (PendingRegistration's `first_name`).
 *
 * Register ids: AUTH-01, AUTH-14. See specs/068-email-code-sign-in.
 */
final class RegistrationForm
{
    public const NAME     = 'mizzey_name';
    public const TERMS    = 'mizzey_terms';
    public const NAME_MAX = 60;

    /** The consent kept on the account: when the terms were agreed and the version of each policy page then. */
    public const CONSENT_META = 'mizzey_terms_consent';

    /** The address of a registration that passed WooCommerce's nonce and every check, in this request. */
    private static string $checked = '';

    /** Whether WooCommerce refused that registration because the address has an account (null: not yet asked). */
    private static ?bool $inUse = null;

    public static function register(): void
    {
        add_filter('woocommerce_process_registration_errors', [self::class, 'terms'], 10, 1);
        // Last, so the terms box and the signup check (AUTH-15) have had their say.
        add_filter('woocommerce_process_registration_errors', [self::class, 'checked'], PHP_INT_MAX, 4);
        add_action('woocommerce_created_customer', [self::class, 'save'], 20, 1);
    }

    /**
     * Notes the address of a registration that reached WooCommerce's account creation: its nonce was good and no
     * check refused it.
     *
     * @param mixed $errors
     * @param mixed $username
     * @param mixed $password
     * @param mixed $email
     * @return mixed
     */
    public static function checked($errors, $username = '', $password = '', $email = '')
    {
        self::$checked = $errors instanceof \WP_Error && ! $errors->has_errors() && is_string($email) ? (string) sanitize_email($email) : '';
        self::$inUse   = null;
        return $errors;
    }

    /**
     * Whether WooCommerce refused this request's registration because the address already has an account. Taken only
     * from WooCommerce's own answer (its `registration-error-email-exists` notice, for the address that passed every
     * check), never from the posted address, so a request that skipped the nonce or a check learns nothing.
     */
    public static function emailInUse(): bool
    {
        if (null === self::$inUse) {
            self::$inUse = '' !== self::$checked && '' !== self::inUseNotice();
        }
        return self::$inUse;
    }

    /** WooCommerce's notice that the checked address has an account, as it was added, or an empty string. */
    public static function inUseNotice(): string
    {
        if ('' === self::$checked || ! function_exists('wc_get_notices')) {
            return '';
        }
        // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own message, matched as it wrote it.
        $wanted = sprintf(esc_html__('An account is already registered with %s. Please log in or use a different email address.', 'woocommerce'), esc_html(self::$checked));
        foreach (wc_get_notices('error') as $one) {
            $text = is_array($one) ? (string) ($one['notice'] ?? '') : (string) $one;
            if (str_contains($text, $wanted)) {
                return $text;
            }
        }
        return '';
    }

    /** The drawn message for a registration without the terms box. */
    public static function termsMessage(): string
    {
        return __('To create an account, agree to the terms and conditions and the privacy policy.', 'mizzey-site');
    }

    /**
     * Refuses a registration posted without the terms box.
     *
     * @param mixed $errors
     * @return mixed
     */
    public static function terms($errors)
    {
        if (! $errors instanceof \WP_Error) {
            return $errors;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the registration form's nonce.
        $agreed = isset($_POST[self::TERMS]) && is_string($_POST[self::TERMS]) && 'yes' === sanitize_text_field(wp_unslash($_POST[self::TERMS]));
        if (! $agreed) {
            $errors->add('mizzey_terms', self::termsMessage());
        }
        return $errors;
    }

    /**
     * The record of the consent given with this registration: the time (UTC, ISO 8601) and the version of the terms
     * and of the privacy policy, each as its page id and the time it was last changed ('' when the page is not set).
     *
     * @return array{at:string,terms:string,privacy:string}
     */
    public static function consent(): array
    {
        return [
            'at'      => gmdate('c'),
            'terms'   => self::version(function_exists('wc_terms_and_conditions_page_id') ? (int) wc_terms_and_conditions_page_id() : 0),
            'privacy' => self::version(function_exists('wc_privacy_policy_page_id') ? (int) wc_privacy_policy_page_id() : 0),
        ];
    }

    /** A policy page's version: its id and the time it was last changed, or '' with no published page. */
    private static function version(int $page): string
    {
        $post = $page > 0 ? get_post($page) : null;
        if (! $post instanceof \WP_Post || 'publish' !== $post->post_status) {
            return '';
        }
        return $page . '@' . $post->post_modified_gmt;
    }

    /** The name posted with the registration form, as plain text and at most NAME_MAX characters, or ''. */
    public static function name(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the registration form's nonce.
        if (! isset($_POST[self::NAME]) || ! is_string($_POST[self::NAME])) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
        return self::clean(wp_unslash($_POST[self::NAME]));
    }

    /** A name as plain text: tags and line breaks removed, spaces trimmed, cut to NAME_MAX characters. */
    public static function clean(string $raw): string
    {
        $name = sanitize_text_field($raw);
        return trim(function_exists('mb_substr') ? mb_substr($name, 0, self::NAME_MAX) : substr($name, 0, self::NAME_MAX));
    }

    /** @param mixed $customerId */
    public static function save($customerId): void
    {
        $id = (int) $customerId;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the registration form's nonce.
        if ($id <= 0 || ! isset($_POST['woocommerce-register-nonce'])) {
            return;
        }
        $name = self::name();
        if ('' !== $name) {
            update_user_meta($id, 'first_name', $name);
        }
    }
}
