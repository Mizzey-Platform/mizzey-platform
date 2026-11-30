<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * What the search index is made of, read from the store (SRCH-02, SRCH-06a): the text of product records, the names of
 * their categories and brands, and both in the other language.
 *
 * Read from the tables and not through WordPress's term functions, which WPML narrows to the language of the request:
 * a row is the same whoever saves it and in whichever language the admin is. Many records are read in the same few
 * queries as one.
 *
 * The other language's text is the name of each published translation of the record, and the names of the translations
 * of its categories (with their parents) and brands, and of those the translation is in. Descriptions are left out: a
 * word in passing in another language's description would find products the shopper did not ask for.
 *
 * Register ids: SRCH-02, SRCH-06a. See specs/058-search.
 */
final class SearchText
{
    public const TAXONOMIES = ['product_cat', 'product_brand'];

    /**
     * The index rows of product records, by id. A record that is not a product has none.
     *
     * @param list<int> $ids
     * @return array<int,array<string,mixed>>
     */
    public static function rows(array $ids): array
    {
        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        global $wpdb;
        $in       = implode(',', $ids);
        $posts    = (array) $wpdb->get_results("SELECT ID, post_title, post_excerpt, post_content FROM {$wpdb->posts} WHERE post_type = 'product' AND ID IN ({$in})"); // phpcs:ignore WordPress.DB
        $language = self::languages($in);
        $siblings = self::published(array_column($language, 0));
        $skus     = self::skus($in);
        $terms    = self::terms();
        $assigned = [];
        $all      = implode(',', self::ids(array_merge($ids, ...array_map('array_keys', array_values($siblings)))));
        foreach ((array) $wpdb->get_results("SELECT r.object_id, r.term_taxonomy_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE t.taxonomy IN ('" . implode("','", self::TAXONOMIES) . "') AND r.object_id IN ({$all}) ORDER BY r.object_id, r.term_taxonomy_id") as $r) { // phpcs:ignore WordPress.DB
            $assigned[(int) $r->object_id][] = (int) $r->term_taxonomy_id;
        }

        $rows = [];
        foreach ($posts as $post) {
            $id            = (int) $post->ID;
            [$trid, $code] = $language[$id] ?? [0, ''];
            $others        = array_diff_key($siblings[$trid] ?? [], [$id => true]);
            $own           = self::names($assigned[$id] ?? [], $terms);
            $translated    = self::names(self::translationsOf($assigned[$id] ?? [], $terms), $terms);
            foreach (array_keys($others) as $other) {
                $translated += self::names($assigned[$other] ?? [], $terms);
            }
            $text      = [(string) $post->post_title, implode(' ', [(string) $post->post_excerpt, (string) $post->post_content])];
            $rows[$id] = self::row($id, $code, $trid, $text, $skus[$id] ?? [], array_values($own), array_values($others), array_values($translated));
        }

        return $rows;
    }

    /**
     * One row, its text normalised. A translated name equal to the record's own adds nothing and is left out.
     *
     * @param array{0:string,1:string} $text        The name, and the descriptions.
     * @param list<string>              $skus
     * @param list<string>              $terms
     * @param list<string>              $otherTitles
     * @param list<string>              $otherTerms
     * @return array<string,mixed>
     */
    public static function row(int $id, string $language, int $trid, array $text, array $skus, array $terms, array $otherTitles, array $otherTerms): array
    {
        $title = Normalise::text($text[0]);
        $names = self::unique($terms);

        return [
            'product_id'  => $id,
            'language'    => $language,
            'trid'        => $trid,
            'title'       => $title,
            'body'        => Normalise::text($text[1]),
            'sku'         => sprintf(' %s ', implode(' ', array_filter(array_map(static fn (string $s): string => mb_strtolower(trim($s)), $skus), 'strlen'))),
            'terms'       => implode(' ', $names),
            'other_title' => implode(' ', array_diff(self::unique($otherTitles), [$title])),
            'other_terms' => implode(' ', array_diff(self::unique($otherTerms), $names)),
        ];
    }

    /**
     * Every category and brand by its term_taxonomy_id, in the order of their names: one query.
     *
     * @return array<int,array{id:int,taxonomy:string,parent:int,name:string,trid:int,language:string}>
     */
    public static function terms(): array
    {
        global $wpdb;
        $in   = implode("','", self::TAXONOMIES);
        $rows = self::translated()
            ? $wpdb->get_results("SELECT t.term_taxonomy_id, t.term_id, t.taxonomy, t.parent, n.name, i.trid, i.language_code FROM {$wpdb->term_taxonomy} t JOIN {$wpdb->terms} n ON n.term_id = t.term_id LEFT JOIN {$wpdb->prefix}icl_translations i ON i.element_id = t.term_taxonomy_id AND i.element_type = CONCAT('tax_', t.taxonomy) WHERE t.taxonomy IN ('{$in}') ORDER BY n.name, t.term_taxonomy_id") // phpcs:ignore WordPress.DB
            : $wpdb->get_results("SELECT t.term_taxonomy_id, t.term_id, t.taxonomy, t.parent, n.name, 0 AS trid, '' AS language_code FROM {$wpdb->term_taxonomy} t JOIN {$wpdb->terms} n ON n.term_id = t.term_id WHERE t.taxonomy IN ('{$in}') ORDER BY n.name, t.term_taxonomy_id"); // phpcs:ignore WordPress.DB
        $out  = [];
        foreach ((array) $rows as $t) {
            $out[(int) $t->term_taxonomy_id] = ['id' => (int) $t->term_id, 'taxonomy' => (string) $t->taxonomy, 'parent' => (int) $t->parent, 'name' => (string) $t->name, 'trid' => (int) $t->trid, 'language' => (string) $t->language_code];
        }

        return $out;
    }

    /**
     * The names of terms and of the parents of each, by term_taxonomy_id.
     *
     * @param list<int>                      $ttIds
     * @param array<int,array<string,mixed>> $terms
     * @return array<int,string>
     */
    public static function names(array $ttIds, array $terms): array
    {
        $out = [];
        foreach (self::withParents($ttIds, $terms) as $ttId) {
            $out[$ttId] = (string) $terms[$ttId]['name'];
        }

        return $out;
    }

    /**
     * The translations, in other languages, of terms and of the parents of each.
     *
     * @param list<int>                      $ttIds
     * @param array<int,array<string,mixed>> $terms
     * @return list<int>
     */
    public static function translationsOf(array $ttIds, array $terms): array
    {
        $own    = array_flip(self::withParents($ttIds, $terms));
        $groups = [];
        foreach (array_keys($own) as $ttId) {
            if ((int) $terms[$ttId]['trid'] > 0) {
                $groups[(int) $terms[$ttId]['trid']] = true;
            }
        }
        $out = [];
        foreach ($terms as $ttId => $term) {
            if (isset($groups[(int) $term['trid']]) && ! isset($own[$ttId])) {
                $out[] = $ttId;
            }
        }

        return $out;
    }

    /**
     * Terms with everything above them.
     *
     * @param list<int>                      $ttIds
     * @param array<int,array<string,mixed>> $terms
     * @return list<int>
     */
    private static function withParents(array $ttIds, array $terms): array
    {
        $key = static fn (string $taxonomy, int $id): string => implode(':', [$taxonomy, $id]);
        $by  = [];
        foreach ($terms as $ttId => $term) {
            $by[$key($term['taxonomy'], $term['id'])] = $ttId;
        }
        $out = [];
        foreach ($ttIds as $ttId) {
            while (isset($terms[$ttId]) && ! isset($out[$ttId])) {
                $out[$ttId] = $ttId;
                $ttId       = $by[$key($terms[$ttId]['taxonomy'], $terms[$ttId]['parent'])] ?? 0;
            }
        }

        return array_values($out);
    }

    /**
     * Each record's translation group and language.
     *
     * @return array<int,array{0:int,1:string}>
     */
    private static function languages(string $in): array
    {
        global $wpdb;
        $out = [];
        foreach (self::translated() ? (array) $wpdb->get_results("SELECT element_id, trid, language_code FROM {$wpdb->prefix}icl_translations WHERE element_type = 'post_product' AND element_id IN ({$in})") : [] as $t) { // phpcs:ignore WordPress.DB
            $out[(int) $t->element_id] = [(int) $t->trid, (string) $t->language_code];
        }

        return $out;
    }

    /**
     * The names of the published records of translation groups, by group and id.
     *
     * @param list<int> $trids
     * @return array<int,array<int,string>>
     */
    private static function published(array $trids): array
    {
        global $wpdb;
        $in  = implode(',', self::ids($trids));
        $out = [];
        foreach ($in !== '' ? (array) $wpdb->get_results("SELECT t.trid, p.ID, p.post_title FROM {$wpdb->prefix}icl_translations t JOIN {$wpdb->posts} p ON p.ID = t.element_id AND p.post_status = 'publish' WHERE t.element_type = 'post_product' AND t.trid IN ({$in}) ORDER BY p.ID") : [] as $t) { // phpcs:ignore WordPress.DB
            $out[(int) $t->trid][(int) $t->ID] = (string) $t->post_title;
        }

        return $out;
    }

    /**
     * Each record's SKU with its variations', or, of a grouped product, those of the products in it.
     *
     * @return array<int,list<string>>
     */
    private static function skus(string $in): array
    {
        global $wpdb;
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT post_id AS owner, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND post_id IN ({$in}) UNION ALL SELECT v.post_parent, m.meta_value FROM {$wpdb->posts} v JOIN {$wpdb->postmeta} m ON m.post_id = v.ID AND m.meta_key = '_sku' WHERE v.post_type = 'product_variation' AND v.post_status <> 'trash' AND v.post_parent IN ({$in})") as $s) { // phpcs:ignore WordPress.DB
            $out[(int) $s->owner][] = (string) $s->meta_value;
        }
        $owners = [];
        foreach ((array) $wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_children' AND post_id IN ({$in})") as $m) { // phpcs:ignore WordPress.DB
            $children = maybe_unserialize($m->meta_value);
            foreach (is_array($children) ? self::ids($children) : [] as $child) {
                $owners[$child][] = (int) $m->post_id;
            }
        }
        foreach ($owners !== [] ? (array) $wpdb->get_results(sprintf("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND post_id IN (%s)", implode(',', array_keys($owners)))) : [] as $s) { // phpcs:ignore WordPress.DB
            foreach ($owners[(int) $s->post_id] as $owner) {
                $out[$owner][] = (string) $s->meta_value;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $texts
     * @return list<string> Normalised, each once.
     */
    private static function unique(array $texts): array
    {
        return array_values(array_unique(array_filter(array_map([Normalise::class, 'text'], $texts), 'strlen')));
    }

    /**
     * @param array<mixed> $ids
     * @return list<int>
     */
    public static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /** Whether the store's records have languages (WPML). */
    public static function translated(): bool
    {
        return defined('ICL_SITEPRESS_VERSION');
    }
}
