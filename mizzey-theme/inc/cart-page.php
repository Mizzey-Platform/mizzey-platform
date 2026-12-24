<?php

/**
 * The cart page (specs/072-cart-screens, slices 1 and 2), as C1-Cart-Desktop, C1-Cart-Phone, C1-Cart-Arabic and
 * C1-Cart-Widths draw it (frames A and G): the title and the item count, the lines (picture, name, the options, price,
 * the quantity and Remove), "Continue shopping", the order summary with the 1 December delivery wording, the
 * "Add to your order" rail, and on a phone the Checkout bar at the foot. An empty cart says so, offers Start shopping,
 * and shows the staff's "Popular now" list.
 *
 * One dynamic block, `mizzey/cart`, placed in templates/page-cart.html. WooCommerce's CartTemplate adds "page-cart" to
 * the cart page's template hierarchy (page_template_hierarchy), so the theme's file is served for the cart page in
 * place of WooCommerce's own cart template. Stock is checked again on every view (018's CartStock, on WooCommerce's
 * woocommerce_check_cart_items), and what it says is printed above the lines; no stock figure is shown. The summary adds
 * up as the boards draw it: the subtotal at the regular prices, the offers saved, the total paid. Delivery reads "Free"
 * when the rule gives it; otherwise "Worked out at checkout", with "Total before delivery", until the shopper's address
 * is known (a city is set): never a price guessed from the shop's own location.
 *
 * Without a script the quantity buttons and Remove use WooCommerce's own cart form and remove address, with its nonce;
 * the same renderers supply the in-place answers. The product rail keeps its own interactive card state.
 *
 * Native first (M-4): WooCommerce 11.1's own Cart block was weighed and not used. It has no "Saved on offers" row and
 * no 1 December delivery wording ("Worked out at checkout", "Total before delivery"); it prices delivery for the shop's
 * own location before an address is known; its suggestions are WooCommerce's cross-sells, not the staff's related
 * products in the shopper's language; and its empty cart has no staff-picked "Popular now". What this builds on is
 * WooCommerce's own cart, its totals, cart form, remove address and nonce, with no other cart logic.
 *
 * Register ids: CART-01, CART-02, CART-03, CART-04, CART-05, CART-08, CART-10, CART-11. See specs/072-cart-screens.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\CartPage;

use MizzeySite\Account\AccountPages;
use MizzeySite\Cart\CartAttention;
use MizzeySite\Cart\CartChanges;
use MizzeySite\Cart\CartMerge;
use MizzeySite\Cart\CartStock;
use MizzeySite\Cart\FreeShippingProgress;
use MizzeySite\Cart\PopularNow;
use MizzeySite\Cart\SavedForLater;
use MizzeySite\Marketing\Events;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Promotions\Combination;
use MizzeySite\Wishlist\WishlistPage;
use MizzeySite\Wishlist\WishlistRoutes;
use function MizzeySite\Theme\Components\loader;
use function MizzeySite\Theme\Components\notice;
use function MizzeySite\Theme\Components\skeleton;
use MizzeySite\Storefront\ProductRail;

use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\badge;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Icons\icon;

defined('ABSPATH') || exit;

const BLOCK = 'mizzey/cart';
/** The line picture's sizes: 80 from 768 wide (in the 96 tile), 56 below (in the 72 tile). */
const TILE_SIZES = ['(min-width:768px)', '80px', '56px'];

add_filter('rest_request_after_callbacks', __NAMESPACE__ . '\\fragment', 20, 3);
add_filter('rest_post_dispatch', __NAMESPACE__ . '\\code_refused', 100, 3);
add_action('init', __NAMESPACE__ . '\\register');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

function register(): void
{
    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('Cart', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'cart',
        'description'     => __('The cart: its lines, the order summary and the suggestions.', 'mizzey-site'),
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

/** The account page's own script and what it asks for; registered on every page a signed-in shopper can reach it from in place. */
function account_modules(): void
{
    $refusal = 'assets/js/saved-refusal.js';
    wp_register_script_module('mizzey-theme/saved-refusal', get_theme_file_uri($refusal), [], (string) filemtime(get_theme_file_path($refusal)));
    $script = get_theme_file_path('assets/js/account-saved.js');
    wp_register_script_module('mizzey-theme/account-saved', get_theme_file_uri('assets/js/account-saved.js'), [
        ['id' => 'mizzey-theme/move-moment', 'import' => 'dynamic'], ['id' => 'mizzey-theme/toast', 'import' => 'dynamic'], ['id' => 'mizzey-theme/saved-refusal', 'import' => 'dynamic'],
    ], is_file($script) ? (string) filemtime($script) : false);
}

/** My Account > Saved for later: the cart page's stylesheets, the Wishlist's for its moved place and empty card, and its own. */
function account_assets(): void
{
    foreach (\WP_Block_Type_Registry::get_instance()->get_registered('mizzey/product-card')->style_handles ?? [] as $handle) {
        wp_enqueue_style($handle);
    }
    foreach (['page' => ['mizzey-header'], 'cart-page' => ['mizzey-header'], 'cart-only' => ['mizzey-cart-page'], 'account-saved' => ['mizzey-cart-only', 'mizzey-page']] as $name => $after) {
        $file = get_theme_file_path('assets/css/' . $name . '.css');
        wp_enqueue_style('mizzey-' . $name, get_theme_file_uri('assets/css/' . $name . '.css'), $after, is_file($file) ? (string) filemtime($file) : null);
    }
    account_modules();
    wp_enqueue_script_module('mizzey-theme/account-saved');
}

function assets(): void
{
    if (! function_exists('is_cart') || ! is_cart()) {
        return;
    }
    // The cards' stylesheets (the suggestions and Popular now, and the stepper's base), asked for in the head.
    foreach (['mizzey/product-card', 'mizzey/product-rail'] as $name) {
        foreach (\WP_Block_Type_Registry::get_instance()->get_registered($name)->style_handles ?? [] as $handle) {
            wp_enqueue_style($handle);
        }
    }
    // Saved for later's motion is no part of the page's load (D-21 budget): cart-page.js asks for it when the page is
    // idle, or when a pointer or the focus reaches the cart. The loader and the request never wait for it.
    // cart-page.js itself asks for what an answer says (saved-room.js) and for a refusal's stepper and card set back
    // (saved-refusal.js), so both come without the motion too, and a move that goes through never carries the refusal.
    $room = 'assets/js/saved-room.js';
    wp_register_script_module('mizzey-theme/saved-room', get_theme_file_uri($room), [], (string) filemtime(get_theme_file_path($room)));
    $flight = 'assets/js/saved-flight.js';
    wp_register_script_module('mizzey-theme/saved-flight', get_theme_file_uri($flight), ['mizzey-theme/saved-room'], (string) filemtime(get_theme_file_path($flight)));
    $refusal = 'assets/js/saved-refusal.js';
    wp_register_script_module('mizzey-theme/saved-refusal', get_theme_file_uri($refusal), [], (string) filemtime(get_theme_file_path($refusal)));
    $moves = 'assets/js/saved-moves.js';
    wp_register_script_module('mizzey-theme/saved-moves', get_theme_file_uri($moves), [
        'mizzey-theme/saved-room', ['id' => 'mizzey-theme/toast', 'import' => 'dynamic'], ['id' => 'mizzey-theme/saved-refusal', 'import' => 'dynamic'], ['id' => 'mizzey-theme/saved-flight', 'import' => 'dynamic'],
    ], (string) filemtime(get_theme_file_path($moves)));
    // The discount code's answers (cart-code.js): asked for when the code row is opened, typed in or pressed.
    $code = 'assets/js/cart-code.js';
    wp_register_script_module('mizzey-theme/cart-code', get_theme_file_uri($code), [], (string) filemtime(get_theme_file_path($code)));
    $script = 'assets/js/cart-page.js';
    wp_enqueue_script_module('mizzey-theme/cart-page', get_theme_file_uri($script), [
        'mizzey-theme/stepper', ['id' => 'mizzey-theme/toast', 'import' => 'dynamic'],
        ['id' => 'mizzey-theme/saved-moves', 'import' => 'dynamic'], ['id' => 'mizzey-theme/saved-flight', 'import' => 'dynamic'],
        ['id' => 'mizzey-theme/saved-room', 'import' => 'dynamic'], ['id' => 'mizzey-theme/saved-refusal', 'import' => 'dynamic'],
        ['id' => 'mizzey-theme/cart-code', 'import' => 'dynamic'],
    ], (string) filemtime(get_theme_file_path($script)));
    $file = get_theme_file_path('assets/css/cart-page.css');
    // The free delivery box wears the mini cart's look (B1 to B4), so its stylesheet comes too.
    wp_enqueue_style('mizzey-cart-page', get_theme_file_uri('assets/css/cart-page.css'), ['mizzey-header', 'mizzey-mini-cart'], is_file($file) ? (string) filemtime($file) : null);
    // The lines that need the shopper and the free delivery box: the cart page's alone (the checkout loads cart-page.css).
    $only = get_theme_file_path('assets/css/cart-only.css');
    wp_enqueue_style('mizzey-cart-only', get_theme_file_uri('assets/css/cart-only.css'), ['mizzey-cart-page'], is_file($only) ? (string) filemtime($only) : null);
}

function render(): string
{
    $config = [
        'store' => rest_url('wc/store/v1/cart/'),
        'site' => rest_url('mizzey/v1/'),
        'nonce' => wp_create_nonce('wc_store_api'),
        'cartNonce' => wp_create_nonce('woocommerce-cart'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'wishlistNonce' => wishlist_nonce(),
        // The name isolated in the page's direction, as its line shows it: a name in the other script reads in its own order.
        /* translators: %s: name of the product removed from the cart. */
        'removed' => str_replace('%s', (is_rtl() ? "\u{2067}" : "\u{2066}") . "%s\u{2069}", __('%s removed.', 'mizzey-site')),
        'cleared' => __('Your cart is empty.', 'mizzey-site'),
        'changed' => __('Cart updated.', 'mizzey-site'),
        'added' => __('Added to your cart', 'mizzey-site'),
        'failed' => __('Something went wrong with your cart. Please try again.', 'mizzey-site'),
        'addFailed' => __('This could not be added. Please try again.', 'mizzey-site'),
        'applied' => __('Code applied', 'mizzey-site'),
        'codeRemoved' => __('Code removed.', 'mizzey-site'),
        'enterCode' => __('Enter a code.', 'mizzey-site'),
    ];
    // The page first: a view of it takes the saved list's note (two lists joined, or the 50 newest kept).
    $page = page();
    return $page . messages($config + ['note' => saved_note()]);
}

/** The wishlist's own nonce, while the site plugin carries the wishlist. */
function wishlist_nonce(): string
{
    return class_exists(WishlistRoutes::class) ? WishlistRoutes::nonce() : '';
}

function messages(array $config): string
{
    // The account's list, or for a guest the guest list in the language shown. Called with the endpoint's own name:
    // in Arabic WooCommerce's filter receives the translated endpoint, which the filter does not match.
    $url = wc_get_account_endpoint_url('wishlist');
    $url = class_exists(AccountPages::class) ? (string) AccountPages::wishlistUrl($url, AccountPages::WISHLIST) : $url;
    // The saved list's Undo stands 5 seconds (C1-Save-For-Later 6); the others keep theirs.
    $saves = class_exists(SavedForLater::class);
    $toast = static function (string $kind, string $text, string $label = '', string $href = '', int $seconds = 0): string {
        $symbol = ['moved' => 'heart', 'saved' => 'bookmark', 'note' => 'info'][$kind] ?? 'trash';
        $html = notice(['text' => $text, 'action' => '' !== $label ? ['label' => $label, 'url' => $href] : null, 'life' => true, 'announce' => false]);
        $html = str_replace(icon('info', ['size' => 20]), icon($symbol, ['size' => 20]), $html);
        // The cart's own type for its notices (cart-only.css); the look itself is the shared one.
        $html = marked($html, 'mizzey-cart-toast' . (in_array($kind, ['saved', 'unsaved'], true) ? ' mizzey-cart-toast--saves' : ''));
        return element('template', ['id' => 'mizzey-cart-toast-' . $kind, 'data-life' => $seconds > 0 ? (1000 * $seconds) . 'ms' : null], $html);
    };

    // The script stands the region straight after the lines, so a toast is the next stop from the keyboard.
    return element('div', ['class' => 'mizzey-cart-toasts', 'aria-live' => 'polite', 'data-home' => '.mizzey-cart__toasts-spot'], '')
        . element('div', ['class' => 'mizzey-visually-hidden', 'role' => 'status', 'data-cart-status' => wp_json_encode($config)], '')
        . $toast('removed', '', __('Undo', 'mizzey-site'), '#undo')
        . $toast('moved', __('Moved to your wishlist', 'mizzey-site'), __('View wishlist', 'mizzey-site'), $url)
        . $toast('saved', '', __('Undo', 'mizzey-site'), '#undo', $saves ? SavedForLater::UNDO : 0)
        . $toast('unsaved', '', __('Undo', 'mizzey-site'), '#undo', $saves ? SavedForLater::UNDO : 0)
        . $toast('note', '')
        . element('template', ['id' => 'mizzey-cart-error'], element('p', ['class' => 'mizzey-cart__error', 'role' => 'alert'], icon('alert', ['size' => 20]) . '<span></span>'))
        . element('template', ['id' => 'mizzey-cart-code-refused'], code_field('', ' '))
        . element('template', ['id' => 'mizzey-cart-applying'], loader(['label' => __('Applying', 'mizzey-site')]))
        . element('template', ['id' => 'mizzey-cart-updating'], loader(['label' => __('Updating', 'mizzey-site')]))
        . element('template', ['id' => 'mizzey-cart-saved-stepper'], saved_stepper());
}

/** The refused move's stepper (C1-Save-For-Later 9.1.2), the cart line's own, filled by cart-page.js. */
function saved_stepper(): string
{
    $step = static fn (string $class, string $label, string $icon): string => element('button', [
        'type' => 'button', 'class' => 'mizzey-stepper__button ' . $class, 'aria-label' => $label,
    ], icon($icon, ['size' => 22]));

    return element('span', [
        'class' => implode(' ', ['mizzey-stepper', 'mizzey-cart__stepper', 'mizzey-saved__stepper']),
        'role'  => 'group',
        /* translators: %s: a product's name. */
        'data-label' => __('Quantity of %s', 'mizzey-site'),
    ],
        $step('mizzey-cart__less', __('Decrease quantity', 'mizzey-site'), 'minus')
        . element('span', ['class' => 'mizzey-stepper__value', 'dir' => 'ltr'], element('span', ['class' => 'mizzey-cart__qty'], ''))
        . $step('mizzey-cart__more', __('Increase quantity', 'mizzey-site'), 'plus'));
}

/**
 * Opt in on cart-page requests only. Prices, offer rows and delivery have one server-side calculation. The account's
 * Saved for later page asks with its own word and gets its own list back, never the cart (076 FR-013).
 */
function fragment($response, $handler, \WP_REST_Request $request)
{
    if ('account' === $request->get_header('X-Mizzey-Cart')) {
        return account_fragment($response, $request);
    }
    if ('1' !== $request->get_header('X-Mizzey-Cart') || ! $response instanceof \WP_REST_Response
        || ! preg_match('~^/(?:wc/store/v1/cart(?:/(?:update-item|remove-item|add-item|apply-coupon|remove-coupon))?|mizzey/v1/(?:cart/(?:undo|remove-all)|wishlist/from-cart|saved/(?:save|\d+/(?:cart|remove|undo|wishlist))))/?$~', $request->get_route())
        || $response->get_status() >= 400 || ! WC()->cart) {
        return $response;
    }
    $saved = str_starts_with($request->get_route(), '/mizzey/v1/saved/');
    $paint = static function () use ($saved, $response): string {
        $cart = WC()->cart;
        // The Store API leaves a code that no longer applies in place at 0; the page drops it and says so (C3).
        $cart->check_cart_coupons();
        $cart->calculate_totals();
        // A saved action repaints the saved list too; any other change keeps the list on the page as it is, so a
        // quantity change asks nothing about stock for the saves (and uses up no "Back in stock").
        $saves = $saved ? saved_section() : null;
        // The lines keep what they need (D1 to D6) and the grouped notice is drawn again from them (D7); WooCommerce's
        // own notices stay for the page, which clears them.
        $attention = class_exists(CartAttention::class) && class_exists(CartStock::class) ? CartAttention::lines($cart, CartStock::states()) : [];
        // An item dropped by this very change is said with its answer.
        $dropped   = class_exists(CartAttention::class) ? CartAttention::dropped() : ['changed' => [], 'gone' => []];
        $first     = first($attention, $cart, $dropped['gone'], [], false, class_exists(CartAttention::class) ? CartAttention::take('page') : [], $dropped['changed']);
        $html      = contents($cart, above($first), $attention, $saves);
        if (class_exists(CartAttention::class)) {
            CartAttention::seen($cart, $attention);
        }
        return $html;
    };
    // A saved action has already written the session under the cart's lock and nothing writes it at the end of the
    // request, so what this paint says once (a dropped code, a changed price) is written under the lock too.
    $html = ($saved && class_exists(SavedForLater::class) ? SavedForLater::inSession($paint) : null) ?? $paint();
    $cart = WC()->cart;
    $response->set_data($response->get_data() + ['mizzey_page' => page_state($html)]);
    return $response;
}

/** What a repaint carries beside its markup: the cart's numbers and fresh nonces. */
function page_state(string $html, bool $account = false): array
{
    $cart = WC()->cart;
    // The Wishlist's number in the header's menu, which the saved list's page alone reads (account-saved.js).
    $wished = $account && class_exists(\MizzeySite\Wishlist\Wishlist::class) ? ['wished' => count(\MizzeySite\Wishlist\Wishlist::ids())] : [];
    return $wished + [
        'html' => $html,
        'count' => $cart->get_cart_contents_count(),
        'items' => array_values(array_map(static fn (array $line): array => [
            'id' => (int) ($line['variation_id'] ?: $line['product_id']), 'quantity' => (int) $line['quantity'],
        ], $cart->get_cart())),
        'nonce' => wp_create_nonce('woocommerce-cart'),
        'wishlistNonce' => wishlist_nonce(),
        // The mini cart's "Saved for later (N)": the count only, which asks nothing about stock.
        'saved' => class_exists(SavedForLater::class) ? SavedForLater::count() : 0,
    ];
}

/** The saved list again after an action on the account's page, or after the mini cart changed it: the signed-in customer's own only. */
function account_fragment($response, \WP_REST_Request $request)
{
    if (! $response instanceof \WP_REST_Response || $response->get_status() >= 400 || ! is_user_logged_in() || ! class_exists(SavedForLater::class) || ! WC()->cart
        || ! preg_match('~^/mizzey/v1/saved(?:/\d+/(?:cart|remove|undo|wishlist))?/?$~', $request->get_route())) {
        return $response;
    }
    $paint = static fn (): string => account_box(false);
    $html  = SavedForLater::inSession($paint) ?? $paint();
    $response->set_data($response->get_data() + ['mizzey_page' => page_state($html, true)]);
    return $response;
}

/**
 * A refused discount code is said on the cart page itself, so the answer to the page's own request is a 200 that carries
 * the refusal and the browser writes no failed request in its console. The refusal is decided, counted and worded before
 * (specs/072), and Retry-After stays. A session that ran out (401, 403), the lines' own writes and every other request
 * keep their status.
 */
function code_refused($response, $server, \WP_REST_Request $request)
{
    if ('1' !== $request->get_header('X-Mizzey-Cart') || ! $response instanceof \WP_REST_Response || ! in_array($response->get_status(), [400, 429], true)
        || ! preg_match('~^/wc/store/v1/cart/(?:apply|remove)-coupon/?$~', $request->get_route())) {
        return $response;
    }
    $response->set_data((array) $response->get_data() + ['mizzey_refused' => $response->get_status()]);
    $response->set_status(200);
    // A limit's refusal is answered before WooCommerce, which would have said no-store; nothing may keep it.
    $response->header('Cache-Control', 'no-store');
    return $response;
}

/** The whole page for the cart as it is now: stock checked again first, then the lines or the empty cart. */
function page(): string
{
    $cart = function_exists('WC') ? WC()->cart : null;
    if (! $cart instanceof \WC_Cart) {
        return '';
    }
    // WooCommerce's own stock check would add its "not in stock" error beside the lines' sentences; the site's check
    // (CartStock, through the stock source) says it once, on the lines. The Store API leaves it out the same way.
    $own = has_action('woocommerce_check_cart_items', [$cart, 'check_cart_items']);
    if (false !== $own) {
        remove_action('woocommerce_check_cart_items', [$cart, 'check_cart_items'], $own);
    }
    do_action('woocommerce_check_cart_items');
    if (false !== $own) {
        add_action('woocommerce_check_cart_items', [$cart, 'check_cart_items'], $own);
    }
    // What each line needs (072 D1 to D6), from the stock just checked and the price when it was added.
    $attention = class_exists(CartAttention::class) && class_exists(CartStock::class) ? CartAttention::lines($cart, CartStock::states()) : [];
    $cart->calculate_totals();
    $notices = notices($attention, $cart);
    $notices = above($notices);

    $empty = $cart->is_empty();
    $undo = '';
    if ($empty && class_exists(CartChanges::class) && CartChanges::group()) {
        $undo = element('form', ['method' => 'post', 'action' => esc_url(wc_get_cart_url())],
            wp_nonce_field('woocommerce-cart', 'woocommerce-cart-nonce', false, false)
            . element('button', ['name' => 'mizzey_restore', 'class' => 'mizzey-cart__link'], esc_html__('Undo', 'mizzey-site')));
    }
    // Both rails, the other one hidden, so emptying or filling the cart in place shows what a fresh load shows.
    $rail = static fn (string $name, string $html, bool $shown): string => '' === $html ? ''
        : (string) preg_replace('/^<(\w+)/', '<$1' . attributes(['data-cart-rail' => $name, 'hidden' => ! $shown]), ltrim($html), 1);
    $html = element('div', ['class' => $empty ? 'mizzey-cart mizzey-cart--empty' : 'mizzey-cart'],
        $undo . contents($cart, $notices, $attention, saved_section(true)) . $rail('popular', popular(), $empty) . $rail('suggestions', $empty ? '' : suggestions($cart), ! $empty));
    // A changed price shown once is the price the line keeps from now on (C9).
    if (class_exists(CartAttention::class)) {
        CartAttention::seen($cart, $attention);
    }
    return $html;
}

/**
 * The notices above the lines (072 D4, D7, F2, F3): the lines that need attention, an item removed (no longer sold, or
 * changed since it was added) and the quantities lowered when the carts joined, together in one notice that names them,
 * or the one alone in its own; the carts joined, when nothing else is said; then one of WooCommerce's other notices (the
 * no-script changes) in the site's notice, never a stack: the last error, else an Undo, else, with none of ours above,
 * the last said, else, however many adds, "Added to your cart" as C1-Notices draws it, without its link to this page. The stock findings themselves are said on their lines.
 * WooCommerce's are cleared once shown; a dropped item is kept apart from them until a page tells it (CartAttention).
 *
 * @param array<string,array{state:string,plus_off:bool,holds:bool,added:?float,now:float}> $attention
 */
function notices(array $attention = [], ?\WC_Cart $cart = null): string
{
    if (! function_exists('wc_get_notices')) {
        return '';
    }
    $html    = '';
    $error   = '';
    $undo    = '';
    $added   = false;
    foreach (['error' => 'error', 'success' => 'success', 'notice' => 'info'] as $kind => $type) {
        foreach ((array) wc_get_notices($kind) as $said) {
            $data = is_array($said) ? (array) ($said['data'] ?? []) : [];
            if (class_exists(CartStock::class) && isset($data[CartStock::FINDING])) {
                continue;
            }
            $raw  = (string) (is_array($said) ? ($said['notice'] ?? '') : $said);
            $args = ['type' => $type, 'close' => false];
            // A link in the notice (WooCommerce's "Undo?") becomes the notice's own action.
            if (preg_match('/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $raw, $link)) {
                if ('success' === $kind && preg_match('/\bwc-forward\b/', $link[0])) {
                    $added = true;
                    continue;
                }
                $url   = html_entity_decode($link[2], ENT_QUOTES, 'UTF-8');
                $label = $url === wc_get_cart_url() ? '' : trim(html_entity_decode(wp_strip_all_tags($link[3]), ENT_QUOTES, 'UTF-8'));
                $raw   = str_replace($link[0], '', $raw);
                // The removal the script says as a toast, in the same words (C1-Notices).
                if (str_contains($url, 'undo_item=')) {
                    $label = __('Undo', 'mizzey-site');
                    $raw   = '' !== ($name = removed_name($url)) ? esc_html(sprintf(__('%s removed.', 'mizzey-site'), isolated($name))) : $raw;
                }
                $args += '' === $label ? [] : ['action' => ['url' => $url, 'label' => $label]];
            }
            $text = trim(html_entity_decode(wp_strip_all_tags($raw), ENT_QUOTES, 'UTF-8'));
            if ('' === $text) {
                continue;
            }
            $html = notice($args + ['text' => $text]);
            if ('error' === $kind) {
                $error = $html;
            } elseif (str_contains($args['action']['url'] ?? '', 'undo_item=')) {
                $undo = $html;
            }
        }
    }
    $strong = '' !== $error ? $error : $undo;
    $html   = '' !== $strong ? $strong : $html;
    wc_clear_notices();
    // F2 stays until it is said (first() clears it when it draws it), for 24 hours at most.
    $joined = class_exists(CartMerge::class) && CartMerge::together();

    $cut     = class_exists(CartAttention::class) ? CartAttention::take('page') : [];
    $dropped = class_exists(CartAttention::class) ? CartAttention::dropped() : ['changed' => [], 'gone' => []];
    // By record id, so the row finds its line (two items can share a name).
    $lowered = class_exists(CartMerge::class) ? CartMerge::lowered() : [];
    $first   = first($attention, $cart, $dropped['gone'], $lowered, $joined && '' === $html && ! $added, $cut, $dropped['changed']);
    if ($added && '' === $first . $html) {
        return notice(['type' => 'cart', 'text' => __('Added to your cart', 'mizzey-site')]);
    }

    return '' === $first ? $html : $first . $strong;
}

/**
 * The first notice (D4, D7, F2, F3, U3), from what the lines need and what was said for them, so the page and its
 * in-place answers draw the same one.
 *
 * @param array<string,array{state:string}> $attention CartAttention::lines()
 * @param list<string> $gone
 * @param list<array{0:int,1:string}> $lowered Record id and name, the carts joined.
 * @param array<string,string> $cut Line key and name, lowered by a Store API read.
 * @param list<string> $changed Names, removed because the product changed.
 */
function first(array $attention, ?\WC_Cart $cart, array $gone = [], array $lowered = [], bool $joined = false, array $cut = [], array $changed = []): string
{
    if (! class_exists(CartAttention::class)) {
        return '';
    }
    $listed = array_filter($attention, static fn (array $one): bool => CartAttention::listed($one['state']));
    $form   = CartAttention::form(count($listed), count($gone) + count($changed), count($lowered) + count($cut));
    $name   = $lowered[0][1] ?? '';
    if ('lowered' === $form && [] !== $cut) {
        // Named as the line is now, in the page's language, as the grouped row names it.
        $product = $cart instanceof \WC_Cart ? ($cart->get_cart()[(string) array_key_first($cut)]['data'] ?? null) : null;
        $name    = $product instanceof \WC_Product ? wp_strip_all_tags($product->get_title()) : (string) reset($cut);
    }
    $first  = match ($form) {
        'grouped' => attention($listed, $gone, $lowered, $cart, $cut, $changed),
        'gone'    => notice(['type' => 'info', 'text' => [] === $changed ? __('An item is no longer sold and was removed from your cart.', 'mizzey-site')
            /* translators: %s: a product's name. */
            : sprintf(__('%s changed since you added it and was removed from your cart.', 'mizzey-site'), isolated($changed[0]))]),
        /* translators: %s: a product's name. */
        'lowered' => notice(['type' => 'info', 'text' => sprintf(__('We lowered the quantity of %s to what is available.', 'mizzey-site'), isolated($name))]),
        // F2: the saved cart and the guest's items together, said only when nothing else is (the icon is the cart).
        default   => $joined ? together() : '',
    };

    return '' === $first ? '' : marked($first, 'mizzey-cart__notice');
}

/** A name in a sentence, isolated in the page's direction: one in the other script reads in its own order. */
function isolated(string $name): string
{
    return (is_rtl() ? "\u{2067}" : "\u{2066}") . $name . "\u{2069}";
}

/** The product WooCommerce's Undo link brings back, named in the page's language; '' when the cart no longer has it. */
function removed_name(string $undo): string
{
    parse_str((string) wp_parse_url($undo, PHP_URL_QUERY), $asked);
    $line    = function_exists('WC') && WC()->cart ? (WC()->cart->get_removed_cart_contents()[(string) ($asked['undo_item'] ?? '')] ?? []) : [];
    $id      = (int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0));
    $product = $id > 0 ? wc_get_product(same($id)) : null;

    return $product instanceof \WC_Product ? wp_strip_all_tags($product->get_title()) : '';
}

/** F2, drawn now, so it is not said again. */
function together(): string
{
    if (class_exists(CartMerge::class)) {
        CartMerge::said();
    }

    return notice(['type' => 'cart', 'text' => __('Your saved cart and the items you just added are together here.', 'mizzey-site')]);
}

/**
 * A notice with one more class, put first in its class list (the site's notice takes no class of its own).
 */
function marked(string $notice, string $class): string
{
    $at = strpos($notice, 'mizzey-notice');

    return false === $at ? $notice : substr_replace($notice, $class . ' ', $at, 0);
}

/**
 * D7, the closed grouped notice: a lead sentence, then one row a line or item, its name (a link that brings the line
 * into view; an item no longer sold has no line) and what is wrong with it. It stays until the lines are put right.
 *
 * @param array<string,array{state:string}> $listed
 * @param list<string> $gone
 * @param list<array{0:int,1:string}> $lowered Record id and name.
 * @param list<string> $changed
 */
function attention(array $listed, array $gone, array $lowered, ?\WC_Cart $cart, array $cut = [], array $changed = []): string
{
    $reasons = [
        CartAttention::OVER        => __(': too many, lower the quantity', 'mizzey-site'),
        CartAttention::OUT         => __(': out of stock', 'mizzey-site'),
        CartAttention::UNCONFIRMED => __(': could not be confirmed', 'mizzey-site'),
        CartAttention::PRICE       => __(': the price changed', 'mizzey-site'),
    ];
    $names   = [];
    $records = [];
    foreach ($cart instanceof \WC_Cart ? $cart->get_cart() : [] as $key => $line) {
        if (($line['data'] ?? null) instanceof \WC_Product) {
            $names[(string) $key] = wp_strip_all_tags($line['data']->get_title());
            $records[(string) $key] = same((int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0)));
        }
    }
    // The name and its reason are one run of text, so the reason flows on after the name (U6).
    // A long name takes two lines at most, as in a sentence; the colon goes with it, so no line begins with one.
    $row = static function (string $name, string $reason, string $key = ''): string {
        $class = '' !== $key ? '' : 'mizzey-cart__attention-name';
        if (mb_strlen($name) >= 60) {
            $class  = trim($class . ' mizzey-notice__name');
            $name  .= str_starts_with($reason, ':') ? ':' : '';
            $reason = ' ' . ltrim($reason, ': ');
        }
        $named = element('' !== $key ? 'a' : 'span', ['class' => '' !== $class ? $class : null, 'href' => '' !== $key ? '#mizzey-cart-' . $key : null], esc_html($name));

        return element('li', [], element('span', [], $named . element('span', ['class' => 'mizzey-cart__attention-why'], esc_html($reason))));
    };
    $rows = '';
    foreach ($listed as $key => $one) {
        $rows .= $row($names[$key] ?? '', $reasons[$one['state']] ?? '', (string) $key);
    }
    foreach ($lowered as [$record, $name]) {
        // By record across languages (C6), named as the line is now, in the page's language.
        $key   = $record > 0 ? (string) array_search(same($record), $records, true) : '';
        $rows .= $row('' !== $key ? ($names[$key] ?? $name) : $name, __(': quantity lowered when your carts joined', 'mizzey-site'), $key);
    }
    foreach ($cut as $key => $name) {
        $rows .= $row($names[$key] ?? $name, __(': quantity lowered to what is available', 'mizzey-site'), (string) $key);
    }
    foreach ($gone as $name) {
        $rows .= $row($name, __(': no longer sold, removed', 'mizzey-site'));
    }
    foreach ($changed as $name) {
        $rows .= $row($name, __(': changed since you added it, removed', 'mizzey-site'));
    }
    $text = element('div', ['class' => 'mizzey-notice__text'],
        element('p', ['class' => 'mizzey-cart__attention-title'], esc_html__('Some items in your cart need your attention.', 'mizzey-site'))
        . element('ul', ['class' => 'mizzey-cart__attention', 'role' => 'list'], $rows));
    // The site's notice with its text part given the list, which a notice's one line of text cannot hold.
    $html  = notice(['type' => 'warning', 'close' => false, 'text' => '']);
    $html  = marked($html, 'mizzey-cart__notice--grouped');
    $empty = element('span', ['class' => 'mizzey-notice__text'], '');
    $at    = strpos($html, $empty);
    return false === $at ? $html : substr_replace($html, $text, $at, strlen($empty));
}

/** A product's record in the page's language, so a record kept in one language finds its line in another (C6). */
function same(int $record): int
{
    return $record > 0 ? (int) apply_filters('wpml_object_id', $record, get_post_type($record) ?: 'product', true) : $record;
}

/**
 * The place the notices stand in, above the lines; none without one. Their Close is the cart's own (cart-page.js): it
 * closes the place too, which the shared one (ui.js) would leave as a hole.
 */
function above(string $notices): string
{
    return '' === $notices ? '' : element('div', ['class' => 'mizzey-cart__notices'], str_replace(' data-wp-on--click="actions.dismiss"', '', $notices));
}

/**
 * @param array<string,array{state:string,plus_off:bool,holds:bool,added:?float,now:float}> $attention
 * @param ?string $saves The saved list, or null to keep the one on the page (an in-place answer to a cart change).
 */
function contents(\WC_Cart $cart, string $notices, array $attention = [], ?string $saves = null): string
{
    $saves ??= element('div', ['data-saved-keep' => '', 'hidden' => true], '');
    $spot = element('div', ['class' => 'mizzey-cart__toasts-spot'], '');
    if ($cart->is_empty()) {
        return $notices . empty_cart(class_exists(SavedForLater::class) && SavedForLater::count() > 0) . $saves . $spot;
    }
    $out    = array_keys(array_filter($attention, static fn (array $one): bool => CartAttention::OUT === $one['state']));
    $totals = totals($cart, array_map('strval', $out));
    // D8: a line that holds the order holds Checkout; F1: a guest is told no account is needed.
    $held   = [] !== array_filter($attention, static fn (array $one): bool => $one['holds']);
    $guest  = ! is_user_logged_in();
    return element('div', ['class' => 'mizzey-cart__head'],
        element('h1', ['class' => 'mizzey-cart__title', 'tabindex' => '-1'], esc_html__('Your cart', 'mizzey-site'))
        . element('span', ['class' => 'mizzey-cart__count'], esc_html(count_label($cart->get_cart_contents_count())))
        . element('button', ['class' => implode(' ', ['mizzey-cart__link', 'mizzey-cart__clear']), 'form' => 'mizzey-cart-form', 'name' => 'mizzey_clear', 'value' => '1'], esc_html__('Remove all', 'mizzey-site')))
        // The saved list follows the summary: below 1024 the page reads lines, summary, saved; from 1024 the grid stands
        // it under the lines, in their column (cart-page.css).
        . element('div', ['class' => 'mizzey-cart__grid'], $notices . delivery($totals['bar'] ?? null, 'top') . lines($cart, $attention) . summary($totals, codes($cart, $totals), $held, $guest) . $saves)
        . bar($totals, $held, $guest);
}

/** "4 items", in the words the mini cart uses. */
function count_label(int $count): string
{
    /* translators: %d: how many items the cart holds, beside the mini cart's title ("Your cart 4 items"). */
    return sprintf(_nx('%d item', '%d items', $count, 'mini cart count', 'mizzey-site'), $count);
}

/** An amount as the shop shows prices, its digits left to right in Arabic too. */
function money(float $amount, bool $less = false): string
{
    $price = wc_price($amount);
    if ('ar' === apply_filters('wpml_current_language', substr(get_locale(), 0, 2))) {
        // The currency keeps the page's direction; the digits, and a saving's sign, are isolated left to right.
        $price = (string) preg_replace('/<bdi>(.*?)([0-9][0-9,.]*)(.*?)<\/bdi>/su', '<bdi>$1<span dir="ltr">' . ($less ? '−' : '') . '$2</span>$3</bdi>', $price);
        return element('span', ['class' => 'mizzey-cart__money'], wp_kses($price, ['span' => ['class' => true, 'dir' => true], 'bdi' => []]));
    }

    return element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-cart__money'], ($less ? '−' : '') . wp_kses($price, ['span' => ['class' => true], 'bdi' => []]));
}

/** Whether prices are shown with tax in the cart (WooCommerce's setting). */
function with_tax(\WC_Cart $cart): bool
{
    return $cart->display_prices_including_tax();
}

/** A line's price for its quantity, as charged before any code. */
function line_total(array $line, \WC_Cart $cart): float
{
    return (float) $line['line_subtotal'] + (with_tax($cart) ? (float) $line['line_subtotal_tax'] : 0.0);
}

/** A product's regular price for one, shown as the cart shows prices. */
function regular_each(\WC_Product $product, \WC_Cart $cart): float
{
    $regular = (float) $product->get_regular_price();
    if ($regular <= 0) {
        return 0.0;
    }
    $args = ['qty' => 1, 'price' => $regular];

    return (float) (with_tax($cart) ? wc_get_price_including_tax($product, $args) : wc_get_price_excluding_tax($product, $args));
}

/** The option values of a line, as the shop names them, whatever the attribute: "Rain", "Large, Blue". */
function options(array $line): string
{
    $values  = [];
    $product = $line['data'];
    foreach ((array) ($line['variation'] ?? []) as $name => $value) {
        $value    = (string) $value;
        $taxonomy = wc_attribute_taxonomy_name(str_replace('attribute_pa_', '', urldecode((string) $name)));
        if (taxonomy_exists($taxonomy)) {
            $term  = get_term_by('slug', $value, $taxonomy);
            $value = $term instanceof \WP_Term ? $term->name : $value;
        } else {
            $value = (string) apply_filters('woocommerce_variation_option_name', $value, null, $taxonomy, $product);
        }
        if ('' !== $value) {
            $values[] = $value;
        }
    }
    foreach ((array) apply_filters('woocommerce_get_item_data', [], $line) as $data) {
        $shown = wp_strip_all_tags((string) ($data['display'] ?? $data['value'] ?? ''));
        if ('' !== $shown) {
            $values[] = $shown;
        }
    }

    /* translators: the separator between a cart line's option values, such as "Large, Blue". */
    return implode(_x(', ', 'option values', 'mizzey-site'), $values);
}

/** The lines, in WooCommerce's own cart form so that they work without a script, and "Continue shopping". */
/** @param array<string,array{state:string,plus_off:bool,holds:bool,added:?float,now:float}> $attention */
function lines(\WC_Cart $cart, array $attention = []): string
{
    $items = '';
    $forms = '';
    foreach ($cart->get_cart() as $key => $line) {
        $product = $line['data'] ?? null;
        if (! $product instanceof \WC_Product || (int) $line['quantity'] < 1) {
            continue;
        }
        $items .= line((string) $key, $line, $product, $cart, $attention[(string) $key] ?? null);
        $forms .= saved_form(['mizzey_saved_key' => (string) $key], 'mizzey-save-' . $key);
    }

    return element('section', ['class' => 'mizzey-cart__lines', 'aria-label' => __('Items in your cart', 'mizzey-site')],
        element('form', ['class' => 'mizzey-cart__form', 'id' => 'mizzey-cart-form', 'method' => 'post', 'action' => esc_url(wc_get_cart_url())],
            element('ul', ['class' => 'mizzey-cart__list', 'role' => 'list'], $items)
            . '<input type="hidden" name="update_cart" value="1">'
            . wp_nonce_field('woocommerce-cart', 'woocommerce-cart-nonce', false, false))
        // Save for later posts its own form (forms do not nest); the line's button names it.
        . $forms
        . element('div', ['class' => 'mizzey-cart__toasts-spot'], '')
        . element('a', ['class' => 'mizzey-cart__continue', 'href' => esc_url(continue_url())],
            icon('back', ['size' => 20]) . element('span', [], esc_html__('Continue shopping', 'mizzey-site'))));
}

/** Where "Continue shopping" and "Start shopping" lead: the shop. */
function continue_url(): string
{
    $shop = wc_get_page_permalink('shop');

    return '' !== $shop ? $shop : home_url('/');
}

/** @param array{state:string,plus_off:bool,holds:bool,added:?float,now:float}|null $attention */
function line(string $key, array $line, \WC_Product $product, \WC_Cart $cart, ?array $attention = null): string
{
    $state   = (string) ($attention['state'] ?? '');
    $out     = class_exists(CartAttention::class) && CartAttention::OUT === $state;
    $qty     = (int) $line['quantity'];
    $total   = line_total($line, $cart);
    $each    = $total / max(1, $qty);
    $regular = regular_each($product, $cart);
    $url     = $product->is_visible() ? (string) $product->get_permalink($line) : '';
    $name    = wp_strip_all_tags($product->get_title());
    // The srcset gives a sharp picture at 2x for the TILE_SIZES it is shown at.
    $tile    = $product->get_image('woocommerce_gallery_thumbnail', ['class' => 'mizzey-cart__image', 'alt' => '', 'loading' => 'lazy', 'sizes' => vsprintf('%s %s, %s', TILE_SIZES)]);
    $tile    = '' !== $url
        ? element('a', ['class' => 'mizzey-cart__tile', 'href' => esc_url($url), 'tabindex' => '-1', 'aria-hidden' => 'true'], $tile)
        : element('span', ['class' => 'mizzey-cart__tile', 'aria-hidden' => 'true'], $tile);
    $options = options($line);

    $under = '';
    if ($qty > 1) {
        /* translators: %s: the price of one, such as EGP 1,750. */
        $under .= element('span', ['class' => 'mizzey-cart__each'], sprintf(esc_html__('%s each', 'mizzey-site'), money($each)));
    }
    if ($regular > $each + 0.004) {
        $under .= element('s', ['class' => 'mizzey-cart__was'], element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('Was', 'mizzey-site')) . ' ' . money($regular * $qty));
    }

    return element('li', ['class' => trim('mizzey-cart__line' . ('' !== $state ? ' mizzey-cart__line--' . $state : '')), 'data-key' => $key],
        $tile
        . element('div', ['class' => 'mizzey-cart__main'],
            ('' !== $url ? element('a', ['class' => 'mizzey-cart__name', 'id' => 'mizzey-cart-' . $key, 'href' => esc_url($url)], esc_html($name)) : element('span', ['class' => 'mizzey-cart__name', 'id' => 'mizzey-cart-' . $key], esc_html($name)))
            . ('' !== $options ? element('p', ['class' => 'mizzey-cart__options'], esc_html($options)) : '')
            . element('div', ['class' => 'mizzey-cart__row'],
                element('div', ['class' => 'mizzey-cart__prices'], element('span', ['class' => 'mizzey-cart__price'], money($total)) . $under)
                // D3: out of stock, no stepper; its amount is left out of the total.
                . ($out ? element('span', ['class' => 'mizzey-cart__uncounted'], esc_html__('Not counted in your total', 'mizzey-site'))
                    : stepper($key, $qty, $name, (bool) ($attention['plus_off'] ?? false))))
            . says($state, $attention, $product, $cart)
            . element('div', ['class' => 'mizzey-cart__links'],
                element('a', [
                    'class'      => 'mizzey-cart__link',
                    'href'       => esc_url(wc_get_cart_remove_url($key)),
                    /* translators: %s: a product's name. */
                    'aria-label' => sprintf(__('Remove %s', 'mizzey-site'), $name),
                ], esc_html__('Remove', 'mizzey-site'))
                . (class_exists(SavedForLater::class) ? element('button', [
                    'class' => implode(' ', ['mizzey-cart__link', 'mizzey-cart__save']), 'type' => 'submit', 'form' => 'mizzey-save-' . $key,
                    'name' => 'mizzey_saved', 'value' => 'save', 'aria-describedby' => 'mizzey-cart-' . $key,
                ], esc_html__('Save for later', 'mizzey-site')) : '')
                . element('button', [
                    'class' => implode(' ', ['mizzey-cart__link', 'mizzey-cart__move']), 'type' => 'submit', 'name' => 'mizzey_move', 'value' => $key,
                    'aria-describedby' => 'mizzey-cart-' . $key,
                ], esc_html__('Move to wishlist', 'mizzey-site')))));
}

/**
 * The drawn stepper. Without a script each button sends WooCommerce's cart form with its line's new quantity; one
 * at a time, so only that line changes. Minus waits at one: taking the last one away is Remove.
 */
function stepper(string $key, int $qty, string $name, bool $most = false): string
{
    $field = 'cart[' . $key . '][qty]';
    $step  = static fn (string $class, string $label, string $icon, int $to, bool $off): string => element('button', [
        'type'       => 'submit',
        'class'      => 'mizzey-stepper__button ' . $class,
        'name'       => $field,
        'value'      => (string) $to,
        'aria-label' => $label,
        'disabled'   => $off,
    ], icon($icon, ['size' => 22]));

    return element('span', [
        'class'      => implode(' ', ['mizzey-stepper', 'mizzey-cart__stepper']),
        'role'       => 'group',
        /* translators: %s: a product's name. */
        'aria-label' => sprintf(__('Quantity of %s', 'mizzey-site'), $name),
    ],
        $step('mizzey-cart__less', __('Decrease quantity', 'mizzey-site'), 'minus', $qty - 1, $qty <= 1)
        . element('span', ['class' => 'mizzey-stepper__value', 'dir' => 'ltr'], element('span', ['class' => 'mizzey-cart__qty'], esc_html((string) $qty)) . loader(['label' => __('Updating', 'mizzey-site')]))
        . $step('mizzey-cart__more', __('Increase quantity', 'mizzey-site'), 'plus', $qty + 1, $most));
}

/**
 * The sentence under a line that needs attention (072 D1 to D6): at its limit, quiet and at the end; too many and out of
 * stock, an alert; stock not confirmed and a price changed since it was added, told with their own icon.
 *
 * @param array{state:string,added:?float,now:float}|null $attention
 */
function says(string $state, ?array $attention, \WC_Product $product, \WC_Cart $cart): string
{
    if ('' === $state || ! class_exists(CartAttention::class)) {
        return '';
    }
    $shown = static function (float $price) use ($product, $cart): float {
        $args = ['qty' => 1, 'price' => $price];
        return (float) (with_tax($cart) ? wc_get_price_including_tax($product, $args) : wc_get_price_excluding_tax($product, $args));
    };
    [$text, $icon, $alert] = match ($state) {
        CartAttention::LIMIT       => [esc_html_x('You have reached the limit for this item', 'cart', 'mizzey-site'), '', false],
        CartAttention::OVER        => [esc_html__('We do not have that many. Please lower the quantity.', 'mizzey-site'), 'alert', true],
        CartAttention::OUT         => [esc_html__('This item is out of stock. Remove it or move it to your wishlist.', 'mizzey-site'), 'alert', true],
        CartAttention::UNCONFIRMED => [esc_html__('We could not confirm that this is in stock. Please try again in a few minutes.', 'mizzey-site'), 'alert', false],
        CartAttention::PRICE       => [sprintf(
            /* translators: 1: the price of one when it was added; 2: the price of one now. As in "The price changed from EGP 3,400 to EGP 3,500 since you added it." */
            esc_html__('The price changed from %1$s to %2$s since you added it.', 'mizzey-site'),
            money($shown((float) ($attention['added'] ?? 0.0))),
            money($shown((float) ($attention['now'] ?? 0.0)))
        ), 'info', false],
        default                    => ['', '', false],
    };
    if ('' === $text) {
        return '';
    }

    return element('p', ['class' => implode(' ', ['mizzey-cart__says', 'mizzey-cart__says--' . $state]), 'role' => $alert ? 'alert' : null],
        ('' !== $icon ? icon($icon, ['size' => 16]) : '') . element('span', [], $text));
}

/**
 * What the summary shows, as the boards add it up (C1-Cart-Desktop A7: 10,770, -230, 10,540): the subtotal at the
 * regular prices, the offers saved, any discount, the delivery and the total paid. Delivery is "Free" when the rule
 * gives it (FreeShippingProgress), with or without an address; otherwise it is priced only once the shopper's address
 * names a city and a rate is chosen, and until then it is neither shown nor counted in the total.
 *
 * @return array{subtotal:float,saved:float,discount:float,delivery:?float,free:bool,known:bool,needs:bool,total:float}
 */
function totals(\WC_Cart $cart, array $out = []): array
{
    $tax   = with_tax($cart);
    $saved = 0.0;
    // D3: a line out of stock is not counted, neither its price nor what it would save.
    $less = $lessTotal = $lessOff = 0.0;
    foreach ($cart->get_cart() as $key => $line) {
        if (in_array((string) $key, $out, true)) {
            $less      += line_total($line, $cart);
            $lessTotal += (float) $line['line_total'] + (float) $line['line_tax'];
            // What the codes took off this line, which its discount rows no longer count either.
            $lessOff   += (float) $line['line_subtotal'] - (float) $line['line_total'] + ($tax ? (float) $line['line_subtotal_tax'] - (float) $line['line_tax'] : 0.0);
            continue;
        }
        if ($line['data'] instanceof \WC_Product) {
            $saved += max(0.0, regular_each($line['data'], $cart) * (int) $line['quantity'] - line_total($line, $cart));
        }
    }
    $saved = round($saved, wc_get_price_decimals());
    // What WooCommerce counts in the total for delivery, whatever the tax display.
    $shipping = (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
    $needs    = $cart->needs_shipping();
    $customer = WC()->customer;
    $rated    = false;
    foreach (WC()->shipping()->get_packages() as $package) {
        $rated = $rated || ! empty($package['rates']);
    }
    $known    = $needs && $rated && $customer instanceof \WC_Customer && '' !== trim((string) $customer->get_shipping_city());
    // With an address, the real rate decides; without one, only a free delivery every zone would give (the rate
    // WooCommerce chose is then the shop's own location's, a guess).
    // An out of stock line counts towards no free delivery minimum (D3), so a free rate only it reaches is not free.
    $free     = $needs && ($known ? $shipping <= 0.0 && ([] === $out || (class_exists(FreeShippingProgress::class) && FreeShippingProgress::of($cart, $out)['free']))
        : (class_exists(FreeShippingProgress::class) && FreeShippingProgress::everywhere($cart, $out)));
    $total    = (float) $cart->get_total('edit') - $lessTotal;
    $automatic = class_exists(AutomaticPromotions::class) ? AutomaticPromotions::automaticCodes() : [];
    $codes = $offers = [];
    foreach ($cart->get_applied_coupons() as $code) {
        $amount = (float) $cart->get_coupon_discount_amount($code, ! $tax);
        if (in_array(wc_format_coupon_code($code), $automatic, true)) {
            // "Offer" in the shopper's language (owner's ruling): staff write the description in one language only.
            $offers[] = [__('Offer', 'mizzey-site'), $amount];
        } else {
            $codes[$code] = $amount;
        }
    }
    // D3: the rows show what the counted lines save, so they add up to the total.
    if ($lessOff > 0.0 && class_exists(CartAttention::class)) {
        $cut    = CartAttention::shares(array_merge(array_values($codes), array_column($offers, 1)), $lessOff, wc_get_price_decimals());
        $codes  = array_combine(array_keys($codes), array_slice($cut, 0, count($codes))) ?: [];
        $offers = array_map(static fn (array $offer, float $amount): array => [$offer[0], $amount], $offers, array_slice($cut, count($codes)));
    }
    $shown = delivery_known($known, $free, $shipping, $needs);

    return [
        'subtotal' => (float) $cart->get_subtotal() + ($tax ? (float) $cart->get_subtotal_tax() : 0.0) + $saved - $less,
        'saved'    => $saved,
        'discount' => max(0.0, (float) $cart->get_discount_total() + ($tax ? (float) $cart->get_discount_tax() : 0.0) - $lessOff),
        // Each code the shopper entered with its saving (C2), and each automatic promotion by its name (C5).
        'codes'    => $codes,
        'offers'   => $offers,
        // A zero rate is free only when the lines counted earn it (D3); otherwise it is priced at checkout.
        'delivery' => $known && ($free || $shipping > 0.0) ? $shipping : null,
        // The free delivery box (B1 to B4), from the store's rule and the lines the total counts.
        'bar'      => $needs && class_exists(FreeShippingProgress::class) ? FreeShippingProgress::bar(FreeShippingProgress::of($cart, $out)) : null,
        'free'     => $free,
        'known'    => $shown,
        'needs'    => $needs,
        // Until delivery is known, the total leaves out the price WooCommerce works out for the shop's own location.
        'total'    => $shown ? $total : max(0.0, $total - $shipping),
    ];
}

/**
 * Whether delivery is in the total: when the Delivery row shows a price or "Free", or nothing is delivered (FR-005).
 * A zero rate only a line out of stock earned is not free (D3), so the row says "Worked out at checkout" and the
 * total is "Total before delivery".
 */
function delivery_known(bool $known, bool $free, float $shipping, bool $needs): bool
{
    return ($known && ($free || $shipping > 0.0)) || $free || ! $needs;
}

function total_label(array $totals): string
{
    return $totals['known'] ? __('Total', 'mizzey-site') : __('Total before delivery', 'mizzey-site');
}

/** The shared button with one more class of this page's. */
function classed(string $html, string $class): string
{
    return (string) preg_replace('/class="mizzey-button\s/', 'class="mizzey-button ' . $class . ' ', $html, 1);
}

function row(string $label, string $value, string $class = '', bool $html = false): string
{
    return element('div', ['class' => trim('mizzey-cart__sum ' . $class)], element('dt', [], $html ? $label : esc_html($label)) . element('dd', [], $value));
}

/** A code as the shopper typed it in capitals, left to right in both languages. */
function code_name(string $code): string
{
    return element('bdi', ['dir' => 'ltr'], esc_html(wc_strtoupper($code)));
}

/** "Have a code?", its field, or the applied code's chip (C1 to C4). Without a script the field is WooCommerce's form. */
function codes(\WC_Cart $cart, array $t): string
{
    $dropped = class_exists(CartChanges::class) ? CartChanges::droppedNote() : null;
    $applied = array_keys($t['codes'] ?? []);
    $chips = '';
    foreach ($applied as $code) {
        $code   = (string) $code;
        $shown  = wc_strtoupper($code);
        $amount = (float) ($t['codes'][$code] ?? 0.0);
        // A code that takes nothing off (free delivery) shows the code alone, never "-EGP 0".
        $text = $amount > 0
            /* translators: 1: the discount code; 2: what it takes off, as in "SAVE10, -EGP 100". Only the comma is translated. */
            ? sprintf(esc_html_x('%1$s, %2$s', 'applied code and its saving', 'mizzey-site'), code_name($code), money($amount, true))
            : code_name($code);
        $chips .= element('div', ['class' => 'mizzey-cart__code-row'],
            element('span', ['class' => 'mizzey-cart__code-label'], esc_html__('Code applied', 'mizzey-site'))
            . element('span', ['class' => 'mizzey-cart__code-chip', 'tabindex' => '-1', 'data-code' => $code],
                // A long code is cut short on screen; its title and the remove label carry it whole.
                element('span', ['class' => 'mizzey-cart__code-text', 'title' => $shown], $text)
                . element('a', [
                    'class' => 'mizzey-cart__code-remove',
                    'href' => esc_url(add_query_arg('remove_coupon', rawurlencode($code), wc_get_cart_url())),
                    'data-code' => $code,
                    /* translators: %s: the discount code */
                    'aria-label' => sprintf(__('Remove code %s', 'mizzey-site'), $shown),
                ], icon('close', ['size' => 16]))));
    }
    // With combining off a held code is replaced, so its chip stands alone; with it on, "Have a code?" stays.
    if ($chips && ! (class_exists(Combination::class) && Combination::allowed())) {
        return element('div', ['class' => implode(' ', ['mizzey-cart__code', 'mizzey-cart__code--applied'])], $chips);
    }
    $open = null !== $dropped;
    // novalidate: an empty code is refused under the field by cart-page.js (and checkout-page.js), never by the
    // browser's own bubble; without a script the server answers with the same field error.
    $form = element('form', ['class' => 'mizzey-cart__code-form', 'id' => 'mizzey-cart-code', 'method' => 'post', 'action' => esc_url(wc_get_cart_url()), 'novalidate' => true, 'hidden' => ! $open],
        wp_nonce_field('woocommerce-cart', 'woocommerce-cart-nonce', false, false)
        . code_field($open ? wc_strtoupper((string) $dropped['code']) : '', $open ? (string) $dropped['note'] : '')
        . classed(button(['label' => __('Apply', 'mizzey-site'), 'variant' => 'secondary', 'type' => 'submit', 'attrs' => ['name' => 'apply_coupon', 'value' => '1']]), 'mizzey-cart__code-apply'));
    $toggle = element('button', ['type' => 'button', 'class' => 'mizzey-cart__code-toggle', 'aria-expanded' => 'false', 'aria-controls' => 'mizzey-cart-code', 'hidden' => $open],
        element('span', [], esc_html__('Have a code?', 'mizzey-site')) . icon('down', ['size' => 24]));
    return element('div', ['class' => 'mizzey-cart__code'], $chips . $toggle . $form);
}

/** The code field, plain or with the sentence that refused the code (C3). */
function code_field(string $value, string $error): string
{
    return field([
        'id' => 'mizzey-cart-code-field', 'name' => 'coupon_code', 'label' => __('Discount code', 'mizzey-site'),
        'value' => $value, 'error' => $error, 'dir' => 'ltr', 'autocomplete' => 'off', 'required' => true,
        'modifier' => 'mizzey-cart__code-field',
    ]);
}

/**
 * The free delivery box (B1 to B4), in the mini cart's look: the money rule ("Add EGP 530 more for free delivery"), the
 * items rule ("Add 1 more item for free delivery"), or reached; nothing where the store has no rule (B4). Drawn twice,
 * above the lines for a phone and in the summary from a tablet up; the stylesheet shows one.
 *
 * @param array{form:string,need:int|string|null,percent:int}|null $bar
 */
function delivery(?array $bar, string $place): string
{
    if (null === $bar) {
        return '';
    }
    $reached = 'reached' === $bar['form'];
    if ($reached) {
        $before = __('You have free delivery', 'mizzey-site');
        $after  = $strong = '';
    } else {
        /* translators: %s: an amount of money, such as EGP 530. */
        $sentence = __('Add %s more for free delivery', 'mizzey-site');
        $strong   = money((float) $bar['need']);
        if ('items' === $bar['form']) {
            /* translators: %s: how many more items, shown bold, such as "1 more item". */
            $sentence = __('Add %s for free delivery', 'mizzey-site');
            /* translators: %d: how many more items the cart needs for free delivery. */
            $strong   = esc_html(sprintf(_n('%d more item', '%d more items', (int) $bar['need'], 'mizzey-site'), (int) $bar['need']));
        }
        [$before, $after] = array_pad(explode('%s', $sentence, 2), 2, '');
    }
    $van = static fn (string $file, string $class): string => sprintf(
        '<img class="mizzey-minicart__van %s" src="%s" alt="" width="56" height="27" decoding="async">',
        esc_attr($class),
        esc_url(get_theme_file_uri('assets/images/' . $file))
    );
    /* translators: %d: a percentage, how far the cart is towards free delivery. */
    $label = $reached ? __('Free delivery reached', 'mizzey-site') : sprintf(__('%d percent of the way to free delivery', 'mizzey-site'), $bar['percent']);

    return element('div', [
        'class' => implode(' ', array_filter(['mizzey-minicart__delivery', 'mizzey-cart__delivery', 'mizzey-cart__delivery--' . $place, $reached ? 'is-reached' : ''])),
        'style' => sprintf('--mizzey-minicart-fill:%s', $bar['percent'] / 100),
    ],
        element('span', ['class' => 'mizzey-minicart__delivery-text'],
            element('span', ['class' => 'mizzey-minicart__delivery-tick'], icon('tick', ['size' => 18]))
            . element('span', [], esc_html($before))
            . ('' === $strong ? '' : element('strong', ['class' => 'mizzey-minicart__delivery-amount'], $strong))
            . element('span', [], esc_html($after)))
        . element('span', ['class' => 'mizzey-minicart__track', 'role' => 'img', 'aria-label' => $label],
            element('span', ['class' => 'mizzey-minicart__rail'], '') . element('span', ['class' => 'mizzey-minicart__fill'], '')
            . $van('van.webp', 'mizzey-minicart__van--ltr') . $van('van-rtl.webp', 'mizzey-minicart__van--rtl')
            . element('span', ['class' => 'mizzey-minicart__free'], esc_html__('Free', 'mizzey-site'))
            . element('span', ['class' => 'mizzey-minicart__tick'], icon('tick', ['size' => 12]))));
}

/** @param array{subtotal:float,saved:float,discount:float,delivery:?float,free:bool,known:bool,needs:bool,total:float} $t */
function summary(array $t, string $codes = '', bool $held = false, bool $guest = false): string
{
    $rows = row(__('Subtotal', 'mizzey-site'), money($t['subtotal']), 'mizzey-cart__sum--subtotal');
    if ($t['saved'] > 0) {
        $rows .= row(__('Saved on offers', 'mizzey-site'), money($t['saved'], true), implode(' ', ['mizzey-cart__sum--saved', 'mizzey-cart__sum--offers']));
    }
    foreach ($t['codes'] ?? [] as $code => $amount) {
        if ($amount <= 0) {
            continue;
        }
        /* translators: 1: "Discount"; 2: the discount code, as in "Discount, SAVE10". Only the comma is translated. */
        $label = sprintf(esc_html_x('%1$s, %2$s', 'discount row and its code', 'mizzey-site'), esc_html__('Discount', 'mizzey-site'), code_name((string) $code));
        $rows .= row($label, money($amount, true), implode(' ', ['mizzey-cart__sum--saved', 'mizzey-cart__sum--code']), true);
    }
    foreach ($t['offers'] ?? [] as [$name, $amount]) {
        if ($amount > 0) {
            $rows .= row($name, money($amount, true), implode(' ', ['mizzey-cart__sum--saved', 'mizzey-cart__sum--offer']));
        }
    }
    if ($t['needs']) {
        $delivery = $t['free'] ? esc_html__('Free', 'mizzey-site') : (null !== $t['delivery'] ? money($t['delivery']) : esc_html__('Worked out at checkout', 'mizzey-site'));
        $rows    .= row(__('Delivery', 'mizzey-site'), $delivery, null === $t['delivery'] && ! $t['free'] ? 'mizzey-cart__sum--later' : '');
    }

    return element('aside', ['class' => 'mizzey-cart__summary', 'aria-label' => __('Order summary', 'mizzey-site')],
        element('h2', ['class' => 'mizzey-cart__summary-title'], esc_html__('Order summary', 'mizzey-site'))
        . delivery($t['bar'] ?? null, 'summary')
        . $codes
        . element('dl', ['class' => 'mizzey-cart__sums'],
            $rows
            . row(total_label($t), money($t['total']), 'mizzey-cart__sum--total'))
        . checkout(['size' => 'large', 'block' => true], 'mizzey-cart__checkout', 'mizzey-cart__note', 'mizzey-cart-held', $held, $guest));
}

/**
 * Checkout and the line under it: held while a line needs putting right (072 D8, still reachable and told why with
 * aria-describedby), or, for a guest, that no account is needed (F1).
 */
function checkout(array $args, string $class, string $note, string $id, bool $held, bool $guest): string
{
    $label = __('Checkout', 'mizzey-site');
    if ($held) {
        return classed(button($args + ['label' => $label, 'attrs' => ['aria-disabled' => 'true', 'aria-describedby' => $id]]), $class)
            . element('p', ['class' => $note . ' mizzey-cart__note--held', 'id' => $id], esc_html__('Check the marked items before you continue.', 'mizzey-site'));
    }

    return classed(button($args + ['label' => $label, 'url' => wc_get_checkout_url()]), $class)
        . ($guest ? element('p', ['class' => $note], esc_html__('No account needed. You can check out as a guest.', 'mizzey-site')) : '');
}

/** "Add to your order": the related products staff set (018's CartSuggestions), on the built card. */
function suggestions(\WC_Cart $cart): string
{
    return ProductRail::render(array_map('intval', $cart->get_cross_sells()), ['heading' => __('Add to your order', 'mizzey-site')]);
}

/** The phone's Checkout bar, at the foot of the screen below 1024 wide. */
/** @param array{subtotal:float,saved:float,discount:float,delivery:?float,free:bool,known:bool,needs:bool,total:float} $t */
function bar(array $t, bool $held = false, bool $guest = false): string
{
    return element('div', ['class' => 'mizzey-cart-bar' . ($held || $guest ? ' mizzey-cart-bar--note' : '')],
        element('span', ['class' => 'mizzey-cart-bar__sum'],
            element('span', ['class' => 'mizzey-cart-bar__label'], esc_html(total_label($t)))
            . element('span', ['class' => 'mizzey-cart-bar__amount'], money($t['total'])))
        . checkout([], 'mizzey-cart-bar__checkout', 'mizzey-cart-bar__note', 'mizzey-cart-held-bar', $held, $guest));
}

/** The empty cart: the disc, the heading, one sentence, Start shopping, and the staff's "Popular now". */
function empty_cart(bool $saves = false): string
{
    return element('div', ['class' => implode(' ', ['mizzey-empty', 'mizzey-cart__empty'])],
        element('span', ['class' => 'mizzey-empty__disc', 'aria-hidden' => 'true'], icon('cart', ['size' => 40]))
        . element('h1', ['class' => implode(' ', ['mizzey-empty__title', 'mizzey-cart__empty-title']), 'tabindex' => '-1'], esc_html__('Your cart is empty', 'mizzey-site'))
        . element('p', ['class' => implode(' ', ['mizzey-empty__text', 'mizzey-cart__empty-text'])], $saves ? esc_html__('Your saved items are waiting below.', 'mizzey-site') : esc_html__('Add something you like and it will wait for you here.', 'mizzey-site'))
        . classed(button(['label' => __('Start shopping', 'mizzey-site'), 'size' => 'large', 'url' => continue_url()]), 'mizzey-cart__start'));
}

/**
 * Saved for later (specs/076, C1-Save-For-Later board): the Mizzey box, under the cart lines and under an empty cart.
 * A native disclosure: the lid is its summary (the supplied Coming soon picture, the heading with its count, "Not part
 * of your order"), the box holds the cards on Royal Indigo under one Cream wave and the light logo. Open as served; the
 * script folds it below 768 unless the cart is empty. Twelve or more saved items fold to the first row behind "Show all
 * N saved items". Each card: the picture, the current price (a drop struck with its label, a rise as "Was"), the name,
 * the options, the server's word on availability (never a stock figure) and the actions, each a plain form post that
 * the script answers in place. Nothing at all while nothing is saved.
 */
const SAVED_FOLD = 12;

/**
 * What the saved list says once on a view of the page (C1-Save-For-Later 6): kept for the script, which shows it as a
 * notice; saved_section() prints it over the box for a page without script.
 */
function saved_note(?string $set = null): string
{
    static $note = '';

    return $note = $set ?? $note;
}

/**
 * The shopper's saves as their cards need them, for the cart page or, with the place, the account's own page.
 *
 * @return list<array<string,mixed>>
 */
function saved_items(bool $viewed, string $place = ''): array
{
    $items = class_exists(SavedForLater::class) ? SavedForLater::items() : [];
    // A view of the page shows the list once; an in-place repaint is not another view.
    if ([] !== $items && $viewed && class_exists(Events::class)) {
        Events::queue(['event' => 'saved_list_viewed', 'count' => count($items)] + ('' !== $place ? ['place' => $place] : []));
    }
    // Back from a move refused for its quantity without script (SavedRoutes::back()): that card offers a number field.
    $fewer = absint(wp_unslash($_GET['mizzey_fewer'] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a field
    foreach ($items as &$item) {
        $item['fewer'] = (int) $item['id'] === $fewer;
        $item['place'] = $place;
    }
    unset($item);
    return $items;
}

/** The note said once on a view, over the box for a page without script. A repaint leaves it for the next view. */
function saved_said(bool $viewed): string
{
    $said = $viewed ? saved_note((string) (SavedForLater::mergeNote()['note'] ?? '')) : '';
    return '' === $said ? '' : element('noscript', [], notice(['text' => $said, 'close' => false]));
}

function saved_title(int $count): string
{
    return esc_html__('Saved for later', 'mizzey-site') . ' ' . element('span', ['class' => 'mizzey-saved__count'], element('bdi', [], '(' . esc_html(number_format_i18n($count)) . ')'));
}

function saved_picture(): string
{
    return element('img', ['class' => 'mizzey-saved__picture', 'src' => esc_url(get_theme_file_uri('assets/images/coming-soon-112.webp')), 'alt' => '', 'width' => '112', 'height' => '112', 'loading' => 'lazy', 'decoding' => 'async']);
}

/** The cart page's saved list: a box that folds, under the cart. */
function saved_section(bool $viewed = false): string
{
    $items = saved_items($viewed);
    if ([] === $items) {
        return '';
    }
    return element('details', ['class' => 'mizzey-saved', 'id' => 'saved', 'open' => true, 'data-saved-count' => (string) count($items)],
        element('summary', ['class' => 'mizzey-saved__summary'],
            saved_picture()
            . element('h2', ['class' => 'mizzey-saved__title'], saved_title(count($items)))
            . element('span', ['class' => 'mizzey-saved__aside'], esc_html__('Not part of your order', 'mizzey-site'))
            . icon('down', ['size' => 20, 'class' => 'mizzey-saved__chevron']))
        // Never inside the box itself, which is folded on a phone.
        . saved_said($viewed)
        . saved_box($items));
}

/**
 * My Account > Saved for later (C1-Account-Saved): the cart page's cards and box, always open, under a lid that is the
 * page's title. It shows the signed-in customer's own saves and reads no id or account from the request; it is sent to
 * be kept nowhere, and the navigation layer never asks for it before a press.
 */
function account_saved(): string
{
    if (! class_exists(SavedForLater::class) || ! is_user_logged_in()) {
        return '';
    }
    nocache_headers();
    // The page first: a view of it takes the saved list's note.
    $page = account_box(true);
    $config = [
        'site' => rest_url('mizzey/v1/'),
        'cartNonce' => wp_create_nonce('woocommerce-cart'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'failed' => __('Something went wrong with your cart. Please try again.', 'mizzey-site'),
        'note' => saved_note(),
    ];
    return element('div', ['class' => 'mizzey-cart mizzey-account-saved', 'data-mizzey-saved-page' => true],
        element('div', ['class' => 'mizzey-account-saved__page'], $page)
        . element('div', ['class' => 'mizzey-cart__toasts-spot'], '')
        . messages($config)
        . element('template', ['data-mizzey-saved-moved' => true], WishlistPage::movedPlace()));
}

/** The account page's list, or its one card when nothing is saved. */
function account_box(bool $viewed): string
{
    $items = saved_items($viewed, 'account');
    if ([] === $items) {
        return account_empty();
    }
    return element('section', ['class' => implode(' ', ['mizzey-saved', 'mizzey-saved--page']), 'id' => 'saved', 'aria-labelledby' => 'mizzey-saved-title', 'data-saved-count' => (string) count($items)],
        element('div', ['class' => 'mizzey-saved__summary'],
            saved_picture() . element('h1', ['class' => 'mizzey-saved__title', 'id' => 'mizzey-saved-title', 'tabindex' => '-1'], saved_title(count($items))))
        . saved_said($viewed)
        . saved_box($items));
}

function account_empty(): string
{
    return WishlistPage::nothing(
        str_replace('mizzey-saved__picture', 'mizzey-account-saved__picture', saved_picture()),
        __('Nothing saved for later', 'mizzey-site'),
        __('Set an item aside from your cart with “Save for later”, and it will wait for you here.', 'mizzey-site')
    );
}

/** The box, its cards, Show all and the line on how long they are kept: the same on both pages. */
function saved_box(array $items): string
{
    $count = count($items);
    $folded = $count >= SAVED_FOLD;
    $more   = $folded ? element('button', [
        'class' => 'mizzey-saved__more', 'type' => 'button', 'aria-expanded' => 'false', 'aria-controls' => 'mizzey-saved-list',
        /* translators: %d: how many items are saved for later; opens the whole list under the cart. */
        'data-all' => sprintf(__('Show all %d saved items', 'mizzey-site'), $count), 'data-fewer' => __('Show fewer', 'mizzey-site'),
    /* translators: %d: how many items are saved for later; opens the whole list under the cart. */
    ], esc_html(sprintf(__('Show all %d saved items', 'mizzey-site'), $count))) : '';
    $kept = is_user_logged_in() ? __('Saved items are kept for 180 days.', 'mizzey-site') : __('Saved items are kept for 30 days on this device.', 'mizzey-site');
    // The wave hangs once from the top edge of the inside, Cream on Indigo (the board's own path).
    $wave = '<svg class="mizzey-saved__wave" viewBox="0 0 172 24" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 12C28 0 52 22 86 12S144 2 172 12V24H0Z"/></svg>';

    return element('div', ['class' => 'mizzey-saved__box'],
        element('div', ['class' => 'mizzey-saved__inside'],
            $wave . saved_logo()
            . element('ul', ['class' => implode(' ', ['mizzey-saved__list', $folded ? 'mizzey-saved__list--folded' : '']), 'id' => 'mizzey-saved-list', 'role' => 'list'],
                implode('', array_map(__NAMESPACE__ . '\\saved_row', $items)))))
        // Show all sits under the box, its start in line with the inside's edge (C1-Save-For-Later).
        . $more
        . element('p', ['class' => 'mizzey-saved__kept'], esc_html($kept));
}

/**
 * The light logo inside the box: the Royal BG file the footer carries on Indigo, or nothing (no artwork is drawn). A stored
 * footer is found in its own language only (WPML), so where this language has none the other's is read: the logo has no words.
 */
function saved_logo(): string
{
    static $html = null;
    if (null !== $html) {
        return $html;
    }
    $id = 0;
    $part = function_exists('get_block_template') ? get_block_template(get_stylesheet() . '//footer', 'wp_template_part') : null;
    $walk = static function (array $blocks) use (&$walk, &$id): void {
        foreach ($blocks as $block) {
            if (0 === $id && 'mizzey/site-footer' === ($block['blockName'] ?? '')) {
                $id = (int) ($block['attrs']['darkLogo'] ?? 0);
            }
            $walk($block['innerBlocks'] ?? []);
        }
    };
    $walk(null !== $part ? parse_blocks((string) $part->content) : []);
    if (0 === $id && null !== $part) {
        $stored = get_posts(['post_type' => 'wp_template_part', 'post_status' => 'publish', 'name' => 'footer', 'numberposts' => 1, 'suppress_filters' => true,
            'tax_query' => [['taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => get_stylesheet()]]]);
        $walk(isset($stored[0]) ? parse_blocks($stored[0]->post_content) : []);
    }
    $img = $id > 0 ? wp_get_attachment_image($id, 'medium', false, ['class' => 'mizzey-saved__logo-image', 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async']) : '';

    return $html = '' !== $img ? element('span', ['class' => 'mizzey-saved__logo', 'aria-hidden' => 'true'], $img) : '';
}

/** @param array<string,mixed> $item One row of SavedForLater::items(). */
function saved_row(array $item): string
{
    $id      = (int) $item['id'];
    $name    = wp_strip_all_tags((string) $item['name']);
    $url     = (string) $item['url'];
    $product = wc_get_product((int) ($item['variation_id'] ?: $item['product_id']));
    $args    = ['class' => 'mizzey-saved__image', 'alt' => '', 'loading' => 'lazy', 'sizes' => '128px'];
    $image   = $product instanceof \WC_Product ? $product->get_image('woocommerce_thumbnail', $args) : wc_placeholder_img('woocommerce_thumbnail', $args);
    $tile    = '' !== $url
        ? element('a', ['class' => 'mizzey-saved__tile', 'href' => esc_url($url), 'tabindex' => '-1', 'aria-hidden' => 'true'], $image)
        : element('span', ['class' => 'mizzey-saved__tile', 'aria-hidden' => 'true'], $image);
    $nameId  = 'mizzey-saved-' . $id;
    $options = implode(' · ', array_map(
        /* translators: 1: an option's name such as Colour, 2: its value such as Rain. */
        static fn (array $option): string => sprintf(__('%1$s: %2$s', 'mizzey-site'), $option['label'], $option['value']),
        array_values((array) $item['options'])
    ));
    $qty     = (int) $item['quantity'];
    if ($qty > 1) {
        // Its own span: a refused move turns it into the stepper (cart-page.js).
        /* translators: %d: how many of one product are saved, after its options, such as "Qty 2". */
        $qty_text = sprintf(__('Qty %d', 'mizzey-site'), $qty);
        $options = esc_html($options) . element('span', ['class' => 'mizzey-saved__qty'], esc_html(('' !== $options ? ' · ' : '') . $qty_text));
    } else {
        $options = esc_html($options);
    }
    // Laid out as the cart line's price: in Arabic the digits are isolated left to right and the currency keeps the page's direction.
    $ar    = 'ar' === apply_filters('wpml_current_language', substr(get_locale(), 0, 2));
    $money = static fn (string $amount): string => $ar
        ? element('span', ['class' => 'mizzey-cart__money'], (string) preg_replace('/([0-9][0-9,.]*)/u', '<span dir="ltr">$1</span>', esc_html($amount), 1))
        : element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-cart__money'], esc_html($amount));
    $off   = in_array($item['availability'], ['no_longer_sold', 'not_available'], true);
    // The item's state is a note under the options: a 16 icon and the words (C1-Save-For-Later, item states).
    $note  = static fn (string $icon, string $inner, string $class = ''): string => element('p', ['class' => trim('mizzey-saved__note ' . $class)], icon($icon, ['size' => 16]) . $inner);

    $prices = '';
    $notes  = '';
    if ('' !== (string) $item['price']) {
        $prices = element('span', ['class' => 'mizzey-saved__price'], $money((string) $item['price']));
        if ('dropped' === $item['price_change']) {
            $prices .= element('s', ['class' => 'mizzey-saved__was'], element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('Was', 'mizzey-site')) . ' ' . $money((string) $item['was']));
            $notes  .= element('span', ['class' => implode(' ', ['mizzey-saved__flag', 'mizzey-saved__flag--dropped'])], esc_html((string) $item['price_note']));
        } elseif ('rose' === $item['price_change']) {
            // Not struck, so a rise never reads as an offer.
            $notes .= $note('rose', element('span', [], esc_html((string) $item['price_note'])) . ' '
                /* translators: %s: the price when the item was saved, such as EGP 3,650. */
                . element('span', ['class' => 'mizzey-saved__then'], sprintf(esc_html__('Was %s', 'mizzey-site'), $money((string) $item['was']))), 'mizzey-saved__note--rose');
        }
    }
    if ('' !== (string) $item['label']) {
        $label  = element('span', [], esc_html((string) $item['label']));
        $notes .= 'unconfirmed' === $item['availability']
            ? element('p', ['class' => implode(' ', ['mizzey-cart__error', 'mizzey-saved__state'])], icon('alert', ['size' => 20]) . $label)
            : $note($off ? 'barred' : 'returned', $label, $off ? 'mizzey-saved__note--off' : 'mizzey-saved__note--back');
    }

    $act = static fn (string $action, string $label, string $class): string => element('button', [
        'class' => 'mizzey-cart__link ' . $class, 'type' => 'submit', 'name' => 'mizzey_saved', 'value' => $action, 'aria-describedby' => $nameId,
    ], esc_html($label));
    // Nothing to move while the product is not sold or not available now; Remove stays.
    $cart = ! $off
        ? element('button', ['class' => 'mizzey-saved__cart', 'type' => 'submit', 'name' => 'mizzey_saved', 'value' => 'cart', 'aria-describedby' => $nameId], esc_html__('Move to cart', 'mizzey-site'))
        : '';
    // A move refused for its quantity without script (AC-9): a plain number field, 1 to what is saved, beside Move to cart.
    if ('' !== $cart && ! empty($item['fewer'])) {
        $field = 'mizzey-saved-quantity-' . $id;
        $cart  = element('div', ['class' => 'mizzey-saved__amount-row'],
            element('label', ['class' => implode(' ', ['mizzey-saved__amount-label', 'mizzey-visually-hidden']), 'for' => $field], esc_html__('Quantity', 'mizzey-site'))
            . '<input' . attributes(['class' => 'mizzey-saved__amount', 'id' => $field, 'type' => 'number', 'name' => 'quantity', 'min' => '1', 'max' => (string) $qty, 'value' => (string) $qty, 'inputmode' => 'numeric']) . '>'
            . $cart);
    }
    $links = $act('remove', __('Remove', 'mizzey-site'), 'mizzey-saved__remove')
        // A product no longer sold offers Remove only (C1-Save-For-Later, item states).
        . (is_user_logged_in() && 'no_longer_sold' !== $item['availability'] ? $act('wishlist', __('Move to Wishlist', 'mizzey-site'), 'mizzey-saved__wishlist') : '');

    return element('li', ['class' => 'mizzey-saved__row' . ($off ? ' mizzey-saved__row--off' : ''), 'data-saved' => (string) $id, 'data-quantity' => (string) $qty],
        element('div', ['class' => 'mizzey-saved__lead'], $tile . ('' !== $prices ? element('div', ['class' => 'mizzey-saved__prices'], $prices) : ''))
        . element('div', ['class' => 'mizzey-saved__main'],
            ('' !== $url ? element('a', ['class' => 'mizzey-saved__name', 'id' => $nameId, 'href' => esc_url($url), 'title' => $name], esc_html($name)) : element('span', ['class' => 'mizzey-saved__name', 'id' => $nameId, 'title' => $name], esc_html($name)))
            . ('' !== $options ? element('p', ['class' => 'mizzey-saved__options'], $options) : '')
            . $notes)
        . saved_form(['mizzey_saved_id' => (string) $id] + ('' !== ($item['place'] ?? '') ? ['mizzey_saved_place' => (string) $item['place']] : []), '', $cart . element('div', ['class' => 'mizzey-cart__links'], $links)));
}

/** A saved action's form, for the no-script post: the cart nonce, a request id for a safe retry, and the fields. */
function saved_form(array $fields, string $id = '', string $inner = ''): string
{
    $fields += ['woocommerce-cart-nonce' => wp_create_nonce('woocommerce-cart'), 'mizzey_saved_request' => wp_generate_uuid4()];
    $hidden = '';
    foreach ($fields as $name => $value) {
        $hidden .= '<input' . attributes(['type' => 'hidden', 'name' => $name, 'value' => $value]) . '>';
    }

    return element('form', ['class' => 'mizzey-saved__form', 'id' => '' !== $id ? $id : null, 'method' => 'post', 'action' => esc_url(wc_get_cart_url()),
        'hidden' => '' === $inner], $hidden . $inner);
}

function popular(): string
{
    $picks = class_exists(PopularNow::class) ? PopularNow::ids() : [];
    return [] !== $picks ? ProductRail::render($picks, ['heading' => __('Popular now', 'mizzey-site')]) : '';
}
