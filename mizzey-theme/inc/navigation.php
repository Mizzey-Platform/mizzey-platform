<?php

/**
 * In-place navigation (spec 071): a link between two pages of the site changes the content region without a page
 * load, while the persistent parts (the header, the tab bar, the mini cart) stay. The layer is the module in
 * assets/js/navigation/ (README.md there is its contract); this file has one responsibility, its configuration and
 * its enqueue, in two parts:
 *
 * - namespace InPlaceNavigation: the layer, named for itself and free of this site, so it can move into a shared
 *   package with the module unchanged. It prints one JSON configuration, filtered by `in_place_navigation_config`.
 * - namespace MizzeySite\Theme\Navigation: this site's values, given through that filter.
 *
 * Why our own router and not the core one (FR-012). The core Interactivity router renders a region as Interactivity
 * vdom and loads only the modules marked for client navigation: it does not run WooCommerce's classic scripts
 * (jQuery, add to cart), the plain modules of a page or a page's styles in the body, and does nothing for the focus,
 * the scroll, the transition or the page view. The router fetches the same page a browser loads, with the visitor's
 * cookies, on the same origin (FR-008): no endpoint is added and nothing private goes in an address.
 *
 * Register ids: see specs/071-in-place-navigation (FR-001 to FR-017).
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace InPlaceNavigation {

    const MODULE = 'in-place-navigation';

    // HTML navigation and the listing preview are same-origin readers, including when only one header is sent.
    add_action('template_redirect', static function (): void {
        if (! isset($_SERVER['HTTP_X_IN_PLACE_NAVIGATION']) && ! isset($_GET['mizzey_count'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $site = sanitize_key(wp_unslash((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        $origin = esc_url_raw(wp_unslash((string) ($_SERVER['HTTP_ORIGIN'] ?? '')));
        $authority = static function (string $url): array {
            $parts = wp_parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            return [$scheme, strtolower((string) ($parts['host'] ?? '')), (int) ($parts['port'] ?? ('https' === $scheme ? 443 : 80))];
        };
        if (! in_array($site, ['', 'none', 'same-origin'], true) || (isset($_SERVER['HTTP_ORIGIN']) && ('' === $origin || $authority($origin) !== $authority(home_url('/'))))) {
            nocache_headers();
            status_header(403);
            exit;
        }
    }, 0);

    /**
     * The configuration the module reads (README.md, "Configuration"), as `in_place_navigation_config` leaves it.
     *
     * @return array<string,mixed>
     */
    function config(): array
    {
        // The sign-in page's address may be private (CoreX's login protection moves it): it is named only to staff, who
        // have a link to it. Any other link to a .php file loads in full by itself (router.js).
        $paths = is_admin_bar_showing() ? [admin_url(), wp_login_url(), site_url('wp-login.php')] : [admin_url()];
        $paths = array_map(static fn(string $url): string => (string) wp_parse_url($url, PHP_URL_PATH), $paths);

        $config = [
            'region'      => 'main',
            'persist'     => 'header',
            'sync'        => '',
            'links'       => '',
            'head'        => 'meta[name="description"],meta[name="robots"],meta[property^="og:"],meta[name^="twitter:"],link[rel="canonical"],link[rel="alternate"][hreflang],link[rel="prev"],link[rel="next"],link[rel="shortlink"]',
            'pressed'     => 'is-pressed',
            'hidden'      => 'screen-reader-text',
            'wait'        => 300,
            'timeout'     => 15000,
            'transition'  => [],
            'progress'    => ['class' => 'navigation-loading', 'fade' => [], 'style' => '', 'label' => '', 'types' => [], 'shapes' => []],
            'analytics'   => null,
            'fullLoad'    => [
                'paths'      => $paths,
                'params'     => ['_wpnonce', 'action', 'redirect_to', 'key'],
                'extensions' => ['pdf', 'zip', 'csv', 'xml', 'txt', 'jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg', 'mp4', 'webm'],
                'attributes' => ['download', 'hreflang'],
                'languages'  => [],
            ],
            'prefetch'    => ['hover' => 65, 'concurrent' => 2, 'idle' => '', 'bytes' => 400000, 'exclude' => []],
            'cache'       => ['entries' => 10, 'ttl' => 300000, 'fresh' => 0, 'once' => 10000, 'private' => 'logged-in', 'clear' => []],
            'speculation' => ['eagerness' => 'moderate', 'exclude' => []],
            'modules'     => [],
        ];

        /**
         * The in-place navigation's configuration (README.md, "Configuration"): every key the module reads, for a
         * theme or an add-on to change. fullLoad is the one list of what always loads in full; modules (not printed)
         * names the script modules a page reached in place may load, which the import map must carry from the start.
         *
         * @param array<string,mixed> $config
         */
        $config = (array) apply_filters('in_place_navigation_config', $config);

        // The toolbar of a signed-in member of staff stays, and what belongs to the page shown (its Edit link) follows it.
        if (is_admin_bar_showing()) {
            $config['persist'] = implode(',', array_filter([(string) ($config['persist'] ?? ''), '#wpadminbar']));
            $config['sync']    = implode(',', array_filter([(string) ($config['sync'] ?? ''), '#wp-admin-bar-root-default', '#wp-admin-bar-top-secondary']));
        }

        // Speculation rules: never for a signed-in visitor, never into the pages that load in full by path.
        if (is_user_logged_in() || ! is_array($config['speculation'] ?? null)) {
            $config['speculation'] = null;
        } else {
            $exclude = array_map(
                static fn($path): string => (string) preg_replace('/\*.*$/', '', (string) $path),
                (array) apply_filters('wp_speculation_rules_href_exclude_paths', [], 'prefetch')
            );
            $config['speculation']['exclude'] = array_values(array_unique(array_filter(array_merge(
                (array) ($config['speculation']['exclude'] ?? []),
                (array) ($config['fullLoad']['paths'] ?? []),
                $exclude
            ))));
        }
        return $config;
    }

    /**
     * Whether this page changes in place. Not in the administration, a preview, an embed, a feed or the editor's canvas;
     * with the toolbar shown it does, and the toolbar follows the page (config()). A site adds its own pages through
     * `in_place_navigation_runs`.
     */
    function runs_here(): bool
    {
        $runs = ! (is_admin() || is_customize_preview() || is_embed() || is_feed());
        return (bool) apply_filters('in_place_navigation_runs', $runs);
    }

    /** Register one of the module's files as a script module, versioned by its time. */
    function module(string $id, string $file, array $deps): void
    {
        $path = get_theme_file_path('assets/js/navigation/' . $file);
        wp_register_script_module($id, get_theme_file_uri('assets/js/navigation/' . $file), $deps, is_file($path) ? (string) filemtime($path) : false);
    }

    add_action(
        'wp_enqueue_scripts',
        static function (): void {
            $static = static fn(string ...$ids): array => array_map(static fn(string $id): array => ['id' => $id, 'import' => 'static'], $ids);

            // The entry (the registry and the events) is on every page, so a page script registers wherever it is.
            module(MODULE . '/lifecycle', 'lifecycle.js', []);
            module(MODULE . '/events', 'events.js', []);
            module(MODULE, 'index.js', $static(MODULE . '/lifecycle', MODULE . '/events'));
            wp_enqueue_script_module(MODULE);
            if (! runs_here()) {
                return;
            }

            // The router where pages change in place; the swap, prefetch and the memory cache come after the page, on
            // idle, or at the first change (dynamic).
            module(MODULE . '/progress', 'progress.js', $static(MODULE, MODULE . '/events', MODULE . '/swap'));
            module(MODULE . '/swap', 'swap.js', $static(MODULE, MODULE . '/lifecycle', MODULE . '/events'));
            module(MODULE . '/cache', 'cache.js', $static(MODULE));
            module(MODULE . '/prefetch', 'prefetch.js', $static(MODULE, MODULE . '/cache'));
            module(MODULE . '/router', 'router.js', array_merge(
                $static('@wordpress/interactivity', MODULE, MODULE . '/events'),
                [['id' => MODULE . '/progress', 'import' => 'dynamic'], ['id' => MODULE . '/swap', 'import' => 'dynamic'], ['id' => MODULE . '/prefetch', 'import' => 'dynamic']],
                array_map(static fn($id): array => ['id' => (string) $id, 'import' => 'dynamic'], (array) (config()['modules'] ?? []))
            ));
            wp_enqueue_script_module(MODULE . '/router');
        },
        20
    );

    add_filter('script_module_data_' . MODULE, static fn(array $data): array => array_merge($data, array_diff_key(config(), ['modules' => true])));

    // Where pages change in place, the module writes the speculation rules (for the links that load in full only), so
    // core's rules, which would ask again for every page the module prefetches, stay off.
    add_filter('wp_speculation_rules_configuration', static fn($config) => runs_here() ? null : $config, 20);
}

namespace MizzeySite\Theme\Navigation {

    /**
     * This site's values for the layer (FR-006, FR-013): its regions, the parts the header follows the page in, its
     * loading look, and the one list of what always loads in full.
     *
     * - fullLoad.paths: the administration, the sign-in, the account pages, the cart and the checkout (with the
     *   payment step and the pages the payment provider sends a shopper back to).
     * - fullLoad.except: the account Wishlist (specs/069 FR-014), a page of lists that changes in place; private, so
     *   prefetch.exclude keeps it, and the storefront Wishlist page, from being asked for ahead (specs/071 FR-011).
     * - fullLoad.params: a language choice, a nonce, a cart action, a sign-out.
     * - fullLoad.languages: the addresses of another language load in full.
     */
    add_filter(
        'in_place_navigation_config',
        static function (array $config): array {
            $paths = [];
            if (function_exists('wc_get_page_permalink')) {
                foreach (['myaccount', 'cart', 'checkout'] as $page) {
                    $paths[] = (string) wp_parse_url(wc_get_page_permalink($page), PHP_URL_PATH);
                }
            }
            $except = function_exists('wc_get_account_endpoint_url') ? [(string) wp_parse_url(wc_get_account_endpoint_url('wishlist'), PHP_URL_PATH)] : [];
            // The storefront Wishlist page, in the language shown, is as private as the account's.
            $saved  = get_page_by_path('wishlist');
            $shown  = $saved ? (int) apply_filters('wpml_object_id', $saved->ID, 'page', true) : 0;
            $own    = $shown ? (string) wp_parse_url((string) get_permalink($shown), PHP_URL_PATH) : '';
            $languages = [];
            $active    = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);
            if (is_array($active)) {
                $languages = array_values(array_diff(array_map('strval', array_keys($active)), [(string) apply_filters('wpml_default_language', null)]));
            }

            $list               = $config['fullLoad'];
            $list['paths']      = array_values(array_unique(array_filter(array_merge($list['paths'], $paths), static fn(string $path): bool => '' !== $path && '/' !== $path)));
            $list['params']     = array_merge($list['params'], ['mizzey_language', 'lang', 'add-to-cart', 'wc-ajax', 'customer-logout', 'pay_for_order']);
            $list['languages']  = $languages;
            $list['except']     = array_values(array_filter($except, static fn(string $path): bool => '' !== $path && '/' !== $path));
            $motion             = static fn(string $name): string => '--mizzey-motion-' . $name;

            return array_merge($config, [
                'persist'    => '.wp-site-blocks>header',
                'sync'       => '.mizzey-tabbar__icon,.mizzey-tabbar__label,.mizzey-header__account,.mizzey-menu__account,.mizzey-count,.mizzey-header__cart-label',
                'links'      => 'a[href*="mizzey_language="]',
                'hidden'     => 'mizzey-visually-hidden',
                'analytics'  => 'mizzeyNavigationPageView',
                'transition' => [
                    'leave'       => $motion('duration-2'),
                    'leaveEasing' => $motion('easing-in'),
                    'enter'       => $motion('duration-6'),
                    'enterDelay'  => $motion('duration-1'),
                    'enterEasing' => $motion('easing-out'),
                    'rise'        => '--mizzey-space-2',
                ],
                'progress'   => array_merge(
                    ['class' => 'mizzey-nav', 'fade' => [$motion('duration-4'), $motion('duration-5')]],
                    \InPlaceNavigation\runs_here() ? loading_look() : []
                ),
                'fullLoad'   => $list,
                'prefetch'   => array_merge($config['prefetch'], ['idle' => 'a.mizzey-header__link,.mizzey-card__name>a', 'exclude' => array_values(array_unique(array_filter(array_merge($list['except'], [$own]), static fn(string $path): bool => '' !== $path && '/' !== $path)))]),
                'modules'    => array_merge((array) $config['modules'], named_modules()),
                'cache'      => array_merge($config['cache'], ['clear' => ['mizzey-wishlist-changed', 'mizzey-cart-changed', 'wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart', 'added_to_cart', 'removed_from_cart', 'wc_fragments_refreshed']]),
            ]);
        }
    );

    /**
     * The loading look's skeletons (assets/js/navigation/README.md, "The loading look"), printed only where pages change
     * in place: the page types and the parts of an address each is known by (a listing: a category, a tag, a brand, a
     * collection, the shop, a search; a product; the account and the wishlist), the shapes progress.js builds for each
     * type, drawn by assets/css/navigation.css, and the one word said while a page loads.
     *
     * @return array<string,mixed>
     */
    function loading_look(): array
    {
        $path  = static fn($url): string => is_string($url) && '' !== $url ? (string) wp_parse_url($url, PHP_URL_PATH) : '';
        $part  = static fn(string $slug): string => '' === trim($slug, '/') ? '' : '/' . trim($slug, '/') . '/';
        $slug  = static fn(string $taxonomy): string => taxonomy_exists($taxonomy) ? $part((string) (get_taxonomy($taxonomy)->rewrite['slug'] ?? '')) : '';
        $page  = static fn(string $name): string => function_exists('wc_get_page_permalink') ? $path(wc_get_page_permalink($name)) : '';
        $base  = function_exists('wc_get_permalink_structure') ? $part((string) strtok((string) (wc_get_permalink_structure()['product_rewrite_slug'] ?? ''), '%')) : '';
        $list  = static fn(string ...$paths): array => array_values(array_unique(array_filter($paths, static fn(string $p): bool => '' !== $p && '/' !== $p)));
        $saved = get_page_by_path('wishlist');
        $file  = 'assets/css/navigation.css';

        return [
            'style'  => add_query_arg('ver', (string) filemtime(get_theme_file_path($file)), get_theme_file_uri($file)),
            'label'  => __('Loading', 'mizzey-site'),
            'types'  => [
                'listing' => ['paths' => $list($slug('product_cat'), $slug('product_tag'), $slug('product_brand'), $slug('product_collection'), $page('shop')), 'params' => ['s']],
                'product' => ['paths' => $list($base)],
                'account' => ['paths' => $list($page('myaccount'), $saved ? $path(get_permalink($saved)) : '')],
            ],
            // Every shape with nothing inside it is the design system's skeleton (components.css, .mizzey-skeleton):
            // Glow top, the soft pulse three times, then still. The large ones take its block radius, the image well
            // of a card is the drawn well.
            'bone'   => 'mizzey-skeleton',
            'parts'  => [
                'gallery' => 'mizzey-skeleton mizzey-skeleton--block',
                'aside'   => 'mizzey-skeleton mizzey-skeleton--block',
                'tile'    => 'mizzey-skeleton mizzey-skeleton--block',
                'well'    => 'mizzey-well',
            ],
            'shapes' => [
                'listing' => ['head', 'line short', ['body', 'aside', ['grid', ['card*12', 'well', 'name', 'name short', 'meta', ['foot', 'price', 'add']]]]],
                'product' => [['product', 'gallery', ['details', 'title', 'title short', 'price', 'button*2', 'line*3']]],
                'account' => ['head', 'member', ['tiles', 'tile*6']],
                'page'    => ['head', 'line*6', 'line short'],
            ],
        ];
    }

    // The checkout, the account pages and the cart leave in full; the account Wishlist changes in place.
    add_filter('in_place_navigation_runs', static fn(bool $runs): bool => $runs && ! (function_exists('is_checkout') && (is_checkout() || (is_account_page() && ! is_wc_endpoint_url('wishlist')) || is_cart())));

    /**
     * The script modules a store page can need, named in every page's import map: a page reached in place keeps the
     * import map of the first page loaded, and one that cannot be extended. A dynamic dependency is named, not loaded.
     *
     * @return list<string>
     */
    function named_modules(): array
    {
        /**
         * The script modules outside the blocks that a store page reached in place may load (spec 071): an add-on
         * names its own where it registers it, so taking the add-on away takes its name away too.
         *
         * @param list<string> $ids
         */
        $ids = array_map('strval', (array) apply_filters('mizzey_navigation_modules', []));
        foreach (\WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type) {
            if (str_starts_with((string) $name, 'mizzey')) {
                foreach ((array) ($type->view_script_module_ids ?? []) as $id) {
                    $ids[] = (string) $id;
                }
            }
        }
        return array_values(array_unique($ids));
    }
}
