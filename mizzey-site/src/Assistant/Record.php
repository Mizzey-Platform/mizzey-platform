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

    /** The longest input value kept. */
    private const VALUE = 200;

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
            'inputs'      => self::json((object) self::inputs($inputs)),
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
        return mb_substr((string) preg_replace('/[^a-z0-9_ .\-]/i', '', self::mask($name)), 0, 64);
    }

    /**
     * @param array<array-key,mixed> $inputs
     * @return array<array-key,mixed>
     */
    private static function inputs(array $inputs): array
    {
        $kept = [];
        foreach ($inputs as $name => $value) {
            if (is_array($value)) {
                $kept[$name] = self::inputs($value);
            } elseif (is_scalar($value) && ($name === 'phone' || $name === 'email')) {
                $kept[$name] = self::lastFour((string) $value);
            } elseif (is_string($value) || (is_int($value) && abs($value) > 99999999)) {
                $kept[$name] = mb_substr(self::mask((string) $value), 0, self::VALUE);
            } else {
                $kept[$name] = $value;
            }
        }

        return $kept;
    }

    /**
     * Any text without a key, an email or a phone number in it. A run of 9 to 15 digits, written in either script and
     * with the usual signs between them, is taken for a phone number; a date has eight.
     */
    private static function mask(string $text): string
    {
        $text = (string) preg_replace('/[0-9a-f]{64}/i', '[key]', $text);
        $text = (string) preg_replace_callback('/[^\s@<>]+@[^\s@<>]+/u', static fn (array $m): string => self::lastFour($m[0]), $text);

        return (string) preg_replace_callback('/(?<![\p{L}\p{Nd}\-])\+?\p{Nd}[\p{Nd} ().\-]{7,}\p{Nd}/u', static function (array $m): string {
            $digits = (int) preg_match_all('/\p{Nd}/u', $m[0]);

            return $digits >= 9 && $digits <= 15 ? self::lastFour($m[0]) : $m[0];
        }, $text);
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
