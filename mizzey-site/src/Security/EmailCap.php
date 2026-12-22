<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The store-wide caps on the emails a request can make the store send (spec 070, FR-004), split by who asks so one
 * host cannot close them for the whole store (the owner's ruling of 22 December 2026):
 *
 * - `email_sends_signup` (200 an hour): sign-up codes, asked by visitors with no account;
 * - `email_sends` (300 an hour): sign-in links and email change codes, which only reach accounts and are already bound
 *   per account (RecoveryLimiter, Profile::admit).
 *
 * Both are store limits on the Limits screen. `open()` only asks, `take()` counts one email about to be sent. A refusal
 * answers a flat Retry-After of five minutes (not the window's end, which tells nothing an attacker could time), is kept
 * in the refusal record like every other refused attempt, and alerts operations staff once an hour; staff are also
 * warned once a window when either cap reaches 80%. `refused()` tells the caller, for this request, that the shopper
 * must read "Please try again in a few minutes" rather than a sent notice. A cap that could not be checked (its lock
 * timed out) refuses as well, but is reported as unchecked, never as reached.
 *
 * Register id: NFR-05. See specs/070-launch-security, FR-004, slice 3.
 */
final class EmailCap
{
    /** Sign-in links and email change codes: accounts only. */
    public const LIMIT = 'email_sends';

    /** Sign-up codes: visitors with no account. */
    public const SIGNUP = 'email_sends_signup';

    /** The seconds a refused request is told to wait, whatever is left of the window. */
    public const RETRY_AFTER = 300;

    /** The share of a cap at which operations staff are warned. */
    public const NEAR = 0.8;

    private static ?LimitVerdict $refused = null;

    /** The cap an email code counts against: an account's change code, or a visitor's sign-up code. */
    public static function forCodes(bool $signedIn): string
    {
        return $signedIn ? self::LIMIT : self::SIGNUP;
    }

    /** Whether the cap would let one more email go now, counting nothing; a refusal is kept and alerted. */
    public static function open(string $limit = self::LIMIT): bool
    {
        $verdict = Limiter::check($limit);
        if (! $verdict->allowed) {
            // A check keeps nothing in the refusal record; this refused request is an attempt, so it is kept.
            self::keep($limit);
        }

        return self::answer($limit, $verdict);
    }

    /** Counts one email against the cap and answers whether it may be sent (Limiter::attempt keeps a refusal). */
    public static function take(string $limit = self::LIMIT): bool
    {
        $verdict = Limiter::attempt($limit);
        if ($verdict->allowed) {
            self::watch($limit);
        }

        return self::answer($limit, $verdict);
    }

    /** Whether a cap refused an email in this request. */
    public static function refused(): bool
    {
        return self::$refused !== null;
    }

    /**
     * Whether a cap is closed now, asked without counting or recording anything: CodeStep reads it so a sign-up past the
     * cap reads "busy" whether or not another browser already holds a code for the address.
     */
    public static function closed(string $limit = self::LIMIT): bool
    {
        return ! Limiter::check($limit)->allowed;
    }

    /** The cap's refusal in this request, for TooManyRequests (429 with Retry-After); a plain refusal when none. */
    public static function verdict(): LimitVerdict
    {
        return self::$refused ?? self::refusal(LimitVerdict::refuse(self::RETRY_AFTER), self::LIMIT);
    }

    /** A cap's refusal as the shopper receives it: the flat wait and "Please try again in a few minutes". */
    public static function refusal(LimitVerdict $verdict, string $limit): LimitVerdict
    {
        return new LimitVerdict(false, self::RETRY_AFTER, $limit, $verdict->message !== '' ? $verdict->message : self::message(), $verdict->counted);
    }

    /** Whether a count has reached the share of a cap at which staff are warned. */
    public static function near(int $count, int $number): bool
    {
        return $count >= (int) ceil($number * self::NEAR);
    }

    /** The sentence a shopper reads when a cap refuses. */
    public static function message(): string
    {
        return __('Please try again in a few minutes.', 'mizzey-site');
    }

    private static function answer(string $limit, LimitVerdict $verdict): bool
    {
        if ($verdict->allowed) {
            return true;
        }
        self::$refused = self::refusal($verdict, $limit);
        self::alert(self::counter($limit)['reached'] ? 'reached' : 'unchecked', $limit);

        return false;
    }

    /** Keeps a refusal the check made in the refusal record, so the daily summary sees it (FR-014). */
    private static function keep(string $limit): void
    {
        $cap = LimitSettings::get($limit);
        if ($cap === null) {
            return;
        }
        try {
            RefusalLog::record($cap->name, Limiter::counter($cap, Limiter::identity($cap, null)), time());
        } catch (\Throwable) {
            // The record serves the summary; the refusal stands without it.
        }
    }

    /** Warns operations staff once a window when a cap has reached 80%. */
    private static function watch(string $limit): void
    {
        $counter = self::counter($limit);
        if (! $counter['near']) {
            return;
        }
        $now   = time();
        $quiet = 'mizzey_email_cap_near_' . md5($limit . '|' . $counter['until']);
        if (get_transient($quiet) !== false) {
            return;
        }
        set_transient($quiet, 1, max(60, $counter['until'] - $now));
        self::alert('near', $limit);
    }

    /**
     * Where a cap's counter stands now: whether it has reached the warning share and the number, and when its window
     * ends. Read without the lock: it only chooses the words of an alert.
     *
     * @return array{near: bool, reached: bool, until: int}
     */
    private static function counter(string $limit): array
    {
        $cap = LimitSettings::get($limit);
        if ($cap === null) {
            return ['near' => false, 'reached' => false, 'until' => 0];
        }
        $counter = WindowCounter::read(Limiter::counter($cap, Limiter::identity($cap, null)), time(), $cap->window);

        return [
            'near'    => self::near($counter['count'], $cap->number),
            'reached' => $counter['count'] >= $cap->number,
            'until'   => $counter['until'],
        ];
    }

    /**
     * Tells operations staff, as a notification and in the log, both behind the same hourly quiet key, that a cap is
     * near, reached or could not be checked (staff words, English).
     */
    private static function alert(string $state, string $limit): void
    {
        $where = self::where($state, $limit);
        if (Monitoring::quiet('limit', $where)) {
            return;
        }
        Monitoring::error('limit', $where, $where . ' (limit ' . $limit . ')', 'warning');
        Monitoring::hush('limit', $where);
    }

    /** The alert's title for a state of a cap: near, reached or unchecked. Also the quiet key's place. */
    public static function where(string $state, string $limit): string
    {
        $what = $limit === self::SIGNUP
            ? __('sign-up codes', 'mizzey-site')
            : __('sign-in links and email change codes', 'mizzey-site');

        return match ($state) {
            /* translators: %s: what the cap counts, such as sign-up codes. */
            'near'      => sprintf(__('The store has used 80%% of its cap on %s', 'mizzey-site'), $what),
            /* translators: %s: what the cap counts, such as sign-up codes. */
            'unchecked' => sprintf(__('The store could not check its cap on %s, so a request was refused', 'mizzey-site'), $what),
            /* translators: %s: what the cap counts, such as sign-up codes. */
            default     => sprintf(__('The store reached its cap on %s, so new ones wait', 'mizzey-site'), $what),
        };
    }
}
