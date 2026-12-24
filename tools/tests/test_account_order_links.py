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
/* As WooCommerce's get_formatted_meta_data(), which it asks: the line's own keys and values are decoded where they stand. */
namespace MizzeySite\Checkout { final class OrderWords { public static function item($line): array {
    $line->chosen = array_combine(array_map('rawurldecode', array_keys($line->chosen)), array_map('rawurldecode', $line->chosen));
    return ['Shirt "S" & co', implode(', ', $line->chosen)];
} } }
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
    $known = 'product' === substr($rest[0], 0, 7) ? $GLOBALS['translations'] : $GLOBALS['term_translations'];
    return $known[$value] ?? (($rest[1] ?? false) ? $value : null);
}
/* As WordPress keeps them: a taxonomy by its decoded name, a term by its encoded slug. */
function taxonomy_exists($name) { return in_array($name, ['pa_colour', 'pa_size', 'pa_مقاس'], true); }
class WP_Term { public function __construct(public int $term_id, public string $slug) {} }
$GLOBALS['terms'] = [101 => 's', 102 => 'm', 103 => 'l', 104 => '%d9%83%d8%a8%d9%8a%d8%b1', 201 => 's-ar', 203 => 'l-ar', 204 => 'large'];
$GLOBALS['term_translations'] = [101 => 201, 103 => 203, 104 => 204];
function get_term($id, $taxonomy) { return isset($GLOBALS['terms'][$id]) ? new WP_Term($id, $GLOBALS['terms'][$id]) : null; }
/* As WPML: the lookup by slug knows the terms of the page's language only. */
function get_term_by($field, $slug, $taxonomy) { $id = array_search($slug, $GLOBALS['terms'], true); return $id > 200 ? get_term($id, $taxonomy) : false; }
$GLOBALS['wpdb'] = new class { public $terms = 'terms'; public $term_taxonomy = 'tt';
    public function prepare($sql, ...$values) { return $values; }
    public function get_var($values) { return taxonomy_exists($values[0]) ? (array_search($values[1], $GLOBALS['terms'], true) ?: null) : null; } };
class WC_Product_Attribute { public function __construct(private array $options) {} public function get_options() { return $this->options; } }
class WC_Order { public function get_currency() { return 'EGP'; } public function get_item_subtotal(...$a) { return 5; } }
class WC_Product {
    public function __construct(public int $id, public array $d) {}
    public function get_id() { return $this->id; }
    public function get_status() { return $this->d['status'] ?? 'publish'; }
    /* A member of staff sees a draft too, as WooCommerce's own is_viewable() lets them. */
    public function is_visible() { return 'hidden' !== ($this->d['shown'] ?? ''); }
    public function get_permalink($item = null) { return 'https://shop.test/' . $this->d['slug'] . '/'; }
    public function get_attributes() { return array_map(static fn ($options) => new WC_Product_Attribute($options), $this->d['own'] ?? []); }
}
/* As WooCommerce's: the options come from an order line, from a list given as 'variation', or are the variation's own; an open one is left out. */
class WC_Product_Variation extends WC_Product {
    public function get_variation_attributes() { return $this->d['options']; }
    public function get_permalink($item = null) {
        // The names of a line are encoded again, its values are taken as they stand.
        $line = is_object($item) ? array_combine(array_map(static fn ($key) => strtolower(rawurlencode(rawurldecode($key))), array_keys($item->chosen)), $item->chosen) : [];
        $chosen = array_filter($line ?: (($item['variation'] ?? []) ?: $this->d['options']), 'strlen');
        return wc_get_product($this->d['parent'])->get_permalink() . ($chosen ? '?' . http_build_query($chosen) : '');
    }
}
class WC_Order_Item_Product {
    public function __construct(private int $product, private int $variation, public array $chosen) {}
    public function get_product_id() { return $this->product; }
    public function get_meta($key) { return $this->chosen['attribute_' . $key] ?? ''; }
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
        40 => ['slug' => 'cap'], 41 => ['parent' => 40, 'options' => ['attribute_pa_colour' => 'red', 'attribute_pa_size' => '']],
        50 => ['slug' => 'ar/cap'], 51 => ['parent' => 50, 'options' => ['attribute_pa_colour' => 'red-ar', 'attribute_pa_size' => '']],
        60 => ['slug' => 'mug', 'own' => ['print' => ['Sun', 'Moon']]], 61 => ['parent' => 60, 'options' => ['attribute_print' => '']],
        70 => ['slug' => 'ar/mug', 'own' => ['print' => ['Sun-ar', 'Moon-ar']]], 71 => ['parent' => 70, 'options' => ['attribute_print' => '']],
        80 => ['slug' => 'pen', 'own' => ['print' => ['Sun', 'Moon', 'Star']]], 81 => ['parent' => 80, 'options' => ['attribute_print' => '']],
        90 => ['slug' => 'ar/pen', 'own' => ['print' => ['Moon-ar', 'Star-ar']]], 91 => ['parent' => 90, 'options' => ['attribute_print' => '']],
        100 => ['slug' => 'tee'], 101 => ['parent' => 100, 'options' => ['attribute_pa_colour' => '%d8%a3%d8%ad%d9%85%d8%b1']],
        110 => ['slug' => 'sock'], 111 => ['parent' => 110, 'options' => ['attribute_pa_%d9%85%d9%82%d8%a7%d8%b3' => '']],
        120 => ['slug' => 'ar/sock'], 121 => ['parent' => 120, 'options' => ['attribute_pa_%d9%85%d9%82%d8%a7%d8%b3' => '']],
        30 => ['slug' => 'jug'], 31 => ['slug' => 'ar/jug', 'status' => 'draft'],
    ];
    if (! isset($all[$id])) { return false; }
    return isset($all[$id]['parent']) ? new WC_Product_Variation($id, $all[$id]) : new WC_Product($id, $all[$id]);
}
$GLOBALS['translations'] = [10 => 20, 11 => 21, 30 => 31, 40 => 50, 41 => 51, 60 => 70, 61 => 71, 80 => 90, 81 => 91, 110 => 120, 111 => 121];
[$inc, $case] = [$argv[1], json_decode($argv[2], true)];
$GLOBALS['ar'] = $case['ar'];
if (is_file($inc . '/../../mizzey-site/src/Checkout/OrderedOptions.php')) { require $inc . '/../../mizzey-site/src/Checkout/OrderedOptions.php'; }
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

    def test_an_open_option_is_kept_in_the_words_of_the_page_when_they_are_known(self):
        cap = {"attribute_pa_colour": "red", "attribute_pa_size": "l"}
        self.assertEqual(linked("https://shop.test/cap/?attribute_pa_colour=red&#038;attribute_pa_size=l", "red, l"), line(40, 41, cap))
        self.assertEqual(linked("https://shop.test/ar/cap/?attribute_pa_colour=red-ar&#038;attribute_pa_size=l-ar", "red, l", ar=True), line(40, 41, cap, ar=True))
        self.assertEqual(linked("https://shop.test/ar/mug/?attribute_print=Moon-ar", "Moon", ar=True), line(60, 61, {"attribute_print": "Moon"}, ar=True))

    def test_an_option_whose_slug_is_arabic_is_the_one_the_product_page_knows(self):
        # The store keeps the encoded slug, and the product page takes only that: the address encodes its "%" once more.
        red, large = "%d8%a3%d8%ad%d9%85%d8%b1", "%d9%83%d8%a8%d9%8a%d8%b1"
        self.assertEqual(linked("https://shop.test/tee/?attribute_pa_colour=" + red.replace("%", "%25"), "أحمر"), line(100, 101, {"attribute_pa_colour": red}))
        self.assertEqual(linked("https://shop.test/ar/cap/?attribute_pa_colour=red-ar&#038;attribute_pa_size=large", "red, كبير", ar=True),
                         line(40, 41, {"attribute_pa_colour": "red", "attribute_pa_size": large}, ar=True))

    def test_an_open_option_of_an_attribute_named_in_arabic_is_kept(self):
        size = "attribute_pa_%d9%85%d9%82%d8%a7%d8%b3"
        self.assertEqual(linked(f"https://shop.test/ar/sock/?{size.replace('%', '%25')}=l-ar", "l", ar=True), line(110, 111, {size: "l"}, ar=True))

    def test_the_store_loads_the_service_the_link_asks(self) -> None:
        # The plugin names each of its files: a class that is not named would end the order's page.
        self.assertIn("require_once __DIR__ . '/src/Checkout/OrderedOptions.php';",
                      (ROOT / "mizzey-site" / "mizzey-site.php").read_text(encoding="utf-8"))

    def test_an_open_option_with_no_known_words_is_left_out_of_the_link(self):
        for size in ("m", "gone"):
            cap = {"attribute_pa_colour": "red", "attribute_pa_size": size}
            self.assertEqual(linked("https://shop.test/ar/cap/?attribute_pa_colour=red-ar", f"red, {size}", ar=True), line(40, 41, cap, ar=True))
        for product, variation, option in ((60, 61, "Star"), (80, 81, "Moon")):
            address = {60: "ar/mug", 80: "ar/pen"}[product]
            self.assertEqual(linked(f"https://shop.test/{address}/", option, ar=True), line(product, variation, {"attribute_print": option}, ar=True))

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
