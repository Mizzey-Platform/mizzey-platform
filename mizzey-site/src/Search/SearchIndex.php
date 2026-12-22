<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * What the search reads: each product's searchable text, normalised, per language record (SRCH-01, SRCH-02).
 *
 * One row per product record: its name; its short and full description; its SKU and its variations' SKUs; the names of
 * its brands and categories (with the parents of each category); and the names of its published translations, their
 * brands and their categories, so a word in either language finds it (SRCH-06a). `SearchText` reads them.
 *
 * Kept up to date: a record's save, its terms, its name or its publication, with the rows of its translations when they
 * show what changed; a translation connected or disconnected in WPML, at once; a category or brand renamed, moved,
 * deleted, connected or disconnected (the products that hold its name again, in the background); removed with the
 * product. `wp mizzey search reindex` rebuilds it whole. Products not published are indexed and left out by the product
 * query itself.
 *
 * **The names table** holds the same rows without the descriptions, for suggestions as one types: a scan of it does not
 * read past the descriptions, which are most of a row. It is written with the index and never alone, and it is used only
 * when the index is complete.
 *
 * **A new version of the table** is rebuilt in the background, a part at a time, from where it stopped. The search works
 * meanwhile: version 1's columns are still read while the new ones are added, and a row not rebuilt yet is found by its
 * own text, as before.
 *
 * Register ids: SRCH-01, SRCH-02, SRCH-06a. See specs/058-search.
 */
final class SearchIndex
{
    public const SCHEMA  = 'mizzey_search_schema';
    public const VERSION = '3';
    public const REINDEX = 'mizzey_search_reindex_term';
    public const REBUILD = 'mizzey_search_rebuild';
    public const GROUP   = 'mizzey-search';
    /** Where the background rebuild is: the last product record done; gone when it is complete. */
    public const CURSOR  = 'mizzey_search_rebuild_after';
    /** How many records are read and written together, and how many the background rebuild does at a time. */
    private const CHUNK = 100;
    private const PART  = 500;

    /** @var array<string,true> Term reindexing asked for in this request. */
    private static array $asked = [];

    /** @var array<int,string> The names of terms about to change, normalised. */
    private static array $named = [];

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
        add_action('init', [self::class, 'resume'], 20);
        add_action('woocommerce_after_product_object_save', [self::class, 'saved'], 30, 1);
        add_action('deleted_post', [self::class, 'deleted'], 10, 1);
        add_action('post_updated', [self::class, 'renamed'], 20, 3);
        add_action('transition_post_status', [self::class, 'published'], 20, 3);
        add_action('edit_terms', [self::class, 'termChanging'], 10, 2);
        add_action('pre_delete_term', [self::class, 'termChanging'], 10, 2);
        foreach (SearchText::TAXONOMIES as $taxonomy) {
            $changed = static function ($termId) use ($taxonomy): void {
                self::ask((int) $termId, $taxonomy, self::$named[(int) $termId] ?? '');
            };
            add_action("edited_{$taxonomy}", $changed, 20, 1);
            add_action("delete_{$taxonomy}", $changed, 20, 1);
        }
        add_action('set_object_terms', [self::class, 'termsSet'], 20, 4);
        add_action('wpml_translation_update', [self::class, 'translationChanged'], 20, 1);
        add_action(self::REINDEX, [self::class, 'reindexTerm'], 10, 3);
        add_action(self::REBUILD, [self::class, 'rebuild']);
    }

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_search';
    }

    public static function namesTable(): string
    {
        return self::table() . '_names';
    }

    /** Whether the names table holds every row: the index is this version's and its rebuild is complete. */
    public static function complete(): bool
    {
        return self::bilingual() && get_option(self::CURSOR) === false;
    }

    /** Whether the search can be answered: from this version, or from the one before while the table is changed. */
    public static function ready(): bool
    {
        return in_array(get_option(self::SCHEMA), ['1', '2', self::VERSION], true);
    }

    /** Whether the table holds the other language's text. */
    public static function bilingual(): bool
    {
        return get_option(self::SCHEMA) === self::VERSION;
    }

    public static function install(): void
    {
        if (self::bilingual()) {
            return;
        }
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'search_install', 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }
        try {
            wp_cache_delete(self::SCHEMA, 'options');
            if (self::bilingual()) {
                return;
            }
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $table = self::table();
            dbDelta("CREATE TABLE {$table} (
  product_id bigint(20) unsigned NOT NULL,
  language varchar(7) NOT NULL DEFAULT '',
  trid bigint(20) unsigned NOT NULL DEFAULT 0,
  title text NOT NULL,
  body mediumtext NOT NULL,
  sku text NOT NULL,
  terms text NOT NULL,
  other_title text NOT NULL,
  other_terms text NOT NULL,
  updated int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (product_id),
  KEY language (language),
  KEY trid (trid)
) " . $wpdb->get_charset_collate() . ';');
            $names = self::namesTable();
            dbDelta("CREATE TABLE {$names} (
  product_id bigint(20) unsigned NOT NULL,
  language varchar(7) NOT NULL DEFAULT '',
  trid bigint(20) unsigned NOT NULL DEFAULT 0,
  title text NOT NULL,
  sku text NOT NULL,
  terms text NOT NULL,
  other_title text NOT NULL,
  other_terms text NOT NULL,
  PRIMARY KEY  (product_id),
  KEY language (language),
  KEY trid (trid)
) " . $wpdb->get_charset_collate() . ';');
            $wanted  = ['product_id', 'trid', 'other_title', 'other_terms'];
            $columns = (array) $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $named   = (array) $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $names)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if (array_diff($wanted, $columns) === [] && array_diff($wanted, $named) === []) {
                // Where the rebuild starts is written first: a request stopped between the two begins it again.
                update_option(self::CURSOR, '0', true);
                update_option(self::SCHEMA, self::VERSION, true);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** A rebuild not complete has its next part queued, whatever happened to the last. */
    public static function resume(): void
    {
        if (get_option(self::CURSOR) !== false && self::bilingual() && function_exists('as_has_scheduled_action') && ! as_has_scheduled_action(self::REBUILD, [], self::GROUP)) {
            as_enqueue_async_action(self::REBUILD, [], self::GROUP);
        }
    }

    /** The next part of the background rebuild. */
    public static function rebuild(): void
    {
        $after = get_option(self::CURSOR);
        if ($after === false || ! self::bilingual()) {
            return;
        }
        $ids = self::recordsAfter((int) $after, self::PART);
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            self::write($chunk);
            update_option(self::CURSOR, (string) max($chunk), true);
        }
        if (count($ids) < self::PART) {
            delete_option(self::CURSOR);
        } elseif (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::REBUILD, [], self::GROUP);
        }
    }

    /** @param mixed $product */
    public static function saved($product): void
    {
        if ($product instanceof \WC_Product_Variation) {
            self::refresh($product->get_parent_id());
        } elseif ($product instanceof \WC_Product) {
            self::index($product);
        }
    }

    /** Writes a product record's row, and its translations' when they show what changed. */
    public static function index(\WC_Product $product): void
    {
        if (! $product instanceof \WC_Product_Variation) {
            self::refresh($product->get_id());
        }
    }

    /** A record's row again; its translations' too when its name, terms, language or translation group changed. */
    private static function refresh(int $id): void
    {
        if ($id < 1 || ! self::ready()) {
            return;
        }
        if (! self::bilingual()) {
            self::write([$id]);

            return;
        }
        $before = self::shown($id);
        self::write([$id]);
        if ($before !== self::shown($id)) {
            self::write(array_values(array_diff(self::group([$id], [(int) ($before['trid'] ?? 0)]), [$id])));
        }
    }

    /** @return array<string,string>|null What the rows of a record's translations show of it. */
    private static function shown(int $id): ?array
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT title, terms, language, trid FROM %i WHERE product_id = %d', self::table(), $id), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Records with their translations, as WPML holds them now and as the index last saw them.
     *
     * @param list<int> $ids
     * @param list<int> $trids
     * @return list<int>
     */
    private static function group(array $ids, array $trids = []): array
    {
        global $wpdb;
        $table = self::table();
        $in    = implode(',', SearchText::ids($ids));
        if ($in !== '') {
            $trids = array_merge($trids, (array) $wpdb->get_col("SELECT trid FROM {$table} WHERE product_id IN ({$in})")); // phpcs:ignore WordPress.DB
            $trids = array_merge($trids, SearchText::translated() ? (array) $wpdb->get_col("SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_type = 'post_product' AND element_id IN ({$in})") : []); // phpcs:ignore WordPress.DB
        }
        $of = implode(',', SearchText::ids($trids));
        if ($of !== '') {
            $ids = array_merge($ids, (array) $wpdb->get_col("SELECT product_id FROM {$table} WHERE trid IN ({$of})")); // phpcs:ignore WordPress.DB
            $ids = array_merge($ids, SearchText::translated() ? (array) $wpdb->get_col("SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE element_type = 'post_product' AND trid IN ({$of})") : []); // phpcs:ignore WordPress.DB
        }

        return SearchText::ids($ids);
    }

    /**
     * Writes the rows of product records as they are now.
     *
     * @param list<int> $ids
     */
    private static function write(array $ids): void
    {
        global $wpdb;
        $in      = implode(',', SearchText::ids($ids));
        $table   = self::table();
        $was     = $in === '' ? [] : array_column((array) $wpdb->get_results("SELECT * FROM {$table} WHERE product_id IN ({$in})", ARRAY_A), null, 'product_id'); // phpcs:ignore WordPress.DB
        $changed = false;
        foreach (SearchText::rows($ids) as $row) {
            if (! self::bilingual()) {
                unset($row['trid'], $row['other_title'], $row['other_terms']);
            }
            $changed = $changed || array_diff_assoc(array_map('strval', $row), array_map('strval', $was[$row['product_id']] ?? [])) !== [];
            $wpdb->replace(self::table(), $row + ['updated' => time()]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if (self::bilingual()) {
                unset($row['body']);
                $wpdb->replace(self::namesTable(), $row); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
        }
        if ($changed) {
            wp_cache_set_posts_last_changed(); // What a search finds has changed with no post changed: it is asked again.
        }
    }

    /** @param mixed $postId */
    public static function deleted($postId): void
    {
        if (! self::ready()) {
            return;
        }
        global $wpdb;
        $id   = (int) $postId;
        $trid = self::bilingual() ? (int) (self::shown($id)['trid'] ?? 0) : 0;
        $gone = (int) $wpdb->delete(self::table(), ['product_id' => $id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if (self::bilingual()) {
            $wpdb->delete(self::namesTable(), ['product_id' => $id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        if ($gone > 0) {
            wp_cache_set_posts_last_changed();
        }
        if ($trid > 0) {
            self::write(array_values(array_diff(self::group([], [$trid]), [$id])));
        }
    }

    /**
     * A record renamed outside a product save.
     *
     * @param mixed $postId
     * @param mixed $after
     * @param mixed $before
     */
    public static function renamed($postId, $after, $before): void
    {
        if ($after instanceof \WP_Post && $before instanceof \WP_Post && $after->post_type === 'product' && $after->post_title !== $before->post_title) {
            self::refresh((int) $postId);
        }
    }

    /**
     * A record published, or no longer: its translations are found by its words, or no longer.
     *
     * @param mixed $new
     * @param mixed $old
     * @param mixed $post
     */
    public static function published($new, $old, $post): void
    {
        if ($post instanceof \WP_Post && $post->post_type === 'product' && $new !== $old && in_array('publish', [$new, $old], true) && self::bilingual()) {
            self::write(array_values(array_diff(self::group([$post->ID]), [$post->ID])));
        }
    }

    /**
     * A translation connected or disconnected in WPML, or a language changed: the product records, or the products of
     * the category or brand.
     *
     * @param mixed $change
     */
    public static function translationChanged($change): void
    {
        if (! is_array($change) || ($change['type'] ?? '') === 'before_delete' || ! self::bilingual()) {
            return;
        }
        global $wpdb;
        $trid    = (int) ($change['trid'] ?? 0);
        $element = (int) ($change['element_id'] ?? 0);
        $type    = (string) ($change['element_type'] ?? '');
        if ($type === '' && $trid > 0) {
            $type = (string) $wpdb->get_var($wpdb->prepare("SELECT element_type FROM {$wpdb->prefix}icl_translations WHERE trid = %d LIMIT 1", $trid)); // phpcs:ignore WordPress.DB
        }
        if ($type === 'post_product') {
            // The group as it is now, then whatever its members were grouped with before.
            self::write(self::group(self::group(SearchText::ids([$element]), [$trid])));

            return;
        }
        $taxonomy = substr($type, 4);
        if (! str_starts_with($type, 'tax_') || ! in_array($taxonomy, SearchText::TAXONOMIES, true)) {
            return;
        }
        foreach (SearchText::terms() as $ttId => $term) {
            if ($term['taxonomy'] === $taxonomy && ($ttId === $element || ($trid > 0 && $term['trid'] === $trid))) {
                self::ask($term['id'], $taxonomy, Normalise::text($term['name']));
            }
        }
    }

    /**
     * The name a category or brand has before it is renamed or deleted, whatever WPML would show of it.
     *
     * @param mixed $termId
     * @param mixed $taxonomy
     */
    public static function termChanging($termId, $taxonomy = ''): void
    {
        if (in_array($taxonomy, SearchText::TAXONOMIES, true)) {
            global $wpdb;
            self::$named[(int) $termId] = Normalise::text((string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->terms} WHERE term_id = %d", (int) $termId))); // phpcs:ignore WordPress.DB
        }
    }

    /** Queues a term's products, once in a request while the job waits: a long import may change the term again after it ran. */
    private static function ask(int $termId, string $taxonomy, string $name): void
    {
        $args = [$termId, $taxonomy, mb_substr($name, 0, 190)];
        $key  = implode(':', $args);
        if (isset(self::$asked[$key]) && [] === as_get_scheduled_actions(['hook' => self::REINDEX, 'args' => $args, 'group' => self::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1], 'ids')) {
            unset(self::$asked[$key]);
        }
        if (! isset(self::$asked[$key]) && function_exists('as_enqueue_async_action')) {
            self::$asked[$key] = true;
            as_enqueue_async_action(self::REINDEX, $args, self::GROUP);
        }
    }

    /**
     * Categories or brands set on a product outside a product save: the product's row follows.
     *
     * @param mixed $objectId
     * @param mixed $terms
     * @param mixed $ttIds
     * @param mixed $taxonomy
     */
    public static function termsSet($objectId, $terms, $ttIds, $taxonomy): void
    {
        if (in_array($taxonomy, SearchText::TAXONOMIES, true) && get_post_type((int) $objectId) === 'product') {
            self::refresh((int) $objectId);
        }
    }

    /**
     * The products of a term, of its translations and of everything under them, with their own translations; and every
     * product whose row holds the name the term had.
     *
     * @param mixed $termId
     * @param mixed $taxonomy
     * @param mixed $name
     */
    public static function reindexTerm($termId, $taxonomy, $name = ''): void
    {
        if (! self::ready()) {
            return;
        }
        global $wpdb;
        $ids = [];
        $of  = implode(',', self::branch((int) $termId, (string) $taxonomy));
        if ($of !== '') {
            $ids = (array) $wpdb->get_col("SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ({$of})"); // phpcs:ignore WordPress.DB
        }
        if ((string) $name !== '' && self::bilingual()) {
            $like = '%' . $wpdb->esc_like((string) $name) . '%';
            $ids  = array_merge($ids, (array) $wpdb->get_col($wpdb->prepare('SELECT product_id FROM %i WHERE terms LIKE %s OR other_terms LIKE %s', self::table(), $like, $like))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        foreach (array_chunk(SearchText::ids($ids), self::CHUNK) as $chunk) {
            self::write(self::bilingual() ? self::group($chunk) : $chunk);
        }
    }

    /** @return list<int> A term, its translations and everything under them, by term_taxonomy_id. */
    private static function branch(int $termId, string $taxonomy): array
    {
        $left = array_filter(SearchText::terms(), static fn (array $t): bool => $t['taxonomy'] === $taxonomy);
        $trid = 0;
        foreach ($left as $term) {
            $trid = $term['id'] === $termId ? $term['trid'] : $trid;
        }
        $out  = [];
        $next = [$termId];
        foreach ($left as $term) {
            if ($trid > 0 && $term['trid'] === $trid) {
                $next[] = $term['id'];
            }
        }
        while ($next !== []) {
            $level = array_filter($left, static fn (array $t): bool => in_array($t['id'], $next, true));
            $below = array_filter($left, static fn (array $t): bool => in_array($t['parent'], $next, true));
            $out   = array_merge($out, array_keys($level));
            $left  = array_diff_key($left, $level);
            $next  = array_column(array_diff_key($below, $level), 'id');
        }

        return $out;
    }

    /** Every product record again. Returns how many. */
    public static function reindexAll(): int
    {
        $after = 0;
        $count = 0;
        while (self::ready() && ($ids = self::recordsAfter($after, self::CHUNK)) !== []) {
            self::write($ids);
            $after  = max($ids);
            $count += count($ids);
        }
        if (self::bilingual()) {
            delete_option(self::CURSOR);
        }

        return $count;
    }

    /** @return list<int> */
    private static function recordsAfter(int $after, int $limit): array
    {
        global $wpdb;

        return SearchText::ids((array) $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status NOT IN ('auto-draft', 'trash') AND ID > %d ORDER BY ID LIMIT %d", $after, $limit))); // phpcs:ignore WordPress.DB
    }
}
