"""Next-step buttons on the order screen (specs/084-orders-admin-tidy, slice 1; ADM-87, ADM-90, ADM-91).

`MizzeySite\\Orders\\NextSteps` prints, under the status on the order screen, one button for each next step FR-002
lists, less what `TransitionGuard::check()` refuses for that order and that member of staff. A pressed button is a
submit button of the order form: its value replaces the posted status only when it is a registered order status, and
from there the save is the dropdown's own save through the guard (FR-003). The class is run here by the PHP command
line with the few WordPress and WooCommerce functions it calls stubbed. Each test is named after the criterion it
proves.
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
SCRIPT = SITE / "assets" / "order-next-steps.js"

RUN = r"""
namespace Automattic\WooCommerce\Utilities {
class OrderUtil { public static function custom_orders_table_usage_is_enabled() { return true; } }
}
namespace {
define('ABSPATH', __DIR__);
define('WP_PLUGIN_DIR', __DIR__);
define('MINUTE_IN_SECONDS', 60);
define('ARRAY_A', 'ARRAY_A');
$GLOBALS['notices'] = [];
$GLOBALS['stored'] = 'processing';
$GLOBALS['screen'] = null;
class WP_Screen { public $id = ''; }
class StubDb {
    public $prefix = 'wp_';
    public function prepare($q, ...$a) { return $q; }
    public function get_var($q) { return 'wc-' . $GLOBALS['stored']; }
    public function get_row($q, $as = null) { return null; }
}
$GLOBALS['wpdb'] = new StubDb();
function wc_get_logger() { return new class { public function warning($m, $c = []) {} }; }
function wc_get_order($id) { return $GLOBALS['order']; }
function get_current_user_id() { return 5; }
function get_transient($k) { return $GLOBALS['notices']; }
function set_transient($k, $v, $t = 0) { $GLOBALS['notices'] = $v; return true; }
function get_current_screen() { return $GLOBALS['screen']; }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)); }
function plugins_url($p) { return 'https://x/' . $p; }
function wp_enqueue_script($handle, ...$a) { $GLOBALS['scripts'][] = $handle; }
function remove_query_arg($key, $url) { return preg_replace('/([?&])' . preg_quote($key, '/') . '=[^&]*(&|$)/', '$1', $url); }
$GLOBALS['caps'] = [];
$GLOBALS['hooks'] = [];
$GLOBALS['scripts'] = [];
function __($t, $d = null) { return $t; }
function esc_html__($t, $d = null) { return htmlspecialchars($t, ENT_QUOTES); }
function esc_attr__($t, $d = null) { return htmlspecialchars($t, ENT_QUOTES); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function current_user_can($cap) { return in_array($cap, $GLOBALS['caps'], true); }
function wc_clean($v) { return is_string($v) ? trim(strip_tags($v)) : ''; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function wc_get_order_statuses() {
    return array_fill_keys(['wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-cancelled', 'wc-refunded', 'wc-failed',
        'wc-preparing', 'wc-shipped', 'wc-out-for-delivery', 'wc-cod-collected', 'wc-delivery-failed'], 'name');
}
function add_action($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority]; }
function add_filter($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority]; }
class WC_Order {
    public function __construct(private array $d) {}
    public function get_id() { return $this->d['id'] ?? 77; }
    public function get_order_number() { return (string) ($this->d['id'] ?? 77); }
    public function get_status() { return $this->d['status']; }
    public function get_payment_method() { return $this->d['method'] ?? 'paytabs_all'; }
    public function get_meta($key, $single = true) { return $this->d['meta'][$key] ?? ''; }
    public function get_remaining_refund_amount() { return $this->d['left'] ?? 100.0; }
    // What the guard before a save reads and writes.
    private $status_transition = false;
    public $written = [];
    public function moving($to, $manual) { $this->status_transition = ['from' => $this->d['status'], 'to' => $to, 'note' => '', 'manual' => $manual]; $this->d['to'] = $to; }
    public function get_changes() { return isset($this->d['to']) ? ['status' => $this->d['to']] : []; }
    public function get_data() { return ['status' => $this->d['status']]; }
    public function update_meta_data($k, $v) { $this->written[] = $k; }
    // What a refusal puts back.
    public function set_status($s) { $this->d['to'] = $s; }
    public function set_date_paid($d) {}
    public function set_date_completed($d) {}
    public function add_order_note($n) {}
}
require $argv[1] . '/src/Roles/RefundCapability.php';
require $argv[1] . '/src/Orders/StatusModel.php';
require $argv[1] . '/src/Orders/CancellationField.php';
require $argv[1] . '/src/Orders/TransitionGuard.php';
require $argv[1] . '/src/Orders/NextSteps.php';
require $argv[1] . '/src/Orders/StockPutBack.php';
require $argv[1] . '/src/Payments/PaymentEvent.php';
require $argv[1] . '/src/Payments/PaymentRecord.php';
require $argv[1] . '/src/Shipping/CodReconciliation.php';
require $argv[1] . '/src/Shipping/CarrierStatus.php';
use MizzeySite\Orders\CancellationField;
use MizzeySite\Orders\TransitionGuard;
use MizzeySite\Orders\NextSteps;
use MizzeySite\Orders\StatusModel;

$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    $GLOBALS['caps'] = $case['caps'] ?? ['edit_shop_orders'];
    $order = new WC_Order($case['order'] ?? ['status' => 'processing']);
    $GLOBALS['order'] = $order;
    $GLOBALS['stored'] = $case['stored'] ?? 'processing';
    $GLOBALS['notices'] = [];
    $_GET = $case['get'] ?? [];
    switch ($case['do']) {
        case 'buttons':
            $out[] = array_map(static fn ($b) => [$b['status'], $b['label'], $b['primary']], NextSteps::buttons($order));
            break;
        case 'notes':
            $out[] = NextSteps::notes($order);
            break;
        case 'render':
            ob_start();
            NextSteps::render($order);
            $out[] = ob_get_clean();
            break;
        case 'check':
            $out[] = TransitionGuard::check($order, $order->get_status(), $case['to'], 'given', $case['staff'] ?? true);
            break;
        case 'before_save': // WooCommerce's own move, or a person's, as the guard before every save sees it.
            $GLOBALS['stored'] = $case['stored'] ?? $order->get_status(); // another one: this copy is out of date.
            $order->moving($case['to'], $case['manual']);
            TransitionGuard::beforeSave($order);
            $out[] = $order->written;
            break;
        case 'reason_field':
            ob_start();
            CancellationField::render($order);
            $out[] = [ob_get_clean(), StatusModel::allowed($order->get_status(), 'cancelled')];
            break;
        case 'take':
            $_POST = $case['post'];
            NextSteps::take(77);
            $out[] = $_POST['order_status'] ?? null;
            break;
        case 'take_notices':
            $_POST = $case['post'];
            NextSteps::take(77);
            $out[] = [$_POST['order_status'] ?? null, $GLOBALS['notices']];
            break;
        case 'take_hooks':
            $_POST = $case['post'];
            $GLOBALS['hooks'] = [];
            NextSteps::take(77);
            $out[] = $GLOBALS['hooks'];
            break;
        case 'without_updated':
            $out[] = NextSteps::withoutUpdated($case['url']);
            break;
        case 'assets':
            $GLOBALS['scripts'] = [];
            $screen = new WP_Screen();
            $screen->id = $case['screen'];
            $GLOBALS['screen'] = $screen;
            NextSteps::assets($case['hook']);
            $out[] = $GLOBALS['scripts'];
            break;
        case 'candidates':
            $pairs = [];
            foreach (NextSteps::CANDIDATES as $from => $tos) {
                foreach ($tos as $to) {
                    $pairs[] = [$from, $to, StatusModel::allowed($from, $to)];
                }
            }
            $out[] = $pairs;
            break;
        case 'register':
            $GLOBALS['hooks'] = [];
            NextSteps::register();
            $out[] = $GLOBALS['hooks'];
            break;
    }
}
echo json_encode($out);
}
"""

REVIEW = "_mizzey_carrier_needs_review"
COLLECTED = "_mizzey_cod_collected"
STATUSES = ["pending", "failed", "on-hold", "processing", "preparing", "shipped", "out-for-delivery", "cod-collected",
            "completed", "delivery-failed", "cancelled", "refunded"]

# FR-002, as a table: what the order is in, and its buttons in order. "delivered" is Mark as delivered for a card
# order and COD collected for a cash order. Refund is not offered on a cash order nothing was collected for, except once
# it is COD Collected or Delivered (specs/087, FR-011).
FR002 = {
    "pending": ["cancelled"],
    "failed": ["cancelled"],
    "on-hold": ["processing", "cancelled", "refunded"],
    "processing": ["preparing", "cancelled", "refunded"],
    "preparing": ["shipped", "cancelled", "refunded"],
    "shipped": ["out-for-delivery", "delivered", "delivery-failed", "refunded"],
    "out-for-delivery": ["delivered", "delivery-failed", "refunded"],
    "cod-collected": ["refunded"],
    "completed": ["refunded"],
    "delivery-failed": ["refunded"],
    "cancelled": ["refunded"],
    "refunded": [],
}
LABELS = {
    "processing": "Mark as confirmed",
    "preparing": "Mark as preparing",
    "shipped": "Mark as shipped",
    "out-for-delivery": "Mark as out for delivery",
    "completed": "Mark as delivered",
    "cod-collected": "Mark as COD collected, awaiting remittance",
    "delivery-failed": "Delivery failed",
    "cancelled": "Cancel order",
    "refunded": "Refund",
}
FORWARD = {"processing", "preparing", "shipped", "out-for-delivery", "completed", "cod-collected"}


CASH_TAKEN = {"cod-collected", "completed"}


def expected(status: str, cash: bool, review: bool, refund: bool, left: float = 100.0) -> list[list[object]]:
    shown: list[str] = []
    for step in FR002[status]:
        if step == "delivered":
            if review:
                continue
            step = "cod-collected" if cash else "completed"
        if step == "refunded" and (not refund or left <= 0 or (cash and status not in CASH_TAKEN)):
            continue
        shown.append(step)
    first = next((s for s in shown if s in FORWARD), None)
    return [[s, LABELS[s], s == first] for s in shown]


def order(status: str, cash: bool = False, review: bool = False, left: float = 100.0, collected: str = "") -> dict:
    meta = ({REVIEW: "47: returned"} if review else {}) | ({COLLECTED: collected} if collected else {})
    return {"status": status, "method": "cod" if cash else "paytabs_all", "meta": meta, "left": left}


def caps(refund: bool) -> list[str]:
    return ["edit_shop_orders", "mizzey_refund_orders"] if refund else ["edit_shop_orders"]


def run(cases: list[dict]) -> list:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SITE)], input=json.dumps(cases), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class WhichButtons(unittest.TestCase):
    def test_ac1_every_status_payment_hold_and_permission_shows_exactly_fr002(self) -> None:
        grid = [(s, cash, review, refund) for s in STATUSES for cash in (False, True) for review in (False, True) for refund in (False, True)]
        got = run([{"do": "buttons", "order": order(s, cash, review), "caps": caps(refund)} for s, cash, review, refund in grid])
        for (s, cash, review, refund), buttons in zip(grid, got):
            with self.subTest(status=s, cash=cash, review=review, refund=refund):
                self.assertEqual(buttons, expected(s, cash, review, refund))

    def test_ac1_a_confirmed_order_offers_mark_as_preparing_then_cancel_and_refund(self) -> None:
        got = run([{"do": "buttons", "order": order("processing"), "caps": caps(True)}])[0]
        self.assertEqual(got, [["preparing", "Mark as preparing", True], ["cancelled", "Cancel order", False], ["refunded", "Refund", False]])

    def test_ac1_shipped_cash_order_has_cod_collected_in_place_of_delivered(self) -> None:
        card, cash = run([{"do": "buttons", "order": order("shipped")}, {"do": "buttons", "order": order("shipped", cash=True)}])
        self.assertEqual([b[1] for b in card], ["Mark as out for delivery", "Mark as delivered", "Delivery failed"])
        self.assertEqual([b[1] for b in cash], ["Mark as out for delivery", "Mark as COD collected, awaiting remittance", "Delivery failed"])

    def test_ac1_every_candidate_is_a_move_the_status_model_allows(self) -> None:
        pairs = run([{"do": "candidates"}])[0]
        self.assertTrue(pairs)
        for start, to, allowed in pairs:
            with self.subTest(move=f"{start} to {to}"):
                self.assertTrue(allowed)
        self.assertEqual(sorted({p[0] for p in pairs} | {"refunded"}), sorted(STATUSES))

    def test_ac5_no_refund_button_without_the_permission_or_with_nothing_left_to_refund(self) -> None:
        none_left, no_cap = run([{"do": "buttons", "order": order("completed", left=0.0), "caps": caps(True)},
                                 {"do": "buttons", "order": order("completed"), "caps": caps(False)}])
        self.assertEqual(none_left, [])
        self.assertEqual(no_cap, [])

    def test_edge_back_steps_and_payment_states_are_never_buttons(self) -> None:
        got = run([{"do": "buttons", "order": order(s, cash), "caps": caps(True)} for s in STATUSES for cash in (False, True)])
        for buttons in got:
            for status, _, _ in buttons:
                self.assertNotIn(status, {"pending", "failed", "on-hold"})
        preparing, out = run([{"do": "buttons", "order": order("preparing"), "caps": caps(True)},
                              {"do": "buttons", "order": order("out-for-delivery"), "caps": caps(True)}])
        self.assertNotIn("processing", [b[0] for b in preparing])
        self.assertNotIn("shipped", [b[0] for b in out])


class Lines(unittest.TestCase):
    def test_edge_cod_collected_points_to_the_remittance_panel(self) -> None:
        notes = run([{"do": "notes", "order": order("cod-collected", cash=True)}])[0]
        self.assertEqual(len(notes), 1)
        self.assertIn("Cash on delivery", notes[0])
        self.assertIn("remit", notes[0])

    def test_edge_cod_collected_under_carrier_review_shows_both_lines(self) -> None:
        notes = run([{"do": "notes", "order": order("cod-collected", cash=True, review=True)}])[0]
        self.assertEqual(len(notes), 2)
        self.assertIn("Cash on delivery", notes[0])
        self.assertIn("Reviewed", notes[1])

    def test_edge_review_hold_points_to_the_reviewed_box(self) -> None:
        held, clear = run([{"do": "notes", "order": order("shipped", review=True)}, {"do": "notes", "order": order("shipped")}])
        self.assertEqual(len(held), 1)
        self.assertIn("Reviewed", held[0])
        self.assertEqual(clear, [])


class Render(unittest.TestCase):
    def test_fr001_new_or_draft_order_shows_no_button(self) -> None:
        got = run([{"do": "render", "order": {"status": s, "id": 0 if s == "" else 9}, "caps": caps(True)} for s in ("", "auto-draft", "draft", "checkout-draft")])
        self.assertEqual(got, ["", "", "", ""])

    def test_fr007_staff_who_cannot_edit_orders_see_nothing(self) -> None:
        self.assertEqual(run([{"do": "render", "order": order("processing"), "caps": []}])[0], "")

    def test_ac1_the_row_uses_wordpress_buttons_submitting_the_order_form(self) -> None:
        html = run([{"do": "render", "order": order("processing"), "caps": caps(True)}])[0]
        buttons = re.findall(r"<button[^>]*>[^<]*</button>", html)
        self.assertEqual(len(buttons), 3)
        self.assertRegex(buttons[0], r'type="submit"')
        self.assertRegex(buttons[0], r'class="button button-primary[^"]*"')
        self.assertIn('name="mizzey_next_status" value="preparing"', buttons[0])
        self.assertIn(">Mark as preparing<", buttons[0])
        self.assertIn('name="mizzey_next_status" value="cancelled"', buttons[1])
        self.assertNotIn("button-primary", buttons[1])
        self.assertIn("data-mizzey-confirm=", buttons[1])
        self.assertIn("77", re.search(r'data-mizzey-confirm="([^"]*)"', buttons[1]).group(1))
        self.assertIn("data-mizzey-needs-reason=", buttons[1])
        # Refund opens WooCommerce's own panel: it submits nothing and carries no status.
        self.assertIn('type="button"', buttons[2])
        self.assertNotIn("mizzey_next_status", buttons[2])
        self.assertIn(">Refund<", buttons[2])
        self.assertIn("Next step", html)

    def test_fr005_delivery_failed_asks_for_confirmation_forward_steps_do_not(self) -> None:
        html = run([{"do": "render", "order": order("shipped"), "caps": caps(True)}])[0]
        failed = re.search(r'<button[^>]*value="delivery-failed"[^>]*>', html).group(0)
        forward = re.search(r'<button[^>]*value="out-for-delivery"[^>]*>', html).group(0)
        self.assertIn("data-mizzey-confirm=", failed)
        self.assertNotIn("data-mizzey-confirm=", forward)

    def test_ac2_the_row_carries_the_status_it_was_built_for(self) -> None:
        html = run([{"do": "render", "order": order("on-hold"), "caps": caps(True)}])[0]
        self.assertRegex(html, r'<input type="hidden" name="mizzey_next_from" value="on-hold"\s*/?>')

    def test_fr001_the_title_is_a_plain_label_like_the_fields_beside_it(self) -> None:
        html = run([{"do": "render", "order": order("processing"), "caps": caps(True)}])[0]
        self.assertIn('<p id="mizzey-next-steps-title" class="mizzey-next-steps-title">Next step</p>', html)
        self.assertNotIn("<strong>", html)
        css = (ROOT / "mizzey-site" / "assets" / "admin-plugin-styles.css").read_text(encoding="utf-8") if "ROOT" in globals() else ""
        if css:
            self.assertIn("#order_data .mizzey-next-steps .mizzey-next-steps-title", css, "WooCommerce's #order_data p colour is outranked")

    def test_refunded_order_prints_nothing(self) -> None:
        self.assertEqual(run([{"do": "render", "order": order("refunded"), "caps": caps(True)}])[0], "")


class OneValidationPath(unittest.TestCase):
    def test_fr003_a_registered_status_replaces_the_posted_status(self) -> None:
        got = run([{"do": "take", "post": {"order_status": "wc-processing", "mizzey_next_status": "preparing", "mizzey_next_from": "processing"}},
                   {"do": "take", "post": {"order_status": "wc-processing", "mizzey_next_status": "wc-shipped", "mizzey_next_from": "processing"}}])
        self.assertEqual(got, ["wc-preparing", "wc-shipped"])

    def test_fr003_any_other_value_is_ignored(self) -> None:
        got = run([{"do": "take", "post": {"order_status": "wc-processing", "mizzey_next_status": v}} for v in ("teleported", "", "<b>x</b>", "wc-")]
                  + [{"do": "take", "post": {"order_status": "wc-processing"}}])
        self.assertEqual(got, ["wc-processing"] * 5)

    def test_d5_a_forged_but_registered_value_is_left_to_the_guard(self) -> None:
        # The server does not check the value was a shown button: the guard decides (D-5).
        got = run([{"do": "take", "post": {"order_status": "wc-processing", "mizzey_next_status": "completed", "mizzey_next_from": "processing"}}])
        self.assertEqual(got, ["wc-completed"])

    def test_ac2_a_press_from_the_current_screen_goes_to_the_guard_with_no_notice(self) -> None:
        got = run([{"do": "take_notices", "stored": "processing",
                    "post": {"order_status": "wc-processing", "mizzey_next_status": "preparing", "mizzey_next_from": "processing"}}])[0]
        self.assertEqual(got, ["wc-preparing", []])

    def test_ac2_a_stale_press_moves_nothing_and_names_the_current_and_pressed_status(self) -> None:
        # The screen was built for On hold; the order was cancelled meanwhile; staff press Mark as confirmed.
        status, notices = run([{"do": "take_notices", "stored": "cancelled",
                                "post": {"order_status": "wc-on-hold", "mizzey_next_status": "processing", "mizzey_next_from": "on-hold"}}])[0]
        self.assertEqual(status, "wc-cancelled")
        self.assertEqual(len(notices), 1)
        self.assertIn("cancelled", notices[0])
        self.assertIn("processing", notices[0])

    def test_ac2_a_press_for_the_status_the_order_is_already_in_moves_nothing_with_the_notice(self) -> None:
        status, notices = run([{"do": "take_notices", "stored": "preparing",
                                "post": {"order_status": "wc-preparing", "mizzey_next_status": "preparing", "mizzey_next_from": "preparing"}}])[0]
        self.assertEqual(status, "wc-preparing")
        self.assertEqual(len(notices), 1)
        self.assertIn("preparing", notices[0])

    def test_ac2_a_press_without_the_status_the_screen_was_built_for_is_treated_as_stale(self) -> None:
        # A missing, empty or non-text mizzey_next_from cannot prove the screen is current: nothing moves, staff are told.
        posts = [{"order_status": "wc-on-hold", "mizzey_next_status": "preparing"},
                 {"order_status": "wc-on-hold", "mizzey_next_status": "preparing", "mizzey_next_from": ""},
                 {"order_status": "wc-on-hold", "mizzey_next_status": "preparing", "mizzey_next_from": ["processing"]}]
        got = run([{"do": "take_notices", "stored": "processing", "post": p} for p in posts])
        for status, notices in got:
            self.assertEqual(status, "wc-processing")
            self.assertEqual(len(notices), 1)
            self.assertIn("preparing", notices[0])

    def test_ac2_a_refused_stale_press_shows_only_the_red_notice_not_order_updated(self) -> None:
        stale = {"order_status": "wc-on-hold", "mizzey_next_status": "processing", "mizzey_next_from": "on-hold"}
        fresh = {"order_status": "wc-processing", "mizzey_next_status": "preparing", "mizzey_next_from": "processing"}
        refused, applied = run([{"do": "take_hooks", "stored": "cancelled", "post": stale},
                                {"do": "take_hooks", "stored": "processing", "post": fresh}])
        self.assertIn(["woocommerce_redirect_order_location", "withoutUpdated", 10], refused)
        self.assertIn(["redirect_post_location", "withoutUpdated", 10], refused)
        self.assertEqual(applied, [])

    def test_ac2_the_redirect_after_a_refused_press_drops_the_order_updated_message(self) -> None:
        got = run([{"do": "without_updated", "url": "https://x/wp-admin/admin.php?page=wc-orders&action=edit&id=77&message=1"},
                   {"do": "without_updated", "url": "https://x/wp-admin/post.php?post=77&action=edit&message=1"}])
        self.assertEqual(got, ["https://x/wp-admin/admin.php?page=wc-orders&action=edit&id=77&",
                               "https://x/wp-admin/post.php?post=77&action=edit&"])

    def test_fr001_fr003_hooks_and_priorities(self) -> None:
        hooks = run([{"do": "register"}])[0]
        self.assertIn(["woocommerce_admin_order_data_after_order_details", "render", 9], hooks)
        take = [h for h in hooks if h[0] == "woocommerce_process_shop_order_meta"]
        self.assertEqual(len(take), 1)
        self.assertEqual(take[0][1], "take")
        self.assertLess(take[0][2], 1)
        self.assertIn(["admin_enqueue_scripts", "assets", 20], hooks)

    def test_slice_plugin_requires_and_registers_next_steps(self) -> None:
        main = (SITE / "mizzey-site.php").read_text(encoding="utf-8")
        self.assertIn("require_once __DIR__ . '/src/Orders/NextSteps.php';", main)
        self.assertIn("MizzeySite\\Orders\\NextSteps::register();", main)


class Assets(unittest.TestCase):
    def test_fr005_the_script_loads_on_the_order_edit_screen_only(self) -> None:
        got = run([
            {"do": "assets", "screen": "woocommerce_page_wc-orders", "hook": "woocommerce_page_wc-orders", "get": {"action": "edit"}},
            {"do": "assets", "screen": "woocommerce_page_wc-orders", "hook": "woocommerce_page_wc-orders", "get": {}},
            {"do": "assets", "screen": "woocommerce_page_wc-orders", "hook": "woocommerce_page_wc-orders", "get": {"action": "new"}},
            {"do": "assets", "screen": "shop_order", "hook": "post.php"},
            {"do": "assets", "screen": "shop_order", "hook": "post-new.php"},
            {"do": "assets", "screen": "edit-shop_order", "hook": "edit.php"},
            {"do": "assets", "screen": "woocommerce_page_wc-orders", "hook": "woocommerce_page_wc-orders", "get": {"action": "edit"}, "caps": []},
        ])
        self.assertEqual(got, [["mizzey-order-next-steps"], [], [], ["mizzey-order-next-steps"], [], [], []])


class Script(unittest.TestCase):
    def test_ac4_ac5_fr005_the_script_confirms_asks_for_the_reason_and_opens_the_refund_panel(self) -> None:
        js = SCRIPT.read_text(encoding="utf-8")
        self.assertIn("window.confirm", js)
        self.assertIn("mizzey_cancellation_reason", js)
        self.assertIn("needsReason", js)
        self.assertIn("button.refund-items", js)
        self.assertIn("scrollIntoView", js)
        self.assertIn("preventDefault", js)

    def test_us2_1_cancel_without_a_reason_marks_the_field_as_an_error_in_reserved_space(self) -> None:
        js = SCRIPT.read_text(encoding="utf-8")
        self.assertIn("'aria-invalid', 'true'", js)
        self.assertIn("'aria-describedby'", js)
        self.assertIn("form-invalid", js)
        self.assertIn("mizzey-next-steps-error", js)
        self.assertIn("'input'", js, "the error clears once a reason is typed")
        self.assertIn("removeAttribute( 'aria-invalid' )", js)
        self.assertNotIn("'role', 'alert'", js)
        css = (SITE / "assets" / "admin-plugin-styles.css").read_text(encoding="utf-8")
        self.assertRegex(css, r"\.mizzey-next-steps-error \{[^}]*min-height:")
        self.assertRegex(css, r"\.form-invalid textarea \{[^}]*border-color: #d63638")

    def test_fr001_title_and_buttons_spaced_like_the_neighbouring_fields(self) -> None:
        css = (SITE / "assets" / "admin-plugin-styles.css").read_text(encoding="utf-8")
        self.assertRegex(css, r"\.mizzey-next-steps p \{ margin: 0; \}")
        self.assertRegex(css, r"\.mizzey-next-steps \.mizzey-next-steps-title \{[^}]*margin-block-end: 4px;[^}]*font-size: 13px;"
                              r"[^}]*font-weight: 400;[^}]*color: #1e1e1e;")
        self.assertRegex(css, r"\.mizzey-next-steps \.mizzey-next-steps-buttons \{[^}]*display: flex;[^}]*flex-wrap: wrap;"
                              r"[^}]*gap: 8px;")

    def test_edge_a_second_press_after_the_form_was_sent_is_stopped_without_disabling_the_button(self) -> None:
        # A disabled submitter drops its name and value from the post, so the button is never disabled.
        js = SCRIPT.read_text(encoding="utf-8")
        self.assertRegex(js, r"var submitted = false;")
        self.assertRegex(js, r"if \( submitted \) \{\s*event\.preventDefault\(\);\s*return;\s*\}")
        self.assertIn("submitted = true;", js)
        self.assertNotRegex(js, r"\.disabled\s*=")


if __name__ == "__main__":
    unittest.main()
