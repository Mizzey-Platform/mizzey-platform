<?php
/**
 * The customer's orders list, specs/069 slice 3 (ACCT-05, US-10-01).
 * WooCommerce owns endpoint dispatch and paging; only the query and presentation change.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\AccountOrders;

use MizzeySite\Orders\CustomerStatus;
use function MizzeySite\Theme\AccountHub\order_meta;
use function MizzeySite\Theme\AccountHub\order_number;
use function MizzeySite\Theme\AccountHub\order_pictures;
use function MizzeySite\Theme\AccountHub\order_title;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\empty_state;
use function MizzeySite\Theme\OrderStatus\status_label;

defined('ABSPATH') || exit;

/**
 * Explicit mapped statuses exclude all draft/extension states, even when registered by checkout.
 * Customer identity is always the signed-in user, never a request parameter or billing email.
 *
 * @param array<string,mixed> $args WooCommerce's own account endpoint query.
 * @return array<string,mixed>
 */
function order_query(array $args): array
{
    return ['customer_id' => get_current_user_id(), 'type' => 'shop_order', 'limit' => 10,
        'page' => max(1, (int) ($args['page'] ?? 1)), 'paginate' => true, 'orderby' => 'date', 'order' => 'DESC',
        'status' => ['wc-pending', 'wc-on-hold', 'wc-failed', 'wc-cancelled', 'wc-refunded', 'wc-cod-collected', 'wc-delivery-failed',
            ...array_map(static fn (string $status): string => 'wc-' . $status, CustomerStatus::ROUTE)]];
}
add_filter('woocommerce_my_account_my_orders_query', __NAMESPACE__ . '\\order_query');

/** The board draws one link per card and no timeline or separate action. */
function order_card(\WC_Order $order): string
{
    $head = element('span', ['class' => 'mizzey-orders__card-head'],
        element('span', ['class' => 'mizzey-orders__number'], order_number($order)) . status_label($order));
    $total = element('span', ['class' => 'mizzey-orders__total'],
        element('span', [], esc_html__('Total', 'mizzey-site'))
        . element('span', ['class' => 'mizzey-orders__amount'],
            wp_kses_post(wc_price($order->get_total(), ['currency' => $order->get_currency()]))));
    return element('li', ['class' => 'mizzey-orders__item', 'data-order-id' => $order->get_id()],
        element('a', ['class' => 'mizzey-orders__card', 'href' => esc_url($order->get_view_order_url()), 'data-title' => order_title($order)],
            $head . element('span', ['class' => 'mizzey-orders__meta'], numeric_meta($order))
            . order_pictures($order) . $total));
}

/** Keep the hub's wording and plural forms, with every digit run in the numeric font. */
function numeric_meta(\WC_Order $order): string
{
    $parts = preg_split('/([0-9]+)/', html_entity_decode(order_meta($order), ENT_QUOTES, 'UTF-8'), -1, PREG_SPLIT_DELIM_CAPTURE);
    return implode('', array_map(static fn (string $part): string => ctype_digit($part)
        ? element('bdi', ['dir' => 'ltr'], esc_html($part)) : esc_html($part), $parts));
}

/** @param object{orders:array<\WC_Order>,total:int,max_num_pages:int} $result Native endpoint result. */
function orders(object $result, int $page): string
{
    if (! is_user_logged_in()) {
        return '';
    }
    if ([] === $result->orders && $page > 1) {
        // A page past the last one (a stale bookmark) shows the last real page, never "No orders yet". WooCommerce
        // reports a total of 0 past the end, so page one gives the real count.
        $probe = wc_get_orders(order_query(['page' => 1]));
        $page = max(1, (int) $probe->max_num_pages);
        $result = 1 === $page ? $probe : wc_get_orders(order_query(['page' => $page]));
    }
    if ([] === $result->orders) {
        return element('div', ['class' => 'mizzey-orders'], empty_state([
            'icon' => 'bag', 'title' => __('No orders yet', 'mizzey-site'),
            'text' => __('When you place an order, it appears here with its status.', 'mizzey-site'),
            'action' => ['label' => __('Start shopping', 'mizzey-site'), 'url' => wc_get_page_permalink('shop')],
        ]));
    }
    $cards = '';
    foreach ($result->orders as $order) {
        $cards .= order_card($order);
    }
    return element('div', ['class' => 'mizzey-orders'], element('ul', ['class' => 'mizzey-orders__list', 'role' => 'list'], $cards)
        . pagination($page, (int) $result->max_num_pages, (int) $result->total));
}

/** A bounded number window keeps very long histories usable; the drawn four pages show in full. */
function pagination(int $page, int $pages, int $total): string
{
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($pages, $page));
    $from = ($page - 1) * 10 + 1;
    $range = element('bdi', ['dir' => 'ltr'], esc_html($from . '-' . min($page * 10, $total)));
    /* translators: 1: visible order range (11-20), 2: total number of orders. */
    $showing = sprintf(esc_html(_n('Showing %1$s of %2$s order', 'Showing %1$s of %2$s orders', $total, 'mizzey-site')), $range,
        element('bdi', ['dir' => 'ltr'], esc_html((string) $total)));
    $numbers = '';
    $visible = $pages <= 5 ? range(1, $pages) : array_unique([1, max(2, $page - 1), max(2, min($pages - 1, $page)), min($pages - 1, $page + 1), $pages]);
    $previous = 0;
    foreach ($visible as $number) {
        if ($number - $previous > 1) {
            $numbers .= element('span', ['class' => 'mizzey-pagination__gap', 'aria-hidden' => 'true'], '...');
        }
        $numbers .= element('a', ['class' => 'mizzey-pagination__item', 'href' => esc_url(page_url($number)),
            /* translators: %d: page number. */
            'aria-label' => sprintf(__('Page %d', 'mizzey-site'), $number), 'aria-current' => $number === $page ? 'page' : null], esc_html((string) $number));
        $previous = $number;
    }
    $edges = '';
    foreach ([-1 => __('Previous', 'mizzey-site'), 1 => __('Next', 'mizzey-site')] as $offset => $word) {
        $target = $page + $offset;
        $enabled = $target >= 1 && $target <= $pages;
        // A disabled edge stays a link with no address, as the shared pagination component draws it.
        $edges .= element('a', ['class' => 'mizzey-button mizzey-button--secondary', 'href' => $enabled ? esc_url(page_url($target)) : null,
            'role' => $enabled ? null : 'link', 'aria-disabled' => $enabled ? null : 'true'], esc_html($word));
    }
    return element('div', ['class' => 'mizzey-orders__paging'], element('p', ['class' => 'mizzey-orders__showing'], $showing)
        . element('nav', ['class' => 'mizzey-pagination', 'dir' => 'ltr', 'aria-label' => __('Pages', 'mizzey-site')], $numbers)
        . element('div', ['class' => 'mizzey-orders__page-links'], $edges));
}

function page_url(int $page): string
{
    // Page one is the section's own address, never a second /orders/1/ for it.
    return 1 === $page ? wc_get_account_endpoint_url('orders') : wc_get_endpoint_url('orders', (string) $page, wc_get_page_permalink('myaccount'));
}

function assets(): void
{
    if (! function_exists('is_account_page') || ! is_account_page() || ! is_user_logged_in() || 'orders' !== WC()->query->get_current_endpoint()) {
        return;
    }
    $file = get_theme_file_path('assets/css/account-orders.css');
    wp_enqueue_style('mizzey-account-orders', get_theme_file_uri('assets/css/account-orders.css'), ['mizzey-account-hub'], is_file($file) ? (string) filemtime($file) : null);
    $script = get_theme_file_path('assets/js/account-orders.js');
    wp_enqueue_script_module('mizzey-theme/account-orders', get_theme_file_uri('assets/js/account-orders.js'), [], is_file($script) ? (string) filemtime($script) : false);
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');
