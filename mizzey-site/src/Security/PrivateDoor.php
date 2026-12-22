<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

use MizzeySite\Signups\Welcome;

defined('ABSPATH') || exit;

/**
 * The staff sign-in page's own address (CoreX's login protection) is told to staff only. CoreX writes it wherever
 * WordPress builds a sign-in address, so here everyone but staff is given the store's own page instead:
 *
 * - the sign-in and registration addresses are My Account's: on every page, and in the redirect of a visitor who asks
 *   for the administration (options.php signed out, or with a customer's cookie);
 * - a redirect to the sign-in page (one asked for in an address, /my-account/?redirect_to=/wp-login.php) goes to My
 *   Account, and one that only mentions it stays as it is: CoreX moves both to the private address;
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
    private const STEP    = '/wp-2fa-methods/v1/login/validate';

    /** @var mixed */
    private static $asked = null;
    private static bool $onStep = false;

    public static function register(): void
    {
        // CoreX's filters run at 20.
        add_filter('login_url', [self::class, 'address'], 30);
        add_filter('register_url', [self::class, 'address'], 30);
        add_filter('wp_redirect', [self::class, 'asked'], 19);
        add_filter('wp_redirect', [self::class, 'redirect'], 21);
        add_filter('rest_request_before_callbacks', [self::class, 'step'], 10, 3);
        add_filter('rest_request_after_callbacks', [self::class, 'stepped'], 10, 1);
        add_action('template_redirect', [self::class, 'confirm'], 5);
    }

    /**
     * @param mixed $url
     * @return mixed
     */
    public static function address($url)
    {
        $public = ! is_string($url) || self::isDoor($url);
        if ($public || self::$onStep || self::LOGIN === ($GLOBALS['pagenow'] ?? '') || (defined('WP_CLI') && WP_CLI) || StaffActivityLog::isStaff(wp_get_current_user())) {
            return $url;
        }
        $account = self::account();

        return '' !== $account ? $account : $url;
    }

    /**
     * Where a redirect was to go, before CoreX writes the private address into any that has wp-login.php in it.
     *
     * @param mixed $url
     * @return mixed
     */
    public static function asked($url)
    {
        self::$asked = $url;

        return $url;
    }

    /**
     * What CoreX made of it: kept only for a redirect to the sign-in page itself, and only for who may have the address.
     *
     * @param mixed $url
     * @return mixed
     */
    public static function redirect($url)
    {
        $asked = self::$asked;
        if (! is_string($asked) || $url === $asked || ! str_contains($asked, self::LOGIN)) {
            return $url;
        }
        if (! self::isDoor($asked)) {
            return $asked;
        }

        return self::address($url);
    }

    /**
     * The staff's second step answers a lock or a spent session with the sign-in address; it has checked the door's own
     * sign-in nonce by then, so who asks came from the door.
     *
     * @param mixed $answer
     * @param mixed $handler
     * @param mixed $request
     * @return mixed
     */
    public static function step($answer, $handler, $request)
    {
        self::$onStep = $request instanceof \WP_REST_Request && self::STEP === $request->get_route();

        return $answer;
    }

    /**
     * @param mixed $answer
     * @return mixed
     */
    public static function stepped($answer)
    {
        self::$onStep = false;

        return $answer;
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
            $page = (string) Welcome::during($language, static fn () => wc_get_endpoint_url('lost-password', '', $account)); // its slug has a language

            return add_query_arg(['key' => rawurlencode((string) $sent['key']), 'id' => $reader->ID], $page);
        }

        return $account;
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

    /** Whether an address is WordPress's own sign-in page; one that only mentions it in its query is not. */
    private static function isDoor(string $url): bool
    {
        return self::LOGIN === basename((string) wp_parse_url($url, PHP_URL_PATH));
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
