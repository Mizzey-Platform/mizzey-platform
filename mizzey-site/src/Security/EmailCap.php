<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The store-wide cap on email codes and sign-in links (spec 070, FR-004): 300 an hour by default, the limit
 * `email_sends`, changed on the Limits screen. It protects the mail sender's reputation.
 *
 * `open()` only asks, `take()` counts one email about to be sent. When the cap refuses, the owner role is alerted
 * through the store's monitoring (once an hour, operations staff), and `refused()` tells the caller, for this request,
 * that the shopper must read "Please try again in a few minutes" rather than a sent notice.
 *
 * Register ids: NFR-05, AUTH-01. See specs/070-launch-security, slice 3.
 */
final class EmailCap
{
    public const LIMIT = 'email_sends';

    private static ?LimitVerdict $refused = null;

    /** Whether the cap would let one more email go now, counting nothing. */
    public static function open(): bool
    {
        return self::answer(Limiter::check(self::LIMIT));
    }

    /** Counts one email against the cap and answers whether it may be sent. */
    public static function take(): bool
    {
        return self::answer(Limiter::attempt(self::LIMIT));
    }

    /** Whether the cap refused an email in this request. */
    public static function refused(): bool
    {
        return self::$refused !== null;
    }

    /** The cap's refusal in this request, for TooManyRequests (429 with Retry-After); a plain refusal when none. */
    public static function verdict(): LimitVerdict
    {
        return self::$refused ?? LimitVerdict::refuse(60);
    }

    /** The sentence a shopper reads when the cap refuses. */
    public static function message(): string
    {
        return __('Please try again in a few minutes.', 'mizzey-site');
    }

    private static function answer(LimitVerdict $verdict): bool
    {
        if ($verdict->allowed) {
            return true;
        }
        if ($verdict->message === '') {
            $verdict = new LimitVerdict(false, $verdict->retryAfter, self::LIMIT, self::message(), $verdict->counted);
        }
        self::$refused = $verdict;
        self::alert();

        return false;
    }

    /** Tells operations staff, in the log and once an hour as a notification, that the cap is refusing (staff words). */
    private static function alert(): void
    {
        Monitoring::error(
            'limit',
            __('The store reached its hourly cap on email codes and sign-in links, so new ones wait', 'mizzey-site'),
            __('Email codes and sign-in links refused: the store-wide hourly cap (limit email_sends) was reached', 'mizzey-site'),
            'warning',
        );
    }
}
