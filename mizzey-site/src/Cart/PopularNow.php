<?php
/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

defined('ABSPATH') || exit;

/**
 * "Popular now", the list the empty cart shows (CART-11): products staff pick and put in order on a small screen
 * under WooCommerce, shown only while in stock. There is no automatic ranking (the 1 December ruling): with no list,
 * the empty cart shows no rail.
 *
 * The screen uses WooCommerce's own product search field, so staff find products as they do for related products.
 *
 * Register ids: CART-11. See specs/072-cart-screens (FR-008).
 */
final class PopularNow
{
    public const OPTION = 'mizzey_popular_now';
    public const ACTION = 'mizzey_popular_now';
    private const PAGE  = 'mizzey-popular-now';
    /** More than a rail shows on the widest screen, and few enough to read at a glance. */
    private const MOST = 24;
    /** At most this many posted values are looked at; the rest are not read at all. */
    private const READ = 200;

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 60);
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
        add_action('admin_enqueue_scripts', [self::class, 'assets'], 20);
    }

    /**
     * The products to show, in the staff's order, leaving out any not in stock or no longer published.
     *
     * @return list<int>
     */
    public static function ids(): array
    {
        $shown = [];
        foreach (self::clean((array) get_option(self::OPTION, [])) as $id) {
            $product = wc_get_product($id);
            if ($product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_in_stock() && $product->is_visible()) {
                $shown[] = $id;
            }
        }

        return $shown;
    }

    /**
     * Keep the list staff chose: real products, once each, in their order.
     *
     * @param array<mixed> $ids
     */
    public static function store(array $ids): void
    {
        update_option(self::OPTION, self::clean($ids), false);
    }

    /**
     * Product ids as given, whole numbers of products that exist, each as its original in the default language, once
     * each, at most MOST.
     *
     * @param array<mixed> $ids
     * @return list<int>
     */
    public static function clean(array $ids): array
    {
        return array_slice(self::originals($ids), 0, self::MOST);
    }

    /**
     * The first READ values given, as originals in the default language, once each, in their order, with no limit of
     * MOST (so that the screen can say how many were left out).
     *
     * @param array<mixed> $ids
     * @return list<int>
     */
    private static function originals(array $ids): array
    {
        $default = apply_filters('wpml_default_language', null);
        $out     = [];
        foreach (array_slice(array_values($ids), 0, self::READ) as $id) {
            $id = is_numeric($id) ? (int) $id : 0;
            if ($id <= 0 || 'product' !== get_post_type($id)) {
                continue;
            }
            $id = (int) apply_filters('wpml_object_id', $id, 'product', true, $default) ?: $id;
            if (! in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    public static function menu(): void
    {
        add_submenu_page('woocommerce', __('Popular now', 'mizzey-site'), __('Popular now', 'mizzey-site'), 'manage_woocommerce', self::PAGE, [self::class, 'screen']);
    }

    /** WooCommerce's product search field, on this screen only. */
    public static function assets(string $hook): void
    {
        if (! str_ends_with($hook, '_page_' . self::PAGE)) {
            return;
        }
        wp_enqueue_script('wc-enhanced-select');
        // The search field's data-sortable lets staff drag the chosen products into their order.
        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_style('woocommerce_admin_styles');
    }

    public static function screen(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('Popular now', 'mizzey-site') . '</h1>';
        if (isset($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification
            $left = isset($_GET['left']) ? absint($_GET['left']) : 0; // phpcs:ignore WordPress.Security.NonceVerification
            $said = 0 === $left
                ? __('Saved.', 'mizzey-site')
                /* translators: 1: the most products the list holds (24), 2: how many products sent were left out. */
                : sprintf(_n('Saved. The list holds at most %1$d products, so %2$d was left out.', 'Saved. The list holds at most %1$d products, so %2$d were left out.', $left, 'mizzey-site'), self::MOST, $left);
            echo '<div class="notice notice-success"><p>' . esc_html($said) . '</p></div>';
        }
        echo '<p>' . esc_html__('The products an empty cart suggests, in this order. A product out of stock is left out until it is back. With no product here, the empty cart shows no suggestions.', 'mizzey-site') . '</p>';
        printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        printf('<p><label for="mizzey-popular-now">%s</label></p>', esc_html__('Products, in the order shown', 'mizzey-site'));
        printf('<select id="mizzey-popular-now" class="wc-product-search" multiple="multiple" data-sortable="true" style="width: 50%%;" name="mizzey_popular_now[]" data-placeholder="%s" data-action="woocommerce_json_search_products">',
            esc_attr__('Search for a product', 'mizzey-site'));
        foreach (self::clean((array) get_option(self::OPTION, [])) as $id) {
            $product = wc_get_product($id);
            if ($product instanceof \WC_Product) {
                printf('<option value="%d" selected="selected">%s</option>', $id, esc_html(wp_strip_all_tags($product->get_formatted_name())));
            }
        }
        echo '</select>';
        submit_button(__('Save the list', 'mizzey-site'));
        echo '</form></div>';
    }

    /** The screen's form, sent by staff with its nonce. */
    public static function save(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to change this list.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $ids = isset($_POST['mizzey_popular_now']) ? array_map('absint', array_slice((array) wp_unslash($_POST['mizzey_popular_now']), 0, self::READ)) : [];
        $left = max(0, count(self::originals($ids)) - self::MOST);
        self::store($ids);
        wp_safe_redirect(add_query_arg(array_filter(['page' => self::PAGE, 'saved' => '1', 'left' => $left]), admin_url('admin.php')));
        exit;
    }
}
