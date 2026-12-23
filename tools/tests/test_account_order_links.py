"""Spec 086, slice 1 (ACCT-06, FR-001 to FR-005): in an order's summary the picture and the name of a line lead to the
product, in the language of the page, and a line whose product the shopper cannot open is drawn as it was before.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CSS = ROOT / "mizzey-theme" / "assets" / "css"

SHIM = r"""
namespace MizzeySite\Checkout { final class OrderWords { public static function item($line): array { return ['Shirt "S" & co', $line->options]; } } }
namespace MizzeySite\Theme\AccountHub { function thumbnail($product): string { return '<span class="mizzey-hub__thumb"><img></span>'; } }
namespace {
const ABSPATH = '/';
function get_locale() { return $GLOBALS['ar'] ? 'ar' : 'en_US'; }
function __($t, $d = null) { return $t; }
function esc_html__($t, $d = null) { return $t; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
/* As WordPress: what is escaped already is not escaped again. */
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8", false); }
function esc_url($s) { return str_replace('&', '&#038;', (string) $s); }
function wp_kses_post($s) { return $s; }
function wp_strip_all_tags($s) { return strip_tags((string) $s); }
function wc_price($n, $a = []) { return 'EGP ' . $n; }
function add_action(...$a) {}
function add_filter(...$a) {}
/* As WPML answers: the record of the page's language, or null when it has none and the original is not asked for. */
function apply_filters($hook, $value, ...$rest) {
    if ('wpml_object_id' !== $hook || ! $GLOBALS['ar']) { return $value; }
    return $GLOBALS['translations'][$value] ?? (($rest[1] ?? false) ? $value : null);
}
class WC_Order { public function get_currency() { return 'EGP'; } public function get_item_subtotal(...$a) { return 5; } }
class WC_Product {
    public function __construct(public int $id, public array $d) {}
    public function get_id() { return $this->id; }
    public function get_status() { return $this->d['status'] ?? 'publish'; }
    /* A member of staff sees a draft too, as WooCommerce's own is_viewable() lets them. */
    public function is_visible() { return 'hidden' !== ($this->d['shown'] ?? ''); }
    public function get_permalink($item = null) { return 'https://shop.test/' . $this->d['slug'] . '/'; }
}
class WC_Product_Variation extends WC_Product {
    public function get_permalink($item = null) {
        $chosen = null === $item ? $this->d['options'] : $item->chosen;
        return wc_get_product($this->d['parent'])->get_permalink() . '?' . http_build_query($chosen);
    }
}
class WC_Order_Item_Product {
    public string $options; public array $chosen;
    public function __construct(private int $product, private int $variation, array $chosen) { $this->chosen = $chosen; $this->options = implode(', ', $chosen); }
    public function get_product_id() { return $this->product; }
    public function get_variation_id() { return $this->variation; }
    public function get_product() { return wc_get_product($this->variation ?: $this->product); }
    public function get_quantity() { return 1; }
    public function get_subtotal() { return 5; }
}
function wc_get_product($id) {
    $all = [
        1 => ['slug' => 'kettle'], 2 => ['slug' => 'draft', 'status' => 'draft'], 3 => ['slug' => 'hidden', 'shown' => 'hidden'],
        10 => ['slug' => 'shirt'], 11 => ['parent' => 10, 'options' => ['attribute_pa_colour' => 'red', 'attribute_pa_size' => 'l']],
        12 => ['parent' => 10, 'status' => 'private', 'options' => []],
        20 => ['slug' => 'ar/shirt'], 21 => ['parent' => 20, 'options' => ['attribute_pa_colour' => 'red-ar', 'attribute_pa_size' => 'l-ar']],
        30 => ['slug' => 'jug'], 31 => ['slug' => 'ar/jug', 'status' => 'draft'],
    ];
    if (! isset($all[$id])) { return false; }
    return isset($all[$id]['parent']) ? new WC_Product_Variation($id, $all[$id]) : new WC_Product($id, $all[$id]);
}
$GLOBALS['translations'] = [10 => 20, 11 => 21, 30 => 31];
[$inc, $case] = [$argv[1], json_decode($argv[2], true)];
$GLOBALS['ar'] = $case['ar'];
foreach (['components', 'account-order'] as $part) { require $inc . '/' . $part . '.php'; }
echo json_encode(MizzeySite\Theme\AccountOrder\order_item(new WC_Order_Item_Product($case['product'], $case['variation'], $case['chosen']), new WC_Order()));
}
"""

RED = {"attribute_pa_colour": "red", "attribute_pa_size": "l"}


def line(product: int, variation: int = 0, chosen: dict | None = None, ar: bool = False) -> str:
    binary = shutil.which("php")
    if binary is None:
        raise unittest.SkipTest("php is not on PATH")
    case = json.dumps({"product": product, "variation": variation, "chosen": chosen or {}, "ar": ar})
    run = subprocess.run([binary, "-r", SHIM, "--", str(ROOT / "mizzey-theme" / "inc"), case],
                         capture_output=True, text=True, encoding="utf-8", check=False)
    if run.returncode != 0 or not run.stdout.startswith('"'):
        raise AssertionError(run.stdout + run.stderr)
    return json.loads(run.stdout)


def plain(options: str = "", ar: bool = False) -> str:
    """The line as it was before spec 086, byte for byte."""
    note = f'<span class="mizzey-order__note">{options}</span>' if options else ""
    return (
        '<li class="mizzey-order__item"><span class="mizzey-hub__thumb"><img></span>'
        '<div class="mizzey-order__item-text"><span class="mizzey-order__item-name">Shirt &quot;S&quot; &amp; co</span>'
        f'{note}<span class="mizzey-order__note">Qty <bdi dir="ltr" class="mizzey-order__numeric">1</bdi></span></div>'
        '<span class="mizzey-order__item-price">' + (
            '<span class="mizzey-order__money">EGP 5</span>' if ar else '<bdi dir="ltr" class="mizzey-order__money">EGP 5</bdi>') + "</span></li>"
    )


def linked(address: str, options: str = "", ar: bool = False) -> str:
    return plain(options, ar).replace(
        '<span class="mizzey-hub__thumb"><img></span>',
        f'<a class="mizzey-order__item-picture" href="{address}" tabindex="-1" aria-hidden="true"><span class="mizzey-hub__thumb"><img></span></a>',
    ).replace(
        '<span class="mizzey-order__item-name">Shirt &quot;S&quot; &amp; co</span>',
        f'<a class="mizzey-order__item-name" href="{address}">Shirt &quot;S&quot; &amp; co</a>',
    )


class OrderLineLinks(unittest.TestCase):
    maxDiff = None

    def test_a_simple_product_is_one_stop_named_by_the_product(self):
        self.assertEqual(linked("https://shop.test/kettle/"), line(1))

    def test_a_variation_opens_its_parent_with_the_ordered_options(self):
        self.assertEqual(linked("https://shop.test/shirt/?attribute_pa_colour=red&#038;attribute_pa_size=l", "red, l"), line(10, 11, RED))

    def test_a_variation_gone_or_switched_off_opens_the_parent_without_options(self):
        for variation in (99, 12):
            self.assertEqual(linked("https://shop.test/shirt/", "red, l"), line(10, variation, RED))

    def test_a_product_deleted_draft_or_hidden_leaves_the_line_as_it_was(self):
        for product in (98, 2, 3):
            self.assertEqual(plain(), line(product))

    def test_the_arabic_page_opens_the_arabic_product_with_its_own_options(self):
        self.assertEqual(linked("https://shop.test/ar/shirt/?attribute_pa_colour=red-ar&#038;attribute_pa_size=l-ar", "red, l", ar=True), line(10, 11, RED, ar=True))

    def test_the_arabic_page_without_a_published_translation_has_no_link(self):
        for product in (1, 30):
            self.assertEqual(plain(ar=True), line(product, ar=True))

    def test_the_name_hovers_as_the_carts_product_name_does(self):
        def rule(file: str, selector: str) -> str:
            css = (CSS / file).read_text(encoding="utf-8")
            return " ".join(css.split(selector + " {", 1)[1].split("}", 1)[0].split())

        self.assertEqual(rule("cart-only.css", "a.mizzey-cart__name:hover"), rule("account-order.css", "a.mizzey-order__item-name:hover"))


if __name__ == "__main__":
    unittest.main()
