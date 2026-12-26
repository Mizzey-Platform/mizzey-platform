"""The orders list's columns, queues and marks (specs/094-admin-look-and-orders, slice 2; AC-2, AC-3, OI-3, OI-6).

`MizzeySite\\Admin\\OrderListColumns` sets the order of the columns after the courier's own callback (FR-011), draws
ours from the order objects WooCommerce already loaded (FR-012, FR-013), puts the seven queues first (FR-014) and
marks an order that waits too long, a failed courier sync and a returned parcel (FR-015). `StatusModel` gives the
short names and the time in a status. The classes are run here by the PHP command line with the WordPress and
WooCommerce functions they call stubbed. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

from tools.tests import test_order_next_steps as guard

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SHEET = SITE / "assets" / "admin-lists.css"
SCREEN = "woocommerce_page_wc-orders"
DAY = 86400

RUN = r"""
namespace Automattic\WooCommerce\Internal\Admin\Orders { class ListTable { public $items = []; } }
namespace MizzeySite\Shipping {
final class CarrierStatus {
    const APPLIED = '_mizzey_carrier_code_applied';
    public static function stateFor(string $code): ?string { return ['46' => 'returned', '47' => 'delivery-failed'][$code] ?? null; }
}
}
namespace {
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
$GLOBALS['hooks'] = []; $GLOBALS['options'] = []; $GLOBALS['meta'] = []; $GLOBALS['saved'] = null; $GLOBALS['asked'] = 0;
function add_action($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority, $args]; }
function add_filter($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority, $args]; }
function apply_filters($hook, $value) { return $value; }
function __($t, $d = '') { return $t; }
function _x($t, $c, $d = '') { return $t; }
function _n($one, $many, $n, $d = '') { return $n === 1 ? $one : $many; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_url($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function sanitize_html_class($t) { return preg_replace('/[^A-Za-z0-9_-]/', '', $t); }
function sanitize_key($t) { return strtolower($t); }
function wp_unslash($t) { return $t; }
function esc_html__($t, $d = '') { return esc_html($t); }
function esc_attr__($t, $d = '') { return esc_attr($t); }
function wp_kses_post($t) { return $t; }
function wp_strip_all_tags($t) { return strip_tags((string) $t); }
function number_format_i18n($n) { return number_format((float) $n); }
function date_i18n($f, $t) { return gmdate($f, $t); }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function admin_url($p = '') { return 'http://shop.invalid/wp-admin/' . $p; }
function add_query_arg($k, $v, $u) { return $u . (str_contains($u, '?') ? '&' : '?') . $k . '=' . $v; }
function human_time_diff($a, $b) { return intdiv($b - $a, 3600) . ' hours'; }
function get_post_status_object($s) { return (object) ['label' => ucfirst($s)]; }
function wc_get_order_statuses() { return NAMES; }
function wc_get_order_status_name($s) { return NAMES['wc-' . $s] ?? $s; }
$GLOBALS['table'] = new \Automattic\WooCommerce\Internal\Admin\Orders\ListTable(); $GLOBALS['known'] = []; $GLOBALS['reads'] = [];
function wc_get_container() { return new class { public function get($c) { return $GLOBALS['table']; } }; }
// As WordPress: an account already read is not read again.
function cache_users($ids) { $new = array_values(array_diff($ids, $GLOBALS['known'])); if ($new) { $GLOBALS['reads'][] = $new; $GLOBALS['known'] = array_merge($GLOBALS['known'], $new); } }
function get_user_by($f, $id) { cache_users([$id]); return $id === 9 ? false : (object) ['display_name' => 'account ' . $id]; }
function get_current_user_id() { return 7; }
function get_user_option($k) { return $GLOBALS['saved']; }
function get_user_meta($u, $k, $single) { return $GLOBALS['meta'][$k] ?? ''; }
function update_user_meta($u, $k, $v) { $GLOBALS['meta'][$k] = $v; if (str_starts_with($k, 'manage')) { $GLOBALS['saved'] = $v; } }
const NAMES = ['wc-pending' => 'Pending Payment', 'wc-processing' => 'Confirmed', 'wc-on-hold' => 'On hold', 'wc-preparing' => 'Preparing',
    'wc-shipped' => 'Shipped', 'wc-out-for-delivery' => 'Out for Delivery', 'wc-completed' => 'Delivered',
    'wc-cod-collected' => 'COD Collected, Awaiting Remittance', 'wc-delivery-failed' => 'Delivery Failed / Returned to Origin',
    'wc-cancelled' => 'Cancelled', 'wc-refunded' => 'Refunded', 'wc-failed' => 'Payment Failed'];
class WP_Screen { public $id; public function __construct($id) { $this->id = $id; } }
class Countries { public function get_states($c) { return $c === 'EG' ? ['EGC' => 'Cairo'] : []; } }
function WC() { return (object) ['countries' => new Countries()]; }
class Item { public function __construct(private string $n, private int $q) {} public function get_name() { return $this->n; } public function get_quantity() { return $this->q; } }
class WC_DateTime { public function __construct(private int $t) {} public function getTimestamp() { return $this->t; }
    public function date($f) { return gmdate($f, $this->t); } public function date_i18n($f) { return gmdate($f, $this->t); } }
class WC_Order {
    public function __construct(private array $d) {}
    public function get_id() { return 12; }
    public function get_order_number() { return $this->d['number'] ?? '530412'; }
    public function get_edit_order_url() { return 'http://shop.invalid/wp-admin/admin.php?page=wc-orders&action=edit&id=12'; }
    public function get_status() { return $this->d['status'] ?? 'processing'; }
    public function get_meta($k, $single = true) { return $this->d['meta'][$k] ?? ''; }
    public function get_billing_first_name() { return $this->d['first'] ?? ''; }
    public function get_billing_last_name() { return $this->d['last'] ?? ''; }
    public function get_customer_id() { return $this->d['customer'] ?? 0; }
    public function get_billing_company() { return $this->d['company'] ?? ''; }
    public function get_billing_city() { return $this->d['city'] ?? ''; }
    public function get_billing_state() { return $this->d['state'] ?? ''; }
    public function get_billing_country() { return 'EG'; }
    public function get_payment_method_title() { return $this->d['method'] ?? ''; }
    public function get_formatted_order_total() { return '<span class="amount">1,850.00</span>'; }
    public function get_items() { return array_map(fn ($i) => new Item($i[0], $i[1]), $this->d['items'] ?? []); }
    public function get_date_created() { return isset($this->d['age']) ? new WC_DateTime(time() - $this->d['age']) : null; }
}
require $argv[1] . '/src/Orders/StatusModel.php';
require $argv[1] . '/src/Admin/OrderListTidy.php';
require $argv[1] . '/src/Admin/OrderListColumns.php';
use MizzeySite\Admin\OrderListColumns;
use MizzeySite\Admin\OrderListTidy;
use MizzeySite\Orders\StatusModel;

$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    $GLOBALS['options'] = $case['options'] ?? [];
    $data = $case['order'] ?? [];
    // "ago" keys are seconds before now, so a limit can be tested on both sides.
    foreach ($data['ago'] ?? [] as $key => $seconds) { $data['meta'][$key] = (string) (time() - $seconds); }
    $order = new WC_Order($data);
    switch ($case['do']) {
        case 'register': $GLOBALS['hooks'] = []; OrderListColumns::register(); $out[] = $GLOBALS['hooks']; break;
        case 'columns': $got = OrderListColumns::columns($case['given']); $out[] = [array_keys($got), $got]; break;
        case 'hidden': $out[] = OrderListTidy::hidden($case['given'], new WP_Screen('woocommerce_page_wc-orders')); break;
        case 'visits':
            $GLOBALS['meta'] = []; $GLOBALS['saved'] = $case['saved']; $steps = [];
            OrderListColumns::keepChoice(); $steps[] = $GLOBALS['saved'];
            if (array_key_exists('then', $case)) { $GLOBALS['saved'] = $case['then']; OrderListColumns::keepChoice(); $steps[] = $GLOBALS['saved']; }
            $out[] = $steps; break;
        case 'primary': $out[] = OrderListColumns::primary('order_number', $case['screen']); break;
        case 'sortable': $out[] = OrderListColumns::sortable($case['given']); break;
        case 'views': $_REQUEST['status'] = $case['current'] ?? ''; $got = OrderListColumns::views($case['given']); $out[] = [array_keys($got), $got]; break;
        case 'since': $out[] = ($t = StatusModel::inStatusSince($order)) === null ? null : time() - $t; break;
        case 'waiting': $out[] = OrderListColumns::waitingDays($order); break;
        case 'failed': $out[] = OrderListColumns::syncFailed($order); break;
        case 'returned': $out[] = OrderListColumns::parcelReturned($order); break;
        case 'rows': $out[] = OrderListColumns::rowClasses(['order-12'], $order); break;
        case 'accounts':
            $GLOBALS['table']->items = array_map(fn ($d) => new WC_Order($d), $case['orders']); $GLOBALS['known'] = $GLOBALS['reads'] = [];
            ob_start(); foreach ($GLOBALS['table']->items as $one) { OrderListColumns::cell('mizzey_order', $one); } $html = ob_get_clean();
            $out[] = [$html, $GLOBALS['reads']]; $GLOBALS['table']->items = []; break;
        case 'cell': ob_start(); OrderListColumns::cell($case['column'], $order); $out[] = ob_get_clean(); break;
    }
}
echo json_encode($out);
}
"""

OURS = ["mizzey_order", "mizzey_placed", "mizzey_items", "mizzey_total", "mizzey_status"]
COURIER = ["bosta_tracking_number", "bosta_status", "bosta_sync_status"]
WOO = ["order_number", "order_date", "order_status", "order_total"]
WC_DEFAULT = ["billing_address", "shipping_address", "wc_actions"]
EARLIER = WC_DEFAULT + ["bosta_delivery_date", "bosta_customer_info", "origin"]
SINCE = "_mizzey_status_since"
QUEUES = ["all", "wc-on-hold", "wc-processing", "wc-preparing", "wc-shipped", "wc-out-for-delivery",
          "wc-delivery-failed", "wc-cod-collected"]
REST = ["wc-completed", "wc-pending", "wc-failed", "wc-cancelled", "wc-refunded",
        "wc-checkout-draft", "draft", "trash"]

# The columns as they are after the courier's callback: it takes three of WooCommerce's out and puts them back last.
GIVEN = {"cb": "<input>", "order_number": "Order", "billing_address": "Billing", "shipping_address": "Ship to",
         "wc_actions": "Actions", "order_date": "Date", "order_status": "Status",
         "bosta_tracking_number": "Bosta Tracking Number", "bosta_status": "Bosta Status",
         "bosta_sync_status": "Bosta Sync Status", "bosta_delivery_date": "Delivered at",
         "bosta_customer_info": "Customer Info", "order_total": "Total", "someone_else": "Other", "origin": "Origin"}


def run(cases: list[dict]) -> list:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SITE)], input=json.dumps(cases), capture_output=True, text=True,
                          encoding="utf-8", timeout=60, check=False)
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


def cell(column: str, **order) -> str:
    return run([{"do": "cell", "column": column, "order": order}])[0]


def view(slug: str, name: str, count: int, current: bool = False) -> str:
    """A link as WooCommerce's list prints it."""
    mark = 'class="current"' if current else ""
    return (f"<a href='http://shop.invalid/wp-admin/admin.php?page=wc-orders&#038;status={slug}' {mark}>{name} "
            f"<span class='count'>({count:,})</span></a>")


class Columns(unittest.TestCase):
    def test_oi3_columns_in_picture_13s_order_after_the_couriers_callback(self) -> None:
        keys, _ = run([{"do": "columns", "given": GIVEN}])[0]
        self.assertEqual(keys[:10], ["cb", *OURS, *COURIER, "mizzey_next"])
        self.assertEqual(sorted(keys[10:]), sorted([*WOO, *EARLIER, "someone_else"]), "nothing is taken away")

    def test_oi3_the_couriers_headings_are_shortened_and_its_keys_kept(self) -> None:
        _, got = run([{"do": "columns", "given": GIVEN}])[0]
        self.assertEqual([got[k] for k in COURIER], ["Tracking", "Bosta", "Sync"])
        self.assertEqual([got[k] for k in [*OURS, "mizzey_next"]],
                         ["Order", "Placed", "Items", "Total", "Status", "Next step"])

    def test_oi3_without_the_courier_its_columns_are_not_invented(self) -> None:
        keys, _ = run([{"do": "columns", "given": {k: v for k, v in GIVEN.items() if not k.startswith("bosta")}}])[0]
        self.assertEqual(keys[:7], ["cb", *OURS, "mizzey_next"])

    def test_oi3_two_columns_never_carry_the_same_heading(self) -> None:
        _, got = run([{"do": "columns", "given": GIVEN}])[0]
        self.assertEqual(len(set(got.values())), len(got), "Screen Options lists every heading, so each must differ")

    def test_oi3_a_new_person_starts_with_woocommerces_four_and_the_earlier_five_hidden(self) -> None:
        self.assertEqual(sorted(run([{"do": "hidden", "given": WC_DEFAULT}])[0]), sorted([*EARLIER, *WOO]))

    def test_oi3_a_saved_choice_gets_woocommerces_four_once_and_is_then_respected(self) -> None:
        first, second = run([{"do": "visits", "saved": ["bosta_status"], "then": ["bosta_status", "order_date"]}])[0]
        self.assertEqual(first, ["bosta_status", *WOO])
        self.assertEqual(second, ["bosta_status", "order_date"], "a column brought back stays")

    def test_oi3_a_person_without_a_saved_choice_is_never_written_one(self) -> None:
        first, second = run([{"do": "visits", "saved": False, "then": ["wc_actions"]}])[0]
        self.assertIs(first, False)
        self.assertEqual(second, ["wc_actions"], "the first choice made after the release is complete already")

    def test_oi3_the_order_column_is_the_primary_one_on_this_screen_only(self) -> None:
        self.assertEqual(run([{"do": "primary", "screen": SCREEN}, {"do": "primary", "screen": "edit-post"}]),
                         ["mizzey_order", "order_number"])

    def test_oi3_order_placed_and_total_sort_by_woocommerces_own_fields(self) -> None:
        got = run([{"do": "sortable", "given": {"order_number": "ID", "order_date": "date", "order_total": "order_total"}}])[0]
        self.assertEqual(got, {"order_number": "ID", "order_date": "date", "order_total": "order_total",
                               "mizzey_order": "ID", "mizzey_placed": "date", "mizzey_total": "order_total"})

    def test_ac2_hooked_after_the_courier_and_taking_nothing_away(self) -> None:
        hooks = run([{"do": "register"}])[0]
        for hook in (["manage_" + SCREEN + "_columns", "columns", 20, 1],
                     ["manage_" + SCREEN + "_custom_column", "cell", 20, 2],
                     ["list_table_primary_column", "primary", 10, 2],
                     ["woocommerce_shop_order_list_table_sortable_columns", "sortable", 10, 1],
                     ["woocommerce_shop_order_list_table_order_css_classes", "rowClasses", 10, 2],
                     ["views_" + SCREEN, "views", 20, 1],
                     ["load-" + SCREEN, "keepChoice", 10, 1]):
            self.assertIn(hook, hooks)
        source = (SITE / "src/Admin/OrderListColumns.php").read_text(encoding="utf-8")
        self.assertNotRegex(source, r"remove_(all_)?(action|filter)")

    def test_oi3_no_column_asks_the_database(self) -> None:
        source = (SITE / "src/Admin/OrderListColumns.php").read_text(encoding="utf-8")
        self.assertNotRegex(source, r"\$wpdb|wc_get_order\(|wc_get_orders|wc_get_product|get_product\(|get_userdata|get_post_meta|get_user\(")


class Cells(unittest.TestCase):
    def test_oi3_order_the_number_and_the_name_are_one_link_with_the_city_under_it(self) -> None:
        got = cell("mizzey_order", first="Mona", last="Adel", city="Nasr City", state="EGC")
        link = re.search(r"<a [^>]*class=\"order-view[^>]*>(.*?)</a>", got, re.S)
        self.assertIsNotNone(link)
        self.assertEqual(re.sub(r"\s+", " ", re.sub("<[^>]+>", "", link.group(1))).strip(), "#530412 Mona Adel")
        self.assertIn("Nasr City, Cairo", got[link.end():])

    def test_oi3_order_a_company_stands_in_for_a_name_and_a_city_is_not_said_twice(self) -> None:
        got = cell("mizzey_order", company="Example Stores", city="Cairo", state="EGC")
        self.assertIn("Example Stores", got)
        self.assertNotIn("Cairo, Cairo", got)

    def test_oi3_order_keeps_woocommerces_preview_and_says_whose_it_is(self) -> None:
        got = cell("mizzey_order", first="Mona")
        link = re.search(r"<a ([^>]*order-preview[^>]*)>(.*?)</a>", got)
        self.assertIsNotNone(link, "the preview's script binds a.order-preview")
        for wanted in ('href="#"', 'class="order-preview"', 'data-order-id="12"', 'title="Preview"'):
            self.assertIn(wanted, link.group(1))
        self.assertEqual(re.sub("<[^>]+>", "", link.group(2)), "Preview #530412")
        self.assertLess(got.index("order-preview"), got.index("order-view"), "in WooCommerce's place, before the order")

    def test_oi3_order_without_a_billing_name_shows_the_accounts(self) -> None:
        orders = [{"customer": 3}, {"customer": 4}, {"first": "Mona", "customer": 5}, {"customer": 0}, {"customer": 3},
                  {"company": "Example Stores", "customer": 6}]
        got, reads = run([{"do": "accounts", "orders": orders}])[0]
        self.assertEqual(re.findall(r'mizzey-name">([^<]*)<', got), ["Account 3", "Account 4", "Mona", "Account 3", "Example Stores"])
        self.assertEqual(len(reads), 1, "the accounts of a page are read together, not one for a row (FR-013)")
        self.assertEqual(run([{"do": "accounts", "orders": [{"first": "Mona", "customer": 5}]}])[0][1], [])
        self.assertNotIn("mizzey-name", run([{"do": "accounts", "orders": [{"customer": 9}]}])[0][0])

    def test_oi3_oi6_the_order_cell_carries_the_status_and_the_marks_for_a_phone(self) -> None:
        def phone(**order) -> str:
            return cell("mizzey_order", **order).partition('<span class="mizzey-phone">')[2]
        self.assertIn("order-status status-processing", phone(city="Tanta"))
        self.assertIn("order-status status-processing", phone())
        self.assertNotIn("mizzey-mark", phone())
        self.assertIn("Waiting 3 days", phone(status="on-hold", ago={SINCE: 3 * DAY + 60}))
        self.assertIn("Parcel returned", phone(status="delivery-failed", meta={"_mizzey_carrier_code_applied": "bosta:46"}))
        self.assertIn("Sync failed", phone(meta={"bosta_sync_status": "failed"}))

    def test_oi3_order_without_a_city_shows_the_quiet_dash(self) -> None:
        got = cell("mizzey_order", first="Mona", state="EGC")
        self.assertRegex(got, r'<span aria-hidden="true">&#8211;</span>')
        self.assertIn("No city", got)

    def test_oi3_order_in_the_trash_is_not_a_link(self) -> None:
        self.assertNotIn("<a ", cell("mizzey_order", first="Mona", status="trash"))

    def test_oi3_placed_reads_as_woocommerce_prints_it(self) -> None:
        self.assertIn("3 hours ago", cell("mizzey_placed", age=3 * 3600 + 5))
        self.assertRegex(cell("mizzey_placed", age=40 * DAY), r'<time datetime="[^"]+" title="[^"]+">[A-Z][a-z]{2} \d+, \d{4}</time>')
        self.assertIn("&#8211;", cell("mizzey_placed"))

    def test_oi3_items_counts_the_lines_and_keeps_the_full_list(self) -> None:
        got = cell("mizzey_items", items=[["Desk lamp, black", 2], ["Steel kettle", 1]])
        self.assertIn("2 items", got)
        self.assertRegex(got, r'tabindex="0"')
        self.assertIn("Desk lamp, black &times; 2", got)
        self.assertIn("Steel kettle", got)
        self.assertIn("1 item<", cell("mizzey_items", items=[["Steel kettle", 1]]))

    def test_oi3_items_none_is_a_quiet_dash(self) -> None:
        got = cell("mizzey_items")
        self.assertIn("&#8211;", got)
        self.assertNotIn("tabindex", got)

    def test_oi3_total_carries_the_payment_method(self) -> None:
        got = cell("mizzey_total", method="Cash on delivery")
        self.assertIn("1,850.00", got)
        self.assertIn("Cash on delivery", got)

    def test_oi3_status_short_on_the_pill_and_full_for_a_pointer_and_a_screen_reader(self) -> None:
        got = cell("mizzey_status", status="delivery-failed")
        self.assertIn('title="Delivery Failed / Returned to Origin"', got)
        self.assertRegex(got, r'aria-hidden="true">Delivery failed<')
        self.assertRegex(got, r'class="screen-reader-text">Delivery Failed / Returned to Origin<')
        self.assertIn("order-status status-delivery-failed", got)
        self.assertEqual(cell("mizzey_status", status="preparing").count("Preparing"), 2, "the title and the pill")

    def test_oi3_status_trash_and_draft_read_as_registered(self) -> None:
        for status, label in (("trash", "Trash"), ("draft", "Draft"), ("auto-draft", "Auto-draft")):
            got = cell("mizzey_status", status=status)
            self.assertIn(f'title="{label}"', got)
            self.assertIn(f"<span>{label}</span>", got)

    def test_oi3_a_tap_on_the_items_opens_their_list_and_not_the_order(self) -> None:
        # WooCommerce's row script leaves alone a press inside .no-link.
        self.assertRegex(cell("mizzey_items", items=[["Steel kettle", 1]]), r'<span class="mizzey-items no-link" tabindex="0">')

    def test_ac3_the_next_step_cell_is_a_link_that_opens_the_order(self) -> None:
        got = cell("mizzey_next")
        self.assertRegex(got, r'<a [^>]*href="http://shop\.invalid/wp-admin/admin\.php\?page=wc-orders&amp;action=edit&amp;id=12"')
        self.assertIn("530412", got, "the link says which order")
        self.assertIn('data-order="12"', got)

    def test_oi3_every_value_is_escaped(self) -> None:
        bad = '<img src=x onerror="a">'
        for column in ("mizzey_order", "mizzey_items", "mizzey_total", "mizzey_next"):
            got = cell(column, number=bad, first=bad, last=bad, city=bad, method=bad, items=[[bad, 1], [bad, 2]])
            self.assertNotIn("<img", got, column)

    def test_ac2_another_plugins_column_is_left_alone(self) -> None:
        for column in ("someone_else", "order_number"):
            self.assertEqual(cell(column), "")
        for column in ("bosta_tracking_number", "bosta_status", "bosta_delivery_date"):
            self.assertEqual(cell(column, meta={column: "7"}), "")

    def test_oi_1_a_courier_cell_with_nothing_in_it_has_the_quiet_dash(self) -> None:
        for column in ("bosta_tracking_number", "bosta_status", "bosta_delivery_date"):
            for empty in ({}, {column: ""}):
                self.assertIn('<span class="mizzey-none">', cell(column, meta=empty))
                self.assertIn("Nothing from the courier yet", cell(column, meta=empty))


class Queues(unittest.TestCase):
    def given(self) -> dict:
        return {"all": view("all", "All", 1240), "wc-pending": view("wc-pending", "Pending Payment", 3),
                "wc-processing": view("wc-processing", "Confirmed", 12, True),
                "wc-completed": view("wc-completed", "Delivered", 900),
                "wc-delivery-failed": view("wc-delivery-failed", "Delivery Failed / Returned to Origin", 2),
                "wc-cancelled": view("wc-cancelled", "Cancelled", 1), "wc-failed": view("wc-failed", "Payment Failed", 1),
                "wc-refunded": view("wc-refunded", "Refunded", 1), "wc-checkout-draft": view("wc-checkout-draft", "Draft", 1), "trash": view("trash", "Trash", 1),
                "draft": view("draft", "Draft", 1), "wc-other": view("wc-other", "Other", 1)}

    def test_oi3_queues_first_then_the_rest(self) -> None:
        keys, _ = run([{"do": "views", "given": self.given()}])[0]
        self.assertEqual(keys, [*QUEUES, *REST, "wc-other"])

    def test_oi3_a_queue_with_no_order_is_printed_with_0(self) -> None:
        _, got = run([{"do": "views", "given": self.given(), "current": "wc-shipped"}])[0]
        self.assertIn("page=wc-orders&amp;status=wc-on-hold", got["wc-on-hold"])
        text = re.sub("<[^>]+>", "", got["wc-on-hold"])
        self.assertEqual(text, "On hold (0)")
        self.assertIn('class="current"', got["wc-shipped"])
        self.assertIn('aria-current="page"', got["wc-shipped"])
        self.assertNotIn("current", got["wc-on-hold"])

    def test_oi3_woocommerces_own_counts_and_addresses_are_kept(self) -> None:
        _, got = run([{"do": "views", "given": self.given()}])[0]
        self.assertEqual(re.sub("<[^>]+>", "", got["all"]), "All (1,240)")
        self.assertEqual(re.sub("<[^>]+>", "", got["wc-processing"]), "Confirmed (12)")
        self.assertIn("status=wc-processing'", got["wc-processing"])
        self.assertIn('class="current"', got["wc-processing"])

    def test_oi3_short_names_with_the_full_name_as_title_and_for_a_screen_reader(self) -> None:
        _, got = run([{"do": "views", "given": self.given()}])[0]
        for key, short, full in (("wc-delivery-failed", "Delivery failed", "Delivery Failed / Returned to Origin"),
                                 ("wc-out-for-delivery", "Out for delivery", "Out for Delivery"),
                                 ("wc-cod-collected", "Cash to receive", "COD Collected, Awaiting Remittance")):
            self.assertIn(f'title="{full}"', got[key])
            self.assertIn(f'aria-hidden="true">{short}<', got[key])
            self.assertIn(f'class="screen-reader-text">{full}<', got[key])

    def test_oi3_a_list_woocommerce_gave_no_link_to_is_left_alone(self) -> None:
        self.assertEqual(run([{"do": "views", "given": {}}])[0][0], [])


class Marks(unittest.TestCase):
    def test_oi6_time_in_a_status_from_the_new_meta_then_the_first_entry_then_none(self) -> None:
        first = "_mizzey_status_entered_preparing"
        new, old, none = run([
            {"do": "since", "order": {"status": "preparing", "ago": {SINCE: 100, first: 9000}}},
            {"do": "since", "order": {"status": "preparing", "ago": {first: 9000}}},
            {"do": "since", "order": {"status": "preparing"}}])
        self.assertAlmostEqual(new, 100, delta=2)
        self.assertAlmostEqual(old, 9000, delta=2)
        self.assertIsNone(none)

    def test_oi6_waiting_only_past_the_limit(self) -> None:
        def days(ago: int, **options):
            return run([{"do": "waiting", "options": options, "order": {"status": "on-hold", "ago": {SINCE: ago}}}])[0]
        self.assertIsNone(days(2 * DAY - 60))
        self.assertEqual(days(2 * DAY + 60), 2)
        self.assertEqual(days(3 * DAY + 60), 3)
        self.assertIsNone(days(4 * DAY, mizzey_order_waiting_days="5"))
        self.assertEqual(days(6 * DAY, mizzey_order_waiting_days="5"), 6)
        for wrong in ("0", "31", "many", "", 0, -1, 2.5, None, False, [], ["5"], {"days": 5}):
            self.assertEqual(days(2 * DAY + 60, mizzey_order_waiting_days=wrong), 2, "a wrong number is the default")

    def test_oi6_waiting_counts_the_three_statuses_the_store_works_on(self) -> None:
        statuses = ["on-hold", "processing", "preparing", "shipped", "out-for-delivery", "cod-collected", "pending",
                    "completed", "delivery-failed", "cancelled", "refunded", "failed"]
        got = run([{"do": "waiting", "order": {"status": s, "ago": {SINCE: 9 * DAY}}} for s in statuses])
        self.assertEqual(got, [9, 9, 9] + [None] * 9)

    def test_oi6_waiting_has_a_sign_words_and_an_edge(self) -> None:
        order = {"status": "on-hold", "age": 3 * DAY, "ago": {SINCE: 3 * DAY + 60}}
        got = cell("mizzey_placed", **order)
        self.assertIn("Waiting 3 days", got)
        self.assertRegex(got, r'dashicons-clock" aria-hidden="true"')
        self.assertEqual(run([{"do": "rows", "order": order}])[0], ["order-12", "mizzey-waiting"])

    def test_oi6_sync_failed_only_as_the_couriers_own_rule(self) -> None:
        cases = [{"bosta_sync_status": "failed"}, {"bosta_sync_status": "failed", "bosta_tracking_number": "77"},
                 {"bosta_sync_status": "processing"}, {}]
        self.assertEqual(run([{"do": "failed", "order": {"meta": m}} for m in cases]), [True, False, False, False])
        failed = cell("bosta_sync_status", meta=cases[0])
        self.assertIn("Sync failed", failed)
        self.assertIn("screen-reader-text", failed)
        for meta in cases[1:]:
            self.assertEqual(cell("bosta_sync_status", meta=meta), "")

    def test_oi6_parcel_returned_only_on_the_couriers_word(self) -> None:
        key = "_mizzey_carrier_code_applied"
        def returned(status: str, code: str) -> bool:
            return run([{"do": "returned", "order": {"status": status, "meta": {key: code}}}])[0]
        self.assertTrue(returned("delivery-failed", "bosta:46"))
        self.assertFalse(returned("delivery-failed", "bosta:47"))
        self.assertFalse(returned("delivery-failed", "bosta:46|review|returned"))
        self.assertFalse(returned("delivery-failed", ""))
        self.assertFalse(returned("completed", "bosta:46"))

    def test_oi6_every_delivery_failed_row_has_the_sign_and_the_edge(self) -> None:
        plain = {"status": "delivery-failed", "age": DAY}
        back = {**plain, "meta": {"_mizzey_carrier_code_applied": "bosta:46"}}
        for order in (plain, back):
            self.assertIn("mizzey-returned", run([{"do": "rows", "order": order}])[0])
            self.assertRegex(cell("mizzey_status", **order), r'dashicons-warning" aria-hidden="true"')
        self.assertNotIn("Parcel returned", cell("mizzey_placed", **plain))
        self.assertIn("Parcel returned", cell("mizzey_placed", **back))


class Sheet(unittest.TestCase):
    def test_oi3_the_status_and_the_marks_are_drawn_in_one_place_at_a_time(self) -> None:
        css = re.sub(r"/\*.*?\*/", "", SHEET.read_text(encoding="utf-8"), flags=re.S)
        wide, phone = css[:css.index("@media")], css[css.rindex("@media (max-width: 782px)"):]
        self.assertRegex(wide, r"\.mizzey-phone \{ display: none; \}")
        self.assertRegex(phone, r"\.mizzey-phone \{ display: flex;")
        for other in ("td.column-mizzey_status", ".column-mizzey_placed .mizzey-mark", ".column-bosta_sync_status > .screen-reader-text"):
            self.assertRegex(phone, re.escape(other) + r"[^{}]*\{ display: none")

    def test_fr003_structure_only_for_everyone_and_no_look_scheme_needed(self) -> None:
        css = re.sub(r"/\*.*?\*/", "", SHEET.read_text(encoding="utf-8"), flags=re.S)
        self.assertNotIn("admin-color-mizzey", css)
        self.assertNotRegex(css, r"(?<![-\w])(left|right|margin-left|margin-right|padding-left|padding-right|border-left|border-right|text-align:\s*(left|right))\s*:")
        for name in re.findall(r"var\((--mz-[\w-]+)\s*\)", css):
            self.fail(f"{name} has no value for a person on another scheme")

    def test_fr011_the_plugin_loads_and_registers_the_class(self) -> None:
        main = (SITE / "mizzey-site.php").read_text(encoding="utf-8")
        self.assertIn("require_once __DIR__ . '/src/Admin/OrderListColumns.php';", main)
        self.assertIn("MizzeySite\\Admin\\OrderListColumns::register();", main)

    def test_fr015_the_guard_writes_the_time_in_the_same_save(self) -> None:
        for start, to in (("processing", "preparing"), ("on-hold", "processing"), ("preparing", "shipped")):
            self.assertIn(SINCE, self.guarded(start, to), f"{start} to {to}")

    def test_fr015_a_refused_or_out_of_date_change_leaves_the_time_alone(self) -> None:
        self.assertEqual(self.guarded("completed", "preparing"), [], "not an allowed move")
        self.assertEqual(self.guarded("processing", "preparing", stored="shipped"), [], "the order changed since it was loaded")

    def test_fr015_the_trash_and_back_do_not_restart_the_wait(self) -> None:
        self.assertNotIn(SINCE, self.guarded("trash", "preparing"))
        self.assertNotIn(SINCE, self.guarded("processing", "trash", stored="processing"))

    def guarded(self, start: str, to: str, stored: str | None = None) -> list:
        """The meta the guard writes when a change is saved."""
        case = {"do": "before_save", "order": guard.order(start), "to": to, "manual": False, "caps": [], "stored": stored or start}
        return guard.run([case])[0]


if __name__ == "__main__":
    unittest.main()
