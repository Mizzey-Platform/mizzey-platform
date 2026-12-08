<?php
/**
 * t156, specs/069 slice 8: FR-013 (the header's account menu) and FR-014 (the Wishlist inside My Account), in English
 * and Arabic. Real customers on the disposable database, real requests to the rig, and the browser script
 * account-menu.cjs in Chromium and WebKit with touch. Not staging acceptance.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\I18n\LanguageSetup;
use MizzeySite\Wishlist\Wishlist;
use function MizzeySite\Theme\AccountHub\sections;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** Run the browser script on a plan, in one engine. @return array<string,mixed> */
function t156_browser(array $plan): array
{
    $file = wp_tempnam('t156-plan');
    file_put_contents($file, wp_json_encode($plan)); // phpcs:ignore WordPress.WP.AlternativeFunctions
    $out  = [];
    $code = 0;
    exec('node ' . escapeshellarg(dirname(__DIR__) . '/browser/account-menu.cjs') . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
    wp_delete_file($file);
    $json = json_decode((string) end($out), true);
    return is_array($json) ? $json : ['error' => implode("\n", array_slice($out, -20))];
}

/** A request to the rig as a customer (0: a guest), never following a redirect; $guard false only for the bare sign-out. @return array{code:int,body:string,location:string} */
function t156_get(string $url, int $user = 0, string $guestList = '', bool $guard = true): array
{
    // One session per customer, as a browser keeps it: a nonce is bound to its session's token, so a cookie made afresh
    // for each request (a new session each time) would refuse the nonce a page printed in another.
    static $sessions = [];
    $cookies = [];
    if ($user > 0) {
        $sessions[$user] ??= wp_generate_auth_cookie($user, time() + HOUR_IN_SECONDS, 'logged_in');
        $cookies[LOGGED_IN_COOKIE] = $sessions[$user];
    }
    if ('' !== $guestList) {
        $cookies[Wishlist::COOKIE] = $guestList;
    }
    $answer = wp_remote_get($url, ['timeout' => 60, 'redirection' => 0, 'cookies' => $cookies]);
    // The sign-out address without its nonce answers WordPress's own "are you sure" page (403) on purpose.
    if ($guard) {
        storefront_refuse_shell($url, (int) wp_remote_retrieve_response_code($answer), (string) wp_remote_retrieve_body($answer));
    }
    return [
        'code'     => (int) wp_remote_retrieve_response_code($answer),
        'body'     => (string) wp_remote_retrieve_body($answer),
        'location' => (string) wp_remote_retrieve_header($answer, 'location'),
    ];
}

/** The header's account menu as printed: its title, then each item's words, address and current mark. */
function t156_menu(string $page): ?array
{
    if (1 !== preg_match('#<ul\b[^>]*\bid="mizzey-header-account-menu"[^>]*>(.*?)</ul>#s', $page, $list)) {
        return null;
    }
    preg_match('#mizzey-header__account-title[^>]*>(.*?)</#s', $list[1], $title);
    preg_match_all('#<a\b([^>]*)>(.*?)</a>#s', $list[1], $links, PREG_SET_ORDER);
    $items = [];
    foreach ($links as $link) {
        preg_match('#href="([^"]*)"#', $link[1], $href);
        $items[] = [
            'words'   => trim(html_entity_decode(wp_strip_all_tags($link[2]), ENT_QUOTES)),
            'href'    => html_entity_decode((string) ($href[1] ?? ''), ENT_QUOTES),
            'current' => str_contains($link[1], 'aria-current="page"'),
        ];
    }
    return ['title' => trim(html_entity_decode(wp_strip_all_tags((string) ($title[1] ?? '')), ENT_QUOTES)), 'items' => $items, 'button' => 1 === preg_match('#<button\b(?=[^>]*\bmizzey-header__account\b)(?=[^>]*\bpopovertarget="mizzey-header-account-menu")(?=[^>]*\baria-expanded="false")[^>]*>#', $page)];
}

run(
    new Scenario('t156-account-menu-wishlist', '069 slice 8: the header account menu (FR-013) and the Wishlist inside My Account (FR-014), in English and Arabic'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'account-hub'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        // The endpoint's Arabic slug and the rewrite rules, the way a release makes them (`wp mizzey languages provision`).
        $endpoints = LanguageSetup::endpoints();
        flush_rewrite_rules(false);
        $check(! in_array('wishlist', $endpoints['missing'], true) && 'wishlist-ar' === ($endpoints['made']['wishlist'] ?? $endpoints['kept']['wishlist'] ?? ''), 'FR-014 the wishlist endpoint has its Arabic slug through WPML, as the other endpoints');
        $check('wishlist' === (WC()->query->get_query_vars()['wishlist'] ?? ''), 'FR-014 wishlist is a WooCommerce account endpoint');

        $products = [];
        foreach (['owner', 'other', 'guest'] as $name) {
            $products[$name] = $s->simple_product('t156 ' . $name . ' item ' . wp_generate_password(6, false), '120.00', null);
        }
        $customers = [];
        foreach (['owner' => 'Nour', 'other' => 'Salma', 'nameless' => ''] as $name => $first) {
            $login = 't156-' . $name . '-' . strtolower(wp_generate_password(8, false));
            $id = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.invalid', 'display_name' => $login,
                'user_pass' => wp_generate_password(24), 'role' => 'customer', 'first_name' => $first]);
            if (is_wp_error($id) || $id <= 1) {
                throw new \RuntimeException('Could not create a t156 customer fixture.');
            }
            $s->track_user($id);
            $customers[$name] = $id;
        }
        update_user_meta($customers['owner'], Wishlist::META, [$products['owner']->get_id()]);
        update_user_meta($customers['other'], Wishlist::META, [$products['other']->get_id()]);
        // The guest's temporary list as GuestCookie signs it (a list, an expiry, their signature).
        $sign      = new \ReflectionMethod(Wishlist::guest(), 'sign');
        $expires   = (string) (time() + DAY_IN_SECONDS);
        $listed    = (string) $products['guest']->get_id();
        $guestList = $listed . '|' . $expires . '|' . $sign->invoke(Wishlist::guest(), $listed, $expires);

        // The storefront Wishlist page holds the list block in its content (the site's content puts it there; the
        // disposable database keeps the placeholder text), in both languages, for this run only.
        $saved = get_page_by_path('wishlist');
        foreach (array_unique([$saved->ID, (int) apply_filters('wpml_object_id', $saved->ID, 'page', false, 'ar')]) as $pageId) {
            if ($pageId > 0 && ! has_block('mizzey/wishlist', $pageId)) {
                $was = (string) get_post_field('post_content', $pageId);
                wp_update_post(wp_slash(['ID' => $pageId, 'post_content' => '<!-- wp:mizzey/wishlist /-->']));
                $s->on_finish(static function () use ($pageId, $was): void {
                    wp_update_post(wp_slash(['ID' => $pageId, 'post_content' => $was]));
                });
            }
        }

        $plan = ['languages' => [],'signIn' => ['name' => LOGGED_IN_COOKIE], 'item' => $products['owner']->get_name()];
        foreach (['en' => 'en_US', 'ar' => 'ar'] as $lang => $locale) {
            switch_to_locale($locale);
            $language = static fn (): string => $lang;
            add_filter('wpml_current_language', $language, 999);
            unload_textdomain('mizzey-site', true);
            if ('ar' === $lang) {
                load_textdomain('mizzey-site', dirname(__DIR__, 2) . '/languages/mizzey-site-ar.mo', 'ar');
            }
            $words   = array_values(sections());
            $mine    = __('My account', 'mizzey-site');
            $signOut = __('Sign out', 'mizzey-site');
            $account = (string) apply_filters('wpml_permalink', wc_get_page_permalink('myaccount'), $lang);
            // WPML converts an address to a language only when told which: the language filter above is not its own.
            $home    = (string) apply_filters('wpml_permalink', home_url('/'), $lang);
            $store   = (string) apply_filters('wpml_permalink', get_permalink((int) apply_filters('wpml_object_id', get_page_by_path('wishlist')->ID, 'page', true, $lang)), $lang);
            $place   = trailingslashit($account) . ('ar' === $lang ? 'wishlist-ar' : 'wishlist') . '/';
            remove_filter('wpml_current_language', $language, 999);
            restore_previous_locale();
            $orders = trailingslashit($account) . ('ar' === $lang ? 'orders-ar' : 'orders') . '/';

            // FR-013: the menu's title, items, words, order and current mark, on Overview, Orders and Wishlist.
            foreach (['Overview' => [$account, 0], 'Orders' => [$orders, 1], 'Wishlist' => [$place, 3]] as $where => [$url, $at]) {
                $page = t156_get($url, $customers['owner']);
                $menu = t156_menu($page['body']);
                $check(200 === $page['code'] && null !== $menu && $menu['button'], "{$lang} FR-013 signed in on {$where}: the account control is a closed button that opens the menu ({$page['code']})");
                $got = array_column((array) ($menu['items'] ?? []), 'words');
                $check($got === array_merge($words, [$signOut]), "{$lang} FR-013 on {$where} the items are the pills' words in order, then Sign out (" . implode(', ', $got) . ')');
                $marked = array_keys(array_filter(array_column((array) ($menu['items'] ?? []), 'current')));
                $check([$at] === $marked, "{$lang} FR-013 on {$where} only {$where} carries aria-current (" . implode(',', $marked) . ')');
                $check('Nour' === ($menu['title'] ?? ''), "{$lang} FR-013 the menu opens with the first name (" . ($menu['title'] ?? '') . ')');
            }
            $nameless = t156_menu(t156_get($account, $customers['nameless'])['body']);
            $check($mine === ($nameless['title'] ?? '') && ! str_contains((string) ($nameless['title'] ?? ''), 't156-'), "{$lang} FR-013 with no first name the title is \"{$mine}\", never the display name");

            // Sign out: through WooCommerce's address with its nonce; without the nonce nothing happens.
            $menu   = t156_menu(t156_get($account, $customers['nameless'])['body']);
            $logout = (string) (end($menu['items'])['href'] ?? '');
            $check(str_contains($logout, '_wpnonce='), "{$lang} FR-013 Sign out carries WooCommerce's nonce ({$logout})");
            $bare = remove_query_arg('_wpnonce', $logout);
            t156_get($bare, $customers['nameless'], '', false);
            $check(null !== t156_menu(t156_get($account, $customers['nameless'])['body']), "{$lang} FR-013 a sign-out address without the nonce does not sign out");

            // Signed out: no menu, the link to sign in.
            $guest = t156_get($home)['body'];
            $check(null === t156_menu($guest) && 1 === preg_match('#<a\b[^>]*\bmizzey-header__account\b[^>]*href="' . preg_quote(esc_url($account), '#') . '"#', $guest), "{$lang} FR-013 signed out there is no menu, the control is the link to sign in");

            // FR-014: the heart, the phone's tab and the pill lead to the account's Wishlist.
            $front = t156_get($home, $customers['owner'])['body'];
            $hrefs = static function (string $page, string $class): array {
                preg_match_all('#<a\b[^>]*\b' . $class . '\b[^>]*>#', $page, $m);
                return array_map(static fn (string $tag): string => preg_match('#href="([^"]*)"#', $tag, $h) ? html_entity_decode($h[1], ENT_QUOTES) : '', $m[0]);
            };
            $check([$place] === array_values(array_unique($hrefs($front, 'mizzey-header__wishlist'))), "{$lang} FR-014 the header's heart leads to {$place}");
            $check(in_array($place, $hrefs($front, 'mizzey-tabbar__item'), true), "{$lang} FR-014 the phone's Wishlist tab leads to {$place}");
            $inside = t156_get($place, $customers['owner']);
            $check(200 === $inside['code'] && str_contains($inside['body'], 'mizzey-account') && str_contains($inside['body'], 'mizzey-wishlist'), "{$lang} FR-014 /my-account/wishlist/ renders the list inside the account layout ({$inside['code']})");
            $check(1 === preg_match('#<a\b[^>]*href="' . preg_quote(esc_url($place), '#') . '"[^>]*aria-current="page"#', $inside['body']) && str_contains($inside['body'], 'mizzey-account-nav'), "{$lang} FR-014 the pill leads there with Wishlist current, under the member card");
            $check(str_contains($inside['body'], esc_html($products['owner']->get_name())) && ! str_contains($inside['body'], esc_html($products['other']->get_name())) && ! str_contains($inside['body'], esc_html($products['guest']->get_name())), "{$lang} FR-014 the customer's items, never another customer's or a guest's");
            $theirs = t156_get($place, $customers['other'])['body'];
            $check(str_contains($theirs, esc_html($products['other']->get_name())) && ! str_contains($theirs, esc_html($products['owner']->get_name())), "{$lang} FR-014 another customer sees only their own list");

            // The storefront address: a signed-in customer is sent to the account's list, a guest keeps it.
            $sent = t156_get($store, $customers['owner']);
            $check(302 === $sent['code'] && $place === $sent['location'], "{$lang} FR-014 {$store} sends a signed-in customer to the account's Wishlist with a 302 ({$sent['code']} {$sent['location']})");
            $kept = t156_get($store, 0, $guestList);
            $check(200 === $kept['code'] && str_contains($kept['body'], esc_html($products['guest']->get_name())) && ! str_contains($kept['body'], esc_html($products['owner']->get_name())), "{$lang} FR-014 a guest keeps the storefront page and their own temporary list ({$kept['code']})");
            // Signed out, the account's pages show the drawn sign-in card (sy-sign-in-required); its Sign in carries the
            // page to return to. For the Wishlist that is the Wishlist's address for whoever is signed out (the
            // storefront page), which sends the customer, once signed in, on to the account's list (checked above).
            $card = t156_get($place, 0, $guestList);
            preg_match('#data-mizzey-required="sign-in".*?<a\b[^>]*href="([^"]*)"#s', $card['body'], $signIn);
            $back = (string) (wp_parse_args((string) wp_parse_url(html_entity_decode((string) ($signIn[1] ?? ''), ENT_QUOTES), PHP_URL_QUERY))['redirect_to'] ?? '');
            $check(200 === $card['code'] && in_array($back, [$place, $store], true) && ! str_contains($card['body'], esc_html($products['guest']->get_name())), "{$lang} FR-014 the account's Wishlist signed out shows the sign-in card, which returns to the list ({$back})");

            $plan['languages'][$lang] = ['home' => $home, 'account' => $account, 'orders' => $orders, 'place' => $place, 'store' => $store, 'words' => array_merge($words, [$signOut]), 'title' => 'Nour'];
        }

        // Sign out with the nonce, last: the session is ended and the account page asks to sign in again.
        $menu   = t156_menu(t156_get($plan['languages']['en']['account'], $customers['nameless'])['body']);
        $logout = t156_get((string) (end($menu['items'])['href'] ?? ''), $customers['nameless']);
        $check(in_array($logout['code'], [301, 302, 303], true), 'FR-013 Sign out with the nonce signs out (' . $logout['code'] . ' ' . $logout['location'] . ')');

        foreach (['chromium', 'webkit'] as $engine) {
            // A session of its own per engine: the run ends by signing out, which ends the session it used.
            $plan['signIn']['value'] = wp_generate_auth_cookie($customers['owner'], time() + HOUR_IN_SECONDS, 'logged_in');
            // MIZZEY_SHOTS names a folder for the open menu's pictures at 1440, for the owner's look before merge (Chromium).
            $shots  = 'chromium' === $engine ? (string) getenv('MIZZEY_SHOTS') : '';
            $result = t156_browser($plan + ['engine' => $engine, 'shots' => $shots]);
            if (! empty($result['skipped'])) {
                $check(false, "{$engine}: the required browser is installed ({$result['skipped']})");
                continue;
            }
            $check(empty($result['error']), "{$engine}: the browser ran" . (empty($result['error']) ? '' : ': ' . substr((string) $result['error'], 0, 1500)));
            foreach ((array) ($result['checks'] ?? []) as $row) {
                $check(true === $row['ok'], "{$engine}: " . (string) $row['what']);
            }
            $check(count((array) ($result['checks'] ?? [])) >= 30, "{$engine}: the browser made every check (" . count((array) ($result['checks'] ?? [])) . ')');
        }

        return $ok;
    }
);
