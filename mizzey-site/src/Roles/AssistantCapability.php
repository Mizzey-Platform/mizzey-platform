<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Roles;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\Keys;
use MizzeySite\Assistant\Tables;
use MizzeySite\Stock\StockFeedRoute;

/**
 * The permission to use the store through the assistant connection (FR-011): given to one account at a time and never
 * through a role, so it is read from the account's own capabilities and a role that holds it opens nothing.
 *
 * Only an administrator or a shop manager can hold it. An account that also has the marketing or the stock feed role
 * cannot, whatever else it is.
 *
 * It ends, and every key of the account with it, when a role of the account or its password changes, when its second
 * step is removed, and when the account is deleted. Nothing gives it back but the owner, by hand (FR-045).
 *
 * Register ids: ADM-159 (staff text in English), D-30. See specs/065-assistant-connection, slice 1.
 */
final class AssistantCapability
{
    public const CAP    = 'mizzey_use_assistant';
    public const ROLES  = ['administrator', 'shop_manager'];
    public const BARRED = [MarketingRole::ROLE, StockFeedRoute::ROLE];

    public static function register(): void
    {
        foreach (['set_user_role', 'add_user_role', 'remove_user_role'] as $hook) {
            add_action($hook, [self::class, 'end']);
        }
        add_action('wp_set_password', [self::class, 'passwordSet'], 10, 3);
        // WP 2FA's own two events: the user or the owner removed the account's second step.
        add_action('wp_2fa_after_method_is_removed', [self::class, 'end']);
        add_action('wp_2fa_method_has_been_removed', [self::class, 'end']);
        add_action('deleted_user', [self::class, 'deleted']);
    }

    /**
     * Ends the permission and the keys of an account that has it; another account costs no query.
     *
     * @param mixed $account The account or its number.
     */
    public static function end($account): void
    {
        // Read again: the object an event hands over may be older than the account.
        $user = get_userdata($account instanceof \WP_User ? $account->ID : (int) $account);
        if ($user instanceof \WP_User && isset($user->caps[self::CAP])) {
            self::remove($user);
        }
    }

    /**
     * WordPress also sets the password again, unchanged, when a sign-in stores it in a newer form: that is no change.
     *
     * @param mixed $password
     * @param mixed $id
     * @param mixed $old The account before it.
     */
    public static function passwordSet($password, $id, $old = null): void
    {
        $user = get_userdata((int) $id);
        if (! $user instanceof \WP_User || ! isset($user->caps[self::CAP])) {
            return;
        }
        if ($old instanceof \WP_User && wp_check_password((string) $password, $old->user_pass)) {
            return;
        }
        self::remove($user);
    }

    /** @param mixed $id */
    public static function deleted($id): void
    {
        if (Tables::ready()) {
            Keys::removeAll((int) $id);
        }
    }

    /** Whether an account of these roles may be given the permission at all. */
    public static function may(\WP_User $user): bool
    {
        return array_intersect(self::ROLES, $user->roles) !== [] && array_intersect(self::BARRED, $user->roles) === [];
    }

    public static function holds(\WP_User $user): bool
    {
        return self::may($user) && ($user->caps[self::CAP] ?? false) === true;
    }

    /** Gives it to the account; false when its role cannot hold it. */
    public static function allow(\WP_User $user): bool
    {
        if (! self::may($user)) {
            return false;
        }
        $user->add_cap(self::CAP);

        return true;
    }

    /** Takes it from the account, with every key the account has. */
    public static function remove(\WP_User $user): void
    {
        $user->remove_cap(self::CAP);
        self::deleted($user->ID);
    }
}
