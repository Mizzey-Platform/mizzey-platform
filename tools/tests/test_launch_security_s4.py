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
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function absint($value) { return abs((int) $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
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
    public function suppress_errors($on = true) { return false; }
    public function prepare($sql, ...$values) { return [$sql, $values]; }
    private function failed() {
        if ($this->fails === 'throws') { throw new RuntimeException('gone'); }
        return $this->fails === 'false';
    }
    public function get_var($query) {
        $this->sent[] = $query[0];
        return $this->failed() ? null : ($this->rows[$query[1][0]][$query[1][1]][0] ?? null);
    }
    public function query($query) {
        [$sql, $v] = $query;
        $this->sent[] = $sql;
        if ($this->failed()) { return false; }
        if (str_starts_with($sql, 'DELETE')) { return 0; }
        $old = $this->rows[$v[0]][$v[1]][$v[2]] ?? null;
        $add = str_contains($sql, 'GREATEST') ? $v[3] : 1;
        $new = $old === null ? $add : (str_contains($sql, 'GREATEST') ? max($old, $v[3]) : $old + 1);
        $this->rows[$v[0]][$v[1]][$v[2]] = $new;
        if ($old !== null) { $this->insert_id = $new; }
        return $old === null ? 1 : 2;
    }
}
$GLOBALS['options'] = ['mizzey_request_counts_schema' => '1'];
$GLOBALS['notices'] = [];
$wpdb = new Table();
require $argv[1] . '/../Accounts/CustomerKey.php';
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'RequestLimits', 'RequestCounts', 'LimitSettings', 'Limiter', 'CatalogueLimit', 'InputLengths'] as $file) {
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
$limit = new Limit('t', Limit::ADDRESS, 3, 60, 't', '', true);
$ask = static fn (string $key, int $now) => RequestCounts::attempt($limit, $key, $now);
$told = static fn ($v) => [$v->allowed, $v->retryAfter, $v->counted];
"""


class Counters(unittest.TestCase):
    def test_k1_the_number_is_served_and_the_next_waits_one_window(self) -> None:
        out = run(COUNT + "$o = []; foreach ([600, 601, 602, 603, 640, 662, 663] as $now) { $o[] = $told($ask('a', $now)); }"
                  " echo json_encode($o);")
        self.assertEqual([True, True, True, False, False, False, True], [row[0] for row in out])
        self.assertEqual([60, 23, 1], [row[1] for row in out[3:6]], "a flood does not extend the hold")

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
        self.assertEqual([True, False], run("$_SERVER['REMOTE_ADDR'] = '172.18.0.3'; for ($i = 0; $i < 200; $i++) { $v = Limiter::attempt('cart_changes'); }"
                                            " echo json_encode([$v->allowed, $v->counted]);"))


class Fr005And006Limits(unittest.TestCase):
    def test_the_numbers_are_the_briefs_and_each_is_a_setting(self) -> None:
        out = run("$o = []; foreach (LimitSettings::all() as $n => $l) { $o[$n] = [$l->number, $l->window, $l->key]; } echo json_encode($o);")
        self.assertEqual({
            "cart_changes": [60, 60, "address"], "checkout_submissions": [10, 60, "address"],
            "store_api": [120, 60, "address"], "order_tracking": [10, 900, "address"],
            "review_submissions": [5, 3600, "address"], "wishlist_writes": [60, 60, "address"],
            "catalogue_views": [300, 60, "address"],
        }, {name: out[name] for name in out if name in {
            "cart_changes", "checkout_submissions", "store_api", "order_tracking", "review_submissions", "wishlist_writes", "catalogue_views"}})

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

    def test_tracking_keeps_one_count(self) -> None:
        code = source("Accounts/TrackOrder.php")
        self.assertIn("RequestLimits::attempt(RequestLimits::TRACKING)", code)
        self.assertNotIn("WindowCounter", code)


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
        self.assertRegex(source("Accounts/Profile.php"), r"'account_display_name' => 100")

    def test_every_script_that_writes_the_wishlist_sends_the_nonce(self) -> None:
        for path in (SITE / "Storefront/blocks/product-card/card-extras.js", SITE / "Storefront/product/buy/motion.js",
                     ROOT / "mizzey-theme/assets/js/wishlist-page.js"):
            self.assertTrue(re.search(r"X-Mizzey-Nonce", path.read_text(encoding="utf-8")), path.name)


if __name__ == "__main__":
    unittest.main()
