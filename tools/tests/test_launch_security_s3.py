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
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'LimitSettings', 'Limiter', 'ReservedUsernames'] as $file) {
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
    def test_fr004_three_hundred_codes_and_links_an_hour_for_the_whole_store(self) -> None:
        limit = run(DECLARED, "email_sends")
        self.assertIsNotNone(limit)
        self.assertEqual(["store", 300, 3600, "Please try again in a few minutes."], limit[:4])
        self.assertEqual("store", limit[4])

    def test_fr004_email_codes_and_sign_in_links_ask_the_cap(self) -> None:
        cap = source("src/Security/EmailCap.php")
        self.assertIn("Limiter::check(self::LIMIT)", cap)
        self.assertIn("Limiter::attempt(self::LIMIT)", cap)
        self.assertIn("public const LIMIT = 'email_sends'", cap)
        code = source("src/Accounts/EmailCode.php")
        self.assertIn("EmailCap::open()", code)
        self.assertIn("EmailCap::take()", code)
        link = source("src/Accounts/SignInLink.php")
        self.assertIn("EmailCap::open()", link)
        self.assertIn("EmailCap::take()", link)
        self.assertIn("TooManyRequests::response", link)
        self.assertIn("src/Security/EmailCap.php", source("mizzey-site.php"))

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
    def test_fr012_production_needs_both_constants_and_other_sites_are_reported_only(self) -> None:
        body = ("require $argv[1] . '/BaselineReport.php';"
                " echo json_encode(array_map(fn ($c) => \\MizzeySite\\Security\\BaselineReport::adminConstants(...$c),"
                " $input));")
        out = run(body, [["production", True, True], ["production", True, False], ["production", False, True],
                         ["staging", False, False], ["local", True, True]])
        self.assertEqual(["pass", "review", "review", "pass", "pass"], out)

    def test_fr012_the_check_fails_when_the_constants_are_missing_in_production(self) -> None:
        text = source("src/Security/BaselineReport.php")
        self.assertRegex(text, r"CONTROLS\s*=\s*\[[^\]]*'admin_constants'")


if __name__ == "__main__":
    unittest.main()
