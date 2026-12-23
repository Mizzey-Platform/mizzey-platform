"""The staff emails, in the one staff layout (specs/077-emails-invoice-as-drawn, slice 6b; NOTF-05, NOTF-13).

`MizzeySite\\Emails\\StaffWords` says what each notice says, `StaffMail` draws and sends it, and `StaffNotices` puts it in
place of WordPress's and WooCommerce's own. The facts drawn here are the ones the list of emails gives
(mizzey-site/tests/email-inventory.json); the words are board Email-Staff's. PHP runs with WordPress stubbed.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from html import unescape

from tools.tests.test_email_inventory import DRAW, SITE, drawn, in_language, inventory, shown

# Email => language => tag, heading, text, button: the board's words.
WORDS = {
    "New order": {
        "en": ("New order", "Order 412292, EGP 9,235",
               "Mariam Hassan ordered 4 items. Payment: cash on delivery.", "Open the order"),
        "ar": ("طلب جديد", "الطلب 412292 بقيمة 9,235 ج.م",
               "طلبت مريم حسن 4 منتجات. طريقة الدفع: الدفع عند الاستلام.", "فتح الطلب"),
    },
    "Order cancelled": {
        "en": ("Order cancelled", "Order 412292 was cancelled",
               "This order from Mariam Hassan, EGP 9,235, was cancelled. Do not pack or ship it.", "Open the order"),
        "ar": ("طلب ملغي", "تم إلغاء الطلب 412292",
               "تم إلغاء هذا الطلب من مريم حسن بقيمة 9,235 ج.م. يُرجى عدم تجهيزه أو شحنه.", "فتح الطلب"),
    },
    "Order payment failed": {
        "en": ("Payment failed", "Payment failed for order 412298",
               "The card payment of EGP 9,235 from Mariam Hassan did not go through. Do not pack or ship the order until it is paid.", "Open the order"),
        "ar": ("فشل الدفع", "فشل الدفع للطلب 412298",
               "لم تتم عملية الدفع بالبطاقة بقيمة 9,235 ج.م من مريم حسن. يُرجى عدم تجهيز الطلب أو شحنه قبل إتمام الدفع.", "فتح الطلب"),
    },
    "A payment method was switched on": {
        "en": ("Payments", "Cash on delivery was switched on",
               "Shoppers can now choose it at checkout. If nobody on the team did this, switch it off and change the admin passwords.", "Open payment settings"),
        "ar": ("الدفع", "تم تفعيل الدفع عند الاستلام",
               "أصبحت متاحة للعملاء عند إتمام الطلب. إذا لم يقم أحد من الفريق بذلك، يُرجى إيقافها وتغيير كلمات مرور حسابات الإدارة.", "فتح إعدادات الدفع"),
    },
    "Low stock": {
        "en": ("Low stock", "24 left: Amber Shores Hair Perfume, 50 ml",
               "This product has reached its low stock level.", "Open the product"),
        "ar": ("مخزون منخفض", "المتبقي 24: عطر الشعر أمبر شورز، 50 مل",
               "وصل هذا المنتج إلى حد المخزون المنخفض.", "فتح المنتج"),
    },
    "Out of stock": {
        "en": ("Out of stock", "Out of stock: Amber Shores Hair Perfume, 50 ml",
               "Shoppers cannot order it until new stock is recorded.", "Open the product"),
        "ar": ("نفد المخزون", "نفد المخزون: عطر الشعر أمبر شورز، 50 مل",
               "لا يمكن للعملاء طلبه حتى يُسجَّل مخزون جديد.", "فتح المنتج"),
    },
    "Product on backorder": {
        "en": ("Backorder", "2 on backorder: Amber Shores Hair Perfume, 50 ml",
               "Order 412292 includes 2 that are not in stock yet. Ship them when the stock arrives.", "Open the product"),
        "ar": ("طلب مسبق", "طلب مسبق بكمية 2: عطر الشعر أمبر شورز، 50 مل",
               "يتضمن الطلب 412292 كمية 2 غير متوفرة في المخزون حاليًا. تُشحن عند وصول المخزون.", "فتح المنتج"),
    },
    "A review waits for approval": {
        "en": ("Review", "A review is waiting for approval",
               "Mariam reviewed Amber Shores Hair Perfume, 50 ml. It does not show in the store until it is approved.", "Open the waiting reviews"),
        "ar": ("تقييم", "تقييم بانتظار الموافقة",
               "كتبت مريم تقييمًا للمنتج «عطر الشعر أمبر شورز، 50 مل». لن يظهر في المتجر قبل الموافقة عليه.", "فتح التقييمات المنتظرة"),
    },
    "ERP: stock changes waiting": {
        "en": ("ERP", "14 stock changes are waiting to reach the ERP",
               "The oldest was made on 23 December 2026 at 10:49. The store keeps selling and sends them as soon as the ERP answers.", "Open the ERP settings"),
        "ar": ("نظام ERP", "تغييرات مخزون بانتظار الوصول إلى نظام ERP: 14",
               "أقدمها بتاريخ 23 ديسمبر 2026، 10:49. يستمر المتجر في البيع ويرسلها فور استجابة نظام ERP.", "فتح إعدادات ERP"),
    },
    "ERP: stock changes refused": {
        "en": ("ERP", "The ERP refused 3 stock changes",
               "They are kept aside. Check them, then choose Retry parked or Discard on the ERP settings screen.", "Open the ERP settings"),
        "ar": ("نظام ERP", "تغييرات مخزون رفضها نظام ERP: 3",
               "تم حفظها جانبًا. يُرجى مراجعتها ثم اختيار «إعادة إرسال المحفوظة» أو «تجاهل» من شاشة إعدادات ERP.", "فتح إعدادات ERP"),
    },
    "ERP: working again": {
        "en": ("ERP", "Stock changes are reaching the ERP again",
               "Every waiting stock change has reached the ERP. Nothing is waiting now.", "Open the ERP settings"),
        "ar": ("نظام ERP", "تغييرات المخزون تصل إلى نظام ERP من جديد",
               "وصلت كل تغييرات المخزون المنتظرة إلى نظام ERP. لا يوجد شيء في الانتظار الآن.", "فتح إعدادات ERP"),
    },
    "ERP: nightly comparison found differences": {
        "en": ("ERP", "2 differences in the nightly stock comparison",
               "1,573 items were compared. Nothing was changed: the figures below are for the team to check.", "Open the ERP settings"),
        "ar": ("نظام ERP", "فروق في مقارنة المخزون الليلية: 2",
               "تمت مقارنة 1,573 منتجًا. لم يتغير شيء، والأرقام التالية للمراجعة فقط.", "فتح إعدادات ERP"),
    },
    "ERP: nightly comparison failed": {
        "en": ("ERP", "The nightly stock comparison could not be completed",
               "The ERP did not answer. Nothing was changed. The comparison runs again on 24 December 2026 at 03:00.", "Open the ERP settings"),
        "ar": ("نظام ERP", "تعذّر إكمال مقارنة المخزون الليلية",
               "لم يستجب نظام ERP. لم يتغير شيء. تُعاد المقارنة يوم 24 ديسمبر 2026 الساعة 03:00.", "فتح إعدادات ERP"),
    },
    "Security: many requests refused": {
        "en": ("Security", "100 or more requests refused in 10 minutes",
               "Limit: Sign-in. The store keeps refusing them while they go on. If this limit bursts again, the next alert comes an hour from now at the earliest.", "Open the store limits"),
        "ar": ("الأمان", "رفض 100 محاولة أو أكثر خلال 10 دقائق",
               "الحد: تسجيل الدخول. يستمر المتجر في رفضها ما دامت مستمرة. إذا تكرر تجاوز هذا الحد، يصل التنبيه التالي بعد ساعة على الأقل.", "فتح حدود المتجر"),
    },
    "Security: daily summary": {
        "en": ("Security", "51 requests refused in the last day",
               "From 22 December 2026, 12:19 to 23 December 2026, 12:19.", "Open the store limits"),
        "ar": ("الأمان", "المحاولات المرفوضة خلال آخر يوم: 51",
               "من 22 ديسمبر 2026، 12:19 إلى 23 ديسمبر 2026، 12:19.", "فتح حدود المتجر"),
    },
    "Email delivery test": {
        "en": ("Email", "Email is working",
               "This test was sent from the store's email settings. If you can read it, the store's emails are being delivered.", "Open email settings"),
        "ar": ("البريد", "البريد يعمل",
               "أُرسل هذا الاختبار من إعدادات البريد في المتجر. وصوله يعني أن رسائل المتجر تُسلَّم بنجاح.", "فتح إعدادات البريد"),
    },
    "A new account was made": {
        "en": ("Accounts", "A new account was made",
               "An account was added to the store. If nobody on the team expected it, open the user and check it.", "Open the user"),
        "ar": ("الحسابات", "تم إنشاء حساب جديد",
               "أُضيف حساب إلى المتجر. إذا لم يكن متوقعًا من الفريق، يُرجى فتح المستخدم ومراجعته.", "فتح المستخدم"),
    },
    "A customer confirmed a personal data request": {
        "en": ("Privacy", "A customer confirmed a personal data request",
               "The request is waiting for the team to complete it on the privacy requests screen.", "Open privacy requests"),
        "ar": ("الخصوصية", "أكّد أحد العملاء طلبًا يخص بياناته الشخصية",
               "الطلب بانتظار إتمامه من الفريق في شاشة طلبات الخصوصية.", "فتح طلبات الخصوصية"),
    },
    "A report export is ready": {
        "en": ("Reports", "Your Orders report is ready",
               "The export you asked for is ready to download.", "Download the report"),
        "ar": ("التقارير", "تقرير الطلبات جاهز",
               "التصدير المطلوب جاهز للتنزيل.", "تنزيل التقرير"),
    },
}

# Where the board's Arabic says what a woman did, the store cannot know: its words are neutral, as the board's own rule asks.
NEUTRAL = {
    "طلبت مريم حسن 4 منتجات. طريقة الدفع: الدفع عند الاستلام.": "طلب جديد من مريم حسن: 4 منتجات. طريقة الدفع: الدفع عند الاستلام.",
    "كتبت مريم تقييمًا للمنتج «عطر الشعر أمبر شورز، 50 مل».": "تقييم من مريم للمنتج «عطر الشعر أمبر شورز، 50 مل».",
    # The names on the ERP settings screen itself.
    "«تجاهل»": "«تجاهل (لا تُرسل)»",
    "Retry parked or Discard on": "Retry parked or Discard (never sent) on",
}
# Email => the facts, table labels and notes the board draws, in both languages.
LABELS = {
    "New order": (["Customer", "Payment", "Delivery", "Placed", "Item", "Qty", "Total", "Subtotal", "To collect: EGP 9,235", "SHOWCASE-B", "+20 100 000 0000", "Free"],
                  ["العميل", "الدفع", "التوصيل", "وقت الطلب", "المنتج", "الكمية", "الإجمالي", "المجموع الفرعي", "المبلغ المطلوب تحصيله: 9,235 ج.م", "SHOWCASE-B", "+20 100 000 0000", "مجاني"]),
    "Order payment failed": (["Card", "Not paid"], ["بطاقة", "لم يتم الدفع"]),
    "A payment method was switched on": (["Payment method", "Switched on", "23 December 2026, 10:49"], ["طريقة الدفع", "وقت التفعيل", "23 ديسمبر 2026، 10:49"]),
    "Low stock": (["SKU", "SHOWCASE-B", "In stock", "24"], ["رمز المنتج", "SHOWCASE-B", "المتوفر", "24"]),
    "Out of stock": (["SKU", "SHOWCASE-B"], ["رمز المنتج", "SHOWCASE-B"]),
    "Product on backorder": (["SKU", "Order", "412292", "On backorder"], ["رمز المنتج", "الطلب", "412292", "الكمية المطلوبة مسبقًا"]),
    "A review waits for approval": (["Arrived quickly and works as described.", "Mariam, 5 of 5 stars", "4 reviews are waiting in total."],
                                    ["وصل سريعًا ويعمل كما هو موصوف.", "مريم، 5 من 5 نجوم", "إجمالي التقييمات المنتظرة: 4"]),
    "ERP: nightly comparison found differences": (["Store", "Waiting", "MZ-1001", "MZ-1002", "3 store SKUs are not in the ERP, and 5 ERP SKUs are not in the store."],
                                                  ["المتجر", "بالانتظار", "MZ-1001", "MZ-1002", "رموز في المتجر غير موجودة في نظام ERP: 3. رموز في نظام ERP غير موجودة في المتجر: 5."]),
    "Security: daily summary": (["Limit", "Refused", "Most in an hour", "Turnstile check failed", "51", "33", "Sign-in lockouts", "Turnstile"],
                                ["الحد", "المرفوض", "الأعلى في ساعة", "فشل فحص Turnstile", "51", "33", "إيقاف تسجيل الدخول", "فحص Turnstile"]),
    "A new account was made": (["Username", "mariam.hassan", "Email", "mariam@example.com"], ["اسم المستخدم", "mariam.hassan", "البريد الإلكتروني", "mariam@example.com"]),
    "A customer confirmed a personal data request": (["Request", "Export personal data", "mariam@example.com"], ["الطلب", "تصدير البيانات الشخصية", "mariam@example.com"]),
}


def flat(text: str) -> str:
    """Words as a person reads them: marks that show nothing taken out, spaces one."""
    return re.sub(r"\s+", " ", re.sub("[\u200c\u200b\u2060]", "", text.replace("\u00a0", " "))).strip()


def staff() -> list[dict]:
    return [case for case in drawn() if case["id"].startswith("S")]

# The first column's heading: the plain part starts each row with the thing itself, so it is not said again there.
FIRST_COLUMN = ("Item", "المنتج", "Limit", "الحد")


class StaffEmails(unittest.TestCase):
    """A6-9: every staff email is its Email-Staff frame, in both languages, with a plain part holding the same."""

    def test_a6_9_every_notice_says_the_boards_words(self) -> None:
        self.assertEqual(sorted(WORDS), sorted({case["case"] for case in staff()}))
        for case in staff():
            tag, heading, words, button = WORDS[case["case"]][case["language"]]
            for board, ours in NEUTRAL.items():
                words = words.replace(board, ours)
            with self.subTest(email=case["case"], language=case["language"]):
                html, plain = flat(shown(re.sub(r"<(?!/?(?:p|td|th|h1|br|style|title|div)\b)[^>]+>", "", case["html"]))), flat(case["plain"])
                self.assertEqual(heading, flat(shown(re.search(r"<h1.*?</h1>", case["html"], re.S).group(0).replace("<span", "\u200c<span")).replace("  ", " ")).replace(" ،", "،").replace(" :", ":"))
                for part, whole in (("html", html), ("plain", plain)):
                    for value in (tag, heading, words, button, *LABELS.get(case["case"], ([], []))[case["language"] == "ar"]):
                        if part == "html" or value not in FIRST_COLUMN:
                            self.assertIn(value, whole, part)

    def test_l1_an_order_with_no_payment_method_names_none(self) -> None:
        """An order covered in full by a code has no method: no empty place is left for it."""
        order = {**inventory()["facts"]["staff_order"], "kind": "new-order", "payment": "other", "method_title": ""}
        cases = [{"language": language, "html": ["MizzeySite\\Emails\\StaffMail::html", facts], "plain": ["MizzeySite\\Emails\\StaffMail::plain", facts], "from": ["MizzeySite\\Emails\\StaffMail::subject", facts]}
                 for language in ("en", "ar") for facts in [{**in_language(order, language, inventory()["facts"]), "language": language}]]
        run = subprocess.run([shutil.which("php") or "php", "-r", "namespace {" + DRAW, "--", SITE.as_posix(), "", "en"], input=json.dumps(cases), capture_output=True, text=True, encoding="utf-8")
        for case, mail in zip(cases, json.loads(run.stdout)):
            text, preview, payment = {"en": ("Mariam Hassan ordered 4 items.", "Mariam Hassan, 4 items.", "Payment"), "ar": ("طلب جديد من مريم حسن: 4 منتجات.", "مريم حسن، 4 منتجات.", "الدفع")}[case["language"]]
            for part, words in (("html", flat(shown(mail["html"]))), ("plain", flat(mail["plain"]))):
                with self.subTest(language=case["language"], part=part):
                    self.assertIn(text, words)
                    self.assertNotIn(payment, words)
                    self.assertNotRegex(words, r"[,:،] ?\.")
            self.assertIn(preview, flat(re.sub(r"<[^>]+>", "", mail["html"])))

    def test_a6_9_one_button_and_its_address_is_in_the_plain_part(self) -> None:
        for case in staff():
            with self.subTest(email=case["case"], language=case["language"]):
                links = [unescape(link) for link in re.findall(r'href="([^"]+)"', case["html"])]
                self.assertEqual(1, len(links))
                self.assertIn(links[0], case["plain"])

    def test_a6_9_no_shopper_row_is_in_a_staff_email(self) -> None:
        for case in staff():
            with self.subTest(email=case["case"], language=case["language"]):
                self.assertNotIn("wa.me", case["html"] + case["plain"])
                self.assertNotRegex(case["html"], r"Need help|تحتاج")
