<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The brands index (C1-Brand-Desktop frame 5, C1-Brand-Phone frame 5): every brand, A to Z, at the brand address word
 * alone (`/brand/`, `/ar/brand/`), the address the brand pages already sit under (specs/003's URL map), so no page
 * record and no stored routing rule is made. Its screen is the theme's `mizzey/brands-index` block in the template
 * `mizzey-brands` (mizzey-theme/inc/brands-index.php).
 *
 * Kept apart on purpose, so it can be taken out in one step: DECISIONS D-20 B8 records index pages as not contracted,
 * and the owner kept this one as a recorded gift (29 November 2026, D-40). Without this class the brand pages work
 * unchanged; their breadcrumb's "Brands" and an empty brand's "See all brands" ask for the index's address through
 * `TermPages::INDEX_URL` and drop the link when none is offered.
 *
 * The route is not a public query variable: the index is matched from the request's path only, so an address such as
 * `/missing/?mizzey_brands_index=1` stays a not-found page.
 *
 * Register ids: IA-05. See specs/066-stage-2-shop-front, slice 7.
 */
final class BrandsIndex
{
    /** A private query variable, set only by route(), never read from an address. */
    public const VAR      = 'mizzey_brands_index';
    public const TEMPLATE = 'mizzey-brands';
    public const LETTERS  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    public const OTHER    = '#';

    public static function register(): void
    {
        add_filter('request', [self::class, 'route']);
        add_action('parse_query', [self::class, 'parseQuery']);
        add_action('pre_get_posts', [self::class, 'nothingToList']);
        add_filter('pre_handle_404', [self::class, 'found'], 10, 2);
        add_filter('index_template_hierarchy', [self::class, 'template']);
        add_filter('document_title_parts', [self::class, 'title']);
        add_filter('woocommerce_get_breadcrumb', [self::class, 'breadcrumb'], 30);
        add_filter('icl_ls_languages', [self::class, 'languageLinks'], 20);
        // The language switcher of specs/052 reads WPML's API filter, after WPML has answered it.
        add_filter('wpml_active_languages', [self::class, 'languageLinks'], 99);
        add_filter(TermPages::INDEX_URL, [self::class, 'url']);
    }

    /** The brand taxonomy's address word: `brand` in the URL map, or the word saved in the permalink settings. */
    public static function base(): string
    {
        $taxonomy = get_taxonomy('product_brand');
        $rewrite  = $taxonomy instanceof \WP_Taxonomy && is_array($taxonomy->rewrite) ? (string) ($taxonomy->rewrite['slug'] ?? '') : '';

        return '' !== $rewrite ? trim($rewrite, '/') : 'brand';
    }

    /**
     * The index answers at the address word alone, which no routing rule takes (a brand page needs its term).
     *
     * @param mixed $vars
     * @return mixed
     */
    public static function route($vars)
    {
        global $wp;
        if (! is_array($vars) || ! taxonomy_exists('product_brand') || ! $wp instanceof \WP) {
            return $vars;
        }
        if (trim((string) $wp->request, '/') !== self::base()) {
            return $vars;
        }

        return [self::VAR => '1'];
    }

    public static function isIndex(): bool
    {
        return '1' === (string) get_query_var(self::VAR);
    }

    /** The index is its own screen: not the blog's list, not a not-found page. */
    public static function parseQuery(\WP_Query $query): void
    {
        if (! $query->is_main_query() || '1' !== (string) $query->get(self::VAR)) {
            return;
        }
        $query->is_home     = false;
        $query->is_404      = false;
        $query->is_archive  = false;
        $query->is_singular = false;
    }

    /** The main query of the index lists no post; the brands are read by the block. */
    public static function nothingToList(\WP_Query $query): void
    {
        if ($query->is_main_query() && '1' === (string) $query->get(self::VAR)) {
            $query->set('post__in', [0]);
            $query->set('no_found_rows', true);
        }
    }

    /**
     * The index lists no post, and is found all the same.
     *
     * @param mixed $handled
     * @param mixed $query
     * @return mixed
     */
    public static function found($handled, $query)
    {
        if ($query instanceof \WP_Query && $query->is_main_query() && '1' === (string) $query->get(self::VAR)) {
            status_header(200);

            return true;
        }

        return $handled;
    }

    /**
     * @param mixed $templates
     * @return mixed
     */
    public static function template($templates)
    {
        return is_array($templates) && self::isIndex() ? array_merge([self::TEMPLATE . '.php'], $templates) : $templates;
    }

    /**
     * @param mixed $parts
     * @return mixed
     */
    public static function title($parts)
    {
        if (is_array($parts) && self::isIndex()) {
            $parts['title'] = __('All brands', 'mizzey-site');
        }

        return $parts;
    }

    /**
     * The index's address, offered to the brand pages (TermPages::INDEX_URL).
     *
     * @param mixed $url
     */
    public static function url($url = ''): string
    {
        return self::address();
    }

    /** The index's address in a language (the request's by default): the language's home, then the address word. */
    public static function address(?string $language = null): string
    {
        $current = (string) apply_filters('wpml_current_language', null);
        if (null !== $language && '' !== $current && $language !== $current) {
            do_action('wpml_switch_language', $language);
            $home = (string) apply_filters('wpml_home_url', home_url('/'));
            do_action('wpml_switch_language', $current);
        } else {
            $home = (string) apply_filters('wpml_home_url', home_url('/'));
        }

        return trailingslashit($home) . self::base() . '/';
    }

    /**
     * The language switcher's links on the index lead to the other language's index.
     *
     * @param mixed $languages
     * @return mixed
     */
    public static function languageLinks($languages)
    {
        if (! is_array($languages) || ! self::isIndex()) {
            return $languages;
        }
        foreach ($languages as $code => $language) {
            if (is_array($language)) {
                $languages[$code]['url']     = self::address((string) $code);
                $languages[$code]['missing'] = 0;
            }
        }

        return $languages;
    }

    /**
     * Home / All brands.
     *
     * @param mixed $crumbs
     * @return mixed
     */
    public static function breadcrumb($crumbs)
    {
        return is_array($crumbs) && [] !== $crumbs && self::isIndex() ? [$crumbs[0], [__('All brands', 'mizzey-site'), '']] : $crumbs;
    }

    /** Whether a term belongs to the request's language (WPML does not filter every taxonomy in every context). */
    private static function inLanguage(\WP_Term $term): bool
    {
        $language = (string) apply_filters('wpml_current_language', null);
        $own      = (string) apply_filters('wpml_element_language_code', null, ['element_id' => (int) $term->term_taxonomy_id, 'element_type' => $term->taxonomy]);

        return '' === $language || '' === $own || $own === $language;
    }

    /**
     * Every brand in the visitor's language, under its letter, A to Z and # for a name that starts with anything else;
     * each letter says whether it has a brand.
     *
     * @return array{letters:list<array{letter:string,id:string,has:bool}>,groups:list<array{letter:string,id:string,brands:list<array{name:string,url:string}>}>}
     */
    public static function index(): array
    {
        $terms  = taxonomy_exists('product_brand') ? get_terms(['taxonomy' => 'product_brand', 'hide_empty' => false]) : [];
        $groups = [];
        foreach (is_array($terms) ? $terms : [] as $term) {
            if (! $term instanceof \WP_Term || ! self::inLanguage($term)) {
                continue;
            }
            $name   = html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $first  = strtoupper(remove_accents(mb_substr($name, 0, 1)));
            $letter = 1 === strlen($first) && str_contains(self::LETTERS, $first) ? $first : self::OTHER;
            $url    = get_term_link($term);
            $groups[$letter][] = ['name' => $name, 'url' => is_wp_error($url) ? '' : (string) $url];
        }
        $letters = [];
        $out     = [];
        foreach ([...str_split(self::LETTERS), self::OTHER] as $letter) {
            $id        = 'mizzey-brands-' . (self::OTHER === $letter ? 'other' : strtolower($letter));
            $letters[] = ['letter' => $letter, 'id' => $id, 'has' => isset($groups[$letter])];
            if (isset($groups[$letter])) {
                usort($groups[$letter], static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
                $out[] = ['letter' => $letter, 'id' => $id, 'brands' => $groups[$letter]];
            }
        }

        return ['letters' => $letters, 'groups' => $out];
    }
}
