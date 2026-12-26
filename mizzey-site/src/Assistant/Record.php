<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

/**
 * The record of the assistant connection (FR-037 to FR-040): one row a call, written before the task runs and completed
 * after it. A row that says no outcome is a call that was not finished: the order it names must be checked.
 *
 * It can be opened, completed once, and removed by age. Nothing else here changes a row, and no route or screen does.
 *
 * Never kept: a key, the data a task returned, and a phone number or an email in full (the last four characters are).
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class Record
{
    public const DONE       = 'done';
    public const FAILED     = 'failed';
    public const OUTSIDE    = 'refused_outside';
    public const PERMISSION = 'refused_permission';
    public const RULE       = 'refused_rule';
    public const LIMIT      = 'refused_limit';

    public const KEPT_DAYS = 365;

    /** The longest input value kept, and the longest of a call that was refused. */
    private const VALUE = 200;
    private const BRIEF = 40;

    /** The most bytes the inputs of one row may have. */
    private const INPUTS = 4096;

    /** The inputs that are always a person's own. */
    private const PERSONAL = ['phone', 'email'];

    /**
     * The next reference of the day, by the store's clock: A-20261204-0001. One statement raises the day's counter and
     * hands back the number it raised it to on this connection, so two calls at one moment never share one. Null when
     * the counter cannot be raised.
     */
    public static function reference(int $now): ?string
    {
        global $wpdb;
        $day     = (string) wp_date('Ymd', $now);
        $changed = $wpdb->query($wpdb->prepare('INSERT INTO ' . Tables::days() . ' (day, calls) VALUES (%s, 1) ON DUPLICATE KEY UPDATE calls = LAST_INSERT_ID(calls + 1)', $day)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        if ($changed === false) {
            return null;
        }

        // One row changed is the day's first; two is MySQL's word for a row that was there and was raised.
        return sprintf('A-%s-%04d', $day, $changed === 1 ? 1 : (int) $wpdb->insert_id);
    }

    /**
     * Writes a call's row and answers its reference; null when it could not be written. An empty outcome is a call
     * about to run, which close() completes.
     *
     * @param array{id:int,user_id:int,app:string,reads_only:int} $approval
     * @param array<string,mixed>       $inputs  Only the inputs the task declares.
     * @param list<array<string,mixed>> $changes Each field with its value before.
     */
    public static function open(array $approval, string $task, string $kind, array $inputs = [], array $changes = [], string $outcome = '', string $reason = ''): ?string
    {
        global $wpdb;
        $now       = time();
        $reference = self::reference($now);
        if ($reference === null) {
            return null;
        }
        $written = $wpdb->insert(Tables::calls(), [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'reference'   => $reference,
            'called_at'   => $now,
            'user_id'     => $approval['user_id'],
            'approval_id' => $approval['id'],
            'app'         => $approval['app'],
            'task'        => self::task($task),
            'kind'        => $kind,
            'inputs'      => self::sized(self::inputs($inputs)),
            'orders'      => '[]',
            'products'    => '[]',
            'changes'     => self::json($changes),
            'outcome'     => $outcome,
            'reason'      => $reason,
        ]);

        return $written === 1 ? $reference : null;
    }

    /**
     * Completes a row that has no outcome yet; false when there is none, so a finished row is never written again.
     *
     * @param array{orders?:list<int>,products?:list<int>,changes?:list<array<string,mixed>>} $touched
     */
    public static function close(string $reference, string $outcome, string $reason = '', array $touched = []): bool
    {
        global $wpdb;
        $set = ['outcome' => $outcome, 'reason' => $reason];
        foreach (['orders', 'products', 'changes'] as $column) {
            if (isset($touched[$column])) {
                $set[$column] = self::json($touched[$column]);
            }
        }

        return (int) $wpdb->update(Tables::calls(), $set, ['reference' => $reference, 'outcome' => '']) === 1; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /** Removes the rows older than a year, and the counters of days long past. */
    public static function sweep(int $now): void
    {
        global $wpdb;
        $before = $now - self::KEPT_DAYS * DAY_IN_SECONDS;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Tables::calls() . ' WHERE called_at < %d', $before)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query($wpdb->prepare('DELETE FROM ' . Tables::days() . ' WHERE day < %s', (string) wp_date('Ymd', $before))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    }

    /** A task's name as it may be kept: what a caller sends for one is any text at all. */
    public static function task(string $name): string
    {
        return mb_substr((string) preg_replace('/[^a-z0-9_ .\/\-]/i', '', self::mask($name)), 0, 64);
    }

    /**
     * What is kept of a call refused before its inputs were found to be right: they can be anything, so of each only
     * the first characters stay.
     *
     * @param array<string,mixed> $inputs Only the inputs the task declares.
     * @return array<string,string>
     */
    public static function brief(array $inputs): array
    {
        $kept = [];
        foreach ($inputs as $name => $value) {
            $text        = is_string($value) ? $value : self::json($value);
            $kept[$name] = in_array($name, self::PERSONAL, true) ? self::lastFour($text) : mb_substr(self::mask($text), 0, self::BRIEF);
        }

        return $kept;
    }

    /**
     * @param array<array-key,mixed> $inputs
     * @return array<array-key,mixed>
     */
    private static function inputs(array $inputs, bool $personal = false): array
    {
        $kept = [];
        foreach ($inputs as $name => $value) {
            $own  = $personal || in_array($name, self::PERSONAL, true);
            $name = is_int($name) && $name < 100000000 ? $name : mb_substr(self::mask((string) $name), 0, self::BRIEF);
            // Two names may read the same once they are masked.
            while (array_key_exists($name, $kept)) {
                $name .= '+';
            }
            if (is_array($value)) {
                $kept[$name] = self::inputs($value, $own);
            } elseif (is_scalar($value) && ! is_bool($value)) {
                $text        = (string) $value;
                $masked      = $own ? self::lastFour($text) : mb_substr(self::mask($text), 0, self::VALUE);
                $kept[$name] = $masked === $text ? $value : $masked;
            } else {
                $kept[$name] = $value;
            }
        }

        return $kept;
    }

    /** @param array<array-key,mixed> $inputs The inputs as they are kept; past the size, their names alone. */
    private static function sized(array $inputs): string
    {
        $json = self::json((object) $inputs);

        return strlen($json) <= self::INPUTS ? $json : self::json((object) array_fill_keys(array_slice(array_keys($inputs), 0, 20), '...'));
    }

    /**
     * Any text without a key, an email or a phone number in it. A run of nine digits or more, in either script and with
     * the usual signs between them, is taken for a phone number, whatever stands beside it; a date alone has eight, and
     * the record's own references stay.
     */
    private static function mask(string $text): string
    {
        $text = (string) preg_replace('/[0-9a-f]{64}/i', '[key]', $text);
        $text = (string) preg_replace_callback('/[^\s@<>]+@[^\s@<>]+/u', static fn (array $m): string => self::lastFour($m[0]), $text);

        return (string) preg_replace_callback('/\bA-\d{8}-\d{4,6}(?!\d)|\+?\p{Nd}(?:[\s().\-\/\x{200B}-\x{200F}\x{2010}-\x{2015}\x{202A}-\x{202E}]{0,3}\p{Nd}){8,}/u', static fn (array $m): string => $m[0][0] === 'A' ? $m[0] : self::lastFour($m[0]), $text);
    }

    private static function lastFour(string $value): string
    {
        return '...' . mb_substr(trim($value), -4);
    }

    /** @param mixed $value */
    private static function json($value): string
    {
        return (string) wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
