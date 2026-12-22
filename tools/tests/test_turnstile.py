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

import hashlib
import json
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest import mock

from tools.tests.test_console_notice import CORE, core_class

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SECURITY = SITE / "src" / "Security"
THEME = ROOT / "mizzey-theme"

PRELUDE = r"""
define('ABSPATH', __DIR__);
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $GLOBALS['told'][$text] ?? $text; }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function get_option($name, $default = false) { return $GLOBALS['option'] ?? $default; }
foreach (['TurnstileSettings', 'Turnstile'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
$input = json_decode(file_get_contents('php://stdin'), true);
"""

TS = "\\MizzeySite\\Security\\Turnstile"
SETTINGS = "\\MizzeySite\\Security\\TurnstileSettings"
PASS_SECRET = "1x0000000000000000000000000000000AA"
REACH = "mizzey_turnstile_reach_" + hashlib.sha256(PASS_SECRET.encode()).hexdigest()[:16]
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
        for codes in (["missing-input-secret"], ["invalid-input-secret"], ["internal-error"]):
            with self.subTest(codes=codes):
                self.assertEqual("open", judge({"success": False, "error-codes": codes}))

    def test_edge_case_a_bad_request_is_refused_since_a_malformed_token_can_cause_it(self) -> None:
        self.assertEqual("refuse", judge({"success": False, "error-codes": ["bad-request"]}))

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

    def test_fr001_with_script_off_the_slot_tells_the_shopper_to_turn_it_on(self) -> None:
        out = run(f"echo json_encode({TS}::markup('track-order', '1x00000000000000000000AA', 'en'));", None)
        # The store's helper text style, so it reads as the forms' other sentences, in the form's own gaps.
        self.assertIn('<noscript><p class="mizzey-field__helper mizzey-turnstile__noscript" style="margin:0">Turn on JavaScript in your browser to continue.</p></noscript>', out)
        self.assertLess(out.index('data-mizzey-turnstile'), out.index('<noscript>'))

    def test_fr001_an_empty_slot_is_out_of_the_flow_so_the_form_keeps_its_height(self) -> None:
        out = run(f"echo json_encode({TS}::markup('review', '1x00000000000000000000AA', 'en'));", None)
        self.assertRegex(out, r'^<div class="mizzey-turnstile" style="position:absolute;[^"]*"')

    def test_fr001_with_script_off_the_sign_in_form_keeps_its_own_gaps(self) -> None:
        # WooCommerce prints `.woocommerce-no-js form.woocommerce-form-login{display:block!important}`.
        css = read(THEME / "assets" / "css" / "account.css")
        rule = css.split(".mizzey-auth .mizzey-auth__card form.mizzey-auth__form {", 1)[1].split("}", 1)[0]
        self.assertIn("display: grid !important;", rule)

    def test_fr001_an_unknown_form_prints_nothing(self) -> None:
        self.assertEqual("", run(f"echo json_encode({TS}::markup('newsletter', 'k', 'en'));", None))


class Fr001Wiring(unittest.TestCase):
    """Each form prints the slot and its handler checks the token on the server."""

    def test_fr001_the_six_forms_print_the_slot(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        for hook in ("woocommerce_login_form", "woocommerce_register_form", "woocommerce_lostpassword_form"):
            with self.subTest(hook=hook):
                self.assertIn(f"'{hook}'", turnstile)
        self.assertIn("Turnstile::slot('review')", read(SITE / "src" / "Storefront" / "ProductDetails.php"))
        self.assertIn("Turnstile::slot('track-order')", read(THEME / "inc" / "account-tracking.php"))
        self.assertIn("Turnstile::slot('checkout')", read(THEME / "inc" / "checkout-page.php"))

    def test_fr001_the_slot_stands_directly_above_the_button_in_every_form(self) -> None:
        """Between the slot and the button only hidden inputs are printed, so a widget has the form's gap on both sides."""
        login = read(THEME / "woocommerce" / "myaccount" / "form-login.php")
        sign_in = login[login.index('data-mizzey-auth-form="sign-in"'):login.index("form_hook('woocommerce_login_form_end')")]
        self.assertLess(sign_in.index("mizzey-auth__forgot"), sign_in.index("do_action('woocommerce_login_form')"))
        link = login[login.index('data-mizzey-auth-form="link"'):]
        self.assertRegex(link[:link.index("</form>")], r"(?s)Turnstile::slot\('sign-in'\);[^\n]*\n\s*<\?php echo button\(")
        register = login[login.index('data-mizzey-auth-form="register"'):]
        self.assertLess(register.index("mizzey-auth__terms"), register.index("do_action('woocommerce_register_form')"))
        turnstile = read(SECURITY / "Turnstile.php")
        # After everything else on the hook: the news box (MarketingConsent, 20) and WooCommerce's privacy line (20).
        self.assertRegex(turnstile, r"'woocommerce_register_form', static fn \(\) => self::show\('register'\), 100\)")
        review = read(SITE / "src" / "Storefront" / "ProductDetails.php")
        self.assertLess(review.index("mizzey-review-entry__error"), review.index("Turnstile::slot('review')"))
        self.assertLess(review.index("Turnstile::slot('review')"), review.index("mizzey-review-entry__send"))
        self.assertRegex(read(THEME / "inc" / "account-tracking.php"), r"Turnstile::slot\('track-order'\)\n\s*\. button\(")
        checkout = read(THEME / "inc" / "checkout-page.php")
        self.assertLess(checkout.index("'mizzey-checkout__terms'"), checkout.index("Turnstile::slot('checkout')"))

    def test_fr001_a_refused_link_form_puts_the_focus_on_its_field(self) -> None:
        """InPlace::focus() and the browser both follow autofocus; the sign-in form's refusal lands on its field too."""
        login = read(THEME / "woocommerce" / "myaccount" / "form-login.php")
        field = next(line for line in login.splitlines() if "'id' => 'mizzey_link_email'" in line)
        self.assertIn("'autofocus' => 'request' !== $mizzey_link['state']", field)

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

    def test_fr001_a_refused_form_says_try_again_and_never_blames_the_details(self) -> None:
        payment = read(SITE / "src" / "Checkout" / "CheckoutPayment.php")
        case = payment[payment.index("'mizzey_turnstile' ==="):] if "'mizzey_turnstile' ===" in payment else payment
        self.assertIn("mizzey_turnstile", payment)
        self.assertIn("We couldn’t confirm this order came from you. Please try again.", case)
        tracking = read(SITE / "src" / "Accounts" / "TrackOrder.php")
        self.assertIn("'refused' => true", tracking)
        theme = read(THEME / "inc" / "account-tracking.php")
        self.assertIn("! empty($answer['refused']) ? __('Please try again.', 'mizzey-site')", theme)
        self.assertIn("failure_notice(false, ! empty($answer['refused']))", theme)

    def test_fr001_the_sign_in_link_form_prints_the_slot_and_draws_the_refusal(self) -> None:
        self.assertIn("Turnstile::slot('sign-in')", read(THEME / "woocommerce" / "myaccount" / "form-login.php"))
        self.assertIn("'refused' === $answer['state']", read(THEME / "inc" / "account.php"))

    def test_fr001_signed_in_checkout_is_not_challenged(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        body = turnstile[turnstile.index("function checkout("):]
        body = body[:body.index("\n    }\n")]
        self.assertIn("is_user_logged_in()", body)

    def test_fr001_the_checkout_sends_the_token_with_place_order(self) -> None:
        script = read(THEME / "assets" / "js" / "checkout-page.js")
        self.assertRegex(script, r"import\( ?'mizzey-site/turnstile' ?\)")
        self.assertIn("key: 'mizzey_turnstile'", script)

    def test_fr013_the_review_form_carries_the_honeypot_and_timing_token(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        self.assertIn("SignupCheck::fields('review')", read(SITE / "src" / "Storefront" / "ProductDetails.php"))
        self.assertIn("SignupCheck::inspect('review'", turnstile)
        self.assertIn("'review'", re.search(r"ROUTES\s*=\s*\[[^\]]*\]", read(SECURITY / "SignupCheck.php")).group(0))

    def test_fr001_the_review_form_sends_its_checks_through_both_doors(self) -> None:
        script = read(SITE / "src" / "Storefront" / "product" / "details" / "entry.js")
        for name in ("mizzey_signup_token", "mizzey_signup_extra", "cf-turnstile-response"):
            with self.subTest(name=name):
                self.assertIn(f"'{name}'", script)
        rest = read(SITE / "src" / "Reviews" / "ReviewEligibility.php")
        body = rest[rest.index("function checkRest("):]
        self.assertIn("Turnstile::reviewHolds(", body[:body.index("\n    }\n")])
        self.assertIn("self::reviewHolds(", read(SECURITY / "Turnstile.php"))

    def test_k3_machine_callbacks_are_never_challenged(self) -> None:
        turnstile = read(SECURITY / "Turnstile.php")
        for word in ("paytabs", "bosta", "erp", "webhook"):
            with self.subTest(word=word):
                self.assertNotIn(word, turnstile.lower())


class Fr013Review(unittest.TestCase):
    PRE = ("function wp_json_encode($v) { return json_encode($v); } function wp_salt($s = '') { return 'salt'; }"
           " require $argv[1] . '/SignupCheck.php';"
           " $GLOBALS['spent'] = []; $GLOBALS['wpdb'] = new class { public $options = 'wp_options'; public function prepare($sql, ...$a) { return $a[0]; }"
           " public function get_var($name) { return in_array($name, $GLOBALS['spent'], true) ? $name : null; } };")

    def test_fr013_a_review_token_is_good_for_reviews_only(self) -> None:
        body = ("$t = \\MizzeySite\\Security\\SignupCheck::issue('review', time() - 10);"
                " echo json_encode([\\MizzeySite\\Security\\SignupCheck::inspect('review', $t, '') !== null,"
                " \\MizzeySite\\Security\\SignupCheck::inspect('account', $t, '') !== null,"
                " \\MizzeySite\\Security\\SignupCheck::inspect('review', $t, 'filled') !== null]);")
        self.assertEqual([True, False, False], run(self.PRE + body, None))


    def test_fr013_an_expired_review_token_asks_for_a_reload_and_nothing_else_does(self) -> None:
        body = ("$say = fn ($t, $trap = '') => " + TS + "::reviewMessage($t, $trap); $issue = fn ($age, $r = 'review') => \\MizzeySite\\Security\\SignupCheck::issue($r, time() - $age);"
                " echo json_encode([$say($issue(7300)), $say($issue(10)), $say($issue(1)), $say($issue(7300, 'account')), $say($issue(7300) . 'x'),"
                " $say($issue(7300), 'filled'), $say(null)]);")
        again = "Please try again."
        self.assertEqual(["Please reload the page and try again.", *[again] * 6], run(self.PRE + body, None))

    def test_fr013_a_spent_review_token_asks_for_a_reload_too(self) -> None:
        # A second press on a form whose first review went in: the same page never passes again, so "try again" is a dead end.
        body = ("$t = \\MizzeySite\\Security\\SignupCheck::issue('review', time() - 10); $say = fn ($trap = '') => " + TS + "::reviewMessage($t, $trap);"
                " $before = $say(); $GLOBALS['spent'][] = 'mizzey_signup_claim_' . \\MizzeySite\\Security\\SignupCheck::inspect('review', $t, '')['nonce'];"
                " echo json_encode([$before, $say(), $say('filled')]);")
        again = "Please try again."
        self.assertEqual([again, "Please reload the page and try again.", again], run(self.PRE + body, None))


class Fr001Verify(unittest.TestCase):
    """verify() with WordPress stubbed: each token is claimed once before siteverify, a token passes only the form it
    was made for, and an empty token is refused only while this server can reach Cloudflare (B-2, B-4)."""

    STUBS = r"""
$GLOBALS['option'] = ['site' => '1x00000000000000000000AA', 'secret' => '1x0000000000000000000000000000000AA'];
$GLOBALS['calls'] = []; $GLOBALS['kept'] = []; $GLOBALS['alerts'] = 0; $GLOBALS['transients'] = $input['transients'] ?? [];
$GLOBALS['claims'] = $input['claims'] ?? [];
class WP_Error { public function get_error_message() { return 'unreachable'; } }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_remote_post($url, $args) {
    $GLOBALS['calls'][] = $args['body']['response'] ?? '';
    if (! empty($GLOBALS['input']['down'])) { return new WP_Error(); }
    $codes = $GLOBALS['input']['codes'][$args['body']['secret']] ?? null;
    if (isset($GLOBALS['input']['body'])) { return ['code' => $GLOBALS['input']['code'], 'body' => $GLOBALS['input']['body']]; }
    // As measured: these three come with HTTP 400 and the JSON body, every other answer with 200.
    $fault = array_intersect((array) $codes, ['bad-request', 'invalid-input-secret', 'missing-input-secret']);
    if ($codes) { return ['code' => $fault ? 400 : 200, 'body' => json_encode(['success' => false, 'error-codes' => $codes, 'messages' => []])]; }
    $ok = ($args['body']['response'] ?? '') !== '' && ($args['body']['response'] ?? '') !== 'probe';
    return ['code' => 200, 'body' => json_encode($ok ? ['success' => true] : ['success' => false, 'error-codes' => ['invalid-input-response']])];
}
function wp_remote_retrieve_response_code($a) { return $a['code']; }
function wp_remote_retrieve_body($a) { return $a['body']; }
function wp_parse_url($u, $p) { return 'mizzey.com'; }
function home_url() { return 'https://mizzey.com'; }
function get_transient($n) { return $GLOBALS['transients'][$n] ?? false; }
function set_transient($n, $v, $ttl) { $GLOBALS['transients'][$n] = $v; $GLOBALS['ttl'][$n] = $ttl; return true; }
final class FakeDb {
    public $options = 'wp_options';
    public function esc_like($s) { return $s; }
    public function prepare($sql, ...$args) { return [$sql, $args]; }
    public function query($q) {
        if (! str_starts_with($q[0], 'INSERT IGNORE')) { return 0; }
        if (isset($GLOBALS['claims'][$q[1][0]])) { return 0; }
        $GLOBALS['claims'][$q[1][0]] = $q[1][1];
        return 1;
    }
}
$GLOBALS['wpdb'] = new FakeDb();
eval('namespace MizzeySite\Security;
final class RefusalLog { public static function record($l, $k, $t) { $GLOBALS["kept"][] = $l; return true; } }
final class Monitoring { public static function error(...$a) { $GLOBALS["alerts"]++; } }
final class VisitorAddress { public static function current() { return "203.0.113.9"; } public static function isReal($a) { return true; } public static function network($a) { return "203.0.113.0"; } }');
function wp_hash($v) { return md5($v); }
"""

    def verify(self, steps: str, payload: dict | None = None) -> dict:
        body = self.STUBS + steps + (
            " echo json_encode(['out' => $out, 'calls' => $GLOBALS['calls'], 'kept' => $GLOBALS['kept'],"
            " 'alerts' => $GLOBALS['alerts'], 'claims' => array_keys($GLOBALS['claims']),"
            " 'transients' => $GLOBALS['transients'], 'ttl' => $GLOBALS['ttl'] ?? []]);")
        return run(body, payload or {})

    def test_fr001_a_token_is_checked_once_and_a_sign_in_token_never_passes_register(self) -> None:
        step = f"$GLOBALS['option']['secret'] = $input['secret']; $out = [{TS}::verify('sign-in', 'tok'), {TS}::verify('sign-in', 'tok'), {TS}::verify('register', 'tok')];"
        passed = json.dumps({"success": True, "action": "sign-in", "hostname": "mizzey.com"})
        out = self.verify(step, {"secret": REAL_SECRET, "code": 200, "body": passed})
        self.assertEqual([True, True, False], out["out"])
        self.assertEqual(["tok"], out["calls"], "siteverify was asked more than once for one token")
        self.assertEqual(["turnstile"], out["kept"])

    def test_fr001_a_token_claimed_by_another_request_is_refused_before_siteverify(self) -> None:
        # A real secret, and three that only look like Cloudflare's published test secrets, keep the one-use claim.
        for secret in (REAL_SECRET, "4" + PASS_SECRET[1:], PASS_SECRET[:-3] + "AA", PASS_SECRET + "A"):
            with self.subTest(secret=secret):
                step = f"$GLOBALS['option']['secret'] = $input['secret']; $out = {TS}::verify('sign-in', 'tok');"
                first = self.verify(step, {"secret": secret})
                self.assertEqual(1, len(first["claims"]))
                self.assertTrue(first["claims"][0].startswith("mizzey_turnstile_claim_"))
                self.assertNotIn("tok", first["claims"][0])
                again = self.verify(step, {"secret": secret, "claims": {first["claims"][0]: "1"}})
                self.assertEqual([False, []], [again["out"], again["calls"]])

    def test_fr001_cloudflares_published_test_secrets_claim_nothing_since_every_test_token_is_the_same(self) -> None:
        claimed = {"mizzey_turnstile_claim_" + hashlib.sha256(b"tok").hexdigest()[:40]: "1"}
        for digit in "123":
            with self.subTest(digit=digit):
                step = f"$GLOBALS['option']['secret'] = $input['secret']; $out = {TS}::verify('sign-in', 'tok');"
                out = self.verify(step, {"secret": digit + PASS_SECRET[1:], "claims": claimed})
                self.assertEqual([True, ["tok"], list(claimed)], [out["out"], out["calls"], out["claims"]])

    def test_fr001_a_refused_sign_in_or_registration_reads_please_try_again_with_no_prefix(self) -> None:
        """WooCommerce puts its bold "Error:" before both; only our own sentence is freed of it."""
        self.assertIn("add_filter('woocommerce_add_error', [self::class, 'plain'])", read(SECURITY / "Turnstile.php"))
        words = {"Error:": "خطأ:", "Please try again.": "يرجى المحاولة مرة أخرى."}
        for told in ({}, words):
            with self.subTest(language="ar" if told else "en"):
                prefix, ours = (told.get(text, text) for text in ("Error:", "Please try again."))
                given = [f"<strong>{prefix}</strong> {ours}", ours, f"<strong>{prefix}</strong> Another.", "Another."]
                body = "$GLOBALS['told'] = $input['told'];" + f"echo json_encode(array_map([{TS}::class, 'plain'], $input['given']));"
                self.assertEqual([ours, ours, given[2], given[3]], run(body, {"told": told, "given": given}))

    def test_edge_case_an_empty_token_is_refused_while_cloudflare_can_be_reached(self) -> None:
        out = self.verify(f"$out = {TS}::verify('sign-in', '');")
        self.assertEqual([False, ["turnstile"], 0], [out["out"], out["kept"], out["alerts"]])
        self.assertEqual("1", out["transients"][REACH])
        self.assertEqual(60, out["ttl"][REACH])

    def test_edge_case_an_empty_token_goes_through_with_the_alert_when_cloudflare_cannot_be_reached(self) -> None:
        out = self.verify(f"$out = {TS}::verify('sign-in', '');", {"down": True})
        self.assertEqual([True, ["turnstile_open"], 1], [out["out"], out["kept"], out["alerts"]])
        self.assertEqual("0", out["transients"][REACH])

    def test_edge_case_the_reach_flag_comes_from_the_last_siteverify_and_spares_a_probe(self) -> None:
        down = self.verify(f"$out = [{TS}::verify('sign-in', 'tok'), {TS}::verify('register', '')];", {"down": True})
        self.assertEqual([True, True], down["out"])
        self.assertEqual(["tok"], down["calls"], "the empty token probed again inside the 60 seconds")
        up = self.verify(f"$out = {TS}::verify('register', '');", {"transients": {REACH: "1"}})
        self.assertEqual([False, []], [up["out"], up["calls"]])


    def test_edge_case_one_wrong_key_does_not_open_the_forms_of_the_other_pair(self) -> None:
        out = self.verify("define('MIZZEY_TURNSTILE_INVISIBLE_SITE_KEY', '1x00000000000000000000BB'); define('MIZZEY_TURNSTILE_INVISIBLE_SECRET_KEY', 'wrong');"
                          f" $out = [{TS}::verify('checkout', 'tok'), {TS}::verify('checkout', ''), {TS}::verify('sign-in', '')];",
                          {"codes": {"wrong": ["invalid-input-secret"]}})
        self.assertEqual([True, True, False], out["out"])
        self.assertEqual("1", out["transients"][REACH])

    def test_edge_case_a_bad_request_never_marks_cloudflare_unreachable(self) -> None:
        out = self.verify(f"$out = [{TS}::verify('sign-in', 'tok'), {TS}::verify('register', '')];", {"codes": {PASS_SECRET: ["bad-request"]}})
        self.assertEqual([False, False], out["out"])
        self.assertEqual("1", out["transients"][REACH])
        self.assertEqual(0, out["alerts"])

    def test_edge_case_a_bad_request_to_the_probe_means_cloudflare_is_there(self) -> None:
        out = self.verify(f"$out = {TS}::verify('sign-in', '');", {"codes": {PASS_SECRET: ["bad-request"]}})
        self.assertEqual([False, ["probe"], "1", 0], [out["out"], out["calls"], out["transients"][REACH], out["alerts"]])

    def test_edge_case_a_wrong_or_missing_secret_stays_open_with_the_alert(self) -> None:
        for code in ("invalid-input-secret", "missing-input-secret"):
            for token in ("tok", ""):
                with self.subTest(code=code, token=token):
                    out = self.verify(f"$out = {TS}::verify('sign-in', '{token}');", {"codes": {PASS_SECRET: [code]}})
                    self.assertEqual([True, ["turnstile_open"], 1, "0"], [out["out"], out["kept"], out["alerts"], out["transients"][REACH]])

    def test_edge_case_a_body_that_is_not_siteverifys_is_no_answer_whatever_its_status(self) -> None:
        for status, body in ((502, "<html>Bad gateway</html>"), (200, ""), (403, '{"error":"blocked"}'), (200, '"ok"')):
            for token in ("tok", ""):
                with self.subTest(status=status, body=body, token=token):
                    out = self.verify(f"$out = {TS}::verify('sign-in', '{token}');", {"code": status, "body": body})
                    self.assertEqual([True, ["turnstile_open"], 1, "0"], [out["out"], out["kept"], out["alerts"], out["transients"][REACH]])


class Fr001SignInLink(unittest.TestCase):
    """The sign-in link: its route and its no-script form both refuse without a token, and queue no letter."""

    BODY = Fr001Verify.STUBS + r"""
class WP_REST_Request implements ArrayAccess {
    private array $params = [];
    public function __construct(...$a) {}
    public function set_param($k, $v) { $this->params[$k] = $v; }
    public function get_param($k) { return $this->params[$k] ?? null; }
    public function offsetExists($k): bool { return isset($this->params[$k]); }
    public function offsetGet($k): mixed { return $this->params[$k] ?? null; }
    public function offsetSet($k, $v): void { $this->params[$k] = $v; }
    public function offsetUnset($k): void {}
}
class WP_REST_Response { public function __construct(public $data = null, public $status = 200) {} public function get_status() { return $this->status; } }
class Gone extends Exception {}
$GLOBALS['error'] = [];
function add_action($h, ...$a) { $GLOBALS['hooks'][] = $h; }
function is_user_logged_in() { return false; }
function is_account_page() { return true; }
function wp_unslash($v) { return $v; }
function sanitize_text_field($v) { return trim($v); }
function sanitize_email($v) { return $v; }
function is_email($v) { return str_contains($v, '@'); }
function wp_verify_nonce($n, $a) { return true; }
function wp_safe_redirect($u) { throw new Gone(); }
function add_query_arg($a, $u) { return $u; }
function wc_get_page_permalink($p) { return 'https://mizzey.com/my-account/'; }
eval('namespace MizzeySite\Accounts; final class AccountAccess { public static function returnTo() { return ""; } }');
eval('namespace MizzeySite\Security; final class EmailCap { public static bool $open = true; public static function open() { return self::$open; } public static function verdict() { return null; } }');
eval('namespace MizzeySite\Security; final class TooManyRequests { public static function response($v) { return new \WP_REST_Response(null, 429); } }');
$accounts = dirname($argv[1]) . '/Accounts';
require $accounts . '/SignInLink.php';
require $accounts . '/LinkRequestForm.php';
$queued = static fn () => (new ReflectionProperty('MizzeySite\Accounts\SignInLink', 'queued'))->getValue();
$ask = static function (?string $token) {
    $request = new WP_REST_Request(); $request->set_param('email', 'nour@example.com');
    if (null !== $token) { $request->set_param('cf-turnstile-response', $token); }
    return \MizzeySite\Accounts\SignInLink::requestRoute($request) instanceof WP_Error;
};
"""

    def test_fr001_the_route_refuses_without_a_token_and_queues_nothing(self) -> None:
        out = run(self.BODY + "echo json_encode([$ask(null), $queued(), $ask('tok'), $queued()]);", {})
        self.assertEqual([True, [], False, ["nour@example.com"]], out)

    def test_fr001_the_no_script_form_shows_the_refusal_and_queues_nothing(self) -> None:
        out = run(self.BODY + r"""
            $_POST = ['mizzey_link_email' => 'nour@example.com', 'mizzey-link-nonce' => 'n'];
            \MizzeySite\Accounts\LinkRequestForm::handle();
            $refused = [\MizzeySite\Accounts\LinkRequestForm::state(), $queued()];
            $_POST['cf-turnstile-response'] = 'tok'; $sent = false;
            try { \MizzeySite\Accounts\LinkRequestForm::handle(); } catch (Gone $e) { $sent = true; }
            echo json_encode([$refused, $sent, $queued()]);""", {})
        self.assertEqual([[{"state": "refused", "email": "nour@example.com"}, []], True, ["nour@example.com"]], out)

    def test_fr004_a_full_email_cap_answers_before_the_bot_check_and_the_form_says_busy(self) -> None:
        out = run(self.BODY + r"""
            \MizzeySite\Security\EmailCap::$open = false;
            $answer = $ask(null);
            $_POST = ['mizzey_link_email' => 'nour@example.com', 'mizzey-link-nonce' => 'n'];
            \MizzeySite\Accounts\LinkRequestForm::handle();
            echo json_encode([$answer, \MizzeySite\Accounts\LinkRequestForm::state(), $queued()]);""", {})
        self.assertEqual([False, {"state": "busy", "email": "nour@example.com"}, []], out)


class Sc003NoSecret(unittest.TestCase):
    def test_sc003_no_turnstile_secret_is_in_the_repository(self) -> None:
        pattern = re.compile(r"0x4AAAAAA[A-Za-z0-9_-]{10,}")
        for folder in (SITE / "src", SITE / "assets", THEME / "inc", THEME / "assets", ROOT / "tools" / "scenarios"):
            for path in folder.rglob("*"):
                if path.suffix in {".php", ".js", ".py", ".json"}:
                    with self.subTest(path=path.name):
                        self.assertIsNone(pattern.search(path.read_text(encoding="utf-8", errors="ignore")))


# WordPress's own script modules class, with our module registered as on init 9 and a page's script that names it.
PAGE = CORE[:CORE.index("require $wp . '/wp-includes")] + r"""
function is_admin() { return false; }
function esc_html($t) { return $t; }
function determine_locale() { return 'en_US'; }
function plugins_url($p) { return 'https://example.com/' . $p; }
function get_option($name, $default = false) { return $GLOBALS['option']; }
require $wp . '/wp-includes/class-wp-script-modules.php';
require $argv[2] . '/TurnstileSettings.php';
require $argv[2] . '/Turnstile.php';
$GLOBALS['option'] = $with ? ['site' => '1x00000000000000000000AA', 'secret' => '1x0000000000000000000000000000000AA'] : [];
MizzeySite\Security\Turnstile::module();
echo '<form>' . MizzeySite\Security\Turnstile::slot('sign-in') . "</form>\n";
wp_script_modules()->enqueue('mizzey-theme/account', 'https://example.com/account.js', MizzeySite\Security\Turnstile::imports());
wp_script_modules()->print_import_map();
wp_script_modules()->print_script_module_preloads();
wp_script_modules()->print_enqueued_script_modules();
"""


class Fr001Script(unittest.TestCase):
    LOADERS = (THEME / "assets" / "js" / "account.js", THEME / "assets" / "js" / "account-tracking.js",
               SITE / "src" / "Storefront" / "product" / "details" / "entry.js")

    def page(self, keys: bool) -> str:
        php, wp = shutil.which("php"), core_class()
        if php is None or wp is None:
            raise unittest.SkipTest("php or the local WordPress install is not here")
        done = subprocess.run([php, "-r", PAGE, str(wp), str(SECURITY), "1" if keys else "0"], capture_output=True, text=True, encoding="utf-8")
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        self.assertNotIn("DOING_IT_WRONG", done.stdout)
        return done.stdout

    def test_fr001_a_rendered_page_names_the_module_in_its_import_map_and_loads_nothing(self) -> None:
        page = self.page(True)
        self.assertIn("account.js", page)
        self.assertIn('data-mizzey-turnstile="sign-in"', page)
        self.assertEqual(1, page.count("turnstile.js"))
        self.assertRegex(page, r'"mizzey-site/turnstile":"https://example\.com/mizzey-site/assets/turnstile\.js')
        self.assertNotIn("challenges.cloudflare.com", page)

    def test_fr001_without_keys_the_module_is_unknown_and_the_forms_script_is_still_printed(self) -> None:
        page = self.page(False)
        self.assertIn("account.js", page)
        self.assertNotIn("turnstile.js", page)

    def test_fr001_nothing_enqueues_the_script_and_every_forms_script_names_it(self) -> None:
        self.assertNotRegex(read(SECURITY / "Turnstile.php"), r"wp_enqueue|wp_register_script\(")
        for path in (THEME / "inc" / "account.php", THEME / "inc" / "account-tracking.php", THEME / "inc" / "checkout-page.php",
                     SITE / "src" / "Storefront" / "ProductDetails.php"):
            with self.subTest(path=path.name):
                self.assertIn("use MizzeySite\\Security\\Turnstile;", read(path))
                self.assertIn("Turnstile::imports()", read(path))

    def test_fr001_every_page_names_the_module_and_loads_nothing_so_in_place_moves_still_work(self) -> None:
        """The in-place navigation (specs/071) refuses a page whose import map has a name the page on screen lacks."""
        from tools.tests import test_console_notice as console

        registered = "wp_register_script_module('mizzey-site/turnstile', 'https://example.com/turnstile.js', [], '1');\n"
        with tempfile.TemporaryDirectory() as folder:
            for on in (True, False):
                core = console.CORE.replace("$init = eval(", (registered if on else "") + "$init = eval(")
                with self.subTest(registered=on), mock.patch.object(console, "CORE", core):
                    page = console.theme_page(True, Path(folder) / "init.php")
                    self.assertNotIn("DOING_IT_WRONG", page)
                    self.assertIn('"id":"mizzey-theme\\/ui-js-module"', page, "ui.js is printed")
                    # Once: in the import map, never preloaded and never loaded with the page.
                    self.assertEqual(1 if on else 0, page.count("turnstile.js"))
                    self.assertEqual(on, '"mizzey-site/turnstile":"https://example.com/turnstile.js?ver=1"' in page)

    def test_fr001_the_loader_is_the_same_in_the_three_forms_scripts(self) -> None:
        blocks = set()
        for path in self.LOADERS:
            script = read(path)
            start = script.index("// The bot check (specs/070, FR-001)")
            blocks.add(script[start:script.index("addEventListener( type, botCheck, true );", start)])
        self.assertEqual(1, len(blocks))

    def test_fr001_every_forms_script_answers_the_hold_that_the_bot_check_puts_on_a_send(self) -> None:
        for path in self.LOADERS:
            with self.subTest(path=path.name):
                script = read(path)
                self.assertRegex(script, r"addEventListener\( ?'mizzey-hold'")
                self.assertRegex(script, r"addEventListener\( ?'mizzey-free'")

    def test_fr001_the_staff_door_carries_no_slot_so_its_button_is_busy_at_the_press_already(self) -> None:
        self.assertNotIn("Turnstile::slot(", read(SECURITY / "StaffDoor.php"))
        self.assertRegex(read(SITE / "assets" / "staff-door.js"), r"addEventListener\( ?'submit'[\s\S]*?press\(")

    def test_fr001_cloudflare_is_loaded_by_our_script_only_and_explicitly(self) -> None:
        self.assertIn("challenges.cloudflare.com/turnstile/v0/api.js?render=explicit", read(SITE / "assets" / "turnstile.js"))
        for folder in (THEME / "inc", SITE / "src"):
            for path in folder.rglob("*.php"):
                with self.subTest(path=path.name):
                    self.assertNotIn("turnstile/v0/api.js", read(path))
                    if path.name != "Turnstile.php":
                        self.assertNotIn("challenges.cloudflare.com", read(path))


if __name__ == "__main__":
    unittest.main()
