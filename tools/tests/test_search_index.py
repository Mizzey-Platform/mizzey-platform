"""What a search index row holds of a product in two languages, and what a search asks of it (specs/058, AC-8; SRCH-06a).

`SearchText` and `ProductSearch` build the row, the condition and the order without WordPress: the files are loaded with
the few functions they call standing in, and the pure methods are called.
"""

from __future__ import annotations

import json
import shutil
import sqlite3
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SEARCH = ROOT / "mizzey-site" / "src" / "Search"

RUN = r"""
define('ABSPATH', __DIR__);
function wp_strip_all_tags($t) { return strip_tags($t); }
function remove_accents($t) { return $t; }
function get_option($name, $default = false) { return ['mizzey_search_schema' => $GLOBALS['schema'], 'mizzey_search_synonyms' => "omega, omiga, اوميجا, اوميغا\nlonely\nomega 3, omega3\nstrap, حزام\nvitamin, vitmin, فيتامين\nfish oil, زيت السمك\n" . implode(', ', array_map(fn ($i) => chr(97 + $i) . 'one', range(0, 19))) . "\n" . implode(', ', array_map(fn ($i) => chr(97 + $i) . 'two', range(0, 19)))][$name] ?? $default; }
function update_option($n, $v, $a = null) { $GLOBALS['kept'][$n] = $v; return true; }
function is_admin() { return false; }
class WP_Query { public $q; function __construct($q) { $this->q = $q; } function get($k) { return $this->q[$k] ?? ''; } }
$GLOBALS['wpdb'] = new class {
    public $prefix = 'x_'; public $posts = 'x_posts';
    function esc_like($t) { return addcslashes($t, '_%\\'); }
    function prepare($sql, ...$args) {
        return preg_replace_callback('/%[sdi]/', function ($m) use (&$args) {
            $a = array_shift($args);
            return $m[0] === '%s' ? "'" . addslashes($a) . "'" : ($m[0] === '%i' ? "`$a`" : (string) (int) $a);
        }, $sql);
    }
};
$GLOBALS['schema'] = '3';
foreach (['Normalise', 'Synonyms', 'SearchText', 'SearchIndex', 'ProductSearch', 'SynonymAdditions'] as $file) { require $argv[1] . '/' . $file . '.php'; }
use MizzeySite\Search\{Normalise, ProductSearch, SearchText, SynonymAdditions, Synonyms};
$term = fn ($id, $parent, $name, $trid, $lang, $tax = 'product_cat') => ['id' => $id, 'taxonomy' => $tax, 'parent' => $parent, 'name' => $name, 'trid' => $trid, 'language' => $lang];
$terms = [11 => $term(1, 0, 'Health', 100, 'en'), 12 => $term(2, 1, 'Supports', 101, 'en'), 21 => $term(3, 0, 'صحة', 100, 'ar'), 22 => $term(4, 3, 'دعامات', 101, 'ar'),
    31 => $term(5, 0, 'Lumina', 102, 'en', 'product_brand'), 32 => $term(6, 0, 'لومينا', 102, 'ar', 'product_brand'), 41 => $term(7, 0, 'Alone', 0, 'en'), 42 => $term(8, 0, 'Loose', 0, 'ar')];
$out = [
    'row'     => SearchText::row(5, 'en', 9, ['Knee <b>Belt</b>', 'Soft'], ['AB-1', ''], ['Health', 'Lumina'], ['حِزام الركبة', 'Knee Belt'], ['صحة', 'Lumina']),
    'names'   => array_values(SearchText::names([12, 31], $terms)),
    'others'  => array_values(SearchText::names(SearchText::translationsOf([12, 31, 41], $terms), $terms)),
    'holds'   => [ProductSearch::holds('knee braces', 'دعامات الركبه', ['braces']), ProductSearch::holds('knee braces', 'دعامات الركبه', ['دعامات']), ProductSearch::holds('knee braces', 'دعامات الركبه', ['دعامات knee']), ProductSearch::holds('knee braces', 'دعامات الركبه', ['دعامات serum']), ProductSearch::holds('knee braces', 'دعامات الركبه', ['braces knee'])],
    'mixed'   => ProductSearch::condition('حزام knee'),
    'letter'  => ProductSearch::condition('x'),
    'phrases' => ProductSearch::phrases('اوميجا'),
    'typo'    => ProductSearch::phrases('omegaa'),
    'order'   => ProductSearch::orderby('', new WP_Query(['s' => 'belt', 'post_type' => 'product'])),
    'listorder' => ProductSearch::orderby('', new WP_Query(['s' => 'omiga', 'post_type' => 'product'])),
    'parse'   => Synonyms::parse("A , a ،  Bé \nalone\nاب، أب\n , "),
    'dotted'  => [Normalise::text('e.l.f. Halo'), Normalise::text('e.l.f'), Normalise::text('E.L.F.'), Normalise::text('Liquid I.V. 3.5oz'), Normalise::text('end. Start')],
    'c'       => ProductSearch::condition('vitmin c'),
    'elf'     => ProductSearch::condition('elf'),
    'elftype' => ProductSearch::condition('elf', true),
    'mug'     => ProductSearch::condition('mug'),
    'whole'   => [ProductSearch::wholes('mug'), ProductSearch::wholes('شعر'), ProductSearch::wholes('c'), ProductSearch::wholes('d3'), ProductSearch::wholes('بن')],
    'tally'   => ProductSearch::tally(['mug', 'elf', 'vitamin c', 'vitmin', 'belt omega', 'حزام اوميجا', 'b0x', 'nothing', 'شعر', 'c']),
    'tally0'  => ProductSearch::tally([implode(' ', array_map(static fn ($i) => "word{$i}", range(1, 130)))]),
    'stored'  => [array_keys($GLOBALS['kept'] ?? []), count($GLOBALS['kept']['mizzey_search_synonyms_compiled']['read'] ?? [])],
    'short'   => ProductSearch::condition('روج'),
    'oilcat'  => [ProductSearch::holds('foil', '', ['oil']), ProductSearch::holds('hair oil', '', ['oil']), ProductSearch::holds('haircare', '', ['hai'])],
    'two'     => Synonyms::alternatives('حزام اوميجا'),
    'mixtwo'  => ProductSearch::condition('vitmin حزام'),
    'many'    => count(Synonyms::alternatives('aone btwo')),
    'offered' => [Synonyms::offered('latin'), Synonyms::offered('ar')],
    'also'    => Synonyms::also('vitmin c'),
    'problem' => Synonyms::problems("a one, b one\nalone\nاب، أب\nc one, A One\n\n"),
    'words'   => array_keys(SynonymAdditions::wordsOf('sara 01012345678 7amam abc collagan')),
    'pairs'   => SynonymAdditions::pairs(['collagan', 'colagin', 'bilt', 'bxlx', 'zzzzzzz', 'كولاجبن', 'serun', 'omegaa'], array_fill_keys(['collagen', 'belt', 'كولاجين', 'serum', 'omegas'], true), ['omega' => true]),
    'arabic'  => [Normalise::text('الحزام'), Normalise::text('حزام'), Normalise::text('والحزام'), Normalise::text('حزامٌ')],
];
$GLOBALS['schema'] = '1';
$out['before'] = ProductSearch::condition('belt') . ProductSearch::orderby('', new WP_Query(['s' => 'belt', 'post_type' => 'product']));
echo json_encode($out, JSON_UNESCAPED_UNICODE);
"""


class SearchIndexTest(unittest.TestCase):
    out: dict = {}

    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        done = subprocess.run([php, "-r", RUN, SEARCH.as_posix()], capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0 or not done.stdout.startswith("{"):
            raise AssertionError(done.stderr or done.stdout)
        cls.out = json.loads(done.stdout)

    def test_a_row_holds_the_other_languages_names_and_not_its_own_twice(self) -> None:
        self.assertEqual({"product_id": 5, "language": "en", "trid": 9, "title": "knee belt", "body": "soft",
                          "sku": " ab-1 ", "terms": "health lumina", "other_title": "حزام الركبه", "other_terms": "صحه"},
                         self.out["row"])

    def test_a_category_comes_with_its_parents_in_both_languages(self) -> None:
        self.assertEqual(["Supports", "Health", "Lumina"], self.out["names"])
        self.assertEqual({"صحة", "دعامات", "لومينا"}, set(self.out["others"]))

    def test_terms_without_a_translation_group_are_not_each_others_translation(self) -> None:
        self.assertNotIn("Loose", self.out["others"])

    def test_a_term_is_suggested_by_its_own_name_first_then_its_translations_then_both(self) -> None:
        self.assertEqual([1, 2, 3, 0, 0], self.out["holds"])

    def test_every_word_is_found_in_either_language(self) -> None:
        groups = self.out["mixed"].split(" AND ")
        for word in ("حزام", "knee"):
            mine = [g for g in groups if f"'%{word}%'" in g]
            self.assertGreaterEqual(len(mine), 1, self.out["mixed"])
            for column in ("title", "terms", "sku", "body", "other_title", "other_terms"):
                self.assertIn(f"mzs.`{column}` LIKE '%{word}%'", mine[0])

    def test_one_letter_finds_nothing_but_an_exact_sku(self) -> None:
        self.assertEqual(" AND (mzs.sku LIKE '% x %') ", self.out["letter"])

    def test_a_group_is_read_whatever_the_language_of_the_form_typed(self) -> None:
        self.assertEqual({"اوميجا", "omega", "omiga", "اوميغا"}, set(self.out["phrases"]))

    def test_no_typo_tolerance(self) -> None:
        self.assertEqual(["omegaa"], self.out["typo"])

    def test_the_stores_own_language_comes_first_in_each_kind_of_match(self) -> None:
        order = self.out["order"]
        places = [order.index(f"{c} LIKE '{v}' THEN") for c, v in (
            ("mzs.`title`", "belt"), ("mzs.`other_title`", "belt"), ("mzs.`title`", "belt%"), ("mzs.`other_title`", "belt%"),
            ("CONCAT(' ', mzs.`title`, ' ')", "% belt %"), ("CONCAT(' ', mzs.`other_title`, ' ')", "% belt %"),
            ("mzs.`title`", "%belt%"), ("mzs.`other_title`", "%belt%"), ("mzs.`terms`", "%belt%"), ("mzs.`other_terms`", "%belt%"))]
        self.assertEqual(sorted(places), places)

    def test_the_words_typed_come_before_a_form_of_the_list(self) -> None:
        order = self.out["listorder"]
        self.assertLess(order.index("mzs.`other_title` LIKE '%omiga%'"), order.index("LIKE '% omega %'"))

    def test_the_table_before_this_version_is_still_read(self) -> None:
        self.assertNotIn("other_", self.out["before"])

    def test_the_lists_lines(self) -> None:
        self.assertEqual([["a", "bé"]], self.out["parse"])

    def test_a_dotted_abbreviation_is_one_word(self) -> None:
        self.assertEqual(["elf halo", "elf", "elf", "liquid iv 3 5oz", "end start"], self.out["dotted"])

    def test_a_letter_after_a_word_is_looked_for_as_a_word(self) -> None:
        self.assertIn("CONCAT(' ', mzs.`title`, ' ') LIKE '% c %'", self.out["c"])
        self.assertIn("'%vitamin%'", self.out["c"])
        self.assertNotIn("mzs.sku LIKE '% c%'", self.out["c"])

    def test_a_short_word_is_a_whole_word(self) -> None:
        self.assertIn("LIKE '% elf %'", self.out["elf"])
        self.assertNotIn("LIKE '%elf%' OR", self.out["elf"])
        self.assertIn("LIKE '% elf%'", self.out["elftype"])
        self.assertIn("LIKE '% الروج %'", self.out["short"])
        self.assertEqual([0, 1, 1], self.out["oilcat"])

    def test_a_short_word_and_its_attached_forms(self) -> None:
        self.assertIn("LIKE '% mugs %'", self.out["mug"])
        self.assertEqual([["mug", "mugs", "muges"], ["شعر", "الشعر", "والشعر", "بالشعر", "للشعر", "لشعر", "بشعر", "وشعر"], ["c"], ["d3"], ["بن", "البن", "والبن", "بالبن", "للبن"]],
                         self.out["whole"])

    def tallied(self, tally, rows):
        masks, sums = tally
        db = sqlite3.connect(":memory:")
        db.execute("CREATE TABLE x (t TEXT, s TEXT)")
        db.executemany("INSERT INTO x VALUES (?, ?)", rows)
        counts = ", ".join(f"SUM(CASE WHEN {c} THEN 1 ELSE 0 END)" for c in sums)
        return list(db.execute(f"SELECT {counts} FROM (SELECT {', '.join(masks)} FROM x) y").fetchone())

    def test_counting_in_the_database_finds_what_the_condition_finds(self) -> None:
        texts = ["two mugs vitamin c", "wall shelf vitamin capsules", "omega strap belt", "belt only بلسم للشعر", "elf glow مشعر"]
        skus = [" ab-1 ", " b0x-2 ", " cb0x ", " d ", " e "]
        rows = [(f" {text} ", sku) for text, sku in zip(texts, skus)]
        self.assertEqual([1, 1, 1, 2, 1, 1, 1, 0, 1, 0], self.tallied(self.out["tally"], rows))

    def test_each_word_is_asked_once_however_many_there_are(self) -> None:
        words = [f"word{i}" for i in range(1, 131)]
        masks, _ = self.out["tally0"]
        self.assertEqual(3, len(masks))
        self.assertEqual(1, "".join(masks).count("'word77'") // 2)
        self.assertEqual([1], self.tallied(self.out["tally0"], [(" ".join(words), ""), (" ".join(words[:-1]), "")]))

    def test_the_list_is_kept_compiled(self) -> None:
        self.assertEqual([["mizzey_search_synonyms_compiled"], 7], self.out["stored"])

    def test_two_listed_words_are_translated_together(self) -> None:
        self.assertIn("strap omega", self.out["two"])
        for word in ("vitamin", "strap"):
            self.assertIn(f"'%{word}%'", self.out["mixtwo"])
        self.assertLessEqual(self.out["many"], 64)

    def test_only_the_first_form_of_each_script_is_offered(self) -> None:
        self.assertEqual(["omega", "omega 3", "strap", "vitamin", "fish oil", "aone", "atwo"], self.out["offered"][0])
        self.assertEqual(["اوميجا", "حزام", "فيتامين", "زيت السمك"], self.out["offered"][1])
        self.assertEqual(["vitamin", "فيتامين"], self.out["also"])

    def test_the_lines_that_need_a_look(self) -> None:
        self.assertEqual([{"line": 2, "form": "alone", "other": 0}, {"line": 3, "form": "اب", "other": 0},
                          {"line": 4, "form": "A One", "other": 1}], self.out["problem"])

    def test_a_suggested_addition_is_a_word_of_letters_only(self) -> None:
        self.assertEqual(["sara", "collagan"], self.out["words"])

    def test_the_nearest_word_within_the_distance_and_the_script(self) -> None:
        self.assertEqual({"collagan": "collagen", "colagin": "collagen", "bilt": "belt", "كولاجبن": "كولاجين", "serun": "serum",
                          "omegaa": "omega"}, {p["word"]: p["near"] for p in self.out["pairs"]})

    def test_no_stemming(self) -> None:
        self.assertEqual(["الحزام", "حزام", "والحزام", "حزام"], self.out["arabic"])


if __name__ == "__main__":
    unittest.main()
