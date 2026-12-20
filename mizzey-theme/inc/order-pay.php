<?php
/**
 * Pay for your order (specs/074, C1-Pay-For-Order): the page "Pay now" opens for an unpaid order, from checkout, from
 * My Account and from the payment failed email. The order as ordered, its online methods only, the terms box of
 * checkout and Pay now; a refused card shows checkout's failed frame, and an order that is paid, cancelled or past its
 * time answers with one sentence and one action. Only WooCommerce's own access (the order key, and the signed-in owner
 * for an account's order) reaches any of it; everyone else gets WooCommerce's own answer.
 *
 * @package MizzeyTheme
 */

declare(strict_types=1);

namespace MizzeySite\Theme\OrderPay;

use MizzeySite\Checkout\CheckoutPayment;

use function MizzeySite\Theme\CartPage\money;
use function MizzeySite\Theme\CartPage\row;
use function MizzeySite\Theme\Checkout\classed_button;
use function MizzeySite\Theme\Checkout\head;
use function MizzeySite\Theme\Checkout\legal;
use function MizzeySite\Theme\Checkout\policies;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Icons\icon;

/** Whether this request is the pay page. */
function here(): bool
{
    return function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay');
}

/** The order the address names, when WooCommerce would let this visitor pay it, or null. */
function order(): ?\WC_Order
{
    $order = wc_get_order(absint(get_query_var('order-pay')));
    $key = isset($_GET['key']) ? wc_clean(wp_unslash((string) $_GET['key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (! $order instanceof \WC_Order || 'checkout-draft' === $order->get_status() || '' === $key || ! hash_equals($order->get_order_key(), $key)) {
        return null;
    }

    return current_user_can('pay_for_order', $order->get_id()) ? $order : null;
}

/** The frame the order calls for: payable, refused (a failed card), paid, or ended (cancelled or past its time). */
function frame(\WC_Order $order): string
{
    if ($order->is_paid()) {
        return 'paid';
    }
    $valid = (array) apply_filters('woocommerce_valid_order_statuses_for_payment', ['pending', 'failed'], $order);
    if (! $order->needs_payment() || ! $order->has_status($valid)) {
        return 'ended';
    }
    // Choose another method comes back here without script; with it the page changes in place.
    $choose = isset($_GET['choose']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    return $order->has_status('failed') && ! $choose ? 'refused' : 'payable';
}

add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets', 30);

/** The pay page's own layer over checkout's and the order received page's stylesheets, and its module. */
function assets(): void
{
    if (! here() || null === order()) {
        return;
    }
    // The secure header, the method cards, the terms box, the summary lines and the phone bar are checkout's.
    $css = get_theme_file_path('assets/css/order-pay.css');
    wp_enqueue_style('mizzey-order-pay', get_theme_file_uri('assets/css/order-pay.css'), ['mizzey-checkout-page', 'mizzey-order-received'], is_file($css) ? (string) filemtime($css) : null);
    // The terms popup is sign-up's: its module is imported, with its stylesheet, on the first press of the box or a link.
    \MizzeySite\Theme\Account\policies_assets();
    $js = 'assets/js/order-pay.js';
    wp_enqueue_script_module('mizzey-theme/order-pay', get_theme_file_uri($js), [['id' => 'mizzey-theme/policies', 'import' => 'dynamic']], (string) filemtime(get_theme_file_path($js)));
}

/** The page, or WooCommerce's own answer (the form, the sign-in or the refusal) for a visitor it does not let pay. */
function page(callable $woo): string
{
    $order = order();
    if (null === $order) {
        return $woo();
    }
    $frame = frame($order);
    // A no-script Pay now the server refused comes back here with WooCommerce's notice: said under the box or above Pay now.
    $said = '';
    if (function_exists('wc_get_notices')) {
        foreach ((array) wc_get_notices('error') as $notice) {
            $said = '' !== $said ? $said : trim(html_entity_decode(wp_strip_all_tags((string) (is_array($notice) ? ($notice['notice'] ?? '') : $notice)), ENT_QUOTES, 'UTF-8'));
        }
        wc_clear_notices();
    }
    if ('paid' === $frame || 'ended' === $frame) {
        $content = ended($order, $frame);
    } else {
        $content = ('refused' === $frame ? refused($order) : '') . payable($order, 'refused' === $frame, $said);
    }

    return element('div', ['class' => 'mizzey-checkout mizzey-pay', 'data-pay' => $frame, 'data-policies-style' => esc_url(\MizzeySite\Theme\Account\policies_assets()),
        'data-messages' => wp_json_encode(['terms' => __('Tick the box to agree before you pay.', 'mizzey-site'), 'failed' => __('That did not work. Please try again.', 'mizzey-site'), 'offline' => __('We could not reach Mizzey. Check your connection and try again.', 'mizzey-site')])],
        head()
        . element('main', ['class' => 'mizzey-pay__page'], $content)
        . ('paid' === $frame || 'ended' === $frame ? '' : policies() . element('template', ['data-pay-offline' => ''], \MizzeySite\Theme\Components\offline_line()))
        . \MizzeySite\Theme\OrderReceived\footer());
}

/** Already paid, or no longer payable: one sentence and one action (C1-Pay-For-Order 5 and 6). */
function ended(\WC_Order $order, string $frame): string
{
    if ('paid' === $frame) {
        $view = is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
        [$title, $line, $label, $url, $mark] = [__('This order is already paid.', 'mizzey-site'), __('There is nothing more to pay. We will email you when your order ships.', 'mizzey-site'), __('View order', 'mizzey-site'), $view, 'check'];
    } else {
        [$title, $line, $label, $url, $mark] = [__('This order can no longer be paid.', 'mizzey-site'), __('It was cancelled or its time to pay has passed. Nothing has been charged. Add the items to your cart to order again.', 'mizzey-site'), __('Go to your cart', 'mizzey-site'), wc_get_cart_url(), 'alert'];
    }

    return element('section', ['class' => implode(' ', ['mizzey-pay__frame', 'is-' . $frame])],
        element('span', ['class' => 'mizzey-pay__disc', 'aria-hidden' => 'true'], icon($mark, ['size' => 32]))
        . element('h1', ['class' => 'mizzey-pay__frame-title', 'tabindex' => '-1'], esc_html($title))
        . element('p', ['class' => 'mizzey-pay__frame-text'], esc_html($line))
        . element('div', ['class' => 'mizzey-pay__actions'], element('a', ['class' => 'mizzey-button mizzey-button--primary mizzey-button--large mizzey-button--block', 'href' => esc_url($url)], element('span', ['class' => 'mizzey-button__label'], esc_html($label)))));
}

/** The card refused again: checkout's failed frame at the reading measure (C1-Pay-For-Order 4). */
function refused(\WC_Order $order): string
{
    // Try again: the same order to the secure payment page; its terms were agreed when it was placed.
    $try = element('form', ['class' => 'mizzey-pay__again', 'method' => 'post', 'action' => esc_url($order->get_checkout_payment_url()), 'data-pay-form' => ''],
        hidden($order)
        . element('input', ['type' => 'hidden', 'name' => 'payment_method', 'value' => method($order)])
        . button(['label' => __('Try again', 'mizzey-site'), 'type' => 'submit', 'size' => 'large', 'block' => true, 'attrs' => ['data-pay-submit' => '']])
        . element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'data-pay-said' => '', 'hidden' => true], ''));

    return element('section', ['class' => implode(' ', ['mizzey-pay__frame', 'is-refused']), 'data-pay-refused' => ''],
        element('span', ['class' => 'mizzey-pay__disc', 'aria-hidden' => 'true'], icon('alert', ['size' => 32]))
        . element('h1', ['class' => 'mizzey-pay__frame-title', 'tabindex' => '-1'], esc_html__('The payment did not go through', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-pay__frame-text'], esc_html__('No money was taken. Your order is saved. Try again, or pay another way.', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-pay__actions'],
            $try
            . element('a', ['class' => 'mizzey-button mizzey-button--secondary mizzey-button--large mizzey-button--block', 'href' => esc_url(add_query_arg('choose', '1', $order->get_checkout_payment_url())), 'data-pay-choose' => ''], element('span', ['class' => 'mizzey-button__label'], esc_html__('Choose another method', 'mizzey-site')))));
}

/** The pay form's own fields: WooCommerce's pay action and its nonce. */
function hidden(\WC_Order $order): string
{
    return element('input', ['type' => 'hidden', 'name' => 'woocommerce_pay', 'value' => '1'])
        . element('input', ['type' => 'hidden', 'name' => 'woocommerce-pay-nonce', 'value' => wp_create_nonce('woocommerce-pay')]);
}

/** The online methods this order can be paid by now: cash on delivery is never offered for an order paid later. */
function methods(\WC_Order $order): array
{
    $online = array_values(array_filter(CheckoutPayment::methods(), static fn (array $m): bool => CheckoutPayment::COD !== $m['id']));
    $kept = (string) $order->get_payment_method();
    $chosen = in_array($kept, array_column(array_filter($online, static fn (array $m): bool => $m['usable']), 'id'), true) ? $kept : '';
    foreach ($online as $i => $m) {
        if ('' === $chosen && $m['usable']) {
            $chosen = $m['id'];
        }
        $online[$i]['chosen'] = $m['id'] === $chosen;
    }

    return $online;
}

/** The method Try again sends: the order's own when it can take a payment, else the first that can. */
function method(\WC_Order $order): string
{
    foreach (methods($order) as $m) {
        if ($m['chosen']) {
            return $m['id'];
        }
    }

    return '';
}

/** C1-Pay-For-Order 1: the title, the Payment card and the summary as ordered; on the phone Pay now in the bar. */
function payable(\WC_Order $order, bool $hidden, string $said): string
{
    $terms_said = __('Tick the box to agree before you pay.', 'mizzey-site') === $said ? $said : '';
    $said = '' !== $terms_said ? '' : $said;
    $methods = methods($order);
    $usable = in_array(true, array_column($methods, 'usable'), true);
    $cards = '';
    foreach ($methods as $m) {
        $cards .= element('label', ['class' => 'mizzey-checkout__method' . ($m['usable'] ? '' : ' is-unavailable')],
            element('input', ['type' => 'radio', 'name' => 'payment_method', 'value' => $m['id'], 'class' => 'mizzey-checkout__method-input', 'checked' => $m['chosen'], 'disabled' => ! $m['usable']])
            . element('span', ['class' => 'mizzey-checkout__method-dot', 'aria-hidden' => 'true'])
            . element('span', ['class' => 'mizzey-checkout__method-text'],
                element('span', ['class' => 'mizzey-checkout__method-name'], esc_html($m['name']))
                . element('span', ['class' => 'mizzey-checkout__method-estimate'], esc_html($m['usable'] ? $m['line'] : __('Not available at the moment.', 'mizzey-site')))));
    }
    [$terms, $privacy] = legal();
    $links = ('' !== $terms ? element('a', ['class' => 'mizzey-checkout__legal-link', 'href' => esc_url($terms), 'target' => '_blank', 'rel' => 'noopener', 'data-mizzey-policies' => 'terms'], esc_html__('Read the terms and conditions', 'mizzey-site')) : '')
        . ('' !== $privacy ? element('a', ['class' => 'mizzey-checkout__legal-link', 'href' => esc_url($privacy), 'target' => '_blank', 'rel' => 'noopener', 'data-mizzey-policies' => 'privacy'], esc_html__('Read the privacy policy', 'mizzey-site')) : '');
    $recorded = is_user_logged_in() && class_exists(\MizzeySite\Accounts\RegistrationForm::class) && \MizzeySite\Accounts\RegistrationForm::recorded(get_current_user_id());
    $pay = static fn (string $class, array $attrs = []): string => classed_button(button(['label' => __('Pay now', 'mizzey-site'), 'type' => 'submit', 'size' => 'large', 'block' => '' === $class ? true : false, 'disabled' => ! $usable, 'attrs' => ['form' => 'mizzey-pay-form', 'data-pay-submit' => ''] + $attrs]), 'mizzey-pay__now' . $class);
    $number = element('span', ['class' => 'mizzey-pay__digits', 'dir' => 'ltr'], esc_html('#' . $order->get_order_number()));

    $payment = element('section', ['class' => implode(' ', ['mizzey-checkout__section', 'mizzey-pay__payment']), 'aria-labelledby' => 'mizzey-pay-payment-title'],
        element('div', ['class' => 'mizzey-checkout__section-head'], element('span', ['class' => 'mizzey-checkout__number', 'aria-hidden' => 'true'], '1') . element('h2', ['class' => 'mizzey-checkout__section-title', 'id' => 'mizzey-pay-payment-title'], esc_html__('Payment', 'mizzey-site')))
        . element('form', ['class' => 'mizzey-pay__form', 'id' => 'mizzey-pay-form', 'method' => 'post', 'action' => esc_url($order->get_checkout_payment_url()), 'novalidate' => true, 'data-pay-form' => ''],
            hidden($order)
            . element('input', ['type' => 'hidden', 'name' => 'terms-field', 'value' => '1'])
            . ($usable ? element('div', ['class' => 'mizzey-checkout__methods', 'role' => 'radiogroup', 'aria-label' => __('Payment method', 'mizzey-site')], $cards)
                : element('p', ['class' => 'mizzey-checkout__said', 'role' => 'status'], esc_html__('Payment isn’t available at the moment.', 'mizzey-site')))
            . element('div', ['class' => 'mizzey-checkout__terms' . ('' !== $terms_said ? ' is-error' : ''), 'data-pay-terms' => '', 'data-pay-terms-recorded' => $recorded],
                element('label', ['class' => 'mizzey-checkout__terms-label'],
                    element('input', ['type' => 'checkbox', 'class' => 'mizzey-checkout__terms-box', 'name' => 'terms', 'value' => 'yes', 'aria-describedby' => 'mizzey-pay-terms-message', 'aria-invalid' => '' !== $terms_said ? 'true' : null])
                    . element('span', [], esc_html__('I agree to the terms and conditions and the privacy policy.', 'mizzey-site')))
                . element('span', ['class' => 'mizzey-field__message', 'id' => 'mizzey-pay-terms-message', 'data-pay-terms-message' => ''], esc_html($terms_said))
                . ('' !== $links ? element('p', ['class' => 'mizzey-checkout__legal'], $links) : ''))
            . element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'data-pay-said' => '', 'hidden' => '' === $said], esc_html($said))
            . $pay('')
            . element('p', ['class' => 'mizzey-pay__going', 'role' => 'status', 'data-pay-going' => '', 'data-text' => __('Taking you to the secure payment page', 'mizzey-site')], ''))
        . element('template', ['data-pay-busy' => ''], button(['label' => __('Pay now', 'mizzey-site'), 'busy' => true, 'busy_label' => __('Taking you to the secure payment page', 'mizzey-site')])));

    return element('div', ['class' => 'mizzey-pay__payable', 'data-pay-payable' => '', 'hidden' => $hidden],
        element('div', ['class' => 'mizzey-pay__intro'],
            /* translators: %s: the order number with its sign, as in "#10482" */
            element('h1', ['class' => 'mizzey-pay__title', 'tabindex' => '-1'], sprintf(esc_html__('Pay for order %s', 'mizzey-site'), $number))
            . element('p', ['class' => 'mizzey-pay__lead'], esc_html__('Your order is saved and waits for its payment. Choose how to pay.', 'mizzey-site')))
        . element('div', ['class' => 'mizzey-pay__grid'], element('div', ['class' => 'mizzey-pay__main'], $payment) . summary($order))
        . element('div', ['class' => implode(' ', ['mizzey-checkout-bar', 'mizzey-pay__bar'])],
            element('span', ['class' => 'mizzey-checkout-bar__sum'],
                element('span', ['class' => 'mizzey-checkout-bar__label'], esc_html__('Total', 'mizzey-site'))
                . element('span', ['class' => 'mizzey-checkout-bar__amount'], money((float) $order->get_total())))
            . $pay('-bar')));
}

/** The order as ordered: its lines, its sums and when it was ordered; nothing here can change them. */
function summary(\WC_Order $order): string
{
    $lines = '';
    $before = 0.0;
    $after = 0.0;
    foreach ($order->get_items() as $item) {
        if (! $item instanceof \WC_Order_Item_Product) {
            continue;
        }
        $product = $item->get_product();
        $before += (float) $order->get_line_subtotal($item, true);
        $total = (float) $order->get_line_total($item, true);
        $after += $total;
        $options = implode(', ', array_map(static fn ($meta): string => wp_strip_all_tags((string) $meta->display_value), array_values($item->get_formatted_meta_data())));
        $image = $product instanceof \WC_Product ? $product->get_image('woocommerce_gallery_thumbnail', ['class' => 'mizzey-checkout__line-image', 'alt' => '', 'loading' => 'lazy']) : '';
        $lines .= element('li', ['class' => 'mizzey-checkout__line'],
            element('span', ['class' => 'mizzey-checkout__line-tile'], $image)
            . element('span', ['class' => 'mizzey-checkout__line-text'],
                element('span', ['class' => 'mizzey-checkout__line-name'], esc_html($item->get_name()))
                . ('' !== $options ? element('span', ['class' => 'mizzey-checkout__line-options'], esc_html($options)) : '')
                . element('span', ['class' => 'mizzey-checkout__line-row'],
                    element('span', ['class' => implode(' ', ['mizzey-cart__prices', 'mizzey-checkout__line-prices'])], element('span', ['class' => implode(' ', ['mizzey-cart__price', 'mizzey-checkout__line-price'])], money($total)))
                    /* translators: %d: how many of this product the order holds */
                    . element('span', ['class' => 'mizzey-checkout__line-qty'], esc_html(sprintf(__('Qty %d', 'mizzey-site'), (int) $item->get_quantity()))))));
    }
    $rows = row(__('Subtotal', 'mizzey-site'), money($before), 'mizzey-cart__sum--subtotal');
    if ($before - $after > 0.004) {
        $rows .= row(__('Saved on offers', 'mizzey-site'), money($before - $after, true), 'mizzey-cart__sum--saved');
    }
    $delivery = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
    $rows .= row(__('Delivery', 'mizzey-site'), $delivery > 0 ? money($delivery) : esc_html__('Free', 'mizzey-site'), 'mizzey-cart__sum--delivery');
    $date = $order->get_date_created();

    return element('aside', ['class' => implode(' ', ['mizzey-checkout__summary', 'mizzey-pay__summary']), 'aria-labelledby' => 'mizzey-pay-summary-title'],
        element('h2', ['class' => 'mizzey-checkout__summary-title', 'id' => 'mizzey-pay-summary-title'], esc_html_x('Your order', 'the summary of the order being paid', 'mizzey-site'))
        . element('ul', ['class' => 'mizzey-checkout__lines'], $lines)
        . element('dl', ['class' => 'mizzey-cart__sums'], $rows . row(__('Total', 'mizzey-site'), money((float) $order->get_total()), 'mizzey-cart__sum--total'))
        /* translators: %s: the day the order was placed, as in "14 December 2026" */
        . element('p', ['class' => 'mizzey-pay__note'], sprintf(esc_html__('As ordered on %s. Prices and quantities cannot be changed here.', 'mizzey-site'), $date ? \MizzeySite\Theme\AccountOrder\numeric_date($date, _x('j F Y', 'pay page ordered date', 'mizzey-site')) : '')));
}
