"""Request and scraping limits, wishlist nonces and length caps (spec 070, slice 4; FR-005, FR-006, FR-011).

These run the slice's pure parts with PHP and no WordPress. The counter runs against a small table held in memory that
understands the statements it sends: K-1 (at the number a request is served, past it refused with the seconds to wait),
K-2 (another address has its own count) and the counter's own rules (one atomic statement and no lock, a hold a flood
does not extend, a failed count serves). The doors say which limits a REST request counts to, and the length caps count
characters, so an Arabic name has the same room as an English one. The real requests are the scenario t188's.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site" / "src"
SECURITY = SITE / "Security"

PRELUDE = r"""
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function absint($value) { return abs((int) $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option($name, $value) { $GLOBALS['options'][$name] = $value; return true; }
function delete_option($name) { unset($GLOBALS['options'][$name]); return true; }
function get_transient($name) { return $GLOBALS['transients'][$name] ?? false; }
function sanitize_textarea_field($t) { $t = str_replace("< ", "&lt; ", $t); return trim(strip_tags($t)); }
function wp_specialchars_decode($t, $q = ENT_NOQUOTES) { return htmlspecialchars_decode($t, $q); }
function set_transient($name, $value, $for = 0) { $GLOBALS['transients'][$name] = $value; return true; }
function wp_cache_delete($name, $group = '') { return true; }
function dbDelta($sql) { $GLOBALS['created'][] = $sql; $GLOBALS['wpdb']->gone = $GLOBALS['refuses'] ?? false; return []; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_unslash($value) { return $value; }
function wp_hash($text) { return md5('salt' . $text); }
function wc_add_notice($text, $type, $data) { $GLOBALS['notices'][$data['id']] = $text; }
class WP_Error {
    public array $errors = [];
    public function __construct(public string $code = '', public string $message = '', public $data = null) {}
    public function add($code, $message, $data = null) { $this->errors[$code] = $message; }
}
class WP_REST_Request {
    public function __construct(private string $method, private string $route, private array $params) {}
    public function get_method() { return $this->method; }
    public function get_route() { return $this->route; }
    public function get_param($name) { return $this->params[$name] ?? null; }
}
class Table {
    public string $prefix = 'wp_';
    public int $insert_id = 0;
    public array $rows = [];
    public array $sent = [];
    public string $fails = '';
    public string $last_error = '';
    public bool $gone = false;
    public function get_charset_collate() { return ''; }
    public function suppress_errors($on = true) { return false; }
    public function prepare($sql, ...$values) { return [$sql, $values]; }
    private function failed() {
        if ($this->fails === 'throws') { throw new RuntimeException('gone'); }
        return $this->fails === 'false';
    }
    public function get_var($query) {
        [$sql, $v] = is_array($query) ? $query : [$query, []];
        $this->sent[] = $sql;
        if (str_contains($sql, '_LOCK(')) { return 1; }
        if (str_starts_with($sql, 'SHOW')) { return $this->gone ? null : 'wp_mizzey_request_counts'; }
        $row = $this->rows[$v[0]][$v[1]][$v[2]] ?? null;
        return $this->failed() || $this->gone || $row === null ? null : (string) $row;
    }
    public function query($query) {
        [$sql, $v] = $query;
        $this->sent[] = $sql;
        if ($this->failed() || $this->gone) { return false; }
        if (str_starts_with($sql, 'DELETE')) { return 0; }
        $old = $this->rows[$v[0]][$v[1]][$v[2]] ?? null;
        $add = str_contains($sql, 'GREATEST') ? $v[3] : 1;
        $new = $old === null ? $add : (str_contains($sql, 'GREATEST') ? max($old, $v[3]) : $old + 1);
        $this->rows[$v[0]][$v[1]][$v[2]] = $new;
        if ($old !== null) { $this->insert_id = $new; }
        return $old === null ? 1 : 2;
    }
}
$GLOBALS['options'] = ['mizzey_request_counts_schema' => '2'];
$GLOBALS['notices'] = [];
$wpdb = new Table();
require $argv[1] . '/../Accounts/CustomerKey.php';
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'RequestLimits', 'RequestCounts', 'LimitSettings', 'Limiter', 'CatalogueLimit', 'InputLengths', '../Cart/CartAttention'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
use MizzeySite\Security\{CatalogueLimit, InputLengths, Limit, Limiter, LimitSettings, RequestCounts, RequestLimits};
$input = json_decode(file_get_contents('php://stdin'), true);
"""


def run(body: str, payload: object = None) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", PRELUDE + body, str(SECURITY)], input=json.dumps(payload),
                          capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def source(name: str) -> str:
    return (SITE / name).read_text(encoding="utf-8")


COUNT = r"""
$limit = new Limit('t', Limit::ADDRESS, 3, 60, 't', '', true, true);
$ask = static fn (string $key, int $now) => RequestCounts::attempt($limit, $key, $now);
$told = static fn ($v) => [$v->allowed, $v->retryAfter, $v->counted];
"""


class Counters(unittest.TestCase):
    def test_k1_the_number_is_served_and_the_next_waits_one_window(self) -> None:
        out = run(COUNT + "$o = []; foreach ([600, 601, 602, 603, 640, 662, 663] as $now) { $o[] = $told($ask('a', $now)); }"
                  " echo json_encode($o);")
        self.assertEqual([True, True, True, False, False, False, True], [row[0] for row in out])
        self.assertEqual([60, 23, 1], [row[1] for row in out[3:6]], "a flood does not extend the hold")

    def test_only_a_limit_with_a_hold_refuses_past_its_window(self) -> None:
        out = run(COUNT + "$limit = new Limit('t', Limit::ADDRESS, 3, 60, 't', '', true); $o = [];"
                  " $ask = static fn (string $key, int $now) => RequestCounts::attempt($limit, $key, $now);"
                  " foreach ([640, 641, 642, 643, 659, 660] as $now) { $o[] = $told($ask('a', $now)); } echo json_encode($o);")
        self.assertEqual([True, True, True, False, False, True], [row[0] for row in out])
        self.assertEqual([17, 1], [row[1] for row in out[3:5]], "the wait ends with the window")

    def test_a_check_counts_nothing_and_reads_the_present_window(self) -> None:
        out = run(COUNT + "$look = static fn (int $now) => RequestCounts::attempt($limit, 'a', $now, true, false)->allowed;"
                  " $o = [$look(600)]; for ($i = 0; $i < 3; $i++) { $o[] = $look(600); $ask('a', 600); }"
                  " $o[] = $look(601); $o[] = $look(660); echo json_encode([$o, $wpdb->rows['t']['a']]);")
        self.assertEqual([[True, True, True, True, False, True], {"600": 3}], out)

    def test_a_table_that_went_missing_is_noticed_and_made_again(self) -> None:
        out = run(COUNT + "$wpdb->gone = true; $v = $ask('a', 600); $o = [$v->allowed, RequestCounts::ready()]; RequestCounts::install();"
                  " $o[] = RequestCounts::ready(); $o[] = $GLOBALS['created'][0]; $o[] = $ask('a', 601)->counted; echo json_encode($o);")
        self.assertEqual([True, False, True], out[:3])
        self.assertIn("KEY window_start (window_start)", out[3])
        self.assertTrue(out[4])

    def test_a_database_error_does_not_drop_the_table_from_use(self) -> None:
        self.assertTrue(run(COUNT + "$wpdb->fails = 'false'; $ask('a', 600); echo json_encode(RequestCounts::ready());"))

    def test_an_older_table_is_brought_to_this_version(self) -> None:
        out = run(COUNT + "$GLOBALS['options']['mizzey_request_counts_schema'] = '1'; RequestCounts::install(); RequestCounts::install();"
                  " echo json_encode([count($GLOBALS['created']), RequestCounts::ready(), RequestCounts::present()]);")
        self.assertEqual([1, True, True], out)

    def test_a_table_that_cannot_be_made_is_not_tried_on_every_request(self) -> None:
        out = run(COUNT + "$GLOBALS['options'] = []; $GLOBALS['refuses'] = true; $wpdb->gone = true;"
                  " for ($i = 0; $i < 5; $i++) { RequestCounts::install(); } $o = [count($GLOBALS['created']), RequestCounts::ready(), RequestCounts::present()];"
                  " $GLOBALS['transients'] = []; $GLOBALS['refuses'] = false; RequestCounts::install(); $o[] = RequestCounts::ready(); echo json_encode($o);")
        self.assertEqual([1, False, False, True], out)

    def test_the_security_check_reports_the_table(self) -> None:
        code = source("Security/BaselineReport.php")
        self.assertIn("self::row('request_counts', RequestCounts::present()", code)
        self.assertIn("        'request_counts',\n", code)

    def test_k2_another_address_has_its_own_count(self) -> None:
        self.assertEqual([False, True], run(COUNT + "for ($i = 0; $i < 4; $i++) { $last = $ask('a', 600); }"
                                            " echo json_encode([$last->allowed, $ask('b', 600)->allowed]);"))

    def test_the_count_is_one_atomic_statement_without_a_lock(self) -> None:
        sent = " ".join(run(COUNT + "$ask('a', 600); echo json_encode($wpdb->sent);"))
        self.assertIn("ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)", sent)
        self.assertNotIn("GET_LOCK", sent)

    def test_a_count_that_fails_serves_the_request(self) -> None:
        for how in ("false", "throws"):
            out = run(COUNT + "$wpdb->fails = $input; for ($i = 0; $i < 9; $i++) { $v = $ask('a', 600); } echo json_encode($told($v));", how)
            self.assertEqual([True, False], [out[0], out[2]], how)
        self.assertTrue(run(COUNT + "$GLOBALS['options'] = []; for ($i = 0; $i < 9; $i++) { $v = $ask('a', 600); } echo json_encode($v->allowed);"),
                        "no table yet")

    def test_sc003_the_table_holds_no_raw_address(self) -> None:
        rows = run("$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $v = Limiter::attempt('cart_changes');"
                   " echo json_encode([$v->counted, $wpdb->rows]);")
        self.assertTrue(rows[0])
        self.assertIn("cart_changes", rows[1])
        self.assertNotIn("203.0.113", json.dumps(rows[1]))

    def test_fr000_a_proxy_address_is_not_counted(self) -> None:
        self.assertEqual([True, False], run("$_SERVER['REMOTE_ADDR'] = '172.18.0.3'; for ($i = 0; $i < 1000; $i++) { $v = Limiter::attempt('cart_changes'); }"
                                            " echo json_encode([$v->allowed, $v->counted]);"))


class Fr005And006Limits(unittest.TestCase):
    def test_the_numbers_are_the_briefs_and_each_is_a_setting(self) -> None:
        out = run("$o = []; foreach (LimitSettings::all() as $n => $l) { $l = $l->with($l->number, $l->window);"
                  " $o[$n] = [$l->number, $l->window, $l->key, $l->hold]; } echo json_encode($o);")
        numbers = {
            "cart_changes": [240, 60, "address", False], "checkout_submissions": [30, 60, "address", False],
            "store_api": [600, 60, "address", False], "order_tracking": [60, 900, "address", False],
            "order_number_lookups": [10, 900, "order", False],
            "review_submissions": [30, 3600, "address", False], "account_reviews": [5, 3600, "account", False],
            "wishlist_writes": [240, 60, "address", False], "catalogue_views": [1200, 60, "address", True],
        }
        self.assertEqual(numbers, {name: out[name] for name in out if name in numbers})

    def test_one_order_number_is_one_count_however_it_is_typed(self) -> None:
        out = run("$l = RequestLimits::limits()['order_number_lookups']; echo json_encode(array_map(static fn ($n) => Limiter::identity($l, $n), $input));",
                  ["1042", " #1042 ", "\u0661\u0660\u0664\u0662", "##1042", "", "#"])
        self.assertEqual(["1042"] * 4 + ["", ""], out)

    def test_a_prefetch_past_half_the_number_is_refused_with_no_hold(self) -> None:
        body = ("$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $GLOBALS['options']['mizzey_limits'] = ['catalogue_views' => ['number' => 10, 'window' => 60]];"
                " $o = []; $now = 600; for ($i = 0; $i < 7; $i++) { $o[] = CatalogueLimit::ask(true, $now)->allowed; }"
                " $rows = array_values($wpdb->rows['catalogue_views'])[0]; for ($i = 0; $i < 6; $i++) { $o[] = CatalogueLimit::ask(false, $now)->allowed; }"
                " echo json_encode([$o, $rows, array_values($wpdb->rows['catalogue_views'])[0]]);")
        served, before, after = run(body)
        self.assertEqual([True] * 5 + [False] * 2, served[:7], "half of ten")
        self.assertEqual({"600": 5}, before, "a refused prefetch is not counted and holds nobody")
        self.assertEqual([True] * 5 + [False], served[7:], "the pages themselves keep the whole number")
        self.assertEqual({"600": 11, "0": 660}, after)

    def test_what_counts_as_a_prefetch(self) -> None:
        cases = [({"HTTP_X_IN_PLACE_NAVIGATION": "prefetch"}, True), ({"HTTP_SEC_PURPOSE": "prefetch;prerender"}, True), ({"HTTP_SEC_PURPOSE": "prefetch"}, True),
                 ({"HTTP_X_IN_PLACE_NAVIGATION": "1"}, False), ({}, False)]
        out = run("$clean = array_diff_key($_SERVER, ['HTTP_SEC_PURPOSE' => 1, 'HTTP_PURPOSE' => 1, 'HTTP_X_IN_PLACE_NAVIGATION' => 1]);"
                  " echo json_encode(array_map(static function ($s) use ($clean) { $_SERVER = (array) $s + $clean; return MizzeySite\\Cart\\CartAttention::ahead(); }, $input));",
                  [c[0] for c in cases])
        self.assertEqual([c[1] for c in cases], out)
        self.assertIn("self::ask(CartAttention::ahead())", source("Security/CatalogueLimit.php"))

    def test_a_listings_count_is_not_a_page_and_a_product_cannot_pass_for_one(self) -> None:
        cases = [
            ({"product_cat": "home"}, "1", False, True), ({"s": "lamp", "post_type": "product"}, "1", False, True),
            ({"s": "lamp"}, "1", False, False), ({"pagename": "shop"}, "1", True, True),
            ({"post_type": "product"}, "1", False, True), ({"product_cat": "home"}, None, False, False), ({"product_cat": "home"}, "0", False, False),
            ({"product": "a", "post_type": "product", "name": "a"}, "1", False, False), ({"p": "12"}, "1", False, False),
            ({"post_type": "product", "name": "a"}, "1", False, False), ({"product_cat": "home", "product": "a"}, "1", False, False),
            ({"page_id": "7"}, "1", True, True), ({"page_id": "12"}, "1", False, False),
        ]
        out = run("echo json_encode(array_map(static fn ($c) => CatalogueLimit::isTally((array) $c[0], $c[1], $c[2]), $input));", [c[:3] for c in cases])
        for case, tally in zip(cases, out):
            self.assertEqual(case[3], tally, case[:3])

    def test_the_session_is_asked_before_the_address(self) -> None:
        code = source("Cart/CartLimits.php")
        body = code[code.index("private static function wait("):code.index("private static function codeWindows(")]
        self.assertLess(body.index("self::over("), body.index("RequestLimits::attempt(RequestLimits::CART)"))
        self.assertLess(body.index("RequestLimits::attempt(RequestLimits::CART)"), body.index("self::locked("))
        self.assertIn("[self::class, 'rest'], 10, 3)", code)
        self.assertIn("[self::class, 'rest'], 11, 3)", source("Security/RequestLimits.php"))

    def test_no_cart_refusal_is_a_bare_page_and_no_header_follows_output(self) -> None:
        code = source("Cart/CartLimits.php")
        self.assertNotIn("wp_die", code)
        link = code[code.index("function checkoutLink("):code.index("function endpoints(")]
        for part in ("wc_add_notice(self::message($wait), 'error')", "wp_safe_redirect(wc_get_cart_url())"):
            self.assertIn(part, link)
        ajax = code[code.index("function ajax("):code.index("function form(")]
        self.assertLess(ajax.index("headers_sent()"), ajax.index("header(sprintf("))

    def test_each_rest_request_counts_to_its_limits(self) -> None:
        cases = [
            ("GET", "/wc/store/v1/cart", True, ["store_api"]),
            ("POST", "/wc/store/checkout", True, ["store_api"]),
            ("POST", "/wc/store/v1/batch", True, []),
            ("GET", "/wc/store/v1/products", True, ["store_api", "catalogue_views"]),
            ("GET", "/wc/store/v1/products/12", False, ["store_api"]),
            ("GET", "/wp/v2/product", True, ["catalogue_views"]),
            ("GET", "/wp/v2/search", True, ["catalogue_views"]),
            ("GET", "/wp/v2/pages", True, []),
            ("POST", "/mizzey/v1/wishlist/items", True, ["wishlist_writes"]),
            ("DELETE", "/mizzey/v1/wishlist/items/4", False, ["wishlist_writes"]),
            ("GET", "/mizzey/v1/wishlist", True, []),
            ("GET", "/mizzey/v1/search/suggest", True, []),
            ("POST", "/mizzey/v1/stock", True, []),
            ("OPTIONS", "/wc/store/v1/cart", True, []),
        ]
        out = run("echo json_encode(array_map(static fn ($c) => RequestLimits::doors($c[0], $c[1], $c[2]), $input));", [c[:3] for c in cases])
        for case, doors in zip(cases, out):
            self.assertEqual(case[3], doors, case[:3])

    def test_only_signed_in_staff_and_scheduled_work_are_never_counted(self) -> None:
        body = r'''
        function user_can($user, $cap) { return in_array($cap, $user->caps, true); }
        function wp_doing_cron() { return $GLOBALS['cron']; }
        function is_user_logged_in() { return $GLOBALS['user']->caps !== null; }
        function wp_get_current_user() { return $GLOBALS['user']; }
        class WP_User { public function __construct(public ?array $caps) {} }
        require $argv[1] . '/StaffActivityLog.php';
        $of = static function (?array $caps, bool $cron = false): bool {
            $GLOBALS['cron'] = $cron;
            $GLOBALS['user'] = new WP_User($caps);
            return RequestLimits::exempt();
        };
        echo json_encode([$of(['edit_shop_orders']), $of(['manage_woocommerce']), $of(['read']), $of(null), $of(null, true), RequestLimits::exempt(true)]);
        '''
        self.assertEqual([True, True, False, False, True, True], run(body))

    def test_the_pages_counted_are_products_lists_and_searches(self) -> None:
        cases = [
            ({"product": "a", "post_type": "product", "name": "a"}, False, True), ({"product_cat": "home"}, False, True),
            ({"s": "lamp"}, False, True), ({"post_type": "product"}, False, True), ({"pagename": "shop"}, True, True),
            ({"taxonomy": "product_cat", "term": "home"}, False, True),
            ({"pagename": "cart"}, False, False), ({}, False, False), ({"category_name": "news"}, False, False),
            ({"rest_route": "/wc/store/v1/products", "s": "x"}, False, False), ({"sitemap": "posts"}, False, False),
        ]
        out = run("echo json_encode(array_map(static fn ($c) => CatalogueLimit::isCatalogue((array) $c[0], ['product_cat', 'product_tag'], $c[1]), $input));",
                  [c[:2] for c in cases])
        for case, counted in zip(cases, out):
            self.assertEqual(case[2], counted, case[0])

    def test_a_refused_page_is_429_with_a_wait_and_never_kept(self) -> None:
        code = source("Security/CatalogueLimit.php")
        for part in ("status_header(TooManyRequests::STATUS)", "TooManyRequests::headers(self::$refusal)", "no-store", "PageCache::doNotStore"):
            self.assertIn(part, code)

    def test_tracking_counts_the_address_and_then_the_order_asked(self) -> None:
        code = source("Accounts/TrackOrder.php")
        self.assertLess(code.index("RequestLimits::attempt(RequestLimits::TRACKING)"), code.index("RequestLimits::attempt(RequestLimits::TRACKED_ORDER,"))
        self.assertNotIn("WindowCounter", code)


SENTENCES = (
    "Too many attempts. Try again later.", "Too many reviews were sent. Please try again later.", "Please reload the page and try again.",
    "Too many requests. Please try again in a few minutes.", "Use at most %d characters.",
)


class Fr011(unittest.TestCase):
    def test_every_wishlist_write_asks_for_the_nonce(self) -> None:
        code = source("Wishlist/WishlistRoutes.php")
        writes = [line for line in code.splitlines() if "register_rest_route" in line and "'GET'" not in line]
        self.assertEqual(4, len(writes))
        for line in writes:
            self.assertIn("fromVisitorsPage", line)

    def test_the_public_writes_without_a_nonce_refuse_another_site(self) -> None:
        for name, route in (("Wishlist/RecentlyViewed.php", "/recently-viewed"), ("I18n/LanguagePreference.php", "/language"),
                            ("Accounts/SignInLink.php", "/sign-in-link")):
            code = source(name)
            registered = code[code.index("register_rest_route("):]
            self.assertIn(route, registered[:120], name)
            write = registered[registered.index("'POST'"):][:300]
            self.assertIn("InPlace::class, 'fromThisSite']", write, name)
            self.assertNotIn("__return_true", write, name)
        review = source("Reviews/ReviewEligibility.php")
        body = review[review.index("function checkPost("):review.index("function checkRest(")]
        self.assertLess(body.index("InPlace::sameOrigin()"), body.index("self::reasonFor("))

    def test_another_sites_request_gets_a_403(self) -> None:
        body = r"""
function home_url($path = '') { return 'https://shop.test' . $path; }
function site_url($path = '') { return 'https://shop.test' . $path; }
function wp_parse_url($url) { return parse_url($url); }
require $argv[1] . '/../Accounts/InPlace.php';
$clean = array_diff_key($_SERVER, ['HTTP_SEC_FETCH_SITE' => 1, 'HTTP_ORIGIN' => 1]);
echo json_encode(array_map(static function ($sent) use ($clean) {
    $_SERVER = (array) $sent + $clean;
    $answer = MizzeySite\Accounts\InPlace::fromThisSite();
    return $answer === true ? 200 : $answer->data['status'];
}, $input));
"""
        cases = [
            ({"HTTP_X": "none sent"}, 200), ({"HTTP_SEC_FETCH_SITE": "same-origin", "HTTP_ORIGIN": "https://shop.test"}, 200),
            ({"HTTP_SEC_FETCH_SITE": "cross-site"}, 403), ({"HTTP_SEC_FETCH_SITE": "same-site"}, 403),
            ({"HTTP_ORIGIN": "https://other.test"}, 403), ({"HTTP_ORIGIN": "null"}, 403),
        ]
        self.assertEqual([c[1] for c in cases], run(body, [c[0] for c in cases]))

    def test_lengths_count_characters_not_bytes(self) -> None:
        cases = [["م" * 100, 100], ["م" * 101, 100], ["  " + "a" * 100 + "  ", 100], ["\U0001F642" * 101, 100]]
        self.assertEqual([False, True, False, True],
                         run("echo json_encode(array_map(static fn ($c) => InputLengths::tooLong($c[0], $c[1]), $input));", cases))

    def test_the_caps_are_the_briefs(self) -> None:
        self.assertEqual([100, 200, 5000, 500], run("echo json_encode([InputLengths::NAME, InputLengths::ADDRESS, InputLengths::REVIEW, InputLengths::NOTE]);"))

    def test_the_store_api_refuses_a_long_address_as_its_address_error(self) -> None:
        body = ("$r = InputLengths::store_api(null, null, new WP_REST_Request($input[0], $input[1], $input[2]));"
                " echo json_encode($r instanceof WP_Error ? [$r->code, $r->data] : $r);")
        long_name = {"billing_address": {"first_name": "م" * 101, "address_1": "a"}}
        for route in ("/wc/store/v1/checkout", "/wc/store/checkout/55", "/wc/store/v1/cart/update-customer"):
            self.assertEqual(["rest_invalid_param", {"status": 400, "params": {"billing_address": "Use at most 100 characters."}}],
                             run(body, ["POST", route, long_name]), route)
        self.assertEqual("Use at most 200 characters.",
                         run(body, ["POST", "/wc/store/v1/checkout", {"shipping_address": {"address_1": "a" * 201}}])[1]["params"]["shipping_address"])
        self.assertIsNone(run(body, ["POST", "/wc/store/v1/checkout", {"billing_address": {"first_name": "م" * 100, "address_1": "ش" * 200}}]))
        self.assertIsNone(run(body, ["POST", "/wc/store/v1/cart/add-item", long_name]))

    def test_the_classic_checkout_and_address_form_name_the_field(self) -> None:
        errors = run("$e = new WP_Error(); InputLengths::classic_checkout($input, $e); echo json_encode($e->errors);",
                     {"billing_last_name": "a" * 101, "shipping_address_1": "a" * 200, "order_comments": "ن" * 501, "payment_method": "x" * 300})
        self.assertEqual({"billing_last_name_length", "order_comments_length"}, set(errors))
        notices = run("$_POST = $input; InputLengths::address_form(1, 'shipping'); echo json_encode($GLOBALS['notices']);",
                      {"shipping_address_2": "a" * 201, "billing_address_2": "a" * 201, "shipping_first_name": "a" * 100})
        self.assertEqual(["shipping_address_2"], list(notices))

    def test_the_stores_own_forms_refuse_instead_of_cutting(self) -> None:
        for name in ("Account/AddressBook.php", "Checkout/CheckoutAddress.php", "Checkout/CheckoutPayment.php", "Checkout/CheckoutShipping.php",
                     "Accounts/RegistrationForm.php", "Accounts/CompleteProfile.php", "Reviews/ReviewEligibility.php"):
            self.assertIn("InputLengths::", source(name), name)
        self.assertNotIn("mb_substr", source("Checkout/CheckoutShipping.php"))
        self.assertRegex(source("Accounts/Profile.php"), r"'account_display_name' => 250")

    def test_a_line_break_from_a_form_counts_once(self) -> None:
        cases = [["a\r\n" * 50 + "b", 101], ["a\r\n" * 50 + "bc", 101], ["a\r" * 50 + "b", 101], ["a\n" * 50 + "b", 101]]
        self.assertEqual([False, True, False, False],
                         run("echo json_encode(array_map(static fn ($c) => InputLengths::tooLong($c[0], $c[1]), $input));", cases))

    def test_one_rule_measures_the_note_at_every_door(self) -> None:
        cases = {"n" * 500: False, "n" * 501: True, "<b>" + "n" * 500 + "</b>": False, "a < b " + "n" * 494: False, "a < b " + "n" * 495: True,
                 "a\r\n" * 200: False, "\u0646" * 500: False}
        self.assertEqual(list(cases.values()), run("echo json_encode(array_map([InputLengths::class, 'noteTooLong'], $input));", list(cases)))
        self.assertEqual({}, dict(run("$e = new WP_Error(); InputLengths::classic_checkout(['order_comments' => $input], $e); echo json_encode($e->errors);",
                                      "<b>" + "n" * 500 + "</b>") or {}))
        payment, shipping = source("Checkout/CheckoutPayment.php"), source("Checkout/CheckoutShipping.php")
        for code in (payment, shipping):
            self.assertIn("InputLengths::noteTooLong(", code)
            self.assertNotIn("tooLong($note", code)
        self.assertIn("'mizzey_checkout_note' => 'note'", payment, "refused on Review, not on Shipping")
        page = (ROOT / "mizzey-theme/inc/checkout-page.php").read_text(encoding="utf-8")
        self.assertIn("esc_textarea(CheckoutShipping::typed())", page, "the refused note stays in its field")

    def test_two_allowed_names_always_split_into_two_allowed_names(self) -> None:
        body = ("require $argv[1] . '/../Checkout/CheckoutAddress.php';"
                " $m = new ReflectionMethod(MizzeySite\\Checkout\\CheckoutAddress::class, 'name'); $m->setAccessible(true);"
                " echo json_encode(array_map(static fn ($n) => array_values($m->invoke(null, $n)), $input));")
        first, last = " ".join(["ab"] * 33) + "c", " ".join(["cd"] * 33) + "e"
        self.assertEqual((99, 99), (len(first), len(last)))
        names = [first + " " + last, "a" * 100 + " " + "b" * 100, "Mona Adel Ahmed", "\u0639\u0628\u062f \u0627\u0644\u0631\u062d\u0645\u0646 \u0639\u0644\u064a"]
        out = run(body, names)
        for full, (one, two) in zip(names, out):
            self.assertEqual(full, f"{one} {two}")
            self.assertLessEqual(max(len(one), len(two)), 100, full)
        self.assertEqual(["Mona", "Adel Ahmed"], out[2])
        self.assertEqual("\u0639\u0644\u064a", out[3][1])
        self.assertEqual(201, run("echo InputLengths::FULL_NAME;"))
        self.assertIn("InputLengths::FULL_NAME", source("Checkout/CheckoutAddress.php"))

    def test_the_review_form_carries_a_nonce_and_a_refusal_goes_back_to_the_product(self) -> None:
        code = source("Reviews/ReviewEligibility.php")
        self.assertIn("add_action('pre_comment_on_post', [self::class, 'checkForm']", code)
        form = code[code.index("function checkForm("):code.index("function checkPost(")]
        for part in ("InPlace::sameOrigin()", "wp_verify_nonce(", "self::sendBack((int) $postId, self::AGAIN)"):
            self.assertIn(part, form)
        self.assertNotIn("wp_die", form)
        self.assertIn("ReviewEligibility::nonceField()", source("Storefront/ProductDetails.php"))
        self.assertLess(code.index("RequestLimits::ACCOUNT_REVIEWS"), code.index("RequestLimits::attempt(RequestLimits::REVIEWS)"))

    def test_a_refused_lookup_says_later_and_not_that_the_order_is_missing(self) -> None:
        page = (ROOT / "mizzey-theme/inc/account-tracking.php").read_text(encoding="utf-8")
        self.assertIn("Too many attempts. Try again later.", page)
        self.assertEqual(2, page.count("$answer['refused'] ?? null"), "the notice and the announcement")

    def test_every_new_sentence_has_its_arabic(self) -> None:
        catalogue = (ROOT / "mizzey-site/languages/mizzey-site-ar.l10n.php").read_text(encoding="utf-8")
        for text in SENTENCES:
            found = re.search(re.escape("'" + text + "'") + r"=>'([^']+)'", catalogue)
            self.assertTrue(found, text)
            self.assertRegex(found.group(1), "[\u0600-\u06ff]", text)

    def test_every_script_that_writes_the_wishlist_sends_the_nonce(self) -> None:
        for path in (SITE / "Storefront/blocks/product-card/card-extras.js", SITE / "Storefront/product/buy/motion.js",
                     ROOT / "mizzey-theme/assets/js/wishlist-page.js"):
            self.assertTrue(re.search(r"X-Mizzey-Nonce", path.read_text(encoding="utf-8")), path.name)


if __name__ == "__main__":
    unittest.main()
