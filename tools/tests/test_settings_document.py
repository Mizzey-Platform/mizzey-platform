"""docs/settings-needed-for-operation.md names every setting the code gives staff (DOD-08, UAT section 4).

What the code registers is read from the code: the administration screens (`add_submenu_page` and its kind), the fields
of the product page, delivery, contact, promotion and cart settings, and the sections of the home page. One without a
line in the document fails, so the list stays complete.
"""

from __future__ import annotations

import json
import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site" / "src"
DOC = (ROOT / "docs" / "settings-needed-for-operation.md").read_text(encoding="utf-8")
TEXT = r"""(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")"""
PAGE = re.compile(r"\badd_(?:menu|submenu|options|management|users|theme|dashboard)_page\(\s*(?:(?:'[^']*'|[\w:]+),\s*)?(?:__\(\s*" + TEXT + r")?")
TITLE = re.compile(r"'(?:title|label)'\s*=>\s*__\(\s*" + TEXT)
FIELDS = ("Storefront/ProductPage.php", "Shipping/DeliveryDates.php", "Storefront/ContactLinks.php",
          "Promotions/PromotionSettings.php", "Promotions/Combination.php", "Cart/GuestCartRetention.php")


def words(match: re.Match) -> str:
    return re.sub(r"\\(.)", r"\1", match.group(1) or match.group(2) or "")


def screens(code: str) -> list[str]:
    return [words(m) for m in PAGE.finditer(code)]


def named(title: str) -> bool:
    """Whether the document has the field, whichever language or unit its label adds."""
    plain = re.sub(r"\s*\((?:English|Arabic|working days)\)", "", title).split(" %s")[0]
    return all(part.strip().lower() in DOC.lower() for part in plain.split(", "))


class TheSettingsDocument(unittest.TestCase):
    def test_every_screen_of_the_store_has_a_line(self) -> None:
        # StoreFrame registers the pages of StoreSection's list in a loop, so their names are read from the list.
        found = [title for path in SITE.rglob("*.php") if path.name != "StoreFrame.php"
                 for title in screens(path.read_text(encoding="utf-8"))]
        pages = (SITE / "Admin" / "StoreSection.php").read_text(encoding="utf-8")
        listed = re.findall(r"(?:'title' => |self::tab\()__\('([^']+)'", pages)
        self.assertEqual(len(re.findall(r"'title' => |=> self::tab\(", pages)), len(listed))
        found += listed
        self.assertGreater(len(found), 8)
        rows = [line for line in DOC.splitlines() if line.startswith("|")]
        self.assertEqual([], [t or "a screen whose title cannot be read" for t in found
                              if not t or not any(f", {t} |" in row for row in rows)])

    def test_a_new_screen_would_be_found(self) -> None:
        self.assertEqual(["New thing"], screens("add_submenu_page('woocommerce', __('New thing', 'mizzey-site'), 'x');"))
        self.assertEqual(["New thing"], screens("add_submenu_page(self::MENU, __('New thing', 'mizzey-site'), 'x');"))
        self.assertEqual([""], screens("add_options_page($title, $title, 'manage_options', 'x');"))

    def test_every_field_is_named(self) -> None:
        missing = []
        for name in FIELDS:
            titles = {words(m) for m in TITLE.finditer((SITE / name).read_text(encoding="utf-8"))}
            self.assertTrue(titles, name)
            missing += [f"{name}: {t}" for t in sorted(titles) if not named(t)]
        self.assertEqual([], missing)

    def test_every_home_section_is_named(self) -> None:
        titles = [json.loads(p.read_text(encoding="utf-8"))["title"] for p in SITE.glob("Blocks/*/block.json")]
        self.assertGreater(len(titles), 8)
        self.assertEqual([], [t for t in titles if f"| Section: {t} |" not in DOC])

    def test_every_row_says_everything(self) -> None:
        for line in DOC.splitlines():
            if line.startswith("|"):
                cells = [c.strip() for c in line.strip("|").split("|")]
                self.assertEqual((6, []), (len(cells), [c for c in cells if not c]), line)

    def test_it_is_written_for_the_people_who_run_the_store(self) -> None:
        self.assertNotRegex(DOC, r"—|\b[A-Z]{2,5}-\d{2}|\bD-\d\d|specs/|mizzey_|\.php|TODO")


if __name__ == "__main__":
    unittest.main()
