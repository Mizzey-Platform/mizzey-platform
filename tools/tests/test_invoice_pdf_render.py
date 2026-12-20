"""The invoice PDF against the C1-Invoice frames (spec 077, slice 4; FR-005, FR-008, FR-010; K-1, K-2, K-4).

The real `InvoicePdf::bytes()` renders stand-in orders through the bundled mPDF: one item, three items, a discount and
twelve items in English, and three items in Arabic. Each page must be A4, and the words the board places must sit at
the board's positions, in px at 96 dpi, read back from the PDF with PyMuPDF. Set MIZZEY_INVOICE_PDF_DIR to keep the
files for a visual comparison.
"""

from __future__ import annotations

import json
import os
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
PX = 96 / 72

RUN = r"""
namespace MizzeySite\Checkout { final class EgyptianAddress { public const DISTRICT = 'mizzey/district'; } }
namespace MizzeySite\Payments\PayTabs { final class PayTabsProvider { public const ID = 'mizzey_paytabs'; } }
namespace MizzeySite\Orders { final class StatusModel { public static function isCash($o): bool { return $o->get_payment_method() === 'cod'; } public static function isDelivered($o): bool { return $o->get_status() === 'cod-collected'; } } }
namespace MizzeySite\Emails { final class OrderLanguage { public static function during($o, callable $work) { return $work(); } } }
namespace MizzeySite\Invoices { final class InvoiceNumber { public static function of(int $id): string { return 'INV-2026-004821'; } public static function issuedAt(int $id): ?int { return 1792000000; } } }
namespace {
define('ABSPATH', __DIR__);
class Bag
{
    public function __construct(public array $d = []) {}
    public function __call($name, $args) { return $this->d[$name] ?? ''; }
    public function get_meta($key = '', $single = true) { return $this->d['meta'][$key] ?? ''; }
    public function get_items($type = 'line_item') { return $this->d['items'][is_array($type) ? $type[0] : $type] ?? []; }
    public function get_fees() { return $this->get_items('fee'); }
    public function get_formatted_meta_data($p = '_', $h = false) { return $this->d['meta_data'] ?? []; }
}
class WC_Order extends Bag {}
class WC_Order_Item_Product extends Bag {}
class WC_Order_Item_Coupon extends Bag {}
class WC_Order_Item_Tax extends Bag {}
class WC_DateTime extends DateTime {}
function __($t, $d = null) { return $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function esc_attr($t) { return esc_html($t); }
function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = null) { return esc_html($t); }
function esc_attr__($t, $d = null) { return esc_html($t); }
function apply_filters($hook, $value) { return $value; }
function get_option($k, $def = false) { return $GLOBALS['opts'][$k] ?? $def; }
function wp_strip_all_tags($s) { return strip_tags((string) $s); }
function maybe_unserialize($s) { return $s; }
function wp_date($f, $ts) { return gmdate('j F Y', (int) $ts); }
function wc_price($a, $args = []) { return '<span>' . ($a < 0 ? '-' : '') . 'EGP&nbsp;' . number_format(abs((float) $a), (int) ($args['decimals'] ?? 2)) . '</span>'; }
function WC() { return (object) ['countries' => new class { public function get_states($c) { return ['C' => 'Cairo']; } }]; }
function trailingslashit($p) { return rtrim($p, '/\\') . '/'; }
function get_temp_dir() { return sys_get_temp_dir(); }
function wp_mkdir_p($p) { return is_dir($p) || mkdir($p, 0777, true); }
$GLOBALS['wpdb'] = new class {
    public $options = 'wp_options';
    public function prepare($q, ...$a) { return $q . '|' . implode(',', $a); }
    public function get_var($q) { return str_contains($q, 'num_decimals') ? '0' : (str_contains($q, 'woocommerce_currency') ? 'EGP' : ''); }
};
foreach (['InvoiceSettings', 'InvoiceDocument', 'InvoiceReceipt', 'InvoiceLayout', 'InvoicePdf'] as $file) {
    require $argv[1] . '/Invoices/' . $file . '.php';
}
$GLOBALS['opts'] = [
    'mizzey_invoice_legal_name' => 'Mizzey for Trading and E-Commerce LLC', 'mizzey_invoice_legal_address' => '18 Street 90, Fifth Settlement, New Cairo, Cairo',
    'mizzey_invoice_contact_email' => 'hello@example.invalid', 'mizzey_invoice_contact_phone' => '+20 2 2810 4455',
    'mizzey_invoice_tax_number' => '512-845-367', 'mizzey_invoice_commercial_register' => '184526',
    'mizzey_invoice_note' => 'Prices include VAT at 14%. Returns and refunds follow the return and refund policy at mizzey.com.',
];
$item = static fn (string $name, int $qty, float $sub, array $meta = []): WC_Order_Item_Product => new WC_Order_Item_Product(['get_name' => $name, 'get_quantity' => $qty, 'get_subtotal' => $sub, 'get_subtotal_tax' => 0, 'meta_data' => $meta]);
$order = static fn (array $set): WC_Order => new WC_Order($set + [
    'get_id' => 7, 'get_order_number' => '10482', 'get_currency' => 'EGP', 'get_date_created' => new WC_DateTime('2026-10-14 10:00:00'),
    'get_prices_include_tax' => false, 'get_shipping_method' => 'Standard', 'get_payment_method' => 'mizzey_paytabs',
    'get_payment_method_title' => 'Debit or credit card', 'get_transaction_id' => 'TST1',
    'get_formatted_billing_full_name' => 'Nour Hassan', 'get_billing_address_1' => 'Street 14, Building 3, Floor 5', 'get_billing_city' => 'Nasr City',
    'get_billing_state' => 'C', 'get_billing_phone' => '01001234567', 'get_billing_email' => 'nour.hassan@example.com',
    'meta' => ['_wc_billing/mizzey/district' => '7th District'],
]);
$peach = $item('Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs', 1, 5640, [(object) ['key' => 'pa_size', 'display_key' => 'Size', 'display_value' => '300 g, Peach']]);
$three = [$peach, $item('MySweetSmile Toothpaste with Strawberry Flavour', 2, 3500), $item('Bulletproof Brain Octane MCT Oil, 3 oz', 1, 1400)];
$names = ['KALIDI Corduroy Tote Shoulder Bag', 'TopMost Aluminum RFID Blocking Card Wallet', 'MySweetSmile Toothpaste with Strawberry Flavour', 'PRO SPIN Carbon Fibre Table Tennis Racket', 'Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs', 'LOKDLAWEN Beard Grooming Care Kit', 'Hubulk Stainless Steel Dog Bowls, 2 Pieces', 'Outdoor Garden Hose Water Timer', 'Rheal Clean Greens Organic Powder 150 g', 'Electric Toothbrush with Rotating Head', 'Bulletproof Brain Octane MCT Oil, 3 oz', 'Demita Electric Toothbrush for Teeth'];
$coupon = new WC_Order_Item_Coupon(['get_code' => 'welcome10', 'meta' => ['coupon_info' => json_encode([1, 'welcome10', 'percent', 10])]]);
$cases = [
    'one' => $order(['items' => ['line_item' => [$item('Bulletproof Brain Octane MCT Oil, 3 oz', 1, 1400)]], 'get_total' => 1400]),
    'three' => $order(['items' => ['line_item' => $three], 'get_total' => 10540]),
    'discount' => $order(['items' => ['line_item' => $three, 'coupon' => [$coupon]], 'get_discount_total' => 1054, 'get_total' => 9486]),
    'twelve' => $order(['items' => ['line_item' => array_map(static fn (string $n): WC_Order_Item_Product => $item($n, 1, 3000), $names)], 'get_total' => 36000]),
    'arabic' => $order(['items' => ['line_item' => [$item('سيروم فيتامين سي للبشرة', 1, 1400), $item('معجون أسنان بنكهة الفراولة', 2, 3500), $item('زيت MCT للطاقة 3 oz', 1, 1400)]], 'get_total' => 6300, 'meta' => ['wpml_language' => 'ar']]),
];
$out = [];
foreach ($cases as $name => $o) {
    file_put_contents($argv[2] . '/' . $name . '.pdf', \MizzeySite\Invoices\InvoicePdf::bytes($o));
    $out[$name] = true;
}
echo json_encode($out);
}
"""


def words(pdf: Path) -> list[list[dict]]:
    """Each page's words with their boxes in px at 96 dpi, read with PyMuPDF."""
    import fitz

    pages = []
    with fitz.open(str(pdf)) as doc:
        for page in doc:
            pages.append([{"text": w[4], "x0": w[0] * PX, "y0": w[1] * PX, "x1": w[2] * PX, "y1": w[3] * PX} for w in page.get_text("words")])
    return pages


def find(page: list[dict], text: str) -> dict:
    for word in page:
        if word["text"] == text:
            return word
    raise AssertionError(f"{text!r} is not on the page: {[w['text'] for w in page][:80]}")


class InvoicePdfRender(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        try:
            import fitz  # noqa: F401
        except ImportError:
            raise unittest.SkipTest("PyMuPDF is not installed")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        keep = os.environ.get("MIZZEY_INVOICE_PDF_DIR")
        cls.dir = Path(keep) if keep else Path(tempfile.mkdtemp(prefix="mizzey-invoice-"))
        cls.dir.mkdir(parents=True, exist_ok=True)
        done = subprocess.run([php, "-r", RUN, str(SRC), str(cls.dir)], capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0 or not done.stdout.startswith("{"):
            raise AssertionError(done.stderr or done.stdout)
        cls.out = json.loads(done.stdout)
        cls.pages = {name: words(cls.dir / f"{name}.pdf") for name in cls.out}

    def sizes(self, name: str) -> list[tuple[float, float]]:
        from pypdf import PdfReader

        return [(round(float(p.mediabox.width), 1), round(float(p.mediabox.height), 1)) for p in PdfReader(str(self.dir / f"{name}.pdf")).pages]

    def test_fr008_every_case_prints_on_a4_pages(self) -> None:
        # The board prints the one, three, discount and Arabic frames on one page each, and twelve items on two.
        for name, count in {"one": 1, "three": 1, "discount": 1, "twelve": 2, "arabic": 1}.items():
            with self.subTest(name=name):
                self.assertEqual([(595.3, 841.9)] * count, self.sizes(name))

    def fonts(self, name: str) -> set[str]:
        import fitz

        with fitz.open(str(self.dir / f"{name}.pdf")) as doc:
            return {f[3].split("+")[-1] for page in doc for f in page.get_fonts()}

    def test_k1_the_receipt_is_set_in_inter_and_its_arabic_in_tajawal_subset(self) -> None:
        self.assertTrue({"Inter-Regular", "Inter-Medium", "Inter-Bold", "Inter-Black"} <= self.fonts("three"), self.fonts("three"))
        # The stand-in's Arabic is its item names (500); their figures stay in Inter.
        self.assertIn("Tajawal-Medium", self.fonts("arabic"))
        # Only the glyphs used are embedded, so a receipt stays small.
        for name in self.out:
            with self.subTest(name=name):
                self.assertLess((self.dir / f"{name}.pdf").stat().st_size, 120_000)

    def test_k1_the_seller_block_is_as_high_as_drawn(self) -> None:
        page = self.pages["three"][0]
        seller = find(page, "Seller")
        dates = find(page, "Date")
        # As drawn: the label (18), then five blocks 2 px apart, six lines of 20 (the address wraps once), so 148. The dates
        # strip follows after a 20 px gap and its text sits 12 px into the strip.
        self.assertAlmostEqual(seller["y0"] + 148 + 20 + 12, dates["y0"], delta=1.5)
        # The address wraps once: its last word starts the next line, 20 px below the first.
        street = find(page, "Street")
        cairo = [w for w in page if w["text"] == "Cairo" and w["x0"] < 400][0]
        self.assertAlmostEqual(street["y0"] + 20, cairo["y0"], delta=1)
        self.assertAlmostEqual(seller["x0"], cairo["x0"], delta=1)

    def test_k4_twelve_items_put_eight_lines_on_page_1_as_drawn(self) -> None:
        first, second = self.pages["twelve"]
        self.assertEqual(8, len([w for w in first if w["text"] == "EGP" and w["x0"] > 600]))
        self.assertEqual(4, len([w for w in second if w["text"] == "EGP" and w["x0"] > 600 and w["y0"] < 700]))

    def test_k1_the_card_blocks_sit_where_the_board_draws_them(self) -> None:
        page = self.pages["three"][0]
        seller = find(page, "Seller")
        self.assertAlmostEqual(119, seller["x0"], delta=3)
        self.assertAlmostEqual(250, seller["y0"], delta=6)
        item = find(page, "Item")
        self.assertAlmostEqual(119, item["x0"], delta=3)
        amount = find(page, "Amount")
        self.assertAlmostEqual(675, amount["x1"], delta=3)
        total = find(page, "Total")
        self.assertAlmostEqual(143, total["x0"], delta=3)
        foot = find(page, "Page")
        self.assertGreater(foot["y0"], 1000)
        self.assertLess(foot["y1"], 1084)

    def test_k4_twelve_items_continue_on_page_2_with_the_totals_on_the_last(self) -> None:
        first, second = self.pages["twelve"]
        first_text = " ".join(w["text"] for w in first)
        second_text = " ".join(w["text"] for w in second)
        self.assertIn("Continues on page 2", first_text)
        self.assertNotIn("Total", first_text.replace("Totals", ""))
        self.assertIn("continued", second_text)
        self.assertIn("Total", second_text)
        self.assertIn("Page 1 of 2", first_text)
        self.assertIn("Page 2 of 2", second_text)
        # No line runs into the "Continues" rule: the last line's amount ends above it.
        more = find(first, "Continues")
        amounts = [w for w in first if w["text"].replace(",", "").isdigit() and 665 < w["x1"] < 685 and w["y1"] < 1000 and abs(w["y0"] - more["y0"]) > 4]
        self.assertLess(max(w["y1"] for w in amounts), more["y0"] - 8)

    def test_us5_the_discount_shows_its_code_and_rate(self) -> None:
        text = " ".join(w["text"] for w in self.pages["discount"][-1])
        self.assertIn("WELCOME10, 10%", text)
        self.assertIn("-EGP", text)

    def test_fr005_arabic_mirrors_and_keeps_money_right_aligned_in_its_cell(self) -> None:
        page = self.pages["arabic"][0]
        text = " ".join(w["text"] for w in page)
        self.assertIn("10482", text)
        self.assertNotIn("28401", text)
        seller = find(page, "Seller")
        # The seller block starts on the right in Arabic: its label ends at the card's right inset.
        self.assertAlmostEqual(675, seller["x1"], delta=3)
        amounts = sorted((w for w in page if re.fullmatch(r"[\d,]+", w["text"]) and w["y0"] > 500 and w["y0"] < 800), key=lambda w: w["x0"])
        self.assertTrue(amounts)
        # The amount column sits at the card's left inset and its money ends at the cell's right edge (119 + 112).
        self.assertAlmostEqual(231, amounts[0]["x1"], delta=4)


if __name__ == "__main__":
    unittest.main()
