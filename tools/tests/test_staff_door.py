"""The staff door: WordPress's own sign-in screen dressed as C1-Staff-Sign-In (spec 078, slice 1).

`MizzeySite\\Security\\StaffDoor` changes only what the supported wp-login hooks hand it, so each part is checked here
with WordPress's functions stood in by plain PHP: the notices (AC-3, AC-4, FR-006), the language link (FR-003), the
shopper at the staff door (AC-7, amended by spec 070) and the card's initials. The stylesheet and the script are read as text: tokens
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
    public function remove($code) { unset($this->errors[$code], $this->error_data[$code]); }
}
class WP_User { public array $caps; public function __construct(array $caps) { $this->caps = $caps; } }
function user_can($user, $cap) { return in_array($cap, $user->caps, true); }
function __($text, $domain = 'default') { return $text; }
function is_rtl() { return !empty($GLOBALS['rtl']); }
function wp_parse_auth_cookie($c = '', $s = '') { return $GLOBALS['cookie'] ?? false; }
function wp_hash($d, $s = 'auth') { return hash_hmac('md5', $d, 'salt-' . $s); }
function get_user_by($f, $v) { return $GLOBALS['users'][$v] ?? false; }
function _x($text, $context, $domain = 'default') { return $text; }
function esc_html__($text, $domain = 'default') { return htmlspecialchars($text, ENT_QUOTES); }
function _n($one, $many, $n, $domain = 'default') { return 1 === $n ? $one : $many; }
function _nx($one, $many, $n, $context, $domain = 'default') { return 1 === $n ? $one : $many; }
function esc_html_x($text, $context, $domain = 'default') { return htmlspecialchars($text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_url($url) { return (string) $url; }
function wp_json_encode($value) { return json_encode($value, JSON_UNESCAPED_UNICODE); }
function admin_url($path = '') { return 'https://store.test/wp-admin/' . $path; }
function wc_get_page_id($page) { return 11; }
function get_permalink($id) { return 'https://store.test/' . (12 === $id ? 'hesabi' : 'my-account') . '/'; }
function add_query_arg($key, $value, $url) { return $url . (str_contains($url, '?') ? '&' : '?') . $key . '=' . rawurlencode($value); }
function remove_query_arg($key, $url) { return preg_replace('/([?&])' . $key . '=[^&]*&?/', '$1', $url); }
$GLOBALS['hooks'] = []; $GLOBALS['done'] = []; $GLOBALS['dequeued'] = []; $GLOBALS['moved'] = null;
function add_filter($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['hooks'][$hook][$priority][] = [$callback, $args]; return true; }
function add_action($hook, $callback, $priority = 10, $args = 1) { return add_filter($hook, $callback, $priority, $args); }
function remove_filter($hook, $callback, $priority = 10) {
    foreach ($GLOBALS['hooks'][$hook][$priority] ?? [] as $i => $entry) { if ($entry[0] === $callback) { unset($GLOBALS['hooks'][$hook][$priority][$i]); return true; } }
    return false;
}
function remove_action($hook, $callback, $priority = 10) { return remove_filter($hook, $callback, $priority); }
function apply_filters($hook, $value, ...$rest) {
    if ('wpml_permalink' === $hook && null !== $GLOBALS['moved']) { return ($GLOBALS['moved'])($value, $rest[0]); }
    $all = $GLOBALS['hooks'][$hook] ?? []; ksort($all);
    foreach ($all as $entries) { foreach ($entries as [$callback, $args]) { $value = $callback(...array_slice([$value, ...$rest], 0, $args)); } }
    return $value;
}
function do_action($hook, ...$rest) { $GLOBALS['done'][$hook] = ($GLOBALS['done'][$hook] ?? 0) + 1; apply_filters($hook, ...($rest ?: [null])); }
function did_action($hook) { return $GLOBALS['done'][$hook] ?? 0; }
function owned($hook) { $n = 0; foreach ($GLOBALS['hooks'][$hook] ?? [] as $entries) { foreach ($entries as [$cb]) { if ((is_array($cb) && str_contains((string) $cb[0], 'StaffDoor')) || $cb instanceof Closure) { $n++; } } } return $n; }
function sanitize_key($key) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key)); }
function wp_unslash($value) { return $value; }
function home_url($path = '') { return 'https://store.test' . $path; }
function determine_locale() { return $GLOBALS['locale'] ?? 'en_US'; }
function get_bloginfo($what = '', $filter = '') { return 'Mizzey'; }
function wp_lostpassword_url() { return 'https://store.test/corex-login/?action=lostpassword'; }
function wp_dequeue_style($handle) { $GLOBALS['dequeued'][] = 'style:' . $handle; }
function wp_dequeue_script($handle) { $GLOBALS['dequeued'][] = 'script:' . $handle; }
function get_stylesheet_directory() { return __DIR__ . '/no-theme'; }
function get_stylesheet_directory_uri() { return 'https://store.test/theme'; }
function plugins_url($path, $main) { return 'https://store.test/plugin/' . $path; }
function wp_enqueue_style(...$args) {}
function wp_enqueue_script(...$args) {}
function wp_register_script(...$args) {}
function wp_strip_all_tags($html) { return trim(strip_tags((string) $html)); }
function wp_kses_post($html) { return $html; }
function corex_branding() {
    add_action('login_enqueue_scripts', static function () { $GLOBALS['enqueued'] = 'corex-admin-login'; }, 20);
    add_filter('login_body_class', static function ($c) { $c[] = 'corex-login'; $c[] = 'corex-appearance-dark'; return $c; });
    add_filter('login_message', static fn ($m) => '<p class="corex-login__subtitle">Sign in to your workspace</p><div class="corex-login__sso"><button type="button" class="corex-login__sso-btn" disabled>SSO</button><div class="corex-login__divider"><span>or</span></div></div>' . $m);
}
require $argv[1] . '/Security/SignInMessages.php';
require $argv[1] . '/Security/StaffDoor.php';
require $argv[1] . '/Security/StaffChallenge.php';
require $argv[1] . '/Security/StaffReset.php';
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
        self.assertEqual('Those details do not match. Customers sign in from <a href="https://store.test/my-account/">My Account</a>.', words)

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
        self.assertEqual(["notice", "mizzey_suspended"], [state, code])
        self.assertEqual("", run("return StaffDoor::refusal(new WP_Error(), null)[0];"))

    def test_each_notice_has_its_role_and_a_hidden_icon(self) -> None:
        html = run("""
            return [StaffDoor::notice('wrong', 'A'), StaffDoor::notice('locked', 'B'),
                StaffDoor::notice('signed-out', 'C'), StaffDoor::notice('expired', 'D')];
        """)
        for markup, role in zip(html, ["alert", "alert", "status", "status"]):
            self.assertIn(f'role="{role}"', markup)
            self.assertIn('aria-hidden="true"', markup)

    def test_s1_the_icon_survives_wp_kses_post_because_the_stylesheet_draws_it(self) -> None:
        # wp-login prints notices through wp_kses_post, which strips an inline <svg>: the icon is a CSS mask instead.
        markup = run("return StaffDoor::notice('wrong', 'A');")
        self.assertNotIn("<svg", markup)
        self.assertIn('class="mizzey-staff-notice__icon"', markup)
        self.assertRegex(CSS.read_text(encoding="utf-8"), r"(?m)^\s*mask:", "the icon is not drawn by the stylesheet")

    def test_pass_through_errors_keep_a_styled_notice_with_their_words(self) -> None:
        state, shown = run("""
            [$state, $errors] = StaffDoor::refusal(new WP_Error('test_cookie', 'Cookies are blocked. <a href="https://wordpress.org/">Help</a>'), null);
            $p = new ReflectionProperty(StaffDoor::class, 'state'); $p->setValue(null, $state);
            return [$state, StaffDoor::shown('<p><strong>Error:</strong> Cookies are blocked. <a href="https://wordpress.org/">Help</a></p>')];
        """)
        self.assertEqual("notice", state)
        self.assertIn("mizzey-staff-notice--notice", shown)
        self.assertIn('role="alert"', shown)
        self.assertIn('<a href="https://wordpress.org/">Help</a>', shown)
        self.assertEqual(1, shown.count("<p"), "WordPress's own paragraph is inside the notice's")


class TheLanguageLink(unittest.TestCase):
    def test_u1_the_link_stays_on_the_sign_in_slug_with_wordpress_own_wp_lang_even_when_wpml_runs(self) -> None:
        # WPML cannot route /ar/<slug>/ (CoreX serves the door from the raw path before WPML reads it, so /ar/corex-login/
        # is the theme's 404): the slug with wp_lang is the address that really serves the Arabic door.
        en, ar = run("""
            $GLOBALS['moved'] = static fn ($url, $lang) => str_replace('store.test/corex-login/', 'store.test/ar/corex-login/', $url);
            return [StaffDoor::languageLink('https://store.test/corex-login/?redirect_to=%2Fwp-admin%2F', false),
                StaffDoor::languageLink('https://store.test/corex-login/?wp_lang=ar&redirect_to=%2Fwp-admin%2F', true)];
        """)
        self.assertIn('lang="ar"', en)
        self.assertIn("العربية", en)
        self.assertIn('href="https://store.test/corex-login/?redirect_to=%2Fwp-admin%2F&wp_lang=ar"', en)
        self.assertNotIn("/ar/", en)
        self.assertIn('lang="en"', ar)
        self.assertIn('href="https://store.test/corex-login/?redirect_to=%2Fwp-admin%2F&wp_lang=en_US"', ar)

    def test_u1_the_door_prints_the_language_it_speaks(self) -> None:
        arabic, english, hooked = run("""
            StaffDoor::register();
            $hooked = in_array([[StaffDoor::class, 'speak'], 1], $GLOBALS['hooks']['login_init'][10] ?? [], true);
            StaffDoor::speak();
            $GLOBALS['locale'] = 'ar';
            $arabic = apply_filters('language_attributes', 'dir="rtl" lang="en-US"', 'html');
            $GLOBALS['locale'] = 'en_US';
            return [$arabic, apply_filters('language_attributes', 'lang="en-US"', 'html'), $hooked];
        """)
        self.assertTrue(hooked)
        self.assertEqual('dir="rtl" lang="ar"', arabic)
        self.assertEqual('lang="en-US"', english)

    def test_without_wpml_wordpress_own_wp_lang_choice_stands_in(self) -> None:
        en, ar = run("""
            $url = 'https://store.test/wp-login.php?redirect_to=%2Fwp-admin%2F&wp_lang=en_US';
            return [StaffDoor::languageLink($url, false), StaffDoor::languageLink($url, true)];
        """)
        self.assertIn("redirect_to=%2Fwp-admin%2F", en)
        self.assertIn("wp_lang=ar", en)
        self.assertNotIn("wp_lang=en_US", en)
        self.assertIn(">English<", ar)
        self.assertIn("wp_lang=en_US", ar)


class TheWrongEntrance(unittest.TestCase):
    """AC-7 as spec 070 FR-001 amends it: wp-login is the team's door and cannot be used to test shoppers' passwords."""

    DOOR = """
        $GLOBALS['pagenow'] = 'wp-login.php';
        StaffDoor::register();
        do_action('login_init');
        $GLOBALS['hooks']['login_init'] = [];
        \\MizzeySite\\Security\\SignInMessages::register();
        $in = static fn ($user) => apply_filters('authenticate', $user);
        $page = static function ($user) use ($in) {
            $error = $in($user);
            [$state, $errors] = StaffDoor::refusal($error, null);
            (new ReflectionProperty(StaffDoor::class, 'state'))->setValue(null, $state);
            return [$error->get_error_codes(), $error->get_error_message(), $error->error_data, $state, $errors->get_error_codes(),
                StaffDoor::shown('<p>' . $errors->get_error_message() . '</p>')];
        };
    """

    def test_ac7_a_shoppers_right_password_answers_exactly_as_a_wrong_one(self) -> None:
        right, wrong, unknown = run(self.DOOR + """
            return [$page(new WP_User(['read'])), $page(new WP_Error('incorrect_password', 'core words')),
                $page(new WP_Error('invalid_email', 'core words'))];
        """)
        self.assertEqual(wrong, right)
        self.assertEqual(unknown, right)
        self.assertIn("Those details do not match. Customers sign in from "
                      '<a href="https://store.test/my-account/">My Account</a>.', right[5])
        self.assertIn("mizzey-staff-notice--wrong", right[5])
        # wp-login.php (7.2) wraps a single error in <p> before login_errors: a paragraph in ours would end ours empty.
        self.assertTrue(right[5].endswith('<p class="mizzey-staff-notice__text">Those details do not match. Customers sign in from '
                                          '<a href="https://store.test/my-account/">My Account</a>.</p></div>'), right[5])

    def test_ac7_the_code_is_the_wrong_passwords_own_before_any_later_filter_reads_it(self) -> None:
        codes = run(self.DOOR + "return StaffDoor::wrongDoor(new WP_User(['read']))->get_error_codes();")
        self.assertEqual(["incorrect_password"], codes)

    def test_ac7_staff_go_in_and_other_doors_are_left_alone(self) -> None:
        answers = run(self.DOOR + """
            $out = [];
            foreach (['edit_posts', 'manage_woocommerce', 'edit_shop_orders'] as $cap) { $out[] = $in(new WP_User(['read', $cap])) instanceof WP_User; }
            $GLOBALS['pagenow'] = 'index.php';
            $out[] = $in(new WP_User(['read'])) instanceof WP_User;
            return $out;
        """)
        self.assertEqual([True, True, True, True], answers)

    def test_ac7_the_doors_link_goes_to_my_account_in_the_doors_own_language(self) -> None:
        # The Arabic door is the sign-in slug with wp_lang=ar, where WPML's own current language is English.
        english, arabic, plain = run(self.DOOR + """
            $said = static fn (string $locale): string => [$GLOBALS['locale'] = $locale, StaffDoor::wrongDoor(new WP_User(['read']))->get_error_message()][1];
            $plain = $said('ar');
            add_filter('wpml_object_id', static fn ($id, $type, $original, $lang) => 'ar' === $lang ? 12 : 11, 10, 4);
            $GLOBALS['moved'] = static fn ($url, $lang) => 'ar' === $lang ? str_replace('store.test/', 'store.test/ar/', $url) : $url;
            return [$said('en_US'), $said('ar'), $plain];
        """)
        self.assertIn('href="https://store.test/my-account/"', english)
        self.assertIn('href="https://store.test/ar/hesabi/"', arabic)
        self.assertIn('href="https://store.test/my-account/"', plain, "without WPML")

    def test_ac7_without_a_my_account_page_the_words_stand_alone(self) -> None:
        self.assertEqual("Those details do not match. Customers sign in from My Account.", run("return StaffDoor::wrongWords('');"))

    def test_fr001_the_reset_letter_goes_to_staff_only(self) -> None:
        # WordPress asks send_retrieve_password_email with three arguments: send, the login and the user.
        answers = run(self.DOOR + """
            $send = static fn ($send, $caps) => apply_filters('send_retrieve_password_email', $send, 'name', new WP_User($caps));
            $out = [$send(true, ['read']), $send(true, ['read', 'edit_posts']), $send(false, ['read', 'edit_posts'])];
            $GLOBALS['pagenow'] = 'index.php';
            $out[] = $send(true, ['read']);
            return $out;
        """)
        self.assertEqual([False, True, False, True], answers)


class TheCorexBranding(unittest.TestCase):
    """B1: CoreX's own sign-in branding (AdminBranding) is set aside on the staff door only, never edited."""

    def test_b1_corex_branding_is_set_aside_on_the_sign_in_form(self) -> None:
        classes, message, dequeued = run("""
            corex_branding();
            $_REQUEST = ['action' => 'login'];
            StaffDoor::init();
            do_action('login_enqueue_scripts');
            return [apply_filters('login_body_class', ['login', 'wp-core-ui']), apply_filters('login_message', ''), $GLOBALS['dequeued']];
        """)
        self.assertIn("mizzey-staff", classes)
        self.assertNotIn("corex-login", classes)
        self.assertEqual([], [c for c in classes if c.startswith("corex-appearance-")])
        self.assertNotIn("corex-login__", message)
        self.assertNotIn("Sign in to your workspace", message)
        self.assertIn("mizzey-staff-head", message)
        self.assertIn("style:corex-admin-login", dequeued)
        self.assertIn("script:corex-admin-login", dequeued)

    def test_b1_the_branding_stays_on_any_other_screen(self) -> None:
        classes = run("""
            corex_branding();
            $_REQUEST = ['action' => 'lostpassword'];
            StaffDoor::init();
            return apply_filters('login_body_class', ['login']);
        """)
        self.assertIn("corex-login", classes)


class TheSignInFormOnly(unittest.TestCase):
    """B2: only the sign-in form is dressed: not a check-your-email or reset screen, not WP 2FA's challenge."""

    def test_b2_check_email_and_reset_key_screens_keep_their_own_look(self) -> None:
        counts = run("""
            $out = [];
            foreach ([['checkemail' => 'confirm'], ['action' => 'login', 'key' => 'abc', 'login' => 'x']] as $request) {
                $GLOBALS['hooks'] = []; $_REQUEST = $request;
                StaffDoor::init();
                $out[] = owned('login_body_class') + owned('login_message') + owned('gettext');
            }
            return $out;
        """)
        self.assertEqual([0, 0], counts)

    def test_b2_after_wp_login_the_challenge_in_the_same_request_is_left_undressed(self) -> None:
        classes, word, message, after = run("""
            $_REQUEST = ['action' => 'login'];
            StaffDoor::init();
            do_action('wp_login', 'nour', null);
            return [apply_filters('login_body_class', ['login']), apply_filters('gettext', 'Log In', 'Log In', 'default'),
                apply_filters('login_message', ''), owned('login_footer') + owned('login_header')];
        """)
        self.assertEqual(["login"], classes)
        self.assertEqual("Log In", word)
        self.assertEqual("", message)
        self.assertEqual(0, after)

    def test_item1_the_theme_faces_are_printed_on_the_sign_in_screen(self) -> None:
        printed = run("""
            function wp_print_font_faces() { $GLOBALS['faces'] = ($GLOBALS['faces'] ?? 0) + 1; }
            $_REQUEST = [];
            StaffDoor::init();
            do_action('login_head');
            return $GLOBALS['faces'] ?? 0;
        """)
        self.assertEqual(1, printed)


class TheCard(unittest.TestCase):
    def test_typing_prints_initials_from_the_email_only(self) -> None:
        self.assertEqual(["NH", "N", "NH", "", ""], run("""
            return [StaffDoor::initials('nour.hassan@mizzey.com'), StaffDoor::initials('nour@x'),
                StaffDoor::initials('nour_hassan_ali'), StaffDoor::initials(''), StaffDoor::initials('@x')];
        """))

    def test_the_card_and_reader_are_pictures_hidden_from_assistive_technology(self) -> None:
        html = run("return StaffDoor::aside('', null, 'https://store.test/logo.png');")
        self.assertIn('aria-hidden="true"', html.split(">", 1)[0])
        self.assertIn('dir="ltr"', html)
        self.assertIn("Your name", html)
        self.assertIn("Staff only", html)
        self.assertNotIn('id="', html)
        named = run("return StaffDoor::aside('nour.hassan@mizzey.com', 840, '');")
        self.assertIn(">NH<", named)
        self.assertIn("Staff member", named)
        self.assertIn("Try again in 14 minutes", named)

    def test_s5_the_lock_sends_seconds_left_so_the_script_counts_from_its_own_clock(self) -> None:
        html = run("return StaffDoor::aside('nour@mizzey.com', 840, '');")
        data = json.loads(re.search(r'data-mizzey-staff="([^"]+)"', html).group(1).replace("&quot;", '"'))
        self.assertEqual(840, data["wait"])
        self.assertNotIn("until", data)
        self.assertEqual(1, CLASS.read_text(encoding="utf-8").count("self::remaining()"), "the lock is read once")


class TheArabicCardAndMark(unittest.TestCase):
    def test_item3_the_card_reads_right_to_left_in_arabic_and_left_to_right_in_english(self) -> None:
        html = run("""
            $GLOBALS['rtl'] = true; $ar = StaffDoor::aside('', null, '');
            $GLOBALS['rtl'] = false; return [$ar, StaffDoor::aside('', null, '')];
        """)
        self.assertIn('class="mizzey-staff-card" dir="rtl"', html[0])
        self.assertIn('class="mizzey-staff-card" dir="ltr"', html[1])

    def test_item10_the_watermark_is_the_square_zz_mark_when_the_theme_gives_it(self) -> None:
        html = run("""
            eval('namespace MizzeySite\\Theme\\Components; function zz(): string { return "<svg class=\\"mizzey-zz\\"></svg>"; }');
            return StaffDoor::aside('', null, 'http://x/logo.png');
        """)
        self.assertIn('<span class="mizzey-staff-card__watermark"><svg class="mizzey-zz"', html)
        self.assertNotIn('logo.png', html)


class TheExpiredSession(unittest.TestCase):
    COOKIE = """
        $user = (object) ['user_login' => 'nour', 'user_email' => 'nour.hassan@mizzey.com', 'user_pass' => '$wp$2y$10$abcdefghijklmnop'];
        $GLOBALS['users'] = ['nour' => $user];
        $make = static function (int $expiration, string $who = 'nour') use ($user): array {
            $key = wp_hash($who . '|' . substr($user->user_pass, 8, 4) . '|' . $expiration . '|tok', 'logged_in');
            return ['username' => $who, 'expiration' => $expiration, 'token' => 'tok', 'hmac' => hash_hmac('sha256', $who . '|' . $expiration . '|tok', $key), 'scheme' => 'logged_in'];
        };
    """

    def test_item17_session_expired_keeps_the_email_from_the_browser_own_signed_cookie(self) -> None:
        seen = run(self.COOKIE + """
            $GLOBALS['cookie'] = $make(time() - 60);
            return StaffDoor::expiredEmail();
        """)
        self.assertEqual("nour.hassan@mizzey.com", seen)

    def test_item17_a_made_up_or_live_cookie_shows_no_email(self) -> None:
        seen = run(self.COOKIE + """
            $forged = $make(time() - 60); $forged['hmac'] = str_repeat('0', 64);
            $GLOBALS['cookie'] = $forged; $a = StaffDoor::expiredEmail();
            $GLOBALS['cookie'] = $make(time() + 600); $b = StaffDoor::expiredEmail();
            $GLOBALS['cookie'] = $make(time() - 60, 'nobody'); $c = StaffDoor::expiredEmail();
            return [$a, $b, $c];
        """)
        self.assertEqual(["", "", ""], seen)

    def test_item17_the_card_and_field_receive_the_kept_email(self) -> None:
        html = run("return StaffDoor::aside('nour.hassan@mizzey.com', null, '', 'nour.hassan@mizzey.com');")
        data = json.loads(re.search(r'data-mizzey-staff="([^"]+)"', html).group(1).replace("&quot;", '"'))
        self.assertEqual("nour.hassan@mizzey.com", data["keep"])
        self.assertIn(">NH<", html)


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
