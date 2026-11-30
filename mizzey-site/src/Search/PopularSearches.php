<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * The popular searches the suggestion panel offers when nothing matches what was typed (SRCH-05; spec 066 slice 8,
 * C1-Menus-Desktop D2 and C1-Menus-Phone 11: "four popular searches to tap").
 *
 * The most searched terms that found results in the last 30 days, in the request's language, read from the search
 * record of SRCH-08 (ProductSearch::logTable): counts of terms only, nothing about any person. What a guest typed may
 * be personal even when it found results, so a term is offered only when it is in the store's own words, and as the
 * store writes them (Completions::own); any other is never printed, whatever its count. When fewer than four are left,
 * the store's most stocked categories fill the rest (specs/058's alternatives). The same for everyone.
 *
 * Register ids: SRCH-05, SRCH-08. See specs/058-search, AC-5 (as changed by spec 066 slice 8).
 */
final class PopularSearches
{
    public const LIMIT = 4;
    public const DAYS  = 30;
    /** The counted terms are kept this long, per language, so guests' questions do not count the record each time. */
    public const CACHE = 'mizzey_popular_searches_';
    private const KEPT = 10 * MINUTE_IN_SECONDS;
    /** How many of the most searched terms are read, at most, to find those in the store's own words. */
    private const READ = 100;
    private const FIRST = 10;

    /**
     * What the zero-result page offers as close searches (C1-Search-Desktop 7, C1-Search-Phone 7): the completions of
     * the search's longest leading part (Completions::close), then the popular searches, up to the number drawn.
     *
     * @return list<array{label:string,url:string}>
     */
    public static function close(string $typed, int $limit = self::LIMIT): array
    {
        $out  = [];
        $seen = [Normalise::text($typed) => true];
        $add  = static function (string $label, string $url) use (&$out, &$seen, $limit): void {
            $norm = Normalise::text($label);
            if (! isset($seen[$norm]) && count($out) < $limit) {
                $seen[$norm] = true;
                $out[]       = ['label' => $label, 'url' => $url];
            }
        };
        foreach (array_column(Completions::close($typed, $limit), 'term') as $term) {
            $add($term, self::url($term));
        }
        foreach (count($out) < $limit ? self::chips() : [] as $chip) {
            $add($chip['label'], $chip['url']);
        }

        return $out;
    }

    /** @return list<array{label:string,url:string}> */
    public static function chips(int $limit = self::LIMIT): array
    {
        $out = [];
        foreach (self::terms($limit) as $term) {
            $out[] = ['label' => $term, 'url' => self::url($term)];
        }
        if (count($out) < $limit) {
            foreach (ProductSearch::emptySuggestions($limit)['categories'] as $category) {
                if (count($out) >= $limit) {
                    break;
                }
                if ('' !== (string) $category['url']) {
                    $out[] = ['label' => (string) $category['name'], 'url' => (string) $category['url']];
                }
            }
        }

        return $out;
    }

    /** @return list<string> The most searched terms that found results and are in the store's own words, as it writes them. */
    public static function terms(int $limit = self::LIMIT): array
    {
        if (get_option(ProductSearch::LOG_SCHEMA) !== ProductSearch::LOG_VERSION) {
            return [];
        }
        global $wpdb;
        $language = (string) apply_filters('wpml_current_language', null);
        $kept     = get_transient(self::CACHE . $language);
        if (is_array($kept)) {
            // Only the count is kept: whether each is in the store's words is asked again, for a product unpublished or
            // hidden, or a form taken off the staff's list, since.
            $kept = Completions::owned(array_map(static fn ($term): string => is_string($term) ? $term : '', array_slice($kept, 0, self::LIMIT)));

            return array_slice(array_values(array_filter($kept, 'strlen')), 0, $limit);
        }
        $rows = (array) $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT normalised, COUNT(*) AS times FROM %i WHERE results > 0 AND searched_at >= %d AND language = %s GROUP BY normalised ORDER BY times DESC, normalised ASC LIMIT %d',
            ProductSearch::logTable(),
            time() - self::DAYS * DAY_IN_SECONDS,
            $language,
            self::READ
        ), ARRAY_A);
        $terms = [];
        // The first few are enough on most days; the rest are read together only when they are not.
        foreach ([array_slice($rows, 0, self::FIRST), array_slice($rows, self::FIRST)] as $part) {
            if (count($terms) < self::LIMIT && [] !== $part) {
                $terms = array_merge($terms, array_filter(Completions::owned(array_column($part, 'normalised')), 'strlen'));
            }
        }
        $terms = array_slice($terms, 0, self::LIMIT);
        set_transient(self::CACHE . $language, $terms, self::KEPT);

        return array_slice($terms, 0, $limit);
    }

    /** The results address of a term, in the request's language. */
    public static function url(string $term): string
    {
        $home = (string) apply_filters('wpml_permalink', home_url('/'), apply_filters('wpml_current_language', null));

        return add_query_arg(['s' => rawurlencode($term), 'post_type' => 'product'], '' !== $home ? $home : home_url('/'));
    }
}
