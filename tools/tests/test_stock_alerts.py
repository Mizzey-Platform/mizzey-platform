"""The staff alerts on the store's own stock (specs/093, slice 4: AC-13, FR-024, FR-025).

The real StoreStockSource, StockAlerts and StockSourceAdmin run over the in-memory shop of test_stock_sheet. An alert is
kept as [hook, item, locks held, figure stored] at the moment it is raised. WooCommerce's own emails, switches,
recipient and languages, and the real product editor, are t199's.
"""

from __future__ import annotations

import json
import re
import subprocess
import tempfile
import unittest
from pathlib import Path

from tools.tests.test_stock_sheet import APPLY, PHP, SITE

LOW = "woocommerce_low_stock"
NONE = "woocommerce_no_stock"

# What the product editor's panel needs on top, and a log that is kept.
PANEL = r"""
class Log { public function __call(string $level, array $a): void { if (! empty($GLOBALS['log_fails'])) { throw new \Error('log'); } $GLOBALS['logged'][] = [$level, $a[0]]; } }
function wc_get_logger(): Log { return new Log(); }
class WP_Post { public function __construct(public int $ID) {} }
function esc_attr($s): string { return htmlspecialchars((string) $s); }
function esc_html($s): string { return htmlspecialchars((string) $s); }
function esc_html__($s, $d = ''): string { return htmlspecialchars($s); }
function selected($a, $b, bool $echo = true): string { return $a === $b ? ' selected' : ''; }
function sanitize_key(string $s): string { return $s; }
function wp_unslash($v) { return $v; }
function wp_generate_uuid4(): string { return uniqid('', true); }
function get_current_user_id(): int { return 9; }
function current_user_can(string $cap, int $id = 0): bool { return empty($GLOBALS['refused']); }
function get_userdata(int $id) { return false; }
function get_date_from_gmt(string $at, string $format): string { return $at; }
function add_action(string $hook, callable $work, int $at = 10, int $args = 1): void { $GLOBALS['hooks'][$hook][] = $work; }
function add_filter(...$a): void {}
/** The product editor's own save: WooCommerce's fields are locked, so it sends no amount and no stock management. */
function editor(int $id, array $fields): string {
    $_POST = $fields;
    $product = wc_get_product($id);
    $manage = $product->get_manage_stock();
    $product->set_manage_stock(false);
    $product->set_low_stock_amount('');
    $GLOBALS['hooks']['woocommerce_before_product_object_save'][] = $keep = static function ($p) use ($manage): void { $p->set_manage_stock($manage === true); };
    $product->save();
    array_pop($GLOBALS['hooks']['woocommerce_before_product_object_save']);
    \MizzeySite\Stock\StockSourceAdmin::saveProduct($id);
    return meta($id, '_low_stock_amount');
}
function shown(int $id): string { ob_start(); $GLOBALS['product_object'] = wc_get_product($id); \MizzeySite\Stock\StockSourceAdmin::productPanel(); return (string) ob_get_clean(); }
function shownVariation(int $id): string { ob_start(); \MizzeySite\Stock\StockSourceAdmin::variationPanel(0, [], new WP_Post($id)); return (string) ob_get_clean(); }
function raised(): array { return $GLOBALS['raised']; }
function source(int $id, string $source): void { put($id, \MizzeySite\Stock\StockMode::ITEM_META, $source); }
"""


@unittest.skipUnless(PHP, "php is not on PATH")
class Shop(unittest.TestCase):
    def php(self, case: str) -> object:
        script = APPLY.replace("$site = $argv[1];", PANEL + "\n$site = $argv[1];", 1)
        script = script.replace("$out = run(", "require $site . '/src/Stock/StockSourceAdmin.php';\n$out = run(", 1)
        script = script.replace("__CASE__", case)
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "run.php"
            path.write_text(script, encoding="utf-8")
            done = subprocess.run([PHP, "-d", "display_errors=stderr", str(path), str(SITE)], capture_output=True, text=True, encoding="utf-8", timeout=60)
        self.assertEqual((done.stderr, done.returncode), ("", 0), done.stdout)
        return json.loads(done.stdout)


class AlertsOnOwnStock(Shop):
    def test_ac13_a_sale_down_to_the_low_amount_raises_one_low_alert_after_its_lock_is_let_go(self) -> None:
        got = self.php("shop([1 => 5]); sale(1, 2, 'order-1'); $above = raised(); sale(1, 1, 'order-2'); return [$above, raised()];")
        self.assertEqual(got, [[], [[LOW, 1, 0, 2]]])

    def test_ac13_no_alert_goes_while_an_order_still_holds_the_item(self) -> None:
        got = self.php("""shop([1 => 5]); $inside = null;
            StoreStockSource::exclusive(item(1), static function () use (&$inside) { sale(1, 3, 'order-1'); $inside = raised(); });
            $first = raised();
            try { StoreStockSource::exclusive(item(1), static function () { sale(1, 2, 'order-2'); throw new \\RuntimeException('the order failed later'); }); } catch (\\RuntimeException $e) {}
            return [$inside, $first, raised()];""")
        self.assertEqual(got, [[], [[LOW, 1, 0, 2]], [[LOW, 1, 0, 2], [NONE, 1, 0, 0]]])

    def test_ac13_a_second_sale_below_the_amount_raises_none(self) -> None:
        got = self.php("shop([1 => 4]); sale(1, 2, 'order-1'); sale(1, 1, 'order-2'); return raised();")
        self.assertEqual(got, [[LOW, 1, 0, 2]])

    def test_ac13_two_orders_at_the_same_moment_raise_one_alert(self) -> None:
        # The second order is served while the first waits for the lock, so the first starts below the amount.
        got = self.php("shop([1 => 4]); later('lock mz_wp_stock_1', static fn () => sale(1, 2, 'order-2')); sale(1, 1, 'order-1'); return [raised(), figures()];")
        self.assertEqual(got, [[[LOW, 1, 0, 2]], [1]])

    def test_ac13_the_crossing_is_read_from_the_ledger_row_not_from_the_figure_afterwards(self) -> None:
        # Between the sale and its alert another order sells the rest: each crossing is still told once.
        got = self.php("""shop([1 => 4]);
            StoreStockSource::exclusive(item(1), static function () { sale(1, 2, 'order-1'); sale(1, 2, 'order-2'); });
            return raised();""")
        self.assertEqual([row[0] for row in got], [LOW, NONE])

    def test_ac13_the_same_key_again_raises_none(self) -> None:
        got = self.php("shop([1 => 3]); sale(1, 1, 'order-1'); sale(1, 1, 'order-1'); return [raised(), figures()];")
        self.assertEqual(got, [[[LOW, 1, 0, 2]], [2]])

    def test_ac13_to_nothing_raises_only_the_out_of_stock_alert(self) -> None:
        got = self.php("shop([1 => 5]); sale(1, 5, 'order-1'); return raised();")
        self.assertEqual(got, [[NONE, 1, 0, 0]])

    def test_ac13_the_stores_own_out_of_stock_amount_decides(self) -> None:
        got = self.php("""shop([1 => 5]); $GLOBALS['options']['woocommerce_notify_no_stock_amount'] = '1';
            sale(1, 4, 'order-1'); sale(1, 1, 'order-2'); return raised();""")
        self.assertEqual(got, [[NONE, 1, 0, 1]])

    def test_ac13_a_change_that_failed_raises_none(self) -> None:
        got = self.php("""shop([1 => 3]); later("SET state = 'done'", static fn () => throw new Crash('gone'));
            try { sale(1, 2, 'order-1'); } catch (\\Throwable $e) {} return [raised(), figures()];""")
        self.assertEqual(got, [[], [3]])

    def test_ac13_a_sale_cut_part_way_is_told_when_it_is_completed(self) -> None:
        got = self.php("""shop([1 => 3]);
            sql("INSERT INTO wp_mizzey_stock_moves (item_id, operation_key, delta, level_after, origin, state) VALUES (1, 'order-1', -1, 2, 'order', 'pending')");
            sale(1, 1, 'order-1'); return [raised(), figures()];""")
        self.assertEqual(got, [[[LOW, 1, 0, 2]], [2]])

    def test_ac13_a_sheet_a_staff_change_and_a_put_back_raise_none(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 1]); apply(sheet([1 => 0])); staff(2, 1, 'staff-1'); staff(2, 0, 'staff-2');
            putBack(3, 1, 2); sale(3, -1, 'order-1-release'); return [raised(), figures()];""")
        self.assertEqual(got, [[], [0, 0, 3]])

    def test_ac13_an_item_on_the_erp_source_raises_none(self) -> None:
        # A line reserved on the store's stock may still change it after the item was switched.
        got = self.php("shop([1 => 3]); source(1, 'erp'); sale(1, 3, 'order-1'); return [raised(), figures()];")
        self.assertEqual(got, [[], [0]])

    def test_ac13_the_items_own_amount_beats_the_stores(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 3]); put(1, '_low_stock_amount', '7'); put(3, '_low_stock_amount', '0');
            sale(1, 2, 'order-1'); sale(2, 2, 'order-2'); sale(3, 2, 'order-3'); return raised();""")
        self.assertEqual(got, [[LOW, 1, 0, 7]])

    def test_ac13_a_variation_reads_its_own_amount_else_its_products(self) -> None:
        got = self.php("""shop([1 => null, 2 => 9, 3 => 9]); put(1, '_low_stock_amount', '6'); put(3, '_low_stock_amount', '4');
            $GLOBALS['child_of'] = [2 => 1, 3 => 1]; sale(2, 3, 'order-1'); sale(3, 3, 'order-2'); return raised();""")
        self.assertEqual(got, [[LOW, 2, 0, 6]])

    def test_ac13_a_pooled_variation_follows_the_item_that_holds_the_stock(self) -> None:
        got = self.php("""shop([1 => 9, 2 => null]); sql("UPDATE wp_posts SET post_type = 'product_variation' WHERE ID = 2");
            $GLOBALS['parents'] = [2 => 1]; put(1, '_low_stock_amount', '6'); put(2, '_low_stock_amount', '8');
            (new StoreStockSource())->adjust(new StockItem(2, 'variation', 'S2'), -1, 'order-1');
            $above = raised(); (new StoreStockSource())->adjust(new StockItem(2, 'variation', 'S2'), -2, 'order-2'); return [$above, raised()];""")
        self.assertEqual(got, [[], [[LOW, 1, 0, 6]]])

    def test_ac13_an_error_in_a_listener_never_touches_the_sale_and_is_logged(self) -> None:
        got = self.php("""shop([1 => 3]); $GLOBALS['hooks']['woocommerce_low_stock'][] = static fn () => throw new \\Error('mail down');
            $left = (new StoreStockSource())->adjust(item(1), -1, 'order-1'); $GLOBALS['log_fails'] = true;
            $GLOBALS['hooks']['woocommerce_no_stock'][] = static fn () => throw new \\Error('mail down');
            $none = (new StoreStockSource())->adjust(item(1), -2, 'order-2');
            return [$left, $none, moves('order-'), $GLOBALS['logged']];""")
        self.assertEqual(got[:3], [2, 0, [["order-1", -1], ["order-2", -2]]])
        self.assertEqual([row[0] for row in got[3]], ["error"])
        self.assertIn("mail down", got[3][0][1])


class TheItemsOwnAmount(Shop):
    START = "MizzeySite\\Stock\\StockSourceAdmin::register(); "

    def test_fr025_the_field_shows_only_for_an_item_on_the_stores_own_stock(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); put(1, '_low_stock_amount', '4'); source(2, 'erp'); return [shown(1), shown(2)];""")
        self.assertIn("Low stock alert at", got[0])
        self.assertRegex(got[0], r'<input type="number" min="0" step="1" name="mizzey_low_stock_alert" value="4"')
        self.assertNotIn("mizzey_low_stock_alert", got[1])

    def test_fr025_it_says_what_blank_does(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); $GLOBALS['options']['woocommerce_notify_low_stock_amount'] = '3'; $own = shown(1);
            sql("UPDATE wp_posts SET post_type = 'product_variation' WHERE ID = 2"); $GLOBALS['child_of'] = [2 => 1];
            $store = shownVariation(2); put(1, '_low_stock_amount', '6'); return [$own, $store, shownVariation(2)];""")
        self.assertIn("Leave it blank to use the store's number, now 3.", got[0].replace("&#039;", "'"))
        self.assertIn("Leave it blank to use the product's number, or the store's, now 3.", got[1].replace("&#039;", "'"))
        self.assertIn("now 6.", got[2])
        self.assertIn('name="mizzey_low_stock_alert[0]"', got[2])

    def test_fr025_blank_or_a_whole_number_is_saved(self) -> None:
        got = self.php("shop([1 => 9]); " + self.START + """$got = [];
            foreach (['5', '0', ' 7 ', ''] as $typed) { $got[] = editor(1, ['mizzey_low_stock_alert' => $typed]); } return $got;""")
        self.assertEqual(got, ["5", "0", "7", ""])

    def test_fr025_anything_else_is_refused_and_the_amount_kept(self) -> None:
        got = self.php("shop([1 => 9]); " + self.START + """put(1, '_low_stock_amount', '5'); $got = [];
            foreach (['-1', '2.5', 'ten', '1234567'] as $typed) { $got[] = [\\MizzeySite\\Stock\\StockSourceAdmin::save(1, null, '', '', $typed), editor(1, ['mizzey_low_stock_alert' => $typed])]; } return $got;""")
        for error, kept in got:
            self.assertIn("whole number", error)
            self.assertEqual(kept, "5")

    def test_fr025_it_is_saved_only_with_the_panels_permission(self) -> None:
        got = self.php("shop([1 => 9]); " + self.START + "$GLOBALS['refused'] = true; return editor(1, ['mizzey_low_stock_alert' => '5']);")
        self.assertEqual(got, "")

    def test_fr025_an_item_on_the_erp_source_keeps_its_amount(self) -> None:
        got = self.php("shop([1 => 9]); " + self.START + "put(1, '_low_stock_amount', '5'); source(1, 'erp'); return editor(1, ['mizzey_low_stock_alert' => '8']);")
        self.assertEqual(got, "5")

    def test_fr025_a_save_that_does_not_send_the_field_keeps_the_amount(self) -> None:
        # WooCommerce's own field is locked, and its save would blank the amount.
        got = self.php("shop([1 => 9, 2 => null]); " + self.START + """put(1, '_low_stock_amount', '5'); put(2, '_low_stock_amount', '4');
            wc_get_product(2)->save(); return [editor(1, []), editor(2, [])];""")
        self.assertEqual(got, ["5", "4"])

    def test_fr025_a_product_whose_variations_are_counted_can_have_an_amount(self) -> None:
        got = self.php("shop([1 => null]); " + self.START + "return [editor(1, ['mizzey_low_stock_alert' => '6']), editor(1, ['mizzey_low_stock_alert' => '6']), editor(1, ['mizzey_low_stock_alert' => ''])];")
        self.assertEqual(got, ["6", "6", ""])

    def test_fr025_the_amount_and_a_new_figure_are_saved_together(self) -> None:
        got = self.php("shop([1 => 9]); " + self.START + "return [editor(1, ['mizzey_low_stock_alert' => '6', 'mizzey_own_stock' => '20', 'mizzey_own_stock_reason' => 'shelf']), figures()];")
        self.assertEqual(got, ["6", [20]])

    def test_fr025_the_stock_lock_script_leaves_the_field_alone(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); sql("UPDATE wp_posts SET post_type = 'product_variation' WHERE ID = 2"); return shown(1) . shownVariation(2);""")
        script = (SITE / "assets" / "admin-stock.js").read_text(encoding="utf-8")
        names = re.findall(r'name="([^"]+)"', got)
        self.assertEqual([n for n in names if "low_stock" in n], ["mizzey_low_stock_alert", "mizzey_low_stock_alert[0]"])
        starts, exact = re.findall(r'\[name\^="([^"]+)"\]', script), re.findall(r'\[name="([^"]+)"\]', script)
        self.assertTrue(starts and exact)
        for name in names:
            self.assertFalse(name.startswith(tuple(starts)) or name in exact, name)
        marked = set(" ".join(re.findall(r'(?:class|id)="([^"]+)"', got)).split())
        self.assertFalse(marked & {found.lstrip("#.") for found in re.findall(r"'([#.][\w-]+)'", script)})


if __name__ == "__main__":
    unittest.main()
