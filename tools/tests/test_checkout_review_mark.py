"""Place order holds the shopper to what Review showed (specs/074 FR-004): the mark of the reviewed order, over the real
class. The same cart gives the same mark, in either language and however often it is read; an item, an option, a quantity,
an amount, a code, a charge, the delivery, the total or the currency that changed gives another; a missing one never agrees.
"""

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RUN = r"""
const ABSPATH = '/'; const ICL_SITEPRESS_VERSION = '5';
class WC_Product {
    public function __construct(private int $id, private bool $variation) {}
    public function get_id() { return $this->id; }
    public function is_type($t) { return $this->variation && 'variation' === $t; }
    public function get_attributes() { return []; }
}
class WC_Cart {
    public array $lines = []; public array $codes = []; public array $fees = [];
    public float $delivery = 60.0; public float $total = 0.0; public bool $needs = true;
    public function get_cart() { return $this->lines; }
    public function get_applied_coupons() { return array_keys($this->codes); }
    public function get_coupon_discount_amount($code, $net = true) { return $this->codes[$code]; }
    public function get_coupon_discount_tax_amount($code) { return 0.0; }
    public function get_fees() { return $this->fees; }
    public function needs_shipping() { return $this->needs; }
    public function get_shipping_total() { return $this->delivery; }
    public function get_shipping_tax() { return 0.0; }
    public function get_total($context) { return $this->total; }
}
// English 10 (its variation 11, terms 5 red and 6 blue) and Arabic 20 (21, terms 7 and 8).
$pairs = [10 => 20, 11 => 21, 30 => 40, 5 => 7, 6 => 8];
$slugs = ['red' => 5, 'blue' => 6, 'ahmar' => 7, 'azraq' => 8];
$GLOBALS['wpdb'] = new class { public $terms = 't'; public $term_taxonomy = 'x';
    public function prepare($q, ...$a) { return $a[1]; } public function get_var($slug) { return $GLOBALS['slugs'][$slug]; } };
function apply_filters($hook, $value, ...$a) {
    $pairs = $GLOBALS['pairs'];
    $source = static fn ($id) => array_search((int) $id, $pairs, true) ?: (int) $id;
    return match ($hook) {
        'wpml_element_trid' => $source($a[0]),
        'wpml_get_element_translations' => [(object) ['element_id' => $a[0], 'original' => 1], (object) ['element_id' => $pairs[$a[0]], 'original' => 0]],
        'wpml_object_id' => $source($value),
        'wpml_default_language' => 'en',
        default => $value,
    };
}
function wc_get_product($id) { return new WC_Product((int) $id, in_array((int) $id, [11, 21], true)); }
function wc_get_product_variation_attributes($id) { return ['attribute_pa_colour' => '']; }
function taxonomy_exists($t) { return 'pa_colour' === $t; }
function wp_json_encode($v) { return json_encode($v); }
function wc_get_price_decimals() { return 2; }
function wp_salt($s) { return 'salt'; }
function get_woocommerce_currency() { return $GLOBALS['currency'] ?? 'EGP'; }
function WC() { return $GLOBALS['woo']; }
$GLOBALS['woo'] = new class { public $session; };
$GLOBALS['woo']->session = new class { public array $rates = ['flat_rate:3']; public function get($k, $d = null) { return 'chosen_shipping_methods' === $k ? $this->rates : $d; } };
spl_autoload_register(static function ($class) use ($argv) {
    $file = $argv[1] . '/mizzey-site/src/' . str_replace('\\', '/', substr($class, 11)) . '.php';
    if (is_file($file)) { require $file; }
});
use MizzeySite\Checkout\ReviewMark;
$cart = static function (bool $arabic = false): WC_Cart {
    $cart = new WC_Cart();
    $line = static fn ($p, $v, $o, $q, $sum) => ['product_id' => $p, 'variation_id' => $v, 'variation' => $o, 'quantity' => $q, 'line_subtotal' => $sum, 'line_subtotal_tax' => 0.0, 'line_total' => $sum, 'line_tax' => 0.0];
    $cart->lines = $arabic
        ? ['c' => $line(40, 0, [], 1, 100.0), 'd' => $line(20, 21, ['attribute_pa_colour' => 'ahmar'], 2, 500.0)]
        : ['a' => $line(10, 11, ['attribute_pa_colour' => 'red'], 2, 500.0), 'b' => $line(30, 0, [], 1, 100.0)];
    $cart->codes = ['ten' => 10.0];
    $cart->total = 650.0;
    return $cart;
};
$out = ['same' => ReviewMark::of($cart()), 'again' => ReviewMark::of($cart()), 'arabic' => ReviewMark::of($cart(true))];
$with = static function (callable $change) use ($cart) { $c = $cart(); $change($c); return ReviewMark::of($c); };
$out['rounding'] = $with(function ($c) { $c->lines['a']['line_subtotal'] = 500.0000001; $c->total = 649.9999999; });
$out['changed'] = [
    'item' => $with(function ($c) { unset($c->lines['b']); }),
    'other item, same price' => $with(function ($c) { $c->lines['b']['product_id'] = 10; }),
    'option' => $with(function ($c) { $c->lines['a']['variation']['attribute_pa_colour'] = 'blue'; }),
    'quantity' => $with(function ($c) { $c->lines['a']['quantity'] = 3; }),
    'price' => $with(function ($c) { $c->lines['a']['line_subtotal'] = 520.0; }),
    'code' => $with(function ($c) { $c->codes = ['other' => 10.0]; }),
    'code amount' => $with(function ($c) { $c->codes = ['ten' => 20.0]; }),
    'charge' => $with(function ($c) { $c->fees = [(object) ['total' => 15.0, 'tax' => 0.0]]; }),
    'delivery cost' => $with(function ($c) { $c->delivery = 80.0; }),
    'total' => $with(function ($c) { $c->total = 651.0; }),
];
$GLOBALS['woo']->session->rates = ['free_shipping:4'];
$out['changed']['delivery method'] = ReviewMark::of($cart());
$none = $cart(); $none->needs = false;
$out['nothing to deliver'] = ReviewMark::of($none);
$GLOBALS['woo']->session->rates = ['flat_rate:3'];
$out['nothing to deliver, other left over method'] = ReviewMark::of($none);
$GLOBALS['currency'] = 'USD';
$out['changed']['currency'] = ReviewMark::of($cart());
$GLOBALS['currency'] = 'EGP';
$sent = static fn ($value) => [['key' => 'mizzey_terms', 'value' => 'yes'], ['key' => ReviewMark::KEY, 'value' => $value]];
$out['agrees'] = [
    'sent' => ReviewMark::agrees($cart(), $sent($out['same'])),
    'other' => ReviewMark::agrees($cart(), $sent($out['changed']['price'])),
    'empty' => ReviewMark::agrees($cart(), $sent('')),
    'list' => ReviewMark::agrees($cart(), $sent([$out['same']])),
    'missing' => ReviewMark::agrees($cart(), [['key' => 'mizzey_terms', 'value' => 'yes'], 'x']),
];
echo json_encode($out);
"""

GUARD = r"""
namespace Automattic\WooCommerce\StoreApi\Exceptions { class RouteException extends \Exception {
    public function __construct(public string $error, string $message, public int $status, public array $data = []) { parent::__construct($message); } } }
namespace MizzeySite\Security {
    class RequestLimits { const CHECKOUT = 'c'; public static function attempt($n) { return new class { public bool $allowed = true; public int $retryAfter = 0; }; } }
    class OrderLimits { public static function cash(...$a) { return ''; } public static function refusal(...$a) { return $GLOBALS['order limit'] ?? null; } }
    class InputLengths { const NOTE = 'n'; public static function noteTooLong($n) { return false; } }
}
namespace MizzeySite\Checkout {
    class CheckoutAddress { public static function limited() { return null; } public static function step() { return 'shipping'; } public static function sameOrigin() { return true; } }
    class CheckoutShipping { public static function ready() { return $GLOBALS['delivery'] ?? true; } }
    class ReviewMark { const KEY = 'mizzey_review'; public static function agrees($cart, array $data) { return in_array(['key' => self::KEY, 'value' => 'now'], $data, true); } }
}
namespace {
define('ABSPATH', '/');
class WC_Cart {} class WC_Payment_Gateway { public $enabled = 'yes'; public function is_available() { return true; } }
class WC_Order { public function get_billing_phone() { return ''; } public function get_billing_email() { return ''; } public function get_id() { return 5; } }
class WP_REST_Request {
    public array $given = [];
    public function __construct(private string $method, private string $route) {}
    public function get_method() { return $this->method; } public function get_route() { return $this->route; }
    public function get_param($n) { return $this->given[$n] ?? null; }
    public function set_header($n, $v) {} public function set_body($b) { $this->given = json_decode($b, true); }
}
function __($t, $d = null) { return $t; } function esc_html($t) { return $t; } function sanitize_key($k) { return $k; } function get_current_user_id() { return 0; }
function wp_verify_nonce($n, $a) { return true; } function wp_create_nonce($a) { return 'n'; } function wp_json_encode($v) { return json_encode($v); }
function rest_do_request($request) { if ('POST' === $request->get_method()) { $GLOBALS['posted'] = $request->given; }
    return new class($request) { public function __construct(private $r) {} public function get_status() { return 409; } public function get_data() { return ['code' => 'mizzey_checkout_changed', 'message' => 'm']; } }; }
$GLOBALS['woo'] = new class { public $cart; public $customer = null; public $session; public function payment_gateways() { return new class { public function payment_gateways() { return ['cod' => new WC_Payment_Gateway()]; } }; } };
$GLOBALS['woo']->cart = new WC_Cart();
$GLOBALS['woo']->session = new class { public function get($k, $d = null) { return 'mizzey_checkout_method' === $k ? 'cod' : $d; } };
function WC() { return $GLOBALS['woo']; }
spl_autoload_register(static function ($class) use ($argv) {
    $file = $argv[1] . '/mizzey-site/src/' . str_replace('\\', '/', substr($class, 11)) . '.php';
    if (is_file($file)) { require $file; }
});
use MizzeySite\Checkout\CheckoutPayment;
$ask = static function (string $method, string $route, ?string $mark, string $terms = 'yes'): array {
    $request = new WP_REST_Request($method, $route);
    $request->given = ['payment_method' => 'cod', 'payment_data' => [['key' => 'mizzey_terms', 'value' => $terms]]];
    if (null !== $mark) { $request->given['payment_data'][] = ['key' => 'mizzey_review', 'value' => $mark]; }
    try { CheckoutPayment::guard(new WC_Order(), $request); return []; }
    catch (\Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e) { return [$e->error, $e->status]; }
};
$new = '/wc/store/v1/checkout';
$out = ['agrees' => $ask('POST', $new, 'now'), 'changed' => $ask('POST', $new, 'before'), 'missing' => $ask('POST', $new, null),
    'pay for order' => $ask('POST', $new . '/12', null), 'draft kept' => $ask('PUT', $new, null), 'terms' => $ask('POST', $new, 'before', 'no')];
$GLOBALS['delivery'] = false; $out['delivery'] = $ask('POST', $new, 'before'); $GLOBALS['delivery'] = true;
$GLOBALS['order limit'] = ['code' => 'mizzey_order_limit', 'message' => 'm', 'status' => 429]; $out['limit'] = $ask('POST', $new, 'before');
$out['frame'] = CheckoutPayment::failure('mizzey_checkout_changed', 'm');
$out['place'] = CheckoutPayment::place(['terms' => 'yes', 'mizzey_review' => 'before', 'note' => 'Ring']);
$out['posted'] = $GLOBALS['posted']['payment_data'];
CheckoutPayment::place(['terms' => 'yes', 'mizzey_review' => ['x']]);
$out['forged'] = $GLOBALS['posted']['payment_data'][1];
echo json_encode($out);
}
"""
TEXT = ("An item, a price, a discount or the delivery changed while you were here. Nothing has been charged. "
        "Check your items and the total, then place your order again.")

# Place order's answer over the real class: a stand-in theme draws the parts and says each time it was asked to.
ANSWER = GUARD.split("use MizzeySite\\Checkout\\CheckoutPayment;")[0].replace(
    "public function set_header($n, $v) {}", "public function set_header($n, $v) {} public function get_header($n) { return '1'; }").replace("class WC_Cart {}", "class WC_Cart { public function get_cart() { return []; } }").replace(
    "function rest_do_request($request) {", """function wc_get_order($id) { return false; }
function rest_do_request($request) { if ('POST' === $request->get_method()) {
    return MizzeySite\\Checkout\\CheckoutPayment::answer(new WP_REST_Response(['code' => 'mizzey_checkout_limited', 'message' => 'm'], 429), null, $request); }""") + r"""
class WP_REST_Response { public function __construct(public $data, public int $status) {} public function get_status() { return $this->status; }
    public function get_data() { return $this->data; } public function set_data($d) { $this->data = $d; } public function header(...$a) {} }
function is_wp_error($e) { return false; } $GLOBALS['drawn'] = 0;
function apply_filters($hook, $value, ...$a) { if ('mizzey_checkout_parts' === $hook) { $GLOBALS['drawn']++; return ['summary' => 'S']; } return $value; }
use MizzeySite\Checkout\CheckoutPayment;
$answer = static function (string $code, array $extra = []): array {
    $GLOBALS['drawn'] = 0;
    $response = new WP_REST_Response(['code' => $code, 'message' => 'm', 'additional_errors' => array_map(static fn ($c) => ['code' => $c, 'message' => 'm'], $extra)], 409);
    $frame = CheckoutPayment::answer($response, null, new WP_REST_Request('POST', '/wc/store/v1/checkout'))->get_data()['mizzey_checkout'];
    return [$frame['state'], $GLOBALS['drawn'], $frame['summary'] ?? null];
};
echo json_encode(['cart code' => $answer('woocommerce_rest_cart_coupon_errors'), 'cart errors' => $answer('woocommerce_coupons_error'),
    'one of several' => $answer('woocommerce_cart_error', ['woocommerce_rest_cart_coupon_error']),
    'stock too' => $answer('woocommerce_stock_availability_error', ['woocommerce_coupons_error']), 'unknown' => $answer('woocommerce_cart_error', ['other']),
    'busy' => $answer('mizzey_checkout_busy'), 'limited' => $answer('mizzey_checkout_limited'),
    'no script' => [$GLOBALS['drawn'] = 0, CheckoutPayment::place(['terms' => 'yes'])['body']['frame']['state'], $GLOBALS['drawn']], 'after it' => $answer('mizzey_checkout_limited')]);
}
"""

# The hidden mark the page without a script prints: the theme's own functions, after a post the server answered.
PAGE = r"""
namespace MizzeySite\Checkout { class ReviewMark { const KEY = 'mizzey_review'; public static function of($cart): string { return str_repeat('b', 64); } } }
namespace {
const ABSPATH = '/'; class WC_Cart {}
function __($t, $d = null) { return $t; } function esc_html__($t, $d = null) { return $t; } function esc_html($t) { return htmlspecialchars((string) $t); }
function esc_attr($t) { return htmlspecialchars((string) $t); } function add_action(...$a) {} function add_filter(...$a) {} function wp_unslash($v) { return $v; }
foreach (['icons', 'components', 'checkout-page'] as $part) { require $argv[1] . "/mizzey-theme/inc/{$part}.php"; }
$page = static function (array $post, array $refused): string { $_POST = $post;
    return \MizzeySite\Theme\Checkout\review_mark(new WC_Cart(), \MizzeySite\Theme\Checkout\sent_mark($refused)); };
$sent = ['_mizzey_place' => 'n', 'mizzey_review' => str_repeat('a', 64)];
echo json_encode(['visit' => $page([], []), 'limited' => $page($sent, ['state' => 'limited']), 'terms' => $page($sent, ['state' => 'terms']), 'changed' => $page($sent, ['state' => 'changed']),
    'forged' => $page(['mizzey_review' => '"><script>'] + $sent, ['state' => 'limited']), 'list' => $page(['mizzey_review' => ['x']] + $sent, ['state' => 'limited']),
    'missing' => $page(['_mizzey_place' => 'n'], ['state' => 'limited']), 'line end' => $page(['mizzey_review' => str_repeat('a', 64) . "\n"] + $sent, ['state' => 'limited']),
    'another form' => $page(['mizzey_review' => str_repeat('a', 64)], ['state' => 'payment'])]);
}
"""


def php(code: str) -> dict:
    run = subprocess.run(["php", "-r", code, "--", str(ROOT)], capture_output=True, text=True, encoding="utf-8")
    if run.returncode != 0 or not run.stdout.startswith("{"):
        raise AssertionError(run.stdout + run.stderr)
    return json.loads(run.stdout)


@unittest.skipUnless(shutil.which("php"), "PHP is not on this machine")
class ReviewMarkTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.out = php(RUN)

    def test_the_same_cart_gives_the_same_mark(self):
        self.assertEqual(self.out["same"], self.out["again"])
        self.assertEqual(self.out["same"], self.out["rounding"], "a rounding remainder is not a change")

    def test_the_language_is_not_a_change(self):
        self.assertEqual(self.out["same"], self.out["arabic"])

    def test_each_kind_of_change_gives_another_mark(self):
        for name, mark in self.out["changed"].items():
            with self.subTest(name):
                self.assertNotEqual(self.out["same"], mark)
        self.assertEqual(len(set(self.out["changed"].values())), len(self.out["changed"]))

    def test_a_method_left_from_before_is_nothing_when_nothing_is_delivered(self):
        self.assertEqual(self.out["nothing to deliver"], self.out["nothing to deliver, other left over method"])

    def test_the_mark_is_one_way(self):
        self.assertRegex(self.out["same"], r"^[0-9a-f]{64}$")

    def test_only_the_mark_of_this_cart_agrees(self):
        self.assertEqual(self.out["agrees"], {"sent": True, "other": False, "empty": False, "list": False, "missing": False})


@unittest.skipUnless(shutil.which("php"), "PHP is not on this machine")
class PlaceOrderTest(unittest.TestCase):
    """The guard Place order passes before stock and payment, and the no-script form."""

    @classmethod
    def setUpClass(cls):
        cls.out = php(GUARD)

    def test_a_changed_order_or_one_never_reviewed_is_refused(self):
        self.assertEqual([], self.out["agrees"])
        self.assertEqual(["mizzey_checkout_changed", 409], self.out["changed"])
        self.assertEqual(["mizzey_checkout_changed", 409], self.out["missing"])

    def test_only_a_new_order_is_held_to_it(self):
        self.assertEqual([], self.out["pay for order"])
        self.assertEqual([], self.out["draft kept"])

    def test_the_other_refusals_come_first(self):
        self.assertEqual("mizzey_checkout_terms", self.out["terms"][0])
        self.assertEqual("mizzey_checkout_shipping", self.out["delivery"][0])
        self.assertEqual("mizzey_order_limit", self.out["limit"][0])

    def test_the_refusal_has_its_own_frame(self):
        self.assertEqual({"state": "changed", "title": "Your order changed.", "text": TEXT, "lines": [], "role": "status", "way": ""}, self.out["frame"])

    def test_the_form_without_a_script_sends_the_mark_and_brings_the_frame(self):
        self.assertEqual([{"key": "mizzey_terms", "value": "yes"}, {"key": "mizzey_review", "value": "before"}], self.out["posted"])
        self.assertEqual(409, self.out["place"]["status"])
        self.assertEqual("changed", self.out["place"]["body"]["frame"]["state"])
        self.assertEqual({"key": "mizzey_review", "value": ""}, self.out["forged"])

    def test_a_code_woocommerce_took_off_while_placing_is_a_changed_order(self):
        # WooCommerce removes the code and refuses, by either name, on its own or among its additional errors.
        out = php(ANSWER)
        for name in ("cart code", "cart errors", "one of several"):
            with self.subTest(name):
                self.assertEqual(["changed", 1, "S"], out[name])
        self.assertEqual("quantity_unavailable", out["stock too"][0], "the item to fix is said first")
        self.assertEqual("server_error", out["unknown"][0])

    def test_an_answer_the_page_may_leave_from_draws_nothing_again(self):
        # Busy: another tab is placing this cart, and the page goes to that order. What is said once is not spent on it.
        out = php(ANSWER)
        self.assertEqual(["busy", 0, None], out["busy"])
        self.assertEqual(["limited", 1, "S"], out["limited"])
        # Without a script the whole page is drawn again after it, so its own drawing says them.
        self.assertEqual([0, "limited", 0], out["no script"])
        self.assertEqual(["limited", 1, "S"], out["after it"])

    def test_without_a_script_only_a_changed_answer_brings_the_new_mark(self):
        out = php(PAGE)
        mark = '<input type="hidden" name="mizzey_review" value="{}" form="mizzey-checkout-place-form"'
        for name, value in {"visit": "b" * 64, "changed": "b" * 64, "another form": "b" * 64, "limited": "a" * 64, "terms": "a" * 64,
                            "forged": "", "list": "", "missing": "", "line end": ""}.items():
            with self.subTest(name):
                self.assertTrue(out[name].startswith(mark.format(value)), out[name])


if __name__ == "__main__":
    unittest.main()
