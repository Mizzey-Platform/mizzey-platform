<?php
/**
 * t153, specs/069 slice 6: ACCT-04, FR-009, FR-010, FR-012.
 * In-process assertions plus real browser requests against the disposable local site.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Account\AddressBook;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Security\WindowCounter;
use function MizzeySite\Theme\AccountAddresses\book;
use function MizzeySite\Theme\AccountAddresses\confirmation;
use MizzeySite\Account\AddressForm;
use function MizzeySite\Theme\AccountAddresses\address_form;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

run(new Scenario('t153-account-addresses', 'ACCT-04: the address book and in-place forms'), function (Scenario $s): bool {
    $ok = true;
    $check = static function (bool $pass, string $message) use (&$ok, $s): void {
        $s->note(($pass ? 'PASS  ' : 'FAIL  ') . $message);
        $ok = $ok && $pass;
    };
    foreach (['icons', 'components', 'account', 'order-status', 'mini-cart', 'account-hub', 'account-addresses', 'account-order'] as $part) {
        require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
    }
    $previous = get_current_user_id();
    $s->on_finish(static function () use ($previous): void { wp_set_current_user($previous); });
    // The carrier cache is the external boundary; every PHP and HTTP reader sees the same offline fixture.
    $oldZoning = get_transient('bosta_zoning');
    set_transient('bosta_zoning', require __DIR__ . '/fixtures/t153-zoning.php', HOUR_IN_SECONDS);
    // WooCommerce keeps the governorates it read for the rest of the request: read them again from the fixture.
    WC()->countries->load_country_states();
    // The store's own address list is what the form reads (SHIP-08): the same fixture.
    (require __DIR__ . '/fixtures/address-directory.php')($s);
    $s->on_finish(static function () use ($oldZoning): void {
        if (false === $oldZoning) { delete_transient('bosta_zoning'); }
        else { set_transient('bosta_zoning', $oldZoning, HOUR_IN_SECONDS); }
        WC()->countries->load_country_states();
    });
    $users = [];
    $password = wp_generate_password(24, false);
    foreach (['owner', 'other', 'limit'] as $who) {
        $id = wp_insert_user(['user_login' => 't153-' . $who . '-' . wp_rand(), 'user_pass' => $password, 'role' => 'customer']);
        if (is_wp_error($id)) {
            throw new \RuntimeException($id->get_error_message());
        }
        $users[$who] = $id;
        $s->track_user($id);
        $s->on_finish(static fn () => WindowCounter::forget('address_user_' . $id));
    }
    $address = ['first_name' => 'Nour', 'last_name' => 'Hassan', 'phone' => '01001234567', 'state' => 'EG-01',
        'city' => 'Cairo', 'district' => 'Nasr City', 'place' => 'apartment', 'address_1' => 'Street 14',
        'building' => '3', 'floor' => '5', 'apartment' => '8', 'landmark' => 'Opposite the post office'];
    $checkoutParts = static function (int $id): array {
        $customer = new \WC_Customer($id);
        $parts = [];
        foreach (['billing', 'shipping'] as $type) {
            foreach (EgyptianAddress::FIELDS as $field) { $parts[$type][$field] = $customer->get_meta('_wc_' . $type . '/' . $field); }
        }
        return $parts;
    };
    wp_set_current_user($users['owner']);
    $emptyForm = address_form(['view' => 'add', 'id' => '', 'address' => []]);
    $check(str_contains($emptyForm, 'name="use_default" value="1" checked'), 'empty book offers a checked default box');
    $notDefault = AddressBook::add($users['owner'], ['use_default' => ''] + $address);
    $check(is_string($notDefault) && ! AddressBook::all($users['owner'])[0]['default']
        && '' === (new \WC_Customer($users['owner']))->get_shipping_city(), 'unticking the first address leaves no default or checkout copy');
    AddressBook::makeDefault($users['owner'], (string) $notDefault);
    $wooBefore = (new \WC_Customer($users['owner']))->get_data();
    $untickParts = $checkoutParts($users['owner']);
    AddressBook::edit($users['owner'], (string) $notDefault, ['use_default' => '', 'city' => 'Changed'] + $address);
    $wooAfter = (new \WC_Customer($users['owner']))->get_data();
    $check(! AddressBook::all($users['owner'])[0]['default'] && $wooBefore['billing'] === $wooAfter['billing']
        && $wooBefore['shipping'] === $wooAfter['shipping'] && $untickParts === $checkoutParts($users['owner']), 'unticking the current default leaves both WooCommerce copies unchanged');
    AddressBook::delete($users['owner'], (string) $notDefault);
    $ids = [];
    foreach (['First', 'Second', 'Third'] as $name) {
        $id = AddressBook::add($users['owner'], ['first_name' => $name] + $address);
        if (! is_string($id)) {
            throw new \RuntimeException('t153 address fixture refused.');
        }
        $ids[] = $id;
    }
    wp_set_current_user($users['owner']);
    AddressBook::makeDefault($users['owner'], $ids[2]);
    $html = book();
    preg_match_all('/data-address-id="([a-z0-9]+)"/', $html, $matches);
    $check([$ids[2], $ids[0], $ids[1]] === $matches[1], 'default first; the others retain insertion order');
    $check('Third' === (new \WC_Customer($users['owner']))->get_shipping_first_name(), 'making default copies the chosen address');
    $beforeParts = $checkoutParts($users['owner']);
    $before = (new \WC_Customer($users['owner']))->get_data();
    AddressBook::delete($users['owner'], $ids[2]);
    $after = (new \WC_Customer($users['owner']))->get_data();
    $check([] === array_filter(AddressBook::all($users['owner']), static fn ($a) => $a['default'])
        && $before['billing'] === $after['billing'] && $before['shipping'] === $after['shipping']
        && $beforeParts === $checkoutParts($users['owner']),
        'FR-010 deleting the default leaves none and both WooCommerce copies unchanged');
    AddressBook::makeDefault($users['owner'], $ids[1]);
    AddressBook::delete($users['owner'], $ids[0]);
    $check(true === AddressBook::all($users['owner'])[0]['default'], 'deleting another address keeps the default');
    $check(is_wp_error(AddressBook::delete($users['other'], $ids[1]))
        && is_wp_error(AddressBook::edit($users['other'], $ids[1], $address))
        && is_wp_error(AddressBook::makeDefault($users['other'], $ids[1])), 'foreign ids cannot edit, delete or become default');
    $stored = AddressBook::all($users['owner']);
    $stored[0]['first_name'] = '<img src=x onerror=alert(1)>';
    $stored[0]['landmark'] = '<script>alert(1)</script>';
    $stored[0]['address_1'] = '<svg onload=alert(1)>';
    update_user_meta($users['owner'], AddressBook::META, $stored);
    $html = book();
    $check(str_contains($html, '&lt;img') && str_contains($html, '&lt;script&gt;')
        && str_contains($html, '&lt;svg') && ! str_contains($html, '<svg onload=')
        && ! str_contains($html, '<script>alert') && str_contains($html, '<ul'), 'stored hostile values are text in a real list');
    update_user_meta($users['owner'], AddressBook::META, [['id' => $ids[1], 'first_name' => 'Old record']]);
    set_error_handler(static function (int $severity, string $message): never { throw new \RuntimeException($message); });
    try {
        $check(str_contains(book(), 'Old record') && str_contains(\MizzeySite\Theme\AccountHub\address_tile($users['owner']), 'No default address yet.'),
            'old records with missing keys render as empty parts without warnings');
    } finally {
        restore_error_handler();
        update_user_meta($users['owner'], AddressBook::META, $stored);
    }
    $nonce = wp_create_nonce('wp_rest');
    $valid = ['mizzey_address_action' => 'add', '_wpnonce' => $nonce] + $address;
    $before = AddressBook::all($users['owner']);
    $check(is_wp_error(AddressForm::change(['_wpnonce' => 'invalid'] + $valid)) && $before === AddressBook::all($users['owner']), 'missing intent cannot write');
    $oldOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
    $_SERVER['HTTP_ORIGIN'] = 'https://foreign.example';
    try {
        $check(is_wp_error(AddressForm::change($valid)) && $before === AddressBook::all($users['owner']), 'a cross-origin POST cannot write');
    } finally {
        if (null === $oldOrigin) { unset($_SERVER['HTTP_ORIGIN']); } else { $_SERVER['HTTP_ORIGIN'] = $oldOrigin; }
    }
    $invalid = AddressForm::change(['phone' => '', 'state' => '', 'address_1' => ''] + $valid);
    $fields = is_wp_error($invalid) ? $invalid->get_error_data()['fields'] ?? [] : [];
    $check(isset($fields['phone'], $fields['state'], $fields['address_1']) && $before === AddressBook::all($users['owner']), 'all field errors answer together without a partial write');
    // The owner's ruling of 14 December 2026: the one normaliser (CustomerKey::phone) on this write too.
    foreach (['+2001016999700', '+20 10 1699 9700', '0020 10 1699 9700', '10 1699 9700'] as $spelling) {
        $cleaned = AddressBook::clean(['phone' => $spelling] + $address);
        $check(is_array($cleaned) && '01016999700' === $cleaned['phone'], "phone ruling: $spelling is kept as 01016999700");
    }
    $wrongPhone = AddressBook::clean(['phone' => '13 1699 9700'] + $address);
    $check(is_wp_error($wrongPhone) && isset($wrongPhone->get_error_data()['fields']['phone']), 'phone ruling: a number that is not an Egyptian mobile is refused');
    $typed = ['first_name' => '<b>Still typed</b>', 'phone' => '', 'state' => '', 'address_1' => ''] + $address;
    $form = address_form(['view' => 'add', 'id' => '', 'values' => $typed, 'errors' => $fields]);
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $form);
    $xpath = new \DOMXPath($dom);
    $check(str_contains($form, '&lt;b&gt;Still typed&lt;/b&gt;') && 1 === substr_count($form, ' autofocus')
        && count($fields) === $xpath->query('//*[@role="alert" and not(@hidden)]')->length
        && count($fields) === $xpath->query('//*[@aria-invalid="true"]')->length,
        'rejected text stays escaped; every visible alert belongs to one invalid field, with no summary');
    $check('Enter the 10 digits after +20.' === ($fields['phone'] ?? '') && 'Choose a governorate.' === ($fields['state'] ?? '')
        && 'Enter the street, building number and floor.' === ($fields['address_1'] ?? ''), 'REST validation uses the board field sentences and keeps its fields data');
    $reversed = address_form(['view' => 'add', 'id' => '', 'values' => $typed, 'errors' => array_reverse($fields, true)]);
    $check((bool) preg_match('/name="phone"[^>]*autofocus/', $reversed), 'no-script autofocus follows page order, not error insertion order');
    $foreignId = AddressBook::add($users['other'], ['first_name' => 'FOREIGN BOOK'] + $address);
    if (! is_string($foreignId)) { throw new \RuntimeException('t153 foreign fixture refused.'); }
    $check(is_wp_error(AddressForm::change(['mizzey_address_action' => 'delete', 'address_id' => $foreignId] + $valid)), 'the form adapter refuses another customer id');
    wp_set_current_user(0);
    $check(is_wp_error(AddressForm::change($valid)), 'signed-out form writes are refused');
    wp_set_current_user($users['owner']);
    // At the boundary, all entry points share one fixed window, including refresh and REST writes.
    wp_set_current_user($users['limit']);
    $limitNonce = wp_create_nonce('wp_rest');
    $limitId = AddressBook::add($users['limit'], ['use_default' => ''] + $address);
    $firstWindow = WindowCounter::read('address_user_' . $users['limit'], time(), 900);
    $check(1 === $firstWindow['count'] && abs($firstWindow['until'] - time() - 900) <= 1, 'the first write opens a 15-minute window');
    $until = time() + 600;
    WindowCounter::write('address_user_' . $users['limit'], 1, $until);
    $accepted = true;
    for ($i = 2; $i <= 30; $i++) {
        $write = match ($i % 3) {
            0 => AddressForm::change(['mizzey_address_action' => 'edit', 'address_id' => $limitId, '_wpnonce' => $limitNonce] + $address),
            1 => AddressForm::change(['mizzey_address_action' => 'default', 'address_id' => $limitId, '_wpnonce' => $limitNonce]),
            2 => AddressForm::change(['mizzey_address_action' => 'edit', 'address_id' => $limitId, '_wpnonce' => $limitNonce, 'mizzey_address_refresh' => '1'] + $address),
        };
        $accepted = $accepted && ! is_wp_error($write);
    }
    $check(AddressBook::all($users['limit'])[0]['default'] && 'Cairo' === (new \WC_Customer($users['limit']))->get_shipping_city(), 'the default form action sets the chosen default and its checkout copy');
    $limitBefore = AddressBook::all($users['limit']);
    $refused = [];
    foreach (['add', 'edit', 'delete', 'default'] as $action) {
        $refused[] = AddressForm::change(['mizzey_address_action' => $action, 'address_id' => $limitId, '_wpnonce' => $limitNonce] + $address);
    }
    $refused[] = AddressForm::change(['mizzey_address_action' => 'edit', 'address_id' => $limitId, '_wpnonce' => $limitNonce, 'mizzey_address_refresh' => '1'] + $address);
    foreach ([['POST', '/account/addresses'], ['PUT', '/account/addresses/' . $limitId], ['DELETE', '/account/addresses/' . $limitId], ['POST', '/account/addresses/' . $limitId . '/default']] as [$method, $route]) {
        $request = new \WP_REST_Request($method, '/mizzey/v1' . $route);
        $request->set_body_params($address);
        $rest = rest_do_request($request);
        $check(429 === $rest->get_status() && 'mizzey_address_limit' === $rest->get_data()['code'], $method . ' ' . $route . ' cannot bypass the shared limit');
    }
    $check($accepted && 5 === count(array_filter($refused, static fn ($r) => is_wp_error($r)
        && 429 === $r->get_error_data()['status'] && 'Too many changes in a short time. Please wait a few minutes and try again.' === $r->get_error_message()))
        && $limitBefore === AddressBook::all($users['limit']), 'write 31 refuses add/edit/delete/default/refresh with one shared 429 and no write');
    $check(['count' => 30, 'until' => $until] === WindowCounter::read('address_user_' . $users['limit'], time(), 900), 'refused writes neither raise the count nor extend its window');
    WindowCounter::write('address_user_' . $users['limit'], 30, time() - 1);
    $check(true === AddressBook::edit($users['limit'], (string) $limitId, $address)
        && 1 === WindowCounter::read('address_user_' . $users['limit'], time(), 900)['count'], 'an expired fixed window permits the next write');
    WindowCounter::forget('address_user_' . $users['limit']);
    global $wpdb;
    $check(null === $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", WindowCounter::PREFIX . 'address_user_' . $users['limit'])), 'the test removes its counter row');
    wp_set_current_user($users['owner']);
    $order = wc_create_order(['customer_id' => $users['owner']]);
    $order->set_address(['country' => 'EG'] + $address, 'billing');
    $order->update_meta_data('_wc_billing/' . EgyptianAddress::DISTRICT, 'Nasr City');
    $order->save();
    $s->track_order($order->get_id());
    foreach (['en_US' => ['Edit', 'Delete this address?', 'You won’t have a default address until you choose one.'],
        'ar' => ['تعديل', 'حذف هذا العنوان؟', 'لن يكون لديك عنوان افتراضي إلى أن تختار واحداً.']] as $locale => $words) {
        $switched = switch_to_locale($locale);
        $language = static fn (): string => 'ar' === $locale ? 'ar' : 'en';
        add_filter('wpml_current_language', $language, 999);
        unload_textdomain('mizzey-site', true);
        if ('ar' === $locale) {
            $check(load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar'), 'Arabic catalogue loads');
        }
        try {
            $rendered = book() . confirmation($stored[0]);
            $check(count(array_filter($words, static fn ($word) => str_contains($rendered, $word))) === count($words), $locale . ' board words');
            $check(str_contains($rendered, 'ar' === $locale ? 'مدينة نصر' : 'Nasr City'), $locale . ' book maps carrier names');
            $summary = \MizzeySite\Theme\AccountHub\address_summary($address);
            $check('ar' === $locale ? str_contains($summary, 'مدينة نصر') && str_contains($summary, 'القاهرة') && ! str_contains($summary, 'Nasr City')
                : str_contains($summary, 'Nasr City') && str_contains($summary, 'Cairo'), $locale . ' hub maps carrier names for display without changing values');
            // An address written as its district alone names it once, in either language (specs/071 FR-024).
            // The same on the card, the Overview and the order's page. The order is changed in memory only.
            $kept = [$order->get_billing_address_1(), 'Nasr City'];
            $drawn = static function (string $street, string $district) use ($address, $order): array {
                $order->set_billing_address_1($street);
                $order->update_meta_data('_wc_billing/' . EgyptianAddress::DISTRICT, $district);
                $at = ['address_1' => $street, 'district' => $district] + $address;
                return array_map('wp_strip_all_tags', ['card' => \MizzeySite\Theme\AccountAddresses\address_text($at),
                    'Overview' => \MizzeySite\Theme\AccountHub\address_summary($at), 'order page' => \MizzeySite\Theme\AccountOrder\address($order)]);
            };
            foreach (['Nasr City', 'nasr  city', 'مدينة نصر'] as $street) {
                foreach ($drawn($street, 'Nasr City') as $where => $once) {
                    $check(1 === preg_match_all('/nasr\s+city|مدينة نصر/iu', $once), "{$locale} {$where} names the area once: {$street}");
                }
            }
            // An area typed by hand has no name in the list; a street line that says nothing never stands for it.
            foreach (['', '-', '12 Abbas St'] as $street) {
                foreach ($drawn($street, 'Dar Masr') as $where => $typed) {
                    $check(1 === substr_count($typed, 'Dar Masr'), "{$locale} {$where} keeps a typed area: '{$street}'");
                }
            }
            $order->set_billing_address_1($kept[0]);
            $order->update_meta_data('_wc_billing/' . EgyptianAddress::DISTRICT, $kept[1]);
            $orderAddress = \MizzeySite\Theme\AccountOrder\address($order);
            $check('ar' === $locale ? str_contains($orderAddress, 'مدينة نصر') && str_contains($orderAddress, 'القاهرة') && ! str_contains($orderAddress, 'Nasr City')
                : str_contains($orderAddress, 'Nasr City') && str_contains($orderAddress, 'Cairo'), $locale . ' order address maps carrier names without rewriting its snapshot');
            $check('Cairo' === $order->get_billing_city() && 'Nasr City' === $order->get_meta('_wc_billing/' . EgyptianAddress::DISTRICT), 'order courier identities remain stored');
            $check('Cairo' === AddressBook::all($users['owner'])[0]['city'] && 'Nasr City' === AddressBook::all($users['owner'])[0]['district'], 'carrier English identities remain stored');
            if ('ar' === $locale) {
                $empty = AddressBook::add($users['owner'], []);
                $translated = is_wp_error($empty) ? $empty->get_error_data()['fields'] ?? [] : [];
                // An empty phone reads the closed design's phone sentence (PhoneWords::digits, D-45).
                $check('أدخل الأرقام العشرة بعد ⁦+20⁩.' === ($translated['phone'] ?? '') && 'اختر محافظة.' === ($translated['state'] ?? '')
                    && 'أدخل الشارع ورقم المبنى والطابق.' === ($translated['address_1'] ?? '') && 11 === count($translated), 'Arabic names every missing required field in the same REST data shape');
                WindowCounter::write('address_user_' . $users['limit'], 30, time() + 600);
                $limited = AddressBook::delete($users['limit'], (string) $limitId);
                $check(is_wp_error($limited) && 'تغييرات كثيرة في وقت قصير. يرجى الانتظار بضع دقائق ثم المحاولة مرة أخرى.' === $limited->get_error_message(), 'the shared write-limit notice is Arabic');
            }
        } finally {
            remove_filter('wpml_current_language', $language, 999);
            unload_textdomain('mizzey-site', true);
            if ($switched) { restore_previous_locale(); }
        }
    }
    // WPML also serves the English endpoint slug under /ar/: the Arabic page reached that way is still titled
    // "العناوين" in the tab and in its heading, as under its own Arabic slug.
    $reader = wp_insert_user(['user_login' => 't153-title-' . wp_rand(), 'user_pass' => $password, 'role' => 'customer']);
    if (is_wp_error($reader)) { throw new \RuntimeException('t153 title customer refused.'); }
    $s->track_user($reader);
    $arabic = wp_remote_get(home_url('/ar/my-account/edit-address/'), ['timeout' => 60, 'redirection' => 0,
        'cookies' => [LOGGED_IN_COOKIE => wp_generate_auth_cookie($reader, time() + HOUR_IN_SECONDS, 'logged_in')]]);
    $arabicBody = (string) wp_remote_retrieve_body($arabic);
    storefront_refuse_shell(home_url('/ar/my-account/edit-address/'), (int) wp_remote_retrieve_response_code($arabic), $arabicBody);
    preg_match('#<title>([^<]*)</title>#', $arabicBody, $tab);
    $check(200 === (int) wp_remote_retrieve_response_code($arabic) && str_starts_with(html_entity_decode((string) ($tab[1] ?? ''), ENT_QUOTES), 'العناوين')
        && 1 === preg_match('#<h1[^>]*>\s*العناوين\s*</h1>#u', $arabicBody), 'Arabic Addresses under the English slug: the tab and the heading say العناوين (' . ($tab[1] ?? 'no title') . ')');
    // Authenticating fixtures use core session cookies; the browser tests the address requests, not the sign-in flow.
    $plan = ['entries' => [], 'address' => ['address_1' => str_repeat('Al Nakheel Street ', 9)] + $address, 'foreignId' => $foreignId];
    foreach (['chromium', 'webkit'] as $engine) {
        foreach (['en', 'ar'] as $lang) {
            foreach ([360, 390, 1440, 1920, 0] as $width) {
                $id = wp_insert_user(['user_login' => 't153-browser-' . wp_rand(), 'user_pass' => $password, 'role' => 'customer']);
                if (is_wp_error($id)) { throw new \RuntimeException('t153 browser customer refused.'); }
                $s->track_user($id);
                $s->on_finish(static fn () => WindowCounter::forget('address_user_' . $id));
                $added = AddressBook::add($id, ['city' => 'Old free text city', 'use_default' => '1'] + $address);
                if (! is_string($added)) { throw new \RuntimeException('t153 browser fixture refused.'); }
                $current = (string) apply_filters('wpml_current_language', null);
                do_action('wpml_switch_language', $lang);
                $plan['entries'][] = ['url' => wc_get_account_endpoint_url('edit-address'), 'lang' => $lang, 'engine' => $engine, 'width' => $width,
                    'cookies' => [['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($id, time() + HOUR_IN_SECONDS, 'logged_in'),
                        'url' => home_url('/'), 'httpOnly' => true, 'sameSite' => 'Lax']]];
                do_action('wpml_switch_language', $current);
            }
        }
    }
    $file = wp_tempnam('t153-plan');
    file_put_contents($file, wp_json_encode($plan)); // phpcs:ignore WordPress.WP.AlternativeFunctions
    $output = [];
    $code = 0;
    exec('node ' . escapeshellarg(dirname(__DIR__) . '/browser/account-addresses.cjs') . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);
    wp_delete_file($file);
    $result = json_decode((string) end($output), true);
    $check(0 === $code && true === ($result['ok'] ?? false), 'browser: ' . wp_json_encode($result ?? $output));
    return $ok;
});
