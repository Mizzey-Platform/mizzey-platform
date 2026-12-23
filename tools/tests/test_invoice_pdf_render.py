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
import unicodedata
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
PX = 96 / 72

RUN = r"""
namespace MizzeySite\Checkout { final class EgyptianAddress { public const DISTRICT = 'mizzey/district'; }
    final class CheckoutAddress { public static function street(array $p): string { return $p['building'] . ' ' . $p['address_1']; } }
    final class OrderWords { public static ?array $parts = null; public static function parts($o, string $t = ''): ?array { return self::$parts; } } }
namespace MizzeySite\Payments\PayTabs { final class PayTabsProvider { public const ID = 'mizzey_paytabs'; } }
namespace MizzeySite\Orders { final class StatusModel { public static function isCash($o): bool { return $o->get_payment_method() === 'cod'; } public static function isDelivered($o): bool { return $o->get_status() === 'cod-collected'; } } }
namespace MizzeySite\Emails { final class OrderLanguage { public static function during($o, callable $work) { $GLOBALS['lang'] = str_starts_with((string) $o->get_meta('wpml_language'), 'ar') ? 'ar' : 'en'; $r = $work(); $GLOBALS['lang'] = 'en'; return $r; } } }
namespace MizzeySite\Invoices { final class InvoiceNumber { public static function of(int $id): string { return 'INV-2026-004821'; } public static function issuedAt(int $id): ?int { return 1792000000; } } }
namespace {
define('ABSPATH', __DIR__);
$GLOBALS['ar'] = (require $argv[1] . '/../languages/mizzey-site-ar.l10n.php')['messages'];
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
function __($t, $d = null) { return ($GLOBALS['lang'] ?? 'en') === 'ar' ? ($GLOBALS['ar'][$t] ?? $t) : $t; }
function _x($t, $c, $d = null) { return ($GLOBALS['lang'] ?? 'en') === 'ar' ? ($GLOBALS['ar'][$c . "\4" . $t] ?? $t) : $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8'); }
function esc_attr($t) { return esc_html($t); }
function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = null) { return esc_html($t); }
function esc_attr__($t, $d = null) { return esc_html($t); }
function apply_filters($hook, $value) { return $value; }
// WPML String Translation's stand-in: an option the plugin's wpml-config.xml declares as an admin text reads in the
// order's language when a translation is registered; nothing swaps the stored values.
$GLOBALS['admin'] = array_map(static fn ($k): string => (string) $k['name'], simplexml_load_file($argv[1] . '/../wpml-config.xml')->xpath('//admin-texts/key') ?: []);
function get_option($k, $def = false) { $v = $GLOBALS['opts'][$k] ?? $def; return ($GLOBALS['lang'] ?? 'en') === 'ar' && in_array($k, $GLOBALS['admin'], true) ? ($GLOBALS['translated'][$k] ?? $v) : $v; }
function wp_strip_all_tags($s) { return strip_tags((string) $s); }
function maybe_unserialize($s) { return $s; }
function wp_date($f, $ts) { return ($GLOBALS['lang'] ?? 'en') === 'ar' ? gmdate('j', (int) $ts) . ' أكتوبر ' . gmdate('Y', (int) $ts) : gmdate('j F Y', (int) $ts); }
function wc_price($a, $args = []) { $n = number_format(abs((float) $a), (int) ($args['decimals'] ?? 2)); return '<span>' . ($a < 0 ? '-' : '') . (($GLOBALS['lang'] ?? 'en') === 'ar' ? $n . '<span class="mizzey-price-unit">&nbsp;' . __('EGP', 'mizzey-site') . '</span>' : 'EGP&nbsp;' . $n) . '</span>'; }
function WC() { return (object) ['countries' => new class { public function get_states($c) { return ['C' => ($GLOBALS['lang'] ?? 'en') === 'ar' ? 'القاهرة' : 'Cairo']; } }]; }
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
$EN = [
    'mizzey_invoice_legal_name' => 'Mizzey for Trading and E-Commerce LLC', 'mizzey_invoice_legal_address' => '18 Street 90, Fifth Settlement, New Cairo, Cairo',
    'mizzey_invoice_contact_email' => 'hello@example.invalid', 'mizzey_invoice_contact_phone' => '+20 2 2810 4455',
    'mizzey_invoice_tax_number' => '512-845-367', 'mizzey_invoice_commercial_register' => '184526',
    'mizzey_invoice_note' => 'Prices include VAT at 14%. Returns and refunds follow the return and refund policy at mizzey.com.',
];
$GLOBALS['translated'] = [
    'mizzey_invoice_legal_name' => 'ميزي للتجارة والتجارة الإلكترونية ش.ذ.م.م', 'mizzey_invoice_legal_address' => '18 شارع 90، التجمع الخامس، القاهرة الجديدة، القاهرة',
    'mizzey_invoice_note' => 'الأسعار تشمل ضريبة القيمة المضافة بنسبة 14%. تخضع المرتجعات والاسترداد لسياسة الإرجاع والاسترداد على mizzey.com.',
];
$GLOBALS['opts'] = $EN;
$tax = static fn (float $amount, string $label = 'VAT'): WC_Order_Item_Tax => new WC_Order_Item_Tax(['get_tax_total' => $amount, 'get_shipping_tax_total' => 0, 'get_rate_percent' => '14', 'get_label' => $label]);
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
$coupons = [new WC_Order_Item_Coupon(['get_code' => 'springsale-welcome-back-2026', 'meta' => ['coupon_info' => json_encode([1, 'x', 'percent', 10])]]), new WC_Order_Item_Coupon(['get_code' => 'loyalty-members-extra-saving', 'meta' => ['coupon_info' => json_encode([2, 'y', 'percent', 5])]])];
$fee = new Bag(['get_name' => 'Cash on delivery handling and verification fee for remote areas', 'get_total' => 60, 'get_total_tax' => 0]);
$cap = static fn (string $word): string => trim(str_repeat($word . ' ', 60));
$cases = [
    'one' => $order(['items' => ['line_item' => [$item('Bulletproof Brain Octane MCT Oil, 3 oz', 1, 1400)]], 'get_total' => 1400]),
    'three' => $order(['items' => ['line_item' => $three], 'get_total' => 10540]),
    'discount' => $order(['items' => ['line_item' => $three, 'coupon' => [$coupon]], 'get_discount_total' => 1054, 'get_total' => 9486]),
    'twelve' => $order(['items' => ['line_item' => array_map(static fn (string $n): WC_Order_Item_Product => $item($n, 1, 3000), $names)], 'get_total' => 36000]),
    // The board's three-ar frame, in the site's own Arabic labels and money form.
    'arabic' => $order(['items' => ['line_item' => [$item('Peach Perfect مسحوق كرياتين مونوهيدرات مع الكولاجين وأحماض BCAA', 1, 5640, [(object) ['key' => 'pa_size', 'display_key' => 'الحجم', 'display_value' => '300 جم، خوخ']]), $item('MySweetSmile معجون أسنان بنكهة الفراولة', 2, 3500), $item('Bulletproof زيت MCT برين أوكتين، 3 أونصات', 1, 1400)], 'tax' => [$tax(1294, 'ضريبة القيمة المضافة')]], 'get_total' => 10540, 'get_prices_include_tax' => true,
        'get_formatted_billing_full_name' => 'نور حسن', 'get_billing_address_1' => 'شارع 14، مبنى 3، الطابق 5', 'get_billing_city' => 'مدينة نصر', 'meta' => ['wpml_language' => 'ar', '_wc_billing/mizzey/district' => 'الحي السابع']]),
    'one_ar' => $order(['items' => ['line_item' => [$item('Bulletproof زيت MCT برين أوكتين، 3 أونصات', 1, 1400)]], 'get_total' => 1400,
        'get_formatted_billing_full_name' => 'نور حسن', 'get_billing_address_1' => 'شارع 14، مبنى 3، الطابق 5', 'get_billing_city' => 'مدينة نصر', 'meta' => ['wpml_language' => 'ar', '_wc_billing/mizzey/district' => 'الحي السابع']]),
    // One line whose long name and options must stay clear of the totals panel, with a coupon, tax, delivery and a refund.
    'long' => $order(['items' => ['line_item' => [$item('Peach Perfect Creatine Monohydrate Powder for Women with Collagen, BCAAs and Electrolytes, Unflavoured Micronised Formula for Lean Muscle, Recovery and Hydration, 60 Servings, Vegan Friendly, 300 g Tub', 1, 5640, [(object) ['key' => 'pa_size', 'display_key' => 'Size', 'display_value' => '300 g, Peach, Extra Large Family Pack with Scoop']])], 'coupon' => [$coupon], 'tax' => [$tax(616)]], 'get_discount_total' => 564, 'get_shipping_total' => 60, 'get_total' => 5136, 'get_total_refunded' => 1400]),
    // An 87 character word in a name: it breaks inside its cell at the table's own size.
    'token' => $order(['items' => ['line_item' => [$item('Supercalifragilisticexpialidocious-Antidisestablishmentarianism-Pneumonoultramicroscopic', 12, 123456), $item('Bulletproof Brain Octane MCT Oil, 3 oz', 1, 1400)]], 'get_total' => 124856]),
    // Latin text on an Arabic receipt and Arabic on an English one, each read in its own order; two long coupons, a long
    // fee and a long payment title (the review's examples).
    'mixed_ar' => $order(['items' => ['line_item' => [$item('Bulletproof Brain Octane MCT Oil, 3 oz.', 1, 1400), $item('Hubulk Stainless Steel Dog Bowls (2 Pieces)', 1, 900, [(object) ['key' => 'pa_size', 'display_key' => 'الحجم', 'display_value' => 'Large (1.5 L)']]), $item('مسحوق كرياتين مونوهيدرات مع الكولاجين (300 جم)', 1, 3340)], 'coupon' => $coupons, 'fee' => [$fee], 'tax' => [$tax(692, 'ضريبة القيمة المضافة')]], 'get_discount_total' => 500, 'get_total' => 5240, 'get_prices_include_tax' => true,
        'get_payment_method' => 'bacs', 'get_payment_method_title' => 'Direct bank transfer to the Commercial International Bank account',
        'get_formatted_billing_full_name' => 'نور حسن', 'get_billing_address_1' => '18 Street 90, Fifth Settlement', 'get_billing_city' => 'القاهرة الجديدة', 'meta' => ['wpml_language' => 'ar']]),
    'mixed_en' => $order(['items' => ['line_item' => [$item('مسحوق كرياتين مونوهيدرات مع الكولاجين (300 جم)', 1, 3340), $item('Hubulk Stainless Steel Dog Bowls (2 Pieces)', 1, 900, [(object) ['key' => 'pa_size', 'display_key' => 'Size', 'display_value' => 'Large (1.5 L)']])], 'coupon' => $coupons, 'fee' => [$fee]], 'get_discount_total' => 500, 'get_total' => 3840,
        'get_payment_method' => 'bacs', 'get_payment_method_title' => 'Direct bank transfer to the Commercial International Bank account']),
    // Every customer field at its cap: the block is measured and the lines move to the next page rather than cross its foot.
    'party' => $order(['items' => ['line_item' => $three], 'get_total' => 10540, 'get_formatted_billing_full_name' => $cap('Nour'), 'get_billing_company' => $cap('Company'), 'get_billing_address_1' => $cap('Street'), 'get_billing_address_2' => $cap('Floor'),
        'get_billing_city' => $cap('City'), 'get_billing_email' => $cap('mail') . '@example.com', 'get_billing_phone' => $cap('0100'), 'meta' => ['_wc_billing/mizzey/district' => $cap('District')]]),
];
$out = [];
foreach ($cases as $name => $o) {
    file_put_contents($argv[2] . '/' . $name . '.pdf', \MizzeySite\Invoices\InvoicePdf::bytes($o));
    $out[$name] = true;
}
// The owner's preview: every invoice seller setting empty, a one-line order in English and in Arabic.
$GLOBALS['opts'] = [];
$GLOBALS['translated'] = [];
$bare = [
    'bare' => $cases['one'],
    'bare_ar' => $order(['items' => ['line_item' => [$item('Bulletproof زيت MCT برين أوكتين، 3 أونصات', 1, 1400)]], 'get_total' => 1400,
        'get_formatted_billing_full_name' => 'نور حسن', 'get_billing_address_1' => 'شارع 14، مبنى 3، الطابق 5', 'get_billing_city' => 'مدينة نصر', 'meta' => ['wpml_language' => 'ar', '_wc_billing/mizzey/district' => 'الحي السابع']]),
];
foreach ($bare as $name => $o) {
    file_put_contents($argv[2] . '/' . $name . '.pdf', \MizzeySite\Invoices\InvoicePdf::bytes($o));
    $out[$name] = true;
}
// One seller field set (the phone only): the block shows, label and line, as drawn.
$GLOBALS['opts'] = ['mizzey_invoice_contact_phone' => '+20 2 2810 4455'];
file_put_contents($argv[2] . '/phone_only.pdf', \MizzeySite\Invoices\InvoicePdf::bytes($cases['one']));
$out['phone_only'] = true;
echo json_encode($out);
}
"""


def words(pdf: Path) -> list[list[dict]]:
    """Each page's words with their boxes in px at 96 dpi, read with PyMuPDF."""
    import fitz

    pages = []
    with fitz.open(str(pdf)) as doc:
        for page in doc:
            # Words split at spaces from the glyphs, their Arabic presentation forms folded back (NFKC).
            out: list[dict] = []
            for block in page.get_text("rawdict")["blocks"]:
                for line in block.get("lines", []):
                    for span in line["spans"]:
                        cur = None
                        for ch in span["chars"]:
                            if ch["c"].isspace():
                                cur = None
                                continue
                            x0, y0, x1, y1 = (v * PX for v in ch["bbox"])
                            if cur is None:
                                cur = {"text": "", "x0": x0, "y0": y0, "x1": x1, "y1": y1}
                                out.append(cur)
                            cur["text"] += ch["c"]
                            cur["x0"], cur["x1"] = min(cur["x0"], x0), max(cur["x1"], x1)
            for word in out:
                word["text"] = unicodedata.normalize("NFKC", word["text"])
            pages.append(out)
    return pages


def find(page: list[dict], text: str) -> dict:
    for word in page:
        if word["text"] == text:
            return word
    raise AssertionError(f"{text!r} is not on the page: {[w['text'] for w in page][:80]}")


def drawings(pdf: Path, page: int = 0) -> list[dict]:
    """The page's drawn paths in px: each rect, stroke colour, fill and line width."""
    import fitz

    with fitz.open(str(pdf)) as doc:
        out = []
        for d in doc[page].get_drawings():
            r = d["rect"]
            out.append({"x0": r.x0 * PX, "y0": r.y0 * PX, "x1": r.x1 * PX, "y1": r.y1 * PX, "color": d.get("color"), "fill": d.get("fill"), "width": (d.get("width") or 0) * PX})
        return out


def spans(pdf: Path, page: int = 0) -> list[dict]:
    """The page's text spans with their size in px."""
    import fitz

    with fitz.open(str(pdf)) as doc:
        return [{"text": sp["text"], "size": sp["size"] * PX, "x0": sp["bbox"][0] * PX, "y0": sp["bbox"][1] * PX, "x1": sp["bbox"][2] * PX} for b in doc[page].get_text("dict")["blocks"] for line in b.get("lines", []) for sp in line["spans"]]


INDIGO = (38 / 255, 59 / 255, 115 / 255)


def near(colour, target=INDIGO) -> bool:
    return colour is not None and all(abs(a - b) < 0.02 for a, b in zip(colour, target))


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
        for name, count in {"one": 1, "three": 1, "discount": 1, "twelve": 2, "arabic": 1, "token": 1}.items():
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

    def test_fr005_arabic_head_reads_in_the_boards_order(self) -> None:
        page = self.pages["arabic"][0]
        # "الطلب" (the order, not the sort label "الترتيب") stands right of #10482, which reads as written.
        order, number = find(page, "الطلب"), find(page, "#10482")
        self.assertGreater(order["x0"], number["x1"] - 1)
        self.assertAlmostEqual(675, order["x1"], delta=3)
        # "فاتورة" is set without the Latin tracking: 35 px wide as drawn.
        invoice = find(page, "فاتورة")
        self.assertLess(invoice["x1"] - invoice["x0"], 39)
        # The date reads 14 أكتوبر 2026 from the right, its year at the card's left inset.
        day, month, year = (min((w for w in page if w["text"] == t and w["y0"] < 228), key=lambda w: w["y0"]) for t in ("14", "أكتوبر", "2026"))
        self.assertLess(year["x1"], month["x0"])
        self.assertLess(month["x1"], day["x0"])
        self.assertAlmostEqual(119, year["x0"], delta=3)

    def test_fr005_arabic_contact_line_wraps_with_the_email_first_as_drawn(self) -> None:
        # The board's customer line breaks after the email: the email on the first line (y 350), the phone under it
        # (371), each at the line's start, the right.
        page = self.pages["arabic"][0]
        email, phone = find(page, "nour.hassan@example.com"), find(page, "01001234567")
        self.assertLess(email["y0"], phone["y0"])
        self.assertAlmostEqual(381, email["x1"], delta=2)
        self.assertAlmostEqual(381, phone["x1"], delta=2)

    def test_fr005_arabic_seller_labels_come_before_their_numbers(self) -> None:
        page = self.pages["arabic"][0]
        # The address is whole: \R without /u used to cut every م.
        self.assertIn("التجمع", [w["text"] for w in page])
        tax = find(page, "512-845-367")
        label = [w for w in page if w["text"] == "الضريبي" and abs(w["y0"] - tax["y0"]) < 4][0]
        self.assertGreater(label["x0"], tax["x1"])
        register = find(page, "184526")
        label = [w for w in page if w["text"] == "التجاري" and abs(w["y0"] - register["y0"]) < 4][0]
        self.assertGreater(label["x0"], register["x1"])
        # Email on the right, then the phone, each read left to right.
        email = find(page, "hello@example.invalid")
        phone = [w for w in page if w["text"] == "+20" and abs(w["y0"] - email["y0"]) < 4][0]
        self.assertAlmostEqual(675, email["x1"], delta=3)
        self.assertLess(phone["x1"], email["x0"])

    def test_fr005_arabic_money_reads_the_sites_way_at_the_end_of_its_column(self) -> None:
        page = self.pages["arabic"][0]
        # In the lines, each amount ends at the card's left inset with "ج.م" on its left, as drawn (119, then the digits).
        units = sorted((w for w in page if w["text"] == "ج.م" and 480 < w["y0"] < 720 and w["x0"] < 200), key=lambda w: w["y0"])
        self.assertEqual(3, len(units), [(w["x0"], w["y0"]) for w in units])
        for unit in units:
            self.assertAlmostEqual(119, unit["x0"], delta=3)
            digits = [w for w in page if re.fullmatch(r"[\d,]+", w["text"]) and abs(w["y0"] - unit["y0"]) < 4 and w["x0"] < 200][0]
            # The drawn space stands between the figures and "ج.م" ("5,640 ج.م"): a space of Inter at 13 px, not nothing.
            self.assertGreater(digits["x0"] - unit["x1"], 2.5)
            self.assertLess(digits["x0"] - unit["x1"], 5.5)
        # The first row is 79 px high as drawn: two name lines and its options line. (The board sets the Latin words of an
        # Arabic name in Tajawal; the theme's Tajawal has Arabic glyphs only, so they are Inter here, a little wider, and
        # the second name takes two lines.)
        self.assertAlmostEqual(79, units[1]["y0"] - units[0]["y0"], delta=1.5)
        # In the totals panel the amounts end-align at 143, "ج.م" first (the owner's standing word to take the recommended
        # option, 20 December: follow the board), the space before the figures.
        panel = [w for w in page if w["text"] == "ج.م" and w["y0"] > 740 and w["x0"] < 300]
        self.assertTrue(panel)
        for unit in panel:
            self.assertAlmostEqual(143, unit["x0"], delta=3)
            digits = [w for w in page if re.fullmatch(r"-?[\d,]+", w["text"]) and abs(w["y1"] - unit["y1"]) < 6 and w["x0"] < 300][0]
            self.assertGreater(digits["x0"] - unit["x1"], 2.5)

    def test_k1_the_arabic_receipt_keeps_the_boards_widths(self) -> None:
        page = self.pages["arabic"][0]
        # Shaped Arabic is measured as printed: the seller block is 148 high as drawn and the receipt is one page.
        seller = find(page, "البائع")
        dates = [w for w in page if w["text"] == "تاريخ"][0]
        self.assertAlmostEqual(seller["y0"] + 148 + 20 + 12, dates["y0"], delta=2)
        self.assertEqual(1, len(self.pages["arabic"]))
        # The foot's page count starts at the page's left padding.
        foot = min((w for w in page if w["y0"] > 1000), key=lambda w: w["x0"])
        self.assertAlmostEqual(40, foot["x0"], delta=3)

    def pill(self, name: str) -> dict:
        # mPDF draws a rounded border as separate pieces (two sides, two rounded ends): the pill is their union, the pieces
        # inside the totals panel (the card outline's are as wide but start above it or end below it).
        panel = self.last_page_blocks(name)[1]
        parts = [d for d in drawings(self.dir / f"{name}.pdf", len(self.pages[name]) - 1) if near(d["color"]) and panel["y0"] < d["y0"] and d["y1"] < panel["y1"] and abs(d["width"] - 1.5) < 0.1]
        self.assertTrue(parts, name)
        return {key: (min if key in ("x0", "y0") else max)(d[key] for d in parts) for key in ("x0", "y0", "x1", "y1")}

    def test_fr008_the_paid_pill_is_as_wide_as_drawn_its_tick_after_the_text_in_arabic(self) -> None:
        # The board's pill is 126 px in English (525 to 651), its outer edge 1.5 px wide: 12 px padding, the text,
        # an 8 px gap and the 16 px tick. In Arabic it sits at the panel's end, 143, and has the same make-up; the
        # board's 136.5 px came from Tajawal 700, which the theme does not have (bold Arabic is its 500).
        pill = self.pill("three")
        self.assertAlmostEqual(525 + 0.75, pill["x0"], delta=1)
        self.assertAlmostEqual(651 - 0.75, pill["x1"], delta=1)
        pill = self.pill("arabic")
        label = [s for s in spans(self.dir / "arabic.pdf", len(self.pages["arabic"]) - 1) if pill["y0"] - 4 < s["y0"] < pill["y1"] and s["x0"] < 400]
        self.assertTrue(label)
        self.assertAlmostEqual(143 + 0.75, pill["x0"], delta=1)
        self.assertAlmostEqual(label[0]["x1"] - label[0]["x0"] + 48 - 1.5, pill["x1"] - pill["x0"], delta=1.5)
        # The tick as drawn: a stroke of 2 in a 24 box set at 16 px, so 1.33 px on the page, its path inside the 16 px box.
        three = self.pill("three")
        ticks = [d for d in drawings(self.dir / "three.pdf", len(self.pages["three"]) - 1) if near(d["color"]) and three["y0"] < d["y0"] < three["y1"] and abs(d["width"] - 1.5) > 0.1]
        self.assertTrue(ticks)
        self.assertAlmostEqual(2 * 16 / 24, ticks[0]["width"], delta=0.05)
        self.assertAlmostEqual((19 - 5) * 16 / 24, ticks[0]["x1"] - ticks[0]["x0"], delta=0.6)
        page = self.pages["arabic"][0]
        text = find(page, "بالبطاقة")
        pill = self.pill("arabic")
        self.assertAlmostEqual(155, text["x0"], delta=3)
        self.assertLess(text["x0"] - pill["x0"], 16)

    def test_k1_the_card_outline_sits_outside_the_card_as_drawn(self) -> None:
        # The outline is 1.5 px outside the 87 to 707 card, so its stroke runs 85.5 to 708.5, in both languages (M4: the
        # Arabic one was drawn 1.5 px off to the left).
        # mPDF draws it in pieces (sides and rounded corners): the outline is their union.
        for name in ("three", "arabic"):
            with self.subTest(name=name):
                outline = [d for d in drawings(self.dir / f"{name}.pdf") if near(d["color"]) and (d["x0"] < 100 or d["x1"] > 690) and d["y1"] > 300]
                self.assertTrue(outline)
                self.assertAlmostEqual(86.25, min(d["x0"] for d in outline), delta=0.4)
                self.assertAlmostEqual(707.75, max(d["x1"] for d in outline), delta=0.4)

    def test_k1_the_columns_and_foot_end_where_drawn(self) -> None:
        page = self.pages["three"][0]
        # Columns of 248, 60, 124 and 124 px, the figures end-aligned: Qty ends at 427, Unit price at 551, Amount at 675.
        self.assertAlmostEqual(427, find(page, "Qty")["x1"], delta=2)
        self.assertAlmostEqual(551, find(page, "price")["x1"], delta=2)
        self.assertAlmostEqual(675, find(page, "Amount")["x1"], delta=2)
        # The foot spans the page's padding, 40 to 754: "Page 1 of 1" ends at 754.
        last = max((w for w in page if w["y0"] > 1000), key=lambda w: w["x1"])
        self.assertAlmostEqual(754, last["x1"], delta=2)

    def test_k4_a_long_line_never_hides_under_the_totals_panel(self) -> None:
        pdf = self.dir / "long.pdf"
        pages = self.pages["long"]
        for index, page in enumerate(pages):
            panel = [d for d in drawings(pdf, index) if d["fill"] is not None and all(abs(a - b) < 0.02 for a, b in zip(d["fill"], (238 / 255, 241 / 255, 250 / 255)))]
            if not panel:
                continue
            top = min(d["y0"] for d in panel)
            for word in page:
                if word["text"] in ("Scoop", "Tub"):
                    self.assertLess(word["y1"], top, f"page {index + 1}")

    def test_k4_an_unbreakable_word_keeps_the_tables_size(self) -> None:
        sizes = [sp["size"] for sp in spans(self.dir / "token.pdf") if "Supercal" in sp["text"] or "Pneumono" in sp["text"] or "Bulletproof" in sp["text"]]
        self.assertTrue(sizes)
        for size in sizes:
            self.assertAlmostEqual(13, size, delta=0.2)


    def line(self, name: str, word: str, x0: float, x1: float, page: int = 0) -> str:
        """The words on the line of `word` between x0 and x1, joined in the order they stand from the left."""
        at = find(self.pages[name][page], word)
        return " ".join(w["text"] for w in sorted((w for w in self.pages[name][page] if abs(w["y0"] - at["y0"]) < 4 and x0 <= w["x0"] and w["x1"] <= x1 and w["text"] != "\u200f"), key=lambda w: w["x0"]))

    def test_m1_latin_text_on_an_arabic_receipt_reads_in_its_own_order(self) -> None:
        # The review's examples: each line set in the receipt is isolated in its own text's direction, so a Latin address,
        # name or option reads left to right whole, its full stop and brackets where they are written.
        self.assertEqual("18 Street 90, Fifth Settlement", self.line("mixed_ar", "Settlement", 381 - 262, 382))
        self.assertEqual("Bulletproof Brain Octane MCT Oil, 3 oz.", self.line("mixed_ar", "Bulletproof", 427, 676))
        pages = self.pages["mixed_ar"]
        at = next(i for i, p in enumerate(pages) if any(w["text"] == "Hubulk" for w in p))
        self.assertEqual("Hubulk Stainless Steel Dog Bowls (2", self.line("mixed_ar", "Hubulk", 427, 676, at))
        self.assertEqual("Pieces)", self.line("mixed_ar", "Pieces)", 427, 676, at))
        self.assertEqual("Large (1.5 L)", self.line("mixed_ar", "Large", 427, 676, at))

    def test_m1_an_arabic_name_keeps_its_brackets_on_either_receipt(self) -> None:
        # "(300 جم)" reads right to left in its own line: from the left the closing bracket, جم, then 300 and the opening one.
        for name, x0, x1 in (("mixed_ar", 427, 676), ("mixed_en", 118, 368)):
            with self.subTest(name=name):
                pages = self.pages[name]
                at = next(i for i, p in enumerate(pages) if any(w["text"] == "مسحوق" for w in p))
                self.assertEqual("(جم300)", self.line(name, "جم", x0, x1, at).replace(" ", ""))

    def test_m1_the_arabic_rate_reads_14_percent(self) -> None:
        # "14%" is held left to right in the Arabic tax label and the note, as drawn: never "%14".
        for name in ("arabic", "mixed_ar"):
            with self.subTest(name=name):
                texts = [w["text"] for p in self.pages[name] for w in p]
                self.assertFalse([t for t in texts if "%14" in t], texts)
                self.assertTrue([t for t in texts if re.fullmatch(r"\.?14%،?", t)], [t for t in texts if "14" in t])

    def test_fr009_the_arabic_receipt_prints_the_sellers_details_as_translated(self) -> None:
        # The stored options are English; WPML's admin-text translation (the harness's stand-in reads the plugin's own
        # wpml-config.xml) gives the Arabic receipt its Arabic name, address and note.
        text = " ".join(w["text"] for w in self.pages["arabic"][0])
        for word in ("ميزي", "التجمع", "بنسبة"):
            self.assertIn(word, text)
        self.assertNotIn("Settlement", text)
        self.assertIn("Settlement", " ".join(w["text"] for w in self.pages["three"][0]))

    def test_m3_a_wrapped_totals_label_takes_its_height(self) -> None:
        # Two long coupons and a long fee name wrap; each next row starts below the last line of the one before, and the
        # amount stays on the label's first line.
        cases = {"mixed_en": ("Discount", "LOYALTY-MEMBERS-EXTRA-SAVING,", "Delivery", "areas", "Total", "-EGP"), "mixed_ar": ("الخصم", "LOYALTY-MEMBERS-EXTRA-SAVING,", "التوصيل", "areas", "الضريبة", "-500")}
        for name, (first, wrapped, after, fee, below, amount) in cases.items():
            with self.subTest(name=name):
                page = self.pages[name][-1]
                self.assertLessEqual(find(page, wrapped)["y1"], find(page, after)["y0"] + 0.5)
                self.assertLessEqual(find(page, fee)["y1"], find(page, below)["y0"] + 0.5)
                self.assertAlmostEqual(find(page, first)["y1"], find(page, amount)["y1"], delta=2)

    def test_m2_payment_title_stays_inside_its_pill_clear_of_the_label(self) -> None:
        # A long method title is cut inside the pill; the pill never covers "Payment method".
        for name, label in (("mixed_en", "method"), ("mixed_ar", "طريقة")):
            with self.subTest(name=name):
                pill = self.pill(name)
                page = self.pages[name][-1]
                word = find(page, label)
                if name == "mixed_en":
                    self.assertGreater(pill["x0"], max(w["x1"] for w in page if w["text"] in ("Payment", "method")) + 8)
                else:
                    self.assertLess(pill["x1"], min(w["x0"] for w in page if w["text"] in ("طريقة", "الدفع")) - 8)
                inside = [w for w in page if abs(w["y0"] - word["y0"]) < 8 and pill["x0"] - 1 <= w["x0"] <= pill["x1"]]
                self.assertTrue(inside)
                self.assertTrue(all(w["x1"] <= pill["x1"] + 1 for w in inside), inside)
                self.assertLess(pill["y1"] - pill["y0"], 34)

    def test_m3_a_tall_customer_block_moves_the_lines_to_the_next_page(self) -> None:
        # Every customer field at its cap: no line or table head crosses "Continues on page 2" or the foot.
        first = self.pages["party"][0]
        more = find(first, "Continues")
        for word in first:
            if word["y0"] > 1000 or abs(word["y0"] - more["y0"]) < 4:
                continue
            self.assertLess(word["y1"], more["y0"] - 4, word)
        self.assertIn("Peach", [w["text"] for w in self.pages["party"][1]])

    def test_m5_the_head_carries_the_boards_dot_opposite_the_logo(self) -> None:
        # A 22 by 20 Persimmon dot at the head's end, its top at the logo's (68): the right in English, the left in Arabic.
        for name, x0 in (("three", 653), ("arabic", 119)):
            with self.subTest(name=name):
                dots = [d for d in drawings(self.dir / f"{name}.pdf") if d["fill"] is not None and near(d["fill"], (1, 106 / 255, 74 / 255))]
                self.assertTrue(dots)
                box = {key: (min if key in ("x0", "y0") else max)(d[key] for d in dots) for key in ("x0", "y0", "x1", "y1")}
                self.assertAlmostEqual(x0, box["x0"], delta=0.6)
                self.assertAlmostEqual(22, box["x1"] - box["x0"], delta=0.6)
                self.assertAlmostEqual(68, box["y0"], delta=0.6)
                self.assertAlmostEqual(20, box["y1"] - box["y0"], delta=0.6)

    def test_fr009_no_seller_settings_print_no_seller_block_the_customer_at_the_start(self) -> None:
        # Every seller setting empty: no "Seller" label, and the customer block takes the seller's place at the start,
        # 119 in English (the board's seller x) and ending at 675 in Arabic (the board's Arabic seller end).
        for name, label, edge, at in (("bare", "Customer", "x0", 119), ("bare_ar", "العميل", "x1", 675)):
            with self.subTest(name=name):
                page = self.pages[name][0]
                texts = [w["text"] for w in page]
                self.assertNotIn("Seller", texts)
                self.assertNotIn("البائع", texts)
                self.assertAlmostEqual(at, find(page, label)[edge], delta=3)

    def test_fr009_one_seller_field_shows_the_seller_block_as_drawn(self) -> None:
        page = self.pages["phone_only"][0]
        seller = find(page, "Seller")
        self.assertAlmostEqual(119, seller["x0"], delta=3)
        self.assertAlmostEqual(413, find(page, "Customer")["x0"], delta=3)
        self.assertIn("2810", [w["text"] for w in page])

    def last_page_blocks(self, name: str) -> tuple[list[dict], dict, dict, list[dict]]:
        """The last page's words, its totals panel box, its card outline box and its row rules above the panel."""
        pdf = self.dir / f"{name}.pdf"
        index = len(self.pages[name]) - 1
        drawn = drawings(pdf, index)
        box = lambda found: {"y0": min(d["y0"] for d in found), "y1": max(d["y1"] for d in found)}  # noqa: E731
        panel = [d for d in drawn if d["fill"] is not None and near(d["fill"], (238 / 255, 241 / 255, 250 / 255))]
        outline = [d for d in drawn if near(d["color"]) and d["width"] > 1]
        self.assertTrue(panel and outline, name)
        rules = [d for d in drawn if near(d["color"], (220 / 255, 224 / 255, 233 / 255)) and d["y0"] < box(panel)["y0"]]
        return self.pages[name][index], box(panel), box(outline), rules

    def test_us5_the_totals_follow_the_last_line_and_the_card_ends_after_them(self) -> None:
        # Owner's ruling, 21 Dec 2026 (departs from C1-Invoice's totals pinned to the card foot): the panel starts the
        # board's 20 px section gap (the card body's flex gap) after the last line, for any number of lines, and the card
        # ends 28 px (its bottom padding as drawn) after the panel; the page foot keeps its place at the page's foot.
        # The one-line order's line has no options and one 20 px line: 39 px high, 9 above the line and 10 below, under its
        # rule, so the panel starts 59 px under that rule.
        page, panel, outline, rules = self.last_page_blocks("one")
        self.assertAlmostEqual(max(d["y0"] for d in rules) + 39 + 20, panel["y0"], delta=1.5)
        for name in ("one", "one_ar", "three", "arabic", "twelve", "discount", "mixed_ar"):
            with self.subTest(name=name):
                page, panel, outline, rules = self.last_page_blocks(name)
                last = max(w["y1"] for w in page if w["y1"] < panel["y0"])
                # The last line's text, then its 10 px cell padding (or the options' line box) and the 20 px gap.
                self.assertGreater(panel["y0"] - last, 26)
                self.assertLess(panel["y0"] - last, 36)
                self.assertAlmostEqual(panel["y1"] + 28 + 1.5, outline["y1"], delta=1)
                self.assertGreater([w for w in page if w["text"] in ("Page", "صفحة")][0]["y0"], 1000)
        # A short order's card is no longer stretched to the page foot.
        self.assertLess(self.last_page_blocks("one")[2]["y1"], 900)

if __name__ == "__main__":
    unittest.main()
