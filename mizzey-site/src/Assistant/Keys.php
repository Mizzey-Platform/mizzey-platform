<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Roles\AssistantCapability;

/**
 * The approvals and their keys (FR-006, FR-009, FR-013). A key is 32 random bytes; the store keeps its SHA-256 and
 * nothing else, so a copy of the database opens nothing. One approval is one account and one app, removed on its own.
 *
 * A key is read by the endpoint only, from its own request (FR-010): nothing here signs a request in to WordPress.
 *
 * A test key, made by `wp mizzey assistant key`, reads only, lives 24 hours, and is refused where the site is in
 * production, both when it is made and at every use: a database copied there brings no open door with it.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class Keys
{
    public const TEST        = 'test';
    public const TEST_LIFE   = DAY_IN_SECONDS;
    public const PER_ACCOUNT = 5;

    /**
     * Makes a test key. The key is in the answer and nowhere else.
     *
     * @return array{key:string,expires:int}|array{refused:string}
     */
    public static function test(\WP_User $user): array
    {
        if (self::production()) {
            return ['refused' => 'production'];
        }
        if (! AssistantCapability::holds($user)) {
            return ['refused' => 'permission'];
        }
        if (count(self::of($user->ID)) >= self::PER_ACCOUNT) {
            return ['refused' => 'too_many'];
        }
        $key = self::make($user->ID, self::TEST, self::TEST_LIFE, true);

        return $key === null ? ['refused' => 'not_saved'] : ['key' => $key, 'expires' => time() + self::TEST_LIFE];
    }

    /** One approval with its key; null when the account has all it may have, or when it could not be saved. */
    public static function make(int $userId, string $app, int $life, bool $readsOnly): ?string
    {
        if (count(self::of($userId)) >= self::PER_ACCOUNT) {
            return null;
        }
        global $wpdb;
        $key  = bin2hex(random_bytes(32));
        $now  = time();
        $made = $wpdb->insert(self::table(), [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'user_id'    => $userId,
            'app'        => $app,
            'key_hash'   => self::hash($key),
            'reads_only' => (int) $readsOnly,
            'created_at' => $now,
            'expires_at' => $now + $life,
            'last_used'  => 0,
        ]);

        return $made === 1 ? $key : null;
    }

    /**
     * The approval a key belongs to, or why there is none.
     *
     * @return array{approval:array{id:int,user_id:int,app:string,reads_only:int}|null,reason:string,user_id:int}
     */
    public static function check(string $key, ?int $now = null): array
    {
        global $wpdb;
        $now  = $now ?? time();
        $none = static fn (string $reason, int $userId = 0): array => ['approval' => null, 'reason' => $reason, 'user_id' => $userId];
        if (preg_match('/^[0-9a-f]{64}$/D', $key) !== 1) {
            return $none('unknown');
        }
        $hash = self::hash($key);
        $row  = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE key_hash = %s', $hash), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        // The column's collation may take two hashes for one: the last word is a comparison in constant time.
        if (! is_array($row) || ! hash_equals((string) $row['key_hash'], $hash)) {
            return $none('unknown');
        }
        $userId = (int) $row['user_id'];
        if ((int) $row['expires_at'] <= $now) {
            return $none('expired', $userId);
        }
        if ($row['app'] === self::TEST && self::production()) {
            return $none('production', $userId);
        }
        $wpdb->update(self::table(), ['last_used' => $now], ['id' => (int) $row['id']]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        return [
            'approval' => ['id' => (int) $row['id'], 'user_id' => $userId, 'app' => (string) $row['app'], 'reads_only' => (int) $row['reads_only']],
            'reason'   => '',
            'user_id'  => $userId,
        ];
    }

    /**
     * An account's approvals that have not ended, without their hashes.
     *
     * @return list<array{id:int,app:string,created_at:int,expires_at:int,last_used:int}>
     */
    public static function of(int $userId): array
    {
        global $wpdb;
        $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY id', $userId), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
        $live = [];
        foreach ($rows as $row) {
            if ((int) $row['expires_at'] > time()) {
                $live[] = ['id' => (int) $row['id'], 'app' => (string) $row['app'], 'created_at' => (int) $row['created_at'], 'expires_at' => (int) $row['expires_at'], 'last_used' => (int) $row['last_used']];
            }
        }

        return $live;
    }

    /** Removes one approval of an account; false when that account has none by this number. */
    public static function remove(int $userId, int $id): bool
    {
        global $wpdb;

        return (int) $wpdb->delete(self::table(), ['id' => $id, 'user_id' => $userId]) === 1; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /** Removes every approval of an account; how many went. */
    public static function removeAll(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->delete(self::table(), ['user_id' => $userId]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /** Removes the approvals that ended. */
    public static function sweep(int $now): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE expires_at <= %d', $now)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
    }

    private static function table(): string
    {
        return Tables::approvals();
    }

    private static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    private static function production(): bool
    {
        return wp_get_environment_type() === 'production';
    }
}
