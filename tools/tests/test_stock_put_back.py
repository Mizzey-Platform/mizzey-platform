"""Items put back in stock from an order (specs/093-own-stock-sheet-and-returns, slice 3; AC-6 to AC-12).

`MizzeySite\\Checkout\\OrderStock` keeps what each line of an order holds, and `MizzeySite\\Orders\\StockPutBack` is the
staff side: the tick on the refund panel and the returned parcel. Both real classes run here by the PHP command line,
over an in-memory order, stock ledger (a key is applied once, as the real one does) and database lock. What must hold
on any order of events is that an order never gives back more of an item than it took. Each test is named after the
criterion it proves.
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
SCRIPT = SITE / "assets" / "order-put-back.js"

RUN = r"""
namespace MizzeySite\Stock {
class StockIdentity { public static function resolve(int $id): ?StockItem { return isset($GLOBALS['w']['stock'][$id]) ? new StockItem($id, 'product', 'S' . $id) : null; } }
class StockMode {
    public const ERP = 'erp'; public const STORE = 'store';
    public static function holder(StockItem $i): StockItem { return $i; }
    public static function onStore(int $id): bool { return ($GLOBALS['w']['mode'][$id] ?? 'store') === 'store'; }
}
class StoreStockSource {
    public const STAFF = 'staff';
    public static function exclusive(StockItem $item, callable $work) {
        if ($GLOBALS['w']['item_lock'] ?? false) { throw new StockSourceUnavailable('lock'); }
        if (isset($GLOBALS['w']['switch'])) { $GLOBALS['w']['mode'][$item->id] = $GLOBALS['w']['switch']; unset($GLOBALS['w']['switch']); }
        return $work();
    }
    public static function applied(string $key): bool { return isset($GLOBALS['w']['ledger'][$key]); }
    public function move(StockItem $item, int $delta, string $key, string $origin, string $reason, int $user): int {
        return apply($item->id, $delta, $key, 'store', ['origin' => $origin, 'reason' => $reason, 'user' => $user]);
    }
}
class StockGateway {
    public static function make(): self { return new self(); }
    public function sourceName(int $id): string { return $GLOBALS['w']['mode'][$id] ?? 'store'; }
    public function adjust(int $id, int $delta, string $key, string $source = ''): StockAnswer {
        $item = new StockItem($id, 'product', 'S' . $id);
        if ($delta === 0) { return StockAnswer::unknown($item, 'zero'); }
        try { return StockAnswer::known($item, apply($id, $delta, $key, $source)); }
        catch (StockSourceRefused $e) { return StockAnswer::unknown($item, 'refused'); }
        catch (StockSourceUnavailable $e) { return StockAnswer::unknown($item, 'unavailable'); }
    }
}
/** One change, applied once for its key. `fault`: down, refused, lost (applied, the answer lost). */
function apply(int $id, int $delta, string $key, string $source, array $more = []): int {
    $w = &$GLOBALS['w'];
    $GLOBALS['at_move'] = $GLOBALS['stored'];
    if (isset($w['during'])) { $during = $w['during']; unset($w['during']); $GLOBALS['during'] = \step($during); }
    $fault = $w['fault'] ?? '';
    if ($fault === 'down') { throw new StockSourceUnavailable('down'); }
    if ($fault === 'refused') { throw new StockSourceRefused('no'); }
    if (! isset($w['ledger'][$key])) {
        $w['ledger'][$key] = ['item' => $id, 'delta' => $delta, 'source' => $source] + $more;
        $w['stock'][$id] += $delta;
    }
    if ($fault === 'lost') { throw new StockSourceUnavailable('lost'); }
    return $w['stock'][$id];
}
}
namespace {
define('ABSPATH', __DIR__); define('MINUTE_IN_SECONDS', 60); define('WP_PLUGIN_DIR', __DIR__);
$GLOBALS['stored'] = []; $GLOBALS['hooks'] = []; $GLOBALS['retries'] = 0; $GLOBALS['scripts'] = [];
class Db {
    public $prefix = 'wp_'; public $held = [];
    public function prepare($q, ...$a) { return $q . '|' . implode('|', $a); }
    public function get_col($q) { return []; }
    public function get_var($q) {
        if (str_contains($q, 'GET_LOCK')) {
            if ($this->held || ($GLOBALS['w']['order_lock'] ?? false)) { return 0; }
            $this->held = true; return 1;
        }
        $this->held = false; return 1;
    }
}
$GLOBALS['wpdb'] = new Db();
class WC_Order_Item { public function __construct(public array $d) {} public function get_name() { return $this->d['name']; } }
class WC_Order_Item_Product extends WC_Order_Item {
    public function get_quantity() { return $this->d['qty']; }
    public function get_variation_id() { return 0; }
    public function get_product_id() { return $this->d['product']; }
}
class WC_Order {
    private array $d;
    public function __construct() { $this->d = $GLOBALS['stored']; }
    public function get_id() { return 1234; }
    public function get_order_number() { return '1234'; }
    public function get_status() { return $this->d['status']; }
    public function get_items() { return array_map(fn ($i) => new WC_Order_Item_Product($i), $this->d['items']); }
    public function get_item($id) { return isset($this->d['items'][$id]) ? new WC_Order_Item_Product($this->d['items'][$id]) : false; }
    public function get_qty_refunded_for_item($id) { return -($GLOBALS['stored']['refunded'][$id] ?? 0); }
    public function get_meta($k) { return $this->d['meta'][$k] ?? ''; }
    public function update_meta_data($k, $v) { $this->d['meta'][$k] = $v; }
    public function delete_meta_data($k) { unset($this->d['meta'][$k]); }
    public function save_meta_data() {
        $GLOBALS['stored']['meta'] = $this->d['meta'];
        foreach ($this->d['meta']['_mizzey_stock_reservation'] ?? [] as $line) { if (isset($line['backing'])) { $GLOBALS['queued_at_save'] ??= $GLOBALS['retries']; } }
    }
    public function read_meta_data($f = false) { $this->d['meta'] = $GLOBALS['stored']['meta']; }
    public function add_order_note($n, $c = 0, $by = false) { $GLOBALS['stored']['notes'][] = $n; }
}
class WC_Data_Store { public static function load($t) { return new self(); } public function get_current_class_name() { return self::class; } }
class Session { public function get($k) { return $k === 'order_awaiting_payment' ? 1234 : 0; } }
class Shop { public $session; public function __construct() { $this->session = new Session(); } }
function WC() { return new Shop(); }
class Logger { public function __call($m, $a) {} }
class Sent extends Exception { public function __construct(public array $answer) { parent::__construct(); } }
function wc_get_logger() { return new Logger(); }
function wc_get_order($id) { return (int) $id === 1234 ? new WC_Order() : false; }
function clean_post_cache($i) {} function wp_cache_delete($a, $b = '') {}
function as_schedule_single_action(...$a) { $GLOBALS['retries']++; }
function __($t, $d = null) { return $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return esc_html($t); } function esc_url($t) { return $t; }
function esc_html__($t, $d = null) { return esc_html($t); } function esc_attr__($t, $d = null) { return esc_html($t); }
function add_action($h, $c, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = $c; }
function add_filter($h, $c, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = $c; }
function __return_false() { return false; }
function wp_strip_all_tags($t) { return strip_tags($t); }
function wp_doing_ajax() { return $GLOBALS['w']['ajax'] ?? true; }
function get_current_user_id() { return $GLOBALS['w']['user'] ?? 5; }
function current_user_can($c, ...$a) { return in_array($c, $GLOBALS['w']['caps'] ?? ['edit_shop_orders', 'edit_shop_order', 'mizzey_refund_orders'], true); }
function check_ajax_referer($a, $f, $die) { return ($_POST[$f] ?? '') === 'n:' . $a ? 1 : false; }
function wp_create_nonce($a) { return 'n:' . $a; }
function absint($v) { return abs((int) $v); } function wp_unslash($v) { return $v; }
function wp_send_json_error($d, $s = 0) { throw new Sent(['ok' => false, 'status' => $s] + $d); }
function wp_send_json_success($d) { throw new Sent(['ok' => true] + $d); }
function get_userdata($i) { return in_array($i, $GLOBALS['w']['gone'] ?? [], true) ? false : (object) ['display_name' => 'Staff ' . $i]; }
function get_option($o) { return 'Y'; } function wp_date($f, $t) { return 'DATE'; }
function admin_url($p) { return '/' . $p; } function plugins_url($p) { return '/' . $p; }
function wp_enqueue_script($h, ...$a) { $GLOBALS['scripts'][] = $h; }
$site = $argv[1];
foreach (['Stock/StockItem', 'Stock/StockAnswer', 'Stock/StockSourceRefused', 'Stock/StockSourceUnavailable', 'Stock/StockAlerts', 'Checkout/OrderStock', 'Orders/StatusModel', 'Roles/RefundCapability', 'Orders/StockPutBack'] as $f) { require_once "$site/src/$f.php"; }
use MizzeySite\Checkout\OrderStock; use MizzeySite\Orders\StockPutBack; use MizzeySite\Stock\StockGateway;

function shown(callable $c): string { ob_start(); $c(new WC_Order()); return ob_get_clean(); }
function step(array $s) {
    $do = $s['do'];
    if ($do === 'set') { $GLOBALS['w'] = array_replace($GLOBALS['w'], $s['world']); return null; }
    if ($do === 'reserve') { return OrderStock::reserve(new WC_Order(), StockGateway::make()); }
    if ($do === 'release') { return OrderStock::release(new WC_Order(), StockGateway::make()); }
    if ($do === 'status') {
        $from = $GLOBALS['stored']['status']; $GLOBALS['stored']['status'] = $s['to'];
        if ($s['to'] === 'delivery-failed') { $GLOBALS['stored']['meta']['_mizzey_status_entered_delivery-failed'] = '1'; }
        OrderStock::statusChanged(1234, $from, $s['to'], new WC_Order()); return null;
    }
    if ($do === 'qty') { $GLOBALS['stored']['items'][$s['item']]['qty'] = $s['to']; return OrderStock::reserve(new WC_Order(), StockGateway::make()); }
    if ($do === 'retry') { OrderStock::retryRelease(1234); return null; }
    if ($do === 'back') { return OrderStock::putBack(new WC_Order(), $s['items'], $s['step'], 'why', 5, $s['once'] ?? ''); }
    if ($do === 'crash') { $GLOBALS['stored'] = $GLOBALS['at_move']; return null; }
    if ($do === 'record') { $GLOBALS['stored']['meta'][OrderStock::RECORD] = $s['record']; return null; }
    if ($do === 'visitor') { return OrderStock::heldByVisitor([]); }
    if ($do === 'returnable') { return OrderStock::returnable(new WC_Order()); }
    if ($do === 'refund') {
        $_POST = ($s['post'] ?? []) + ['action' => 'woocommerce_refund_line_items', 'order_id' => '1234', 'restock_refunded_items' => ($s['tick'] ?? true) ? 'true' : 'false', 'security' => 'n:order-item'];
        $args = ['order_id' => 1234, 'restock_items' => $s['tick'] ?? true, 'line_items' => array_map(fn ($q) => ['qty' => $q], $s['items'])];
        foreach ($s['items'] as $i => $q) { $GLOBALS['stored']['refunded'][$i] = ($GLOBALS['stored']['refunded'][$i] ?? 0) + $q; }
        StockPutBack::refunded($s['id'], $args); return null;
    }
    if ($do === 'parcel') {
        $_POST = ['order' => '1234', 'nonce' => $s['nonce'] ?? 'n:mizzey_put_back_parcel_1234', 'items' => $s['items']];
        try { StockPutBack::answer(); } catch (Sent $e) { return $e->answer; }
    }
    if ($do === 'panel') { return shown([StockPutBack::class, 'panel']); }
    if ($do === 'form') { return shown([StockPutBack::class, 'parcel']); }
    if ($do === 'next') { return MizzeySite\Orders\StatusModel::next($s['from']); }
    if ($do === 'filter') { StockPutBack::register(); $v = true; foreach ($GLOBALS['hooks']['woocommerce_restock_refunded_items'] ?? [] as $c) { $v = $c($v); } return $v; }
    throw new Exception($do);
}
$in = json_decode(stream_get_contents(STDIN), true);
$GLOBALS['w'] = $in['world'];
$GLOBALS['stored'] = $in['order'] + ['meta' => [], 'notes' => []];
$out = [];
foreach ($in['steps'] as $s) { $out[] = step($s); }
echo json_encode(['out' => $out, 'during' => $GLOBALS['during'] ?? null, 'stock' => $GLOBALS['w']['stock'], 'ledger' => $GLOBALS['w']['ledger'] ?? [],
    'notes' => $GLOBALS['stored']['notes'], 'meta' => $GLOBALS['stored']['meta'], 'record' => $GLOBALS['stored']['meta'][OrderStock::RECORD] ?? null, 'retries' => $GLOBALS['retries'], 'queued_at_save' => $GLOBALS['queued_at_save'] ?? null]);
}
"""

RESERVE = {"do": "reserve"}
CANCEL = {"do": "status", "to": "cancelled"}
RETRY = {"do": "retry"}
FAILED = {"do": "status", "to": "delivery-failed"}
MUG, TRAY = "11", "12"


def world(**more: object) -> dict:
    return {"stock": {"101": 10, "102": 10}} | more


def fault(kind: str) -> dict:
    return {"do": "set", "world": {"fault": kind}}


def refund(number: int, qty: int, **more: object) -> dict:
    return {"do": "refund", "id": number, "items": {MUG: qty}} | more


def parcel(qty: int, **more: object) -> dict:
    return {"do": "parcel", "items": {MUG: str(qty)}} | more


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class Harness(unittest.TestCase):
    def play(self, *steps: dict, qty: int = 3, tray: bool = False, status: str = "processing", w: dict | None = None) -> dict:
        items = {MUG: {"name": "Mug", "product": 101, "qty": qty}}
        if tray:
            items[TRAY] = {"name": "Tray", "product": 102, "qty": 2}
        sent = {"world": w or world(), "order": {"status": status, "items": items}, "steps": list(steps)}
        run = subprocess.run([str(shutil.which("php")), "-d", "display_errors=stderr", "-r", RUN, str(SITE)], input=json.dumps(sent),
                             capture_output=True, text=True, encoding="utf-8", timeout=60)
        self.assertEqual((run.returncode, run.stderr), (0, ""), run.stdout[-2000:])
        got = json.loads(run.stdout)
        for item in ("101", "102"):
            self.assertLessEqual(got["stock"][item], 10, "an order gave back more than it took")
        return got


class NeverTwice(Harness):
    def test_ac10_put_back_then_cancel_gives_back_only_the_rest(self) -> None:
        got = self.play(RESERVE, refund(567, 1), CANCEL)
        self.assertEqual(got["stock"]["101"], 10)
        self.assertEqual({k: v["delta"] for k, v in got["ledger"].items()},
                         {"order-1234-item-11-g0-reserve": -3, "order-1234-item-11-g0-back-567": 1, "order-1234-item-11-g0-release": 2})

    def test_ac10_everything_put_back_then_cancel_sends_nothing_and_settles(self) -> None:
        got = self.play(RESERVE, refund(567, 3), CANCEL)
        self.assertEqual((got["stock"]["101"], got["record"][MUG]["state"], len(got["ledger"])), (10, "released", 2))

    def test_ac10_cancel_then_refund_puts_nothing_back(self) -> None:
        got = self.play(RESERVE, CANCEL, {"do": "returnable"}, refund(567, 3))
        self.assertEqual((got["out"][2], got["stock"]["101"]), ([], 10))
        self.assertIn("this order holds no more of it", got["notes"][-1])

    def test_ac10_refund_put_back_refund_again_stops_at_what_the_line_took(self) -> None:
        got = self.play(RESERVE, refund(1, 1, tick=False), refund(2, 1), refund(3, 5), {"do": "returnable"})
        self.assertEqual((got["stock"]["101"], got["out"][4]), (10, []))
        self.assertIn("Put back in stock: 2 x Mug. Not put back in stock: 3 x Mug", got["notes"][-1])

    def test_ac10_parcel_then_refund_and_refund_then_parcel(self) -> None:
        got = self.play(RESERVE, FAILED, parcel(3), {"do": "panel"}, {"do": "status", "to": "refunded"}, refund(567, 3), {"do": "form"})
        self.assertEqual(got["stock"]["101"], 10)
        self.assertIn('data-total="0"', got["out"][3])
        self.assertNotIn("<button", got["out"][6])
        got = self.play(RESERVE, FAILED, refund(567, 1), {"do": "form"}, parcel(3))
        self.assertIn('max="2"', got["out"][3])
        self.assertEqual(got["stock"]["101"], 10)

    def test_ac10_a_handled_parcel_leaves_nothing_for_a_later_refund(self) -> None:
        got = self.play(RESERVE, FAILED, parcel(1), {"do": "panel"}, {"do": "returnable"}, refund(567, 2), qty=2)
        self.assertIn('data-total="0"', got["out"][2]["html"], "the row leaves the page at once")
        self.assertIn('data-total="0"', got["out"][3])
        self.assertEqual((got["out"][4], got["stock"]["101"]), ([], 9), "the piece left out as damaged stays out")
        self.assertEqual(got["notes"][-1], "Returned from order 1234, refund 567. "
                                           "Not put back in stock: 2 x Mug (the returned parcel was already handled).")

    def test_ac10_a_parcel_that_put_nothing_back_leaves_the_refund_its_pieces(self) -> None:
        got = self.play(RESERVE, FAILED, fault("refused"), parcel(1), fault(""), {"do": "panel"}, refund(567, 2), qty=2)
        self.assertIn('data-total="2"', got["out"][5])
        self.assertEqual(got["stock"]["101"], 10)

    def test_ac10_no_allowed_move_after_a_handled_parcel_releases_what_was_left_out(self) -> None:
        got = self.play({"do": "next", "from": "delivery-failed"}, {"do": "next", "from": "refunded"},
                        RESERVE, FAILED, parcel(1), {"do": "status", "to": "refunded"}, RETRY, qty=2)
        self.assertEqual(got["out"][:2], [["refunded"], []])
        self.assertEqual((got["stock"]["101"], len(got["ledger"])), (9, 2))

    def test_ac10_a_line_made_smaller_after_a_put_back(self) -> None:
        for back, to, stock, held in ((1, 2, 9, 1), (2, 1, 10, 0), (3, 2, 10, 0), (1, 5, 6, 4)):
            with self.subTest(back=back, to=to):
                got = self.play(RESERVE, refund(567, back), {"do": "qty", "item": 11, "to": to}, {"do": "returnable"})
                self.assertTrue(got["out"][2])
                self.assertEqual((got["stock"]["101"], got["out"][3]), (stock, {MUG: held} if held else []))
                got = self.play(RESERVE, refund(567, back), {"do": "qty", "item": 11, "to": to}, CANCEL)
                self.assertEqual(got["stock"]["101"], 10)

    def test_ac10_a_smaller_line_left_unanswered_after_a_put_back_is_finished_with_the_same_amount(self) -> None:
        for kind in ("down", "lost"):
            with self.subTest(kind=kind):
                got = self.play(RESERVE, refund(567, 1), fault(kind), {"do": "qty", "item": 11, "to": 2}, refund(568, 1),
                                fault(""), RESERVE, CANCEL)
                self.assertEqual(got["stock"]["101"], 10)
                self.assertIn("an earlier change to its stock is not finished yet", " ".join(got["notes"]))

    def test_ac10_an_undo_gives_back_what_the_line_holds(self) -> None:
        line = {"record": 101, "qty": 3, "gen": 1, "state": "undoing", "op": 0, "source": "store", "back": 1}
        got = self.play({"do": "record", "record": {MUG: line}}, {"do": "release"}, w={"stock": {"101": 8, "102": 10}})
        self.assertEqual((got["stock"]["101"], got["record"][MUG]["state"]), (10, "undone"))

    def test_ac10_an_order_reserved_again_after_its_release_holds_the_whole_line(self) -> None:
        got = self.play(RESERVE, refund(567, 1), CANCEL, {"do": "status", "to": "processing"}, {"do": "returnable"}, CANCEL)
        self.assertEqual((got["out"][4], got["stock"]["101"]), ({MUG: 3}, 10))


class OnceOnly(Harness):
    def test_ac10_the_same_refund_request_twice(self) -> None:
        got = self.play(RESERVE, refund(567, 1), refund(567, 1), {"do": "returnable"})
        self.assertEqual((got["stock"]["101"], got["out"][3], len(got["notes"])), (8, {MUG: 2}, 1))

    def test_ac9_the_parcel_twice(self) -> None:
        got = self.play(RESERVE, FAILED, parcel(1), parcel(1), {"do": "form"})
        self.assertEqual(got["stock"]["101"], 8)
        self.assertTrue(got["out"][2]["ok"])
        self.assertIn("Returned parcel handled on DATE at DATE by Staff 5. The order notes say what was put back in stock.", got["out"][3]["message"])
        self.assertIn("Returned parcel handled on DATE at DATE by Staff 5. The order notes say what was put back in stock.", got["out"][4])
        self.assertNotIn("<button", got["out"][4])

    def test_ac9_the_parcel_again_for_another_item(self) -> None:
        got = self.play(RESERVE, FAILED, parcel(1), {"do": "parcel", "items": {TRAY: "2"}}, tray=True)
        self.assertEqual([k for k in got["ledger"] if "-back-" in k], ["order-1234-item-11-g0-back-parcel"])

    def test_ac10_two_at_once(self) -> None:
        for first, second in ((refund(567, 2), refund(567, 2)), (refund(567, 2), refund(568, 2))):
            got = self.play(RESERVE, {"do": "set", "world": {"during": second}}, first, second)
            self.assertLessEqual(got["stock"]["101"], 10)
            self.assertIn("its stock was being changed at that moment", got["notes"][0])

    def test_ac10_a_crash_between_the_record_and_the_stock_change(self) -> None:
        for later in (RETRY, refund(567, 1), CANCEL, FAILED):
            with self.subTest(later=later):
                got = self.play(RESERVE, fault("down"), refund(567, 1), {"do": "crash"}, fault(""), later, CANCEL, RETRY)
                self.assertEqual(got["stock"]["101"], 10)
                self.assertEqual(got["ledger"][next(k for k in got["ledger"] if k.endswith("-back-567"))]["delta"], 1)
                self.assertIn("Put back in stock after a delay: 1 x Mug. Returned from order 1234, refund 567, by Staff 5.", got["notes"])

    def test_ac10_a_crash_after_the_stock_change(self) -> None:
        got = self.play(RESERVE, refund(567, 1), {"do": "crash"}, RETRY, {"do": "returnable"}, CANCEL)
        self.assertEqual((got["out"][4], got["stock"]["101"]), ({MUG: 2}, 10))
        self.assertEqual(got["queued_at_save"], 1, "the background retry is queued before the record is saved")

    def test_ac10_an_answer_lost_holds_the_release_until_it_is_known(self) -> None:
        got = self.play(RESERVE, fault("lost"), refund(567, 1), CANCEL, {"do": "returnable"}, fault(""), RETRY)
        self.assertIn("is tried again by itself", got["notes"][0])
        self.assertEqual((got["out"][4], got["stock"]["101"], got["record"][MUG]["state"]), ([], 10, "released"))

    def test_ac10_while_one_is_unanswered_no_other_is_offered(self) -> None:
        got = self.play(RESERVE, fault("down"), refund(567, 1), {"do": "returnable"}, RETRY)
        self.assertEqual(got["out"][3], [])
        self.assertGreaterEqual(got["retries"], 2, "the retry is queued again while it waits")

    def test_ac10_a_put_back_unanswered_then_the_line_cut(self) -> None:
        for kind in ("down", "lost"):
            with self.subTest(kind=kind):
                got = self.play(RESERVE, fault(kind), refund(567, 3), fault(""), {"do": "qty", "item": 11, "to": 2}, RETRY, CANCEL)
                self.assertEqual(sum(v["delta"] for v in got["ledger"].values() if v["delta"] > 0), 3)
                self.assertEqual(got["stock"]["101"], 10)

    def test_ac10_pieces_put_back_never_count_above_the_new_quantity(self) -> None:
        for back, to in ((3, 2), (3, 1), (2, 1)):
            with self.subTest(back=back, to=to):
                got = self.play(RESERVE, refund(567, back), {"do": "qty", "item": 11, "to": to})
                self.assertEqual((got["record"][MUG]["qty"], got["record"][MUG]["back"]), (to, to))
                got = self.play(RESERVE, refund(567, back), {"do": "qty", "item": 11, "to": to}, {"do": "qty", "item": 11, "to": 5}, CANCEL)
                self.assertEqual(got["stock"]["101"], 10, "a line grown again gives back all it took")

    def test_ac10_a_retried_checkout_is_offered_only_what_the_order_still_holds(self) -> None:
        got = self.play(RESERVE, refund(567, 1), {"do": "visitor"}, status="pending")
        self.assertEqual(got["out"][2], {"101": 2})

    def test_ac10_a_resend_after_the_item_moved_to_the_erp(self) -> None:
        to_erp = {"do": "set", "world": {"mode": {"101": "erp"}, "fault": ""}}
        got = self.play(RESERVE, fault("down"), refund(567, 1), to_erp, RETRY)
        self.assertEqual((got["stock"]["101"], len(got["ledger"]), "backing" in got["record"][MUG]), (7, 1, False))
        self.assertEqual(got["notes"][-1], "Not put back in stock: 1 x Mug (its stock is not kept by the store). "
                                           "Returned from order 1234, refund 567, by Staff 5.")
        got = self.play(RESERVE, fault("lost"), refund(567, 1), to_erp, RETRY)
        self.assertEqual((got["stock"]["101"], got["record"][MUG]["back"]), (8, 1), "applied before the move: it counts as done")
        self.assertIn("Put back in stock after a delay: 1 x Mug.", got["notes"][-1])

    def test_ac8_a_delayed_put_back_refused_says_why_and_who(self) -> None:
        got = self.play(RESERVE, fault("down"), refund(567, 1), fault("refused"), {"do": "set", "world": {"gone": [5]}}, RETRY)
        self.assertEqual(got["notes"][-1], "Not put back in stock: 1 x Mug (the store's stock refused the change). "
                                           "Returned from order 1234, refund 567, by a user since removed.")

    def test_ac10_a_busy_item_is_finished_by_the_retry(self) -> None:
        busy, free = ({"do": "set", "world": {"item_lock": v}} for v in (True, False))
        got = self.play(RESERVE, busy, refund(567, 1), free, RETRY, CANCEL)
        self.assertEqual(([v["delta"] for v in got["ledger"].values()], got["stock"]["101"]), ([-3, 1, 2], 10))
        got = self.play(RESERVE, FAILED, busy, parcel(3), {"do": "form"}, free, RETRY, {"do": "form"}, parcel(3))
        self.assertTrue(got["out"][3]["ok"])
        self.assertIn("is tried again by itself", got["out"][3]["message"])
        for form in (got["out"][4], got["out"][7]):
            self.assertNotIn("<button", form, "the button is not needed again")
        self.assertEqual(([v["delta"] for v in got["ledger"].values()], got["stock"]["101"]), ([-3, 3], 10))


class WhatALineHolds(Harness):
    def line(self, **more: object) -> dict:
        return {"record": 101, "qty": 3, "gen": 2, "state": "reserved", "op": 0, "source": "store"} | more

    def test_ac6_what_a_line_holds_for_each_state(self) -> None:
        cases = [(self.line(state=s), None) for s in ("new", "reserving", "undoing", "undone", "releasing", "released", "refused", "unsure", "unsettled")]
        cases += [(self.line(), 3), (self.line(back=1), 2), (self.line(back=3), None), (self.line(back=9), None),
                  (self.line(source="erp"), None), (self.line(resize={"op": 1, "to": 2}), None), (self.line(record=102), None),
                  (self.line(backing={"step": "back-1", "qty": 1, "reason": "", "user": 1}), None)]
        old = self.line()
        del old["source"]
        cases.append((old, None))
        for line, held in cases:
            with self.subTest(line=line):
                got = self.play({"do": "record", "record": {MUG: line}}, {"do": "returnable"})
                self.assertEqual(got["out"][1], {MUG: held} if held else [])

    def test_ac6_an_older_record_without_the_field(self) -> None:
        got = self.play({"do": "record", "record": {MUG: self.line()}}, refund(567, 1), CANCEL, w={"stock": {"101": 7, "102": 10}})
        self.assertEqual(got["stock"]["101"], 10)
        self.assertEqual([(k, v["delta"]) for k, v in got["ledger"].items()],
                         [("order-1234-item-11-g2-back-567", 1), ("order-1234-item-11-g2-release", 2)])

    def test_ac8_less_the_same_and_more_than_the_line_holds(self) -> None:
        for asked, back in ((1, 1), (3, 3), (4, 3)):
            with self.subTest(asked=asked):
                self.assertEqual(self.play(RESERVE, refund(567, asked))["stock"]["101"], 7 + back)

    def test_ac10_an_item_switched_between_the_store_and_the_erp(self) -> None:
        to_erp, to_store = ({"do": "set", "world": {"mode": {"101": m}}} for m in ("erp", "store"))
        got = self.play(RESERVE, to_erp, {"do": "returnable"}, refund(567, 1), to_store, refund(568, 1), CANCEL)
        self.assertEqual((got["out"][2], got["stock"]["101"]), ([], 10))
        self.assertIn("Not put back in stock: 1 x Mug (its stock is not kept by the store).", got["notes"][0])
        got = self.play(RESERVE, {"do": "set", "world": {"switch": "erp"}}, refund(567, 1), {"do": "returnable"})
        self.assertEqual(got["stock"]["101"], 7, "switched at the last moment, read again under the item's lock")
        self.assertIn("not kept by the store", got["notes"][0])
        got = self.play(to_erp, RESERVE, to_store, {"do": "returnable"}, refund(567, 1))
        self.assertEqual((got["out"][3], got["stock"]["101"]), ([], 7), "a reserve that went to the ERP is never offered")


class TheRefund(Harness):
    def test_ac7_the_box_starts_unticked_and_the_panel_says_how_many(self) -> None:
        got = self.play(RESERVE, {"do": "filter"}, {"do": "panel"}, refund(567, 1), {"do": "panel"}, tray=True)
        self.assertIs(got["out"][1], False)
        self.assertIn("Up to 5 can go back.", got["out"][2])
        self.assertIn('data-total="4"', got["out"][4])
        got = self.play({"do": "set", "world": {"caps": ["edit_shop_orders"]}}, RESERVE, {"do": "panel"})
        self.assertIn('data-total="0"', got["out"][2])

    def test_ac7_the_figure_is_never_above_what_is_left_to_refund(self) -> None:
        got = self.play(RESERVE, refund(1, 1), refund(2, 1, tick=False), {"do": "panel"}, {"do": "returnable"}, refund(3, 1), {"do": "panel"})
        self.assertIn("Up to 1 can go back.", got["out"][3])
        self.assertEqual(got["out"][4], {MUG: 2}, "the order still holds two; one was refunded without the tick")
        self.assertIn('data-total="0"', got["out"][6])
        got = self.play(RESERVE, refund(1, 3, tick=False), {"do": "panel"}, tray=True)
        self.assertIn('data-total="2"', got["out"][2], "each line on its own")

    def test_ac8_a_ticked_refund_of_an_amount_with_no_quantity_says_so_on_the_order(self) -> None:
        nothing = "Nothing was put back in stock: no item quantity was refunded."
        self.assertEqual(self.play(RESERVE, refund(567, 0))["notes"], [nothing])
        self.assertEqual(self.play(RESERVE, refund(567, 0) | {"items": {}})["notes"], [nothing])
        self.assertEqual(self.play(RESERVE, refund(567, 0, tick=False))["notes"], [])

    def test_ac8_the_ledger_and_the_note_say_who_and_what(self) -> None:
        got = self.play(RESERVE, refund(567, 1))
        row = next(v for k, v in got["ledger"].items() if k.endswith("-back-567"))
        self.assertEqual((row["origin"], row["user"], row["reason"]), ("staff", 5, "Returned from order 1234, refund 567"))
        self.assertEqual(got["notes"], ["Returned from order 1234, refund 567. Put back in stock: 1 x Mug."])

    def test_ac11_only_the_order_screens_own_request_by_staff_who_may_refund(self) -> None:
        for name, w, more in (("unticked", {}, {"tick": False}), ("not ajax", {"ajax": False}, {}), ("signed out", {"user": 0}, {}),
                              ("no refund permission", {"caps": ["edit_shop_orders", "edit_shop_order", "manage_woocommerce"]}, {}),
                              ("bad nonce", {}, {"post": {"security": "x"}}), ("another order", {}, {"post": {"order_id": "9"}}),
                              ("another action", {}, {"post": {"action": "x"}}), ("box not posted", {}, {"post": {"restock_refunded_items": "false"}})):
            with self.subTest(name=name):
                got = self.play(RESERVE, {"do": "set", "world": w}, refund(567, 1, **more))
                self.assertEqual((got["stock"]["101"], got["notes"]), (7, []))

    def test_ac11_no_status_change_puts_anything_back(self) -> None:
        for status in ("shipped", "completed", "delivery-failed", "refunded"):
            self.assertEqual(self.play(RESERVE, {"do": "status", "to": status})["stock"]["101"], 7)

    def test_ac8_a_failure_never_throws_and_is_noted(self) -> None:
        for w, words in (({"order_lock": True}, "being changed"), ({"item_lock": True}, "tried again by itself"), ({"fault": "refused"}, "refused the change"),
                         ({"fault": "down"}, "tried again by itself")):
            with self.subTest(w=w):
                got = self.play(RESERVE, {"do": "set", "world": w}, refund(567, 1))
                self.assertEqual(got["stock"]["101"], 7)
                self.assertIn("Not put back in stock: 1 x Mug (", got["notes"][0])
                self.assertIn(words, got["notes"][0])


class TheParcel(Harness):
    def test_ac9_offered_only_after_delivery_failed_and_filled_with_what_each_line_holds(self) -> None:
        got = self.play(RESERVE, {"do": "form"}, FAILED, {"do": "form"}, {"do": "status", "to": "refunded"}, {"do": "form"})
        self.assertEqual(got["out"][1], "")
        for form in (got["out"][3], got["out"][5]):
            self.assertIn('max="3" step="1" value="3"', form)
            self.assertIn("Put returned items back in stock</button>", form)
            self.assertNotIn("mizzey-next-steps", form, "the next-step script would take the press")
            self.assertNotRegex(form, r"<input[^>]* name=")
            self.assertIn('<p id="mizzey-put-back-title" class="mizzey-put-back-title">Returned parcel</p>', form, "as the Next step title")
            self.assertIn('data-busy="Putting back..."', form)
            self.assertIn('data-none="Enter at least 1 for an item."', form)
        self.assertEqual(self.play(RESERVE, {"do": "status", "to": "refunded"}, {"do": "form"})["out"][2], "")

    def test_ac9_an_item_the_erp_keeps_is_left_out_and_named(self) -> None:
        got = self.play(RESERVE, FAILED, {"do": "form"}, parcel(2), tray=True, w=world(mode={"102": "erp"}))
        self.assertNotIn("Tray", got["out"][2])
        self.assertEqual(got["stock"], {"101": 9, "102": 8})
        self.assertEqual(got["notes"][-1], "Returned from order 1234, returned parcel. Put back in stock: 2 x Mug. "
                                           "Not put back in stock: 2 x Tray (its stock is not kept by the store).")
        self.assertEqual(self.play(RESERVE, FAILED, {"do": "form"}, w=world(mode={"101": "erp"}))["out"][2], "")

    def test_ac12_the_request_is_refused_without_nonce_permission_status_or_a_number(self) -> None:
        for w, more, status in (({}, {"nonce": "x"}, 403), ({"caps": []}, {}, 403), ({"caps": ["edit_shop_orders"]}, {}, 403),
                                ({}, {"items": {MUG: "0"}}, 400), ({}, {"items": {MUG: "-2"}}, 400), ({}, {"items": "x"}, 400)):
            with self.subTest(w=w, more=more):
                got = self.play(RESERVE, FAILED, {"do": "set", "world": w}, parcel(3) | more)
                self.assertEqual((got["out"][3]["ok"], got["out"][3]["status"], got["stock"]["101"]), (False, status, 7))
        got = self.play(RESERVE, parcel(3))
        self.assertEqual((got["out"][1]["status"], got["stock"]["101"]), (409, 7))

    def test_ac12_the_request_is_kept_to_the_orders_items_and_what_each_holds(self) -> None:
        got = self.play(RESERVE, FAILED, {"do": "parcel", "items": {MUG: "9" * 30, "999": "4", "0": "1"}})
        self.assertEqual((got["out"][2]["message"], got["stock"]["101"]), ("Put back in stock: 3 x Mug.", 10))
        got = self.play(RESERVE, FAILED, {"do": "parcel", "items": {"999": "4"}})
        self.assertEqual((got["out"][2]["ok"], got["out"][2]["status"], got["stock"]["101"]), (False, 409, 7))
        self.assertNotIn("999", " ".join(got["notes"]) + got["out"][2]["message"])
        got = self.play(RESERVE, FAILED, refund(567, 3), parcel(3))
        self.assertIn("this order holds no more", got["out"][3]["message"])

    def test_ac9_a_parcel_that_put_nothing_back_may_be_tried_again(self) -> None:
        got = self.play(RESERVE, FAILED, fault("refused"), parcel(3), fault(""), {"do": "form"}, parcel(3))
        self.assertFalse(got["out"][3]["ok"])
        self.assertIn("<button", got["out"][5])
        self.assertEqual(got["stock"]["101"], 10)

    def test_ac9_a_crashed_parcel_is_finished_and_counts_as_used(self) -> None:
        got = self.play(RESERVE, FAILED, fault("down"), parcel(3), {"do": "crash"}, fault(""), RETRY, parcel(3), {"do": "form"})
        self.assertEqual(got["stock"]["101"], 10)
        self.assertNotIn("<button", got["out"][8])


class TheScript(unittest.TestCase):
    def test_ac7_the_row_is_dressed_again_when_woocommerce_prints_the_box_again(self) -> None:
        code = SCRIPT.read_text(encoding="utf-8")
        self.assertRegex(code, r"new MutationObserver\( dressRefundRow \)\.observe\( items, \{ childList: true, subtree: true \} \)")
        self.assertIsNone(re.search(r"\bjQuery\b|innerHTML", code))

    def test_ac9_the_title_and_the_answer_look_like_the_admins_own(self) -> None:
        css = (SITE / "assets" / "admin-plugin-styles.css").read_text(encoding="utf-8")
        self.assertRegex(css, r"#order_data \.mizzey-put-back \.mizzey-put-back-title,\n#order_data \.mizzey-next-steps \.mizzey-next-steps-title \{")
        self.assertRegex(css, r"\.mizzey-put-back-answer\.is-error \{ color: #d63638; \}")
        self.assertRegex(css, r"\.mizzey-put-back-answer:focus \{ outline: none; \}")
        self.assertRegex(css, r"\.mizzey-put-back-answer\.is-keyboard:focus \{[^}]*box-shadow: 0 0 0 var\(--wp-admin-border-width-focus")


if __name__ == "__main__":
    unittest.main()
