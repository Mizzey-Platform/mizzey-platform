<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use WP_Error;

/**
 * One sign-in failure message, whether the account exists or not.
 *
 * WordPress says "the username is not registered" for one failure and "the password for the username is incorrect"
 * for the other, which confirms accounts to anyone guessing. WooCommerce's account page shows the same errors. The two
 * revealing codes become WordPress's own generic failure, whose Arabic translation ships with WordPress.
 *
 * It runs at priority 100, after CoreX's lockout check (30) and the suspended-account check (99). The words are the
 * sign-in boards' (specs/068 slice 3): the two revealing codes get one message that never says which was wrong; CoreX's
 * lockout keeps its code and gets a message with no time figure and a way on (reset the password), because CoreX ships
 * none in Arabic; a suspended account keeps its code, gives no reason and points to customer care. Every other error
 * passes unchanged, and `wp_authenticate()` still fires `wp_login_failed` for the failure, which CoreX counts.
 *
 * Register ids: NFR-05 (admin protection), AUTH-15 (the lockout message), AUTH-01. See specs/007-security-baseline,
 * FR-005, specs/009-sign-in-protection and specs/068-email-code-sign-in.
 */
final class SignInMessages
{
    private const REVEALING = ['invalid_username', 'invalid_email', 'incorrect_password'];

    /** CoreX's lockout error (LoginProtectionEnforcer). */
    public const LOCKED = 'corex_login_locked';

    public static function register(): void
    {
        add_filter('authenticate', [self::class, 'generic'], 100);
    }

    /** The suspended-account error (CustomerRecords::refuseSignIn), given only after the correct password. */
    public const SUSPENDED = 'mizzey_suspended';

    public static function generic(mixed $user): mixed
    {
        if (! $user instanceof WP_Error) {
            return $user;
        }
        if ($user->get_error_code() === self::LOCKED) {
            return new WP_Error(
                self::LOCKED,
                esc_html__('Too many sign-in attempts. For your security, signing in is paused for a while. Try again later, or reset your password now.', 'mizzey-site')
                . ' ' . self::link(wp_lostpassword_url(), __('Reset your password', 'mizzey-site')),
            );
        }
        if ($user->get_error_code() === self::SUSPENDED) {
            return new WP_Error(
                self::SUSPENDED,
                esc_html__('This account can’t be signed in to at the moment. Please contact customer care and we will help you.', 'mizzey-site')
                . ' ' . self::link(self::customerCare(), __('Contact customer care', 'mizzey-site')),
            );
        }
        if (! in_array($user->get_error_code(), self::REVEALING, true)) {
            return $user;
        }

        return new WP_Error(
            'authentication_failed',
            esc_html__('The email address or password is incorrect. Check them and try again, or reset your password.', 'mizzey-site'),
        );
    }

    /** A link inside the message, or nothing when there is no address. */
    private static function link(string $url, string $label): string
    {
        return '' === $url ? '' : sprintf('<a href="%s">%s</a>', esc_url($url), esc_html($label));
    }

    /** The published Contact us page in the current language, or an empty string. */
    private static function customerCare(): string
    {
        $page = get_page_by_path('contact-us');
        if (! $page instanceof \WP_Post || 'publish' !== get_post_status($page->ID)) {
            return '';
        }
        $local = (int) apply_filters('wpml_object_id', $page->ID, 'page', true);
        $local = $local > 0 && 'publish' === get_post_status($local) ? $local : $page->ID;
        return (string) get_permalink($local);
    }
}
