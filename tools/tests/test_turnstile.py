"""Turnstile on the six forms, with Cloudflare's test keys, failing open with an alert (spec 070, slice 2; FR-001, FR-013).

These run the challenge's pure parts with PHP and no WordPress: the verdict taken from Cloudflare's siteverify answer
(FR-001: a passed token for this form and this host is served, a failed or spent one is refused, and an answer that
never came, or that says the fault is ours or Cloudflare's, lets the request through: the Edge Case "Turnstile down or
unreachable"), where the keys come from (wp-config constants first, then the settings; the invisible checkout pair
falls back to the managed one; none means the challenge is off), which form is managed and which invisible, the
widget's language, and the markup a form carries. The source checks prove each of the six forms prints the slot and
checks the token on the server, that the review form carries SignupCheck's honeypot and timing token (FR-013), that
signed-in checkout and the machine callbacks are not challenged, and that no secret is in the repository (SC-003).
The requests through WordPress are proved by the integration scenario t184.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SECURITY = SITE / "src" / "Security"
THEME = ROOT / "mizzey-theme"

PRELUDE = r"""
define('ABSPATH', __DIR__);
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function get_option($name, $default = false) { return $GLOBALS['option'] ?? $default; }
foreach (['TurnstileSettings', 'Turnstile'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
$input = json_decode(file_get_contents('php://stdin'), true);
"""

TS = "\\MizzeySite\\Security\\Turnstile"
SETTINGS = "\\MizzeySite\\Security\\TurnstileSettings"
PASS_SECRET = "1x0000000000000000000000000000000AA"
REAL_SECRET = "0x4AAAAAAAexample-not-a-real-secret"


def run(body: str, payload: object) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", PRELUDE + body, str(SECURITY)], input=json.dumps(payload),
                          capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def judge(reply: object, form: str = "sign-in", host: str = "mizzey.com", secret: str = REAL_SECRET) -> str:
    return run(f"echo json_encode({TS}::judge($input['reply'], $input['form'], $input['host'], $input['secret']));",
               {"reply": reply, "form": form, "host": host, "secret": secret})


def read(path: Path) -> str:
    return path.read_text(encoding="utf-8")


class Fr001Verdict(unittest.TestCase):
    def test_fr001_a_passed_token_for_this_form_and_host_is_served(self) -> None:
        reply = {"success": True, "action": "sign-in", "hostname": "mizzey.com", "error-codes": []}
        self.assertEqual("pass", judge(reply))

    def test_fr001_a_token_made_for_another_form_or_host_is_refused(self) -> None:
        self.assertEqual("refuse", judge({"success": True, "action": "register", "hostname": "mizzey.com"}))
        self.assertEqual("refuse", judge({"success": True, "action": "sign-in", "hostname": "evil.example"}))
        self.assertEqual("refuse", judge({"success": True, "hostname": "mizzey.com"}))

    def test_fr001_a_failed_missing_or_spent_token_is_refused(self) -> None:
        for codes in (["invalid-input-response"], ["missing-input-response"], ["timeout-or-duplicate"], []):
            with self.subTest(codes=codes):
                self.assertEqual("refuse", judge({"success": False, "error-codes": codes}))

    def test_fr001_cloudflare_test_secrets_skip_the_action_and_host_checks(self) -> None:
        reply = {"success": True, "action": "", "hostname": "example.com"}
        self.assertEqual("pass", judge(reply, secret=PASS_SECRET))
        self.assertEqual("refuse", judge({"success": False, "error-codes": ["invalid-input-response"]},
                                         secret="2x0000000000000000000000000000000AA"))

    def test_edge_case_no_answer_or_a_fault_on_our_side_or_cloudflares_fails_open(self) -> None:
        self.assertEqual("open", judge(None))
        for codes in (["missing-input-secret"], ["invalid-input-secret"], ["internal-error"], ["bad-request"]):
            with self.subTest(codes=codes):
                self.assertEqual("open", judge({"success": False, "error-codes": codes}))

    def test_fr001_the_host_is_compared_without_case_or_a_trailing_dot(self) -> None:
        self.assertEqual("pass", judge({"success": True, "action": "sign-in", "hostname": "Mizzey.com."}))


class Fr001Keys(unittest.TestCase):
    BODY = ("$GLOBALS['option'] = $input['option'];"
            " foreach ($input['constants'] as $name => $value) { define($name, $value); }"
            f" echo json_encode(['managed' => {SETTINGS}::keys('managed'), 'invisible' => {SETTINGS}::keys('invisible'),"
            f" 'on' => {SETTINGS}::ready('managed')]);")

    def keys(self, option: object, constants: dict[str, str] | None = None) -> dict:
        return run(self.BODY, {"option": option, "constants": constants or {}})

    def test_fr001_no_keys_means_the_challenge_is_off(self) -> None:
        out = self.keys(None)
        self.assertFalse(out["on"])
        self.assertEqual({"site": "", "secret": ""}, out["managed"])

    def test_fr001_keys_come_from_the_settings_and_the_invisible_pair_falls_back(self) -> None:
        out = self.keys({"site": "1x00000000000000000000AA", "secret": PASS_SECRET})
        self.assertTrue(out["on"])
        self.assertEqual({"site": "1x00000000000000000000AA", "secret": PASS_SECRET}, out["managed"])
        self.assertEqual(out["managed"], out["invisible"])

    def test_fr001_wp_config_constants_win_over_the_settings(self) -> None:
        out = self.keys({"site": "settings-site", "secret": "settings-secret"}, {
            "MIZZEY_TURNSTILE_SITE_KEY": "1x00000000000000000000AA", "MIZZEY_TURNSTILE_SECRET_KEY": PASS_SECRET,
            "MIZZEY_TURNSTILE_INVISIBLE_SITE_KEY": "1x00000000000000000000BB",
            "MIZZEY_TURNSTILE_INVISIBLE_SECRET_KEY": PASS_SECRET})
        self.assertEqual("1x00000000000000000000AA", out["managed"]["site"])
        self.assertEqual("1x00000000000000000000BB", out["invisible"]["site"])

    def test_fr001_a_half_set_pair_is_no_pair(self) -> None:
        out = self.keys({"site": "1x00000000000000000000AA", "secret": ""})
        self.assertFalse(out["on"])


class Fr001Forms(unittest.TestCase):
    def test_fr001_six_forms_managed_but_guest_checkout_invisible(self) -> None:
        out = run(f"echo json_encode({TS}::FORMS);", None)
        self.assertEqual({"sign-in": "managed", "register": "managed", "lost-password": "managed",
                          "review": "managed", "track-order": "managed", "checkout": "invisible"}, out)

    def test_k2_the_widget_follows_the_page_language(self) -> None:
        out = run(f"echo json_encode(array_map([{TS}::class, 'language'], $input));", ["ar", "ar_EG", "en_US", "en_GB", ""])
        self.assertEqual(["ar-eg", "ar-eg", "en", "en", "en"], out)

    def test_fr001_the_slot_names_its_form_and_key_and_takes_no_focus(self) -> None:
        out = run(f"echo json_encode({TS}::markup('sign-in', '1x00000000000000000000AA', 'ar-eg'));", None)
        self.assertIn('data-mizzey-turnstile="sign-in"', out)
        self.assertIn('data-sitekey="1x00000000000000000000AA"', out)
        self.assertIn('data-mode="managed"', out)
        self.assertIn('data-language="ar-eg"', out)
        self.assertNotIn("tabindex", out)
        self.assertNotIn("<script", out)

    def test_fr001_an_unknown_form_prints_nothing(self) -> None:
        self.assertEqual("", run(f"echo json_encode({TS}::markup('newsletter', 'k', 'en'));", None))


class Fr001Wiring(unittest.TestCase):
    """Each form prints the slot and its handler checks the token on the server."""

    def test_fr001_the_six_forms_print_the_slot(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        for hook in ("woocommerce_login_form", "woocommerce_register_form", "woocommerce_lostpassword_form",
                     "comment_form_logged_in_after"):
            with self.subTest(hook=hook):
                self.assertIn(f"'{hook}'", turnstile)
        self.assertIn("Turnstile::slot('track-order')", read(THEME / "inc" / "account-tracking.php"))
        self.assertIn("Turnstile::slot('checkout')", read(THEME / "inc" / "checkout-page.php"))

    def test_fr001_each_form_checks_the_token_on_the_server(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        for hook in ("woocommerce_process_login_errors", "woocommerce_process_registration_errors", "lostpassword_post",
                     "preprocess_comment", "woocommerce_store_api_checkout_update_order_from_request",
                     "woocommerce_after_checkout_validation"):
            with self.subTest(hook=hook):
                self.assertIn(f"'{hook}'", turnstile)
        self.assertIn("Turnstile::verify('track-order'", read(SITE / "src" / "Accounts" / "TrackOrder.php"))
        self.assertIn("Security\\Turnstile;", read(SITE / "src" / "Accounts" / "TrackOrder.php"))
        self.assertIn("Turnstile::register()", read(SECURITY / "Security.php"))

    def test_fr001_signed_in_checkout_is_not_challenged(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        body = turnstile[turnstile.index("function checkout("):]
        body = body[:body.index("\n    }\n")]
        self.assertIn("is_user_logged_in()", body)

    def test_fr001_the_checkout_sends_the_token_with_place_order(self) -> None:
        script = read(THEME / "assets" / "js" / "checkout-page.js")
        self.assertIn("mizzeyTurnstile", script)
        self.assertIn("key: 'mizzey_turnstile'", script)

    def test_fr013_the_review_form_carries_the_honeypot_and_timing_token(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        self.assertIn("SignupCheck::fields('review')", turnstile)
        self.assertIn("SignupCheck::verify('review'", turnstile)
        self.assertIn("'review'", re.search(r"ROUTES\s*=\s*\[[^\]]*\]", read(SECURITY / "SignupCheck.php")).group(0))

    def test_k3_machine_callbacks_are_never_challenged(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        for word in ("paytabs", "bosta", "erp", "webhook"):
            with self.subTest(word=word):
                self.assertNotIn(word, turnstile.lower())


class Fr013Review(unittest.TestCase):
    PRE = ("function wp_json_encode($v) { return json_encode($v); } function wp_salt($s = '') { return 'salt'; }"
           " require $argv[1] . '/SignupCheck.php';")

    def test_fr013_a_review_token_is_good_for_reviews_only(self) -> None:
        body = ("$t = \\MizzeySite\\Security\\SignupCheck::issue('review', time() - 10);"
                " echo json_encode([\\MizzeySite\\Security\\SignupCheck::inspect('review', $t, '') !== null,"
                " \\MizzeySite\\Security\\SignupCheck::inspect('account', $t, '') !== null,"
                " \\MizzeySite\\Security\\SignupCheck::inspect('review', $t, 'filled') !== null]);")
        self.assertEqual([True, False, False], run(self.PRE + body, None))


class Sc003NoSecret(unittest.TestCase):
    def test_sc003_no_turnstile_secret_is_in_the_repository(self) -> None:
        pattern = re.compile(r"0x4AAAAAA[A-Za-z0-9_-]{10,}")
        for folder in (SITE / "src", SITE / "assets", THEME / "inc", THEME / "assets", ROOT / "tools" / "scenarios"):
            for path in folder.rglob("*"):
                if path.suffix in {".php", ".js", ".py", ".json"}:
                    with self.subTest(path=path.name):
                        self.assertIsNone(pattern.search(path.read_text(encoding="utf-8", errors="ignore")))


class Fr001Script(unittest.TestCase):
    def test_fr001_cloudflare_is_loaded_by_our_script_only_and_explicitly(self) -> None:
        script = read(SITE / "assets" / "turnstile.js")
        self.assertIn("challenges.cloudflare.com/turnstile/v0/api.js?render=explicit", read(SECURITY / "Turnstile.php"))
        self.assertIn("render", script)
        for folder in (THEME / "inc", SITE / "src"):
            for path in folder.rglob("*.php"):
                if path.name != "Turnstile.php":
                    with self.subTest(path=path.name):
                        self.assertNotIn("challenges.cloudflare.com", read(path))


if __name__ == "__main__":
    unittest.main()
