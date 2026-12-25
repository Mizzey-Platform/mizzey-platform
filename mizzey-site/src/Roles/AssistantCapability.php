<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Roles;

defined('ABSPATH') || exit;

use MizzeySite\Stock\StockFeedRoute;

/**
 * The permission to use the store through the assistant connection (FR-011): given to one account at a time and never
 * through a role, so it is read from the account's own capabilities and a role that holds it opens nothing.
 *
 * Only an administrator or a shop manager can hold it. An account that also has the marketing or the stock feed role
 * cannot, whatever else it is.
 *
 * Register ids: ADM-159 (staff text in English), D-30. See specs/065-assistant-connection, slice 1.
 */
final class AssistantCapability
{
    public const CAP    = 'mizzey_use_assistant';
    public const ROLES  = ['administrator', 'shop_manager'];
    public const BARRED = [MarketingRole::ROLE, StockFeedRoute::ROLE];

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

    public static function remove(\WP_User $user): void
    {
        $user->remove_cap(self::CAP);
    }
}
