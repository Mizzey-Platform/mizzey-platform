"""The staff door's password reset: WordPress's own reset screens dressed as C1-Staff-Sign-In (spec 078, slice 3).

`MizzeySite\\Security\\StaffReset` changes only what the supported wp-login hooks hand it, so each part is checked with
WordPress's functions stood in by plain PHP: one answer for every address (AC-5), the new password screen dressed only
for staff once WordPress accepted the link (AC-6), the spent link, the mismatch correction and the link lifetime (open
design gaps 3 and 4), the guidance (gap 5) and the "Password changed" notice on the sign-in form. The sheet and the
script are read as text: tokens and logical sides only (K-3), no em dash, nothing imported, no password written back.
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

from tools.tests import test_staff_door as door

ROOT = Path(__file__).resolve().parents[2]
CLASS = ROOT / "mizzey-site" / "src" / "Security" / "StaffReset.php"
CSS = ROOT / "mizzey-site" / "assets" / "staff-reset.css"
JS = ROOT / "mizzey-site" / "assets" / "staff-reset.js"

EXTRA = r"""
define('MINUTE_IN_SECONDS', 60); define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400);
function set_url_scheme($url) { return str_replace('http://', 'https://', $url); }
function wp_login_url() { return 'https://store.test/corex-login/'; }
function wp_safe_redirect($url) { $GLOBALS['redirected'] = $url; throw new RuntimeException('exit'); }
function wp_strip_all_tags_($h) { return $h; }
"""

STUBS = door.STUBS.replace("require $argv[1] . '/Security/SignInMessages.php';",
                           EXTRA + "require $argv[1] . '/Security/SignInMessages.php';").replace(
    "require $argv[1] . '/Security/StaffReset.php';",
    "require $argv[1] . '/Security/StaffReset.php';\n"
    "use MizzeySite\\Security\\StaffReset;\n"
    "$_SERVER['HTTP_HOST'] = 'store.test'; $_SERVER['REQUEST_URI'] = '/ar/corex-login/?action=lostpassword&wp_lang=ar';",
)

STAFF = "new WP_User(['edit_shop_orders'])"
SHOPPER = "new WP_User(['read'])"


def run(body: str):
    original = door.STUBS
    door.STUBS = STUBS
    try:
        return door.run(body)
    finally:
        door.STUBS = original


def leave(code: str) -> str:
    """A body that runs code which may redirect (the stub throws in place of exit) and reports where it went."""
    return "$GLOBALS['redirected'] = null; try { " + code + " } catch (RuntimeException $e) {} "


class OneAnswerForEveryAddress(unittest.TestCase):
    def test_ac5_an_unknown_address_or_username_is_answered_as_a_sent_link(self) -> None:
        answers = run("""
            return [
                StaffReset::hidden(new WP_Error('invalid_email', 'no account'), false),
                StaffReset::hidden(new WP_Error(), false),
                StaffReset::hidden(new WP_Error(), """ + STAFF + """),
                StaffReset::hidden(new WP_Error(), """ + SHOPPER + """),
                StaffReset::hidden(new WP_Error('empty_username', 'empty'), false),
                StaffReset::hidden(new WP_Error('mizzey_recovery_limited', 'Too many'), false),
            ];
        """)
        # Unknown address, unknown username: the same as a link sent. An account (staff or not) is WordPress's own
        # send; an empty field and the recovery limit keep their refusal.
        self.assertEqual([True, True, False, False, False, False], answers)

    def test_ac5_the_unknown_address_goes_where_a_sent_link_goes_with_no_email(self) -> None:
        where, kept, sent = run("""
            $_REQUEST = $_GET = ['action' => 'lostpassword'];
            StaffReset::init();
            $sent = apply_filters('lostpassword_redirect', '');
            """ + leave("apply_filters('lostpassword_errors', new WP_Error('invalid_email', 'no account'), false);") + """
            $where = $GLOBALS['redirected'];
            """ + leave("$kept = apply_filters('lostpassword_errors', new WP_Error('mizzey_recovery_limited', 'Too many'), false);") + """
            return [$where, $kept->get_error_codes(), $sent];
        """)
        self.assertEqual("https://store.test/ar/corex-login/?checkemail=confirm", sent)
        self.assertEqual(sent, where)
        self.assertEqual(["mizzey_recovery_limited"], kept)

    def test_ac5_the_request_screen_is_dressed_by_the_screen_with_the_drawn_words(self) -> None:
        classes, message, words = run("""
            corex_branding();
            $_REQUEST = $_GET = ['action' => 'lostpassword'];
            StaffReset::init();
            $words = [];
            foreach (['Username or Email Address', 'Get New Password', 'Log in'] as $text) { $words[] = apply_filters('gettext', $text, $text, 'default'); }
            return [apply_filters('login_body_class', ['login']), apply_filters('login_message', '<div class="notice">Please enter your username</div>'), $words];
        """)
        self.assertIn("mizzey-staff--request", classes)
        self.assertNotIn("corex-login", classes)
        self.assertIn("Reset your password", message)
        self.assertIn("Type your work email. If it belongs to a staff account, we send a link to set a new password.", message)
        self.assertNotIn("Please enter your username", message)
        self.assertNotIn("corex-login__", message)
        self.assertEqual(["Work email", "Send the link", "Go to sign in"], words)

    def test_ac5_an_empty_field_and_the_recovery_limit_are_said_in_the_drawn_alert(self) -> None:
        empty, limited = run("""
            $_REQUEST = $_GET = ['action' => 'lostpassword']; $_POST = ['user_login' => ' '];
            StaffReset::init();
            $empty = apply_filters('login_errors', '<p><strong>Error:</strong> Please enter a username or email address.</p>');
            $_POST = ['user_login' => 'nour@mizzey.com'];
            return [$empty, apply_filters('login_errors', '<p>Too many password reset requests. Please wait a few minutes and try again.</p>')];
        """)
        self.assertIn('role="alert"', empty)
        self.assertIn("Type your work email.", empty)
        self.assertIn("Too many password reset requests. Please wait a few minutes and try again.", limited)


class CheckYourEmail(unittest.TestCase):
    def test_gap4_the_duration_is_the_effective_link_lifetime(self) -> None:
        words = run("return [StaffReset::lifetime(1800), StaffReset::lifetime(86400), StaffReset::lifetime(3600), StaffReset::lifetime(90), StaffReset::lifetime(0)];")
        self.assertEqual(["It works for 30 minutes.", "It works for 24 hours.", "It works for 1 hour.",
                          "It works for 2 minutes.", ""], words)

    def test_ac5_check_your_email_replaces_wordpress_confirmation_with_the_drawn_head(self) -> None:
        codes, message, drawn = run("""
            add_filter('password_reset_expiration', static fn () => 1800);
            $_REQUEST = []; $_GET = ['checkemail' => 'confirm'];
            StaffReset::init();
            $errors = apply_filters('wp_login_errors', new WP_Error('confirm', 'Check your email for the confirmation link', 'message'));
            return [$errors->get_error_codes(), apply_filters('login_message', ''), StaffReset::state()];
        """)
        self.assertEqual([], codes)
        self.assertEqual("sent", drawn)
        self.assertIn("Check your email", message)
        self.assertIn("If that address belongs to a staff account, a link is on its way. It works for 30 minutes.", message)
        self.assertIn('href="https://store.test/ar/corex-login/"', message)
        self.assertIn("Go to sign in", message)


class SpentLink(unittest.TestCase):
    def test_gap3_a_spent_or_expired_link_offers_a_new_link(self) -> None:
        for error in ("expiredkey", "invalidkey"):
            state, message, errors = run("""
                $_REQUEST = $_GET = ['action' => 'lostpassword', 'error' => '""" + error + """'];
                StaffReset::init();
                return [StaffReset::state(), apply_filters('login_message', ''), apply_filters('login_errors', '<p>Your password reset link has expired.</p>')];
            """)
            self.assertEqual("spent", state)
            self.assertIn("This link no longer works", message)
            self.assertIn("It has expired or was already used. Ask for a new one.", message)
            self.assertIn('href="https://store.test/ar/corex-login/?action=lostpassword">Send a new link', message)
            self.assertEqual("", errors)


class SetANewPassword(unittest.TestCase):
    def test_ac6_the_new_password_screen_is_dressed_only_for_staff_after_wordpress_accepted_the_link(self) -> None:
        answers = run("""
            $out = [];
            foreach (['shopper' => """ + SHOPPER + """, 'staff' => """ + STAFF + """, 'refused' => false] as $who => $user) {
                $GLOBALS['hooks'] = []; $_REQUEST = $_GET = ['action' => 'rp'];
                StaffReset::init();
                $before = apply_filters('login_body_class', ['login']);
                do_action('validate_password_reset', new WP_Error(), $user);
                $out[$who] = [$before, apply_filters('login_body_class', ['login']), apply_filters('gettext', 'Confirm new password', 'Confirm new password', 'default'),
                    isset($GLOBALS['hooks']['after_password_reset'][PHP_INT_MAX])];
            }
            $GLOBALS['hooks'] = []; $_REQUEST = $_GET = ['action' => 'rp', 'key' => 'abc', 'login' => 'nour'];
            StaffReset::init();
            $out['key'] = isset($GLOBALS['hooks']['validate_password_reset']);
            return $out;
        """)
        self.assertEqual([["login"], ["login"], "Confirm new password", False], answers["shopper"])
        self.assertEqual([["login"], ["login"], "Confirm new password", False], answers["refused"])
        before, after, word, saved = answers["staff"]
        self.assertEqual(["login"], before)
        self.assertIn("mizzey-staff--set", after)
        self.assertEqual("Type it again", word)
        self.assertTrue(saved)
        # The address that carries the key is WordPress's own redirect (it sets the cookie): nothing to dress.
        self.assertFalse(answers["key"])

    def test_ac6_the_saved_password_leads_to_the_sign_in_form_with_no_session(self) -> None:
        where = run("""
            $_REQUEST = $_GET = ['action' => 'rp']; $_SERVER['REQUEST_URI'] = '/ar/corex-login/?action=rp&wp_lang=ar';
            StaffReset::init();
            do_action('validate_password_reset', new WP_Error(), """ + STAFF + """);
            """ + leave("do_action('after_password_reset', " + STAFF + ", 'secret words');") + """
            return $GLOBALS['redirected'];
        """)
        self.assertEqual("https://store.test/ar/corex-login/?password=changed", where)
        self.assertNotIn("secret", where)

    def test_gap3_a_mismatch_is_corrected_under_type_it_again_not_at_the_top(self) -> None:
        state, top, under = run("""
            $_REQUEST = $_GET = ['action' => 'resetpass'];
            StaffReset::init();
            do_action('validate_password_reset', new WP_Error('password_reset_mismatch', 'The passwords do not match.'), """ + STAFF + """);
            ob_start(); do_action('resetpass_form', null); $under = ob_get_clean();
            return [StaffReset::state(), apply_filters('login_errors', '<p>The passwords do not match.</p>'), $under];
        """)
        self.assertEqual("mismatch", state)
        self.assertEqual("", top)
        self.assertIn('role="alert"', under)
        self.assertIn("The two passwords do not match. Type it again.", under)

    def test_gap5_the_guidance_replaces_the_hint_and_adds_no_rule(self) -> None:
        set_hint, other = run("""
            $_REQUEST = $_GET = ['action' => 'rp'];
            StaffReset::init();
            do_action('validate_password_reset', new WP_Error(), """ + STAFF + """);
            $set = apply_filters('password_hint', 'Hint: twelve characters');
            $GLOBALS['hooks'] = []; StaffReset::init();
            do_action('validate_password_reset', new WP_Error(), """ + SHOPPER + """);
            return [$set, apply_filters('password_hint', 'Hint: twelve characters')];
        """)
        self.assertEqual("At least 12 characters, with a number.", set_hint)
        self.assertEqual("Hint: twelve characters", other)
        # No rule is added: no error is ever put on the reset.
        self.assertNotIn("->add(", CLASS.read_text(encoding="utf-8"))


class PasswordChanged(unittest.TestCase):
    def test_ac6_the_sign_in_form_says_password_changed_as_a_status(self) -> None:
        state, codes, shown = run("""
            $_REQUEST = ['action' => 'login']; $_GET = ['password' => 'changed'];
            StaffDoor::init();
            $errors = apply_filters('wp_login_errors', new WP_Error());
            return [apply_filters('login_body_class', ['login']), $errors->get_error_codes(), apply_filters('login_messages', '<p class="message">' . $errors->get_error_message() . '</p>')];
        """)
        self.assertIn("mizzey-staff--changed", state)
        self.assertEqual(["changed"], codes)
        self.assertIn('role="status"', shown)
        self.assertIn("Password changed. Sign in with the new one.", shown)


class TheAssets(unittest.TestCase):
    def test_k3_the_sheet_uses_tokens_and_logical_sides(self) -> None:
        css = CSS.read_text(encoding="utf-8")
        self.assertIsNone(re.search(r"(margin|padding|border)-(left|right)\b|\b(left|right)\s*:", css))
        self.assertIsNone(re.search(r"#[0-9a-fA-F]{3,8}\b", css))
        self.assertNotIn("\u2014", css)
        self.assertIn("@media (hover: hover)", css)
        self.assertIn("-webkit-tap-highlight-color: transparent", css)

    def test_the_script_imports_nothing_and_never_prints_a_password(self) -> None:
        js = JS.read_text(encoding="utf-8")
        self.assertNotIn("import ", js)
        self.assertNotIn("\u2014", js)
        self.assertIsNone(re.search(r"(textContent|innerHTML)\s*=\s*[^;]*\.value", js))

    def test_every_new_word_is_translated(self) -> None:
        source = CLASS.read_text(encoding="utf-8")
        pot = door.POT.read_text(encoding="utf-8")
        po = door.PO.read_text(encoding="utf-8")
        for text in sorted(set(re.findall(r"(?:__|esc_html__|esc_html_x|_x|_n|_nx)\('((?:[^'\\]|\\.)+)'", source))):
            text = text.replace("\\'", "'")
            if text in ("Weak", "Fair", "Good", "Strong", "password strength"):
                continue
            self.assertIn('msgid "' + text + '"', pot, text)
            match = re.search(r'(?:msgctxt "[^"]*"\n)?msgid "' + re.escape(text) + r'"\n(?:msgid_plural "[^"]*"\n)?msgstr(?:\[0\])? "([^"]*)"', po)
            self.assertTrue(match and match.group(1), text)

    def test_gap4_the_link_words_do_not_borrow_the_code_lifetime_arabic(self) -> None:
        # The store's "It works for %d minute." is said of a code (Arabic "the code works"); the link's words carry
        # their own context and the board's Arabic, as do the board's "Send a new link".
        source = CLASS.read_text(encoding="utf-8")
        po = door.PO.read_text(encoding="utf-8")
        self.assertIn("_nx('It works for %d minute.', 'It works for %d minutes.', $minutes, 'staff reset link', 'mizzey-site')", source)
        self.assertIn("_nx('It works for %d hour.', 'It works for %d hours.', $hours, 'staff reset link', 'mizzey-site')", source)
        self.assertIn("esc_html_x('Send a new link', 'staff reset', 'mizzey-site')", source)
        self.assertIn('msgctxt "staff reset link"\nmsgid "It works for %d minute."\nmsgid_plural "It works for %d minutes."\nmsgstr[0] "يعمل لمدة %d دقيقة."', po)
        self.assertIn('msgctxt "staff reset link"\nmsgid "It works for %d hour."', po)
        self.assertIn('msgctxt "staff reset"\nmsgid "Send a new link"\nmsgstr "إرسال رابط جديد"', po)


if __name__ == "__main__":
    unittest.main()
