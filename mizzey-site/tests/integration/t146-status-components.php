<?php
/**
 * t146, specs/069 slice 1, FR-004 and AC-5 (ORD-01 to ORD-08, ORD-12, ORD-13).
 * Run with wp eval-file against the disposable runtime. No account page is replaced.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Orders\CustomerStatus;
use MizzeySite\Orders\StatusModel;
use function MizzeySite\Theme\OrderStatus\status_label;
use function MizzeySite\Theme\OrderStatus\status_timeline;

require_once __DIR__ . '/_bootstrap.php';

run(
    new Scenario('t146-status-components', '069 slice 1: the shared customer status map and its two components'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        // Independent expectations transcribed from ord-status-labels, both languages.
        $rows = [
            'pending' => ['Pending payment', 'بانتظار الدفع', 'We’re waiting for your payment to be confirmed.', 'ننتظر تأكيد الدفع.', 'pending', 'status-pending', 0],
            'failed' => ['Payment failed', 'تعذّر الدفع', 'Your payment didn’t go through, so this order isn’t confirmed.', 'لم يكتمل الدفع، لذا لم يتأكد هذا الطلب.', 'failed', 'status-failed', 0],
            'processing' => ['Confirmed', 'مؤكَّد', 'Your order is confirmed.', 'تم تأكيد طلبك.', 'active', 'status-confirmed', 1],
            'preparing' => ['Preparing', 'قيد التجهيز', 'We’re preparing your order.', 'نجهّز طلبك الآن.', 'active', 'status-preparing', 2],
            'shipped' => ['Shipped', 'تم الشحن', 'Your order is with the carrier.', 'طلبك لدى شركة الشحن.', 'active', 'status-shipped', 3],
            'out-for-delivery' => ['Out for delivery', 'خرج للتوصيل', 'Your order is with the courier for delivery.', 'طلبك مع المندوب في طريقه إليك.', 'active', 'status-out-for-delivery', 4],
            'completed' => ['Delivered', 'تم التوصيل', 'Your order was delivered.', 'تم توصيل طلبك.', 'delivered', 'status-delivered', 5],
            'cancelled' => ['Cancelled', 'أُلغي', 'This order was cancelled.', 'أُلغي هذا الطلب.', 'cancelled', 'status-cancelled', 1],
            'refunded' => ['Refunded', 'تم الاسترداد', 'This order was refunded in full.', 'تم استرداد قيمة هذا الطلب بالكامل.', 'refund', 'status-refunded', 5],
            'delivery-failed' => ['Returned to origin', 'أُعيد إلى المصدر', 'This order wasn’t delivered, and it has been returned to us.', 'لم يُسلَّم هذا الطلب، وأُعيد إلينا.', 'returned', 'status-returned', 5],
        ];
        $rows['on-hold'] = $rows['pending'];
        $rows['cod-collected'] = $rows['completed'];
        $registered = array_map([StatusModel::class, 'bare'], array_keys(wc_get_order_statuses()));
        $check([] === array_diff($registered, array_keys($rows)), 'every registered order status has an explicit expectation');

        foreach (['en_US', 'ar'] as $locale) {
            $switched = switch_to_locale($locale);
            // Explicitly load the checked-in catalogue, also on runtimes without Arabic core language packs.
            unload_textdomain('mizzey-site', true);
            if ('ar' === $locale) {
                $check(load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar'), 'the checked-in Arabic PHP catalogue loads');
            }
            try {
                foreach ($rows as $status => $expected) {
                    $view = CustomerStatus::get($status);
                    $label = $expected['ar' === $locale ? 1 : 0];
                    $line = $expected['ar' === $locale ? 3 : 2];
                    $check([$label, $line, $expected[4], $expected[5], $expected[6]] === [$view['label'], $view['line'], $view['tone'], $view['icon'], $view['step']], $locale . ': ' . $status . ' label, line, tone, icon and step match the board');
                    $check($view === CustomerStatus::get('wc-' . $status), $locale . ': wc- prefix has the same customer view');
                    $html = status_label($status, true);
                    $check(str_contains($html, esc_html($label)) && str_contains($html, esc_html($line)) && str_contains($html, 'aria-hidden="true"'), $locale . ': ' . $status . ' renders escaped words and a decorative icon');
                    $timeline = status_timeline($status);
                    $check(0 === $expected[6] ? '' === $timeline : str_contains($timeline, '<ol') && 1 === substr_count($timeline, 'aria-current="step"'), $locale . ': ' . $status . ' has the drawn timeline or none before confirmation');
                }
                $returned = status_timeline('delivery-failed');
                $check(! str_contains($returned, 'data-status="completed"') && str_contains($returned, 'status-returned') && str_contains($returned, esc_html('ar' === $locale ? 'لم يُسلَّم' : 'Not delivered')), $locale . ': a returned order never reaches Delivered');
                $cancelled = status_timeline('cancelled');
                $check(2 === substr_count($cancelled, '<li ') && ! str_contains($cancelled, 'data-status="completed"'), $locale . ': Cancelled ends after Confirmed, with no later steps');
                $shipped = status_timeline('shipped');
                $check(2 === substr_count($shipped, 'data-state="done"') && 1 === substr_count($shipped, 'data-state="current"') && 2 === substr_count($shipped, 'data-state="later"'), $locale . ': Shipped has two done, one current and two later steps');
                $compact = status_timeline('shipped', true);
                $check(str_contains($compact, 'role="img"') && 5 === substr_count($compact, 'aria-hidden="true"') && str_contains($compact, '3'), $locale . ': the compact form names its status and step once');
                $part = CustomerStatus::get('completed', true);
                $check($part['label'] === ('ar' === $locale ? 'استرداد جزئي' : 'Partly refunded') && $part['line'] === ('ar' === $locale ? 'تم استرداد جزء من قيمة هذا الطلب.' : 'Part of this order was refunded.') && 5 === $part['step'] && 'status-partly-refunded' === $part['icon'], $locale . ': a partial refund uses its own drawn label without changing fulfilment');
                $check(CustomerStatus::get('delivery-failed', true)['label'] === $rows['delivery-failed']['ar' === $locale ? 1 : 0], $locale . ': a partial refund never hides Returned to origin');
            } finally {
                unload_textdomain('mizzey-site', true);
                if ($switched) {
                    restore_previous_locale();
                }
            }
        }

        foreach (['unmapped-carrier-status', '<script>alert(1)</script>', ...StatusModel::STARTING] as $unknown) {
            $view = CustomerStatus::get($unknown);
            $check(0 === $view['step'] && 'delivered' !== $view['tone'] && '' === status_timeline($unknown) && ! str_contains(status_label($unknown), '<script>'), 'unknown or draft status falls back safely: ' . $unknown);
        }
        // Refunds do not prove delivery. Use 010's recorded first-entry dates for real orders.
        $order = new \WC_Order();
        $order->set_status('refunded');
        $check('' === status_timeline($order), 'a refund without fulfilment history never invents delivery');
        $order->update_meta_data(StatusModel::metaKey('shipped'), 1796306400);
        $check(! str_contains(status_timeline($order), 'data-status="completed"'), 'a refund before delivery does not draw Delivered');
        $order->update_meta_data(StatusModel::metaKey('cod-collected'), 1796392800);
        $check(str_contains(status_timeline($order), 'data-status="completed"'), 'a refunded delivered COD order keeps its established delivery route');
        $order->set_status('delivery-failed');
        $check(! str_contains(status_timeline($order), 'data-status="completed"'), 'Returned to origin overrides even stale delivered metadata');
        $order->set_status('refunded');
        $order->update_meta_data(StatusModel::metaKey('delivery-failed'), 1796479200);
        $check(! str_contains(status_timeline($order), 'data-status="completed"') && str_contains(status_timeline($order), 'status-returned'), 'a refund after failed delivery retains the non-delivery ending');

        $paid = wc_create_order();
        $s->track_order($paid->get_id());
        $paid->set_total('100.00');
        $paid->set_payment_method('bacs');
        $paid->save();
        $paid->update_status('processing');
        $refund = wc_create_refund(['order_id' => $paid->get_id(), 'amount' => '25.00', 'refund_payment' => false, 'restock_items' => false]);
        $check(! is_wp_error($refund), 'WooCommerce records the partial refund fixture');
        if (! is_wp_error($refund)) {
            $s->track_order($refund->get_id());
            $fresh = wc_get_order($paid->get_id());
            $partial = CustomerStatus::view($fresh);
            $check('processing' === $fresh->get_status() && 'status-partly-refunded' === $partial['icon'] && 1 === $partial['step'], 'the real partial refund changes the customer label and keeps the Confirmed step');
            $check(str_contains(status_label($fresh), esc_html($partial['label'])) && str_contains(status_timeline($fresh), 'data-status="processing"'), 'both components consume the real order through the same map');
        }
        return $ok;
    }
);
