<?php
/**
 * t158: the hosted card payment through both checkouts (specs/073 slice 3, PAY-01 to PAY-06, PAY-14, PAY-16).
 * Written before the gateway. Slice 2 has no registered method, issued attempts, staff warning or confirmation query.
 * Only the provider transport is replaced. No configured key is used.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use Automattic\WooCommerce\Blocks\Package;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;
use Automattic\WooCommerce\StoreApi\Payments\PaymentResult;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Payments\PaymentRecord;
use MizzeySite\Payments\PayTabs\PayTabsCheckout;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Payments\RefundLedger;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';

run(new Scenario('t158-paytabs-gateway', '073 AC-01, AC-02, AC-06, AC-08: hosted card checkout'),
    function (Scenario $s): bool {
        global $wpdb;
        $ok = true;
        $check = static function (bool $condition, string $line) use ($s, &$ok): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $line);
            $ok = $ok && $condition;
        };
        $key = 'T158SK' . wp_generate_password(30, false);
        $profile = (string) wp_rand(100000000, 999999999) . '158';
        $endpoint = 'https://payments.example.invalid';
        $provider = PayTabsProvider::with($profile, $key, $endpoint);
        $configured = false;
        $providers = static function () use (&$configured, $provider): array {
            return $configured ? [$provider] : [];
        };
        $sales = $pages = $queries = $refunds = $output = $paid = [];
        $failure = '';
        $stub = static function ($pre, $args, $url) use ($endpoint, $key, $profile, &$sales, &$pages, &$queries, &$refunds, &$failure) {
            if (! str_starts_with($url, $endpoint . '/')) {
                return new \WP_Error('unexpected_request');
            }
            $body = json_decode($args['body'], true);
            if ('POST' !== $args['method'] || $key !== ($args['headers']['authorization'] ?? '') || (int) $profile !== $body['profile_id']) {
                return new \WP_Error('bad_request', $key);
            }
            $code = 200;
            $ref = 'T158' . wp_generate_password(18, false);
            if ($endpoint . '/payment/query' === $url) {
                $queries[] = $body['tran_ref'];
                $reply = $sales[$body['tran_ref']] ?? [];
            } elseif ($endpoint . '/payment/request' === $url && 'refund' === $body['tran_type']) {
                $refunds[$ref] = $body;
                $reply = array_replace($body, ['tran_ref' => $ref, 'payment_result' => ['response_status' => 'A']]);
            } elseif ($endpoint . '/payment/request' === $url && 'sale' === $body['tran_type']) {
                $cart = $body['cart_id'];
                $pages[] = $body;
                if ('network' === $failure) {
                    return new \WP_Error('http_request_failed', $key);
                }
                if ('duplicate' === $failure || in_array($cart, array_column($sales, 'cart_id'), true)) {
                    $code = 409;
                    $reply = ['code' => 4, 'message' => 'Duplicate Request ' . $key];
                } else {
                    $sales[$ref] = ['tran_ref' => $ref, 'tran_type' => 'Sale', 'cart_id' => $cart,
                        'cart_amount' => $body['cart_amount'], 'cart_currency' => $body['cart_currency'],
                        'payment_result' => ['response_status' => 'P']];
                    $reply = ['tran_ref' => $ref, 'redirect_url' => $endpoint . '/pay/' . $ref, 'trace' => $key];
                    if ('unsafe' === $failure) {
                        $reply['redirect_url'] = 'https://elsewhere.example.invalid/' . $key;
                    }
                }
            } else {
                return new \WP_Error('unexpected_path');
            }
            return ['body' => wp_json_encode($reply), 'response' => ['code' => $code], 'headers' => [], 'cookies' => []];
        };
        $complete = static function ($id) use (&$paid): void {
            $paid[] = $id;
        };
        $before = [get_current_user_id(), $_SERVER, $_GET, $_POST, $GLOBALS['wp_query']->query_vars, apply_filters('wpml_current_language', null)];
        $settings = static fn () => ['enabled' => 'yes'];
        add_filter('pre_option_woocommerce_mizzey_paytabs_settings', $settings);
        add_filter('mizzey_payment_providers', $providers, PHP_INT_MAX);
        add_filter('pre_http_request', $stub, PHP_INT_MAX, 3);
        add_filter('pre_wp_mail', '__return_true');
        add_filter('woocommerce_is_order_received_page', '__return_true');
        add_action('woocommerce_payment_complete', $complete);
        $counters = [];
        $s->on_finish(static function () use ($before, $providers, $settings, $stub, $complete, &$counters): void {
            PaymentGate::$finish = null;
            PaymentGate::releaseAll();
            foreach ($counters as $counter) {
                WindowCounter::forget($counter);
            }
            remove_filter('pre_option_woocommerce_mizzey_paytabs_settings', $settings);
            remove_filter('mizzey_payment_providers', $providers, PHP_INT_MAX);
            remove_filter('pre_http_request', $stub, PHP_INT_MAX);
            remove_filter('pre_wp_mail', '__return_true');
            remove_filter('woocommerce_is_order_received_page', '__return_true');
            remove_action('woocommerce_payment_complete', $complete);
            [$user, $_SERVER, $_GET, $_POST, $GLOBALS['wp_query']->query_vars, $lang] = $before;
            wp_set_current_user($user);
            do_action('wpml_switch_language', $lang);
        });
        // Each visitor gets fresh query and page allowances, so a rerun within the window starts clean.
        $visitor = static function () use (&$counters): void {
            $_SERVER['REMOTE_ADDR'] = '2001:db8:' . dechex(wp_rand(1, 65535)) . ':158::1';
            foreach ([PayTabsCheckout::visitorCounter(), PayTabsCheckout::visitorCounter('page')] as $counter) {
                $counters[] = $counter;
                WindowCounter::forget($counter);
            }
        };
        $visitor();

        WC()->initialize_session();
        WC()->payment_gateways()->init();
        $gateway = WC()->payment_gateways()->payment_gateways()['mizzey_paytabs'] ?? null;
        $block = Package::container()->get(PaymentMethodRegistry::class)->get_registered('mizzey_paytabs');
        $check($gateway instanceof \WC_Payment_Gateway && $block !== null, 'FR-001 classic and block registrations');
        if (! $ok) {
            return false;
        }
        $check(! $gateway->is_available() && ! $block->is_active(), 'FR-002 missing keys hide both methods');
        $notice = static function () use (&$output): string {
            ob_start();
            PayTabsCheckout::keyNotice();
            return $output[] = (string) ob_get_clean();
        };
        wp_set_current_user(0);
        $check('' === $notice(), 'FR-002 no visitor warning');
        foreach (['shop_manager', 'shop_manager', 'customer'] as $i => $role) {
            $login = 't158' . wp_generate_password(15, false);
            $user = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.invalid', 'user_pass' => wp_generate_password(), 'role' => $role]);
            $s->track_user($user);
            wp_set_current_user($user);
            $html = $notice();
            $check('customer' === $role ? '' === $html : 1 === substr_count($html, 'notice-warning') && str_contains($html, 'PayTabs'),
                'FR-002 one warning per manager only, user ' . $i);
            if (0 === $i) {
                $gateway->enabled = 'no';
                $check('' === $notice(), 'FR-002 a disabled method needs no warning');
                $gateway->enabled = 'yes';
                $_POST['_wpnonce'] = 'invalid';
                $check(! PayTabsCheckout::dismiss() && '' !== $notice(), 'FR-002 dismissal requires a valid nonce');
                $_POST['_wpnonce'] = wp_create_nonce('mizzey_paytabs_dismiss');
                PayTabsCheckout::dismiss();
                unset($_POST['_wpnonce']);
                $check('' === $notice(), 'FR-002 dismissal persists for that manager');
            }
            if ('customer' === $role) {
                $_POST['_wpnonce'] = wp_create_nonce('mizzey_paytabs_dismiss');
                $check(! PayTabsCheckout::dismiss() && ! get_user_meta($user, 'mizzey_paytabs_dismiss', true),
                    'FR-002 a user without the capability cannot dismiss the warning');
                unset($_POST['_wpnonce']);
            }
            $configured = true;
            $check('' === $notice(), 'FR-002 no warning with keys');
            $configured = false;
        }
        wp_set_current_user(0);
        $configured = true;
        $check($gateway->is_available() && $block->is_active() && ! $gateway->has_fields && $block->get_payment_method_script_handles(),
            'FR-001 EGP with keys offers Card without fields');
        $currency = static fn () => 'USD';
        add_filter('woocommerce_currency', $currency);
        $check(! $gateway->is_available() && ! $block->is_active(), 'FR-001 other currency hides both methods');
        remove_filter('woocommerce_currency', $currency);

        $check('Card' === $gateway->title, 'FR-001 the Store API can read the gateway title directly');
        $product = $s->simple_product('t158 product', '12.30', null);
        $order = static function () use ($s, $product, &$counters): \WC_Order {
            $o = wc_create_order();
            $s->track_order($o->get_id());
            $counters[] = 'paytabs_order_' . $o->get_id();
            $counters[] = 'paytabs_page_order_' . $o->get_id();
            $o->set_payment_method('mizzey_paytabs');
            $o->set_currency('EGP');
            $o->set_address(['first_name' => 'Nour', 'last_name' => 'Hassan', 'address_1' => 'Fixture street',
                'phone' => '01000000000', 'city' => 'Cairo', 'country' => 'EG', 'email' => 'fixture@example.invalid'], 'billing');
            $o->add_product($product);
            $o->calculate_totals();
            $o->save();
            return $o;
        };
        $start = static function ($o) use ($gateway, &$output): array {
            PaymentGate::releaseAll();
            wc_clear_notices();
            return $output[] = $gateway->process_payment($o->get_id());
        };
        // The open page is older than the reuse window.
        $age = static function (\WC_Order $o): void {
            $fresh = PaymentGate::freshOrder($o->get_id());
            $page = $fresh->get_meta(PayTabsProvider::PAGE);
            $page['at'] = time() - PayTabsProvider::OPEN_PAGE - 1;
            $fresh->update_meta_data(PayTabsProvider::PAGE, $page);
            $fresh->save_meta_data();
        };
        $foreign = $order();
        $foreign->set_currency('USD');
        $foreign->save();
        set_query_var('order-pay', $foreign->get_id());
        $check(! $gateway->is_available() && 'failure' === $start($foreign)['result'] && [] === $pages,
            'FR-001 a non-EGP order cannot request a page even on an EGP store');
        unset($GLOBALS['wp_query']->query_vars['order-pay']);
        $base = untrailingslashit((string) get_option('home'));
        $prefix = substr(hash('sha256', strtolower(wp_parse_url($base, PHP_URL_HOST))), 0, 12);
        foreach (['en' => 'Card', 'ar' => 'بطاقة'] as $lang => $label) {
            do_action('wpml_switch_language', $lang);
            $switched = switch_to_locale('ar' === $lang ? 'ar' : 'en_US');
            unload_textdomain('mizzey-site', true);
            if ('ar' === $lang) {
                load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar');
            }
            // Read before anything calls get_title(), as the Store API does.
            $recorded = $gateway->title;
            $data = $output[] = $block->get_payment_method_data();
            $check($label === $gateway->get_title() && $label === $gateway->title && ['title' => $label, 'description' => $gateway->get_description()] === $data
                && '' !== $data['description'], "FR-001 $lang classic and block words");
            $o = $order();
            // The Store API's own line when it saves the order.
            $o->set_payment_method_title($recorded);
            $o->save();
            $check($label === wc_get_order($o->get_id())->get_payment_method_title(), "FR-001 $lang order records the method in the shopper's language");
            $result = $start($o);
            $body = end($pages);
            $tr = array_key_last($sales);
            $cart = $prefix . '-' . $o->get_id() . '-1';
            $check('ecom' === $body['tran_class'] && $cart === $body['cart_id'] && 'EGP' === $body['cart_currency']
                && '12.30' === $body['cart_amount'] && true === $body['hide_shipping'] && PayTabsProvider::PAGE_MINUTES === $body['paypage_ttl'] && '' !== $body['cart_description']
                && 'Nour Hassan' === $body['customer_details']['name'] && $o->get_billing_email() === $body['customer_details']['email']
                && $o->get_billing_phone() === $body['customer_details']['phone'] && 'Fixture street' === $body['customer_details']['street1'],
                "FR-003 $lang hosted sale and billing");
            $check($base . '/wc-api/mizzey_paytabs' === $body['callback'] && $o->get_checkout_order_received_url() === $body['return']
                && ('ar' === $lang) === str_contains($body['return'], '/ar/'), "FR-003 $lang server path and localised return");
            $fresh = PaymentGate::freshOrder($o->get_id());
            $check($fresh->has_status('pending') && 'success' === $result['result'] && $endpoint . '/pay/' . $tr === $result['redirect']
                && $fresh->get_meta('_mizzey_paytabs_redirect_url') === $result['redirect']
                && [$cart => $tr] === $fresh->get_meta(PayTabsProvider::ATTEMPTS), "AC-01 $lang pending with reference and redirect");
            if ($switched) {
                restore_previous_locale();
            }
        }
        do_action('wpml_switch_language', 'en');
        unload_textdomain('mizzey-site', true);

        $broken = $order();
        foreach (['network', 'unsafe'] as $failure) {
            $result = $start($broken);
            $errors = $output[] = wc_get_notices('error');
            $fresh = PaymentGate::freshOrder($broken->get_id());
            $check(['result' => 'failure'] === $result && $fresh->has_status('pending') && ! PayTabsProvider::attempts($fresh)
                && 1 === count($errors) && 'We could not open the payment page. Please try again.' === $errors[0]['notice'],
                "AC-02 $failure leaves one plain error and no issued page");
        }
        $failure = 'duplicate';
        $age($o);
        $result = $start($o);
        $errors = $output[] = wc_get_notices('error');
        $check('failure' === $result['result'] && 1 === count($errors) && 'We could not open the payment page. Please try again.' === $errors[0]['notice']
            && PaymentGate::freshOrder($o->get_id())->has_status('pending'), 'AC-02 a 409 leaves one plain error and a pending order');
        $failure = '';
        $start($o);
        $latest = array_key_last($sales);
        $third = $prefix . '-' . $o->get_id() . '-3';
        $check($third === end($pages)['cart_id'] && [$cart => $tr, $third => $latest] === PaymentGate::freshOrder($o->get_id())->get_meta(PayTabsProvider::ATTEMPTS),
            'FR-004 retry skips the duplicate and retains each issued page');
        $post = static function (array $answer) use ($provider, $key, &$output): ?int {
            PaymentGate::releaseAll();
            $status = null;
            PaymentGate::$finish = static function ($code, $word, $location) use (&$status, &$output): void {
                $status = $code;
                $output[] = [$word, $location];
            };
            $body = wp_json_encode($answer);
            PaymentGate::handle($provider, 'POST', [], $body, ['signature' => hash_hmac('sha256', $body, $key)]);
            PaymentGate::$finish = null;
            return $status;
        };
        $sales[$tr]['payment_result']['response_status'] = 'A';
        $unknown = array_replace($sales[$tr], ['tran_ref' => 'UNISSUED']);
        $crossed = array_replace($sales[$tr], ['cart_id' => $third]);
        $check(403 === $post($unknown) && 403 === $post($crossed) && ! PaymentRecord::events(PaymentGate::freshOrder($o->get_id())),
            'FR-004 unknown reference and mismatched pair refused');
        $post($unknown);
        $flags = PaymentRecord::attention(PaymentGate::freshOrder($o->get_id()));
        $check(1 === count($flags) && str_contains($flags[0]['message'], 'reference UNISSUED') && str_contains($flags[0]['message'], 'did not record')
            && ! PaymentGate::freshOrder($o->get_id())->is_paid(), 'FR-004 an approval under an unrecorded reference is flagged once for staff, not paid');
        $sales[$latest]['cart_id'] = $cart;
        $sales[$latest]['payment_result']['response_status'] = 'A';
        $check('refused' === PaymentGate::handle($provider, PayTabsProvider::QUERY, ['tran_ref' => $latest], '')
            && ! PaymentRecord::events(PaymentGate::freshOrder($o->get_id())), 'FR-004 query with a mismatched pair refused');
        $queries = [];
        $home = static fn () => 'https://other.example.invalid';
        add_filter('pre_option_home', $home);
        $settled = 403 !== $post($sales[$tr]) && PaymentGate::freshOrder($o->get_id())->is_paid();
        PaymentGate::releaseAll();
        $refunded = $gateway->process_refund($o->get_id(), '1.00');
        $moved = PayTabsProvider::cartId($o, 1);
        remove_filter('pre_option_home', $home);
        $check($cart !== $moved && $settled && true === $refunded && 1 === count($refunds)
            && $cart === current($refunds)['cart_id'] && $tr === current($refunds)['tran_ref'],
            'FR-004 an order made under an old host prefix still settles and refunds by its stored pair');
        $refunds = $queries = [];
        $post($sales[$tr]);
        $post($sales[$tr]);
        $check([$o->get_id()] === $paid && $tr === PaymentGate::freshOrder($o->get_id())->get_transaction_id(),
            'AC-01 earlier approval wins once');
        $visitor();
        $visit = static function ($order, $key = null) use (&$output): void {
            PaymentGate::releaseAll();
            set_query_var('order-received', $order->get_id());
            $_GET = ['key' => $key ?? $order->get_order_key(), 'tranRef' => 'UNISSUED', 'respStatus' => 'A'];
            $_POST = ['respStatus' => 'A'];
            ob_start();
            PayTabsCheckout::confirmation();
            $html = $output[] = (string) ob_get_clean();
            if ('' !== $html) {
                throw new \RuntimeException('FR-006 the confirmation query printed output');
            }
        };
        $check(false !== has_action('template_redirect', [PayTabsCheckout::class, 'confirmation']), 'FR-006 confirmation runs before rendering');
        $waiting = $order();
        $visit($waiting);
        $start($waiting);
        $first = array_key_last($sales);
        $visit($waiting, 'wrong-key');
        $visit($o);
        $check([] === $queries, 'FR-006 no query without reference, for a bad key or after payment');
        $sales[$first]['payment_result']['response_status'] = 'D';
        $visit($waiting);
        $check([$first] === $queries && PaymentGate::freshOrder($waiting->get_id())->has_status('pending'),
            'AC-02 decline overrides browser success and leaves the same order payable');
        $start($waiting);
        $second = array_key_last($sales);
        $sales[$second]['payment_result']['response_status'] = 'A';
        $visit($waiting);
        $visit($waiting);
        $post($sales[$second]);
        $now = PaymentGate::freshOrder($waiting->get_id());
        $check([$first, $second] === $queries && $now->is_paid() && $second === $now->get_transaction_id()
            && [$o->get_id(), $waiting->get_id()] === $paid && 2 === count(PaymentRecord::events($now)),
            'AC-06 query pays once despite refresh and repeated notice');
        $sales[$first]['payment_result']['response_status'] = 'A';
        $post($sales[$first]);
        $post($sales[$first]);
        $check(1 === count($refunds) && $first === current($refunds)['tran_ref'] && $sales[$first]['cart_id'] === current($refunds)['cart_id']
            && RefundLedger::madeHere(PaymentGate::freshOrder($waiting->get_id()), array_key_first($refunds)),
            'FR-004 late earlier approval refunded once against its own sale');

        $visitor();
        $open = $order();
        $sent = count($pages);
        $first = $start($open);
        $again = $start($open);
        $check('success' === $again['result'] && $first['redirect'] === $again['redirect'] && $sent + 1 === count($pages)
            && 1 === count(PayTabsProvider::attempts(PaymentGate::freshOrder($open->get_id()))), 'FR-004 Place Order again reuses the open page');
        $open->add_product($product);
        $open->calculate_totals();
        $open->save();
        $changed = $start($open);
        $check($first['redirect'] !== $changed['redirect'] && $sent + 2 === count($pages) && '24.60' === end($pages)['cart_amount'],
            'FR-004 a changed total asks for a new page');
        $age($open);
        $check($changed['redirect'] !== $start($open)['redirect'] && $sent + 3 === count($pages), 'FR-004 an old open page is not reused');

        // Paying the Arabic order above left this process in Arabic (its emails); the sentences below are read in English.
        do_action('wpml_switch_language', 'en');
        switch_to_locale('en_US');
        unload_textdomain('mizzey-site', true);
        $visitor();
        $sent = count($pages);
        $limited = $order();
        $results = [];
        for ($i = 0; $i < 6; ++$i) {
            if ($i > 0) {
                $age($limited);
            }
            $results[] = $start($limited)['result'];
        }
        $errors = $output[] = wc_get_notices('error');
        $tooMany = 'Too many payment attempts. Please wait a few minutes and try again.';
        $check(['success', 'success', 'success', 'success', 'success', 'failure'] === $results && $sent + 5 === count($pages)
            && 1 === count($errors) && $tooMany === $errors[0]['notice'], 'FR-004 five new pages per order in the window, then one plain message');
        $results = [];
        for ($i = 0; $i < 6; ++$i) {
            $results[] = $start($order())['result'];
        }
        $errors = wc_get_notices('error');
        $check(['success', 'success', 'success', 'success', 'success', 'failure'] === $results && $sent + 10 === count($pages)
            && 1 === count($errors) && $tooMany === $errors[0]['notice'], 'FR-004 ten new pages per visitor in the window');
        $visitor();
        $capped = $order();
        $capped->update_meta_data('_mizzey_paytabs_attempt', PayTabsProvider::MAX_ATTEMPTS);
        $capped->save();
        $check('success' === $start($order())['result'] && 'failure' === $start($capped)['result'] && $sent + 11 === count($pages)
            && PayTabsProvider::MAX_ATTEMPTS === (int) PaymentGate::freshOrder($capped->get_id())->get_meta('_mizzey_paytabs_attempt'),
            'FR-004 another visitor has its own allowance; no attempt past the cap');

        $visitor();
        $multi = $order();
        $start($multi);
        $one = array_key_last($sales);
        $age($multi);
        $start($multi);
        $two = array_key_last($sales);
        $sales[$one]['payment_result']['response_status'] = 'A';
        $queries = [];
        $visit($multi);
        $visit($multi);
        $now = PaymentGate::freshOrder($multi->get_id());
        $check([$two, $one] === $queries && $now->is_paid() && $one === $now->get_transaction_id(),
            'FR-006 the confirmation asks about each open page, newest first, until one settles the order');
        $three = $order();
        $refs = [];
        for ($i = 0; $i < 3; ++$i) {
            if ($i > 0) {
                $age($three);
            }
            $start($three);
            $refs[] = array_key_last($sales);
        }
        $queries = [];
        $visit($three);
        $visit($three);
        $check([$refs[2], $refs[1], $refs[0], $refs[2], $refs[1]] === $queries, 'FR-006 each question counts against the per-order limit');

        $failure = 'network';
        $api = $order();
        $context = new PaymentContext();
        $context->set_order($api);
        $context->set_payment_method('mizzey_paytabs');
        $context->set_payment_data([]);
        $paymentResult = new PaymentResult();
        PaymentGate::releaseAll();
        wc_clear_notices();
        $said = null;
        try {
            do_action_ref_array('woocommerce_rest_checkout_process_payment_with_context', [$context, &$paymentResult]);
        } catch (RouteException $e) {
            $said = [$e->getErrorCode(), $e->getMessage(), $e->getCode()];
        }
        $failure = '';
        $output[] = $said;
        $check(['woocommerce_rest_payment_error', 'We could not open the payment page. Please try again.', 400] === $said
            && PaymentGate::freshOrder($api->get_id())->has_status('pending'), 'AC-02 the Store API answers a failed page request with the one plain error');

        $visitor();
        $windowStart = time();
        $beforeQueries = count($queries);
        for ($i = 0; $i < 5; ++$i) {
            $limited = $order();
            $start($limited);
            for ($j = 0; $j < 6; ++$j) {
                $visit($limited);
            }
            $check(count($queries) - $beforeQueries === min(20, 5 * ($i + 1)), 'FR-006 five per order and twenty per visitor, order ' . ($i + 1));
        }
        $end = WindowCounter::read(PayTabsCheckout::visitorCounter(), time(), 0)['until'];
        $check($end >= $windowStart + 600 && $end <= time() + 600, 'FR-006 ten-minute visitor window');
        $visitor();
        $visit($limited);
        $check(count($queries) - $beforeQueries === 21, 'FR-006 a different visitor has a separate allowance');
        ob_start();
        $gateway->payment_fields();
        PaymentRecord::panel($now);
        $output[] = (string) ob_get_clean();
        $logs = '';
        foreach (glob(trailingslashit(WC_LOG_DIR) . PaymentGate::LOG_SOURCE . '*') ?: [] as $file) {
            $logs .= file_get_contents($file);
        }
        $check(str_contains($logs, 'unknown_attempt (order ' . $o->get_id() . ')'), 'FR-004 unknown attempt logged');
        foreach ([$key, $profile] as $secret) {
            $like = '%' . $wpdb->esc_like($secret) . '%';
            $hits = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", $like))
                + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_value LIKE %s", $like))
                + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like))
                + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_content LIKE %s", $like));
            $check(0 === $hits && ! str_contains($logs . wp_json_encode($output), $secret),
                'AC-08 no credential in options, meta, notes, payment logs, notices or output');
        }
        return $ok;
    }
);
