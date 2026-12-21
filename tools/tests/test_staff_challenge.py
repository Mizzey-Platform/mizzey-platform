"""The staff door's second step: WP 2FA's challenge dressed as C1-Staff-Sign-In (spec 078, slice 2).

`MizzeySite\\Security\\StaffChallenge` dresses WP 2FA's own challenge screen through the hooks WordPress and WP 2FA
hand it, never by editing either: the two-step code and the backup code (Concept C), the wrong-code lines, the links,
and the Signed in welcome that the script plays only after a real session. WordPress and WP 2FA are stood in by plain
PHP, as in test_staff_door.py.
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

from tools.tests import test_staff_door as door

ROOT = door.ROOT
CLASS = door.SRC / "Security" / "StaffChallenge.php"
CSS = ROOT / "mizzey-site" / "assets" / "staff-challenge.css"
JS = ROOT / "mizzey-site" / "assets" / "staff-challenge.js"
DOOR_JS = ROOT / "mizzey-site" / "assets" / "staff-door.js"

EXTRA = r"""
function wp_login_url($redirect = '') { return 'https://store.test/corex-login/'; }
function set_url_scheme($url) { return $url; }
function urlencode_deep($value) { return is_array($value) ? array_map('urlencode_deep', $value) : rawurlencode((string) $value); }
function add_query_args_all(array $args, string $url) { foreach ($args as $k => $v) { $url = add_query_arg($k, $v, $url); } return $url; }
$GLOBALS['pagenow'] = 'wp-login.php';
"""

STUBS = door.STUBS.replace("class WP_User {", "#[\\AllowDynamicProperties] class WP_User {").replace(
    "use MizzeySite\\Security\\StaffDoor;",
    EXTRA + "use MizzeySite\\Security\\StaffDoor;\nuse MizzeySite\\Security\\StaffChallenge;",
)


def run(body: str):
    original = door.STUBS
    door.STUBS = STUBS
    try:
        return door.run(body)
    finally:
        door.STUBS = original


CHALLENGE = ['login', 'wp-core-ui', 'wp-2fa-login', 'corex-login', 'corex-appearance-dark']


class TheChallengeIsDressed(unittest.TestCase):
    def test_k5_the_two_step_code_is_dressed_on_wp_2fa_challenge_screen_only(self) -> None:
        classes, head, plain, plain_head = run("""
            corex_branding();
            $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp']; $_REQUEST = $_POST;
            StaffChallenge::early();
            $classes = apply_filters('login_body_class', %s);
            $head = apply_filters('login_message', '');
            $GLOBALS['hooks'] = []; corex_branding();
            StaffChallenge::early();
            // A WP 2FA screen that is not the challenge (the grace or enrolment screen) has no wp-2fa-login class.
            $plain = apply_filters('login_body_class', ['login', 'wp-core-ui']);
            return [$classes, $head, $plain, apply_filters('login_message', '')];
        """ % _php(CHALLENGE))
        self.assertIn("mizzey-staff", classes)
        self.assertIn("mizzey-staff--challenge", classes)
        self.assertNotIn("corex-login", classes)
        self.assertEqual([], [c for c in classes if c.startswith("corex-appearance-")])
        self.assertIn("Enter your code", head)
        self.assertIn("Open your authenticator app and type the 6-digit code.", head)
        self.assertIn("Staff entrance", head)
        self.assertNotIn("corex-login__", head)
        self.assertNotIn("mizzey-staff", " ".join(plain))
        self.assertNotIn("mizzey-staff", plain_head)

    def test_the_backup_code_screen_has_its_own_head(self) -> None:
        classes, head = run("""
            $_GET = ['action' => 'backup_2fa', 'provider' => 'backup_codes', 'wp-auth-id' => '7', 'wp-auth-nonce' => 'abc']; $_REQUEST = $_GET; $_POST = [];
            StaffChallenge::early();
            return [apply_filters('login_body_class', %s), apply_filters('login_message', '')];
        """ % _php(CHALLENGE))
        self.assertIn("mizzey-staff--backup", classes)
        self.assertIn("Enter a backup code", head)
        self.assertIn("Type one of the backup codes you saved. Each code works once.", head)

    def test_an_email_code_an_interim_sign_in_or_another_page_stays_plain(self) -> None:
        counts = run("""
            $out = [];
            foreach ([
                ['wp-login.php', ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'email']],
                ['wp-login.php', ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp', 'interim-login' => '1']],
                ['admin-ajax.php', ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp']],
                ['wp-login.php', []],
            ] as [$page, $post]) {
                $GLOBALS['hooks'] = []; $GLOBALS['pagenow'] = $page; $_POST = $post; $_REQUEST = $post; $_GET = [];
                StaffChallenge::early();
                $out[] = count($GLOBALS['hooks']);
            }
            return $out;
        """)
        self.assertEqual([0, 0, 0, 0], counts)

    def test_after_the_password_the_users_own_method_decides_and_the_door_hands_over(self) -> None:
        totp, email = run("""
            eval('namespace WP2FA\\\\Admin\\\\Helpers; class User_Helper { public static function get_enabled_method_for_user($u) { return $u->method; } }');
            $out = [];
            foreach (['totp', 'email'] as $method) {
                $GLOBALS['hooks'] = []; $_POST = ['log' => 'nour.hassan@mizzey.com', 'pwd' => 'x']; $_REQUEST = ['action' => 'login'] + $_POST;
                StaffDoor::init(); StaffChallenge::register();
                $user = new WP_User(['edit_posts']); $user->method = $method; $user->display_name = 'Nour Hassan';
                do_action('wp_login', 'nour', $user);
                $out[] = apply_filters('login_body_class', ['login', 'wp-2fa-login']);
            }
            return $out;
        """)
        self.assertIn("mizzey-staff--challenge", totp)
        self.assertEqual(["login", "wp-2fa-login"], email)


class TheWords(unittest.TestCase):
    def test_wp_2fa_label_and_button_take_the_drawn_words(self) -> None:
        code, backup, button, other = run("""
            $out = [];
            foreach (['totp', 'backup_codes'] as $provider) {
                $GLOBALS['hooks'] = []; $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => $provider]; $_REQUEST = $_POST;
                StaffChallenge::early();
                apply_filters('login_body_class', ['wp-2fa-login']);
                $out[] = apply_filters('gettext', 'Verification Code:', 'Verification Code:', 'wp-2fa');
            }
            $out[] = apply_filters('wp_2fa_login_button_text', 'Log In');
            $out[] = apply_filters('gettext', 'Verification Code:', 'Verification Code:', 'default');
            return $out;
        """)
        self.assertEqual("6-digit code", code)
        self.assertEqual("Backup code", backup)
        self.assertEqual("Confirm", button)
        self.assertEqual("Verification Code:", other)

    def test_a_wrong_code_is_the_drawn_alert_and_names_nobody(self) -> None:
        code, backup, other = run("""
            $out = [];
            // WP 2FA prints the body class before its error: a code posted back and printed again is a refusal.
            foreach ([['totp', 'ERROR: Invalid verification code.', ['authcode' => '123456']], ['backup_codes', 'ERROR: Invalid backup code.', ['wp-2fa-backup-code' => '1234']], ['totp', 'Authentication failed.', []]] as [$provider, $error, $code]) {
                $GLOBALS['hooks'] = []; $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => $provider] + $code; $_REQUEST = $_POST;
                StaffChallenge::early();
                $out[] = [apply_filters('login_body_class', ['wp-2fa-login']), apply_filters('login_errors', $error)];
            }
            return $out;
        """)
        self.assertIn("mizzey-staff--wrong", code[0])
        self.assertIn('role="alert"', code[1])
        self.assertIn("That code is not right. Check the app and try again.", code[1])
        self.assertIn("mizzey-staff-alert__icon", code[1])
        self.assertIn("That backup code is not right. Check it and try again.", backup[1])
        self.assertIn("Authentication failed.", other[1])
        self.assertNotIn("mizzey-staff--wrong", other[0])


class TheLinks(unittest.TestCase):
    WRAP = ('</form><div class="backup-methods-wrap"><p class="backup-methods">'
            '<a href="https://store.test/corex-login/?action=backup_2fa&amp;provider=backup_codes&amp;wp-auth-nonce=abc">'
            '\n Or, use a backup code. Set by the owner\n</a></p></div>')

    def test_the_backup_link_keeps_wp_2fa_address_with_the_drawn_words(self) -> None:
        printed = run("""
            $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp']; $_REQUEST = $_POST;
            StaffChallenge::early();
            apply_filters('login_body_class', ['wp-2fa-login']);
            ob_start();
            do_action('wp_2fa_login_html_before_end', null, 'totp', 'abc');
            echo %s;
            do_action('wp_2fa_login_html_after_backup_providers', null, 'totp', 'abc', '/wp-admin/', 1);
            return ob_get_clean();
        """ % _php(self.WRAP))
        self.assertIn('href="https://store.test/corex-login/?action=backup_2fa&amp;provider=backup_codes&amp;wp-auth-nonce=abc"', printed)
        self.assertIn(">Use a backup code</a>", printed)
        self.assertNotIn("Set by the owner", printed)
        self.assertIn("Sign in as someone else", printed)
        self.assertIn('href="https://store.test/corex-login/"', printed)

    def test_the_backup_screen_links_back_to_the_six_digit_code_with_wp_2fa_own_values(self) -> None:
        printed = run("""
            $_GET = ['action' => 'backup_2fa', 'provider' => 'backup_codes', 'wp-auth-id' => '7', 'wp-auth-nonce' => 'abc']; $_REQUEST = $_GET; $_POST = [];
            StaffChallenge::early();
            apply_filters('login_body_class', ['wp-2fa-login']);
            $user = new WP_User([]); $user->ID = 7;
            ob_start();
            do_action('wp_2fa_login_html_before_end', $user, 'backup_codes', 'abc');
            echo '</form>';
            do_action('wp_2fa_login_html_after_backup_providers', $user, 'backup_codes', 'abc', '/wp-admin/', 1);
            return ob_get_clean();
        """)
        self.assertIn("Use the 6-digit code instead", printed)
        for part in ("action=backup_2fa", "provider=totp", "wp-auth-id=7", "wp-auth-nonce=abc", "rememberme=1"):
            self.assertIn(part, printed)
        self.assertIn("Sign in as someone else", printed)


class TheCardBeforeTheCode(unittest.TestCase):
    def test_gap1_the_card_keeps_initials_and_staff_member_and_never_prints_the_account_name(self) -> None:
        printed = run("""
            eval('namespace WP2FA\\\\Admin\\\\Helpers; class User_Helper { public static function get_enabled_method_for_user($u) { return "totp"; } }');
            $_POST = ['log' => 'nour.hassan@mizzey.com', 'pwd' => 'x']; $_REQUEST = $_POST;
            StaffChallenge::register();
            $user = new WP_User(['edit_posts']); $user->display_name = 'Nour Hassan'; $user->user_email = 'nour.hassan@mizzey.com';
            do_action('wp_login', 'nour', $user);
            apply_filters('login_body_class', ['wp-2fa-login']);
            ob_start(); do_action('login_header'); do_action('login_footer');
            return ob_get_clean();
        """)
        self.assertIn(">NH<", printed)
        self.assertIn("Staff member", printed)
        self.assertNotIn("Nour Hassan", printed)
        self.assertIn("Welcome in", printed)
        self.assertIn("mizzey-staff-bar", printed)

    def test_the_grace_screen_prints_no_card(self) -> None:
        printed = run("""
            $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp']; $_REQUEST = $_POST;
            StaffChallenge::early();
            apply_filters('login_body_class', ['login']);
            ob_start(); do_action('login_header'); do_action('login_footer');
            return ob_get_clean();
        """)
        self.assertEqual("", printed)


class TheFiles(unittest.TestCase):
    def test_k3_the_stylesheet_uses_tokens_and_logical_sides_only(self) -> None:
        css = re.sub(r"/\*.*?\*/", "", CSS.read_text(encoding="utf-8"), flags=re.S)
        css = re.sub(r"\((?:min|max)-width:\s*\d+px\)", "(breakpoint)", css)
        self.assertIsNone(re.search(r"#[0-9a-fA-F]{3,8}\b", css), "a colour that is not a token")
        self.assertIsNone(re.search(r"\b(?:rgba?|hsla?)\(", css), "a colour that is not a token")
        self.assertIsNone(re.search(r"\b\d*\.?\d+(?:px|rem|em)\b", css), "a size that is not a token")
        self.assertIsNone(re.search(r"(?:^|[\s;{])(?:left|right|top|bottom|(?:margin|padding|border)-(?:left|right|top|bottom)|width|height)\s*:", css),
                          "a physical side")
        self.assertIn("prefers-reduced-motion", css)

    def test_k3_every_token_exists_and_staff_ones_stay_scoped(self) -> None:
        theme_css = ROOT / "mizzey-theme" / "assets" / "css"
        shared = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (theme_css / "tokens.css").read_text(encoding="utf-8")))
        scoped = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (theme_css / "tokens-staff.css").read_text(encoding="utf-8")))
        used = set(re.findall(r"var\((--mizzey-[a-z0-9-]+)", CSS.read_text(encoding="utf-8")))
        self.assertEqual(set(), used - shared - scoped)
        self.assertIn("--mizzey-motion-duration-staff-welcome", used & scoped)

    def test_the_door_script_leaves_the_challenge_to_its_own_script(self) -> None:
        self.assertIn("mizzey-staff--challenge", DOOR_JS.read_text(encoding="utf-8"))
        source = CLASS.read_text(encoding="utf-8")
        self.assertIn("staff-challenge.js", source)
        self.assertIn("wp_dequeue_script('mizzey-staff-door')", source)

    def test_the_script_imports_nothing_posts_once_and_names_only_a_signed_in_page(self) -> None:
        js = JS.read_text(encoding="utf-8")
        self.assertNotRegex(js, r"\bimport\b|\brequire\(")
        self.assertEqual(1, js.count("fetch("), "one request per press")
        self.assertIn("redirected", js, "the welcome waits for WordPress's own redirect after both factors")
        self.assertIn("display-name", js, "the name is read from the signed-in page only")
        self.assertIn("prefers-reduced-motion", js)

    def test_no_em_dash(self) -> None:
        for path in (CLASS, CSS, JS):
            self.assertNotIn("\u2014", path.read_text(encoding="utf-8"), path.name)

    def test_k3_every_word_is_in_the_catalogue_and_translated(self) -> None:
        source = CLASS.read_text(encoding="utf-8")
        words = set(re.findall(r"(?:__|esc_html__|esc_attr__)\('((?:[^'\\]|\\.)+)', 'mizzey-site'\)", source))
        self.assertGreater(len(words), 10)
        pot, po = door.POT.read_text(encoding="utf-8"), door.PO.read_text(encoding="utf-8")
        for word in words:
            entry = 'msgid "' + word.replace("\\'", "'").replace('"', '\\"') + '"'
            self.assertIn(entry, pot, word)
            block = po.split(entry, 1)
            self.assertEqual(2, len(block), word)
            self.assertNotRegex(block[1].split("\n\n", 1)[0], r'msgstr(?:\[\d\])? ""\n(?!")', word)


def _php(value) -> str:
    if isinstance(value, list):
        return "[" + ", ".join(_php(v) for v in value) + "]"
    return "'" + str(value).replace("\\", "\\\\").replace("'", "\\'") + "'"


if __name__ == "__main__":
    unittest.main()
