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
function sanitize_title($t) { return strtolower(rawurlencode(trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($t)), '-'))); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function get_option($k, $def = false) { return 'mizzey_address_directory' === $k ? $GLOBALS['directory'] : $def; }
function apply_filters($h, $v) { return $v; }
function WC() { return (object) ['countries' => new class { public function get_states($c) { return ['EG-GZ' => 'The request\'s first language']; } }]; }
class Bag { public function __construct(public array $d = []) {}
    public function __call($n, $a) { return $this->d[$n] ?? ''; }
    public function get_meta($k = '', $s = true, $c = 'view') { return $this->d['meta'][$k] ?? ''; }
    public function get_formatted_meta_data($p = '_', $all = false) { return $all ? ($this->d['all'] ?? []) : ($this->d['short'] ?? []); } }
class WC_Order extends Bag {} class WC_Order_Item_Product extends Bag {}
class WC_Product extends Bag {} class WC_Product_Variation extends WC_Product {}
eval('namespace MizzeySite\Address; final class AddressDirectory { public static function shown(string $s, string $c, string $d): array {
    $ar = ["Sheikh Zayed" => "الشيخ زايد", "7th district" => "الحي السابع"]; return $GLOBALS["ar"] ? [$ar[$c] ?? $c, $ar[$d] ?? $d] : [$c, $d]; }
    public static function stateName(string $s): string { return ["EG-GZ" => $GLOBALS["ar"] ? "الجيزة" : "Giza"][$s] ?? $s; }
    public static function names(array $a): array { return ["district" => "Sheikh Zayed" === $a["city"] ? ["7th district" => "7th district|الحي السابع"] : []]; }
    public static function locations(array $a): array { return ["city" => [], "district" => []]; } }');
eval('namespace MizzeySite\Invoices; final class InvoiceDocument {}');
eval('namespace MizzeySite\Accounts; final class CustomerKey { public static function phone($p) { return null; } public static function national($p) { return $p; } }');
foreach (['EgyptianAddress', 'CheckoutAddress', 'OrderWords'] as $file) { require $root . '/src/Checkout/' . $file . '.php'; }
require $root . '/src/Invoices/InvoiceReceipt.php'; require $root . '/src/Account/AddressForm.php';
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

    def test_a_building_number_the_street_already_begins_with_is_said_once(self):
        street = lambda building, typed, place="apartment", language="en": say(
            f"return \\MizzeySite\\Checkout\\CheckoutAddress::street(['place' => '{place}', 'building' => '{building}', 'address_1' => '{typed}'] + $flat);", language)
        self.assertEqual("12 Road 9, floor 3, apartment 8", street("12", "12 Road 9"))
        self.assertEqual("١٢ شارع ٩، الدور 3، شقة 8", street("12", "١٢ شارع ٩", language="ar"))
        self.assertEqual("12 Road 9, floor 3, apartment 8", street("١٢", "12 Road 9"))
        self.assertEqual("12a Road 9, floor 3, apartment 8", street("12A", "12a Road 9"))
        # Only a whole word is the same number.
        self.assertEqual("5 50 Road, floor 3, apartment 8", street("5", "50 Road"))
        self.assertEqual("5 5th Street, floor 3, apartment 8", street("5", "5th Street"))
        self.assertEqual("9 Road 9, floor 3, apartment 8", street("9", "Road 9"))
        self.assertEqual("Villa 12 Road 9", street("12", "12 Road 9", "villa"))
        # A street named after a date keeps its building.
        self.assertEqual("26 26 July Street, floor 3, apartment 8", street("26", "26 July Street"))
        self.assertEqual("6 6 of October Road, floor 3, apartment 8", street("6", "6 of October Road"))
        self.assertEqual("٢٦ ٢٦ يوليو، الدور 3، شقة 8", street("٢٦", "٢٦ يوليو", language="ar"))
        self.assertEqual("12 Mayfair Street, floor 3, apartment 8", street("12", "12 Mayfair Street"))

    def test_a_district_named_as_its_city_is_said_once(self):
        area = "return \\MizzeySite\\Checkout\\CheckoutAddress::area(['district' => '%s', 'city' => '15 May', 'state' => 'EG-GZ']);"
        self.assertEqual("15 May, Giza", say(area % "15 May"))
        self.assertEqual("15 May, Giza", say(area % "15  may "))
        self.assertEqual("15 May City, 15 May, Giza", say(area % "15 May City"))

    def test_an_area_the_street_line_already_is_is_said_once(self):
        """FR-022: every reader of address() (Order confirmed, the order email, My Account's order page) follows."""
        lines = lambda street, language, type="shipping": say(
            f"return OrderWords::address(order($flat, ['get_{type}_address_1' => '{street}'], '{type}'), '{type}');", language)
        self.assertEqual(["14 7th District, floor 3, apartment 8", "Sheikh Zayed, Giza"], lines("7th District", "en"))
        self.assertEqual("Sheikh Zayed, Giza", lines("7th district", "en", "billing")[1])
        # Written in one language, read in the other.
        self.assertEqual("الشيخ زايد، الجيزة", lines("7th district", "ar")[1])
        self.assertEqual("Sheikh Zayed, Giza", lines("الحي السابع", "en")[1])
        self.assertEqual("7th district, Sheikh Zayed, Giza", lines("7th district road", "en")[1])

    def test_the_account_order_page_keeps_no_copy_of_the_rule(self):
        page = (SITE.parent / "mizzey-theme" / "inc" / "account-order.php").read_text(encoding="utf-8")
        self.assertIn("OrderWords::address($order, $type)", page)
        self.assertNotIn("OrderWords::parts(", page)

    def test_the_parts_the_order_keeps_are_not_changed(self):
        parts = say("return OrderWords::parts(order(['district' => 'Sheikh Zayed', 'building' => '12'] + $flat, ['get_shipping_address_1' => '12 Road 9']));")
        self.assertEqual(("Sheikh Zayed", "Sheikh Zayed", "12", "12 Road 9"), (parts["district"], parts["city"], parts["building"], parts["address_1"]))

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

    def test_a_product_renamed_to_the_start_of_the_ordered_name_loses_no_words(self):
        item = lambda name, title, *values, language="en": say(
            f"return OrderWords::item(new WC_Order_Item_Product(['get_name' => '{name}', 'get_product' => new WC_Product_Variation(['get_title' => '{title}']), "
            f"'all' => meta({', '.join(repr(v) for v in values)}), 'short' => meta({', '.join(repr(v) for v in values)})]));", language)
        self.assertEqual(["Shirt - Classic", "Red"], item("Shirt - Classic - Red", "Shirt", "Red"))
        self.assertEqual(["Shirt - Red", "Red"], item("Shirt - Red", "Shirt - Red", "Red"))
        # An option deleted since prints its slug: the ordered name still has its words.
        self.assertEqual(["Mug", "24 oz"], item("Mug - 24 oz", "Mug", "24-oz"))
        self.assertEqual(["Mug", "Blue, 24 oz"], item("Mug - Blue, 24 oz", "Mug", "Blue", "24-oz"))
        # An Arabic slug comes decoded from the order, and percent-encoded from sanitize_title().
        self.assertEqual(["كوب", "أحمر غامق"], item("كوب - أحمر غامق", "كوب", "أحمر-غامق"))
        # Ordered in the other language, the product's name the same: the options are the page's.
        self.assertEqual(["Mug", "Blue"], item("Mug - أزرق", "Mug", "Blue"))
        self.assertEqual(["كوب - أزرق", "Blue"], item("كوب - أزرق", "Mug", "Blue"))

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

    def test_my_accounts_order_page_names_an_area_once_where_the_street_is_the_area_itself(self):
        """specs/071 FR-024 on an order that keeps its address parts (specs/074)."""
        page = lambda street, language: say(r"""
            function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
            function add_action(...$a) {} function add_filter(...$a) {}
            eval('namespace MizzeySite\Theme\Components; function element($t, $a = [], ...$c) { return "<$t>" . implode("", $c) . "</$t>"; }');
            require dirname($GLOBALS['root']) . '/mizzey-theme/inc/account-order.php';
            $order = new class(order($flat)->d) extends WC_Order { public function get_address($t = '') {
                return ['first_name' => 'Mona', 'last_name' => '', 'address_1' => $this->d['get_shipping_address_1'], 'address_2' => $this->d['get_shipping_address_2'],
                    'city' => 'Sheikh Zayed', 'state' => 'EG-GZ', 'country' => 'EG', 'phone' => '']; } };
            $order->d['get_shipping_address_1'] = '__STREET__';
            return \MizzeySite\Theme\AccountOrder\address($order);""".replace("__STREET__", street), language)
        self.assertIn("<span>14 7th district, floor 3, apartment 8</span><span>Sheikh Zayed, Giza</span>", page("7th district", "en"))
        self.assertIn("<span>الشيخ زايد، الجيزة</span>", page("الحي السابع", "ar"))
        self.assertIn("<span>7th district, Sheikh Zayed, Giza</span>", page("Al Nakheel Street", "en"))

    def test_a_name_that_looks_like_a_tag_is_kept_and_printed_as_text(self):
        """t152 "hostile item and address render as text": the name is what was ordered, and the page escapes it."""
        hostile = "<img src=x onerror=alert(152)>"
        item = lambda name, product="": say(f"return OrderWords::item(new WC_Order_Item_Product(['get_name' => '{name}'{product}]));")
        self.assertEqual([hostile, ""], item(hostile))
        self.assertEqual(["Cable <2 m", ""], item("Cable <2 m"))
        variation = ", 'get_product' => new WC_Product_Variation(['get_title' => 'Cable <2 m']), 'all' => meta('Blue')"
        self.assertEqual(["Cable <2 m", "Blue"], item("Cable <2 m - Blue", variation))
        html = say(self.LINE + r"""
            eval('namespace MizzeySite\Theme\Components; function element($t, $a = [], ...$c) { return "<$t class=\"" . ($a["class"] ?? "") . "\">" . implode("", $c) . "</$t>"; }');
            eval('namespace MizzeySite\Theme\AccountHub; function thumbnail($p) { return ""; }');
            require dirname($GLOBALS['root']) . '/mizzey-theme/inc/account-order.php';
            $line = new WC_Order_Item_Product(['get_name' => '<img src=x onerror=alert(152)>', 'get_quantity' => 1, 'all' => meta('<img src=x onerror=alert(152)>Blue')]);
            return \MizzeySite\Theme\AccountOrder\order_item($line, new WC_Order(['get_currency' => 'EGP']));""")
        self.assertNotIn(hostile, html)
        self.assertIn('<span class="mizzey-order__item-name">&lt;img src=x onerror=alert(152)&gt;</span>', html)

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
