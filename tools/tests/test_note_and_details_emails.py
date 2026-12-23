"""The note staff write and the Order details email (specs/077-emails-invoice-as-drawn, slice 6: S6-2, S6-3, A6-3 to A6-5).

WooCommerce's customer_note and customer_invoice emails, drawn by `MizzeySite\\Emails\\OrderUpdates` with
`MizzeySite\\Emails\\OrderNote` and `MizzeySite\\Emails\\OrderDetails` as board Email-Order-Other draws them. Drawn here by
the PHP command line on the harness of the order updates, with small stand-ins for WordPress's note cleaning; the real
cleaning runs in the integration scenario. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import re
import unittest

from tools.tests.test_account_letters import preview
from tools.tests.test_order_update_emails import PAY, hrefs, render, text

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


if __name__ == "__main__":
    unittest.main()
