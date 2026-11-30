<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Collections;
use MizzeySite\Performance\PageCache;
use MizzeySite\Seo\SeoFields;
use MizzeySite\Shipping\DeliveryDates;
use MizzeySite\StoreWords\StoreWords;
use MizzeySite\StoreWords\StoreWordsScreen;

/**
 * "Preview" on the screens WordPress has no preview for (SSC-13, US-22-10): a category, a brand, a collection, the
 * product page's settings, the store contact and the store words. The button sits beside the screen's own save button
 * and opens the page in a new tab with what is in the form, in both languages, for the person who pressed it.
 *
 * What the form would save is found by running the screen's own saving code with every write held back and noted
 * (`hold()`), so a preview cleans and refuses exactly what a save does. It is kept for one hour in a record of that
 * person and that screen, under a secret that is in the address; a newer preview of the same screen replaces it. The
 * page reads it through WordPress's own filters, on that one request. Nothing is saved, no other visitor gets any of it,
 * and the page is never kept, by the page cache, a CDN or a browser, nor indexed.
 *
 * Register ids: SSC-13. See specs/066-stage-2-shop-front, "Preview".
 */
final class Preview
{
    public const PARAM  = 'mizzey_preview';
    public const ACTION = 'mizzey_preview';
    public const NONCE  = 'mizzey_preview_nonce';
    public const KEPT   = HOUR_IN_SECONDS;

    /** @var array{options:array<string,mixed>,term:array<int,array<string,mixed>>,post:array<int,array<string,mixed>>}|null What is held back. */
    private static ?array $held = null;
    /** @var array<string,mixed>|null The record this request shows. */
    private static ?array $shown = null;

    public static function register(): void
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'post']);
        add_action('admin_footer', [self::class, 'buttons']);
        // Before any block, taxonomy or menu is named, so the staff's words reach them too.
        add_action('init', [self::class, 'start'], 0);
    }

    /** Whether this request shows a preview. */
    public static function active(): bool
    {
        return self::$shown !== null;
    }

    /** Whether a screen's saving code is running with its writes held back. */
    public static function holding(): bool
    {
        return self::$held !== null;
    }

    /* ---- The button ------------------------------------------------------------------------------------------------- */

    /** The button of a screen's form: it sends the form here, in a new tab. */
    public static function button(string $subject, string $form, string $after): string
    {
        $to = add_query_arg(['of' => $subject, self::NONCE => wp_create_nonce(self::ACTION . $subject)], admin_url('admin-post.php'));

        return sprintf(
            '<button type="submit" class="button hide-if-no-js" form="%s" name="action" value="%s" formaction="%s" formtarget="_blank" formnovalidate data-mizzey-preview data-after="%s">%s</button>',
            esc_attr($form),
            esc_attr(self::ACTION),
            esc_url($to),
            esc_attr($after),
            $subject === 'contact' ? esc_html__('Preview the store contact', 'mizzey-site') : esc_html__('Preview', 'mizzey-site'),
        );
    }

    /** Printed after the screen's form, so Enter in a field still saves, and moved beside the save button by the script. */
    public static function buttons(): void
    {
        $screen = get_current_screen();
        if (! $screen instanceof \WP_Screen) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- which screen this is; nothing changes.
        $tab     = sanitize_key((string) ($_GET['tab'] ?? 'general'));
        $section = sanitize_key((string) ($_GET['section'] ?? ''));
        $term    = absint($_GET['tag_ID'] ?? 0);
        // phpcs:enable
        $button = '';
        if ($screen->base === 'term' && self::may("term-{$term}")) {
            $button = self::button("term-{$term}", 'edittag', '#edittag [type=submit]');
        } elseif (str_ends_with($screen->id, '_page_wc-settings') && current_user_can('manage_woocommerce')) {
            $subject = $tab === 'products' && $section === ProductPage::SECTION ? 'product-page' : ($tab === 'general' && $section === '' ? 'contact' : '');
            $button  = $subject !== '' ? self::button($subject, 'mainform', '.woocommerce-save-button') : '';
        } elseif (str_ends_with($screen->id, '_page_' . StoreWordsScreen::PAGE) && current_user_can(StoreWordsScreen::CAP)) {
            $button = self::button('words', StoreWordsScreen::FORM, '#submit');
        }
        if ($button === '') {
            return;
        }
        echo $button; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in button().
        wp_print_inline_script_tag((string) file_get_contents(dirname(__DIR__, 2) . '/assets/admin-preview.js')); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the plugin's own file.
    }

    /** Whether the current person may preview a screen: the capability that screen asks for. */
    private static function may(string $subject): bool
    {
        if (preg_match('/^term-(\d+)$/', $subject, $m) === 1) {
            $term = get_term((int) $m[1]);

            return $term instanceof \WP_Term && in_array($term->taxonomy, TermContent::TAXONOMIES, true) && current_user_can('edit_term', $term->term_id);
        }

        return in_array($subject, ['product-page', 'contact', 'words'], true) && current_user_can('manage_woocommerce');
    }

    /* ---- Keeping what the form holds -------------------------------------------------------------------------------- */

    public static function post(): void
    {
        $subject = isset($_GET['of']) && is_string($_GET['of']) ? sanitize_key($_GET['of']) : '';
        $nonce   = isset($_GET[self::NONCE]) && is_string($_GET[self::NONCE]) ? sanitize_text_field(wp_unslash($_GET[self::NONCE])) : '';
        if (! self::may($subject) || ! wp_verify_nonce($nonce, self::ACTION . $subject)) {
            self::say(403, __('You cannot preview this. Reload the screen and try again.', 'mizzey-site'));
        }
        nocache_headers();
        [$url, $problems] = self::keep($subject);
        if ($problems !== []) {
            self::refuse($problems);
        }
        wp_safe_redirect($url);
        exit;
    }

    /**
     * What the screen refuses, in place of a preview.
     *
     * @param list<string> $problems
     */
    public static function refuse(array $problems): never
    {
        self::say(400, __('There is no preview yet', 'mizzey-site'), [...$problems, __('Nothing was saved. Correct it in the other tab and press Preview again.', 'mizzey-site')]);
    }

    /**
     * Keeps a preview of the posted form, or says why not.
     *
     * @return array{0:string,1:list<string>} The address that shows it, and what the screen refuses.
     */
    public static function keep(string $subject): array
    {
        [$record, $problems] = match (true) {
            str_starts_with($subject, 'term-') => self::term((int) substr($subject, 5)),
            $subject === 'words'               => self::words(),
            default                            => self::settings($subject),
        };
        if ($problems !== []) {
            return ['', $problems];
        }
        $secret = bin2hex(random_bytes(16));
        $links  = array_map(static fn (array $link): array => [add_query_arg(self::PARAM, "{$subject}.{$secret}", $link['url']), $link['page'], $link['language']], $record['links']);
        $back   = (string) wp_get_raw_referer();
        set_transient(self::name(get_current_user_id(), $subject), ['secret' => wp_hash($secret), 'links' => $links, 'back' => str_starts_with($back, admin_url()) ? esc_url_raw($back) : admin_url(), 'said' => [__('Preview', 'mizzey-site'), __('Only you see this, for one hour. Nothing is saved.', 'mizzey-site'), __('Back to editing', 'mizzey-site')]] + $record, self::KEPT);

        return [$links[0][0], []];
    }

    private static function name(int $user, string $subject): string
    {
        return "mizzey_preview_{$user}_{$subject}";
    }

    /**
     * Runs a screen's saving code with its writes held back, and returns what it would have written.
     *
     * @return array{options:array<string,mixed>,term:array<int,array<string,mixed>>,post:array<int,array<string,mixed>>}
     */
    private static function hold(callable $save): array
    {
        self::$held = ['options' => [], 'term' => [], 'post' => []];
        $filters    = [];
        foreach (['term', 'post'] as $type) {
            $write = static function ($check, $id, $key, $value = null) use ($type): bool {
                self::$held[$type][(int) $id][(string) $key] = $value;

                return true;
            };
            $filters["update_{$type}_metadata"] = $write;
            $filters["add_{$type}_metadata"]    = $write;
            $filters["delete_{$type}_metadata"] = static function ($check, $id, $key) use ($type): bool {
                self::$held[$type][(int) $id][(string) $key] = null;

                return true;
            };
        }
        $filters['pre_update_option'] = static function ($value, $name, $old) {
            if (str_contains((string) $name, '_transient_')) {
                return $value;
            }
            self::$held['options'][(string) $name] = $value;

            return $old; // As it is kept: WordPress then writes nothing.
        };
        $filters['pre_option'] = static fn ($value, $name) => self::$held['options'][(string) $name] ?? $value;
        foreach ($filters as $hook => $filter) {
            add_filter($hook, $filter, PHP_INT_MAX, 4);
        }
        try {
            $save();

            return self::$held;
        } finally {
            foreach ($filters as $hook => $filter) {
                remove_filter($hook, $filter, PHP_INT_MAX);
            }
            self::$held = null;
        }
    }

    /** @return array{0:array<string,mixed>,1:list<string>} */
    private static function term(int $id): array
    {
        $term = get_term($id);
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- checked in post(); cleaned as WordPress cleans a term.
        $posted = array_filter(array_intersect_key($_POST, array_flip(['name', 'slug', 'description'])), 'is_string');
        $parent = isset($_POST['parent']) ? max(0, (int) $_POST['parent']) : (int) $term->parent;
        $image  = isset($_POST['product_cat_thumbnail_id']) && $term->taxonomy !== Collections::TAXONOMY ? absint($_POST['product_cat_thumbnail_id']) : null;
        // phpcs:enable
        $clean    = wp_unslash(sanitize_term($posted + ['name' => wp_slash($term->name), 'description' => wp_slash($term->description)], $term->taxonomy, 'db'));
        $problems = [];
        if (trim((string) $clean['name']) === '') {
            $problems[] = __('A name is required for this term.'); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own message.
        }
        $slug = (string) ($clean['slug'] ?? '');
        $same = $slug !== '' && $slug !== $term->slug ? get_term_by('slug', $slug, $term->taxonomy) : false;
        if ($same instanceof \WP_Term && $same->term_id !== $term->term_id && $parent === (int) $term->parent) {
            $problems[] = sprintf(__('The slug &#8220;%s&#8221; is already in use by another term.'), $slug); // phpcs:ignore WordPress.WP.I18n -- WordPress's own message.
        }
        if ($parent > 0 && ($parent === $term->term_id || in_array($term->term_id, get_ancestors($parent, $term->taxonomy, 'taxonomy'), true))) {
            $parent = 0; // A term inside itself: WordPress saves it as a top one.
        }
        $held = self::hold(static function () use ($id, &$problems): void {
            TermContent::save($id);
            HomeSections::saveFields($id);
            SeoFields::saveTerm($id);
            ManualOrder::save($id);
            array_push($problems, ...TermContent::takeNotices());
        });
        if ($image !== null) {
            $held['term'][$id][TermContent::IMAGE] = $image > 0 ? $image : null;
        }

        return [[
            'fields' => [$id => ['name' => (string) $clean['name'], 'description' => (string) $clean['description'], 'parent' => $parent]],
            'term'   => $held['term'],
            'post'   => $held['post'],
            'links'  => self::termLinks($term),
        ], $problems];
    }

    /** @return array{0:array<string,mixed>,1:list<string>} */
    private static function settings(string $subject): array
    {
        // Only the fields the button is about: General holds many others.
        $fields = $subject === 'contact' ? ContactLinks::settings([]) : DeliveryDates::settings(ProductPage::settings([], ProductPage::SECTION), ProductPage::SECTION);
        $held   = self::hold(static function () use ($fields): void {
            \WC_Admin_Settings::save_fields($fields);
        });

        return [[
            'options' => array_intersect_key($held['options'], array_flip(array_column($fields, 'id'))),
            'links'   => [...($subject === 'contact' ? [] : self::productLinks()), ...self::homes()],
        ], DeliveryDates::takeRefused()];
    }

    /** @return array{0:array<string,mixed>,1:list<string>} */
    private static function words(): array
    {
        $refused = [];
        $held    = self::hold(static function () use (&$refused): void {
            $posted = wp_unslash($_POST); // phpcs:ignore WordPress.Security -- checked in post(); each text is judged in save().
            unset($posted['reset']);
            $refused = StoreWordsScreen::save($posted)['refused'];
        });
        $problems = [];
        foreach ($refused as $rows) {
            foreach ($rows as $forms) {
                foreach ($forms as [$text, $why]) {
                    $problems[] = "{$text}: {$why}";
                }
            }
        }

        return [['words' => $held['options'][StoreWords::OPTION] ?? StoreWords::kept(), 'links' => [...self::homes(), ...self::productLinks()]], $problems];
    }

    /* ---- The pages that show it --------------------------------------------------------------------------------------- */

    /**
     * A record's page in each language it has: its own language first.
     *
     * @return list<array{url:string,page:string,language:string}>
     */
    private static function pages(int $id, string $type, string $own, string $page, callable $address): array
    {
        $links   = [];
        $current = apply_filters('wpml_current_language', null);
        foreach ($own === 'ar' ? ['ar', 'en'] : ['en', 'ar'] as $language) {
            $there = $language === $own ? $id : (int) apply_filters('wpml_object_id', $id, $type, false, $language);
            if ($there <= 0) {
                continue;
            }
            $link = ['page' => $page, 'language' => self::languageName($language)]; // In the administration's language, not the page's.
            do_action('wpml_switch_language', $language);
            $url = (string) $address($there);
            do_action('wpml_switch_language', $current);
            if ($url !== '') {
                $links[] = ['url' => $url] + $link;
            }
        }

        return $links;
    }

    /** @return list<array{url:string,page:string,language:string}> */
    private static function termLinks(\WP_Term $term): array
    {
        $own = (string) apply_filters('wpml_element_language_code', null, ['element_id' => (int) $term->term_taxonomy_id, 'element_type' => $term->taxonomy]);

        return self::pages($term->term_id, $term->taxonomy, $own !== '' ? $own : 'en', '', static function (int $id) use ($term): string {
            $url = get_term_link($id, $term->taxonomy);

            return is_wp_error($url) ? '' : (string) $url;
        });
    }

    /** @return list<array{url:string,page:string,language:string}> The newest published product's page. */
    private static function productLinks(): array
    {
        $current = apply_filters('wpml_current_language', null);
        do_action('wpml_switch_language', 'en');
        $ids = wc_get_products(['status' => 'publish', 'visibility' => 'catalog', 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'suppress_filters' => false]);
        do_action('wpml_switch_language', $current);

        return $ids === [] ? [] : self::pages((int) $ids[0], 'product', 'en', __('Product page', 'mizzey-site'), static fn (int $id): string => get_post_status($id) === 'publish' ? (string) get_permalink($id) : '');
    }

    /** @return list<array{url:string,page:string,language:string}> */
    private static function homes(): array
    {
        $links   = [];
        $current = apply_filters('wpml_current_language', null);
        foreach (['en', 'ar'] as $language) {
            $link = ['page' => __('Home page', 'mizzey-site'), 'language' => self::languageName($language)];
            do_action('wpml_switch_language', $language);
            $links[] = ['url' => (string) apply_filters('wpml_home_url', home_url('/'))] + $link;
            do_action('wpml_switch_language', $current);
        }

        return $links;
    }

    private static function languageName(string $language): string
    {
        return $language === 'ar' ? __('Arabic', 'mizzey-site') : __('English', 'mizzey-site');
    }

    /* ---- Showing it ------------------------------------------------------------------------------------------------- */

    public static function start(): void
    {
        $token = isset($_GET[self::PARAM]) && is_string($_GET[self::PARAM]) ? wp_unslash($_GET[self::PARAM]) : ''; // phpcs:ignore WordPress.Security -- compared with a secret; nothing changes.
        if ($token === '' || is_admin() || ! in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            return;
        }
        self::unkept();
        [$subject, $secret] = array_pad(explode('.', $token, 2), 2, '');
        $subject            = sanitize_key($subject);
        $record             = is_user_logged_in() ? get_transient(self::name(get_current_user_id(), $subject)) : false;
        if (is_array($record) && hash_equals((string) ($record['secret'] ?? ''), wp_hash($secret))) {
            self::show($record);
            // Someone who may no longer open the screen sees none of it. Asked once the taxonomies exist.
            add_action('init', static function () use ($subject): void {
                self::may($subject) || self::ended();
            }, PHP_INT_MAX);

            return;
        }
        // Anyone but staff gets the page as every shopper does.
        if (current_user_can('edit_posts') || current_user_can('manage_woocommerce')) {
            self::ended();
        }
    }

    private static function ended(): never
    {
        self::say(403, __('This preview has ended. Open the screen again and press Preview.', 'mizzey-site'));
    }

    /**
     * A plain page that says why there is no preview. Not wp_die(): nothing went wrong, and its page would say so.
     *
     * @param list<string> $lines
     */
    private static function say(int $status, string $title, array $lines = []): never
    {
        status_header($status);
        nocache_headers();
        printf('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>%1$s</title><style>body{max-inline-size:40em;margin:10vh auto;padding-inline:16px;font:16px/1.5 system-ui,sans-serif}h1{font-size:24px}</style></head><body><h1>%1$s</h1>', esc_html($title));
        foreach ($lines as $line) {
            printf('<p dir="auto">%s</p>', esc_html($line));
        }
        echo '</body></html>';
        exit;
    }

    /** No cache keeps this answer, no search engine lists it, and its address is not passed on. */
    private static function unkept(): void
    {
        defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
        PageCache::doNotStore('preview');
        $send = static function (): void {
            $headers = ['Cache-Control' => 'no-store,private,max-age=0', 'CDN-Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex,nofollow', 'Referrer-Policy' => 'no-referrer'];
            foreach (headers_sent() ? [] : $headers as $name => $value) {
                header("{$name}: {$value}");
            }
        };
        $send();
        add_action('send_headers', $send, PHP_INT_MAX);
        add_action('template_redirect', $send, PHP_INT_MAX);
        add_filter('wp_robots', static fn (): array => ['noindex' => true, 'nofollow' => true], PHP_INT_MAX);
    }

    /** @param array<string,mixed> $record */
    private static function show(array $record): void
    {
        self::$shown = $record;
        foreach ((array) ($record['options'] ?? []) as $name => $value) {
            add_filter('pre_option_' . $name, static fn () => $value, PHP_INT_MAX);
        }
        if (isset($record['words'])) {
            StoreWords::use($record['words']);
        }
        add_filter('get_term_metadata', [self::class, 'meta'], PHP_INT_MAX, 4);
        add_filter('get_term', [self::class, 'fields'], PHP_INT_MAX);
        add_action('wp_body_open', [self::class, 'bar'], 0);
    }

    /**
     * @param mixed $value
     * @param mixed $id
     * @param mixed $key
     * @param mixed $single
     * @return mixed
     */
    public static function meta($value, $id, $key, $single)
    {
        $own = self::$shown['term'][(int) $id] ?? [];
        if (! array_key_exists((string) $key, $own)) {
            return $value;
        }
        if ($own[$key] === null) {
            return $single ? [''] : [];
        }

        return [$own[$key]];
    }

    /**
     * @param mixed $term
     * @return mixed
     */
    public static function fields($term)
    {
        foreach ($term instanceof \WP_Term ? self::$shown['fields'][$term->term_id] ?? [] : [] as $field => $value) {
            $term->{$field} = $value;
        }

        return $term;
    }

    /**
     * The positions a preview gives under a category's or collection's key: the product's place, 0 when it was taken out.
     *
     * @return array<int,int>
     */
    public static function positions(string $key): array
    {
        $places = [];
        foreach ((array) (self::$shown['post'] ?? []) as $id => $meta) {
            if (array_key_exists($key, $meta)) {
                $places[(int) $id] = (int) $meta[$key];
            }
        }

        return $places;
    }

    /** The bar over a page that is a preview: what it is, the other pages that show the same, and the way back. */
    public static function bar(): void
    {
        [$title, $line, $back] = (array) self::$shown['said']; // In the administration's language, as it was pressed there.
        $links                 = '';
        $group                 = '';
        $path                  = static fn (string $url): string => untrailingslashit((string) wp_parse_url($url, PHP_URL_PATH));
        $here                  = $path((string) ($_SERVER['REQUEST_URI'] ?? '')); // phpcs:ignore WordPress.Security -- compared only.
        foreach ((array) (self::$shown['links'] ?? []) as [$url, $page, $language]) {
            if ($page !== $group) {
                $links .= sprintf('<span class="mizzey-preview-bar__group">%s</span>', esc_html($page));
                $group  = $page;
            }
            $links .= sprintf(
                '<a class="mizzey-preview-bar__page" href="%s"%s aria-label="%s"><span class="mizzey-preview-bar__pill">%s</span></a>',
                esc_url($url),
                $path($url) === $here ? ' aria-current="page"' : '',
                esc_attr(trim("{$page} {$language}")),
                esc_html($language),
            );
        }
        // The tab with the form is still open with what was typed: this one closes, and the link is for when it is not.
        printf(
            '<style>%1$s</style><div class="mizzey-preview-bar" role="region" lang="en" dir="ltr" aria-label="%2$s"><p class="mizzey-preview-bar__words"><strong class="mizzey-preview-bar__title">%2$s</strong>%3$s</p><nav class="mizzey-preview-bar__pages" aria-label="%2$s">%4$s</nav><a class="mizzey-preview-bar__back" href="%5$s" onclick="%6$s">%7$s</a></div>',
            file_get_contents(dirname(__DIR__, 2) . '/assets/preview-bar.css'), // phpcs:ignore WordPress -- the plugin's own file.
            esc_attr($title),
            esc_html($line),
            $links, // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
            esc_url((string) self::$shown['back']),
            esc_attr('try { if (window.opener && !window.opener.closed) { event.preventDefault(); window.opener.focus(); window.close(); } } catch (e) {}'),
            esc_html($back),
        );
    }
}
