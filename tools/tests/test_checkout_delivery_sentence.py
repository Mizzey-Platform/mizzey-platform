"""The free delivery sentence in the checkout's summary (specs/074, FR-020): the real `CheckoutShipping::options()` and the
summary's `delivery()`. The sentence gives the rule of the zone the order goes to, the Delivery step's own figure, and is
left out where the zone has no rule or a paid delivery is chosen while a free one is offered.
"""

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RUN = r"""
namespace MizzeySite\Checkout {
    final class OrderWords { public static function method(string $name): string { return $name; } }
    final class CheckoutAddress { public static function step(): string { return 'shipping'; } }
}
namespace MizzeySite\Address { final class AddressDirectory { public static function stateName(string $state): string { return 'Cairo'; } } }
namespace MizzeySite\Shipping { final class DeliveryEstimate { public const META = 'estimate'; } }
namespace MizzeySite\Security { final class InputLengths { public const NOTE = 1000; } }
// Another zone's rule: the product page's figure, never the order's.
namespace MizzeySite\Storefront { final class ProductBuy { public static function freeDeliveryFrom(): ?float { return 1000.0; } } }
namespace MizzeySite\Theme\CartPage { function money(float $amount): string { return 'EGP ' . number_format($amount); } }
namespace {
const ABSPATH = '/';
function __($t, $d = null) { return $t; }
function esc_html__($t, $d = null) { return $t; }
function add_action(...$a) {}
function add_filter(...$a) {}
function wp_strip_all_tags($t) { return strip_tags($t); }
function wc_price($a) { return '<bdi>EGP&nbsp;' . number_format((float) $a) . '</bdi>'; }
class WC_Customer { public function get_shipping_state() { return 'C'; } public function get_shipping_address_1() { return '12 Road 9'; } }
class WC_Cart { public function needs_shipping() { return true; } }
class WC_Shipping_Rate {
    private array $meta = [];
    public function __construct(private string $id, private string $method, private string $label, private float $cost) {}
    public function get_id() { return $this->id; }
    public function get_method_id() { return $this->method; }
    public function get_label() { return $this->label; }
    public function set_label($label) { $this->label = $label; }
    public function get_cost() { return $this->cost; }
    public function get_taxes() { return []; }
    public function add_meta_data($key, $value) { $this->meta[$key] = $value; }
    public function get_meta_data() { return $this->meta; }
}
class WC_Shipping_Zones { public static function get_zone_matching_package($package) { return new class {
    public function get_shipping_methods($enabled) { return $GLOBALS['rule'] === null ? [] : [new class { public string $id = 'free_shipping';
        public function get_option($key) { return $key === 'requires' ? 'min_amount' : (string) $GLOBALS['rule']; } }]; }
}; } }
class Woo { public $customer; public $cart; public $countries; public $session;
    public function __construct(array $parts) { foreach ($parts as $name => $part) { $this->$name = $part; } }
    public function shipping() { return new class { public function get_packages() { return [['rates' => $GLOBALS['rates']]]; } }; } }
function WC() { static $wc; return $wc ??= new Woo(['customer' => new WC_Customer(), 'cart' => new WC_Cart(),
    'countries' => new class { public function get_states($c) { return ['C' => 'Cairo']; } },
    'session' => new class { public function get($k, $d = null) { return $k === 'chosen_shipping_methods' ? [$GLOBALS['chosen']] : $d; } }]); }
}
namespace {
use MizzeySite\Checkout\CheckoutShipping;
require $argv[1] . '/mizzey-site/src/Checkout/CheckoutShipping.php';
require $argv[1] . '/mizzey-theme/inc/checkout-page.php';
$see = static function (?int $rule, string $chosen, bool $free) : array {
    $GLOBALS['rule'] = $rule;
    $GLOBALS['chosen'] = $chosen;
    $rates = ['standard' => new WC_Shipping_Rate('standard', 'flat_rate', 'Standard delivery', 60), 'express' => new WC_Shipping_Rate('express', 'flat_rate', 'Express delivery', 120)];
    if ($free) { $rates['free'] = new WC_Shipping_Rate('free', 'free_shipping', 'Free delivery', 0); }
    $GLOBALS['rates'] = CheckoutShipping::freeReplaces($rates);
    $options = CheckoutShipping::options();
    return ['row' => \MizzeySite\Theme\Checkout\delivery(), 'card' => $options['methods'][0]['estimate'], 'step' => $options['free']];
};
echo json_encode([
    'under' => $see(1500, 'standard', false), 'under_express' => $see(1500, 'express', false),
    'free' => $see(1500, 'free', true), 'free_unchosen' => $see(1500, '', true), 'paid' => $see(1500, 'express', true),
    'no_rule' => $see(null, 'standard', false), 'no_rule_free' => $see(null, 'free', true),
]);
}
"""


class CheckoutDeliverySentence(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        run = subprocess.run([php, "-r", RUN, "--", str(ROOT)], capture_output=True, text=True, encoding="utf-8")
        if run.returncode != 0:
            raise AssertionError(run.stdout + run.stderr)
        cls.out = json.loads(run.stdout)

    def sentence(self, case: str) -> str:
        return self.out[case]["row"][2]

    def test_the_sentence_is_the_orders_own_zones_rule_as_the_delivery_step_says_it(self) -> None:
        for case in ("under", "under_express", "free", "free_unchosen"):
            self.assertEqual("Free delivery on orders over EGP 1,500", self.sentence(case), case)
        self.assertIn("1,500", self.out["under"]["card"])
        self.assertIn("1,500", self.out["free"]["step"])

    def test_a_paid_delivery_chosen_beside_a_free_one_has_no_sentence(self) -> None:
        self.assertEqual(["EGP 120", "", ""], self.out["paid"]["row"])

    def test_a_zone_without_the_rule_has_no_sentence(self) -> None:
        self.assertEqual(["EGP 60", "", ""], self.out["no_rule"]["row"])
        self.assertEqual(["Free", "", ""], self.out["no_rule_free"]["row"])


if __name__ == "__main__":
    unittest.main()
