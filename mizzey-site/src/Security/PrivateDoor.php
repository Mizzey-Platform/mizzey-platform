<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The staff sign-in page has a private address (CoreX's login protection), which hides it only while no page, redirect
 * or letter tells it. CoreX writes it wherever WordPress builds a sign-in address, so here everyone but staff is given
 * the store's own page instead:
 *
 * - the sign-in and registration addresses are My Account's: on every page, and in the redirect of a visitor who asks
 *   for the administration (options.php signed out, or with a customer's cookie);
 * - a redirect that only mentions wp-login.php in its address stays as it is (CoreX would move it to the private one);
 * - a customer's letters (reset, set a password, confirm a request) lead to My Account, which confirms a request here.
 *
 * With the protection off nothing changes but the letters: shoppers never use wp-login (specs/070 FR-001).
 *
 * Register ids: AUTH-01, SEC-05. See specs/070-launch-security.
 */
final class PrivateDoor
{
    private const LOGIN   = 'wp-login.php';
    private const CONFIRM = 'confirmaction';

    public static function register(): void
    {
        // CoreX's filters run at 20: these after them, and the redirect's before.
        add_filter('login_url', [self::class, 'address'], 30);
        add_filter('register_url', [self::class, 'address'], 30);
        add_filter('wp_redirect', [self::class, 'redirect'], 19);
        add_action('template_redirect', [self::class, 'confirm'], 5);
    }

    /**
     * @param mixed $url
     * @return mixed
     */
    public static function address($url)
    {
        $public = ! is_string($url) || str_contains($url, self::LOGIN);
        if ($public || self::LOGIN === ($GLOBALS['pagenow'] ?? '') || (defined('WP_CLI') && WP_CLI) || StaffActivityLog::isStaff(wp_get_current_user())) {
            return $url;
        }
        $account = self::account();

        return '' !== $account ? $account : $url;
    }

    /**
     * @param mixed $url
     * @return mixed
     */
    public static function redirect($url)
    {
        if (! is_string($url) || ! str_contains($url, self::LOGIN) || self::LOGIN === basename((string) wp_parse_url($url, PHP_URL_PATH))) {
            return $url;
        }

        return str_replace(self::LOGIN, 'wp-login%2Ephp', $url);
    }

    /** A letter's link, as its reader may have it: staff keep WordPress's, anyone else gets My Account's with the same key. */
    public static function letterLink(string $url, ?\WP_User $reader, string $language): string
    {
        $account = $reader instanceof \WP_User && StaffActivityLog::isStaff($reader) ? '' : self::account($language);
        if ('' === $account) {
            return $url;
        }
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $sent);
        if (self::CONFIRM === ($sent['action'] ?? '')) {
            return add_query_arg(array_map('rawurlencode', array_intersect_key($sent, ['action' => 1, 'request_id' => 1, 'confirm_key' => 1])), $account);
        }
        if ($reader instanceof \WP_User && 'rp' === ($sent['action'] ?? '') && '' !== (string) ($sent['key'] ?? '')) {
            // As WooCommerce's own reset letter writes it.
            return add_query_arg(['key' => rawurlencode((string) $sent['key']), 'id' => $reader->ID], wc_get_endpoint_url('lost-password', '', $account));
        }

        return $url;
    }

    /** What wp-login.php does with a privacy request's link, on My Account. */
    public static function confirm(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- The link's own key is checked by WordPress.
        if (self::CONFIRM !== ($_GET['action'] ?? '') || ! function_exists('is_account_page') || ! is_account_page()) {
            return;
        }
        $id  = absint(is_scalar($_GET['request_id'] ?? '') ? $_GET['request_id'] ?? 0 : 0);
        $key = is_string($_GET['confirm_key'] ?? null) ? sanitize_text_field(wp_unslash($_GET['confirm_key'])) : '';
        // phpcs:enable
        nocache_headers();
        $valid = $id > 0 && '' !== $key && true === wp_validate_user_request_key($id, $key);
        if ($valid) {
            /** WordPress's own action: it records the confirmation, and PrivacyRequests acts on it. */
            do_action('user_request_action_confirmed', $id);
        }
        if (WC()->session instanceof \WC_Session_Handler && ! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true); // a visitor who is not signed in reads the answer too
        }
        wc_add_notice(
            $valid ? __('Your request is confirmed. We will email you when it is done.', 'mizzey-site') : __('This link has expired or was already used. Ask for a new one from your profile.', 'mizzey-site'),
            $valid ? 'success' : 'error'
        );
        wp_safe_redirect(self::account());
        exit;
    }

    /** My Account's address, in a language or in the request's. */
    private static function account(string $language = ''): string
    {
        $page = function_exists('wc_get_page_id') ? (int) wc_get_page_id('myaccount') : 0;
        if ($page <= 0) {
            return '';
        }
        $language = '' !== $language ? $language : (string) apply_filters('wpml_current_language', '');
        $url      = (string) get_permalink((int) apply_filters('wpml_object_id', $page, 'page', true, '' !== $language ? $language : null));

        return '' !== $language ? (string) apply_filters('wpml_permalink', $url, $language) : $url;
    }
}
