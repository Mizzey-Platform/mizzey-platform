"""The note staff write and the Order details email (specs/077-emails-invoice-as-drawn, slice 6: S6-2, S6-3, A6-3 to A6-5).

WooCommerce's customer_note and customer_invoice emails, drawn by `MizzeySite\\Emails\\OrderUpdates` with
`MizzeySite\\Emails\\OrderNote` and `MizzeySite\\Emails\\OrderDetails` as board Email-Order-Other draws them. Drawn here by
the PHP command line on the harness of the order updates, with small stand-ins for WordPress's note cleaning; the real
cleaning runs in the integration scenario. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import re
import shutil
import subprocess
import unittest

from tools.tests.test_account_letters import preview
from tools.tests.test_order_update_emails import PAY, hook, hrefs, render, text

VIEW = "https://store.test/my-account/view-order/77/"
LINE = "We updated your delivery address as you asked."
LONG = (
    "Hello Mariam. One item in your order is packed in a new box, so it may look different from the picture. "
    "The product inside is the same.\n\nYou can read more on our <a href=\"https://store.test/help/\">help page</a>, "
    "or reply to this email and we will help. " + "We check every order before it leaves. " * 10
).strip()
ARABIC = "حدّثنا عنوان التوصيل كما طلبت."
# The words of the four phrases an Arabic note carried before (A6-3).
REPORTED = ("Pay in cash when your order arrives", "Delivery", "District or neighbourhood", "Type of place")


def woocommerce_strips(plain: str) -> str:
    """The plain part as WooCommerce sends it: tags out as WordPress takes them out, then its table of entities (WC_Email::handle_multipart)."""
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    code = (r"$t = strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', stream_get_contents(STDIN)));"
            r"echo preg_replace(['/&gt;/i', '/&lt;/i', '/&#38;/i', '/&amp;/i', '/&[^&\s;]+;/i'], ['>', '<', '&', '&', ''], $t);")
    return subprocess.run([php, "-r", code], input=plain, capture_output=True, text=True, encoding="utf-8", check=True).stdout


def latin(html: str) -> list[str]:
    """Runs of Latin letters outside a left-to-right span, links' addresses and the note's own text."""
    html = re.sub(r"<(style|title)\b.*?</\1>", " ", html, flags=re.S)
    html = re.sub(r'<(\w+)[^>]*dir="ltr"[^>]*>.*?</\1>', " ", html, flags=re.S)
    return re.findall(r"[A-Za-z]{2,}", text(html))


class Note(unittest.TestCase):
    def test_s6_2_the_note_is_what_staff_wrote_and_nothing_else_of_the_order(self) -> None:
        html, plain = render("note", note=LINE)
        words = text(html)
        for part in ("A note about your order.", "Order MZ-10482", LINE, "View your order", "Need help"):
            self.assertIn(part, words)
        for part in ("Total", "Subtotal", "Payment", "Delivery address", "Peach Perfect", "Quantity", "22 November 2026", "Cash on delivery"):
            self.assertNotIn(part, words)
            self.assertNotIn(part, plain)
        self.assertIn("status-note.png", html)
        self.assertIn(VIEW, hrefs(html))
        for part in ("A note about your order.", "Order MZ-10482", LINE, "View your order:\n" + VIEW):
            self.assertIn(part, plain)

    def test_a6_4_links_are_kept_and_nothing_unsafe_is(self) -> None:
        html, plain = render("note", note='See <a href="https://store.test/help/" onclick="x()">help page</a> or https://store.test/faq/ <script>alert(1)</script><b>today</b>.')
        self.assertIn("https://store.test/help/", hrefs(html))
        self.assertIn("https://store.test/faq/", hrefs(html))
        for part in ("<script", "onclick"):
            self.assertNotIn(part, html)
        self.assertIn("help page: https://store.test/help/", plain)
        self.assertEqual(plain.count("https://store.test/faq/"), 1)
        self.assertNotIn("<", plain.split("View your order")[0])

    def test_a6_4_a_less_than_sign_never_cuts_the_plain_part(self) -> None:
        for language, end in (("en", "Need help"), ("ar", "مساعدة")):
            _, plain = render("note", language, note="It is 3 > 2, black & white, and weighs &lt;5 kg (a&lt;b).\n\nThe <b>rest</b> of it stays.")
            sent = woocommerce_strips(plain)
            for part in ("It is 3 > 2, black & white, and weighs <5 kg (a<b).", "The rest of it stays.", VIEW, end):
                self.assertIn(part, sent, language)

    def test_a6_4_a_long_note_keeps_its_paragraphs(self) -> None:
        html, plain = render("note", note=LONG)
        self.assertEqual(len(re.findall(r'<p class="mz-note ', html)), 2)
        self.assertIn("same.\n\nYou can read", plain)

    def test_a6_4_the_preview_is_the_first_words_cut_at_a_word(self) -> None:
        line = preview(render("note", note=LONG)[0])
        self.assertLessEqual(len(line), 90)
        self.assertTrue(text(LONG).startswith(line))
        self.assertEqual(LONG[len(line)], " ")
        self.assertEqual(preview(render("note", note=LINE)[0]), LINE)
        self.assertEqual(preview(render("note", note="We <b>moved</b>\n\nyour   order.")[0]), "We moved your order.")

    def test_s6_2_a_guest_has_no_view_link_and_an_empty_note_no_panel(self) -> None:
        html, plain = render("note", note="", view="")
        self.assertNotIn("View your order", text(html) + plain)
        self.assertNotIn("mz-note", html.split("</style>")[-1])

    def test_a6_3_an_arabic_note_holds_no_english(self) -> None:
        html, plain = render("note", "ar", note=ARABIC)
        words = text(html)
        for part in ("ملاحظة بخصوص الطلب.", "طلب MZ-10482", ARABIC, "عرض الطلب"):
            self.assertIn(part, words.replace("  ", " "))
        for part in REPORTED:
            self.assertNotIn(part, words + plain)
        self.assertEqual(latin(html), [])
        self.assertIn("status-note-rtl.png", html)


class Details(unittest.TestCase):
    def test_a6_5_an_order_that_needs_nothing_shows_view_your_order(self) -> None:
        html, plain = render("details", pay="")
        words = text(html)
        for part in ("Your order details.", "Here are the details of your order placed on 22 November 2026.", "Order MZ-10482", "Peach Perfect Creatine Monohydrate Powder",
                     "Total EGP 10,540", "Delivery address Mariam Hassan", "Payment Cash on delivery Pay EGP 10,540 when it arrives", "View your order"):
            self.assertIn(part, words)
        self.assertNotIn("Pay for this order", words + plain)
        self.assertNotIn("Standard delivery", words)
        self.assertEqual(words.count("22 November 2026"), 1)
        self.assertIn("status-details.png", html)
        self.assertEqual(preview(html), "Here are the details of your order.")
        for part in ("Here are the details of your order placed on 22 November 2026.", "Total: EGP 10,540", "Delivery address", "+20 100 000 0000", "Pay EGP 10,540 when it arrives", "View your order:\n" + VIEW):
            self.assertIn(part, plain)

    def test_a6_5_an_order_to_be_paid_opens_its_own_pay_page(self) -> None:
        html, plain = render("details", pay=PAY, payment="unpaid")
        words = text(html)
        for part in ("An order has been created for you. You can pay for it when you are ready.", "Payment Not paid yet", "Pay for this order"):
            self.assertIn(part, words)
            self.assertIn(part.replace("Payment ", ""), plain)
        for part in ("22 November 2026", "View your order", "Cash on delivery"):
            self.assertNotIn(part, words + plain)
        self.assertIn(PAY, hrefs(html))
        self.assertIn("Pay for this order:\n" + PAY, plain)
        self.assertEqual(len(re.findall(r'class="mz-btn', html)), 1)

    def test_s6_3_an_order_without_a_date_says_no_date(self) -> None:
        self.assertIn("Here are the details of your order.", text(render("details", pay="", date="")[0]).split("Order MZ")[0])

    def test_a6_5_in_arabic(self) -> None:
        html, _ = render("details", "ar", pay="")
        words = text(html)
        for part in ("تفاصيل الطلب.", "إليك تفاصيل الطلب المسجّل بتاريخ", "عرض الطلب", "الدفع عند الاستلام"):
            self.assertIn(part, words)
        html, _ = render("details", "ar", pay=PAY, payment="unpaid")
        words = text(html)
        for part in ("تم إنشاء طلب باسمك. ويمكن دفع قيمته في الوقت المناسب لك.", "لم يُدفع بعد", "دفع قيمة الطلب"):
            self.assertIn(part, words)


def said(scenario: str, method: str = "cod") -> dict:
    """What the Order details email is told about an order's payment, read from the order itself."""
    return hook(f"$order->pay = false; $order->method = '{method}'; $GLOBALS['mz']['payment'] = '{method}'; {scenario}"
                " $f = $U::facts($order, 'details'); echo json_encode($f + ['method_title' => '']);")


ROWS = {"unpaid": False, "partial": False, "refunds": [{"date": "2 December 2026", "amount": 10540}], "refunded": 10540, "owed": 0, "net": 0, "reference": "RF-8"}


class DetailsPayment(unittest.TestCase):
    """What Order details says of the payment once the order is delivered, cancelled or refunded (review finding A2)."""

    def test_a6_5_cash_already_collected_reads_as_delivered_says_it(self) -> None:
        for meta in ("$order->meta['_mizzey_status_entered_cod-collected'] = '1766000000';", "$order->meta['bosta_delivery_date'] = 'Sunday, 02/11/2025 03:45pm';"):
            f = said(meta)
            self.assertEqual((f["payment"], f["method_title"], f["pay"]), ("other", "Cash on delivery, paid", ""), meta)
        self.assertEqual(said("$order->status = 'processing';")["payment"], "cod")

    def test_a6_5_a_cancelled_order_or_one_with_nothing_left_to_pay_names_the_method_only(self) -> None:
        for order in ("$order->status = 'cancelled';", "$order->status = 'refunded';", "$order->status = 'processing'; $order->refunds = [new WC_Order_Refund(8, 1000.0)];",
                      "$order->status = 'cancelled'; $order->pay = true;", "$order->status = 'pending'; $order->pay = true; $order->refunds = [new WC_Order_Refund(8, 1000.0)];"):
            f = said(order)
            self.assertEqual((f["payment"], f["pay"]), ("other", ""), order)
        self.assertEqual(said("$order->status = 'cancelled';", "waiting")["payment"], "other")
        self.assertEqual(said("$order->status = 'cancelled';", "paid")["payment"], "paid", "money that was paid and not returned is still told")

    def test_a6_5_a_card_order_refunded_in_full_does_not_read_as_paid(self) -> None:
        f = said("$order->status = 'refunded'; $order->refunds = [new WC_Order_Refund(8, 1000.0, 1766500000)];", "paid")
        self.assertEqual((f["payment"], f["net"], [r["amount"] for r in f["refunds"]]), ("other", 0, [1000]))
        for language, words, row in (("en", ("Refund, 2 December 2026", "Net paid", "Refund reference", "Payment Card"), "paid on the secure payment page"),
                                     ("ar", ("RF-8", "البطاقة"), "صفحة الدفع الآمنة")):
            html, plain = render("details", language, pay="", payment="other", method_title="Card" if language == "en" else "البطاقة", **ROWS)
            for part in words:
                self.assertIn(part, text(html))
                self.assertIn(part.replace("Payment ", ""), plain)
            self.assertNotIn(row, text(html) + plain)
            self.assertNotIn(PAY, html + plain)

    def test_a6_5_an_amount_taken_off_an_unpaid_card_order_claims_nothing_was_paid(self) -> None:
        self.assertIsNone(said("$order->status = 'on-hold'; $order->refunds = [new WC_Order_Refund(8, 400.0, 1766500000)];", "waiting")["net"])

    def test_a6_5_cash_lowered_before_delivery_asks_for_what_is_left(self) -> None:
        f = said("$order->status = 'processing'; $order->refunds = [new WC_Order_Refund(8, 400.0, 1766500000)];")
        self.assertEqual((f["payment"], f["unpaid"], f["owed"]), ("cod", True, 600))
        html, plain = render("details", pay="", **{**ROWS, "unpaid": True, "partial": True, "net": None, "owed": 9600, "refunds": [{"date": "2 December 2026", "amount": 940}]})
        for part in ("Taken off, 2 December 2026", "To pay on delivery", "Pay EGP 9,600 when it arrives"):
            self.assertIn(part, text(html))
            self.assertIn(part, plain)
        self.assertNotIn("Pay EGP 10,540", text(html) + plain)

    def test_m1_cash_lowered_and_then_cancelled_asks_for_nothing(self) -> None:
        for status in ("cancelled", "refunded"):
            f = said(f"$order->status = '{status}'; $order->refunds = [new WC_Order_Refund(8, 400.0, 1766500000)];")
            self.assertEqual((f["payment"], f["unpaid"], f["owed"], f["net"], f["pay"]), ("other", True, None, None, ""), status)
        facts = {**ROWS, "unpaid": True, "partial": True, "net": None, "owed": None, "payment": "other", "refunds": [{"date": "2 December 2026", "amount": 940}]}
        for language, method, taken, asks in (("en", "Cash on delivery", "Taken off, 2 December 2026", ("To pay on delivery", "when it arrives", "9,600")),
                                              ("ar", "الدفع عند الاستلام", "2 December 2026", ("المطلوب عند الاستلام", "9,600"))):
            html, plain = render("details", language, pay="", **{**facts, "method_title": method})
            for part, words in (("html", text(html)), ("plain", plain)):
                with self.subTest(language=language, part=part):
                    self.assertIn(taken, words)
                    self.assertIn(method, words)
                    self.assertIn("940", words)
                    for ask in asks:
                        self.assertNotIn(ask, words)


if __name__ == "__main__":
    unittest.main()
