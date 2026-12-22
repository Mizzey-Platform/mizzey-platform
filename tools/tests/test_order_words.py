"""An order's words on its pages (specs/074, FR-019 to FR-021): `MizzeySite\\Checkout\\OrderWords` prints the delivery
address, the delivery method and the lines of an order in the page's language, from what the order stores.
"""

import json
import subprocess
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parents[2] / "mizzey-site"

SHIM = r"""
$root = $argv[1]; $GLOBALS['ar'] = 'ar' === $argv[2];
$GLOBALS['words'] = (require $root . '/languages/mizzey-site-ar.l10n.php')['messages'];
const MINUTE_IN_SECONDS = 60; const ABSPATH = '/';
function __($t, $d = null) { return $GLOBALS['ar'] ? ($GLOBALS['words'][$t] ?? $t) : $t; }
function _x($t, $c, $d = null) { return $GLOBALS['ar'] ? ($GLOBALS['words'][$c . "\4" . $t] ?? $t) : $t; }
function is_rtl() { return $GLOBALS['ar']; }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function get_option($k, $def = false) { return 'mizzey_address_directory' === $k ? $GLOBALS['directory'] : $def; }
function apply_filters($h, $v) { return $v; }
function WC() { return (object) ['countries' => new class { public function get_states($c) { return ['EG-GZ' => $GLOBALS['ar'] ? 'الجيزة' : 'Giza']; } }]; }
class Bag { public function __construct(public array $d = []) {}
    public function __call($n, $a) { return $this->d[$n] ?? ''; }
    public function get_meta($k = '', $s = true, $c = 'view') { return $this->d['meta'][$k] ?? ''; }
    public function get_formatted_meta_data($p = '_', $all = false) { return $all ? ($this->d['all'] ?? []) : ($this->d['short'] ?? []); } }
class WC_Order extends Bag {} class WC_Order_Item_Product extends Bag {}
class WC_Product extends Bag {} class WC_Product_Variation extends WC_Product {}
eval('namespace MizzeySite\Address; final class AddressDirectory { public static function shown(string $s, string $c, string $d): array {
    $ar = ["Sheikh Zayed" => "الشيخ زايد", "7th district" => "الحي السابع"]; return $GLOBALS["ar"] ? [$ar[$c] ?? $c, $ar[$d] ?? $d] : [$c, $d]; } }');
eval('namespace MizzeySite\Accounts; final class CustomerKey { public static function phone($p) { return null; } public static function national($p) { return $p; } }');
foreach (['EgyptianAddress', 'CheckoutAddress', 'OrderWords'] as $file) { require $root . '/src/Checkout/' . $file . '.php'; }
use MizzeySite\Checkout\OrderWords;
function order(array $parts, array $set = [], string $type = 'shipping'): WC_Order {
    $meta = []; foreach ($parts as $k => $v) { $meta["_wc_$type/mizzey/$k"] = $v; }
    $meta['_mizzey_address_line_' . $type] = 'Building 14, floor 3, apartment 8';
    return new WC_Order($set + ["get_{$type}_address_1" => 'Al Nakheel Street', "get_{$type}_address_2" => 'Building 14, floor 3, apartment 8',
        "get_{$type}_city" => 'Sheikh Zayed', "get_{$type}_state" => 'EG-GZ', "get_{$type}_country" => 'EG', 'meta' => $meta]);
}
$flat = ['district' => '7th district', 'place' => 'apartment', 'building' => '14', 'floor' => '3', 'apartment' => '8'];
function meta(string ...$values): array { return array_map(static fn ($v) => (object) ['key' => 'pa_x', 'display_key' => 'X', 'display_value' => "<p>$v</p>"], $values); }
echo json_encode((static function () use ($flat) { %s })(), JSON_UNESCAPED_UNICODE);
"""


def say(body: str, language: str = "en"):
    run = subprocess.run(["php", "-r", SHIM.replace("%s", body), "--", str(SITE), language],
                         capture_output=True, text=True, encoding="utf-8", check=False)
    assert run.returncode == 0 and run.stdout.startswith(("{", "[", '"', "null")), run.stdout + run.stderr
    return json.loads(run.stdout)


class OrderWords(unittest.TestCase):
    def test_address_is_printed_as_the_done_line_in_the_page_language(self):
        self.assertEqual(["14 Al Nakheel Street, floor 3, apartment 8", "7th district, Sheikh Zayed, Giza"],
                         say("return OrderWords::address(order($flat));"))
        # The order was placed in English; its composed line is English and the Arabic page does not print it.
        self.assertEqual(["14 Al Nakheel Street، الدور 3، شقة 8", "الحي السابع، الشيخ زايد، الجيزة"],
                         say("return OrderWords::address(order($flat));", "ar"))

    def test_ground_floor_and_villa(self):
        self.assertEqual("14 Al Nakheel Street, ground floor, apartment 8",
                         say("return OrderWords::address(order(['floor' => 'أرضي'] + $flat))[0];"))
        self.assertEqual("Villa 14, Al Nakheel Street",
                         say("return OrderWords::address(order(['place' => 'villa'] + $flat))[0];"))

    def test_an_order_without_the_parts_or_with_staffs_own_line_prints_what_it_has(self):
        self.assertIsNone(say("return OrderWords::address(order([]));"))
        self.assertIsNone(say("return OrderWords::address(order($flat, ['get_shipping_address_2' => 'Side gate, call first']));"))

    def test_the_billing_copy_is_read_when_asked(self):
        self.assertEqual("14 Al Nakheel Street, floor 3, apartment 8",
                         say("return OrderWords::address(order($flat, [], 'billing'), 'billing')[0];"))

    def test_a_known_delivery_method_reads_in_the_page_language(self):
        names = "return array_map([OrderWords::class, 'method'], ['Free delivery', 'Delivery', 'Standard delivery', 'توصيل مجاني', 'By hand']);"
        self.assertEqual(["Free delivery", "Delivery", "Standard delivery", "Free delivery", "By hand"], say(names))
        self.assertEqual(["توصيل مجاني", "التوصيل", "توصيل عادي", "توصيل مجاني", "By hand"], say(names, "ar"))

    def test_a_line_says_its_options_once(self):
        product = "new WC_Product_Variation(['get_title' => 'Travel Mug'])"
        self.assertEqual(["Travel Mug", "Blue, Large"], say(
            f"return OrderWords::item(new WC_Order_Item_Product(['get_name' => 'Travel Mug - Blue, Large', 'get_product' => {product}, 'all' => meta('Blue', 'Large')]));"))
        # The product is gone: the options leave the stored name.
        self.assertEqual(["Travel Mug", "Blue"], say(
            "return OrderWords::item(new WC_Order_Item_Product(['get_name' => 'Travel Mug - Blue', 'all' => meta('Blue')]));"))
        # Renamed since: the name as ordered stays, and an option it already holds is not said again.
        self.assertEqual(["Old Mug (Blue)", ""], say(
            f"return OrderWords::item(new WC_Order_Item_Product(['get_name' => 'Old Mug (Blue)', 'get_product' => {product}, 'all' => meta('Blue'), 'short' => []]));"))
        self.assertEqual(["Vitamin C", ""], say(
            "return OrderWords::item(new WC_Order_Item_Product(['get_name' => 'Vitamin C', 'get_product' => new WC_Product(['get_title' => 'Vitamin C'])]));"))

    # A line ordered as "Travel Mug - Blue, Large": its options are in the stored name too.
    LINE = """
        function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
        function esc_html__($t, $d = null) { return esc_html(__($t)); }
        function wp_kses_post($t) { return $t; }
        function wc_price($a, $b = []) { return 'EGP ' . $a; }
        function wc_get_price_decimals() { return 2; }
        function add_action(...$a) {} function add_filter(...$a) {} function get_locale() { return 'en_US'; } function get_page_by_path($p) { return null; }
        function wc_get_page_permalink($p) { return ''; }
        function get_woocommerce_currency_symbol($c = '') { return 'EGP'; }
        $line = new WC_Order_Item_Product(['get_name' => 'Travel Mug - Blue, Large', 'get_quantity' => 1, 'get_subtotal' => 100,
            'get_product' => new WC_Product_Variation(['get_title' => 'Travel Mug']), 'all' => meta('Blue', 'Large'), 'short' => []]);
    """

    def test_my_accounts_order_page_says_the_options_once_in_the_muted_line(self):
        html = say(self.LINE + r"""
            eval('namespace MizzeySite\Theme\Components; function element($t, $a = [], ...$c) { return "<$t class=\"" . ($a["class"] ?? "") . "\">" . implode("", $c) . "</$t>"; }');
            eval('namespace MizzeySite\Theme\AccountHub; function thumbnail($p) { return ""; }');
            require dirname($GLOBALS['root']) . '/mizzey-theme/inc/account-order.php';
            return \MizzeySite\Theme\AccountOrder\order_item($line, new WC_Order(['get_currency' => 'EGP']));""")
        self.assertIn('<span class="mizzey-order__item-name">Travel Mug</span><span class="mizzey-order__note">Blue, Large</span>', html)
        self.assertEqual(1, html.count("Blue"))

    def test_the_order_emails_say_the_options_once(self):
        for language, options in (("en", "Blue, Large"), ("ar", "Blue، Large")):
            item = say(self.LINE + r"""
                eval('namespace MizzeySite\Checkout; final class OrderReceived { const REGULAR = "_mizzey_regular_price"; }');
                foreach (['Layout', 'OrderConfirmed'] as $file) { require $GLOBALS['root'] . "/src/Emails/$file.php"; }
                $order = new class ($line) extends WC_Order {
                    public function __construct(private $line) { parent::__construct(); }
                    public function get_items($type = 'line_item') { return 'line_item' === $type ? [$this->line] : []; }
                    public function get_fees() { return []; }
                    public function get_tax_totals() { return []; }
                };
                return \MizzeySite\Emails\OrderConfirmed::facts($order)['items'][0];""", language)
            self.assertEqual(("Travel Mug", options), (item["name"], item["options"]))


if __name__ == "__main__":
    unittest.main()
