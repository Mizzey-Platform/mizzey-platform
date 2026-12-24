"""Bosta's codes on an order, as whole sequences (specs/041-bosta, FR-003 to FR-014; SHIP-13, SHIP-14, SHIP-16, SHIP-17).

The real `CarrierStatus`, `BostaCarrier`, `CodReconciliation`, `StatusModel` and the order screen's part of
`TransitionGuard` are run by the PHP command line. What they stand on is stubbed: orders are kept in a store and loaded
as copies, the hooks run in their priorities, a save is refused where the order status model or its route refuses the
move, and the order screen posts the status it was opened with, which WooCommerce saves after the carrier's part. Every step returns the order as
stored: its status, the review, the codes in it, the delivery held, the code applied, the rank reached and the cash.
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
SPEC = ROOT / "specs" / "041-bosta" / "spec.md"

RUN = r"""
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
$GLOBALS['hooks'] = [];
$GLOBALS['options'] = [];
$GLOBALS['db'] = [];
$GLOBALS['logs'] = [];
function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = [$f, $n]; ksort($GLOBALS['hooks'][$h]); }
function add_action($h, $f, $p = 10, $n = 1) { add_filter($h, $f, $p, $n); }
function apply_filters($h, $v, ...$a) {
    foreach ($GLOBALS['hooks'][$h] ?? [] as $at) { foreach ($at as [$f, $n]) { $v = $f(...array_slice([$v, ...$a], 0, $n)); } }
    return $v;
}
function do_action($h, ...$a) {
    foreach ($GLOBALS['hooks'][$h] ?? [] as $at) { foreach ($at as [$f, $n]) { $f(...array_slice($a, 0, $n)); } }
}
function __($t, $d = '') { return $t; }
function _x($t, $c, $d = '') { return $t; }
function esc_html__($t, $d = '') { return $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function selected($a, $b, $e = true) { return $a === $b ? ' selected' : ''; }
function wp_nonce_field(...$a) {}
function wp_unslash($v) { return $v; }
function wc_clean($v) { return trim((string) $v); }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)); }
function sanitize_text_field($t) { return trim(preg_replace('/\s+/', ' ', strip_tags((string) $t))); }
function wp_verify_nonce($n, $a) { return $n === 'nonce'; }
function sanitize_textarea_field($t) { return trim(strip_tags((string) $t)); }
function current_user_can($c) { return $c !== 'mizzey_refund_orders' || empty($GLOBALS['norefund']); }
function get_current_user_id() { return 1; }
function get_transient($k) { return false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['db'][7]['notices'] = [...$GLOBALS['db'][7]['notices'], ...(array) $v]; return true; }
function get_post_status($id) { return 'wc-' . $GLOBALS['db'][$id]['status']; }
eval('namespace Automattic\WooCommerce\Utilities; class OrderUtil { public static function custom_orders_table_usage_is_enabled() { return false; } }');
function wp_get_current_user() { return new class { public $user_login = 'staff'; public function exists() { return true; } }; }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['options']) ? $GLOBALS['options'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['options'][$k] = $v; return true; }
function wc_format_decimal($v) { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); }
function wc_get_order_status_name($s) { return ucfirst((string) $s); }
function wc_get_logger() { return new class { public function __call($l, $a) { $GLOBALS['logs'][] = $a[0]; } }; }
function wc_get_order($id) { return isset($GLOBALS['db'][(int) $id]) ? new WC_Order((int) $id) : false; }
function wc_get_orders($q) {
    $key = $q['meta_query'][0]['key'];
    return array_keys(array_filter($GLOBALS['db'], static fn ($o) => array_key_exists($key, $o['meta'])));
}
class WP_REST_Request {
    public function __construct(private string $method, private string $route) {}
    public function get_method() { return $this->method; }
    public function get_route() { return $this->route; }
}
class WC_Order {
    private array $meta;
    private array $dirty = [];
    private string $status;
    private string $loaded;
    public function __construct(private int $id) {
        $this->meta = $GLOBALS['db'][$id]['meta'];
        $this->status = $this->loaded = $GLOBALS['db'][$id]['status'];
    }
    public function get_id() { return $this->id; }
    public function get_status() { return $this->status; }
    public function has_status($s) { return in_array($this->status, (array) $s, true); }
    public function get_payment_method() { return $GLOBALS['db'][$this->id]['method']; }
    public function get_total() { return '240.00'; }
    public function get_meta($k, $single = true) { return $this->meta[$k] ?? ''; }
    public function update_meta_data($k, $v) { if (($this->meta[$k] ?? null) !== $v) { $this->meta[$k] = $v; $this->dirty[$k] = true; } }
    public function delete_meta_data($k) { if (isset($this->meta[$k])) { unset($this->meta[$k]); $this->dirty[$k] = true; } }
    // As WooCommerce's order tables do: once the order is older than this second, changed meta saves the whole order.
    public function save_meta_data() {
        $changed = $this->dirty !== [];
        $this->write_meta();
        if ($changed && $this->status === $this->loaded) { do_action('woocommerce_after_order_object_save', $this); }
    }
    private function write_meta() {
        foreach (array_keys($this->dirty) as $k) {
            if (isset($this->meta[$k])) { $GLOBALS['db'][$this->id]['meta'][$k] = $this->meta[$k]; } else { unset($GLOBALS['db'][$this->id]['meta'][$k]); }
        }
        $this->dirty = [];
    }
    public function set_status($s, $note = '', $manual = false) { $this->status = preg_replace('/^wc-/', '', $s); $this->why = $note; }
    private string $why = '';
    public function save() {
        $moved = false;
        if ($this->status !== $this->loaded) {
            if ($GLOBALS['race'] !== '') { $GLOBALS['db'][$this->id]['status'] = $GLOBALS['race']; $GLOBALS['race'] = ''; }
            $stored = $GLOBALS['db'][$this->id]['status'];
            $problem = $this->loaded !== $stored ? 'Status change refused: the order changed since this copy was loaded.'
                : (! MizzeySite\Orders\StatusModel::allowed($stored, $this->status) ? 'Status change refused: not an allowed move.'
                : MizzeySite\Orders\StatusModel::routeProblem($this, $stored, $this->status));
            if ($problem !== null) { $this->status = $this->loaded = $stored; $this->add_order_note($problem); }
            else { $GLOBALS['db'][$this->id]['status'] = $this->loaded = $this->status; $moved = true; }
        }
        $this->write_meta();
        do_action('woocommerce_after_order_object_save', $this);
        if ($moved) {
            $this->add_order_note(trim($this->why . ' Moved to ' . $this->status . '.'));
            do_action('woocommerce_order_status_' . $this->status, $this->id, $this);
        }
        return $this->id;
    }
    public function update_status($s, $note = '', $manual = false) { $this->set_status($s, $note, $manual); $this->save(); return true; }
    public function add_order_note($n, $c = 0, $u = false) { $GLOBALS['db'][$this->id]['notes'][] = $n; }
}
foreach (['Orders/StatusModel', 'Orders/CustomerStatus', 'Orders/CancellationField', 'Orders/TransitionGuard', 'Roles/RefundCapability', 'Payments/PaymentEvent', 'Payments/PaymentRecord', 'Shipping/Carrier', 'Shipping/BostaCarrier', 'Shipping/CodReconciliation', 'Shipping/CarrierStatus'] as $class) {
    require $argv[1] . '/src/' . $class . '.php';
}
use MizzeySite\Orders\CancellationField;
use MizzeySite\Orders\TransitionGuard;
use MizzeySite\Shipping\CarrierStatus;
use MizzeySite\Shipping\CodReconciliation;
CarrierStatus::register();
CodReconciliation::register();
// The guard's part of the order screen, then WooCommerce's own save.
add_action('woocommerce_process_shop_order_meta', [TransitionGuard::class, 'screen'], 1);
add_action('woocommerce_process_shop_order_meta', static function ($id) {
    $o = wc_get_order($id);
    $o->set_status((string) $_POST['order_status'], '', true);
    $o->save();
}, 40);

function webhook($id, $code, $label, $at = null, $order = null) {
    $request = new WP_REST_Request('POST', '/bosta/v1/webhook/orders/' . $id);
    apply_filters('rest_request_before_callbacks', null, [], $request);
    $o = $order ?? wc_get_order($id);
    $o->update_meta_data('bosta_status', $label);
    $o->update_meta_data('bosta_state_code', $code);
    if ($at !== null) { $o->update_meta_data('bosta_delivery_date', $at); }
    $o->save();
    apply_filters('rest_request_after_callbacks', null, [], $request);
}
function shot($id) {
    $o = $GLOBALS['db'][$id];
    $m = $o['meta'];
    return [
        'status' => $o['status'], 'review' => $m['_mizzey_carrier_needs_review'] ?? '', 'codes' => $m['_mizzey_carrier_review_codes'] ?? '',
        'held' => $m['_mizzey_carrier_held'] ?? '', 'applied' => $m['_mizzey_carrier_code_applied'] ?? '', 'reached' => $m['_mizzey_carrier_rank'] ?? '',
        'collected' => $m['_mizzey_cod_collected'] ?? '', 'collected_at' => $m['_mizzey_cod_collected_at'] ?? '',
        'notes' => $o['notes'], 'notices' => $o['notices'],
    ];
}
$in  = json_decode(file_get_contents('php://stdin'), true);
$out = [];
foreach ($in as $case) {
    if (isset($case['ask'])) {
        $GLOBALS['options'] = [];
        if ($case['ask'] === 'legend') {
            $out[] = ['map' => (object) CarrierStatus::DEFAULT_MAP, 'review' => CarrierStatus::DEFAULT_REVIEW];
        } elseif ($case['ask'] === 'protected') {
            $out[] = array_map(static fn ($k) => apply_filters('is_protected_meta', str_starts_with($k, '_'), $k, 'post'), $case['keys']);
        } elseif ($case['ask'] === 'label') {
            require_once dirname($argv[1]) . '/mizzey-theme/inc/account-order.php';
            $GLOBALS['db'] = [7 => ['status' => $case['status'], 'method' => $case['method'], 'meta' => $case['meta'], 'notes' => [], 'notices' => []]];
            $out[] = MizzeySite\Theme\AccountOrder\carrier_label(wc_get_order(7));
        } else {
            $_GET = ['section' => 'mizzey_carrier_statuses'];
            ob_start();
            CarrierStatus::settings();
            $out[] = ob_get_clean();
        }
        continue;
    }
    $GLOBALS['options'] = isset($case['map']) ? [CarrierStatus::MAP => $case['map']] : [];
    $id = 7;
    $GLOBALS['norefund'] = false;
    $GLOBALS['race'] = '';
    $GLOBALS['db'] = [$id => ['status' => $case['status'], 'method' => $case['method'], 'meta' => $case['meta'] ?? [], 'notes' => [], 'notices' => []]];
    $shots = [];
    foreach ($case['steps'] as $step) {
        $what = $step[0];
        if ($what === 'bosta') { webhook($id, $step[1], $step[2] ?? 'Label ' . $step[1], $step[3] ?? null); }
        if ($what === 'save') { wc_get_order($id)->save(); }
        if ($what === 'staff') { wc_get_order($id)->update_status($step[1]); }
        if ($what === 'norefund') { $GLOBALS['norefund'] = true; }
        if ($what === 'race') { $GLOBALS['race'] = $step[1]; } // Another request moves the order just before its next move is saved.
        if ($what === 'stale') { $copy = wc_get_order($id); wc_get_order($id)->update_status($step[1]); webhook($id, $step[2], 'Label ' . $step[2], null, $copy); }
        if ($what === 'refused-call') {
            $request = new WP_REST_Request('POST', '/bosta/v1/webhook/orders/' . $id);
            apply_filters('rest_request_before_callbacks', null, [], $request);
            apply_filters('rest_request_after_callbacks', null, [], $request);
            wc_get_order($id)->save();
        }
        if ($what === 'map') { $GLOBALS['options'][CarrierStatus::MAP] = $step[1]; CarrierStatus::recheck(); }
        if ($what === 'form') { // The order screen saved: with "Reviewed" ticked or not, the status it shows or another, and a cancellation reason.
            $_POST = ['order_status' => 'wc-' . ($step[2] ?? $GLOBALS['db'][$id]['status'])];
            if (isset($step[3])) { $_POST[CancellationField::FIELD] = $step[3]; }
            if ($step[1] === 'reviewed') { $_POST += [CarrierStatus::CLEAR => '1', CarrierStatus::CLEAR . '_nonce' => 'nonce']; }
            do_action('woocommerce_process_shop_order_meta', $id, null);
            $_POST = [];
        }
        $shots[] = shot($id);
    }
    $out[] = $shots;
}
echo json_encode($out);
"""

SHIPPED, OUT, DONE, COD, FAILED = "shipped", "out-for-delivery", "completed", "cod-collected", "delivery-failed"
REVIEWED = ["form", "reviewed"]
ANSWERED = "The delivery attempt that needed review was followed by a delivery"
HELD_LINE = "Bosta has since reported 45, Delivered. It applies when you mark this reviewed."
PAID_AT = "Monday, 02/11/2026 03:45pm"
DELIVERED = ["bosta", 45, "Delivered", PAID_AT]
PAID_AT_STAMP = "1793627100"


def php(cases: list[dict]) -> list:
    exe = shutil.which("php")
    if exe is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([exe, "-r", RUN, str(SITE)], input=json.dumps(cases), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def walk(*steps, method="card", status=SHIPPED, **more) -> list[dict]:
    """The order after each step."""
    return php([{"method": method, "status": status, "steps": list(steps), **more}])[0]


class Sequences(unittest.TestCase):
    def state(self, shot: dict, **want) -> None:
        self.assertEqual({k: shot[k] for k in want}, want, shot)

    def notes(self, shot: dict, text: str) -> int:
        return sum(text in n for n in shot["notes"])


class DeliveryDuringAReview(Sequences):
    """FR-010: a delivery that arrives while a review is open is never lost."""

    def test_a_failed_attempt_then_a_delivery_closes_the_review_card(self):
        first, last = walk(["bosta", 47, "Exception"], DELIVERED)
        self.state(first, status=SHIPPED, codes="47=", held="", applied="bosta:47|review|", reached="", collected="")
        self.assertIn(" 47 ", first["review"])
        self.state(last, status=DONE, review="", codes="", held="", applied="bosta:45", reached="3", collected="")
        self.assertEqual(self.notes(last, ANSWERED), 1)

    def test_a_failed_attempt_then_a_delivery_closes_the_review_cash(self):
        last = walk(["bosta", 47, "Exception"], DELIVERED, method="cod")[-1]
        self.state(last, status=COD, review="", codes="", held="", applied="bosta:45", reached="3", collected="240", collected_at=PAID_AT_STAMP)
        self.assertEqual(self.notes(last, ANSWERED), 1)
        self.assertEqual(self.notes(last, "refused"), 0)

    def test_the_retry_as_bosta_sends_it_ends_delivered(self):
        shots = walk(["bosta", 41], ["bosta", 47], ["bosta", 24], ["bosta", 41], ["bosta", 47], ["bosta", 41], DELIVERED, method="cod")
        for shot in shots[1:6]:
            self.state(shot, status=OUT, codes="47=", held="", collected="", reached="2")
        self.state(shots[-1], status=COD, review="", codes="", applied="bosta:45", reached="3", collected="240")

    def test_a_delivery_the_order_cannot_take_yet_does_not_close_the_failed_attempt(self):
        last = walk(["bosta", 47], DELIVERED, method="cod", status="processing")[-1]
        self.state(last, status="processing", codes="47=,45=delivered", held="", applied="bosta:45|review|delivered", reached="", collected="", collected_at="")
        self.assertIn("cannot move there", last["review"])
        self.assertIn(" 47 ", last["review"])

    def test_any_other_review_holds_the_delivery(self):
        for method in ("card", "cod"):
            for code in (46, 48, 49, 60, 100, 101, 102, 103, 104, 105, 77):
                with self.subTest(method=method, code=code):
                    first, held, resent, saved, form = walk(["bosta", code], DELIVERED, DELIVERED, ["save"], ["form", "not reviewed"], method=method)
                    self.state(held, status=SHIPPED, codes=f"{code}=", applied=f"bosta:{code}|review|", reached="", collected="", collected_at="")
                    self.assertTrue(held["held"].startswith("45|"))
                    self.assertEqual(held["review"], first["review"] + "\n" + HELD_LINE)
                    self.assertEqual(self.notes(held, HELD_LINE), 1)
                    self.assertEqual([resent, saved, form], [held, held, held])

    def test_a_failed_attempt_beside_another_review_holds_the_delivery(self):
        last = walk(["bosta", 47], ["bosta", 46], DELIVERED)[-1]
        self.state(last, status=SHIPPED, codes="47=,46=", collected="")
        self.assertTrue(last["held"].startswith("45|"))

    def test_the_held_delivery_applies_on_the_save_that_clears_the_review(self):
        for method, status, collected, at in (("card", DONE, "", ""), ("cod", COD, "240", PAID_AT_STAMP)):
            with self.subTest(method=method):
                cleared, saved, resent = walk(["bosta", 46], DELIVERED, REVIEWED, ["save"], DELIVERED, method=method)[2:]
                self.state(cleared, status=status, review="", codes="", held="", applied="bosta:45", reached="3", collected=collected, collected_at=at, notices=[])
                self.assertEqual(self.notes(cleared, "refused"), 0)
                self.assertEqual([saved, resent], [cleared, cleared])

    def test_the_held_delivery_applies_even_when_a_later_code_joined_the_review(self):
        held, joined, cleared, resent = walk(["bosta", 46], DELIVERED, ["bosta", 104], REVIEWED, DELIVERED, method="cod")[1:]
        self.state(joined, status=SHIPPED, codes="46=,104=", held=held["held"], applied="bosta:104|review|", collected="")
        self.state(cleared, status=COD, review="", held="", collected="240", collected_at=PAID_AT_STAMP, applied="bosta:104|review|")
        self.state(resent, status=COD, review="", collected="240", applied="bosta:45")

    def test_a_resend_after_the_review_is_gone_applies(self):
        # The delivery the order could not take while Confirmed; staff ship it and clear the review, Bosta sends 45 again.
        shots = walk(DELIVERED, ["staff", "preparing"], ["staff", SHIPPED], REVIEWED, DELIVERED, method="cod", status="processing")
        self.state(shots[3], status=SHIPPED, review="", codes="", collected="")
        self.state(shots[4], status=COD, review="", collected="240", collected_at=PAID_AT_STAMP, applied="bosta:45")

    def test_a_held_delivery_the_order_cannot_take_goes_back_to_review(self):
        last = walk(["bosta", 46], DELIVERED, REVIEWED, method="cod", status="processing")[-1]
        self.state(last, status="processing", codes="45=delivered", held="", collected="", reached="", applied="bosta:45|review|delivered")
        self.assertIn("cannot move there", last["review"])

    def test_the_status_staff_choose_on_the_clearing_save(self):
        # A choice delivery can still follow does not stop it; one that ends the order otherwise stands, and is noted.
        moved = walk(["bosta", 46], DELIVERED, ["form", "reviewed", OUT])[-1]
        self.state(moved, status=DONE, review="", held="", notices=[])
        same = walk(["bosta", 46], DELIVERED, ["form", "reviewed", COD], method="cod")[-1]
        self.state(same, status=COD, collected="240", collected_at=PAID_AT_STAMP, notices=[])
        chosen, resent = walk(["bosta", 46], DELIVERED, ["form", "reviewed", FAILED], DELIVERED, method="cod")[2:]
        self.state(chosen, status=FAILED, review="", codes="", held="", applied="bosta:45", collected="", notices=[])
        self.assertEqual(self.notes(chosen, "45 (Delivered) was not applied"), 1)
        self.state(resent, status=FAILED, review="", collected="")

    def test_later_codes_do_not_clear_a_review(self):
        for code, status in ((20, SHIPPED), (24, SHIPPED), (41, OUT)):
            for opener in (46, 47):
                with self.subTest(code=code, opener=opener):
                    first, last = walk(["bosta", opener], ["bosta", code])
                    self.state(last, status=status, review=first["review"], codes=f"{opener}=", applied=f"bosta:{code}")

    def test_a_review_from_before_the_codes_were_kept(self):
        def old(code: str) -> dict:
            return {"_mizzey_carrier_needs_review": "Old text", "_mizzey_carrier_code_applied": code, "bosta_state_code": 47}
        self.state(walk(DELIVERED, meta=old("bosta:47|review|"))[-1], status=DONE, review="")
        unknown = walk(DELIVERED, meta=old("bosta:24"))[-1]
        self.state(unknown, status=SHIPPED, review="Old text\n" + HELD_LINE)
        self.state(walk(DELIVERED, REVIEWED, meta=old("bosta:24"))[-1], status=DONE, review="")

    def test_a_move_refused_at_the_last_moment_leaves_no_trace_of_a_delivery(self):
        # Staff cancelled nothing but moved the order while the webhook held an older copy of it.
        last = walk(["stale", OUT, 45], method="cod")[-1]
        self.state(last, status=OUT, codes="45=delivered", collected="", collected_at="", reached="", applied="bosta:45|review|delivered")
        self.assertNotEqual(last["review"], "")

    def test_a_table_change_does_not_fail_an_order_whose_delivery_is_held(self):
        table = ["map", {"46": "returned", "45": "delivered"}]
        for method, status, collected in (("cod", COD, "240"), ("card", DONE, "")):
            with self.subTest(method=method):
                held, mapped, plain, cleared, saved, resent = walk(["bosta", 46], DELIVERED, table, ["save"], REVIEWED, ["save"], DELIVERED, method=method)[1:]
                self.assertTrue(held["held"].startswith("45|"))
                self.assertEqual([mapped, plain], [held, held])
                self.state(cleared, status=status, review="", codes="", held="", collected=collected, applied="bosta:45")
                self.assertEqual([saved, resent], [cleared, cleared])

    def test_a_table_change_does_not_fail_an_order_whose_delivery_is_itself_in_review(self):
        # The delivery came while the order was Confirmed, so it is a code in the review; staff ship it, then map 47.
        table = ["map", {"47": "returned", "45": "delivered"}]
        shots = walk(["bosta", 47], DELIVERED, ["staff", "preparing"], ["staff", SHIPPED], table, method="cod", status="processing")
        self.assertEqual(shots[4], shots[3])
        self.state(shots[4], status=SHIPPED, codes="47=,45=delivered")

    def test_a_returned_code_after_a_held_delivery_joins_the_review(self):
        table = {"45": "delivered", "46": "returned"}
        held, returned, resent, saved, cleared, after = walk(["bosta", 104], DELIVERED, ["bosta", 46], ["bosta", 46], ["save"], REVIEWED, ["save"], method="cod", map=table)[1:]
        self.state(returned, status=SHIPPED, codes="104=,46=returned", held=held["held"], collected="")
        self.assertIn("sent status code 46 (Label 46) after a delivery that waits for this review", returned["review"])
        self.assertEqual([resent, saved], [returned, returned])
        self.state(cleared, status=COD, review="", codes="", held="", collected="240")
        self.assertEqual(after, cleared)
        chosen = walk(["bosta", 104], DELIVERED, ["bosta", 46], ["form", "reviewed", FAILED], ["save"], method="cod", map=table)[-1]
        self.state(chosen, status=FAILED, review="", held="", collected="")

    def test_a_status_the_guard_refuses_keeps_the_review_and_the_held_delivery(self):
        refund = walk(["bosta", 46], DELIVERED, ["norefund"], ["form", "reviewed", "refunded"], ["save"], DELIVERED, REVIEWED, method="cod")[1:]
        cancel = walk(["bosta", 46], DELIVERED, ["save"], ["form", "reviewed", "cancelled"], ["save"], DELIVERED, ["form", "reviewed", "cancelled", "  "], method="cod", status="preparing")[1:]
        for (held, _, refused, saved, resent, _), why, status in ((refund, "refund permission", SHIPPED), (cancel, "give the reason", "preparing")):
            with self.subTest(why=why):
                self.state(refused, status=status, review=held["review"], codes="46=", held=held["held"], applied=held["applied"], collected="")
                self.assertEqual(refused["notes"], held["notes"])
                self.assertEqual(len(refused["notices"]), 1)
                self.assertIn(why, refused["notices"][0])
                self.assertEqual([saved, resent], [refused, refused])
        self.state(refund[-1], status=COD, review="", held="", collected="240")
        self.state(cancel[-1], status="preparing", codes="46=", held=cancel[0]["held"])

    def test_a_status_the_guard_allows_stands_over_the_held_delivery(self):
        refunded = walk(["bosta", 46], DELIVERED, ["form", "reviewed", "refunded"], method="cod")[-1]
        cancelled = walk(["bosta", 46], DELIVERED, ["form", "reviewed", "cancelled", "Lost by Bosta"], method="cod", status="preparing")[-1]
        for shot, status in ((refunded, "refunded"), (cancelled, "cancelled")):
            self.state(shot, status=status, review="", codes="", held="", collected="", notices=[])
            self.assertEqual(self.notes(shot, "45 (Delivered) was not applied"), 1)

    def test_a_cash_parcel_reported_delivered_after_it_was_failed_can_still_be_refunded(self):
        # specs/087 FR-011: with the carrier's word that it was delivered, the cash may have been taken.
        for steps in ([DELIVERED], [DELIVERED, REVIEWED], [DELIVERED, REVIEWED, ["bosta", 46]]):
            with self.subTest(steps=steps):
                last = walk(*steps, ["form", "", "refunded"], method="cod", status=FAILED)[-1]
                self.state(last, status="refunded", notices=[])

    def test_a_held_cash_delivery_failed_by_hand_can_still_be_refunded(self):
        for review in ([], [REVIEWED]):
            with self.subTest(review=review):
                shots = walk(["bosta", 46], DELIVERED, ["form", "", FAILED], *review, ["form", "", "refunded"], method="cod")
                self.state(shots[2], status=FAILED)
                self.state(shots[-1], status="refunded", notices=[])

    def test_a_refund_of_cash_the_carrier_never_delivered_is_refused(self):
        last = walk(["bosta", 46], ["form", "reviewed", "refunded"], method="cod")[-1]
        self.state(last, status=SHIPPED, collected="")
        self.assertIn("no payment was taken for this cash on delivery order", last["notices"][0])

    def test_another_request_that_moves_the_order_first_leaves_no_cash_and_a_review(self):
        for before in ([], [["bosta", 47]]):
            with self.subTest(before=before):
                raced, saved = walk(*before, ["race", FAILED], DELIVERED, ["save"], method="cod")[-2:]
                self.state(raced, status=FAILED, collected="", collected_at="", reached="", applied="bosta:45|review|delivered")
                self.assertIn("the store refused the move", raced["review"])
                self.assertEqual(saved, raced)

    def test_the_note_of_a_delivery_the_order_cannot_take_asks_for_the_status_by_hand(self):
        first, cleared, _, shipped = walk(DELIVERED, REVIEWED, ["staff", "preparing"], ["staff", SHIPPED], method="cod", status="processing")
        self.assertIn("set the order status by hand once the order allows it", first["review"])
        self.assertEqual(self.notes(first, "set the order status by hand once the order allows it"), 1)
        self.state(cleared, status="processing", review="", collected="")
        self.state(shipped, status=SHIPPED, review="", collected="")


class Reviews(Sequences):
    def test_a_late_code_never_moves_an_order_back_from_where_staff_put_it(self):
        for status, method in ((OUT, "card"), (DONE, "card"), (FAILED, "card"), (COD, "cod")):
            with self.subTest(status=status):
                last = walk(["staff", status], ["bosta", 24], method=method)[-1]
                self.state(last, status=status, review="", applied="bosta:24")
                self.assertEqual(self.notes(last, "is older than what the order already reached"), 1)

    def test_a_code_in_review_on_purpose_tells_staff_what_to_do(self):
        for code in (46, 47, 48, 49, 60, 100, 101, 102, 103, 104, 105):
            text = walk(["bosta", code])[-1]["review"]
            self.assertIn("check the parcel with Bosta, mark this reviewed, then set the order status by hand", text)
            self.assertNotIn("map the code", text)
        text = walk(["bosta", 77])[-1]["review"]
        self.assertIn("map the code in WooCommerce, Settings, Shipping, Carrier statuses.", text)

    def test_the_same_code_again_after_a_clear_opens_a_new_review(self):
        first, cleared, saved, form, denied, again = walk(["bosta", 47], REVIEWED, ["save"], ["form", "not reviewed"], ["refused-call"], ["bosta", 47])
        for shot in (cleared, saved, form, denied):
            self.state(shot, status=SHIPPED, review="", codes="")
        self.state(again, status=SHIPPED, review=first["review"], codes="47=")

    def test_a_code_staff_cleared_is_not_applied_by_a_table_change(self):
        for method, before, code, table in (("card", [], 46, {"46": "returned"}), ("cod", [["bosta", 41]], 47, {"47": "returned", "41": "out-for-delivery"})):
            with self.subTest(code=code):
                cleared, mapped, saved, form, again = walk(*before, ["bosta", code], REVIEWED, ["map", table], ["save"], ["form", "not reviewed"], ["bosta", code], method=method)[-5:]
                self.assertEqual([mapped, saved, form], [cleared, cleared, cleared])
                self.state(again, status=FAILED, review="", applied=f"bosta:{code}")

    def test_staff_set_the_status_by_hand_on_the_clearing_save_and_after_it(self):
        self.state(walk(["bosta", 46], ["form", "reviewed", FAILED])[-1], status=FAILED, review="")
        self.state(walk(["bosta", 46], REVIEWED, ["form", "not reviewed", DONE])[-1], status=DONE, review="")

    def test_a_second_review_adds_its_text_and_its_code(self):
        one, two, repeat = walk(["bosta", 77], ["bosta", 78], ["bosta", 78])
        self.assertTrue(two["review"].startswith(one["review"] + "\n"))
        self.assertIn(" 78 ", two["review"])
        self.state(two, codes="77=,78=", applied="bosta:78|review|")
        self.assertEqual(repeat, two)

    def test_a_mapping_closes_the_review_only_when_every_code_is_mapped(self):
        for one in ({"77": "returned"}, {"78": "informational"}):
            with self.subTest(map=one):
                two, part, saved = walk(["bosta", 77], ["bosta", 78], ["map", one], ["save"], map={})[1:]
                self.assertEqual([part, saved], [two, two])
        # The first code's move is made, not lost behind the second's.
        last, again = walk(["bosta", 77], ["bosta", 78], ["map", {"77": "returned", "78": "informational"}], ["save"], map={})[2:]
        self.state(last, status=FAILED, review="", codes="", held="", applied="bosta:78")
        self.assertEqual(again, last)

    def test_a_mapping_that_closes_the_review_applies_the_held_delivery(self):
        table = {"45": "delivered"}
        last = walk(["bosta", 77], DELIVERED, ["map", table | {"77": "informational"}], method="cod", map=table)[-1]
        self.state(last, status=COD, review="", codes="", held="", applied="bosta:45", collected="240", collected_at=PAID_AT_STAMP)

    def test_a_move_the_model_refuses_stays_in_review_through_later_codes(self):
        table = {"45": "delivered", "46": "returned", "20": "informational"}
        shots = walk(DELIVERED, ["bosta", 46], ["bosta", 20], ["save"], method="cod", map=table)
        for shot in shots[1:]:
            self.state(shot, status=COD, codes="46=returned", collected="240")
            self.assertIn("cannot move there", shot["review"])

    def test_a_code_applied_once_changes_nothing_again(self):
        first, again, saved = walk(DELIVERED, DELIVERED, ["save"], method="cod")
        self.assertEqual([again, saved], [first, first])


class Protected(unittest.TestCase):
    """FR-013: the order screen's Custom Fields box cannot write what the carrier writes."""

    def test_the_carriers_own_fields_are_protected_and_no_others(self):
        keys = ["bosta_state_code", "bosta_status", "bosta_delivery_date", "bosta_tracking_number", "gift_note", "_edit_lock"]
        self.assertEqual(php([{"ask": "protected", "keys": keys}])[0], [True, True, True, False, False, True])


class CustomerLabel(unittest.TestCase):
    """specs/069, edge cases: the carrier's word is shown only where the order is."""

    def label(self, status: str, code: int, method: str = "cod", **meta) -> str:
        return php([{"ask": "label", "status": status, "method": method, "meta": {"bosta_state_code": code, "bosta_status": "x"} | meta}])[0]

    def test_the_carriers_word_is_shown_where_the_order_is(self):
        for status, code, word in ((SHIPPED, 24, "Shipped"), (OUT, 41, "Out for delivery"), (DONE, 45, "Delivered"), (COD, 45, "Delivered")):
            self.assertEqual(self.label(status, code), word)

    def test_the_carriers_word_is_unknown_anywhere_else(self):
        # Staff chose Delivery Failed over a held 45; a late 24 on Out for delivery staff set; not yet moved; no news; in review.
        for status, code in ((FAILED, 45), (OUT, 24), (DONE, 24), ("preparing", 45), (SHIPPED, 41), (SHIPPED, 20), (SHIPPED, 46)):
            with self.subTest(status=status, code=code):
                self.assertEqual(self.label(status, code), "Unknown at the moment")
        self.assertEqual(self.label(SHIPPED, 24, _mizzey_carrier_needs_review="Look"), "Unknown at the moment")


class Legend(unittest.TestCase):
    def test_the_default_table_is_the_specs_table(self):
        legend = php([{"ask": "legend"}])[0]
        words = {"Informational": "informational", "In transit": "in-transit", "Out for delivery": "out-for-delivery", "Delivered": "delivered", "No default": ""}
        section = SPEC.read_text(encoding="utf-8").split("## Status legend")[1].split("\n## ")[0]
        spec = {}
        for codes, default in re.findall(r"^\| ([\d, ]+) \|[^|]+\| ([^|]+) \|$", section, re.M):
            state = next(s for w, s in words.items() if default.startswith(w))
            spec.update({c.strip(): state for c in codes.split(",")})
        built = dict(legend["map"]) | {c: "" for c in legend["review"]}
        self.assertEqual(spec, built)
        self.assertEqual(len(built), len(legend["map"]) + len(legend["review"]))
        self.assertEqual(built["60"], "")

    def test_the_screen_offers_the_default_and_leaves_the_rest_to_staff(self):
        screen = php([{"ask": "screen"}])[0]
        chosen = dict(re.findall(r'name="mizzey_carrier_map\[(\d+)\]">(?:(?!</select>).)*?value="([a-z-]+)" selected', screen))
        self.assertEqual(chosen, php([{"ask": "legend"}])[0]["map"])
        self.assertIn('name="mizzey_carrier_map[60]"', screen)


if __name__ == "__main__":
    unittest.main()
