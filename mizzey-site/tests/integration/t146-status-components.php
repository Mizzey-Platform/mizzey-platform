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

/** Unsaved order fixtures keep the board examples explicit without inventing fulfilment from the current status. */
function t146_status_order(string $status, array $reached = []): \WC_Order
{
    $order = new \WC_Order();
    $order->set_status($status);
    foreach ($reached as $index => $step) {
        $order->update_meta_data(StatusModel::metaKey($step), 1796306400 + $index * DAY_IN_SECONDS);
    }
    return $order;
}

run(
    new Scenario('t146-status-components', '069 slice 1: the shared customer status map and its two components'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        // The runner skips the theme; load only the helpers under test, as t114 and t140 do.
        foreach (['icons', 'components', 'order-status'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        $examples = [
            'cancelled' => t146_status_order('cancelled', ['processing']),
            'refunded' => t146_status_order('refunded', CustomerStatus::ROUTE),
            'delivery-failed' => t146_status_order('delivery-failed', array_slice(CustomerStatus::ROUTE, 0, 4)),
        ];
        // Independent expectations transcribed from ord-status-labels, both languages.
        $rows = [
            'pending' => ['Pending payment', 'بانتظار الدفع', 'We’re waiting for your payment to be confirmed.', 'ننتظر تأكيد الدفع.', 'pending', 'status-pending', 0],
            'failed' => ['Payment failed', 'تعذّر الدفع', 'Your payment didn’t go through, so this order isn’t confirmed.', 'لم يكتمل الدفع، لذا لم يتأكد هذا الطلب.', 'failed', 'status-failed', 0],
            'processing' => ['Confirmed', 'مؤكَّد', 'Your order is confirmed.', 'تم تأكيد طلبك.', 'active', 'status-confirmed', 1],
            'preparing' => ['Preparing', 'قيد التجهيز', 'We’re preparing your order.', 'نجهّز طلبك الآن.', 'active', 'status-preparing', 2],
            'shipped' => ['Shipped', 'تم الشحن', 'Your order is with the carrier.', 'طلبك لدى شركة الشحن.', 'active', 'status-shipped', 3],
            'out-for-delivery' => ['Out for delivery', 'خرج للتوصيل', 'Your order is with the courier for delivery.', 'طلبك مع المندوب في طريقه إليك.', 'active', 'status-out-for-delivery', 4],
            'completed' => ['Delivered', 'تم التوصيل', 'Your order was delivered.', 'تم توصيل طلبك.', 'delivered', 'status-delivered', 5],
            'cancelled' => ['Cancelled', 'أُلغي', 'This order was cancelled.', 'أُلغي هذا الطلب.', 'cancelled', 'status-cancelled', 0],
            'refunded' => ['Refunded', 'تم الاسترداد', 'This order was refunded in full.', 'تم استرداد قيمة هذا الطلب بالكامل.', 'refund', 'status-refunded', 0],
            'delivery-failed' => ['Returned to origin', 'أُعيد إلى المصدر', 'This order wasn’t delivered, and it has been returned to us.', 'لم يُسلَّم هذا الطلب، وأُعيد إلينا.', 'returned', 'status-returned', 0],
        ];
        $rows['on-hold'] = $rows['pending'];
        $rows['cod-collected'] = $rows['completed'];
        $registered = array_map([StatusModel::class, 'bare'], array_keys(wc_get_order_statuses()));
        $check([] === array_diff($registered, array_keys($rows), StatusModel::STARTING), 'every registered order status has an explicit expectation');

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
                    $timeline = status_timeline($examples[$status] ?? $status);
                    $hasTimeline = isset($examples[$status]) || 0 < $expected[6];
                    $check(! $hasTimeline ? '' === $timeline : str_contains($timeline, '<ol') && 1 === substr_count($timeline, 'aria-current="step"'), $locale . ': ' . $status . ' has the drawn timeline or none before confirmation');
                }
                $returned = status_timeline($examples['delivery-failed']);
                $check(! str_contains($returned, 'data-status="completed"') && str_contains($returned, 'status-returned') && str_contains($returned, esc_html('ar' === $locale ? 'لم يُسلَّم' : 'Not delivered')), $locale . ': a returned order never reaches Delivered');
                $cancelled = status_timeline($examples['cancelled']);
                $check(2 === substr_count($cancelled, '<li ') && ! str_contains($cancelled, 'data-status="completed"'), $locale . ': Cancelled ends after Confirmed, with no later steps');
                $shipped = status_timeline('shipped');
                $check(2 === substr_count($shipped, 'data-state="done"') && 1 === substr_count($shipped, 'data-state="current"') && 2 === substr_count($shipped, 'data-state="later"'), $locale . ': Shipped has two done, one current and two later steps');
                $suffixes = 'ar' === $locale
                    ? ['done' => '، تمّت', 'current' => '، المرحلة الحالية', 'later' => '، لم تبدأ بعد']
                    : ['done' => ', completed', 'current' => ', current step', 'later' => ', not reached yet'];
                foreach ([$shipped, $cancelled, $returned] as $route) {
                    preg_match_all('/<li\b[^>]*data-state="([^"]+)"[^>]*>(.*?)<\/li>/s', $route, $steps, PREG_SET_ORDER);
                    $check([] !== $steps, $locale . ': the route has steps to check for accessible state text');
                    foreach ($steps as $step) {
                        $check(str_contains($step[2], '<span class="mizzey-visually-hidden">' . esc_html($suffixes[$step[1]]) . '</span>'), $locale . ': ' . $step[1] . ' step has its state in visually hidden text');
                    }
                }
                $progressLabel = 'ar' === $locale ? 'مراحل الطلب' : 'Order progress';
                $check(str_contains($shipped, 'aria-label="' . esc_attr($progressLabel) . '"'), $locale . ': the progress list has its translated accessible name');
                $onHold = t146_status_order('on-hold');
                $check(str_contains(status_label($onHold), esc_html($rows['pending']['ar' === $locale ? 1 : 0])) && '' === status_timeline($onHold), $locale . ': an On hold order object reads Pending payment without a timeline');
                $codCollected = t146_status_order('cod-collected', [...array_slice(CustomerStatus::ROUTE, 0, 4), 'cod-collected']);
                $codTimeline = status_timeline($codCollected);
                $check(str_contains(status_label($codCollected), esc_html($rows['completed']['ar' === $locale ? 1 : 0])) && 5 === substr_count($codTimeline, '<li ') && 5 === substr_count(status_timeline($codCollected, true), 'is-done'), $locale . ': a COD Collected order object reads Delivered with all five progress segments reached');
                foreach ([
                    ['processing', 'preparing', 'cancelled'],
                    ['processing', 'shipped'],
                ] as $history) {
                    $preDeliveryRefund = t146_status_order('refunded', $history);
                    $refundLabel = status_label($preDeliveryRefund);
                    $refundTimeline = status_timeline($preDeliveryRefund);
                    $check(str_contains($refundLabel, esc_html($rows['refunded']['ar' === $locale ? 1 : 0])) && '' === $refundTimeline && '' === status_timeline($preDeliveryRefund, true) && ! str_contains($refundTimeline, 'aria-current') && ! str_contains($refundTimeline, 'data-status="preparing"'), $locale . ': refund after ' . implode(', ', $history) . ' shows the label without a stale current step');
                }
                $compact = status_timeline('shipped', true);
                $compactLabel = 'ar' === $locale ? 'تم الشحن، المرحلة 3 من 5' : 'Shipped, step 3 of 5';
                $check(str_contains($compact, 'role="img"') && 5 === substr_count($compact, 'aria-hidden="true"') && 3 === substr_count($compact, 'is-done') && str_contains($compact, 'aria-label="' . esc_attr($compactLabel) . '"'), $locale . ': the compact form names its status and step once');
                foreach (array_keys($examples) as $terminal) {
                    $check('' === status_timeline($terminal) && '' === status_timeline($terminal, true), $locale . ': ' . $terminal . ' as a string cannot establish fulfilment');
                }
                $returnedFromShipped = t146_status_order('delivery-failed', ['processing', 'preparing', 'shipped']);
                $shortRoute = status_timeline($returnedFromShipped);
                $shortCompact = status_timeline($returnedFromShipped, true);
                $check(StatusModel::allowed('shipped', 'delivery-failed') && 4 === substr_count($shortRoute, '<li ') && ! str_contains($shortRoute, 'data-status="out-for-delivery"') && ! str_contains($shortRoute, 'data-status="completed"') && str_contains($shortRoute, 'status-returned'), $locale . ': Shipped to Delivery Failed does not invent Out for delivery or Delivered');
                $returnedLabel = 'ar' === $locale ? 'أُعيد إلى المصدر، المرحلة 3 من 5' : 'Returned to origin, step 3 of 5';
                $check(3 === substr_count($shortCompact, 'is-done') && str_contains($shortCompact, 'aria-label="' . esc_attr($returnedLabel) . '"'), $locale . ': the compact return counts only the reached steps');
                $earlyCancelled = t146_status_order('cancelled');
                $earlyCompact = status_timeline($earlyCancelled, true);
                $cancelledLabel = $rows['cancelled']['ar' === $locale ? 1 : 0];
                $check(0 === substr_count($earlyCompact, 'is-done') && str_contains($earlyCompact, 'aria-label="' . esc_attr($cancelledLabel) . '"'), $locale . ': cancellation before confirmation omits the step-zero wording');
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

        foreach (['unmapped-status', '<script>alert(1)</script>', ...StatusModel::STARTING] as $unknown) {
            $view = CustomerStatus::get($unknown);
            $html = status_label($unknown, true);
            $check(wc_get_order_status_name($unknown) === $view['label'] && 0 === $view['step'] && 'neutral' === $view['tone'] && '' === $view['icon'] && '' === status_timeline($unknown) && ! str_contains($html, '<script>') && str_contains($html, esc_html(wc_get_order_status_name($unknown))) && ! str_contains($html, 'mizzey-status__line'), 'unknown or draft status falls back safely: ' . $unknown);
        }
        // Refunds do not prove delivery. Use 010's recorded first-entry dates for real orders.
        $order = t146_status_order('refunded');
        $check('' === status_timeline($order), 'a refund without fulfilment history never invents delivery');
        $order->update_meta_data(StatusModel::metaKey('shipped'), 1796306400);
        $check('' === status_timeline($order) && '' === status_timeline($order, true), 'a refund before delivery draws no timeline or compact step text');
        $order->update_meta_data(StatusModel::metaKey('cod-collected'), 1796392800);
        $check(str_contains(status_timeline($order), 'data-status="completed"'), 'a refunded delivered COD order keeps its established delivery route');
        $order->set_status('delivery-failed');
        $check(! str_contains(status_timeline($order), 'data-status="completed"'), 'Returned to origin overrides even stale delivered metadata');
        $order = t146_status_order('refunded', ['processing', 'preparing', 'shipped', 'delivery-failed']);
        $check(! str_contains(status_timeline($order), 'data-status="completed"') && str_contains(status_timeline($order), 'status-returned'), 'a refund after failed delivery retains the non-delivery ending');
        $check(! str_contains(status_timeline($order), 'data-status="out-for-delivery"') && 3 === substr_count(status_timeline($order, true), 'is-done'), 'a refund after Shipped to Delivery Failed retains the three reached steps');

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
            $check('processing' === $fresh->get_status() && 'status-partly-refunded' === $partial['icon'] && 1 === $partial['step'], 'the real partial refund changes the customer label and keeps the step of its own status');
            $check(str_contains(status_label($fresh), esc_html($partial['label'])) && str_contains(status_timeline($fresh), 'aria-current="step"') && 1 === substr_count(status_timeline($fresh, true), 'is-done'), 'the real partial refund keeps the timeline of the status the order is in');
            // In memory only: an order delivered before status dates were recorded, now partly refunded.
            $delivered = wc_get_order($fresh->get_id());
            $delivered->set_status('completed');
            $check(null === StatusModel::deliveredAt($delivered) && 5 === CustomerStatus::view($delivered)['step'] && 5 === substr_count(status_timeline($delivered, true), 'is-done'), 'a delivered order with a partial refund and no recorded delivery date keeps its five steps');
        }
        return $ok;
    }
);
