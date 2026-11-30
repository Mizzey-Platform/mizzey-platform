<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Catalogue;

defined('ABSPATH') || exit;

/**
 * "Show as a filter" on each global attribute (Products > Attributes): whether shoppers filter a listing by it. On for
 * every attribute until staff switch it off, so only the ones switched off are kept (`mizzey_attributes_not_filters`,
 * their ids). One setting for both languages. An attribute changed by a program or the REST API keeps its choice.
 *
 * Register ids: PLP-06, PLP-10. See specs/066-stage-2-shop-front, "Merchandising by staff".
 */
final class AttributeFilter
{
    public const OPTION = 'mizzey_attributes_not_filters';
    public const FIELD  = 'mizzey_attribute_filter';

    public static function register(): void
    {
        add_action('woocommerce_after_add_attribute_fields', [self::class, 'addField']);
        add_action('woocommerce_after_edit_attribute_fields', [self::class, 'editField']);
        add_action('woocommerce_attribute_added', [self::class, 'save']);
        add_action('woocommerce_attribute_updated', [self::class, 'save']);
        add_action('woocommerce_attribute_deleted', [self::class, 'forget']);
    }

    /** @return list<int> The attributes switched off. */
    private static function off(): array
    {
        return array_values(array_map('intval', (array) get_option(self::OPTION, [])));
    }

    /** Whether shoppers filter by an attribute. */
    public static function shown(int $attributeId): bool
    {
        return ! in_array($attributeId, self::off(), true);
    }

    private static function input(bool $shown): string
    {
        return wp_nonce_field(self::FIELD, self::FIELD . '_nonce', true, false)
            . sprintf('<input type="checkbox" name="%1$s" id="%1$s" value="1"%2$s>', esc_attr(self::FIELD), checked($shown, true, false));
    }

    private static function words(): string
    {
        return '<p class="description">' . esc_html__('Shoppers can filter categories, collections, brands and search results by it. Turn it off for an attribute that should not be in the filters.', 'mizzey-site') . '</p>';
    }

    public static function addField(): void
    {
        printf('<div class="form-field"><label for="%s">%s %s</label>%s</div>', esc_attr(self::FIELD), self::input(true), esc_html__('Show as a filter', 'mizzey-site'), self::words()); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in input() and words().
    }

    public static function editField(): void
    {
        $id = isset($_GET['edit']) ? absint(wp_unslash($_GET['edit'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which attribute the screen shows.
        printf('<tr class="form-field"><th scope="row"><label for="%s">%s</label></th><td>%s%s</td></tr>', esc_attr(self::FIELD), esc_html__('Show as a filter', 'mizzey-site'), self::input(self::shown($id)), self::words()); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in input() and words().
    }

    /** @param mixed $id */
    public static function save($id): void
    {
        $nonce = isset($_POST[self::FIELD . '_nonce']) ? sanitize_text_field(wp_unslash($_POST[self::FIELD . '_nonce'])) : '';
        if ($nonce === '' || wp_verify_nonce($nonce, self::FIELD) === false || ! current_user_can('manage_product_terms')) {
            return;
        }
        empty($_POST[self::FIELD])
            ? update_option(self::OPTION, array_values(array_unique([...self::off(), (int) $id])), true)
            : self::forget($id);
    }

    /** @param mixed $id */
    public static function forget($id): void
    {
        if (! self::shown((int) $id)) {
            update_option(self::OPTION, array_values(array_diff(self::off(), [(int) $id])), true);
        }
    }
}
