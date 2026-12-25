"""The staff alerts on the store's own stock (specs/093, slice 4: AC-13, FR-024, FR-025).

The real OrderStock, StockGateway, StoreStockSource, StockAlerts and StockSourceAdmin run over the in-memory shop of
test_stock_sheet, with the order's own lock and the item's both counted. A background action is kept as [item, kind,
locks held] at the moment it is queued, and an alert as [hook, item, locks held, figure stored] at the moment it is
raised. WooCommerce's own emails, switches, recipient and languages, and the real product editor, are t199's.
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
/** Action Scheduler: what waits, as it was queued; $GLOBALS['queue_fails'] is 'refuses' or 'throws'. */
function as_enqueue_async_action(string $hook, array $args = [], string $group = ''): int {
    if (($GLOBALS['queue_fails'] ?? '') === 'throws') { throw new \Error('no queue'); }
    if (($GLOBALS['queue_fails'] ?? '') === 'refuses') { return 0; }
    $GLOBALS['waiting'][] = [$hook, $args, $group];
    $GLOBALS['alerts'][] = [...$args, array_sum($GLOBALS['wpdb']->locks)];
    return count($GLOBALS['alerts']);
}
function as_get_scheduled_actions(array $asked, string $as = 'OBJECT'): array { return array_keys(array_filter($GLOBALS['waiting'] ?? [], static fn (array $one): bool => $one === [$asked['hook'], $asked['args'], $asked['group']] && $asked['status'] === 'pending')); }
/** What was queued so far, whether it ran or not. */
function alerts(): array { return $GLOBALS['alerts'] ?? []; }
/** Runs what waits, as the background queue does later, and answers every alert raised so far. */
function told(): array {
    $GLOBALS['waiting'] ??= [];
    while ($next = array_shift($GLOBALS['waiting'])) { foreach ($GLOBALS['actions'][$next[0]] ?? [] as $work) { $work(...$next[1]); } }
    return raised();
}
/** An order as stored: its status, its lines [item, pieces] and its fields. Each copy loaded is a new one. */
class WC_Order_Item_Product {
    public function __construct(private int $item, private int $pieces) {}
    public function get_quantity(): int { return $this->pieces; }
    public function get_product_id(): int { return $this->item; }
    public function get_variation_id(): int { return 0; }
}
class WC_Order {
    private array $meta;
    public function __construct(private int $id) { $this->read_meta_data(true); }
    public function get_id(): int { return $this->id; }
    public function get_status(): string { return $GLOBALS['stored'][$this->id]['status']; }
    public function get_items(): array { return array_map(static fn (array $line) => new WC_Order_Item_Product(...$line), $GLOBALS['stored'][$this->id]['lines']); }
    public function read_meta_data(bool $again = false): void { $this->meta = $GLOBALS['stored'][$this->id]['meta']; }
    public function get_meta(string $key) { return $this->meta[$key] ?? ''; }
    public function update_meta_data(string $key, $value): void { $this->meta[$key] = $value; }
    public function delete_meta_data(string $key): void { unset($this->meta[$key]); }
    public function save_meta_data(): void { $GLOBALS['stored'][$this->id]['meta'] = $this->meta; }
    public function add_order_note(string $note): void {}
}
class WC_Data_Store { public static function load(string $of): self { return new self(); } public function get_current_class_name(): string { return self::class; } }
function wc_get_order(int $id) { return isset($GLOBALS['stored'][$id]) ? new WC_Order($id) : false; }
function clean_post_cache(int $id): void {}
/** The order asks for its stock, as checkout does: whether it got it. */
function place(int $id, array $lines = []): bool {
    if ($lines !== []) { $GLOBALS['stored'][$id] = ['status' => 'pending', 'lines' => $lines, 'meta' => $GLOBALS['stored'][$id]['meta'] ?? []]; }
    return \MizzeySite\Checkout\OrderStock::reserve(wc_get_order($id), gateway());
}
function gateway(): \MizzeySite\Stock\StockGateway { return new \MizzeySite\Stock\StockGateway(new \MizzeySite\Stock\RoutedStockSource(new \MizzeySite\Stock\UnconfiguredStockSource(), new \MizzeySite\Stock\StoreStockSource()), 1, null, 0); }
function source(int $id, string $source): void { put($id, \MizzeySite\Stock\StockMode::ITEM_META, $source); }
"""



def swap(script: str, start: str, end: str, new: str) -> str:
    """The script with the one stretch from `start` to `end` replaced: a harness that changed fails here, not later."""
    head, _, rest = script.partition(start)
    _, found, tail = rest.partition(end)
    if not found or start in tail:
        raise AssertionError(f"not found once in the shop: {start}")
    return head + new + tail


@unittest.skipUnless(PHP, "php is not on PATH")
class Shop(unittest.TestCase):
    def php(self, case: str) -> object:
        script = APPLY.replace("$site = $argv[1];", PANEL + "\n$site = $argv[1];", 1)
        script = script.replace("$out = run(", "require $site . '/src/Stock/StockSourceAdmin.php';\n$out = run(", 1)
        # The real order stock and gateway, in place of the sheet's stand-ins.
        script = swap(script, "    final class StockGateway {", "\n", "")
        script = swap(script, "namespace MizzeySite\\Checkout {", "\n}\n", "")
        script = swap(script, "/** An order with its reservation record", "\n}\n", "")
        script = script.replace("'StoreStockSource', 'StockAlerts',", "'StoreStockSource', 'StockAnswer', 'UnconfiguredStockSource', 'StockGateway', 'RoutedStockSource', '../Checkout/OrderStock', 'StockAlerts',", 1)
        script = script.replace("__CASE__", "\\MizzeySite\\Stock\\StockAlerts::register(); $GLOBALS['actions'] = $GLOBALS['hooks']; " + case)
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "run.php"
            path.write_text(script, encoding="utf-8")
            done = subprocess.run([PHP, "-d", "display_errors=stderr", str(path), str(SITE)], capture_output=True, text=True, encoding="utf-8", timeout=60)
        self.assertEqual((done.stderr, done.returncode), ("", 0), done.stdout)
        return json.loads(done.stdout)


class AlertsOnOwnStock(Shop):
    def test_ac13_a_sale_down_to_the_low_amount_queues_one_low_alert_after_its_lock_is_let_go(self) -> None:
        got = self.php("shop([1 => 5]); sale(1, 2, 'order-1'); $above = alerts(); sale(1, 1, 'order-2'); return [$above, alerts(), raised(), told()];")
        self.assertEqual(got, [[], [[1, "low", 0]], [], [[LOW, 1, 0, 2]]])

    def test_ac13_nothing_is_queued_or_sent_before_the_orders_lock_is_let_go(self) -> None:
        # Asked at the moment the second line's lock is taken, and at the moment the order's own is given back.
        got = self.php("""shop([1 => 3, 2 => 3]); $seen = [];
            $look = static function () use (&$seen) { $seen[] = [alerts(), raised(), $GLOBALS['wpdb']->locks['mz_wp_order_stock_71']]; };
            later('lock mz_wp_stock_2', $look); $GLOBALS['on_release']['mz_wp_order_stock_71'] = $look;
            $got = place(71, [[1, 1], [2, 1]]); return [$got, $seen, alerts(), raised(), told()];""")
        self.assertEqual(got, [True, [[[], [], 1], [[], [], 1]], [[1, "low", 0], [2, "low", 0]], [], [[LOW, 1, 0, 2], [LOW, 2, 0, 2]]])

    def test_ac13_an_order_refused_at_its_second_line_tells_nobody(self) -> None:
        got = self.php("shop([1 => 3, 2 => 1]); return [place(71, [[1, 1], [2, 2]]), alerts(), told(), figures()];")
        self.assertEqual(got, [False, [], [], [3, 1]])

    def test_ac13_the_retry_of_a_refused_order_tells_once(self) -> None:
        got = self.php("""shop([1 => 3, 2 => 1]); $first = place(71, [[1, 1], [2, 2]]); staff(2, 9, 'staff-1');
            return [$first, place(71), place(71), alerts(), told(), figures()];""")
        self.assertEqual(got, [False, True, True, [[1, "low", 0]], [[LOW, 1, 0, 2]], [2, 7]])

    def test_ac13_an_order_whose_work_broke_off_tells_nobody(self) -> None:
        # Nor does the next order in the same request tell for it.
        got = self.php("""shop([1 => 3, 2 => 3, 3 => 3]); later('lock mz_wp_stock_2', static fn () => throw new Crash('gone'));
            try { place(71, [[1, 1], [2, 1]]); } catch (Crash $e) {} $broken = alerts(); place(72, [[3, 1]]); return [$broken, alerts()];""")
        self.assertEqual(got, [[], [[3, "low", 0]]])

    def test_ac13_three_lines_crossing_queue_one_alert_each(self) -> None:
        got = self.php("shop([1 => 3, 2 => 4, 3 => 9]); $got = place(71, [[1, 1], [2, 4], [3, 7]]); return [$got, alerts(), told()];")
        self.assertEqual(got, [True, [[1, "low", 0], [2, "out", 0], [3, "low", 0]], [[LOW, 1, 0, 2], [NONE, 2, 0, 0], [LOW, 3, 0, 2]]])

    def test_ac13_an_item_on_two_lines_of_an_order_is_told_as_it_ends(self) -> None:
        got = self.php("shop([1 => 3]); $got = place(71, [[1, 1], [1, 2]]); return [$got, alerts(), told()];")
        self.assertEqual(got, [True, [[1, "low", 0], [1, "out", 0]], [[NONE, 1, 0, 0]]])

    def test_ac13_an_alert_that_waits_is_not_queued_twice(self) -> None:
        got = self.php("""shop([1 => 3]); sale(1, 1, 'order-1'); sale(1, -1, 'order-1-release'); sale(1, 1, 'order-2'); $waiting = alerts();
            told(); sale(1, -1, 'order-2-release'); sale(1, 1, 'order-3'); return [$waiting, alerts(), told()];""")
        self.assertEqual(got, [[[1, "low", 0]], [[1, "low", 0], [1, "low", 0]], [[LOW, 1, 0, 2], [LOW, 1, 0, 2]]])

    def test_ac13_the_figure_is_read_again_when_the_alert_runs(self) -> None:
        got = self.php("""shop([1 => 3, 2 => 3, 3 => 3, 4 => 3, 5 => 3, 6 => 3]); foreach ([1, 2, 3, 6] as $id) { sale($id, 1, "order-$id"); } sale(4, 3, 'order-4'); sale(5, 3, 'order-5');
            staff(1, 9, 'staff-1'); staff(2, 0, 'staff-2'); source(3, 'erp'); staff(4, 1, 'staff-4'); $GLOBALS['wpdb']->db->exec('DELETE FROM wp_posts WHERE ID = 6');
            return [count(alerts()), told(), $GLOBALS['logged'] ?? []];""")
        self.assertEqual(got, [6, [[NONE, 5, 0, 0]], []])

    def test_ac13_an_item_no_longer_counted_is_not_told_of(self) -> None:
        got = self.php("shop([1 => 3]); sale(1, 3, 'order-1'); put(1, '_manage_stock', 'no'); return [alerts(), told()];")
        self.assertEqual(got, [[[1, "out", 0]], []])

    def test_ac13_a_queue_that_fails_is_logged_and_the_sale_stands(self) -> None:
        for how in ("refuses", "throws"):
            with self.subTest(how):
                got = self.php("shop([1 => 3, 2 => 3]); $GLOBALS['queue_fails'] = '" + how + "'; return [place(71, [[1, 1], [2, 3]]), figures(), told(), $GLOBALS['logged']];")
                self.assertEqual(got[:3], [True, [2, 0], []])
                self.assertEqual([row[0] for row in got[3]], ["error", "error"])
                self.assertIn("record 1", got[3][0][1])

    def test_ac13_a_second_sale_below_the_amount_raises_none(self) -> None:
        got = self.php("shop([1 => 4]); sale(1, 2, 'order-1'); $first = told(); sale(1, 1, 'order-2'); return [$first, alerts(), told()];")
        self.assertEqual(got, [[[LOW, 1, 0, 2]], [[1, "low", 0]], [[LOW, 1, 0, 2]]])

    def test_ac13_two_orders_at_the_same_moment_raise_one_alert(self) -> None:
        # The second order is served while the first waits for the lock, so the first starts below the amount.
        got = self.php("shop([1 => 4]); later('lock mz_wp_stock_1', static fn () => sale(1, 2, 'order-2')); sale(1, 1, 'order-1'); return [alerts(), told(), figures()];")
        self.assertEqual(got, [[[1, "low", 0]], [[LOW, 1, 0, 1]], [1]])

    def test_ac13_the_crossing_is_read_from_the_ledger_row_not_from_the_figure_afterwards(self) -> None:
        # Both are noted before the item is let go; by the time they run only one is still true.
        got = self.php("""shop([1 => 4]);
            StoreStockSource::exclusive(item(1), static function () { sale(1, 2, 'order-1'); sale(1, 2, 'order-2'); });
            return [alerts(), told()];""")
        self.assertEqual(got, [[[1, "low", 0], [1, "out", 0]], [[NONE, 1, 0, 0]]])

    def test_ac13_the_same_key_again_raises_none(self) -> None:
        got = self.php("shop([1 => 3]); sale(1, 1, 'order-1'); sale(1, 1, 'order-1'); return [told(), figures()];")
        self.assertEqual(got, [[[LOW, 1, 0, 2]], [2]])

    def test_ac13_to_nothing_raises_only_the_out_of_stock_alert(self) -> None:
        got = self.php("shop([1 => 5]); sale(1, 5, 'order-1'); return told();")
        self.assertEqual(got, [[NONE, 1, 0, 0]])

    def test_ac13_the_stores_own_out_of_stock_amount_decides(self) -> None:
        got = self.php("""shop([1 => 5]); $GLOBALS['options']['woocommerce_notify_no_stock_amount'] = '1';
            sale(1, 4, 'order-1'); $first = told(); sale(1, 1, 'order-2'); return [$first, alerts(), told()];""")
        self.assertEqual(got, [[[NONE, 1, 0, 1]], [[1, "out", 0]], [[NONE, 1, 0, 1]]])

    def test_ac13_a_change_that_failed_raises_none(self) -> None:
        got = self.php("""shop([1 => 3]); later("SET state = 'done'", static fn () => throw new Crash('gone'));
            try { sale(1, 2, 'order-1'); } catch (\\Throwable $e) {} return [told(), figures()];""")
        self.assertEqual(got, [[], [3]])

    def test_ac13_a_sale_cut_part_way_is_told_when_it_is_completed(self) -> None:
        got = self.php("""shop([1 => 3]);
            sql("INSERT INTO wp_mizzey_stock_moves (item_id, operation_key, delta, level_after, origin, state) VALUES (1, 'order-1', -1, 2, 'order', 'pending')");
            sale(1, 1, 'order-1'); return [told(), figures()];""")
        self.assertEqual(got, [[[LOW, 1, 0, 2]], [2]])

    def test_ac13_a_sale_completed_by_a_refused_order_is_told_all_the_same(self) -> None:
        # The change an earlier request left unfinished is saved whatever becomes of the order that finishes it.
        got = self.php("""shop([1 => 3]);
            sql("INSERT INTO wp_mizzey_stock_moves (item_id, operation_key, delta, level_after, origin, state) VALUES (1, 'order-1', -1, 2, 'order', 'pending')");
            return [place(71, [[1, 5]]), alerts(), told(), figures()];""")
        self.assertEqual(got, [False, [[1, "low", 0]], [[LOW, 1, 0, 2]], [2]])

    def test_ac13_a_sheet_a_staff_change_and_a_put_back_raise_none(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 1]); apply(sheet([1 => 0])); staff(2, 1, 'staff-1'); staff(2, 0, 'staff-2');
            putBack(3, 1, 2); sale(3, -1, 'order-1-release'); return [told(), figures()];""")
        self.assertEqual(got, [[], [0, 0, 3]])

    def test_ac13_an_item_on_the_erp_source_raises_none(self) -> None:
        # A line reserved on the store's stock may still change it after the item was switched.
        got = self.php("shop([1 => 3]); source(1, 'erp'); sale(1, 3, 'order-1'); return [alerts(), told(), figures()];")
        self.assertEqual(got, [[], [], [0]])

    def test_ac13_the_items_own_amount_beats_the_stores(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 3]); put(1, '_low_stock_amount', '7'); put(3, '_low_stock_amount', '0');
            sale(1, 2, 'order-1'); sale(2, 2, 'order-2'); sale(3, 2, 'order-3'); return told();""")
        self.assertEqual(got, [[LOW, 1, 0, 7]])

    def test_ac13_a_variation_reads_its_own_amount_else_its_products(self) -> None:
        got = self.php("""shop([1 => null, 2 => 9, 3 => 9]); put(1, '_low_stock_amount', '6'); put(3, '_low_stock_amount', '4');
            $GLOBALS['child_of'] = [2 => 1, 3 => 1]; sale(2, 3, 'order-1'); sale(3, 3, 'order-2'); return told();""")
        self.assertEqual(got, [[LOW, 2, 0, 6]])

    def test_ac13_a_pooled_variation_follows_the_item_that_holds_the_stock(self) -> None:
        got = self.php("""shop([1 => 9, 2 => null]); sql("UPDATE wp_posts SET post_type = 'product_variation' WHERE ID = 2");
            $GLOBALS['parents'] = [2 => 1]; put(1, '_low_stock_amount', '6'); put(2, '_low_stock_amount', '8');
            (new StoreStockSource())->adjust(new StockItem(2, 'variation', 'S2'), -1, 'order-1');
            $above = told(); (new StoreStockSource())->adjust(new StockItem(2, 'variation', 'S2'), -2, 'order-2'); return [$above, told()];""")
        self.assertEqual(got, [[], [[LOW, 1, 0, 6]]])

    def test_ac13_an_error_in_a_listener_never_touches_the_sale_and_is_logged(self) -> None:
        got = self.php("""shop([1 => 3]); $GLOBALS['hooks']['woocommerce_low_stock'][] = static fn () => throw new \\Error('mail down');
            $left = (new StoreStockSource())->adjust(item(1), -1, 'order-1'); told(); $GLOBALS['log_fails'] = true;
            $GLOBALS['hooks']['woocommerce_no_stock'][] = static fn () => throw new \\Error('mail down');
            $none = (new StoreStockSource())->adjust(item(1), -2, 'order-2'); told();
            return [$left, $none, moves('order-'), $GLOBALS['logged']];""")
        self.assertEqual(got[:3], [2, 0, [["order-1", -1], ["order-2", -2]]])
        self.assertEqual([row[0] for row in got[3]], ["error"])
        self.assertIn("mail down", got[3][0][1])


class TheItemsOwnAmount(Shop):
    START = "MizzeySite\\Stock\\StockSourceAdmin::register(); "

    def test_fr025_the_field_shows_only_for_an_item_on_the_stores_own_stock(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); put(1, '_low_stock_amount', '4'); source(2, 'erp'); return [shown(1), shown(2)];""")
        self.assertIn("Low stock alert at", got[0])
        self.assertRegex(got[0], r'name="mizzey_low_stock_alert" value="4"')
        self.assertNotIn("mizzey_low_stock_alert", got[1])

    def test_fr025_its_label_names_the_field_and_each_variation_has_its_own(self) -> None:
        got = self.php("shop([1 => 9, 2 => 9]); sql(\"UPDATE wp_posts SET post_type = 'product_variation' WHERE ID = 2\"); $GLOBALS['child_of'] = [2 => 1]; return [shown(1), shownVariation(2)];")
        for item, html in enumerate(got, 1):
            self.assertRegex(html, rf'<label for="mizzey_low_stock_alert_{item}">Low stock alert at</label><input [^>]*id="mizzey_low_stock_alert_{item}"')

    def test_fr025_a_wrong_number_reaches_the_server_which_says_why(self) -> None:
        # With another tab of the product open, the browser's own refusal is not shown and Update seems to do nothing.
        got = self.php("shop([1 => 9]); return shown(1);")
        self.assertRegex(got, r'<input type="text" inputmode="numeric" id="mizzey_low_stock_alert_1" name=')
        self.assertRegex(got, r'<label for="mizzey_own_stock_1">Set own stock to</label><input type="text" inputmode="numeric" id="mizzey_own_stock_1" name=')
        self.assertRegex(got, r'<label for="mizzey_own_stock_reason_1">[^<]+</label><input [^>]*id="mizzey_own_stock_reason_1"')

    def test_fr025_it_says_what_blank_does(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); $GLOBALS['options']['woocommerce_notify_low_stock_amount'] = '3'; $own = shown(1);
            sql("UPDATE wp_posts SET post_type = 'product_variation' WHERE ID = 2"); $GLOBALS['child_of'] = [2 => 1];
            $store = shownVariation(2); put(1, '_low_stock_amount', '6'); return [$own, $store, shownVariation(2)];""")
        self.assertIn("Leave it blank to use the store's number, now 3.", got[0].replace("&#039;", "'"))
        self.assertIn("Leave it blank to use the product's number, or the store's, now 3.", got[1].replace("&#039;", "'"))
        self.assertIn("now 6.", got[2])
        for said in got:
            # The same number decides what shoppers read (CardStock, ProductBuy, Quick Look).
            self.assertIn("shoppers read \"Only a few left\"", said.replace("&quot;", '"'))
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
