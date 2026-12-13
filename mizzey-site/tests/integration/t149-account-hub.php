<?php
/**
 * t149, specs/069 slice 2: FR-001, FR-002, FR-004, FR-012 and AC-1 (ACCT-01, ACCT-08).
 * In-process against the disposable database; the runner skips the theme. Not staging/browser acceptance.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Orders\StatusModel;
use function MizzeySite\Theme\OrderStatus\status_timeline;
use function MizzeySite\Theme\AccountHub\hub;
use function MizzeySite\Theme\AccountHub\navigation;

require_once __DIR__ . '/_bootstrap.php';

/** Persist real transitions; a refused fixture move is a setup error, never a rendering expectation. */
function t149_reach(\WC_Order $order, array $route): \WC_Order
{
    foreach ($route as $status) {
        $order->update_status($status);
        $order = wc_get_order($order->get_id());
        if (! $order instanceof \WC_Order || $order->get_status() !== $status || null === StatusModel::enteredAt($order, $status)) {
            throw new \RuntimeException('t149 fixture did not enter ' . $status . ' through the guarded transition.');
        }
    }
    return $order;
}

/** Each locale gets its own newest order, because a delivered order may never be rewound to Shipped. */
function t149_order(Scenario $s, \WC_Product $product, int $customer, array $fixture): \WC_Order
{
    $order = wc_create_order();
    if (! $order instanceof \WC_Order) {
        throw new \RuntimeException('Could not create a t149 order fixture.');
    }
    $s->track_order($order->get_id());
    $order->set_customer_id($customer);
    $order->set_date_created($fixture['date']);
    $order->add_product($product, $fixture['quantity']);
    $order->calculate_totals();
    $order->save();
    return t149_reach($order, $fixture['route']);
}

run(
    new Scenario('t149-account-hub', '069 slice 2: the own-account hub and section links, in English and Arabic'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'account-hub'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        $previous = get_current_user_id();
        $oldVars = $GLOBALS['wp']->query_vars;
        $s->on_finish(static function () use ($previous, $oldVars): void {
            wp_set_current_user($previous);
            $GLOBALS['wp']->query_vars = $oldVars;
        });
        $customers = [];
        foreach (['owner', 'other', 'new'] as $name) {
            $login = 't149-' . $name . '-' . wp_generate_password(10, false);
            $id = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.invalid',
                'user_pass' => wp_generate_password(24), 'role' => 'customer', 'first_name' => 'Nour', 'last_name' => 'Hassan']);
            if (is_wp_error($id) || $id <= 1) {
                throw new \RuntimeException('Could not create a t149 customer fixture.');
            }
            $s->track_user($id);
            $customers[$name] = $id;
        }
        $product = $s->simple_product('t149 product', '100.25', null);
        $orders = [];
        foreach ([0 => ['processing', 'preparing', 'shipped', 'out-for-delivery', 'completed'],
            1 => ['processing', 'preparing'], 3 => ['failed']] as $index => $route) {
            $orders[$index] = t149_order($s, $product, $customers[3 === $index ? 'other' : 'owner'], [
                'date' => 1796200000 + $index * 10 * DAY_IN_SECONDS, 'quantity' => $index + 1, 'route' => $route,
            ]);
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
                $GLOBALS['wp']->query_vars = [];
                $latest = t149_order($s, $product, $customers['owner'], [
                    'date' => 1796200000 + ('ar' === $locale ? 21 : 20) * DAY_IN_SECONDS,
                    'quantity' => 3, 'route' => ['processing', 'preparing', 'shipped'],
                ]);
                $orders[2] = $latest;
                $html = hub();
                $check(str_contains($html, 'data-order-id="' . $latest->get_id() . '"')
                    && str_contains($html, 'ar' === $locale ? 'تم الشحن' : 'Shipped'), "$locale: newest own order has the drawn status label");
                $check(! str_contains($html, '#' . $orders[3]->get_order_number()), "$locale: another customer's newer order is absent");
                $check(substr_count($html, '<h1') === 1 && ! str_contains($html, '<form')
                    && str_contains($html, status_timeline($latest)) && ! str_contains($html, 'mizzey-status-timeline-compact'),
                    "$locale: one heading, no form, slice 1 full icon timeline");
                foreach (['en_US' => ['Hello, Nour', 'Your latest order', 'Default address', 'Profile and password', 'Language', 'All orders'],
                    'ar' => ['مرحبًا، Nour', 'أحدث طلب', 'العنوان الافتراضي', 'الملف الشخصي وكلمة المرور', 'اللغة', 'كل الطلبات', 'المفضلة']][$locale] as $word) {
                    $check(str_contains($html, $word), "$locale: hub includes $word");
                }
                // Owner's ruling, 7 Dec 2026: the Overview carries the same section links as every inner page, under its
                // own member head (no second member card), with Overview marked current.
                preg_match('/<nav class="mizzey-account-nav__links"[^>]*>.*?<\/nav>/s', $html, $strip);
                $strip = $strip[0] ?? '';
                $check('' !== $strip && 1 === substr_count($strip, 'aria-current="page"')
                    && 1 === preg_match('/<a\s[^>]*href="' . preg_quote(esc_url(wc_get_account_endpoint_url('dashboard')), '/') . '"[^>]*aria-current="page"/', $strip),
                    "$locale: the Overview carries the section links with Overview current");
                // Owner's comments 13 Dec 2026, fix 9: the Wishlist tab reads المفضلة in Arabic, as the hub's tile does.
                $check(str_contains($strip, 'ar' === $locale ? '>المفضلة<' : '>Wishlist<') && ! str_contains($strip, 'قائمة الأمنيات'),
                    "$locale: the Wishlist tab carries the store's word for the wishlist");
                foreach (['orders', 'edit-address', 'wishlist', 'edit-account'] as $endpoint) {
                    $check(str_contains($strip, 'href="' . esc_url(wc_get_account_endpoint_url($endpoint)) . '"'), "$locale: the Overview links to $endpoint");
                }
                $check(strpos($html, 'mizzey-hub__head') < strpos($html, 'mizzey-account-nav__links')
                    && strpos($html, 'mizzey-account-nav__links') < strpos($html, 'mizzey-hub__grid') && ! str_contains($html, 'mizzey-account-nav"'),
                    "$locale: the links sit under the member head, before the tiles, with no second member card");
                foreach (['dashboard', 'orders', 'view-order', 'edit-address', 'edit-account'] as $endpoint) {
                    $GLOBALS['wp']->query_vars = 'dashboard' === $endpoint ? [] : [$endpoint => 'view-order' === $endpoint ? $latest->get_id() : ''];
                    $nav = navigation();
                    preg_match('/<a\b[^>]*aria-current="page"[^>]*>/', $nav, $current);
                    $expected = 'view-order' === $endpoint ? 'orders' : $endpoint;
                    $check(substr_count($nav, 'aria-current="page"') === 1 && str_contains($current[0] ?? '', 'href="' . esc_url(wc_get_account_endpoint_url($expected)) . '"')
                        && ! preg_match('/returns|refunds|downloads/i', $nav), "$locale: $endpoint marks exactly its section and has no returns/downloads entry");
                    $check(str_contains($nav, 'href="' . esc_url(wc_get_page_permalink('myaccount')) . '"'), "$locale: $endpoint has a normal link back to the hub");
                }
                $check(str_contains($nav, 'ar' === $locale ? 'نظرة عامة' : 'Overview')
                    && ! str_contains($nav, 'mizzey-account-nav__title') && ! str_contains($nav, 'mizzey-account-nav__sign-out'),
                    "$locale: account links use Overview and omit unreachable heading/sign-out");
                $check(str_contains($html, 'mizzey-icon--sign-out'), "$locale: hub Sign out has its leading glyph");
                $check(str_contains($html, 'href="' . esc_url(wc_get_account_endpoint_url('customer-logout')) . '"')
                    && ! str_contains($html, 'action=logout'), "$locale: hub Sign out uses the store's own sign-out address in its language");
                $check(str_contains($html, 'mizzey-hub__track'), "$locale: a shipped latest order offers Track your parcel");
                $check(str_contains($html, 'ar' === $locale ? 'لديك طلب واحد في الطريق إليك.' : 'One order is on its way.'), "$locale: the head line counts the one order on its way");
                $latest = t149_reach($latest, ['out-for-delivery', 'completed']);
                $delivered = hub();
                $check(! str_contains($delivered, 'mizzey-hub__track')
                    && str_contains($delivered, status_timeline($latest))
                    && substr_count($delivered, 'data-state="done"') === 4
                    && str_contains($delivered, 'data-status="completed" data-state="current" aria-current="step"')
                    && ! str_contains($delivered, 'data-state="later"')
                    && substr_count(status_timeline($latest, true), 'mizzey-status-timeline__segment is-done') === 5,
                    "$locale: delivered latest order has five reached icon steps and no Track action");

                wp_set_current_user($customers['new']);
                $empty = hub();
                $check(str_contains($empty, 'ar' === $locale ? 'سيظهر طلبك الأول هنا' : 'Your first order will show here')
                    && str_contains($empty, 'ar' === $locale ? 'ابدأ التسوق' : 'Start shopping')
                    && ! str_contains($empty, 'data-order-id='), "$locale: no orders renders the new-customer state");
                // Owner's comments 13 Dec 2026, fix 7: the drawn first-order picture, at the drawn size and twice it.
                $check(1 === preg_match('~<img class="mizzey-hub__empty-art" src="[^"]+/assets/images/first-order-400\.webp" srcset="[^"]+/first-order-400\.webp 400w, [^"]+/first-order-800\.webp 800w" sizes="[^"]+" alt="" width="400" height="200" loading="lazy" decoding="async">~', $empty)
                    && ! str_contains($empty, 'mizzey-hub__empty-art" aria-hidden'), "$locale: the empty Orders tile shows the first-order picture");
                foreach (['en_US' => ['Nothing saved yet.', 'No orders yet.', 'No address yet.'],
                    'ar' => ['لم تحفظ شيئًا بعد.', 'لا توجد طلبات بعد.', 'لا يوجد عنوان بعد.']][$locale] as $word) {
                    $check(str_contains($empty, $word), "$locale: empty route includes $word");
                }
                foreach ([
                    ['', '', 'Hello', 'مرحبًا'],
                    ['', 'Mariam', 'Hello, Mariam', 'مرحبًا، Mariam'],
                    ['Laila', 'Mariam', 'Hello, Laila', 'مرحبًا، Laila'],
                ] as [$first, $billing, $english, $arabic]) {
                    wp_update_user(['ID' => $customers['new'], 'first_name' => $first, 'display_name' => 'email-derived@example.invalid']);
                    update_user_meta($customers['new'], 'billing_first_name', $billing);
                    clean_user_cache($customers['new']);
                    wp_set_current_user(0);
                    wp_set_current_user($customers['new']);
                    $page = hub();
                    $check(! str_contains($page, 'email-derived'), "$locale: the member card never shows the email-derived display name (first '$first', billing '$billing')");
                    preg_match('/<h1\\b[^>]*>(.*?)<\\/h1>/s', $page, $heading);
                    $actual = html_entity_decode(wp_strip_all_tags($heading[1] ?? ''), ENT_QUOTES, 'UTF-8');
                    $check($actual === ('ar' === $locale ? $arabic : $english) && ! str_contains($actual, '@'),
                        "$locale: greeting uses account first name, then billing first name, then Hello without an email-derived name");
                }
            } finally {
                remove_filter('wpml_current_language', $language, 999);
                unload_textdomain('mizzey-site', true);
                if ($switched) {
                    restore_previous_locale();
                }
            }
        }
        wp_set_current_user($customers['owner']);
        $hostile = '<img src=x onerror=alert(149)>';
        update_user_meta($customers['owner'], 'first_name', $hostile);
        clean_user_cache($customers['owner']);
        wp_set_current_user(0);
        wp_set_current_user($customers['owner']);
        $number = static fn (): string => $hostile;
        add_filter('woocommerce_order_number', $number);
        try {
            $html = hub();
            $check(! str_contains($html, $hostile) && str_contains($html, esc_html($hostile)), 'hostile customer name and order number render as text');
        } finally {
            remove_filter('woocommerce_order_number', $number);
        }
        wp_set_current_user(0);
        $check('' === hub() && '' === navigation(), 'signed-out helpers disclose nothing; WooCommerce keeps the 068 sign-in card');
        return $ok;
    }
);
