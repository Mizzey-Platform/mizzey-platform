"""Launch security slice 3 (spec 070): the sign-in network limit, reserved usernames, the store-wide email cap and the
admin constants in the security check (FR-002, FR-003, FR-004, FR-012).

These run the pure parts with PHP and no WordPress: the limits each requirement declares, the lock that a network's
fiftieth failed sign-in starts, the reserved names a new or renamed account may not take, and the check's judgement of
the two admin constants. The wiring (the sign-in filter's order, the email paths asking the cap, the check's rows) is
read from the source. The database, the refusals and the alert are proved by the integration scenario t185.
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

PRELUDE = r"""
define('ABSPATH', __DIR__);
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function absint($value) { return abs((int) $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function username_exists($login) { return in_array(strtolower($login), $GLOBALS['logins'], true) ? 7 : false; }
$GLOBALS['options'] = [];
$GLOBALS['logins'] = [];
require $argv[1] . '/../Accounts/CustomerKey.php';
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'RequestLimits', 'RequestCounts', 'LimitSettings', 'Limiter', 'ReservedUsernames', 'EmailCap'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
$input = json_decode(file_get_contents('php://stdin'), true);
"""


def run(body: str, payload: object = None) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", PRELUDE + body, str(SECURITY)], input=json.dumps(payload),
                          capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def source(path: str) -> str:
    return (SITE / path).read_text(encoding="utf-8")


DECLARED = (
    "$l = \\MizzeySite\\Security\\LimitSettings::declared()[$input] ?? null;"
    " echo json_encode($l === null ? null : [$l->key, $l->number, $l->window, $l->message,"
    " \\MizzeySite\\Security\\Limiter::identity($l, null)]);"
)


class Fr002SignInNetwork(unittest.TestCase):
    def test_fr002_fifty_failed_sign_ins_from_one_network_in_fifteen_minutes(self) -> None:
        limit = run(DECLARED, "sign_in_network")
        self.assertIsNotNone(limit)
        self.assertEqual(["address", 50, 900], limit[:3])

    def test_fr002_the_fiftieth_failure_locks_the_network_for_a_full_fifteen_minutes(self) -> None:
        body = ("echo json_encode(array_map(fn ($c) => \\MizzeySite\\Security\\Limiter::lockUntil(...$c), $input));")
        # count after the failure, the window's end, the number, the window, now
        out = run(body, [[49, 1000, 50, 900, 990], [50, 1000, 50, 900, 990], [51, 1000, 50, 900, 990],
                         [50, 2000, 50, 900, 990]])
        self.assertEqual([1000, 1890, 1000, 2000], out)

    def test_fr002_the_network_check_runs_after_corex_lockout_and_before_the_generic_message(self) -> None:
        text = source("src/Security/SignInNetwork.php")
        self.assertRegex(text, r"add_filter\(\s*'authenticate',\s*\[self::class,\s*'refuse'\],\s*31")
        self.assertIn("add_action('wp_login_failed'", text)
        self.assertIn("SignInMessages::LOCKED", text)
        self.assertIn("Limiter::fail('sign_in_network'", text)
        self.assertIn("SignInNetwork::register()", source("src/Security/Security.php"))
        self.assertIn("src/Security/SignInNetwork.php", source("mizzey-site.php"))


class Fr003ReservedUsernames(unittest.TestCase):
    def test_fr003_the_reserved_names(self) -> None:
        out = run("echo json_encode(\\MizzeySite\\Security\\ReservedUsernames::names());")
        self.assertEqual(["admin", "administrator", "root", "mizzey", "support"], out)

    def test_fr003_a_reserved_name_is_refused_unless_an_account_already_holds_it(self) -> None:
        body = ("$GLOBALS['logins'] = $input; echo json_encode("
                "\\MizzeySite\\Security\\ReservedUsernames::illegal(['someone']));")
        self.assertEqual(["someone", "admin", "administrator", "root", "mizzey", "support"], run(body, []))
        self.assertEqual(["someone", "administrator", "root", "mizzey", "support"], run(body, ["admin"]))

    def test_fr003_a_reserved_name_is_matched_whatever_its_case(self) -> None:
        body = "echo json_encode(array_map(fn ($n) => \\MizzeySite\\Security\\ReservedUsernames::reserved($n), $input));"
        self.assertEqual([True, True, True, False, False], run(body, ["Admin", " ROOT ", "Mizzey", "admin2", "ahmed"]))

    def test_fr003_registered_and_reported_by_the_security_check(self) -> None:
        self.assertIn("add_filter('illegal_user_logins'", source("src/Security/ReservedUsernames.php"))
        self.assertIn("ReservedUsernames::register()", source("src/Security/Security.php"))
        self.assertIn("src/Security/ReservedUsernames.php", source("mizzey-site.php"))
        self.assertIn("'reserved_usernames'", source("src/Security/BaselineReport.php"))


class Fr004EmailCap(unittest.TestCase):
    def test_fr004_three_hundred_links_and_change_codes_an_hour_for_the_whole_store(self) -> None:
        limit = run(DECLARED, "email_sends")
        self.assertIsNotNone(limit)
        self.assertEqual(["store", 300, 3600, "Please try again in a few minutes."], limit[:4])
        self.assertEqual("store", limit[4])

    def test_fr004_sign_up_codes_draw_from_their_own_two_hundred_an_hour(self) -> None:
        limit = run(DECLARED, "email_sends_signup")
        self.assertIsNotNone(limit)
        self.assertEqual(["store", 200, 3600, "Please try again in a few minutes.", "store"], limit)

    def test_fr004_a_visitor_code_counts_against_sign_up_and_an_account_code_against_email_sends(self) -> None:
        body = "echo json_encode([\\MizzeySite\\Security\\EmailCap::forCodes(false), \\MizzeySite\\Security\\EmailCap::forCodes(true)]);"
        self.assertEqual(["email_sends_signup", "email_sends"], run(body))

    def test_fr004_both_caps_answer_a_flat_retry_after_of_three_hundred_seconds(self) -> None:
        body = ("$v = \\MizzeySite\\Security\\EmailCap::refusal(\\MizzeySite\\Security\\LimitVerdict::refuse($input), 'email_sends_signup');"
                " echo json_encode([$v->allowed, $v->retryAfter, $v->limit, $v->message]);")
        for window_left in (5, 3599):
            self.assertEqual([False, 300, "email_sends_signup", "Please try again in a few minutes."], run(body, window_left))

    def test_fr004_operations_are_warned_at_eighty_percent_of_either_cap(self) -> None:
        body = "echo json_encode(array_map(fn ($c) => \\MizzeySite\\Security\\EmailCap::near(...$c), $input));"
        out = run(body, [[239, 300], [240, 300], [300, 300], [159, 200], [160, 200], [4, 5], [3, 5]])
        self.assertEqual([False, True, True, False, True, True, False], out)

    def test_fr004_both_caps_are_on_the_limits_screen(self) -> None:
        body = "echo json_encode(array_keys(\\MizzeySite\\Security\\LimitSettings::labels()));"
        self.assertTrue({"email_sends", "email_sends_signup"} <= set(run(body)))

    def test_fr004_codes_count_by_network_an_ipv6_64_is_one(self) -> None:
        body = ("require $argv[1] . '/../Accounts/EmailCode.php';"
                " $m = new ReflectionMethod(\\MizzeySite\\Accounts\\EmailCode::class, 'network'); $m->setAccessible(true);"
                " $out = []; foreach ($input as $a) { $_SERVER['REMOTE_ADDR'] = $a; $out[] = $m->invoke(null); }"
                " echo json_encode($out);")
        out = run(body, ["2001:db8:1:2::5", "2001:db8:1:2:ffff::9", "2001:db8:1:3::5", "203.0.113.7"])
        self.assertEqual(out[0], out[1])
        self.assertNotEqual(out[0], out[2])
        self.assertEqual("203.0.113.7", out[3])

    def test_fr004_cap_refusals_are_kept_in_the_refusal_record_and_a_lock_timeout_is_not_called_reached(self) -> None:
        cap = source("src/Security/EmailCap.php")
        self.assertIn("RefusalLog::record(", cap)
        self.assertIn("Monitoring::quiet(", cap)
        self.assertIn("'unchecked'", cap)

    def test_fr004_the_link_form_reads_the_route_answer_and_never_says_sent_when_refused(self) -> None:
        form = source("src/Accounts/LinkRequestForm.php")
        self.assertRegex(form, r"\$response\s*=\s*SignInLink::requestRoute\(\$request\)")
        self.assertIn("429 === $response->get_status()", form)
        self.assertIn("'busy'", form)
        theme = (ROOT / "mizzey-theme" / "inc" / "account.php").read_text(encoding="utf-8")
        self.assertIn("LinkRequestForm::busyMessage()", theme)

    def test_fr004_a_busy_code_notice_is_never_hidden_behind_an_expired_code(self) -> None:
        theme = (ROOT / "mizzey-theme" / "inc" / "account.php").read_text(encoding="utf-8")
        card = theme[theme.index("function code_card("):]
        self.assertLess(card.index("'busy' === $kind"), card.index("'expired' === $view"))

    def test_fr004_email_codes_and_sign_in_links_ask_the_cap(self) -> None:
        cap = source("src/Security/EmailCap.php")
        self.assertIn("Limiter::check($limit)", cap)
        self.assertIn("Limiter::attempt($limit)", cap)
        self.assertIn("public static function open(string $limit = self::LIMIT)", cap)
        self.assertIn("public static function take(string $limit = self::LIMIT)", cap)
        self.assertIn("public const LIMIT = 'email_sends'", cap)
        code = source("src/Accounts/EmailCode.php")
        self.assertIn("EmailCap::open($cap)", code)
        self.assertIn("EmailCap::take($cap)", code)
        self.assertIn("VisitorAddress::network(", code)
        link = source("src/Accounts/SignInLink.php")
        self.assertIn("EmailCap::open()", link)
        self.assertIn("EmailCap::take()", link)
        self.assertIn("TooManyRequests::response", link)
        self.assertIn("src/Security/EmailCap.php", source("mizzey-site.php"))

    def test_fr004_the_network_is_counted_before_the_cap_so_a_closed_cap_writes_no_unbounded_holds(self) -> None:
        code = source("src/Accounts/EmailCode.php")
        permits = code[code.index("public static function permits("):code.index("public static function issue(")]
        self.assertLess(permits.index("WindowCounter::raise($key, $now, self::NETWORK_WINDOW)"),
                        permits.index("EmailCap::open($cap)"))
        self.assertLess(permits.index("EmailCap::open($cap)"), permits.index("EmailCap::take($cap)"))

    def test_fr004_password_reset_requests_are_counted_by_network(self) -> None:
        recovery = source("src/Security/RecoveryLimiter.php")
        self.assertIn("self::key('address', VisitorAddress::network($address))", recovery)
        self.assertEqual(2, recovery.count("VisitorAddress::network($address)"))

    def test_fr004_a_sign_up_past_the_cap_reads_busy_with_or_without_a_live_hold(self) -> None:
        self.assertRegex(source("src/Accounts/CodeStep.php"),
                         r"(?s)\$closed\s*= EmailCap::closed\(EmailCap::SIGNUP\);\s*\$token\s*= PendingRegistration::hold\(.*EmailCap::refused\(\) \|\| \$closed")
        self.assertRegex(source("src/Security/EmailCap.php"),
                         r"function closed\(string \$limit = self::LIMIT\): bool\s*\{\s*return ! Limiter::check\(\$limit\)->allowed;")

    def test_fr004_a_refused_code_tells_the_shopper_to_try_again_and_alerts_the_owner(self) -> None:
        self.assertIn("'busy'", source("src/Accounts/CodeStep.php"))
        self.assertRegex(source("src/Security/EmailCap.php"), r"Monitoring::error\(\s*'limit'")
        self.assertIn("'limit'", source("src/Security/Monitoring.php"))

    def test_k2_the_cap_message_has_its_arabic(self) -> None:
        po = (SITE / "languages" / "mizzey-site-ar.po").read_text(encoding="utf-8")
        match = re.search(r'msgid "Please try again in a few minutes\."\nmsgstr "([^"]+)"', po)
        self.assertIsNotNone(match)
        self.assertIn("Please try again in a few minutes.",
                      (SITE / "languages" / "mizzey-site-ar.l10n.php").read_text(encoding="utf-8"))


class Fr012AdminConstants(unittest.TestCase):
    def test_fr012_staging_and_production_need_both_constants_local_and_development_are_exempt(self) -> None:
        body = ("require $argv[1] . '/BaselineReport.php';"
                " echo json_encode(array_map(fn ($c) => \\MizzeySite\\Security\\BaselineReport::adminConstants(...$c),"
                " $input));")
        out = run(body, [["production", True, True], ["production", True, False], ["production", False, True],
                         ["staging", False, False], ["staging", True, True], ["local", False, False],
                         ["development", False, False]])
        self.assertEqual(["pass", "review", "review", "review", "pass", "pass", "pass"], out)

    def test_fr012_the_detail_names_the_environment_judged(self) -> None:
        body = ("require $argv[1] . '/BaselineReport.php';"
                " echo json_encode(array_map(fn ($e) => \\MizzeySite\\Security\\BaselineReport::adminConstantsDetail($e), $input));")
        out = run(body, ["staging", "local"])
        self.assertIn("staging", out[0])
        self.assertIn("local", out[1])
        self.assertNotEqual(out[0].replace("staging", ""), out[1].replace("local", ""))

    def test_fr012_the_check_fails_when_the_constants_are_missing_in_production(self) -> None:
        text = source("src/Security/BaselineReport.php")
        self.assertRegex(text, r"CONTROLS\s*=\s*\[[^\]]*'admin_constants'")


if __name__ == "__main__":
    unittest.main()
