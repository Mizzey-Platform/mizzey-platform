<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use Corex\Boot;
use Corex\Http\ClientAddress;
use MizzeySite\Security\EmailCap;
use MizzeySite\Security\VisitorAddress;
use MizzeySite\Security\WindowCounter;
use Throwable;

defined('ABSPATH') || exit;

/**
 * The six-digit email code (specs/068, FR-003, FR-004; D-37): made, kept, checked and limited. It confirms that a
 * person can read an address; it never signs anyone in by itself. PendingRegistration and EmailChange keep a code's
 * record with what it confirms, and call this for every step.
 *
 * - A code is six digits from `random_int`, kept only as an HMAC keyed with the site's secret (`wp_salt('auth')`) and
 *   bound to its purpose and address, compared with `hash_equals`. It lasts 10 minutes, works once, and only the newest
 *   code for an address and purpose works: issuing one replaces the record.
 * - Five wrong codes end the code and lock the address for 15 minutes: no code is checked and none is sent until then.
 * - A new code waits 60 seconds after the last, unless the last has expired. An address gets at most 5 codes an hour
 *   and a network address may ask for at most 10 in 15 minutes. A request refused for its address is
 *   not counted, and the callers answer it exactly as a sent one, so the answer says nothing about an address. A
 *   request the store-wide cap refuses (EmailCap) still counts against its network, and is answered as refused.
 * - The code leaves only through the `mizzey_email_code_issued` action, which the code email (slice 2) answers. It is
 *   never logged, written to an order note, or sent to analytics.
 *
 * The time is read through the `mizzey_email_code_now` filter, which the scenarios move instead of sleeping.
 *
 * Register ids: AUTH-05, AUTH-08, ACCT-02.
 */
final class EmailCode
{
    /**
     * Fired once a code's record is stored: `($email, $code, $purpose, $language)`. The only way a code leaves.
     * `$purpose` is `registration` or `email_change`; `$language` is the customer's language code.
     */
    public const ACTION = 'mizzey_email_code_issued';
    public const LENGTH = 6;
    public const TRIES = 5;
    /** Seconds an address stays locked after five wrong codes. */
    public const LOCK = 900;
    /** Seconds between two codes, unless the last has expired. */
    public const WAIT = 60;
    public const PER_ADDRESS = 5;
    public const ADDRESS_WINDOW = HOUR_IN_SECONDS;
    public const PER_NETWORK = 10;
    public const NETWORK_WINDOW = 900;
    private const LIFETIME = 600;

    /** The time every check reads. */
    public static function now(): int
    {
        return (int) apply_filters('mizzey_email_code_now', time());
    }

    /** Seconds a code is valid: 10 minutes. */
    public static function lifetime(): int
    {
        return max(10, min(DAY_IN_SECONDS, (int) apply_filters('mizzey_email_code_lifetime', self::LIFETIME)));
    }

    /**
     * The six digits in what was typed or pasted, or ''. It must hold exactly one run of exactly six digits and no
     * longer run: none, two (two codes pasted) or a run of seven or more reads as malformed. Shorter numbers in the
     * text around the code ("valid for 10 minutes") are ignored. Arabic-Indic and Eastern Arabic-Indic digits read as
     * the same digits; spaces and hyphens inside the code are ignored.
     */
    public static function normalise(string $input): string
    {
        $digits = strtr($input, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $joined = (string) preg_replace('/(?<=\d)[\s\x{00A0}\x{200F}\x{200E}\-]+(?=\d)/u', '', $digits);
        preg_match_all('/\d+/', $joined, $runs);
        $six = [];
        foreach ($runs[0] as $run) {
            if (strlen($run) > self::LENGTH) {
                return '';
            }
            if (strlen($run) === self::LENGTH) {
                $six[] = $run;
            }
        }

        return count($six) === 1 ? $six[0] : '';
    }

    /** Seconds until a locked address may try again, or 0. */
    public static function lockedFor(string $email): int
    {
        $now     = self::now();
        $counter = WindowCounter::read(self::key('lock', $email), $now, 0);

        return $counter['count'] > 0 ? max(0, $counter['until'] - $now) : 0;
    }

    /** Whether a code went to the address inside the wait, so no new one goes to it until the wait ends. */
    public static function waiting(string $email): bool
    {
        return WindowCounter::read(self::key('sent', $email), self::now(), 0)['count'] > 0;
    }

    /** Whether the request's network address has used its code requests for the window. Reads only. */
    public static function networkSpent(): bool
    {
        $network = self::network();

        return $network !== ''
            && WindowCounter::read(self::key('network', $network), self::now(), self::NETWORK_WINDOW)['count'] >= self::PER_NETWORK;
    }

    /**
     * Counts one lookup of whether a mobile number is in use for the request's network address, and whether it may be
     * answered: PER_NETWORK in a fixed NETWORK_WINDOW, counted under the counter's lock. Past it the caller answers as for
     * any invalid number, so a script cannot list the numbers that have accounts. A request with no address (a command)
     * is not counted.
     */
    public static function lookup(): bool
    {
        $network = self::network();
        if ($network === '') {
            return true;
        }
        $key = self::key('lookup', $network);
        $now = self::now();

        return self::named($key, static function () use ($key, $now): bool {
            if (WindowCounter::read($key, $now, self::NETWORK_WINDOW)['count'] >= self::PER_NETWORK) {
                return false;
            }
            WindowCounter::raise($key, $now, self::NETWORK_WINDOW);

            return true;
        }) === true;
    }

    /**
     * Whether a new code may be sent to the address now, given the record of its last code; if so, the request is
     * counted. Callers hold the address's lock (locked()).
     *
     * @param array<string,mixed>|null $last
     */
    public static function permits(string $email, ?array $last): bool
    {
        $now = self::now();
        if (self::lockedFor($email) > 0) {
            return false;
        }
        if (is_array($last) && (int) ($last['tries'] ?? 0) > 0 && (int) ($last['until'] ?? 0) > $now
            && $now - (int) ($last['sent'] ?? 0) < self::WAIT) {
            return false;
        }
        // The wait is kept per address too (until the code expires, if that is sooner), so moving a pending code to
        // another address and back does not skip it.
        if (self::waiting($email)) {
            return false;
        }
        $address = self::key('address', $email);
        if (WindowCounter::read($address, $now, self::ADDRESS_WINDOW)['count'] >= self::PER_ADDRESS) {
            return false;
        }
        $network = self::network();
        if ($network !== '') {
            $key     = self::key('network', $network);
            $counted = self::named($key, static function () use ($key, $now): bool {
                if (WindowCounter::read($key, $now, self::NETWORK_WINDOW)['count'] >= self::PER_NETWORK) {
                    return false;
                }
                WindowCounter::raise($key, $now, self::NETWORK_WINDOW);

                return true;
            });
            if ($counted !== true) {
                return false;
            }
        }
        // FR-004 (spec 070): the store-wide cap, asked after the network is counted, so a network keeps spending its
        // own allowance while the cap is closed and networkSpent() still stops its holds. A signed-in shopper's code
        // (an email change) shares the accounts' cap with sign-in links; a visitor's sign-up code has a cap of its own.
        $cap = EmailCap::forCodes(is_user_logged_in());
        if (! EmailCap::open($cap)) {
            return false;
        }
        if (! EmailCap::take($cap)) {
            return false;
        }
        WindowCounter::raise($address, $now, self::ADDRESS_WINDOW);
        WindowCounter::write(self::key('sent', $email), 1, $now + min(self::WAIT, self::lifetime()));

        return true;
    }

    /**
     * A new code for a purpose and address: its record, to store in place of the last, and the code, to announce once
     * the record is stored.
     *
     * @return array{0: array{hash:string,until:int,tries:int,sent:int}, 1: string}
     */
    public static function issue(string $purpose, string $email): array
    {
        $code = str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
        $now  = self::now();

        return [['hash' => self::digest($purpose, $email, $code), 'until' => $now + self::lifetime(), 'tries' => self::TRIES, 'sent' => $now], $code];
    }

    /**
     * Checks a typed code against a record. Returns the outcome and the record to keep (null when the code is spent or
     * ended); a CONFIRMED outcome leaves the work and the record's removal to the caller. Callers hold the lock.
     *
     * @param array<string,mixed>|null $record
     * @return array{0: CodeOutcome, 1: array<string,mixed>|null}
     */
    public static function attempt(string $purpose, string $email, ?array $record, string $input): array
    {
        $locked = self::lockedFor($email);
        if ($locked > 0) {
            return [new CodeOutcome(CodeOutcome::LOCKED, 0, $locked), $record];
        }
        if (! is_array($record) || (int) ($record['tries'] ?? 0) <= 0 || ! is_string($record['hash'] ?? null)) {
            return [new CodeOutcome(CodeOutcome::INVALID), $record];
        }
        $code = self::normalise($input);
        if ($code === '') {
            return [new CodeOutcome(CodeOutcome::MALFORMED, (int) $record['tries']), $record];
        }
        $now = self::now();
        if ((int) ($record['until'] ?? 0) <= $now) {
            return [new CodeOutcome(CodeOutcome::EXPIRED), $record];
        }
        if (hash_equals($record['hash'], self::digest($purpose, $email, $code))) {
            return [new CodeOutcome(CodeOutcome::CONFIRMED), null];
        }
        $record['tries'] = (int) $record['tries'] - 1;
        if ($record['tries'] > 0) {
            return [new CodeOutcome(CodeOutcome::WRONG, $record['tries']), $record];
        }
        WindowCounter::write(self::key('lock', $email), 1, $now + self::LOCK);

        return [new CodeOutcome(CodeOutcome::LOCKED, 0, self::LOCK), $record];
    }

    /** Hands a stored code to whatever sends it (the code email, slice 2). */
    public static function announce(string $email, string $code, string $purpose, string $language): void
    {
        do_action(self::ACTION, $email, $code, $purpose, $language);
    }

    /**
     * Runs `$work` holding a MySQL named lock for an address, so two requests for the same code take turns. Without
     * the lock (a timeout) the work does not run and null is returned: a request refused beats a code checked twice.
     *
     * @template T
     * @param callable(): T $work
     * @return T|null
     */
    public static function locked(string $email, callable $work)
    {
        return self::named(self::key('mutex', $email), $work);
    }

    /** Forgets an address's lock and send count. For the scenarios. */
    public static function forgetAddress(string $email): void
    {
        WindowCounter::forget(self::key('lock', $email));
        WindowCounter::forget(self::key('address', $email));
        WindowCounter::forget(self::key('sent', $email));
    }

    /** Forgets a network address's request count. For the scenarios. */
    public static function forgetNetwork(string $network): void
    {
        $network = VisitorAddress::network($network);
        WindowCounter::forget(self::key('network', $network));
        WindowCounter::forget(self::key('lookup', $network));
    }

    private static function digest(string $purpose, string $email, string $code): string
    {
        return hash_hmac('sha256', $purpose . '|' . self::canonical($email) . '|' . $code, wp_salt('auth'));
    }

    private static function canonical(string $email): string
    {
        return strtolower(trim($email));
    }

    private static function key(string $kind, string $value): string
    {
        return 'email_code_' . substr(wp_hash($kind . '|' . (in_array($kind, ['network', 'lookup'], true) ? $value : self::canonical($value))), 0, 32);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T|null
     */
    private static function named(string $name, callable $work)
    {
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . $name, 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return null;
        }
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * The request's network, as CoreX reads the address behind the proxy: an IPv4 address, or an IPv6 /64 (one host
     * holds a whole /64, so each address in it is not a network of its own); '' when there is none (a command).
     */
    private static function network(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                $current = (string) Boot::app()->container()->make(ClientAddress::class)->current();

                return $current === '' ? '' : VisitorAddress::network($current);
            } catch (Throwable) {
                // Fall through to the connection address: a limit on the wrong address beats no limit.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);

        return $address === false ? '' : VisitorAddress::network((string) $address);
    }
}
