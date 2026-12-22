<?php

/**
 * The mini cart (spec 066, slice 12), as C1-Mini-Cart draws it: from 1024 wide a drawer out of the end edge (the start
 * edge in Arabic), full height, square on that edge and 28 on the two corners facing the page; below 1024 a bottom
 * sheet whose top edge is 56 from the top of the screen, rounding its two top corners only. It opens only on a press
 * on the header's cart control, never by itself after an add.
 *
 * It shows what WooCommerce's cart holds, read from WooCommerce's Store API (the cart the cart page reads, so its
 * lines and subtotal are the cart page's): each line with its image, name, option and price, the quantity stepper and
 * remove; the free-delivery line from what specs/018 puts on the Store API cart (`extensions.mizzey.free_shipping`,
 * CART-07), in the board's two forms only ("Add EGP 530 more for free delivery" and "You have free delivery"); the
 * subtotal; the cart and checkout buttons. Every word and price format is the board's. While the cart loads it shows the loading rows; an empty
 * cart shows the line icon in a disc. A quantity pressed shows at once and the totals wait, dimmed, for the server's
 * answer; from 400 ms, and for a removal at once, the line shows the i-dot loader.
 *
 * Native first (M-4): WooCommerce 11.1's own Mini-Cart block was weighed and not used. Its drawer is its own overlay
 * (not a modal dialog), has no bottom sheet, no free-delivery line and no loading rows, and its cart store changes
 * quantities and totals before the server answers (optimistic updates with a roll back), which C1-Motion-Playground's
 * rule forbids; its scripts (the mini-cart module, the cart store, the notices and products stores) are also over the
 * slice's 25 KB. What this builds on is WooCommerce's own cart through its Store API, with no other cart logic.
 *
 * The drawer's markup is server-rendered with the header, with its stylesheet; its script is imported by header.js on
 * the first press of the cart control (no page carries it up front);
 * the lines are filled by assets/js/mini-cart.js (store `mizzey/mini-cart`), the look is assets/css/mini-cart.css.
 * The cart and checkout pages keep the control as a plain link: the mini cart is not rendered there.
 *
 * Register ids: CART-12, NFR-11; the free-delivery line shows CART-07's data. See specs/066-stage-2-shop-front,
 * slice 12, and specs/018-cart.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\MiniCart;

use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Header\classes;
use function MizzeySite\Theme\Components\empty_state;
use function MizzeySite\Theme\Components\loader;
use function MizzeySite\Theme\Components\skeleton;
use function MizzeySite\Theme\Icons\icon;

defined('ABSPATH') || exit;

const ID     = 'mizzey-mini-cart';
const STORE  = 'mizzey/mini-cart';
const MODULE = 'mizzey-theme/mini-cart';
const STYLE  = 'mizzey-mini-cart';
// Saved for later under an empty cart (specs/076): registered, never enqueued; mini-cart.js adds it when it is wanted.
const SAVES_STYLE = 'mizzey-mini-cart-saves';

add_action('init', __NAMESPACE__ . '\\register');

function register(): void
{
    $script = get_theme_file_path('assets/js/mini-cart.js');
    // A saved item's move in the drawer (specs/076), Move to cart and Remove with its Undo: mini-cart.js imports each on its first press.
    foreach (['saves', 'gap'] as $name) {
        $file = "assets/js/mini-cart-{$name}.js";
        wp_register_script_module("mizzey-theme/mini-cart-{$name}", get_theme_file_uri($file), [], (string) filemtime(get_theme_file_path($file)));
    }
    wp_register_script_module(
        MODULE,
        get_theme_file_uri('assets/js/mini-cart.js'),
        [['id' => '@wordpress/interactivity', 'import' => 'static'], ['id' => 'mizzey-theme/stepper', 'import' => 'static'], ['id' => 'mizzey-theme/mini-cart-saves', 'import' => 'dynamic'], ['id' => 'mizzey-theme/mini-cart-gap', 'import' => 'dynamic']],
        is_file($script) ? (string) filemtime($script) : false
    );
    $style = get_theme_file_path('assets/css/mini-cart.css');
    wp_register_style(STYLE, get_theme_file_uri('assets/css/mini-cart.css'), ['mizzey-components'], is_file($style) ? (string) filemtime($style) : null);
    wp_register_style(SAVES_STYLE, saves_style(), [STYLE], null);
}

/** The saved items' stylesheet, versioned by its file's time as the other styles are; loaded by mini-cart.js only. */
function saves_style(): string
{
    $file = get_theme_file_path('assets/css/mini-cart-saves.css');
    return get_theme_file_uri('assets/css/mini-cart-saves.css') . (is_file($file) ? '?ver=' . filemtime($file) : '');
}

/** The attention stylesheet (072 D1 to D8), versioned by its file's time as the other styles are; mini-cart.js loads it. */
function attention_style(): string
{
    $file = get_theme_file_path('assets/css/mini-cart-attention.css');
    return get_theme_file_uri('assets/css/mini-cart-attention.css') . (is_file($file) ? '?ver=' . filemtime($file) : '');
}

/** Whether this page carries the mini cart: WooCommerce's cart exists, and this is not the cart or checkout page. */
function wanted(): bool
{
    if (! function_exists('WC') || ! function_exists('wc_get_cart_url') || is_admin()) {
        return false;
    }

    return ! ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout()));
}

/**
 * The attributes that make the header's cart control open the mini cart. The control stays a link to the cart page,
 * which is where it leads before the script runs.
 *
 * @return array<string, string>
 */
function control_attributes(): array
{
    if (! wanted()) {
        return [];
    }

    return [
        // header.js opens it: it imports the mini cart's script on the first press (not with the page).
        'aria-haspopup' => 'dialog',
        'aria-controls' => ID,
    ];
}

/**
 * Each plural form of a count, for the script to pick with Intl.PluralRules (as the header's cart label does).
 *
 * @return array<string, string>
 */
function plural_forms(callable $form): array
{
    $out = [];
    foreach (['zero' => 0, 'one' => 1, 'two' => 2, 'few' => 3, 'many' => 11, 'other' => 100] as $category => $n) {
        $out[$category] = (string) $form($n);
    }

    return $out;
}

/**
 * Whether the store's own country has free delivery from an amount, the one rule the box's far and close forms draw:
 * the box's space is held while the first cart loads. The same for every visitor, so a stored page may carry it; the
 * cart's answer is what decides whether the box shows.
 */
function free_rule(): bool
{
    if (! class_exists('WC_Shipping_Zones')) {
        return false;
    }
    $zone = \WC_Shipping_Zones::get_zone_matching_package(['destination' => ['country' => WC()->countries->get_base_country(), 'state' => '', 'postcode' => '']]);
    foreach ($zone->get_shipping_methods(true) as $method) {
        if ('free_shipping' === $method->id && in_array($method->get_option('requires'), ['', 'min_amount', 'either'], true)) {
            return true;
        }
    }

    return false;
}

/** The words and addresses the script needs, in the page's language. */
function state(): array
{
    return [
        'rest'     => esc_url_raw(rest_url('wc/store/v1/')),
        'incTax'   => 'incl' === get_option('woocommerce_tax_display_cart'),
        'status'   => 'idle',
        'freeRule' => free_rule(),
        // D8: while a line holds the order the script takes Checkout's address away (checkoutHref), so neither a
        // press, Enter nor an opened address leads on; the checkout page sends a held cart back as well.
        'checkoutUrl'  => esc_url_raw(wc_get_checkout_url()),
        'checkoutHref' => esc_url_raw(wc_get_checkout_url()),
        // The look of those lines, in no page's load: mini-cart.js adds it at the first cart that needs it.
        'attentionStyle' => esc_url_raw(attention_style()),
        'lines'    => [],
        'busyKey'  => '',
        'error'    => '',
        'subtotal' => ['pre' => '', 'num' => '', 'suf' => ''],
        'count'    => '',
        'saved'    => '',
        // Saved for later (specs/076): the first two saves under an empty cart, read from mizzey/v1/saved.
        'site'      => esc_url_raw(rest_url('mizzey/v1/')),
        'restNonce' => wp_create_nonce('wp_rest'),
        'signedIn'  => is_user_logged_in(),
        'savesStyle' => esc_url_raw(saves_style()),
        'savedItems' => [],
        'savedCount' => \MizzeySite\Theme\AccountHub\saved_items() ?: '',
        'savedBusy' => 0,
        'note'      => '',
        'undo'      => '',
        'said'      => 0,
        'emptyText' => __('Add something you like and it will wait for you here.', 'mizzey-site'),
        'words'    => [
            /* translators: %d: how many items are saved for later; a link from the mini cart to that list on the cart page. */
            'saved'      => __('Saved for later (%d)', 'mizzey-site'),
            /* translators: %d: how many items are saved for later; under an empty mini cart, a link to them on the cart page. */
            'savedAll'   => __('See all %d saved items', 'mizzey-site'),
            'savedBelow' => __('Your saved items are below.', 'mizzey-site'),
            'emptyText'  => __('Add something you like and it will wait for you here.', 'mizzey-site'),
            /* translators: %d: how many items the cart holds, beside the mini cart's title ("Your cart 4 items"). */
            'items'      => plural_forms(static fn (int $n): string => _nx('%d item', '%d items', $n, 'mini cart count', 'mizzey-site')),
            /* translators: %s: an amount of money, such as EGP 530. */
            'amount'     => __('Add %s more for free delivery', 'mizzey-site'),
            /* translators: %s: a product's name, the accessible name of the button that takes it out of the cart. */
            'remove'     => __('Remove %s', 'mizzey-site'),
            'reached'    => __('You have free delivery', 'mizzey-site'),
            'reachedAlt' => __('Free delivery reached', 'mizzey-site'),
            // Between a line's options ("24 oz, Unflavoured"; Arabic writes its own comma).
            'listSep'    => _x(', ', 'between the options of a cart line', 'mizzey-site'),
            /* translators: %d: a percentage, how far the cart is towards free delivery. */
            'percent'    => __('%d percent of the way to free delivery', 'mizzey-site'),
            'error'      => __('Something went wrong with your cart. Please try again.', 'mizzey-site'),
            /* translators: %d: how many of one product are saved, after its options, such as "Qty 2". */
            'qty'        => __('Qty %d', 'mizzey-site'),
            /* translators: 1: an option's name such as Colour, 2: its value such as Rain. */
            'pair'       => __('%1$s: %2$s', 'mizzey-site'),
            // The lines that need the shopper (072 D1 to D8, the board's 14 December round): the cart page's words.
            'reasons'    => [
                'over'        => __(': too many, lower the quantity', 'mizzey-site'),
                'out'         => __(': out of stock', 'mizzey-site'),
                'unconfirmed' => __(': could not be confirmed', 'mizzey-site'),
                'price'       => __(': the price changed', 'mizzey-site'),
            ],
            'lowered'    => __('We lowered the quantity of %s to what is available.', 'mizzey-site'),
            'says'       => [
                'over'        => __('We do not have that many. Please lower the quantity.', 'mizzey-site'),
                'out'         => __('This item is out of stock. Remove it or move it to your wishlist.', 'mizzey-site'),
                'unconfirmed' => __('We could not confirm that this is in stock. Please try again in a few minutes.', 'mizzey-site'),
                /* translators: 1: the price of one when it was added; 2: the price of one now. As in "The price changed from EGP 3,400 to EGP 3,500 since you added it." */
                'price'       => __('The price changed from %1$s to %2$s since you added it.', 'mizzey-site'),
            ],
        ],
    ];
}

/** One loading row: the 64 tile, two name bars, the price bar and the stepper's pill (C1-Mini-Cart C). */
function loading_row(): string
{
    return element(
        'div',
        ['class' => classes('mizzey-minicart__line', 'mizzey-minicart__line--loading'), 'aria-hidden' => 'true'],
        element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__tile-skeleton')])
        . element(
            'span',
            ['class' => 'mizzey-minicart__main'],
            element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__bar', 'mizzey-minicart__bar--long')])
            . element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__bar', 'mizzey-minicart__bar--short')])
            . element('span', ['class' => 'mizzey-minicart__row'], element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__bar', 'mizzey-minicart__bar--price')]) . element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__stepper-skeleton')]))
        )
    );
}

/**
 * An amount of money as the board sets it: the symbol, the digits left to right in Inter, an Arabic symbol in
 * Tajawal ("EGP 5,200", "5,200 ج.م"). $path is the state or context path of the script's { pre, num, suf }.
 *
 * @param array<string, string|bool> $attrs
 */
function money(string $tag, string $class, string $path, array $attrs = []): string
{
    return element(
        $tag,
        ['class' => $class] + $attrs,
        element('span', ['class' => 'mizzey-minicart__money-symbol', 'data-wp-text' => $path . '.pre'])
        . element('bdi', ['class' => 'mizzey-minicart__money-digits', 'dir' => 'ltr', 'data-wp-text' => $path . '.num'])
        . element('span', ['class' => 'mizzey-minicart__money-symbol', 'data-wp-text' => $path . '.suf'])
    );
}

/** A line of the cart, as the template the script repeats for each line (data-wp-each). */
function line_template(): string
{
    $image = element(
        'a',
        ['class' => 'mizzey-minicart__tile', 'data-wp-bind--href' => 'context.line.url', 'tabindex' => '-1', 'aria-hidden' => 'true'],
        '<img alt="" width="48" height="48" loading="lazy" decoding="async" sizes="48px" data-wp-bind--src="context.line.image" data-wp-bind--srcset="context.line.srcset" data-wp-bind--hidden="!context.line.image">' . icon('image')
    );
    $remove = element(
        'button',
        [
            'type'                    => 'button',
            'class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-minicart__remove'),
            'aria-label'              => __('Remove', 'mizzey-site'),
            // Named for its product ("Remove" and the name), so a screen reader tells the lines apart.
            'data-wp-bind--aria-label' => 'context.line.removeLabel',
            // While a change is with the server every control waits (send() takes one change at a time); it keeps its
            // look, as the board's "Updating" stepper does.
            'data-wp-bind--aria-disabled' => 'state.lockedAttr',
            'data-wp-on--click'       => 'actions.remove',
        ],
        icon('close', ['size' => 18])
    );
    $step = static fn (string $class, string $label, string $icon, string $action, array $off): string => element(
        'button',
        ['type' => 'button', 'class' => 'mizzey-stepper__button ' . $class, 'aria-label' => $label, 'data-wp-on--click' => $action] + $off,
        icon($icon, ['size' => 22])
    );
    $stepper = element(
        'span',
        ['class' => 'mizzey-stepper', 'role' => 'group', 'data-wp-bind--hidden' => 'context.line.out', 'aria-label' => __('Quantity', 'mizzey-site'), 'data-limit-word' => _x('You have reached the limit for this item', 'cart', 'mizzey-site'), 'data-wp-on--mizzey-hold-end' => 'actions.held'],
        $step('mizzey-minicart__less', __('Decrease quantity', 'mizzey-site'), 'minus', 'actions.less', ['data-wp-bind--disabled' => 'state.lessOff', 'data-wp-bind--aria-disabled' => 'state.lockedAttr'])
        . element(
            'span',
            ['class' => 'mizzey-stepper__value', 'aria-live' => 'polite'],
            element('span', ['class' => 'mizzey-minicart__qty', 'data-wp-text' => 'context.line.shown', 'data-wp-bind--hidden' => 'state.lineWaiting'])
            . element('span', ['class' => 'mizzey-minicart__updating', 'data-wp-bind--hidden' => '!state.lineWaiting'], loader(['label' => __('Updating', 'mizzey-site')]))
        )
        . $step('mizzey-minicart__more', __('Increase quantity', 'mizzey-site'), 'plus', 'actions.more', ['data-wp-class--is-limit' => 'state.moreOff', 'data-wp-bind--data-limit' => 'state.moreLimit', 'data-wp-bind--aria-disabled' => 'state.moreAttr'])
    );

    /* translators: %s: how many of the line are in the cart, set left to right, such as "Qty 2". */
    [$qty_before, $qty_after] = array_pad(explode('%s', __('Qty %s', 'mizzey-site'), 2), 2, '');
    $qty = element('span', ['class' => 'mizzey-minicart__qty-text'], esc_html($qty_before) . '<bdi dir="ltr" data-wp-text="context.line.quantity"></bdi>' . esc_html($qty_after));

    $line = element(
        'li',
        ['class' => 'mizzey-minicart__line', 'data-wp-class--is-busy' => 'state.lineBusy', 'data-wp-class--is-out' => 'context.line.out'],
        $image
        . element(
            'span',
            ['class' => 'mizzey-minicart__main'],
            element('span', ['class' => 'mizzey-minicart__top'], element('a', ['class' => 'mizzey-minicart__name', 'data-wp-bind--href' => 'context.line.url', 'data-wp-text' => 'context.line.name']) . $remove)
            // Quick Look's added frame (specs/075, slice 3): the line just added is marked, and the quantity is words.
            // The pill shows only on the line the store's addedKey names (its hidden binding, empty in the header's
            // mini cart); the Qty words are hidden there by mini-cart.css, and shown by Quick Look's panel.
            . element('span', ['class' => 'mizzey-minicart__added', 'hidden' => true, 'data-wp-bind--hidden' => '!state.lineAdded'], icon('tick', ['size' => 14]) . esc_html__('Added', 'mizzey-site'))
            . element('span', ['class' => 'mizzey-minicart__option', 'data-wp-text' => 'context.line.option', 'data-wp-bind--hidden' => '!context.line.option'])
            . element('span', ['class' => 'mizzey-minicart__row'], $qty . money('span', 'mizzey-minicart__price', 'context.line.price') . $stepper
                // D3: out of stock, no stepper, and the line is left out of the subtotal.
                . element('span', ['class' => 'mizzey-minicart__uncounted', 'hidden' => true, 'data-wp-bind--hidden' => '!context.line.out'], esc_html__('Not counted in your total', 'mizzey-site')))
            // D2, D3, D5, D6: the line's own sentence, with the cart page's icon.
            . element('span', ['class' => 'mizzey-minicart__says', 'hidden' => true, 'data-wp-bind--hidden' => '!context.line.says', 'data-wp-bind--data-state' => 'context.line.saysState', 'data-wp-bind--role' => 'context.line.alert'],
                element('span', ['class' => 'mizzey-minicart__says-alert'], icon('alert', ['size' => 20])) . element('span', ['class' => 'mizzey-minicart__says-info'], icon('info', ['size' => 20])) . element('span', ['data-wp-text' => 'context.line.says']))
            // Empty until a press at the limit (stepper.js).
            . element('span', ['class' => 'mizzey-limit', 'role' => 'status'], element('span', ['class' => 'mizzey-limit__line'], icon('info', ['size' => 16]) . element('span', ['class' => 'mizzey-limit__text'])))
        )
    );

    return '<template data-wp-each--line="state.lines" data-wp-each-key="context.line.key">' . $line . '</template>';
}

/**
 * The free-delivery box between the header and the lines (owner, 29 November), as the concept page the client chose
 * draws it: the message, the track, the van on the end of its filled part, and at the track's end "Free", or the tick
 * when reached. While the cart loads, the box is its own skeleton, so nothing moves when its content arrives.
 */
function delivery(): string
{
    $van = static fn (string $file, string $class): string => sprintf(
        '<img class="mizzey-minicart__van %s" src="%s" alt="" width="56" height="27" decoding="async">',
        esc_attr($class),
        esc_url(get_theme_file_uri('assets/images/' . $file))
    );

    return element(
        'div',
        ['class' => 'mizzey-minicart__delivery', 'hidden' => true, 'data-wp-bind--hidden' => '!state.deliveryOn', 'data-wp-class--is-reached' => 'state.deliveryReached', 'data-wp-class--is-held' => 'state.loading', 'data-wp-class--is-enter' => 'state.deliveryEnter', 'data-wp-class--is-enter-reached' => 'state.deliveryEnterReached'],
        element(
            'span',
            ['class' => 'mizzey-minicart__delivery-text'],
            element('span', ['class' => 'mizzey-minicart__delivery-tick'], icon('tick', ['size' => 18]))
            . element('span', ['data-wp-text' => 'state.deliveryBefore'])
            . money('strong', 'mizzey-minicart__delivery-amount', 'state.deliveryAmount')
            . element('span', ['data-wp-text' => 'state.deliveryAfter'])
        )
        . element(
            'span',
            ['class' => 'mizzey-minicart__track', 'role' => 'img', 'data-wp-bind--aria-label' => 'state.deliveryLabel'],
            element('span', ['class' => 'mizzey-minicart__rail']) . element('span', ['class' => 'mizzey-minicart__fill'])
            . $van('van.webp', 'mizzey-minicart__van--ltr') . $van('van-rtl.webp', 'mizzey-minicart__van--rtl')
            . element('span', ['class' => 'mizzey-minicart__free'], esc_html__('Free', 'mizzey-site'))
            . element('span', ['class' => 'mizzey-minicart__tick'], icon('tick', ['size' => 12]))
        )
        . element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__delivery-skeleton'), 'aria-hidden' => 'true'])
    );
}

/**
 * Saved for later under an empty cart (specs/076, C1-Save-For-Later "Mini cart, empty cart with saves"): the lid ("Saved
 * for later (N)", "Not part of your order"), the Indigo box with the first two saves as cards, and "See all N saved
 * items". Each card is the cart page's saved row made small: the picture, the price now, the name, the options, the
 * server's word on the price or availability (never a stock figure), Move to cart (not while the product is not sold or
 * not available now), Remove, and Move to Wishlist for a signed-in shopper only, as on the cart page. The actions are
 * the cart page's own routes (mizzey/v1/saved/{id}/...), with their checks and limits.
 */
function saves(): string
{
    $act = static fn (string $class, string $label, string $action, array $more = []): string => element('button', [
        'type' => 'button', 'class' => $class, 'data-wp-on--click' => $action, 'data-wp-bind--aria-describedby' => 'context.save.nameId',
        'data-wp-bind--aria-disabled' => 'state.savedLock',
    ] + $more, esc_html($label));
    $card = element('li', ['class' => 'mizzey-minicart__card', 'data-wp-class--is-busy' => 'state.cardBusy'],
        element('span', ['class' => 'mizzey-minicart__card-side'],
            element('a', ['class' => 'mizzey-minicart__card-tile', 'data-wp-bind--href' => 'context.save.url', 'tabindex' => '-1', 'aria-hidden' => 'true'],
                '<img alt="" width="92" height="92" loading="lazy" decoding="async" sizes="92px" data-wp-bind--src="context.save.image" data-wp-bind--srcset="context.save.srcset" data-wp-bind--hidden="!context.save.image">' . icon('image'))
            . element('bdi', ['class' => 'mizzey-minicart__card-price', 'dir' => 'ltr', 'data-wp-text' => 'context.save.price'], ''))
        . element('span', ['class' => 'mizzey-minicart__card-main'],
            element('a', ['class' => 'mizzey-minicart__card-name', 'data-wp-bind--id' => 'context.save.nameId', 'data-wp-bind--href' => 'context.save.url', 'data-wp-bind--title' => 'context.save.name', 'data-wp-text' => 'context.save.name'], '')
            . element('span', ['class' => 'mizzey-minicart__card-options', 'data-wp-text' => 'context.save.options', 'data-wp-bind--hidden' => '!context.save.options'], '')
            . element('span', ['class' => 'mizzey-minicart__card-note', 'data-wp-text' => 'context.save.note', 'data-wp-bind--hidden' => '!context.save.note', 'data-wp-class--is-alert' => 'context.save.alert'], '')
            . $act('mizzey-minicart__card-cart', __('Move to cart', 'mizzey-site'), 'actions.savedCart', ['data-wp-bind--hidden' => '!context.save.movable']))
        // The board's links row: across the card, under the picture and the words.
        . element('span', ['class' => 'mizzey-minicart__card-links'],
            $act('mizzey-minicart__card-link', __('Remove', 'mizzey-site'), 'actions.savedRemove')
            . $act('mizzey-minicart__card-link', __('Move to Wishlist', 'mizzey-site'), 'actions.savedWishlist', ['data-wp-bind--hidden' => '!state.cardWish'])));
    $logo = function_exists('MizzeySite\\Theme\\CartPage\\saved_logo') ? \MizzeySite\Theme\CartPage\saved_logo() : '';
    $wave = '<svg class="mizzey-minicart__saves-wave" viewBox="0 0 172 24" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 12C28 0 52 22 86 12S144 2 172 12V24H0Z"/></svg>';

    return element('section', ['class' => 'mizzey-minicart__saves', 'aria-labelledby' => ID . '-saves', 'hidden' => true, 'data-wp-bind--hidden' => '!state.savesOn'],
        element('div', ['class' => 'mizzey-minicart__saves-lid'],
            element('img', ['class' => 'mizzey-minicart__saves-picture', 'src' => esc_url(get_theme_file_uri('assets/images/coming-soon-112.webp')), 'alt' => '', 'width' => '40', 'height' => '40', 'loading' => 'lazy', 'decoding' => 'async'])
            . element('h3', ['class' => 'mizzey-minicart__saves-title', 'id' => ID . '-saves'],
                esc_html__('Saved for later', 'mizzey-site') . ' ' . element('bdi', ['class' => 'mizzey-minicart__saves-count'], '(' . element('span', ['data-wp-text' => 'state.savedCount'], '') . ')'))
            . element('span', ['class' => 'mizzey-minicart__saves-aside'], esc_html__('Not part of your order', 'mizzey-site')))
        . element('div', ['class' => 'mizzey-minicart__saves-box'],
            element('div', ['class' => 'mizzey-minicart__saves-inside'],
                $wave . str_replace('mizzey-saved__logo', 'mizzey-minicart__saves-logo', $logo)
                . element('ul', ['class' => 'mizzey-minicart__saves-list', 'role' => 'list'],
                    '<template data-wp-each--save="state.savedItems" data-wp-each-key="context.save.id">' . $card . '</template>')))
        . element('a', ['class' => 'mizzey-minicart__saves-all', 'href' => esc_url(wc_get_cart_url() . '#saved'), 'data-wp-text' => 'state.saved'], ''));
}

/**
 * The answer to a saved action, in the drawer: the server's words, and after a removal its Undo for the server's five
 * seconds (SavedForLater::UNDO), held while the pointer or the focus is on it. The board draws no notice here; the
 * site's toast is held under an open desktop drawer, so the drawer says it itself, where the action was.
 */
function saved_note(): string
{
    return element('div', ['class' => 'mizzey-minicart__note-saved', 'role' => 'status', 'aria-live' => 'polite'],
        element('div', ['class' => 'mizzey-minicart__note-slot'], element('div', ['class' => 'mizzey-minicart__note-box', 'hidden' => true, 'data-wp-bind--hidden' => '!state.said',
            'data-wp-on--focusin' => 'actions.savedHold', 'data-wp-on--focusout' => 'actions.savedHold', 'data-wp-on--mouseenter' => 'actions.savedHold', 'data-wp-on--mouseleave' => 'actions.savedHold'],
            element('span', ['class' => 'mizzey-notice__icon', 'aria-hidden' => 'true'], icon('info', ['size' => 20])) . element('span', ['class' => 'mizzey-notice__text', 'data-wp-text' => 'state.note'], '')
            . element('button', ['type' => 'button', 'class' => 'mizzey-minicart__undo', 'hidden' => true, 'data-wp-bind--hidden' => '!state.undo', 'data-wp-on--click' => 'actions.savedUndo'], esc_html__('Undo', 'mizzey-site')))));
}

/**
 * The saves' pictures for the mini cart: mizzey/v1/saved answers without them (the cart page prints its own), so on
 * the mini cart's read (its X-Mizzey-Mini header, 'open' on the first after the drawer opens, '1' after) each item gets
 * its product's image, as the cart line's is given.
 */
add_filter('rest_post_dispatch', __NAMESPACE__ . '\\saved_images', 10, 3);

function saved_images($response, $server, $request)
{
    if (! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request || 'GET' !== $request->get_method()
        || '/mizzey/v1/saved' !== $request->get_route() || ! in_array($request->get_header('X-Mizzey-Mini'), ['1', 'open'], true) || ! function_exists('wc_get_product')) {
        return $response;
    }
    $data = $response->get_data();
    foreach ((array) ($data['items'] ?? []) as $i => $item) {
        $product = wc_get_product((int) (($item['variation_id'] ?? 0) ?: ($item['product_id'] ?? 0)));
        $image = $product instanceof \WC_Product ? (int) $product->get_image_id() : 0;
        if (0 === $image && $product instanceof \WC_Product && $product->get_parent_id()) {
            $parent = wc_get_product($product->get_parent_id());
            $image = $parent instanceof \WC_Product ? (int) $parent->get_image_id() : 0;
        }
        $data['items'][$i]['image'] = $image ? (string) wp_get_attachment_image_url($image, 'woocommerce_thumbnail') : '';
        $data['items'][$i]['srcset'] = $image ? (string) wp_get_attachment_image_srcset($image, 'woocommerce_thumbnail') : '';
    }
    $response->set_data($data);

    return $response;
}

/** The mini cart's markup, once per page, with its assets. Empty where the page does not carry it. */
function render(): string
{
    if (! wanted()) {
        return '';
    }
    wp_enqueue_style(STYLE);
    // The script is not enqueued: header.js imports it on the first press of the cart control (the import map names
    // it through the header module's dynamic dependency, functions.php), so no page carries it up front (D-21).
    wp_interactivity_state(STORE, state());

    $shop  = function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('shop') : home_url('/');
    $title = element(
        'h2',
        ['class' => classes('mizzey-overlay__title', 'mizzey-minicart__title'), 'id' => ID . '-title', 'tabindex' => '-1'],
        esc_html__('Your cart', 'mizzey-site') . ' ' . element('span', ['class' => 'mizzey-minicart__count', 'data-wp-text' => 'state.count', 'data-wp-bind--hidden' => '!state.hasLines', 'hidden' => true])
    );
    $close = element(
        'button',
        ['type' => 'button', 'class' => classes('mizzey-button', 'mizzey-button--icon', 'mizzey-minicart__close'), 'aria-label' => __('Close', 'mizzey-site'), 'data-wp-on--click' => 'mizzey/ui::actions.close'],
        icon('close', ['size' => 20])
    );
    $loading = element(
        'div',
        ['class' => 'mizzey-minicart__loading', 'role' => 'status', 'aria-label' => __('Loading your cart', 'mizzey-site'), 'data-wp-bind--hidden' => '!state.loading'],
        loading_row() . loading_row() . loading_row()
    );
    $empty = element(
        'div',
        ['class' => 'mizzey-minicart__empty', 'hidden' => true, 'data-wp-bind--hidden' => '!state.empty'],
        // While items are saved, the empty cart's sentence points to them (C1-Save-For-Later, mini cart).
        str_replace('<p class="mizzey-empty__text">', '<p class="mizzey-empty__text" data-wp-text="state.emptyText">', empty_state([
            'icon'   => 'cart',
            'title'  => __('Your cart is empty', 'mizzey-site'),
            'text'   => __('Add something you like and it will wait for you here.', 'mizzey-site'),
            'level'  => 3,
            'action' => ['label' => __('Start shopping', 'mizzey-site'), 'url' => $shop],
        ]))
    );
    $error = element('p', ['class' => 'mizzey-minicart__error', 'role' => 'alert', 'hidden' => true, 'data-wp-text' => 'state.error', 'data-wp-bind--hidden' => '!state.error']);
    // D7 in the drawer (14 December round): one grouped notice above the lines, scrolling with them, when more than one
    // line needs the shopper (a lone line says it on its line only).
    $attention = element(
        'div',
        ['class' => classes('mizzey-notice', 'mizzey-notice--warning', 'mizzey-minicart__attention'), 'role' => 'status', 'hidden' => true, 'data-wp-bind--hidden' => '!state.attentionOn'],
        element('span', ['class' => 'mizzey-notice__icon', 'aria-hidden' => 'true'], icon('alert', ['size' => 20]))
        . element('div', ['class' => 'mizzey-notice__text'],
            element('p', ['class' => 'mizzey-minicart__attention-title'], esc_html__('Some items in your cart need your attention.', 'mizzey-site'))
            . element('ul', ['class' => 'mizzey-minicart__attention-list', 'role' => 'list'],
                '<template data-wp-each--row="state.attention" data-wp-each-key="context.row.key">'
                . element('li', [], element('span', [], element('a', ['data-wp-bind--href' => 'context.row.url', 'data-wp-text' => 'context.row.name']) . element('span', ['data-wp-text' => 'context.row.reason'])))
                . '</template>'))
    );
    $list  = element('ul', ['class' => 'mizzey-minicart__list', 'hidden' => true, 'data-wp-bind--hidden' => '!state.hasLines'], line_template());
    // Saved for later (specs/076): one entry to the cart page's saved list while anything is saved, the small Mizzey box
    // at 32 beside the words (no count on it, the words carry it). Flat shapes: the box, its lifted lid, the Indigo band.
    $mark  = element('span', ['class' => 'mizzey-savedmark', 'aria-hidden' => 'true'],
        element('span', ['class' => 'mizzey-savedmark__lid'], '') . element('span', ['class' => 'mizzey-savedmark__box'], ''));
    $saved = element('a', ['class' => 'mizzey-minicart__saved', 'href' => esc_url(wc_get_cart_url() . '#saved'), 'hidden' => true, 'data-wp-bind--hidden' => '!state.savedLink'],
        $mark . element('span', ['class' => 'mizzey-minicart__saved-words', 'data-wp-text' => 'state.saved'], '')
        . '<svg class="mizzey-minicart__saved-go" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>');

    $button = static fn (string $class, string $variant, string $label, string $url, array $more = []): string => element(
        'a',
        $more + ['class' => classes('mizzey-button', 'mizzey-button--' . $variant, $class), 'href' => esc_url($url), 'data-wp-bind--aria-disabled' => 'state.footOff', 'data-wp-bind--tabindex' => 'state.footTab'],
        element('span', ['class' => 'mizzey-button__label'], esc_html($label))
    );
    $foot = element(
        'div',
        ['class' => 'mizzey-minicart__foot', 'data-wp-bind--hidden' => 'state.empty'],
        element(
            'div',
            ['class' => 'mizzey-minicart__total'],
            element('span', ['class' => 'mizzey-minicart__total-label'], esc_html__('Subtotal', 'mizzey-site'))
            . money('span', 'mizzey-minicart__subtotal', 'state.subtotal', ['data-wp-bind--hidden' => '!state.hasLines', 'data-wp-bind--aria-busy' => 'state.lockedAttr', 'hidden' => true])
            . element('span', ['class' => classes('mizzey-skeleton', 'mizzey-minicart__subtotal-skeleton'), 'aria-hidden' => 'true', 'data-wp-bind--hidden' => 'state.hasLines'])
        )
        . element('p', ['class' => 'mizzey-minicart__note', 'data-wp-bind--hidden' => 'state.held'], esc_html__('Delivery and any code are worked out in the cart.', 'mizzey-site'))
        . element(
            'div',
            ['class' => 'mizzey-minicart__actions'],
            $button('mizzey-minicart__view', 'secondary', __('View cart', 'mizzey-site'), wc_get_cart_url())
            . $button('mizzey-minicart__checkout', 'primary', __('Checkout', 'mizzey-site'), wc_get_checkout_url(), ['data-wp-bind--href' => 'state.checkoutHref', 'data-wp-bind--tabindex' => 'state.checkoutTab', 'data-wp-bind--role' => 'state.checkoutRole', 'data-wp-bind--aria-disabled' => 'state.checkoutOff', 'data-wp-bind--aria-describedby' => 'state.heldBy', 'data-wp-class--is-held' => 'state.held'])
        )
        // D8: a line that holds the order holds Checkout, said under the buttons.
        . element('p', ['class' => 'mizzey-minicart__held', 'id' => ID . '-held', 'hidden' => true, 'data-wp-bind--hidden' => '!state.held'], esc_html__('Check the marked items before you continue.', 'mizzey-site'))
    );

    $panel = element('span', ['class' => classes('mizzey-overlay__handle', 'mizzey-minicart__handle'), 'aria-hidden' => 'true'])
        . element('div', ['class' => 'mizzey-minicart__head'], $title . $close)
        . delivery()
        . element('div', ['class' => 'mizzey-minicart__body', 'data-wp-bind--aria-busy' => 'state.busy', 'data-wp-class--has-saves' => 'state.savesOn'],
            $loading . $empty . $error . $attention . $list . saves() . saved_note()
            // Under the saves the empty cart's own button moves to the foot of the drawer, as the board places it.
            // A plain wrapper holds `hidden`: the button's own display would beat it.
            . element('div', ['class' => 'mizzey-minicart__shop-spot', 'hidden' => true, 'data-wp-bind--hidden' => '!state.savesOn'],
                element('a', ['class' => classes('mizzey-button', 'mizzey-button--primary', 'mizzey-minicart__shop'), 'href' => esc_url($shop)],
                    element('span', ['class' => 'mizzey-button__label'], esc_html__('Start shopping', 'mizzey-site')))))
        // The saved row stays pinned on the footer, outside the scroll area: the lines scroll under it (C1-Save-For-Later).
        // It is read after the summary (16a) and drawn above it (its stylesheet orders the footer last), so the body
        // and the footer stay side by side for Quick Look's cart panel, which lends them.
        . $foot . $saved;

    return element(
        'dialog',
        [
            'id'                      => ID,
            // The bottom sheet; from 1024 wide mini-cart.js makes it the end drawer as it opens.
            'class' => classes('mizzey-overlay', 'mizzey-overlay--sheet', 'mizzey-minicart'),
            'aria-labelledby'         => ID . '-title',
            'data-state'              => 'idle',
            'data-wp-interactive'     => STORE,
            'data-wp-bind--data-state' => 'state.status',
            // A press that starts and ends on the scrim closes (the base overlay's behaviour, store mizzey/ui).
            'data-wp-on--pointerdown' => 'mizzey/ui::actions.scrimDown',
            'data-wp-on--click'       => 'mizzey/ui::actions.backdrop',
        ],
        element('div', ['class' => classes('mizzey-overlay__panel', 'mizzey-minicart__panel')], $panel)
    );
}
