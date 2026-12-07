<?php
/**
 * t152: specs/069 slice 4, ACCT-06, ACCT-07, ACCT-12, ORD-12, ORD-13.
 * Real orders, guarded transitions and native refunds. Requires the disposable local database.
 * This in-process scenario is not the staging browser check or contractual acceptance.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Emails\Shipped;
use MizzeySite\Invoices\InvoiceRoutes;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Shipping\BostaCarrier;
use MizzeySite\Shipping\CarrierStatus;
use function MizzeySite\Theme\AccountOrder\page;

require_once __DIR__ . '/_bootstrap.php';

/** A fixture cannot jump over the order model or manufacture first-entered dates. */
function t152_reach(\WC_Order $order, array $route): \WC_Order
{
    foreach ($route as $status) {
        if (! StatusModel::allowed($order->get_status(), $status)) {
            throw new \RuntimeException('Invalid t152 fixture transition to ' . $status);
        }
        $order->update_status($status);
        $order = wc_get_order($order->get_id());
        if (! $order instanceof \WC_Order || $status !== $order->get_status() || null === StatusModel::enteredAt($order, $status)) {
            throw new \RuntimeException('t152 did not enter ' . $status);
        }
    }
    return $order;
}

function t152_order(Scenario $s, \WC_Product $product, int $customer, array $route): \WC_Order
{
    $order = wc_create_order();
    if (! $order instanceof \WC_Order) {
        throw new \RuntimeException('Could not create t152 order');
    }
    $s->track_order($order->get_id());
    $order->set_customer_id($customer);
    $order->set_currency('EGP');
    $order->set_payment_method('paymob');
    $order->set_payment_method_title('Debit or credit card');
    $order->set_address(['first_name' => 'Nour', 'last_name' => 'Hassan', 'address_1' => 'Street 14',
        'city' => 'Cairo', 'country' => 'EG', 'state' => 'C', 'phone' => '01001234567'], 'billing');
    $order->add_product($product, 2, ['subtotal' => '500.50', 'total' => '450.50']);
    $order->calculate_totals();
    $order->save();
    return t152_reach($order, $route);
}

run(new Scenario('t152-account-order', '069 slice 4: one owned order, its charged amounts, tracking and invoice, EN/AR'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'account-hub', 'account-order'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        $previous = get_current_user_id();
        $vars = $GLOBALS['wp']->query_vars;
        $map = get_option(CarrierStatus::MAP, null);
        $seen = get_option(CarrierStatus::SEEN, null);
        $s->on_finish(static function () use ($previous, $vars, $map, $seen): void {
            wp_set_current_user($previous);
            $GLOBALS['wp']->query_vars = $vars;
            foreach ([CarrierStatus::MAP => $map, CarrierStatus::SEEN => $seen] as $option => $before) {
                null === $before ? delete_option($option) : update_option($option, $before, false);
            }
        });
        $customers = [];
        foreach (['owner', 'other'] as $name) {
            $login = 't152-' . $name . '-' . wp_generate_password(10, false);
            $id = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.invalid',
                'user_pass' => wp_generate_password(24), 'role' => 'customer', 'first_name' => 'Nour']);
            if (is_wp_error($id) || $id <= 1) {
                throw new \RuntimeException('Could not create t152 customer');
            }
            $s->track_user($id);
            $customers[$name] = $id;
        }
        wp_set_current_user($customers['owner']);
        $product = $s->simple_product('t152 charged product', '250.25', null);
        $routes = ['pending' => [], 'failed' => ['failed'], 'processing' => ['processing'],
            'preparing' => ['processing', 'preparing'], 'shipped' => ['processing', 'preparing', 'shipped'],
            'out-for-delivery' => ['processing', 'preparing', 'shipped', 'out-for-delivery'],
            'completed' => ['processing', 'preparing', 'shipped', 'out-for-delivery', 'completed'],
            'cancelled' => ['processing', 'cancelled'],
            'delivery-failed' => ['processing', 'preparing', 'shipped', 'out-for-delivery', 'delivery-failed']];
        $orders = [];
        foreach ($routes as $status => $route) {
            $orders[$status] = t152_order($s, $product, $customers['owner'], $route);
        }
        $foreign = t152_order($s, $product, $customers['other'], ['processing']);
        $foreign->set_billing_address_1('PRIVATE t152 foreign address');
        $foreign->save();
        $product->set_price('9999.99');
        $product->save();
        update_option(CarrierStatus::MAP, ['1521' => 'in-transit', '1522' => 'out-for-delivery', '1523' => 'returned'], false);

        foreach (['en_US', 'ar'] as $locale) {
            $switched = switch_to_locale($locale);
            $language = static fn (): string => 'ar' === $locale ? 'ar' : 'en';
            add_filter('wpml_current_language', $language, 999);
            unload_textdomain('mizzey-site', true);
            if ('ar' === $locale) {
                $check(load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar'), 'Arabic catalogue loads');
            }
            try {
                foreach ($orders as $status => $order) {
                    $GLOBALS['wp']->query_vars = ['view-order' => $order->get_id()];
                    $html = page($order);
                    $check(1 === substr_count($html, '<h1') && str_contains($html, 'aria-current="page"')
                        && str_contains($html, esc_url(wc_get_account_endpoint_url('orders'))), "$locale $status: one h1 and Orders route");
                    $check(str_contains($html, \MizzeySite\Theme\OrderStatus\status_label($order, true)), "$locale $status: slice 1 label and line");
                    $timeline = \MizzeySite\Theme\OrderStatus\status_timeline($order);
                    $check('' === $timeline ? ! str_contains($html, 'aria-label="' . esc_attr__('Order progress', 'mizzey-site') . '"')
                        : str_contains($html, $timeline), "$locale $status: full recorded route");
                    if (in_array($status, ['failed', 'delivery-failed', 'cancelled'], true)) {
                        $check(! str_contains($html, 'data-status="completed"') && ! str_contains($html, 'mizzey-invoice='), "$locale $status: no delivered step or invoice action");
                    }
                }
                $failed = $orders['failed'];
                $html = page($failed);
                $retry = esc_html__('Try the payment again', 'mizzey-site');
                $check(1 === substr_count($html, $retry) && 1 === substr_count($html, esc_url($failed->get_checkout_payment_url()))
                    && ! str_contains($html, 'mizzey-order__tracking'), "$locale: failed has exactly one retry to native order-pay and no tracking");
                $check(str_contains(page($orders['pending']), esc_html__('The invoice isn’t available yet.', 'mizzey-site')),
                    "$locale: pending invoice wording");
                $check(str_contains(page($orders['completed']), esc_url(InvoiceRoutes::url($orders['completed']))), "$locale: paid invoice uses 023 download");
                $charged = page($orders['completed']);
                $check(str_contains($charged, wp_kses_post(wc_price('250.25', ['currency' => 'EGP'])))
                    && str_contains($charged, wp_kses_post(wc_price('500.50', ['currency' => 'EGP'])))
                    && ! str_contains($charged, '9,999.99'), "$locale: unit and line prices survive a later product price change");

                $shipped = $orders['shipped'];
                $shipped->update_meta_data(Shipped::TRACKING, '48177052');
                $shipped->update_meta_data(Shipped::URL, 'https://example.invalid/parcel/48177052');
                $shipped->update_meta_data(BostaCarrier::CODE, '1521');
                $shipped->update_meta_data(BostaCarrier::LABEL, '<img src=x onerror=alert(152)>');
                $shipped->save();
                $html = page($shipped);
                $check(str_contains($html, '48177052') && str_contains($html, 'https://example.invalid/parcel/48177052')
                    && str_contains($html, '<strong>' . esc_html__('Shipped', 'mizzey-site') . '</strong>')
                    && ! str_contains($html, '<img src=x'), "$locale: tracking uses mapped words, never carrier raw description");
                $shipped->update_meta_data(BostaCarrier::CODE, '1599');
                $shipped->save();
                $check(str_contains(page($shipped), esc_html__('Unknown at the moment', 'mizzey-site')),
                    "$locale: unmapped latest carrier status is unknown");
                $check(str_contains(page($orders['preparing']), esc_html__('A tracking number appears here once your order is handed to the carrier.', 'mizzey-site')),
                    "$locale: tracking not yet wording without link");
                $travelling = t152_order($s, $product, $customers['owner'], $routes['shipped']);
                $travelling->update_meta_data(Shipped::TRACKING, 't152-latest');
                $travelling->update_meta_data(Shipped::URL, 'https://example.invalid/parcel/t152-latest');
                $travelling->save();
                $check(str_contains(page($travelling), esc_html__('Unknown at the moment', 'mizzey-site')),
                    "$locale: a missing carrier status is unknown even when its tracking number exists");
                $travelling->update_meta_data(BostaCarrier::CODE, '1522');
                $travelling->save();
                $travelling = wc_get_order($travelling->get_id());
                $check($travelling->has_status('out-for-delivery')
                    && str_contains(page($travelling), '<strong>' . esc_html_x('Out for delivery', 'customer order status', 'mizzey-site') . '</strong>'),
                    "$locale: the carrier's latest mapped Out for delivery is shown");
                $travelling->update_meta_data(BostaCarrier::CODE, '1521');
                $travelling->save();
                $travelling = wc_get_order($travelling->get_id());
                $check($travelling->has_status('out-for-delivery')
                    && str_contains(page($travelling), esc_html__('Unknown at the moment', 'mizzey-site')),
                    "$locale: an older refused carrier update is unknown and never rewinds the route");

                $refunded = t152_order($s, $product, $customers['owner'], $routes['completed']);
                foreach ([['amount' => '100.10', 'date' => '2026-10-22 12:00:00'], ['amount' => '50.05', 'date' => '2026-10-24 12:00:00']] as $fixture) {
                    $refund = wc_create_refund(['order_id' => $refunded->get_id(), 'amount' => $fixture['amount'], 'refund_payment' => false, 'restock_items' => false]);
                    if (is_wp_error($refund)) {
                        throw new \RuntimeException($refund->get_error_message());
                    }
                    $refund->set_date_created($fixture['date']);
                    $refund->save();
                }
                $refunded = wc_get_order($refunded->get_id());
                $html = page($refunded);
                $check(str_contains($html, wp_kses_post(wc_price('500.50', ['currency' => 'EGP'])))
                    && ! str_contains($html, '9,999.99'), "$locale: item and subtotal keep the charged snapshot after catalogue price changed");
                $check(2 === substr_count($html, 'class="mizzey-order__refund"')
                    && str_contains($html, esc_html(wp_date(_x('j M Y', 'account refund date', 'mizzey-site'), strtotime('2026-10-22 12:00:00'))))
                    && str_contains($html, wp_kses_post(wc_price('300.35', ['currency' => 'EGP'])))
                    && str_contains($html, esc_html__('Net paid', 'mizzey-site')), "$locale: each dated refund and net paid");
                foreach ($refunded->get_refunds() as $recorded) {
                    $check(str_contains($html, wp_kses_post(wc_price($recorded->get_amount(), ['currency' => 'EGP'])))
                        && str_contains($html, esc_html(wp_date(_x('j M Y', 'account refund date', 'mizzey-site'), $recorded->get_date_created()->getTimestamp()))),
                        "$locale: refund {$recorded->get_id()} has its own recorded amount and date");
                }
                $refund = wc_create_refund(['order_id' => $refunded->get_id(), 'amount' => '300.35', 'refund_payment' => false, 'restock_items' => false]);
                if (is_wp_error($refund)) {
                    throw new \RuntimeException($refund->get_error_message());
                }
                $refunded = wc_get_order($refunded->get_id());
                $check($refunded->has_status('refunded') && str_contains(page($refunded), esc_url(InvoiceRoutes::url($refunded)))
                    && str_contains(page($refunded), wp_kses_post(wc_price(0, ['currency' => 'EGP']))), "$locale: full refund keeps invoice and zero net paid");

                $hostile = '<img src=x onerror=alert(152)>';
                $line = array_values($orders['preparing']->get_items())[0];
                $line->set_name($hostile);
                $line->save();
                $escaped = wc_get_order($orders['preparing']->get_id());
                $escaped->set_billing_address_1($hostile);
                $escaped->save();
                $html = page($escaped);
                $check(! str_contains($html, $hostile) && substr_count($html, esc_html($hostile)) >= 2, "$locale: hostile item and address render as text");
                $html = page($foreign);
                $check(! str_contains($html, '#' . $foreign->get_order_number()) && ! str_contains($html, 'PRIVATE t152')
                    && ! str_contains($html, 't152 charged product') && str_contains($html, esc_html__('This page isn’t available to your account', 'mizzey-site')),
                    "$locale: another customer's order reveals none of its data");
                $check(str_contains(page($orders['completed']), 'ar' === $locale ? 'ملخص الطلب' : 'Order summary'), "$locale: viewer language wins over order language");
            } finally {
                remove_filter('wpml_current_language', $language, 999);
                unload_textdomain('mizzey-site', true);
                if ($switched) {
                    restore_previous_locale();
                }
            }
        }
        return $ok;
    }
);
