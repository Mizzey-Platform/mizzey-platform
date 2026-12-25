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
use MizzeySite\Storefront\ProductCard;
use MizzeySite\Wishlist\Wishlist;
use MizzeySite\Wishlist\WishlistPage;
use MizzeySite\Orders\CustomerStatus;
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

/**
 * The header's account menu as printed: its head (the link to the Overview with the small card, the name and the
 * email), each section item's words, icon, hint, address and current mark, the dividers, then Sign out.
 */
function t156_menu(string $page): ?array
{
    if (1 !== preg_match('#<ul\b[^>]*\bid="mizzey-header-account-menu"[^>]*>(.*?)</ul>#s', $page, $list)) {
        return null;
    }
    $text = static fn (string $html): string => trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES));
    $head = null;
    if (1 === preg_match('#<a\b([^>]*\bmizzey-header__account-head\b[^>]*)>(.*?)</a>#s', $list[1], $h)) {
        preg_match('#href="([^"]*)"#', $h[1], $href);
        preg_match('#mizzey-header__account-title\b[^>]*>(.*?)</span>\s*<span\b[^>]*mizzey-header__account-email#s', $h[2], $name);
        preg_match('#<span\b([^>]*)\bmizzey-header__account-email\b([^>]*)>(.*?)</span>#s', $h[2], $email);
        $head = [
            'href'    => html_entity_decode((string) ($href[1] ?? ''), ENT_QUOTES),
            'current' => str_contains($h[1], 'aria-current="page"'),
            'card'    => 1 === preg_match('#<span\b[^>]*\bmizzey-header__account-card\b[^>]*aria-hidden="true"[^>]*>\s*<span\b[^>]*mizzey-header__account-dot#s', $h[2]),
            'name'    => $text((string) ($name[1] ?? '')),
            'isolated' => 1 === preg_match('#mizzey-header__account-title\b[^>]*>\s*<bdi>#', $h[2]),
            'email'   => $text((string) ($email[3] ?? '')),
            'auto'    => str_contains(($email[1] ?? '') . ($email[2] ?? ''), 'dir="auto"'),
        ];
    }
    preg_match_all('#<li\b([^>]*)>\s*<a\b([^>]*\bmizzey-header__account-item\b[^>]*)>(.*?)</a>#s', $list[1], $links, PREG_SET_ORDER);
    $items = [];
    foreach ($links as $link) {
        // Saved for later waits hidden while nothing is saved (specs/076 FR-010).
        if (1 === preg_match('#\shidden(?=[\s=]|$)#', $link[1])) {
            continue;
        }
        preg_match('#href="([^"]*)"#', $link[2], $href);
        preg_match('#mizzey-header__account-label\b[^>]*>(.*?)</span>#s', $link[3], $label);
        preg_match('#mizzey-header__account-hint\b[^>]*>\s*<span\b[^>]*aria-hidden="true"[^>]*>(.*?)</span>#s', $link[3], $hint) || preg_match('#mizzey-header__account-hint\b[^>]*>\s*<bdi\b[^>]*>(.*?)</bdi>#s', $link[3], $hint);
        preg_match('#mizzey-icon--([a-z-]+)#', $link[3], $icon);
        $items[] = [
            'words'   => $text((string) ($label[1] ?? '')),
            'hint'    => $text((string) ($hint[1] ?? '')),
            'icon'    => (string) ($icon[1] ?? ''),
            'href'    => html_entity_decode((string) ($href[1] ?? ''), ENT_QUOTES),
            'current' => str_contains($link[2], 'aria-current="page"'),
            'divided' => str_contains($link[1], 'mizzey-header__account-split'),
            'out'     => str_contains($link[2], 'mizzey-header__account-out'),
        ];
    }
    return [
        'head'   => $head,
        'title'  => (string) ($head['name'] ?? ''),
        'items'  => $items,
        'button' => 1 === preg_match('#<button\b(?=[^>]*\bmizzey-header__account\b)(?=[^>]*\bpopovertarget="mizzey-header-account-menu")(?=[^>]*\baria-expanded="false")[^>]*>#', $page),
    ];
}

run(
    new Scenario('t156-account-menu-wishlist', '069 slice 8: the header account menu (FR-013) and the Wishlist inside My Account (FR-014), in English and Arabic'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        foreach (['icons', 'components', 'account', 'order-status', 'mini-cart', 'account-hub'] as $part) {
            require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
        }
        // The endpoint's Arabic slug and the rewrite rules, the way a release makes them (`wp mizzey languages provision`).
        $endpoints = LanguageSetup::endpoints();
        flush_rewrite_rules(false);
        $check(! in_array('wishlist', $endpoints['missing'], true) && 'wishlist-ar' === ($endpoints['made']['wishlist'] ?? $endpoints['kept']['wishlist'] ?? ''), 'FR-014 the wishlist endpoint has its Arabic slug through WPML, as the other endpoints');
        $check('wishlist' === (WC()->query->get_query_vars()['wishlist'] ?? ''), 'FR-014 wishlist is a WooCommerce account endpoint');

        $products = [];
        foreach (['owner', 'owner2', 'other', 'guest'] as $name) {
            $products[$name] = $s->simple_product('t156 ' . $name . ' item ' . wp_generate_password(6, false), '120.00', null);
        }
        // A product with options in Salma's list (WISH-04): Move to cart opens its sheet with nothing chosen.
        $size = new \WC_Product_Attribute();
        $size->set_name('Size');
        $size->set_options(['10 oz', '20 oz']);
        $size->set_visible(true);
        $size->set_variation(true);
        $sized = new \WC_Product_Variable();
        $sized->set_name('t156 sized item ' . wp_generate_password(6, false));
        $sized->set_status('publish');
        $sized->set_attributes([$size]);
        $sized->save();
        $s->track_post($sized->get_id());
        foreach (['10 oz', '20 oz'] as $value) {
            $variation = new \WC_Product_Variation();
            $variation->set_parent_id($sized->get_id());
            $variation->set_attributes(['size' => $value]);
            $variation->set_regular_price('300');
            $variation->save();
            $s->track_post($variation->get_id());
        }
        \WC_Product_Variable::sync($sized->get_id());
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
        // Nour: two saved items, one order on its way and one delivered; Salma: one saved item, one delivered order;
        // the nameless customer: nothing saved, no order.
        update_user_meta($customers['owner'], Wishlist::META, [$products['owner']->get_id(), $products['owner2']->get_id()]);
        foreach ([['owner', 'processing'], ['owner', 'completed'], ['other', 'completed']] as [$who, $status]) {
            $order = $s->order_for($products['other'], 1);
            $order->set_customer_id($customers[$who]);
            $order->save();
            // The transition guard lets an order move one step of the route at a time, so a delivered one walks it.
            $steps = 'completed' === $status ? array_slice(CustomerStatus::ROUTE, 1) : [];
            foreach ($steps as $step) {
                $order->set_status($step);
                $order->save();
            }
            $check($status === wc_get_order($order->get_id())->get_status(), "the {$status} order of {$who} is stored as {$status}");
        }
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

        // The hints cost at most two queries a page, counted once per request; the signed-in swap (specs/068) prints
        // the same menu as the header.
        foreach (['header' => 'MizzeySite\Theme\Header\account_menu', 'footer' => 'MizzeySite\Theme\Footer\language', 'canvas' => 'MizzeySite\Theme\Canvas\form'] as $part => $function) {
            if (! function_exists($function)) {
                require_once dirname(__DIR__, 3) . "/mizzey-theme/inc/{$part}.php";
            }
        }
        global $wpdb;
        // A page has already built its links (the account page's address, the plural rules, the sign-out address)
        // before the menu runs; building one menu for another customer first leaves only what the hints add.
        wp_set_current_user($customers['nameless']);
        \MizzeySite\Theme\Header\account_menu([]);
        wp_set_current_user($customers['owner']);
        // The header's data() reads the customer's names first, so their meta is in memory before the menu is built.
        $s->note('signed in as ' . wp_get_current_user()->first_name);
        $asked  = [];
        $listen = static function (string $sql) use (&$asked): string {
            $asked[] = (string) preg_replace('/\s+/', ' ', $sql);
            return $sql;
        };
        add_filter('query', $listen);
        $before = $wpdb->num_queries;
        $menuOnce = \MizzeySite\Theme\Header\account_menu(['wishlist' => ['count' => 2]]);
        $first = $wpdb->num_queries - $before;
        $before = $wpdb->num_queries;
        $menuTwice = \MizzeySite\Theme\Header\account_menu(['wishlist' => ['count' => 2]]);
        $again = $wpdb->num_queries - $before;
        remove_filter('query', $listen);
        if ($first > 2 || 0 !== $again) {
            foreach ($asked as $sql) {
                $s->note('      query: ' . substr($sql, 0, 240));
            }
        }
        $check($first <= 2 && 0 === $again && $menuOnce === $menuTwice, "the menu's hints cost at most two queries, once a request ({$first}, then {$again})");
        $swap = (string) (\MizzeySite\Theme\Header\signed_in([])['account'] ?? '');
        $swapped = t156_menu($swap);
        $check(null !== $swapped && 'Nour' === $swapped['title'] && 6 === count($swapped['items']) && str_contains($swap, 'mizzey-header__account-head'), 'FR-013 the signed-in swap prints the same menu (head, five sections, Sign out)');
        wp_set_current_user(0);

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
            /* translators: %d: number of the customer's orders not yet delivered. */
            $moving  = sprintf(_n('%d on the way', '%d on the way', 1, 'mizzey-site'), 1);
            /* translators: %d: the number of saved items. */
            $spoken  = ', ' . sprintf(_n('%d saved item', '%d saved items', 1, 'mizzey-site'), 1);
            $account = (string) apply_filters('wpml_permalink', wc_get_page_permalink('myaccount'), $lang);
            // WPML converts an address to a language only when told which: the language filter above is not its own.
            $home    = (string) apply_filters('wpml_permalink', home_url('/'), $lang);
            $store   = (string) apply_filters('wpml_permalink', get_permalink((int) apply_filters('wpml_object_id', get_page_by_path('wishlist')->ID, 'page', true, $lang)), $lang);
            $place   = trailingslashit($account) . ('ar' === $lang ? 'wishlist-ar' : 'wishlist') . '/';
            remove_filter('wpml_current_language', $language, 999);
            restore_previous_locale();
            $orders = trailingslashit($account) . ('ar' === $lang ? 'orders-ar' : 'orders') . '/';

            // FR-013: the head (the small card, the first name, the email, the link to the Overview), no Overview item,
            // the five sections with their icons and hints, then Sign out after its divider; the current mark, on
            // Overview, Orders and Wishlist.
            $email = (string) get_userdata($customers['owner'])->user_email;
            $sectionWords = array_slice($words, 1);
            foreach (['Overview' => [$account, -1], 'Orders' => [$orders, 0], 'Wishlist' => [$place, 2]] as $where => [$url, $at]) {
                $page = t156_get($url, $customers['owner']);
                $menu = t156_menu($page['body']);
                $check(200 === $page['code'] && null !== $menu && $menu['button'], "{$lang} FR-013 signed in on {$where}: the account control is a closed button that opens the menu ({$page['code']})");
                $head = (array) ($menu['head'] ?? []);
                $check(($head['card'] ?? false) && 'Nour' === ($head['name'] ?? '') && ($head['isolated'] ?? false) && $email === ($head['email'] ?? '') && ($head['auto'] ?? false), "{$lang} FR-013 on {$where} the head holds the small card, the first name (isolated) and the email (dir auto) (" . ($head['name'] ?? '') . ' | ' . ($head['email'] ?? '') . ')');
                $check(trailingslashit($account) === trailingslashit((string) ($head['href'] ?? '')) && ('Overview' === $where) === ($head['current'] ?? null), "{$lang} FR-013 on {$where} the head links to the Overview, current only there (" . ($head['href'] ?? '') . ')');
                $got = array_column((array) ($menu['items'] ?? []), 'words');
                $check($got === array_merge($sectionWords, [$signOut]) && ! in_array($words[0], $got, true), "{$lang} FR-013 on {$where} no Overview item; the five sections in the pills' words and order, then Sign out (" . implode(', ', $got) . ')');
                $check(['bag', 'pin', 'heart', 'bookmark', 'user', 'sign-out'] === array_column((array) ($menu['items'] ?? []), 'icon'), "{$lang} FR-013 on {$where} each item has its icon (" . implode(', ', array_column((array) ($menu['items'] ?? []), 'icon')) . ')');
                $marked = array_keys(array_filter(array_column((array) ($menu['items'] ?? []), 'current')));
                $check(($at < 0 ? [] : [$at]) === $marked, "{$lang} FR-013 on {$where} only {$where} carries aria-current (" . implode(',', $marked) . ')');
                $divided = array_keys(array_filter(array_column((array) ($menu['items'] ?? []), 'divided')));
                $check([0, 5] === $divided && true === (end($menu['items'])['out'] ?? false), "{$lang} FR-013 on {$where} a divider after the head and one before Sign out, last (" . implode(',', $divided) . ')');
                $hints = array_column((array) ($menu['items'] ?? []), 'hint');
                $check([$moving, '', '2', '', '', ''] === $hints, "{$lang} FR-013 on {$where} the hints: \"{$moving}\" for the order on its way (the delivered one not counted), 2 for the two saved items, none elsewhere (" . implode(' | ', $hints) . ')');
            }
            $nameless = t156_menu(t156_get($account, $customers['nameless'])['body']);
            $check($mine === ($nameless['title'] ?? '') && ! str_contains((string) ($nameless['title'] ?? ''), 't156-'), "{$lang} FR-013 with no first name the head says \"{$mine}\", never the display name");
            $check(['', '', '', '', '', ''] === array_column((array) ($nameless['items'] ?? []), 'hint'), "{$lang} FR-013 nothing saved and no order: no hint at all");
            $theirs = t156_menu(t156_get($account, $customers['other'])['body']);
            $check(['', '', '1', '', '', ''] === array_column((array) ($theirs['items'] ?? []), 'hint'), "{$lang} FR-013 another customer's hints are their own: no order on its way (theirs is delivered), 1 saved item (" . implode(' | ', array_column((array) ($theirs['items'] ?? []), 'hint')) . ')');

            // Saved for later (specs/076 FR-011): after Wishlist in the menu and the pills, always, with its number only while
            // something is saved. One address in both languages, after the account's own.
            $shopper = ['type' => 'account', 'id' => (string) $customers['nameless']];
            $saves   = trailingslashit($account) . 'saved/';
            // Printed and bound, once in the menu and once in each list of pills: the first save numbers it in place (FR-010). The Overview has two lists, WooCommerce's navigation (out of sight there, account-hub.css) and
            // the hub's own under its head; every other page has the one.
            $ways = [];
            foreach (['Overview' => [$account, 2], 'Orders' => [$orders, 1]] as $where => [$url, $pills]) {
                $zero = t156_get($url, $customers['nameless'])['body'];
                preg_match_all('#<(ul)\b[^>]*\bid="mizzey-header-account-menu"[^>]*>.*?</\1>|<(nav)\b[^>]*\bmizzey-account-nav__links\b[^>]*>.*?</\2>#s', $zero, $lists);
                $found = [];
                foreach ($lists[0] as $list) {
                    preg_match_all('#<li\b(?=[^>]*\sdata-saved-way)([^>]*)>(.*?)</li>#s', $list, $in, PREG_SET_ORDER);
                    $bound   = array_filter($in, static fn (array $way): bool => ! str_contains($way[1], 'hidden') && str_contains($way[2], 'href="' . esc_url($saves) . '"') && 1 === preg_match('#<bdi\b[^>]*data-wp-text="state\.savedCount"[^>]*></bdi>#', $way[2]));
                    $found[] = count($bound) . ' of ' . count($in);
                    $ways    = array_merge($ways, $in);
                }
                $check(array_fill(0, 1 + $pills, '1 of 1') === $found && 1 + $pills === preg_match_all('#<li\b[^>]*\sdata-saved-way#', $zero), "{$lang} 076 FR-010 nothing saved for later, on {$where}: its item leads to {$saves}, shown, bound and without a number, once in the menu and once in each list of pills (" . implode(', ', $found) . ')');
            }
            $check(! str_contains(wp_strip_all_tags(implode(' ', array_column($ways, 0))), '('), "{$lang} 076 FR-010 the pill never says \"Saved for later ()\"");
            $kept = \MizzeySite\Cart\SavedStore::put($shopper, ['product_id' => $products['other']->get_id(), 'variation_id' => 0, 'attributes' => '[]', 'line_options' => '[]', 'options_hash' => hash('sha256', 't156'), 'quantity' => 2, 'unit_price' => '120', 'saved_at' => time(), 'expires_at' => time() + 600]);
            $page  = t156_get($account, $customers['nameless'])['body'];
            $items = (array) (t156_menu($page)['items'] ?? []);
            $check(['bag', 'pin', 'heart', 'bookmark', 'user', 'sign-out'] === array_column($items, 'icon') && '1' === ($items[3]['hint'] ?? '') && $saves === ($items[3]['href'] ?? ''),
                "{$lang} 076 one thing saved for later: its link follows Wishlist, says 1 and leads to {$saves} (" . wp_json_encode($items[3] ?? null) . ')');
            $check(1 === preg_match('#mizzey-account-nav__links.*?wishlist.*?href="' . preg_quote(esc_url($saves), '#') . '"[^>]*>\s*<span>[^<]*<bdi\b[^>]*>1</bdi></span>#s', $page), "{$lang} 076 the account's pills carry it too, with its number");
            $check(1 === preg_match('#<bdi\b[^>]*aria-hidden="true"[^>]*>1</bdi><span\b[^>]*data-saved-words=[^>]*>([^<]*)</span>#', $page, $heard) && $spoken === html_entity_decode($heard[1], ENT_QUOTES), "{$lang} 076 FR-010 the menu's link says its number in words, as Wishlist does (" . ($heard[1] ?? '') . ')');
            \MizzeySite\Cart\SavedStore::delete($kept);

            // Sign out: through WooCommerce's address with its nonce; without the nonce nothing happens.
            $menu   = t156_menu(t156_get($account, $customers['nameless'])['body']);
            $logout = (string) (end($menu['items'])['href'] ?? '');
            $check(str_contains($logout, '_wpnonce='), "{$lang} FR-013 Sign out carries WooCommerce's nonce ({$logout})");
            // The staff sign-in page's address is private: no page of a customer carries it, as its link or in its sign-out.
            $check(str_contains($logout, (string) wp_parse_url($account, PHP_URL_PATH)) && ! str_contains($logout, 'wp-login.php') && ! str_contains($logout, 'action=logout'), "{$lang} FR-013 Sign out is the store's own address, never the staff sign-in page's ({$logout})");
            $bare = remove_query_arg('_wpnonce', $logout);
            t156_get($bare, $customers['nameless'], '', false);
            $check(null !== t156_menu(t156_get($account, $customers['nameless'])['body']), "{$lang} FR-013 a sign-out address without the nonce does not sign out");

            // Signed out: no menu, the link to sign in.
            $guest = t156_get($home)['body'];
            $check(null === t156_menu($guest) && 1 === preg_match('#<a\b[^>]*\bmizzey-header__account\b[^>]*href="' . preg_quote(esc_url($account), '#') . '"#', $guest), "{$lang} FR-013 signed out there is no menu, the control is the link to sign in");

            // FR-014: the heart, the phone's tab and the pill lead to the account's Wishlist.
            $front = t156_get($home, $customers['owner'])['body'];
            // Whose page it is, for the in-place navigation (specs/071 FR-008): a mark no service in front rewrites.
            $marksOf = static fn (string $html): array => 1 <= preg_match_all('#<span\b(?=[^>]*\bmizzey-header__account-email\b)[^>]*\bdata-who="([0-9a-f]{16})"#', $html, $found) ? array_values(array_unique($found[1])) : [];
            $ownMark  = $marksOf($front);
            $otherMark = $marksOf(t156_get($home, $customers['other'])['body']);
            $check(1 === count($ownMark) && $ownMark === $marksOf(t156_get($account, $customers['owner'])['body']), "{$lang} the header carries one mark of the customer, the same on two pages");
            $check(1 === count($otherMark) && $otherMark !== $ownMark, "{$lang} another customer's mark is another");
            $check(! str_contains($guest, 'data-who'), "{$lang} signed out there is no mark");
            foreach (['signed in' => $front, 'signed out' => $guest] as $state => $html) {
                $opens = strpos($html, '<!--email_off-->');
                $closes   = strpos($html, '<!--/email_off-->');
                $check(false !== $opens && false !== $closes && $opens < strpos($html, '<header') && $closes > strrpos($html, '</footer>') && 1 === substr_count($html, '<!--email_off-->') && 1 === substr_count($html, '<!--/email_off-->'), "{$lang} {$state}, the page's email addresses are kept from Cloudflare's rewriting, once, from the header to the footer");
            }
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
            // A script module the page before does not name in its import map makes the router load the Wishlist in full.
            $modules = static fn (string $page): array => 1 === preg_match('#<script[^>]*type="importmap"[^>]*>(.*?)</script>#s', $page, $m) ? array_keys((array) (json_decode($m[1], true)['imports'] ?? [])) : [];
            $unnamed = array_values(array_diff($modules($inside['body']), $modules($front)));
            $check([] !== $modules($front) && [] === $unnamed, "{$lang} FR-014 the home page names every script module the Wishlist needs, so it opens in place (" . implode(' ', $unnamed) . ')');
            // C1-Wishlist (WISH-04): the banner holds the page's one title and the count, each card
            // moves to the cart in place, and an empty list shows the drawn empty card.
            $title = 'ar' === $lang ? 'المفضلة' : 'Wishlist';
            $saved = 'ar' === $lang ? 'منتجان محفوظان' : '2 saved items';
            $check(1 === substr_count((string) preg_replace('#<template\b.*?</template>#s', '', $inside['body']), '<h1') && 1 === preg_match('#class="mizzey-wishlist__banner".*?<h1[^>]*>' . preg_quote($title, '#') . '</h1>\s*<span class="mizzey-wishlist__count"[^>]*>' . preg_quote($saved, '#') . '</span>#s', $inside['body']), "{$lang} WISH-04 the banner holds the one title (the empty card waits in a template for the last removal) and the count ({$saved})");
            $check(2 === substr_count($inside['body'], 'data-mizzey-wishlist-move="') && str_contains($inside['body'], 'data-mizzey-wishlist="') && str_contains($inside['body'], 'data-nonce="'), "{$lang} WISH-04 each saved card carries Move to cart, answered in place by the page's script");
            $empty = t156_get($place, $customers['nameless'])['body'];
            $check(str_contains($empty, 'mizzey-wishlist__empty') && 1 === preg_match('#<h1(?=[^>]*\btabindex="-1")[^>]*>' . preg_quote('ar' === $lang ? 'قائمة المفضلة فارغة' : 'Your wishlist is empty', '#') . '</h1>#', $empty) && ! str_contains($empty, 'data-mizzey-wishlist-move="'), "{$lang} WISH-04 an empty list shows the drawn empty card with its title");
            // For this page only, Salma's list also holds the product with options (WISH-04); her menu's count above stays 1.
            update_user_meta($customers['other'], Wishlist::META, [$products['other']->get_id(), $sized->get_id()]);
            $theirs = t156_get($place, $customers['other'])['body'];
            update_user_meta($customers['other'], Wishlist::META, [$products['other']->get_id()]);
            $check(str_contains($theirs, esc_html($products['other']->get_name())) && ! str_contains($theirs, esc_html($products['owner']->get_name())), "{$lang} FR-014 another customer sees only their own list");
            if ('en' === $lang) {
                // C1-Wishlist moved_to_cart step 1: the sheet says Move to cart, is off, nothing is chosen, and a line names the option.
                $sheet = preg_match('#<li class="mizzey-wishlist__item">(?:(?!<li class="mizzey-wishlist__item">).)*?data-mizzey-wishlist-move="' . $sized->get_id() . '"[^>]*>#s', $theirs, $hit) ? $hit[0] : '';
                $check('' !== $sheet && 1 === preg_match('#<button(?=[^>]*\bdisabled\b)[^>]*mizzey-card-picker__add[^>]*>\s*<span class="mizzey-card-picker__label">Move to cart</span>#', $sheet) && ! str_contains($sheet, 'aria-checked="true"') && str_contains($sheet, '&quot;chosen&quot;:{}') && str_contains($sheet, '>Choose the size to move it to your cart.</p>') && str_contains($sheet, 'data-variable="1"'), "{$lang} WISH-04 the options sheet opened by Move to cart says Move to cart, off until a size is chosen");
                $elsewhere = ProductCard::block($sized->get_id());
                $check(str_contains($elsewhere, '<span class="mizzey-card-picker__label">Add to cart</span>') && str_contains($elsewhere, 'aria-checked="true"') && ! str_contains($elsewhere, 'mizzey-wishlist__choose'), "{$lang} WISH-04 the same sheet elsewhere keeps its first choice and Add to cart");
            }

            // The storefront address: a signed-in customer is sent to the account's list, a guest keeps it.
            $sent = t156_get($store, $customers['owner']);
            $check(302 === $sent['code'] && $place === $sent['location'], "{$lang} FR-014 {$store} sends a signed-in customer to the account's Wishlist with a 302 ({$sent['code']} {$sent['location']})");
            $kept = t156_get($store, 0, $guestList);
            $check(200 === $kept['code'] && str_contains($kept['body'], esc_html($products['guest']->get_name())) && ! str_contains($kept['body'], esc_html($products['owner']->get_name())), "{$lang} FR-014 a guest keeps the storefront page and their own temporary list ({$kept['code']})");
            $check(str_contains($kept['body'], 'mizzey-wishlist__guest') && str_contains($kept['body'], 'ar' === $lang ? 'تُحفظ مفضلتك لهذه الزيارة فقط.' : 'Your wishlist is kept for this visit only.'), "{$lang} WISH-04 a guest's list says it is kept for this visit only, with Sign in and Create an account");
            // Signed out, the account's pages show the drawn sign-in card (sy-sign-in-required); its Sign in carries the
            // page to return to. For the Wishlist that is the Wishlist's address for whoever is signed out (the
            // storefront page), which sends the customer, once signed in, on to the account's list (checked above).
            $card = t156_get($place, 0, $guestList);
            preg_match('#data-mizzey-required="sign-in".*?<a\b[^>]*href="([^"]*)"#s', $card['body'], $signIn);
            $back = (string) (wp_parse_args((string) wp_parse_url(html_entity_decode((string) ($signIn[1] ?? ''), ENT_QUOTES), PHP_URL_QUERY))['redirect_to'] ?? '');
            $check(200 === $card['code'] && in_array($back, [$place, $store], true) && ! str_contains($card['body'], esc_html($products['guest']->get_name())), "{$lang} FR-014 the account's Wishlist signed out shows the sign-in card, which returns to the list ({$back})");

            // C1-Wishlist long_content: more than one page (24 a page). Page 2 at /wishlist/2/ inside My Account and at
            // ?list-page=2 on the storefront page; a page past the end shows the last page, never an empty list.
            if ('en' === $lang) {
                $many = [];
                for ($n = 0; $n < WishlistPage::PER_PAGE + 1; $n++) {
                    $many[] = $s->simple_product('t156 many ' . $n . ' ' . wp_generate_password(6, false), '120.00', null)->get_id();
                }
                $last = esc_html(get_the_title(end($many)));
                $was  = get_user_meta($customers['owner'], Wishlist::META, true);
                update_user_meta($customers['owner'], Wishlist::META, $many);
                $showing = 'Showing 25-25 of 25 saved items';
                $second  = static fn (string $body): bool => str_contains($body, $showing) && str_contains($body, $last) && 1 === substr_count($body, 'data-mizzey-wishlist-move="') && 1 === preg_match('#aria-label="Page 2"[^>]*aria-current="page"#', $body);
                $two = t156_get($place . '2/', $customers['owner']);
                $check(200 === $two['code'] && $second($two['body']), "en WISH-04 /wishlist/2/ inside My Account shows page 2, its one card and Page 2 current ({$two['code']})");
                $first = t156_get($place, $customers['owner'])['body'];
                $check(WishlistPage::PER_PAGE === substr_count($first, 'data-mizzey-wishlist-move="') && str_contains($first, 'Showing 1-24 of 25 saved items') && ! str_contains($first, $last), 'en WISH-04 page 1 shows the first 24 and the numbers');
                $past = t156_get($place . '9/', $customers['owner']);
                $check(200 === $past['code'] && $second($past['body']), "en WISH-04 a page past the end (/wishlist/9/) shows the last page ({$past['code']})");
                update_user_meta($customers['owner'], Wishlist::META, $was);
                $listed = implode(',', $many);
                $guestMany = $listed . '|' . $expires . '|' . $sign->invoke(Wishlist::guest(), $listed, $expires);
                $guestTwo = t156_get(add_query_arg('list-page', 2, $store), 0, $guestMany);
                $check(200 === $guestTwo['code'] && $second($guestTwo['body']), "en WISH-04 the storefront page's ?list-page=2 shows page 2 ({$guestTwo['code']})");
                $guestPast = t156_get(add_query_arg('list-page', 99, $store), 0, $guestMany);
                $check(200 === $guestPast['code'] && $second($guestPast['body']), "en WISH-04 ?list-page=99 shows the last page ({$guestPast['code']})");
            }

            $plan['languages'][$lang] = ['home' => $home, 'account' => $account, 'orders' => $orders, 'place' => $place, 'store' => $store, 'words' => array_merge(array_slice($words, 1), [$signOut]), 'title' => 'Nour', 'email' => (string) get_userdata($customers['owner'])->user_email, 'moving' => $moving, 'mine' => $mine];
        }

        // Sign out with the nonce, last: the session is ended, on the home page in the page's language.
        foreach (['en' => 'nameless', 'ar' => 'other'] as $lang => $who) {
            $menu   = t156_menu(t156_get($plan['languages'][$lang]['account'], $customers[$who])['body']);
            $logout = t156_get((string) (end($menu['items'])['href'] ?? ''), $customers[$who], '', false);
            $check(302 === $logout['code'] && untrailingslashit($plan['languages'][$lang]['home']) === untrailingslashit($logout['location']), "{$lang} FR-013 Sign out with the nonce signs out and lands on the home page ({$logout['code']} {$logout['location']})");
            $check(null === t156_menu(t156_get($plan['languages'][$lang]['home'], $customers[$who])['body']), "{$lang} FR-013 the session is ended");
        }
        // With sign-in protection on, CoreX writes the staff address into WordPress's sign-out link: a customer's never has it.
        $door  = static fn ($url) => str_replace('wp-login.php', 't156-staff-door/', (string) $url);
        $who   = get_current_user_id();
        add_filter('logout_url', $door, 20);
        wp_set_current_user($customers['owner']);
        $theirs = wc_logout_url();
        wp_set_current_user(0);
        remove_filter('logout_url', $door, 20);
        wp_set_current_user($who);
        $check(! str_contains($theirs, 't156-staff-door') && str_contains($theirs, '_wpnonce='), 'FR-013 the private staff address is never in a customer\'s sign-out link');

        foreach (['chromium', 'webkit'] as $engine) {
            // A session of its own per engine: the run ends by signing out, which ends the session it used.
            $plan['signIn']['value'] = wp_generate_auth_cookie($customers['owner'], time() + HOUR_IN_SECONDS, 'logged_in');
            $plan['nameless'] = wp_generate_auth_cookie($customers['nameless'], time() + HOUR_IN_SECONDS, 'logged_in');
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
