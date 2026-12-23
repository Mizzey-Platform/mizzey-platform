"""The Order confirmed email in the shared E1 layout (specs/077-emails-invoice-as-drawn, slice 1; NOTF-02, #285).

`MizzeySite\\Emails\\OrderConfirmed` renders WooCommerce's own processing-order email (the event, the recipient and the
order's language stay WooCommerce's and WCML's) as board C1-Email draws it. The renderer takes the order's facts as a
plain list, so it is drawn here by the PHP command line with a few WordPress functions stubbed and, for Arabic, the
plugin's own compiled translations. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import json
import re
import shutil
import struct
import subprocess
import unittest
import zlib
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SRC = SITE / "src"

RUN = r"""
define('ABSPATH', __DIR__);
$GLOBALS['mz_lang'] = $argv[3];
$GLOBALS['mz_ar'] = (require $argv[1] . '/languages/mizzey-site-ar.l10n.php')['messages'];
function mz_t($text, $context = '') {
    if ($GLOBALS['mz_lang'] !== 'ar') { return $text; }
    $key = $context !== '' ? $context . "\4" . $text : $text;
    $found = $GLOBALS['mz_ar'][$key] ?? $text;
    return is_array($found) ? $found[0] : explode("\0", $found)[0];
}
function __($t, $d = '') { return mz_t($t); }
function _x($t, $c, $d = '') { return mz_t($t, $c); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_url($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_html__($t, $d = '') { return esc_html(mz_t($t)); }
function esc_attr__($t, $d = '') { return esc_attr(mz_t($t)); }
function esc_html_x($t, $c, $d = '') { return esc_html(mz_t($t, $c)); }
function plugins_url($p) { return 'https://store.test/wp-content/plugins/' . $p; }
function get_option($k, $d = false) { return $d; }
function get_page_by_path($p) { return null; }
function apply_filters($h, $v) { return $v; }
function add_filter(...$a) { $GLOBALS['mz_hooks'][] = $a[0]; }
function add_action(...$a) { $GLOBALS['mz_hooks'][] = $a[0]; }
function wp_strip_all_tags($t) { return strip_tags((string) $t); }
function get_theme_file_uri($f) { return 'https://store.test/theme/' . $f; }
}
namespace MizzeySite\Storefront {
final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } }
final class ProductPage { public const RETURNS_PAGE = 'mizzey_returns_page'; }
}
namespace {
require $argv[1] . '/src/Emails/Layout.php';
require $argv[1] . '/src/Emails/OrderConfirmed.php';
$facts = json_decode($argv[2], true);
echo json_encode(['html' => \MizzeySite\Emails\OrderConfirmed::html($facts), 'plain' => \MizzeySite\Emails\OrderConfirmed::plain($facts)]);
}
"""

ORDER = {
    "language": "en",
    "first_name": "Mariam",
    "number": "MZ-10482",
    "date": "22 November 2026",
    "currency": "EGP",
    "decimals": 0,
    "items": [
        {"name": "Peach Perfect Creatine Monohydrate Powder", "options": "24 oz, Unflavoured", "quantity": 1, "amount": 5640, "image": "https://store.test/a.png"},
        {"name": "MySweetSmile Toothpaste", "options": "72 strips", "quantity": 2, "amount": 3500, "image": "https://store.test/b.png"},
        {"name": "LOKDLAWEN Beard Grooming Care Kit", "options": "", "quantity": 1, "amount": 1400, "image": ""},
    ],
    "subtotal": 10770,
    "saved": 230,
    "delivery": 0,
    "fees": [],
    "total": 10540,
    "address": {"name": "Mariam Hassan", "lines": ["12 Nile Street, floor 3, apartment 8", "Sheikh Zayed, Giza"], "phone": "+20 100 000 0000"},
    "payment": "cod",
    "method_title": "Cash on delivery",
    "delivery_lines": ["Standard delivery, 2 to 4 days"],
    "track": "https://store.test/track-your-order/",
    "view": "https://store.test/my-account/view-order/77/",
}


def render(language: str = "en", **changes: object) -> tuple[str, str]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    facts = {**ORDER, **changes, "language": language}
    if language == "ar" and "currency" not in changes:
        facts["currency"] = "ج.م"
    code = "namespace {" + RUN
    done = subprocess.run([php, "-r", code, str(SITE), json.dumps(facts), language], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("{"):
        raise AssertionError(done.stderr or done.stdout)
    out = json.loads(done.stdout)
    return out["html"], out["plain"]


# The renderer's own parts, run with WordPress and WooCommerce stand-ins a test can set: options, pages and their
# status, WPML's translated page, the theme's font faces, and an order that moves through statuses as WooCommerce's
# does (is_paid() is true for processing whether or not anyone paid). The two constants come from their real classes.
def _constant(relative: str, name: str) -> str:
    found = re.search(r"const " + name + r" = '([^']+)'", (SRC / relative).read_text(encoding="utf-8"))
    assert found, f"{name} in {relative}"
    return found.group(1)


UNITS = r"""
define('ABSPATH', __DIR__);
$GLOBALS['mz_lang'] = $argv[2];
$GLOBALS['mz_ar'] = (require $argv[1] . '/languages/mizzey-site-ar.l10n.php')['messages'];
$GLOBALS['mz'] = json_decode($argv[3], true);
function mz_t($text, $context = '') {
    if ($GLOBALS['mz_lang'] !== 'ar') { return $text; }
    $key = $context !== '' ? $context . "\4" . $text : $text;
    $found = $GLOBALS['mz_ar'][$key] ?? $text;
    return is_array($found) ? $found[0] : explode("\0", $found)[0];
}
function __($t, $d = '') { return mz_t($t); }
function _x($t, $c, $d = '') { return mz_t($t, $c); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_url($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_html__($t, $d = '') { return esc_html(mz_t($t)); }
function esc_attr__($t, $d = '') { return esc_attr(mz_t($t)); }
function esc_html_x($t, $c, $d = '') { return esc_html(mz_t($t, $c)); }
function plugins_url($p) { return 'https://store.test/wp-content/plugins/' . $p; }
function get_option($k, $d = false) { return $GLOBALS['mz']['options'][$k] ?? $d; }
function get_post_status($id) { return $GLOBALS['mz']['status'][(string) $id] ?? false; }
function get_page_by_path($p) { $id = (int) ($GLOBALS['mz']['paths'][$p] ?? 0); if (! $id) { return null; } $page = new WP_Post(); $page->ID = $id; return $page; }
function apply_filters($h, $v, ...$a) {
    if ('wpml_translate_single_string' === $h) { return $GLOBALS['mz']['strings'][$a[0] . '|' . $a[1] . '|' . ($a[2] ?? '')] ?? $v; }
    return 'wpml_object_id' === $h ? ($GLOBALS['mz']['translations'][(string) $v] ?? $v) : $v;
}
function get_permalink($id) { return 'https://store.test/?page_id=' . $id; }
function wp_get_global_settings($p) { return $GLOBALS['mz']['families'] ?? []; }
function get_theme_file_uri($f) { return 'https://store.test/theme/' . $f; }
function add_filter(...$a) { $GLOBALS['mz_hooks'][] = $a[0]; }
function add_action(...$a) { $GLOBALS['mz_hooks'][] = $a[0]; }
function wp_strip_all_tags($t) { return strip_tags((string) $t); }
class WP_Post { public $ID = 0; }
class WC_Order {
    public $status = 'pending';
    public $txn = '';
    public function __construct(public string $method = '', public float $total = 0.0) {}
    public function get_payment_method() { return $this->method; }
    public function get_total() { return $this->total; }
    public function get_transaction_id() { return $this->txn; }
    public function update_status($s) { $this->status = $s; }
    public function is_paid() { return in_array($this->status, ['processing', 'completed'], true); }
    public function payment_complete($t = '') { if ('' !== $t) { $this->txn = $t; } $this->status = 'processing'; }
}
}
namespace MizzeySite\Checkout { final class CheckoutPayment { public const COD = '%(cod)s'; } }
namespace MizzeySite\Payments\PayTabs { final class PayTabsProvider { public const ID = '%(paytabs)s'; } }
namespace MizzeySite\Storefront {
final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } }
final class ProductPage { public const RETURNS_PAGE = 'mizzey_returns_page'; }
}
namespace {
require $argv[1] . '/src/Emails/Layout.php';
require $argv[1] . '/src/Emails/OrderConfirmed.php';
echo json_encode((static function () use ($argv) { return eval($argv[4]); })());
}
"""


def unit(code: str, language: str = "en", **world: object) -> object:
    """Runs PHP `code` (it returns a value) with the stand-ins above and gives back what it returned."""
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    script = "namespace {" + UNITS % {
        "cod": _constant("Checkout/CheckoutPayment.php", "COD"),
        "paytabs": _constant("Payments/PayTabs/PayTabsProvider.php", "ID"),
    }
    done = subprocess.run([php, "-r", script, str(SITE), language, json.dumps(world or {"none": 1}), code], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def text(html: str) -> str:
    return re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", html.replace("&nbsp;", " "))).strip()


def pixel_rows(path: Path) -> list[list[tuple[int, ...]]]:
    """The red, green, blue and clear values of an 8 bit PNG, read with the standard library alone (PNG, sections 9 and 11)."""
    data = path.read_bytes()
    width, height, depth, kind, _, _, interlace = struct.unpack(">IIBBBBB", data[16:29])
    at, packed = 8, b""
    while at < len(data):
        size, name = struct.unpack(">I4s", data[at:at + 8])
        if name == b"tRNS":
            raise AssertionError(f"{path.name}: a clear colour")
        packed += data[at + 8:at + 8 + size] if name == b"IDAT" else b""
        at += size + 12
    if (depth, kind, interlace) != (8, 6, 0):
        raise AssertionError(f"{path.name}: not red, green, blue and a clear channel")
    raw, line, above, rows = zlib.decompress(packed), width * 4, bytes(width * 4), []
    for y in range(height):
        start = y * (line + 1)
        rule, row = raw[start], bytearray(raw[start + 1:start + 1 + line])
        for i in range(line):
            left, up, corner = row[i - 4] if i > 3 else 0, above[i], above[i - 4] if i > 3 else 0
            near = min((left, up, corner), key=lambda one: abs(left + up - corner - one))
            row[i] = (row[i] + (0, left, up, (left + up) // 2, near)[rule]) & 255
        rows.append([tuple(row[i:i + 4]) for i in range(0, line, 4)])
        above = row
    return rows


class OrderConfirmedEmail(unittest.TestCase):
    def test_ac2_identifies_the_order_with_items_quantities_savings_delivery_and_total(self) -> None:
        html, _ = render()
        words = text(html)
        for part in ("Thank you, Mariam.", "Your order is confirmed.", "We are getting it ready. We will email you when it ships.",
                     "Order MZ-10482 , 22 November 2026", "Peach Perfect Creatine Monohydrate Powder", "24 oz, Unflavoured",
                     "Quantity 1", "Quantity 2", "EGP 5,640", "EGP 3,500", "Subtotal EGP 10,770", "Saved on offers - EGP 230",
                     "Delivery Free", "Total EGP 10,540", "Delivery address Mariam Hassan", "Sheikh Zayed, Giza",
                     "Payment Cash on delivery Pay EGP 10,540 when it arrives Standard delivery, 2 to 4 days",
                     "Confirmed Packed On its way Delivered"):
            self.assertIn(part, words)
        self.assertIn('<span dir="ltr" style="white-space:nowrap;">MZ-10482</span>', html)
        self.assertIn('href="https://store.test/track-your-order/"', html)
        self.assertIn('href="https://store.test/my-account/view-order/77/"', html)
        self.assertLess(words.index("Track your order"), words.index("View order details"))

    def test_s6_1_the_header_is_a_strip_the_body_and_the_footer_in_one_552_table(self) -> None:
        """Board Email-Header: three rows of one table, so the header keeps its shape in a program that drops the style
        block, margins, positioning or background pictures."""
        for language, name, font in (("en", "Mizzey", "Inter,Arial,Helvetica,sans-serif"), ("ar", "ميزي", "Tajawal,Inter,Tahoma,Arial,sans-serif")):
            html, _ = render(language)
            with self.subTest(language=language):
                body = html[html.index("<body"):]
                self.assertRegex(body, r'^<body class="mz-bg" style="margin:0;padding:0;background:#FFFFFF;">')
                self.assertRegex(body, r'<td class="mz-page" align="center" style="padding:12px;')
                self.assertIn('<table role="presentation" class="mz-card" width="552" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:552px;border-collapse:separate;border-spacing:0;"><tr><td class="mz-strip"', body)
                cells = [(cls, css, body.index(cls)) for cls, css in re.findall(r'<td class="(mz-(?:strip|in|foot)\b[^"]*)"[^>]*?style="([^"]*)"', body)]
                self.assertEqual(["mz-strip", "mz-in mz-line", "mz-foot mz-line"], [cls for cls, _, _ in cells])
                strip, inside, foot = (css for _, css, _ in cells)
                self.assertEqual("padding:24px;border-radius:24px 24px 0 0;background-color:#263B73;background-image:linear-gradient(135deg,#1A2850 0%,#263B73 55%,#3A55A0 100%);text-align:center;", strip)
                self.assertTrue(inside.startswith("padding:24px 23px 32px;background:#FFFFFF;border-left:1px solid #DCE0E9;border-right:1px solid #DCE0E9;text-align:center;"), inside)
                self.assertEqual("padding:24px 23px 32px;background:#FFFFFF;border-left:1px solid #DCE0E9;border-right:1px solid #DCE0E9;border-bottom:1px solid #DCE0E9;border-top:1px solid rgba(38,59,115,.12);border-radius:0 0 24px 24px;text-align:center;", foot)
                self.assertIn('<td class="mz-strip" align="center" bgcolor="#263B73"', body, "the flat fill every program keeps")
                logo = re.search(r'<td class="mz-strip"[^>]*>(<img[^>]*>)</td>', body).group(1)
                for part in ('width="112" height="38"', f'alt="{name}"', f"font-family:{font};font-size:20px;line-height:38px;font-weight:bold;color:#FFFFFF;text-align:center;"):
                    self.assertIn(part, logo)
                glyph = re.search(r'<img[^>]*status-[^>]*>', body).group(0)
                self.assertNotRegex(glyph, r'height="|[";]height:(?!auto)', "a blocked status picture takes no room, so the mark is a plain disc")

    def test_s6_1_nothing_of_the_old_band_is_left_in_the_layout_or_the_style_file(self) -> None:
        for path in (SRC / "Emails" / "Layout.php", SITE / "assets" / "email" / "email.css"):
            source = path.read_text(encoding="utf-8")
            for gone in ("mz-band", "mz-side", "mz-wrap", "margin-top:-", "margin:-", "position:", "overflow:"):
                self.assertNotIn(gone, source, f"{gone} in {path.name}")
        css = (SITE / "assets" / "email" / "email.css").read_text(encoding="utf-8")
        # Item 3: the phone paddings are inline, for a program that drops the style block; a wide screen gets the 600 ones back.
        wide = css[css.index("@media (min-width:601px)"):]
        for rule in (".mz-page{padding:24px 12px !important}", ".mz-in{padding:32px 39px !important}", ".mz-foot{padding:24px 39px 32px !important}"):
            self.assertIn(rule, wide)
        for rule in (
                     ".mz-bg{background:#0F1730 !important}", ".mz-in,.mz-foot,.mz-sin,.mz-sfoot{background:#1B2444 !important}", ".mz-line{border-color:#2A3561 !important}"):
            self.assertIn(rule, css)

    def test_item7_dark_lines_carry_their_own_light_ground_so_they_read_on_a_ground_a_program_darkens(self) -> None:
        """Gmail's app darkens the grounds itself and ignores our dark rules, so no picture may be dark lines on nothing."""
        folder = SITE / "assets" / "email"
        grounds = {"logo-footer": (255, 255, 255), "promise-authentic": (255, 255, 255), "promise-returns": (255, 255, 255), "promise-returns-rtl": (255, 255, 255),
                   **{name: (238, 241, 250) for name in ("box-address", "box-payment", "check", "help-faq", "help-returns", "help-returns-rtl", "help-whatsapp")}}
        for name, ground in grounds.items():
            with self.subTest(picture=name):
                rows = pixel_rows(folder / f"{name}.png")
                middle = len(rows) // 2, len(rows[0]) // 2
                self.assertEqual({(*ground, 255)}, {rows[0][middle[1]], rows[-1][middle[1]], rows[middle[0]][0], rows[middle[0]][-1]})
                # The ground is a soft chip, as the board's van has: a hard square shows when a program darkens the email.
                self.assertEqual({0}, {rows[y][x][3] for x in (0, -1) for y in (0, -1)}, "the corners are clear")
                for row in rows:
                    for pixel in row:
                        if pixel[3] < 255:
                            self.assertEqual(ground, pixel[:3], "only the ground's own edge may be clear, never a line")
        with self.subTest(picture="logo-footer, the room round the artwork"):
            rows = pixel_rows(folder / "logo-footer.png")
            self.assertEqual((312, 128), (len(rows[0]), len(rows)))
            drawn = [(x, y) for y, row in enumerate(rows) for x, pixel in enumerate(row) if min(pixel[:3]) < 250]
            across, down = [x for x, _ in drawn], [y for _, y in drawn]
            self.assertGreaterEqual(min(min(across), min(down), 311 - max(across), 127 - max(down)), 16)

    def test_fr001_the_order_parts_at_their_drawn_sizes(self) -> None:
        html, _ = render()
        self.assertIn("border-radius:999px;background:#EEF1FA", html)  # the order pill
        self.assertRegex(html, r'class="mz-total[^"]*"[^>]*style="[^"]*padding:16px;border-radius:20px;background:#EEF1FA')
        self.assertRegex(html, r'style="display:inline-block;padding:14px 24px;border-radius:999px;background:#263B73;[^"]*font-size:16px;line-height:24px;font-weight:500;color:#FFFFFF')
        self.assertEqual(4, html.count('class="mz-step'))

    def test_fr002_mail_safe_markup_tables_inline_styles_dark_mode_and_no_svg(self) -> None:
        html, _ = render()
        self.assertIn('<meta name="color-scheme" content="light dark">', html)
        self.assertNotIn("<svg", html)
        self.assertNotIn("<script", html)
        self.assertNotIn("<link", html)
        self.assertIn("Inter,'Arial Black',Arial,sans-serif", html)
        self.assertIn("Inter,Arial,Helvetica,sans-serif", html)
        self.assertGreaterEqual(html.count('role="presentation"'), 5)
        self.assertNotIn("display:flex", html)

    def test_fr003_readable_with_images_off_and_a_plain_text_part_with_the_same_facts(self) -> None:
        html, plain = render()
        for img in re.findall(r"<img\b[^>]*>", html):
            self.assertRegex(img, r'\balt="[^"]*"', img)
            self.assertNotRegex(img, r'src=""', img)
        self.assertRegex(html, r'<img class="mz-chip-s"[^>]*alt=""', "the tracker van is decorative (fix round 2)")
        self.assertNotIn("<", plain)
        for part in ("Thank you, Mariam.", "Order MZ-10482, 22 November 2026", "Peach Perfect Creatine Monohydrate Powder",
                     "Quantity 2", "EGP 3,500", "Saved on offers: -EGP 230", "Delivery: Free", "Total: EGP 10,540",
                     "Cash on delivery", "Track your order:\nhttps://store.test/track-your-order/",
                     "View order details:\nhttps://store.test/my-account/view-order/77/", "Chat on WhatsApp:\nhttps://wa.me/201000000000"):
            self.assertIn(part, plain)

    def test_fr005_arabic_reads_right_to_left_with_digits_and_codes_isolated(self) -> None:
        html, plain = render("ar", first_name="مريم")
        self.assertIn('<html lang="ar" dir="rtl">', html)
        words = text(html)
        for part in ("شكرًا لك يا مريم.", "تم تأكيد طلبك.", "تم التأكيد", "تتبّع طلبك", "عرض تفاصيل الطلب", "المجموع الفرعي", "الإجمالي"):
            self.assertIn(part, words)
        self.assertIn('<span dir="ltr" style="unicode-bidi:isolate">10,540</span> ج.م', html)
        self.assertIn('<span dir="ltr" style="white-space:nowrap;">MZ-10482</span>', html)
        self.assertIn('<span dir="ltr">+20 100 000 0000</span>', html)
        self.assertIn("Tajawal,Inter,Tahoma,Arial,sans-serif", html)
        self.assertIn("الإجمالي: 10,540 ج.م", plain)

    def test_open_gap_never_says_paid_before_the_payment_is_confirmed(self) -> None:
        for language in ("en", "ar"):
            html, plain = render(language, payment="waiting", method_title="Card")
            self.assertNotRegex(text(html) + plain, r"(?i)\bpaid\b|مدفوع|تم الدفع|ادفع")
            if language == "en":
                self.assertIn("Payment Card Waiting for confirmation", text(html))

    def test_open_gap_a_paid_card_order_says_paid_by_card(self) -> None:
        html, plain = render(payment="paid", method_title="Card")
        self.assertIn("Paid by card EGP 10,540 paid on the secure payment page", text(html))
        self.assertIn("EGP 10,540 paid on the secure payment page", plain)

    def test_fr006_no_stock_figure_no_orange_and_the_logo_as_supplied(self) -> None:
        html, plain = render()
        self.assertNotRegex(html + plain, r"(?i)in stock|only \d+ left|#FF6A4A|persimmon")
        self.assertIn("logo-white.png", html)
        self.assertIn("logo-footer.png", html)

    def test_edge_no_first_name_gives_a_whole_greeting_and_missing_parts_leave_no_empty_control(self) -> None:
        html, plain = render(first_name="", view="", track="", address={"name": "", "lines": [], "phone": ""})
        words = text(html)
        self.assertIn("Thank you. Your order is confirmed.", words)
        self.assertNotIn("Thank you,", words + plain)
        self.assertNotIn("View order details", words + plain)
        self.assertNotIn("Track your order", words + plain)
        self.assertNotIn("Delivery address", words)
        self.assertNotRegex(html, r'href=""')

    def test_edge_savings_and_free_delivery_only_when_the_order_has_them(self) -> None:
        words = text(render(saved=0, subtotal=10540, delivery=50, total=10590)[0])
        self.assertNotIn("Saved on offers", words)
        self.assertIn("Delivery EGP 50", words)
        self.assertNotIn("Free", words)
        self.assertNotIn("Delivery EGP", text(render(delivery=None)[0]))

    def test_open_gap_paid_only_for_a_paytabs_order_with_its_transaction(self) -> None:
        def kind(setup: str) -> object:
            return unit(setup + " return \\MizzeySite\\Emails\\OrderConfirmed::payment($o);")
        paytabs = _constant("Payments/PayTabs/PayTabsProvider.php", "ID")
        # Moved to processing by hand: WooCommerce calls it paid, nobody paid.
        self.assertEqual("waiting", kind(f"$o = new WC_Order('{paytabs}', 10540.0); $o->update_status('processing');"))
        self.assertEqual("paid", kind(f"$o = new WC_Order('{paytabs}', 10540.0); $o->payment_complete('TST2412345');"))
        self.assertEqual("other", kind("$o = new WC_Order('bacs', 10540.0); $o->update_status('processing');"))
        self.assertEqual("cod", kind("$o = new WC_Order('cod', 10540.0); $o->update_status('processing');"))
        # A coupon that covers the whole order: nothing is due, so nothing is said about paying.
        self.assertEqual("other", kind("$o = new WC_Order('cod', 0.0); $o->update_status('processing');"))
        self.assertEqual("other", kind(f"$o = new WC_Order('{paytabs}', 0.0); $o->payment_complete('TST2412345');"))

    def test_open_gap_another_method_or_a_free_order_shows_only_its_name(self) -> None:
        for language in ("en", "ar"):
            html, plain = render(language, payment="other", method_title="Bank transfer", total=0)
            self.assertNotRegex(text(html) + plain, r"(?i)\bpaid\b|\bpay\b|waiting|مدفوع|تم الدفع|ادفع|انتظار")
            self.assertIn("Bank transfer", text(html))
        self.assertIn("Payment Bank transfer Standard delivery, 2 to 4 days", text(render(payment="other", method_title="Bank transfer", total=0)[0]))

    def test_open_gap_a_free_order_without_a_method_has_no_payment_box(self) -> None:
        html, plain = render(payment="other", method_title="", delivery_lines=[], total=0)
        self.assertNotIn("box-payment", html)
        self.assertNotIn("Payment", text(html) + plain)
        self.assertIn("Delivery address", text(html))

    def test_fr004_amounts_drop_a_zero_fraction_and_keep_piasters(self) -> None:
        html, plain = render(decimals=2, total=10540.5)
        self.assertIn("EGP 5,640", text(html))
        self.assertNotIn("5,640.00", html + plain)
        self.assertIn("Total EGP 10,540.50", text(html))
        self.assertIn("Total: EGP 10,540.50", plain)

    def test_fr005_arabic_commas_in_the_order_pill_and_the_store_address(self) -> None:
        html, _ = render("ar", first_name="مريم")
        self.assertIn('طلب <span dir="ltr" style="white-space:nowrap;">MZ-10482</span>، <span style="white-space:nowrap;">22 November 2026</span>', html)
        options = {"woocommerce_store_address": "12 Nile Street", "woocommerce_store_address_2": "floor 3", "woocommerce_store_city": "Cairo"}
        self.assertEqual("ميزي، 12 Nile Street، floor 3، Cairo", unit("return \\MizzeySite\\Emails\\Layout::address();", "ar", options=options))
        self.assertEqual("Mizzey, 12 Nile Street, floor 3, Cairo", unit("return \\MizzeySite\\Emails\\Layout::address();", "en", options=options))

    def test_fr005_the_arabic_store_address_is_the_one_staff_translated(self) -> None:
        """Coordinator ruling (c): each store address line is a WPML admin text, translated per language in String
        Translation; a line with no translation keeps the stored text."""
        options = {"woocommerce_store_address": "12 Nile Street", "woocommerce_store_address_2": "floor 3", "woocommerce_store_city": "Cairo"}
        strings = {"admin_texts_woocommerce_store_address|woocommerce_store_address|ar": "12 شارع النيل",
                   "admin_texts_woocommerce_store_city|woocommerce_store_city|ar": "القاهرة"}
        self.assertEqual("ميزي، 12 شارع النيل، floor 3، القاهرة", unit("return \\MizzeySite\\Emails\\Layout::address('ar');", "ar", options=options, strings=strings))
        self.assertEqual("Mizzey, 12 Nile Street, floor 3, Cairo", unit("return \\MizzeySite\\Emails\\Layout::address('en');", "en", options=options, strings=strings))
        declared = (SITE / "wpml-config.xml").read_text(encoding="utf-8")
        for option in ("woocommerce_store_address", "woocommerce_store_address_2", "woocommerce_store_city"):
            self.assertIn(f'<key name="{option}"', declared, f"{option} is offered to String Translation")

    def test_ac2_track_link_never_points_at_an_unpublished_translation(self) -> None:
        call = "return \\MizzeySite\\Emails\\OrderConfirmed::trackPage('ar');"
        world = {"paths": {"track-your-order": 5}, "translations": {"5": 6}}
        self.assertEqual("", unit(call, "ar", status={"5": "publish", "6": "draft"}, **world))
        self.assertEqual("https://store.test/?page_id=6", unit(call, "ar", status={"5": "publish", "6": "publish"}, **world))
        self.assertEqual("", unit(call, "ar", status={"5": "draft"}, **world))

    def test_fr001_progress_row_as_emails_main_draws_it(self) -> None:
        html, _ = render()
        track = re.search(r'<table[^>]*class="mz-track".*?</table>', html, re.S).group(0)
        self.assertIn("center 39px/75% 2px", track)
        self.assertEqual(1, track.count("<img") - 1, "the van and the one white check, no other step icon")
        self.assertRegex(track, r'width:24px;height:24px;[^"]*border-radius:999px;background:#263B73')
        self.assertRegex(track, r'step-confirmed\.png" width="14" height="14"')
        self.assertEqual(3, len(re.findall(r'width:16px;height:16px;border-radius:999px;border:2px solid #7B84A0;background:#FFFFFF;', track)))
        for gone in ("step-packed", "step-on-its-way", "step-delivered"):
            self.assertNotIn(gone, html)
            self.assertFalse((SITE / "assets" / "email" / f"{gone}.png").exists(), gone)
            self.assertFalse((SITE / "assets" / "email" / f"{gone}-dark.png").exists(), gone + "-dark")

    def test_fr003_with_images_off_the_van_and_logo_alt_text_stay_inside_their_boxes(self) -> None:
        html, _ = render()
        van = re.search(r'<img class="mz-chip-s"[^>]*>', html).group(0)
        self.assertIn("white-space:nowrap;line-height:23px;font-size:10px;", van)
        for language, font in (("en", "Inter,Arial,Helvetica,sans-serif"), ("ar", "Tajawal,Inter,Tahoma,Arial,sans-serif")):
            foot = render(language)[0]
            foot = foot[foot.index('class="mz-foot'):]
            for kind, colour in (("mz-lt", "#1E1E1E"), ("mz-dk", "#FFFFFF")):
                logo = re.search(r'<img class="' + kind + r'" src="[^"]*logo-[a-z]+\.png"[^>]*>', foot).group(0)
                self.assertIn(f"color:{colour};font-family:{font};", logo, "the email's own font, Ink on the white footer")

    def test_fr005_arabic_bold_uses_tajawal_500_never_black(self) -> None:
        face = lambda weight: {"fontFamily": "Tajawal", "fontWeight": weight, "src": [f"file:./assets/fonts/tajawal-{weight}.woff2"]}
        families = [{"slug": "font-family-arabic", "fontFace": [face(w) for w in ("300", "400", "500", "900")]}]
        html = unit("return \\MizzeySite\\Emails\\Layout::html('ar', 't', '');", "ar", families=families)
        rules = re.findall(r"@font-face\{font-family:'Tajawal';font-style:normal;font-weight:(\d+);[^}]*?tajawal-(\d+)\.woff2", html)
        weights = dict(rules)
        self.assertEqual(weights.get("700"), "500", "bold is the 500 file")
        self.assertEqual(weights.get("600"), "500")
        self.assertEqual(weights.get("900"), "900", "the heading keeps Black")

    def test_fr002_dark_mode_footer_white_logo_plain_promises_and_the_van_on_a_small_chip(self) -> None:
        html, _ = render()
        footer = html[html.index('class="mz-foot'):]
        self.assertRegex(footer, r'<img class="mz-dk" src="[^"]*logo-white\.png" width="140"[^>]*display:none;width:140px;height:47px;')
        self.assertRegex(footer, r'<img class="mz-lt" src="[^"]*logo-footer\.png"')
        for icon in ("promise-authentic", "promise-returns"):
            self.assertRegex(html, r'<img class="mz-lt" src="[^"]*' + icon + r'\.png"')
            self.assertRegex(html, r'<img class="mz-dk" src="[^"]*' + icon + r'-dark\.png"')
            self.assertTrue((SITE / "assets" / "email" / f"{icon}-dark.png").is_file())
        self.assertTrue((SITE / "assets" / "email" / "promise-returns-rtl-dark.png").is_file())
        self.assertEqual(1, html.count('class="mz-chip"'), "only the van sits on a chip")
        css = (SITE / "assets" / "email" / "email.css").read_text(encoding="utf-8")
        self.assertIn(".mz-chip{background:#FFFFFF !important;border-radius:6px !important;padding:1px 4px !important}", css)
        # The board's dark amounts are the email-dark link token (coordinator ruling, slice 2 fix round).
        self.assertIn(".mz-amt{color:#AEBCF0 !important}", css)

    def test_fr007_the_block_email_editor_never_takes_this_email(self) -> None:
        kept = unit("\\MizzeySite\\Emails\\OrderConfirmed::register(); return [$GLOBALS['mz_hooks'], \\MizzeySite\\Emails\\OrderConfirmed::blockEditor(['customer_processing_order', 'customer_note'])];")
        self.assertIn("woocommerce_transactional_emails_for_block_editor", kept[0])
        self.assertEqual(["customer_note"], kept[1])

    def test_fr007_woocommerce_keeps_the_event_and_sends_html_with_a_plain_part(self) -> None:
        source = (SRC / "Emails" / "OrderConfirmed.php").read_text(encoding="utf-8")
        for hook in ("'wc_get_template'", "'woocommerce_mail_style_inline_callback'", "'woocommerce_email_get_option'"):
            self.assertIn(hook, source)
        self.assertNotIn("woocommerce_email_classes", source, "the native email object keeps its triggers: one send per event")
        self.assertIn("'multipart'", source)
        self.assertIn("MizzeySite\\Emails\\OrderConfirmed::register();", (SITE / "mizzey-site.php").read_text(encoding="utf-8"))
        self.assertTrue((SITE / "templates" / "emails" / "order-confirmed.php").is_file())



class PreviewLine(unittest.TestCase):
    """Slice 5 fix round: the inbox preview line the board draws, hidden at the top of the body."""

    def test_fr002_order_confirmed_carries_its_preview_line(self) -> None:
        from tools.tests.test_account_letters import preview
        self.assertEqual("We are getting it ready.", preview(render()[0]))
        self.assertEqual("نجهّز طلبك الآن.", preview(render("ar")[0]))


if __name__ == "__main__":
    unittest.main()
