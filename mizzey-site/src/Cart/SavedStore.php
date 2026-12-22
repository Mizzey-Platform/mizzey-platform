<?php
/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

defined('ABSPATH') || exit;

/**
 * The saved-for-later table (spec 076 FR-002, FR-003): one row per shopper and line, the shopper being an account id
 * or the hash of a guest key, never the key itself. Products and variations are kept in the default language, and
 * the chosen options language-neutral, so one line matches across languages. Times are Unix seconds.
 *
 * A removed row stays hidden for its Undo seconds (undo_hash, undo_until) and is then discarded, as is an expired one:
 * lazily when its owner's list is read, and by a daily clean-up.
 *
 * A second table keeps each answered request for a short time (FR-008: safe to retry), keyed by the hash of the owner,
 * action and request id, so a retry from another tab or process gets the first answer without the session.
 */
final class SavedStore
{
    public const SCHEMA = 'mizzey_saved_schema';
    public const VERSION = '2';
    public const RECEIPT_SECONDS = 15 * MINUTE_IN_SECONDS;
    public const SWEEP = 'mizzey_saved_sweep';

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
        add_action('init', [self::class, 'schedule']);
        add_action(self::SWEEP, [self::class, 'purge']);
    }

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_saved';
    }

    public static function receipts(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_saved_receipts';
    }

    public static function ready(): bool
    {
        return get_option(self::SCHEMA) === self::VERSION;
    }

    /** Once per version, by one request at a time. */
    public static function install(): void
    {
        if (self::ready()) {
            return;
        }
        global $wpdb;
        $lock = substr('mizzey_saved_install_' . $wpdb->prefix, 0, 64);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock))) {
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
  owner_type varchar(7) NOT NULL,
  owner_id varchar(64) NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  options_hash char(64) NOT NULL,
  attributes text NOT NULL,
  line_options text NOT NULL,
  quantity int(10) unsigned NOT NULL,
  unit_price decimal(26,8) NOT NULL,
  saved_at bigint(20) unsigned NOT NULL,
  expires_at bigint(20) unsigned NOT NULL,
  unavailable tinyint(1) unsigned NOT NULL DEFAULT 0,
  undo_hash char(64) DEFAULT NULL,
  undo_until bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY shopper_line (owner_type,owner_id,product_id,variation_id,options_hash),
  KEY newest (owner_type,owner_id,saved_at),
  KEY expires_at (expires_at)
) " . $wpdb->get_charset_collate() . ';');
            $receipts = self::receipts();
            dbDelta("CREATE TABLE {$receipts} (
  receipt char(64) NOT NULL,
  answer text NOT NULL,
  expires_at bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (receipt),
  KEY expires_at (expires_at)
) " . $wpdb->get_charset_collate() . ';');
            $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
            $kept = $wpdb->get_col("SHOW COLUMNS FROM {$receipts}");
            if (! array_diff(['owner_type', 'owner_id', 'options_hash', 'quantity', 'unit_price', 'expires_at', 'unavailable', 'undo_hash', 'undo_until'], $columns)
                && ! array_diff(['receipt', 'answer', 'expires_at'], $kept)) {
                update_option(self::SCHEMA, self::VERSION, true);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::SWEEP)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::SWEEP);
        }
    }

    /** On the plugin's deactivation: no daily clean-up left behind. */
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook(self::SWEEP);
    }

    /** Every expired save, every removed one past its Undo, and every receipt past its time. */
    public static function purge(): void
    {
        if (! self::ready()) {
            return;
        }
        global $wpdb;
        $now = time();
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires_at <= %d OR undo_until <= %d', self::table(), $now, $now));
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires_at <= %d', self::receipts(), $now));
    }

    /** The first answer to a request, while it is kept, or null. */
    public static function receipt(string $receipt): ?array
    {
        global $wpdb;
        $answer = $wpdb->get_var($wpdb->prepare('SELECT answer FROM %i WHERE receipt = %s AND expires_at > %d', self::receipts(), $receipt, time()));
        $answer = is_string($answer) ? json_decode($answer, true) : null;

        return is_array($answer) ? $answer : null;
    }

    /** Keeps an answer for its request for a short time. */
    public static function answered(string $receipt, array $answer): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (receipt, answer, expires_at) VALUES (%s, %s, %d) ON DUPLICATE KEY UPDATE answer = VALUES(answer), expires_at = VALUES(expires_at)',
            self::receipts(), $receipt, (string) wp_json_encode($answer), time() + self::RECEIPT_SECONDS
        ));
    }

    /** How many visible saves the shopper has, without reading or changing any row. */
    public static function count(array $owner): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE owner_type = %s AND owner_id = %s AND undo_hash IS NULL AND expires_at > %d',
            self::table(), $owner['type'], $owner['id'], time()
        ));
    }

    /** The same, for one shopper, before their list is read. */
    public static function expire(array $owner): void
    {
        global $wpdb;
        $now = time();
        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE owner_type = %s AND owner_id = %s AND (expires_at <= %d OR undo_until <= %d)',
            self::table(), $owner['type'], $owner['id'], $now, $now
        ));
    }

    /** One shopper's visible saves, newest first. */
    public static function rows(array $owner): array
    {
        global $wpdb;

        return (array) $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE owner_type = %s AND owner_id = %s AND undo_hash IS NULL AND expires_at > %d ORDER BY saved_at DESC, id DESC',
            self::table(), $owner['type'], $owner['id'], time()
        ), ARRAY_A);
    }

    /** One of the shopper's saves, hidden ones included, or null: another shopper's id finds nothing. */
    public static function find(array $owner, int $id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id = %d AND owner_type = %s AND owner_id = %s AND expires_at > %d',
            self::table(), $id, $owner['type'], $owner['id'], time()
        ), ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /** The shopper's row for the same line, hidden ones included. */
    public static function same(array $owner, int $product, int $variation, string $hash): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE owner_type = %s AND owner_id = %s AND product_id = %d AND variation_id = %d AND options_hash = %s',
            self::table(), $owner['type'], $owner['id'], $product, $variation, $hash
        ), ARRAY_A);

        return is_array($row) ? $row : null;
    }

    /** Writes a line as the shopper's newest record for it: a new row, or the same line's row in full. */
    public static function put(array $owner, array $line): int
    {
        global $wpdb;
        $old = self::same($owner, (int) $line['product_id'], (int) $line['variation_id'], (string) $line['options_hash']);
        $line = ['owner_type' => $owner['type'], 'owner_id' => $owner['id'], 'unavailable' => 0, 'undo_hash' => null, 'undo_until' => null] + $line;
        if ($old) {
            return false === $wpdb->update(self::table(), $line, ['id' => (int) $old['id']]) ? 0 : (int) $old['id'];
        }

        return $wpdb->insert(self::table(), $line) ? (int) $wpdb->insert_id : 0;
    }

    public static function update(int $id, array $fields): bool
    {
        global $wpdb;

        return false !== $wpdb->update(self::table(), $fields, ['id' => $id]);
    }

    public static function delete(int $id): bool
    {
        global $wpdb;

        return 1 === (int) $wpdb->delete(self::table(), ['id' => $id]);
    }

    /**
     * Keeps the newest `$most` visible saves; the number dropped. `$back` is a save an Undo just brought back: it keeps
     * its old time, so it may be the oldest, and it always stays (the oldest other one goes).
     */
    public static function trim(array $owner, int $most, int $back = 0): int
    {
        $dropped = 0;
        $rows    = self::rows($owner);
        $others  = array_filter($rows, static fn (array $row): bool => (int) $row['id'] !== $back);
        foreach (array_slice($others, $most - (count($rows) - count($others))) as $row) {
            $dropped += self::delete((int) $row['id']) ? 1 : 0;
        }

        return $dropped;
    }

    /** Runs `$work` holding the shopper's lock, so two tabs never act on one list at once; null when busy. */
    public static function locked(array $owner, callable $work): mixed
    {
        global $wpdb;
        $lock = 'mizzey_saved_' . md5($wpdb->prefix . $owner['type'] . $owner['id']);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) {
            return null;
        }
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}
