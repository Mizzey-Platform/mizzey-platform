<?php
/**
 * One order, C1-Account ac-order-detail (specs/069 slice 4).
 * Presentation of existing order, shipment and invoice records; no second status or payment authority.
 * Register ids: ACCT-06, ACCT-07, ACCT-12, ORD-12, ORD-13.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\AccountOrder;

use MizzeySite\Accounts\AccountAccess;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\OrderedOptions;
use MizzeySite\Checkout\OrderWords;
use MizzeySite\Emails\Shipped;
use MizzeySite\Invoices\InvoiceNumber;
use MizzeySite\Invoices\InvoiceRoutes;
use MizzeySite\Orders\CustomerStatus;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Shipping\CarrierStatus;
use function MizzeySite\Theme\Account\required;
use function MizzeySite\Theme\AccountHub\navigation;
use function MizzeySite\Theme\AccountHub\order_number;
use function MizzeySite\Theme\AccountHub\thumbnail;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Icons\icon;
use function MizzeySite\Theme\OrderStatus\status_label;
use function MizzeySite\Theme\OrderStatus\status_timeline;

defined('ABSPATH') || exit;

/** Also checks access when a template or a test calls this outside the native endpoint dispatcher. */
function page(\WC_Order $order): string
{
    if (! AccountAccess::mayViewOrder($order->get_id())) {
        return required('not-permitted');
    }
    // The phone draws All orders above the section links and desktop draws it after the breadcrumbs; one copy per width
    // keeps the keyboard order equal to the drawn order (the other is display: none, so out of the tab order).
    $back = static fn (string $width): string => element('a', ['class' => implode(' ', ['mizzey-order__back', 'mizzey-order__back--' . $width]),
        'href' => esc_url(wc_get_account_endpoint_url('orders'))], icon('back', ['size' => 20]) . esc_html__('All orders', 'mizzey-site'));
    return $back('phone') . navigation() . breadcrumbs($order) . $back('desktop') . head($order)
        . element('div', ['class' => 'mizzey-order'], element('div', ['class' => 'mizzey-order__main'],
            status($order) . tracking($order) . address($order) . invoice($order)) . summary($order));
}

function breadcrumbs(\WC_Order $order): string
{
    $links = [
        [(string) apply_filters('wpml_home_url', home_url('/')), __('Home', 'mizzey-site')],
        [wc_get_account_endpoint_url('dashboard'), __('My account', 'mizzey-site')],
        [wc_get_account_endpoint_url('orders'), __('Orders', 'mizzey-site')],
    ];
    $crumbs = '';
    foreach ($links as [$url, $label]) {
        $crumbs .= element('a', ['href' => esc_url($url)], esc_html($label)) . element('span', ['aria-hidden' => 'true'], '/');
    }
    return element('nav', ['class' => implode(' ', ['mizzey-account__crumbs', 'mizzey-order__crumbs']), 'aria-label' => __('Breadcrumb', 'mizzey-site')],
        $crumbs . element('span', ['aria-current' => 'page'], order_number($order)));
}

function head(\WC_Order $order): string
{
    $copy = element('button', ['type' => 'button', 'class' => 'mizzey-order__copy', 'hidden' => true,
        'data-mizzey-copy-order' => '#' . $order->get_order_number(), 'aria-label' => __('Copy order number', 'mizzey-site')],
        icon('copy', ['size' => 20]) . icon('check', ['size' => 20]) . element('span', ['class' => 'mizzey-order__copied', 'hidden' => true], esc_html__('Copied', 'mizzey-site')));
    $date = $order->get_date_created();
    /* translators: %s: the order date, isolated left to right. */
    $placed = sprintf(esc_html__('Placed on %s', 'mizzey-site'), null === $date ? '' : numeric_date($date, _x('j F Y', 'account order placed date', 'mizzey-site')));
    return element('header', ['class' => 'mizzey-order__head'],
        element('div', ['class' => 'mizzey-order__heading'], element('h1', ['class' => 'mizzey-account__title'], order_number($order)) . $copy)
        . element('p', ['class' => 'mizzey-order__placed'], $placed)
        . element('span', ['class' => 'mizzey-visually-hidden', 'data-mizzey-copy-announcement' => true, 'role' => 'status', 'aria-live' => 'polite', 'aria-atomic' => 'true'], ''));
}

function numeric_date(\WC_DateTime $date, string $format): string
{
    // Only the digits are isolated: a whole-date left-to-right isolate reorders an Arabic "day month year".
    $parts = preg_split('/([0-9]+)/', (string) wp_date($format, $date->getTimestamp()), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    return implode('', array_map(static fn (string $part): string => ctype_digit($part)
        ? element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-order__numeric'], esc_html($part)) : esc_html($part), $parts));
}

function panel(string $name, string $title, string $body): string
{
    return element('section', ['class' => implode(' ', ['mizzey-order__panel', 'mizzey-order__' . $name]), 'aria-labelledby' => 'mizzey-order-' . $name],
        element('h2', ['id' => 'mizzey-order-' . $name], esc_html($title)) . $body);
}

function status(\WC_Order $order): string
{
    $body = status_label($order, true);
    $timeline = status_timeline($order);
    if ('' !== $timeline) {
        $body .= element('div', ['class' => 'mizzey-order__timeline'], $timeline);
    }
    if ($order->has_status('failed')) {
        $body .= button(['label' => __('Try the payment again', 'mizzey-site'), 'url' => $order->get_checkout_payment_url()]);
    } elseif ($order->has_status('cancelled')) {
        $contact = get_page_by_path('contact-us');
        $url = $contact instanceof \WP_Post ? get_permalink((int) apply_filters('wpml_object_id', $contact->ID, 'page', true))
            : home_url('/contact-us/');
        $body .= element('a', ['class' => 'mizzey-order__contact', 'href' => esc_url((string) $url)], esc_html__('Contact us about this order', 'mizzey-site'));
    }
    return panel('status', __('Status', 'mizzey-site'), $body);
}

/** Carrier words use the configured 041 mapping, then slice 1's customer labels, never a vendor description. */
function carrier_label(\WC_Order $order): string
{
    $unknown = __('Unknown at the moment', 'mizzey-site');
    if ('' !== (string) $order->get_meta(CarrierStatus::REVIEW)) {
        return $unknown;
    }
    foreach (CarrierStatus::carriers() as $carrier) {
        if (! $carrier->ownsOrder($order)) {
            continue;
        }
        $latest = $carrier->status($order);
        $state = null === $latest ? '' : (CarrierStatus::map()[$latest['code']] ?? '');
        $target = CarrierStatus::STATES[$state] ?? null;
        // The carrier's word is shown only where the order is: a late, refused or overruled update is not the latest state.
        $there = 'delivered' === $state ? in_array($order->get_status(), StatusModel::DELIVERED, true) : $order->get_status() === $target;
        return $there ? CustomerStatus::view((string) $target)['label'] : $unknown;
    }
    return $unknown;
}

function tracking(\WC_Order $order): string
{
    if ($order->has_status(['pending', 'on-hold', 'failed', 'cancelled'])) {
        return '';
    }
    $shipment = Shipped::shipment($order);
    if ($order->has_status('refunded') && '' === $shipment['tracking']) {
        return ''; // Refunded before it was handed to the carrier: no number will come.
    }
    if ('' === $shipment['tracking']) {
        return panel('tracking', _x('Tracking', 'account order section', 'mizzey-site'), element('p', [],
            esc_html__('A tracking number appears here once your order is handed to the carrier.', 'mizzey-site')));
    }
    $body = element('div', ['class' => 'mizzey-order__tracking-number'], element('span', ['class' => 'mizzey-order__note'], esc_html_x('Tracking number', 'account order tracking label', 'mizzey-site'))
        . element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-order__tracking-code'], esc_html($shipment['tracking'])));
    /* translators: %s: the carrier's latest mapped customer status, in bold. */
    $body .= element('p', [], sprintf(esc_html__('Latest from the carrier: %s', 'mizzey-site'), element('strong', [], esc_html(carrier_label($order)))));
    if ('' !== esc_url($shipment['url'])) {
        $body .= button(['label' => __('Track your parcel', 'mizzey-site'), 'variant' => 'secondary', 'url' => $shipment['url'], 'trailing_icon' => 'external-link',
            'attrs' => ['aria-label' => __('Track your parcel, opens the carrier’s page', 'mizzey-site'), 'target' => '_blank', 'rel' => 'noopener noreferrer']])
            . element('p', ['class' => implode(' ', ['mizzey-order__note', 'mizzey-order__carrier-hint'])], esc_html__('Opens the carrier’s page.', 'mizzey-site'));
    }
    return panel('tracking', _x('Tracking', 'account order section', 'mizzey-site'), $body);
}

function money(string|float $amount, \WC_Order $order): string
{
    $negative = (float) $amount < 0;
    $price = wc_price($negative ? abs((float) $amount) : $amount, ['currency' => $order->get_currency()]);
    if ('ar' === apply_filters('wpml_current_language', substr(get_locale(), 0, 2))) {
        // Leave the currency in the page direction; keep a refund's sign with its isolated digits.
        $price = preg_replace('/<bdi>([0-9][0-9,.]*)(.*?)<\/bdi>/s', '<span><span dir="ltr">' . ($negative ? '−' : '') . '$1</span>$2</span>', $price);
        return element('span', ['class' => 'mizzey-order__money'], wp_kses_post($price));
    }
    return element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-order__money'], ($negative ? '−' : '')
        . wp_kses_post($price));
}

/**
 * The page of a line's product in the language of this page, or '' when a shopper cannot open it there (specs/086 FR-002,
 * FR-003). A variation opens its parent with the ordered options chosen; a translated one says them in its own words,
 * and leaves out one it has no words for.
 */
function product_url(\WC_Order_Item_Product $line): string
{
    $shown = static function (int $id, string $type): ?\WC_Product {
        $local = $id > 0 ? (int) apply_filters('wpml_object_id', $id, $type, false) : 0;
        $product = $local > 0 ? wc_get_product($local) : null;
        // The status is asked for too: is_visible() lets the staff see a draft.
        return $product instanceof \WC_Product && 'publish' === $product->get_status() && $product->is_visible() ? $product : null;
    };
    $product = $shown((int) $line->get_product_id(), 'product');
    if (null === $product) {
        return '';
    }
    $ordered = (int) $line->get_variation_id();
    $variation = $shown($ordered, 'product_variation');
    if (null === $variation) {
        return (string) $product->get_permalink();
    }
    return (string) $variation->get_permalink($variation->get_id() === $ordered ? $line : ['variation' => OrderedOptions::shown($line, $variation, $product)]);
}

/** Stored line subtotals before the separately listed discounts. Product objects supply only the picture and the link. */
function order_item(\WC_Order_Item_Product $line, \WC_Order $order): string
{
    // The link first: reading the line's words has WooCommerce decode its keys and values where they stand, and the
    // product page knows an Arabic option only by its encoded slug.
    $url = product_url($line);
    [$name, $options] = OrderWords::item($line);
    $quantity = element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-order__numeric'], esc_html((string) $line->get_quantity()));
    /* translators: %s: item quantity, isolated left to right. */
    $qty = sprintf(esc_html__('Qty %s', 'mizzey-site'), $quantity);
    if ($line->get_quantity() > 1) {
        /* translators: 1: quantity label, 2: unit price as charged, isolated left to right. */
        $qty = sprintf(esc_html__('%1$s · %2$s each', 'mizzey-site'), $qty, money($order->get_item_subtotal($line, false, false), $order));
    }
    $picture = thumbnail($line->get_product());
    // One stop for the keyboard and a reader, named by the product: the picture's link is only for a pointer.
    $picture = '' === $url ? $picture
        : element('a', ['class' => 'mizzey-order__item-picture', 'href' => esc_url($url), 'tabindex' => '-1', 'aria-hidden' => 'true'], $picture);
    return element('li', ['class' => 'mizzey-order__item'], $picture
        . element('div', ['class' => 'mizzey-order__item-text'], element('' === $url ? 'span' : 'a', ['class' => 'mizzey-order__item-name', 'href' => '' === $url ? null : esc_url($url)], esc_html($name))
            . ('' === $options ? '' : element('span', ['class' => 'mizzey-order__note'], esc_html($options)))
            . element('span', ['class' => 'mizzey-order__note'], $qty))
        . element('span', ['class' => 'mizzey-order__item-price'], money($line->get_subtotal(), $order)));
}

function total_row(string $label, string $amount, string $class = ''): string
{
    return element('div', ['class' => $class ?: null], element('dt', [], $label) . element('dd', [], $amount));
}

function payment_method(\WC_Order $order): string
{
    if (StatusModel::isCash($order)) {
        return __('Cash on delivery', 'mizzey-site');
    }
    // The drawn card states; keep another configured gateway's own recorded title when it is not a card.
    if ($order->get_payment_method() === \MizzeySite\Payments\PayTabs\PayTabsProvider::ID) {
        // Paid only when the order records a payment: a card order cancelled before paying never reads "Paid by card".
        return null !== $order->get_date_paid() ? __('Paid by card', 'mizzey-site') : __('Debit or credit card · not paid yet', 'mizzey-site');
    }
    return $order->get_payment_method_title();
}

function summary(\WC_Order $order): string
{
    $lines = '';
    foreach ($order->get_items() as $line) {
        if ($line instanceof \WC_Order_Item_Product) {
            $lines .= order_item($line, $order);
        }
    }
    $totals = charged_totals($order) . refund_rows($order);
    return panel('summary', __('Order summary', 'mizzey-site'), element('ul', ['class' => 'mizzey-order__items', 'role' => 'list'], $lines)
        . element('dl', ['class' => 'mizzey-order__totals'], $totals));
}

function discount_row(\WC_Order $order): string
{
    if ((float) $order->get_discount_total() <= 0) {
        return '';
    }
    $codes = array_map(static fn (string $code): string => element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-order__numeric'], esc_html($code)), $order->get_coupon_codes());
    /* translators: %s: coupon codes, isolated left to right. */
    $discount = empty($codes) ? esc_html__('Discount', 'mizzey-site') : sprintf(esc_html__('Discount · %s', 'mizzey-site'), implode(', ', $codes));
    return total_row($discount, money(-(float) $order->get_discount_total(), $order));
}

/** Keep every charged component, including fees and tax if they exist outside the boards' fixtures. */
function charged_totals(\WC_Order $order): string
{
    $totals = total_row(esc_html__('Subtotal', 'mizzey-site'), money($order->get_subtotal(), $order)) . discount_row($order);
    $totals .= total_row(esc_html__('Delivery', 'mizzey-site'), (float) $order->get_shipping_total() > 0
        ? money($order->get_shipping_total(), $order) : esc_html__('Free', 'mizzey-site'));
    foreach ($order->get_fees() as $fee) {
        $totals .= total_row(esc_html($fee->get_name()), money($fee->get_total(), $order));
    }
    foreach ($order->get_tax_totals() as $tax) {
        $totals .= total_row(esc_html($tax->label), money($tax->amount, $order));
    }
    return $totals . total_row(esc_html__('Total', 'mizzey-site'), money($order->get_total(), $order), 'mizzey-order__total')
        . total_row(esc_html__('Payment method', 'mizzey-site'), esc_html(payment_method($order)), 'mizzey-order__payment');
}

function refund_rows(\WC_Order $order): string
{
    $refunds = $order->get_refunds();
    if ([] === $refunds) {
        return '';
    }
    $rows = '';
    usort($refunds, static fn (\WC_Order_Refund $a, \WC_Order_Refund $b): int => ($a->get_date_created()?->getTimestamp() ?? 0) <=> ($b->get_date_created()?->getTimestamp() ?? 0));
    foreach ($refunds as $refund) {
        $date = $refund->get_date_created();
        /* translators: %s: date of this refund, isolated left to right. */
        $label = sprintf(esc_html__('Refund · %s', 'mizzey-site'), null === $date ? '' : numeric_date($date, _x('j M Y', 'account refund date', 'mizzey-site')));
        $rows .= total_row($label, money(-(float) $refund->get_amount(), $order), 'mizzey-order__refund');
    }
    $net = wc_remove_number_precision(wc_add_number_precision((float) $order->get_total()) - wc_add_number_precision((float) $order->get_total_refunded()));
    return $rows . total_row(esc_html__('Net paid', 'mizzey-site'), money($net, $order), 'mizzey-order__net');
}

/** Use the address saved with this sale, never the current address book. 050 delivers to billing for one-address orders. */
function address(\WC_Order $order): string
{
    $type = $order->get_meta(EgyptianAddress::ONE_ADDRESS) || '' === $order->get_shipping_address_1() ? 'billing' : 'shipping';
    $saved = $order->get_address($type);
    $state = 'EG' === $saved['country'] ? AddressDirectory::stateName((string) $saved['state']) : (((array) WC()->countries->get_states($saved['country']))[$saved['state']] ?? $saved['state']);
    $district = (string) $order->get_meta('_wc_' . $type . '/' . EgyptianAddress::DISTRICT);
    $places = 'EG' === $saved['country'] ? \MizzeySite\Account\AddressForm::locations($saved + ['district' => $district]) : ['city' => []];
    $area = 'EG' === $saved['country'] ? \MizzeySite\Account\AddressForm::district($saved + ['district' => $district]) : $district;
    $parts = array_filter([$area, $places['city'][$saved['city']] ?? $saved['city'], $state]);
    // As the checkout's done line says it (OrderWords); an order without the parts prints what it has.
    [$street, $area] = OrderWords::address($order, $type) ?? [
        implode(_x(', ', 'address parts', 'mizzey-site'), array_filter([$saved['address_1'], $saved['address_2']])),
        implode(_x(', ', 'address parts', 'mizzey-site'), $parts),
    ];
    $body = element('strong', [], esc_html(trim($saved['first_name'] . ' ' . $saved['last_name'])))
        . element('span', [], esc_html($street)) . element('span', [], esc_html($area));
    $landmark = (string) $order->get_meta('_wc_' . $type . '/' . EgyptianAddress::LANDMARK);
    if ('' !== $landmark) {
        /* translators: %s: delivery address landmark saved on the order. */
        $body .= element('span', ['class' => 'mizzey-order__note'], esc_html(sprintf(__('Landmark: %s', 'mizzey-site'), $landmark)));
    }
    $phone = $saved['phone'] ?? '';
    if ('' !== $phone) {
        $body .= element('bdi', ['dir' => 'ltr', 'class' => implode(' ', ['mizzey-order__note', 'mizzey-order__numeric'])], esc_html(CheckoutAddress::grouped((string) $phone)));
    }
    return panel('address', __('Delivery address', 'mizzey-site'), element('address', [], $body));
}

function invoice(\WC_Order $order): string
{
    $body = '';
    if (InvoiceNumber::issuable($order) && InvoiceRoutes::allowed($order)) {
        $body = button(['label' => __('Download invoice', 'mizzey-site'), 'variant' => 'secondary', 'url' => InvoiceRoutes::url($order), 'leading_icon' => 'download', 'attrs' => ['type' => 'application/pdf']]);
    } elseif (! $order->has_status(['cancelled', 'delivery-failed'])) {
        $body = element('p', ['class' => 'mizzey-order__muted'], esc_html__('The invoice isn’t available yet.', 'mizzey-site'));
    }
    return panel('invoice', _x('Invoice', 'account order section', 'mizzey-site'), $body);
}

function assets(): void
{
    if (! function_exists('is_wc_endpoint_url') || ! is_user_logged_in()
        || (! is_wc_endpoint_url('view-order') && ! isset($GLOBALS['wp']->query_vars['view-order']))) {
        return;
    }
    $css = get_theme_file_path('assets/css/account-order.css');
    wp_enqueue_style('mizzey-account-order', get_theme_file_uri('assets/css/account-order.css'), ['mizzey-account-hub'], is_file($css) ? (string) filemtime($css) : null);
    $js = get_theme_file_path('assets/js/account-order.js');
    wp_enqueue_script_module('mizzey-theme/account-order', get_theme_file_uri('assets/js/account-order.js'), [], is_file($js) ? (string) filemtime($js) : false);
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');
