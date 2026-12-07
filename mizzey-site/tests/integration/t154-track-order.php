<?php
/**
 * t154: specs/069 slice 5, ACCT-07, FR-004, FR-006, FR-008, FR-012 and US-3.
 * Real orders on the disposable database. This is not browser/staging acceptance.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\TrackOrder;
use MizzeySite\Emails\Shipped;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Shipping\BostaCarrier;
use MizzeySite\Shipping\CarrierStatus;
use function MizzeySite\Theme\AccountTracking\content;
use function MizzeySite\Theme\AccountTracking\failure_notice;
use function MizzeySite\Theme\AccountOrder\tracking;
use function MizzeySite\Theme\OrderStatus\status_label;
use function MizzeySite\Theme\OrderStatus\status_timeline;

require_once __DIR__ . '/_bootstrap.php';

function t154_order(Scenario $s, \WC_Product $product, array $route): \WC_Order
{
    $order = wc_create_order();
    if (! $order instanceof \WC_Order) {
        throw new \RuntimeException('Could not create t154 fixture');
    }
    $s->track_order($order->get_id());
    $order->set_payment_method(in_array('cod-collected', $route, true) ? 'cod' : 'paymob');
    $order->set_address(['first_name' => 'PrivatePerson154', 'last_name' => 'PrivateSurname154',
        'email' => 'buyer154@example.invalid', 'address_1' => 'PrivateStreet154', 'city' => 'Cairo',
        'country' => 'EG', 'phone' => '01015415415'], 'billing');
    $order->add_product($product, 1);
    $order->calculate_totals();
    $order->save();
    foreach ($route as $status) {
        if (! StatusModel::allowed($order->get_status(), $status)) {
            throw new \RuntimeException('Invalid t154 fixture transition to ' . $status);
        }
        $order->update_status($status);
        $order = wc_get_order($order->get_id());
        if (! $order instanceof \WC_Order || $status !== $order->get_status() || null === StatusModel::enteredAt($order, $status)) {
            throw new \RuntimeException('t154 fixture did not enter ' . $status);
        }
    }
    return $order;
}

run(new Scenario('t154-track-order', '069 slice 5: private in-place tracking lookup, EN/AR'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'account-hub', 'account-order', 'account-tracking'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        $previous = get_current_user_id();
        $map = get_option(CarrierStatus::MAP, null);
        $seen = get_option(CarrierStatus::SEEN, null);
        $s->on_finish(static function () use ($map, $seen): void {
            foreach ([CarrierStatus::MAP => $map, CarrierStatus::SEEN => $seen] as $option => $before) {
                null === $before ? delete_option($option) : update_option($option, $before, false);
            }
        });
        update_option(CarrierStatus::MAP, ['1541' => 'in-transit', '1542' => 'out-for-delivery'], false);
        $address = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '198.51.100.154';
        $key = TrackOrder::counter();
        // This reserved test address is owned by this scenario; it never clears a real visitor's counter.
        delete_transient($key);
        $s->on_finish(static function () use ($previous, $address, $key): void {
            wp_set_current_user($previous);
            if (null === $address) { unset($_SERVER['REMOTE_ADDR']); } else { $_SERVER['REMOTE_ADDR'] = $address; }
            delete_transient($key);
        });
        wp_set_current_user(0);
        $product = $s->simple_product('PrivateItem154', '987.65', null);
        $routes = ['pending' => [], 'on-hold' => ['on-hold'], 'failed' => ['failed'],
            'processing' => ['processing'], 'preparing' => ['processing', 'preparing'],
            'shipped' => ['processing', 'preparing', 'shipped'],
            'out-for-delivery' => ['processing', 'preparing', 'shipped', 'out-for-delivery'],
            'completed' => ['processing', 'preparing', 'shipped', 'out-for-delivery', 'completed'],
            'cod-collected' => ['processing', 'preparing', 'shipped', 'out-for-delivery', 'cod-collected'],
            'cancelled' => ['processing', 'cancelled'],
            'delivery-failed' => ['processing', 'preparing', 'shipped', 'delivery-failed']];
        $orders = [];
        foreach ($routes as $status => $route) {
            $orders[$status] = t154_order($s, $product, $route);
        }
        $shipped = $orders['shipped'];
        $shipped->update_meta_data(Shipped::TRACKING, '15448213907');
        $shipped->update_meta_data(Shipped::URL, 'https://example.invalid/parcel/15448213907');
        $shipped->save();
        $draftStatus = static fn (array $statuses): array => $statuses + ['wc-draft' => 'Draft'];
        add_filter('wc_order_statuses', $draftStatus);
        $s->on_finish(static fn () => remove_filter('wc_order_statuses', $draftStatus));
        // Drafts start life as drafts; no forbidden move back from a real order status.
        foreach (['draft', 'checkout-draft'] as $status) {
            $draft = new \WC_Order();
            $draft->set_billing_email('buyer154@example.invalid');
            $draft->set_status($status); // Created as a draft in one save; update_status() would be a status move.
            $draft->save();
            $s->track_order($draft->get_id());
            $check($status === $draft->get_status(), "$status fixture is really a draft");
            $orders[$status] = $draft;
        }
        $emptyEmail = t154_order($s, $product, []);
        $emptyEmail->set_billing_email('');
        $emptyEmail->save();
        $partial = t154_order($s, $product, $routes['completed']);
        $refund = wc_create_refund(['order_id' => $partial->get_id(), 'amount' => '123.45', 'refund_payment' => false, 'restock_items' => false]);
        if (is_wp_error($refund)) { throw new \RuntimeException($refund->get_error_message()); }
        $orders['partly-refunded'] = wc_get_order($partial->get_id());
        $full = t154_order($s, $product, $routes['completed']);
        $refund = wc_create_refund(['order_id' => $full->get_id(), 'amount' => $full->get_total(), 'refund_payment' => false, 'restock_items' => false]);
        if (is_wp_error($refund)) { throw new \RuntimeException($refund->get_error_message()); }
        $orders['refunded'] = wc_get_order($full->get_id());
        $login = 't154-' . wp_generate_password(10, false);
        $customer = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.invalid',
            'user_pass' => wp_generate_password(24), 'role' => 'customer']);
        if (is_wp_error($customer) || $customer <= 1) { throw new \RuntimeException('Could not create t154 customer'); }
        $s->track_user($customer);
        foreach (['en_US', 'ar'] as $locale) {
            $switched = switch_to_locale($locale);
            $language = static fn (): string => 'ar' === $locale ? 'ar' : 'en';
            add_filter('wpml_current_language', $language, 999);
            unload_textdomain('mizzey-site', true);
            if ('ar' === $locale) {
                $check(load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar'), 'Arabic catalogue loads');
            }
            try {
                $ask = static function (string $number, string $email = 'buyer154@example.invalid', ?string $nonce = null): array {
                    return TrackOrder::answer(['orderid' => $number, 'order_email' => $email,
                        'woocommerce-order-tracking-nonce' => $nonce ?? wp_create_nonce('woocommerce-order_tracking')]);
                };
                foreach ([$shipped->get_order_number(), '  #' . $shipped->get_order_number() . '  '] as $number) {
                    delete_transient($key);
                    $answer = $ask($number, 'BUYER154@EXAMPLE.INVALID');
                    $html = content($answer);
                    $check($answer['order'] instanceof \WC_Order && str_contains($html, status_label($shipped, true))
                        && str_contains($html, status_timeline($shipped)) && str_contains($html, tracking($shipped)),
                        "$locale: match with/without # and uppercase email reuses all three shared components");
                    foreach (['PrivateItem154', '987.65', 'PrivateStreet154', '01015415415', 'PrivatePerson154',
                        'PrivateSurname154', 'buyer154@example.invalid', 'order-pay', 'invoice', 'payment-method'] as $secret) {
                        $check(! str_contains($html, $secret), "$locale: matched response omits $secret");
                    }
                    $check(1 === substr_count($html, '<h1') && str_contains($html, 'tabindex="-1"'), "$locale: one focusable result heading");
                }
                delete_transient($key);
                wp_set_current_user($customer);
                $signed = content($ask($shipped->get_order_number()));
                wp_set_current_user(0);
                $check(str_contains($signed, status_label($shipped, true)) && ! str_contains($signed, 'PrivatePerson154'),
                    "$locale: signed-in visitor gets exactly the same limited result");
                $check(str_contains($signed, 'ar' === $locale ? 'سجّل الدخول لعرض الطلب كاملًا' : 'Sign in to see the whole order'),
                    "$locale: viewer language applies to tracking-page copy");
                foreach ($orders as $status => $order) {
                    if (in_array($status, ['draft', 'checkout-draft'], true)) {
                        continue;
                    }
                    delete_transient($key);
                    $html = content($ask($order->get_order_number()));
                    $check(str_contains($html, status_label($order, true)) && ('' === status_timeline($order)
                        ? ! str_contains($html, '<ol') : str_contains($html, status_timeline($order)))
                        && ('' === tracking($order) || str_contains($html, tracking($order))), "$locale: $status uses the shared status and tracking states");
                }
                $check($orders['refunded']->has_status('refunded'), "$locale: full refund fixture reached Refunded");
                $check(str_contains(content($ask($orders['preparing']->get_order_number())), esc_html__('A tracking number appears here once your order is handed to the carrier.', 'mizzey-site')),
                    "$locale: no tracking number shows the shared not-yet line");
                delete_transient($key);
                $travelling = t154_order($s, $product, $routes['shipped']);
                $travelling->update_meta_data(Shipped::TRACKING, '154-48213907');
                $travelling->update_meta_data(Shipped::URL, 'https://example.invalid/parcel/154-48213907');
                $travelling->update_meta_data(BostaCarrier::CODE, '1541');
                $travelling->update_meta_data(BostaCarrier::LABEL, '<img src=x onerror=alert(154)>');
                $travelling->save();
                $html = content($ask((string) $travelling->get_id()));
                $check(str_contains($html, '<strong>' . esc_html__('Shipped', 'mizzey-site') . '</strong>')
                    && ! str_contains($html, '<img src=x'), "$locale: available tracking uses mapped status, never raw carrier words");
                $travelling->update_meta_data(BostaCarrier::CODE, '1542');
                $travelling->save();
                $travelling = wc_get_order($travelling->get_id());
                $beforeRoute = status_timeline($travelling);
                $travelling->update_meta_data(BostaCarrier::CODE, '1541');
                $travelling->save();
                $check(str_contains(content($ask((string) $travelling->get_id())), esc_html__('Unknown at the moment', 'mizzey-site'))
                    && status_timeline(wc_get_order($travelling->get_id())) === $beforeRoute,
                    "$locale: stale carrier state is unknown and leaves the timeline alone");
                $travelling->update_meta_data(BostaCarrier::CODE, '1599');
                $travelling->update_meta_data(Shipped::TRACKING, '<img src=x onerror=alert(154)>' . str_repeat('154', 25));
                $travelling->update_meta_data(Shipped::URL, 'javascript:alert(154)');
                $travelling->save();
                $hostileNumber = static fn (): string => '<img src=x onerror=alert(154)>' . str_repeat('154', 25);
                add_filter('woocommerce_order_number', $hostileNumber);
                try {
                    $html = content($ask((string) $travelling->get_id()));
                    $check(! str_contains($html, '<img src=x') && ! str_contains($html, 'javascript:')
                        && str_contains($html, esc_html($hostileNumber()))
                        && str_contains($html, esc_html__('Unknown at the moment', 'mizzey-site')),
                        "$locale: long hostile order/tracking numbers escape and an unmapped carrier status is unknown");
                } finally {
                    remove_filter('woocommerce_order_number', $hostileNumber);
                }
                delete_transient($key);
                $notices = [];
                foreach ([['999999999', 'buyer154@example.invalid'], [$shipped->get_order_number(), 'wrong154@example.invalid'],
                    ['999999999', 'wrong154@example.invalid'], [$emptyEmail->get_order_number(), 'buyer154@example.invalid'],
                    [$orders['draft']->get_order_number(), 'buyer154@example.invalid'],
                    [$orders['checkout-draft']->get_order_number(), 'buyer154@example.invalid']] as [$number, $email]) {
                    $answer = $ask($number, $email);
                    $html = content($answer);
                    preg_match('/<div[^>]*data-mizzey-tracking-failure[^>]*>.*?<\/div>/s', $html, $notice);
                    $notices[] = $notice[0] ?? '';
                    $check(null === $answer['order'] && str_contains($html, 'value="' . esc_attr($number) . '"')
                        && str_contains($html, 'value="' . esc_attr($email) . '"'), "$locale: failed lookup keeps both typed fields");
                }
                $check(count(array_unique($notices)) === 1 && $notices[0] === failure_notice(),
                    "$locale: wrong number/email/both, no billing email and both drafts have byte-identical rendered notices");
                delete_transient($key);
                $invalid = content($ask('', ''));
                $check(str_contains($invalid, 'aria-invalid="true"') && str_contains($invalid, 'aria-describedby="mizzey-track-number-message"')
                    && ! str_contains($invalid, 'role="alert"') && ! str_contains($invalid, '<ul'), "$locale: field-only errors, no summary or competing announcements");
                $hostile = '"><img src=x onerror=alert(154)>';
                $html = content($ask($hostile));
                $check(! str_contains($html, $hostile) && str_contains($html, esc_attr($hostile)), "$locale: hostile typed value is escaped");
                $check(null === $ask($shipped->get_order_number(), 'buyer154@example.invalid', 'bad-nonce')['order'], "$locale: invalid nonce discloses nothing");
                delete_transient($key);
                $lookups = 0;
                $observe = static function ($id) use (&$lookups) { ++$lookups; return $id; };
                add_filter('woocommerce_shortcode_order_tracking_order_id', $observe);
                try {
                    for ($i = 0; $i < 10; ++$i) {
                        $check($ask($shipped->get_order_number())['order'] instanceof \WC_Order, "$locale: lookup within limit succeeds");
                    }
                    $before = get_transient($key);
                    $refused = $ask($shipped->get_order_number());
                    $check(null === $refused['order'] && 10 === $lookups && 10 === $before['count']
                        && $before['until'] > time() && $before['until'] <= time() + 15 * MINUTE_IN_SECONDS
                        && $before === get_transient($key)
                        && str_contains(content($refused), failure_notice()), "$locale: eleventh lookup refused before resolution, fixed window unchanged");
                } finally {
                    remove_filter('woocommerce_shortcode_order_tracking_order_id', $observe);
                }
            } finally {
                delete_transient($key);
                remove_filter('wpml_current_language', $language, 999);
                unload_textdomain('mizzey-site', true);
                if ($switched) { restore_previous_locale(); }
            }
        }

        // The real page in a real browser, both languages: in place, no document load, nothing private disclosed.
        $tracking = get_posts(['post_type' => 'page', 'post_status' => 'publish', 's' => '[woocommerce_order_tracking]',
            'suppress_filters' => true, 'numberposts' => 1, 'fields' => 'ids']);
        $english = (string) get_permalink((int) ($tracking[0] ?? 0));
        $check('' !== $english, 'the tracking page exists');
        $plan = ['pages' => []];
        foreach (['en' => 'Shipped', 'ar' => 'تم الشحن'] as $lang => $status) {
            $plan['pages'][] = ['url' => (string) apply_filters('wpml_permalink', $english, $lang, true), 'orderNumber' => $shipped->get_order_number(),
                'billingEmail' => 'buyer154@example.invalid', 'statusText' => $status,
                'privateText' => ['PrivateItem154', 'PrivateStreet154', '01015415415', '987.65', 'PrivatePerson154']];
        }
        // The browser asks from 127.0.0.1: start its window empty and leave it empty.
        $held = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $browserKey = TrackOrder::counter();
        if (null === $held) { unset($_SERVER['REMOTE_ADDR']); } else { $_SERVER['REMOTE_ADDR'] = $held; }
        delete_transient($browserKey);
        $s->on_finish(static fn () => delete_transient($browserKey));
        $file = wp_tempnam('t154-plan');
        file_put_contents($file, wp_json_encode($plan)); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $output = [];
        $code = 0;
        exec('node ' . escapeshellarg(dirname(__DIR__) . '/browser/track-order.cjs') . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        wp_delete_file($file);
        $check(0 === $code && str_contains(implode("\n", $output), '"pass":true'), 'browser: ' . implode(' | ', array_slice($output, -12)));
        return $ok;
    }
);
