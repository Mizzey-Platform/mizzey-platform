"""The staff door: WordPress's own sign-in screen dressed as C1-Staff-Sign-In (spec 078, slice 1).

`MizzeySite\\Security\\StaffDoor` changes only what the supported wp-login hooks hand it, so each part is checked here
with WordPress's functions stood in by plain PHP: the notices (AC-3, AC-4, FR-006), the language link (FR-003), the
wrong entrance (AC-7, open design gap 6) and the card's initials. The stylesheet and the script are read as text: tokens
and logical sides only (K-3), no em dash, and the script imports nothing.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
CLASS = SRC / "Security" / "StaffDoor.php"
CSS = ROOT / "mizzey-site" / "assets" / "staff-door.css"
JS = ROOT / "mizzey-site" / "assets" / "staff-door.js"
POT = ROOT / "mizzey-site" / "languages" / "mizzey-site.pot"
PO = ROOT / "mizzey-site" / "languages" / "mizzey-site-ar.po"

STUBS = r"""
define('ABSPATH', __DIR__);
class WP_Error {
    public array $errors = []; public array $error_data = [];
    public function __construct($code = '', $message = '', $data = '') { if ($code !== '') { $this->add($code, $message, $data); } }
    public function add($code, $message, $data = '') { $this->errors[$code][] = $message; if ($data !== '') { $this->error_data[$code] = $data; } }
    public function get_error_code() { $codes = array_keys($this->errors); return $codes[0] ?? ''; }
    public function get_error_codes() { return array_keys($this->errors); }
    public function get_error_message($code = '') { $code = $code ?: $this->get_error_code(); return $this->errors[$code][0] ?? ''; }
    public function get_error_data($code = '') { $code = $code ?: $this->get_error_code(); return $this->error_data[$code] ?? null; }
    public function has_errors() { return [] !== $this->errors; }
}
class WP_User { public array $caps; public function __construct(array $caps) { $this->caps = $caps; } }
function user_can($user, $cap) { return in_array($cap, $user->caps, true); }
function __($text, $domain = 'default') { return $text; }
function _x($text, $context, $domain = 'default') { return $text; }
function esc_html__($text, $domain = 'default') { return htmlspecialchars($text, ENT_QUOTES); }
function _n($one, $many, $n, $domain = 'default') { return 1 === $n ? $one : $many; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_url($url) { return (string) $url; }
function wp_json_encode($value) { return json_encode($value, JSON_UNESCAPED_UNICODE); }
function admin_url($path = '') { return 'https://store.test/wp-admin/' . $path; }
function wc_get_page_permalink($page) { return 'https://store.test/my-account/'; }
function add_query_arg($key, $value, $url) { return $url . (str_contains($url, '?') ? '&' : '?') . $key . '=' . rawurlencode($value); }
function remove_query_arg($key, $url) { return preg_replace('/([?&])' . $key . '=[^&]*&?/', '$1', $url); }
require $argv[1] . '/Security/SignInMessages.php';
require $argv[1] . '/Security/StaffDoor.php';
use MizzeySite\Security\StaffDoor;
$out = (function () use ($argv) {
""" + "\n"

END = "\n})();\necho json_encode($out, JSON_UNESCAPED_UNICODE);\n"


def run(body: str, *args: str):
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", STUBS + body + END, str(SRC), *args], capture_output=True, text=True,
                          encoding="utf-8")
    if done.returncode != 0 or not done.stdout.strip():
        raise AssertionError(done.stderr or done.stdout or "no output")
    return json.loads(done.stdout)


class TheNotices(unittest.TestCase):
    def test_ac3_unknown_email_and_wrong_password_get_the_same_notice_and_keep_the_email(self) -> None:
        answers = run("""
            $out = [];
            foreach (['authentication_failed', 'invalid_username', 'invalid_email', 'incorrect_password', 'empty_password'] as $code) {
                [$state, $errors] = StaffDoor::refusal(new WP_Error($code, 'core words'), null);
                $out[$code] = [$state, $errors->get_error_codes(), $errors->get_error_message()];
            }
            return $out;
        """)
        first = answers["authentication_failed"]
        for code, answer in answers.items():
            self.assertEqual(first, answer, code)
        state, codes, words = first
        self.assertEqual("wrong", state)
        # WordPress keeps the typed email only for these codes (wp-login.php), so every refusal keeps it alike.
        self.assertEqual(["incorrect_password"], codes)
        self.assertEqual("Those details do not match. Check both and try again.", words)

    def test_ac4_the_lock_says_the_real_wait_rounded_up_or_try_again_later(self) -> None:
        words = run("""
            return [StaffDoor::lockWords(14 * 60), StaffDoor::lockWords(13 * 60 + 1), StaffDoor::lockWords(60),
                StaffDoor::lockWords(61), StaffDoor::lockWords(30), StaffDoor::lockWords(null),
                StaffDoor::readerWords(14 * 60), StaffDoor::readerWords(null)];
        """)
        self.assertEqual([
            "Too many attempts. Try again in 14 minutes.",
            "Too many attempts. Try again in 14 minutes.",
            "Too many attempts. Try again in 1 minute.",
            "Too many attempts. Try again in 2 minutes.",
            "Too many attempts. Try again in less than a minute.",
            "Too many attempts. Try again later.",
            "Try again in 14 minutes",
            "Try again later",
        ], words)

    def test_ac4_the_lock_keeps_the_email_and_names_no_account(self) -> None:
        state, codes, words = run("""
            [$state, $errors] = StaffDoor::refusal(new WP_Error('corex_login_locked', 'Reset your password <a>'), 600);
            return [$state, $errors->get_error_codes(), $errors->get_error_message()];
        """)
        self.assertEqual("locked", state)
        self.assertEqual(["incorrect_password"], codes)
        self.assertEqual("Too many attempts. Try again in 10 minutes.", words)

    def test_signed_out_and_session_expired_are_quiet_status_notices(self) -> None:
        answers = run("""
            $out = [];
            foreach (['loggedout', 'expired'] as $code) {
                [$state, $errors] = StaffDoor::refusal(new WP_Error($code, 'core', 'message'), null);
                $out[] = [$state, $errors->get_error_code(), $errors->get_error_data(), $errors->get_error_message()];
            }
            return $out;
        """)
        self.assertEqual(["signed-out", "loggedout", "message", "You are signed out. See you next shift."], answers[0])
        self.assertEqual(["expired", "expired", "message",
                          "Your session ended after a quiet while. Sign in to carry on where you were."], answers[1])

    def test_other_errors_pass_unchanged(self) -> None:
        state, code = run("""
            [$state, $errors] = StaffDoor::refusal(new WP_Error('mizzey_suspended', 'x'), null);
            return [$state, $errors->get_error_code()];
        """)
        self.assertEqual(["", "mizzey_suspended"], [state, code])

    def test_each_notice_has_its_role_and_a_hidden_icon(self) -> None:
        html = run("""
            return [StaffDoor::notice('wrong', 'A'), StaffDoor::notice('locked', 'B'),
                StaffDoor::notice('signed-out', 'C'), StaffDoor::notice('expired', 'D')];
        """)
        for markup, role in zip(html, ["alert", "alert", "status", "status"]):
            self.assertIn(f'role="{role}"', markup)
            self.assertIn('aria-hidden="true"', markup)
            self.assertIn("<svg", markup)


class TheLanguageLink(unittest.TestCase):
    def test_english_offers_arabic_and_arabic_offers_english_keeping_the_return(self) -> None:
        en, ar = run("""
            $url = 'https://store.test/wp-login.php?redirect_to=%2Fwp-admin%2F&wp_lang=en_US';
            return [StaffDoor::languageLink($url, false), StaffDoor::languageLink($url, true)];
        """)
        self.assertIn('lang="ar"', en)
        self.assertIn("العربية", en)
        self.assertIn("redirect_to=%2Fwp-admin%2F", en)
        self.assertIn("wp_lang=ar", en)
        self.assertNotIn("wp_lang=en_US", en)
        self.assertIn('lang="en"', ar)
        self.assertIn(">English<", ar)
        self.assertIn("wp_lang=en_US", ar)


class TheWrongEntrance(unittest.TestCase):
    def test_ac7_a_shopper_goes_to_my_account_and_staff_keep_their_way(self) -> None:
        answers = run("""
            $admin = 'https://store.test/wp-admin/';
            return [
                StaffDoor::entrance($admin, new WP_User(['read'])),
                StaffDoor::entrance($admin . 'post.php', new WP_User(['read'])),
                StaffDoor::entrance($admin, new WP_User(['read', 'edit_posts'])),
                StaffDoor::entrance($admin, new WP_User(['read', 'manage_woocommerce'])),
                StaffDoor::entrance('https://store.test/cart/', new WP_User(['read'])),
                StaffDoor::entrance($admin, new WP_Error('incorrect_password', 'x')),
            ];
        """)
        self.assertEqual([
            "https://store.test/my-account/",
            "https://store.test/my-account/",
            "https://store.test/wp-admin/",
            "https://store.test/wp-admin/",
            "https://store.test/cart/",
            "https://store.test/wp-admin/",
        ], answers)


class TheCard(unittest.TestCase):
    def test_typing_prints_initials_from_the_email_only(self) -> None:
        self.assertEqual(["NH", "N", "NH", "", ""], run("""
            return [StaffDoor::initials('nour.hassan@mizzey.com'), StaffDoor::initials('nour@x'),
                StaffDoor::initials('nour_hassan_ali'), StaffDoor::initials(''), StaffDoor::initials('@x')];
        """))

    def test_the_card_and_reader_are_pictures_hidden_from_assistive_technology(self) -> None:
        html = run("return StaffDoor::aside('', null, 'https://store.test/my-account/', 'https://store.test/logo.png');")
        self.assertIn('aria-hidden="true"', html.split(">", 1)[0])
        self.assertIn('dir="ltr"', html)
        self.assertIn("Your name", html)
        self.assertIn("Staff only", html)
        self.assertNotIn('id="', html)
        named = run("return StaffDoor::aside('nour.hassan@mizzey.com', 840, '', '');")
        self.assertIn(">NH<", named)
        self.assertIn("Staff member", named)
        self.assertIn("Try again in 14 minutes", named)


class TheFiles(unittest.TestCase):
    def test_k3_the_stylesheet_uses_tokens_and_logical_sides_only(self) -> None:
        css = re.sub(r"/\*.*?\*/", "", CSS.read_text(encoding="utf-8"), flags=re.S)
        css = re.sub(r"\((?:min|max)-width:\s*\d+px\)", "(breakpoint)", css)  # a breakpoint cannot read a token
        self.assertIsNone(re.search(r"#[0-9a-fA-F]{3,8}\b", css), "a colour that is not a token")
        self.assertIsNone(re.search(r"\b(?:rgba?|hsla?)\(", css), "a colour that is not a token")
        self.assertIsNone(re.search(r"\b\d*\.?\d+(?:px|rem|em)\b", css), "a size that is not a token")
        self.assertIsNone(re.search(r"(?:^|[\s;{])(?:left|right|top|bottom|(?:margin|padding|border)-(?:left|right|top|bottom)|width|height)\s*:", css),
                          "a physical side")
        self.assertIn("prefers-reduced-motion", css)
        self.assertIn(":focus-visible", css)

    def test_k3_every_token_the_stylesheet_reads_exists_and_staff_ones_stay_off_the_storefront(self) -> None:
        # The staff door's own tokens are scoped (D-21 byte budgets): tokens-staff.css, loaded by the staff door only.
        theme_css = ROOT / "mizzey-theme" / "assets" / "css"
        shared = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (theme_css / "tokens.css").read_text(encoding="utf-8")))
        scoped = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (theme_css / "tokens-staff.css").read_text(encoding="utf-8")))
        used = set(re.findall(r"var\((--mizzey-[a-z0-9-]+)", CSS.read_text(encoding="utf-8")))
        self.assertEqual(set(), used - shared - scoped, "a token the staff door reads but no sheet defines")
        self.assertEqual(set(), {n for n in shared if "staff" in n}, "a staff token reached the storefront's tokens.css")
        self.assertIn("--mizzey-opacity-staff-watermark", used & scoped)

    def test_the_staff_door_loads_its_scoped_tokens_before_its_stylesheet(self) -> None:
        source = CLASS.read_text(encoding="utf-8")
        self.assertIn("['fonts', 'tokens', 'tokens-staff']", source)
        self.assertRegex(source, r"wp_enqueue_style\('mizzey-staff-door', [^;]+, \$first,")

    def test_the_script_imports_nothing_and_never_resends_a_password(self) -> None:
        js = JS.read_text(encoding="utf-8")
        self.assertNotRegex(js, r"\bimport\b|\brequire\(")
        self.assertEqual(1, js.count("fetch("), "one request per press")

    def test_no_em_dash_in_any_staff_door_file(self) -> None:
        for path in (CLASS, CSS, JS):
            self.assertNotIn("\u2014", path.read_text(encoding="utf-8"), path.name)

    def test_k3_every_word_is_in_the_catalogue_and_translated(self) -> None:
        source = CLASS.read_text(encoding="utf-8")
        words = set(re.findall(r"(?:__|esc_html__|esc_attr__)\('((?:[^'\\]|\\.)+)', 'mizzey-site'\)", source))
        words |= set(re.findall(r"_n\(\s*'((?:[^'\\]|\\.)+)',", source))
        self.assertGreater(len(words), 15)
        pot, po = POT.read_text(encoding="utf-8"), PO.read_text(encoding="utf-8")
        for word in words:
            entry = 'msgid "' + word.replace("\\'", "'").replace('"', '\\"') + '"'
            self.assertIn(entry, pot, word)
            block = po.split(entry, 1)
            self.assertEqual(2, len(block), word)
            self.assertNotRegex(block[1].split("\n\n", 1)[0], r'msgstr(?:\[\d\])? ""\n(?!")', word)


if __name__ == "__main__":
    unittest.main()
