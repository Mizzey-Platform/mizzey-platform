"""The account emails in the shared E1 layout (specs/077-emails-invoice-as-drawn, slice 3; NOTF-01, AUTH-05).

`MizzeySite\\Emails\\AccountWelcome` draws WooCommerce's new account email as Welcome (Emails-Main, Email-Welcome-States)
and `MizzeySite\\Emails\\CodeEmail` draws the code that confirms an address (Email-Address, the registration and the
email change frames). Both draw plain facts, so they are drawn here by the PHP command line with a few WordPress functions
stubbed and, for Arabic, the plugin's own compiled translations. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from html import unescape

from tools.tests.test_order_confirmed_email import RUN, SITE
from tools.tests.test_order_confirmed_email import text as tags_out

PLURAL = r"""
function mz_ar_form($n) { return $n == 0 ? 0 : ($n == 1 ? 1 : ($n == 2 ? 2 : ($n % 100 >= 3 && $n % 100 <= 10 ? 3 : ($n % 100 >= 11 ? 4 : 5)))); }
function _n($single, $plural, $n, $d = '') {
    if ($GLOBALS['mz_lang'] !== 'ar') { return $n == 1 ? $single : $plural; }
    $found = $GLOBALS['mz_ar'][$single] ?? null;
    if ($found === null) { return $n == 1 ? $single : $plural; }
    $forms = is_array($found) ? $found : explode("\0", $found);
    return $forms[mz_ar_form($n)] ?? $forms[0];
}
class WC_Email { public $object; public $recipient; }
function get_theme_file_uri($f) { return 'https://store.test/theme/' . $f; }
"""

ACCOUNT = RUN.replace("function get_theme_file_uri($f) { return 'https://store.test/theme/' . $f; }\n", PLURAL).replace(
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';\n$facts = json_decode($argv[2], true);\n"
    "echo json_encode(['html' => \\MizzeySite\\Emails\\OrderConfirmed::html($facts), 'plain' => \\MizzeySite\\Emails\\OrderConfirmed::plain($facts)]);",
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';\nrequire $argv[1] . '/src/Emails/LanguageWords.php';\n"
    "require $argv[1] . '/src/Emails/AccountWelcome.php';\nrequire $argv[1] . '/src/Emails/CodeEmail.php';\n"
    "$facts = json_decode($argv[2], true);\n"
    "if ($facts['email'] === 'code') {\n"
    "    $C = \\MizzeySite\\Emails\\CodeEmail::class;\n"
    "    $heading = $facts['language'] === 'ar' ? mz_t('Your Mizzey code') : 'Your Mizzey code';\n"
    "    echo json_encode(['html' => $C::html($facts['language'], $heading, 'Your Mizzey verification code', $facts['code'], $facts['seconds'], $facts['purpose']),"
    " 'plain' => $C::plain($facts['language'], $heading, $facts['code'], $facts['seconds'], $facts['purpose'])]);\n"
    "} else {\n"
    "    echo json_encode(['html' => \\MizzeySite\\Emails\\AccountWelcome::html($facts), 'plain' => \\MizzeySite\\Emails\\AccountWelcome::plain($facts)]);\n"
    "}",
)
assert "AccountWelcome::html" in ACCOUNT and "function _n(" in ACCOUNT

ACCOUNT_URL = "https://store.test/my-account/"
GIFT = {"type": "percent", "amount": 10, "code": "WELCOME10", "minimum": 500, "days": 30}
WELCOME = {"email": "welcome", "first_name": "Mariam", "account": ACCOUNT_URL, "gift": None, "password_url": "", "currency": "EGP", "decimals": 2}


def render(facts: dict, language: str = "en") -> tuple[str, str]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    facts = {**facts, "language": language}
    if language == "ar" and facts.get("currency") == "EGP":
        facts["currency"] = "ج.م"
    done = subprocess.run([php, "-r", "namespace {" + ACCOUNT, str(SITE), json.dumps(facts), language], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("{"):
        raise AssertionError(done.stderr or done.stdout)
    out = json.loads(done.stdout)
    return out["html"], out["plain"]


def welcome(language: str = "en", **changes: object) -> tuple[str, str]:
    return render({**WELCOME, **changes}, language)


def code(language: str = "en", purpose: str = "registration", seconds: int = 600, value: str = "493817") -> tuple[str, str]:
    return render({"email": "code", "code": value, "seconds": seconds, "purpose": purpose}, language)


def text(html: str) -> str:
    return unescape(tags_out(html))


def hrefs(html: str) -> list[str]:
    return [h.replace("&amp;", "&") for h in re.findall(r'href="([^"]+)"', html)]


class Welcome(unittest.TestCase):
    def test_us4_welcome_greets_by_first_name_and_opens_the_account(self) -> None:
        html, plain = welcome()
        words = text(html)
        for part in ("Welcome to Mizzey, Mariam.", "Originals from brands you know, chosen with care and delivered across Egypt. Your account is ready.",
                     "Go to your account", "Need help?", "You get this email because you have an account or an order at Mizzey."):
            self.assertIn(part, words)
        self.assertIn(ACCOUNT_URL, hrefs(html))
        self.assertIn("status-welcome.png", html)
        self.assertIn("Go to your account:\n" + ACCOUNT_URL, plain)
        self.assertIn("Welcome to Mizzey, Mariam.", plain)

    def test_us4_no_gift_no_panel(self) -> None:
        html, plain = welcome(gift=None)
        self.assertNotIn("A gift for your first order", text(html) + plain)
        self.assertNotIn("WELCOME", html + plain)

    def test_ac1_the_gift_panel_shows_benefit_code_use_minimum_and_validity(self) -> None:
        html, plain = welcome(gift=GIFT)
        words = text(html)
        for part in ("A gift for your first order", "10% off", "WELCOME10", "One use, on your first order", "Orders over EGP 500", "Valid for 30 days"):
            self.assertIn(part, words)
            self.assertIn(part, plain)
        self.assertEqual(html.count("WELCOME10"), 1)
        self.assertRegex(html, r'dir="ltr"[^>]*>WELCOME10<')
        self.assertIn("dashed", html)

    def test_ac1_each_gift_term_only_where_it_applies(self) -> None:
        html, plain = welcome(gift={**GIFT, "minimum": 0, "days": None})
        self.assertNotIn("Orders over", text(html) + plain)
        self.assertNotIn("Valid for", text(html) + plain)
        self.assertIn("One use, on your first order", text(html))
        html, _ = welcome(gift={**GIFT, "type": "fixed", "amount": 150, "days": 1})
        self.assertIn("EGP 150 off", text(html))
        self.assertIn("Valid for 1 day", text(html))
        self.assertNotIn("Valid for 1 days", text(html))

    def test_edge_no_first_name_gives_a_whole_greeting(self) -> None:
        html, plain = welcome(first_name="")
        self.assertIn("Welcome to Mizzey.", text(html))
        self.assertNotIn("Mizzey, .", text(html) + plain)

    def test_fr005_welcome_in_arabic(self) -> None:
        html, plain = welcome("ar", first_name="مريم", gift=GIFT)
        words = text(html)
        for part in ("أهلًا بك في ميزي يا مريم.", "منتجات أصلية من ماركات معروفة، مختارة بعناية وتصل لكل مصر. حسابك جاهز.", "الانتقال إلى حسابك",
                     "هدية لأول طلب", "خصم 10%", "استخدام واحد، على أول طلب", "للطلبات فوق 500 ج.م", "صالح لمدة 30 يومًا", "تحتاج مساعدة؟"):
            self.assertIn(part, words)
        self.assertIn('dir="rtl"', html)
        self.assertIn("أهلًا بك في ميزي يا مريم.", plain)
        self.assertIn("أهلًا بك في ميزي.", text(welcome("ar", first_name="")[0]))

    def test_gap_a_generated_password_still_gets_its_set_password_link(self) -> None:
        link = "https://store.test/my-account/lost-password/?action=newaccount&key=abc&login=mariam"
        html, plain = welcome(password_url=link)
        self.assertIn(link, hrefs(html))
        self.assertIn("Set your password", text(html))
        self.assertIn("Set your password:\n" + link, plain)
        self.assertNotIn("Set your password", text(welcome()[0]))

    def test_k1_everything_is_escaped(self) -> None:
        html, plain = welcome(first_name='<b>Mariam</b>', gift={**GIFT, "code": 'W<i>&"'})
        self.assertNotIn("<b>Mariam", html)
        self.assertNotIn("<i>", html)
        self.assertIn("&lt;b&gt;Mariam&lt;/b&gt;", html)
        self.assertNotIn("<", plain.replace("<b>Mariam</b>", "").replace('W<I>&"', ""))

    def test_fr006_no_stock_figure_no_em_dash_no_emoji_no_svg_and_a_plain_part(self) -> None:
        for language in ("en", "ar"):
            html, plain = welcome(language, gift=GIFT)
            self.assertNotIn("\u2014", html + plain)
            self.assertNotRegex(html + plain, "[\U0001F300-\U0001FAFF\u2600-\u27BF]")
            self.assertNotIn("<svg", html)
            self.assertNotIn("<", plain)
            self.assertNotIn("in stock", (html + plain).lower())


class SliceThreeFixes(unittest.TestCase):
    """The fix round of slice 3 (code and UI review), each test named after the review item it proves."""

    def test_item3_a_fourth_tick_row_caps_the_discount_only_when_the_coupon_has_a_maximum(self) -> None:
        html, plain = welcome(gift={**GIFT, "maximum": 200})
        self.assertIn("Up to EGP 200 off", text(html))
        self.assertIn("- Up to EGP 200 off", plain)
        self.assertEqual(html.count("/check.png"), 4)
        html, plain = welcome(gift=GIFT)
        self.assertNotIn("Up to", text(html) + plain)
        self.assertEqual(html.count("/check.png"), 3)
        self.assertIn("خصم حتى 200 ج.م", text(welcome("ar", gift={**GIFT, "maximum": 200})[0]))

    def test_item5_arabic_validity_plural_forms_1_2_3_to_10_and_11_up(self) -> None:
        for days, words in ((1, "صالح ليوم واحد"), (2, "صالح ليومين"), (3, "صالح لمدة 3 أيام"), (10, "صالح لمدة 10 أيام"),
                            (11, "صالح لمدة 11 يومًا"), (14, "صالح لمدة 14 يومًا")):
            html, plain = welcome("ar", gift={**GIFT, "days": days})
            self.assertIn(words, text(html))
            self.assertIn(words, plain)

    def test_item12_the_real_gift_code_is_shown_upper_case_on_one_line(self) -> None:
        html, plain = welcome(gift={**GIFT, "code": "welcome-k3m9q2x7ab"})
        self.assertIn("WELCOME-K3M9Q2X7AB", html)
        self.assertNotIn("welcome-k3m9q2x7ab", html)
        self.assertIn("WELCOME-K3M9Q2X7AB", plain)
        chip = re.search(r'<span class="mz-gift"[^>]*style="([^"]*)"[^>]*>WELCOME-K3M9Q2X7AB<', html)
        self.assertIsNotNone(chip)
        self.assertIn("white-space:nowrap", chip.group(1))

    def test_item13_a_long_unbroken_first_name_wraps_inside_the_heading(self) -> None:
        html, _ = welcome(first_name="Mariamabdelrahmanelsayedmohamed")
        heading = re.search(r"<h1[^>]*style=\"([^\"]*)\"", html)
        self.assertIsNotNone(heading)
        self.assertIn("overflow-wrap:anywhere", heading.group(1))

    def test_item16_the_email_whatsapp_link_in_arabic_follows_the_boards(self) -> None:
        html, plain = welcome("ar")
        self.assertIn("المحادثة عبر واتساب", text(html))
        self.assertNotIn("تحدث عبر واتساب", text(html) + plain)
        self.assertIn("Chat on WhatsApp", text(welcome()[0]))


class ConfirmYourEmail(unittest.TestCase):
    def test_us4_the_code_appears_once_in_the_body(self) -> None:
        html, plain = code()
        self.assertEqual(html.count("493817"), 1)
        self.assertEqual(plain.count("493817"), 1)
        self.assertNotIn("493817", html.split("<body", 1)[0])
        self.assertNotIn("493817", " ".join(hrefs(html)))

    def test_us4_registration_code_as_drawn(self) -> None:
        html, plain = code()
        words = text(html)
        for part in ("Your Mizzey code", "Enter this code to confirm your email address.", "It works for 10 minutes.",
                     "If you did not ask for this code, you can ignore this email.",
                     "You get this email because a confirmation was requested for the email address of an account at Mizzey."):
            self.assertIn(part, words)
            self.assertIn(part, plain)
        self.assertNotIn("You get this email because you have an account or an order at Mizzey.", words + plain)
        self.assertIn("status-code.png", html)

    def test_us4_email_change_code_as_drawn(self) -> None:
        html, plain = code(purpose="email_change")
        words = text(html)
        for part in ("Enter this code to start using this address for your account.",
                     "You get this email because this address was entered as the new email for an account at Mizzey."):
            self.assertIn(part, words)
            self.assertIn(part, plain)
        self.assertNotIn("Enter this code to confirm your email address.", words)

    def test_us4_the_lifetime_matches_the_code_step(self) -> None:
        self.assertIn("It works for 5 minutes.", text(code(seconds=300)[0]))
        self.assertIn("It works for 1 minute.", text(code(seconds=30)[0]))
        self.assertIn("يعمل الرمز لمدة 10 دقائق.", text(code("ar")[0]))
        self.assertIn("يعمل الرمز لمدة 5 دقائق.", text(code("ar", seconds=300)[0]))

    def test_fr005_the_code_in_arabic_keeps_its_digits_left_to_right(self) -> None:
        html, plain = code("ar")
        words = text(html)
        for part in ("رمز التأكيد من ميزي", "أدخل هذا الرمز لتأكيد بريدك الإلكتروني.", "إذا لم تطلب هذا الرمز، يمكنك تجاهل هذه الرسالة.",
                     "تصلك هذه الرسالة لأن تأكيدًا طُلب لبريد حساب في ميزي."):
            self.assertIn(part, words)
        self.assertRegex(html, r'dir="ltr"[^>]*>\s*<span[^>]*>493817<')
        changed = text(code("ar", purpose="email_change")[0])
        self.assertIn("أدخل هذا الرمز لبدء استخدام هذا العنوان في حسابك.", changed)
        self.assertIn("تصلك هذه الرسالة لأن هذا العنوان أُدخل بريدًا جديدًا لحساب في ميزي.", changed)

    def test_item8_the_digits_select_whole_with_one_tap(self) -> None:
        html, _ = code()
        box = re.search(r'<span class="mz-code"[^>]*style="([^"]*)"', html)
        self.assertIsNotNone(box)
        self.assertIn("user-select:all", box.group(1))
        self.assertIn("-webkit-user-select:all", box.group(1))

    def test_a6_7_one_sentence_says_what_the_code_is_right_above_its_unbroken_digits(self) -> None:
        for language, purpose, sentence in (("en", "registration", "Your verification code is:"), ("en", "email_change", "Your verification code is:"),
                                            ("ar", "registration", "رمز التحقق هو:"), ("ar", "email_change", "رمز التحقق هو:")):
            with self.subTest(language=language, purpose=purpose):
                html, plain = code(language, purpose)
                self.assertIn(sentence + "\n\n493817\n\n", plain, "the code stands on its own line, straight after the sentence")
                self.assertRegex(re.sub(r"\s+", " ", text(html)), re.escape(sentence) + r" ?493817\b")
                self.assertRegex(html, r"<span class=\"mz-code\"[^>]*>493817</span>", "one run of six digits, no element inside")
                self.assertEqual(1, html.count(sentence))

    def test_a6_7_the_code_is_in_no_subject_header_or_preview(self) -> None:
        from tools.tests.test_account_letters import preview
        source = (SITE / "src/Emails/CodeEmail.php").read_text(encoding="utf-8")
        subject = re.search(r"function get_default_subject\(\)[^{]*\{.*?\n    \}", source, re.S).group(0)
        self.assertNotIn("code}", subject)
        self.assertNotIn("$this->code", subject)
        self.assertNotIn("function get_headers", source, "the headers stay WooCommerce's own")
        for language in ("en", "ar"):
            self.assertNotRegex(preview(code(language)[0]), r"\d")

    def test_k1_the_code_is_escaped(self) -> None:
        html, _ = code(value="<b>1</b>")
        self.assertNotIn("<b>1", html)



class PreviewLine(unittest.TestCase):
    """Slice 5 fix round: the Welcome and code emails carry their board's inbox preview line, hidden."""

    def test_fr002_welcome_and_code_carry_their_preview_lines(self) -> None:
        from tools.tests.test_account_letters import preview
        self.assertEqual("Your account is ready.", preview(welcome()[0]))
        self.assertEqual("حسابك جاهز.", preview(welcome("ar")[0]))
        self.assertEqual("Use this code to confirm your email address.", preview(code()[0]))
        self.assertEqual("استخدم هذا الرمز لتأكيد بريدك الإلكتروني.", preview(code("ar")[0]))
        self.assertEqual("Use this code to start using this address.", preview(code(purpose="email_change")[0]))
        self.assertEqual("استخدم هذا الرمز لبدء استخدام هذا العنوان.", preview(code("ar", purpose="email_change")[0]))


if __name__ == "__main__":
    unittest.main()
