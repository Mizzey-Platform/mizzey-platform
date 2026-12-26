<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

/**
 * The three tables of the assistant connection: the approvals (one key each), the calls (the record), and the counter
 * that numbers the calls of a day. Made once, as the store's other tables are (RequestCounts), and swept daily.
 *
 * Register id: D-30. See specs/065-assistant-connection, FR-006, FR-037, FR-038 and FR-040.
 */
final class Tables
{
    public const SCHEMA  = 'mizzey_assistant_schema';
    public const VERSION = '2';
    public const EVENT   = 'mizzey_assistant_sweep';

    /** Set while the tables could not be made, so only one request in this many seconds tries. */
    private const FAILED = 'mizzey_assistant_schema_failed';
    private const RETRY  = 300;

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
        add_action('init', [self::class, 'schedule']);
        add_action(self::EVENT, [self::class, 'sweep']);
    }

    public static function approvals(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_assistant_approvals';
    }

    public static function calls(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_assistant_calls';
    }

    public static function days(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_assistant_days';
    }

    public static function ready(): bool
    {
        return get_option(self::SCHEMA) === self::VERSION;
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::EVENT)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::EVENT);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::EVENT);
    }

    public static function sweep(): void
    {
        if (self::ready()) {
            Record::sweep(time());
            Keys::sweep(time());
        }
    }

    /** Creates the tables (idempotent). One request does it, and a failure is not tried again on every request. */
    public static function install(): void
    {
        if (self::ready() || get_transient(self::FAILED) !== false) {
            return;
        }
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'assistant_install', 0, 64);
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
            $end       = ' ' . $wpdb->get_charset_collate() . ';';
            $approvals = self::approvals();
            $calls     = self::calls();
            $days      = self::days();
            dbDelta("CREATE TABLE {$approvals} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  app varchar(40) NOT NULL,
  key_hash char(64) NOT NULL,
  reads_only tinyint(1) NOT NULL DEFAULT 1,
  created_at int(10) unsigned NOT NULL,
  expires_at int(10) unsigned NOT NULL,
  last_used int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY key_hash (key_hash),
  KEY user_id (user_id)
)" . $end);
            dbDelta("CREATE TABLE {$calls} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reference varchar(24) NOT NULL,
  called_at int(10) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  approval_id bigint(20) unsigned NOT NULL,
  app varchar(40) NOT NULL,
  task varchar(64) NOT NULL,
  kind varchar(10) NOT NULL,
  inputs longtext NOT NULL,
  orders longtext NOT NULL,
  products longtext NOT NULL,
  changes longtext NOT NULL,
  outcome varchar(20) NOT NULL,
  reason varchar(40) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY reference (reference),
  KEY called_at (called_at),
  KEY user_id (user_id,called_at)
)" . $end);
            dbDelta("CREATE TABLE {$days} (
  day char(8) NOT NULL,
  calls int(10) unsigned NOT NULL,
  PRIMARY KEY  (day)
)" . $end);
            foreach ([$approvals, $calls, $days] as $table) {
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    set_transient(self::FAILED, 1, self::RETRY);

                    return;
                }
            }
            // Saved as off, so the switch is read with the other options and no request asks the database for it alone.
            add_option(Endpoint::SWITCH, 'no', '', true);
            update_option(self::SCHEMA, self::VERSION, true);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }
}
