<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The refusal record (spec 070, Key Entities): the requests a limit refused, one row for each limit, key and minute with
 * the number refused in that minute, so a flood costs one small write a minute for each key. The key is hashed with
 * the site's salt (Limiter::counter); no raw address, phone or email is kept (SC-003). Rows are kept 30 days for the
 * daily summary (FR-014) and swept by a daily event, and at most once an hour as rows are written. The same sweep
 * removes the expired counters (WindowCounter).
 *
 * Register ids: NFR-05, NFR-10. See specs/070-launch-security, slice 1.
 */
final class RefusalLog
{
    public const SCHEMA  = 'mizzey_refusals_schema';
    /** 2: one row a minute for each limit and key, with a count (22 December 2026). */
    public const VERSION   = '2';
    public const KEEP_DAYS = 30;
    /** The daily sweep's event. */
    public const SWEEP_EVENT = 'mizzey_refusals_sweep';
    /** Set for an hour after a sweep made while writing, so a flood does not sweep on every write. */
    public const SWEPT = 'mizzey_refusals_swept';
    /** Old rows removed per sweep made while writing, at most. */
    private const SWEEP = 200;

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
        add_action('init', [self::class, 'schedule']);
        add_action(self::SWEEP_EVENT, [self::class, 'sweep']);
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::SWEEP_EVENT)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::SWEEP_EVENT);
        }
    }

    /** Removes the daily event when the plugin is deactivated. */
    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::SWEEP_EVENT);
    }

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_refusals';
    }

    public static function ready(): bool
    {
        return get_option(self::SCHEMA) === self::VERSION;
    }

    /**
     * Creates the table, or brings it to this version (idempotent); one request installs it while others wait for the
     * next. Version 1 kept one row for each refusal under no unique key; its rows are dropped with it, as the minute
     * rows cannot be keyed over them.
     */
    public static function install(): void
    {
        if (self::ready()) {
            return;
        }
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'refusals_install', 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }
        try {
            wp_cache_delete(self::SCHEMA, 'options');
            if (self::ready()) {
                return;
            }
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $table = self::table();
            if (get_option(self::SCHEMA) === '1') {
                $wpdb->query("DROP TABLE IF EXISTS {$table}"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
            }
            dbDelta("CREATE TABLE {$table} (
  limit_name varchar(64) NOT NULL,
  key_hash char(38) NOT NULL,
  refused_at datetime NOT NULL,
  refusals int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (limit_name,key_hash,refused_at),
  KEY refused_at (refused_at)
) " . $wpdb->get_charset_collate() . ';');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                update_option(self::SCHEMA, self::VERSION, true);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** Counts one refusal in its minute's row, and sweeps at most once an hour. */
    public static function record(string $limit, string $keyHash, int $now): void
    {
        if (! self::ready()) {
            return;
        }
        global $wpdb;
        $table = self::table();
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "INSERT INTO {$table} (limit_name, key_hash, refused_at, refusals) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE refusals = refusals + 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $limit,
            $keyHash,
            self::stamp($now - $now % MINUTE_IN_SECONDS)
        ));
        if (get_transient(self::SWEPT) === false) {
            set_transient(self::SWEPT, 1, HOUR_IN_SECONDS);
            self::sweep(self::SWEEP, $now);
        }
        try {
            RefusalBurst::count($limit, $now);
        } catch (\Throwable $e) {
            unset($e); // The alert never changes what the refused visitor is answered.
        }
    }

    /**
     * Removes the rows past the 30 days and the counters whose window has passed: all of them from the daily event,
     * a few while writing.
     */
    public static function sweep(int $limit = 0, ?int $now = null): void
    {
        $now = $now ?? time();
        if (self::ready()) {
            global $wpdb;
            $table = self::table();
            $cap   = $limit > 0 ? ' LIMIT ' . $limit : '';
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE refused_at < %s{$cap}", self::stamp($now - self::KEEP_DAYS * DAY_IN_SECONDS))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        WindowCounter::sweep($limit, $now);
    }

    /**
     * Refusals since a time, by limit name (the minute rows summed).
     *
     * @return array<string,int>
     */
    public static function counts(int $since): array
    {
        if (! self::ready()) {
            return [];
        }
        global $wpdb;
        $table = self::table();
        $rows  = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT limit_name, SUM(refusals) AS refusals FROM {$table} WHERE refused_at >= %s GROUP BY limit_name", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::stamp($since - $since % MINUTE_IN_SECONDS)
        ), ARRAY_A);
        $counts = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $counts[(string) $row['limit_name']] = (int) $row['refusals'];
        }

        return $counts;
    }

    /**
     * Refusals in a period (`$to` not included), by limit and minute, for the daily summary. Bounded by the period on the
     * refused_at key; at most one row a minute for each limit comes back.
     *
     * @return array<string,array<int,int>> limit => (minute, a Unix time => refusals)
     */
    public static function minutes(int $from, int $to): array
    {
        if (! self::ready()) {
            return [];
        }
        global $wpdb;
        $table = self::table();
        $rows  = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT limit_name, refused_at, SUM(refusals) AS refusals FROM {$table} WHERE refused_at >= %s AND refused_at < %s GROUP BY limit_name, refused_at", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::stamp($from - $from % MINUTE_IN_SECONDS),
            self::stamp($to)
        ), ARRAY_A);
        $minutes = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $minutes[(string) $row['limit_name']][(int) strtotime($row['refused_at'] . ' UTC')] = (int) $row['refusals'];
        }

        return $minutes;
    }

    /** How many different keys (networks, accounts) one limit refused in a period (`$to` not included). */
    public static function keys(string $limit, int $from, int $to): int
    {
        if (! self::ready()) {
            return 0;
        }
        global $wpdb;
        $table = self::table();

        return (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT COUNT(DISTINCT key_hash) FROM {$table} WHERE limit_name = %s AND refused_at >= %s AND refused_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $limit,
            self::stamp($from - $from % MINUTE_IN_SECONDS),
            self::stamp($to)
        ));
    }

    /** A time as the record's UTC datetime column holds it. */
    private static function stamp(int $time): string
    {
        return gmdate('Y-m-d', $time) . ' ' . gmdate('H:i:s', $time);
    }
}
