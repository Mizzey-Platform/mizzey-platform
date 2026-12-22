"""The limits on orders (spec 070, slice 5; NFR-05).

These run OrderLimits with PHP and no WordPress, over an in-memory options table, database locks and orders that answer
WooCommerce's own order query:

- FR-007: 3 open cash on delivery orders for one phone, and for one email, refuse the next one in cash (K-1), whether or
  not WooCommerce stamped one paid; a card order is neither counted nor refused and holds no lock; a phone is one phone however it is typed; the order
  being placed is not counted; two cash checkouts sent together cannot both pass, as the second waits for the first
  one's lock and is refused without it; the answer is asked once a request until an order is placed or staff clear it.
- FR-008: 2 failed deliveries in 60 days refuse cash on delivery, and staff clear them; a later failure counts again.
- FR-009: more than 3 of the customer's own cancellations stop new orders for 24 hours by phone, email and account, and
  staff clear it; a cancellation the order refused is not counted.
- FR-010: the hold stock setting is set once, over WooCommerce's own 60 only, and a value staff chose is kept; the
  payment page is asked to close before the stock is released; a kept value that is empty or under 25 is warned about.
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
function update_option($name, $value, $autoload = null) { if (($GLOBALS['stuck'] ?? '') === $name) { return false; } $GLOBALS['options'][$name] = $value; return true; }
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
function add_action($name, $call, $priority = 10, $args = 1) { $GLOBALS['actions'][$name][] = $call; }
function wc_format_option_hold_stock_minutes($value, $option, $raw) { $GLOBALS['planned'] = ($GLOBALS['planned'] ?? 0) + 1; return absint($raw); }
class WC_Order {
    public function __construct(public array $row) {}
    public function get_billing_phone() { return $this->row['phone']; }
    public function get_billing_email() { return $this->row['email']; }
    public function get_customer_id() { return $this->row['account'] ?? 0; }
    public function get_status() { return $this->row['status']; }
    public function get_date_paid() { return $this->row['paid'] ?? null; }
}
function wc_get_order($id) { return isset($GLOBALS['orders'][$id]) ? new WC_Order($GLOBALS['orders'][$id]) : false; }
/** WooCommerce's order query, for the arguments OrderLimits uses; any other argument is an error. */
function wc_get_orders($args) {
    $GLOBALS['queries'][] = $args;
    $unknown = array_diff(array_keys($args), ['type', 'billing_phone', 'status', 'meta_query', 'limit', 'return', 'exclude', 'date_created', 'payment_method']);
    if ($unknown) { throw new Exception('unknown argument ' . implode(',', $unknown)); }
    $out = [];
    foreach ($GLOBALS['orders'] as $id => $o) {
        if (isset($args['billing_phone']) && $o['phone'] !== $args['billing_phone']) { continue; }
        if (! in_array($o['status'], (array) $args['status'], true) || in_array($id, $args['exclude'] ?? [], true)) { continue; }
        if (isset($args['payment_method']) && $o['method'] !== $args['payment_method']) { continue; }
        if (isset($args['date_created']) && ($o['created'] ?? 0) <= (int) substr($args['date_created'], 1)) { continue; }
        foreach ($args['meta_query'] ?? [] as $m) {
            $has = $o['meta'][$m['key']] ?? null;
            if ('>' === ($m['compare'] ?? '=') ? (null === $has || $has <= $m['value']) : $has !== $m['value']) { continue 2; }
        }
        $out[] = 'ids' === $args['return'] ? $id : new WC_Order($o);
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
foreach (['VisitorAddress', 'LimitVerdict', 'Limit', 'RequestLimits', 'RequestCounts', 'LimitSettings', 'WindowCounter', 'Limiter', 'OrderLimits'] as $file) { require $src . 'Security/' . $file . '.php'; }
use MizzeySite\Security\OrderLimits as L;
const NOW = 1800000000;
const PHONE = '01012345678';
const MAIL = 'nour@example.com';
function orders(int $n, string $status, array $more = []): void {
    for ($i = 0; $i < $n; $i++) {
        $GLOBALS['orders'][count($GLOBALS['orders']) + 1] = $more + ['phone' => PHONE, 'email' => MAIL, 'status' => $status, 'method' => 'cod', 'created' => NOW - 100,
            'meta' => ($more['meta'] ?? []) + ['_mizzey_email_key' => MAIL]];
    }
}
function ask(string $phone = PHONE, string $email = MAIL, string $method = 'cod', int $exclude = 0, int $account = 0, bool $another = true, int $now = NOW) {
    $r = L::refusal($phone, $email, $account, $method, $exclude, $another, $now);
    return $r === null ? null : $r['status'] . ' ' . $r['message'];
}
"""

OWN = "400 You already have cash on delivery orders on the way. Please pay by card, or contact us."
STOPPED = "429 We can’t take a new order from you at the moment. Please try again later, or contact us."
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
    def test_k1_two_open_cash_orders_serve_and_three_refuse(self) -> None:
        out = run("orders(2, 'processing'); $a = ask(); L::release(); orders(1, 'shipped'); echo json_encode([$a, ask()]);")
        self.assertEqual([None, NO_COD], out)

    def test_fr007_a_card_order_is_neither_refused_nor_counted_and_holds_no_lock(self) -> None:
        out = run("orders(3, 'processing'); $a = ask(method: 'paytabs'); $held = count($wpdb->locks); $asked = count($GLOBALS['queries']);"
                  " $GLOBALS['orders'] = []; orders(2, 'processing'); orders(9, 'processing', ['method' => 'paytabs']); echo json_encode([$a, $held, $asked, ask()]);")
        self.assertEqual([None, 0, 0, None], out)

    def test_fr007_an_open_cash_order_counts_with_a_paid_date_and_a_finished_one_does_not(self) -> None:
        out = run("$paid = ['paid' => 1]; orders(2, 'processing'); orders(3, 'completed', $paid); orders(3, \\MizzeySite\\Orders\\StatusModel::COD_COLLECTED, $paid); $o = [ask()]; L::release(); orders(1, 'processing', $paid); $o[] = ask();"
                  " $GLOBALS['orders'] = []; orders(3, 'shipped', $paid); $o[] = ask(); echo json_encode($o);")
        self.assertEqual([None, NO_COD, NO_COD], out)

    def test_fr007_every_placed_and_undelivered_status_counts_and_no_other_does(self) -> None:
        out = run("$o = []; foreach (array_keys(wc_get_order_statuses()) as $s) { $s = substr($s, 3); $GLOBALS['orders'] = [];"
                  " orders(3, $s); if (ask() !== null) { $o[] = $s; } L::release(); } sort($o); echo json_encode($o);")
        self.assertEqual(["on-hold", "out-for-delivery", "preparing", "processing", "shipped"], out)

    def test_fr007_one_phone_is_one_phone_however_it_is_typed(self) -> None:
        out = run("orders(3, 'processing'); $o = []; foreach (['+20 101 234 5678', '0020 1012345678', '٠١٠١٢٣٤٥٦٧٨', '010-1234-5678', '01012345679'] as $p)"
                  " { $o[] = ask($p, 'other@example.com'); L::release(); } echo json_encode($o);")
        self.assertEqual([NO_COD] * 4 + [None], out)

    def test_fr007_the_email_is_counted_when_the_phone_is_another(self) -> None:
        out = run("orders(3, 'processing'); $a = ask('01099999999', 'NOUR@example.com'); $b = ask('01099999999', 'other@example.com'); echo json_encode([$a, $b]);")
        self.assertEqual([NO_COD, None], out)

    def test_fr007_only_the_account_that_has_the_orders_is_told_of_them(self) -> None:
        out = run("orders(3, 'processing', ['account' => 7]); $o = [ask(account: 7), ask(account: 8), ask(account: 0), ask(account: 7, another: false)];"
                  " $GLOBALS['orders'] = []; orders(2, 'processing', ['account' => 7]); orders(1, 'processing'); $o[] = ask(account: 7); $o[] = ask(account: 0); echo json_encode($o);")
        self.assertEqual([OWN, NO_COD, NO_COD, "400 You already have cash on delivery orders on the way. Please contact us.", NO_COD, NO_COD], out)

    def test_fr007_the_payment_step_and_place_order_ask_one_question(self) -> None:
        out = run("$ask = fn($account) => L::cash(PHONE, MAIL, $account); $now = ['created' => time() - 100, 'account' => 7]; orders(2, 'processing', $now); $o = [$ask(7)]; orders(1, 'processing', $now); L::forget();"
                  " $o[] = $ask(7); $o[] = $ask(0); $o[] = L::codMessage($o[1], true); $o[] = L::codMessage($o[2], true); $o[] = count($wpdb->locks); echo json_encode($o);")
        self.assertEqual(["", "own", "no", OWN[4:], NO_COD[4:], 0], out)

    def test_fr007_the_order_being_placed_is_not_counted(self) -> None:
        self.assertEqual([None], run("orders(3, 'processing'); echo json_encode([ask(exclude: 3)]);"))

    def test_fr007_a_second_checkout_without_the_lock_is_refused_and_the_lock_is_kept_until_the_request_ends(self) -> None:
        out = run("$first = ask(); $held = count($wpdb->locks); L::release(); $left = count($wpdb->locks);"
                  " $wpdb->busy = true; $second = ask(); echo json_encode([$first, $held, $left, $second, ask(method: 'paytabs')]);")
        self.assertEqual([None, 2, 0, "429 Too many requests. Please try again in a few minutes.", None], out)

    def test_fr007_one_busy_lock_frees_the_other(self) -> None:
        out = run("ask(); $names = array_keys($wpdb->locks); L::release(); $wpdb->busy = [$names[1]]; ask(); echo json_encode([count($wpdb->locks)]);")
        self.assertEqual([0], out)

    def test_fr007_a_refusal_frees_the_locks(self) -> None:
        self.assertEqual([0], run("orders(3, 'processing'); ask(); echo json_encode([count($wpdb->locks)]);"))

    def test_fr007_the_queries_are_bounded(self) -> None:
        out = run("ask(); echo json_encode(array_map(fn($q) => [$q['limit'], $q['return'], isset($q['billing_phone']) || isset($q['meta_query'])], $GLOBALS['queries']));")
        self.assertEqual([[2, "ids", True], [3, "objects", True], [3, "objects", True]], out)

    def test_fr007_the_answer_is_asked_once_a_request_until_an_order_is_placed_or_staff_clear_it(self) -> None:
        out = run("$n = fn() => count($GLOBALS['queries']); L::register(); L::cash(PHONE, MAIL, 0); $o = [$n()]; L::cash('+20 1012345678', 'NOUR@example.com', 0); $o[] = $n();"
                  " L::cash('01099999999', MAIL, 0); $o[] = $n(); foreach (['woocommerce_new_order', 'woocommerce_order_status_changed'] as $hook) { ($GLOBALS['actions'][$hook][0])(); L::cash(PHONE, MAIL, 0); $o[] = $n(); }"
                  " L::clearCod(PHONE); L::cash(PHONE, MAIL, 0); $o[] = $n(); L::forgetCod(PHONE); L::cash(PHONE, MAIL, 0); $o[] = $n(); echo json_encode($o);")
        self.assertEqual([3, 3, 6, 9, 12, 15, 18], out)

    def test_fr007_place_order_never_answers_from_what_the_page_was_told(self) -> None:
        out = run("$t = time(); $a = L::cash(PHONE, MAIL, 0); orders(3, 'processing', ['created' => $t - 10]); echo json_encode([$a, ask(now: $t), L::cash(PHONE, MAIL, 0)]);")
        self.assertEqual(["", NO_COD, "no"], out)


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

    def test_fr009_a_cancellation_the_order_refused_is_not_counted(self) -> None:
        out = run(self.CANCEL + " $GLOBALS['orders'][1]['status'] = 'shipped'; for ($i = 0; $i < 9; $i++) { L::cancelled(1); } echo json_encode([count($wpdb->rows)]);")
        self.assertEqual([0], out)

    def test_fr009_the_stop_covers_a_card_order_too(self) -> None:
        out = run(self.CANCEL + " for ($i = 0; $i < 4; $i++) { L::cancelled(1); } echo json_encode([ask(method: 'paytabs', now: $t)]);")
        self.assertEqual([STOPPED], out)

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
        self.assertEqual(["woocommerce_cancelled_order"], re.findall(r"add_action\('(woocommerce_[a-z_]+)', \[self::class, 'cancelled'\]", words))
        self.assertEqual([0], run(self.CANCEL + " $GLOBALS['staff'] = true; for ($i = 0; $i < 9; $i++) { L::cancelled(1); } echo json_encode([count($wpdb->rows)]);"))


class Exempt(unittest.TestCase):
    def test_k3_staff_and_cron_are_not_refused(self) -> None:
        out = run(f"orders(4, 'processing'); orders(2, 'delivery-failed', {FAILED}); $GLOBALS['staff'] = true; $a = [ask(method: 'cod'), L::cash(PHONE, MAIL, 0)];"
                  " $GLOBALS['staff'] = false; $GLOBALS['cron'] = true; $a[] = ask(method: 'cod'); $GLOBALS['cron'] = false; $a[] = ask(method: 'cod') !== null; echo json_encode($a);")
        self.assertEqual([None, "", None, True], out)


class RefusalRecord(unittest.TestCase):
    def test_a_refusal_is_recorded_under_a_hashed_key(self) -> None:
        out = run("orders(3, 'processing'); ask(); echo json_encode($GLOBALS['refused']);")
        self.assertEqual("open_orders_phone", out[0][0])
        self.assertRegex(out[0][1], r"^limit_[0-9a-f]{32}$")


class Fr010HoldStock(unittest.TestCase):
    COMMAND = ("class WP_CLI_Command {} require $src . 'Security/Cli/SecurityCommand.php'; $c = \\MizzeySite\\Security\\Cli\\SecurityCommand::class;"
               " $hold = 'woocommerce_hold_stock_minutes'; $mark = $c::HOLD_STOCK_SET;")

    def test_fr010_unset_or_woocommerces_60_becomes_30_once_and_a_later_value_is_kept(self) -> None:
        out = run(self.COMMAND + " $a = [$c::holdStock(), get_option($hold)]; update_option($hold, '60'); $a[] = $c::holdStock(); $a[] = get_option($hold); $a[] = $GLOBALS['planned'];"
                  " $GLOBALS['options'] = [$hold => '60']; $a[] = $c::holdStock(); $a[] = get_option($hold); echo json_encode($a);")
        self.assertEqual(["set", "30", "marked", "60", 1, "set", "30"], out)

    def test_fr010_a_value_staff_chose_is_kept_and_marked(self) -> None:
        out = run(self.COMMAND + " $a = []; foreach (['45', ''] as $value) { $GLOBALS['options'] = [$hold => $value]; $a[] = [$c::holdStock(), get_option($hold), get_option($mark)]; } echo json_encode($a);")
        self.assertEqual([["kept", "45", "1"], ["kept", "", "1"]], out)

    def test_fr010_a_write_that_failed_is_not_marked(self) -> None:
        out = run(self.COMMAND + " $GLOBALS['stuck'] = $hold; echo json_encode([$c::holdStock(), get_option($mark)]);")
        self.assertEqual(["failed", False], out)

    def test_fr010_the_command_warns_when_a_kept_value_is_empty_or_under_25(self) -> None:
        out = run("class WP_CLI { public static function warning($m) { $GLOBALS['said'][] = $m; } public static function success($m) {} public static function error($m) { throw new Exception($m); } } "
                  + self.COMMAND + " $o = []; foreach ([[$hold => ''], [$hold => '10'], [$hold => '24'], [$hold => '25'], [$hold => '45'], [$hold => '60'], [$hold => '', $mark => '1'], [$hold => '60', $mark => '1']] as $options)"
                  " { $GLOBALS['said'] = []; $GLOBALS['options'] = $options + ['woocommerce_manage_stock' => 'yes']; (new $c())->orderBaseline([], []); $o[] = $GLOBALS['said']; } echo json_encode($o);")
        self.assertEqual([1, 1, 1, 0, 0, 0, 1, 0], [len(said) for said in out])
        self.assertIn("empty", out[0][0])
        self.assertIn("25", out[1][0])
        self.assertEqual(out[0], out[6])

    def test_fr010_the_payment_page_closes_before_the_stock_is_released(self) -> None:
        provider = (SITE / "src/Payments/PayTabs/PayTabsProvider.php").read_text(encoding="utf-8")
        page = int(re.search(r"const PAGE_MINUTES = (\d+);", provider).group(1))
        self.assertIn("'paypage_ttl'      => self::PAGE_MINUTES", provider)
        offered = int(re.search(r"const OPEN_PAGE\s*=\s*(\d+) \* ", provider).group(1))
        command = (SITE / "src/Security/Cli/SecurityCommand.php").read_text(encoding="utf-8")
        hold = int(re.search(r"HOLD_STOCK_MINUTES = (\d+);", command).group(1))
        self.assertTrue(1 <= page <= 20, "PayTabs takes 1 to 20 minutes")
        self.assertLessEqual(offered, page)
        self.assertGreaterEqual(hold, 25)
        self.assertLessEqual(page + 5, hold)


class K2Words(unittest.TestCase):
    def test_k2_every_shopper_sentence_has_arabic_and_no_number(self) -> None:
        sentences = set(re.findall(r"__\('([^']+)', 'mizzey-site'\)", orders_words()))
        self.assertEqual(6, len(sentences))
        catalogue = (SITE / "languages/mizzey-site-ar.po").read_text(encoding="utf-8")
        built = (SITE / "languages/mizzey-site-ar.l10n.php").read_text(encoding="utf-8")
        for sentence in sentences:
            self.assertNotRegex(sentence, r"\d|stock|account|fail|refus")
            arabic = re.search(r'msgid "' + re.escape(sentence) + r'"\nmsgstr "([^"]+)"', catalogue)
            self.assertIsNotNone(arabic, sentence)
            self.assertIn(arabic.group(1), built)


if __name__ == "__main__":
    unittest.main()
