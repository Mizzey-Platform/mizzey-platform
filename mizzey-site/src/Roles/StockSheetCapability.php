<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Roles;

defined('ABSPATH') || exit;

/**
 * The stock sheet is a capability of its own, so the owner can take it away from a role without rebuilding it. It is
 * given once to the Administrator and the Shop manager; a later removal by the owner is kept, as RefundCapability's is.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-026.
 */
final class StockSheetCapability
{
    public const CAP = 'mizzey_stock_sheet';

    /** Set once the capability has been given, so it is never given again after the owner removes it. */
    public const GRANTED = 'mizzey_stock_sheet_capability_granted';

    public static function register(): void
    {
        add_action('init', [self::class, 'grant'], 5);
    }

    public static function grant(): void
    {
        // The flag is autoloaded, so this check makes no query.
        if ((wp_load_alloptions()[self::GRANTED] ?? null) === '1' || get_option(self::GRANTED) === '1') {
            return;
        }
        foreach (['administrator', 'shop_manager'] as $name) {
            get_role($name)?->add_cap(self::CAP);
        }
        update_option(self::GRANTED, '1', true);
    }
}
