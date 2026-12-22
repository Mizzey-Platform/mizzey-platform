<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use WP_Error;

/**
 * The network-wide sign-in limit (spec 070, FR-002), on top of CoreX's lockout per account and address.
 *
 * Every failed sign-in counts against the visitor's network (an IPv6 /64 is one) under the limit `sign_in_network`
 * (50 in 15 minutes by default, changed on the Limits screen). The fiftieth failure locks the network out of sign-in for
 * one full window (Limiter::fail). While it is locked, a sign-in from it is refused at priority 31, after CoreX's own
 * lockout check (30) and before the suspended-account check (99) and the one failure message (100), with CoreX's
 * lockout code: SignInMessages gives it the same words as CoreX's lockout, with no time figure and a way on, and the
 * staff door treats it as locked. A sign-in this limit refused is not counted again. With no real visitor address
 * (FR-000) the limit counts nothing and refuses nothing.
 *
 * Register ids: NFR-05, AUTH-15. See specs/070-launch-security, slice 3.
 */
final class SignInNetwork
{
    /** Whether this request's sign-in was refused here, so its failure is not counted again. */
    private static bool $refused = false;

    public static function register(): void
    {
        add_filter('authenticate', [self::class, 'refuse'], 31, 2);
        add_action('wp_login_failed', [self::class, 'count'], 10, 0);
    }

    /** Refuses a sign-in from a locked network, whatever the password. */
    public static function refuse(mixed $user, mixed $username = ''): mixed
    {
        self::$refused = false;
        if (! is_string($username) || trim($username) === '') {
            return $user;
        }
        $verdict = Limiter::check('sign_in_network');
        if ($verdict->allowed) {
            return $user;
        }
        self::$refused = true;
        $limit = LimitSettings::get('sign_in_network');
        if ($limit !== null) {
            try {
                // A check keeps nothing in the refusal record; this refused sign-in is an attempt, so it is kept.
                RefusalLog::record($limit->name, Limiter::counter($limit, Limiter::identity($limit, null)), time());
            } catch (\Throwable) {
                // The record serves the summary; the refusal stands without it.
            }
        }

        return new WP_Error(SignInMessages::LOCKED, esc_html__('Too many sign-in attempts. For your security, signing in is paused for a while. Try again later, or reset your password now.', 'mizzey-site'));
    }

    /** Counts a failed sign-in against the visitor's network. */
    public static function count(): void
    {
        if (self::$refused) {
            self::$refused = false;

            return;
        }
        Limiter::fail('sign_in_network');
    }
}
