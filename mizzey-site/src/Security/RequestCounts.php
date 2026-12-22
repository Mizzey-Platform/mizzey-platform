<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use Throwable;

/**
 * The counter of the busy limits (spec 070, Counters, slice 4): pages, the Store API, cart and wishlist changes and
 * checkout submissions. One row for each limit, hashed key and window start, raised with one atomic statement and no
 * named lock, so shoppers of one network never wait for each other.
 *
 * Past the number a request is refused until its window ends. A limit with a hold (Limit::$hold: the pages) refuses for
 * one full window from the request that passed the number, kept in the same table as the row whose window start is 0
 * with the hold's end as its count; while it lasts requests are refused and not counted, so a flood does not extend it.
 * A count that cannot be made (no table yet, a database error) lets the request through: a busy page must
 * not go down with its counter. A table that is gone is noticed when a count fails, and made again by the next request;
 * one that cannot be made is tried again after RETRY seconds, and `wp mizzey security check` says so (BaselineReport).
 *
 * The key is Limiter's, hashed with the site's salt: no raw address is kept (SC-003). Finished rows go with the
 * refusal record's sweep (RefusalLog).
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 4.
 */
final class RequestCounts
{
    public const SCHEMA  = 'mizzey_request_counts_schema';
    public const VERSION = '2';

    /** Set while the table could not be made, so only one request in this many seconds tries. */
    private const FAILED = 'mizzey_request_counts_failed';
    private const RETRY  = 300;

    /** The window start of a hold's row. */
    private const HOLD = 0;

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
    }

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_request_counts';
    }

    public static function ready(): bool
    {
        return get_option(self::SCHEMA) === self::VERSION;
    }

    /** Whether the table is there in this version's form, asked of the database itself. */
    public static function present(): bool
    {
        global $wpdb;
        $shown = $wpdb->suppress_errors(true);
        try {
            return self::ready() && (string) $wpdb->get_var('SHOW INDEX FROM ' . self::table() . " WHERE Key_name = 'window_start'") !== ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        } finally {
            $wpdb->suppress_errors($shown);
        }
    }

    /**
     * Creates the table, or brings it to this version (idempotent; version 1 had no key on window_start, which the
     * sweep reads by). One request installs it while others count nothing, and a failure is not tried on every request.
     */
    public static function install(): void
    {
        if (self::ready() || get_transient(self::FAILED) !== false) {
            return;
        }
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'requests_install', 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }
        try {
            wp_cache_delete(self::SCHEMA, 'options');
            if (self::ready()) {
                return;
            }
            if (! function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
            $table = self::table();
            dbDelta("CREATE TABLE {$table} (
  limit_name varchar(64) NOT NULL,
  key_hash char(38) NOT NULL,
  window_start int(10) unsigned NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (limit_name,key_hash,window_start),
  KEY window_start (window_start)
) " . $wpdb->get_charset_collate() . ';');
            if (self::exists()) {
                update_option(self::SCHEMA, self::VERSION, true);
            } else {
                set_transient(self::FAILED, 1, self::RETRY);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** Whether the request is served; $count raises the counter, $decide lets it refuse. */
    public static function attempt(Limit $limit, string $key, int $now, bool $decide = true, bool $count = true): LimitVerdict
    {
        if (! self::ready()) {
            return LimitVerdict::serve(false);
        }
        global $wpdb;
        $shown = $wpdb->suppress_errors(true);
        try {
            $hold = $decide && $limit->hold ? (int) self::read($limit, $key, self::HOLD) : 0;
            if ($hold > $now) {
                return LimitVerdict::refuse($hold - $now);
            }
            $rest = $limit->window - $now % $limit->window;
            if (! $count) {
                return (int) self::read($limit, $key, $now - $now % $limit->window) < $limit->number ? LimitVerdict::serve() : LimitVerdict::refuse($rest);
            }
            $hits = self::hit($limit, $key, $now);
            if ($hits === null) {
                self::noticeMissing();

                return LimitVerdict::serve(false);
            }
            if (! $decide || $hits <= $limit->number) {
                return LimitVerdict::serve();
            }
            if (! $limit->hold) {
                return LimitVerdict::refuse($rest);
            }
            self::raise($limit, $key, self::HOLD, $now + $limit->window);

            return LimitVerdict::refuse($limit->window);
        } catch (Throwable) {
            return LimitVerdict::serve(false);
        } finally {
            $wpdb->suppress_errors($shown);
        }
    }

    /** Clears one key of a limit. */
    public static function forget(Limit $limit, string $key): void
    {
        if (self::ready()) {
            global $wpdb;
            $wpdb->delete(self::table(), ['limit_name' => $limit->name, 'key_hash' => $key]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * Removes the holds that ended and the windows that finished: a known limit's after one window of its own, any
     * other row after the longest window the settings allow. $cap is the most rows each statement removes, 0 for all.
     *
     * @param array<string,Limit> $limits
     */
    public static function sweep(array $limits, int $cap, int $now): void
    {
        if (! self::ready()) {
            return;
        }
        global $wpdb;
        $table = self::table();
        $end   = $cap > 0 ? ' LIMIT ' . $cap : '';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE window_start = 0 AND hits <= %d{$end}", $now));
        foreach ($limits as $limit) {
            if ($limit->busy) {
                $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE limit_name = %s AND window_start > 0 AND window_start <= %d{$end}", $limit->name, $now - $limit->window));
            }
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE window_start > 0 AND window_start <= %d{$end}", $now - LimitSettings::MAX_WINDOW));
        // phpcs:enable
    }

    private static function exists(): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::table())) === self::table(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /** After a count that failed: a table the database answers is not there is made again by the next request. */
    private static function noticeMissing(): void
    {
        global $wpdb;
        if (! self::exists() && $wpdb->last_error === '') {
            delete_option(self::SCHEMA);
        }
    }

    /** One row's count, null when it has none; a hold's row holds its end. */
    private static function read(Limit $limit, string $key, int $start): ?string
    {
        global $wpdb;
        $table = self::table();

        return $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT hits FROM {$table} WHERE limit_name = %s AND key_hash = %s AND window_start = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $limit->name,
            $key,
            $start
        ));
    }

    /**
     * Counts one request in its window and answers the count this request made, null when it could not. The count comes
     * back with the statement itself (LAST_INSERT_ID), so two requests at once never read the same one.
     */
    private static function hit(Limit $limit, string $key, int $now): ?int
    {
        global $wpdb;
        $table = self::table();
        $rows  = $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "INSERT INTO {$table} (limit_name, key_hash, window_start, hits) VALUES (%s, %s, %d, 1) ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $limit->name,
            $key,
            $now - $now % $limit->window
        ));
        if (! is_int($rows) || $rows < 1) {
            return null;
        }

        return $rows === 1 ? 1 : (int) $wpdb->insert_id;
    }

    /** Sets a row's count to at least $hits. */
    private static function raise(Limit $limit, string $key, int $start, int $hits): void
    {
        global $wpdb;
        $table = self::table();
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "INSERT INTO {$table} (limit_name, key_hash, window_start, hits) VALUES (%s, %s, %d, %d) ON DUPLICATE KEY UPDATE hits = GREATEST(hits, VALUES(hits))", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $limit->name,
            $key,
            $start,
            $hits
        ));
    }
}
