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

UPDATES = RUN.replace(
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';",
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';\nrequire $argv[1] . '/src/Emails/OrderUpdates.php';",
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
        self.assertIn("Try again: " + PAY, plain)
        self.assertIn("status-failed.png", html)
        self.assertIn("background:#fbe9ed", html.replace(" ", "").lower())

    def test_ac3_choose_another_way_only_when_another_method_is_offered(self) -> None:
        html, plain = render("failed", pay=PAY, other_ways=True)
        words = text(html)
        self.assertIn("2. Or choose another way to pay.", words)
        self.assertIn("Choose another way to pay", words)
        self.assertEqual(sorted(set(h for h in hrefs(html) if "order-pay" in h)), [PAY])
        self.assertIn("Choose another way to pay: " + PAY, plain)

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
        for part in ("Carrier: Bosta", "Tracking number: 48213907", "Track shipment: " + SHIPMENT["carrier_url"]):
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

    def test_fr005_shipped_in_arabic(self) -> None:
        html, _ = render("shipped", "ar", **SHIPMENT)
        words = text(html)
        for part in ("طلبك في الطريق إليك.", "مريم، تم تسليم طلبك إلى شركة الشحن. ويمكن متابعته برقم التتبّع أدناه.", "شركة الشحن", "رقم التتبّع",
                     "تتبّع الشحنة", "يفتح صفحة شركة الشحن.", "عرض الطلب", "طلب "):
            self.assertIn(part, words)
        self.assertIn('<span dir="ltr">48213907</span>', html)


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
            self.assertIn(review["name"] + ": " + review["url"], plain)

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


if __name__ == "__main__":
    unittest.main()
