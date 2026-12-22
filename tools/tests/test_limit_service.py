"""The one limit service every launch-security limit uses (spec 070, slice 1; FR-000, NFR-05).

These run the service's pure parts with PHP and no WordPress: which address a per-address limit counts (FR-000: an
IPv6 /64 is one network, an IPv4-mapped address is its IPv4 client, and an address that is the proxy's or the server's
own is never taken for a visitor's), the decision a limit makes from its counter (K-1: under the number it serves, at
the number it refuses with the seconds to wait, and a passed window starts again), and the settings a store can change
(a number or window that is not a positive whole number falls back to its default). The database, the 429 and the
refusal record are proved by the integration scenario t183.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SECURITY = ROOT / "mizzey-site" / "src" / "Security"

PRELUDE = r"""
define('ABSPATH', __DIR__);
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function absint($value) { return abs((int) $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
$GLOBALS['options'] = [];
require $argv[1] . '/../Accounts/CustomerKey.php';
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'RequestLimits', 'RequestCounts', 'LimitSettings', 'Limiter'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
$input = json_decode(file_get_contents('php://stdin'), true);
"""


def run(body: str, payload: object) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", PRELUDE + body, str(SECURITY)], input=json.dumps(payload),
                          capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class Fr000VisitorAddress(unittest.TestCase):
    def test_fr000_an_ipv6_64_is_one_network_and_a_mapped_ipv4_is_its_client(self) -> None:
        cases = {
            "203.0.113.7": "203.0.113.7",
            "::ffff:203.0.113.7": "203.0.113.7",
            "2001:db8:1:2::1": "2001:db8:1:2::/64",
            "2001:db8:1:2:ffff:ffff:ffff:9": "2001:db8:1:2::/64",
            "2001:db8:1:3::1": "2001:db8:1:3::/64",
        }
        out = run("$o = []; foreach ($input as $a) { $o[$a] = \\MizzeySite\\Security\\VisitorAddress::network($a); }"
                  " echo json_encode($o);", list(cases))
        self.assertEqual(cases, out)

    def test_fr000_a_proxy_or_server_address_is_never_taken_for_a_visitor(self) -> None:
        # 203.0.113.0/24 and 198.51.100.0/24 (IPv4 documentation ranges) pass PHP's private and reserved filter on
        # PHP 8.1 to 8.3; the IPv6 documentation range 2001:db8::/32 does not, so the public IPv6 cases use 2001:4860.
        cases = {
            "203.0.113.7": True,
            "198.51.100.20": True,
            "8.8.8.8": True,
            "2001:4860:1:2::1": True,
            "::ffff:203.0.113.7": True,
            "192.168.1.20": False,
            "10.0.0.5": False,
            "172.18.0.3": False,
            "100.64.0.1": False,
            "100.127.255.254": False,
            "169.254.1.1": False,
            "0.0.0.0": False,
            "240.0.0.1": False,
            "::ffff:192.168.1.1": False,
            "fc00::1": False,
            "fd12:3456::1": False,
            "fe80::1": False,
            "::": False,
            "2001:db8:1:2::1": False,
            "127.0.0.1": False,
            "::1": False,
            "::ffff:127.0.0.1": False,
            "173.245.48.5": False,
            "104.16.0.1": False,
            "2606:4700::1111": False,
            "2a06:98c0::1": False,
            "": False,
            "not an address": False,
        }
        out = run("$o = []; foreach ($input as $a) { $o[$a] = \\MizzeySite\\Security\\VisitorAddress::isReal($a); }"
                  " echo json_encode($o);", list(cases))
        self.assertEqual(cases, out)

    def test_fr000_a_trusted_proxy_range_set_in_corex_is_never_taken_for_a_visitor(self) -> None:
        out = run("$GLOBALS['options']['corex_login_protection_settings'] = ['trusted_proxy_ranges' => ['198.51.100.0/24', '203.0.113.9']];"
                  " $o = []; foreach ($input as $a) { $o[$a] = \\MizzeySite\\Security\\VisitorAddress::isReal($a); }"
                  " echo json_encode($o);", ["198.51.100.20", "203.0.113.9", "203.0.113.7"])
        self.assertEqual({"198.51.100.20": False, "203.0.113.9": False, "203.0.113.7": True}, out)


class PhoneKey(unittest.TestCase):
    def test_a_phone_that_is_not_an_egyptian_mobile_is_keyed_by_its_digits_only(self) -> None:
        out = run("$l = new \\MizzeySite\\Security\\Limit('p', 'phone', 1, 60, 'P'); $o = [];"
                  " foreach ($input as $p) { $o[] = \\MizzeySite\\Security\\Limiter::identity($l, $p); } echo json_encode($o);",
                  ["+44 (20) 7946-0958", "44 20 7946 0958", "010 1234 5678", "no digits"])
        self.assertEqual(["442079460958", "442079460958", "01012345678", ""], out)

    def test_one_order_number_has_one_key_however_it_is_typed(self) -> None:
        out = run("$o = []; $l = new \\MizzeySite\\Security\\Limit('order', 'order', 3, 60, 'Order');"
                  " foreach ($input as $n) { $o[] = \\MizzeySite\\Security\\Limiter::identity($l, $n); } echo json_encode($o);",
                  ["1234", "01234", "#001234", "\u0661\u0662\u0663\u0664", "12a"])
        self.assertEqual(["1234", "1234", "1234", "1234", "12a"], out)


class K1LimitDecision(unittest.TestCase):
    BODY = (
        "$o = []; foreach ($input as $c) {"
        " $v = \\MizzeySite\\Security\\Limiter::decide($c['count'], $c['until'], $c['number'], $c['now']);"
        " $o[] = [$v->allowed, $v->retryAfter]; } echo json_encode($o);"
    )

    def test_k1_under_the_number_it_serves(self) -> None:
        self.assertEqual([[True, 0]], run(self.BODY, [{"count": 4, "until": 1060, "number": 5, "now": 1000}]))

    def test_k1_at_the_number_it_refuses_with_the_seconds_left_in_the_window(self) -> None:
        self.assertEqual([[False, 60], [False, 1]], run(self.BODY, [
            {"count": 5, "until": 1060, "number": 5, "now": 1000},
            {"count": 9, "until": 1060, "number": 5, "now": 1059},
        ]))

    def test_k1_a_passed_window_starts_again(self) -> None:
        self.assertEqual([[True, 0]], run(self.BODY, [{"count": 50, "until": 1000, "number": 5, "now": 1000}]))


class LimitSettingsAreSafe(unittest.TestCase):
    BODY = (
        "$d = ['cart' => new \\MizzeySite\\Security\\Limit('cart', 'address', 60, 60, 'Cart')];"
        " $o = []; foreach ($input as $stored) {"
        " $l = \\MizzeySite\\Security\\LimitSettings::apply($d, $stored)['cart']; $o[] = [$l->number, $l->window]; }"
        " echo json_encode($o);"
    )

    def test_a_stored_number_and_window_replace_the_defaults(self) -> None:
        self.assertEqual([[120, 300]], run(self.BODY, [{"cart": {"number": "120", "window": 300}}]))

    def test_a_value_that_is_not_a_positive_whole_number_keeps_the_default(self) -> None:
        self.assertEqual([[60, 60], [60, 60], [60, 60], [60, 60]], run(self.BODY, [
            {"cart": {"number": "0", "window": "-5"}},
            {"cart": {"number": "ten", "window": [1]}},
            {"cart": "120"},
            "not a list",
        ]))

    def test_a_value_above_the_ceiling_keeps_the_default(self) -> None:
        self.assertEqual([[60, 60]], run(self.BODY, [{"cart": {"number": 10 ** 9, "window": 10 ** 9}}]))

    CHANGES = (
        "$d = ['cart' => new \\MizzeySite\\Security\\Limit('cart', 'address', 60, 60, 'Cart'),"
        " 'cash' => new \\MizzeySite\\Security\\Limit('cash', 'phone', 3, 86400, 'Cash')];"
        " echo json_encode(\\MizzeySite\\Security\\LimitSettings::changes($d, $input));"
    )

    def test_the_screen_keeps_only_the_values_that_differ_from_the_declared_defaults(self) -> None:
        out = run(self.CHANGES, {"cart": {"number": "60", "window": "60"}, "cash": {"number": "5", "window": "86400"}})
        self.assertEqual({"stored": {"cash": {"number": 5}}, "invalid": []}, out)

    def test_an_empty_value_keeps_the_default_and_stores_nothing(self) -> None:
        out = run(self.CHANGES, {"cart": {"number": "", "window": ""}})
        self.assertEqual({"stored": [], "invalid": []}, out)

    def test_an_invalid_value_is_reported_by_its_limit(self) -> None:
        out = run(self.CHANGES, {"cart": {"number": "0", "window": "90"}, "cash": {"number": "ten", "window": str(10 ** 9)}})
        self.assertEqual({"stored": {"cart": {"window": 90}}, "invalid": ["Cart", "Cash"]}, out)

    def test_a_window_in_minutes_is_kept_in_seconds_and_a_window_in_seconds_is_kept_as_it_is(self) -> None:
        out = run("define('MINUTE_IN_SECONDS', 60); function sanitize_key($k) { return strtolower($k); }"
                  " require $argv[1] . '/LimitsScreen.php';"
                  " echo json_encode(\\MizzeySite\\Security\\LimitsScreen::seconds($input));", {
                      "cart": {"number": " 7 ", "window": "5", "unit": "minutes"},
                      "cash": {"number": "", "window": "90", "unit": "seconds"},
                      "track": {"number": "3", "window": "1.5", "unit": "minutes"},
                  })
        self.assertEqual({
            "cart": {"number": "7", "window": "300"},
            "cash": {"number": "", "window": "90"},
            "track": {"number": "3", "window": "1.5"},
        }, out)

    def test_an_unknown_kind_of_key_is_refused_when_a_limit_is_defined(self) -> None:
        out = run("try { new \\MizzeySite\\Security\\Limit('x', 'cookie', 1, 1, 'X'); echo json_encode('made'); }"
                  " catch (\\InvalidArgumentException $e) { echo json_encode('refused'); }", None)
        self.assertEqual("refused", out)


if __name__ == "__main__":
    unittest.main()
