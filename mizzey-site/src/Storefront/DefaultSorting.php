<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The order of the lists before the shopper sorts: WooCommerce's own setting (`woocommerce_default_catalog_orderby`), which
 * WooCommerce offers in the Customizer only, and no menu of a block theme leads there. It is offered in WooCommerce >
 * Settings > Products, with WooCommerce's own choices in plain words; the option is the same one. The lists have no
 * order by rating, so it is not a choice here either: saved before, it reads as the first choice, and the list, the shop
 * and this screen agree.
 *
 * Register ids: PLP-12 to PLP-15. See specs/066-stage-2-shop-front, "Category listing".
 */
final class DefaultSorting
{
    public const OPTION = 'woocommerce_default_catalog_orderby';

    public static function register(): void
    {
        add_filter('woocommerce_get_settings_products', [self::class, 'settings'], 20, 2);
        add_filter('option_' . self::OPTION, [self::class, 'offered']);
        add_filter('woocommerce_default_catalog_orderby_options', [self::class, 'choosable']);
    }

    /**
     * The setting, at the end of "Shop pages" of the first section.
     *
     * @param mixed $settings
     * @param mixed $section
     * @return mixed
     */
    public static function settings($settings, $section)
    {
        if ($section !== '' || ! is_array($settings)) {
            return $settings;
        }
        $out = [];
        foreach ($settings as $field) {
            if (is_array($field) && ($field['type'] ?? '') === 'sectionend' && ($field['id'] ?? '') === 'catalog_options') {
                $out[] = ['type' => 'select', 'id' => self::OPTION, 'title' => __('Default product sorting', 'mizzey-site'), 'default' => 'menu_order', 'class' => 'wc-enhanced-select', 'options' => self::choices(), 'desc_tip' => __('The order of the shop, category, brand and collection pages before the shopper sorts them.', 'mizzey-site')];
            }
            $out[] = $field;
        }

        return $out;
    }

    /**
     * @param mixed $value
     * @return mixed The saved order, or the first choice for one by rating.
     */
    public static function offered($value)
    {
        return $value === 'rating' ? 'menu_order' : $value;
    }

    /**
     * @param mixed $choices
     * @return mixed
     */
    public static function choosable($choices)
    {
        return is_array($choices) ? array_diff_key($choices, ['rating' => true]) : $choices;
    }

    /** @return array<string,string> WooCommerce's choices; one another plugin adds keeps its own words. */
    private static function choices(): array
    {
        // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own filter.
        return (array) apply_filters('woocommerce_default_catalog_orderby_options', [
            'menu_order' => __('Your product order, then featured products, then the newest', 'mizzey-site'),
            'popularity' => __('Best selling first', 'mizzey-site'),
            'date'       => __('Newest first', 'mizzey-site'),
            'price'      => __('Lowest price first', 'mizzey-site'),
            'price-desc' => __('Highest price first', 'mizzey-site'),
        ]);
    }
}
