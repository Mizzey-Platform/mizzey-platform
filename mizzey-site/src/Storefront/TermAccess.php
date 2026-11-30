<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The store's own fields on the category, brand and collection screens are saved for whoever manages the store's
 * categories (`manage_product_terms`). A role that opens one of these screens without that right (Marketing, on
 * Collections, specs/064) is not shown a field that would not be saved: one line says why, on each form.
 *
 * Register ids: MKT-22. See specs/064-agency-access.
 */
final class TermAccess
{
    public const CAP = 'manage_product_terms';

    /** @var array<string,bool> The forms that have said it in this request. */
    private static array $said = [];

    /** Whether the fields may be shown; if not, the line is printed once for the form ("add", "edit"). */
    public static function open(string $form): bool
    {
        if (current_user_can(self::CAP)) {
            return true;
        }
        if (! isset(self::$said[$form])) {
            self::$said[$form] = true;
            $line = '<p class="description mizzey-term-access">' . esc_html__('The pictures, the home page settings, the search engine settings and the product order are set by the store managers. Your role can edit the name, the address and the description.', 'mizzey-site') . '</p>';
            echo $form === 'edit' ? '<tr class="form-field"><td colspan="2">' . $line . '</td></tr>' : '<div class="form-field">' . $line . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
        }

        return false;
    }
}
