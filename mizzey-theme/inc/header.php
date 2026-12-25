<?php

/**
 * The designed header (spec 066, slice 2): the desktop bar and category row with the mega menu, the phone header in
 * its three forms, the phone menu drawer with its levels, the phone tab bar with its Categories tab, and the entry
 * points, as C1-Header-Footer-Styles, C1-Menus-Desktop, C1-Menus-Phone and C1-Global draw them.
 *
 * One dynamic block, `mizzey/site-header`, placed in the header template part (parts/header.html), renders it on
 * the server for the first paint. Its settings are edited on the block in the Site Editor:
 *
 * - **style**: one of the three headers the board draws, `white` (logo at the start, the default), `indigo` (Royal
 *   Indigo, logo at the start) or `centred` (White, logo centred). Nothing else is offered (G11).
 * - **menu**: the navigation menu of the category row; with none chosen, the menu named "Mizzey header" (slug
 *   `mizzey-header`). MizzeySite\Storefront\HeaderMenu reads it, per language;
 * - **helpUrl**: where Help leads; with none, Help is not shown;
 * - **darkLogo**: the logo file for the Indigo header (the brand's Royal BG artwork); the site logo serves the others.
 * - the **site logo** (White header, White footer, phone drawer) is WordPress's own, set in the same panel through
 *   MizzeySite\Storefront\SiteLogo and never kept in the block: one value, both languages.
 *
 * Everything it shows comes from data that already exists: the header data and the category tree of specs/054
 * (MizzeySite\Storefront\HeaderData), the switcher link of specs/052 (MizzeySite\I18n\LanguagePreference, whose
 * signed-in nonce is D-31's gift) and the site logo. Every word a visitor reads is translatable in the mizzey-site
 * domain; names, labels and links of the menu are the store's own, per language.
 *
 * The phone header takes the form the board gives each page: the home page and the not-found page carry the search
 * row and the chips ("home"); a product, the cart and checkout carry a search control instead of the row ("compact"),
 * and no tab bar, because their action bar takes its place (the empty cart
 * has it); every other page carries the search row ("listing").
 *
 * Behaviour is in assets/js/header.js (store `mizzey/header`), the drawer's opening, modal focus and return in
 * assets/js/ui.js (store `mizzey/ui`); the look in assets/css/header.css.
 *
 * Register ids: NAV-01 to NAV-10, SSC-07, NFR-11; the signed-in switcher shows D-31 (a gift). See
 * specs/066-stage-2-shop-front, slice 2.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\Header;

use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\category_image;
use function MizzeySite\Theme\Components\chip;
use function MizzeySite\Theme\Components\counter;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\idot;
use function MizzeySite\Theme\Components\opens;
use function MizzeySite\Theme\Components\tooltip;
use function MizzeySite\Theme\Icons\icon;

defined('ABSPATH') || exit;

const BLOCK  = 'mizzey/site-header';
const STORE  = 'mizzey/header';
const STYLES = ['white', 'indigo', 'centred'];
/** The category row carries at most this many links; the rest are under "More" (C1-Global B2). */
const ROW_MAX = 8;
const DRAWER  = 'mizzey-menu';
const MEGA    = 'mizzey-mega';
const PANEL   = 'mizzey-categories';
const ACCOUNT_MENU = 'mizzey-header-account-menu';

add_action('init', __NAMESPACE__ . '\\register');
add_filter('mizzey_site_in_place_header', __NAMESPACE__ . '\\signed_in');

/** A class attribute from its class names. */
function classes(string ...$names): string
{
    return implode(' ', $names);
}

function register(): void
{
    $editor = get_theme_file_path('assets/js/header-editor.js');
    wp_register_script(
        'mizzey-site-header-editor',
        get_theme_file_uri('assets/js/header-editor.js'),
        ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-i18n', \MizzeySite\Theme\Canvas\SCRIPT],
        is_file($editor) ? (string) filemtime($editor) : false,
        true
    );
    wp_set_script_translations('mizzey-site-header-editor', 'mizzey-site');

    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('Site header', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'menu',
        'description'     => __('The store header: logo, search, language, account, wishlist, cart and the category menus.', 'mizzey-site'),
        'attributes'      => [
            'style'    => ['type' => 'string', 'enum' => STYLES, 'default' => 'white'],
            'menu'     => ['type' => 'integer', 'default' => 0],
            'helpUrl'  => ['type' => 'string', 'default' => ''],
            // Arabic's own address, when it is not the translation of the other (SSC-12).
            'helpUrlAr' => ['type' => 'string', 'default' => ''],
            'darkLogo' => ['type' => 'integer', 'default' => 0],
            // The editor's preview of a site logo chosen and not yet saved (never stored): -1 is none chosen.
            'previewLogo' => ['type' => 'integer', 'default' => 0],
            // The same of menus not yet saved (read by canvas.php only).
            'previewMenus' => ['type' => 'string', 'default' => ''],
        ],
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'editor_script'   => 'mizzey-site-header-editor',
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

/**
 * The header's data, gathered once.
 *
 * @param array<string,mixed> $attributes
 * @return array<string,mixed>
 */
function data(array $attributes): array
{
    $style = in_array($attributes['style'] ?? '', STYLES, true) ? (string) $attributes['style'] : 'white';
    $plugin = class_exists('MizzeySite\\Storefront\\HeaderData');
    $header = $plugin ? \MizzeySite\Storefront\HeaderData::header() : [];
    $tree   = $plugin ? \MizzeySite\Storefront\HeaderData::categories() : [];
    $links  = class_exists('MizzeySite\\Storefront\\HeaderMenu') ? \MizzeySite\Storefront\HeaderMenu::links((int) ($attributes['menu'] ?? 0)) : [];
    $user   = wp_get_current_user();
    // Never a display name made from the email address (DisplayName): a nameless account gets the plain label.
    $name   = ! $user->exists() ? '' : (class_exists('MizzeySite\\Accounts\\DisplayName') ? \MizzeySite\Accounts\DisplayName::greeting($user) : trim((string) $user->first_name));
    $label  = '' !== $name || ! $user->exists() ? $name : __('Account', 'mizzey-site');

    return [
        'style'    => $style,
        'form'     => form(),
        'home'     => (string) apply_filters('wpml_home_url', home_url('/')),
        'logo'     => logo('indigo' === $style ? (int) ($attributes['darkLogo'] ?? 0) : 0, (int) ($attributes['previewLogo'] ?? 0)),
        'search'   => (array) ($header['search'] ?? ['url' => home_url('/'), 'parameter' => 's', 'post_type' => 'product']),
        'cart'     => (array) ($header['cart'] ?? ['count' => 0, 'url' => '']),
        'wishlist' => (array) ($header['wishlist'] ?? ['count' => 0, 'url' => '']),
        // 'name' is the greeting, empty when signed out; signed in with no name it is the plain "Account" label.
        'account'  => ['url' => (string) ($header['account']['url'] ?? ''), 'name' => $label, 'nameless' => '' === $name && $user->exists()],
        'language' => language(),
        'help'     => help((string) ('ar' === \MizzeySite\Theme\Footer\language() && '' !== trim((string) ($attributes['helpUrlAr'] ?? '')) ? $attributes['helpUrlAr'] : ($attributes['helpUrl'] ?? ''))),
        'links'    => $links,
        'tree'     => $tree,
    ];
}

/** The phone header's form for this page (C1-Header-Footer-Styles, H1 phone). */
function form(): string
{
    $canvas = \MizzeySite\Theme\Canvas\form();
    if ('' !== $canvas) {
        return $canvas;
    }
    if (is_front_page() || is_404()) {
        return 'home';
    }
    $compact = (function_exists('is_product') && is_product())
        // The cart page too, empty or not (C1-Cart-Phone 8); the empty one keeps the tab bar (render).
        || (function_exists('is_cart') && is_cart())
        || (function_exists('is_checkout') && is_checkout());

    return $compact ? 'compact' : 'listing';
}

/**
 * The logo: the file staff set (the site logo, or the Indigo header's own), never recoloured; the store's name when
 * no file is set.
 *
 * @return array{id:int,alt:string}
 */
function logo(int $dark, int $preview = 0): array
{
    $site = (int) get_theme_mod('custom_logo');
    if ($site <= 0) {
        $site = (int) get_option('site_logo');
    }

    if (0 !== $preview && defined('REST_REQUEST') && REST_REQUEST) {
        $site = max(0, $preview);
    }

    return ['id' => $dark > 0 ? $dark : $site, 'alt' => (string) get_bloginfo('name')];
}

/**
 * The other language: its code, its name in itself, and the switcher link of specs/052 (with the signed-in nonce,
 * D-31). Null when the language layer is not there.
 *
 * @return array{code:string,name:string,short:string,url:string}|null
 */
function language(): ?array
{
    if (! class_exists('MizzeySite\\I18n\\LanguagePreference')) {
        return null;
    }
    $current = \MizzeySite\I18n\LanguagePreference::current();
    $other   = 'ar' === $current ? 'en' : 'ar';
    // Each language is named in itself, as the account page's field names them.
    $names = ['en' => ['English', 'En'], 'ar' => ['العربية', 'ع']];

    return [
        'code'  => $other,
        'name'  => $names[$other][0],
        'short' => $names[$other][1],
        'url'   => \MizzeySite\I18n\LanguagePreference::switchUrl($other),
    ];
}

/** Help's address in the request's language: a page of this site is followed to its translation. */
function help(string $url): string
{
    $url = trim($url);
    if ('' === $url) {
        return '';
    }
    $post = url_to_postid($url);
    if ($post > 0) {
        $translated = (int) apply_filters('wpml_object_id', $post, (string) get_post_type($post), true);
        $link       = get_permalink($translated > 0 ? $translated : $post);

        return is_string($link) ? $link : $url;
    }

    return $url;
}

/**
 * The block's markup.
 *
 * @param array<string,mixed> $attributes
 */
function render(array $attributes = []): string
{
    $d = data($attributes);

    $context = [
        'rest'       => esc_url_raw(rest_url('mizzey/v1/header')),
        'nonce'      => wp_create_nonce('wp_rest'),
        'cartLabels' => cart_labels(),
        'cartEmpty'  => __('Cart, empty', 'mizzey-site'),
        'rowMax'     => ROW_MAX,
    ];

    $classes = [
        'mizzey-header',
        'mizzey-header--' . $d['style'],
        'mizzey-header--form-' . $d['form'],
    ];

    $inner = bar($d) . nav($d) . chips($d) . mega($d) . element('div', ['class' => 'mizzey-mega__scrim', 'hidden' => true, 'data-wp-on--click' => 'actions.megaClose']);
    // The cart page shows the tab bar while it is empty and changes in place (072 slice 2), so it always carries it.
    $cart  = function_exists('is_cart') && is_cart();
    $lines = $cart && WC()->cart instanceof \WC_Cart && ! WC()->cart->is_empty();
    $tabs  = 'compact' !== $d['form'] || $cart ? tabbar($d) . categories_panel($d) : '';
    $tabs  = $lines && '' !== $tabs ? (string) preg_replace('/^<nav\b/', '<nav' . attributes(['hidden' => true]), $tabs, 1) : $tabs;
    $tail  = drawer($d) . $tabs . \MizzeySite\Theme\MiniCart\render();

    return element(
        'div',
        [
            'class'                       => implode(' ', $classes),
            'data-wp-interactive'         => STORE,
            'data-wp-context'             => (string) wp_json_encode($context),
            'data-wp-init'                => 'callbacks.init',
            'data-wp-on--keydown'         => 'actions.key',
            'data-wp-on-document--click'  => 'actions.outside',
        ],
        $inner
    ) . $tail;
}

/**
 * The cart's spoken name for any count, in each plural form the language has (CLDR categories), from the
 * translation's own plural forms; the script picks one with Intl.PluralRules.
 *
 * @return array<string,string>
 */
function cart_labels(): array
{
    $samples = ['zero' => 0, 'one' => 1, 'two' => 2, 'few' => 3, 'many' => 11, 'other' => 100];
    $out     = [];
    foreach ($samples as $category => $n) {
        /* translators: %d: the number of items in the cart, read out with the cart link. */
        $out[$category] = _n('Cart, %d item', 'Cart, %d items', $n, 'mizzey-site');
    }

    return $out;
}

function cart_label(int $count): string
{
    if ($count <= 0) {
        return __('Cart, empty', 'mizzey-site');
    }

    /* translators: %d: the number of items in the cart, read out with the cart link. */
    return sprintf(_n('Cart, %d item', 'Cart, %d items', $count, 'mizzey-site'), $count);
}

/** @param array<string,mixed> $d */
function logo_html(array $d, string $class): string
{
    $logo  = $d['logo'];
    $image = $logo['id'] > 0 ? wp_get_attachment_image($logo['id'], 'medium', false, ['class' => 'mizzey-header__logo-image', 'alt' => $logo['alt'], 'loading' => 'eager', 'decoding' => 'async', 'fetchpriority' => 'high']) : '';
    $inner = '' !== $image ? $image : element('span', ['class' => 'mizzey-header__logo-text'], esc_html($logo['alt']));

    return element('a', ['class' => $class, 'href' => esc_url($d['home']), 'rel' => 'home'], $inner);
}

/** @param array<string,mixed> $d */
function bar(array $d): string
{
    $menu = element(
        'button',
        // aria-expanded follows the drawer (header.js), and the wave icon turns into the cross with it.
        ['type' => 'button', 'class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-header__menu'), 'aria-label' => __('Menu', 'mizzey-site'), 'aria-expanded' => 'false'] + opens(DRAWER),
        icon('menu')
    );

    $field = 'mizzey-header-search';
    // On the results page the field holds the search, with its clear control (C1-Search-Phone 1; spec 066 slice 8).
    $query  = function_exists('is_search') && is_search() ? (string) get_search_query(false) : '';
    $search = element(
        'form',
        ['class' => 'mizzey-header__search', 'role' => 'search', 'method' => 'get', 'action' => esc_url((string) $d['search']['url'])],
        element('label', ['class' => 'mizzey-visually-hidden', 'for' => $field], esc_html__('Search products and brands', 'mizzey-site'))
        . icon('search', ['size' => 20, 'class' => 'mizzey-header__search-icon'])
        . sprintf(
            '<input%s>',
            attributes([
                'class'        => 'mizzey-header__search-input',
                'id'           => $field,
                'type'         => 'search',
                'name'         => (string) $d['search']['parameter'],
                'placeholder'  => __('Search products and brands', 'mizzey-site'),
                'autocomplete' => 'off',
                'enterkeyhint' => 'search',
                'value'        => '' !== $query ? $query : null,
            ])
        )
        . element('button', ['type' => 'button', 'class' => 'mizzey-header__search-clear', 'aria-label' => __('Clear search', 'mizzey-site'), 'hidden' => '' === $query], icon('close', ['size' => 18]))
        . sprintf('<input type="hidden" name="post_type" value="%s">', esc_attr((string) $d['search']['post_type']))
    );

    $actions = '';
    if (null !== $d['language']) {
        $lang     = $d['language'];
        $actions .= element('a', ['class' => 'mizzey-header__language', 'href' => esc_url($lang['url']), 'hreflang' => $lang['code'], 'lang' => $lang['code']], esc_html($lang['name']));
    }
    if ('' !== $d['help']) {
        $actions .= element('a', ['class' => 'mizzey-header__help', 'href' => esc_url($d['help'])], icon('help') . esc_html__('Help', 'mizzey-site'));
    }
    $actions .= account_link($d);
    $actions .= tooltip(
        element('a', ['class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-header__wishlist'), 'href' => esc_url((string) $d['wishlist']['url']), 'aria-label' => __('Wishlist', 'mizzey-site'), 'aria-current' => on_wishlist($d) ? 'page' : null], icon('heart')),
        __('Wishlist', 'mizzey-site')
    );
    if ('compact' === $d['form'] || (function_exists('is_cart') && is_cart())) {
        $actions .= element(
            'button',
            ['type' => 'button', 'class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-header__search-toggle'), 'aria-label' => __('Search', 'mizzey-site'), 'aria-expanded' => 'false', 'aria-controls' => $field, 'data-wp-on--click' => 'actions.searchToggle'],
            icon('search')
        );
    }
    $count    = (int) $d['cart']['count'];
    $actions .= tooltip(
        element(
            'a',
            // The control opens the mini cart (slice 12) where the page carries it, and is a link to the cart page.
            ['class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-header__cart'), 'href' => esc_url((string) $d['cart']['url'])] + \MizzeySite\Theme\MiniCart\control_attributes(),
            icon('cart')
            . element('span', ['class' => classes('mizzey-visually-hidden', 'mizzey-header__cart-label')], esc_html(cart_label($count)))
            // An empty cart shows no count (C1-Global B2); the element stays for the live count to fill.
            . ($count > 0 ? counter($count) : element('span', ['class' => 'mizzey-count', 'aria-hidden' => 'true', 'hidden' => true], '0'))
        ),
        __('Cart', 'mizzey-site')
    );

    return element(
        'div',
        // On the Indigo header only the bar is on the brand ground; the category row and the chips stay White.
        ['class' => 'mizzey-header__bar' . ('indigo' === $d['style'] ? ' mizzey-on-brand' : '')],
        element('div', ['class' => 'mizzey-header__top'], $menu . logo_html($d, 'mizzey-header__logo') . $search . element('div', ['class' => 'mizzey-header__actions'], $actions))
    );
}

/** @param array<string,mixed> $d */
function account_link(array $d): string
{
    $url = esc_url((string) $d['account']['url']);
    if ('' === $d['account']['name']) {
        return tooltip(
            element('a', ['class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-header__account'), 'href' => $url, 'aria-label' => __('Account', 'mizzey-site')], icon('user')),
            __('Account', 'mizzey-site')
        );
    }

    // Signed in, the control opens the account menu (specs/069 FR-013), a popover like "More": the browser opens and
    // closes it, on Escape and on a press outside too. Where popovers are not supported, header.js follows data-url
    // to My Account instead, and header.css keeps the list out of the bar.
    return tooltip(
        element(
            'button',
            ['type' => 'button', 'class' => classes('mizzey-header__account', 'mizzey-header__account--named'), 'aria-expanded' => 'false', 'aria-controls' => ACCOUNT_MENU, 'popovertarget' => ACCOUNT_MENU, 'data-url' => $url],
            icon('userf')
            // A nameless account's label is already "Account": it is said once, not "Account: Account".
            . (empty($d['account']['nameless']) ? element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('Account', 'mizzey-site') . ': ') : '')
            . element('span', ['class' => 'mizzey-header__account-name'], esc_html($d['account']['name']))
        ),
        __('Account', 'mizzey-site')
    ) . account_menu($d);
}

/**
 * The account menu (specs/069 FR-013, the owner's look of 8 December): a head that links to the Overview (a small copy
 * of the member card, the first name, never the display name WordPress makes from the email, and the email), then the
 * account's sections after the Overview in the pills' words and order (AccountHub\sections()), each with its icon and,
 * when there is something to say, a short hint on the inline end, then Sign out through WooCommerce's address with
 * its nonce. It reuses the "More" list's popover.
 *
 * @param array<string,mixed> $d The header's data; the Wishlist hint reads its saved-item count, so it costs no query.
 */
function account_menu(array $d = []): string
{
    $user    = wp_get_current_user();
    $first   = trim((string) $user->first_name);
    $current = function_exists('is_account_page') && is_account_page() ? \MizzeySite\Theme\AccountHub\current_section() : '';
    $card    = element('span', ['class' => 'mizzey-header__account-card', 'aria-hidden' => 'true'], element('span', ['class' => 'mizzey-header__account-dot'], ''));
    // The name keeps its own direction (bdi) inside a block that follows the page's, so a Latin name in the Arabic
    // menu sits on the start side like the Arabic words; the email is always Latin, so its own line takes dir="auto".
    // data-who tells the in-place navigation whose page it is (cache.who).
    $who = element('span', ['class' => 'mizzey-header__account-title'], element('bdi', [], esc_html('' !== $first ? $first : __('My account', 'mizzey-site'))))
        . element('span', ['class' => 'mizzey-header__account-email', 'dir' => 'auto', 'data-who' => substr(wp_hash('who|' . $user->ID . '|' . $user->user_email), 0, 16)], esc_html((string) $user->user_email));
    $items = element(
        'li',
        [],
        element(
            'a',
            ['class' => 'mizzey-header__account-head', 'href' => esc_url(wc_get_account_endpoint_url('dashboard')), 'aria-current' => 'dashboard' === $current ? 'page' : null],
            $card . element('span', ['class' => 'mizzey-header__account-who'], $who)
        )
    );

    $saved  = (int) ($d['wishlist']['count'] ?? 0);
    $moving = moving_orders();
    // translators: %d: the number of the customer's orders not yet delivered.
    $on_way = $moving > 0 ? sprintf(_n('%d on the way', '%d on the way', $moving, 'mizzey-site'), $moving) : '';
    $hints  = [
        'orders'   => '' !== $on_way ? [$on_way, $on_way] : null,
    ];
    $icons = ['orders' => 'bag', 'edit-address' => 'pin', 'wishlist' => 'heart', 'saved' => 'bookmark', 'edit-account' => 'user'];
    $first_item = true;
    foreach (\MizzeySite\Theme\AccountHub\sections() as $endpoint => $label) {
        if ('dashboard' === $endpoint) {
            continue;
        }
        $hint = isset($hints[$endpoint])
            ? element('span', ['class' => 'mizzey-header__account-hint'], element('span', ['aria-hidden' => 'true'], esc_html($hints[$endpoint][0])) . element('span', ['class' => 'mizzey-visually-hidden'], esc_html(', ' . $hints[$endpoint][1])))
            : '';
        // How many are on the Wishlist and saved for later (specs/076): kept in step (header-lazy.js), empty while there are none.
        if ('wishlist' === $endpoint) {
            $hint = element('span', ['class' => 'mizzey-header__account-hint'], element('bdi', ['aria-hidden' => 'true'], $saved > 0 ? (string) $saved : '') . \MizzeySite\Theme\AccountHub\saved_words($saved));
        }
        if ('saved' === $endpoint) {
            $hint = element('span', ['class' => 'mizzey-header__account-hint'], \MizzeySite\Theme\AccountHub\saved_number(true) . \MizzeySite\Theme\AccountHub\saved_words(\MizzeySite\Theme\AccountHub\saved_items()));
        }
        $items .= element(
            'li',
            ['class' => $first_item ? 'mizzey-header__account-split' : null, 'data-wished-way' => 'wishlist' === $endpoint ? '' : null] + ('saved' === $endpoint ? \MizzeySite\Theme\AccountHub\saved_live() : []),
            element(
                'a',
                ['class' => 'mizzey-header__account-item', 'href' => esc_url(wc_get_account_endpoint_url($endpoint)), 'aria-current' => $endpoint === $current ? 'page' : null],
                icon($icons[$endpoint] ?? 'user') . element('span', ['class' => 'mizzey-header__account-label'], esc_html($label)) . $hint
            )
        );
        $first_item = false;
    }
    $items .= element(
        'li',
        ['class' => 'mizzey-header__account-split'],
        element(
            'a',
            ['class' => implode(' ', ['mizzey-header__account-item', 'mizzey-header__account-out']), 'href' => esc_url(wc_logout_url())],
            icon('sign-out') . element('span', ['class' => 'mizzey-header__account-label'], esc_html__('Sign out', 'mizzey-site'))
        )
    );

    return element('ul', ['class' => classes('mizzey-popover', 'mizzey-header__more-list', 'mizzey-header__account-list'), 'id' => ACCOUNT_MENU, 'popover' => 'auto', 'aria-label' => __('My account', 'mizzey-site')], $items);
}

/**
 * How many of the signed-in customer's own orders are on their way: the statuses of the one status map (specs/069
 * slice 1) before "completed", that is confirmed, preparing, shipped and out for delivery. One query, at most once a
 * request per customer (the header is on every page); never a stock figure, never another customer's orders.
 */
function moving_orders(): int
{
    static $counted = [];
    $user = get_current_user_id();
    if ($user <= 0 || ! function_exists('wc_get_orders') || ! class_exists(\MizzeySite\Orders\CustomerStatus::class)) {
        return 0;
    }
    if (! isset($counted[$user])) {
        $ids = wc_get_orders([
            'customer_id' => $user,
            'type'        => 'shop_order',
            'status'      => array_slice(\MizzeySite\Orders\CustomerStatus::ROUTE, 0, 4),
            'limit'       => -1,
            'return'      => 'ids',
        ]);
        $counted[$user] = is_array($ids) ? count($ids) : 0;
    }
    return $counted[$user];
}

/**
 * The header's account link and the tab bar's Account item as this request prints them, for an in-place answer that
 * signs the shopper in (mizzey-site's InPlace): account.js puts them in place of the signed-out ones once the card's
 * flight lands (specs/068). Only the controls themselves (and the account menu's list), so the tooltip and the bar
 * around them stay as they are.
 *
 * @param mixed $parts
 * @return array<string,string>
 */
function signed_in($parts): array
{
    $d     = data([]);
    $found = [];
    $html = account_link($d);
    if (1 === preg_match('/<(a|button)\b[^>]*\bmizzey-header__account\b[^>]*>.*?<\/\1>/s', $html, $link)) {
        // Signed in, the account menu's list follows its button (specs/069 FR-013).
        $found['account'] = $link[0] . (1 === preg_match('/<ul\b[^>]*\bid="' . ACCOUNT_MENU . '".*?<\/ul>/s', $html, $menu) ? $menu[0] : '');
    }
    if (1 === preg_match('/<a\b[^>]*\bmizzey-tabbar__account\b[^>]*>.*?<\/a>/s', tabbar($d), $item)) {
        $found['tabbar'] = $item[0];
    }
    return $found + (is_array($parts) ? $parts : []);
}

/** The desktop category row: "All categories", then the menu's links, the overflow under "More". */
function nav(array $d): string
{
    $all = element(
        'button',
        [
            'type'              => 'button',
            'class'             => 'mizzey-header__all',
            'aria-expanded'     => 'false',
            'aria-controls'     => MEGA,
            'data-wp-on--click' => 'actions.megaToggle',
        ],
        icon('gridf') . esc_html__('All categories', 'mizzey-site')
    );

    $items = '';
    $marks = current_marks($d['links']);
    foreach (array_values($d['links']) as $i => $link) {
        $items .= element(
            'li',
            ['class' => 'mizzey-header__item'],
            element(
                'a',
                ['class' => 'mizzey-header__link' . ($link['offer'] ? ' mizzey-header__link--offer' : ''), 'href' => esc_url($link['url']), 'aria-current' => $marks[$i] ?? null],
                ($link['offer'] ? icon('tag', ['size' => 22]) : '') . esc_html($link['label'])
            )
        );
    }
    $more = element(
        'li',
        ['class' => 'mizzey-header__more', 'hidden' => true],
        element(
            'button',
            // The list is a popover in the top layer, so the row's clipping never cuts it (the owner's report, 25 November
            // 2026); the browser opens and closes it, and closes it on Escape or a press outside.
            ['type' => 'button', 'class' => classes('mizzey-header__link', 'mizzey-header__more-button'), 'aria-expanded' => 'false', 'aria-controls' => 'mizzey-header-more', 'popovertarget' => 'mizzey-header-more'],
            esc_html__('More', 'mizzey-site') . icon('down', ['size' => 20])
        )
        . element('ul', ['class' => classes('mizzey-popover', 'mizzey-header__more-list'), 'id' => 'mizzey-header-more', 'popover' => 'auto'])
    );

    return element(
        'nav',
        ['class' => 'mizzey-header__row', 'aria-label' => __('Main menu', 'mizzey-site')],
        element(
            'div',
            ['class' => 'mizzey-header__row-inner'],
            element('div', ['class' => 'mizzey-header__row-start'], $all . element('span', ['class' => 'mizzey-header__divider', 'aria-hidden' => 'true']))
            . element('ul', ['class' => 'mizzey-header__links'], $items . $more)
            // The underline that follows the pointer and the keyboard along the row (header.js).
            . element('span', ['class' => 'mizzey-header__indicator', 'aria-hidden' => 'true'])
        )
    );
}

/**
 * The row's section the page sits under, as C1-Category-Desktop and C1-Product-Desktop mark it: the top category of the
 * category shown, or of the product's first category. The address path, and whether it is this very page.
 *
 * @return array{path:string,exact:bool}
 */
function section(): array
{
    $term = null;
    if (function_exists('is_product_category') && is_product_category()) {
        $term = get_queried_object();
    } elseif (function_exists('is_product') && is_product()) {
        $ids  = wc_get_product_cat_ids((int) get_queried_object_id());
        $term = [] !== $ids ? get_term((int) $ids[0], 'product_cat') : null;
    }
    if (! $term instanceof \WP_Term) {
        return ['path' => '', 'exact' => false];
    }
    $ancestors = get_ancestors($term->term_id, 'product_cat', 'taxonomy');
    $top       = [] !== $ancestors ? get_term((int) end($ancestors), 'product_cat') : $term;
    $url       = $top instanceof \WP_Term ? get_term_link($top) : '';

    return [
        'path'  => is_string($url) ? address($url) : '',
        'exact' => $top instanceof \WP_Term && $top->term_id === $term->term_id && is_product_category(),
    ];
}

/**
 * The menu link that is this page (the owner's report, 7 December 2026): at most one, keyed by its place in the menu,
 * "page" for this very page and "true" for a page under it (a category's product, a brand under Brands, the offers
 * sorted or on a later page). The row, the "More" list and the phone menu read it alike.
 *
 * @param array<int,array<string,mixed>> $links
 * @return array<int,string>
 */
function current_marks(array $links): array
{
    $section = section();
    $here    = here();
    $under   = null;
    foreach (array_values($links) as $i => $link) {
        $mark = link_mark((string) $link['url'], $section, $here);
        if ('page' === $mark) {
            return [$i => 'page'];
        }
        if (null !== $mark && null === $under) {
            $under = $i;
        }
    }

    return null === $under ? [] : [$under => 'true'];
}

/**
 * How one menu link stands to this page: "page", "true" or null.
 *
 * @param array{path:string,exact:bool} $section
 * @param array{path:string,query:array<string,mixed>,paged:bool} $here
 */
function link_mark(string $url, array $section, array $here): ?string
{
    $to = parts($url);
    if ('' === $to['path']) {
        return null;
    }
    $link = address($url);
    if ('' !== $section['path'] && $link === $section['path']) {
        return $section['exact'] ? 'page' : 'true';
    }
    // The offers: the shop with on_sale, this very page only with no other filter and on the first page.
    $sale = \MizzeySite\Storefront\Listing::SALE;
    if (isset($to['query'][$sale]) && $to['path'] === $here['path'] && isset($here['query'][$sale]) && function_exists('is_shop') && is_shop()) {
        return ! $here['paged'] && [$sale] === array_keys($here['query']) ? 'page' : 'true';
    }
    // Brands: its index, and every brand under it.
    if (class_exists(\MizzeySite\Storefront\BrandsIndex::class) && [] === $to['query'] && $to['path'] === parts(\MizzeySite\Storefront\BrandsIndex::url())['path']) {
        if (\MizzeySite\Storefront\BrandsIndex::isIndex()) {
            return 'page';
        }
        if (is_tax('product_brand')) {
            return 'true';
        }
    }
    // A collection's page, filtered or sorted.
    $collections = class_exists(\MizzeySite\Catalogue\Collections::class) ? \MizzeySite\Catalogue\Collections::TAXONOMY : '';
    if ('' !== $collections && is_tax($collections) && [] === $to['query'] && $to['path'] === $here['path']) {
        return [] === $here['query'] ? 'page' : 'true';
    }
    // Any other link whose address is this page's, paging aside.
    return $to['path'] === $here['path'] && $to['query'] == $here['query'] ? 'page' : null;
}

/**
 * This page's address: the path without its page number, the query without paging.
 *
 * @return array{path:string,query:array<string,mixed>,paged:bool}
 */
function here(): array
{
    $now          = parts(wp_unslash((string) ($_SERVER['REQUEST_URI'] ?? '/')));
    $now['path']  = (string) preg_replace('#/page/\d+$#', '', $now['path']);
    unset($now['query']['paged'], $now['query']['product-page']);
    $now['paged'] = is_paged();

    return $now;
}

/**
 * An address's path (no trailing slash) and its query, to compare a link with this page whatever the order of its keys.
 *
 * @return array{path:string,query:array<string,mixed>}
 */
function parts(string $url): array
{
    $bits = wp_parse_url($url);
    parse_str((string) ($bits['query'] ?? ''), $query);

    return ['path' => untrailingslashit((string) ($bits['path'] ?? '')), 'query' => $query];
}

/** An address without its host, to compare a menu link with a page (plain or pretty permalinks alike). */
function address(string $url): string
{
    $parts = wp_parse_url($url);
    $path  = untrailingslashit((string) ($parts['path'] ?? ''));
    $query = (string) ($parts['query'] ?? '');

    return '' === $path . $query ? '' : $path . ('' === $query ? '' : '?' . $query);
}

/** The phone's chips on the home page: the menu's links, in the menu's own order (the owner, 28 November 2026). */
function chips(array $d): string
{
    if ('home' !== $d['form'] || [] === $d['links']) {
        return '';
    }
    $items = '';
    foreach ($d['links'] as $link) {
        $args = ['label' => $link['label'], 'url' => $link['url']];
        if ($link['offer']) {
            $args['icon'] = 'tag';
        } elseif (! empty($link['category'])) {
            // A category's picture, or the placeholder when it has none (the owner's ruling of 26 November 2026).
            $args['picture'] = category_image((int) ($link['image_id'] ?? 0), 'chip');
        }
        $items .= element('li', [], chip($args));
    }

    return element('nav', ['class' => 'mizzey-header__chips', 'aria-label' => __('Shop by category', 'mizzey-site')], element('ul', [], $items));
}

/** The address of a category's newest products. */
function newest(string $url): string
{
    return add_query_arg('orderby', 'date', $url);
}

/** The desktop mega menu: the top categories at the start, the active one's panel beside them. */
function mega(array $d): string
{
    if ([] === $d['tree']) {
        return '';
    }
    $rows   = '';
    $panels = '';
    foreach (array_values($d['tree']) as $i => $node) {
        $id   = MEGA . '-' . (int) $node['id'];
        $kids = (array) $node['children'];
        $rows .= element(
            'li',
            [],
            element(
                'a',
                [
                    'class'                  => 'mizzey-mega__row' . (0 === $i ? ' is-active' : ''),
                    'href'                   => esc_url((string) $node['url']),
                    'data-wp-context'        => (string) wp_json_encode(['panel' => $id]),
                    'data-wp-on--focus'      => 'actions.megaShow',
                    'data-wp-on--mouseenter' => 'actions.megaShow',
                ],
                category_image((int) $node['image_id'], 'row', ['class' => 'mizzey-mega__icon'])
                . element('span', ['class' => 'mizzey-mega__name'], esc_html((string) $node['name']))
                . ([] === $kids ? '' : icon('fwd', ['size' => 20, 'class' => 'mizzey-mega__chevron']))
            )
        );
        $panels .= mega_panel($node, $id, 0 === $i);
    }

    return element(
        'div',
        ['class' => 'mizzey-mega', 'id' => MEGA, 'hidden' => true, 'role' => 'region', 'aria-label' => __('All categories', 'mizzey-site'), 'data-wp-on--keydown' => 'actions.megaKey'],
        element('div', ['class' => 'mizzey-mega__inner'], element('ul', ['class' => 'mizzey-mega__rows'], $rows) . $panels)
    );
}

/** @param array<string,mixed> $node */
function mega_panel(array $node, string $id, bool $shown): string
{
    $name = (string) $node['name'];
    $url  = (string) $node['url'];
    $kids = (array) $node['children'];

    if ([] === $kids) {
        /* translators: %s: a category name, for a category with no sub-categories, for example "Shop Gift cards". */
        $cta  = sprintf(__('Shop %s', 'mizzey-site'), $name);
        $body = element('h2', ['class' => 'mizzey-mega__title'], esc_html($name))
            . (has_description($node) ? element('p', ['class' => 'mizzey-mega__text'], esc_html(description($node))) : '')
            . element('a', ['class' => classes('mizzey-button', 'mizzey-button--primary', 'mizzey-button--compact', 'mizzey-mega__all'), 'href' => esc_url($url)], element('span', ['class' => 'mizzey-button__label'], esc_html($cta)))
            . element('a', ['class' => classes('mizzey-mega__photo', 'mizzey-mega__photo--wide'), 'href' => esc_url($url), 'tabindex' => '-1', 'aria-hidden' => 'true'], category_image((int) ($node['menu_image_id'] ?? $node['image_id']), 'mega-wide'));

        return element('div', ['class' => classes('mizzey-mega__panel', 'mizzey-mega__panel--single'), 'id' => $id, 'hidden' => ! $shown], $body);
    }

    $children = '';
    foreach ($kids as $kid) {
        $children .= element(
            'li',
            [],
            element(
                'a',
                ['class' => 'mizzey-mega__child', 'href' => esc_url((string) $kid['url'])],
                element('span', ['class' => 'mizzey-mega__child-name'], esc_html((string) $kid['name'])) . icon('fwd', ['size' => 20])
            )
        );
    }
    /* translators: %s: a category name, on the link to all of its products. */
    $all = sprintf(__('Shop all %s', 'mizzey-site'), $name);
    /* translators: %s: a category name, on the link to its newest products. */
    $new   = sprintf(__('New in %s', 'mizzey-site'), $name);
    // The photo tile: the category's menu picture, else its picture, or the placeholder (never an empty column).
    $photo = element(
        'a',
        ['class' => 'mizzey-mega__photo', 'href' => esc_url(newest($url))],
        category_image((int) ($node['menu_image_id'] ?? $node['image_id']), 'mega')
        . element('span', ['class' => 'mizzey-mega__photo-pill'], esc_html($new) . icon('fwd', ['size' => 20]))
    );

    return element(
        'div',
        ['class' => 'mizzey-mega__panel', 'id' => $id, 'hidden' => ! $shown],
        element(
            'div',
            ['class' => 'mizzey-mega__head'],
            element('h2', ['class' => 'mizzey-mega__title'], esc_html($name))
            . element('a', ['class' => classes('mizzey-button', 'mizzey-button--primary', 'mizzey-button--compact', 'mizzey-mega__all'), 'href' => esc_url($url)], element('span', ['class' => 'mizzey-button__label'], esc_html($all)) . icon('fwd', ['size' => 20]))
        )
        . element('ul', ['class' => 'mizzey-mega__children'], $children)
        . $photo
    );
}

/** @param array<string,mixed> $node */
function has_description(array $node): bool
{
    return '' !== description($node);
}

/**
 * A category's own description, its first sentence, as plain text.
 *
 * @param array<string,mixed> $node
 */
function description(array $node): string
{
    $text = trim(wp_strip_all_tags((string) term_description((int) $node['id'], 'product_cat')));
    if ('' === $text) {
        return '';
    }
    $sentences = preg_split('/(?<=[.!?\x{061F}])\s+/u', $text) ?: [$text];

    return (string) $sentences[0];
}

/** The phone menu: a drawer from the start edge, one level per category with children. */
function drawer(array $d): string
{
    $levels = [];
    $top    = '';
    // The open stagger's steps (header.css): the head 0, then the offers, the rows and the foot, six at most.
    $step  = 1;
    $marks = current_marks($d['links']);
    foreach (array_values($d['links']) as $i => $link) {
        if ($link['offer']) {
            $top .= element(
                'a',
                ['class' => 'mizzey-menu__offer', 'href' => esc_url($link['url']), 'aria-current' => $marks[$i] ?? null, 'data-mizzey-step' => (string) min($step++, 5)],
                icon('tag', ['size' => 22]) . element('span', ['class' => 'mizzey-menu__offer-name'], esc_html('' !== (string) ($link['description'] ?? '') ? $link['description'] : $link['label'])) . icon('fwd', ['size' => 20])
            );
        }
    }
    $top   .= element('ul', ['class' => 'mizzey-menu__list'], drawer_rows($d['tree'], DRAWER . '-0', $levels, true, $step));
    $head   = element(
        'div',
        ['class' => 'mizzey-menu__head', 'data-mizzey-step' => '0'],
        logo_html(['logo' => logo(0)] + $d, 'mizzey-menu__logo') . close_button(true)
    );
    $first  = element('div', ['class' => 'mizzey-menu__level', 'id' => DRAWER . '-0'], $head . element('div', ['class' => 'mizzey-menu__body'], $top));

    $panel = element('div', ['class' => classes('mizzey-overlay__panel', 'mizzey-menu__panel')], $first . implode('', $levels) . drawer_foot($d, min($step, 5)));

    return element(
        'dialog',
        [
            'id'                  => DRAWER,
            'class'               => 'mizzey-overlay mizzey-overlay--drawer-start mizzey-menu',
            'aria-label'          => __('Menu', 'mizzey-site'),
            // The base drawer's behaviour (store mizzey/ui, as overlay() wires it): showModal() moves focus in, keeps
            // the page behind inert, closes on Escape and returns focus; a press that starts and ends on the scrim
            // closes. The drawer's own markup holds one head per level, which overlay()'s single title does not.
            'data-wp-interactive'     => 'mizzey/ui',
            'data-wp-on--pointerdown' => 'actions.scrimDown',
            'data-wp-on--click'       => 'actions.backdrop',
            'data-wp-init'            => 'mizzey/header::callbacks.initDrawer',
        ],
        $panel
    );
}

/**
 * The drawer's close. On the first level it carries the wave menu icon, which turns into the cross as the drawer
 * opens (C1-Menus-Phone, frame 1; header.css); its label is "Close" from the start. The header's own menu control
 * keeps its 24 icon.
 */
function close_button(bool $morph = false): string
{
    return element(
        'button',
        ['type' => 'button', 'class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-menu__close', ...($morph ? ['mizzey-menu__close--morph'] : [])), 'aria-label' => __('Close', 'mizzey-site'), 'data-wp-interactive' => 'mizzey/ui', 'data-wp-on--click' => 'actions.close'],
        // 20 in the 44 target, as C1-Menus-Phone draws the drawer's close (frames 1, 2 and 5).
        icon($morph ? 'menu' : 'close', ['size' => 20])
    );
}

/**
 * The rows of one level; a category with children opens its own level, which is added to $levels.
 *
 * @param list<array<string,mixed>> $nodes
 * @param list<string>              $levels
 */
function drawer_rows(array $nodes, string $parent, array &$levels, bool $icons = true, ?int &$step = null): string
{
    $rows = '';
    foreach ($nodes as $node) {
        $li    = null === $step ? [] : ['data-mizzey-step' => (string) min($step++, 5)];
        $kids  = (array) $node['children'];
        $inner = ($icons ? category_image((int) $node['image_id'], 'row', ['class' => 'mizzey-menu__icon']) : '')
            . element('span', ['class' => 'mizzey-menu__name'], esc_html((string) $node['name']));
        if ([] === $kids) {
            // On the deeper levels every row carries its chevron, as C1-Menus-Phone draws them.
            $chevron = $icons ? '' : icon('fwd', ['size' => 20, 'class' => 'mizzey-menu__chevron']);
            $rows   .= element('li', $li, element('a', ['class' => 'mizzey-menu__row' . ($icons ? '' : ' mizzey-menu__row--soft'), 'href' => esc_url((string) $node['url'])], $inner . $chevron));
            continue;
        }
        $id    = DRAWER . '-' . (int) $node['id'];
        $rows .= element(
            'li',
            $li,
            element(
                'button',
                [
                    'type'                => 'button',
                    'class'               => 'mizzey-menu__row' . ($icons ? '' : ' mizzey-menu__row--soft'),
                    'aria-expanded'       => 'false',
                    'aria-controls'       => $id,
                    'data-wp-interactive' => STORE,
                    'data-wp-context'     => (string) wp_json_encode(['level' => $id]),
                    'data-wp-on--click'   => 'actions.levelOpen',
                ],
                $inner . icon('fwd', ['size' => 20, 'class' => 'mizzey-menu__chevron'])
            )
        );
        $levels[] = drawer_level($node, $id, $parent, $levels);
    }

    return $rows;
}

/**
 * @param array<string,mixed> $node
 * @param list<string>        $levels
 */
function drawer_level(array $node, string $id, string $parent, array &$levels): string
{
    $name = (string) $node['name'];
    $url  = (string) $node['url'];
    /* translators: %s: a category name, on the link to all of its products. */
    $all = sprintf(__('Shop all %s', 'mizzey-site'), $name);
    // The photo banner with "Shop all" on it: the menu picture, else the category's picture, or the placeholder.
    $shop = element(
        'a',
        ['class' => classes('mizzey-menu__all', 'mizzey-menu__banner'), 'href' => esc_url($url)],
        category_image((int) ($node['menu_image_id'] ?? $node['image_id']), 'banner')
        . element('span', ['class' => 'mizzey-menu__banner-pill'], element('span', ['class' => 'mizzey-menu__banner-name'], esc_html($all)) . icon('fwd', ['size' => 20]))
    );
    $head = element(
        'div',
        ['class' => 'mizzey-menu__head'],
        element(
            'button',
            [
                'type'                => 'button',
                'class'               => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-menu__back'),
                'aria-label'          => __('Back', 'mizzey-site'),
                'data-wp-interactive' => STORE,
                'data-wp-context'     => (string) wp_json_encode(['level' => $parent, 'from' => $id]),
                'data-wp-on--click'   => 'actions.levelBack',
            ],
            icon('back')
        )
        . element('h2', ['class' => 'mizzey-menu__title', 'id' => $id . '-title'], esc_html($name))
        . close_button()
    );

    return element(
        'div',
        ['class' => 'mizzey-menu__level', 'id' => $id, 'hidden' => true, 'role' => 'group', 'aria-labelledby' => $id . '-title'],
        $head . element('div', ['class' => 'mizzey-menu__body'], $shop . element('ul', ['class' => 'mizzey-menu__list'], drawer_rows((array) $node['children'], $id, $levels, false)))
    );
}

/** The drawer's foot: language, account, wishlist. */
function drawer_foot(array $d, int $step): string
{
    $tiles = '';
    if (null !== $d['language']) {
        $lang   = $d['language'];
        $tiles .= element(
            'a',
            ['class' => classes('mizzey-menu__tile', 'mizzey-menu__language'), 'href' => esc_url($lang['url']), 'hreflang' => $lang['code'], 'lang' => $lang['code']],
            element('span', ['class' => 'mizzey-menu__tile-mark', 'aria-hidden' => 'true'], esc_html($lang['short'])) . element('span', [], esc_html($lang['name']))
        );
    }
    $named  = '' !== $d['account']['name'];
    $tiles .= element(
        'a',
        ['class' => classes('mizzey-menu__tile', 'mizzey-menu__account'), 'href' => esc_url((string) $d['account']['url'])],
        icon($named ? 'userf' : 'user') . element('span', [], $named ? esc_html($d['account']['name']) : esc_html__('Sign in', 'mizzey-site'))
    );
    $tiles .= element(
        'a',
        ['class' => classes('mizzey-menu__tile', 'mizzey-menu__wishlist'), 'href' => esc_url((string) $d['wishlist']['url'])],
        icon('heart') . element('span', [], esc_html__('Wishlist', 'mizzey-site'))
    );

    return element('div', ['class' => 'mizzey-menu__foot', 'data-mizzey-step' => (string) $step], $tiles);
}

/** Whether this page is the Wishlist, a page of its own or the account's: the tab bar's and the header's hearts are filled. */
function on_wishlist(array $d): bool
{
    return (function_exists('is_account_page') && is_account_page() && 'wishlist' === WC()->query->get_current_endpoint())
        || ('' !== (string) $d['wishlist']['url'] && is_page() && (string) get_permalink() === (string) $d['wishlist']['url']);
}

/** The phone tab bar: Home, Categories, Wishlist, Account. */
function tabbar(array $d): string
{
    $front = is_front_page();
    $named = '' !== $d['account']['name'];
    // On a category, a brand or a collection, the Categories tab is the place shown (C1-Category-Phone, C1-Brand-Phone,
    // C1-Collection-Phone); search and not-found mark no tab (C1-Search-Phone, C1-404-Phone).
    // The shop page lists every category's products, so it is the same place.
    $browsing = (function_exists('is_product_category') && is_product_category()) || is_tax(['product_brand', \MizzeySite\Catalogue\Collections::TAXONOMY])
        || (class_exists('MizzeySite\\Storefront\\Listing') && \MizzeySite\Storefront\Listing::isShop());
    // The wishlist and every account screen mark their own tab (the owner, 30 November 2026).
    // The account's Wishlist (specs/069 FR-014) is the Wishlist tab's place, not the Account tab's.
    $wished = on_wishlist($d);
    $mine   = function_exists('is_account_page') && is_account_page() && ! $wished;
    $tab   = static fn (string $class, string $icon, string $label, array $attrs, string $tag = 'a'): string => element(
        $tag,
        ['class' => 'mizzey-tabbar__item ' . $class] + $attrs,
        element('span', ['class' => 'mizzey-tabbar__icon'], $icon)
        // The active tab's mark: the orange i-dot in an 8 row under the icon (C1-Home-Phone).
        . element('span', ['class' => 'mizzey-tabbar__mark', 'aria-hidden' => 'true'], idot('mizzey-tabbar__dot'))
        . element('span', ['class' => 'mizzey-tabbar__label'], esc_html($label))
    );

    // Both pictures of a place are drawn, so the pressed one fills at once (going.js); a signed-in account's is always filled.
    $pair = static fn (string $rest, string $on): string => icon($rest, ['class' => 'mizzey-tabbar__rest']) . icon($on, ['class' => 'mizzey-tabbar__on']);
    $items = $tab('mizzey-tabbar__home', $pair('home', 'homef'), __('Home', 'mizzey-site'), ['href' => esc_url($d['home']), 'aria-current' => $front ? 'page' : null])
        . $tab('mizzey-tabbar__categories', $pair('grid', 'gridf'), __('Categories', 'mizzey-site'), ['type' => 'button', 'aria-expanded' => 'false', 'aria-controls' => PANEL, 'aria-current' => $browsing ? 'true' : null, 'data-wp-on--click' => 'actions.categoriesToggle'], 'button')
        . $tab('mizzey-tabbar__wishlist', icon('heart'), __('Wishlist', 'mizzey-site'), ['href' => esc_url((string) $d['wishlist']['url']), 'aria-current' => $wished ? 'page' : null])
        . $tab('mizzey-tabbar__account', $named ? icon('userf') : $pair('user', 'userf'), $named ? (string) $d['account']['name'] : __('Account', 'mizzey-site'), ['href' => esc_url((string) $d['account']['url']), 'aria-current' => $mine ? 'page' : null]);

    return element('nav', ['class' => 'mizzey-tabbar', 'aria-label' => __('Shortcuts', 'mizzey-site'), 'data-wp-interactive' => STORE], $items);
}

/** The Categories tab's view: the top categories as tiles. */
function categories_panel(array $d): string
{
    if ([] === $d['tree']) {
        return '';
    }
    $tiles = '';
    foreach ($d['tree'] as $node) {
        $tiles .= element(
            'li',
            [],
            element(
                'a',
                ['class' => 'mizzey-categories__item', 'href' => esc_url((string) $node['url'])],
                element('span', ['class' => 'mizzey-categories__tile'], category_image((int) $node['image_id'], 'tile'))
                . element('span', ['class' => 'mizzey-categories__name'], esc_html((string) $node['name']))
            )
        );
    }

    return element(
        'section',
        ['class' => 'mizzey-categories', 'id' => PANEL, 'hidden' => true, 'aria-labelledby' => PANEL . '-title', 'tabindex' => '-1', 'data-wp-interactive' => STORE, 'data-wp-on--keydown' => 'actions.key'],
        element('h2', ['class' => 'mizzey-categories__title', 'id' => PANEL . '-title', 'tabindex' => '-1'], esc_html__('Categories', 'mizzey-site'))
        . element('ul', ['class' => 'mizzey-categories__grid'], $tiles)
    );
}
