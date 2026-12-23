"""Spec 072 slice 4 (D1 to D8, F3): which sentence a cart line carries and which lines hold Checkout.

`MizzeySite\\Cart\\CartAttention` reads the stock answer CartStock already has for a line (known, enough for its
quantity, enough for one more, any at all) and the price the line was added at, and gives the line one state: too many
(D2), out of stock (D3), not confirmed (D5), the price changed (D6), at its limit (D1) or nothing. Too many, out of stock
and not confirmed hold Checkout (D8); the limit and a changed price do not. The notice above the lines (D7, the closed
14 December round) is one grouped notice when several things need the shopper at once; a lone line says so on its line
only, and an item gone from the shop (D4) or a quantity lowered when carts joined (F3) alone is a notice of its own. No stock figure goes in.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

RUN = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartAttention as A;
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as [$call, $args]) {
    $out[] = A::$call(...$args);
}
echo json_encode($out);
"""


# The cart's session, WooCommerce's notices, and a drop said in WC_Cart_Session's order: the filter, the notice, the action.
DROPS = r"""
define('ABSPATH', __DIR__);
function __($t, $d = null) { return $t; }
function add_action($hook, $call, ...$a) { $GLOBALS['hooks'][$hook] = $call; }
function add_filter($hook, $call, ...$a) { $GLOBALS['hooks'][$hook] = $call; }
function apply_filters($hook, $value, ...$a) { return 'wpml_object_id' === $hook ? ($GLOBALS['language'] === 'ar' ? $value % 100 + 100 : $value % 100) : $value; }
function get_post_type($id) { return 'product'; }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function wp_doing_ajax() { return $GLOBALS['ajax'] ?? false; }
class WP_REST_Request { public function __construct(private string $route) {} public function get_route() { return $this->route; } public function get_method() { return $_SERVER['REQUEST_METHOD'] ?? 'GET'; } }
class WC_Product { public function __construct(private int $id) {}
    public function get_id() { return $this->id; } public function get_name() { return [1 => 'Mug', 2 => 'Lamp', 101 => 'كوب', 102 => 'مصباح'][$this->id]; }
    public function is_sold_individually() { return false; }
    public function is_purchasable() { return 2 !== $this->id % 100; } }
class WC_Cart { public array $cart_contents = []; public function get_cart() { return $this->cart_contents; } public function is_empty() { return [] === $this->cart_contents; } }
final class Session { public array $all = []; public function get($k, $d = null) { return $this->all[$k] ?? $d; } public function set($k, $v) { $this->all[$k] = $v; } }
final class Woo { public $session; public $cart; }
$GLOBALS['woo'] = new Woo(); $GLOBALS['woo']->session = new Session(); $GLOBALS['woo']->cart = new WC_Cart(); $GLOBALS['language'] = 'en';
function WC() { return $GLOBALS['woo']; }
function wc_get_product($id) { return $id > 0 ? new WC_Product($id) : false; }
function wc_get_notices() { return WC()->session->get('wc_notices', []); }
function wc_set_notices($n) { WC()->session->set('wc_notices', $n); }
function wc_add_notice($text, $kind = 'success', $data = []) { if ($text) { $all = wc_get_notices(); $all[$kind][] = ['notice' => $text, 'data' => $data]; wc_set_notices($all); } }
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartAttention as A;
A::register();
function changed($key, $id) { $h = $GLOBALS['hooks'];
    wc_add_notice(($h['woocommerce_cart_item_removed_because_modified_message'])('WooCommerce says so', new WC_Product($id)), 'notice');
    ($h['woocommerce_remove_cart_item_from_session'])($key, ['product_id' => $id, 'variation_id' => 0]); }
function unsold($key, $id) { wc_add_notice('can no longer be purchased', 'error'); ($GLOBALS['hooks']['woocommerce_remove_cart_item_from_session'])($key, ['product_id' => $id, 'variation_id' => 0]); }
"""


def drops(work: str):
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", DROPS + work, str(SRC)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode or not done.stdout.startswith(("[", "{")):
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


# A sign-in that joins two carts of the lines given (record and quantity), with what stock the source confirms.
LOWERS = r"""
eval('namespace MizzeySite\\Stock; final class StockIdentity { public static function resolve($r) { return null; } }
    final class StockGateway { public static function make() { return new self(); }
        public function level($r) { $n = $GLOBALS["stock"][$r] ?? null; return new class($n) { public function __construct(public $quantity) {} public function isKnown() { return null !== $this->quantity; } }; } }');
eval('namespace MizzeySite\\Cart; final class CartLines { public static function combine($lines) { return $lines; } }');
function get_current_user_id() { return 7; } function get_current_blog_id() { return 1; }
function get_user_meta() { return ['cart' => $GLOBALS['saved']]; } function update_user_meta() {} function delete_user_meta() {}
require $argv[1] . '/Cart/CartMerge.php';
use MizzeySite\Cart\CartMerge as M;
M::register();
function lines($all) { $out = []; foreach ($all as $id => $n) { $out["k$id"] = ['product_id' => $id, 'variation_id' => 0, 'quantity' => $n]; } return $out; }
function join_carts($saved, $guest, $stock) {
    $GLOBALS['saved'] = lines($saved); $GLOBALS['stock'] = $stock; WC()->session->set('cart', lines($guest));
    M::migrated('g', 7); M::merge(); WC()->cart->cart_contents = WC()->session->get('cart'); }
"""


def lowers(work: str):
    return drops(LOWERS + work)


def run(calls: list[list]) -> list:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SRC)], input=json.dumps(calls), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class CartAttentionTest(unittest.TestCase):
    def test_d1_d2_d3_d5_stock_states_from_the_answer(self):
        # stock(known, enough for the quantity, enough for one more, any at all)
        got = run([
            ["stock", [True, True, True, True]],
            ["stock", [True, True, False, True]],
            ["stock", [True, False, False, True]],
            ["stock", [True, False, False, False]],
            ["stock", [False, False, False, False]],
        ])
        self.assertEqual(got, ["", "limit", "over", "out", "unconfirmed"])

    def test_d2_d3_d5_hold_checkout_d1_d6_do_not(self):
        got = run([["holds", [s]] for s in ["over", "out", "unconfirmed", "limit", "price", ""]])
        self.assertEqual(got, [True, True, True, False, False, False])

    def test_d1_d2_plus_is_off_d3_has_no_stepper_d5_plus_works(self):
        got = run([["plusOff", [s]] for s in ["limit", "over", "unconfirmed", "price", ""]])
        self.assertEqual(got, [True, True, False, False, False])

    def test_d6_price_changed_since_added_either_way_and_never_without_a_record(self):
        got = run([
            ["changed", [3400.0, 3500.0]],
            ["changed", [3500.0, 3400.0]],
            ["changed", [3500.0, 3500.0]],
            ["changed", [3500.0, 3500.001]],
            ["changed", [None, 3500.0]],
        ])
        self.assertEqual(got, [True, True, False, False, False])

    def test_d6_a_stock_problem_wins_over_the_price_and_the_price_over_the_limit(self):
        got = run([
            ["state", ["over", 3400.0, 3500.0]],
            ["state", ["unconfirmed", 3400.0, 3500.0]],
            ["state", ["limit", 3400.0, 3500.0]],
            ["state", ["limit", 3500.0, 3500.0]],
            ["state", ["", 3400.0, 3500.0]],
            ["state", ["", None, 3500.0]],
        ])
        self.assertEqual(got, ["over", "unconfirmed", "price", "limit", "price", ""])

    def test_d7_rows_are_the_stock_problems_and_the_price_never_the_limit(self):
        got = run([["listed", [s]] for s in ["over", "out", "unconfirmed", "price", "limit", ""]])
        self.assertEqual(got, [True, True, True, True, False, False])

    def test_d7_d4_f3_one_grouped_notice_for_several_a_lone_line_on_its_line_d4_or_f3_alone_their_own(self):
        # form(line rows, items gone from the shop, quantities lowered when carts joined)
        got = run([
            ["form", [0, 0, 0]],
            ["form", [1, 0, 0]],
            ["form", [2, 0, 0]],
            ["form", [0, 1, 0]],
            ["form", [0, 0, 1]],
            ["form", [0, 1, 1]],
            ["form", [0, 0, 2]],
            ["form", [1, 1, 0]],
        ])
        self.assertEqual(got, ["", "", "grouped", "gone", "lowered", "grouped", "grouped", "grouped"])

    def test_a_dropped_item_is_kept_apart_from_woocommerces_one_time_notices(self):
        # A product page prints WooCommerce's notices and clears them (its Store Notices block), one fetched ahead too.
        said = drops("wc_add_notice('Note', 'notice'); changed('a', 1); unsold('b', 2); $all = wc_get_notices(); wc_set_notices([]); echo json_encode([$all, A::dropped()]);")
        self.assertEqual({"error": [], "notice": [{"notice": "Note", "data": []}]}, said[0])
        self.assertEqual({"changed": ["Mug"], "gone": ["Lamp"]}, said[1])

    def test_a_dropped_item_is_told_once(self):
        self.assertEqual([{"changed": ["Mug"], "gone": []}, {"changed": [], "gone": []}],
                         drops("changed('a', 1); changed('a', 1); echo json_encode([A::dropped(), A::dropped()]);"))

    def test_a_request_no_shopper_sees_never_spends_a_dropped_item(self):
        for unseen in ("$_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] = 'prefetch'", "$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender'",
                       "$_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty'", "$GLOBALS['ajax'] = true", "define('REST_REQUEST', true)"):
            with self.subTest(unseen):
                got = drops(f"changed('a', 1); {unseen}; echo json_encode([A::dropped(), WC()->session->get(A::DROPPED)]);")
                self.assertEqual({"changed": [], "gone": []}, got[0])
                self.assertEqual(["a"], list(got[1]))

    def test_a_page_changed_in_place_is_a_page_the_shopper_sees(self):
        self.assertEqual({"changed": ["Mug"], "gone": []}, drops("""changed('a', 1); $_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] = 'navigate'; $_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty';
            echo json_encode(A::dropped());"""))

    def test_the_cart_pages_own_answer_in_place_says_it(self):
        # The cart page asks with X-Mizzey-Cart and paints the notices the answer brings.
        self.assertEqual({"changed": ["Mug"], "gone": []}, drops("""changed('a', 1); define('REST_REQUEST', true); $_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty'; $_SERVER['HTTP_X_MIZZEY_CART'] = '1';
            echo json_encode(A::dropped());"""))

    def test_a_refused_place_order_says_it_and_no_other_answer_of_the_checkout_does(self):
        # The checkout paints the sentence of its own refused post (specs/074 FR-004); a cart it reads paints none.
        kept = ("changed('a', 1); define('REST_REQUEST', true); $_SERVER['HTTP_X_MIZZEY_CHECKOUT'] = '1'; $_SERVER['REQUEST_METHOD'] = '%s';"
                "$GLOBALS['hooks']['rest_request_before_callbacks'](null, null, new WP_REST_Request('%s')); echo json_encode(A::dropped());")
        self.assertEqual({"changed": ["Mug"], "gone": []}, drops(kept % ("POST", "/wc/store/v1/checkout")))
        for method, route in (("GET", "/wc/store/v1/cart"), ("POST", "/wc/store/v1/cart/apply-coupon"), ("POST", "/wc/store/v1/cart/select-shipping-rate"),
                              ("POST", "/wc/store/v1/checkout/12"), ("POST", "/mizzey/v1/checkout")):
            with self.subTest(route):
                self.assertEqual({"changed": [], "gone": []}, drops(kept % (method, route)))

    def test_a_dropped_item_is_named_in_the_pages_language(self):
        self.assertEqual({"changed": ["كوب"], "gone": ["مصباح"]}, drops("changed('a', 1); unsold('b', 2); $GLOBALS['language'] = 'ar'; echo json_encode(A::dropped());"))

    def test_an_item_the_shopper_added_again_is_not_said_to_be_gone(self):
        self.assertEqual({"changed": [], "gone": ["Lamp"]}, drops("changed('a', 1); unsold('b', 2); $GLOBALS['hooks']['woocommerce_add_to_cart']('a', 1); echo json_encode(A::dropped());"))

    def test_a_deleted_product_is_still_said(self):
        # WooCommerce skips its line without a word or a hook: found once the cart has loaded, never a line it holds.
        self.assertEqual({"changed": [], "gone": ["-"]}, drops("""WC()->cart->cart_contents = ['b' => ['product_id' => 1]];
            WC()->session->set('cart', ['a' => ['product_id' => -5, 'variation_id' => 0, 'quantity' => 1], 'b' => ['product_id' => 1, 'variation_id' => 0, 'quantity' => 1]]);
            $GLOBALS['hooks']['woocommerce_cart_loaded_from_session'](WC()->cart); echo json_encode(A::dropped());"""))

    def test_an_emptied_cart_has_nothing_left_to_say(self):
        nothing = {"changed": [], "gone": []}
        self.assertEqual(nothing, drops("changed('a', 1); $GLOBALS['hooks']['woocommerce_cart_emptied'](); echo json_encode(A::dropped());"))

    def test_f3_a_lowered_quantity_is_kept_apart_from_woocommerces_notices_and_told_once(self):
        self.assertEqual([[], [[1, "Mug"]], []], lowers("join_carts([1 => 1], [1 => 1], [1 => 1]); echo json_encode([wc_get_notices(), M::lowered(), M::lowered()]);"))

    def test_f3_a_request_no_shopper_sees_never_spends_a_lowered_quantity(self):
        for unseen in ("$_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] = 'prefetch'", "$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender'",
                       "$_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty'", "$GLOBALS['ajax'] = true", "define('REST_REQUEST', true)"):
            with self.subTest(unseen):
                got = lowers(f"join_carts([1 => 1], [1 => 1], [1 => 1]); {unseen}; echo json_encode([M::lowered(), WC()->session->get(M::LOWERED)]);")
                self.assertEqual([], got[0])
                self.assertTrue(got[1])

    def test_f2_a_page_fetched_ahead_does_not_say_the_carts_are_together(self):
        ahead = "$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender'"
        self.assertEqual([False, True], lowers(f"defined('DAY_IN_SECONDS') || define('DAY_IN_SECONDS', 86400); WC()->session->set(M::TOGETHER, time()); {ahead}; $first = M::together(); unset($_SERVER['HTTP_SEC_PURPOSE']); echo json_encode([$first, M::together()]);"))

    def test_f3_a_lowered_item_is_named_in_the_pages_language(self):
        self.assertEqual([[1, "كوب"]], lowers("join_carts([1 => 1], [1 => 1], [1 => 1]); $GLOBALS['language'] = 'ar'; echo json_encode(M::lowered());"))

    def test_f3_a_lowered_line_that_left_the_cart_or_an_emptied_cart_has_nothing_to_say(self):
        two = "join_carts([1 => 1, 2 => 1], [1 => 1], [1 => 1]);"
        # However it left: removed, saved for later, dropped by WooCommerce.
        self.assertEqual([], lowers(two + "unset(WC()->cart->cart_contents['k1']); echo json_encode(M::lowered());"))
        self.assertEqual([[1, "Mug"]], lowers(two + "unset(WC()->cart->cart_contents['k2']); $GLOBALS['hooks']['woocommerce_cart_item_removed'](); echo json_encode(M::lowered());"))
        self.assertEqual([], lowers(two + "$GLOBALS['hooks']['woocommerce_cart_emptied'](); echo json_encode(M::lowered());"))

    def test_f3_an_item_lowered_to_none_is_still_said_until_the_shopper_empties_the_cart(self):
        none = "join_carts([1 => 1, 2 => 1], [1 => 1], [1 => 0]);"
        self.assertEqual([[1, "Mug"]], lowers(none + "echo json_encode(M::lowered());"))
        self.assertEqual([], lowers(none + "WC()->cart->cart_contents = []; $GLOBALS['hooks']['woocommerce_cart_item_removed'](); echo json_encode(M::lowered());"))


if __name__ == "__main__":
    unittest.main()
