<?php
/**
 * t151, specs/069 slice 3: ACCT-05, FR-003, FR-004, FR-012, US-10-01.
 * In-process disposable fixtures, like t149. This is not a browser/staging acceptance check.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Orders\StatusModel;
use function MizzeySite\Theme\AccountOrders\order_query;
use function MizzeySite\Theme\AccountOrders\pagination;
use function MizzeySite\Theme\AccountOrders\order_card;
use function MizzeySite\Theme\OrderStatus\status_label;

require_once __DIR__ . '/_bootstrap.php';

/** Exercise the same query filter and template as WooCommerce's orders endpoint. */
function t151_page(int $current_page): string
{
    $customer_orders = wc_get_orders(apply_filters('woocommerce_my_account_my_orders_query', ['page' => $current_page]));
    ob_start();
    include dirname(__DIR__, 3) . '/mizzey-theme/woocommerce/myaccount/orders.php';
    return (string) ob_get_clean();
}

/** No status jumps: persist each permitted move and prove that 010 recorded it. */
function t151_reach(\WC_Order $order, array $route): \WC_Order
{
    foreach ($route as $status) {
        if (! StatusModel::allowed($order->get_status(), $status)) {
            throw new \RuntimeException('t151 fixture attempted a forbidden status move.');
        }
        $order->update_status($status);
        $order = wc_get_order($order->get_id());
        if (! $order instanceof \WC_Order || $order->get_status() !== $status || null === StatusModel::enteredAt($order, $status)) {
            throw new \RuntimeException('t151 fixture did not enter ' . $status . '.');
        }
    }
    return $order;
}

run(new Scenario('t151-account-orders', '069 slice 3: own orders, ten per page, board cards and words in EN/AR'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'mini-cart', 'account-hub', 'account-orders'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        $previous = get_current_user_id();
        $oldVars = $GLOBALS['wp']->query_vars;
        $s->on_finish(static function () use ($previous, $oldVars): void {
            wp_set_current_user($previous);
            $GLOBALS['wp']->query_vars = $oldVars;
        });
        $customers = [];
        foreach (['owner', 'other', 'empty'] as $name) {
            $login = 't151-' . $name . '-' . wp_generate_password(10, false);
            $id = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.invalid',
                'user_pass' => wp_generate_password(24), 'role' => 'customer']);
            if (is_wp_error($id) || $id <= 1) {
                throw new \RuntimeException('Could not create a t151 customer.');
            }
            $s->track_user($id);
            $customers[$name] = $id;
        }
        $product = $s->simple_product('t151 product', '100.25', null);
        $routes = [[], ['failed'], ['on-hold'], ['processing'], ['processing', 'preparing'],
            ['processing', 'preparing', 'shipped'], ['processing', 'preparing', 'shipped', 'out-for-delivery'],
            ['processing', 'preparing', 'shipped', 'out-for-delivery', 'completed'], ['cancelled'],
            ['processing', 'preparing', 'shipped', 'delivery-failed'],
            ['processing', 'refunded'], ['processing', 'preparing', 'shipped', 'cod-collected']];
        $orders = [];
        foreach ([...$routes, []] as $index => $route) {
            $order = wc_create_order();
            if (! $order instanceof \WC_Order) {
                throw new \RuntimeException('Could not create a t151 order.');
            }
            $s->track_order($order->get_id());
            $order->set_customer_id($customers[12 === $index ? 'other' : 'owner']);
            $order->set_date_created(1796200000 + $index * DAY_IN_SECONDS);
            $order->set_payment_method(11 === $index ? 'cod' : 'bacs');
            $order->add_product($product, 1);
            $order->calculate_totals();
            $order->save();
            $orders[] = t151_reach($order, $route);
        }
        // The board's long order has eight lines, ten units and three pictures followed by +5.
        for ($line = 0; $line < 7; ++$line) {
            $orders[6]->add_product($product, 6 === $line ? 3 : 1);
        }
        $orders[6]->calculate_totals();
        $orders[6]->save();
        $refund = wc_create_refund(['order_id' => $orders[5]->get_id(), 'amount' => '10.00', 'refund_payment' => false]);
        if (is_wp_error($refund)) {
            throw new \RuntimeException('Could not create the t151 partial refund.');
        }
        $s->track_order($refund->get_id());
        $orders[5] = wc_get_order($orders[5]->get_id());
        // Drafts are created as drafts, never by rewinding a placed order. Register the admin draft
        // in this fixture too, so exclusion does not depend on WooCommerce hiding it from its status list.
        $statuses = static fn (array $values): array => $values + ['wc-draft' => 'Draft', 'wc-checkout-draft' => 'Checkout draft'];
        add_filter('wc_order_statuses', $statuses);
        $drafts = [];
        try {
            foreach (['draft', 'checkout-draft'] as $status) {
                $draft = wc_create_order(['status' => $status, 'customer_id' => $customers['owner']]);
                if (! $draft instanceof \WC_Order) {
                    throw new \RuntimeException('Could not create a t151 draft.');
                }
                $s->track_order($draft->get_id());
                $draft->set_date_created(1796200000 + 20 * DAY_IN_SECONDS);
                $draft->save();
                $draft = wc_get_order($draft->get_id());
                if (! $draft instanceof \WC_Order || $status !== $draft->get_status()) {
                    throw new \RuntimeException('Could not persist t151 ' . $status . ' fixture.');
                }
                $drafts[] = $draft;
            }
            foreach (['en_US', 'ar'] as $locale) {
                $switched = switch_to_locale($locale);
                $language = static fn (): string => 'ar' === $locale ? 'ar' : 'en';
                add_filter('wpml_current_language', $language, 999);
                unload_textdomain('mizzey-site', true);
                if ('ar' === $locale) {
                    $check(load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar'), 'Arabic catalogue loads');
                }
                try {
                    wp_set_current_user($customers['owner']);
                    $GLOBALS['wp']->query_vars = ['orders' => 1];
                    $first = t151_page(1);
                    $second = t151_page(2);
                    foreach ([1 => $first, 2 => $second] as $page => $html) {
                        preg_match_all('/data-order-id="(\d+)"/', $html, $ids);
                        $expected = array_map(static fn (\WC_Order $order): string => (string) $order->get_id(),
                            array_slice(array_reverse(array_slice($orders, 0, 12)), ($page - 1) * 10, 10));
                        $check($expected === $ids[1], "$locale page $page: own orders only, newest first, ten then two");
                        $check(substr_count($html, '<li') === count($expected) && ! str_contains($html, '<table')
                            && ! str_contains($html, 'mizzey-status-timeline') && ! str_contains($html, '<button'),
                            "$locale page $page: list items, one card link each, no timeline or separate actions as drawn");
                        $plain = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8');
                        $range = 1 === $page ? '1-10' : '11-12';
                        $check(str_contains($plain, 'ar' === $locale ? "عرض $range من 12 طلبًا" : "Showing $range of 12 orders"),
                            "$locale page $page: drawn range and total");
                        foreach ([$orders[12], ...$drafts] as $excluded) {
                            $check(! str_contains($html, 'data-order-id="' . $excluded->get_id() . '"'), "$locale: foreign/draft order absent");
                        }
                    }
                    $check(str_contains($first, esc_url(wc_get_endpoint_url('orders', 2, wc_get_page_permalink('myaccount')))),
                        "$locale: page two is a normal WooCommerce endpoint link");
                    preg_match('/<a\b[^>]*aria-current="page"[^>]*>/', \MizzeySite\Theme\AccountHub\navigation(), $current);
                    $check(str_contains($current[0] ?? '', esc_url(wc_get_account_endpoint_url('orders')))
                        && substr_count(\MizzeySite\Theme\AccountHub\inner_head(), '<h1') === 1
                        && ! str_contains($first, '<h1'), "$locale: section shell owns the only h1");
                    $labels = 'ar' === $locale
                        ? ['بانتظار الدفع', 'تعذّر الدفع', 'بانتظار الدفع', 'مؤكَّد', 'قيد التجهيز', 'استرداد جزئي', 'خرج للتوصيل', 'تم التوصيل', 'أُلغي', 'أُعيد إلى المصدر', 'تم الاسترداد', 'تم التوصيل']
                        : ['Pending payment', 'Payment failed', 'Pending payment', 'Confirmed', 'Preparing', 'Partly refunded', 'Out for delivery', 'Delivered', 'Cancelled', 'Returned to origin', 'Refunded', 'Delivered'];
                    foreach (array_slice($orders, 0, 12) as $index => $order) {
                        $card = order_card($order);
                        $check(str_contains($card, $labels[$index]) && str_contains($card, status_label($order))
                            && str_contains($card, esc_url($order->get_view_order_url()))
                            && substr_count($card, '<a ') === 1, "$locale: card $index has its drawn label and one order link");
                    }
                    $long = order_card($orders[6]);
                    $check(substr_count($long, 'class="mizzey-hub__thumb"') === 3 && str_contains($long, '>+5</bdi></span>')
                        && str_contains($long, 'dir="ltr"'), "$locale: long order keeps three pictures, +5 and numeric isolation");
                    $check(str_contains(order_card($orders[5]), wp_kses_post(wc_price($orders[5]->get_total(), ['currency' => $orders[5]->get_currency()]))),
                        "$locale: partial refund keeps the total as charged");
                    $paging = pagination(2, 4, 37);
                    $check(str_contains(html_entity_decode(wp_strip_all_tags($paging), ENT_QUOTES, 'UTF-8'),
                        'ar' === $locale ? 'عرض 11-20 من 37 طلبًا' : 'Showing 11-20 of 37 orders')
                        && str_contains($paging, 'dir="ltr"'), "$locale: drawn 37-order range and LTR page numbers");
                    $first_page = pagination(1, 4, 37);
                    $last_page = pagination(99, 4, 37);
                    $check(str_contains($first_page, 'role="link" aria-disabled="true">' . ('ar' === $locale ? 'السابق' : 'Previous'))
                        && str_contains($last_page, 'role="link" aria-disabled="true">' . ('ar' === $locale ? 'التالي' : 'Next'))
                        && preg_match('/aria-current="page"[^>]*>4</', $last_page) && str_contains($last_page, '31-37'),
                        "$locale: Previous is disabled on page one, Next on the last, and a page past the end marks the last");
                    $check(str_contains($first_page, 'href="' . esc_url(wc_get_account_endpoint_url('orders')) . '"')
                        && ! str_contains($first_page, esc_url(wc_get_endpoint_url('orders', '1', wc_get_page_permalink('myaccount')))),
                        "$locale: page one links to the section's own address");
                    $long_window = pagination(5, 9, 90);
                    $check(substr_count($long_window, 'mizzey-pagination__item') === 5 && substr_count($long_window, 'mizzey-pagination__gap') === 2,
                        "$locale: a long history shows a five-number window with both gaps");
                    $check(1 === order_query(['page' => 0])['page'] && 1 === order_query(['page' => -3])['page'] && 4 === order_query(['page' => 4])['page'],
                        "$locale: the order query never asks for a page below one");
                    $check(str_contains(html_entity_decode(wp_strip_all_tags(pagination(11, 11, 104)), ENT_QUOTES, 'UTF-8'),
                        'ar' === $locale ? 'عرض 101-104 من 104 طلب' : 'Showing 101-104 of 104 orders'),
                        "$locale: the count uses the right plural form for 104");
                    $beyond = t151_page(99);
                    $check(str_contains($beyond, 'data-order-id=') && ! str_contains($beyond, 'ar' === $locale ? 'لا توجد طلبات بعد' : 'No orders yet'),
                        "$locale: a page past the last one shows the last real page, never the empty state");
                    wp_set_current_user($customers['empty']);
                    $empty = t151_page(1);
                    $check(str_contains($empty, 'ar' === $locale ? 'لا توجد طلبات بعد' : 'No orders yet')
                        && str_contains($empty, 'ar' === $locale ? 'عندما تطلب، سيظهر طلبك هنا مع حالته.' : 'When you place an order, it appears here with its status.')
                        && str_contains($empty, 'ar' === $locale ? 'ابدأ التسوق' : 'Start shopping')
                        && str_contains($empty, esc_url(wc_get_page_permalink('shop')))
                        && ! str_contains($empty, 'data-order-id=') && ! str_contains($empty, 'mizzey-pagination'), "$locale: empty state and its single shop action");
                    $check('' === pagination(1, 1, 10), "$locale: ten orders never show pagination");
                } finally {
                    remove_filter('wpml_current_language', $language, 999);
                    unload_textdomain('mizzey-site', true);
                    if ($switched) {
                        restore_previous_locale();
                    }
                }
            }
        } finally {
            remove_filter('wc_order_statuses', $statuses);
        }
        wp_set_current_user($customers['owner']);
        $hostile = '<img src=x onerror=alert(151)>';
        $number = static fn (): string => $hostile;
        add_filter('woocommerce_order_number', $number);
        try {
            $html = t151_page(1);
            $check(! str_contains($html, $hostile) && str_contains($html, esc_html($hostile)), 'hostile order number is escaped');
        } finally {
            remove_filter('woocommerce_order_number', $number);
        }
        $query = order_query(['customer' => $customers['other'], 'customer_id' => $customers['other'], 'limit' => 99,
            'status' => ['wc-draft'], 'orderby' => 'ID', 'order' => 'ASC']);
        $check($query['customer_id'] === $customers['owner'] && ! isset($query['customer']) && 10 === $query['limit'],
            'the endpoint query cannot override ownership or page size');
        wp_set_current_user(0);
        $check('' === t151_page(1), 'signed-out template discloses no order content');
        return $ok;
    }
);
