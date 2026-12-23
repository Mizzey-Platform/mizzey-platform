"""The invoice as the receipt card (spec 077, slice 4; ADM-92, ACCT-12).

`MizzeySite\\Invoices\\InvoiceReceipt::model()` reads a saved order into the card's facts, `InvoiceLayout::pages()`
breaks its lines over A4 pages as C1-Invoice draws them, `InvoiceLayout::html()` writes the pages, and
`InvoiceRoutes::allowed()` says who may download. The order is a stand-in object: no WordPress is needed.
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
namespace MizzeySite\Checkout { final class EgyptianAddress { public const DISTRICT = 'mizzey/district'; }
    final class CheckoutAddress { public static function street(array $p): string { return $p['building'] . ' ' . $p['address_1']; } }
    final class OrderWords { public static ?array $parts = null; public static function parts($o, string $t = ''): ?array { return self::$parts; } } }
namespace MizzeySite\Address { final class AddressDirectory { public static function stateName(string $state): string { return $state === 'C' ? 'القاهرة' : $state; } } }
namespace MizzeySite\Payments\PayTabs { final class PayTabsProvider { public const ID = 'mizzey_paytabs'; } }
namespace MizzeySite\Security { final class WindowCounter {
    public static array $rows = [];
    public static function read(string $key, int $now, int $window): array { $r = self::$rows[$key] ?? null; return $r !== null && $r[1] > $now ? ['count' => $r[0], 'until' => $r[1]] : ['count' => 0, 'until' => $now + $window]; }
    public static function write(string $key, int $count, int $until): void { self::$rows[$key] = [$count, $until]; }
} }
namespace MizzeySite\Invoices { final class InvoiceNumber { public static function issuable($o): bool { return true; } public static function issue(int $id): void {} public static function of(int $id): string { return 'INV-1'; } }
    final class InvoicePdf { public static function bytes($o): string { return ''; } } }
namespace MizzeySite\Orders { final class StatusModel { public static function isCash($o): bool { return $o->get_payment_method() === 'cod'; } public static function isDelivered($o): bool { return in_array($o->get_status(), ['completed', 'cod-collected'], true); } } }
namespace {
define('ABSPATH', __DIR__);
class Bag
{
    public function __construct(public array $d = []) {}
    public function __call($name, $args) { return $this->d[$name] ?? ''; }
    public function get_meta($key = '', $single = true) { return $this->d['meta'][$key] ?? ''; }
    public function get_items($type = 'line_item') { return $this->d['items'][is_array($type) ? $type[0] : $type] ?? []; }
    public function get_fees() { return $this->get_items('fee'); }
    public function get_tax_totals() { return $this->d['tax_totals'] ?? []; }
    public function get_formatted_meta_data($p = '_', $h = false) { return $this->d['meta_data'] ?? []; }
}
class WC_Order extends Bag {}
class WC_Order_Item_Product extends Bag {}
class WC_Order_Item_Coupon extends Bag {}
class WC_Order_Item_Fee extends Bag {}
class WC_Order_Item_Tax extends Bag {}
class WC_DateTime extends DateTime {}
function __($t, $d = null) { return $t; }
function _x($t, $c, $d = null) { return $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function esc_attr($t) { return esc_html($t); }
function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = null) { return esc_html($t); }
function apply_filters($hook, $value) { return $value; }
function get_option($k, $def = false) { return $GLOBALS['opts'][$k] ?? $def; }
function wp_strip_all_tags($s) { return strip_tags((string) $s); }
function maybe_unserialize($s) { return $s; }
function wp_date($f, $ts) { return gmdate('j F Y', (int) $ts); }
function wc_price($a, $args = []) { return '<span>' . ($a < 0 ? '-' : '') . 'EGP&nbsp;' . number_format(abs((float) $a), (int) ($args['decimals'] ?? 2)) . '</span>'; }
function WC() { return (object) ['countries' => new class { public function get_states($c) { return ['C' => 'Cairo']; } }]; }
function get_current_user_id() { return $GLOBALS['uid']; }
function current_user_can($cap) { return in_array($cap, $GLOBALS['caps'], true); }
function absint($v) { return abs((int) $v); }
function wp_unslash($v) { return $v; }
function sanitize_text_field($v) { return trim((string) $v); }
function wc_get_order($id) { return $id === 42 ? new WC_Order(['get_id' => 42, 'get_customer_id' => 5]) : false; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'good-' . $action ? 1 : false; }
// WordPress's own answer to a failed check_admin_referer(), which the download used before (spec 077, m10).
function check_admin_referer($action) { if (wp_verify_nonce($_REQUEST['_wpnonce'] ?? ($_GET['_wpnonce'] ?? ''), $action)) { return 1; } wp_die('The link you followed has expired.', 'Something went wrong.', ['response' => 403]); }
final class Died extends Exception { public function __construct(public array $args) { parent::__construct('died'); } }
function wp_die($message = '', $title = '', $args = []) { throw new Died([$message, $title, $args]); }
function answer(array $get) { $_GET = $get; try { \MizzeySite\Invoices\InvoiceRoutes::maybeDownload(); return 'sent'; } catch (Died $d) { return $d->args; } }
$GLOBALS['wpdb'] = new class {
    public $options = 'wp_options';
    public function prepare($q, ...$a) { return $q . '|' . implode(',', $a); }
    public function get_var($q) { return str_contains($q, 'num_decimals') ? '0' : (str_contains($q, 'woocommerce_currency') ? 'EGP' : ''); }
};
foreach (['Invoices/InvoiceSettings', 'Invoices/InvoiceDocument', 'Invoices/InvoiceRoutes', 'Invoices/InvoiceReceipt', 'Invoices/InvoiceLayout'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
use MizzeySite\Checkout\OrderWords;
use MizzeySite\Invoices\InvoiceLayout;
use MizzeySite\Invoices\InvoiceReceipt;
use MizzeySite\Invoices\InvoiceRoutes;
function flat_line(array $line): string { return implode('', array_map(static fn (array $p): string => $p[0], $line)); }

$GLOBALS['opts'] = [
    'mizzey_invoice_legal_name' => 'Seller Co', 'mizzey_invoice_legal_address' => '18 Street 90, Cairo',
    'mizzey_invoice_contact_email' => 'hello@example.invalid', 'mizzey_invoice_contact_phone' => '+20 2 0000 0000',
    'mizzey_invoice_tax_number' => '512-845-367', 'mizzey_invoice_commercial_register' => '184526',
    'mizzey_invoice_note' => 'Prices include VAT. Returns follow the policy.',
];
$item = static fn (string $name, int $qty, float $sub, float $tax = 0.0, array $meta = []): WC_Order_Item_Product => new WC_Order_Item_Product(['get_name' => $name, 'get_quantity' => $qty, 'get_subtotal' => $sub, 'get_subtotal_tax' => $tax, 'meta_data' => $meta]);
$order = static function (array $set) use ($item): WC_Order {
    return new WC_Order($set + [
        'get_id' => 7, 'get_order_number' => '10482', 'get_currency' => 'EGP', 'get_date_created' => new WC_DateTime('2026-10-14 10:00:00'),
        'get_prices_include_tax' => false, 'get_discount_total' => 0, 'get_discount_tax' => 0, 'get_shipping_total' => 0, 'get_shipping_tax' => 0,
        'get_shipping_method' => 'Standard', 'get_total_refunded' => 0, 'get_payment_method' => 'cod', 'get_payment_method_title' => 'Cash on delivery',
        'get_formatted_billing_full_name' => 'Nour Hassan', 'get_billing_address_1' => 'Street 14, Building 3', 'get_billing_city' => 'Nasr City',
        'get_billing_state' => 'C', 'get_billing_phone' => '01001234567', 'get_billing_email' => 'nour@example.invalid',
        'items' => ['line_item' => [$item('Serum', 1, 1400)]], 'get_total' => 1400,
    ]);
};
$measure = static fn (string $text, float $size, int $weight): float => mb_strlen($text) * $size * ($weight >= 700 ? 0.6 : 0.55);
$names = ['KALIDI Corduroy Tote Shoulder Bag', 'TopMost Aluminum RFID Blocking Card Wallet', 'MySweetSmile Toothpaste with Strawberry Flavour', 'PRO SPIN Carbon Fibre Table Tennis Racket', 'Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs', 'LOKDLAWEN Beard Grooming Care Kit', 'Hubulk Stainless Steel Dog Bowls, 2 Pieces', 'Outdoor Garden Hose Water Timer', 'Rheal Clean Greens Organic Powder 150 g', 'Electric Toothbrush with Rotating Head', 'Bulletproof Brain Octane MCT Oil, 3 oz', 'Demita Electric Toothbrush for Teeth'];
$many = static fn (int $n): array => array_map(static fn (int $i): WC_Order_Item_Product => $item($names[$i % 12], 1, 1000), range(0, $n - 1));
// Lines of one row each, as the twelve-item frame's specimen lines are drawn: the break is then the rule's alone.
$short = static fn (int $n): array => array_map(static fn (int $i): WC_Order_Item_Product => $item('Garden Hose Timer ' . ($i + 1), 1, 1000), range(0, $n - 1));
$split = static function (WC_Order $o) use ($measure): array {
    $model = InvoiceReceipt::model($o, 'INV-000001', 1792000000);
    return array_map(static fn (array $p): int => count($p['items']), InvoiceLayout::pages($model, $measure));
};
$coupon = new WC_Order_Item_Coupon(['get_code' => 'welcome10', 'meta' => ['coupon_info' => json_encode([1, 'welcome10', 'percent', 10])]]);
$discounted = $order(['items' => ['line_item' => [$item('Serum', 1, 10540)], 'coupon' => [$coupon]], 'get_discount_total' => 1054, 'get_total' => 9486]);
$taxed = $order(['get_prices_include_tax' => true, 'items' => ['line_item' => [$item('Serum', 2, 3070.18, 429.82)]], 'get_total' => 3500]);
$taxed->d['items']['tax'] = [new WC_Order_Item_Tax(['get_label' => 'VAT', 'get_rate_percent' => 14, 'get_tax_total' => 429.82, 'get_shipping_tax_total' => 0])];
$refunded = $order(['get_total_refunded' => 30, 'get_total' => 245]);
$withStock = $order(['items' => ['line_item' => [$item('Serum', 2, 200, 0, [(object) ['key' => 'pa_size', 'display_key' => 'Size', 'display_value' => '<p>300 g</p>'], (object) ['key' => 'Backordered', 'display_key' => 'Backordered', 'display_value' => '1']])]]]);
$arabic = $order(['meta' => ['wpml_language' => 'ar']]);
$rows = static fn (array $m): array => array_map(static fn (array $r): string => $r['label'] . '=' . $r['value'], $m['rows']);
$after = static fn (array $m): array => array_map(static fn (array $r): string => $r['label'] . '=' . $r['value'], $m['after']);
$pill = static fn (array $set): array => InvoiceReceipt::model($order($set), 'INV-1', 1792000000)['payment'];
$long = $order(['items' => ['line_item' => array_merge([$item(str_repeat('Long bilingual name with options ', 8), 1, 100)], $many(11))]]);
$twelve = InvoiceReceipt::model($order(['items' => ['line_item' => $short(12)], 'get_total' => 12000]), 'INV-2026-004821', 1792000000);
$html12 = InvoiceLayout::html($twelve, $measure, '');
$htmlAr = InvoiceLayout::html(InvoiceReceipt::model($arabic, 'INV-1', 1792000000), $measure, '');
$bare = $GLOBALS['opts'];
$GLOBALS['opts'] = ['mizzey_invoice_legal_name' => 'Seller Co'];
$missing = InvoiceReceipt::model($order([]), 'INV-1', 1792000000);
$GLOBALS['opts'] = $bare;
$access = [];
foreach ([[5, []], [9, []], [0, []], [9, ['edit_shop_orders']]] as [$uid, $caps]) {
    $GLOBALS['uid'] = $uid; $GLOBALS['caps'] = $caps;
    $access[] = InvoiceRoutes::allowed($order(['get_customer_id' => 5]));
}
$GLOBALS['uid'] = 0; $GLOBALS['caps'] = [];
$access[] = InvoiceRoutes::allowed($order(['get_customer_id' => 0]));
// The download's answers: signed in as the owner of order 42 (customer 5), with no limit reached yet.
$GLOBALS['uid'] = 5; $GLOBALS['caps'] = [];
$good = 'good-' . InvoiceRoutes::ACTION . '_42';
$answers = ['unknown' => answer(['mizzey-invoice' => '777', '_wpnonce' => 'good-' . InvoiceRoutes::ACTION . '_777']), 'bad' => answer(['mizzey-invoice' => '42', '_wpnonce' => 'forged']), 'missing' => answer(['mizzey-invoice' => '42'])];
$limit = [];
for ($i = 0; $i < 12 && method_exists(\MizzeySite\Invoices\InvoiceRoutes::class, "refusal"); $i++) {
    $limit[] = InvoiceRoutes::refusal(wc_get_order(42), 42, $good);
}
$answers['limited'] = answer(['mizzey-invoice' => '42', '_wpnonce' => $good]);
$GLOBALS['uid'] = 9; $GLOBALS['caps'] = ['edit_shop_orders'];
$staff = [];
for ($i = 0; $i < 30 && method_exists(\MizzeySite\Invoices\InvoiceRoutes::class, "refusal"); $i++) {
    $staff[] = InvoiceRoutes::refusal(wc_get_order(42), 42, 'good-' . InvoiceRoutes::ACTION . '_42');
}
$GLOBALS['uid'] = 0; $GLOBALS['caps'] = [];
$calls = 0;
$counted = static function (string $text, float $size, int $weight) use (&$calls, $measure): float { $calls++; return $measure($text, $size, $weight); };
$wrapped = count(InvoiceLayout::broken(str_repeat('x', 2000), 248, 13, 500, $counted));
$GLOBALS['opts']['mizzey_invoice_legal_name'] = str_repeat('Seller ', 300);
$capped = InvoiceReceipt::model($order(['get_formatted_billing_full_name' => str_repeat('Nour ', 300), 'get_billing_address_1' => str_repeat('Street ', 300)]), 'INV-1', 1792000000);
$GLOBALS['opts'] = $bare;
echo json_encode([
    'one' => $split($order([])), 'three' => $split($order(['items' => ['line_item' => $many(3)]])),
    'twelve' => $split($order(['items' => ['line_item' => $short(12)]])), 'twelve_drawn' => $split($order(['items' => ['line_item' => $many(12)]])), 'thirty' => $split($order(['items' => ['line_item' => $many(30)]])),
    'long' => $split($long),
    'discount' => $rows(InvoiceReceipt::model($discounted, 'INV-1', 1792000000)),
    'taxed' => $rows(InvoiceReceipt::model($taxed, 'INV-1', 1792000000)), 'taxed_total' => InvoiceReceipt::model($taxed, 'INV-1', 1792000000)['total'],
    'refund' => $after(InvoiceReceipt::model($refunded, 'INV-1', 1792000000)),
    'paid_card' => $pill(['get_payment_method' => 'mizzey_paytabs', 'get_payment_method_title' => 'Debit or credit card', 'get_transaction_id' => 'TST123']),
    'unconfirmed_card' => $pill(['get_payment_method' => 'mizzey_paytabs', 'get_payment_method_title' => 'Debit or credit card', 'get_transaction_id' => '']),
    'cash' => $pill(['get_status' => 'cod-collected']), 'cash_pending' => $pill(['get_status' => 'processing']), 'other' => $pill(['get_payment_method' => 'bacs', 'get_payment_method_title' => 'Bank transfer']),
    'options' => InvoiceReceipt::model($withStock, 'INV-1', 1792000000)['items'][0],
    'seller' => InvoiceReceipt::model($order([]), 'INV-1', 1792000000)['seller'], 'missing' => $missing['seller'], 'missing_note' => $missing['note'],
    'district' => array_map(static fn (string $street): string => implode('|', array_map('flat_line', InvoiceReceipt::model($order(['get_billing_address_1' => $street, 'meta' => ['_wc_billing/mizzey/district' => 'Dar Masr &#8211; ElAndalos']]), 'INV-1', 1792000000)['customer']['lines'])), ['Dar Masr – ElAndalos', 'dar masr -  Elandalos', 'Street 14', 'Dar Masr – ElAndalos 2']),
    'spoken' => (static function () use ($order): array {
        OrderWords::$parts = ['building' => '14', 'address_1' => 'Street 90', 'city' => 'الشيخ زايد', 'district' => 'الحي السابع'];
        $lines = array_map('flat_line', InvoiceReceipt::model($order(['meta' => ['_wc_billing/mizzey/district' => '7th district']]), 'INV-1', 1792000000)['customer']['lines']);
        OrderWords::$parts = null;
        return $lines;
    })(),
    // An order to Egypt says its governorate in the order's language, and a district named as its city once.
    'place' => (static function () use ($order): array {
        $place = static fn (array $set): string => flat_line(InvoiceReceipt::model($order($set), 'INV-1', 1792000000)['customer']['lines'][1]);
        $stored = $place(['get_billing_country' => 'EG', 'get_billing_city' => '15 May', 'meta' => ['_wc_billing/mizzey/district' => '15  may']]);
        OrderWords::$parts = ['building' => '14', 'address_1' => 'Street 90', 'city' => '١٥ مايو', 'district' => '١٥ مايو'];
        $shown = $place(['get_billing_country' => 'EG', 'meta' => ['_wc_billing/mizzey/district' => '15 May', 'wpml_language' => 'ar']]);
        OrderWords::$parts = null;
        return [$stored, $shown, $place(['get_billing_country' => 'AE'])];
    })(),
    'repeats' => array_map(static fn (string $street): bool => InvoiceReceipt::repeats($street, 'Dar Masr', ''), ['', ' ', '-', '– -', 'dar - masr', 'Street 14']),
    'long_word' => ['lines' => $wrapped, 'calls' => $calls],
    'capped' => [mb_strlen($capped['seller']['name']), mb_strlen($capped['customer']['name']), max(array_map(static fn (array $l): int => mb_strlen(flat_line($l)), $capped['customer']['lines']))],
    'html12' => $html12, 'html_ar' => $htmlAr, 'access' => $access,
    'answers' => $answers, 'limit' => $limit, 'staff' => array_values(array_unique($staff)),
    'runs' => InvoiceLayout::runs('زيت MCT للطاقة 3 oz، مقاس كبير'),
    'families' => [InvoiceLayout::family(400, true), InvoiceLayout::family(700, true), InvoiceLayout::family(900, true), InvoiceLayout::family(500, false), InvoiceLayout::family(700, false), InvoiceLayout::family(900, false)],
], JSON_UNESCAPED_UNICODE);
}
"""


def flat(line: list) -> str:
    return "".join(part[0] for part in line)


class InvoiceReceipt(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        done = subprocess.run([php, "-r", RUN, str(SRC)], capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0:
            raise AssertionError(done.stderr or done.stdout)
        cls.out = json.loads(done.stdout)

    def test_us5_one_item_and_three_items_fit_one_page_with_the_totals(self) -> None:
        self.assertEqual([1], self.out["one"])
        self.assertEqual([3], self.out["three"])

    def test_us5_twelve_items_put_eight_lines_before_continues_on_page_2(self) -> None:
        self.assertEqual([8, 4], self.out["twelve"])
        # The board's own names, some on two lines: the break comes earlier and the last page still keeps four.
        self.assertEqual(12, sum(self.out["twelve_drawn"]))
        self.assertGreaterEqual(self.out["twelve_drawn"][-1], 4)
        html = self.out["html12"]
        self.assertEqual(1, html.count("Continues on page"))
        self.assertIn("continued", html)
        self.assertEqual(1, html.count("Payment method"))
        self.assertEqual(1, html.count(">Total<"))
        self.assertEqual(2, html.count("Prices include VAT. Returns follow the policy."))
        self.assertIn("<pagebreak", html)

    def test_us5_a_longer_order_sets_no_fixed_row_limit_and_keeps_lines_with_the_totals(self) -> None:
        self.assertEqual(30, sum(self.out["thirty"]))
        self.assertGreater(self.out["thirty"][1], 8)
        self.assertGreaterEqual(self.out["thirty"][-1], 4)

    def test_edge_a_long_wrapped_name_moves_the_break_earlier(self) -> None:
        self.assertEqual(12, sum(self.out["long"]))
        self.assertLess(self.out["long"][0], 8)

    def test_074_the_street_is_the_done_lines_and_the_place_reads_in_the_receipts_language(self) -> None:
        self.assertEqual("14 Street 90", self.out["spoken"][0])
        self.assertIn("الحي السابع", self.out["spoken"][1])
        self.assertIn("الشيخ زايد", self.out["spoken"][1])

    def test_the_place_is_in_the_orders_language_and_says_a_district_named_as_its_city_once(self) -> None:
        self.assertEqual(["15 May, القاهرة", "١٥ مايو، القاهرة", "Nasr City, Cairo"], self.out["place"])

    def test_an_address_written_as_its_district_alone_names_it_once(self) -> None:
        alone, typed, street, longer = self.out["district"]
        self.assertEqual(1, alone.count("Dar Masr"), alone)
        self.assertEqual(1, typed.lower().count("dar masr"), typed)
        self.assertRegex(street, r"Street 14.*\|Dar Masr")
        self.assertRegex(longer, r"ElAndalos 2.*\|Dar Masr")

    def test_a_street_line_that_says_nothing_never_stands_for_an_area_without_a_name(self) -> None:
        self.assertEqual([False, False, False, False, True, False], self.out["repeats"])

    def test_us5_the_discount_carries_its_code_and_rate_between_subtotal_and_delivery(self) -> None:
        self.assertEqual(["Subtotal=EGP\u00a010,540", "Discount · WELCOME10, 10%=-EGP\u00a01,054", "Delivery=Free"], self.out["discount"])

    def test_us5_included_tax_is_named_and_never_added_twice(self) -> None:
        self.assertEqual(["Subtotal=EGP\u00a03,500", "Delivery=Free", "Tax · VAT 14%, included=EGP\u00a0430"], self.out["taxed"])
        self.assertEqual("EGP\u00a03,500", self.out["taxed_total"])

    def test_edge_a_refunded_order_shows_refunds_and_net_paid_after_payment(self) -> None:
        self.assertEqual(["Refunded=-EGP\u00a030", "Net paid=EGP\u00a0215"], self.out["refund"])

    def test_us5_the_pill_never_says_paid_before_the_payment_is_confirmed(self) -> None:
        self.assertEqual({"label": "Paid by card", "tick": True}, self.out["paid_card"])
        self.assertEqual({"label": "Debit or credit card", "tick": False}, self.out["unconfirmed_card"])
        self.assertEqual({"label": "Cash on delivery", "tick": True}, self.out["cash"])
        self.assertEqual({"label": "Cash on delivery", "tick": False}, self.out["cash_pending"])
        self.assertEqual({"label": "Bank transfer", "tick": False}, self.out["other"])

    def test_fr006_options_are_shown_and_no_stock_figure_or_sku(self) -> None:
        line = self.out["options"]
        self.assertEqual("300 g", line["options"])
        self.assertEqual("2", line["qty"])
        self.assertNotIn("Backordered", json.dumps(line))

    def test_fr009_the_seller_comes_from_settings_and_empty_lines_are_left_off(self) -> None:
        seller = self.out["seller"]
        self.assertEqual("Seller Co", seller["name"])
        self.assertEqual(
            ["18 Street 90, Cairo", "hello@example.invalid · +20 2 0000 0000", "Tax registration number 512-845-367", "Commercial register number 184526"],
            [flat(line) for line in seller["lines"]],
        )
        self.assertEqual({"name": "Seller Co", "lines": []}, self.out["missing"])
        self.assertEqual("", self.out["missing_note"])

    def test_fr005_an_arabic_order_mirrors_keeps_digits_left_to_right_and_sets_money_at_the_end_as_drawn(self) -> None:
        html = self.out["html_ar"]
        self.assertIn('dir="rtl"', html)
        # Each run is set in the board's weight: the order number in Inter Black, a line's amount in Inter Bold.
        self.assertIn('<bdo dir="ltr"><span style="font-family:inter900;">#10482</span></bdo>', html)
        self.assertIn('<bdo dir="ltr"><span style="font-family:inter700;">EGP\u00a01,400</span></bdo>', html)
        compact = html.replace(" ", "")
        # The board ends money at its column's or panel's end, the left in Arabic (FR-005 as ruled for slice 4).
        self.assertRegex(compact, 'text-align:left;(?:(?!text-align)[^>])*>(<divdir="rtl">)?<bdodir="ltr"><spanstyle="font-family:inter[0-9]+;">EGP')
        self.assertNotRegex(compact, 'text-align:right;(?:(?!text-align)[^>])*>(<divdir="rtl">)?<bdodir="ltr"><spanstyle="font-family:inter[0-9]+;">EGP')
        self.assertNotIn("font-weight", html)

    def test_fr005_arabic_is_set_in_tajawal_and_latin_and_figures_in_inter(self) -> None:
        # Arabic words, with the spaces between them, are one Tajawal run; Latin and figures are Inter.
        self.assertEqual([["زيت", True], [" MCT ", False], ["للطاقة", True], [" 3 oz", False], ["، مقاس كبير", True]], self.out["runs"])
        # Tajawal has no 700: bold Arabic is its 500, as in the emails.
        self.assertEqual(["tajawal400", "tajawal500", "tajawal900", "inter500", "inter700", "inter900"], self.out["families"])

    def test_k4_a_long_unbroken_word_is_measured_once_a_letter(self) -> None:
        # 2,000 letters with no space: each letter is measured once, not the whole growing line again.
        self.assertGreater(self.out["long_word"]["lines"], 30)
        self.assertLess(self.out["long_word"]["calls"], 2 * 2000 + 50)

    def test_k4_party_fields_are_capped_so_one_order_cannot_flood_the_page(self) -> None:
        # A seller name, a customer name or an address line of 2,000 letters is cut at 200, with an ellipsis.
        self.assertTrue(all(n <= 201 for n in self.out["capped"]), self.out["capped"])

    def test_ac11_only_the_owner_or_staff_may_download(self) -> None:
        # The owner; another shopper; signed out; staff; signed out on a guest order.
        self.assertEqual([True, False, False, True, False], self.out["access"])

    def test_m10_an_unknown_order_and_a_wrong_nonce_get_the_same_answer(self) -> None:
        # Launch security: the address never tells which orders exist. An unknown id, a real id with a forged nonce and one
        # with no nonce are answered alike, status and body.
        answers = self.out["answers"]
        self.assertEqual(answers["unknown"], answers["bad"])
        self.assertEqual(answers["unknown"], answers["missing"])
        self.assertEqual(403, answers["unknown"][2]["response"])

    def test_m10_a_customer_has_ten_downloads_a_minute_then_the_same_answer_with_429(self) -> None:
        self.assertEqual([0] * 10 + [429, 429], self.out["limit"])
        limited = self.out["answers"]["limited"]
        self.assertEqual(429, limited[2]["response"])
        self.assertEqual(self.out["answers"]["unknown"][:2], limited[:2])

    def test_m10_staff_are_not_limited(self) -> None:
        self.assertEqual([0], self.out["staff"])


if __name__ == "__main__":
    unittest.main()
