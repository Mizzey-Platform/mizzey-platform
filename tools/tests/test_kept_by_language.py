"""An answer kept by language comes from a query that names its language (specs/054, 057, 036, 026).

WPML takes a query's language from `post_id` or `attachment_id` in the address before the page's own, so a query that
does not name it can be answered in the other language, and that answer is then kept for every visitor.
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

SRC = Path(__file__).resolve().parents[2] / "mizzey-site" / "src"

# file: (the method that keeps the answer, how it must name the language)
KEPT = {
    "Storefront/HeaderData.php": ("seen", "'lang' => $language"),
    "Storefront/Listing.php": ("bars", "'lang' => $language"),
    "Storefront/Promotions.php": ("all", "'lang' => $language"),
    "Marketing/ProductFeed.php": ("build", "'lang' => $lang"),
}


class KeptByLanguage(unittest.TestCase):
    def test_a_query_whose_answer_is_kept_by_language_names_it(self) -> None:
        for name, (method, lang) in KEPT.items():
            with self.subTest(name):
                body = re.search(rf"\n    (?:private|public) static function {method}\(.*?\n    \}}\n", (SRC / name).read_text(encoding="utf-8"), re.S)
                self.assertIsNotNone(body, f"{method}() is not where this check looks for it")
                query = re.search(r"(?:new \\WP_Query\(\[|->query\(|get_posts\(|wc_get_products\().*?\);", body.group(0), re.S)
                self.assertIsNotNone(query, "no query found")
                self.assertRegex(query.group(0), re.escape(lang) + r"\b")

    def test_the_counts_woocommerce_keeps_are_asked_for_by_language(self) -> None:
        """WooCommerce keeps its filter counts for a day under the query it was given. WCML marks the answer with the page's
        language, but a `post_id` in the address still has it counted in the other one: /shop/ then offered 7 of its 11
        categories to every visitor after it. The cache is off under WP_DEBUG, so a local site does not show it."""
        listing = (SRC / "Storefront/Listing.php").read_text(encoding="utf-8")
        named = re.search(r"\$vars\['lang'\] = \$language;", listing)
        self.assertIsNotNone(named, "the listing's query names no language")
        for call in re.finditer(r"self::(?:without|termGroup|priceGroup)\(\$(?:vars|data)", listing[listing.index("public static function view("):]):
            self.assertLess(named.start(), listing.index("public static function view(") + call.start())

    def test_a_new_one_is_added_here(self) -> None:
        """A file that keeps an answer by WPML's language and asks WordPress for posts is in the list above."""
        found = set()
        for path in SRC.rglob("*.php"):
            text = path.read_text(encoding="utf-8")
            if re.search(r"\b(?:set_transient|wp_cache_set|update_option)\(", text) and re.search(r"new \\WP_Query|\bget_posts\(|\bwc_get_products\(", text) \
                    and re.search(r"wpml_current_language|wpml_switch_language", text):
                found.add(path.relative_to(SRC).as_posix())
        self.assertEqual(set(), found - set(KEPT) - READ)


# Read by hand: what these keep is no query's answer by language.
READ = {
    "Catalogue/Import/CatalogueLoad.php",  # the state of its own run
    "Search/ProductSearch.php",  # the version of its log's table
    "Storefront/Preview.php",  # one staff member's own preview
}


if __name__ == "__main__":
    unittest.main()
