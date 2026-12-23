"""The order update emails in the shared E1 layout (specs/077-emails-invoice-as-drawn, slice 2; NOTF-03, 04, 06, 08, 12).

`MizzeySite\\Emails\\OrderUpdates` draws WooCommerce's failed, on-hold, completed and refunded emails and the store's own
Shipped and review emails as boards Emails-Main (Payment failed), Email-Order-Other (1.5, payment being confirmed),
Email-Shipped, Email-Delivered and Email-Refund draw them. The renderer takes the order's facts as a plain list, so it is
drawn here by the PHP command line with a few WordPress functions stubbed and, for Arabic, the plugin's own compiled
translations. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from html import unescape

from tools.tests.test_order_confirmed_email import ORDER, RUN, SITE
from tools.tests.test_order_confirmed_email import text as tags_out

# Small stand-ins for how WordPress makes a note's links live, its paragraphs and its markup safe.
NOTE_STUBS = r"""
function make_clickable($t) { return preg_replace('~(?<!["\'>])(https?://[^\s<]+)~', '<a href="$1" rel="nofollow">$1</a>', $t); }
function wpautop($t) { return implode("\n", array_map(static fn ($p) => '<p>' . nl2br(trim($p), false) . '</p>', preg_split('/\n\s*\n/', trim($t)))) . "\n"; }
function wp_kses($t, $allowed) {
    return preg_replace_callback('~<(/?)(\w+)([^>]*)>~', static function ($m) use ($allowed) {
        if (! isset($allowed[$m[2]])) { return ''; }
        preg_match('~\shref=["\']([^"\']*)["\']~', $m[3], $href);
        return '<' . $m[1] . $m[2] . (isset($allowed[$m[2]]['href']) && $href ? ' href="' . $href[1] . '"' : '') . '>';
    }, $t);
}
"""

UPDATES = RUN.replace(
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';",
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';\nrequire $argv[1] . '/src/Emails/OrderUpdates.php';"
    "\nrequire $argv[1] . '/src/Emails/OrderNote.php';\nrequire $argv[1] . '/src/Emails/OrderDetails.php';" + NOTE_STUBS,
).replace(
    "\\MizzeySite\\Emails\\OrderConfirmed::html($facts), 'plain' => \\MizzeySite\\Emails\\OrderConfirmed::plain($facts)",
    "\\MizzeySite\\Emails\\OrderUpdates::html($facts), 'plain' => \\MizzeySite\\Emails\\OrderUpdates::plain($facts)",
)
assert "OrderUpdates::html" in UPDATES

PAY = "https://store.test/checkout/order-pay/77/?pay_for_order=true&key=wc_order_abc"
REVIEWS = [
    {"name": "Peach Perfect Creatine Monohydrate Powder", "url": "https://store.test/product/peach/#reviews", "image": "https://store.test/a.png"},
    {"name": "MySweetSmile Toothpaste", "url": "https://store.test/product/smile/#reviews", "image": ""},
]
SHIPMENT = {"carrier": "Bosta", "tracking": "48213907", "carrier_url": "https://bosta.co/tracking-shipments?shipment-number=48213907"}


def render(kind: str, language: str = "en", **changes: object) -> tuple[str, str]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    facts = {**ORDER, "kind": kind, **changes, "language": language}
    if language == "ar" and "currency" not in changes:
        facts["currency"] = "ج.م"
    if language == "ar" and "first_name" not in changes:
        facts["first_name"] = "مريم"
    done = subprocess.run([php, "-r", "namespace {" + UPDATES, str(SITE), json.dumps(facts), language], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("{"):
        raise AssertionError(done.stderr or done.stdout)
    out = json.loads(done.stdout)
    return out["html"], out["plain"]


def text(html: str) -> str:
    """The words a reader sees: tags out, entities such as &#039; read as their characters."""
    return unescape(tags_out(html))


def hrefs(html: str) -> list[str]:
    return [h.replace("&amp;", "&") for h in re.findall(r'href="([^"]+)"', html)]


class PaymentFailed(unittest.TestCase):
    def test_ac3_try_again_opens_payment_for_that_same_order(self) -> None:
        html, plain = render("failed", pay=PAY, other_ways=False)
        words = text(html)
        for part in ("Your payment did not go through.", "Your order is saved, and it takes a minute to finish it.", "What to do",
                     "1. Try again: your order is saved as you left it.", "Peach Perfect Creatine Monohydrate Powder", "Total EGP 10,540"):
            self.assertIn(part, words)
        self.assertNotIn("another way to pay", words)
        self.assertNotIn("2.", words)
        self.assertIn(PAY, hrefs(html))
        self.assertIn("Try again:\n" + PAY, plain)
        self.assertIn("status-failed.png", html)
        self.assertIn("background:#fbe9ed", html.replace(" ", "").lower())

    def test_ac3_choose_another_way_only_when_another_method_is_offered(self) -> None:
        html, plain = render("failed", pay=PAY, other_ways=True)
        words = text(html)
        self.assertIn("2. Or choose another way to pay.", words)
        self.assertIn("Choose another way to pay", words)
        self.assertEqual(sorted(set(h for h in hrefs(html) if "order-pay" in h)), [PAY])
        self.assertIn("Choose another way to pay:\n" + PAY, plain)

    def test_ac3_an_order_that_cannot_be_paid_again_offers_no_try_again(self) -> None:
        html, plain = render("failed", pay="", other_ways=True)
        self.assertNotIn("Try again", text(html))
        self.assertNotIn("What to do", text(html))
        self.assertNotIn("order-pay", html + plain)
        self.assertIn("https://store.test/my-account/view-order/77/", hrefs(html))

    def test_fr005_payment_failed_in_arabic(self) -> None:
        html, _ = render("failed", "ar", pay=PAY, other_ways=True)
        words = text(html)
        for part in ("لم تكتمل عملية الدفع.", "طلبك محفوظ، وإتمامه يستغرق دقيقة.", "ما العمل", "حاول مرة أخرى: طلبك محفوظ كما تركته.",
                     "أو اختر طريقة دفع أخرى.", "حاول مجددًا", "اختر طريقة دفع أخرى"):
            self.assertIn(part, words)
        self.assertIn('dir="rtl"', html)


class PaymentBeingConfirmed(unittest.TestCase):
    def test_open_gap_on_hold_says_waiting_and_never_paid(self) -> None:
        html, plain = render("on-hold", payment="waiting", method_title="Card")
        words = text(html)
        for part in ("Thank you, Mariam.", "We have your order.",
                     "We are waiting for your payment to be confirmed. We will get your order ready as soon as it is.",
                     "Delivery address", "Payment Card Waiting for confirmation", "View your order", "Total EGP 10,540"):
            self.assertIn(part, words)
        self.assertNotIn("paid", words.lower().replace("pay ", ""))
        self.assertNotIn("Confirmed Packed", words)
        self.assertIn("status-waiting.png", html)
        self.assertIn("Waiting for confirmation", plain)

    def test_fr005_on_hold_in_arabic(self) -> None:
        html, _ = render("on-hold", "ar", payment="waiting", method_title="بطاقة")
        words = text(html)
        # Emails-Main's neutral "شكرًا لك" governs over Email-Order-Other's "شكرًا يا".
        for part in ("شكرًا لك يا مريم.", "وصلنا طلبك.", "ننتظر تأكيد الدفع، ونبدأ تجهيز الطلب فور تأكيده.", "بانتظار التأكيد", "عرض الطلب"):
            self.assertIn(part, words)


class Shipped(unittest.TestCase):
    def test_ac4_shipped_gives_the_carrier_and_the_tracking_number(self) -> None:
        html, plain = render("shipped", **SHIPMENT)
        words = text(html)
        for part in ("Your order is on its way.", "Mariam, we have handed your order to the carrier. You can follow it with the tracking number below.",
                     "Order MZ-10482", "Carrier Bosta", "Tracking number 48213907", "Delivery address Mariam Hassan",
                     "Track shipment", "Opens the carrier's page.", "View your order", "Confirmed Packed On its way Delivered"):
            self.assertIn(part, words)
        self.assertNotIn("22 November 2026", words)
        self.assertIn(SHIPMENT["carrier_url"], hrefs(html))
        self.assertNotIn("Payment", words)
        self.assertNotIn("Subtotal", words)
        for part in ("Carrier: Bosta", "Tracking number: 48213907", "Track shipment:\n" + SHIPMENT["carrier_url"]):
            self.assertIn(part, plain)

    def test_ac4_without_a_carrier_page_there_is_no_track_button(self) -> None:
        html, _ = render("shipped", **{**SHIPMENT, "carrier_url": ""})
        self.assertIn("Tracking number 48213907", text(html))
        self.assertNotIn("Track shipment", text(html))
        self.assertNotIn("carrier's page", text(html))

    def test_ac4_details_to_follow_when_tracking_is_not_known(self) -> None:
        html, plain = render("shipped", carrier="", tracking="", carrier_url="")
        words = text(html)
        self.assertIn("We will email you the tracking details as soon as the carrier gives them to us.", words)
        self.assertNotIn("Tracking number", words)
        self.assertNotIn("Track shipment", words)
        self.assertIn("as soon as the carrier gives them to us", plain)

    def test_ac4_the_follow_up_gives_both_without_the_address(self) -> None:
        html, plain = render("tracking", **SHIPMENT)
        words = text(html)
        for part in ("Your tracking details.", "Here are the tracking details we promised for your order.", "Carrier Bosta", "Tracking number 48213907", "Track shipment"):
            self.assertIn(part, words)
        self.assertNotIn("Delivery address", words)

    def test_fr002_on_its_way_is_the_current_step_with_the_van_on_its_small_chip(self) -> None:
        html, _ = render("shipped", **SHIPMENT)
        steps = re.findall(r'<td class="mz-step[^"]*"[^>]*>(.*?)</td>', html, re.S)
        self.assertEqual(len(steps), 4)
        self.assertEqual(["promise-van" in s for s in steps], [False, False, True, False])
        self.assertEqual(["step-confirmed" in s for s in steps], [True, True, True, False])
        self.assertIn("mz-chip-s", steps[2])
        self.assertIn("status-shipped.png", html)

    def test_item10_dark_van_chip_is_56_by_32_and_sits_on_its_mark_as_email_shipped_draws_it(self) -> None:
        # Email-Shipped's dark frame: the chip 56 by 32 (2 4 7 around the 48 by 23 van), the current mark right under it.
        html, _ = render("shipped", **SHIPMENT)
        steps = re.findall(r'<td class="mz-step[^"]*"[^>]*>(.*?)</td>', html, re.S)
        self.assertEqual(["mz-mark" in s for s in steps], [False, False, True, False])
        css = (SITE / "assets" / "email" / "email.css").read_text(encoding="utf-8")
        self.assertIn(".mz-chip-s{background:#FFFFFF !important;border-radius:8px !important;padding:2px 4px 7px !important}", css)
        self.assertIn(".mz-mark{margin-top:0 !important}", css)

    def test_fr005_shipped_in_arabic(self) -> None:
        html, _ = render("shipped", "ar", **SHIPMENT)
        words = text(html)
        for part in ("طلبك في الطريق إليك.", "مريم، تم تسليم طلبك إلى شركة الشحن. ويمكن متابعته برقم التتبّع أدناه.", "شركة الشحن", "رقم التتبّع",
                     "تتبّع الشحنة", "يفتح صفحة شركة الشحن.", "عرض الطلب", "طلب "):
            self.assertIn(part, words)
        self.assertIn('<span dir="ltr" style="white-space:nowrap;">48213907</span>', html)


class Delivered(unittest.TestCase):
    def test_ac5_delivered_with_the_review_links_of_the_eligible_items(self) -> None:
        html, plain = render("delivered", delivered_date="27 November 2026", reviews=REVIEWS, payment="cod")
        words = text(html)
        for part in ("Your order was delivered.", "Mariam, we hope you enjoy it.", "Order MZ-10482 , delivered 27 November 2026",
                     "How was your order?", "Write a review", "Each link opens that product's review form.",
                     "Total EGP 10,540", "Payment Cash on delivery, paid", "View your order"):
            self.assertIn(part, words)
        self.assertEqual([h for h in hrefs(html) if "#reviews" in h], [r["url"] for r in REVIEWS])
        steps = re.findall(r'<td class="mz-step[^"]*"[^>]*>(.*?)</td>', html, re.S)
        self.assertEqual(["promise-van" in s for s in steps], [False, False, False, True])
        self.assertEqual(["step-confirmed" in s for s in steps], [True, True, True, True])
        self.assertNotIn("★", html)
        for review in REVIEWS:
            self.assertIn(review["name"] + ":\n" + review["url"], plain)

    def test_ac5_without_the_invitation_the_review_block_is_left_out(self) -> None:
        html, plain = render("delivered", delivered_date="27 November 2026", reviews=[], payment="paid")
        self.assertNotIn("How was your order?", text(html) + plain)
        self.assertNotIn("Write a review", text(html))
        self.assertIn("Payment Paid by card", text(html))

    def test_fr005_delivered_in_arabic(self) -> None:
        html, _ = render("delivered", "ar", delivered_date="27 نوفمبر 2026", reviews=REVIEWS, payment="cod")
        words = text(html)
        for part in ("تم توصيل طلبك.", "مريم، نتمنى أن ينال إعجابك.", "تم التوصيل 27 نوفمبر 2026", "ما رأيك في الطلب؟", "كتابة تقييم",
                     "الدفع عند الاستلام، تم الدفع"):
            self.assertIn(part, words)


class Refunded(unittest.TestCase):
    def test_ac6_a_full_refund_shows_the_refunded_amount_and_net_paid(self) -> None:
        html, plain = render("refunded", partial=False, refunded=10540, refunds=[{"date": "2 December 2026", "amount": 10540}], net=0, reference="RF-7Q2K9M41")
        words = text(html)
        for part in ("Your refund is complete.", "Mariam, we have refunded EGP 10,540 for your order. The details are below.",
                     "Order MZ-10482 , 22 November 2026", "Total EGP 10,540", "Refund, 2 December 2026 - EGP 10,540", "Net paid EGP 0",
                     "Refund reference RF-7Q2K9M41", "View your order"):
            self.assertIn(part, words)
        self.assertIn("status-refunded.png", html)
        self.assertIn("Net paid: EGP 0", plain)
        self.assertIn("Refund reference: RF-7Q2K9M41", plain)

    def test_ac6_a_partial_refund_shows_exactly_what_was_refunded(self) -> None:
        html, plain = render("refunded", partial=True, refunded=940.5, refunds=[{"date": "2 December 2026", "amount": 940.5}], net=9599.5, reference="", decimals=2)
        words = text(html)
        self.assertIn("Mariam, we have refunded EGP 940.50 of your order. The rest of your order stays as it is.", words)
        self.assertIn("Refund, 2 December 2026 - EGP 940.50", words)
        self.assertIn("Net paid EGP 9,599.50", words)
        self.assertNotIn("Refund reference", words + plain)

    def test_ac6_each_refund_has_its_own_row(self) -> None:
        html, _ = render("refunded", partial=True, refunded=500, refunds=[{"date": "1 December 2026", "amount": 300}, {"date": "2 December 2026", "amount": 500}], net=9740, reference="")
        words = text(html)
        self.assertIn("Refund, 1 December 2026 - EGP 300", words)
        self.assertIn("Refund, 2 December 2026 - EGP 500", words)

    def test_fr005_refund_in_arabic(self) -> None:
        html, _ = render("refunded", "ar", partial=False, refunded=10540, refunds=[{"date": "2 ديسمبر 2026", "amount": 10540}], net=0, reference="RF-1")
        words = text(html)
        for part in ("اكتمل الاسترداد.", "مريم، تم رد 10,540 ج.م عن الطلب. التفاصيل أدناه.", "استرداد، 2 ديسمبر 2026", "صافي المدفوع", "مرجع الاسترداد"):
            self.assertIn(part, words)


class CashOrderCancelledBeforeCollection(unittest.TestCase):
    """Slice 2 follow-up: a cash order refunded or cancelled before its cash was collected was never paid."""

    def test_ruling_a_full_cash_refund_before_collection_says_cancelled_and_nothing_owed(self) -> None:
        html, plain = render("refunded", payment="cod", unpaid=True, partial=False, refunded=10540,
                             refunds=[{"date": "2 December 2026", "amount": 10540}], net=None, reference="RF-1")
        words = text(html)
        for part in ("Your order is cancelled.", "Mariam, your order is cancelled. It was to be paid on delivery, so nothing is owed.",
                     "Total EGP 10,540", "View your order"):
            self.assertIn(part, words)
        self.assertIn("Mariam, your order is cancelled. It was to be paid on delivery, so nothing is owed.", plain)
        self.assertNotIn("refund", (words + plain).lower())
        self.assertNotIn("Net paid", words + plain)
        self.assertNotIn("- EGP 10,540", words)

    def test_ruling_a_partial_cash_refund_before_collection_lowers_what_is_paid_on_delivery(self) -> None:
        html, plain = render("refunded", payment="cod", unpaid=True, partial=True, refunded=940,
                             refunds=[{"date": "2 December 2026", "amount": 940}], net=None, owed=9600, reference="")
        words = text(html)
        for part in ("Your order was updated.",
                     "Mariam, EGP 940 was taken off your order. Nothing has been paid yet, so you pay the new total on delivery.",
                     "Taken off, 2 December 2026 - EGP 940", "To pay on delivery EGP 9,600"):
            self.assertIn(part, words)
        self.assertIn("To pay on delivery: EGP 9,600", plain)
        self.assertNotIn("refund", (words + plain).lower())

    def test_ruling_no_name_and_arabic(self) -> None:
        html, _ = render("refunded", payment="cod", unpaid=True, first_name="", partial=False, refunded=10540, refunds=[], net=None, reference="")
        self.assertIn("Your order is cancelled. It was to be paid on delivery, so nothing is owed.", text(html))
        html, _ = render("refunded", "ar", payment="cod", unpaid=True, partial=False, refunded=10540, refunds=[], net=None, reference="")
        for part in ("تم إلغاء طلبك.", "مريم، تم إلغاء طلبك. كان الدفع عند الاستلام، لذلك لا يُستحق عليك أي مبلغ."):
            self.assertIn(part, text(html))
        html, _ = render("refunded", "ar", payment="cod", unpaid=True, partial=True, refunded=940,
                         refunds=[{"date": "2 ديسمبر 2026", "amount": 940}], net=None, owed=9600, reference="")
        for part in ("تم تعديل طلبك.", "مريم، تم خصم 940 ج.م من طلبك. لم يُدفع شيء بعد، لذلك تدفع الإجمالي الجديد عند الاستلام.",
                     "خصم، 2 ديسمبر 2026", "المطلوب عند الاستلام", "9,600 ج.م"):
            self.assertIn(part, text(html))
        self.assertNotIn("تم رد", text(html))

    def test_ruling_a_paid_refund_still_says_refunded(self) -> None:
        html, _ = render("refunded", payment="paid", unpaid=False, partial=False, refunded=10540, refunds=[{"date": "2 December 2026", "amount": 10540}], net=0, reference="")
        self.assertIn("we have refunded EGP 10,540", text(html))


    def test_item1_a_cash_order_lowered_before_delivery_and_refunded_after_it_shows_both_and_refunds_only_what_was_paid(self) -> None:
        html, plain = render("refunded", payment="cod", unpaid=False, partial=False, refunded=200,
                             refunds=[{"date": "1 December 2026", "amount": 300, "taken": True}, {"date": "5 December 2026", "amount": 200}],
                             net=500, reference="RF-9")
        words = text(html)
        for part in ("Mariam, we have refunded EGP 200 for your order.", "Taken off, 1 December 2026 - EGP 300",
                     "Refund, 5 December 2026 - EGP 200", "Net paid EGP 500"):
            self.assertIn(part, words)
        self.assertNotIn("Refund, 1 December 2026", words + plain)
        self.assertIn("Taken off, 1 December 2026: -EGP 300", plain)

    def test_item14_the_value_cell_keeps_12px_from_its_label(self) -> None:
        html, _ = render("refunded", "ar", payment="cod", unpaid=True, partial=True, refunded=940,
                         refunds=[{"date": "2 ديسمبر 2026", "amount": 940}], net=None, owed=9600, reference="")
        cells = re.findall(r'</td><td class="(?:mz-amt|mz-ink)[^"]*" style="(padding:4px 0;[^"]*)"', html)
        self.assertTrue(cells)
        for style in cells:
            self.assertIn("padding-inline-start:12px", style)


LONG_NAMES = [
    # (the full name, what the emails show of it), as board Email-Order-Long cuts a name.
    ("Aquaphor Healing Balm Stick with Avocado Oil and Shea Butter for Dry, Chapped Skin, Pack of 2", "Aquaphor Healing Balm Stick with Avocado Oil and Shea Butter for\u2026"),
    ("Vital Proteins Collagen Peptides Powder, Pasture Raised and Grass-Fed, 24 Ounces", "Vital Proteins Collagen Peptides Powder, Pasture Raised and\u2026"),
    ("One name whose cut falls right after a comma and then a dash - , words follow it here", "One name whose cut falls right after a comma and then a dash\u2026"),
    ("\u0643\u0631\u064a\u0645 " * 20 + "\u0643\u0631\u064a\u0645", "\u0643\u0631\u064a\u0645 " * 12 + "\u0643\u0631\u064a\u0645\u2026"),
    ("W" * 90, "W" * 65 + "\u2026"),
    ("Pack " + "W" * 90, "Pack " + "W" * 60 + "\u2026"),
    ("Sixty six characters of a product name that fill two lines whole 6", "Sixty six characters of a product name that fill two lines whole 6"),
]


class LongProductNames(unittest.TestCase):
    """Item 1: a long name is cut at a word, with an ellipsis, in every customer email; the text part keeps it whole."""

    def test_item1_a_long_name_is_cut_at_a_word_in_the_order_rows_and_the_review_rows(self) -> None:
        for full, shown in LONG_NAMES:
            item = {"name": full, "options": "", "quantity": 1, "amount": 100, "image": ""}
            for kind in ("failed", "delivered", "refunded", "details"):
                with self.subTest(name=full[:30], kind=kind):
                    html, plain = render(kind, items=[item], reviews=[{"name": full, "url": "https://store.test/p/", "image": ""}])
                    drawn = [unescape(name) for name in re.findall(r'<span (?:class="mz-rn mz-ink" )?style="[^"]*font-weight:bold;">([^<]*)</span>', html.replace(' dir="auto"', ''))]
                    self.assertEqual(1, drawn.count(shown), drawn)
                    if shown != full:
                        self.assertNotIn(full, unescape(html), "the drawn email carries the short name only")
                    self.assertIn(full, plain, "the text part keeps the whole name")

    def test_a_name_stored_with_an_escaped_sign_is_never_cut_inside_it(self) -> None:
        name = "Peach Perfect Creatine for Women Booty Gain with Good Vitamins &amp; Biotins Pack of 2 bottles"
        item = {"name": name, "options": "", "quantity": 1, "amount": 100, "image": ""}
        html, _ = render("details", items=[item])
        self.assertIn(">Peach Perfect Creatine for Women Booty Gain with Good Vitamins…<", html)

    def test_item6_the_text_part_puts_the_price_on_a_line_of_its_own(self) -> None:
        for language, quantity, amount in (("en", "Quantity 12", "EGP 62,400.50"), ("ar", "\u0627\u0644\u0643\u0645\u064a\u0629 12", "62,400.50 \u062c.\u0645")):
            item = {"name": "A", "options": "", "quantity": 12, "amount": 62400.5, "image": ""}
            for kind in ("failed", "refunded", "details"):
                with self.subTest(language=language, kind=kind):
                    lines = render(kind, language, items=[item], decimals=2, currency="\u062c.\u0645" if language == "ar" else "EGP")[1].split("\n")
                    at = lines.index(quantity)
                    self.assertEqual(amount, lines[at + 1].replace("\u00a0", " "))


class ReviewRowsOnAPhone(unittest.TestCase):
    def test_item2_write_a_review_is_under_the_name_inline_and_beside_it_from_601(self) -> None:
        html, _ = render("delivered", reviews=REVIEWS)
        links = re.findall(r'<a class="mz-amt mz-rv"[^>]*style="([^"]*)"', html)
        self.assertEqual(len(REVIEWS), len(links))
        for css in links:
            self.assertIn("display:block;padding:12px 0;", css)
            self.assertIn("line-height:20px;", css)
        style = html[html.index("<style>"):html.index("</style>")]
        wide = style[style.index("@media (min-width:601px)"):]
        self.assertRegex(wide, r"\.mz-rn,\.mz-rv\{display:table-cell !important;")


def decide(call: str) -> object:
    """A send rule of OrderUpdates, run by the PHP command line on its own (the rules are pure)."""
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    code = "define('ABSPATH', '/'); require $argv[1] . '/src/Emails/OrderUpdates.php'; echo json_encode(\\MizzeySite\\Emails\\OrderUpdates::" + call + ");"
    done = subprocess.run([php, "-r", code, str(SITE)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class OneDeliveredEmail(unittest.TestCase):
    def test_gap_a_a_status_event_sends_the_delivered_email_once_per_order(self) -> None:
        self.assertIs(decide("deliveredGoes(false, '')"), True)
        self.assertIs(decide("deliveredGoes(false, '1766000000')"), False)

    def test_gap_a_a_staff_resend_from_the_order_actions_still_sends(self) -> None:
        self.assertIs(decide("deliveredGoes(true, '1766000000')"), True)

    def test_gap_a_the_completed_email_is_the_delivered_email_while_it_is_on(self) -> None:
        self.assertIs(decide("invitationPathSends('completed', true)"), False)
        self.assertIs(decide("invitationPathSends('completed', false)"), True)
        self.assertIs(decide("invitationPathSends('cod-collected', true)"), True)

    def test_gap_a_the_mark_is_its_own_order_meta(self) -> None:
        self.assertEqual(decide("DELIVERED_SENT"), "_mizzey_delivered_emailed")


HOOKS = r"""namespace {
define('ABSPATH', '/');
$GLOBALS['mz'] = ['filters' => [], 'doing' => [], 'saves' => 0, 'meta_saves' => 0, 'sent' => [], 'payment' => 'paid', 'another' => [], 'shipment' => ['carrier' => '', 'tracking' => '', 'url' => '']];
function __($t, $d = '') { return $t; }
function _x($t, $c = '', $d = '') { return $t; }
function apply_filters($tag, $value, ...$args) { $f = $GLOBALS['mz']['filters'][$tag] ?? null; return $f ? $f($value, ...$args) : $value; }
function add_filter($hook, $callback, ...$a) { $GLOBALS['mz']['added'][$hook] = $callback; }
function add_action(...$a) {}
function doing_action($a) { return in_array($a, $GLOBALS['mz']['doing'], true); }
function wc_get_product($id) { return new WC_Product((int) $id); }
function get_option($key, $default = false) { return $default; }
function get_permalink($id) { return 'https://store.test/p/' . $id . '/'; }
function wp_get_attachment_image_url() { return ''; }
function date_i18n($format, $time) { return gmdate('Y-m-d', (int) $time); }
function wp_date($format, $time) { return gmdate('Y-m-d', (int) $time); }
class WC_Email { public $partial_refund = false;
    public $id = ''; public $object = null; public $enabled = 'yes'; public $settings = []; public $placeholders = []; public $recipient = ''; public $customer_email = false; public $title = ''; public $description = '';
    public function __construct() {}
    public function is_enabled() { return 'yes' === $this->enabled; }
    public function format_string($s) { return strtr($s, $this->placeholders); }
    public function get_recipient() { return $this->recipient; }
    public function get_content() { return 'content'; }
    public function get_headers() { return ''; }
    public function get_attachments() { return []; }
    public function get_option($k, $d = '') { return $this->settings[$k] ?? $d; }
    public $plugin_id = 'woocommerce_';
    public function get_option_key() { return $this->plugin_id . $this->id . '_settings'; }
    public function get_default_subject() { return 'WooCommerce default'; }
    public function send($to, $subject, $content, $headers, $attachments) { $GLOBALS['mz']['sent'][] = $subject; return true; }
}
class WC_Order {
    public array $meta = []; public array $items = []; public array $refunds = []; public string $status = 'completed'; public string $method = 'paytabs_all'; public bool $pay = true; public int $id = 77;
    public function get_id() { return $this->id; }
    public function get_meta($k, $single = true) { return $this->meta[$k] ?? ''; }
    public function update_meta_data($k, $v) { $this->meta[$k] = $v; }
    public function save() { $GLOBALS['mz']['saves']++; }
    public function save_meta_data() { $GLOBALS['mz']['meta_saves']++; }
    public function get_items() { return $this->items; }
    public function get_status() { return $this->status; }
    public function get_order_number() { return 'MZ-77'; }
    public function get_billing_email() { return 'mariam@example.test'; }
    public function get_date_completed() { return null; }
    public function get_payment_method() { return $this->method; }
    public function needs_payment() { return $this->pay; }
    public function get_checkout_payment_url() { return 'https://store.test/checkout/order-pay/77/'; }
    public function get_refunds() { return $this->refunds; }
    public function get_total() { return 1000.0; }
    public function get_total_refunded() { return array_sum(array_map(fn ($r) => $r->get_amount(), $this->refunds)); }
}
class WC_Order_Refund { public function __construct(public int $id, public float $amount, public ?int $at = null) {} public function get_id() { return $this->id; } public function get_amount() { return $this->amount; } public function get_date_created() { return null === $this->at ? null : new MzDate($this->at); } }
class MzDate { public function __construct(public int $at) {} public function getTimestamp() { return $this->at; } public function getOffsetTimestamp() { return $this->at; } }
class WC_Order_Item_Product { public function __construct(public int $pid) {} public function get_product_id() { return $this->pid; } }
class WC_Product { public function __construct(public int $id) {} public function get_status() { return 'publish'; } public function get_name() { return 'Product ' . $this->id; } public function get_image_id() { return 0; } }
class MzMailer { public array $emails = []; public function get_emails() { return $this->emails; } }
class MzWC { public MzMailer $m; public function __construct() { $this->m = new MzMailer(); } public function mailer() { return $this->m; } }
function WC() { return $GLOBALS['mz']['wc']; }
$GLOBALS['mz']['wc'] = new MzWC();
}
namespace MizzeySite\StoreWords { final class StoreWords { public static function language(): string { return 'en'; } } }
namespace MizzeySite\Emails {
final class OrderConfirmed { public static function facts($order): array { return ['language' => 'en', 'payment' => $GLOBALS['mz']['payment']]; } }
final class Shipped { public static function shipment($order): array { return $GLOBALS['mz']['shipment']; } }
}
namespace MizzeySite\Checkout { final class CheckoutPayment { public static function another(string $except): bool { return $GLOBALS['mz']['another'][$except] ?? false; } } }
namespace MizzeySite\Orders { final class RefundReference { public static function of($refund): array { return ['reference' => 'RF-' . $refund->get_id()]; } } }
namespace {
if (! defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }
require $argv[1] . '/src/Orders/StatusModel.php';
require $argv[1] . '/src/Shipping/Carrier.php';
require $argv[1] . '/src/Shipping/BostaCarrier.php';
require $argv[1] . '/src/Emails/LanguageWords.php';
require $argv[1] . '/src/Emails/SafeSend.php';
require $argv[1] . '/src/Emails/OrderLanguage.php';
require $argv[1] . '/src/Emails/SavedSubject.php';
require $argv[1] . '/src/Emails/OrderSubjects.php';
require $argv[1] . '/src/Reviews/ReviewInvitationEmail.php';
require $argv[1] . '/src/Reviews/ReviewInvitation.php';
require $argv[1] . '/src/Emails/OrderUpdates.php';
$invite = new \MizzeySite\Reviews\ReviewInvitationEmail();
$invite->placeholders['{order_number}'] = 'MZ-77';
WC()->m->emails['MizzeySite_Review_Invitation'] = $invite;
$order = new WC_Order();
$order->items = [new WC_Order_Item_Product(5)];
$completed = new WC_Email();
$completed->id = 'customer_completed_order';
$completed->object = $order;
$U = '\MizzeySite\Emails\OrderUpdates';
function mz_refund_subject($order, bool $part): string {
    \MizzeySite\Emails\OrderSubjects::register();
    $email = new WC_Email(); $email->id = 'customer_refunded_order'; $email->partial_refund = $part;
    return $GLOBALS['mz']['added']['woocommerce_email_subject_customer_refunded_order']('WooCommerce default', $order, $email);
}
$SENT = \MizzeySite\Reviews\ReviewInvitation::SENT;
$DONE = \MizzeySite\Emails\OrderUpdates::DELIVERED_SENT;
$marks = fn () => [$order->get_meta($SENT) !== '', $order->get_meta($DONE) !== '', $GLOBALS['mz']['saves'], $GLOBALS['mz']['meta_saves']];
%s
}"""


def hook(scenario: str) -> object:
    """A hook of the Delivered email run by the PHP command line against a stubbed order, mailer and WordPress."""
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", HOOKS.replace("%s", scenario), str(SITE)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.strip():
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class DeliveredHooks(unittest.TestCase):
    """The hooks around the Delivered email, at hook level: what is marked, when, and what the send decides."""

    def test_item1_drawing_the_review_block_marks_nothing_and_saves_nothing(self) -> None:
        links, marks = hook("echo json_encode([count($U::reviews($order)), $marks()]);")
        self.assertEqual(links, 1)
        self.assertEqual(marks, [False, False, 0, 0])

    def test_item1_the_marks_are_set_only_once_the_email_was_sent(self) -> None:
        before, after = hook("$U::reviews($order); $U::delivered(false, 'customer_completed_order', $completed); $a = $marks();"
                             " $U::reviews($order); $U::delivered(true, 'customer_completed_order', $completed); echo json_encode([$a, $marks()]);")
        self.assertEqual(before, [False, False, 0, 0])
        self.assertEqual(after, [True, True, 0, 1])

    def test_item1_the_invitation_path_marks_the_same_way(self) -> None:
        marks = hook("$invite->object = $order; $U::reviews($order); $U::delivered(true, 'mizzey_review_invitation', $invite); echo json_encode($marks());")
        self.assertEqual(marks, [True, True, 0, 1])

    def test_item2_an_opted_out_customer_gets_delivered_without_the_invited_mark(self) -> None:
        links, marks = hook("$GLOBALS['mz']['filters']['mizzey_review_invitation_allowed'] = fn () => false;"
                            " $l = $U::reviews($order); $U::delivered(true, 'customer_completed_order', $completed); echo json_encode([$l, $marks()]);")
        self.assertEqual(links, [])
        self.assertEqual(marks, [False, True, 0, 1])

    def test_item4_no_review_block_while_the_review_invitation_email_is_off(self) -> None:
        self.assertEqual(hook("$invite->enabled = 'no'; echo json_encode($U::reviews($order));"), [])

    def test_item2_the_completed_email_of_a_status_change_goes_once_and_a_resend_always(self) -> None:
        first, again, resend = hook("$GLOBALS['mz']['doing'] = ['woocommerce_order_status_completed_notification']; $a = $U::completedOnce(true, $order, $completed);"
                                    " $order->meta[$DONE] = '1766000000'; $b = $U::completedOnce(true, $order, $completed);"
                                    " $GLOBALS['mz']['doing'] = []; echo json_encode([$a, $b, $U::completedOnce(true, $order, $completed)]);")
        self.assertEqual([first, again, resend], [True, False, True])

    def test_item3_without_a_review_block_the_subject_is_the_delivered_subject(self) -> None:
        asked, plain = hook("$invite->object = $order; $a = $invite->get_subject();"
                            " $other = new WC_Order(); $other->id = 78; $other->items = []; $invite->object = $other; echo json_encode([$a, $invite->get_subject()]);")
        self.assertEqual(asked, "Order MZ-77 was delivered")
        self.assertEqual(plain, "Order MZ-77 was delivered")

    def test_item4_the_cash_path_sends_delivered_while_the_invitation_is_off(self) -> None:
        off, forced, sent = hook("$invite->enabled = 'no'; $a = $invite->trigger($order); $b = $invite->trigger($order, true); echo json_encode([$a, $b, $GLOBALS['mz']['sent']]);")
        self.assertIs(off, False)
        self.assertIs(forced, True)
        self.assertEqual(sent, ["Order MZ-77 was delivered"])

    def test_item4_completed_goes_by_the_invitation_only_while_it_is_on(self) -> None:
        self.assertIs(decide("invitationPathSends('completed', false, false)"), False)
        self.assertIs(decide("invitationPathSends('completed', false, true)"), True)
        self.assertIs(decide("invitationPathSends('cod-collected', true, false)"), True)

    def test_item4_the_day_printed_is_the_day_it_was_delivered_not_the_remittance_day(self) -> None:
        day = hook("$order->meta['_mizzey_status_entered_cod-collected'] = (string) gmmktime(10, 0, 0, 12, 1, 2026);"
                   " $order->meta['_mizzey_status_entered_completed'] = (string) gmmktime(10, 0, 0, 12, 9, 2026);"
                   " $order->items = []; echo json_encode($U::facts($order, 'delivered')['delivered_date']);")
        self.assertEqual(day, "2026-12-01")

    def test_item5_the_refund_woocommerce_passes_is_the_one_drawn(self) -> None:
        refunded, reference = hook("$older = new WC_Order_Refund(8, 300.0); $newer = new WC_Order_Refund(9, 500.0); $order->refunds = [$newer, $older];"
                                   " $f = $U::facts($order, 'refunded', true, true, $older); echo json_encode([$f['refunded'], $f['reference']]);")
        self.assertEqual(refunded, 300)
        self.assertEqual(reference, "RF-8")

    def test_item5_a_cash_order_refunded_before_collection_claims_no_net_paid(self) -> None:
        net = hook("$GLOBALS['mz']['payment'] = 'cod'; $order->refunds = [new WC_Order_Refund(8, 1000.0)]; echo json_encode($U::facts($order, 'refunded', false)['net']);")
        self.assertIsNone(net)
        collected = hook("$GLOBALS['mz']['payment'] = 'cod'; $order->meta['_mizzey_status_entered_cod-collected'] = '1766000000';"
                         " $order->refunds = [new WC_Order_Refund(8, 400.0)]; echo json_encode($U::facts($order, 'refunded', true)['net']);")
        self.assertEqual(collected, 600)

    def test_ruling_the_facts_mark_a_cash_order_unpaid_until_collected(self) -> None:
        unpaid = hook("$GLOBALS['mz']['payment'] = 'cod'; $order->refunds = [new WC_Order_Refund(8, 400.0)]; $f = $U::facts($order, 'refunded', true);"
                      " echo json_encode([$f['unpaid'], $f['owed']]);")
        self.assertEqual(unpaid, [True, 600])
        collected = hook("$GLOBALS['mz']['payment'] = 'cod'; $order->meta['_mizzey_status_entered_cod-collected'] = '1766000000';"
                         " $order->refunds = [new WC_Order_Refund(8, 400.0)]; echo json_encode($U::facts($order, 'refunded', true)['unpaid']);")
        self.assertIs(collected, False)

    def test_ruling_the_subject_of_an_unpaid_cash_order_says_cancelled_or_updated_not_refunded(self) -> None:
        full = hook("$order->method = 'cod'; $order->refunds = [new WC_Order_Refund(8, 1000.0)];"
                    " echo json_encode(mz_refund_subject($order, false));")
        self.assertEqual(full, "Order MZ-77 is cancelled")
        part = hook("$order->method = 'cod'; $order->refunds = [new WC_Order_Refund(8, 400.0)];"
                    " echo json_encode(mz_refund_subject($order, true));")
        self.assertEqual(part, "Order MZ-77 was updated")
        paid = hook("$order->refunds = [new WC_Order_Refund(8, 400.0)];"
                    " echo json_encode(mz_refund_subject($order, false));")
        self.assertEqual(paid, "Order MZ-77 has been refunded")

    def test_item1_once_collected_refunds_dated_before_it_are_taken_off_and_left_out_of_the_refunded_total(self) -> None:
        f = hook("$GLOBALS['mz']['payment'] = 'cod'; $order->meta['_mizzey_status_entered_cod-collected'] = '1766000000';"
                 " $order->refunds = [new WC_Order_Refund(9, 200.0, 1766500000), new WC_Order_Refund(8, 300.0, 1765000000)];"
                 " $f = $U::facts($order, 'refunded', false); echo json_encode([$f['unpaid'], $f['refunded'], $f['net'], array_map(fn ($r) => !empty($r['taken']), $f['refunds'])]);")
        self.assertEqual(f, [False, 200, 500, [True, False]])
        paid = hook("$order->meta['_mizzey_status_entered_completed'] = '1766000000';"
                    " $order->refunds = [new WC_Order_Refund(9, 200.0, 1766500000), new WC_Order_Refund(8, 300.0, 1765000000)];"
                    " $f = $U::facts($order, 'refunded', false); echo json_encode([$f['refunded'], array_map(fn ($r) => !empty($r['taken']), $f['refunds'])]);")
        self.assertEqual(paid, [500, [False, False]])

    def test_item7_a_bosta_delivered_cash_order_counts_as_collected(self) -> None:
        f = hook("$GLOBALS['mz']['payment'] = 'cod'; $order->meta['bosta_delivery_date'] = 'Sunday, 02/11/2025 03:45pm';"
                 " $order->refunds = [new WC_Order_Refund(8, 400.0)]; $f = $U::facts($order, 'refunded', true); echo json_encode([$f['unpaid'], $f['net']]);")
        self.assertEqual(f, [False, 600])
        subject = hook("$order->method = 'cod'; $order->meta['bosta_delivery_date'] = 'Sunday, 02/11/2025 03:45pm'; $order->refunds = [new WC_Order_Refund(8, 400.0)];"
                       " echo json_encode(mz_refund_subject($order, true));")
        self.assertEqual(subject, "Part of order MZ-77 has been refunded")

    def test_item5_another_way_to_pay_is_counted_for_this_order_pay_page(self) -> None:
        self.assertIs(hook("$GLOBALS['mz']['another'] = ['paytabs_all' => false]; echo json_encode($U::facts($order, 'failed')['other_ways']);"), False)
        self.assertIs(hook("$GLOBALS['mz']['another'] = ['paytabs_all' => true]; echo json_encode($U::facts($order, 'failed')['other_ways']);"), True)

    def test_item5_the_tracking_link_is_https_only(self) -> None:
        plain_http = hook("$GLOBALS['mz']['shipment'] = ['carrier' => 'Bosta', 'tracking' => '1', 'url' => 'http://bosta.test/t/1']; echo json_encode($U::facts($order, 'shipped')['carrier_url']);")
        self.assertEqual(plain_http, "")
        script = hook("$GLOBALS['mz']['shipment'] = ['carrier' => 'Bosta', 'tracking' => '1', 'url' => 'javascript:alert(1)']; echo json_encode($U::facts($order, 'shipped')['carrier_url']);")
        self.assertEqual(script, "")
        good = hook("$GLOBALS['mz']['shipment'] = ['carrier' => 'Bosta', 'tracking' => '1', 'url' => 'https://bosta.test/t/1']; echo json_encode($U::facts($order, 'shipped')['carrier_url']);")
        self.assertEqual(good, "https://bosta.test/t/1")


class SliceTwoFixes(unittest.TestCase):
    def test_item5_without_a_pay_page_the_failed_email_drops_the_minute_lead(self) -> None:
        html, plain = render("failed", pay="", other_ways=False)
        self.assertNotIn("takes a minute", text(html) + plain)

    def test_item5_a_carrier_without_tracking_is_printed_in_the_html_too(self) -> None:
        html, plain = render("shipped", carrier="Bosta", tracking="", carrier_url="")
        self.assertIn("Carrier Bosta", text(html))
        self.assertIn("Carrier: Bosta", plain)
        self.assertNotIn("Tracking number", text(html) + plain)
        self.assertIn("We will email you the tracking details", text(html))

    def test_item5_tracking_without_a_carrier_is_not_promised(self) -> None:
        html, plain = render("shipped", carrier="", tracking="48213907", carrier_url="https://bosta.co/t/48213907")
        self.assertNotIn("Tracking number", text(html) + plain)
        self.assertNotIn("Track shipment", text(html) + plain)

    def test_item5_no_net_paid_row_when_nothing_was_paid(self) -> None:
        html, plain = render("refunded", partial=False, refunded=10540, refunds=[{"date": "2 December 2026", "amount": 10540}], net=None, reference="")
        self.assertNotIn("Net paid", text(html) + plain)

    def test_item7_the_arabic_refund_icon_is_mirrored(self) -> None:
        facts = {"partial": False, "refunded": 10540, "refunds": [{"date": "2 December 2026", "amount": 10540}], "net": 0, "reference": ""}
        self.assertIn("status-refunded-rtl.png", render("refunded", "ar", **facts)[0])
        self.assertNotIn("status-refunded-rtl.png", render("refunded", "en", **facts)[0])
        mirrored = SITE / "assets" / "email" / "status-refunded-rtl.png"
        self.assertTrue(mirrored.is_file())
        try:
            from PIL import Image, ImageChops, ImageOps
        except ImportError:
            return
        with Image.open(SITE / "assets" / "email" / "status-refunded.png") as left, Image.open(mirrored) as right:
            self.assertIsNone(ImageChops.difference(ImageOps.mirror(left.convert("RGBA")), right.convert("RGBA")).getbbox())

    def test_item9a_the_authenticity_shield_is_solid_royal_indigo_and_its_dark_twin_solid_indigo_200(self) -> None:
        """Coordinator ruling (a): the footer shield is filled and drawn in Royal Indigo with a white tick; in dark mode
        it is Indigo 200 (#AEBCF0) with the dark card's #1B2444 tick, as Emails-Main's dark frame draws it."""
        try:
            from PIL import Image
        except ImportError:
            self.skipTest("Pillow is not installed")
        for name, shield, tick in (("promise-authentic.png", (38, 59, 115), (255, 255, 255)), ("promise-authentic-dark.png", (174, 188, 240), (27, 36, 68))):
            with Image.open(SITE / "assets" / "email" / name) as image:
                solid = [p[:3] for p in image.convert("RGBA").get_flattened_data() if p[3] == 255]
            near = lambda colour, p: max(abs(a - b) for a, b in zip(colour, p)) <= 3
            others = [p for p in solid if not near(shield, p) and not near(tick, p)]
            self.assertLessEqual(len(others), len(solid) // 10, f"{name}: only the shield and its tick (and the edge between them), solid ({others[:4]})")
            self.assertGreater(sum(near(tick, p) for p in solid), 20, f"{name}: the tick shows")

    def test_item10_long_values_break_instead_of_widening_the_email(self) -> None:
        html, _ = render("refunded", partial=False, refunded=10540, refunds=[{"date": "2 December 2026", "amount": 10540}], net=0, reference="RF-" + "7" * 60)
        cell = re.search(r'<td[^>]*><span dir="ltr" style="([^"]*)">RF-7{60}', html)
        self.assertIsNotNone(cell)
        self.assertIn("word-break:break-all", cell.group(1))
        html, _ = render("shipped", carrier="Bosta", tracking="9" * 60, carrier_url="")
        cell = re.search(r'<td[^>]*><span dir="ltr" style="([^"]*)">9{60}', html)
        self.assertIsNotNone(cell)
        self.assertIn("word-break:break-all", cell.group(1))


class EveryUpdate(unittest.TestCase):
    CASES = {
        "failed": {"pay": PAY, "other_ways": True},
        "on-hold": {"payment": "waiting", "method_title": "Card"},
        "shipped": SHIPMENT,
        "tracking": SHIPMENT,
        "delivered": {"delivered_date": "27 November 2026", "reviews": REVIEWS},
        "refunded": {"partial": False, "refunded": 10540, "refunds": [{"date": "2 December 2026", "amount": 10540}], "net": 0, "reference": ""},
    }

    def test_fr006_no_stock_figure_no_em_dash_no_emoji_no_svg_and_a_plain_part(self) -> None:
        for kind, facts in self.CASES.items():
            for language in ("en", "ar"):
                with self.subTest(kind=kind, language=language):
                    html, plain = render(kind, language, **facts)
                    for out in (html, plain):
                        self.assertNotIn("\u2014", out)
                        self.assertNotRegex(out, r"[\U0001F300-\U0001FAFF\u2600-\u27BF]")
                        self.assertNotRegex(out.lower(), r"in stock|left in stock|stock")
                    self.assertNotIn("<svg", html)
                    self.assertTrue(plain.strip())
                    self.assertNotIn("<", plain.replace("<http", ""))
                    self.assertEqual('dir="rtl"' in html, language == "ar")

    def test_edge_no_first_name_gives_a_whole_sentence(self) -> None:
        self.assertIn("We hope you enjoy it.", text(render("delivered", first_name="", **self.CASES["delivered"])[0]))
        self.assertIn("We have handed your order to the carrier.", text(render("shipped", first_name="", **SHIPMENT)[0]))
        self.assertIn("We have refunded EGP 10,540 for your order.", text(render("refunded", first_name="", **self.CASES["refunded"])[0]))



class PreviewLine(unittest.TestCase):
    """Slice 5 fix round: each board's inbox preview line, hidden at the top of the body; none where no board draws one."""

    def test_fr002_each_update_carries_its_board_preview_line(self) -> None:
        from tools.tests.test_account_letters import preview
        refund = {"partial": False, "refunded": 10540, "refunds": [{"date": "2 December 2026", "amount": 10540}], "net": 0, "reference": "RF-1"}
        for kind, changes, en, ar in (
            ("on-hold", {}, "We are confirming your payment.", "نؤكد الدفع الآن."),
            ("shipped", SHIPMENT, "Your order is on its way.", "طلبك في الطريق إليك."),
            ("tracking", SHIPMENT, "Here is your tracking number.", "إليك رقم التتبّع."),
            ("delivered", {"delivered_date": "27 November 2026", "reviews": REVIEWS, "payment": "cod"}, "Tell us what you think of it.", "يسعدنا أن نعرف رأيك."),
            ("delivered", {"delivered_date": "27 November 2026", "reviews": [], "payment": "cod"}, None, None),
            ("refunded", refund, "The refund is recorded on your order.", "الاسترداد مسجّل على الطلب."),
            ("failed", {"pay": PAY, "other_ways": False}, None, None),
            ("refunded", {**refund, "payment": "cod", "unpaid": True, "net": None}, None, None),
        ):
            self.assertEqual(en, preview(render(kind, **changes)[0]), kind)
            self.assertEqual(ar, preview(render(kind, "ar", **changes)[0]), kind)


if __name__ == "__main__":
    unittest.main()


class LoadsWithTheSite(unittest.TestCase):
    """OrderUpdates is loaded with the plugin, before WooCommerce: it must name the store's own emails by id, not by
    their classes' constants, which would load those classes (they extend WC_Email) too early (site fatal, t58)."""

    def test_the_ids_match_the_email_classes_without_naming_them(self) -> None:
        updates = (SITE / "src/Emails/OrderUpdates.php").read_text(encoding="utf-8")
        code = re.sub(r"/\*.*?\*/", "", updates, flags=re.S)
        # A constant is read when the class is loaded or a constant expression is first used; a static call at send
        # time is fine, WooCommerce has loaded its emails by then.
        self.assertNotRegex(code, r"(ShippedEmail|ReviewInvitationEmail)::[A-Z][A-Z0-9_]*\b(?!\s*\()")
        for name, path in (("SHIPPED", "src/Emails/ShippedEmail.php"), ("REVIEW", "src/Reviews/ReviewInvitationEmail.php")):
            own = re.search(r"const %s = '([^']+)'" % name, updates).group(1)
            theirs = re.search(r"const ID = '([^']+)'", (SITE / path).read_text(encoding="utf-8")).group(1)
            self.assertEqual(theirs, own, name)

