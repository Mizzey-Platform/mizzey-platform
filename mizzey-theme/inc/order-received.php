<?php
/**
 * The order received page (specs/074 slice 4; C1-Order-Confirmed-Desktop and -Phone, C1-Motion-Moments 4.10): Order
 * confirmed for a cash order and a paid card order, payment pending, the card return frames while a card order is
 * unpaid, the revisit gate, and the account offer or the signed-in note. Drawn by the checkout block on the theme's
 * order-confirmation template; who may see what is the plugin's rule (OrderReceived), WooCommerce's own.
 *
 * @package MizzeyTheme
 */

declare(strict_types=1);

namespace MizzeySite\Theme\OrderReceived;

use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\OrderReceived;
use MizzeySite\Orders\CustomerStatus;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Shipping\DeliveryEstimate;
use MizzeySite\Storefront\ProductBuy;

use function MizzeySite\Theme\Account\meter_messages;
use function MizzeySite\Theme\Account\password_assets;
use function MizzeySite\Theme\Account\password_field;
use function MizzeySite\Theme\Account\strength;
use function MizzeySite\Theme\CartPage\continue_url;
use function MizzeySite\Theme\CartPage\money;
use function MizzeySite\Theme\Checkout\head;
use function MizzeySite\Theme\Checkout\returned;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Components\idot;
use function MizzeySite\Theme\Components\loader;
use function MizzeySite\Theme\Components\zz;
use function MizzeySite\Theme\Icons\icon;

if (! defined('ABSPATH')) {
    exit;
}

add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets', 20);

/** A class list from single class names (each name a literal of its own). */
function classes(string ...$names): string
{
    return implode(' ', $names);
}

/** The checkout's order received address only, never the same endpoint under the account. */
function here(): bool
{
    return function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-received') && function_exists('is_checkout') && is_checkout();
}

function assets(): void
{
    // Pay for your order carries this page's footer, and so its stylesheet; none of its script.
    $pay = function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay');
    if (! here() && ! $pay) {
        return;
    }
    $css = get_theme_file_path('assets/css/order-received.css');
    if ($pay) {
        wp_enqueue_style('mizzey-order-received', get_theme_file_uri('assets/css/order-received.css'), ['mizzey-header'], is_file($css) ? (string) filemtime($css) : null);
        return;
    }
    // The account offer's password: the shared meter and Show of the account forms (inc/account.php).
    password_assets();
    wp_enqueue_style('mizzey-order-received', get_theme_file_uri('assets/css/order-received.css'), ['mizzey-header', 'mizzey-password-meter'], is_file($css) ? (string) filemtime($css) : null);
    wp_enqueue_script_module('mizzey-theme/order-received', get_theme_file_uri('assets/js/order-received.js'), ['mizzey-theme/password-meter'], (string) filemtime(get_theme_file_path('assets/js/order-received.js')));
}

/** The page: the frame the order and the visitor call for, nothing of the order before access is granted. */
function page(): string
{
    // The same endpoint under another page (the account's) is not this page: nothing of an order is drawn there.
    if (! here()) {
        return '';
    }
    $order = OrderReceived::order();
    // The plugin's frame (the purchase event asks the same): no tick and no "paid" for an order that is neither.
    $frame = OrderReceived::frame($order);
    if (! $order instanceof \WC_Order || 'missing' === $frame) {
        return shell('missing', '', element('section', ['class' => 'mizzey-received__card'], missing()));
    }
    switch ($frame) {
        case 'return':
            return returned($order);
        case 'none':
            return shell('none', '', element('section', ['class' => 'mizzey-received__card'], closed($order)));
        case 'verify':
            return shell('verify', '', element('section', ['class' => 'mizzey-received__card'], gate($order)));
        case 'ended':
            return shell('ended', '', ended($order));
        case 'pending':
            return shell('pending', '', confirmed($order, true));
    }

    return shell('confirmed', OrderReceived::first($order) ? ' is-first' : '', confirmed($order, false));
}

/** The secure header, the column, the policy links and the copyright, as drawn. */
function shell(string $frame, string $class, string $content): string
{
    return element('div', ['class' => 'mizzey-checkout mizzey-received' . $class, 'data-received' => $frame],
        head(false)
        . element('div', ['class' => 'mizzey-received__page'], $content)
        . footer());
}

/** No order under this address and key (a wrong key, a draft, a binned order): the same neutral answer for each. */
function missing(): string
{
    return element('h1', ['class' => 'mizzey-received__gate-title', 'tabindex' => '-1', 'data-received-focus' => ''], esc_html__('We couldn’t find an order with these details.', 'mizzey-site'))
        . element('a', ['class' => 'mizzey-received__link', 'href' => esc_url(continue_url())], esc_html__('Continue shopping', 'mizzey-site'));
}

/** The order the address names, for a visitor it is not shown to: no number, no detail. Sign in comes back here. */
function closed(\WC_Order $order): string
{
    $sign_in = add_query_arg('redirect_to', rawurlencode($order->get_checkout_order_received_url()), wc_get_page_permalink('myaccount'));

    return element('h1', ['class' => 'mizzey-received__gate-title', 'tabindex' => '-1', 'data-received-focus' => ''], esc_html__('Sign in to see this order', 'mizzey-site'))
        /* translators: %s: the order number with its sign, as in "#10482" */
        . element('p', [], sprintf(esc_html__('Order %s belongs to another account. Sign in with the account that placed it.', 'mizzey-site'), element('span', ['class' => 'mizzey-received__digits', 'dir' => 'ltr'], esc_html('#' . $order->get_order_number()))))
        . element('a', ['class' => 'mizzey-button mizzey-button--primary mizzey-button--block', 'href' => esc_url($sign_in)], element('span', ['class' => 'mizzey-button__label'], esc_html__('Sign in', 'mizzey-site')))
        . element('a', ['class' => 'mizzey-received__link', 'href' => esc_url(continue_url())], esc_html__('Continue shopping', 'mizzey-site'));
}

/** The revisit gate (revisited_later): the order's email before any detail. */
function gate(\WC_Order $order): string
{
    $said = OrderReceived::$said;
    $notice = (string) ($said['notice'] ?? '');
    $sign_in = add_query_arg('redirect_to', rawurlencode($order->get_checkout_order_received_url()), wc_get_page_permalink('myaccount'));

    $quiet = ! empty($said['quiet']);

    // At the limit (FR-014) Show order goes quiet, as drawn: the form says why and takes no more tries on this view.
    return element('form', ['class' => 'mizzey-received__gate', 'method' => 'post', 'action' => esc_url($order->get_checkout_order_received_url()), 'novalidate' => true, 'data-received-form' => '', 'data-received-quiet' => $quiet ? '' : null],
        element('h1', ['class' => 'mizzey-received__gate-title', 'tabindex' => '-1', 'data-received-focus' => ''], esc_html__('Sign in to see this order', 'mizzey-site'))
        /* translators: %s: the order number with its sign, as in "#10482" */
        . element('p', [], sprintf(esc_html__('For your security, enter the email address used for order %s.', 'mizzey-site'), element('span', ['class' => 'mizzey-received__digits', 'dir' => 'ltr'], esc_html('#' . $order->get_order_number()))))
        . element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'hidden' => '' === $notice], esc_html($notice))
        . element('input', ['type' => 'hidden', 'name' => OrderReceived::VERIFY, 'value' => '1'])
        . element('input', ['type' => 'hidden', 'name' => '_wpnonce', 'value' => wp_create_nonce('wc_verify_email')])
        . field(['id' => 'mizzey-received-email', 'name' => 'email', 'type' => 'email', 'label' => __('Email address', 'mizzey-site'), 'autocomplete' => 'email', 'required' => true, 'value' => (string) ($said['email'] ?? ''), 'error' => (string) ($said['email_error'] ?? '')])
        . button(['label' => __('Show order', 'mizzey-site'), 'type' => 'submit', 'block' => true, 'disabled' => $quiet])
        . offline()
        . element('template', ['data-received-busy' => ''], loader(['label' => __('Checking', 'mizzey-site')]))
        . element('a', ['class' => 'mizzey-received__link', 'href' => esc_url($sign_in)], esc_html__('Sign in instead', 'mizzey-site')));
}

/**
 * The line under an in-place form's button when Mizzey cannot be reached: the checkout's drawn offline line (FR-016,
 * fix 10), hidden until a fetch fails; order-received.js writes the sentence into it then, so it is announced.
 */
function offline(): string
{
    $sentence = __('We could not reach Mizzey. Check your connection and try again.', 'mizzey-site');
    return \MizzeySite\Theme\Components\offline_line(['class' => 'mizzey-received__offline', 'data-received-offline' => $sentence, 'hidden' => true], ' ');
}

/** A cancelled, refunded or failed order: its status and its one sentence, the number, nothing that says confirmed. */
function ended(\WC_Order $order): string
{
    $status = CustomerStatus::get((string) $order->get_status());
    $digits = element('span', ['class' => 'mizzey-received__digits', 'dir' => 'ltr'], esc_html('#' . $order->get_order_number()));
    $try = '';
    // C1-Order-Confirmed, 19 December 2026: each ended order says what happened to it, by number, in its own words.
    if ($order->has_status('cancelled')) {
        /* translators: %s: the order number with its sign, as in "#10482" */
        [$title, $line] = [esc_html__('This order was cancelled', 'mizzey-site'), sprintf(esc_html__('Order %s was cancelled and will not be delivered.', 'mizzey-site'), $digits)];
    } elseif ($order->has_status('refunded')) {
        /* translators: %s: the order number with its sign, as in "#10482" */
        [$title, $line] = [esc_html__('This order was refunded', 'mizzey-site'), sprintf(esc_html__('The refund for order %s has been issued.', 'mizzey-site'), $digits)];
    } elseif ($order->has_status('failed')) {
        $title = esc_html__('Your payment did not go through', 'mizzey-site');
        if ($order->needs_payment()) {
            /* translators: %s: the order number with its sign, as in "#10482" */
            $line = sprintf(esc_html__('Order %s is not paid yet. You can try the payment again.', 'mizzey-site'), $digits);
            $try = $order->get_checkout_payment_url();
        } else {
            /* translators: %s: the order number with its sign, as in "#10482" */
            $line = sprintf(esc_html__('Order %s was not paid and can no longer be paid.', 'mizzey-site'), $digits);
        }
    } else {
        [$title, $line] = [esc_html((string) $status['label']), esc_html((string) $status['line'])];
    }

    // C1-Order-Confirmed, ended states: no card, the heading centred, its sentence and the number; under What you ordered
    // the one action as the large primary (Try again, then Continue shopping as a link, when the order can still be paid).
    $label = '' !== $try ? esc_html_x('Try again', 'payment failed', 'mizzey-site') : esc_html__('Continue shopping', 'mizzey-site');
    $action = element('a', ['class' => classes('mizzey-button', 'mizzey-button--primary', 'mizzey-button--large', 'mizzey-received__track'), 'href' => esc_url('' !== $try ? $try : continue_url()), 'data-received-try' => '' !== $try ? '' : null], element('span', ['class' => 'mizzey-button__label'], $label));

    return element('div', ['class' => 'mizzey-received__hero'],
            element('h1', ['class' => 'mizzey-received__title', 'tabindex' => '-1', 'data-received-focus' => ''], $title)
            . element('p', ['class' => 'mizzey-received__intro'], $line)
            . number((string) $order->get_order_number()))
        . items($order)
        . element('div', ['class' => 'mizzey-received__actions'],
            $action
            . ('' !== $try ? element('a', ['class' => 'mizzey-received__link', 'href' => esc_url(continue_url())], esc_html__('Continue shopping', 'mizzey-site')) : ''));
}

/**
 * The celebration (owner, 22 December, in place of the five dots that stayed): the logo's i-dots as paper confetti.
 * Each piece bursts from behind the disc to its place, across and up in the stylesheet's step, turns and flips, then falls and fades away, so
 * the page rests clean. The first view only (the stylesheet), decoration for the eye.
 */
function dots(): string
{
    $pieces = [[-5, -20, -200], [7, -23, 160], [-14, -18, -260], [15, -16, 240], [-22, -10, -180], [22, -12, 280], [-25, -1, -320],
        [25, 0, 200], [-19, 7, -140], [19, 8, 300], [-10, -26, 220], [2, -28, -240], [-29, -16, 180], [29, -19, -220],
        [-19, -24, 260], [13, -27, -160], [-32, -6, 300], [32, -7, -280], [-26, 9, 200], [26, 10, -180]];
    $dots = '';
    foreach ($pieces as [$across, $up, $turn]) {
        $dots .= element('span', ['class' => 'mizzey-received__dot', 'style' => "--x:{$across};--y:{$up};--turn:{$turn}deg"], idot('mizzey-received__paper', ['width' => 14, 'height' => 12]));
    }

    return element('span', ['class' => 'mizzey-received__dots', 'aria-hidden' => 'true'], $dots);
}

/** Order confirmed (default, paid) or payment pending, from the order's own lines, address and method (FR-009). */
function confirmed(\WC_Order $order, bool $pending): string
{
    $number = (string) $order->get_order_number();
    $card = PayTabsProvider::ID === $order->get_payment_method();
    // Payment pending draws the disc alone with the information mark (frames 5 and 4): no art, no ZZ.
    $mark = $pending
        ? element('span', ['class' => classes('mizzey-received__disc', 'is-quiet'), 'role' => 'img', 'aria-label' => __('Order received', 'mizzey-site')], icon('info', ['size' => 40]))
        : element('span', ['class' => classes('mizzey-received__disc', 'is-done')], '<svg class="mizzey-received__tick" viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>');
    $hero = element('div', ['class' => 'mizzey-received__hero'],
        ($pending ? $mark : element('span', ['class' => 'mizzey-received__art', 'role' => 'img', 'aria-label' => __('Order confirmed', 'mizzey-site')], element('span', ['class' => 'mizzey-received__zz'], zz()) . dots() . $mark))
        . element('h1', ['class' => classes('mizzey-received__title', 'mizzey-received__rise'), 'tabindex' => '-1', 'data-received-focus' => ''], esc_html($pending ? __('We’ve received your order', 'mizzey-site') : __('Thank you, your order is confirmed', 'mizzey-site')))
        . ($card ? element('p', ['class' => 'mizzey-received__status'], esc_html($pending ? __('Status: Pending payment', 'mizzey-site') : __('Status: Confirmed', 'mizzey-site')))
            : ($order->has_status('on-hold') ? element('p', ['class' => 'mizzey-received__status'], esc_html__('Status: On hold', 'mizzey-site')) : ''))
        // A cash order not yet placed (pending or on hold) is received and being confirmed, never confirmed or ended.
        . element('p', ['class' => classes('mizzey-received__intro', 'mizzey-received__rise')], esc_html($pending
            ? ($card ? __('We’re confirming your payment with the secure payment page. We’ll email you as soon as it’s confirmed. Please don’t pay again.', 'mizzey-site') : __('We’re confirming your order. We’ll email you as soon as it’s confirmed.', 'mizzey-site'))
            : __('We will email you when your order ships.', 'mizzey-site')))
        . number($number));

    $cards = element('div', ['class' => 'mizzey-received__details'], address($order) . payment($order, $pending, $card));
    if ($pending) {
        return $hero . $cards;
    }
    // A guest tracks on the Track your order page (IA-21) in this language; a signed-in customer on the order itself.
    $tracking = get_page_by_path('track-your-order');
    $tracking = $tracking ? (int) apply_filters('wpml_object_id', $tracking->ID, 'page', true) : 0;
    $track = owner($order) ? $order->get_view_order_url() : ($tracking > 0 ? (string) get_permalink($tracking) : wc_get_page_permalink('myaccount'));
    $actions = element('div', ['class' => 'mizzey-received__actions'],
        element('a', ['class' => classes('mizzey-button', 'mizzey-button--primary', 'mizzey-button--large', 'mizzey-received__track'), 'href' => esc_url($track), 'data-received-track' => ''], element('span', ['class' => 'mizzey-button__label'], esc_html_x('Track your order', 'order confirmed button', 'mizzey-site')))
        . element('a', ['class' => 'mizzey-received__link', 'href' => esc_url(continue_url())], esc_html__('Continue shopping', 'mizzey-site')));

    return $hero . items($order) . $cards . $actions . account($order);
}

/** Whether the order is the signed-in customer's own (a guest order is nobody's account). */
function owner(\WC_Order $order): bool
{
    $customer = (int) $order->get_customer_id();

    return $customer > 0 && $customer === get_current_user_id();
}

/** The number panel, with Copy order number (FR-011): only the displayed number is copied. */
function number(string $number): string
{
    return element('div', ['class' => classes('mizzey-received__number', 'mizzey-received__rise')],
        element('span', ['class' => 'mizzey-received__overline'], esc_html__('Order number', 'mizzey-site'))
        . element('span', ['class' => 'mizzey-received__number-row'],
            element('span', ['class' => 'mizzey-received__number-value', 'dir' => 'ltr', 'data-received-number' => $number], esc_html('#' . $number))
            . element('span', ['class' => 'mizzey-received__copy-wrap'], element('button', ['type' => 'button', 'class' => 'mizzey-received__copy', 'aria-label' => __('Copy order number', 'mizzey-site'), 'data-received-copy' => '', 'hidden' => true, 'data-copied' => __('Copied', 'mizzey-site'), 'data-copy-failed' => __('Copy didn’t work. Select the number to copy it.', 'mizzey-site')],
                element('span', ['class' => 'mizzey-received__copy-icon'], icon('copy', ['size' => 20]))
                . '<svg class="mizzey-received__copy-tick" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>')
            // Centred under the button in both directions.
            . element('span', ['class' => 'mizzey-received__copied', 'role' => 'status', 'aria-live' => 'polite', 'data-received-copied' => ''], ''))));
}

/** What you ordered: each line as ordered, then the breakdown and the total. */
function items(\WC_Order $order): string
{
    $lines = '';
    // As the order was placed: the price paid and the regular price stored then, never the product's price today.
    $taxed = 'incl' === get_option('woocommerce_tax_display_cart');
    foreach ($order->get_items() as $item) {
        if (! $item instanceof \WC_Order_Item_Product) {
            continue;
        }
        $qty = max(1, (int) $item->get_quantity());
        $paid = (float) $order->get_line_subtotal($item, $taxed);
        $each = $paid / $qty;
        $product = $item->get_product();
        $regular = (float) $item->get_meta(OrderReceived::REGULAR);
        $image = $product ? $product->get_image('woocommerce_thumbnail', ['class' => 'mizzey-received__item-img', 'alt' => '']) : '';
        $meta = implode(', ', array_map(static fn ($m): string => wp_strip_all_tags((string) $m->display_value), $item->get_formatted_meta_data()));
        $price = element('span', [], money($paid))
            . ($qty > 1 ? element('span', ['class' => 'mizzey-received__each'], sprintf(
                /* translators: %s: a price, as in "EGP 1,750" */
                esc_html__('%s each', 'mizzey-site'),
                money($each)
            )) : '')
            // The struck price says "Was" to a screen reader, as the product card does.
            . (1 === $qty && $regular > $each ? element('s', ['class' => 'mizzey-received__was'], element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('Was', 'mizzey-site')) . ' ' . money($regular)) : '');
        $lines .= element('div', ['class' => 'mizzey-received__item'],
            element('span', ['class' => 'mizzey-received__item-image'], wp_kses_post($image))
            . element('span', ['class' => 'mizzey-received__item-body'],
                element('span', ['class' => 'mizzey-received__item-name'], esc_html($item->get_name()))
                . ('' !== $meta ? element('span', ['class' => 'mizzey-received__item-meta'], esc_html($meta)) : '')
                . element('span', ['class' => 'mizzey-received__item-foot'],
                    element('span', ['class' => 'mizzey-received__price'], $price)
                    /* translators: %s: how many of the item were ordered, as in "2" */
                    . element('span', ['class' => 'mizzey-received__qty'], sprintf(esc_html__('Qty %s', 'mizzey-site'), element('span', ['dir' => 'ltr'], esc_html((string) $qty)))))));
    }
    $sums = sums($order);
    // $label is markup already escaped.
    $row = static fn (string $label, string $value, string $class = ''): string => element('div', ['class' => 'mizzey-received__row' . $class], element('span', [], $label) . element('span', ['class' => 'mizzey-received__amount'], $value));
    $codes = $fees = $taxes = '';
    foreach ($sums['codes'] as [$label, $value]) {
        $codes .= $row($label, $value);
    }
    foreach ($sums['fees'] as [$label, $value]) {
        $fees .= $row($label, $value);
    }
    foreach ($sums['taxes'] as [$label, $value]) {
        $taxes .= $row($label, $value);
    }
    [$sum, $saved, $shipping] = [$sums['paid'], $sums['saved'], $sums['delivery']];
    $refunded = (float) $order->get_total_refunded();

    return element('section', ['class' => classes('mizzey-received__card', 'mizzey-received__items'), 'aria-labelledby' => 'mizzey-received-items'],
        element('h2', ['class' => 'mizzey-received__card-title', 'id' => 'mizzey-received-items'], esc_html__('What you ordered', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-received__lines'], $lines)
        . element('div', ['class' => 'mizzey-received__rule'])
        . element('div', ['class' => 'mizzey-received__rows'],
            $row(esc_html__('Subtotal', 'mizzey-site'), money($sum + $saved))
            . ($saved > 0 ? $row(esc_html_x('Saved on offers', 'order confirmed summary', 'mizzey-site'), less($saved)) : '')
            . $codes
            . $row(esc_html__('Delivery', 'mizzey-site'), $shipping > 0 ? money($shipping) : esc_html__('Free', 'mizzey-site'))
            . free_delivery()
            . $fees
            . $taxes
            . element('div', ['class' => 'mizzey-received__rule'])
            . $row(esc_html__('Total', 'mizzey-site'), money((float) $order->get_total()), ' mizzey-received__row--total')
            . ($refunded > 0 ? $row(esc_html__('Refunded', 'mizzey-site'), less($refunded)) : '')));
}

/**
 * The order's money as it was placed, shared by Order confirmed and Pay for your order: the lines' price paid, what
 * the offers saved (the regular price stored then, OrderReceived::REGULAR), each code as "Discount, CODE" or "Offer",
 * delivery, fees and taxes when prices are shown without them. Subtotal (paid + saved) less these makes the total.
 *
 * @return array{paid:float,saved:float,delivery:float,codes:list<array{0:string,1:string}>,fees:list<array{0:string,1:string}>,taxes:list<array{0:string,1:string}>}
 */
function sums(\WC_Order $order): array
{
    $taxed = 'incl' === get_option('woocommerce_tax_display_cart');
    $paid = $saved = 0.0;
    foreach ($order->get_items() as $item) {
        if (! $item instanceof \WC_Order_Item_Product) {
            continue;
        }
        $qty = max(1, (int) $item->get_quantity());
        $line = (float) $order->get_line_subtotal($item, $taxed);
        $each = $line / $qty;
        $paid += $line;
        $regular = (float) $item->get_meta(OrderReceived::REGULAR);
        $saved += $regular > $each ? ($regular - $each) * $qty : 0.0;
    }
    // Each code on its own row and each automatic promotion as "Offer", as checkout showed them. Labels are markup.
    $automatic = class_exists(AutomaticPromotions::class) ? AutomaticPromotions::automaticCodes() : [];
    $codes = [];
    foreach ($order->get_items('coupon') as $coupon) {
        if (! $coupon instanceof \WC_Order_Item_Coupon) {
            continue;
        }
        $amount = (float) $coupon->get_discount() + ($taxed ? (float) $coupon->get_discount_tax() : 0.0);
        if ($amount <= 0) {
            continue;
        }
        $code = (string) $coupon->get_code();
        $label = in_array(wc_format_coupon_code($code), $automatic, true)
            ? esc_html__('Offer', 'mizzey-site')
            /* translators: 1: "Discount"; 2: the discount code, as in "Discount, SAVE10". Only the comma is translated. */
            : sprintf(esc_html_x('%1$s, %2$s', 'discount row and its code', 'mizzey-site'), esc_html__('Discount', 'mizzey-site'), element('bdi', ['dir' => 'ltr'], esc_html(wc_strtoupper($code))));
        $codes[] = [$label, less($amount)];
    }
    // Fees (a charge, or a discount as a negative fee) and tax when prices are shown without it.
    $fees = [];
    foreach ($order->get_fees() as $fee) {
        $amount = (float) $fee->get_total() + ($taxed ? (float) $fee->get_total_tax() : 0.0);
        if (0.0 !== $amount) {
            $fees[] = [esc_html($fee->get_name()), $amount < 0 ? less(-$amount) : money($amount)];
        }
    }
    $taxes = [];
    foreach ($taxed ? [] : $order->get_tax_totals() as $tax) {
        if ((float) $tax->amount > 0) {
            $taxes[] = [esc_html((string) $tax->label), money((float) $tax->amount)];
        }
    }

    return [
        'paid'     => $paid,
        'saved'    => round($saved, wc_get_price_decimals()),
        'delivery' => (float) $order->get_shipping_total() + ($taxed ? (float) $order->get_shipping_tax() : 0.0),
        'codes'    => $codes,
        'fees'     => $fees,
        'taxes'    => $taxes,
    ];
}

/** A saving or a discount as the board writes it, with a plain hyphen: "-EGP 230". */
function less(float $amount): string
{
    return str_replace('−', '-', money($amount, true));
}

/** The store's free delivery rule under the Delivery row (13/20, muted), only when one is set. */
function free_delivery(): string
{
    $from = class_exists(ProductBuy::class) ? ProductBuy::freeDeliveryFrom() : null;
    if (null === $from) {
        return '';
    }

    /* translators: %s: the order amount that earns free delivery, as in "EGP 1,000" */
    return element('p', ['class' => 'mizzey-received__free'], sprintf(esc_html__('Free delivery on orders over %s', 'mizzey-site'), money($from)));
}

function address(\WC_Order $order): string
{
    $name = trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name());
    /* translators: between the city and the governorate in an address, as in "Sheikh Zayed, Giza" */
    $lines = array_filter([$order->get_shipping_address_1(), $order->get_shipping_address_2(), implode(_x(', ', 'city and governorate', 'mizzey-site'), array_filter([$order->get_shipping_city(), WC()->countries->get_states('EG')[$order->get_shipping_state()] ?? '']))]);
    $phone = '' !== $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();

    return element('section', ['class' => classes('mizzey-received__card', 'mizzey-received__detail')],
        element('h2', ['class' => 'mizzey-received__detail-title'], icon('pin', ['size' => 20]) . esc_html__('Delivery address', 'mizzey-site'))
        . element('span', [], esc_html($name))
        . element('span', ['class' => 'mizzey-received__muted'], implode('<br>', array_map('esc_html', $lines)) . ('' !== $phone ? '<br>' . element('span', ['class' => 'mizzey-received__digits', 'dir' => 'ltr'], esc_html(CheckoutAddress::grouped($phone))) : '')));
}

function payment(\WC_Order $order, bool $pending, bool $card): string
{
    $total = money((float) $order->get_total());
    $method = $order->get_shipping_method();
    // The chosen rate's delivery estimate on its own line under the method, as the Shipping step shows it.
    $estimate = '';
    foreach ($order->get_items('shipping') as $rate) {
        $estimate = $rate instanceof \WC_Order_Item_Shipping ? trim(wp_strip_all_tags(html_entity_decode((string) $rate->get_meta(DeliveryEstimate::META)))) : '';
        if ('' !== $estimate) {
            break;
        }
    }
    if ($pending && $card) {
        [$title, $line] = [esc_html__('Card · being confirmed', 'mizzey-site'), esc_html__('No delivery estimate until the payment is confirmed', 'mizzey-site')];
    } elseif ($pending) {
        [$title, $line] = [esc_html__('Cash on delivery', 'mizzey-site'), esc_html__('No delivery estimate until the order is confirmed', 'mizzey-site')];
    } elseif ($card && $order->is_paid()) {
        /* translators: %s: the amount paid, as in "EGP 10,540" */
        [$title, $line] = [esc_html__('Paid by card', 'mizzey-site'), sprintf(esc_html__('%s paid on the secure payment page', 'mizzey-site'), $total)];
    } elseif (CheckoutPayment::COD === $order->get_payment_method()) {
        /* translators: %s: the amount due, as in "EGP 10,540" */
        [$title, $line] = [esc_html__('Cash on delivery', 'mizzey-site'), sprintf(esc_html__('Pay %s in cash when it arrives', 'mizzey-site'), $total)];
    } else {
        [$title, $line] = [esc_html($order->get_payment_method_title()), $total];
    }
    $line .= ! $pending && '' !== $method ? '<br>' . esc_html($method) . ('' !== $estimate ? '<br>' . esc_html($estimate) : '') : '';

    return element('section', ['class' => classes('mizzey-received__card', 'mizzey-received__detail')],
        element('h2', ['class' => 'mizzey-received__detail-title'], icon($card ? 'card' : 'cod', ['size' => 20]) . esc_html__('Payment and delivery', 'mizzey-site'))
        . element('span', [], $title)
        . element('span', ['class' => 'mizzey-received__muted'], $line));
}

/** The account offer for a guest (US6.4), or the signed-in note in its place. */
function account(\WC_Order $order): string
{
    $said = OrderReceived::$said;
    $state = (string) ($said['offer'] ?? '');
    // The account just made signs the shopper in: its answer comes before the signed-in note.
    if (is_user_logged_in() && 'done' !== $state) {
        // Only the customer's own order is said to be in their account; a guest's order offers nothing here.
        if (! owner($order)) {
            return '';
        }
        return element('section', ['class' => 'mizzey-received__quiet'],
            element('p', ['class' => 'mizzey-received__quiet-title'], esc_html__('This order is saved in your account.', 'mizzey-site'))
            . element('a', ['class' => 'mizzey-received__link', 'href' => esc_url(wc_get_account_endpoint_url('orders'))], esc_html__('View your orders', 'mizzey-site')));
    }
    if ('done' === $state) {
        // C1-Order-Confirmed, the offer's endings: a white card; made, the 32 success tile with its tick before the words.
        return element('section', ['class' => classes('mizzey-received__quiet', 'mizzey-received__ending'), 'data-received-offer' => 'done'],
            element('div', ['class' => 'mizzey-received__ending-row'],
                element('span', ['class' => 'mizzey-received__ending-tile', 'aria-hidden' => 'true'], '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>')
                . element('div', ['class' => 'mizzey-received__ending-text'],
                    element('p', ['class' => 'mizzey-received__quiet-title', 'tabindex' => '-1', 'data-received-focus' => ''], esc_html__('Your account is ready.', 'mizzey-site'))
                    . element('p', ['class' => 'mizzey-received__quiet-text'], esc_html__('You are signed in. This order and your address are saved in your account.', 'mizzey-site'))))
            . element('a', ['class' => 'mizzey-received__link', 'href' => esc_url(wc_get_account_endpoint_url('orders'))], esc_html__('View your orders', 'mizzey-site')));
    }
    if ('declined' === $state) {
        return element('section', ['class' => classes('mizzey-received__quiet', 'mizzey-received__ending'), 'data-received-offer' => 'declined'],
            element('p', ['class' => 'mizzey-received__quiet-title', 'tabindex' => '-1', 'data-received-focus' => ''], esc_html__('No account created.', 'mizzey-site'))
            . element('p', ['class' => 'mizzey-received__quiet-text'], esc_html__('Your order is confirmed all the same. You can create an account any time from Account.', 'mizzey-site')));
    }
    $offer = OrderReceived::offer($order);
    $url = esc_url($order->get_checkout_order_received_url());
    if ('offer' !== $offer) {
        return '';
    }
    $open = 'open' === $state || isset($_GET['account']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only opens the form.
    $error = (string) ($said['password_error'] ?? '');
    $notice = (string) ($said['offer_notice'] ?? '');
    // The offer asks for the password only (C1-Order-Confirmed, 14 December 2026): the order's email, mobile number and
    // address are shown read-only, the number in the saved form (+20, then 2-4-4), and the account is made for them.
    $phone = '' !== $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone();
    $place = implode(_x(', ', 'city and governorate', 'mizzey-site'), array_filter([$order->get_shipping_address_1(), $order->get_shipping_address_2(), $order->get_shipping_city(), WC()->countries->get_states('EG')[$order->get_shipping_state()] ?? '']));
    $rows = '';
    foreach ([
        [__('Email address', 'mizzey-site'), element('span', ['dir' => 'ltr'], esc_html($order->get_billing_email()))],
        [__('Mobile number', 'mizzey-site'), '' !== $phone ? element('span', ['dir' => 'ltr'], esc_html(CheckoutAddress::grouped($phone))) : ''],
        [__('Address', 'mizzey-site'), esc_html($place)],
    ] as [$label, $value]) {
        $rows .= '' === $value ? '' : element('div', [], element('dt', [], esc_html($label)) . element('dd', [], $value));
    }
    $helper = sprintf(/* translators: %d: the fewest characters a password may have */ __('At least %d characters.', 'mizzey-site'), PasswordRules::MIN);
    $form = element('form', ['class' => 'mizzey-received__offer-form', 'data-helper' => $helper, 'method' => 'post', 'action' => $url, 'novalidate' => true, 'data-received-form' => '', 'data-received-offer-form' => '', 'hidden' => ! $open, 'data-messages' => (string) wp_json_encode(meter_messages())],
        element('div', ['class' => 'mizzey-received__offer-text'],
            element('h2', ['class' => 'mizzey-received__offer-title', 'tabindex' => '-1', 'data-received-focus' => $open ? '' : null], esc_html_x('Save your details, create an account', 'account offer, opened', 'mizzey-site'))
            . element('p', ['class' => 'mizzey-received__quiet-text'], esc_html_x('Set a password and your address is ready next time. Optional.', 'account offer, opened', 'mizzey-site')))
        . element('dl', ['class' => 'mizzey-received__offer-rows'], $rows)
        . element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'hidden' => '' === $notice], esc_html($notice))
        . element('input', ['type' => 'hidden', 'name' => 'create-account', 'value' => '1'])
        . element('input', ['type' => 'hidden', 'name' => '_wpnonce', 'value' => wp_create_nonce('wc_create_account')])
        . SignupCheck::fields('order-received')
        // The live meter of Create an account (PasswordRules' words, the order's email, names and phone among them), and its Show.
        . password_field(['id' => 'mizzey-received-password', 'name' => 'password', 'label' => __('Password', 'mizzey-site'), 'autocomplete' => 'new-password', 'error' => $error, 'helper' => $helper])
        . strength('mizzey-received-password', null, PasswordRules::orderInputs($order))
        . element('div', ['class' => 'mizzey-received__offer-actions'],
            button(['label' => __('Create account', 'mizzey-site'), 'type' => 'submit', 'variant' => 'primary'])
            . element('button', ['type' => 'submit', 'class' => classes('mizzey-received__link', 'mizzey-received__decline'), 'name' => OrderReceived::OFFER, 'value' => 'decline', 'formnovalidate' => true], esc_html__('No thanks', 'mizzey-site')))
        . offline()
        . element('template', ['data-received-busy' => ''], loader(['label' => __('Working', 'mizzey-site')])));

    return element('section', ['class' => 'mizzey-received__offer' . ($open ? ' is-open' : ''), 'data-received-offer' => 'offer'],
        element('div', ['class' => 'mizzey-received__offer-head', 'hidden' => $open],
            element('div', ['class' => 'mizzey-received__offer-text'],
                element('h2', ['class' => 'mizzey-received__offer-title'], esc_html__('Save your details, create an account', 'mizzey-site'))
                . element('p', ['class' => 'mizzey-received__quiet-text'], esc_html__('Set a password and your address is ready next time. Optional.', 'mizzey-site')))
            // Without script this opens the form by a plain visit; with it, in place.
            . element('a', ['class' => classes('mizzey-button', 'mizzey-button--secondary', 'mizzey-received__open'), 'href' => esc_url(add_query_arg('account', '1', $order->get_checkout_order_received_url())), 'data-received-open' => ''], element('span', ['class' => 'mizzey-button__label'], esc_html__('Create an account', 'mizzey-site'))))
        . $form);
}

/** The site footer block's own settings (its Indigo logo, Customer care menu and legal line), or none. */
function site_footer(): array
{
    $part = function_exists('get_block_template') ? get_block_template(get_stylesheet() . '//footer', 'wp_template_part') : null;
    foreach (parse_blocks($part ? (string) $part->content : '') as $block) {
        if ('mizzey/site-footer' === ($block['blockName'] ?? '')) {
            return is_array($block['attrs'] ?? null) ? $block['attrs'] : [];
        }
    }

    return [];
}

/** A page by its slug in this language, or none. */
function page_url(string $slug): string
{
    $page = get_page_by_path($slug);
    $id = $page ? (int) apply_filters('wpml_object_id', $page->ID, 'page', true) : 0;

    return $id > 0 ? (string) get_permalink($id) : '';
}

/** One column: its title over its links; a column with no link is not drawn. */
function column(string $title, array $links, string $class = '', string $control = ''): string
{
    $items = '';
    foreach ($links as [$label, $url, $extra]) {
        $items .= '' !== $url ? element('a', ['class' => 'mizzey-after__link', 'href' => esc_url($url)] + $extra, $label) : '';
    }
    $items .= $control;

    return '' === $items ? '' : element('nav', ['class' => classes('mizzey-after__column', $class), 'aria-label' => $title], element('h3', ['class' => 'mizzey-after__title'], esc_html($title)) . element('div', ['class' => 'mizzey-after__links'], $items));
}

/**
 * The compact footer after a purchase (C1-Order-Confirmed and C1-Pay-For-Order, 19 December 2026): the Indigo logo and
 * the other language, Help and contact, Returns and delivery, Legal, and the copyright. The checkout itself keeps none.
 */
function footer(): string
{
    $lang = \MizzeySite\Theme\Footer\language();
    $site = site_footer();
    $email = '';
    $care = \MizzeySite\Theme\Footer\menu_for($site['care'] ?? [], $lang);
    foreach ($care ? \MizzeySite\Theme\Footer\menu_links($care) : [] as $link) {
        if ('mailto' === wp_parse_url((string) $link['url'], PHP_URL_SCHEME)) {
            $email = (string) $link['url'];
            break;
        }
    }
    $whatsapp = class_exists('MizzeySite\\Storefront\\ContactLinks') ? \MizzeySite\Storefront\ContactLinks::whatsappUrl($lang) : '';
    $help = column(__('Help and contact', 'mizzey-site'), [
        [esc_html__('Help & FAQ', 'mizzey-site'), page_url('help'), []],
        [esc_html__('Contact us', 'mizzey-site'), page_url('contact-us'), []],
        [esc_html__('Chat on WhatsApp', 'mizzey-site') . element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('(opens in a new tab)', 'mizzey-site')), $whatsapp, ['target' => '_blank', 'rel' => 'noopener noreferrer']],
        [element('span', ['dir' => 'ltr', 'class' => 'mizzey-after__email'], esc_html(substr($email, 7))), $email, []],
    ], 'mizzey-after__column--help');
    $more = column(__('Returns and delivery', 'mizzey-site'), [
        [esc_html__('Returns and refunds', 'mizzey-site'), page_url('returns-and-refunds'), []],
        [esc_html__('Shipping policy', 'mizzey-site'), page_url('shipping-policy'), []],
    ]) . column(__('Legal', 'mizzey-site'), [
        [esc_html__('Privacy policy', 'mizzey-site'), page_url('privacy-policy'), []],
        [esc_html__('Terms and conditions', 'mizzey-site'), page_url('terms-and-conditions'), []],
    ], '', \MizzeySite\Theme\Footer\preferences_button(__('Cookie settings', 'mizzey-site'), implode(' ', ['mizzey-after__link', 'mizzey-cookie-settings'])));
    // Cookie settings (specs/043) sits in the Legal column, so the banner's own strip is not printed under this footer.
    do_action('mizzey_footer_consent_link');
    $legal = is_array($site['legal'] ?? null) ? trim(wp_strip_all_tags((string) ($site['legal'][$lang] ?? ''))) : '';
    /* translators: %d: the year */
    $legal = '' !== $legal ? $legal : sprintf(__('© %d Mizzey. Mizzey is a registered trademark.', 'mizzey-site'), (int) wp_date('Y'));

    return element('footer', ['class' => 'mizzey-after', 'aria-label' => __('After your order', 'mizzey-site')],
        element('div', ['class' => 'mizzey-after__inner'],
            element('div', ['class' => 'mizzey-after__brand'], \MizzeySite\Theme\Footer\logo('indigo', (int) ($site['darkLogo'] ?? 0)) . \MizzeySite\Theme\Footer\language_link($lang))
            . element('div', ['class' => 'mizzey-after__columns'], $help . ('' !== $more ? element('div', ['class' => 'mizzey-after__more'], $more) : ''))
            . element('p', ['class' => 'mizzey-after__legal'], esc_html($legal))));
}
