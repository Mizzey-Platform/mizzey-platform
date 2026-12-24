"""What stops the PayTabs connection, said to staff (specs/087-orders-admin-fixes, slice 3; ADM-159, HND-03).

`PayTabsProvider::problems` lists by name what stops card payments, from the server's constants alone (FR-005); the
dashboard notice (FR-006) and the "Connection" block on the PayTabs settings screen (FR-007) say it in words. None of
them shows, stores or logs a key or a profile id (FR-008), and the operation settings document names the four values
(FR-009). The real classes are run by the PHP command line, one process a case because constants are set once, with the
WordPress and WooCommerce functions they call stubbed. A function that stores or logs is not stubbed, so a call to one
stops the run. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import html
import itertools
import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
DOC = ROOT / "docs" / "settings-needed-for-operation.md"

RUN = r"""
namespace {
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
$in = json_decode(file_get_contents('php://stdin'), true);
foreach ($in['constants'] as $name => $value) { define('MIZZEY_PAYTABS_' . $name, $value); }
function __($text, $domain = '') { return $text; }
function esc_html__($text, $domain = '') { return esc_html($text); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return esc_html($text); }
function esc_url($url) { return str_replace('&', '&#038;', $url); }
function wp_kses_post($text) { return $text; }
function untrailingslashit($text) { return rtrim($text, '/\\'); }
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function add_action(...$args) {}
function apply_filters($hook, $value, ...$args) {
    return $hook === 'mizzey_payment_providers' ? MizzeySite\Payments\PayTabs\PayTabsProvider::addTo($value) : $value;
}
function current_user_can($cap) { global $in; return $cap === 'manage_woocommerce' && ($in['staff'] ?? true); }
function get_current_user_id() { return 7; }
function get_user_meta(...$args) { global $in; return ($in['dismissed'] ?? false) ? '1' : ''; }
function wp_enqueue_script(...$args) {}
function plugins_url($path) { return 'https://store.example/wp-content/plugins/' . $path; }
function admin_url($path = '') { return 'https://store.example/wp-admin/' . $path; }
function wp_nonce_field($action) { echo '<input type="hidden" name="_wpnonce" value="nonce">'; }
abstract class WC_Payment_Gateway {
    public $id; public $enabled = 'no'; public $title; public $has_fields; public $supports; public $method_title; public $form_fields = [];
    public function init_settings() { global $in; $this->enabled = $in['enabled'] ?? 'yes'; }
    public function get_form_fields() { return $this->form_fields; }
    public function generate_title_html($key, $data) {
        return '</table><h3>' . $data['title'] . '</h3><p>' . ($data['description'] ?? '') . '</p><table class="form-table">';
    }
    public function generate_settings_html($form_fields = [], $echo = true) {
        $html = '';
        foreach ($form_fields ?: $this->get_form_fields() as $key => $field) { $html .= '<tr><td><input type="checkbox" name="' . $key . '">' . $field['label'] . '</td></tr>'; }
        if ($echo) { echo $html; return ''; }
        return $html;
    }
    public function admin_options() { echo '<table class="form-table">' . $this->generate_settings_html($this->get_form_fields(), false) . '</table>'; }
}
function WC() {
    return new class {
        public function payment_gateways() { return $this->all ??= new class { public function payment_gateways() { return ['mizzey_paytabs' => new MizzeySite\Payments\PayTabs\PayTabsGateway()]; } }; }
        public $all = null;
    };
}
$src = $argv[1] . '/src/Payments/';
foreach (['PaymentProvider', 'PaymentEvent', 'PaymentGate', 'PayTabs/PayTabsProvider', 'PayTabs/PayTabsCheckout', 'PayTabs/PayTabsGateway'] as $file) { require $src . $file . '.php'; }
use MizzeySite\Payments\PayTabs\PayTabsCheckout;
use MizzeySite\Payments\PayTabs\PayTabsGateway;
use MizzeySite\Payments\PayTabs\PayTabsProvider;

$print = static function (callable $do): string { ob_start(); $do(); return (string) ob_get_clean(); };
$gateway = new PayTabsGateway();
echo json_encode([
    'problems' => PayTabsProvider::problems(),
    'offered'  => PayTabsProvider::fromConstants() !== null,
    'notice'   => $print([PayTabsCheckout::class, 'keyNotice']),
    'screen'   => $print([$gateway, 'admin_options']),
    'fields'   => array_keys($gateway->get_form_fields()),
]);
}
"""

PROFILE = "90871234"
KEY = "T194SKFIXTUREKEYJ9DN6LZ"
SECRETS = (PROFILE, KEY, "PROFILEabc", "0123987")
SECURE = "https://secure-egypt.paytabs.com"

# Each constant: what is on the server (None: not defined), and the problem it makes.
PROFILES = [(None, "profile_missing"), ("  ", "profile_missing"), ("PROFILEabc", "profile_invalid"),
            ("0123987", "profile_invalid"), (PROFILE, None)]
KEYS = [(None, "key_missing"), (" ", "key_missing"), (KEY, None)]
ADDRESSES = [(None, None), (SECURE + "/", None), ("http://secure-egypt.paytabs.com", "address_not_secure"), ("", "address_not_secure"), ("https://", "address_not_secure")]

SAID = {
    "profile_missing": "The PayTabs profile ID is missing.",
    "profile_invalid": "The PayTabs profile ID is not a number.",
    "key_missing": "The PayTabs server key is missing.",
    "address_not_secure": "The PayTabs address is not a secure (https) address.",
}


def run(profile: str | None = None, key: str | None = None, address: str | None = None, mode: str | None = None,
        **more: object) -> dict:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    given = {"PROFILE_ID": profile, "SERVER_KEY": key, "ENDPOINT": address, "MODE": mode}
    case = {"constants": {k: v for k, v in given.items() if v is not None}, **more}
    done = subprocess.run([php, "-r", RUN, str(SITE)], input=json.dumps(case), capture_output=True, text=True,
                          encoding="utf-8", timeout=60, check=False)
    if done.returncode != 0 or done.stderr or not done.stdout.startswith("{"):
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


def words(markup: str) -> str:
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", markup))).strip()


def block(screen: str) -> dict[str, str]:
    """The Connection block's rows, name to state."""
    rows = re.findall(r'<tr[^>]*>\s*<th[^>]*>(.*?)</th>\s*<td[^>]*>(.*?)</td>\s*</tr>', screen, flags=re.S)
    return {words(name): words(state) for name, state in rows}


class WhatIsMissing(unittest.TestCase):
    def test_ac5_every_combination_of_the_server_values_names_its_problems_and_never_a_value(self) -> None:
        for (profile, p), (key, k), (address, a) in itertools.product(PROFILES, KEYS, ADDRESSES):
            with self.subTest(profile=profile, key=key is not None and key.strip() != "", address=address):
                got = run(profile, key, address)
                expected = [problem for problem in (p, k, a) if problem]
                self.assertEqual(got["problems"], expected)
                self.assertEqual(got["offered"], not expected, "the card method is offered exactly when nothing stops it")
                said = words(got["notice"])
                for problem, sentence in SAID.items():
                    self.assertEqual(sentence in said, problem in expected, sentence)
                for secret in SECRETS:
                    self.assertNotIn(secret, json.dumps(got))

    def test_ac5_the_mode_stops_nothing(self) -> None:
        for mode in ("live", "test", "other"):
            self.assertEqual(run(PROFILE, KEY, mode=mode)["problems"], [])


class TheNotice(unittest.TestCase):
    def test_ac5_it_says_what_customers_lose_what_is_missing_and_who_acts_in_that_order(self) -> None:
        notice = run(PROFILE)["notice"]
        said = words(notice)
        parts = ["Customers cannot pay by card: the Card method is hidden at checkout.",
                 "The PayTabs server key is missing.",
                 "Other payment methods are not affected.",
                 "kept on the server and cannot be typed in the dashboard.",
                 "Ask the person who manages the store's hosting to set them; the steps are in the handover documentation under PayTabs connection.",
                 "WooCommerce, Settings, Payments, PayTabs"]
        at = [said.find(part) for part in parts]
        self.assertNotIn(-1, at, said)
        self.assertEqual(at, sorted(at))
        self.assertNotIn("wp-config", notice)
        self.assertEqual(notice.count("notice-warning"), 1)

    def test_ac5_it_links_to_the_paytabs_settings_screen_and_can_still_be_dismissed(self) -> None:
        notice = run()["notice"]
        self.assertIn('href="https://store.example/wp-admin/admin.php?page=wc-settings&#038;tab=checkout&#038;section=mizzey_paytabs"', notice)
        self.assertIn('<form id="mizzey-paytabs-notice" method="post"', notice)
        self.assertIn('type="submit">Dismiss this notice</button>', notice)

    def test_fr006_its_conditions_are_as_before(self) -> None:
        for case in ({"staff": False}, {"dismissed": True}, {"enabled": "no"}):
            with self.subTest(case=case):
                self.assertEqual(run(**case)["notice"], "")
        self.assertEqual(run(PROFILE, KEY)["notice"], "")


class TheConnectionBlock(unittest.TestCase):
    def test_ac5_it_states_each_value_and_never_shows_a_key_or_profile_id(self) -> None:
        cases = [
            ((None, None, None, None), ("Missing", "Missing", "secure-egypt.paytabs.com", "Test")),
            (("PROFILEabc", KEY, "http://pay.example", "live"), ("Not a number", "Set", "Not a secure address", "Live")),
            ((PROFILE, KEY, "https://pay.example/", "other"), ("Set", "Set", "pay.example", "Test")),
            ((PROFILE, KEY, "https://", None), ("Set", "Set", "Not a secure address", "Test")),
        ]
        for given, shown in cases:
            with self.subTest(shown=shown):
                got = run(*given)
                self.assertEqual(block(got["screen"]), dict(zip(("Profile ID", "Server key", "Address", "Mode"), shown)))
                for secret in SECRETS:
                    self.assertNotIn(secret, got["screen"])

    def test_ac5_it_stands_above_the_enable_box_and_holds_no_field(self) -> None:
        got = run()
        screen = got["screen"]
        self.assertLess(screen.index("Connection"), screen.index("Profile ID"))
        self.assertLess(screen.index("Mode"), screen.index('name="enabled"'))
        self.assertNotRegex(screen[:screen.index("<input")], r"<(?:input|select|textarea|button)")
        self.assertEqual(screen.count("<input"), 1)
        self.assertEqual(got["fields"], ["enabled"], "WooCommerce saves every field of the form, so the block is not one")
        self.assertNotIn("wp-config", screen)

    def test_fr007_it_shows_when_the_notice_does_not(self) -> None:
        for case in ({"dismissed": True}, {"enabled": "no"}):
            with self.subTest(case=case):
                got = run(**case)
                self.assertEqual(got["notice"], "")
                self.assertEqual(block(got["screen"])["Server key"], "Missing")


class TheDocument(unittest.TestCase):
    def test_ac6_the_four_server_values_are_listed_with_who_sets_them_and_no_value(self) -> None:
        text = DOC.read_text(encoding="utf-8")
        self.assertIn("\n## PayTabs connection\n", text)
        section = text.split("\n## PayTabs connection\n")[1].split("\n## ")[0]
        for name in ("PROFILE_ID", "SERVER_KEY", "ENDPOINT", "MODE"):
            with self.subTest(name=name):
                row = [line for line in section.splitlines() if line.startswith(f"| `MIZZEY_PAYTABS_{name}` |")]
                self.assertEqual(len(row), 1)
                self.assertIn("| The store's hosting contact |", row[0])
                self.assertIn("| Set on the server", row[0])
        self.assertNotRegex(section, r"\d{4,}|S[A-Z0-9]{9}-", "no profile id and no key")


if __name__ == "__main__":
    unittest.main()
