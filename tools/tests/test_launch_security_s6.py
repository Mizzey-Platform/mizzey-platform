"""Launch security slice 6 (spec 070): the daily summary and the burst alert (FR-014).

These run the code with PHP and no WordPress: what a day's figures say, the hour in which a limit was reached more than
20 times, the day with nothing to report, one summary a day, the fixed hour in the site's time zone, the burst counter
and its quiet hour, and who is told. The counter and the refusal record are stand-ins held in memory; the database, the
scheduled event, the email and the screen are proved by the integration scenario t190. The wiring is read from the
source.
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
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
foreach (['options' => [], 'mails' => [], 'mail_works' => true, 'told' => [], 'events' => [], 'actions' => [],
    'zone' => 'Africa/Cairo', 'users' => ['administrator' => ['owner@example.invalid'], 'shop_manager' => ['manager@example.invalid']]] as $name => $value) {
    $GLOBALS[$name] = $value;
}
function __($text, $domain = '') { return $text; }
function apply_filters($name, $value) { return $value; }
function add_action($name, $callback, $priority = 10) { $GLOBALS['actions'][$name][] = $callback; }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option($name, $value, $autoload = null) { $GLOBALS['options'][$name] = $value; return true; }
function delete_option($name) { unset($GLOBALS['options'][$name]); return true; }
function admin_url($path = '') { return 'https://store.invalid/wp-admin/' . $path; }
function is_email($address) { return str_contains((string) $address, '@'); }
function wp_timezone() { return new DateTimeZone($GLOBALS['zone']); }
function wp_date($format, $time) { return (new DateTimeImmutable('@' . $time))->setTimezone(wp_timezone())->format($format); }
function wp_mail($to, $subject, $body) { $GLOBALS['mails'][] = [$to, $subject, $body]; return $GLOBALS['mail_works']; }
function wp_next_scheduled($hook) { return $GLOBALS['events'][$hook][0] ?? false; }
function wp_schedule_event($time, $every, $hook) { $GLOBALS['events'][$hook][] = $time; return true; }
function wp_clear_scheduled_hook($hook) { unset($GLOBALS['events'][$hook]); return 1; }
function translate_user_role($name) { return $name; }
function wp_roles() {
    return new class {
        public array $roles = [
            'administrator'    => ['name' => 'Administrator', 'capabilities' => ['manage_options' => true, 'manage_woocommerce' => true]],
            'shop_manager'     => ['name' => 'Shop manager', 'capabilities' => ['manage_woocommerce' => true]],
            'customer'         => ['name' => 'Customer', 'capabilities' => ['read' => true]],
            'mizzey_marketing' => ['name' => 'Marketing', 'capabilities' => ['edit_posts' => true, 'manage_woocommerce' => false]],
        ];
    };
}
function get_users($args) {
    $found = [];
    foreach ($args['role__in'] as $role) {
        foreach ($GLOBALS['users'][$role] ?? [] as $n => $email) {
            $found[$email] = (object) ['ID' => crc32($email) % 1000, 'user_email' => $email];
        }
    }
    return array_slice(array_values($found), 0, $args['number']);
}
eval('namespace MizzeySite\Security;
final class WindowCounter {
    public static array $rows = [];
    public static int $asked = 0;
    public static function read(string $key, int $now, int $window): array {
        self::$asked++;
        $row = self::$rows[$key] ?? null;
        return $row !== null && $row[1] > $now ? ["count" => $row[0], "until" => $row[1]] : ["count" => 0, "until" => $now + $window];
    }
    public static function write(string $key, int $count, int $until): void { self::$rows[$key] = [$count, $until]; }
    public static function bump(string $key, int $until): void { self::$asked++; self::$rows[$key] = [(self::$rows[$key][0] ?? 0) + 1, $until]; }
    public static function sum(array $keys): int { self::$asked++; return array_sum(array_map(fn ($k) => self::$rows[$k][0] ?? 0, $keys)); }
    public static function claim(string $key, int $now, int $until): bool {
        if ((self::$rows[$key][1] ?? 0) > $now) { return false; }
        self::$rows[$key] = [1, $until];
        return true;
    }
    public static function forget(string $key): void { unset(self::$rows[$key]); }
}
final class RefusalLog {
    public static array $minutes = [];
    public static int $networks = 0;
    public static array $asked = [];
    public static function minutes(int $from, int $to): array { self::$asked[] = [$from, $to]; return self::$minutes; }
    public static function keys(string $limit, int $from, int $to): int { return $limit === "sign_in_network" ? self::$networks : 0; }
}');
foreach (['Limit', 'LimitSettings', 'LimitsScreen', 'SecurityAlerts', 'RefusalBurst', 'SecuritySummary'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
use MizzeySite\Security\{LimitsScreen, RefusalBurst, RefusalLog, SecurityAlerts, SecuritySummary, WindowCounter};
SecurityAlerts::$sink = function (array $entry) { $GLOBALS['told'][] = $entry; return true; };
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


# 22 December 2026 08:00 in Cairo (UTC+2).
EIGHT = 1797919200
SUMMARISE = ("$s = SecuritySummary::summarise($input['minutes'], $input['networks'], $input['accounts'], "
             f"{EIGHT} - 86400, {EIGHT});")


def day(minutes: dict, networks: int = 0, accounts: int | None = 0) -> dict:
    return {"minutes": minutes, "networks": networks, "accounts": accounts}


class Fr014Figures(unittest.TestCase):
    def test_fr014_each_limit_counts_refusals_not_rows(self) -> None:
        start = EIGHT - 7200
        out = run(SUMMARISE + " echo json_encode($s['limits']);",
                  day({"email_sends": {str(start): 7, str(start + 60): 5}, "sign_in_network": {str(start): 2}}))
        self.assertEqual({"email_sends": [12, 12], "sign_in_network": [2, 2]},
                         {name: [row["refusals"], row["peak"]] for name, row in out.items()})
        self.assertEqual("Sign-in links and email change codes sent by the store", out["email_sends"]["label"])

    def test_fr014_more_than_20_within_any_hour_is_marked_and_20_is_not(self) -> None:
        start = EIGHT - 36000 + 1800  # The hour that holds them starts at half past, not on the hour.
        out = run(SUMMARISE + " echo json_encode(array_map(fn ($l) => $l['marked'], $s['limits']));", day({
            "a": {str(start): 10, str(start + 59 * 60): 11},
            "b": {str(start): 10, str(start + 59 * 60): 10},
            "c": {str(start): 20, str(start + 60 * 60): 20},
        }))
        self.assertEqual({"a": True, "b": False, "c": False}, out)

    def test_fr014_the_text_gives_lockouts_turnstile_and_the_marked_limit(self) -> None:
        start = str(EIGHT - 7200)
        out = run(SUMMARISE + " echo json_encode(SecuritySummary::text($s));", day(
            {"email_sends": {start: 25}, "email_sends_signup": {start: 3}, "turnstile": {start: 4},
             "turnstile_open": {start: 6}}, networks=2, accounts=3))
        self.assertIn("2026-12-21 08:00", out)
        self.assertIn("2026-12-22 08:00", out)
        self.assertRegex(out, r"2026-12-22 08:00: 32\n")  # The 6 let through without a check are not refusals.
        self.assertRegex(out, r"Sign-in links and email change codes sent by the store: 25 .*more than 20 within an hour")
        self.assertRegex(out, r"Sign-up codes sent by the store: 3\n")
        self.assertRegex(out, r"Sign-in lockouts: 2 by network address, 3 by account")
        self.assertRegex(out, r"Turnstile: 4 failed checks, 6 forms let through")

    def test_fr014_lockouts_corex_cannot_tell_are_said_to_be_unavailable_and_a_full_read_says_or_more(self) -> None:
        start = str(EIGHT - 7200)
        out = run(SUMMARISE + " echo json_encode(SecuritySummary::text($s));", day({"x": {start: 1}}, accounts=None))
        self.assertIn("by account: not available", out)
        out = run(SUMMARISE + " echo json_encode(SecuritySummary::text($s));", day({"x": {start: 1}}, accounts=100))
        self.assertIn("100 or more by account", out)

    def test_fr014_a_day_is_empty_only_when_nothing_at_all_was_recorded(self) -> None:
        body = SUMMARISE + " echo json_encode(SecuritySummary::isEmpty($s));"
        start = str(EIGHT - 7200)
        self.assertTrue(run(body, day({})))
        self.assertTrue(run(body, day({}, accounts=None)))
        self.assertFalse(run(body, day({}, accounts=1)))
        self.assertFalse(run(body, day({"cart": {start: 1}})))
        self.assertFalse(run(body, day({"turnstile_open": {start: 1}})))


class Fr014DailyRun(unittest.TestCase):
    def test_fr014_one_summary_a_day_however_often_the_event_runs(self) -> None:
        out = run(f"RefusalLog::$minutes = ['email_sends' => [{EIGHT} - 600 => 4]];"
                  f" $first = SecuritySummary::run({EIGHT} + 30); $again = SecuritySummary::run({EIGHT} + 900);"
                  f" $next = SecuritySummary::run({EIGHT} + 86400 + 5);"
                  " echo json_encode([$first, $again, $next, count($GLOBALS['mails']), count($GLOBALS['told']), RefusalLog::$asked]);")
        self.assertEqual([True, False, True, 2, 2], out[:5])
        # The day runs from eight to eight, whenever the event itself was late.
        self.assertEqual([[EIGHT - 86400, EIGHT], [EIGHT, EIGHT + 86400]], out[5])

    def test_fr014_a_day_with_nothing_to_report_sends_nothing(self) -> None:
        out = run(f"$sent = SecuritySummary::run({EIGHT} + 30);"
                  " echo json_encode([$sent, $GLOBALS['mails'], $GLOBALS['told']]);")
        self.assertEqual([False, [], []], out)

    def test_fr014_a_summary_that_reached_nobody_can_be_sent_by_the_next_run(self) -> None:
        out = run(f"RefusalLog::$minutes = ['email_sends' => [{EIGHT} - 600 => 4]]; SecurityAlerts::$sink = fn () => false;"
                  f" $GLOBALS['mail_works'] = false; $first = SecuritySummary::run({EIGHT} + 30);"
                  f" $GLOBALS['mail_works'] = true; $second = SecuritySummary::run({EIGHT} + 60);"
                  " echo json_encode([$first, $second]);")
        self.assertEqual([False, True], out)

    def test_fr014_the_event_is_at_eight_in_the_site_time_zone_and_is_scheduled_once(self) -> None:
        out = run(f"SecuritySummary::schedule({EIGHT} - 60); SecuritySummary::schedule({EIGHT} - 30);"
                  " $one = $GLOBALS['events'][SecuritySummary::EVENT];"
                  f" echo json_encode([$one, SecuritySummary::next({EIGHT}), SecuritySummary::next({EIGHT} + 1)]);")
        self.assertEqual([[EIGHT], EIGHT + 86400, EIGHT + 86400], out)

    def test_fr014_the_event_returns_to_eight_when_the_clock_or_the_time_zone_changed(self) -> None:
        # A daily event keeps its distance in seconds, so it stands an hour off after the clock changes.
        out = run(f"$GLOBALS['events'][SecuritySummary::EVENT] = [{EIGHT} - 3600]; SecuritySummary::schedule({EIGHT} - 7200);"
                  " $moved = $GLOBALS['events'][SecuritySummary::EVENT]; $GLOBALS['zone'] = 'UTC';"
                  f" SecuritySummary::schedule({EIGHT} - 7200); echo json_encode([$moved, $GLOBALS['events'][SecuritySummary::EVENT]]);")
        self.assertEqual([[EIGHT], [EIGHT + 7200]], out)

    def test_fr014_an_event_that_is_due_but_not_run_yet_is_left_to_run(self) -> None:
        out = run(f"$GLOBALS['events'][SecuritySummary::EVENT] = [{EIGHT}]; SecuritySummary::schedule({EIGHT} + 300);"
                  " echo json_encode($GLOBALS['events'][SecuritySummary::EVENT]);")
        self.assertEqual([EIGHT], out)

    def test_fr014_the_event_is_removed_when_the_plugin_is_deactivated(self) -> None:
        out = run(f"SecuritySummary::schedule({EIGHT}); SecuritySummary::unschedule(); echo json_encode($GLOBALS['events']);")
        self.assertEqual([], out)
        self.assertIn("register_deactivation_hook(__FILE__, [MizzeySite\\Security\\SecuritySummary::class, 'unschedule']);",
                      source("mizzey-site.php"))
        self.assertIn("SecuritySummary::register();", source("src/Security/Security.php"))


BURST = ("for ($i = 0; $i < $input[1]; $i++) { RefusalBurst::count($input[0], $input[2] + intdiv($i * $input[3], max(1, $input[1]))); }"
         " RefusalBurst::flush();")


class Fr014Burst(unittest.TestCase):
    def test_fr014_a_hundred_refusals_in_ten_minutes_send_at_once_and_99_do_not(self) -> None:
        body = BURST + " echo json_encode([count($GLOBALS['mails']), count($GLOBALS['told'])]);"
        self.assertEqual([0, 0], run(body, ["cart", 99, EIGHT, 500]))
        self.assertEqual([1, 1], run(body, ["cart", 100, EIGHT, 500]))

    def test_fr014_a_hundred_refusals_spread_over_more_than_ten_minutes_do_not_send(self) -> None:
        self.assertEqual(0, run(BURST + " echo json_encode(count($GLOBALS['mails']));", ["cart", 100, EIGHT, 1300]))

    def test_fr014_a_burst_is_told_once_an_hour_for_each_limit(self) -> None:
        out = run("$go = function ($limit, $at) { for ($i = 0; $i < 300; $i++) { RefusalBurst::count($limit, $at); } RefusalBurst::flush();"
                  " return count($GLOBALS['mails']); };"
                  f" echo json_encode([$go('cart', {EIGHT}), $go('cart', {EIGHT} + 3540), $go('cash', {EIGHT} + 3540), $go('cart', {EIGHT} + 3660)]);")
        self.assertEqual([1, 1, 2, 3], out)

    def test_fr014_a_request_refused_during_the_quiet_hour_asks_one_thing_only(self) -> None:
        out = run(BURST + " WindowCounter::$asked = 0; RefusalBurst::count('cart', $input[2] + 5); echo json_encode(WindowCounter::$asked);",
                  ["cart", 100, EIGHT, 0])
        self.assertEqual(1, out)

    def test_fr014_nothing_is_sent_while_the_refusal_is_being_recorded(self) -> None:
        # The limiter may hold its database lock there, and an email can take seconds.
        out = run("for ($i = 0; $i < 100; $i++) { RefusalBurst::count('cart', $input); } $during = count($GLOBALS['mails']);"
                  " $hooked = $GLOBALS['actions']['shutdown'] ?? []; foreach ($hooked as $callback) { $callback(); }"
                  " echo json_encode([$during, count($hooked), count($GLOBALS['mails'])]);", EIGHT)
        self.assertEqual([0, 1, 1], out)

    def test_fr014_a_burst_that_reached_nobody_is_tried_again_after_a_minute(self) -> None:
        out = run("SecurityAlerts::$sink = fn () => false; $GLOBALS['mail_works'] = false;"
                  " $go = function ($at) { for ($i = 0; $i < 100; $i++) { RefusalBurst::count('cart', $at); } RefusalBurst::flush();"
                  " return count($GLOBALS['mails']); }; $first = $go($input); $soon = $go($input + 30);"
                  " $GLOBALS['mail_works'] = true; $later = $go($input + 90); $quiet = $go($input + 300);"
                  " echo json_encode([$first, $soon, $later, $quiet]);", EIGHT)
        self.assertEqual([1, 1, 2, 2], out)

    def test_fr014_forms_let_through_without_a_check_are_not_a_burst_of_refusals(self) -> None:
        self.assertEqual(0, run(BURST + " echo json_encode(count($GLOBALS['mails']));", ["turnstile_open", 300, EIGHT, 0]))
        self.assertEqual(1, run(BURST + " echo json_encode(count($GLOBALS['mails']));", ["turnstile", 300, EIGHT, 0]))

    def test_fr014_the_burst_is_counted_where_a_refusal_is_recorded_and_never_breaks_it(self) -> None:
        text = source("src/Security/RefusalLog.php")
        record = text[text.index("public static function record("):text.index("public static function sweep(")]
        self.assertRegex(record, r"(?s)INSERT INTO.*try \{\s*RefusalBurst::count\(\$limit, \$now\);\s*\} catch \(\\Throwable")


class Fr014WhoIsTold(unittest.TestCase):
    TO = " echo json_encode(array_map(fn ($u) => $u->user_email, SecurityAlerts::people()));"

    def test_fr014_the_owner_role_is_told_by_default(self) -> None:
        self.assertEqual(["owner@example.invalid"], run(self.TO))

    def test_fr014_the_roles_the_store_named_are_told(self) -> None:
        self.assertEqual(["manager@example.invalid"], run("SecurityAlerts::save(['shop_manager']);" + self.TO))
        self.assertEqual(["owner@example.invalid", "manager@example.invalid"],
                         run("SecurityAlerts::save(['administrator', 'shop_manager']);" + self.TO))

    def test_fr014_a_shopper_role_or_no_role_at_all_leaves_the_owner_role(self) -> None:
        self.assertEqual(["owner@example.invalid"], run("SecurityAlerts::save(['customer', 'nobody', ['x']]);" + self.TO))
        self.assertEqual(["owner@example.invalid"], run("SecurityAlerts::save([]);" + self.TO))
        self.assertEqual(["administrator", "shop_manager"], run("echo json_encode(array_keys(SecurityAlerts::offered()));"))

    def test_fr014_one_plain_email_and_one_notification_with_no_shopper_data(self) -> None:
        out = run(BURST + " echo json_encode([$GLOBALS['mails'], $GLOBALS['told']]);", ["email_sends", 100, EIGHT, 0])
        [[to, subject, body]], [told] = out
        self.assertEqual(["owner@example.invalid"], to)
        self.assertIn("Sign-in links and email change codes sent by the store", subject + body)
        self.assertIn("https://store.invalid/wp-admin/admin.php?page=mizzey-limits", body)
        self.assertNotRegex(subject + body, r"[^\s:]+@[^\s]+|\d{1,3}(\.\d{1,3}){3}|<")
        self.assertEqual(subject, told["title"])
        self.assertNotIn("@", json.dumps(told["body"]))

    def test_fr014_the_command_prints_the_same_text_and_sends_nothing(self) -> None:
        text = source("src/Security/Cli/SecurityCommand.php")
        method = re.search(r"(?s)public function summary\(.*?\n    \}", text)
        self.assertIsNotNone(method)
        self.assertIn("SecuritySummary::text(SecuritySummary::last24Hours(", method[0])
        self.assertNotRegex(method[0], r"::run\(|::send\(|wp_mail")

    def test_fr014_the_limits_screen_shows_the_same_figures_and_keeps_the_roles(self) -> None:
        text = source("src/Security/LimitsScreen.php")
        self.assertIn("SecuritySummary::last24Hours(", text)
        self.assertRegex(text, r"SecurityAlerts::save\(")


if __name__ == "__main__":
    unittest.main()
