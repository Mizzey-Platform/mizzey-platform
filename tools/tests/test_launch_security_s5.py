"""The limits on orders (spec 070, slice 5; NFR-05).

These run OrderLimits with PHP and no WordPress, over an in-memory options table, database locks and orders that answer
WooCommerce's own order query:

- FR-007: 3 open orders for one phone, and for one email, refuse the next (K-1); a phone is one phone however it is
  typed; drafts, unpaid card orders and failed cards are not open orders; the order being placed is not counted; two
  checkouts sent together cannot both pass, as the second waits for the first one's lock and is refused without it.
- FR-008: 2 failed deliveries in 60 days refuse cash on delivery, and staff clear them; a later failure counts again.
- FR-009: more than 3 of the customer's own cancellations stop new orders for 24 hours by phone, email and account, and
  staff clear it.
- FR-010: the hold stock setting is set once, and a value staff chose afterwards is kept.
- K-2: every sentence is translatable, has Arabic, and names no count, account or stock.
- Staff, WP-CLI and cron are never refused or counted; a refusal is recorded under a hashed key.

The order screen, the privacy tools, HPOS and the real checkout are proved by the integration scenario t189.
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

PRELUDE = r"""
namespace {
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);
$GLOBALS['options'] = []; $GLOBALS['orders'] = []; $GLOBALS['queries'] = []; $GLOBALS['refused'] = []; $GLOBALS['staff'] = false; $GLOBALS['cron'] = false;
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function absint($value) { return abs((int) $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option($name, $value, $autoload = null) { $GLOBALS['options'][$name] = $value; return true; }
function get_transient($name) { return 1; }
function wp_hash($text) { return md5('salt' . $text); }
function wc_strtolower($text) { return strtolower($text); }
function sanitize_email($text) { return $text; }
function current_user_can($cap) { return $GLOBALS['staff'] && 'edit_shop_orders' === $cap; }
function wp_doing_cron() { return $GLOBALS['cron']; }
function wc_get_order_statuses() {
    return array_fill_keys(['wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-checkout-draft',
        'wc-preparing', 'wc-shipped', 'wc-out-for-delivery', 'wc-delivery-failed', 'wc-cod-collected'], '');
}
function wc_format_option_hold_stock_minutes($value, $option, $raw) { $GLOBALS['planned'] = ($GLOBALS['planned'] ?? 0) + 1; return absint($raw); }
class WC_Order {
    public function __construct(public array $row) {}
    public function get_billing_phone() { return $this->row['phone']; }
    public function get_billing_email() { return $this->row['email']; }
    public function get_customer_id() { return $this->row['account'] ?? 0; }
}
function wc_get_order($id) { return isset($GLOBALS['orders'][$id]) ? new WC_Order($GLOBALS['orders'][$id]) : false; }
/** WooCommerce's order query, for the arguments OrderLimits uses; any other argument is an error. */
function wc_get_orders($args) {
    $GLOBALS['queries'][] = $args;
    $unknown = array_diff(array_keys($args), ['type', 'billing_phone', 'status', 'meta_query', 'limit', 'return', 'exclude', 'date_created']);
    if ($unknown) { throw new Exception('unknown argument ' . implode(',', $unknown)); }
    $out = [];
    foreach ($GLOBALS['orders'] as $id => $o) {
        if (isset($args['billing_phone']) && $o['phone'] !== $args['billing_phone']) { continue; }
        if (! in_array($o['status'], (array) $args['status'], true) || in_array($id, $args['exclude'] ?? [], true)) { continue; }
        if (isset($args['date_created']) && ($o['created'] ?? 0) <= (int) substr($args['date_created'], 1)) { continue; }
        foreach ($args['meta_query'] ?? [] as $m) {
            $has = $o['meta'][$m['key']] ?? null;
            if ('>' === ($m['compare'] ?? '=') ? (null === $has || $has <= $m['value']) : $has !== $m['value']) { continue 2; }
        }
        $out[] = $id;
    }
    return array_slice($out, 0, $args['limit']);
}
$GLOBALS['wpdb'] = new class {
    public $options = 'options'; public $rows = []; public $locks = []; public $busy = [];
    public function prepare($sql, ...$args) { return [$sql, $args]; }
    public function get_var($q) {
        [$sql, $args] = $q;
        if (str_contains($sql, 'GET_LOCK')) {
            if ($this->busy === true || in_array($args[0], $this->busy, true)) { return '0'; }
            $this->locks[$args[0]] = 1;
            return '1';
        }
        return $this->rows[$args[0]] ?? null;
    }
    public function query($q) {
        [$sql, $args] = $q;
        if (str_contains($sql, 'RELEASE_LOCK')) { unset($this->locks[$args[0]]); return 1; }
        if (str_starts_with($sql, 'INSERT')) { $this->rows[$args[0]] = $args[1]; }
        return 1;
    }
    public function delete($table, $where) { unset($this->rows[$where['option_name']]); return 1; }
};
}
namespace MizzeySite\Security {
class RefusalLog { public static function record($name, $key, $now = null) { $GLOBALS['refused'][] = [$name, $key]; } }
}
namespace {
$src = $argv[1] . '/src/';
require $src . 'Accounts/CustomerKey.php';
require $src . 'Orders/StatusModel.php';
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'LimitSettings', 'WindowCounter', 'Limiter', 'OrderLimits'] as $file) { require $src . 'Security/' . $file . '.php'; }
use MizzeySite\Security\OrderLimits as L;
const NOW = 1800000000;
const PHONE = '01012345678';
const MAIL = 'nour@example.com';
function orders(int $n, string $status, array $more = []): void {
    for ($i = 0; $i < $n; $i++) {
        $GLOBALS['orders'][count($GLOBALS['orders']) + 1] = $more + ['phone' => PHONE, 'email' => MAIL, 'status' => $status, 'created' => NOW - 100,
            'meta' => ($more['meta'] ?? []) + ['_mizzey_email_key' => MAIL]];
    }
}
function ask(string $phone = PHONE, string $email = MAIL, string $method = 'paytabs', int $exclude = 0, int $account = 0, bool $another = true, int $now = NOW) {
    $r = L::refusal($phone, $email, $account, $method, $exclude, $another, $now);
    return $r === null ? null : $r['status'] . ' ' . $r['message'];
}
"""

OPEN = "400 You already have orders on the way. Please wait for them, or contact us."
STOPPED = "429 We can’t take a new order from you at the moment. Please try again tomorrow, or contact us."
NO_COD = "400 Cash on delivery is not available for this order. Please pay by card."
FAILED = "['meta' => ['_mizzey_status_entered_delivery-failed' => NOW - 86400]]"


def run(body: str) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", PRELUDE + body + "\n}", str(SITE)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith(("[", "{", "n")):
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def orders_words() -> str:
    return (SITE / "src/Security/OrderLimits.php").read_text(encoding="utf-8")


class Fr007OpenOrders(unittest.TestCase):
    def test_k1_two_open_orders_serve_and_three_refuse(self) -> None:
        out = run("orders(2, 'processing'); $a = ask(); L::release(); orders(1, 'shipped'); echo json_encode([$a, ask()]);")
        self.assertEqual([None, OPEN], out)

    def test_fr007_every_placed_and_undelivered_status_counts_and_no_other_does(self) -> None:
        out = run("$o = []; foreach (array_keys(wc_get_order_statuses()) as $s) { $s = substr($s, 3); $GLOBALS['orders'] = [];"
                  " orders(3, $s); if (ask() !== null) { $o[] = $s; } L::release(); } sort($o); echo json_encode($o);")
        self.assertEqual(["on-hold", "out-for-delivery", "preparing", "processing", "shipped"], out)

    def test_fr007_one_phone_is_one_phone_however_it_is_typed(self) -> None:
        out = run("orders(3, 'processing'); $o = []; foreach (['+20 101 234 5678', '0020 1012345678', '٠١٠١٢٣٤٥٦٧٨', '010-1234-5678', '01012345679'] as $p)"
                  " { $o[] = ask($p, 'other@example.com'); L::release(); } echo json_encode($o);")
        self.assertEqual([OPEN] * 4 + [None], out)

    def test_fr007_the_email_is_counted_when_the_phone_is_another(self) -> None:
        out = run("orders(3, 'processing'); $a = ask('01099999999', 'NOUR@example.com'); $b = ask('01099999999', 'other@example.com'); echo json_encode([$a, $b]);")
        self.assertEqual([OPEN, None], out)

    def test_fr007_the_order_being_placed_is_not_counted(self) -> None:
        self.assertEqual([None], run("orders(3, 'processing'); echo json_encode([ask(exclude: 3)]);"))

    def test_fr007_a_second_checkout_without_the_lock_is_refused_and_the_lock_is_kept_until_the_request_ends(self) -> None:
        out = run("$first = ask(); $held = count($wpdb->locks); L::release(); $left = count($wpdb->locks);"
                  " $wpdb->busy = true; $second = ask(); echo json_encode([$first, $held, $left, $second]);")
        self.assertEqual([None, 2, 0, "429 Too many requests. Please try again in a few minutes."], out)

    def test_fr007_one_busy_lock_frees_the_other(self) -> None:
        out = run("ask(); $names = array_keys($wpdb->locks); L::release(); $wpdb->busy = [$names[1]]; ask(); echo json_encode([count($wpdb->locks)]);")
        self.assertEqual([0], out)

    def test_fr007_the_queries_are_bounded(self) -> None:
        out = run("ask(method: 'cod'); echo json_encode(array_map(fn($q) => [$q['limit'], $q['return'], isset($q['billing_phone']) || isset($q['meta_query'])], $GLOBALS['queries']));")
        self.assertEqual([[2, "ids", True], [3, "ids", True], [3, "ids", True]], out)


class Fr008CashOnDelivery(unittest.TestCase):
    def test_k1_one_failed_delivery_serves_and_two_refuse_cash_only(self) -> None:
        out = run(f"orders(1, 'delivery-failed', {FAILED}); $a = ask(method: 'cod'); orders(1, 'delivery-failed', {FAILED});"
                  " echo json_encode([$a, ask(method: 'cod'), ask(method: 'paytabs')]);")
        self.assertEqual([None, NO_COD, None], out)

    def test_fr008_an_older_failure_and_an_order_delivered_in_the_end_do_not_count(self) -> None:
        out = run(f"orders(1, 'delivery-failed', {FAILED}); orders(1, 'delivery-failed', ['meta' => ['_mizzey_status_entered_delivery-failed' => NOW - 61 * 86400]]);"
                  f" orders(1, 'completed', {FAILED}); orders(1, 'cod-collected', {FAILED}); $a = ask(method: 'cod');"
                  f" orders(1, 'refunded', {FAILED}); echo json_encode([$a, ask(method: 'cod')]);")
        self.assertEqual([None, NO_COD], out)

    def test_fr008_with_no_other_method_the_sentence_does_not_send_to_a_card(self) -> None:
        out = run(f"orders(2, 'delivery-failed', {FAILED}); echo json_encode([ask(method: 'cod', another: false)]);")
        self.assertEqual(["400 Cash on delivery is not available for this order. Please contact us."], out)

    def test_fr008_staff_clear_it_and_a_later_failure_counts_again(self) -> None:
        out = run(f"orders(2, 'delivery-failed', {FAILED}); L::clearCod('+20 1012345678', NOW); $a = L::codRefused(PHONE, NOW + 1);"
                  " orders(2, 'delivery-failed', ['meta' => ['_mizzey_status_entered_delivery-failed' => NOW + 50]]); echo json_encode([$a, L::codRefused(PHONE, NOW + 60)]);")
        self.assertEqual([False, True], out)


class Fr009Cancellations(unittest.TestCase):
    CANCEL = "orders(1, 'cancelled', ['account' => 7, 'created' => 0]); $t = time();"

    def test_k1_three_cancellations_serve_and_a_fourth_stops_phone_email_and_account(self) -> None:
        out = run(self.CANCEL + " for ($i = 0; $i < 3; $i++) { L::cancelled(1); } $a = ask(now: $t); L::release(); L::cancelled(1);"
                  " echo json_encode([$a, ask(PHONE, 'x@example.com', now: $t), ask('01099999999', MAIL, now: $t), ask('01099999999', 'x@example.com', account: 7, now: $t),"
                  " ask('01099999999', 'x@example.com', account: 8, now: $t)]);")
        self.assertEqual([None, STOPPED, STOPPED, STOPPED, None], out)

    def test_k1_the_stop_ends_after_24_hours(self) -> None:
        out = run(self.CANCEL + " for ($i = 0; $i < 4; $i++) { L::cancelled(1); }"
                  " echo json_encode([ask(now: $t + 86390), ask(now: $t + 86410)]);")
        self.assertEqual([STOPPED, None], out)

    def test_fr009_staff_clear_it(self) -> None:
        out = run(self.CANCEL + " for ($i = 0; $i < 4; $i++) { L::cancelled(1); } L::clearCancellations(L::who(wc_get_order(1)));"
                  " echo json_encode([ask(account: 7, now: $t), count($wpdb->rows)]);")
        self.assertEqual([None, 0], out)

    def test_fr009_only_the_customers_own_cancellation_is_listened_to(self) -> None:
        words = orders_words()
        self.assertEqual(["woocommerce_cancelled_order"], re.findall(r"add_action\('(woocommerce_[a-z_]+)'", words))
        self.assertEqual([0], run(self.CANCEL + " $GLOBALS['staff'] = true; for ($i = 0; $i < 9; $i++) { L::cancelled(1); } echo json_encode([count($wpdb->rows)]);"))


class Exempt(unittest.TestCase):
    def test_k3_staff_and_cron_are_not_refused(self) -> None:
        out = run(f"orders(4, 'processing'); orders(2, 'delivery-failed', {FAILED}); $GLOBALS['staff'] = true; $a = [ask(method: 'cod'), L::codBlocked(PHONE)];"
                  " $GLOBALS['staff'] = false; $GLOBALS['cron'] = true; $a[] = ask(method: 'cod'); $GLOBALS['cron'] = false; $a[] = ask(method: 'cod') !== null; echo json_encode($a);")
        self.assertEqual([None, False, None, True], out)


class RefusalRecord(unittest.TestCase):
    def test_a_refusal_is_recorded_under_a_hashed_key(self) -> None:
        out = run("orders(3, 'processing'); ask(); echo json_encode($GLOBALS['refused']);")
        self.assertEqual("open_orders_phone", out[0][0])
        self.assertRegex(out[0][1], r"^limit_[0-9a-f]{32}$")


class Fr010HoldStock(unittest.TestCase):
    def test_fr010_it_is_set_once_and_a_later_value_is_kept(self) -> None:
        out = run("class WP_CLI_Command {} require $src . 'Security/Cli/SecurityCommand.php'; $c = \\MizzeySite\\Security\\Cli\\SecurityCommand::class;"
                  " $a = [$c::holdStock(), get_option('woocommerce_hold_stock_minutes')]; update_option('woocommerce_hold_stock_minutes', '45');"
                  " $a[] = $c::holdStock(); $a[] = get_option('woocommerce_hold_stock_minutes'); $a[] = $GLOBALS['planned']; echo json_encode($a);")
        self.assertEqual([True, "30", False, "45", 1], out)

    def test_fr010_a_payment_page_is_offered_for_less_time_than_the_stock_is_held(self) -> None:
        provider = (SITE / "src/Payments/PayTabs/PayTabsProvider.php").read_text(encoding="utf-8")
        page = re.search(r"const OPEN_PAGE\s*=\s*(\d+) \* (?:60|MINUTE_IN_SECONDS|\\MINUTE_IN_SECONDS)", provider)
        self.assertIsNotNone(page, "PayTabsProvider::OPEN_PAGE is written in minutes")
        command = (SITE / "src/Security/Cli/SecurityCommand.php").read_text(encoding="utf-8")
        hold = re.search(r"HOLD_STOCK_MINUTES = (\d+);", command)
        self.assertLess(int(page.group(1)), int(hold.group(1)))


class K2Words(unittest.TestCase):
    def test_k2_every_shopper_sentence_has_arabic_and_no_number(self) -> None:
        sentences = set(re.findall(r"__\('([^']+)', 'mizzey-site'\)", orders_words()))
        self.assertEqual(5, len(sentences))
        catalogue = (SITE / "languages/mizzey-site-ar.po").read_text(encoding="utf-8")
        built = (SITE / "languages/mizzey-site-ar.l10n.php").read_text(encoding="utf-8")
        for sentence in sentences:
            self.assertNotRegex(sentence, r"\d|stock|account|fail|refus")
            arabic = re.search(r'msgid "' + re.escape(sentence) + r'"\nmsgstr "([^"]+)"', catalogue)
            self.assertIsNotNone(arabic, sentence)
            self.assertIn(arabic.group(1), built)


if __name__ == "__main__":
    unittest.main()
