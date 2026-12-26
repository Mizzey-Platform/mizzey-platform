"""A tidier orders list (specs/084-orders-admin-tidy, slice 2; ADM-159).

`MizzeySite\\Admin\\OrderListTidy` hides the courier's Customer Info and Delivered at columns by default on the
orders list (FR-009), through WordPress's `default_hidden_columns`, so a member of staff who has saved a choice in
Screen Options keeps it. Our admin sheet (`assets/admin-plugin-styles.css`, printed by `PluginAdminStyles`) lets the
list's own filters wrap as they need, and puts the courier's buttons and filters together on a line of their own below
them with the pagination at its end, all in the page's order so the keyboard follows what is seen (FR-010, SC-003). The courier's own tablenav callback stays hooked (FR-010), and our
filters stay on the list (FR-012). The pagination box and the status tabs are set right by removing Paymob, whose
admin sheet restyles them on the order screens (FR-011, FR-014, slice 3), so this sheet adds no rule for them. The
class is run here by the PHP command line with the two WordPress functions it calls stubbed. Each test is named after
the criterion it proves.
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
SHEET = SITE / "assets" / "admin-plugin-styles.css"

RUN = r"""
namespace {
define('ABSPATH', __DIR__);
$GLOBALS['hooks'] = [];
function add_action($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority, $args]; }
function add_filter($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority, $args]; }
class WP_Screen { public $id; public function __construct($id) { $this->id = $id; } }
class WC_Order { public function __construct(private string $s) {} public function get_status() { return $this->s; } }
function wc_get_order_status_name($s) { return ['delivery-failed' => 'Delivery Failed / Returned to Origin', 'processing' => 'Processing'][$s] ?? $s; }
require $argv[1] . '/src/Admin/OrderListTidy.php';
use MizzeySite\Admin\OrderListTidy;

$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    switch ($case['do']) {
        case 'register':
            OrderListTidy::register();
            $out[] = $GLOBALS['hooks'];
            break;
        case 'labels':
            $out[] = OrderListTidy::labels($case['labels'], $case['status'] === null ? null : new WC_Order($case['status']));
            break;
        case 'hidden':
            $screen = $case['screen'] === null ? null : new WP_Screen($case['screen']);
            $out[] = OrderListTidy::hidden($case['hidden'], $screen);
            break;
    }
}
echo json_encode($out);
}
"""

WC_DEFAULT = ["billing_address", "shipping_address", "wc_actions"]


def run(cases: list[dict]) -> list:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SITE)], input=json.dumps(cases), capture_output=True, text=True,
                          timeout=60, check=False)
    if done.returncode != 0:
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


def sheet() -> str:
    return re.sub(r"\s+", " ", re.sub(r"/\*.*?\*/", "", SHEET.read_text(encoding="utf-8"), flags=re.S))


def rule(selector_part: str) -> str:
    """The declarations of every rule whose selector holds `selector_part`, joined."""
    found = [body for sel, body in re.findall(r"([^{}]+)\{([^{}]*)\}", sheet()) if selector_part in sel]
    return " ".join(found)


def exact(selector: str) -> str:
    """The declarations of the rules whose whole selector is `selector`."""
    return " ".join(body for sel, body in re.findall(r"([^{}]+)\{([^{}]*)\}", sheet()) if sel.strip() == selector)


class HiddenColumns(unittest.TestCase):
    def test_ac8_customer_info_and_delivered_at_hidden_by_default_on_the_orders_list(self) -> None:
        got = run([{"do": "hidden", "hidden": WC_DEFAULT, "screen": "woocommerce_page_wc-orders"}])[0]
        self.assertEqual(got[:3], WC_DEFAULT, "WooCommerce's own hidden columns stay hidden")
        self.assertIn("bosta_customer_info", got)
        self.assertIn("bosta_delivery_date", got)
        for shown in ("bosta_tracking_number", "bosta_status", "bosta_sync_status"):
            self.assertNotIn(shown, got)

    def test_ac8_no_column_is_listed_twice(self) -> None:
        got = run([{"do": "hidden", "hidden": WC_DEFAULT + ["bosta_delivery_date"],
                    "screen": "woocommerce_page_wc-orders"}])[0]
        self.assertEqual(got, WC_DEFAULT + ["bosta_delivery_date", "bosta_customer_info", "origin",
                                             # Replaced by our own columns (specs/094, FR-011).
                                             "order_number", "order_date", "order_status", "order_total"])

    def test_fr009_other_screens_left_alone(self) -> None:
        cases = [{"do": "hidden", "hidden": ["a"], "screen": s}
                 for s in ("edit-product", "edit-shop_order", "dashboard", "woocommerce_page_wc-settings")]
        cases.append({"do": "hidden", "hidden": ["a"], "screen": None})
        for got in run(cases):
            self.assertEqual(got, ["a"])

    def test_fr009_hooked_on_default_hidden_columns_after_woocommerce(self) -> None:
        hooks = run([{"do": "register"}])[0]
        self.assertIn(["default_hidden_columns", "hidden", 20, 2], hooks)

    def test_fr009_cut_status_marks_carry_the_full_status_name(self) -> None:
        own = {"processing": "Payment has been received."}
        cut, kept, odd = run([{"do": "labels", "labels": own, "status": "delivery-failed"},
                              {"do": "labels", "labels": own, "status": "processing"},
                              {"do": "labels", "labels": own, "status": None}])
        self.assertEqual(cut["delivery-failed"], "Delivery Failed / Returned to Origin")
        self.assertEqual(cut["processing"], own["processing"])
        self.assertEqual(kept["processing"], "Processing: Payment has been received.", "a cut name is in the tip before WooCommerce's own words")
        self.assertEqual(odd, own)

    def test_fr009_status_names_hooked_on_woocommerces_own_status_tip(self) -> None:
        hooks = run([{"do": "register"}])[0]
        self.assertIn(["woocommerce_get_order_status_labels", "labels", 10, 2], hooks)

    def test_fr009_plugin_loads_and_registers_the_class(self) -> None:
        main = (SITE / "mizzey-site.php").read_text(encoding="utf-8")
        self.assertIn("require_once __DIR__ . '/src/Admin/OrderListTidy.php';", main)
        self.assertIn("MizzeySite\\Admin\\OrderListTidy::register();", main)


class CourierLeftovers(unittest.TestCase):
    """specs/087-orders-admin-fixes, slice 4: hidden by our sheet, never by editing the courier's plugin."""

    def test_ac10_send_all_orders_is_hidden_and_the_couriers_other_buttons_are_not(self) -> None:
        self.assertIn("display: none", exact(".wrap .tablenav #send-all-orders-btn"))
        hidden = [sel for sels, body in re.findall(r"([^{}]+)\{([^{}]*)\}", sheet()) if "display: none" in body for sel in sels.split(",")]
        for shown in ("bosta_custom_button", "orders-button", "danger-button", "bulkactions", "button"):
            self.assertEqual([], [sel for sel in hidden if re.search(rf"[ .]{shown}$", sel.strip())], shown)

    def test_ac10_the_empty_box_and_its_screen_options_tick_are_hidden(self) -> None:
        self.assertIn("display: none", exact('#wporg_box_id, label[for="wporg_box_id-hide"]'))

    def test_fr016_the_box_is_hidden_not_removed_so_its_warning_still_runs(self) -> None:
        for path in (SITE / "src").rglob("*.php"):
            self.assertNotIn("wporg_box_id", path.read_text(encoding="utf-8"), path.name)


class CourierRow(unittest.TestCase):
    ROW = ".wrap .tablenav.top:has(.bosta_custom_buttons_div)"

    def test_fr010_list_filters_and_courier_items_share_one_flex_bar(self) -> None:
        bar = exact(self.ROW)
        self.assertIn("display: flex", bar)
        self.assertIn("flex-wrap: wrap", bar)
        self.assertIn("display: contents", exact(self.ROW + " > .actions:not(.bulkactions)"))

    def test_sc003_pagination_ends_the_courier_line(self) -> None:
        body = exact(self.ROW + " > .tablenav-pages")
        self.assertIn("margin-inline-start: auto", body)
        self.assertIn("float: none", body)

    def test_sc003_courier_group_starts_its_own_line_after_the_list_filters(self) -> None:
        # The courier's buttons box is opened up so its ::before becomes an item of the bar: a full-width break.
        div = " .actions:not(.bulkactions) > .bosta_custom_buttons_div"
        self.assertIn("display: contents", exact(self.ROW + div))
        brk = exact(self.ROW + div + "::before")
        self.assertIn('content: ""', brk)
        self.assertIn("flex-basis: 100%", brk)

    def test_wcag_2_4_3_keyboard_order_follows_what_is_seen_no_flex_order(self) -> None:
        self.assertNotRegex(sheet(), r"(?<![-\w])order\s*:")
        self.assertEqual("", exact(self.ROW + "::after"))

    def test_fr010_bulk_actions_keep_core_float_and_spacing(self) -> None:
        for sel, _ in re.findall(r"([^{}]+)\{([^{}]*)\}", sheet()):
            for part in sel.split(","):
                if self.ROW in part and re.search(r"\.actions >", part):
                    self.assertIn(".actions:not(.bulkactions) >", part, part.strip())
        # Only the space after the bulk Apply goes, so it sits 16px from the first filter as on Products.
        self.assertEqual("padding-inline-end: 0;", exact(self.ROW + " > .bulkactions").strip())

    def test_fr010_customer_filter_and_courier_selects_carry_no_margin_of_their_own(self) -> None:
        self.assertIn("margin: 0", exact(self.ROW + " .actions:not(.bulkactions) .select2-container"))
        self.assertIn("margin: 0", exact(self.ROW + " .bosta-filter-select"))

    def test_fr010_unpaid_cash_checkbox_sits_on_the_row_and_keeps_wordpress_size_on_phones(self) -> None:
        self.assertIn("display: inline-flex", exact(".wrap .tablenav .mizzey-unremitted"))
        self.assertIn("gap: 4px", exact(".wrap .tablenav .mizzey-unremitted"))
        css = sheet()
        box = css.find('.wrap .tablenav .mizzey-unremitted input[type="checkbox"] {')
        self.assertGreater(box, css.find("@media screen and (min-width: 783px)"), "16px only on wide screens")
        self.assertIn("height: 16px", exact('.wrap .tablenav .mizzey-unremitted input[type="checkbox"]'))

    def test_fr010_courier_and_bulk_buttons_keep_wordpress_hover_and_keyboard_focus(self) -> None:
        for state in (":hover", ":focus-visible"):
            for sel in (".wp-core-ui .wrap .bulkactions .button", ".wrap .tablenav .bosta_custom_button.orders-button",
                        ".wrap .tablenav .bosta_custom_button.danger-button", ".wrap .tablenav .bosta-filter-button"):
                self.assertIn(sel + state, sheet(), sel + state)
        self.assertIn("box-shadow: 0 0 0 2px var(--wp-admin-theme-color, #3858e9)", rule(":focus-visible"))
        self.assertIn("outline: 2px solid transparent", rule(":focus-visible"))
        self.assertIn("background: rgba(var(--wp-admin-theme-color--rgb, 56, 88, 233), 0.04)", rule(":hover"))

    def test_fr010_phone_width_courier_and_bulk_controls_take_wordpress_phone_size(self) -> None:
        css = sheet()
        at = css.find("@media screen and (max-width: 782px)")
        self.assertGreaterEqual(at, 0)
        phone = css[at:]
        self.assertRegex(phone, r"\.bulkactions \.button,[^{]*\{[^}]*min-height: 40px;")
        self.assertRegex(phone, r"\.bosta-filter-select \{[^}]*inline-size: 100%;[^}]*min-height: 40px;")
        self.assertRegex(phone, r"\.bosta_custom_button \{[^}]*inline-size: 100%;")
        self.assertRegex(phone, r"\.bosta-filter-select \{[^}]*max-inline-size: none;")
        self.assertRegex(phone, r"\.mizzey-unremitted input\[type=\"checkbox\"\] \{[^}]*height: 25px;[^}]*width: 25px;")

    def test_fr011_title_and_table_header_take_wordpress_colours(self) -> None:
        self.assertIn("color: #1d2327", exact(".wrap .wp-heading-inline"))
        self.assertIn("color: #2c3338", rule(".wrap .widefat thead tr th"))
        self.assertNotIn("color: inherit", sheet())

    def test_fr010_courier_captions_hidden_but_read_by_screen_readers(self) -> None:
        body = rule(".bosta_custom_p")
        self.assertIn("clip-path: inset(50%)", body)
        self.assertIn("position: absolute", body)
        self.assertNotIn("display: none", body)

    def test_fr010_courier_row_only_on_wide_screens(self) -> None:
        css = sheet()
        at = css.find("@media screen and (min-width: 783px)")
        self.assertGreaterEqual(at, 0)
        self.assertGreater(css.find(":has(.bosta_custom_buttons_div)"), at)

    def test_fr010_sheet_uses_logical_properties_for_spacing(self) -> None:
        for physical in ("margin-left", "margin-right", "padding-left", "padding-right"):
            self.assertNotIn(physical, sheet())

    def test_fr010_courier_tablenav_callback_stays_hooked(self) -> None:
        for path in (SITE / "src").rglob("*.php"):
            text = path.read_text(encoding="utf-8")
            self.assertNotIn("bosta_add_extra_tablenav_components", text, path.name)

    def test_fr011_no_tab_rule_here_the_tabs_are_paymobs(self) -> None:
        self.assertEqual("", rule(".subsubsub"))

    def test_fr012_our_filters_stay_on_the_list(self) -> None:
        filters = (SITE / "src" / "Orders" / "OrderFilters.php").read_text(encoding="utf-8")
        cod = (SITE / "src" / "Shipping" / "CodReconciliation.php").read_text(encoding="utf-8")
        self.assertIn("add_action('woocommerce_order_list_table_restrict_manage_orders', [self::class, 'render'], 20, 2);",
                      filters)
        self.assertIn("add_action('woocommerce_order_list_table_restrict_manage_orders', [self::class, 'filter'], 30, 2);",
                      cod)


class PaymobGone(unittest.TestCase):
    """FR-014, D-12 (slice 3): Paymob goes by removing the plugin wherever its folder is still found."""

    DOC = ROOT / "docs" / "release-pipeline.md"

    def step(self) -> str:
        text = self.DOC.read_text(encoding="utf-8")
        at = text.find("## After a deploy: the old Paymob plugin")
        self.assertGreaterEqual(at, 0, "docs/release-pipeline.md has the Paymob step")
        end = text.find("\n## ", at + 1)
        return text[at:end if end > 0 else None]

    def test_fr014_release_pipeline_backs_up_then_deactivates_and_deletes_paymob(self) -> None:
        step = self.step()
        backup = step.find("staging.py backup")
        found = step.find("wp plugin is-installed paymob-for-woocommerce")
        off = step.find("wp plugin deactivate paymob-for-woocommerce")
        gone = step.find("wp plugin delete paymob-for-woocommerce")
        self.assertTrue(0 <= backup < found < off < gone, (backup, found, off, gone))
        self.assertIn("production", step.lower())

    def test_fr014_release_pipeline_checks_the_orders_list_loads_no_paymob_sheet(self) -> None:
        step = self.step()
        self.assertIn("paymob-admin-css", step)
        self.assertIn("paymob-for-woocommerce/assets/css/admin.css", step)
        self.assertIn("page=wc-orders", step)

    def test_d12_no_code_of_ours_filters_paymob(self) -> None:
        for path in list((SITE / "src").rglob("*.php")) + [SITE / "mizzey-site.php"]:
            self.assertNotIn("paymob", path.read_text(encoding="utf-8").lower(), path.name)


if __name__ == "__main__":
    unittest.main()
