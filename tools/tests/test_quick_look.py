"""Quick Look is a gift that can be taken away in one step, and follows the rules of spec 066 (slice 11; D-26, K-3, K-4).

The browser test (t138) proves it on a running site; this check reads the code as checked in and fails when:

- turning it off takes more than the one line that registers it: another file names its class, its modules or its
  control, or its control is in the card's own markup (D-26: a recorded gift, removable);
- its answer holds anything of one visitor's, or is kept without being asked for again (a price or a stock change shows
  at the next opening);
- it has a buying logic of its own: the options, the price, the quantity and the add are the product page's script's;
- its stylesheet holds a literal colour, size, time or font, or a physical side (K-3, AC-14), or a focus ring that is
  not for the keyboard (the owner, 26 November 2026);
- its scripts show a sentence of their own (NFR-04a), need a build, or the one a page loads grows past its few bytes;
- a word it shows has no Arabic translation, or Store words would list it in no place of the shop (K-4, SSC-01).
"""

from __future__ import annotations

import gzip
import re
import unittest
from pathlib import Path

from tools.release_pack import trim_comments
from tools.tests.test_product_card import TRANSLATED, po_translations
from tools.tests.test_section_library import untranslated_sentences
from tools.tests.test_theme_tokens import literal_values, physical_sides

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
CLASS = SITE / "src" / "Storefront" / "ProductQuickLook.php"
FOLDER = SITE / "src" / "Storefront" / "quick-look"
BUY = SITE / "src" / "Storefront" / "product" / "buy" / "view.js"


class ItIsTakenAwayInOneStep(unittest.TestCase):
    def test_one_line_registers_it_and_no_other_code_knows_it(self) -> None:
        main = (SITE / "mizzey-site.php").read_text(encoding="utf-8")
        self.assertEqual(1, main.count("ProductQuickLook::register();"))
        self.assertEqual(1, main.count("ProductQuickLook.php"))
        others = []
        for path in [*(SITE / "src").rglob("*"), *(SITE / "assets").rglob("*"), *(ROOT / "mizzey-theme").rglob("*")]:
            if path.suffix not in (".php", ".js", ".css", ".html") or path == CLASS or FOLDER in path.parents:
                continue
            code = re.sub(r"/\*.*?\*/|^\s*//[^\n]*", "", path.read_text(encoding="utf-8"), flags=re.S | re.M)
            # The two sizes of its window are design tokens, as every size is.
            code = re.sub(r"--mizzey-overlay-quick-look[a-z-]*", "", code)
            if re.search(r"QuickLook|quick-look|mizzey-look", code):
                others.append(path.name)
        self.assertEqual([], others)


class TheAnswerIsTheSameForEveryVisitor(unittest.TestCase):
    def setUp(self) -> None:
        self.code = re.sub(r"/\*.*?\*/|//[^\n]*", "", CLASS.read_text(encoding="utf-8"), flags=re.S)

    def test_nothing_of_a_visitors_is_read(self) -> None:
        for personal in (r"nonce", r"Wishlist", r"->cart\b", r"->session\b", r"get_current_user_id", r"current_user_can", r"is_user_logged_in", r"_COOKIE"):
            self.assertIsNone(re.search(personal, self.code), personal)

    def test_it_is_public_kept_and_asked_for_again(self) -> None:
        self.assertIn("'Cache-Control', 'public,no-cache'", self.code)
        self.assertIn("'ETag'", self.code)
        self.assertIn("if_none_match", self.code)


class TheBuyingIsTheProductPages(unittest.TestCase):
    def setUp(self) -> None:
        self.js = (FOLDER / "look.js").read_text(encoding="utf-8")

    def test_no_second_copy_of_the_buying(self) -> None:
        for own in ("add-item", "variations", "attributes.map", "minInlineSize", "items_count", "mizzey-cart-changed"):
            self.assertNotIn(own, self.js, own)
        self.assertIn("import( 'mizzey-product-buy-view-script-module' )", self.js)
        self.assertIn("export function start(", BUY.read_text(encoding="utf-8"))

    def test_nothing_is_said_added_before_the_answer(self) -> None:
        # The line is written only in answer to the product page's script, which speaks after the server.
        self.assertEqual(1, self.js.count("el.addEventListener( 'mizzey-said'"))
        self.assertEqual(3, len(re.findall(r"\bsay\( el\b", self.js)), "the function, the add's answer and the heart's refusal")


class StylesAndScripts(unittest.TestCase):
    def test_tokens_and_logical_sides(self) -> None:
        css = (FOLDER / "look.css").read_text(encoding="utf-8")
        self.assertEqual([], literal_values(css) + physical_sides(css))

    def test_rings_are_the_keyboards(self) -> None:
        css = re.sub(r"/\*.*?\*/", "", (FOLDER / "look.css").read_text(encoding="utf-8"), flags=re.S)
        rings = [sel for sel, body in re.findall(r"([^{}]+)\{([^{}]*)\}", css) if re.search(r"outline:\s*var", body)]
        self.assertTrue(rings)
        self.assertTrue(all(":focus-visible" in part for sel in rings for part in sel.split(",\n")), rings)

    def test_no_sentence_of_their_own_and_no_build(self) -> None:
        for name in ("open.js", "look.js"):
            js = (FOLDER / name).read_text(encoding="utf-8")
            self.assertEqual([], untranslated_sentences(js), name)
        self.assertEqual([], re.findall(r"^\s*import .*", (FOLDER / "open.js").read_text(encoding="utf-8"), re.M))

    def test_what_a_page_loads_is_small(self) -> None:
        sent = trim_comments((FOLDER / "open.js").read_text(encoding="utf-8"), True).encode()
        self.assertLessEqual(len(gzip.compress(sent, 9)), 1300)


class EveryWordIsTranslated(unittest.TestCase):
    def test_every_word_has_an_arabic_translation(self) -> None:
        translations = po_translations()
        words = {m.group(1).replace("\\'", "'") for m in TRANSLATED.finditer(CLASS.read_text(encoding="utf-8"))}
        self.assertGreater(len(words), 8)
        self.assertEqual([], sorted(w for w in words if not translations.get(w)))

    def test_store_words_lists_them_with_the_product_page(self) -> None:
        # WordsList's place "product" is every file whose name starts so: no list of its own names this one.
        self.assertIn("'src/Storefront/Product'", (SITE / "src" / "StoreWords" / "WordsList.php").read_text(encoding="utf-8"))
        self.assertTrue(CLASS.name.startswith("Product"))


def _code() -> str:
    return re.sub(r"/\*.*?\*/|//[^\n]*", "", CLASS.read_text(encoding="utf-8"), flags=re.S)


class TheReadIsLimitedAtEachAddress(unittest.TestCase):
    """Spec 075, FR-011 and AC-10: read only, public only, and a limit per visitor address (launch security)."""

    def setUp(self) -> None:
        self.code = _code()

    def test_ac10_each_address_has_its_own_count_and_an_answer_429_with_its_wait(self) -> None:
        self.assertIn("RecoveryLimiter::address()", self.code)
        self.assertRegex(self.code, r"WindowCounter::read\(")
        self.assertRegex(self.code, r"WindowCounter::write\(")
        # The address is in the key, so a second address keeps its own count.
        self.assertRegex(self.code, r"'quick_look_'\s*\.\s*wp_hash\(RecoveryLimiter::address\(\)\)")
        self.assertRegex(self.code, r"429,\s*\['Retry-After'")
        self.assertRegex(self.code, r"GET_LOCK")

    def test_ac10_the_limit_is_counted_before_any_product_is_read(self) -> None:
        answer = self.code[self.code.index("function answer("):]
        self.assertLess(answer.index("self::limited("), answer.index("wc_get_product("))

    def test_fr011_it_reads_and_never_writes(self) -> None:
        self.assertEqual(["'GET'"], re.findall(r"'methods'\s*=>\s*([^,]+),", self.code))


class ThePanelIsTheBoards(unittest.TestCase):
    """Spec 075, AC-2 and the Simple product frames: a body that scrolls, a footer that stays, the board's parts only."""

    def setUp(self) -> None:
        self.code = _code()

    def test_ac2_the_body_scrolls_and_the_footer_holds_add_and_the_heart(self) -> None:
        for part in ("mizzey-overlay__body", "mizzey-overlay__footer", "ProductBuy::quantity(", "ProductBuy::addButton(", "mizzey-look__trust", "mizzey-look__heart"):
            self.assertIn(part, self.code, part)
        self.assertNotIn("ProductBuy::actions(", self.code)

    def test_ac2_no_brand_rating_features_or_tooltip_the_board_does_not_draw(self) -> None:
        for gone in ("ProductBuy::brand(", "ProductReviews", "mizzey-tooltip", "get_short_description", "mizzey-look__column"):
            self.assertNotIn(gone, self.code, gone)

    def test_ac2_the_trust_lines_are_the_stores_own_facts(self) -> None:
        self.assertIn("ProductBuy::freeDeliveryFrom()", self.code)
        self.assertIn("'Original product, sold by %s'", self.code)
        self.assertIn("['returns']", self.code)

    def test_ac4_no_stock_figure_in_any_word_or_attribute(self) -> None:
        for figure in ("get_stock_quantity", "stockPart", "'max'"):
            self.assertNotIn(figure, self.code, figure)


if __name__ == "__main__":
    unittest.main()
