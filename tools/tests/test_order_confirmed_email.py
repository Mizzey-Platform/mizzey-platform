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
import subprocess
import unittest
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


def text(html: str) -> str:
    return re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", html.replace("&nbsp;", " "))).strip()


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
        self.assertIn('<span dir="ltr">MZ-10482</span>', html)
        self.assertIn('href="https://store.test/track-your-order/"', html)
        self.assertIn('href="https://store.test/my-account/view-order/77/"', html)
        self.assertLess(words.index("Track your order"), words.index("View order details"))

    def test_fr001_the_e1_layout_band_card_and_order_parts_at_their_drawn_sizes(self) -> None:
        html, _ = render()
        self.assertIn('max-width:600px', html)
        self.assertIn('max-width:552px;margin:-72px auto 0', html)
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
        self.assertIn('alt="Mizzey delivery van"', html)
        self.assertNotIn("<", plain)
        for part in ("Thank you, Mariam.", "Order MZ-10482, 22 November 2026", "Peach Perfect Creatine Monohydrate Powder",
                     "Quantity 2", "EGP 3,500", "Saved on offers: -EGP 230", "Delivery: Free", "Total: EGP 10,540",
                     "Cash on delivery", "Track your order: https://store.test/track-your-order/",
                     "View order details: https://store.test/my-account/view-order/77/", "Chat on WhatsApp: https://wa.me/201000000000"):
            self.assertIn(part, plain)

    def test_fr005_arabic_reads_right_to_left_with_digits_and_codes_isolated(self) -> None:
        html, plain = render("ar", first_name="مريم")
        self.assertIn('<html lang="ar" dir="rtl">', html)
        words = text(html)
        for part in ("شكرًا لك يا مريم.", "تم تأكيد طلبك.", "تم التأكيد", "تتبّع طلبك", "عرض تفاصيل الطلب", "المجموع الفرعي", "الإجمالي"):
            self.assertIn(part, words)
        self.assertIn('<span dir="ltr" style="unicode-bidi:isolate">10,540</span> ج.م', html)
        self.assertIn('<span dir="ltr">MZ-10482</span>', html)
        self.assertIn('<span dir="ltr">+20 100 000 0000</span>', html)
        self.assertIn("Tajawal,Tahoma,Arial,sans-serif", html)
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

    def test_fr007_woocommerce_keeps_the_event_and_sends_html_with_a_plain_part(self) -> None:
        source = (SRC / "Emails" / "OrderConfirmed.php").read_text(encoding="utf-8")
        for hook in ("'wc_get_template'", "'woocommerce_mail_style_inline_callback'", "'woocommerce_email_get_option'"):
            self.assertIn(hook, source)
        self.assertNotIn("woocommerce_email_classes", source, "the native email object keeps its triggers: one send per event")
        self.assertIn("'multipart'", source)
        self.assertIn("MizzeySite\\Emails\\OrderConfirmed::register();", (SITE / "mizzey-site.php").read_text(encoding="utf-8"))
        self.assertTrue((SITE / "templates" / "emails" / "order-confirmed.php").is_file())


if __name__ == "__main__":
    unittest.main()
