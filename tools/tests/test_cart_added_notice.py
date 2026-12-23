"""Spec 072, the cart page against its closed boards: the notice above the lines and "Add to your order".

- A page opened after an add draws one notice, "Added to your cart" in the Indigo tile, whatever the number of adds, and
  no link to the page it is on (C1-Notices, C1-Components "One toast at a time").
- WooCommerce's other notices are not stacked either: an error first, else the last said, its Undo kept.
- The lines follow the notice: the summary beside both does not stretch the notice's row.
- "Remove all" says "Your cart is empty.", in Arabic "سلتك فارغة.".
- A suggestion the shopper cannot buy now is left out, so a rail with none left is not drawn (CART-08).
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
THEME = ROOT / "mizzey-theme"


def php(code: str, payload: object = None) -> object:
    binary = shutil.which("php")
    if binary is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([binary, "-r", code, str(SRC), str(THEME / "inc")], input=json.dumps(payload), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


NOTICES = r"""
namespace MizzeySite\Theme\Components { function notice(array $args): string { return json_encode($args) . "\n"; } }
namespace MizzeySite\Cart {
final class CartAttention {
    const GONE = 'gone';
    const CHANGED = 'changed';
    const OVER = 'over'; const OUT = 'out'; const UNCONFIRMED = 'unconfirmed'; const PRICE = 'price';
    public static function take($at) { return []; }
    public static function dropped() { return ($GLOBALS['dropped'] ?? []) + ['changed' => [], 'gone' => []]; }
    public static function listed($state) { return true; }
    public static function form($listed, $gone, $lowered) { $rows = $listed + $gone + $lowered; return $rows > 1 ? 'grouped' : ($gone > 0 ? 'gone' : ($lowered > 0 ? 'lowered' : '')); }
}
final class CartMerge {
    public static function lowered(): array { return $GLOBALS['lowered'] ?? []; }
    public static bool $joined = false;
    public static function together(): bool { return self::$joined; }
    public static function said(): void { self::$joined = false; }
}
}
namespace {
define('ABSPATH', __DIR__);
function __($t, $d = null) { return $t; }
function add_action(...$a) {}
function add_filter(...$a) {}
function esc_html($s) { return $s; }
function esc_html__($t, $d = null) { return $t; }
function esc_attr($s) { return $s; }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function wc_get_cart_url() { return 'https://shop.test/cart/'; }
function is_rtl() { return $GLOBALS['rtl'] ?? false; }
function wp_parse_url($url, $part) { return parse_url($url, $part); }
function apply_filters($hook, $value) { return $value; }
function get_post_type($id) { return 'product'; }
class WC_Product { public function __construct(private string $name) {} public function get_title() { return $this->name; } }
function wc_get_product($id) { return isset($GLOBALS['removed'][$id]) ? new WC_Product($GLOBALS['removed'][$id]) : false; }
function WC() { return (object) ['cart' => new class { public function get_removed_cart_contents() {
    $lines = []; foreach ($GLOBALS['removed'] as $id => $name) { $lines['k' . $id] = ['product_id' => $id, 'variation_id' => 0]; } return $lines; } }]; }
function wc_get_notices($kind) { return $GLOBALS['said'][$kind] ?? []; }
function wc_clear_notices() { $GLOBALS['said'] = []; }
require $argv[2] . '/cart-page.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    $GLOBALS['said'] = array_map(static fn (array $all): array => array_map(static fn ($one): array => is_array($one) ? $one : ['notice' => $one, 'data' => []], $all), $case['said']);
    $GLOBALS['rtl'] = $case['rtl'] ?? false;
    $GLOBALS['removed'] = $case['removed'] ?? [];
    $GLOBALS['dropped'] = $case['dropped'] ?? [];
    $GLOBALS['lowered'] = $case['lowered'] ?? [];
    \MizzeySite\Cart\CartMerge::$joined = $case['joined'] ?? false;
    $out[] = array_map(static fn (string $one): array => json_decode(preg_replace('/^mizzey-cart__notice /', '', $one), true),
        array_values(array_filter(explode("\n", \MizzeySite\Theme\CartPage\notices()))));
}
echo json_encode($out);
}
"""

SUGGESTED = r"""
namespace MizzeySite\Stock {
final class CardStock { const OUT = 'out'; public static function of($product): array { return ['state' => $product->d['state'] ?? 'in']; } }
}
namespace {
define('ABSPATH', __DIR__);
function apply_filters($hook, $value) { return $value; }
function wc_get_product($id) { return $GLOBALS['products'][$id] ?? false; }
class WC_Product {
    public function __construct(public array $d = []) {}
    public function get_upsell_ids() { return $this->d['upsells'] ?? []; }
    public function get_status() { return $this->d['status'] ?? 'publish'; }
    public function is_purchasable() { return $this->d['purchasable'] ?? true; }
}
class WC_Cart { public function get_cart() { return [['product_id' => 1, 'variation_id' => 0]]; } }
$given = json_decode(file_get_contents('php://stdin'), true);
$GLOBALS['products'] = array_map(static fn (array $d): WC_Product => new WC_Product($d), $given);
require $argv[1] . '/Cart/CartSuggestions.php';
echo json_encode(\MizzeySite\Cart\CartSuggestions::assigned([], new WC_Cart()));
}
"""


def added(name: str) -> str:
    return f'&ldquo;{name}&rdquo; has been added to your cart. <a href="https://shop.test/cart/" class="button wc-forward">View cart</a>'


# The same notices as text, for the grouped one, whose rows are markup.
DRAWN = NOTICES.replace("return json_encode($args) . \"\\n\";", "return '<div class=\"mizzey-notice\"><span class=\"mizzey-notice__text\">' . $args['text'] . '</span></div>';") \
    .replace("namespace MizzeySite\\Cart {", "namespace MizzeySite\\Theme\\Components { function element(string $tag, array $attributes, string $inner = ''): string { return '<' . $tag . (isset($attributes['class']) ? ' class=\"' . $attributes['class'] . '\"' : '') . '>' . $inner . '</' . $tag . '>'; } }\nnamespace MizzeySite\\Cart {", 1) \
    .replace(re.search(r"\$out\[\] = array_map.*?;\n", NOTICES, re.S).group(0), "$out[] = \\MizzeySite\\Theme\\CartPage\\notices();\n")

ADDED = {"type": "cart", "text": "Added to your cart"}
UNDO = 'Mug removed. <a href="https://shop.test/cart/?undo_item=1" class="restore-item">Undo?</a>'


CHECKOUT = r"""
namespace MizzeySite\Cart { final class CartAttention {
    public static function dropped(): array { return ['changed' => ['Kettle <b>', 'Lamp'], 'gone' => ['-']]; }
}
final class CartMerge { public static function lowered(): array { return [[1, 'Mug <b>'], [2, 'Vase']]; } } }
namespace MizzeySite\Theme\Components {
    function element($tag, $attrs, $inner) { return '<' . $tag . ' class="' . ($attrs['class'] ?? '') . '">' . $inner . '</' . $tag . '>'; }
    function sentence($text) { return \esc_html($text); }
}
namespace MizzeySite\Theme\Icons { function icon() { return ''; } }
namespace MizzeySite\Theme\CartPage { function isolated($name) { return '[' . $name . ']'; } }
namespace {
define('ABSPATH', __DIR__);
function add_action() {}
function add_filter() {}
function __($text) { return $text; }
function esc_html($text) { return htmlspecialchars($text, ENT_QUOTES); }
require $argv[2] . '/checkout-page.php';
echo json_encode(\MizzeySite\Theme\Checkout\left_out());
}
"""

JOINED = r"""
namespace MizzeySite\Cart { final class CartAttention { public static function ahead(): bool { return $GLOBALS['ahead']; } }
final class CartMerge { const JOINED = 'joined'; const TOGETHER = 'together'; } }
namespace MizzeySite\Theme\Components { function element($tag, $attrs, $inner) { return $inner; } function sentence($text) { return $text; } }
namespace MizzeySite\Theme\Icons { function icon() { return ''; } }
namespace {
define('ABSPATH', __DIR__);
class WC_Product { function get_title() { return 'Mug'; } function get_name() { return 'Mug'; } }
class Kept { public array $all = ['joined' => [1]]; function get($k, $d = null) { return $this->all[$k] ?? $d; } function set($k, $v) { $this->all[$k] = $v; } }
class Cart { function get_cart() { return ['k' => ['product_id' => 1, 'data' => new WC_Product()]]; } }
function WC() { static $wc; return $wc ??= (object) ['session' => new Kept(), 'cart' => new Cart()]; }
function add_action() {} function add_filter() {} function __($t) { return $t; } function _n($one, $many, $n) { return $n > 1 ? $many : $one; }
function apply_filters($hook, $value) { return $value; } function get_post_type() { return 'product'; } function wc_get_product() { return new WC_Product(); }
function wp_strip_all_tags($t) { return strip_tags($t); } function wp_sprintf_l($f, $all) { return implode(', ', $all); } function esc_html($t) { return $t; }
require $argv[2] . '/checkout-page.php';
$said = [];
foreach ([true, false, false] as $GLOBALS['ahead']) { $said[] = \MizzeySite\Theme\Checkout\joined(); }
echo json_encode($said);
}
"""


class CartAddedNotice(unittest.TestCase):
    def test_adds_say_one_notice_in_the_boards_words_without_a_link(self) -> None:
        one, four = php(NOTICES, [{"said": {"success": [added("Mug")]}}, {"said": {"success": [added(str(n)) for n in range(4)]}}])
        self.assertEqual([ADDED], one)
        self.assertEqual([ADDED], four)

    def test_an_add_made_in_the_other_language_or_leading_on_to_the_shop_says_the_same(self) -> None:
        arabic = 'تمت إضافة "كوب". <a href="https://shop.test/ar/cart/" class="button wc-forward">عرض السلة</a>'
        shop = 'Added. <a href="https://shop.test/shop/" class="button wc-forward">Continue shopping</a>'
        self.assertEqual([[ADDED], [ADDED]], php(NOTICES, [{"said": {"success": [arabic]}}, {"said": {"success": [shop]}}]))

    def test_other_notices_are_one_too_an_error_first_and_undo_kept(self) -> None:
        full = 'You cannot add more. <a href="https://shop.test/cart/" class="button wc-forward">View cart</a>'
        error, undo, last = php(NOTICES, [
            {"said": {"error": ["Old error", full], "success": [added("Mug"), UNDO], "notice": ["Note"]}},
            {"said": {"success": [UNDO, added("Mug")]}},
            {"said": {"success": ["Cart updated."], "notice": ["Note"]}},
        ])
        self.assertEqual([{"type": "error", "close": False, "text": "You cannot add more."}], error)
        self.assertEqual([{"type": "success", "close": False, "text": "Mug removed.", "action": {"url": "https://shop.test/cart/?undo_item=1", "label": "Undo"}}], undo)
        self.assertEqual(["Note"], [one["text"] for one in last])

    def test_what_the_lines_need_is_said_before_an_add_and_a_join_waits(self) -> None:
        gone, joined = php(NOTICES, [
            {"said": {"success": [added("Mug")], "notice": []}, "dropped": {"gone": ["Lamp"]}},
            {"said": {"success": [added("Mug")]}, "joined": True},
        ])
        self.assertEqual(["An item is no longer sold and was removed from your cart."], [one["text"] for one in gone])
        self.assertEqual([ADDED], joined)

    def test_without_script_a_removal_is_said_in_the_boards_words(self) -> None:
        plain = '&ldquo;Mug&rdquo; removed. <a href="https://shop.test/cart/?undo_item=k7&#038;_wpnonce=1" class="restore-item">Undo?</a>'
        ours, arabic, unknown = php(NOTICES, [{"said": {"success": [plain]}, "removed": {"7": "Mug"}}, {"said": {"success": [plain]}, "removed": {"7": "Mug"}, "rtl": True}, {"said": {"success": [plain]}}])
        self.assertEqual(["\u2066Mug\u2069 removed.", "Undo"], [ours[0]["text"], ours[0]["action"]["label"]])
        self.assertEqual("\u2067Mug\u2069 removed.", arabic[0]["text"])
        self.assertEqual("\u201cMug\u201d removed.", unknown[0]["text"])

    def test_undo_is_not_replaced_by_a_plain_message(self) -> None:
        note, updated, error = php(NOTICES, [
            {"said": {"success": [UNDO], "notice": ["Note"]}},
            {"said": {"success": [UNDO, "Cart updated."]}},
            {"said": {"error": ["Full"], "success": [UNDO]}},
        ])
        self.assertEqual([["Mug removed."], ["Mug removed."], ["Full"]], [[one["text"] for one in said] for said in (note, updated, error)])

    def test_beside_the_first_notice_only_an_error_or_undo_stays(self) -> None:
        gone = {"dropped": {"gone": ["Lamp"]}}
        plain, undo, error = php(NOTICES, [
            {"said": {"success": ["Cart updated."], "notice": ["Note"]}, **gone},
            {"said": {"success": [UNDO, "Cart updated."]}, **gone},
            {"said": {"error": ["Full"], "success": [UNDO]}, **gone},
        ])
        first = "An item is no longer sold and was removed from your cart."
        self.assertEqual([[first], [first, "Mug removed."], [first, "Full"]], [[one["text"] for one in said] for said in (plain, undo, error)])

    def test_an_item_removed_because_it_changed_is_always_said_by_name(self) -> None:
        alone, beside, both = php(DRAWN, [
            {"said": {}, "dropped": {"changed": ["Mug"]}}, {"said": {"error": ["Full"]}, "dropped": {"changed": ["Mug"]}},
            {"said": {"error": ["Full"]}, "dropped": {"changed": ["Mug", "Lamp"], "gone": ["Vase"]}},
        ])
        self.assertIn("\u2066Mug\u2069 changed since you added it and was removed from your cart.", alone)
        self.assertIn("\u2066Mug\u2069 changed since you added it and was removed from your cart.", beside)
        self.assertIn("Full", beside)
        for words in ("Mug", "Lamp", ": changed since you added it, removed", "Vase", ": no longer sold, removed", "Full"):
            self.assertIn(words, both)

    def test_a_quantity_lowered_when_the_carts_joined_is_said_by_name_in_its_own_place(self) -> None:
        alone, both = php(DRAWN, [{"said": {}, "lowered": [[1, "Mug"]]}, {"said": {}, "lowered": [[1, "Mug"], [2, "Lamp"]]}])
        self.assertIn("We lowered the quantity of \u2066Mug\u2069 to what is available.", alone)
        for words in ("Mug", "Lamp", ": quantity lowered when your carts joined"):
            self.assertIn(words, both)

    def test_the_joined_carts_note_waits_for_a_page_the_shopper_sees(self) -> None:
        ahead, seen, again = php(JOINED)
        self.assertEqual(["", ""], [ahead, again])
        self.assertIn("Mug", seen)

    def test_the_checkout_says_each_dropped_item_when_the_shopper_goes_there_first(self) -> None:
        html = php(CHECKOUT)
        self.assertEqual(html.count("<p "), 5)
        # F3 too, once for each: the quantities lowered when the carts joined, which the joined note does not name.
        self.assertIn("We lowered the quantity of [Mug &lt;b&gt;] to what is available.", html)
        self.assertIn("We lowered the quantity of [Vase] to what is available.", html)
        self.assertIn("[Kettle &lt;b&gt;] changed since you added it and was removed from your cart.", html)
        self.assertIn("[Lamp] changed since you added it and was removed from your cart.", html)
        self.assertIn("An item is no longer sold and was removed from your cart.", html)
        page = (ROOT / "mizzey-theme" / "inc" / "checkout-page.php").read_text(encoding="utf-8")
        title = page.index("'checkout page title'")
        self.assertLess(title, page.index(", left_out())", title))

    def test_the_summary_beside_the_notice_does_not_stretch_its_row(self) -> None:
        css = (THEME / "assets" / "css" / "cart-only.css").read_text(encoding="utf-8")
        rule = re.search(r"\.mizzey-cart__grid:has\(> \.mizzey-cart__notices\) \{([^}]*)\}", css)
        self.assertIsNotNone(rule, "no rows named for a grid with a notice")
        self.assertIn("grid-template-rows: auto 1fr;", rule.group(1))

    def test_remove_all_says_the_cart_is_empty(self) -> None:
        page = (THEME / "inc" / "cart-page.php").read_text(encoding="utf-8")
        self.assertIn("'cleared' => __('Your cart is empty.', 'mizzey-site')", page)
        words = subprocess.run(["php", "-r", "echo json_encode((require $argv[1])['messages']['Your cart is empty.'] ?? null);",
                                str(ROOT / "mizzey-site" / "languages" / "mizzey-site-ar.l10n.php")], capture_output=True, text=True, encoding="utf-8")
        self.assertEqual("سلتك فارغة.", json.loads(words.stdout))

    def test_a_suggestion_the_shopper_cannot_buy_now_is_left_out(self) -> None:
        products = {"1": {"upsells": [2, 3, 4, 5, 6]}, "2": {"state": "out"}, "3": {}, "4": {"purchasable": False}, "5": {"status": "draft"}}
        self.assertEqual([3], php(SUGGESTED, products))
        self.assertEqual([], php(SUGGESTED, {"1": {"upsells": [2]}, "2": {"state": "out"}}))


if __name__ == "__main__":
    unittest.main()
