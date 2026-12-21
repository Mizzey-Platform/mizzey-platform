"""The sign-in link, the password emails, the account and privacy letters and Stay in touch in the shared E1 layout
(specs/077-emails-invoice-as-drawn, slice 5; AUTH-04, AUTH-16, AUTH-12, ACCT-03, HOME-09, NFR-12a, ACCT-13).

`MizzeySite\\Emails\\AccountLetters` draws them from plain facts (boards Email-Sign-In, Email-Password, Email-Letters and
Email-Stay-In-Touch), so they are drawn here by the PHP command line with a few WordPress functions stubbed and, for
Arabic, the plugin's own compiled translations. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest

from tools.tests.test_account_emails import PLURAL, hrefs, text
from tools.tests.test_order_confirmed_email import RUN, SITE

LETTERS = RUN.replace("function get_theme_file_uri($f) { return 'https://store.test/theme/' . $f; }\n", PLURAL).replace(
    "require $argv[1] . '/src/Emails/OrderConfirmed.php';\n$facts = json_decode($argv[2], true);\n"
    "echo json_encode(['html' => \\MizzeySite\\Emails\\OrderConfirmed::html($facts), 'plain' => \\MizzeySite\\Emails\\OrderConfirmed::plain($facts)]);",
    "require $argv[1] . '/src/Emails/AccountLetters.php';\n$facts = json_decode($argv[2], true);\n"
    "echo json_encode(['html' => \\MizzeySite\\Emails\\AccountLetters::html($facts), 'plain' => \\MizzeySite\\Emails\\AccountLetters::plain($facts)]);",
)
assert "AccountLetters::html" in LETTERS

RESET = "https://store.test/my-account/lost-password/?key=Ab3xK9&id=7&login=mariam"
SIGN_IN = "https://store.test/my-account/?mizzey_sign_in=tok40&mizzey_user=7"
CONFIRM = "https://store.test/wp-login.php?action=confirmaction&request_id=12&confirm_key=k3y"
EXPORT = "https://store.test/wp-content/uploads/wp-personal-data-exports/wp-personal-data-file-abc.zip"
LEAVE = "https://store.test/?mizzey_leave=xyz"
TRUST = "Authentic products, guaranteed"
LETTER_REASON = "You get this email because it concerns your account or your data at Mizzey."


def render(kind: str, language: str = "en", **facts: object) -> tuple[str, str]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    facts = {"kind": kind, "language": language, "first_name": "Mariam", **facts}
    done = subprocess.run([php, "-r", "namespace {" + LETTERS, str(SITE), json.dumps(facts), language], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("{"):
        raise AssertionError(done.stderr or done.stdout)
    out = json.loads(done.stdout)
    return out["html"], out["plain"]


def assert_words(case: unittest.TestCase, html: str, plain: str, *parts: str) -> None:
    words = text(html)
    for part in parts:
        case.assertIn(part, words)
        case.assertIn(part, plain)


class SignInLink(unittest.TestCase):
    def test_auth12_us4_sign_in_link_as_drawn(self) -> None:
        html, plain = render("sign-in", url=SIGN_IN, minutes=15)
        assert_words(self, html, plain, "Sign in to your account.", "Hello Mariam. Use the button to sign in. You do not need your password.",
                     "This link works once and expires in 15 minutes. If you did not ask for this, you can ignore this email.",
                     "You get this email because a sign-in link was requested for this email address.")
        self.assertIn("Sign in", text(html))
        self.assertIn("status-sign-in.png", html)
        self.assertIn("If the button does not work, copy this link into your browser:", text(html))
        self.assertEqual([SIGN_IN, SIGN_IN], [h for h in hrefs(html) if "mizzey_sign_in" in h])
        self.assertIn("Sign in:\n" + SIGN_IN, plain)
        self.assertIn(TRUST, text(html))

    def test_auth12_us4_the_minutes_follow_the_link_lifetime(self) -> None:
        self.assertIn("expires in 30 minutes.", text(render("sign-in", url=SIGN_IN, minutes=30)[0]))
        self.assertIn("expires in 1 minute.", text(render("sign-in", url=SIGN_IN, minutes=1)[0]))

    def test_auth12_fr005_sign_in_in_arabic_with_the_mirrored_mark(self) -> None:
        html, plain = render("sign-in", "ar", first_name="مريم", url=SIGN_IN, minutes=15)
        assert_words(self, html, plain, "تسجيل الدخول إلى حسابك.", "مرحبًا مريم. يمكن تسجيل الدخول من الزر، دون الحاجة إلى كلمة المرور.",
                     "يعمل هذا الرابط مرة واحدة وتنتهي صلاحيته خلال 15 دقيقة. إذا لم يكن هذا الطلب منك، يمكن تجاهل هذه الرسالة.",
                     "تصلك هذه الرسالة لأن رابط تسجيل دخول طُلب لهذا البريد الإلكتروني.")
        self.assertIn("status-sign-in-rtl.png", html)
        self.assertIn('dir="rtl"', html)


class Passwords(unittest.TestCase):
    def test_auth04_us4_reset_as_drawn(self) -> None:
        html, plain = render("reset", url=RESET)
        assert_words(self, html, plain, "Reset your password.",
                     "Hello Mariam. We received a request to reset your password. Use the button to choose a new one.",
                     "This link works once and expires after a while. If it has expired, ask for a new one from the sign-in page.",
                     "If you did not ask for this, you can ignore this email. Your password stays the same.",
                     "You get this email because a password reset was requested for this email address.")
        self.assertIn("Choose a new password", text(html))
        self.assertIn("status-password.png", html)
        self.assertEqual(hrefs(html).count(RESET), 2)
        self.assertIn(TRUST, text(html))

    def test_auth04_edge_reset_without_a_name_drops_the_greeting(self) -> None:
        html, plain = render("reset", first_name="", url=RESET)
        self.assertIn("We received a request to reset your password.", text(html))
        self.assertNotIn("Hello", text(html) + plain)
        self.assertNotIn("مرحبًا", text(render("reset", "ar", first_name="", url=RESET)[0]))

    def test_auth16_us4_set_password_as_drawn(self) -> None:
        html, plain = render("set-password", url=RESET)
        assert_words(self, html, plain, "Set your password.", "Your Mizzey account is ready. Choose a password to start using it.",
                     "You get this email because an account was created with this email address.")
        self.assertIn("Set your password", re.sub(r"<h1.*?</h1>", "", html))
        self.assertIn(RESET, hrefs(html))

    def test_auth04_auth16_fr005_passwords_in_arabic(self) -> None:
        html, plain = render("reset", "ar", first_name="مريم", url=RESET)
        assert_words(self, html, plain, "إعادة تعيين كلمة المرور.", "مرحبًا مريم. وصلنا طلب لإعادة تعيين كلمة المرور. يمكن اختيار كلمة مرور جديدة من الزر.",
                     "اختيار كلمة مرور جديدة", "إذا لم يكن هذا الطلب منك، يمكن تجاهل هذه الرسالة. وستبقى كلمة المرور كما هي.",
                     "تصلك هذه الرسالة لأن إعادة تعيين كلمة المرور طُلبت لهذا البريد الإلكتروني.")
        html, plain = render("set-password", "ar", url=RESET)
        assert_words(self, html, plain, "تعيين كلمة المرور.", "حسابك في ميزي جاهز. يمكن اختيار كلمة مرور لبدء استخدامه.",
                     "تصلك هذه الرسالة لأن حسابًا أُنشئ بهذا البريد الإلكتروني.")

    def test_k2_the_fallback_link_reads_left_to_right_and_breaks_anywhere(self) -> None:
        html, _ = render("reset", "ar", url=RESET)
        fallback = re.search(r'<a [^>]*dir="ltr"[^>]*style="([^"]*)"[^>]*>([^<]*)</a>', html)
        self.assertIsNotNone(fallback)
        self.assertIn("word-break:break-all", fallback.group(1))
        self.assertIn("font-family:Inter", fallback.group(1))
        self.assertEqual(fallback.group(2).replace("&amp;", "&"), RESET)


class Letters(unittest.TestCase):
    def test_acct03_nfr12a_us4_letters_have_no_trust_row_and_one_reason(self) -> None:
        for kind, extra in (("password-changed", {}), ("email-changed", {}), ("confirm-export", {"url": CONFIRM}),
                            ("confirm-erase", {"url": CONFIRM}), ("erased", {}), ("export-ready", {"url": EXPORT, "expires": "5 December 2026"})):
            html, plain = render(kind, **extra)
            self.assertNotIn(TRUST, text(html) + plain, kind)
            self.assertIn("Need help?", text(html), kind)
            self.assertIn(LETTER_REASON, text(html), kind)
            self.assertIn(LETTER_REASON, plain, kind)

    def test_acct03_us4_password_and_email_changed_as_drawn(self) -> None:
        html, plain = render("password-changed")
        assert_words(self, html, plain, "Your password was changed.",
                     "Hello Mariam. The password of your Mizzey account was changed. If you did not change it, contact us.")
        self.assertIn("status-password.png", html)
        self.assertNotIn('class="mz-btn"', html)
        html, plain = render("email-changed")
        assert_words(self, html, plain, "Your email address was changed.",
                     "Hello Mariam. The email address of your Mizzey account was changed. If you did not change it, contact us.")
        self.assertIn("status-email.png", html)
        self.assertNotIn('class="mz-btn"', html)

    def test_ac9_email_changed_never_shows_the_new_address(self) -> None:
        html, plain = render("email-changed", email="new@example.com")
        self.assertNotIn("new@example.com", html + plain)

    def test_nfr12a_acct13_us4_privacy_letters_as_drawn(self) -> None:
        html, plain = render("confirm-erase", url=CONFIRM)
        assert_words(self, html, plain, "Confirm your request.",
                     "We received a request to erase the personal data of this email address. Confirm it to continue.",
                     "If you did not ask for this, you can ignore this email.")
        self.assertIn("status-privacy.png", html)
        self.assertIn(CONFIRM, hrefs(html))
        self.assertIn("Confirm:\n" + CONFIRM, plain)
        html, plain = render("confirm-export", url=CONFIRM)
        assert_words(self, html, plain, "We received a request for a copy of the personal data of this email address. Confirm it to continue.")
        html, plain = render("erased")
        assert_words(self, html, plain, "Your request is complete.", "The personal data of this email address has been erased.")
        self.assertIn("status-confirmed.png", html)
        html, plain = render("export-ready", url=EXPORT, expires="5 December 2026")
        assert_words(self, html, plain, "Your data is ready.", "You can download a copy of your personal data. The link expires on 5 December 2026.")
        self.assertIn("status-download.png", html)
        self.assertIn("Download:\n" + EXPORT, plain)

    def test_acct03_nfr12a_fr005_letters_in_arabic(self) -> None:
        html, plain = render("password-changed", "ar", first_name="مريم")
        assert_words(self, html, plain, "تم تغيير كلمة المرور.", "مرحبًا مريم. تم تغيير كلمة مرور حسابك في ميزي. إذا لم يكن التغيير منك، يُرجى التواصل معنا.",
                     "تصلك هذه الرسالة لأنها تخص حسابك أو بياناتك لدى ميزي.")
        html, plain = render("email-changed", "ar", first_name="مريم")
        assert_words(self, html, plain, "تم تغيير البريد الإلكتروني.", "مرحبًا مريم. تم تغيير بريد حسابك في ميزي. إذا لم يكن التغيير منك، يُرجى التواصل معنا.")
        html, plain = render("confirm-erase", "ar", url=CONFIRM)
        assert_words(self, html, plain, "تأكيد الطلب.", "وصلنا طلب بحذف البيانات الشخصية لهذا البريد الإلكتروني. يلزم تأكيده للمتابعة.", "تأكيد")
        html, plain = render("confirm-export", "ar", url=CONFIRM)
        assert_words(self, html, plain, "وصلنا طلب بنسخة من البيانات الشخصية لهذا البريد الإلكتروني. يلزم تأكيده للمتابعة.")
        html, plain = render("erased", "ar")
        assert_words(self, html, plain, "اكتمل الطلب.", "تم حذف البيانات الشخصية لهذا البريد الإلكتروني.")
        html, plain = render("export-ready", "ar", url=EXPORT, expires="5 ديسمبر 2026")
        assert_words(self, html, plain, "بياناتك جاهزة.", "يمكن تنزيل نسخة من بياناتك الشخصية. تنتهي صلاحية الرابط في 5 ديسمبر 2026.", "تنزيل")


class StayInTouch(unittest.TestCase):
    def test_home09_stay_in_touch_as_drawn(self) -> None:
        html, plain = render("list", email="mariam@example.com", consent=False, url=LEAVE)
        assert_words(self, html, plain, "Welcome to the list.", "Thank you for signing up.", "is on the Mizzey list.",
                     "If you did not sign up, or you want to stop, you can leave the list here:",
                     "You get this email because this address was signed up on the Mizzey home page.")
        self.assertIn("Leave the list", text(html))
        self.assertEqual(hrefs(html).count(LEAVE), 1)
        self.assertIn("you can leave the list here:\n" + LEAVE, plain)
        self.assertEqual(1, plain.count(LEAVE))
        self.assertNotIn("Leave the list", plain)
        self.assertRegex(html, r'<b dir="ltr"[^>]*>mariam@example\.com</b>')
        self.assertNotIn("news and offers", text(html) + plain)
        self.assertNotIn("Mariam", text(html))
        self.assertNotIn('class="mz-btn"', html)
        self.assertIn(TRUST, text(html))

    def test_home09_ac7_the_offers_line_only_with_consent(self) -> None:
        html, plain = render("list", email="mariam@example.com", consent=True, url=LEAVE)
        assert_words(self, html, plain, "You also asked us to email you news and offers.")

    def test_home09_fr005_stay_in_touch_in_arabic(self) -> None:
        html, plain = render("list", "ar", email="mariam@example.com", consent=True, url=LEAVE)
        assert_words(self, html, plain, "أهلًا بك في قائمة ميزي.", "شكرًا لاشتراكك.", "في قائمة ميزي.", "وقد طلبت أيضًا أن نراسلك بالأخبار والعروض.",
                     "إذا لم يكن الاشتراك منك، أو عند الرغبة في التوقف، يمكن إلغاء الاشتراك من هنا:", "إلغاء الاشتراك",
                     "تصلك هذه الرسالة لأن هذا العنوان سُجّل من الصفحة الرئيسية لميزي.")

    def test_home09_edge_staff_heading_replaces_the_drawn_one(self) -> None:
        html, plain = render("list", email="m@example.com", consent=False, url=LEAVE, heading="Hello from Mizzey")
        self.assertIn("Hello from Mizzey", text(html))
        self.assertNotIn("Welcome to the list.", text(html))

    def test_home09_the_arabic_subject_is_the_boards(self) -> None:
        from tools.tests.test_slice_translations import PO, po_entries
        self.assertEqual(["تم تسجيلك في قائمة ميزي"], po_entries(PO)[(None, "You are on the Mizzey list")])


PREVIEWS = {
    "sign-in": ("Sign in without a password.", "تسجيل الدخول دون كلمة مرور."),
    "reset": ("Use this link to choose a new password.", "رابط لاختيار كلمة مرور جديدة."),
    "set-password": ("Your Mizzey account is ready.", "حسابك في ميزي جاهز."),
    "password-changed": ("The password of your Mizzey account was changed.", "تم تغيير كلمة مرور حسابك في ميزي."),
    "email-changed": ("The email address of your Mizzey account was changed.", "تم تغيير بريد حسابك في ميزي."),
    "confirm-erase": ("We received a request to erase the personal data of this email address.", "وصلنا طلب بحذف البيانات الشخصية لهذا البريد الإلكتروني."),
    "confirm-export": ("We received a request for a copy of the personal data of this email address.", "وصلنا طلب بنسخة من البيانات الشخصية لهذا البريد الإلكتروني."),
    "erased": ("The personal data of this email address has been erased.", "تم حذف البيانات الشخصية لهذا البريد الإلكتروني."),
    "export-ready": ("You can download a copy of your personal data.", "يمكن تنزيل نسخة من بياناتك الشخصية."),
    "list": ("This confirms your sign-up.", "تأكيد الاشتراك."),
}


def preview(html: str) -> str | None:
    """The hidden inbox preview line at the top of the body, or None."""
    found = re.search(r'<body[^>]*><div class="mz-pre" style="display:none;[^"]*">([^<&]*)', html)
    return found.group(1) if found else None


class Preview(unittest.TestCase):
    def test_fr002_every_letter_carries_its_board_preview_line_hidden(self) -> None:
        for kind, (en, ar) in PREVIEWS.items():
            for language, words in (("en", en), ("ar", ar)):
                html, plain = render(kind, language, url=RESET, minutes=15, expires="5 December 2026", email="m@example.com", consent=False)
                self.assertEqual(words, preview(html), (kind, language))
                self.assertNotIn("mz-pre", plain)


class PlainText(unittest.TestCase):
    def test_k2_arabic_plain_links_stand_on_their_own_line(self) -> None:
        _, plain = render("sign-in", "ar", url=SIGN_IN, minutes=15)
        self.assertIn("\n" + SIGN_IN + "\n", plain)
        self.assertIn("\nhttps://wa.me/", plain)

    def test_k2_the_promises_line_has_no_space_before_its_separators(self) -> None:
        _, plain = render("sign-in", url=SIGN_IN, minutes=15)
        self.assertNotIn(" . ", plain)
        self.assertIn(TRUST + ". ", plain)

    def test_auth12_arabic_minutes_take_the_right_plural_form(self) -> None:
        for minutes, words in ((1, "خلال دقيقة واحدة."), (2, "خلال دقيقتين."), (3, "خلال 3 دقائق."), (10, "خلال 10 دقائق."), (11, "خلال 11 دقيقة."), (15, "خلال 15 دقيقة."), (100, "خلال 100 دقيقة.")):
            self.assertIn(words, text(render("sign-in", "ar", url=SIGN_IN, minutes=minutes)[0]), minutes)


class GmailDark(unittest.TestCase):
    """Gmail's apps darken an email themselves and mark it with data-ogsc / data-ogsb; the boards' dark logo and light
    icons (Password 4, Stay-In-Touch 4) swap in there too, the same way the dark mode swaps them."""

    def test_gmail_dark_swaps_to_the_dark_logo_and_light_icons(self) -> None:
        css = (SITE / "assets" / "email" / "email.css").read_text(encoding="utf-8")
        outside = css.split("@media (prefers-color-scheme:dark)")[0]
        for mark in ("data-ogsc", "data-ogsb"):
            self.assertIn(f"[{mark}] .mz-lt", outside)
            self.assertIn(f"[{mark}] .mz-dk", outside)
            self.assertIn(f"[{mark}] .mz-chip", outside)
        self.assertIn("[data-ogsc] .mz-lt,[data-ogsb] .mz-lt{display:none !important}", outside)
        self.assertIn("[data-ogsc] .mz-dk,[data-ogsb] .mz-dk{display:inline-block !important}", outside)


class Safety(unittest.TestCase):
    def test_k1_everything_is_escaped(self) -> None:
        html, plain = render("reset", first_name='<b>M</b>', url='https://store.test/?a="><script>')
        self.assertNotIn("<b>M", html)
        self.assertNotIn("<script>", html)
        html, _ = render("list", email='"><i>x@example.com', consent=False, url=LEAVE)
        self.assertNotIn("<i>", html)

    def test_fr006_no_em_dash_no_emoji_no_svg_and_a_plain_part(self) -> None:
        for kind in ("sign-in", "reset", "set-password", "password-changed", "email-changed", "confirm-export", "confirm-erase", "erased", "export-ready", "list"):
            for language in ("en", "ar"):
                html, plain = render(kind, language, url=RESET, minutes=15, expires="5 December 2026", email="m@example.com", consent=True)
                self.assertNotIn("\u2014", html + plain, kind)
                self.assertNotRegex(html + plain, "[\U0001F300-\U0001FAFF\u2600-\u27BF]")
                self.assertNotIn("<svg", html)
                self.assertNotIn("<", plain, kind)
                self.assertTrue(html.startswith("<!DOCTYPE html>"), kind)

    def test_fr003_every_mark_has_a_label(self) -> None:
        for kind, label in (("sign-in", "Sign in"), ("reset", "Password"), ("email-changed", "Email address"), ("confirm-erase", "Privacy request"),
                            ("erased", "Complete"), ("export-ready", "Your data"), ("list", "Mizzey list")):
            html, _ = render(kind, url=RESET, minutes=15, expires="5 December 2026", email="m@example.com", consent=False)
            self.assertIn(f'aria-label="{label}"', html, kind)


if __name__ == "__main__":
    unittest.main()
