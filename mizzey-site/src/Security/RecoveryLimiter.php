<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use Corex\Boot;
use Corex\Http\ClientAddress;
use Throwable;
use WP_Error;
use WP_User;

/**
 * Password-recovery requests are rate limited, per account and per client address.
 *
 * Neither WordPress, WooCommerce nor CoreX limits recovery requests: CoreX's limiter wraps only its own controllers.
 * WordPress's `retrieve_password()` and WooCommerce's account page both fire `lostpassword_post` before any email is
 * sent and abort on an error added there, so one hook covers both pages in every language.
 *
 * The client address comes from CoreX's `ClientAddress` service, the one its login lockout uses, so a visitor behind
 * the proxy is identified the same way by both. An unknown login counts against the address only. Reaching the
 * account limit can reveal that an account exists. Each counter is a fixed window from its first request; a refused
 * request does not count and does not extend the window.
 *
 * Reading and raising the counters happens under one database lock, so parallel requests cannot all read the same
 * count and all pass (audit of 2 November 2026). A request that cannot take the lock within a few seconds is refused:
 * a rate limit fails closed. The counters are kept in the database (WindowCounter), never in a transient, so an
 * object cache that is flushed, evicts or loses its server cannot reset them.
 *
 * Register id: NFR-05 (rate limiting). See specs/007-security-baseline, FR-006.
 */
final class RecoveryLimiter
{
    public const ERROR = 'mizzey_recovery_limited';

    /** @var array{account:int,address:int,window:int} */
    private const DEFAULTS = ['account' => 3, 'address' => 10, 'window' => 900];

    /** Seconds a request waits for the counters' lock before it is refused. */
    public const LOCK_WAIT = 3;

    public static function register(): void
    {
        add_action('lostpassword_post', [self::class, 'limit'], 10, 2);
    }

    /**
     * The documented settings, filterable through `mizzey_recovery_limits`. A value that is not a positive whole
     * number falls back to its default.
     *
     * @return array{account:int,address:int,window:int}
     */
    public static function limits(): array
    {
        $filtered = apply_filters('mizzey_recovery_limits', self::DEFAULTS);
        $limits   = self::DEFAULTS;
        foreach (array_keys(self::DEFAULTS) as $key) {
            $value = is_array($filtered) ? ($filtered[$key] ?? null) : null;
            if (! is_int($value) && ! is_string($value)) {
                continue;
            }
            $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value !== false) {
                $limits[$key] = $value;
            }
        }

        return $limits;
    }

    /**
     * @param WP_User|false $user The account asked for, or false when no account matches.
     */
    public static function limit(WP_Error $errors, mixed $user): void
    {
        $limits   = self::limits();
        $counters = [];
        if ($user instanceof WP_User) {
            $counters[] = [self::key('account', (string) $user->ID), $limits['account']];
        }
        // Counted by network (spec 070, FR-004): an IPv6 /64 is one host's, so its addresses share one count.
        $address = self::address();
        if ($address !== '') {
            $counters[] = [self::key('address', VisitorAddress::network($address)), $limits['address']];
        }

        if ($counters === []) {
            return;
        }

        global $wpdb;
        $lock = self::lockName();
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT)) !== '1') {
            self::refuse($errors);

            return;
        }
        try {
            $now = time();
            foreach ($counters as [$key, $max]) {
                if (self::read($key, $now, $limits['window'])['count'] >= $max) {
                    self::refuse($errors);

                    return;
                }
            }
            foreach ($counters as [$key]) {
                WindowCounter::raise($key, $now, $limits['window']);
            }
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    /** The name of the lock that serialises the counters, one per site; MySQL allows 64 characters. */
    public static function lockName(): string
    {
        global $wpdb;

        return substr('mizzey_recovery_' . $wpdb->prefix, 0, 64);
    }

    private static function refuse(WP_Error $errors): void
    {
        $errors->add(
            self::ERROR,
            __('Too many password reset requests. Please wait a few minutes and try again.', 'mizzey-site'),
        );
    }

    /**
     * Remove the counters for an account and an address. The security check and the scenarios use it to leave
     * the runtime as they found it.
     */
    public static function forget(int $userId, string $address): void
    {
        WindowCounter::forget(self::key('account', (string) $userId));
        WindowCounter::forget(self::key('address', VisitorAddress::network($address)));
    }

    /**
     * @return array{count:int,until:int}
     */
    private static function read(string $key, int $now, int $window): array
    {
        // In the database, never in a transient: no object cache may hold a security counter (WindowCounter).
        return WindowCounter::read($key, $now, $window);
    }

    private static function key(string $kind, string $value): string
    {
        return 'mizzey_recovery_' . substr(wp_hash($kind . '|' . $value), 0, 32);
    }

    /**
     * Resolved when a request arrives, never earlier: CoreX boots on `plugins_loaded`.
     */
    public static function address(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                return (string) Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (Throwable) {
                // Fall through to the connection address: a limit on the wrong address beats no limit.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);

        return $address === false ? '' : (string) $address;
    }
}
