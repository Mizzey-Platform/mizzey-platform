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
class WP_Term { public $count = 9; public function __construct(public int $term_id, public int $parent, public string $name) {} }
class WP_Query { public $request = ''; public function __construct($vars = []) { if ($vars) { $this->query($vars); } }
    public function query($vars) { $GLOBALS['vars'][] = $vars; $this->request = 'SELECT p.ID FROM p'; return []; } }
eval('namespace MizzeySite\\Storefront; final class CategoryImage { public static function id($i) { return 0; } public static function menuId($i) { return 0; } }');
// Per language: id => [parent, products a shopper can see]. 1 and 11 have some, 2 and 12 none, 3 and 13 only in a child.
$GLOBALS['cats'] = ['en' => [1 => [0, 4], 2 => [0, 0], 3 => [0, 0], 4 => [3, 2]], 'ar' => [11 => [0, 4], 12 => [0, 0], 13 => [0, 0], 14 => [13, 2]]];
$GLOBALS['language'] = 'en'; $GLOBALS['kept'] = []; $GLOBALS['hooks'] = []; $GLOBALS['vars'] = []; $GLOBALS['options'] = [];
$GLOBALS['wpdb'] = new class {
    public $term_taxonomy = 'tt'; public $term_relationships = 'tr'; public $last_error = ''; public $asked = 0; public $fails = false;
    public function get_results($sql) {
        $this->asked++;
        if ($this->fails) { $this->last_error = 'gone away'; return []; }
        $rows = [];
        foreach ($GLOBALS['cats'][$GLOBALS['language']] as $id => [$parent, $seen]) { $rows[] = (object) ['term_id' => (string) $id, 'parent' => (string) $parent, 'shown' => $seen > 0 ? '1' : '0']; }
        return $rows;
    }
};
function add_action($hook, $call, $priority = 10, $args = 1) { $GLOBALS['hooks'][$hook][] = [$call, $args]; }
function add_filter() {} function remove_filter() {}
function fire($hook, ...$with) { foreach ($GLOBALS['hooks'][$hook] ?? [] as [$call, $args]) { $call(...array_slice($with, 0, $args)); } }
function apply_filters($hook, $value = null) { return 'wpml_current_language' === $hook ? $GLOBALS['language'] : ('wpml_default_language' === $hook ? '' : $value); }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function get_transient($key) { return $GLOBALS['kept'][$key] ?? false; }
function set_transient($key, $value, $for) { $GLOBALS['kept'][$key] = $value; }
function delete_transient($key) { unset($GLOBALS['kept'][$key]); }
function get_terms($args) { $found = [];
    foreach ($GLOBALS['cats'][$GLOBALS['language']] as $id => [$parent]) { if ($parent === $args['parent']) { $found[] = new WP_Term($id, $parent, "c$id"); } }
    return $found; }
function get_term($id) { return null; } function get_term_meta() { return ''; } function get_term_link($t) { return "/c{$t->term_id}/"; } function is_wp_error($x) { return false; }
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
            fire('transition_post_status', 'publish', 'publish', (object) ['post_type' => 'product']);
            fire('transition_post_status', 'publish', 'draft', (object) ['post_type' => 'post']);
            page(); tree('en'); echo json_encode([$GLOBALS['wpdb']->asked]);"""))

    def test_a_product_hidden_from_the_catalogue_or_out_of_stock_where_those_are_hidden_is_not_seen(self) -> None:
        asked = run("""tree('en'); page(); $GLOBALS['kept'] = []; $GLOBALS['options']['woocommerce_hide_out_of_stock_items'] = 'yes'; tree('en');
            echo json_encode(array_map(fn ($v) => [$v['post_type'], $v['post_status'], $v['tax_query'][0]['operator'], $v['tax_query'][0]['terms']], $GLOBALS['vars']));""")
        self.assertEqual([["product", "publish", "NOT IN", [71]], ["product", "publish", "NOT IN", [71, 73]]], asked)

    def test_a_failed_read_shows_the_menu_as_it_is_and_is_not_kept(self) -> None:
        self.assertEqual([[1, 2, 3], [1, 3]], run("$GLOBALS['wpdb']->fails = true; $was = tree('en'); page(); $GLOBALS['wpdb']->fails = false; $GLOBALS['wpdb']->last_error = ''; echo json_encode([$was, tree('en')]);"))


if __name__ == "__main__":
    unittest.main()
