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
# The Signed in welcome, shared by the door and the challenge (its script and the door's stylesheet).
WELCOME_JS = ROOT / "mizzey-site" / "assets" / "staff-welcome.js"
DOOR_CSS = ROOT / "mizzey-site" / "assets" / "staff-door.css"

EXTRA = r"""
function wp_login_url($redirect = '') { return 'https://store.test/corex-login/'; }
function set_url_scheme($url) { return $url; }
function urlencode_deep($value) { return is_array($value) ? array_map('urlencode_deep', $value) : rawurlencode((string) $value); }
function add_query_args_all(array $args, string $url) { foreach ($args as $k => $v) { $url = add_query_arg($k, $v, $url); } return $url; }
$GLOBALS['pagenow'] = 'wp-login.php';
function get_userdata($id) {
    if (isset($GLOBALS['users'][(int) $id])) { return $GLOBALS['users'][(int) $id]; }
    if (7 !== (int) $id) { return false; }
    $user = new WP_User(['edit_posts']); $user->ID = 7; $user->user_email = 'nour.hassan@mizzey.com'; $user->display_name = 'Nour Hassan';
    return $user;
}
function wp_script_is($handle, $list = 'enqueued') { return in_array($handle, $GLOBALS['scripts'] ?? [], true); }
// WP 2FA's own calls, as its Login, Backup_Codes and WP2FA classes answer them; a test sets the answers in $GLOBALS['wp2fa'].
function wp2fa_stand_in() {
    eval('namespace WP2FA\\Authenticator; class Login {
        public static function verify_login_nonce($id, $nonce) { return in_array($nonce, $GLOBALS["wp2fa"]["nonces"] ?? [], true); }
        public static function is_allowed_login_provider($user, string $provider): bool { return in_array($provider, $GLOBALS["wp2fa"]["allowed"] ?? [], true); }
    }');
    eval('namespace WP2FA\\Admin\\Helpers; class User_Helper {
        public static function get_enabled_method_for_user($u) { if (isset($GLOBALS["wp2fa"]["throw"])) { throw new \\Error("broken"); } return $GLOBALS["wp2fa"]["method"] ?? "totp"; }
        public static function get_user_role($u) { return "shop_manager"; }
    }');
    eval('namespace WP2FA\\Methods; class Backup_Codes { public static function are_backup_codes_enabled_for_role($r) { return $GLOBALS["wp2fa"]["backup"] ?? true; } }');
    eval('namespace WP2FA; class WP2FA { public static function get_wp2fa_general_setting($k, $d = false) { return $GLOBALS["wp2fa"]["settings"][$k] ?? false; } }');
}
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

    def test_the_welcome_motion_is_shared_from_the_door_stylesheet_with_a_reduced_motion_rest(self) -> None:
        css = DOOR_CSS.read_text(encoding="utf-8")
        self.assertIn("@keyframes mizzey-staff-welcome", css)
        self.assertIn("@keyframes mizzey-staff-reader-welcome", css)
        self.assertRegex(css, r"@media \(prefers-reduced-motion: reduce\) \{\s*html\.mizzey-staff-welcome \.mizzey-staff-card,\s*html\.mizzey-staff-welcome \.mizzey-staff-aside \{\s*animation: none;")
        # Through the slot: the reader's front and the slot's copy lie over the card only while the welcome moves, never in
        # reduced motion, and they fade in over the drop.
        self.assertRegex(css, r"@media \(prefers-reduced-motion: no-preference\) \{\s*html\.mizzey-staff-welcome \.mizzey-staff-reader::before,\s*html\.mizzey-staff-welcome \.mizzey-staff-reader::after \{")
        self.assertIn("@keyframes mizzey-staff-cover", css)
        self.assertNotIn("staff-card-rest", css, "no unused rest token")
        self.assertNotIn("mizzey-staff-welcome", CSS.read_text(encoding="utf-8"), "one copy of the welcome")

    def test_k3_every_token_exists_and_staff_ones_stay_scoped(self) -> None:
        theme_css = ROOT / "mizzey-theme" / "assets" / "css"
        shared = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (theme_css / "tokens.css").read_text(encoding="utf-8")))
        scoped = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (theme_css / "tokens-staff.css").read_text(encoding="utf-8")))
        used = set(re.findall(r"var\((--mizzey-[a-z0-9-]+)", CSS.read_text(encoding="utf-8")))
        self.assertEqual(set(), used - shared - scoped)
        door = set(re.findall(r"var\((--mizzey-[a-z0-9-]+)", DOOR_CSS.read_text(encoding="utf-8")))
        self.assertIn("--mizzey-motion-duration-staff-welcome", door & scoped)

    def test_the_door_script_leaves_the_challenge_to_its_own_script(self) -> None:
        self.assertIn("mizzey-staff--challenge", DOOR_JS.read_text(encoding="utf-8"))
        source = CLASS.read_text(encoding="utf-8")
        self.assertIn("staff-challenge.js", source)
        self.assertIn("wp_dequeue_script('mizzey-staff-door')", source)
        # Both scripts depend on the one shared welcome; it prints only when one of them is printed.
        self.assertIn("['mizzey-staff-welcome']", source)
        door_source = door.CLASS.read_text(encoding="utf-8")
        self.assertIn("wp_register_script('mizzey-staff-welcome'", door_source)
        self.assertIn("plugins_url('assets/staff-door.js', $main), ['mizzey-staff-welcome']", door_source)
        for script in (JS, DOOR_JS):
            self.assertIn("window.mizzeyStaffWelcome", script.read_text(encoding="utf-8"), script.name)

    def test_the_script_imports_nothing_posts_once_and_names_only_a_signed_in_page(self) -> None:
        js = JS.read_text(encoding="utf-8")
        self.assertNotRegex(js, r"\bimport\b|\brequire\(")
        self.assertEqual(1, js.count("fetch("), "one request per press")
        welcome = WELCOME_JS.read_text(encoding="utf-8")
        self.assertNotRegex(welcome, r"\bimport\b|\brequire\(|fetch\(")
        self.assertIn("redirected", welcome, "the welcome waits for WordPress's own redirect after both factors")
        self.assertIn("display-name", welcome, "the name is read from the signed-in page only")
        self.assertIn("prefers-reduced-motion", welcome)

    def test_no_em_dash(self) -> None:
        for path in (CLASS, CSS, JS, WELCOME_JS):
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


COREX_GUARD = ROOT.parent.parent / "app" / "wp" / "wp-content" / "plugins" / "corex-config" / "src" / "Security" / "LoginProtection" / "LoginRouteGuard.php"


def corex_serves_the_slug_at() -> int:
    """The wp_loaded priority at which CoreX's LoginRouteGuard requires wp-login.php for the custom slug and exits."""
    if COREX_GUARD.is_file():
        found = re.search(r"add_action\('wp_loaded', \[\$this, 'serveRequest'\], (-?\d+)\)", COREX_GUARD.read_text(encoding="utf-8"))
        if found:
            return int(found.group(1))
    return 1


class TheFixRound(unittest.TestCase):
    def test_b1_the_challenge_is_known_before_corex_serves_the_custom_slug(self) -> None:
        at = corex_serves_the_slug_at()
        seen = run("""
            $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp', 'authcode' => '123456']; $_REQUEST = $_POST;
            StaffChallenge::register();
            $seen = null;
            // CoreX requires wp-login.php here and exits: everything printed comes from what is known by now.
            add_action('wp_loaded', static function () use (&$seen) { $seen = apply_filters('login_body_class', ['wp-2fa-login']); }, %d);
            do_action('wp_loaded');
            return $seen;
        """ % at)
        self.assertIn("mizzey-staff--challenge", seen)
        self.assertIn("mizzey-staff--wrong", seen)

    def test_s1_a_broken_wp_2fa_call_after_the_password_never_ends_the_request(self) -> None:
        later, classes = run("""
            wp2fa_stand_in(); $GLOBALS['wp2fa'] = ['throw' => true];
            $_POST = ['log' => 'nour.hassan@mizzey.com', 'pwd' => 'x']; $_REQUEST = $_POST;
            StaffChallenge::register();
            $later = false;
            add_action('wp_login', static function () use (&$later) { $later = true; }, 20);
            do_action('wp_login', 'nour', get_userdata(7));
            return [$later, apply_filters('login_body_class', ['wp-2fa-login'])];
        """)
        self.assertTrue(later, "WP 2FA's own wp_login (priority 20) still runs")
        self.assertEqual(["wp-2fa-login"], classes)

    def test_s3_the_refusal_follows_the_posted_code_not_wp_2fa_words(self) -> None:
        wrong, other = run("""
            $out = [];
            foreach ([['authcode' => '123456'], []] as $code) {
                $GLOBALS['hooks'] = []; $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp'] + $code; $_REQUEST = $_POST;
                StaffChallenge::early();
                apply_filters('login_body_class', ['wp-2fa-login']);
                $out[] = apply_filters('login_errors', 'Code non valide.');
            }
            return $out;
        """)
        self.assertIn("That code is not right. Check the app and try again.", wrong)
        self.assertIn("Code non valide.", other)
        self.assertNotIn("That code is not right", other)

    def test_m2_nothing_is_dressed_before_wp_2fa_prints_its_challenge(self) -> None:
        before, during = run("""
            $out = [];
            // WP 2FA's login_html adds its body class just before login_header(); its login script is not registered
            // then (only with its REST setting, at login_enqueue_scripts PHP_INT_MAX), so it is no signal.
            foreach ([false, true] as $printing) {
                $GLOBALS['hooks'] = []; $GLOBALS['scripts'] = []; $GLOBALS['dequeued'] = [];
                $_POST = ['wp-auth-id' => '7', 'wp-auth-nonce' => 'abc', 'provider' => 'totp']; $_REQUEST = $_POST;
                StaffChallenge::early();
                if ($printing) { add_filter('login_body_class', static function ($c) { $c[] = 'wp-2fa-login'; return $c; }, 10, 2); }
                do_action('login_enqueue_scripts');
                $out[] = [apply_filters('login_title', 'Log In'), apply_filters('login_headerurl', 'https://wordpress.org/'),
                    apply_filters('wp_2fa_login_button_text', 'Log In'), $GLOBALS['dequeued'], apply_filters('login_errors', 'x')];
            }
            return $out;
        """)
        self.assertEqual(["Log In", "https://wordpress.org/", "Log In", [], "x"], before)
        self.assertIn("Staff door", during[0])
        self.assertEqual("Confirm", during[2])
        self.assertIn("script:mizzey-staff-door", during[3])

    def test_m3_the_dress_follows_the_provider_wp_2fa_resolves(self) -> None:
        refused_backup, other_method = run("""
            wp2fa_stand_in(); $out = [];
            foreach ([['allowed' => ['totp'], 'method' => 'totp', 'p' => 'backup_codes'], ['allowed' => ['email'], 'method' => 'email', 'p' => 'totp']] as $case) {
                $GLOBALS['hooks'] = []; $GLOBALS['wp2fa'] = $case;
                $_GET = ['action' => 'backup_2fa', 'provider' => $case['p'], 'wp-auth-id' => '7', 'wp-auth-nonce' => 'abc']; $_REQUEST = $_GET; $_POST = [];
                StaffChallenge::early();
                $out[] = apply_filters('login_body_class', ['wp-2fa-login']);
            }
            return $out;
        """)
        self.assertIn("mizzey-staff--challenge", refused_backup)
        self.assertNotIn("mizzey-staff--backup", refused_backup)
        self.assertEqual(["wp-2fa-login"], other_method)

    def test_m4_the_card_keeps_the_initials_on_every_later_request_from_wp_2fa_own_id(self) -> None:
        good, stale = run("""
            wp2fa_stand_in(); $out = [];
            foreach (['N1', 'stale'] as $nonce) {
                $GLOBALS['hooks'] = []; $GLOBALS['wp2fa'] = ['allowed' => ['totp', 'backup_codes'], 'nonces' => ['N1']];
                $_GET = ['action' => 'backup_2fa', 'provider' => 'backup_codes', 'wp-auth-id' => '7', 'wp-auth-nonce' => $nonce]; $_REQUEST = $_GET; $_POST = [];
                StaffChallenge::early();
                apply_filters('login_body_class', ['wp-2fa-login']);
                ob_start(); do_action('login_footer'); $out[] = ob_get_clean();
            }
            return $out;
        """)
        self.assertIn(">NH<", good)
        self.assertIn("Staff member", good)
        self.assertNotIn("Nour Hassan", good)
        self.assertNotIn(">NH<", stale)

    def test_m6_wp_2fa_rest_mode_leaves_the_press_to_wp_2fa(self) -> None:
        native, rest = run("""
            wp2fa_stand_in(); $out = [];
            foreach ([false, true] as $on) { $GLOBALS['wp2fa'] = ['settings' => ['enable_rest' => $on]]; $out[] = StaffChallenge::inPlace(); }
            return $out;
        """)
        self.assertTrue(native)
        self.assertFalse(rest)


def _php(value) -> str:
    if isinstance(value, list):
        return "[" + ", ".join(_php(v) for v in value) + "]"
    return "'" + str(value).replace("\\", "\\\\").replace("'", "\\'") + "'"


if __name__ == "__main__":
    unittest.main()
