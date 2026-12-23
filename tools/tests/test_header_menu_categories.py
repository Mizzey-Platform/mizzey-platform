"""The header's category menu lists a top category only while the shopper can see a product in it (specs/054 AC-2).

WordPress's own count of a category also holds products kept out of the catalogue, and a translated category can keep an
old count, so `hide_empty` lets through a category whose page is empty. The menu asks for what can be seen instead: one
query for the whole tree, kept until a product or a category changes.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RUN = r"""
define('ABSPATH', __DIR__); define('HOUR_IN_SECONDS', 3600);
class WP_Term { public $count = 9; public $taxonomy = 'product_cat'; public function __construct(public int $term_id, public int $parent, public string $name) {} }
class WP_Query { public $request = ''; public function __construct($vars = []) { if ($vars) { $this->query($vars); } }
    public function query($vars) { $GLOBALS['vars'][] = $vars; $this->request = 'SELECT p.ID FROM p'; return []; } }
eval('namespace MizzeySite\\Storefront; final class CategoryImage { public static function id($i) { return 0; } public static function menuId($i) { return 0; } }');
// Per language: id => [parent, products a shopper can see]. 1 and 11 have some, 2 and 12 none, 3 and 13 only in a child.
$GLOBALS['cats'] = ['en' => [1 => [0, 4], 2 => [0, 0], 3 => [0, 0], 4 => [3, 2]], 'ar' => [11 => [0, 4], 12 => [0, 0], 13 => [0, 0], 14 => [13, 2]]];
$GLOBALS['language'] = 'en'; $GLOBALS['kept'] = []; $GLOBALS['hooks'] = []; $GLOBALS['vars'] = []; $GLOBALS['options'] = [];
$GLOBALS['wpdb'] = new class {
    public $term_taxonomy = 'tt'; public $term_relationships = 'tr'; public $last_error = ''; public $asked = 0; public $fails = false; public $sql = ''; public $during = null;
    public function get_results($sql) {
        $this->asked++; $this->sql = $sql;
        if ($this->during) { ($this->during)(); }
        if ($this->fails) { $this->last_error = 'gone away'; return []; }
        $rows = [];
        foreach ($GLOBALS['cats'][$GLOBALS['language']] as $id => [$parent, $seen]) { $rows[] = (object) ['term_id' => (string) $id, 'parent' => (string) $parent, 'shown' => $seen > 0 ? '1' : '0']; }
        return $rows;
    }
};
function add_action($hook, $call, $priority = 10, $args = 1) { $GLOBALS['hooks'][$hook][] = [$call, $args]; }
function add_filter() {} function remove_filter() {}
function fire($hook, ...$with) { foreach ($GLOBALS['hooks'][$hook] ?? [] as [$call, $args]) { $call(...array_slice($with, 0, $args)); } }
function apply_filters($hook, $value = null, $type = '') { if ('wpml_object_id' === $hook && 'product_cat' === $type) { return $value % 10 + ('ar' === $GLOBALS['language'] ? 10 : 0); } return 'wpml_current_language' === $hook ? $GLOBALS['language'] : ('wpml_default_language' === $hook ? '' : $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function get_transient($key) { return $GLOBALS['kept'][$key] ?? false; }
function set_transient($key, $value, $for = 0) { $GLOBALS['kept'][$key] = $value; }
function delete_transient($key) { unset($GLOBALS['kept'][$key]); }
function get_terms($args) { $found = [];
    foreach ($GLOBALS['cats'][$GLOBALS['language']] as $id => [$parent]) { if ($parent === $args['parent']) { $found[] = new WP_Term($id, $parent, "c$id"); } }
    return $found; }
function get_term($id) { $term = new WP_Term($id, 0, "c$id"); 99 === $id && $term->taxonomy = 'product_tag'; return $term; } function wp_get_attachment_image_url() { return ''; } function get_term_meta() { return ''; } function get_term_link($t) { return "/c{$t->term_id}/"; } function is_wp_error($x) { return false; }
function wc_get_product_visibility_term_ids() { return ['exclude-from-catalog' => 71, 'exclude-from-search' => 72, 'outofstock' => 73]; }
function get_post_type($post) { return $post->post_type; }
require $argv[1] . '/mizzey-site/src/Storefront/HeaderData.php';
use MizzeySite\Storefront\HeaderData;
HeaderData::register();
function tree($language) { $GLOBALS['language'] = $language; return array_column(HeaderData::categories(), 'id'); }
// Another page: nothing held in memory.
function page() { $class = new ReflectionClass(HeaderData::class); foreach ($class->getStaticProperties() as $name => $value) { $class->setStaticPropertyValue($name, []); } }
"""


def run(work: str):
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN + work, str(ROOT)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode or not done.stdout.startswith(("[", "{")):
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class HeaderMenuCategories(unittest.TestCase):
    def test_a_top_category_with_nothing_to_see_is_left_out_in_both_languages(self) -> None:
        self.assertEqual([[1, 3], [11, 13]], run("echo json_encode([tree('en'), tree('ar')]);"))

    def test_the_tree_costs_one_query_and_the_next_pages_none(self) -> None:
        self.assertEqual([1, 1, 1, 2, 2], run("""$asked = [];
            foreach (['en', 'en', 'page', 'en', 'ar', 'page', 'ar'] as $step) { if ('page' === $step) { page(); continue; } tree($step); $asked[] = $GLOBALS['wpdb']->asked; }
            echo json_encode($asked);"""))

    def test_it_follows_a_product_or_a_category_that_changes(self) -> None:
        for change in (
            "fire('set_object_terms', 5, [2], [2], 'product_cat', false, [])",
            "fire('set_object_terms', 5, ['x'], [71], 'product_visibility', false, [])",
            "$GLOBALS['options']['woocommerce_hide_out_of_stock_items'] = 'yes'; fire('set_object_terms', 5, ['x'], [73], 'product_visibility', false, [])",
            "fire('deleted_term_relationships', 5, [71], 'product_visibility')",
            "fire('transition_post_status', 'publish', 'draft', (object) ['post_type' => 'product'])",
            "fire('edited_product_cat', 2)", "fire('delete_product_cat', 2)", "fire('wpml_translation_update', [])",
            "fire('update_option_woocommerce_hide_out_of_stock_items', 'no', 'yes')",
        ):
            with self.subTest(change):
                self.assertEqual([[1, 3], [1, 2, 3]], run(f"$was = tree('en'); $GLOBALS['cats']['en'][2][1] = 1; {change}; echo json_encode([$was, tree('en')]);"))

    def test_a_save_that_moves_no_product_keeps_the_answer(self) -> None:
        self.assertEqual([1], run("""tree('en');
            fire('set_object_terms', 5, [2], [2], 'product_cat', false, [2]);
            fire('set_object_terms', 5, [8], [8], 'post_tag', false, []);
            fire('set_object_terms', 5, ['featured', 'rated-5', 'exclude-from-search'], [74, 75, 72], 'product_visibility', false, []);
            fire('set_object_terms', 5, ['outofstock'], [73], 'product_visibility', false, []);
            fire('deleted_term_relationships', 5, [73, 74], 'product_visibility');
            fire('transition_post_status', 'publish', 'publish', (object) ['post_type' => 'product']);
            fire('transition_post_status', 'publish', 'draft', (object) ['post_type' => 'post']);
            page(); tree('en'); echo json_encode([$GLOBALS['wpdb']->asked]);"""))

    def test_a_product_hidden_from_the_catalogue_or_out_of_stock_where_those_are_hidden_is_not_seen(self) -> None:
        asked = run("""tree('en'); page(); $GLOBALS['kept'] = []; $GLOBALS['options']['woocommerce_hide_out_of_stock_items'] = 'yes'; tree('en');
            echo json_encode(array_map(fn ($v) => [$v['post_type'], $v['post_status'], $v['tax_query'][0]['operator'], $v['tax_query'][0]['terms']], $GLOBALS['vars']));""")
        self.assertEqual([["product", "publish", "NOT IN", [71]], ["product", "publish", "NOT IN", [71, 73]]], asked)

    def test_the_query_names_its_language_so_the_address_cannot(self) -> None:
        self.assertEqual(["en", "ar"], run("tree('en'); tree('ar'); echo json_encode(array_map(fn ($v) => $v['lang'] ?? null, $GLOBALS['vars']));"))

    def test_the_query_counts_only_the_products_that_can_be_seen_and_only_categories(self) -> None:
        sql = " ".join(run("tree('en'); echo json_encode([$GLOBALS['wpdb']->sql]);")[0].split())
        self.assertIn("JOIN (SELECT p.ID FROM p) mzq ON mzq.ID = tr.object_id", sql)
        self.assertIn("WHERE tt.taxonomy = 'product_cat'", sql)
        self.assertIn("mzs.id IS NOT NULL AS shown", sql)

    def test_an_answer_with_nothing_to_see_at_all_is_neither_used_nor_kept(self) -> None:
        self.assertEqual([[1, 2, 3], [1, 3]], run("""$all = $GLOBALS['cats']['en'];
            foreach ($GLOBALS['cats']['en'] as &$cat) { $cat[1] = 0; } unset($cat);
            $was = tree('en'); page(); $GLOBALS['cats']['en'] = $all; echo json_encode([$was, tree('en')]);"""))

    def test_one_languages_answer_leaves_the_others_in_place(self) -> None:
        self.assertEqual([2], run("tree('en'); page(); tree('ar'); page(); tree('en'); page(); tree('ar'); echo json_encode([$GLOBALS['wpdb']->asked]);"))

    def test_an_answer_read_while_a_product_changed_is_not_kept_for_the_next_page(self) -> None:
        self.assertEqual([[1, 3], [1, 2, 3]], run("""$GLOBALS['wpdb']->during = function () { static $once = 0; $once++ || fire('edited_product_cat', 2); };
            $was = tree('en'); page(); $GLOBALS['cats']['en'][2][1] = 1; echo json_encode([$was, tree('en')]);"""))

    def test_a_failed_read_shows_the_menu_as_it_is_and_is_not_kept(self) -> None:
        self.assertEqual([[1, 2, 3], [1, 3]], run("$GLOBALS['wpdb']->fails = true; $was = tree('en'); page(); $GLOBALS['wpdb']->fails = false; $GLOBALS['wpdb']->last_error = ''; echo json_encode([$was, tree('en')]);"))

    def test_a_menu_link_to_a_category_with_nothing_to_see_is_left_out_and_comes_back_by_itself(self) -> None:
        # The bar and the phone's chips read staff's own menu (HeaderMenu): the same rule, on what is drawn only.
        self.assertEqual([["c1", "c3", "c4", "Sale", "Cart", "Tag"], ["c11", "c13", "c14", "Sale", "Cart", "Tag"], ["c1", "c3", "c2", "c4", "Sale", "Cart", "Tag"], True], run(MENU + """
            $was = $GLOBALS['menus']; $links = [bar('en'), bar('ar')];
            page(); $GLOBALS['cats']['en'][2][1] = 1; fire('set_object_terms', 5, [2], [2], 'product_cat', false, []);
            echo json_encode([...$links, bar('en'), $was === $GLOBALS['menus']]);"""))

    def test_a_menu_link_follows_its_category_to_the_pages_language(self) -> None:
        # One menu for both languages: its links name the English categories.
        self.assertEqual(["c1", "c3", "c4", "Sale", "Cart", "Tag"], run(MENU + "$GLOBALS['menus']['ar'] = $GLOBALS['menus']['en']; echo json_encode(bar('ar'));"))

    def test_the_menu_stays_whole_when_what_can_be_seen_is_not_known(self) -> None:
        self.assertEqual(["c1", "c3", "c2", "c4", "Sale", "Cart", "Tag"], run(MENU + "$GLOBALS['wpdb']->fails = true; echo json_encode(bar('en'));"))

    def test_the_footers_own_list_follows_the_same_rule(self) -> None:
        # Its columns are staff's menus too: the saved menu keeps the link, and only links to a category are asked about.
        self.assertEqual([["c1", "c3", "c4", "Sale", "Cart", "Tag"], ["c11", "c13", "c14", "Sale", "Cart", "Tag"], ["c1", "c3", "c2", "c4", "Sale", "Cart", "Tag"]], run(MENU + FOOTER + """
            $links = [foot('en'), foot('ar')];
            page(); $GLOBALS['cats']['en'][2][1] = 1; fire('set_object_terms', 5, [2], [2], 'product_cat', false, []);
            echo json_encode([...$links, foot('en')]);"""))


FOOTER = r"""
require $argv[1] . '/mizzey-theme/inc/footer.php';
function foot($language) { $GLOBALS['language'] = $language; return array_column(\MizzeySite\Theme\Footer\menu_links(new WP_Post()), 'label'); }
"""

# Staff's menu, one per language: 1, the empty 2 with 3's child 4 in its submenu, 3, then links of other kinds.
MENU = r"""
class WP_Post { public $post_type = 'wp_navigation'; public $post_status = 'publish'; public $post_content = ''; public $ID = 7; }
function wp_strip_all_tags($t) { return strip_tags($t); }
function get_posts() { return [new WP_Post()]; } function get_post() { return new WP_Post(); }
function parse_blocks() { return $GLOBALS['menus'][$GLOBALS['language']]; }
function item($label, $attrs = [], $inner = []) { return ['blockName' => $inner ? 'core/navigation-submenu' : 'core/navigation-link', 'attrs' => $attrs + ['label' => $label, 'url' => "/$label/"], 'innerBlocks' => $inner]; }
function cat($id, $inner = []) { return item("c$id", ['kind' => 'taxonomy', 'type' => 'product_cat', 'id' => $id], $inner); }
foreach (['en' => 0, 'ar' => 10] as $language => $n) {
    $GLOBALS['menus'][$language] = [cat($n + 1), cat($n + 3), cat($n + 2, [cat($n + 4)]), item('Sale', ['kind' => 'custom']), item('Cart', ['kind' => 'post-type', 'id' => 2]), item('Tag', ['kind' => 'taxonomy', 'type' => 'product_tag', 'id' => 99])];
}
require $argv[1] . '/mizzey-site/src/Storefront/HeaderMenu.php';
function bar($language) { $GLOBALS['language'] = $language; return array_column(\MizzeySite\Storefront\HeaderMenu::links(), 'label'); }
"""


if __name__ == "__main__":
    unittest.main()
