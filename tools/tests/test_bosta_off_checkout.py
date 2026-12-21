"""Placing an order never waits on Bosta (the owner's ruling of 14 December 2026; SHIP-08, INT-16, CHK-10).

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
const SLOW = 10;
$GLOBALS['hooks'] = []; $GLOBALS['queued'] = []; $GLOBALS['courier'] = []; $GLOBALS['notes'] = [];
$GLOBALS['transients'] = []; $GLOBALS['timeouts'] = []; $GLOBALS['result'] = ['success' => true]; $GLOBALS['case'] = $argv[2];
function _cb_id($cb) { return is_string($cb) ? $cb : (is_object($cb[0]) ? spl_object_hash($cb[0]) : $cb[0]) . '::' . $cb[1]; }
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][_cb_id($cb)] = [$cb, $n]; ksort($GLOBALS['hooks'][$h]); return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function remove_action($h, $cb, $p = 10) { $id = _cb_id($cb); if (isset($GLOBALS['hooks'][$h][$p][$id])) { unset($GLOBALS['hooks'][$h][$p][$id]); return true; } return false; }
function remove_filter($h, $cb, $p = 10) { return remove_action($h, $cb, $p); }
function has_action($h, $cb) { foreach ($GLOBALS['hooks'][$h] ?? [] as $p => $cbs) { if (isset($cbs[_cb_id($cb)])) { return $p; } } return false; }
function apply_filters($h, $value, ...$args) { foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as [$cb, $n]) { $value = $cb(...array_slice(array_merge([$value], $args), 0, $n)); } } return $value; }
function do_action($h, ...$args) { foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as [$cb, $n]) { $cb(...array_slice($args, 0, $n)); } } }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['transients'][$k] = $v; return true; }
function __($t, $d = null) { return $t; }
function as_enqueue_async_action($h, $a = [], $g = '') { $GLOBALS['queued'][] = ['hook' => $h, 'args' => $a, 'when' => 'now']; return 1; }
function as_schedule_single_action($w, $h, $a = [], $g = '') { $GLOBALS['queued'][] = ['hook' => $h, 'args' => $a, 'when' => $w - time()]; return 1; }
function as_has_scheduled_action($h, $a = null, $g = '') { foreach ($GLOBALS['queued'] as $q) { if ($q['hook'] === $h && ($a === null || $q['args'] === $a)) { return true; } } return false; }
function wc_get_logger() { return new class { public function __call($m, $a) {} }; }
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
function slow_courier($what) { $GLOBALS['courier'][] = $what; $GLOBALS['timeouts'][] = [http_timeout('https://app.bosta.co/api/v2/deliveries/bulk'), http_timeout('https://secure-egypt.paytabs.com/payment/request')]; if (in_array($GLOBALS['case'], ['place', 'draft', 'ranked', 'cold-states'], true)) { sleep(SLOW); } }
if (! in_array('no-bosta', $argv, true)) {
    // The official plugin, reduced to what it hooks on the order path and where it calls the courier.
    class Bosta_Auto_Sync {
        public static function handle_new_order($id, $data = null) { do_action('bosta_auto_sync_order', is_object($id) ? $id->get_id() : $id); }
        public static function handle_order_status_change($id, $old, $new, $order) { do_action('bosta_auto_sync_order', $id); }
        public static function sync_order($id) {
            slow_courier('sync ' . $id);
            if ($GLOBALS['result'] === 'throw') { throw new RuntimeException('cURL error 28: timed out'); }
            return $GLOBALS['result'];
        }
    }
    class Bosta_Consignee_Ranking {
        public static function fetch_consignee_ranking($id, $data = null, $force = false) { slow_courier('ranking ' . (is_object($id) ? $id->get_id() : $id)); }
        public static function handle_order_update($id) { slow_courier('ranking update ' . $id); }
        public static function get_default_country_code() { return '20'; }
        public static function clean_phone_number($phone, $code = '20') { return preg_replace('/\D+/', '', (string) $phone); }
    }
    function bosta_get_zoning() { slow_courier('zoning'); return [['cityCode' => 'EG-01']]; }
    function bosta_custom_woocommerce_states($states) { bosta_get_zoning(); $states['EG']['EG-01'] = 'Cairo'; return $states; }
    function bosta_enqueue_dynamic_area_dropdown_script() { bosta_get_zoning(); echo 'bosta-footer'; }
    add_action('woocommerce_checkout_order_processed', ['Bosta_Auto_Sync', 'handle_new_order'], 10, 2);
    add_action('woocommerce_store_api_checkout_order_processed', ['Bosta_Auto_Sync', 'handle_new_order'], 10, 2);
    add_action('woocommerce_order_status_changed', ['Bosta_Auto_Sync', 'handle_order_status_change'], 10, 4);
    add_action('bosta_auto_sync_order', ['Bosta_Auto_Sync', 'sync_order']);
    add_action('woocommerce_states', 'bosta_custom_woocommerce_states');
    add_action('wp_footer', 'bosta_enqueue_dynamic_area_dropdown_script');
    add_action('woocommerce_checkout_order_processed', ['Bosta_Consignee_Ranking', 'fetch_consignee_ranking'], 20, 2);
    add_action('woocommerce_store_api_checkout_order_processed', ['Bosta_Consignee_Ranking', 'fetch_consignee_ranking'], 20, 2);
    add_action('woocommerce_new_order', ['Bosta_Consignee_Ranking', 'fetch_consignee_ranking'], 20, 2);
    add_action('woocommerce_update_order', ['Bosta_Consignee_Ranking', 'handle_order_update'], 20, 1);
}
require $argv[1] . '/Shipping/BostaQueue.php';
\MizzeySite\Shipping\BostaQueue::register();
do_action('init');
$order = $GLOBALS['orders'][7];
$case  = $argv[2];
$start = microtime(true);
ob_start();
switch ($case) {
    case 'place':
        // Place order, then the gateway's callback moving it to processing (PayTabs return or callback, or COD).
        $order->status = 'pending';
        do_action('woocommerce_new_order', 7, $order);
        do_action('woocommerce_update_order', 7);
        do_action('woocommerce_checkout_order_processed', 7, [], $order);
        do_action('woocommerce_store_api_checkout_order_processed', $order);
        $order->status = 'processing';
        do_action('woocommerce_order_status_changed', 7, 'pending', 'processing', $order);
        do_action('woocommerce_update_order', 7);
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
    case 'cancelled':
        $order->status = 'cancelled';
        do_action('mizzey_bosta_sync', 7, 2);
        break;
    case 'cold-states':
        $states = apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        $states = apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        do_action('wp_footer');
        echo json_encode($states);
        break;
    case 'warm-states':
        $GLOBALS['transients']['bosta_zoning'] = [['cityCode' => 'EG-01']];
        $states = apply_filters('woocommerce_states', ['EG' => ['EG-02' => 'Giza']]);
        do_action('wp_footer');
        echo json_encode($states);
        break;
    case 'warm':
        do_action('mizzey_bosta_zoning_warm');
        break;
}
$printed = ob_get_clean();
$hooked = [];
foreach (['bosta_auto_sync_order', 'woocommerce_states', 'wp_footer', 'woocommerce_new_order', 'woocommerce_update_order'] as $h) {
    foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach (array_keys($cbs) as $id) { $hooked[$h][] = $id; } }
}
$after = [http_timeout('https://app.bosta.co/api/v2/deliveries/bulk'), http_timeout('https://secure-egypt.paytabs.com/payment/request')];
echo json_encode(['timeouts' => $GLOBALS['timeouts'], 'after' => $after, 'seconds' => microtime(true) - $start, 'courier' => $GLOBALS['courier'], 'queued' => $GLOBALS['queued'],
    'notes' => $GLOBALS['notes'], 'status' => $order->status, 'printed' => $printed, 'hooked' => $hooked]);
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
        # The sync and the ranking are queued once each, for after the request.
        self.assertEqual([q["args"] for q in result["queued"] if q["hook"] == "mizzey_bosta_sync"], [[7, 1]])
        self.assertEqual(len(hooks(result, "mizzey_bosta_ranking")), 1)
        self.assertEqual(result["status"], "processing")

    def test_ac2_a_failed_courier_call_is_tried_again_then_noted_and_the_order_stands(self) -> None:
        result = run("fail")
        self.assertEqual(len(result["courier"]), 3)
        retries = [q for q in result["queued"] if q["hook"] == "mizzey_bosta_sync"]
        self.assertEqual([q["args"] for q in retries], [[7, 2], [7, 3]])
        self.assertTrue(all(q["when"] >= 60 for q in retries))
        self.assertEqual(len(result["notes"]), 1)
        self.assertEqual(result["notes"][0]["customer"], 0)  # private, for staff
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

    def test_ac2_a_sync_that_works_leaves_no_note(self) -> None:
        result = run("ok")
        self.assertEqual(result["notes"], [])
        self.assertEqual(hooks(result, "mizzey_bosta_sync"), [])

    def test_ac2_a_retry_for_an_order_no_longer_processing_does_not_call_the_courier(self) -> None:
        result = run("cancelled")
        self.assertEqual(result["courier"], [])
        self.assertEqual(result["queued"], [])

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
        self.assertEqual(json.loads(result["printed"]), {"EG": {"EG-02": "Giza"}})
        self.assertEqual(len(hooks(result, "mizzey_bosta_zoning_warm")), 1)

    def test_ac3_a_warm_district_list_keeps_the_plugin_as_it_is(self) -> None:
        result = run("warm-states")
        self.assertIn("bosta-footer", result["printed"])
        self.assertIn("Cairo", result["printed"])
        self.assertEqual(result["queued"], [])

    def test_ac3_the_warm_up_asks_the_courier_off_the_request(self) -> None:
        self.assertEqual(run("warm")["courier"], ["zoning"])

    def test_fr006_a_queued_courier_call_waits_at_most_fifteen_seconds_and_only_for_bosta(self) -> None:
        for case, calls in (("ok", 3), ("throw", 3), ("run-ranking", 2), ("warm", 1)):
            with self.subTest(case=case):
                result = run(case)
                # Inside the job: Bosta's 300 s becomes 15 s, any other host keeps its own timeout.
                self.assertEqual(result["timeouts"], [[15, 300]] * calls)
                # After the job, even one that threw, the cap is gone.
                self.assertEqual(result["after"], [300, 300])

    def test_without_the_bosta_plugin_nothing_is_hooked(self) -> None:
        result = run("place", "no-bosta")
        self.assertEqual(result["queued"], [])
        self.assertFalse(result["hooked"])  # PHP writes an empty map as []


if __name__ == "__main__":
    unittest.main()
