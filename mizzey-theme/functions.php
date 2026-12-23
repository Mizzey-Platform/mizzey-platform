<?php

/**
 * Mizzey theme bootstrap: what theme.json cannot say on its own.
 *
 * - The theme's translations. CoreX never calls load_theme_textdomain, so the theme loads the `mizzey-site` domain
 *   it shares with the site plugin. The Arabic catalogue of that domain, the theme's strings included, is the
 *   plugin's `mizzey-site/languages/`; the theme's own `languages/` folder is where a theme-only override would go.
 * - The site logo: core's site logo, with the theme's support for a custom logo (global brand controls, spec 066).
 * - The token layer, the base components and their behaviour (spec 066, slice 1), for the storefront and the editor.
 * - The preload of the first screen's body font.
 *
 * Presentation stays in theme.json and the stylesheets. Do not add business logic here: it belongs in the Mizzey
 * Site plugin.
 *
 * Register ids: NFR-04a, FIX-04a, NFR-04, NFR-11, SSC-01, MER-06. See specs/002-bilingual-platform-baseline and
 * specs/066-stage-2-shop-front, slice 1.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

add_action(
    'after_setup_theme',
    static function (): void {
        load_theme_textdomain('mizzey-site', get_stylesheet_directory() . '/languages');
    }
);

/*
 * The site logo is core's: the Site Logo block and its `site_logo` setting, which WordPress keeps in step with the
 * custom logo when the theme supports it. The supplied file is never cropped or recoloured, so both sides are free.
 */
add_action(
    'after_setup_theme',
    static function (): void {
        add_theme_support('custom-logo', ['flex-width' => true, 'flex-height' => true, 'unlink-homepage-logo' => false]);
    }
);

require_once __DIR__ . '/inc/icons.php';
require_once __DIR__ . '/inc/components.php';
require_once __DIR__ . '/inc/order-status.php';
require_once __DIR__ . '/inc/header.php';
// The footer, the announcement strip and the consent banner's look (spec 066, slice 3).
require_once __DIR__ . '/inc/footer.php';
require_once __DIR__ . '/inc/strip.php';
require_once __DIR__ . '/inc/consent.php';
// Those parts in the editor's canvas, as the store shows them (SSC-13).
require_once __DIR__ . '/inc/canvas.php';
// The blocks the templates are made of, named and locked in the editor (SSC-13).
require_once __DIR__ . '/inc/structure.php';
// What a page loads before it can be used on a phone, and the first tap (spec 066, K-6).
require_once __DIR__ . '/inc/performance.php';
// The category listing (spec 066, slice 6).
require_once __DIR__ . '/inc/listing.php';
// The collection and brand pages on that listing (spec 066, slice 7).
require_once __DIR__ . '/inc/term-pages.php';
// The sign-in card on the signed-out account page (specs/068, slice 3).
require_once __DIR__ . '/inc/account.php';
// The signed-in account hub and section links (specs/069, slice 2).
require_once __DIR__ . '/inc/account-hub.php';
require_once __DIR__ . '/inc/account-profile.php';
require_once __DIR__ . '/inc/account-orders.php';
require_once __DIR__ . '/inc/account-order.php';
require_once __DIR__ . '/inc/account-tracking.php';
require_once __DIR__ . '/inc/account-addresses.php';
// The brands index (slice 7), a recorded gift, not a register row (D-20 B8, D-40).
require_once __DIR__ . '/inc/brands-index.php';
// The page-not-found page (spec 066).
require_once __DIR__ . '/inc/not-found.php';
// A page's title and breadcrumb, until its stage draws it (spec 066).
require_once __DIR__ . '/inc/page-title.php';
// Search: the suggestion panel's hook, the results page and the zero-result page (spec 066, slice 8).
require_once __DIR__ . '/inc/search.php';
// The mini cart, opened from the header's cart control (spec 066, slice 12).
require_once __DIR__ . '/inc/mini-cart.php';
// The cart page (spec 072).
require_once __DIR__ . '/inc/cart-page.php';
// The compact footer of the checkout, Order confirmed and Pay for your order (spec 074).
require_once __DIR__ . '/inc/compact-footer.php';
// The checkout page (spec 074).
require_once __DIR__ . '/inc/checkout-page.php';
// The order received page (spec 074, slice 4).
require_once __DIR__ . '/inc/order-received.php';
// The pay for your order page (spec 074, C1-Pay-For-Order).
require_once __DIR__ . '/inc/order-pay.php';
// Store pages that change in place, the header staying (spec 071, slice 1).
require_once __DIR__ . '/inc/navigation.php';

/*
 * The token layer (spec 066, slice 1). tokens.css and fonts.css are generated from design/tokens/tokens.json and
 * the font files by tools/theme_tokens.py and tools/theme_fonts.py; base.css holds the theme-level type roles,
 * focus ring and motion; components.css the base components. The same files style the editor, so what an editor
 * sees is what a visitor sees. The web font faces themselves are declared in theme.json, which WordPress prints
 * inline in the head.
 */
const MIZZEY_THEME_STYLES = ['tokens', 'fonts', 'base', 'components', 'header'];
/* What the store loads for the footer and the strip, and what the canvas's own wrappers change (inc/canvas.php). */
const MIZZEY_CANVAS_STYLES = ['footer', 'strip', 'canvas'];

/*
 * The components' behaviour: one script module on the Interactivity API WordPress ships. It and the Interactivity
 * runtime it imports load on every storefront page on purpose: the header's drawers (the phone menu and the mini
 * cart, spec 066 slice 2) are on every page. Their bytes are inside the every-page budget of
 * tools/tests/test_byte_budgets.py (D-21).
 */
add_action(
    'init',
    static function (): void {
        // The overlays' drag to close and the phone menu's level push: imported by ui.js and header.js only when an
        // overlay can need it (a press on an opener, an overlay opening, a touch on an open one), so it is named in
        // the import map but not loaded with the page, and stays out of the page budgets (D-21).
        $motion = get_theme_file_path('assets/js/overlay-motion.js');
        wp_register_script_module(
            'mizzey-theme/overlay-motion',
            get_theme_file_uri('assets/js/overlay-motion.js'),
            [],
            is_file($motion) ? (string) filemtime($motion) : false
        );
        $lazy = ['id' => 'mizzey-theme/overlay-motion', 'import' => 'dynamic'];
        // The steppers' feel, and the phone's (haptics, on a touch screen only): imported by ui.js once the page has
        // loaded, and by what shows a stepper; the toasts', by what shows one (D-21).
        foreach (['stepper', 'haptics', 'toast'] as $name) {
            $feel = get_theme_file_path('assets/js/' . $name . '.js');
            wp_register_script_module('mizzey-theme/' . $name, get_theme_file_uri('assets/js/' . $name . '.js'), [], is_file($feel) ? (string) filemtime($feel) : false);
        }
        $ui = [['id' => '@wordpress/interactivity', 'import' => 'static'], $lazy, ['id' => 'mizzey-theme/stepper', 'import' => 'dynamic'], ['id' => 'mizzey-theme/haptics', 'import' => 'dynamic'], ['id' => 'mizzey-theme/toast', 'import' => 'dynamic']];
        // The site plugin's console warning (mizzey-site/console, specs/085), imported by ui.js at the same moment.
        // Named only when the plugin has registered it (on init, before this): WordPress drops an enqueued module
        // with any unregistered dependency, so naming it always would lose ui.js with the plugin off or older. When
        // it is not named, the import is refused and the refusal is caught.
        if (null !== wp_script_modules()->get_registered('mizzey-site/console')) {
            $ui[] = ['id' => 'mizzey-site/console', 'import' => 'dynamic'];
        }
        // The bot check's module (specs/070) is imported by the challenged forms' own scripts, not by ui.js. It is
        // named here, while it is registered, so every page's import map has it: the in-place navigation (specs/071)
        // loads a page in full when its map has a name the page on screen lacks.
        if (null !== wp_script_modules()->get_registered('mizzey-site/turnstile')) {
            $ui[] = ['id' => 'mizzey-site/turnstile', 'import' => 'dynamic'];
        }
        $file = get_theme_file_path('assets/js/ui.js');
        wp_register_script_module(
            'mizzey-theme/ui',
            get_theme_file_uri('assets/js/ui.js'),
            $ui,
            is_file($file) ? (string) filemtime($file) : false
        );
        // The scroll reveal (the owner's ruling of 25 November 2026): library sections below the first screen fade in
        // and rise once. A plain module with no import, on the pages that can hold library sections.
        $reveal = get_theme_file_path('assets/js/reveal.js');
        wp_register_script_module('mizzey-theme/reveal', get_theme_file_uri('assets/js/reveal.js'), [], is_file($reveal) ? (string) filemtime($reveal) : false);
        // The header's parts imported by header.js when first needed (D-21): the sticky header's tuck, "More" and the
        // desktop row's sliding underline.
        $later = get_theme_file_path('assets/js/header-lazy.js');
        // The way to another page (specs/071 FR-020), with its stylesheet, which carries the script's version.
        $going = array_filter([get_theme_file_path('assets/js/going.js'), get_theme_file_path('assets/css/going.css')], 'is_file');
        // The account's card and links on their way between the Overview and a section, which going.js imports there.
        $morph = get_theme_file_path('assets/js/account-morph.js');
        wp_register_script_module('mizzey-theme/account-morph', get_theme_file_uri('assets/js/account-morph.js'), [], is_file($morph) ? (string) filemtime($morph) : false);
        wp_register_script_module('mizzey-theme/going', get_theme_file_uri('assets/js/going.js'), [['id' => 'mizzey-theme/account-morph', 'import' => 'dynamic']], [] === $going ? false : (string) max(array_map('filemtime', $going)));
        wp_register_script_module('mizzey-theme/header-lazy', get_theme_file_uri('assets/js/header-lazy.js'), ['mizzey-theme/going', '@wordpress/interactivity'], is_file($later) ? (string) filemtime($later) : false);
        // The header's own behaviour (spec 066, slice 2): the mega menu, the phone menu's levels, the Categories tab
        // and the cart's live count. The header is on every page, so it is too.
        $header = get_theme_file_path('assets/js/header.js');
        wp_register_script_module(
            'mizzey-theme/header',
            get_theme_file_uri('assets/js/header.js'),
            // The mini cart's script (slice 12) and the header's lazy part are imported by the header when needed.
            [['id' => '@wordpress/interactivity', 'import' => 'static'], $lazy, ['id' => 'mizzey-theme/mini-cart', 'import' => 'dynamic'], ['id' => 'mizzey-theme/header-lazy', 'import' => 'dynamic']],
            is_file($header) ? (string) filemtime($header) : false
        );
    }
);

add_action(
    'wp_enqueue_scripts',
    static function (): void {
        wp_enqueue_script_module('mizzey-theme/ui');
        // The name of a picture that fails to load (ui.js; C1-Product-Desktop, C1-Product-Phone, C1-Cart-Desktop).
        wp_interactivity_state('mizzey/ui', ['pictureGone' => __('Picture not available', 'mizzey-site')]);
        wp_enqueue_script_module('mizzey-theme/header');
        if (is_front_page() || is_page()) {
            wp_enqueue_script_module('mizzey-theme/reveal');
        }
    }
);

add_action(
    'wp_enqueue_scripts',
    static function (): void {
        $previous = [];
        foreach (MIZZEY_THEME_STYLES as $name) {
            $relative = 'assets/css/' . $name . '.css';
            $file     = get_theme_file_path($relative);
            wp_enqueue_style(
                'mizzey-' . $name,
                get_theme_file_uri($relative),
                $previous,
                is_file($file) ? (string) filemtime($file) : null
            );
            $previous = ['mizzey-' . $name];
        }
    }
);

add_action(
    'after_setup_theme',
    static function (): void {
        add_editor_style(array_map(static fn (string $name): string => 'assets/css/' . $name . '.css', [...MIZZEY_THEME_STYLES, ...MIZZEY_CANVAS_STYLES]));
    }
);

/*
 * Preload only the face the first screen needs in the page's language (body text), before any stylesheet, as
 * listed in assets/fonts/fonts.json. crossorigin is required even on the same origin, or the file loads twice.
 */
add_action(
    'wp_head',
    static function (): void {
        $manifest = get_theme_file_path('assets/fonts/fonts.json');
        $fonts    = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
        if (! is_array($fonts) || ! isset($fonts['preload']) || ! is_array($fonts['preload'])) {
            return;
        }
        $language = str_starts_with(determine_locale(), 'ar') ? 'ar' : 'en';
        foreach ((array) ($fonts['preload'][$language] ?? []) as $file) {
            printf(
                '<link rel="preload" as="font" type="font/woff2" href="%s" crossorigin>' . "\n",
                esc_url(get_theme_file_uri('assets/fonts/' . basename((string) $file)))
            );
        }
    },
    1
);
