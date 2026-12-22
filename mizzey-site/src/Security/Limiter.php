<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use MizzeySite\Accounts\CustomerKey;
use Throwable;

/**
 * The one limit service of launch security (spec 070, slice 1; NFR-05 "rate limiting").
 *
 * A limit (LimitSettings) allows a number of requests in a fixed window, counted by a key: the visitor's real network
 * address (VisitorAddress, FR-000), an account, a phone number, an email or an order number. `attempt()` counts a request and answers
 * whether it is served; `check()` only answers, and `record()` only counts, for limits that count failures (a wrong
 * password counts, a right one does not). A refused request is not counted and does not extend the window, and every
 * refused attempt is kept in the refusal record (RefusalLog) with its key hashed; a refused check, or a record that
 * could not take its lock, keeps nothing there.
 *
 * The counters are WindowCounter's, in the database and never in a transient or an object cache. Reading and raising
 * one happens under a database lock named after that counter, so parallel requests cannot all read the same count and
 * all pass; a request that cannot take the lock within a few seconds is refused, as a rate limit fails closed. A limit
 * by address counts nothing when the request has no real visitor address: the limits by address stay off until the
 * server passes it (FR-000, V-01). The key is hashed with the site's salt before it is stored: no raw address, phone or
 * email is kept (SC-003).
 *
 * A limit marked busy (pages and frequent requests) is counted in a table of its own instead, with no lock, and a count
 * that fails lets the request through (RequestCounts).
 *
 * The answer to a refused request is TooManyRequests' (HTTP 429 with Retry-After).
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1.
 */
final class Limiter
{
    /** Seconds a request waits for its counter's lock before it is refused. */
    public const LOCK_WAIT = 3;

    /** Counts this request against the limit and answers whether it is served. */
    public static function attempt(string $name, ?string $identity = null, ?int $now = null): LimitVerdict
    {
        return self::run($name, $identity, $now ?? time(), true, true);
    }

    /** Answers whether a request would be served, counting nothing; $part 2 asks against half the limit's number. */
    public static function check(string $name, ?string $identity = null, ?int $now = null, int $part = 1): LimitVerdict
    {
        return self::run($name, $identity, $now ?? time(), true, false, $part);
    }

    /** Counts one request (a failure) without deciding anything. */
    public static function record(string $name, ?string $identity = null, ?int $now = null): void
    {
        self::run($name, $identity, $now ?? time(), false, true);
    }

    /** Clears a limit's counter for one key: staff clearing a customer, or a scenario leaving the site as it found it. */
    public static function forget(string $name, ?string $identity = null): void
    {
        $limit = LimitSettings::get($name);
        $value = $limit === null ? '' : self::identity($limit, $identity);
        if ($value !== '' && $limit->busy) {
            RequestCounts::forget($limit, self::counter($limit, $value));
        } elseif ($value !== '') {
            WindowCounter::forget(self::counter($limit, $value));
        }
    }

    /** The decision from a counter: served under the number, refused at it until the window ends. */
    public static function decide(int $count, int $until, int $number, int $now): LimitVerdict
    {
        if ($until <= $now || $count < $number) {
            return LimitVerdict::serve();
        }

        return LimitVerdict::refuse($until - $now);
    }

    /** The sentence a shopper reads when a limit with no sentence of its own refuses. */
    public static function message(Limit $limit): string
    {
        return $limit->message !== '' ? $limit->message : __('Too many requests. Please try again in a few minutes.', 'mizzey-site');
    }

    /**
     * The value a limit counts by, in the form that makes one person one key: the visitor's network for an address
     * (empty when the address is not real), the store's one phone form, the mailbox an email reaches, an account id,
     * an order number's digits.
     */
    public static function identity(Limit $limit, ?string $identity): string
    {
        $value = trim((string) $identity);
        switch ($limit->key) {
            case Limit::ADDRESS:
                $address = $identity === null ? VisitorAddress::current() : $value;

                return VisitorAddress::isReal($address) ? VisitorAddress::network($address) : '';
            case Limit::ACCOUNT:
                return absint($value) > 0 ? (string) absint($value) : '';
            case Limit::PHONE:
                return $value === '' ? '' : (CustomerKey::phone($value) ?? (preg_replace('/\D/', '', CustomerKey::digits($value)) ?? ''));
            case Limit::ORDER:
                return ltrim(CustomerKey::digits($value), '#');
            default:
                return $value === '' ? '' : CustomerKey::email($value);
        }
    }

    /** The counter's name: the limit and the key, hashed with the site's salt. Also the refusal record's key. */
    public static function counter(Limit $limit, string $value): string
    {
        return 'limit_' . substr(wp_hash($limit->name . '|' . $limit->key . '|' . $value), 0, 32);
    }

    private static function run(string $name, ?string $identity, int $now, bool $decide, bool $count, int $part = 1): LimitVerdict
    {
        $limit = LimitSettings::get($name);
        if ($limit === null) {
            return LimitVerdict::serve(false);
        }
        if ($part > 1) {
            $limit = $limit->with(max(1, intdiv($limit->number, $part)), $limit->window);
        }
        $value = self::identity($limit, $identity);
        if ($value === '') {
            return LimitVerdict::serve(false);
        }
        $key = self::counter($limit, $value);

        $log = $decide && $count;
        if ($limit->busy) {
            $verdict = RequestCounts::attempt($limit, $key, $now, $decide, $count);

            return $verdict->allowed ? $verdict : self::refused($limit, $key, $verdict, $now, $log);
        }

        global $wpdb;
        $lock = self::lock($key);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT)) !== '1') { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return self::refused($limit, $key, LimitVerdict::refuse(self::LOCK_WAIT), $now, $log);
        }
        try {
            $counter = WindowCounter::read($key, $now, $limit->window);
            $verdict = $decide ? self::decide($counter['count'], $counter['until'], $limit->number, $now) : LimitVerdict::serve();
            if (! $verdict->allowed) {
                return self::refused($limit, $key, $verdict, $now, $log);
            }
            if ($count) {
                WindowCounter::write($key, $counter['count'] + 1, $counter['until']);
            }

            return $verdict;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** The database lock a counter is read and raised under. */
    public static function lock(string $key): string
    {
        return substr('mizzey_' . $key, 0, 64);
    }

    /** A refusal, kept in the refusal record when the request was an attempt (a check or a record keeps nothing). */
    private static function refused(Limit $limit, string $key, LimitVerdict $verdict, int $now, bool $log): LimitVerdict
    {
        if ($log) {
            try {
                RefusalLog::record($limit->name, $key, $now);
            } catch (Throwable) {
                // The record serves the summary; the refusal stands without it.
            }
        }

        return $verdict->for($limit, self::message($limit));
    }
}
