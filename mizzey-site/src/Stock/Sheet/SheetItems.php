<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Sheet;

defined('ABSPATH') || exit;

use MizzeySite\Checkout\OrderStock;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSourceUnavailable;
use MizzeySite\Stock\StoreStockSource;

/**
 * The stock items a sheet is about: which have a row of their own, and their figures. Read only, and read in batches:
 * a catalogue of thousands is a few dozen queries, never one per item.
 *
 * An item is its stock identity, the source-language record of its translation group (StockIdentity), so a product in
 * two languages is one row. Whether its stock is kept on it, and from which source, is what StockMode answers for one
 * item at a time; the rules here are the same ones, read for many at once.
 *
 * @phpstan-type Item array{id:int,type:string,virtual:bool,manage:bool,pooled:bool,shares:bool,source:string,figure:?int,sku:string}
 *
 * See specs/093-own-stock-sheet-and-returns, FR-002, FR-003, FR-006.
 */
final class SheetItems
{
    private const BATCH = 500;

    /** The orders not yet Shipped, whose pieces are still on the shelf or packed. */
    private const NOT_SHIPPED = ['pending', 'failed', 'checkout-draft', 'on-hold', 'processing', 'preparing'];

    /**
     * Whether an item has a row of its own: `row`, or why not. A variation whose stock is kept on its product is the
     * product's row; a variable product is a row only while a variation shares its stock.
     *
     * @param Item $item
     */
    public static function place(array $item): string
    {
        if ($item['virtual'] || in_array($item['type'], ['grouped', 'external'], true)) {
            return 'not_stocked';
        }
        if ($item['type'] === 'variable' && ! ($item['manage'] && $item['shares'])) {
            return 'has_variations';
        }

        return $item['type'] === 'variation' && ! $item['manage'] && $item['pooled'] ? 'on_product' : 'row';
    }

    /**
     * What a sheet of these products holds, and what it leaves out.
     *
     * @param list<int>|null $products Products in any language, or null for the whole catalogue.
     * @return array{rows:list<Item>,erp:int,not_stocked:int,no_sku:list<int>}
     */
    public static function survey(?array $products = null): array
    {
        $survey = ['rows' => [], 'erp' => 0, 'not_stocked' => 0, 'no_sku' => []];
        foreach (array_chunk(self::identities($products), self::BATCH) as $ids) {
            foreach (self::items($ids) as $item) {
                $place = self::place($item);
                if ($place === 'not_stocked') {
                    ++$survey['not_stocked'];
                } elseif ($place !== 'row') {
                    continue;
                } elseif ($item['source'] !== StockMode::STORE) {
                    ++$survey['erp'];
                } elseif ($item['sku'] === '') {
                    $survey['no_sku'][] = $item['id'];
                } else {
                    $survey['rows'][] = $item;
                }
            }
        }

        return $survey;
    }

    /**
     * The facts of these stock identities, by id. One in the bin, or whose product is, is left out.
     *
     * @param list<int> $ids
     * @return array<int,Item>
     */
    public static function items(array $ids): array
    {
        global $wpdb;
        $items = [];
        foreach (array_chunk(array_values(array_unique($ids)), self::BATCH) as $batch) {
            $in = self::list($batch);
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- $in is a list of integers.
            $rows = (array) $wpdb->get_results("SELECT p.ID AS id, p.post_type AS type, p.post_parent AS parent, pp.post_status AS parent_status, l.sku AS sku, l.virtual AS is_virtual FROM {$wpdb->posts} p LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup l ON l.product_id = p.ID WHERE p.ID IN ({$in}) AND p.post_type IN ('product', 'product_variation') AND p.post_status NOT IN ('trash', 'auto-draft')", ARRAY_A);
            $kept  = self::list([...$batch, ...array_map(static fn (array $row): int => (int) $row['parent'], $rows)]);
            $meta  = [];
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$kept}) AND meta_key IN ('_manage_stock', '_stock', %s) ORDER BY meta_id DESC", StockMode::ITEM_META), ARRAY_A) as $row) {
                $meta[(int) $row['post_id']][$row['meta_key']] = (string) $row['meta_value'];
            }
            $types = array_column((array) $wpdb->get_results("SELECT r.object_id AS id, t.slug AS slug FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE x.taxonomy = 'product_type' AND r.object_id IN ({$in})", ARRAY_A), 'slug', 'id');
            $shares = array_flip(array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT p.post_parent FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_manage_stock' WHERE p.post_parent IN ({$in}) AND p.post_type = 'product_variation' AND p.post_status NOT IN ('trash', 'auto-draft') AND COALESCE(m.meta_value, 'no') <> 'yes'")));
            // phpcs:enable
            foreach ($rows as $row) {
                $id        = (int) $row['id'];
                $variation = $row['type'] === 'product_variation';
                if ($variation && in_array($row['parent_status'], [null, 'trash', 'auto-draft'], true)) {
                    continue;
                }
                $manage     = ($meta[$id]['_manage_stock'] ?? 'no') === 'yes';
                $stock      = $meta[$id]['_stock'] ?? '';
                $choice     = $meta[$id][StockMode::ITEM_META] ?? '';
                $items[$id] = [
                    'id'      => $id,
                    'type'    => $variation ? 'variation' : ($types[$id] ?? 'simple'),
                    'virtual' => (int) $row['is_virtual'] === 1,
                    'manage'  => $manage,
                    'pooled'  => $variation && ($meta[(int) $row['parent']]['_manage_stock'] ?? 'no') === 'yes',
                    'shares'  => isset($shares[$id]),
                    'source'  => StockMode::erpOff() ? StockMode::STORE : (in_array($choice, [StockMode::ERP, StockMode::STORE], true) ? $choice : StockMode::storeDefault()),
                    'figure'  => $manage && is_numeric($stock) ? (int) round((float) $stock) : null,
                    'sku'     => trim((string) $row['sku']),
                ];
            }
        }

        return $items;
    }

    /**
     * What orders not yet Shipped held of each item at a moment just past, by the item that keeps the stock. The
     * reservation records say what is held now, and the stock history what orders took or gave back since the moment:
     * pieces an order let go in between were still held then, and pieces it took were not.
     *
     * @param list<int> $items
     * @return array<int,int>
     *
     * @throws StockSourceUnavailable
     */
    public static function held(array $items, int $moment): array
    {
        $byRecord = [];
        // Only the orders that still hold stock: failed ones pile up for good, and most have let theirs go.
        $holding  = [['key' => OrderStock::RECORD, 'value' => '"reserved"', 'compare' => 'LIKE']]; // phpcs:ignore WordPress.DB.SlowDBQuery -- one query a download.
        $orders   = (array) wc_get_orders(['type' => 'shop_order', 'status' => self::NOT_SHIPPED, 'limit' => -1, 'return' => 'ids', 'meta_query' => $holding]); // phpcs:ignore WordPress.DB.SlowDBQuery -- as above.
        foreach (array_chunk($orders, 100) as $ids) {
            foreach ((array) wc_get_orders(['type' => 'shop_order', 'post__in' => $ids, 'status' => self::NOT_SHIPPED, 'limit' => -1]) as $order) {
                foreach ($order instanceof \WC_Order ? OrderStock::record($order) : [] as $line) {
                    if (($line['state'] ?? '') === 'reserved') {
                        $byRecord[(int) $line['record']] = ($byRecord[(int) $line['record']] ?? 0) + (int) $line['qty'];
                    }
                }
            }
        }
        _prime_post_caches(array_keys($byRecord), true, true);
        $held = [];
        foreach ($byRecord as $record => $pieces) {
            $item = StockIdentity::resolve($record);
            if ($item !== null) {
                $holder        = StockMode::holder($item)->id;
                $held[$holder] = ($held[$holder] ?? 0) + $pieces;
            }
        }
        foreach (StoreStockSource::changesSince($items, $moment) as $id => $change) {
            $held[$id] = max(0, ($held[$id] ?? 0) + $change['moved']);
        }

        return $held;
    }

    /**
     * Each item's name, a variation's with its choices.
     *
     * @param list<int> $ids
     * @return array<int,string>
     */
    public static function names(array $ids): array
    {
        $names = [];
        foreach (array_chunk($ids, self::BATCH) as $batch) {
            _prime_post_caches($batch, true, true);
            _prime_post_caches(array_filter(array_map('wp_get_post_parent_id', $batch)), true, true);
            foreach ($batch as $id) {
                $product = wc_get_product($id);
                if (! $product instanceof \WC_Product) {
                    continue;
                }
                $name = $product instanceof \WC_Product_Variation
                    ? $product->get_title() . ' - ' . wc_get_formatted_variation($product, true, false)
                    : $product->get_name();
                $names[$id] = html_entity_decode(wp_strip_all_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return $names;
    }

    /**
     * The products of a category and of every category under it, in every language: a product is filed under its own
     * language's category.
     *
     * @return list<int>
     */
    public static function inCategory(int $category): array
    {
        global $wpdb;
        $wanted = [$category];
        foreach (array_keys((array) apply_filters('wpml_active_languages', [])) as $language) {
            $wanted[] = (int) apply_filters('wpml_object_id', $category, 'product_cat', false, $language);
        }
        $children = [];
        foreach ((array) $wpdb->get_results("SELECT term_id, parent FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'product_cat'", ARRAY_A) as $row) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $children[(int) $row['parent']][] = (int) $row['term_id'];
        }
        $terms = [];
        while ($wanted !== []) {
            $term = array_pop($wanted);
            if ($term > 0 && ! isset($terms[$term])) {
                $terms[$term] = true;
                array_push($wanted, ...($children[$term] ?? []));
            }
        }
        $in = self::list(array_keys($terms));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- $in is a list of integers.
        return array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT r.object_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id WHERE x.taxonomy = 'product_cat' AND x.term_id IN ({$in})"));
    }

    /**
     * The stock identities among the catalogue's records: each translation group's source-language record, as
     * StockIdentity finds it. With products named, theirs and their variations'.
     *
     * @param list<int>|null $products
     * @return list<int>
     */
    private static function identities(?array $products): array
    {
        global $wpdb;
        $wpml = defined('ICL_SITEPRESS_VERSION');
        $icl  = $wpdb->prefix . 'icl_translations';
        $join = $wpml ? "JOIN {$icl} t ON t.element_id = p.ID AND t.element_type = CONCAT('post_', p.post_type) AND COALESCE(t.source_language_code, '') = ''" : '';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- lists of integers and table names.
        $sql = "SELECT p.ID FROM {$wpdb->posts} p {$join} WHERE p.post_type IN ('product', 'product_variation') AND p.post_status NOT IN ('trash', 'auto-draft')";
        if ($products === null) {
            return array_map('intval', (array) $wpdb->get_col("{$sql} ORDER BY p.ID"));
        }
        $ids = [];
        foreach (array_chunk($products, self::BATCH) as $batch) {
            $in      = self::list($batch);
            $sources = $wpml
                ? array_map('intval', (array) $wpdb->get_col("SELECT s.element_id FROM {$icl} m JOIN {$icl} s ON s.trid = m.trid AND s.element_type = m.element_type AND COALESCE(s.source_language_code, '') = '' WHERE m.element_type = 'post_product' AND m.element_id IN ({$in})"))
                : $batch;
            $in      = self::list($sources);
            $ids     = [...$ids, ...array_map('intval', (array) $wpdb->get_col("{$sql} AND (p.ID IN ({$in}) OR p.post_parent IN ({$in}))"))];
        }
        // phpcs:enable
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Integers for an IN list; 0, which is no record, when there are none.
     *
     * @param array<int,mixed> $ids
     */
    private static function list(array $ids): string
    {
        return implode(',', array_unique(array_map('intval', $ids))) ?: '0';
    }
}
