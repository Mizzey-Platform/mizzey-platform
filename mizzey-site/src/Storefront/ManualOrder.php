<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Collections;

/**
 * The order of the products in a category, a collection or a brand (MER-02, MER-03, SSC-23).
 *
 * WooCommerce has one manual order for the whole catalogue; a category or a collection has none of its own. Each
 * category and collection carries its own here, set on its edit screen (ProductOrderBox) and kept on the products
 * (`_mizzey_pos_<term id>`, the main-language term's id), on each language record, so the Arabic page orders the same;
 * a product translated later takes its positions when its translation is linked.
 *
 * A category, collection or brand page in the store's own sorting, a Store API query for one of them sorted by
 * `menu_order`, and a home row fed by one (ProductSections), list their products in this order:
 *
 *  1. the positions staff set by hand for that category or collection, then
 *  2. the featured products (WooCommerce's star), then the rest; each of the two in the store's order, newest first.
 *
 * A sorting the shopper chose (price, newest) and a search are left as they are.
 *
 * Register ids: MER-02, MER-03, ADM-43, ADM-55, ADM-57, SSC-23. See specs/061-manual-order and specs/066, "Merchandising
 * by staff".
 */
final class ManualOrder
{
    public const PREFIX     = '_mizzey_pos_';
    /** What carries an order set by hand. */
    public const TAXONOMIES = ['product_cat', Collections::TAXONOMY];
    /** Whose lists follow the rule above: a brand has no order set by hand, only its featured products first. */
    public const ORDERED    = ['product_cat', Collections::TAXONOMY, 'product_brand'];
    public const NONCE      = 'mizzey_manual_order';
    /** Set on a query to have it ordered wherever it runs (the admin's order box). */
    public const FORCE      = 'mizzey_term_order';

    public static function register(): void
    {
        foreach (self::TAXONOMIES as $taxonomy) {
            add_action("edited_{$taxonomy}", [self::class, 'save'], 20, 1);
        }
        add_filter('posts_clauses', [self::class, 'clauses'], 30, 2);
        add_action('wpml_translation_update', [self::class, 'translated'], 20, 1);
    }

    /** The main-language term of a category or collection, where its order is kept. */
    public static function original(int $termId, string $taxonomy): int
    {
        $default  = (string) apply_filters('wpml_default_language', null);
        $original = $default !== '' ? (int) apply_filters('wpml_object_id', $termId, $taxonomy, true, $default) : 0;

        return $original > 0 ? $original : $termId;
    }

    /** Whether staff have put any of this category's or collection's products in their order. */
    public static function ordered(int $termId, string $taxonomy): bool
    {
        global $wpdb;
        $key = self::PREFIX . self::original($termId, $taxonomy);
        if (array_filter(Preview::positions($key)) !== []) {
            return in_array($taxonomy, self::TAXONOMIES, true);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed read; the key's values change with the order box.
        return in_array($taxonomy, self::TAXONOMIES, true) && $wpdb->get_var($wpdb->prepare('SELECT meta_id FROM %i WHERE meta_key = %s LIMIT 1', $wpdb->postmeta, $key)) !== null;
    }

    /**
     * What the order box sends: the whole list of positioned products in its new order, and the list it was opened
     * with, so only a product taken out of that list loses its position.
     */
    public static function save(int $termId): void
    {
        $nonce = isset($_POST['mizzey_manual_order_nonce']) ? sanitize_text_field(wp_unslash($_POST['mizzey_manual_order_nonce'])) : '';
        if ($nonce === '' || wp_verify_nonce($nonce, self::NONCE) === false || ! current_user_can('manage_product_terms')) {
            return;
        }
        $term = get_term($termId);
        if (! $term instanceof \WP_Term || ! in_array($term->taxonomy, self::TAXONOMIES, true)) {
            return;
        }
        $key       = self::PREFIX . self::original($termId, $term->taxonomy);
        $positions = isset($_POST['mizzey_position']) && is_array($_POST['mizzey_position']) ? array_map('intval', wp_unslash($_POST['mizzey_position'])) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if (isset($_POST['mizzey_order'])) {
            $now = wp_parse_id_list(sanitize_text_field(wp_unslash($_POST['mizzey_order'])));
            $was = wp_parse_id_list(sanitize_text_field(wp_unslash($_POST['mizzey_order_was'] ?? '')));
            foreach (array_diff($was, $now) as $gone) {
                $positions[$gone] = 0;
            }
            foreach (array_values(array_filter($now)) as $i => $productId) {
                $positions[$productId] = $i + 1;
            }
        }
        foreach ($positions as $productId => $position) {
            foreach (self::records((int) $productId) as $record) {
                $position > 0 ? update_post_meta($record, $key, $position) : delete_post_meta($record, $key);
            }
        }
    }

    /** @return list<int> A product and its language records. */
    private static function records(int $productId): array
    {
        if (get_post_type($productId) !== 'product') {
            return [];
        }
        $records      = [$productId];
        $translations = apply_filters('wpml_get_element_translations', null, apply_filters('wpml_element_trid', null, $productId, 'post_product'), 'post_product');
        foreach (is_array($translations) ? $translations : [] as $translation) {
            if (isset($translation->element_id)) {
                $records[] = (int) $translation->element_id;
            }
        }

        return array_values(array_unique(array_filter($records)));
    }

    /**
     * A product linked as a translation takes the positions its original has, and keeps no other.
     *
     * @param mixed $change
     */
    public static function translated($change): void
    {
        global $wpdb;
        if (! is_array($change) || ($change['element_type'] ?? '') !== 'post_product' || ! in_array($change['type'] ?? '', ['insert', 'update'], true)) {
            return;
        }
        $id       = (int) ($change['element_id'] ?? 0);
        $original = (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT o.element_id FROM {$wpdb->prefix}icl_translations t JOIN {$wpdb->prefix}icl_translations o ON o.trid = t.trid AND o.element_type = t.element_type AND o.source_language_code IS NULL WHERE t.element_id = %d AND t.element_type = 'post_product' AND t.source_language_code IS NOT NULL",
            $id,
        ));
        if ($original <= 0 || $original === $id) {
            return;
        }
        $kept = (array) get_post_meta($original);
        // Linked to another before: what that one had and this one has not goes.
        foreach (array_diff_key((array) get_post_meta($id), $kept) as $key => $values) {
            if (str_starts_with((string) $key, self::PREFIX)) {
                delete_post_meta($id, (string) $key);
            }
        }
        foreach ($kept as $key => $values) {
            if (str_starts_with((string) $key, self::PREFIX)) {
                update_post_meta($id, (string) $key, (int) ($values[0] ?? 0));
            }
        }
    }

    /** Whether a query asks for the store's own order: nothing named, or `menu_order` first, as a word or as an array. */
    private static function inStoreOrder(\WP_Query $query): bool
    {
        $orderby = $query->get('orderby');
        $first   = is_array($orderby) ? (string) array_key_first($orderby) : (string) $orderby;

        return $first === '' || str_starts_with($first, 'menu_order');
    }

    /**
     * The single category, collection or brand a product query lists in the store's order, or null.
     *
     * @return array{0:string,1:int}|null
     */
    private static function orderedTerm(\WP_Query $query): ?array
    {
        $isArchive = $query->is_main_query() && $query->is_tax(self::ORDERED);
        if (! $isArchive && ! in_array('product', (array) $query->get('post_type'), true)) {
            return null;
        }
        if (trim((string) $query->get('s')) !== '' || trim((string) $query->get('search')) !== '' || ! self::inStoreOrder($query)) {
            return $query->get(self::FORCE) ? self::oneTerm($query) : null; // A search, or an order the shopper chose.
        }
        if ($isArchive) {
            $term = $query->get_queried_object();

            return $term instanceof \WP_Term && in_array($term->taxonomy, self::ORDERED, true) ? [$term->taxonomy, (int) $term->term_id] : null;
        }

        return self::oneTerm($query);
    }

    /** @return array{0:string,1:int}|null */
    private static function oneTerm(\WP_Query $query): ?array
    {
        $hit = null;
        foreach ((array) $query->get('tax_query') as $clause) {
            if (! is_array($clause) || ! in_array($clause['taxonomy'] ?? '', self::ORDERED, true)) {
                continue;
            }
            $terms = (array) ($clause['terms'] ?? []);
            if (count($terms) !== 1 || $hit !== null) {
                return null; // More than one category, collection or brand: no single order applies.
            }
            $field = (string) ($clause['field'] ?? 'term_id');
            $found = $field === 'slug' ? get_term_by('slug', (string) reset($terms), (string) $clause['taxonomy']) : get_term((int) reset($terms), (string) $clause['taxonomy']);
            $hit   = $found instanceof \WP_Term ? [(string) $clause['taxonomy'], (int) $found->term_id] : null;
        }

        return $hit;
    }

    /**
     * A product's position in SQL: as it is kept, or as a preview has it (0: taken out of the order).
     *
     * @param array<int,int> $preview By product.
     */
    private static function place(array $preview): string
    {
        global $wpdb;
        $kept = 'mzpos.meta_value';
        if ($preview === []) {
            return $kept;
        }
        $cases = '';
        foreach ($preview as $id => $position) {
            $cases .= sprintf(' %s %d %s %s', 'WHEN', $id, 'THEN', $position > 0 ? (string) $position : 'NULL');
        }

        return sprintf('(%s %s%s %s %s %s)', 'CASE', $wpdb->posts . '.ID', $cases, 'ELSE', $kept, 'END');
    }

    /**
     * @param mixed $clauses
     * @param mixed $query
     * @return mixed
     */
    public static function clauses($clauses, $query)
    {
        if (! is_array($clauses) || ! $query instanceof \WP_Query || (is_admin() && ! wp_doing_ajax() && ! $query->get(self::FORCE))) {
            return $clauses;
        }
        $term = self::orderedTerm($query);
        if ($term === null) {
            return $clauses;
        }
        global $wpdb;
        $first = [];
        if (in_array($term[0], self::TAXONOMIES, true)) {
            $key              = self::PREFIX . self::original($term[1], $term[0]);
            $clauses['join'] .= $wpdb->prepare(' LEFT JOIN %i mzpos ON mzpos.post_id = %i.ID AND mzpos.meta_key = %s ', $wpdb->postmeta, $wpdb->posts, $key);
            $place            = self::place(Preview::positions($key));
            $first[]          = sprintf('%s %s %s', $place, 'IS', 'NULL');
            $first[]          = sprintf('%s(%s %s %s) %s', 'CAST', $place, 'AS', 'UNSIGNED', 'ASC');
        }
        $featured = (int) (wc_get_product_visibility_term_ids()['featured'] ?? 0);
        if ($featured > 0) {
            $clauses['join'] .= $wpdb->prepare(' LEFT JOIN %i mzfeat ON mzfeat.object_id = %i.ID AND mzfeat.term_taxonomy_id = %d ', $wpdb->term_relationships, $wpdb->posts, $featured);
            $first[]          = sprintf('%s %s %s', 'mzfeat.object_id', 'IS', 'NULL');
        }
        // The rest: an order asked for backwards is kept as asked; otherwise the store's order, newest first.
        $orderby = $query->get('orderby');
        $asked   = is_string($orderby) && str_starts_with($orderby, 'menu_order') && strtoupper((string) $query->get('order')) === 'DESC';
        $first[] = $asked && (string) ($clauses['orderby'] ?? '') !== ''
            ? (string) $clauses['orderby']
            : implode(', ', array_map(static fn (string $column, string $way): string => sprintf('%s.%s %s', $wpdb->posts, $column, $way), ['menu_order', 'post_date', 'ID'], ['ASC', 'DESC', 'DESC']));
        $clauses['orderby'] = implode(', ', $first);

        return $clauses;
    }
}
