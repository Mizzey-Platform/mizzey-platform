<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\Security\InputLengths;

defined('ABSPATH') || exit;

/**
 * The fields the Create an account tab adds to WooCommerce's registration form (specs/068 slice 3): the first and last
 * name, both required (the owner's ruling of 19 December 2026, which moved them here from Complete your profile so the
 * card shows the name at the 5.3 moment), and the required terms box. The phone is still asked after the account is made
 * (CompleteProfile). The theme only prints the fields; this class owns what they mean.
 *
 * The names and the terms box are checked by the server, so a registration posted without them (a request that skips
 * the browser) is refused with the drawn messages and makes no account. The checks run only for WooCommerce's registration form
 * (`woocommerce_process_registration_errors`), not for accounts made at the checkout or by Google, where the box is not
 * offered. The consent is kept on the account (CONSENT_META) with the time and each policy's version. clean() gives a name as
 * plain text, at most NAME_MAX characters, for the step that asks it.
 *
 * Register ids: AUTH-01, AUTH-14. See specs/068-email-code-sign-in.
 */
final class RegistrationForm
{
    public const TERMS    = 'mizzey_terms';
    public const NAME_MAX = InputLengths::NAME;

    /** The consent kept on the account: when the terms were agreed and the version of each policy page then. */
    public const CONSENT_META = 'mizzey_terms_consent';

    /** The address of a registration that passed WooCommerce's nonce and every check, in this request. */
    private static string $checked = '';

    /** Whether WooCommerce refused that registration because the address has an account (null: not yet asked). */
    private static ?bool $inUse = null;

    public static function register(): void
    {
        add_filter('woocommerce_process_registration_errors', [self::class, 'names'], 9, 1);
        add_filter('woocommerce_process_registration_errors', [self::class, 'terms'], 10, 1);
        // Last, so the terms box and the signup check (AUTH-15) have had their say.
        add_filter('woocommerce_process_registration_errors', [self::class, 'checked'], PHP_INT_MAX, 4);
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

    /** The message under an empty first name (Create an account and Complete your profile). */
    public static function firstMessage(): string
    {
        return __('Enter your first name.', 'mizzey-site');
    }

    /** The message under an empty last name (Create an account and Complete your profile). */
    public static function lastMessage(): string
    {
        return __('Enter your last name.', 'mizzey-site');
    }

    /**
     * The first and last name posted with the registration form, each as clean() gives it ('' when not posted).
     *
     * @return array{first:string,last:string}
     */
    public static function postedNames(): array
    {
        $names = [];
        foreach (['first' => CompleteProfile::FIRST, 'last' => CompleteProfile::LAST] as $part => $key) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the registration form's nonce.
            $names[$part] = isset($_POST[$key]) && is_string($_POST[$key]) ? self::clean(wp_unslash($_POST[$key])) : '';
        }
        return $names;
    }

    /**
     * Refuses a registration posted without a first or a last name, or with one over NAME_MAX, each with its own message.
     *
     * @param mixed $errors
     * @return mixed
     */
    public static function names($errors)
    {
        if (! $errors instanceof \WP_Error) {
            return $errors;
        }
        foreach (array_filter(self::nameMessages()) as $part => $message) {
            $errors->add('first' === $part ? CompleteProfile::FIRST : CompleteProfile::LAST, $message);
        }
        return $errors;
    }

    /**
     * What is wrong with each posted name, for the line under its field; '' when nothing is.
     *
     * @return array{first:string,last:string}
     */
    public static function nameMessages(): array
    {
        $names = self::postedNames();
        $long  = static fn (string $name): string => InputLengths::tooLong($name, self::NAME_MAX) ? InputLengths::message(self::NAME_MAX) : '';
        return [
            'first' => '' === $names['first'] ? self::firstMessage() : $long($names['first']),
            'last'  => '' === $names['last'] ? self::lastMessage() : $long($names['last']),
        ];
    }

    /** The drawn message for a registration without the terms box. */
    public static function termsMessage(): string
    {
        return __('Tick the box to agree before you create your account.', 'mizzey-site');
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

    /**
     * Whether the account's recorded consent (CONSENT_META) is to the current version of both the terms and the privacy
     * page (the owner's ruling of 20 December 2026): such a shopper ticks the checkout's box without the popup. A change
     * to either page, or no published page, makes it false, so the popup is needed again.
     */
    public static function recorded(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $stored = get_user_meta($userId, self::CONSENT_META, true);
        if (! is_array($stored)) {
            return false;
        }
        $now = self::consent();
        foreach (['terms', 'privacy'] as $kind) {
            if ('' === $now[$kind] || ($stored[$kind] ?? '') !== $now[$kind]) {
                return false;
            }
        }
        return true;
    }

    /**
     * A policy page's version: its id and the time it was last changed, or '' with no published page. Under WPML the
     * page is the default language's (the owner's ruling of 20 December 2026), so consent given in one language
     * counts in the other.
     */
    private static function version(int $page): string
    {
        if ($page > 0 && has_filter('wpml_object_id')) {
            $page = (int) apply_filters('wpml_object_id', $page, 'page', true, apply_filters('wpml_default_language', null));
        }
        $post = $page > 0 ? get_post($page) : null;
        if (! $post instanceof \WP_Post || 'publish' !== $post->post_status) {
            return '';
        }
        return $page . '@' . $post->post_modified_gmt;
    }

    /** A name as plain text: tags and line breaks removed, spaces trimmed. Its length is checked, not cut (names()). */
    public static function clean(string $raw): string
    {
        return trim(sanitize_text_field($raw));
    }
}
