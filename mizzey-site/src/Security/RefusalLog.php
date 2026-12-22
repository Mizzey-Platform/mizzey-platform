<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The refusal record (spec 070, Key Entities): one row for each request a limit refused, with the limit's name, the
 * key hashed with the site's salt (Limiter::counter) and the time, kept 30 days for the daily summary (FR-014). No raw
 * address, phone or email is kept (SC-003). Rows older than 30 days are removed as new ones are written.
 *
 * Register ids: NFR-05, NFR-10. See specs/070-launch-security, slice 1.
 */
final class RefusalLog
{
    public const SCHEMA  = 'mizzey_refusals_schema';
    public const VERSION = '1';
    public const KEEP_DAYS = 30;
    /** Old rows removed per write, at most. */
    private const SWEEP = 200;

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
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

    /** Creates the table once (idempotent); one request installs it while others wait for the next. */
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
            dbDelta("CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  limit_name varchar(64) NOT NULL,
  key_hash char(38) NOT NULL,
  refused_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY limit_time (limit_name, refused_at),
  KEY refused_at (refused_at)
) " . $wpdb->get_charset_collate() . ';');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                update_option(self::SCHEMA, self::VERSION, true);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** Keeps one refusal and removes some rows past the 30 days. */
    public static function record(string $limit, string $keyHash, int $now): void
    {
        if (! self::ready()) {
            return;
        }
        global $wpdb;
        $table = self::table();
        $wpdb->insert($table, ['limit_name' => $limit, 'key_hash' => $keyHash, 'refused_at' => self::stamp($now)]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "DELETE FROM {$table} WHERE refused_at < %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::stamp($now - self::KEEP_DAYS * DAY_IN_SECONDS),
            self::SWEEP
        ));
    }

    /**
     * Refusals since a time, by limit name.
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
            "SELECT limit_name, COUNT(*) AS refusals FROM {$table} WHERE refused_at >= %s GROUP BY limit_name", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::stamp($since)
        ), ARRAY_A);
        $counts = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $counts[(string) $row['limit_name']] = (int) $row['refusals'];
        }

        return $counts;
    }

    /** A time as the record's UTC datetime column holds it. */
    private static function stamp(int $time): string
    {
        return gmdate('Y-m-d', $time) . ' ' . gmdate('H:i:s', $time);
    }
}
