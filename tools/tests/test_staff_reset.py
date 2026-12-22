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
    "require $argv[1] . '/Security/RecoveryLimiter.php';\n"
    "require $argv[1] . '/Accounts/PasswordRules.php';\n"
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
                StaffReset::hidden(new WP_Error('mizzey_recovery_limited', 'Too many'), """ + STAFF + """),
                StaffReset::hidden((static function () { $e = new WP_Error('invalid_email', 'no account'); $e->add('mizzey_recovery_limited', 'Too many'); return $e; })(), false),
                StaffReset::hidden(new WP_Error('invalidcombo', 'no account'), false),
            ];
        """)
        # Unknown address, unknown username: the same as a link sent. An account (staff or not) is WordPress's own
        # send; an empty field keeps its refusal. The recovery limit (his ruling on S1) is answered as a link sent, with
        # no letter, for an account and for no account alike, so no limit tells an account exists.
        self.assertEqual([True, True, False, False, False, True, True, True, True], answers)

    def test_ac5_the_unknown_address_goes_where_a_sent_link_goes_with_no_email(self) -> None:
        where, kept, sent = run("""
            $_REQUEST = $_GET = ['action' => 'lostpassword'];
            StaffReset::init();
            $sent = apply_filters('lostpassword_redirect', '');
            """ + leave("apply_filters('lostpassword_errors', new WP_Error('invalid_email', 'no account'), false);") + """
            $where = $GLOBALS['redirected'];
            """ + leave("apply_filters('lostpassword_errors', new WP_Error('mizzey_recovery_limited', 'Too many'), " + STAFF + ");") + """
            return [$where, $GLOBALS['redirected'], $sent];
        """)
        self.assertEqual("https://store.test/ar/corex-login/?checkemail=confirm", sent)
        # No redirect_to posted: core's own literal, as WordPress redirects a sent link (wp-login.php line 832).
        self.assertEqual("wp-login.php?checkemail=confirm", where)
        # The limit stands for an account too: the same answer, no letter (the exit comes before core sends).
        self.assertEqual("wp-login.php?checkemail=confirm", kept)

    def test_ac5_a_letter_that_could_not_be_sent_gets_the_same_answer_and_is_logged(self) -> None:
        where, logged, other, get = run("""
            $GLOBALS['logged'] = [];
            function wc_get_logger() { return new class { public function error($m, $c = []) { $GLOBALS['logged'][] = [$m, $c['source'] ?? '']; } }; }
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_REQUEST = $_GET = ['action' => 'lostpassword'];
            StaffReset::init();
            """ + leave("do_action('lost_password', new WP_Error('retrieve_password_email_failure', 'The email could not be sent.'));") + """
            $where = $GLOBALS['redirected'];
            // Any other refusal keeps its own words (an empty field), and a page opened with GET is never sent away.
            """ + leave("do_action('lost_password', new WP_Error('empty_username', 'Type it.'));") + """
            $other = $GLOBALS['redirected'];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            """ + leave("do_action('lost_password', new WP_Error('retrieve_password_email_failure', 'x'));") + """
            return [$where, $GLOBALS['logged'], $other, $GLOBALS['redirected']];
        """)
        # Core's own literal for a sent link, the same bytes an unknown address gets.
        self.assertEqual("wp-login.php?checkemail=confirm", where)
        self.assertEqual(1, len(logged))
        self.assertEqual("mizzey-staff-reset", logged[0][1])
        self.assertNotIn("@", logged[0][0])
        self.assertIsNone(other)
        self.assertIsNone(get)

    def test_b1_the_unknown_address_takes_core_exact_redirect_whatever_host_or_path(self) -> None:
        # Core redirects a sent link to `! empty($_REQUEST['redirect_to']) ? $_REQUEST['redirect_to'] :
        # 'wp-login.php?checkemail=confirm'`; the unknown address takes the very same expression, so both Location
        # headers are byte for byte the same, whatever the Host header or the path the request came by.
        posted, bare, form = run("""
            $_SERVER['HTTP_HOST'] = 'STORE.TEST'; $_SERVER['REQUEST_URI'] = '/corex-login?action=lostpassword';
            $_GET = ['action' => 'lostpassword'];
            $_REQUEST = ['action' => 'lostpassword', 'redirect_to' => 'https://store.test/corex-login?checkemail=confirm'];
            StaffReset::init();
            """ + leave("apply_filters('lostpassword_errors', new WP_Error('invalid_email', 'no account'), false);") + """
            $posted = $GLOBALS['redirected'];
            $_REQUEST = ['action' => 'lostpassword'];
            """ + leave("apply_filters('lostpassword_errors', new WP_Error(), false);") + """
            return [$posted, $GLOBALS['redirected'], apply_filters('lostpassword_redirect', '')];
        """)
        self.assertEqual("https://store.test/corex-login?checkemail=confirm", posted)
        self.assertEqual("wp-login.php?checkemail=confirm", bare)
        # The form's own redirect_to is built on the site's address, never on the Host header.
        self.assertEqual("https://store.test/corex-login?checkemail=confirm", form)

    def test_b2_any_other_refusal_reads_the_same_for_an_account_and_for_none(self) -> None:
        unknown, known, combo = run("""
            $_REQUEST = $_GET = ['action' => 'lostpassword'];
            StaffReset::init();
            $e = new WP_Error('invalid_email', 'There is no account with that username or email address.'); $e->add('wp_2fa_password_reset', 'Not allowed.');
            $unknown = apply_filters('lostpassword_errors', $e, false);
            $known = apply_filters('lostpassword_errors', new WP_Error('wp_2fa_password_reset', 'Not allowed.'), """ + STAFF + """);
            $c = new WP_Error('invalidcombo', 'There is no account.'); $c->add('wp_2fa_password_reset', 'Not allowed.');
            $combo = apply_filters('lostpassword_errors', $c, false);
            return [[$unknown->get_error_codes(), $unknown->get_error_message()], [$known->get_error_codes(), $known->get_error_message()], $combo->get_error_codes()];
        """)
        self.assertEqual(known, unknown)
        self.assertEqual(["wp_2fa_password_reset"], combo)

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

    def test_s7_a_staff_reset_ends_every_earlier_session_of_the_account(self) -> None:
        ended, other = run("""
            class WP_Session_Tokens { public static array $ended = []; private int $id;
                public static function get_instance($id) { $t = new self(); $t->id = (int) $id; return $t; }
                public function destroy_all() { self::$ended[] = $this->id; } }
            $member = new class(['edit_shop_orders']) extends WP_User { public int $ID = 7; };
            $_REQUEST = $_GET = ['action' => 'rp'];
            StaffReset::init();
            do_action('validate_password_reset', new WP_Error(), $member);
            """ + leave("do_action('after_password_reset', $member, 'secret words');") + """
            $ended = WP_Session_Tokens::$ended; WP_Session_Tokens::$ended = [];
            // A shopper's link keeps WordPress's own reset: nothing of the staff screen is hooked.
            $GLOBALS['hooks'] = [];
            $shopper = new class(['read']) extends WP_User { public int $ID = 8; };
            StaffReset::init();
            do_action('validate_password_reset', new WP_Error(), $shopper);
            """ + leave("do_action('after_password_reset', $shopper, 'secret words');") + """
            return [$ended, WP_Session_Tokens::$ended];
        """)
        self.assertEqual([7], ended)
        self.assertEqual([], other)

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

    def test_b3_the_wp_login_set_screen_keeps_the_store_password_rule(self) -> None:
        # PasswordRules::reset reads pass1 (wp-login's field) when password_1 (WooCommerce's) is absent: every account
        # that resets through wp-login, staff and shoppers, meets the same rule.
        short, empty, mismatch, woo = run("""
            $check = static function (array $post, WP_Error $errors) { $_POST = $post; \\MizzeySite\\Accounts\\PasswordRules::reset($errors, null); return [$errors->get_error_codes(), $errors->get_error_message()]; };
            return [
                $check(['pass1' => 'short1', 'pass2' => 'short1'], new WP_Error()),
                $check(['pass1' => '', 'pass2' => ''], new WP_Error()),
                $check(['pass1' => 'short1', 'pass2' => 'other'], new WP_Error('password_reset_mismatch', 'The passwords do not match.')),
                $check(['password_1' => 'short2', 'pass1' => ''], new WP_Error()),
            ];
        """)
        self.assertEqual([["mizzey_password_weak"], "Use at least 10 characters."], short)
        self.assertEqual([[], ""], empty)
        self.assertEqual(["password_reset_mismatch"], mismatch[0])
        self.assertEqual(["mizzey_password_weak"], woo[0])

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
        # The guidance states the real rule, read from PasswordRules (its minimum length and its score).
        self.assertEqual("At least 10 characters, rated Good or better on the meter.", set_hint)
        self.assertEqual("Hint: twelve characters", other)
        source = CLASS.read_text(encoding="utf-8")
        self.assertIn("PasswordRules::MIN", source)
        self.assertIn("PasswordRules::SCORE", source)
        # StaffReset adds no rule of its own: the refusal is PasswordRules'.
        self.assertNotIn("->add(", source)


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

    def test_b3_no_weak_password_override_and_save_waits_for_the_store_score(self) -> None:
        js = JS.read_text(encoding="utf-8")
        css = CSS.read_text(encoding="utf-8")
        self.assertIn("weak.remove()", js)
        self.assertNotIn("weakBox", js)
        self.assertIn("submit.disabled = pass1.value === '' || (!!meter && level < needed)", js)
        self.assertIn("window.zxcvbn", js)
        self.assertNotIn(".pw-weak.is-needed", css)

    def test_ui2_ui4_the_dimmed_save_beats_core_and_no_empty_show_without_script(self) -> None:
        css = CSS.read_text(encoding="utf-8")
        self.assertIn("opacity: var(--mizzey-opacity-staff-dim-button)", css)
        self.assertIn("background: var(--mizzey-color-role-primary) !important", css)
        self.assertIn(".no-js #resetpassform .wp-hide-pw", css)

    def test_ui1_ui5_ui10_rest_state_bar_follows_and_one_name_change(self) -> None:
        js = JS.read_text(encoding="utf-8")
        self.assertIn("root.setAttribute('data-mizzey-input', 'pointer');\n\tdocument.addEventListener", js)
        self.assertIn(".mizzey-staff-bar", js)
        self.assertIn("button.removeAttribute('aria-pressed')", js)
        self.assertNotIn("setAttribute('aria-pressed'", js)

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
