<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\I18n;

use MizzeySite\Blocks\SectionLibrary;
use MizzeySite\Catalogue\Collections;
use MizzeySite\Storefront\ContactLinks;
use MizzeySite\Storefront\HeaderMenu;
use MizzeySite\Storefront\ProductPage;
use MizzeySite\Storefront\PromoStrip;
use MizzeySite\Storefront\Promotions;
use MizzeySite\Storefront\TermContent;

defined('ABSPATH') || exit;

/**
 * What is missing in English or in Arabic, across what staff write in both (US-22-06, US-22-09): the header's and the
 * footer's menus and their links, their settings, the strip, the home page's sections, categories, brands and
 * collections, promotional banners, and the store settings kept in both languages.
 *
 * Something is missing when one language has it and the other does not; words both leave empty are a choice. It reads
 * only, and only when asked: LanguagesCheckScreen runs all of it on its own screen, and one part of it on the screen
 * that edits that part. Posts and products have WPML's own report.
 *
 * A row is: what it belongs to, what is missing, the language it is missing in, and the screen that edits it.
 *
 * Register ids: NAV-07, SSC-07, SSC-08, SSC-12. See specs/066-stage-2-shop-front.
 */
final class LanguagesCheck
{
    public const LANGUAGES  = ['en', 'ar'];
    public const TAXONOMIES = ['product_cat', 'product_brand', Collections::TAXONOMY];
    private const LINKS     = ['core/navigation-link', 'core/navigation-submenu'];

    /**
     * Every row, by the part of the store it belongs to.
     *
     * @return array<string,list<array{item:string,what:string,language:string,url:string}>>
     */
    public static function all(): array
    {
        return array_filter([
            __('Header, strip and footer', 'mizzey-site') => self::parts(),
            __('Home page', 'mizzey-site')                => self::home(),
            __('Categories', 'mizzey-site')               => self::terms('product_cat'),
            __('Brands', 'mizzey-site')                   => self::terms('product_brand'),
            __('Collections', 'mizzey-site')              => self::terms(Collections::TAXONOMY),
            __('Promotional banners', 'mizzey-site')      => self::promos(),
            __('Store settings', 'mizzey-site')           => self::settings(),
        ]);
    }

    /** @return array{item:string,what:string,language:string,url:string} */
    private static function row(string $item, string $what, string $language, string $url): array
    {
        return ['item' => $item, 'what' => $what, 'language' => $language, 'url' => $url];
    }

    /** Run with every language's records in reach, and the language put back after. */
    private static function everywhere(callable $read): array
    {
        $was = (string) apply_filters('wpml_current_language', null);
        add_filter('wpml_disable_term_adjust_id', '__return_true', 99);
        do_action('wpml_switch_language', 'all');
        try {
            return $read();
        } finally {
            do_action('wpml_switch_language', $was !== '' ? $was : null);
            remove_filter('wpml_disable_term_adjust_id', '__return_true', 99);
        }
    }

    private static function other(string $language): string
    {
        return $language === 'en' ? 'ar' : 'en';
    }

    private static function plain(mixed $value): string
    {
        return is_scalar($value) ? trim(html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }

    /**
     * The languages' records of one kind, by translation group: in one query, never one per record.
     *
     * @param list<int>|null $only The groups to read; null for all.
     * @return array<int,array<string,int>>
     */
    private static function groups(string $type, ?array $only = null): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT trid, language_code, element_id FROM %i WHERE element_type = %s AND element_id IS NOT NULL', $wpdb->prefix . 'icl_translations', $type)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $out  = [];
        foreach ((array) $rows as $row) {
            if ($only === null || in_array((int) $row->trid, $only, true)) {
                $out[(int) $row->trid][(string) $row->language_code] = (int) $row->element_id;
            }
        }

        return $out;
    }

    private static function post(int $id, string $type): ?\WP_Post
    {
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post && $post->post_type === $type && $post->post_status === 'publish' ? $post : null;
    }

    private static function translation(int $id, string $type, string $language): int
    {
        return (int) apply_filters('wpml_object_id', $id, $type, false, $language);
    }

    // ---- Header, strip and footer ------------------------------------------------------------------------------------

    /** @return list<array{item:string,what:string,language:string,url:string}> */
    public static function parts(): array
    {
        return self::everywhere(static function (): array {
            $rows = [];
            foreach (['header', 'footer'] as $slug) {
                $id   = get_stylesheet() . '//' . $slug;
                $part = get_block_template($id, 'wp_template_part');
                $url  = admin_url('site-editor.php?p=' . rawurlencode('/wp_template_part/' . $id) . '&canvas=edit');
                foreach (parse_blocks($part instanceof \WP_Block_Template ? (string) $part->content : '') as $block) {
                    $attrs = (array) ($block['attrs'] ?? []);
                    $rows  = array_merge($rows, match ((string) ($block['blockName'] ?? '')) {
                        'mizzey/site-header'        => self::header($attrs, $url),
                        'mizzey/announcement-strip' => self::strip($attrs, $url),
                        'mizzey/site-footer'        => self::footer($attrs, $url),
                        default                     => [],
                    });
                }
            }

            return $rows;
        });
    }

    /** @return list<array{item:string,what:string,language:string,url:string}> */
    private static function header(array $attrs, string $url): array
    {
        $menu = (int) ($attrs['menu'] ?? 0);
        if ($menu <= 0) {
            $named = get_posts(['post_type' => 'wp_navigation', 'post_status' => 'publish', 'name' => HeaderMenu::SLUG, 'numberposts' => 1, 'suppress_filters' => true]);
            $menu  = isset($named[0]) ? (int) $named[0]->ID : 0;
        }
        $rows = $menu > 0 ? self::menu(__('Header menu', 'mizzey-site'), ['en' => self::translation($menu, 'wp_navigation', 'en'), 'ar' => self::translation($menu, 'wp_navigation', 'ar')], $url) : [];
        $help = url_to_postid((string) ($attrs['helpUrl'] ?? ''));
        foreach ($help > 0 ? self::LANGUAGES : [] as $language) {
            if (! self::post(self::translation($help, (string) get_post_type($help), $language), (string) get_post_type($help))) {
                $rows[] = self::row(__('Header', 'mizzey-site'), __('the page Help leads to', 'mizzey-site'), $language, $url);
            }
        }

        return $rows;
    }

    /** @return list<array{item:string,what:string,language:string,url:string}> */
    private static function strip(array $attrs, string $url): array
    {
        $fields = ['text' => __('words', 'mizzey-site'), 'label' => __('link words', 'mizzey-site'), 'url' => __('link address', 'mizzey-site')];
        $list   = static fn (string $l): array => array_values(array_filter((array) ($attrs['messages'][$l] ?? []), static fn ($m): bool => is_array($m) && self::plain($m['text'] ?? '') !== ''));
        $all    = ['en' => $list('en'), 'ar' => $list('ar')];
        $rows   = [];
        for ($i = 0; $i < max(count($all['en']), count($all['ar'])); $i++) {
            /* translators: %d: the message's number. */
            $item = sprintf(__('Strip, message %d', 'mizzey-site'), $i + 1);
            foreach (self::LANGUAGES as $language) {
                $mine   = $all[$language][$i] ?? null;
                $theirs = $all[self::other($language)][$i] ?? null;
                if ($mine === null) {
                    $rows[] = self::row($item, __('the message', 'mizzey-site'), $language, $url);
                    continue;
                }
                foreach ($theirs === null ? [] : $fields as $key => $name) {
                    if (self::plain($mine[$key] ?? '') === '' && self::plain($theirs[$key] ?? '') !== '') {
                        $rows[] = self::row($item, $name, $language, $url);
                    }
                }
            }
        }

        return $rows;
    }

    /** @return list<array{item:string,what:string,language:string,url:string}> */
    private static function footer(array $attrs, string $url): array
    {
        $sets = [];
        foreach (array_values((array) ($attrs['columns'] ?? [])) as $i => $column) {
            /* translators: %d: the column's number. */
            $sets[] = [sprintf(__('Footer, column %d', 'mizzey-site'), $i + 1), (array) ($column['menus'] ?? [])];
        }
        $sets[] = [__('Footer, customer care', 'mizzey-site'), (array) ($attrs['care'] ?? [])];
        $rows   = [];
        foreach ($sets as [$item, $menus]) {
            // As the footer itself reads them: a language's own menu, or the main language's followed to its translation.
            $main = (string) apply_filters('wpml_default_language', null) ?: 'en';
            $ids  = [];
            foreach (self::LANGUAGES as $language) {
                $ids[$language] = (int) ($menus[$language] ?? 0) ?: ((int) ($menus[$main] ?? 0) > 0 ? self::translation((int) $menus[$main], 'wp_navigation', $language) : 0);
            }
            $rows = array_merge($rows, self::menu($item, $ids, $url));
        }
        foreach (self::LANGUAGES as $language) {
            if (self::plain($attrs['legal'][$language] ?? '') === '' && self::plain($attrs['legal'][self::other($language)] ?? '') !== '') {
                $rows[] = self::row(__('Footer', 'mizzey-site'), __('the legal line', 'mizzey-site'), $language, $url);
            }
        }

        return $rows;
    }

    /**
     * A menu in both languages: one that is not there, and the links one has and the other does not.
     *
     * @param array<string,int> $ids
     * @return list<array{item:string,what:string,language:string,url:string}>
     */
    private static function menu(string $item, array $ids, string $partUrl): array
    {
        $posts = array_map(static fn (int $id): ?\WP_Post => self::post($id, 'wp_navigation'), $ids);
        if (array_filter($posts) === []) {
            return [];
        }
        $rows = [];
        foreach (self::LANGUAGES as $language) {
            $other = self::other($language);
            if (! $posts[$language]) {
                $rows[] = self::row($item, sprintf(
                    /* translators: %s: a menu's title. */
                    __('the menu: "%s" has no version in this language, so the links do not show', 'mizzey-site'),
                    self::plain($posts[$other]->post_title),
                ), $language, $partUrl);
            }
        }
        if ($rows !== []) {
            return $rows;
        }
        $links = array_map(static fn (\WP_Post $p): array => self::links(parse_blocks($p->post_content)), $posts);
        foreach (self::LANGUAGES as $language) {
            $url = self::editMenu((int) $posts[$language]->ID, $language);
            foreach ($links[$language] as $link) {
                if ($link['label'] === '' || $link['url'] === '') {
                    $rows[] = self::row($item, $link['label'] === '' ? __('the words of a link', 'mizzey-site') : sprintf(
                        /* translators: %s: a link's words. */
                        __('the address of the link "%s"', 'mizzey-site'),
                        $link['label'],
                    ), $language, $url);
                }
                $of = $link['id'] > 0 ? self::languageOf($link) : '';
                if ($of !== '' && $of !== $language) {
                    /* translators: %s: a link's words. */
                    $rows[] = self::row($item, sprintf(__('the link "%s" leads to the page in the other language', 'mizzey-site'), $link['label']), $language, $url);
                }
            }
            foreach (self::unmatched($links[self::other($language)], $links[$language], $language) as $link) {
                /* translators: %s: a link's words in the other language. */
                $rows[] = self::row($item, sprintf(__('the link "%s"', 'mizzey-site'), $link['label']), $language, $url);
            }
        }

        return $rows;
    }

    public static function editMenu(int $id, string $language): string
    {
        return admin_url('site-editor.php?p=' . rawurlencode('/wp_navigation/' . $id) . '&canvas=edit&lang=' . $language);
    }

    /** @return list<array{label:string,url:string,id:int,kind:string,type:string}> */
    private static function links(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $block) {
            if (in_array($block['blockName'] ?? '', self::LINKS, true)) {
                $a     = (array) ($block['attrs'] ?? []);
                $out[] = ['label' => self::plain($a['label'] ?? ''), 'url' => trim((string) ($a['url'] ?? '')), 'id' => (int) ($a['id'] ?? 0), 'kind' => (string) ($a['kind'] ?? ''), 'type' => (string) ($a['type'] ?? '')];
            }
            $out = array_merge($out, self::links((array) ($block['innerBlocks'] ?? [])));
        }

        return $out;
    }

    /** The kind of record a link leads to, as WPML names it, or ''. */
    private static function type(array $link): string
    {
        if ($link['kind'] === 'taxonomy') {
            $term = get_term($link['id']);

            return $term instanceof \WP_Term ? $term->taxonomy : '';
        }

        return $link['kind'] === 'post-type' ? (string) get_post_type($link['id']) : '';
    }

    private static function languageOf(array $link): string
    {
        $type = self::type($link);
        if ($type === '') {
            return '';
        }
        $element = $link['id'];
        if ($link['kind'] === 'taxonomy') {
            $term    = get_term($link['id']);
            $element = $term instanceof \WP_Term ? (int) $term->term_taxonomy_id : 0;
        }

        return (string) apply_filters('wpml_element_language_code', null, ['element_id' => $element, 'element_type' => $type]);
    }

    /**
     * The links of one language with no counterpart in the other. A link to a page, a product or a category is matched
     * by what it leads to; the rest pair off in order, as nothing ties a typed address to its translation.
     *
     * @return list<array{label:string,url:string,id:int,kind:string,type:string}>
     */
    private static function unmatched(array $from, array $to, string $language): array
    {
        $path  = static fn (string $u): string => untrailingslashit(rawurldecode((string) wp_parse_url($u, PHP_URL_PATH)));
        $left  = ['typed' => [], 'record' => []];
        $taken = [];
        foreach ($from as $link) {
            $type = $link['id'] > 0 ? self::type($link) : '';
            $want = $type !== '' ? self::translation($link['id'], $type, $language) : 0;
            $href = '';
            if ($want > 0) {
                $href = $link['kind'] === 'taxonomy' ? get_term_link($want, $type) : get_permalink($want);
                $href = is_string($href) ? $path($href) : '';
            }
            $hit = null;
            foreach ($to as $i => $candidate) {
                if (! isset($taken[$i]) && $want > 0 && (($candidate['id'] === $want && $candidate['kind'] === $link['kind']) || ($href !== '' && $path($candidate['url']) === $href))) {
                    $hit = $i;
                    break;
                }
            }
            if ($hit === null) {
                $left[$want > 0 ? 'record' : 'typed'][] = $link;
            } else {
                $taken[$hit] = true;
            }
        }
        // What is over pairs off with what is over on the other side, typed addresses first; the rest has no counterpart.
        $over = count(array_diff_key($to, $taken));

        return array_values(array_filter(array_slice(array_merge($left['typed'], $left['record']), $over), static fn (array $l): bool => $l['label'] !== ''));
    }

    // ---- The home page -----------------------------------------------------------------------------------------------

    /** @return list<array{item:string,what:string,language:string,url:string}> */
    public static function home(): array
    {
        return self::everywhere(static function (): array {
            $front = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
            if ($front <= 0) {
                return [];
            }
            $name  = __('Home page', 'mizzey-site');
            $group = (int) apply_filters('wpml_element_trid', null, $front, 'post_page');
            $ids   = self::groups('post_page', [$group])[$group] ?? [];
            $posts = [];
            foreach (self::LANGUAGES as $language) {
                $posts[$language] = self::post($ids[$language] ?? 0, 'page');
            }
            foreach (self::LANGUAGES as $language) {
                if (! $posts[$language]) {
                    $draft = (int) ($ids[$language] ?? 0);

                    return [self::row($name, $draft > 0 ? __('the page: it is not published', 'mizzey-site') : __('the page', 'mizzey-site'), $language, $draft > 0 ? self::editPost($draft, $language) : self::newPost('page', $group, $language))];
                }
            }

            return self::sections($posts, $name);
        });
    }

    /**
     * Two pages of sections: each section paired with the same one of its kind, in order.
     *
     * @param array<string,\WP_Post> $posts
     * @return list<array{item:string,what:string,language:string,url:string}>
     */
    private static function sections(array $posts, string $name): array
    {
        $lists = array_map(static function (\WP_Post $post): array {
            $list = [];
            foreach (parse_blocks($post->post_content) as $block) {
                if (in_array($block['blockName'] ?? '', SectionLibrary::names(), true) && ($block['attrs'][SectionLibrary::VISIBLE] ?? true) !== false) {
                    $list[$block['blockName']][] = (array) ($block['attrs'] ?? []);
                }
            }

            return $list;
        }, $posts);
        $rows = [];
        foreach (SectionPages::words() as $type => $fields) {
            $title = (string) (\WP_Block_Type_Registry::get_instance()->get_registered($type)->title ?? $type);
            $n     = max(count($lists['en'][$type] ?? []), count($lists['ar'][$type] ?? []));
            for ($i = 0; $i < $n; $i++) {
                $item = implode(', ', [$name, $n > 1 ? implode(' ', [$title, (string) ($i + 1)]) : $title]);
                foreach (self::LANGUAGES as $language) {
                    $mine   = $lists[$language][$type][$i] ?? null;
                    $theirs = $lists[self::other($language)][$type][$i] ?? null;
                    $url    = self::editPost((int) $posts[$language]->ID, $language);
                    if ($mine === null) {
                        $rows[] = self::row($item, __('the section', 'mizzey-site'), $language, $url);
                        continue;
                    }
                    foreach ($theirs === null ? [] : $fields as $path => $label) {
                        foreach (self::values($theirs, $path) as $at => $value) {
                            if ($value === '' || (self::values($mine, $path)[$at] ?? '') !== '') {
                                continue;
                            }
                            /* translators: 1: the slide's or the item's number, 2: which words. */
                            $rows[] = self::row($item, $at > 0 ? sprintf(__('number %1$d: %2$s', 'mizzey-site'), $at, $label) : $label, $language, $url);
                        }
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * A block's value at a path, or one for each entry of a list, from 1; 0 for a value of the block itself.
     *
     * @return array<int,string>
     */
    private static function values(array $attrs, string $path): array
    {
        $parts = explode('.*.', $path);
        if (count($parts) === 1) {
            return [0 => self::plain($attrs[$path] ?? '')];
        }
        $out = [];
        foreach (array_values((array) ($attrs[$parts[0]] ?? [])) as $i => $entry) {
            $out[$i + 1] = self::plain(is_array($entry) ? str_replace('<br>', ' ', (string) ($entry[$parts[1]] ?? '')) : '');
        }

        return $out;
    }

    private static function editPost(int $id, string $language): string
    {
        return admin_url('post.php?post=' . $id . '&action=edit&lang=' . $language);
    }

    private static function newPost(string $type, int $group, string $language): string
    {
        return admin_url('post-new.php?post_type=' . $type . '&trid=' . $group . '&lang=' . $language . '&source_lang=' . self::other($language));
    }

    // ---- Categories, brands and collections --------------------------------------------------------------------------

    /**
     * @param int|null $only One term (of either language); null for all.
     * @return list<array{item:string,what:string,language:string,url:string}>
     */
    public static function terms(string $taxonomy, ?int $only = null): array
    {
        if (! taxonomy_exists($taxonomy) || ! apply_filters('wpml_is_translated_taxonomy', false, $taxonomy)) {
            return [];
        }

        return self::everywhere(static function () use ($taxonomy, $only): array {
            $one = $only !== null ? get_term($only, $taxonomy) : null;
            if ($only !== null && ! $one instanceof \WP_Term) {
                return [];
            }
            $groups = self::groups('tax_' . $taxonomy, $one ? [(int) apply_filters('wpml_element_trid', null, (int) $one->term_taxonomy_id, 'tax_' . $taxonomy)] : null);
            $ids    = array_merge([], ...array_map('array_values', array_values($groups)));
            $found  = [];
            foreach ($one && $ids === [] ? [] : (array) get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'suppress_filters' => true] + ($one ? ['term_taxonomy_id' => $ids] : [])) as $term) {
                if ($term instanceof \WP_Term) {
                    $found[(int) $term->term_taxonomy_id] = $term;
                }
            }
            $default = $taxonomy === 'product_cat' ? (int) get_option('default_product_cat', 0) : 0;
            $rows    = [];
            foreach ($groups as $group => $records) {
                $pair = [];
                foreach (self::LANGUAGES as $language) {
                    $pair[$language] = $found[$records[$language] ?? 0] ?? null;
                }
                // WooCommerce's own "Uncategorised" is never shown to a visitor.
                if (array_filter($pair) !== [] && ! in_array($default, array_map(static fn ($t): int => $t ? $t->term_id : -1, $pair), true)) {
                    $rows = array_merge($rows, self::term($taxonomy, $group, $pair));
                }
            }

            return $rows;
        });
    }

    /**
     * @param array<string,?\WP_Term> $pair
     * @return list<array{item:string,what:string,language:string,url:string}>
     */
    private static function term(string $taxonomy, int $group, array $pair): array
    {
        $rows = [];
        foreach (self::LANGUAGES as $language) {
            $mine   = $pair[$language];
            $theirs = $pair[self::other($language)];
            if (! $mine) {
                $add    = admin_url('edit-tags.php?taxonomy=' . $taxonomy . '&post_type=product&trid=' . $group . '&lang=' . $language . '&source_lang=' . self::other($language));
                $rows[] = self::row(self::plain($theirs->name), __('the name and everything on its page', 'mizzey-site'), $language, $add);
                continue;
            }
            if (! $theirs) {
                continue;
            }
            $url = admin_url('term.php?taxonomy=' . $taxonomy . '&post_type=product&tag_ID=' . $mine->term_id . '&lang=' . $language);
            if (self::plain($mine->description) === '' && self::plain($theirs->description) !== '') {
                $rows[] = self::row(self::plain($mine->name), __('the description', 'mizzey-site'), $language, $url);
            }
            // A brand's logo is read by the brand's name when it has no alternative text, so it is never missing.
            foreach ([TermContent::BANNER => __('the banner picture\'s alternative text', 'mizzey-site')] + ($taxonomy === Collections::TAXONOMY ? [TermContent::IMAGE => __('the collection picture\'s alternative text', 'mizzey-site')] : []) as $key => $label) {
                if (self::alt($pair, $key, $language) === '' && self::alt($pair, $key, self::other($language)) !== '') {
                    $rows[] = self::row(self::plain($mine->name), $label, $language, $url);
                }
            }
        }

        return $rows;
    }

    /**
     * The alternative text a term's picture has in a language: what is written beside it on that language's term, else
     * the term's own picture's, or the shared one's there.
     */
    private static function alt(array $pair, string $key, string $language): string
    {
        $field   = $key === TermContent::BANNER ? TermContent::BANNER_ALT : TermContent::IMAGE_ALT;
        $written = $pair[$language] ? self::plain(get_term_meta($pair[$language]->term_id, $field, true)) : '';
        $own    = $pair[$language] ? (int) get_term_meta($pair[$language]->term_id, $key, true) : 0;
        $main   = (string) apply_filters('wpml_default_language', null) ?: 'en';
        $shared = $own <= 0 && ! empty($pair[$main]) ? (int) get_term_meta($pair[$main]->term_id, $key, true) : 0;
        $id     = $own > 0 ? $own : ($language === $main ? $shared : ($shared > 0 ? self::translation($shared, 'attachment', $language) : 0));

        // What is written counts only while there is a picture to describe, its own or the shared one.
        if ($own <= 0 && $shared <= 0) {
            return '';
        }

        return $written !== '' ? $written : ($id > 0 ? self::plain(get_post_meta($id, '_wp_attachment_image_alt', true)) : '');
    }

    // ---- Promotional banners -----------------------------------------------------------------------------------------

    /**
     * @param int|null $only One banner (of either language); null for all.
     * @return list<array{item:string,what:string,language:string,url:string}>
     */
    public static function promos(?int $only = null): array
    {
        return self::everywhere(static function () use ($only): array {
            $rows   = [];
            $groups = self::groups('post_' . Promotions::TYPE, $only === null ? null : [(int) apply_filters('wpml_element_trid', null, $only, 'post_' . Promotions::TYPE)]);
            _prime_post_caches(array_merge([], ...array_map('array_values', array_values($groups))), false, false);
            foreach ($groups as $group => $ids) {
                foreach (self::LANGUAGES as $language) {
                    $mine   = get_post($ids[$language] ?? 0);
                    $theirs = self::post($ids[self::other($language)] ?? 0, Promotions::TYPE);
                    if (! $theirs || ($ids[$language] ?? 0) === 0 && ! self::post($theirs->ID, Promotions::TYPE)) {
                        continue;
                    }
                    $name = self::plain($theirs->post_title);
                    if (empty($ids[$language]) || ! $mine instanceof \WP_Post || $mine->post_status === 'trash') {
                        $rows[] = self::row($name, __('the banner', 'mizzey-site'), $language, self::newPost(Promotions::TYPE, $group, $language));
                    } elseif ($mine->post_status !== 'publish') {
                        $rows[] = self::row($name, __('the banner: it is not published', 'mizzey-site'), $language, self::editPost($mine->ID, $language));
                    } else {
                        $strips = array_map([PromoStrip::class, 'only'], [$mine->post_content, $theirs->post_content]);
                        if ($strips[0] !== null && $strips[1] !== null) {
                            foreach (self::stripWords() as $key => $what) {
                                if (self::plain($strips[0][$key] ?? '') === '' && self::plain($strips[1][$key] ?? '') !== '') {
                                    $rows[] = self::row($name, $what, $language, self::editPost($mine->ID, $language));
                                }
                            }
                            continue;
                        }
                        $mark = static fn (\WP_Post $p): string => self::plain($p->post_content) . (str_contains($p->post_content, '<img') || has_block(PromoStrip::BLOCK, $p) ? '*' : '');
                        if ($mark($mine) === '' && $mark($theirs) !== '') {
                            $rows[] = self::row($name, __('what the banner says', 'mizzey-site'), $language, self::editPost($mine->ID, $language));
                        }
                    }
                }
            }

            return $rows;
        });
    }

    /** The words of the promotional strip (PromoStrip::WORDS), as staff know them. @return array<string,string> */
    private static function stripWords(): array
    {
        return array_combine(PromoStrip::WORDS, [
            __('the title', 'mizzey-site'),
            __('the line', 'mizzey-site'),
            __('the button words', 'mizzey-site'),
            __('the button address', 'mizzey-site'),
            __('the picture\'s alternative text', 'mizzey-site'),
        ]);
    }

    // ---- The store settings ------------------------------------------------------------------------------------------

    /**
     * The settings written in both languages, the pages they lead to, and each delivery method's estimate.
     *
     * @param string $tab One tab of WooCommerce's settings; '' for all.
     * @return list<array{item:string,what:string,language:string,url:string}>
     */
    public static function settings(string $tab = ''): array
    {
        return self::everywhere(static function () use ($tab): array {
            $general = admin_url('admin.php?page=wc-settings&tab=general');
            $product = admin_url('admin.php?page=wc-settings&tab=products&section=' . ProductPage::SECTION);
            $contact = __('Store contact', 'mizzey-site');
            $page    = __('Product page', 'mizzey-site');
            $pairs   = [
                ['general', ContactLinks::MESSAGE, $contact, __('the WhatsApp greeting', 'mizzey-site'), $general],
                ['products', ProductPage::RETURNS, $page, __('the returns summary', 'mizzey-site'), $product],
                ['products', ProductPage::AUTHENTIC, $page, __('the authenticity statement', 'mizzey-site'), $product],
            ];
            $rows = [];
            foreach ($pairs as [$of, $option, $item, $what, $url]) {
                foreach ($tab === '' || $tab === $of ? self::LANGUAGES : [] as $language) {
                    if (self::plain(get_option($option . $language, '')) === '' && self::plain(get_option($option . self::other($language), '')) !== '') {
                        $rows[] = self::row($item, $what, $language, $url);
                    }
                }
            }
            $pages = [ProductPage::RETURNS_PAGE => __('the return policy page', 'mizzey-site'), ProductPage::AUTHENTIC_PAGE => __('the authenticity page', 'mizzey-site')];
            foreach ($tab === '' || $tab === 'products' ? $pages : [] as $option => $what) {
                $id = (int) get_option($option, 0);
                $here = array_filter(self::LANGUAGES, static fn (string $l): bool => $id > 0 && self::post(self::translation($id, 'page', $l), 'page') !== null);
                foreach ($here !== [] ? array_diff(self::LANGUAGES, $here) : [] as $language) {
                    $record = self::translation($id, 'page', $language);
                    $rows[] = self::row($page, $what, $language, $record > 0 ? self::editPost($record, $language) : self::newPost('page', (int) apply_filters('wpml_element_trid', null, $id, 'post_page'), $language));
                }
            }
            foreach ($tab === '' && class_exists(\WC_Shipping_Zones::class) ? \WC_Shipping_Zones::get_zones() : [] as $zone) {
                foreach ((array) $zone['shipping_methods'] as $method) {
                    foreach (self::LANGUAGES as $language) {
                        if (self::plain($method->get_option('mizzey_estimate_' . $language, '')) === '' && self::plain($method->get_option('mizzey_estimate_' . self::other($language), '')) !== '') {
                            $rows[] = self::row($zone['zone_name'] . ', ' . self::plain($method->get_title()), __('the delivery estimate', 'mizzey-site'), $language, admin_url('admin.php?page=wc-settings&tab=shipping&zone_id=' . (int) $zone['id']));
                        }
                    }
                }
            }

            return $rows;
        });
    }
}
