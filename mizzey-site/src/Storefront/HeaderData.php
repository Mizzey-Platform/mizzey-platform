<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Cart\SavedForLater;
use MizzeySite\Wishlist\Wishlist;

/**
 * What the header and its navigation show, as data, for the designed header to read (PRE-03b builds the screens).
 *
 * - `GET mizzey/v1/header`: the cart's live item count, the wishlist's count, whether the visitor is signed in, and the
 *   addresses of the cart, the wishlist, the account and the search, in the request's language (NAV-03 to NAV-06,
 *   NAV-09). The cart count is WooCommerce's own (`get_cart_contents_count()`, what its mini cart shows), read from the
 *   visitor's session; nothing is cached. The route adds how many items a signed-in shopper has saved for later, for
 *   the page the back-forward cache restores (specs/076 FR-010).
 * - `GET mizzey/v1/navigation`: the category tree the mega menu and the mobile menu show (NAV-07, NAV-10), in the
 *   request's language: each category with its name, address, product count, image, menu picture (specs/067) and
 *   children, three levels at most. It is driven by the admin, never by code: the categories themselves, WooCommerce's own drag-and-drop order
 *   in Products > Categories, and a "Show in the main menu" setting on each category, kept on the category in the
 *   store's main language so one setting governs both languages. Empty categories and WooCommerce's default category
 *   are left out, and so is a top category where the shopper can see no product, its sub-categories included: the count
 *   WordPress keeps on a category also holds hidden products, and a translated category can keep an old one.
 *
 * The logo is WordPress's site logo (NAV-01), and the menu links beside the categories are WordPress's navigation
 * menus: both admin-managed and native, so neither is repeated here.
 *
 * Register ids: NAV-03, NAV-04, NAV-05, NAV-06, NAV-07, NAV-09, NAV-10. See specs/054-header-navigation.
 */
final class HeaderData
{
    public const HIDDEN = 'mizzey_menu_hidden';
    private const DEPTH = 3;
    private const SEEN = 'mizzey_menu_categories';
    /** Renewed at every change, so an answer read before one is not kept past it. */
    private const VERSION = 'mizzey_menu_version';

    /** @var array<string,array<int,true>|null> The categories with a product to see, by language, for this request. */
    private static array $seen = [];

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('product_cat_add_form_fields', [self::class, 'addField']);
        add_action('product_cat_edit_form_fields', [self::class, 'editField']);
        add_action('created_product_cat', [self::class, 'saveField']);
        add_action('edited_product_cat', [self::class, 'saveField']);
        // What the shopper can see in a category changes with a product's categories, visibility, stock or status, with
        // the categories themselves, and with a translation.
        add_action('set_object_terms', static function ($id, $terms, $now, $taxonomy, $append, $was): void {
            self::forgetFor((string) $taxonomy, array_diff((array) $now, (array) $was));
        }, 10, 6);
        add_action('deleted_term_relationships', static fn ($id, $terms, $taxonomy) => self::forgetFor((string) $taxonomy, (array) $terms), 10, 3);
        add_action('transition_post_status', static function ($new, $old, $post): void {
            $new !== $old && 'product' === get_post_type($post) && self::forget();
        }, 10, 3);
        foreach (['edited_product_cat', 'delete_product_cat', 'wpml_translation_update', 'update_option_woocommerce_hide_out_of_stock_items'] as $hook) {
            add_action($hook, [self::class, 'forget'], 10, 0);
        }
    }

    /**
     * A product gained or lost these terms. Of its visibility only what seen() leaves out counts: a product featured,
     * rated or, where the store shows those out of stock, sold out changes nothing here.
     *
     * @param array<int|string> $changed Term taxonomy ids.
     */
    private static function forgetFor(string $taxonomy, array $changed): void
    {
        if ([] !== $changed && ('product_cat' === $taxonomy || ('product_visibility' === $taxonomy && [] !== array_intersect(array_map('intval', $changed), self::unseen())))) {
            self::forget();
        }
    }

    /** @return list<int> The visibility terms (term taxonomy ids) that keep a product out of the shop's lists. */
    private static function unseen(): array
    {
        $visibility = wc_get_product_visibility_term_ids();

        return array_map('intval', array_merge([$visibility['exclude-from-catalog']], 'yes' === get_option('woocommerce_hide_out_of_stock_items') ? [$visibility['outofstock']] : []));
    }

    public static function forget(): void
    {
        self::$seen = [];
        delete_transient(self::SEEN);
        set_transient(self::VERSION, uniqid('', true));
    }

    public static function routes(): void
    {
        register_rest_route('mizzey/v1', '/header', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => static fn (): \WP_REST_Response => self::private(self::header() + ['saved' => ['count' => is_user_logged_in() ? SavedForLater::count() : 0]]),
        ]);
        register_rest_route('mizzey/v1', '/navigation', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => static fn (): \WP_REST_Response => new \WP_REST_Response(['categories' => self::categories()]),
        ]);
    }

    private static function private(array $data): \WP_REST_Response
    {
        $response = new \WP_REST_Response($data);
        $response->header('Cache-Control', 'no-store,private');

        return $response;
    }

    /** @return array<string,mixed> */
    public static function header(): array
    {
        if (function_exists('wc_load_cart') && (! function_exists('WC') || WC()->cart === null)) {
            wc_load_cart();
        }
        $count = function_exists('WC') && WC()->cart !== null ? (int) WC()->cart->get_cart_contents_count() : 0;

        return [
            'cart'     => ['count' => $count, 'url' => (string) wc_get_cart_url()],
            'wishlist' => ['count' => count(Wishlist::ids()), 'url' => (string) wc_get_endpoint_url('wishlist', '', wc_get_page_permalink('myaccount'))],
            'account'  => ['signed_in' => is_user_logged_in(), 'url' => (string) wc_get_page_permalink('myaccount')],
            'search'   => ['url' => (string) home_url('/'), 'parameter' => 's', 'post_type' => 'product'],
        ];
    }

    /**
     * The category tree, in the request's language.
     *
     * @return list<array<string,mixed>>
     */
    public static function categories(int $parent = 0, int $level = 1): array
    {
        if ($level > self::DEPTH) {
            return [];
        }
        $default = (int) get_option('default_product_cat', 0);
        $terms   = get_terms([
            'taxonomy'   => 'product_cat',
            'parent'     => $parent,
            'hide_empty' => true,
            'menu_order' => 'ASC',
        ]);
        $seen = 0 === $parent ? self::seen() : null;
        $tree = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            if (! $term instanceof \WP_Term || (null !== $seen && ! isset($seen[(int) $term->term_id])) || self::isDefault($term, $default) || self::hidden($term)) {
                continue;
            }
            $image  = (int) get_term_meta(self::original($term), 'thumbnail_id', true);
            $url    = get_term_link($term);
            $tree[] = [
                'id'            => (int) $term->term_id,
                'name'          => html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url'           => is_wp_error($url) ? '' : (string) $url,
                'count'         => (int) $term->count,
                'image'         => $image > 0 ? (string) wp_get_attachment_image_url($image, 'woocommerce_thumbnail') : '',
                'image_id'      => CategoryImage::id((int) $term->term_id),
                // The menu's wide boxes (mega, mega-wide, banner) paint this one: the menu picture, else the picture.
                'menu_image_id' => CategoryImage::menuId((int) $term->term_id),
                'children'      => self::categories((int) $term->term_id, $level + 1),
            ];
        }

        return $tree;
    }

    /**
     * Whether a link to this category leads to something: the menu's own rule, for the links staff put in a navigation
     * menu (HeaderMenu). A menu may name the category in the other language. What can be seen is not known: yes.
     */
    public static function shows(int $category): bool
    {
        $seen = self::seen();

        return null === $seen || isset($seen[(int) apply_filters('wpml_object_id', $category, 'product_cat', true)]);
    }

    /**
     * The categories, in the request's language, where the shopper can see a product, in them or in one below: what the
     * shop's own list shows. One query for all of them, kept an hour or until something changes. Null when the database
     * did not answer, or found nothing to see in any category, which is no menu to keep: the menu then goes by
     * WordPress's counts.
     *
     * @return array<int,true>|null
     */
    private static function seen(): ?array
    {
        $language = (string) apply_filters('wpml_current_language', null);
        if (array_key_exists($language, self::$seen)) {
            return self::$seen[$language];
        }
        $version = (string) get_transient(self::VERSION);
        $kept    = get_transient(self::SEEN);
        $kept    = is_array($kept) && ($kept['version'] ?? null) === $version ? $kept : ['version' => $version];
        if (is_array($kept[$language] ?? null)) {
            return self::$seen[$language] = array_fill_keys($kept[$language], true);
        }
        global $wpdb;
        // WordPress writes the products' query, so WPML's language is in it; it is not run on its own (as Listing::bars()).
        // The language is named: WPML would else take it from a `post_id` in the address, and the answer is kept.
        add_filter('posts_pre_query', '__return_empty_array');
        $products = new \WP_Query([
            'lang' => $language, 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1, 'no_found_rows' => true, 'orderby' => 'none',
            'tax_query' => [['taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => self::unseen(), 'operator' => 'NOT IN']],
        ]);
        remove_filter('posts_pre_query', '__return_empty_array');
        $rows = $wpdb->get_results("SELECT tt.term_id, tt.parent, mzs.id IS NOT NULL AS shown FROM {$wpdb->term_taxonomy} tt
            LEFT JOIN (SELECT DISTINCT tr.term_taxonomy_id AS id FROM {$wpdb->term_relationships} tr JOIN ({$products->request}) mzq ON mzq.ID = tr.object_id) mzs ON mzs.id = tt.term_taxonomy_id
            WHERE tt.taxonomy = 'product_cat'"); // phpcs:ignore WordPress.DB -- prepared by WP_Query; table names.
        if ('' !== $wpdb->last_error || ! is_array($rows)) {
            return self::$seen[$language] = null;
        }
        $parents = array_column($rows, 'parent', 'term_id');
        $seen    = [];
        foreach ($rows as $row) {
            for ($id = $row->shown ? (int) $row->term_id : 0; $id > 0 && ! isset($seen[$id]); $id = (int) ($parents[$id] ?? 0)) {
                $seen[$id] = true;
            }
        }
        if ([] === $seen) {
            return self::$seen[$language] = null;
        }
        set_transient(self::SEEN, [$language => array_keys($seen)] + $kept, HOUR_IN_SECONDS);

        return self::$seen[$language] = $seen;
    }

    /** The category in the store's main language, where its settings are kept. */
    private static function original(\WP_Term $term): int
    {
        $default  = (string) apply_filters('wpml_default_language', null);
        $original = $default !== '' ? (int) apply_filters('wpml_object_id', $term->term_id, 'product_cat', true, $default) : 0;

        return $original > 0 ? $original : (int) $term->term_id;
    }

    private static function isDefault(\WP_Term $term, int $default): bool
    {
        $main = get_term($default, 'product_cat');

        return $main instanceof \WP_Term && self::original($term) === self::original($main);
    }

    public static function hidden(\WP_Term $term): bool
    {
        return get_term_meta(self::original($term), self::HIDDEN, true) === 'yes';
    }

    public static function addField(): void
    {
        echo '<div class="form-field"><label><input type="checkbox" name="mizzey_menu_shown" value="1" checked> '
            . esc_html__('Show in the main menu', 'mizzey-site') . '</label>'
            . wp_nonce_field('mizzey_menu_shown', 'mizzey_menu_shown_nonce', true, false) . '</div>';
    }

    /** @param mixed $term */
    public static function editField($term): void
    {
        if (! $term instanceof \WP_Term) {
            return;
        }
        $shown = ! self::hidden($term);
        printf(
            '<tr class="form-field"><th scope="row">%s</th><td><label><input type="checkbox" name="mizzey_menu_shown" value="1"%s> %s</label>%s<p class="description">%s</p></td></tr>',
            esc_html__('Main menu', 'mizzey-site'),
            checked($shown, true, false), // phpcs:ignore WordPress.Security.EscapeOutput
            esc_html__('Show in the main menu', 'mizzey-site'),
            wp_nonce_field('mizzey_menu_shown', 'mizzey_menu_shown_nonce', true, false), // phpcs:ignore WordPress.Security.EscapeOutput
            esc_html__('Set on the category in the main language; it applies to both languages.', 'mizzey-site'),
        );
    }

    public static function saveField(int $termId): void
    {
        $nonce = isset($_POST['mizzey_menu_shown_nonce']) ? sanitize_text_field(wp_unslash($_POST['mizzey_menu_shown_nonce'])) : '';
        if ($nonce === '' || wp_verify_nonce($nonce, 'mizzey_menu_shown') === false || ! current_user_can('manage_product_terms')) {
            return;
        }
        $term = get_term($termId, 'product_cat');
        if (! $term instanceof \WP_Term) {
            return;
        }
        $original = self::original($term);
        empty($_POST['mizzey_menu_shown']) ? update_term_meta($original, self::HIDDEN, 'yes') : delete_term_meta($original, self::HIDDEN);
    }
}
