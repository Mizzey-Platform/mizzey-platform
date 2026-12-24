"""Spec 076, the fix round of 22 December 2026: what Save for later's own server code answers, run without a site.

The options are a list of label and value pairs (the mini cart and the cart page both read that one shape), an Undo of
a save puts the line back in its old place in the cart, and a product name in a sentence reads in the page's direction.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SERVER = ROOT / "mizzey-site" / "tests" / "browser" / "_saved-server.php"


def server(*args: str, given: object = None) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, str(SERVER), *args], input=json.dumps(given), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class TheServersAnswer(unittest.TestCase):
    def test_options_are_a_list_of_label_and_value(self) -> None:
        self.assertEqual([{"label": "Colour", "value": "Black"}, {"label": "Size", "value": "72 strips"}], server("options"))
        self.assertEqual([{"label": "اللون", "value": "أسود"}, {"label": "المقاس", "value": "72 strips"}], server("options", "ar"))

    def test_a_name_in_a_sentence_reads_in_the_pages_direction(self) -> None:
        self.assertEqual("\u2066Dove سائل\u2069", server("say"))
        self.assertEqual("\u2067Dove سائل\u2069", server("say", "ar"))

    def test_a_long_name_is_cut_at_a_word_and_a_short_one_is_whole(self) -> None:
        self.assertEqual("\u2066MySweetSmile Toothpaste\u2069", server("say", "en", "MySweetSmile Toothpaste"))
        self.assertEqual("\u2066Colgate Optic White\u2026\u2069", server("say", "en", "Colgate Optic White Advanced Teeth Whitening Toothpaste"))
        self.assertEqual("\u2066" + "x" * 23 + "\u2026\u2069", server("say", "en", "x" * 60))

    def test_a_stored_name_is_plain_text_before_it_is_cut(self) -> None:
        self.assertEqual("\u2066Johnson & Johnson's\u2069", server("say", "en", "Johnson &amp; Johnson&#039;s"))
        self.assertEqual("\u2066Salt & Pepper Grinders\u2069", server("say", "en", "Salt &amp; Pepper Grinders"), "22 letters as read, 26 as stored")
        self.assertEqual("\u2066" + "x" * 20 + "\u2026\u2069", server("say", "en", "x" * 20 + " &amp; more words"), "Never cut inside an entity")
        self.assertIn(" Salt & Pepper ", server("unsure", "en", "Salt &amp; Pepper"))

    def test_the_form_escapes_the_answer_once(self) -> None:
        routes = (ROOT / "mizzey-site" / "src" / "Cart" / "SavedRoutes.php").read_text(encoding="utf-8")
        self.assertTrue("wc_add_notice(esc_html((string) $answer['message'])" in routes, "WooCommerce's notices are HTML, the answer is plain text")

    def test_the_save_brought_back_is_never_the_one_dropped(self) -> None:
        given = [[[4, 3, 2, 1], 3, 0], [[4, 3, 2, 1], 3, 1], [[4, 3, 2, 1], 3, 3], [[3, 2, 1], 3, 1], [[4, 3, 2, 1], 3, 9]]
        self.assertEqual([[1, [4, 3, 2]], [1, [4, 3, 1]], [1, [4, 3, 2]], [0, [3, 2, 1]], [1, [4, 3, 2]]], server("trim", given=given))

    def test_undo_shows_for_the_boards_seconds_and_a_held_notice_is_still_honoured(self) -> None:
        code = (ROOT / "mizzey-site" / "src" / "Cart" / "SavedForLater.php").read_text(encoding="utf-8")
        seconds = {name: int(value) for name, value in re.findall(r"const (UNDO\w*) = (\d+);", code)}
        self.assertEqual({"UNDO": 5, "UNDO_HELD": 120}, seconds)


class UndoPutsTheLineBackInItsOldPlace(unittest.TestCase):
    def test_every_order(self) -> None:
        cases = {
            "the first of three": (["a", "b", "c"], ["a"], ["a"], [], "abc"),
            "the middle one": (["a", "b", "c"], ["b"], ["b"], [], "abc"),
            "the last one": (["a", "b", "c"], ["c"], ["c"], [], "abc"),
            "the only line": (["a"], ["a"], ["a"], [], "a"),
            "two saved, undone newest first": (["a", "b", "c"], ["b", "c"], ["c", "b"], [], "abc"),
            "two saved, undone oldest first": (["a", "b", "c"], ["b", "c"], ["b", "c"], [], "abc"),
            "the later line saved first": (["a", "b", "c"], ["c", "b"], ["c", "b"], [], "abc"),
            "a line added meanwhile stays last": (["a", "b"], ["a"], ["a"], ["d"], "abd"),
            "an earlier save back in the cart no longer counts": (["a", "b", "c"], ["a", "+a", "b"], ["b"], [], "bca"),
            "all saved, undone in the order saved": (["a", "b", "c"], ["a", "b", "c"], ["a", "b", "c"], [], "abc"),
        }
        got = server("places", given=[case[:4] for case in cases.values()])
        self.assertEqual({name: case[4] for name, case in cases.items()}, dict(zip(cases, got)))

    def test_only_an_undo_asks_for_the_old_place(self) -> None:
        page = (ROOT / "mizzey-theme" / "assets" / "js" / "cart-page.js").read_text(encoding="utf-8")
        # A token of 1 is the Undo of a save; a removed card's Undo carries its own token and its own route.
        self.assertIn("undo: token === 1 }", page)
        self.assertIn("saved( 'cart', answer.id, undefined, 1 )", page)
        routes = (ROOT / "mizzey-site" / "src" / "Cart" / "SavedRoutes.php").read_text(encoding="utf-8")
        self.assertIn("'undo' => $r['undo']", routes)


class TheRulesTheBoardDraws(unittest.TestCase):
    def test_the_fifty_item_note_is_a_notice_and_never_inside_the_box(self) -> None:
        page = (ROOT / "mizzey-theme" / "inc" / "cart-page.php").read_text(encoding="utf-8")
        section = page[page.index("function saved_section("):]
        section = section[:section.index("\n}\n")]
        drawn = section[section.rindex("return element('details'"):]
        self.assertTrue(-1 < drawn.find("saved_said($viewed)") < drawn.find("saved_box($items)"), "without script the note stands before the folded box")
        box = page[page.index("function saved_box("):]
        self.assertFalse("saved_said" in box[:box.index("\n}\n")], "no notice inside the box")
        self.assertTrue("$toast('note', '')" in page, "the note has a card of its own")

    def test_each_notice_has_its_own_icon(self) -> None:
        page = (ROOT / "mizzey-theme" / "inc" / "cart-page.php").read_text(encoding="utf-8")
        found = re.search(r"\$symbol = \[([^\]]*)\]\[\$kind\] \?\? 'trash';", page)
        self.assertTrue(found is not None, "a kind's icon, the bin for a removal")
        self.assertEqual({"moved": "heart", "saved": "bookmark", "note": "info"}, dict(re.findall(r"'(\w+)' => '(\w+)'", found.group(1))))

    def test_the_arabic_of_the_notices_is_the_boards(self) -> None:
        po = (ROOT / "mizzey-site" / "languages" / "mizzey-site-ar.po").read_text(encoding="utf-8")
        said = lambda text: re.search(r'msgid "' + re.escape(text) + r'"\nmsgstr "([^"]*)"', po)
        for english, arabic in {
            "We kept your 50 most recent saved items.": "احتفظنا بأحدث 50 منتجًا محفوظًا.",
            "%s moved to your wishlist.": "تم نقل %s إلى المفضلة.",
        }.items():
            with self.subTest(english):
                found = said(english)
                self.assertIsNotNone(found)
                self.assertEqual(arabic, found.group(1))


if __name__ == "__main__":
    unittest.main()
