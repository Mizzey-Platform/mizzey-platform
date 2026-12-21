"""Placing an order never waits on Bosta (the owner's ruling of 14 December 2026; SHIP-08, INT-16).

`MizzeySite\\Shipping\\BostaQueue` takes the official Bosta plugin's courier calls off the shopper's request: the order
sync (`bosta_auto_sync_order`, which the plugin fires inside checkout, the Store API checkout and every change to
processing), the consignee ranking (on every new order and order save) and the district list read behind the
`woocommerce_states` filter and the footer script. Each becomes an Action Scheduler action; a sync that fails is
tried again and, when it finally fails, leaves a private note on the order. The order itself is never touched.

The harness below stubs WordPress hooks, Action Scheduler and a fake Bosta plugin whose every courier call sleeps
ten seconds, as a slow courier would, so a call left on the request shows as time as well as a recorded call.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

HARNESS = r"""
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
const SLOW = 10;
$flags = array_slice($argv, 3);
$GLOBALS['hooks'] = []; $GLOBALS['queued'] = []; $GLOBALS['courier'] = []; $GLOBALS['notes'] = []; $GLOBALS['logs'] = [];
$GLOBALS['transients'] = []; $GLOBALS['timeouts'] = []; $GLOBALS['result'] = ['success' => true]; $GLOBALS['case'] = $argv[2];
$GLOBALS['enabled'] = ! in_array('sync-off', $flags, true); $GLOBALS['flags'] = $flags;
function _cb_id($cb) { return $cb instanceof Closure ? spl_object_hash($cb) : (is_string($cb) ? $cb : (is_object($cb[0]) ? spl_object_hash($cb[0]) : $cb[0]) . '::' . $cb[1]); }
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][_cb_id($cb)] = [$cb, $n]; ksort($GLOBALS['hooks'][$h]); return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function remove_action($h, $cb, $p = 10) { $id = _cb_id($cb); if (isset($GLOBALS['hooks'][$h][$p][$id])) { unset($GLOBALS['hooks'][$h][$p][$id]); return true; } return false; }
function remove_filter($h, $cb, $p = 10) { return remove_action($h, $cb, $p); }
function has_action($h, $cb) { foreach ($GLOBALS['hooks'][$h] ?? [] as $p => $cbs) { if (isset($cbs[_cb_id($cb)])) { return $p; } } return false; }
function apply_filters($h, $value, ...$args) { foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as [$cb, $n]) { $value = $cb(...array_slice(array_merge([$value], $args), 0, $n)); } } return $value; }
function do_action($h, ...$args) { foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as [$cb, $n]) { $cb(...array_slice($args, 0, $n)); } } }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['transients'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['transients'][$k]); return true; }
function __($t, $d = null) { return $t; }
function _n($one, $many, $n, $d = null) { return $n === 1 ? $one : $many; }
function as_enqueue_async_action($h, $a = [], $g = '', $u = false) { if (in_array('as-throws', $GLOBALS['flags'], true)) { throw new RuntimeException('Action Scheduler is gone'); } $GLOBALS['queued'][] = ['hook' => $h, 'args' => $a, 'when' => 'now', 'unique' => $u]; return 1; }
function as_schedule_single_action($w, $h, $a = [], $g = '', $u = false) { $GLOBALS['queued'][] = ['hook' => $h, 'args' => $a, 'when' => $w - time(), 'unique' => $u]; return 1; }
// Pending only when asked for a status; a queued entry without one is pending.
function as_get_scheduled_actions($q = [], $r = 'ids') { $ids = []; foreach ($GLOBALS['queued'] as $i => $x) { if ($x['hook'] === ($q['hook'] ?? $x['hook']) && (! isset($q['args']) || $x['args'] === $q['args']) && (! isset($q['status']) || ($x['status'] ?? 'pending') === $q['status'])) { $ids[] = $i + 1; } } return array_slice($ids, 0, $q['per_page'] ?? 5); }
// As Action Scheduler: pending or running.
function as_has_scheduled_action($h, $a = null, $g = '') { foreach ($GLOBALS['queued'] as $q) { if ($q['hook'] === $h && ($a === null || $q['args'] === $a)) { return true; } } return false; }
function wc_get_logger() { return new class { public function __call($m, $a) { $GLOBALS['logs'][] = $m . ': ' . $a[0]; } }; }
class WC_Order {
    public $meta = []; public $status = 'processing'; public $phone = '01016999700';
    public function __construct(public int $id) {}
    public function get_id() { return $this->id; }
    public function get_status() { return $this->status; }
    public function has_status($s) { return in_array($this->status, (array) $s, true); }
    public function get_meta($k, $single = true) { return $this->meta[$k] ?? ''; }
    public function get_billing_phone() { return $this->phone; }
    public function add_order_note($note, $customer = 0, $by_user = false) { $GLOBALS['notes'][] = ['note' => $note, 'customer' => $customer]; return 1; }
}
$GLOBALS['orders'] = [7 => new WC_Order(7)];
function wc_get_order($o) { return $o instanceof WC_Order ? $o : ($GLOBALS['orders'][(int) $o] ?? false); }
// Slow only on the shopper's request: the queued actions run where waiting harms no one.
function http_timeout($url) { return apply_filters('http_request_args', ['timeout' => 300], $url)['timeout']; }
function slow_courier($what) { $GLOBALS['courier'][] = $what; $GLOBALS['timeouts'][] = [http_timeout('https://app.bosta.co/api/v2/deliveries/bulk'), http_timeout('https://secure-egypt.paytabs.com/payment/request')]; if (in_array($GLOBALS['case'], ['place', 'draft', 'ranked', 'cold-states', 'product-save'], true)) { sleep(SLOW); } }
if (! in_array('no-bosta', $flags, true)) {
    // The official plugin, reduced to what it hooks on the order path and where it calls the courier.
    class Bosta_Auto_Sync {
        public static function init() {
            add_action('woocommerce_checkout_order_processed', [self::class, 'handle_new_order'], 10, 2);
            add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'handle_new_order'], 10, 2);
            add_action('woocommerce_order_status_changed', [self::class, 'handle_order_status_change'], 10, 4);
        }
        public static function is_enabled() { return $GLOBALS['enabled']; }
        public static function handle_new_order($id, $data = null) { do_action('bosta_auto_sync_order', is_object($id) ? $id->get_id() : $id); }
        public static function handle_order_status_change($id, $old, $new, $order) { do_action('bosta_auto_sync_order', $id); }
        public static function sync_order($id) {
            slow_courier('sync ' . $id);
            if ($GLOBALS['result'] === 'throw') { throw new RuntimeException('cURL error 28: timed out'); }
            return $GLOBALS['result'];
        }
    }
    class Bosta_Consignee_Ranking {
        public static function init() {
            // A plugin update that moved its hooks (the 'drifted' flag) leaves them where the store does not look.
            $p = in_array('drifted', $GLOBALS['flags'], true) ? 30 : 20;
            add_action('woocommerce_checkout_order_processed', [self::class, 'fetch_consignee_ranking'], $p, 2);
            add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'fetch_consignee_ranking'], $p, 2);
            add_action('woocommerce_new_order', [self::class, 'fetch_consignee_ranking'], $p, 2);
            add_action('woocommerce_update_order', [self::class, 'handle_order_update'], $p, 1);
        }
        public static function fetch_consignee_ranking($id, $data = null, $force = false) { slow_courier('ranking ' . (is_object($id) ? $id->get_id() : $id)); }
        public static function handle_order_update($id) { slow_courier('ranking update ' . $id); }
        public static function get_default_country_code() { return '20'; }
        public static function clean_phone_number($phone, $code = '20') { return preg_replace('/\D+/', '', (string) $phone); }
    }
    class Bosta_Product_Sync {
        public static function init() {
            add_action('woocommerce_new_product', [self::class, 'handle_product_create'], 10, 1);
            add_action('woocommerce_update_product', [self::class, 'handle_product_update'], 10, 1);
        }
        public static function is_auto_sync_enabled() { return ! in_array('product-sync-off', $GLOBALS['flags'], true); }
        public static function handle_product_create($id) { slow_courier('product ' . $id); }
        public static function handle_product_update($id) { slow_courier('product ' . $id); }
    }
    // As the real one: the cached copy when warm, else the courier, cached only when it gave a list.
    function bosta_get_zoning() {
        if (! empty($GLOBALS['transients']['bosta_zoning'])) { return $GLOBALS['transients']['bosta_zoning']; }
        slow_courier('zoning');
        if (in_array('no-list', $GLOBALS['flags'], true)) { return []; }
        return $GLOBALS['transients']['bosta_zoning'] = [['cityCode' => 'EG-01']];
    }
    function bosta_custom_woocommerce_states($states) { bosta_get_zoning(); $states['EG']['EG-01'] = 'Cairo'; return $states; }
    function bosta_enqueue_dynamic_area_dropdown_script() { bosta_get_zoning(); echo 'bosta-footer'; }
    // Loaded with the plugin file; the classes hook themselves on init at 10.
    add_action('bosta_auto_sync_order', ['Bosta_Auto_Sync', 'sync_order']);
    add_action('woocommerce_states', 'bosta_custom_woocommerce_states');
    add_action('wp_footer', 'bosta_enqueue_dynamic_area_dropdown_script');
    add_action('admin_footer', 'bosta_enqueue_dynamic_area_dropdown_script');
    add_action('init', static function () { Bosta_Auto_Sync::init(); Bosta_Consignee_Ranking::init(); Bosta_Product_Sync::init(); }, 10);
}
require $argv[1] . '/Shipping/BostaQueue.php';
\MizzeySite\Shipping\BostaQueue::register();
do_action('init');
$order = $GLOBALS['orders'][7];
$case  = $argv[2];
foreach ($flags as $flag) { if (str_starts_with($flag, 'status=')) { $order->status = substr($flag, 7); } }
if (in_array('locked', $flags, true)) { $GLOBALS['transients']['bosta_sync_lock_7'] = true; }
if (in_array($case, ['fail', 'refused', 'throw', 'ok', 'cancelled', 'preparing', 'stopped', 'tracked'], true)) {
    $GLOBALS['transients']['bosta_zoning'] = [['cityCode' => 'EG-01']];
}
$start = microtime(true);
ob_start();
try {
switch ($case) {
    case 'place':
        // Place order, then the gateway's callback moving it to processing (PayTabs return or callback, or COD);
        // paying reduces stock, and WooCommerce saves the product.
        $order->status = 'pending';
        do_action('woocommerce_new_order', 7, $order);
        do_action('woocommerce_update_order', 7);
        do_action('woocommerce_checkout_order_processed', 7, [], $order);
        do_action('woocommerce_store_api_checkout_order_processed', $order);
        $order->status = 'processing';
        do_action('woocommerce_order_status_changed', 7, 'pending', 'processing', $order);
        do_action('woocommerce_update_product', 11);
        do_action('woocommerce_update_order', 7);
        break;
    case 'paid-twice':
        // Two moves to processing (a callback and the return), then one while a retry waits.
        do_action('woocommerce_order_status_changed', 7, 'pending', 'processing', $order);
        do_action('woocommerce_order_status_changed', 7, 'on-hold', 'processing', $order);
        $GLOBALS['mid'] = $GLOBALS['queued'];
        // Try 1 ran and failed; try 2 waits.
        $GLOBALS['queued'] = [['hook' => 'mizzey_bosta_sync', 'args' => [7, 2], 'when' => 300, 'unique' => true]];
        do_action('woocommerce_order_status_changed', 7, 'processing', 'completed', $order);
        break;
    case 'product-save':
        do_action('woocommerce_new_product', 12);
        do_action('woocommerce_update_product', 11);
        do_action('woocommerce_update_product', 11);
        break;
    case 'product-running':
        // A product sync is running when the stock changes again: that change still needs its own sync.
        $GLOBALS['queued'] = [['hook' => 'mizzey_bosta_product', 'args' => [11], 'when' => 'now', 'unique' => false, 'status' => 'in-progress']];
        do_action('woocommerce_update_product', 11);
        do_action('woocommerce_update_product', 11);
        break;
    case 'again':
        // The next request: the plugin hooks the same way, the store looks again.
        \MizzeySite\Shipping\BostaQueue::takeOver();
        break;
    case 'cold-again':
        // A warm-up ran and got nothing: its wait mark stands and the queue is empty.
        $GLOBALS['transients']['mizzey_bosta_zoning_wait'] = 1;
        apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        do_action('wp_footer');
        break;
    case 'run-product':
        do_action('mizzey_bosta_product', 11);
        break;
    case 'draft':
        $order->status = 'checkout-draft';
        do_action('woocommerce_new_order', 7, $order);
        do_action('woocommerce_update_order', 7);
        break;
    case 'ranked':
        $order->meta['bosta_consignee_ranking'] = ['consigneePhone' => '01016999700'];
        do_action('woocommerce_update_order', 7);
        $order->phone = '01111111111';
        do_action('woocommerce_update_order', 7);
        break;
    case 'run-ranking':
        do_action('mizzey_bosta_ranking', 7, 'new');
        do_action('mizzey_bosta_ranking', 7, 'update');
        break;
    case 'fail': case 'refused': case 'throw': case 'ok':
        $GLOBALS['result'] = ['fail' => ['success' => false, 'error_code' => 'API_REQUEST_FAILED', 'error_message' => 'timed out'],
            'refused' => ['success' => false, 'error_code' => 'VALIDATION_ERROR', 'error_message' => 'Missing city'],
            'throw' => 'throw', 'ok' => ['success' => true]][$case];
        foreach ([1, 2, 3] as $attempt) { do_action('mizzey_bosta_sync', 7, $attempt); }
        break;
    case 'cold-sync':
        do_action('mizzey_bosta_sync', 7, 1);
        break;
    case 'cancelled':
        $order->status = 'cancelled';
        do_action('mizzey_bosta_sync', 7, 2);
        break;
    case 'preparing':
        // Staff moved the paid order on to Preparing while a retry waited.
        $order->status = 'preparing';
        $GLOBALS['result'] = ['success' => false, 'error_code' => 'API_REQUEST_FAILED', 'error_message' => 'timed out'];
        do_action('mizzey_bosta_sync', 7, 2);
        break;
    case 'stopped':
        do_action('mizzey_bosta_sync', 7, 2);
        break;
    case 'tracked':
        $order->meta['bosta_tracking_number'] = '12345678';
        do_action('mizzey_bosta_sync', 7, 2);
        break;
    case 'cold-states':
        $states = apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        $states = apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        do_action('wp_footer');
        do_action('admin_footer');
        echo json_encode($states);
        break;
    case 'warm-states':
        $GLOBALS['transients']['bosta_zoning'] = [['cityCode' => 'EG-01']];
        $states = apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        do_action('wp_footer');
        do_action('admin_footer');
        echo json_encode($states);
        break;
    case 'warm':
        do_action('mizzey_bosta_zoning_warm');
        break;
}
} catch (\Throwable $e) {
    $GLOBALS['logs'][] = 'UNCAUGHT: ' . $e->getMessage();
}
$printed = ob_get_clean();
$hooked = [];
foreach (['bosta_auto_sync_order', 'woocommerce_states', 'wp_footer', 'admin_footer', 'woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_new_product', 'woocommerce_update_product'] as $h) {
    foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach (array_keys($cbs) as $id) { $hooked[$h][] = $id; } }
}
$after = [http_timeout('https://app.bosta.co/api/v2/deliveries/bulk'), http_timeout('https://secure-egypt.paytabs.com/payment/request')];
echo json_encode(['timeouts' => $GLOBALS['timeouts'], 'after' => $after, 'seconds' => microtime(true) - $start, 'courier' => $GLOBALS['courier'], 'queued' => $GLOBALS['queued'],
    'notes' => $GLOBALS['notes'], 'status' => $order->status, 'printed' => $printed, 'hooked' => $hooked, 'logs' => $GLOBALS['logs'], 'mid' => $GLOBALS['mid'] ?? [],
    'transients' => array_keys($GLOBALS['transients'])]);
"""


def run(case: str, *flags: str) -> dict:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", HARNESS, str(SRC), case, *flags], capture_output=True, text=True, encoding="utf-8", timeout=200)
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def hooks(result: dict, name: str) -> list[str]:
    return [q["hook"] for q in result["queued"] if q["hook"] == name]


class PlacingAnOrderNeverWaitsOnBostaTest(unittest.TestCase):
    def test_ac1_placing_an_order_with_a_ten_second_courier_makes_no_courier_call(self) -> None:
        result = run("place")
        self.assertEqual(result["courier"], [])
        self.assertLess(result["seconds"], 1.0)
        # The sync, the ranking and the product the payment saved are queued once each, for after the request.
        self.assertEqual([q["args"] for q in result["queued"] if q["hook"] == "mizzey_bosta_sync"], [[7, 1]])
        self.assertEqual(len(hooks(result, "mizzey_bosta_ranking")), 1)
        self.assertEqual([q["args"] for q in result["queued"] if q["hook"] == "mizzey_bosta_product"], [[11]])
        self.assertTrue(all(q["unique"] for q in result["queued"] if q["hook"] != "mizzey_bosta_product"))
        self.assertEqual(result["status"], "processing")
        self.assertEqual(result["logs"], [])

    def test_ac1_a_saved_product_is_sent_to_bosta_from_the_queue_once(self) -> None:
        result = run("product-save")
        self.assertEqual(result["courier"], [])
        self.assertLess(result["seconds"], 1.0)
        self.assertEqual([q["args"] for q in result["queued"]], [[12], [11]])

    def test_ac1_a_product_save_while_its_sync_runs_queues_one_more(self) -> None:
        result = run("product-running")
        product = [q for q in result["queued"] if q["hook"] == "mizzey_bosta_product"]
        self.assertEqual([q["args"] for q in product], [[11], [11]])  # the running one, then one pending
        self.assertFalse(product[1]["unique"])

    def test_ac1_with_the_plugin_product_sync_off_a_product_save_queues_nothing(self) -> None:
        result = run("product-save", "product-sync-off")
        self.assertEqual(result["queued"], [])
        self.assertEqual(result["courier"], [])

    def test_ac1_the_queued_product_sync_asks_the_courier_with_the_cap(self) -> None:
        result = run("run-product")
        self.assertEqual(result["courier"], ["product 11"])
        self.assertEqual(result["timeouts"], [[15, 300]])

    def test_ac1_one_sync_an_order_however_often_it_is_paid_or_a_retry_waits(self) -> None:
        result = run("paid-twice")
        self.assertEqual([q["args"] for q in result["mid"]], [[7, 1]])
        self.assertEqual([q["args"] for q in result["queued"]], [[7, 2]])

    def test_ac1_a_broken_queue_never_fails_the_order_save(self) -> None:
        result = run("place", "as-throws")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["status"], "processing")
        self.assertFalse([line for line in result["logs"] if line.startswith("UNCAUGHT")])
        self.assertTrue(any("Action Scheduler is gone" in line for line in result["logs"]))

    def test_ac2_a_failed_courier_call_is_tried_again_then_noted_and_the_order_stands(self) -> None:
        result = run("fail")
        self.assertEqual(len(result["courier"]), 3)
        retries = [q for q in result["queued"] if q["hook"] == "mizzey_bosta_sync"]
        self.assertEqual([q["args"] for q in retries], [[7, 2], [7, 3]])
        self.assertEqual([q["when"] for q in retries], [300, 1800])
        self.assertTrue(all(q["unique"] for q in retries))
        self.assertEqual(len(result["notes"]), 1)
        self.assertEqual(result["notes"][0]["customer"], 0)  # private, for staff
        self.assertIn("after 3 tries", result["notes"][0]["note"])
        self.assertIn("timed out", result["notes"][0]["note"])
        self.assertEqual(result["status"], "processing")

    def test_ac2_a_courier_that_throws_is_treated_as_a_failed_try(self) -> None:
        result = run("throw")
        self.assertEqual(len(result["courier"]), 3)
        self.assertEqual(len(result["notes"]), 1)
        self.assertEqual(result["status"], "processing")

    def test_ac2_an_order_bosta_refuses_is_noted_at_once_not_retried(self) -> None:
        result = run("refused")
        self.assertEqual(hooks(result, "mizzey_bosta_sync"), [])
        self.assertTrue(result["notes"])
        self.assertIn("Missing city", result["notes"][0]["note"])
        self.assertIn("after 1 try:", result["notes"][0]["note"])

    def test_ac2_a_sync_that_works_leaves_no_note(self) -> None:
        result = run("ok")
        self.assertEqual(result["notes"], [])
        self.assertEqual(hooks(result, "mizzey_bosta_sync"), [])

    def test_ac2_a_retry_for_an_order_no_longer_processing_does_not_call_the_courier(self) -> None:
        result = run("cancelled")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["queued"], [])

    def test_ac2_a_retry_for_an_order_moved_to_preparing_still_goes_to_bosta(self) -> None:
        result = run("preparing")
        self.assertEqual(result["courier"], ["sync 7"])
        self.assertEqual([q["args"] for q in result["queued"]], [[7, 3]])

    def test_ac2_a_retry_for_an_order_no_longer_paid_stops_and_says_so(self) -> None:
        # Completed is Delivered, reached only after Shipped: Bosta has the order by then.
        for status in ("cancelled", "refunded", "failed", "pending", "on-hold", "completed"):
            with self.subTest(status=status):
                result = run("stopped", f"status={status}")
                self.assertEqual(result["courier"], [])
                self.assertEqual(result["queued"], [])
                self.assertEqual(len(result["logs"]), 1)
                self.assertIn(status, result["logs"][0])

    def test_ac2_a_stopped_sync_lifts_the_plugin_lock_so_a_later_payment_queues_again(self) -> None:
        result = run("stopped", "status=on-hold", "locked")
        self.assertNotIn("bosta_sync_lock_7", result["transients"])

    def test_ac2_an_order_bosta_already_has_or_with_auto_sync_off_is_not_sent(self) -> None:
        for case, flags in (("tracked", ()), ("ok", ("sync-off",))):
            with self.subTest(case=case):
                result = run(case, *flags)
                self.assertEqual(result["courier"], [])
                self.assertEqual(result["queued"], [])
                self.assertEqual(result["notes"], [])

    def test_ac1_a_checkout_draft_queues_no_ranking(self) -> None:
        result = run("draft")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["queued"], [])

    def test_ac1_an_order_save_queues_a_ranking_only_when_the_phone_changed(self) -> None:
        result = run("ranked")
        self.assertEqual(result["courier"], [])
        self.assertEqual([q["args"] for q in result["queued"]], [[7, "update"]])

    def test_ac2_the_queued_ranking_asks_the_courier_off_the_request(self) -> None:
        self.assertEqual(run("run-ranking")["courier"], ["ranking 7", "ranking update 7"])

    def test_ac3_a_cold_district_list_keeps_the_store_list_and_asks_the_courier_later(self) -> None:
        result = run("cold-states")
        self.assertEqual(result["courier"], [])
        self.assertLess(result["seconds"], 1.0)
        # Neither the shop's footer nor the admin footer prints the plugin's script while the copy is cold.
        self.assertEqual(json.loads(result["printed"]), {"EG": {"EG-02": "Giza"}})
        self.assertEqual(len(hooks(result, "mizzey_bosta_zoning_warm")), 1)

    def test_ac3_a_broken_queue_never_breaks_a_cold_read(self) -> None:
        result = run("cold-states", "as-throws")
        self.assertFalse([line for line in result["logs"] if line.startswith("UNCAUGHT")])
        self.assertEqual(json.loads(result["printed"]), {"EG": {"EG-02": "Giza"}})
        self.assertTrue(any("Action Scheduler is gone" in line for line in result["logs"]))

    def test_ac3_after_a_warm_up_that_failed_a_cold_read_queues_nothing_for_a_while(self) -> None:
        result = run("cold-again")
        self.assertEqual(result["queued"], [])
        self.assertEqual(result["courier"], [])

    def test_ac3_a_warm_district_list_keeps_the_plugin_as_it_is(self) -> None:
        result = run("warm-states")
        self.assertEqual(result["printed"].count("bosta-footer"), 2)  # wp_footer and admin_footer
        self.assertIn("Cairo", result["printed"])
        self.assertEqual(result["queued"], [])
        self.assertEqual(result["courier"], [])

    def test_ac3_the_warm_up_asks_the_courier_off_the_request(self) -> None:
        result = run("warm")
        self.assertEqual(result["courier"], ["zoning"])
        self.assertEqual(result["logs"], [])

    def test_ac3_a_warm_up_that_gets_no_list_is_logged(self) -> None:
        result = run("warm", "no-list")
        self.assertEqual(len(result["logs"]), 1)
        self.assertIn("district list", result["logs"][0])

    def test_ac2_a_sync_with_the_list_cold_warms_it_first_under_the_cap(self) -> None:
        result = run("cold-sync")
        self.assertEqual(result["courier"], ["zoning", "sync 7"])
        # The list under the 15 s cap, the order itself under 45 s (a slow Bosta that times out would resend it).
        self.assertEqual(result["timeouts"], [[15, 300], [45, 300]])

    def test_fr006_a_queued_courier_call_waits_at_most_its_cap_and_only_for_bosta(self) -> None:
        for case, cap, calls in (("ok", 45, 3), ("throw", 45, 3), ("run-ranking", 15, 2), ("warm", 15, 1), ("run-product", 15, 1)):
            with self.subTest(case=case):
                result = run(case)
                # Inside the job: Bosta's 300 s becomes the cap (45 s for the order, 15 s for the rest), any other
                # host keeps its own timeout.
                self.assertEqual(result["timeouts"], [[cap, 300]] * calls)
                # After the job, even one that threw, the cap is gone.
                self.assertEqual(result["after"], [300, 300])

    def test_fr005_a_plugin_hook_that_moved_is_logged_once(self) -> None:
        result = run("warm-states", "drifted")
        warnings = [line for line in result["logs"] if "not taken over" in line]
        self.assertEqual(len(warnings), 1)
        self.assertIn("fetch_consignee_ranking", warnings[0])

    def test_fr005_the_moved_hook_warning_is_said_at_most_once_an_hour(self) -> None:
        result = run("again", "drifted")
        self.assertEqual(len([line for line in result["logs"] if "not taken over" in line]), 1)

    def test_fr005_the_plugin_hooks_as_it_does_are_all_taken_over(self) -> None:
        hooked = run("warm-states")["hooked"]
        self.assertTrue(all("Bosta_" not in cb and not cb.startswith("bosta_") for cbs in hooked.values() for cb in cbs), hooked)

    def test_without_the_bosta_plugin_nothing_is_hooked(self) -> None:
        result = run("place", "no-bosta")
        self.assertEqual(result["queued"], [])
        self.assertFalse(result["hooked"])  # PHP writes an empty map as []


# The store's own address list, read the way the order path reads it: `woocommerce_states` (the order's address, its
# emails, the address check on Place order) -> AddressDirectory::states() -> governorates(). With nothing stored it
# used to refresh from the courier inside the request (t179, 21 Dec 2026: one 10 s call while placing and paying).
ADDRESS_HARNESS = r"""
namespace {
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
$flags = array_slice($argv, 3);
$GLOBALS['hooks'] = []; $GLOBALS['options'] = []; $GLOBALS['transients'] = []; $GLOBALS['courier'] = []; $GLOBALS['queued'] = []; $GLOBALS['later'] = []; $GLOBALS['logs'] = []; $GLOBALS['flags'] = $flags; $GLOBALS['done'] = []; $GLOBALS['as_ready'] = ! in_array('as-not-ready', $flags, true);
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = [$cb, $n]; ksort($GLOBALS['hooks'][$h]); return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function remove_filter($h, $cb, $p = 10) { foreach ($GLOBALS['hooks'][$h][$p] ?? [] as $i => [$c]) { if ($c === $cb) { unset($GLOBALS['hooks'][$h][$p][$i]); } } return true; }
function apply_filters($h, $value, ...$args) { foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as [$cb, $n]) { $value = $cb(...array_slice(array_merge([$value], $args), 0, $n)); } } return $value; }
function has_action($h, $cb = false) { foreach ($GLOBALS['hooks'][$h] ?? [] as $p => $cbs) { foreach ($cbs as [$c]) { if ($cb === false || $c === $cb) { return $p; } } } return false; }
function did_action($h) { return $GLOBALS['done'][$h] ?? 0; }
function do_action($h, ...$args) { $GLOBALS['done'][$h] = ($GLOBALS['done'][$h] ?? 0) + 1; foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as [$cb, $n]) { $cb(...array_slice($args, 0, $n)); } } }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['options']) ? $GLOBALS['options'][$k] : $d; }
function add_option($k, $v, $x = '', $a = null) { $GLOBALS['options'][$k] = $v; do_action('add_option_' . $k); return true; }
function update_option($k, $v, $a = null) { $GLOBALS['options'][$k] = $v; do_action('update_option_' . $k); return true; }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['transients'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['transients'][$k]); return true; }
function is_rtl() { return false; }
function wp_next_scheduled($h) { return $GLOBALS['cron'][$h] ?? false; }
function wp_schedule_event($t, $r, $h) { $GLOBALS['cron'][$h] = $t; return true; }
function wc_get_logger() { return new class { public function __call($m, $a) { $GLOBALS['logs'][] = $m . ': ' . ($m === 'log' ? $a[1] : $a[0]); } }; }
if (! in_array('as-missing', $flags, true)) {
    function as_enqueue_async_action($h, $a = [], $g = '', $u = false) { if (in_array('as-throws', $GLOBALS['flags'], true)) { throw new RuntimeException('Action Scheduler is gone'); } $GLOBALS['queued'][] = ['hook' => $h, 'args' => $a, 'group' => $g, 'unique' => $u]; return 1; }
    function as_schedule_single_action($t, $h, $a = [], $g = '', $u = false) { $GLOBALS['later'][] = ['in' => $t - time(), 'hook' => $h, 'args' => $a, 'group' => $g, 'unique' => $u]; return 1; }
    // Action Scheduler's own check: its store is ready only once WordPress reaches init.
    class ActionScheduler { public static function is_initialized($f = null) { return $GLOBALS['as_ready']; } }
}
// The official plugin's district list, as bosta_get_zoning() reads it: its cached copy when warm, else the courier.
function bosta_get_zoning() {
    if (! empty($GLOBALS['transients']['bosta_zoning'])) { return $GLOBALS['transients']['bosta_zoning']; }
    $GLOBALS['courier'][] = 'zoning';
    if (in_array('courier-down', $GLOBALS['flags'], true)) { return []; }
    // The plugin asks through wp_remote_get() with a 300 s limit: what WordPress would send.
    $GLOBALS['timeouts'][] = apply_filters('http_request_args', ['timeout' => 300], 'https://app.bosta.co/api/v2/cities/getAllDistricts')['timeout'];
    $GLOBALS['timeouts'][] = apply_filters('http_request_args', ['timeout' => 300], 'https://example.com/other')['timeout'];
    sleep(3);
    return $GLOBALS['transients']['bosta_zoning'] = json_decode(file_get_contents($GLOBALS['argv'][1] . '/Address/address-directory-seed.json'), true);
}
}
namespace MizzeySite\Address {
final class CourierAddress { public static function payloadCheck($x = false) { $GLOBALS['logs'][] = 'payload check'; } }
}
namespace {
foreach (['DirectorySource', 'BostaZoningSource', 'SeedSource', 'AddressDirectory'] as $file) { require $argv[1] . '/Address/' . $file . '.php'; }
use MizzeySite\Address\AddressDirectory;
AddressDirectory::register();
if (in_array('plugin-warm', $flags, true)) { bosta_get_zoning(); $GLOBALS['courier'] = []; }
$start  = microtime(true);
$states = apply_filters('woocommerce_states', ['EG' => []]);
$seconds = microtime(true) - $start;
$after = [];
// The end of the shopper's request: what it stored, asked and queued.
$during = ['source' => $GLOBALS['options'][AddressDirectory::OPTION]['source'] ?? null, 'courier' => $GLOBALS['courier'], 'queued' => count($GLOBALS['queued'])];
if ($argv[2] === 'then-init') {
    $GLOBALS['as_ready'] = true;
    do_action('init');
}
if ($argv[2] === 'then-the-queue') {
    // The queued refresh runs after the request, as Action Scheduler would.
    foreach ($GLOBALS['queued'] as $job) { do_action($job['hook'], ...$job['args']); }
    $retries = $GLOBALS['later'];
    if (in_array('run-retry', $flags, true)) {
        // The retry runs fifteen minutes later, the courier still down.
        foreach ($retries as $job) { do_action($job['hook'], ...$job['args']); }
    }
    $after = [
        'retries'  => $retries,
        'later_all' => $GLOBALS['later'],
        'source'   => AddressDirectory::stored()['source'] ?? null,
        'timeouts' => $GLOBALS['timeouts'] ?? [],
        // After the job, a request to the courier is no longer limited.
        'later'    => apply_filters('http_request_args', ['timeout' => 300], 'https://app.bosta.co/api/v2/x')['timeout'],
    ];
}
echo json_encode(['seconds' => $seconds, 'courier' => $GLOBALS['courier'], 'states' => count($states['EG']), 'source' => $GLOBALS['options'][AddressDirectory::OPTION]['source'] ?? null, 'queued' => $GLOBALS['queued'], 'during' => $during, 'seconds_ok' => $seconds < 1.0, 'init' => has_action('init', [AddressDirectory::class, 'queueRefresh']), 'logs' => $GLOBALS['logs'], 'after' => $after]);
}
"""


def read_address(case: str, *flags: str) -> dict:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", ADDRESS_HARNESS, str(SRC), case, *flags], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class AStoreWithNoAddressListNeverWaitsOnBostaTest(unittest.TestCase):
    def test_ac1_the_first_read_of_an_empty_address_list_makes_no_courier_call(self) -> None:
        # The order path (its address, its emails, Place order's check) reads the governorates; nothing is stored yet
        # and the plugin's copy is cold: the bundled list answers now, and the courier's list is queued for after.
        result = read_address("first-read")
        self.assertEqual(result["courier"], [])
        self.assertLess(result["seconds"], 1.0)
        self.assertGreater(result["states"], 20)
        self.assertEqual(result["source"], "seed")
        self.assertEqual([(q["hook"], q["unique"]) for q in result["queued"]], [("mizzey_address_directory_refresh", True)])

    def test_ac1_the_queued_refresh_brings_the_courier_list_after_the_request(self) -> None:
        result = read_address("then-the-queue")
        # The end of the shopper's request: the bundled list, no courier call, under a second, one refresh queued.
        self.assertEqual(result["during"], {"source": "seed", "courier": [], "queued": 1})
        self.assertLess(result["seconds"], 1.0)
        # Then the queued refresh asks the courier and stores its list.
        self.assertEqual(result["courier"], ["zoning"])
        self.assertEqual(result["after"]["source"], "bosta")
        self.assertEqual(result["after"]["retries"], [])  # updated: no retry

    def test_ac1_the_queued_refresh_limits_the_courier_to_30_seconds_and_only_while_it_runs(self) -> None:
        result = read_address("then-the-queue")
        self.assertEqual(result["after"]["timeouts"], [30, 300])  # the courier capped, any other host untouched
        self.assertEqual(result["after"]["later"], 300)

    def test_ac1_with_the_plugin_copy_warm_the_first_read_takes_the_courier_list_with_its_ids_and_queues_nothing(self) -> None:
        result = read_address("first-read", "plugin-warm")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["source"], "bosta")
        self.assertEqual(result["queued"], [])

    def test_fr008_a_broken_queue_never_breaks_the_first_read(self) -> None:
        result = read_address("first-read", "as-throws")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["source"], "seed")
        self.assertTrue(any("Action Scheduler is gone" in line for line in result["logs"]), result["logs"])

    def test_fr009_the_refresh_is_queued_in_the_address_list_group_and_once(self) -> None:
        result = read_address("first-read")
        self.assertEqual([(q["group"], q["unique"]) for q in result["queued"]], [("mizzey-address-list", True)])

    def test_fr009_before_action_scheduler_is_ready_the_refresh_waits_for_init(self) -> None:
        # Read before init (Action Scheduler's store not ready): nothing queued yet, queued once WordPress reaches init.
        early = read_address("first-read", "as-not-ready")
        self.assertEqual(early["queued"], [])
        self.assertEqual(early["init"], 20)
        self.assertEqual(early["source"], "seed")
        late = read_address("then-init", "as-not-ready")
        self.assertEqual([(q["hook"], q["group"], q["unique"]) for q in late["queued"]], [("mizzey_address_directory_refresh", "mizzey-address-list", True)])

    def test_fr009_without_action_scheduler_the_seed_stands_and_the_missing_queue_is_logged(self) -> None:
        result = read_address("first-read", "as-missing")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["source"], "seed")
        self.assertTrue(any("could not be queued" in line for line in result["logs"]), result["logs"])

    def test_fr009_a_refresh_that_leaves_the_seed_tries_once_more_in_fifteen_minutes(self) -> None:
        result = read_address("then-the-queue", "courier-down")
        self.assertEqual(result["after"]["source"], "seed")
        retries = result["after"]["retries"]
        self.assertEqual([(r["hook"], r["group"], r["unique"]) for r in retries], [("mizzey_address_directory_refresh", "mizzey-address-list", True)])
        self.assertTrue(895 <= retries[0]["in"] <= 905, retries)

    def test_fr009_the_retry_itself_queues_no_further_try(self) -> None:
        result = read_address("then-the-queue", "courier-down", "run-retry")
        self.assertEqual(len(result["after"]["later_all"]), 1)
        self.assertEqual(result["courier"], ["zoning", "zoning"])


if __name__ == "__main__":
    unittest.main()
