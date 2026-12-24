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
require_once __DIR__ . '/_catalogue.php';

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
    $order->set_payment_method('mizzey_paytabs');
    $order->set_payment_method_title('Debit or credit card');
    $order->set_address(['first_name' => 'Nour', 'last_name' => 'Hassan', 'address_1' => 'Street 14',
        'city' => 'Cairo', 'country' => 'EG', 'state' => 'C', 'phone' => '01001234567'], 'billing');
    $order->add_product($product, 2, ['subtotal' => '500.50', 'total' => '450.50']);
    $order->calculate_totals();
    $order->save();
    return t152_reach($order, $route);
}

function t152_dom(string $html): \DOMXPath
{
    $document = new \DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
    return new \DOMXPath($document);
}

/** Compare charged price text independently of the directional spans around its digits. */
function t152_has_price(string $html, string|float $amount): bool
{
    $expected = html_entity_decode(wp_strip_all_tags(wc_price($amount, ['currency' => 'EGP'])), ENT_QUOTES, 'UTF-8');
    foreach (t152_dom($html)->query('//*[@class="mizzey-order__money"]') as $price) {
        if ($expected === $price->textContent || '−' . $expected === $price->textContent) {
            return true;
        }
    }
    return false;
}

/** Runs the browser part (order-links.cjs) on a plan and reads its last line. */
function t152_browser(array $plan): array
{
    $file = wp_tempnam('t152-plan');
    try {
        file_put_contents($file, wp_json_encode($plan)); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $out = [];
        exec('node ' . escapeshellarg(dirname(__DIR__) . '/browser/order-links.cjs') . ' ' . escapeshellarg($file) . ' 2>&1', $out);
        $said = json_decode((string) end($out), true);
        return is_array($said) ? $said : ['error' => implode("\n", array_slice($out, -20))];
    } finally {
        wp_delete_file($file);
    }
}

/** specs/086 FR-001, FR-004 and FR-005 on the served page: the press, the way back, the ring and the resting look. */
function t152_press(\WC_Order $order, int $product, int $customer, callable $check): void
{
    $expires = time() + HOUR_IN_SECONDS;
    $token = \WP_Session_Tokens::get_instance($customer)->create($expires);
    $plan = [
        'order' => $order->get_view_order_url(),
        'product' => get_permalink($product),
        'signIn' => ['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($customer, $expires, 'logged_in', $token)],
    ];
    foreach (['chromium', 'webkit'] as $engine) {
        $said = t152_browser(['engine' => $engine] + $plan);
        $checks = $said['checks'] ?? [];
        foreach ($checks as $one) {
            $check((bool) $one['ok'], 'browser: ' . $one['what']);
        }
        // Two views of 15: a run that ends early says so.
        $check(30 === count($checks), "browser: $engine made its 30 checks (" . count($checks) . ')'
            . (isset($said['skipped']) || isset($said['error']) ? ': ' . ($said['skipped'] ?? $said['error']) : ''));
    }
}

/** specs/086 FR-001 to FR-003: a line opens its product in the page's language, and has no link where a shopper cannot. */
function t152_links(Scenario $s, int $customer, callable $check): void
{
    $sku = 'T152-' . wp_rand();
    $simple = catalogue_simple($s, $sku . '-S', 't152 linked');
    $arabic = catalogue_duplicate($s, $simple);
    $single = catalogue_simple($s, $sku . '-E', 't152 English only');
    $parent = catalogue_variable($s, $sku . '-V', [$sku . '-V1', $sku . '-V2']);
    $variation = (int) wc_get_product_id_by_sku($sku . '-V2');
    $gone = [];
    foreach (['draft', 'hidden', 'deleted'] as $case) {
        $gone[$case] = catalogue_simple($s, $sku . '-' . $case, 't152 ' . $case);
    }
    $lines = [];
    foreach (['simple' => $simple, 'single' => $single, 'variation' => $variation] + $gone as $case => $id) {
        $lines[$case] = t152_order($s, wc_get_product($id), $customer, ['processing']);
    }
    wp_update_post(['ID' => $gone['draft'], 'post_status' => 'draft']);
    $hidden = wc_get_product($gone['hidden']);
    $hidden->set_catalog_visibility('hidden');
    $hidden->save();
    wp_delete_post($gone['deleted'], true);

    /** The addresses of a line's links: the picture's and the name's. */
    $links = static function (string $case, string $language) use ($lines): array {
        do_action('wpml_switch_language', $language);
        $found = [];
        $dom = t152_dom(page(wc_get_order($lines[$case]->get_id())));
        foreach ($dom->query('//li[contains(@class, "mizzey-order__item")]//a[contains(@class, "mizzey-order__item-")]') as $link) {
            $found[] = $link->getAttribute('href');
        }
        return $found;
    };
    try {
        do_action('wpml_switch_language', 'en');
        $check($links('simple', 'en') === array_fill(0, 2, get_permalink($simple)), 'en: the picture and the name open the product');
        $found = $links('variation', 'en');
        parse_str((string) wp_parse_url($found[0] ?? '', PHP_URL_QUERY), $chosen);
        $check(2 === count($found) && str_starts_with($found[0], strtok((string) get_permalink($parent), '?')) && 'Large' === ($chosen['attribute_size'] ?? ''),
            'en: a variation opens its product with the ordered option chosen');
        foreach (array_keys($gone) as $case) {
            $check([] === $links($case, 'en'), "en: a $case product has its line without a link");
        }
        $check($arabic > 0, 'the fixture has an Arabic translation');
        // Read in English: in Arabic, WPML gives the Arabic page's address for the English product's id too.
        $english = get_permalink($simple);
        $found = $links('simple', 'ar');
        $check($found === array_fill(0, 2, get_permalink($arabic)) && $found[0] !== $english, 'ar: the links open the Arabic page');
        $check([] === $links('single', 'ar'), 'ar: a product with no Arabic page has no link');
        do_action('wpml_switch_language', 'en');
        t152_press(wc_get_order($lines['simple']->get_id()), $simple, $customer, $check);
    } finally {
        do_action('wpml_switch_language', 'en');
    }
}

run(new Scenario('t152-account-order', '069 slice 4: one owned order, its charged amounts, tracking and invoice, EN/AR'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'mini-cart', 'account-hub', 'account-order'] as $part) {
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
        update_option(CarrierStatus::MAP, ['1521' => 'in-transit', '1522' => 'out-for-delivery', '1523' => 'returned', '1524' => 'delivered'], false);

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
                $check(t152_has_price($charged, '250.25')
                    && t152_has_price($charged, '500.50')
                    && ! str_contains($charged, '9,999.99'), "$locale: unit and line prices survive a later product price change");
                $check(str_contains($charged, esc_html__('Paid by card', 'mizzey-site'))
                    && str_contains(page($orders['pending']), esc_html__('Debit or credit card · not paid yet', 'mizzey-site')),
                    "$locale: PayTabs shows the card label for the recorded payment state");
                $other = new \WC_Order(); // unsaved: only its payment method and recorded title matter here
                $other->set_payment_method('gift_card');
                $other->set_payment_method_title('Fixture method');
                $check('Fixture method' === \MizzeySite\Theme\AccountOrder\payment_method($other),
                    "$locale: an unrelated id containing card keeps its recorded title");
                $dom = t152_dom($charged);
                $heads = $dom->query('//*[contains(@class,"mizzey-order__back")] | //*[@class="mizzey-account-nav"] | //nav[contains(@class,"mizzey-order__crumbs")] | //*[@class="mizzey-order__head"]');
                $check(5 === $heads->length && str_contains($heads->item(0)->getAttribute('class'), 'mizzey-order__back--phone')
                    && 'mizzey-account-nav' === $heads->item(1)->getAttribute('class')
                    && str_contains($heads->item(2)->getAttribute('class'), 'mizzey-order__crumbs')
                    && str_contains($heads->item(3)->getAttribute('class'), 'mizzey-order__back--desktop')
                    && 'mizzey-order__head' === $heads->item(4)->getAttribute('class')
                    && 0 === $dom->query('//*[@tabindex and not(@tabindex = "-1" and @aria-hidden = "true")]')->length, "$locale: head DOM is the drawn order at each width: phone All orders, links, crumbs, desktop All orders, heading");
                $unpaid = t152_order($s, $product, $customers['owner'], ['cancelled']);
                $check(! str_contains(page($unpaid), 'ar' === $locale ? 'مدفوع بالبطاقة' : 'Paid by card'),
                    "$locale: a card order cancelled before paying never reads Paid by card");
                $check(! preg_match('/<bdi[^>]*>[^<]*[^0-9<\s][^<]*<\/bdi>/u', (string) preg_replace('/.*?mizzey-order__placed">(.*?)<\/p>.*/s', '$1', $charged)),
                    "$locale: the placed date isolates only its digits, so an Arabic month keeps the page direction");
                $check(1 === $dom->query('//*[contains(@class,"mizzey-order__invoice")]//a/*[1][local-name()="svg" and contains(@class,"mizzey-icon--download") and @width="20"]')->length,
                    "$locale: invoice has the board download glyph before its label");

                $shipped = $orders['shipped'];
                $shipped->update_meta_data(Shipped::TRACKING, '48177052');
                $shipped->update_meta_data(Shipped::URL, 'https://example.invalid/parcel/48177052');
                $shipped->update_meta_data(BostaCarrier::CODE, '1521');
                $shipped->update_meta_data(BostaCarrier::LABEL, '<img src=x onerror=alert(152)>');
                $shipped->save();
                $html = page($shipped);
                $check(1 === t152_dom($html)->query('//*[contains(@class,"mizzey-order__tracking")]//a/*[last()][local-name()="svg" and contains(@class,"mizzey-icon--external-link") and @width="20"]')->length,
                    "$locale: parcel link has a 20px external arrow after its label");
                $check(str_contains($html, '48177052') && str_contains($html, 'https://example.invalid/parcel/48177052')
                    && str_contains($html, '<strong>' . esc_html__('Shipped', 'mizzey-site') . '</strong>')
                    && ! str_contains($html, '<img src=x'), "$locale: tracking uses mapped words, never carrier raw description");
                $shipped->update_meta_data(BostaCarrier::CODE, '1599');
                $shipped->save();
                $check(str_contains(page($shipped), esc_html__('Unknown at the moment', 'mizzey-site')),
                    "$locale: unmapped latest carrier status is unknown");
                // The review an unmapped code opens stays until staff look at it: the next language starts without it.
                foreach ([CarrierStatus::REVIEW, CarrierStatus::REVIEW_CODES] as $mark) {
                    $shipped->delete_meta_data($mark);
                }
                $shipped->save_meta_data();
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
                foreach (['shipped' => ['out-for-delivery', '1521', 'Shipped', 'a late carrier update on an order staff put Out for delivery'],
                    'out-for-delivery' => ['delivery-failed', '1524', 'Delivered', 'a delivery on an order staff set to Delivery Failed']] as $start => [$chosen, $code, $word, $case]) {
                    $by_hand = t152_order($s, $product, $customers['owner'], $routes[$start]);
                    $by_hand->update_meta_data(Shipped::TRACKING, 't152-by-hand');
                    $by_hand->update_status($chosen);
                    $by_hand->update_meta_data(BostaCarrier::CODE, $code);
                    $by_hand->save();
                    // Staff have looked at it, so the review no longer hides the carrier's word.
                    $by_hand = wc_get_order($by_hand->get_id());
                    $by_hand->delete_meta_data(CarrierStatus::REVIEW);
                    $by_hand->delete_meta_data(CarrierStatus::REVIEW_CODES);
                    $by_hand->save_meta_data();
                    $check($by_hand->has_status($chosen)
                        && esc_html__('Unknown at the moment', 'mizzey-site') === esc_html(\MizzeySite\Theme\AccountOrder\carrier_label($by_hand)),
                        "$locale: $case reads unknown, never $word");
                }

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
                $check(t152_has_price($html, '500.50')
                    && ! str_contains($html, '9,999.99'), "$locale: item and subtotal keep the charged snapshot after catalogue price changed");
                $check(2 === substr_count($html, 'class="mizzey-order__refund"')
                    && str_contains(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'), (wp_date(_x('j M Y', 'account refund date', 'mizzey-site'), strtotime('2026-10-22 12:00:00'))))
                    && t152_has_price($html, '300.35')
                    && str_contains($html, esc_html__('Net paid', 'mizzey-site')), "$locale: each dated refund and net paid");
                foreach ($refunded->get_refunds() as $recorded) {
                    $check(t152_has_price($html, $recorded->get_amount())
                        && str_contains(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'), (wp_date(_x('j M Y', 'account refund date', 'mizzey-site'), $recorded->get_date_created()->getTimestamp()))),
                        "$locale: refund {$recorded->get_id()} has its own recorded amount and date");
                }
                $dom = t152_dom($html);
                $css = file_get_contents(dirname(__DIR__, 3) . '/mizzey-theme/assets/css/account-order.css');
                $check(0 === $dom->query('//*[@class="mizzey-order__refund"]//hr')->length
                    && (bool) preg_match('/\.mizzey-order__refund\s*\{[^}]*border:\s*0\s*;[^}]*padding:\s*0\s*;/s', $css),
                    "$locale: refund row explicitly removes its rule and extra padding (computed layout checked in browser)");
                if ('ar' === $locale) {
                    $prices = $dom->query('//*[@class="mizzey-order__money"]');
                    $digit_only = $prices->length > 0;
                    foreach ($prices as $price) {
                        $isolates = $dom->query('.//*[@dir="ltr"]', $price);
                        $digit_only = $digit_only && ! $price->hasAttribute('dir') && 1 === $isolates->length
                            && 1 === preg_match('/^−?[0-9][0-9,.]*$/u', $isolates->item(0)->textContent)
                            && ! str_contains($isolates->item(0)->textContent, 'ج.م');
                    }
                    $check($digit_only && 2 === $dom->query('//*[@class="mizzey-order__refund"]//span[@dir="ltr" and starts-with(text(),"−")]')->length,
                        'ar: only digits are isolated, with each refund minus inside and currency outside');
                    $GLOBALS['wp']->query_vars = ['view-order' => $refunded->get_id()];
                    wp_dequeue_style('mizzey-account-order');
                    wp_dequeue_script_module('mizzey-theme/account-order');
                    \MizzeySite\Theme\AccountOrder\assets();
                    $check(wp_style_is('mizzey-account-order', 'enqueued')
                        && in_array('mizzey-theme/account-order', wp_script_modules()->get_queue(), true),
                        'ar: canonical view-order query var enqueues CSS and script on the untranslated endpoint');
                }
                $refund = wc_create_refund(['order_id' => $refunded->get_id(), 'amount' => '300.35', 'refund_payment' => false, 'restock_items' => false]);
                if (is_wp_error($refund)) {
                    throw new \RuntimeException($refund->get_error_message());
                }
                $refunded = wc_get_order($refunded->get_id());
                $check($refunded->has_status('refunded') && str_contains(page($refunded), esc_url(InvoiceRoutes::url($refunded)))
                    && t152_has_price(page($refunded), 0), "$locale: full refund keeps invoice and zero net paid");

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
        t152_links($s, $customers['owner'], $check);
        return $ok;
    }
);
