"""Spec 072 slices 4 and 5, the review round: what the cart's lines and totals must keep, checked without a database.

- One item stays one line when WooCommerce Multilingual names it again after a language switch, though every line now
  carries the price it was added at (CART-14, 018's one-line rule, with 072 D6's record).
- The stock state of each line is there for the mini cart even when the Store API never reached
  `woocommerce_check_cart_items` (it stops at its own stock check first), and it is worked out without a notice.
- The limit (D1) is WooCommerce's "sold one at a time" only, never its stock field (D-19: stock comes from the stock
  source alone).
- With a line out of stock and a code, the summary's rows add up to its total (D3).
- A lone line that needs the shopper says so on its line only; the grouped notice is for several (D7).
- The summary says "Total" only when its Delivery row shows a price or "Free" (FR-005).
- A held Checkout leads nowhere (D8): the mini cart's has no address while held, and a held cart typed into the checkout
  address goes back to the cart.
- The mini cart's grouped notice is drawn as C1-Mini-Cart draws it: a 4 by 4 Muted dot 8 before each name, rows 24
  high, the name's underline 3 below it (the cart page's own list).
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
THEME = ROOT / "mizzey-theme" / "inc"


def php(code: str, payload: object = None) -> object:
    binary = shutil.which("php")
    if binary is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([binary, "-r", code, str(SRC), str(THEME)], input=json.dumps(payload), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


LINES = r"""
namespace MizzeySite\Catalogue { final class CanonicalProduct { public static function of(int $id) { return null; } } }
namespace {
define('ABSPATH', __DIR__);
function wp_json_encode($v) { return json_encode($v); }
require $argv[1] . '/Cart/CartLines.php';
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartLines;
use MizzeySite\Cart\CartAttention;
echo json_encode([
    CartLines::id('wc-own-name', 5, 0, [], [CartAttention::ADDED => 3400.0]),
    CartLines::id('wc-own-name', 5, 0, [], ['another_plugins_engraving' => 'A.B.']),
    md5('5'),
]);
}
"""

STOCK = r"""
namespace MizzeySite\Stock {
final class StockItem { public function __construct(public readonly int $id) {} }
final class StockAnswer {
    public function __construct(public readonly ?int $quantity) {}
    public function isKnown(): bool { return null !== $this->quantity; }
    public function sellable(int $q): bool { return null !== $this->quantity && $this->quantity >= $q; }
}
final class StockIdentity { public static function resolve(int $id): ?StockItem { return new StockItem($id); } }
final class StockGateway {
    public static int $asked = 0;
    public static array $levels = [];
    public static function make(): self { return new self(); }
    public function level(int $id): StockAnswer { self::$asked++; return new StockAnswer(self::$levels[$id] ?? null); }
}
}
namespace {
define('ABSPATH', __DIR__);
class WC_Product { public function __construct(private string $name) {} public function get_name() { return $this->name; } }
class WC_Cart { public array $lines = []; public function get_cart() { return $this->lines; } }
$GLOBALS['notices'] = 0;
function WC() { static $wc; return $wc ??= (object) ['cart' => new WC_Cart()]; }
function apply_filters($hook, $value) { return $value; }
function __($text) { return $text; }
function wc_add_notice() { $GLOBALS['notices']++; }
require $argv[1] . '/Cart/CartAttention.php';
require $argv[1] . '/Cart/CartStock.php';
use MizzeySite\Cart\CartStock;
use MizzeySite\Stock\StockGateway;
StockGateway::$levels = [11 => 0, 12 => 1, 13 => 9];
WC()->cart->lines = [
    'a' => ['data' => new WC_Product('Kettle'), 'product_id' => 11, 'variation_id' => 0, 'quantity' => 1],
    'b' => ['data' => new WC_Product('Lamp'), 'product_id' => 12, 'variation_id' => 0, 'quantity' => 2],
    'c' => ['data' => new WC_Product('Mug'), 'product_id' => 13, 'variation_id' => 0, 'quantity' => 1],
];
$first = CartStock::states();
$asked = StockGateway::$asked;
$again = CartStock::states();
$askedAgain = StockGateway::$asked;
WC()->cart->lines['b']['quantity'] = 1;
$changed = CartStock::states();
echo json_encode([$first, $asked, $askedAgain, $changed, $GLOBALS['notices']]);
}
"""

LIMIT = r"""
define('ABSPATH', __DIR__);
class WC_Product {
    public function __construct(private bool $one, private int $max) {}
    public function get_price() { return 100; }
    public function is_sold_individually() { return $this->one; }
    public function get_max_purchase_quantity() { return $this->max; }
}
class WC_Cart { public array $cart_contents = []; }
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartAttention;
$cart = new WC_Cart();
$cart->cart_contents = [
    'stock-field' => ['data' => new WC_Product(false, 3), 'quantity' => 3, CartAttention::ADDED => 100.0],
    'one-at-a-time' => ['data' => new WC_Product(true, 1), 'quantity' => 1, CartAttention::ADDED => 100.0],
];
echo json_encode(array_map(static fn ($one) => [$one['state'], $one['plus_off']], CartAttention::lines($cart, [])));
"""

SHARES = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartAttention;
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $args) {
    $out[] = CartAttention::shares(...$args);
}
echo json_encode($out);
"""

KNOWN = r"""
define('ABSPATH', __DIR__);
function add_action() {}
function add_filter() {}
require $argv[2] . '/cart-page.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $args) {
    $out[] = \MizzeySite\Theme\CartPage\delivery_known(...$args);
}
echo json_encode($out);
"""

AWAY = r"""
define('ABSPATH', __DIR__);
function add_action() {}
function add_filter() {}
require $argv[2] . '/checkout-page.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $args) {
    $out[] = \MizzeySite\Theme\Checkout\held_away(...$args);
}
echo json_encode($out);
"""


ASKED = r"""
namespace MizzeySite\Cart {
final class CartStock { public static int $asked = 0; public static function states(): array { self::$asked++; return []; } }
final class CartAttention { public static function lines($cart, array $states): array { return []; } }
}
namespace {
define('ABSPATH', __DIR__);
function add_action() {}
function add_filter() {}
final class T072Cart { public function is_empty(): bool { return false; } }
function WC() { return (object) ['cart' => new T072Cart()]; }
$GLOBALS['t072_checkout'] = false;
function is_checkout(): bool { return $GLOBALS['t072_checkout']; }
function is_wc_endpoint_url($name = ''): bool { return false; }
require $argv[2] . '/checkout-page.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as [$checkout, $method]) {
    $GLOBALS['t072_checkout'] = $checkout;
    $_SERVER['REQUEST_METHOD'] = $method;
    \MizzeySite\Cart\CartStock::$asked = 0;
    \MizzeySite\Theme\Checkout\away();
    $out[] = \MizzeySite\Cart\CartStock::$asked;
}
echo json_encode($out);
}
"""

CUT = r"""
namespace {
define('ABSPATH', __DIR__);
class WP_REST_Request implements ArrayAccess {
    public function __construct(private string $route, private array $p = []) {}
    public function get_route() { return $this->route; }
    public function offsetExists($k): bool { return isset($this->p[$k]); }
    public function offsetGet($k): mixed { return $this->p[$k] ?? null; }
    public function offsetSet($k, $v): void {}
    public function offsetUnset($k): void {}
}
class WC_Product { public function __construct(private string $n) {} public function get_title() { return $this->n; } }
class WC_Cart { public array $cart_contents = []; public int $saved = 0; public function set_session() { $this->saved++; } }
class T072Session { public array $d = []; public function get($k) { return $this->d[$k] ?? null; } public function set($k, $v) { $this->d[$k] = $v; } }
function WC() { static $wc; return $wc ??= (object) ['cart' => new WC_Cart(), 'session' => new T072Session()]; }
function wp_strip_all_tags($t) { return $t; }
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartAttention as A;
WC()->cart->cart_contents = ['k' => ['data' => new WC_Product('Kettle'), 'quantity' => 2], 'j' => ['data' => new WC_Product('Jug'), 'quantity' => 1]];
$ask = static fn (string $route, array $p = []) => A::asked(null, null, new WP_REST_Request($route, $p));
$out = [];
// The shopper asks for 1, the line is set to 2 (its least): their own change, never "We lowered".
$ask('/wc/store/v1/cart/update-item', ['key' => 'k', 'quantity' => 1]);
A::cut('k', 2, 5);
$out['own_below'] = WC()->session->get(A::CUT);
// The shopper asks for 4, the Store API lowers it to 3: said.
$ask('/wc/store/v1/cart/update-item', ['key' => 'k', 'quantity' => 4]);
A::cut('k', 3, 4);
$out['read_lowered'] = WC()->session->get(A::CUT)['page'] ?? [];
// A read lowers both lines; then the shopper changes k: k is no longer to be said, j still is.
$ask('/wc/store/v1/cart');
A::cut('j', 1, 3);
$ask('/wc/store/v1/cart/update-item', ['key' => 'k', 'quantity' => 1]);
$out['after_change'] = WC()->session->get(A::CUT);
$ask('/wc/store/v1/cart');
A::cut('k', 1, 2);
$ask('/wc/store/v1/cart/remove-item', ['key' => 'k']);
$out['after_remove'] = WC()->session->get(A::CUT);
// A prefetch spends nothing: take() and seen() wait for the page that is shown.
$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender';
$out['prefetch_take'] = A::take('page');
$out['prefetch_kept'] = WC()->session->get(A::CUT);
A::seen(WC()->cart, ['k' => ['state' => A::PRICE, 'now' => 9.0]]);
$out['prefetch_saved'] = WC()->cart->saved;
unset($_SERVER['HTTP_SEC_PURPOSE']);
$_SERVER['HTTP_PURPOSE'] = 'prefetch';
$out['purpose_take'] = A::take('mini');
unset($_SERVER['HTTP_PURPOSE']);
$out['take'] = A::take('page');
A::seen(WC()->cart, ['k' => ['state' => A::PRICE, 'now' => 9.0]]);
$out['saved'] = WC()->cart->saved;
echo json_encode($out);
}
"""

# The mini cart's script with the Interactivity API and the browser stubbed: answers are given by hand.
MINI_STUBS = r"""
const T = { fetches: [] };
globalThis.CustomEvent = class { constructor( type, o ) { this.type = type; this.detail = o && o.detail; } };
globalThis.document = {
	documentElement: { dir: 'ltr', lang: 'en' },
	head: { appendChild( link ) { setTimeout( () => link.onload && link.onload(), 0 ); } },
	dispatchEvent() {}, querySelector() { return null; }, querySelectorAll() { return []; }, getElementById() { return null; },
	createElement( tag ) {
		if ( tag !== 'textarea' ) return { remove() {} };
		const area = {};
		Object.defineProperty( area, 'innerHTML', { set( v ) { area.value = v; } } );
		return area;
	},
};
globalThis.window = { matchMedia: () => ( { matches: false, addEventListener() {} } ), addEventListener() {}, sessionStorage: { getItem: () => null, setItem() {} } };
globalThis.getComputedStyle = () => ( { getPropertyValue: () => '' } );
globalThis.fetch = ( url, options ) => new Promise( ( done ) => T.fetches.push( { url, options, done } ) );
const store = ( ns, def ) => def;
const getContext = () => ( {} );
const getElement = () => ( {} );
"""

MINI_RUN = r"""
const tick = () => new Promise( ( done ) => setTimeout( done, 5 ) );
const prices = { price: '4000', currency_minor_unit: 2, currency_thousand_separator: ',', currency_decimal_separator: '.', currency_prefix: 'EGP', currency_suffix: '' };
const item = ( key, name ) => ( { key, name, quantity: 1, prices, quantity_limits: {}, totals: {}, images: [], variation: [] } );
const cart = ( attention ) => ( { items: [ item( 'a', 'Kettle' ), item( 'b', 'Lamp' ) ], items_count: 2, totals: { currency_minor_unit: 2 }, extensions: { mizzey: { attention } } } );
const answer = ( at, status, body ) => T.fetches[ at ].done( { ok: status < 400, status, headers: { get: () => null }, json: async () => body } );
const lines = () => state.lines.map( ( l ) => [ l.key, l.state, l.cut, l.saysState, l.says ] );
state.words = {
	says: { price: 'The price changed from %1$s to %2$s since you added it.', limit: 'You have reached the limit for this item.' },
	reasons: { price: ': the price changed' }, lowered: 'We lowered the quantity of %s to what is available.',
	remove: 'Remove %s', listSep: ', ', items: { one: '%d item', other: '%d items' }, error: 'Error', amount: '%s more', percent: '%d%', reached: 'Free', reachedAlt: 'Free',
};
state.rest = '/wp-json/wc/store/v1/';
( async () => {
	const out = {};
	// U3: a cut line keeps its own state; the cut is its own field, said in F3's words.
	apply( cart( { lines: { b: 'limit' }, cut: { a: 'Kettle', b: 'Lamp' } } ) );
	out.cut = lines();
	// A load replaced by a newer one: its one-time words are kept for the next cart drawn, then said once.
	load();
	load();
	answer( 1, 200, cart( {} ) );
	await tick();
	answer( 0, 200, cart( { lines: { a: 'price' }, was: { a: '5000' }, cut: { b: 'Lamp' } } ) );
	await tick();
	out.dropped = lines();
	load();
	answer( 2, 200, cart( {} ) );
	await tick();
	out.next = lines();
	load();
	answer( 3, 200, cart( {} ) );
	await tick();
	out.after = lines();
	// A refused change (409) carries the cart the server read: its one-time words are kept too.
	send( 'cart/update-item', { key: 'a', quantity: 3 }, 'a' );
	await tick();
	answer( 4, 409, { code: 'woocommerce_rest_cart_invalid_quantity', message: 'No', data: { status: 409, cart: cart( { cut: { a: 'Kettle' } } ) } } );
	await tick();
	load();
	answer( 5, 200, cart( {} ) );
	await tick();
	out.refused = lines();
	console.log( JSON.stringify( out ) );
} )();
"""


def mini_cart(run: str) -> dict:
    node = shutil.which("node")
    if node is None:
        raise unittest.SkipTest("node is not on PATH")
    source = (ROOT / "mizzey-theme" / "assets" / "js" / "mini-cart.js").read_text(encoding="utf-8")
    source = re.sub(r"^import .*$", "", source, flags=re.M).replace("export function", "function")
    done = subprocess.run([node, "-"], input=MINI_STUBS + source + run, capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout.strip().splitlines()[-1])


class CartReviewFixesTest(unittest.TestCase):

    def test_u3_edges_the_shoppers_own_change_is_never_cut_and_clears_a_cut_and_a_prefetch_spends_nothing(self):
        out = php(CUT)
        self.assertIsNone(out["own_below"], "the shopper asking below the line's new quantity is their own change")
        self.assertEqual({"k": "Kettle"}, out["read_lowered"])
        self.assertEqual({"page": {"j": "Jug"}, "mini": {"j": "Jug"}}, out["after_change"])
        self.assertEqual({"page": {"j": "Jug"}, "mini": {"j": "Jug"}}, out["after_remove"])
        self.assertEqual([], out["prefetch_take"])
        self.assertEqual({"page": {"j": "Jug"}, "mini": {"j": "Jug"}}, out["prefetch_kept"])
        self.assertEqual(0, out["prefetch_saved"], "a prefetch does not mark a price seen")
        self.assertEqual([], out["purpose_take"])
        self.assertEqual({"j": "Jug"}, out["take"])
        self.assertEqual(1, out["saved"])

    def test_u3_mini_cart_cut_state_and_c9_answers_not_drawn_keep_their_one_time_words(self):
        out = mini_cart(MINI_RUN)
        lowered = "We lowered the quantity of %s to what is available."
        self.assertEqual([["a", "", True, "cut", lowered % "Kettle"], ["b", "limit", False, "limit", "You have reached the limit for this item."]], out["cut"])
        self.assertEqual([["a", "", False, "", ""], ["b", "", False, "", ""]], out["dropped"], "the replaced answer is not drawn")
        self.assertEqual([["a", "price", False, "price", "The price changed from EGP 50 to EGP 40 since you added it."], ["b", "", True, "cut", lowered % "Lamp"]], out["next"])
        self.assertEqual([["a", "", False, "", ""], ["b", "", False, "", ""]], out["after"], "said once")
        self.assertEqual([["a", "", True, "cut", lowered % "Kettle"], ["b", "", False, "", ""]], out["refused"])
    def test_cart14_a_line_with_its_added_price_keeps_the_canonical_name(self):
        named, own, canonical = php(LINES)
        self.assertEqual(named, canonical, "a line carrying mizzey_price must get the one-line name, not its own")
        self.assertEqual(own, "wc-own-name", "another plugin's data keeps WooCommerce's name")

    def test_d2_d3_mini_cart_states_without_the_check_and_without_a_notice(self):
        first, asked, asked_again, changed, notices = php(STOCK)
        self.assertEqual(first, {"a": "out", "b": "over", "c": ""})
        self.assertEqual(asked, 3)
        self.assertEqual(asked_again, 3, "the same cart is not asked about twice in a request")
        self.assertEqual(changed, {"a": "out", "b": "limit", "c": ""}, "a changed cart is asked about again")
        self.assertEqual(notices, 0, "working out the states adds no notice")

    def test_d1_the_limit_is_sold_one_at_a_time_never_the_stock_field(self):
        got = php(LIMIT)
        self.assertEqual(got, {"stock-field": ["", False], "one-at-a-time": ["limit", True]})

    def test_d3_out_lines_discount_share_comes_off_the_rows_so_they_add_up(self):
        got = php(SHARES, [
            # Two 100 lines, 10 percent off, one out: the rows say 20 off, the out line's 10 comes off them.
            [[20.0], 10.0, 2],
            # A code and an offer share the cut by their size; the rounding stays on the last so the sum is exact.
            [[10.0, 5.0], 5.0, 2],
            [[10.0, 10.0, 10.0], 10.0, 2],
            # Nothing out: the rows as they are.
            [[20.0, 5.0], 0.0, 2],
            # All of it on out lines: nothing left to show.
            [[20.0], 20.0, 2],
        ])
        self.assertEqual(got[0], [10.0])
        self.assertAlmostEqual(sum(got[1]), 10.0)
        self.assertEqual(got[1], [6.67, 3.33])
        self.assertAlmostEqual(sum(got[2]), 20.0)
        self.assertEqual(got[3], [20.0, 5.0])
        self.assertEqual(got[4], [0.0])

    def test_fr005_total_is_said_only_when_delivery_shows_a_price_or_free(self):
        # delivery_known(address and rate known, free, delivery price, needs delivery)
        got = php(KNOWN, [
            [True, False, 50.0, True],
            [True, True, 0.0, True],
            # A zero rate only an out of stock line earned: Delivery says "Worked out at checkout".
            [True, False, 0.0, True],
            [False, False, 50.0, True],
            [False, True, 0.0, True],
            [False, False, 0.0, False],
        ])
        self.assertEqual(got, [True, True, False, False, True, True])

    def test_d8_a_held_cart_typed_into_the_checkout_goes_back_to_the_cart(self):
        # held_away(the checkout's own steps, request method, CartAttention::lines())
        held = {"a": {"holds": True}, "b": {"holds": False}}
        fine = {"a": {"holds": False}}
        got = php(AWAY, [[True, "GET", held], [True, "GET", fine], [True, "POST", held], [False, "GET", held], [True, "GET", {}]])
        self.assertEqual(got, [True, False, False, False, False])
        hook = (THEME / "checkout-page.php").read_text(encoding="utf-8")
        self.assertRegex(hook, r"add_action\('template_redirect', __NAMESPACE__ \. '\\\\away'")

    def test_c2_only_a_plain_visit_to_the_checkout_asks_the_stock_source(self):
        # Every other page with a cart, and a step's post, makes no gateway call (072 review C2).
        got = php(ASKED, [[False, "GET"], [True, "POST"], [True, "GET"]])
        self.assertEqual(got, [0, 0, 1])

    def test_d8_the_mini_carts_held_checkout_has_no_address_and_stays_focusable(self):
        markup = (THEME / "mini-cart.php").read_text(encoding="utf-8")
        script = (ROOT / "mizzey-theme" / "assets" / "js" / "mini-cart.js").read_text(encoding="utf-8")
        self.assertIn("'data-wp-bind--href' => 'state.checkoutHref'", markup)
        self.assertIn("'checkoutUrl'", markup)
        self.assertRegex(script, r"get checkoutHref\(\) \{\s*return state\.held \? null : state\.checkoutUrl;")
        # Without an address a link leaves the keyboard's order; while held it stays there, told why (aria-describedby).
        self.assertRegex(script, r"get checkoutTab\(\) \{\s*return state\.held && state\.hasLines \? '0' : state\.footTab;")
        self.assertRegex(script, r"get checkoutRole\(\) \{\s*return state\.held \? 'link' : null;")
        # D7: the grouped notice only for more than one line.
        self.assertRegex(script, r"get attentionOn\(\) \{\s*return state\.hasLines && state\.attention\.length > 1;")

    def test_d7_the_mini_carts_grouped_list_has_the_boards_dots_rows_and_underline(self):
        css = (ROOT / "mizzey-theme" / "assets" / "css" / "mini-cart-attention.css").read_text(encoding="utf-8")

        def rule(selector: str) -> str:
            found = re.search(re.escape(selector) + r"\s*\{([^}]*)\}", css)
            self.assertIsNotNone(found, selector)
            return found.group(1)

        listed = rule(".mizzey-minicart__attention-list")
        self.assertIn("list-style: none;", listed)
        self.assertIn("padding: 0;", listed)
        row = rule(".mizzey-minicart__attention-list > li")
        for line in ("display: flex;", "align-items: baseline;", "column-gap: var(--mizzey-space-2);", "min-block-size: var(--mizzey-space-5);"):
            self.assertIn(line, row)
        dot = rule(".mizzey-minicart__attention-list > li::before")
        for line in ("inline-size: var(--mizzey-space-1);", "block-size: var(--mizzey-space-1);", "border-radius: var(--mizzey-radius-pill);", "background-color: var(--mizzey-color-role-text-muted);"):
            self.assertIn(line, dot)
        self.assertIn("text-underline-offset: var(--mizzey-border-indicator);", rule(".mizzey-minicart__attention-list a"))


    def test_u9_the_cart_and_mini_cart_say_the_limit_in_the_cart_boards_arabic(self):
        # The cart boards' sentence has its own msgid (context "cart"); the product's steppers keep theirs.
        for name in ("cart-page.php", "mini-cart.php"):
            self.assertRegex((THEME / name).read_text(encoding="utf-8"), r"_x\('You have reached the limit for this item', 'cart', 'mizzey-site'\)", name)
        languages = ROOT / "mizzey-site" / "languages"
        po = (languages / "mizzey-site-ar.po").read_text(encoding="utf-8")
        self.assertIn('msgctxt "cart"\nmsgid "You have reached the limit for this item"\nmsgstr "\u0648\u0635\u0644\u062a \u0625\u0644\u0649 \u0627\u0644\u062d\u062f \u0627\u0644\u0645\u062a\u0627\u062d \u0645\u0646 \u0647\u0630\u0627 \u0627\u0644\u0645\u0646\u062a\u062c"', po)
        self.assertIn('msgid "You have reached the limit for this item"\nmsgstr "\u0648\u0635\u0644\u062a \u0625\u0644\u0649 \u0627\u0644\u062d\u062f \u0627\u0644\u0645\u062a\u0627\u062d \u0644\u0647\u0630\u0627 \u0627\u0644\u0645\u0646\u062a\u062c"', po)
        self.assertIn("'cart\x04You have reached the limit for this item'=>", (languages / "mizzey-site-ar.l10n.php").read_text(encoding="utf-8"))
        self.assertIn('msgctxt "cart"\nmsgid "You have reached the limit for this item"', (languages / "mizzey-site.pot").read_text(encoding="utf-8"))

    def test_u5_desktop_summary_is_placed_in_its_own_column_beside_the_notice(self):
        # Given two rows, the summary is placed before auto-placed items; without a column it took the lines' column.
        css = (ROOT / "mizzey-theme" / "assets" / "css" / "cart-only.css").read_text(encoding="utf-8")
        placed = re.escape(".mizzey-cart__grid:has(> .mizzey-cart__notices) > .mizzey-cart__summary") + r"\s*\{\s*"
        self.assertRegex(css, placed + r"grid-column: 2;\s*grid-row: 1 / span 2;\s*\}")
        self.assertRegex(css, placed + r"grid-column: 9 / span 4;\s*\}")


    def test_c8_the_attention_look_stops_waiting_at_3_s_keeps_the_link_and_is_asked_again_only_after_an_error(self):
        script = (ROOT / "mizzey-theme" / "assets" / "js" / "mini-cart.js").read_text(encoding="utf-8")
        look = script[script.index("function attentionLook()"):script.index("/** A cart with a line that needs the shopper")]
        self.assertIn("link.onload = () => {\n\t\t\t\tclearTimeout( timer );", look)
        self.assertRegex(look, r"link\.onerror = \(\) => \{\s*clearTimeout\( timer \);\s*link\.remove\(\);\s*if \( attentionSheet === attempt \) \{\s*attentionSheet = null;")
        timeout = look[look.index("timer = setTimeout("):]
        timeout = timeout[:timeout.index("3000 )")]
        self.assertNotIn("remove", timeout)
        self.assertNotIn("attentionSheet = null", timeout)

    def test_c3_a_hidden_stepper_is_hidden_by_the_mini_carts_own_stylesheet_before_the_attention_look(self):
        css = ROOT / "mizzey-theme" / "assets" / "css"
        rule = re.compile(r"\.mizzey-minicart \.mizzey-stepper\[hidden\]\s*\{\s*display: none;\s*\}")
        self.assertRegex((css / "mini-cart.css").read_text(encoding="utf-8"), rule)
        self.assertNotRegex((css / "mini-cart-attention.css").read_text(encoding="utf-8"), rule)

    def test_u3_a_cut_line_keeps_its_own_state_and_carries_cut_in_its_own_field(self):
        script = (ROOT / "mizzey-theme" / "assets" / "js" / "mini-cart.js").read_text(encoding="utf-8")
        self.assertIn("state: lineState,", script)
        self.assertIn("cut: Boolean( cut ),", script)
        self.assertIn("saysState: cut ? 'cut' : lineState,", script)
        self.assertNotIn("state: cut ? 'cut' : lineState,", script)
        markup = (THEME / "mini-cart.php").read_text(encoding="utf-8")
        self.assertIn("'data-wp-bind--data-state' => 'context.line.saysState'", markup)

    def test_u10_the_cart_lines_sentence_has_a_16_icon_drawn_at_2_25(self):
        self.assertIn("icon($icon, ['size' => 16])", (THEME / "cart-page.php").read_text(encoding="utf-8"))
        css = (ROOT / "mizzey-theme" / "assets" / "css" / "cart-only.css").read_text(encoding="utf-8")
        self.assertRegex(css, r"\.mizzey-cart__says > \.mizzey-icon \{[^}]*stroke-width: 2\.25;")
        self.assertRegex(css, r"\.mizzey-cart__line--out \.mizzey-cart__price \{\s*font: var\(--mizzey-type-body\);")

    def test_fr010_the_mini_cart_note_reads_as_the_final_board_draws_it(self):
        # The owner's ruling of 21 December 2026: the board's words, not the 1 December wording.
        self.assertIn("esc_html__('Delivery and any code are worked out in the cart.', 'mizzey-site')", (THEME / "mini-cart.php").read_text(encoding="utf-8"))
        po = (ROOT / "mizzey-site" / "languages" / "mizzey-site-ar.po").read_text(encoding="utf-8")
        self.assertIn('msgid "Delivery and any code are worked out in the cart."\nmsgstr "\u064a\u064f\u062d\u0633\u0628 \u0627\u0644\u062a\u0648\u0635\u064a\u0644 \u0648\u0623\u064a \u0643\u0648\u062f \u0641\u064a \u0627\u0644\u0633\u0644\u0629."', po)

    def test_mini_cart_foot_subtotal_is_16_24_and_pads_12_while_checkout_is_held(self):
        # C1-Mini-Cart draws the subtotal digits 16/24 in a 24 row in every state; G2 and G4 pad the held foot 12.
        css = (ROOT / "mizzey-theme" / "assets" / "css" / "mini-cart.css").read_text(encoding="utf-8")
        self.assertNotIn("--mizzey-type-latin-price-md", css)
        self.assertNotIn("--mizzey-type-price-md", css)
        self.assertRegex(css, r"\.mizzey-minicart__total \{\s*block-size: var\(--mizzey-space-5\);\s*\}")
        held = (ROOT / "mizzey-theme" / "assets" / "css" / "mini-cart-attention.css").read_text(encoding="utf-8")
        self.assertRegex(held, re.escape(".mizzey-minicart__foot:has(> .mizzey-minicart__held:not([hidden]))") + r"\s*\{\s*padding-block-start: var\(--mizzey-space-3\);\s*\}")

    def test_g2_phone_has_no_free_delivery_box_while_the_grouped_notice_shows(self):
        # C1-Cart-Phone G2, G4 and G-D4F3 draw the notice, then the lines, with no free delivery box between them.
        css = (ROOT / "mizzey-theme" / "assets" / "css" / "cart-only.css").read_text(encoding="utf-8")
        self.assertRegex(css, re.escape(".mizzey-cart__notices:has(> .mizzey-cart__notice--grouped) + .mizzey-cart__delivery--top") + r"\s*\{\s*display: none;\s*\}")


if __name__ == "__main__":
    unittest.main()
