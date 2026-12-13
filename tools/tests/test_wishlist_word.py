"""The Arabic word for the wishlist is one word wherever it labels the list (specs/015-wishlist).

The phone tab bar, the header and the storefront page used the plain "Wishlist" string, translated قائمة الأمنيات,
while the account's own section and the cart's "Move to wishlist" say المفضلة. Every label is المفضلة now.
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
LANGUAGES = ROOT / "mizzey-site" / "languages"
WORD = "المفضلة"


def entries(text: str) -> list[tuple[str, str, str]]:
    """(context, msgid, msgstr) of every one-line entry in a .po file."""
    pattern = re.compile(r'(?:msgctxt "([^"]*)"\n)?msgid "([^"]*)"\nmsgstr "([^"]*)"')
    return [match.groups(default="") for match in pattern.finditer(text)]


class WishlistWordTest(unittest.TestCase):
    def test_every_wishlist_label_reads_the_store_s_word_in_arabic(self) -> None:
        po = (LANGUAGES / "mizzey-site-ar.po").read_text(encoding="utf-8")
        labels = [(context, msgstr) for context, msgid, msgstr in entries(po) if msgid == "Wishlist"]
        self.assertGreaterEqual(len(labels), 2, "the plain and the account section labels")
        self.assertEqual([], [label for label in labels if label[1] != WORD])

    def test_no_arabic_sentence_names_the_list_by_the_old_words(self) -> None:
        """Every msgstr, not only the labels: a refusal on the page titled المفضلة says المفضلة too."""
        po = (LANGUAGES / "mizzey-site-ar.po").read_text(encoding="utf-8")
        strings = re.findall(r'^msgstr(?:\[\d+\])? "(.*)"$', po, flags=re.M)
        self.assertGreater(len(strings), 100)
        self.assertEqual([], [s for s in strings if "أمنيات" in s])

    def test_the_empty_title_reads_the_store_s_word(self) -> None:
        po = (LANGUAGES / "mizzey-site-ar.po").read_text(encoding="utf-8")
        titles = [msgstr for _c, msgid, msgstr in entries(po) if msgid == "Your wishlist is empty"]
        self.assertEqual(["قائمة المفضلة فارغة"], titles)

    def test_the_compiled_translations_carry_it(self) -> None:
        compiled = (LANGUAGES / "mizzey-site-ar.l10n.php").read_text(encoding="utf-8")
        self.assertIn(f"'Wishlist'=>'{WORD}'", compiled)
        self.assertNotIn("'Wishlist'=>'قائمة الأمنيات'", compiled)
        self.assertNotIn("أمنيات", compiled)


if __name__ == "__main__":
    unittest.main()
