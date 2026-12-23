"""Every block the store's own templates are made of is named and locked in the editor (SSC-13, US-22-10; specs/066).

mizzey-theme/inc/structure.php lists them. A block left out of that list has no registration in the editor: it shows as
one the site does not support, and a manager may remove it, which empties the page (the checkout, December 2026).
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

THEME = Path(__file__).resolve().parents[2] / "mizzey-theme"


class EditorStructure(unittest.TestCase):
    def test_ssc13_every_block_of_the_templates_is_named_and_locked(self) -> None:
        source = (THEME / "inc" / "structure.php").read_text(encoding="utf-8")
        listed = re.search(r"^const TEMPLATE = \[(.*?)\];", source, re.M | re.S)
        self.assertIsNotNone(listed)
        locked = set(re.findall(r"'(mizzey/[a-z-]+)'", listed.group(1)))
        used = set()
        for template in sorted((THEME / "templates").glob("*.html")):
            used |= set(re.findall(r"<!-- wp:(mizzey/[a-z-]+)", template.read_text(encoding="utf-8")))
        self.assertGreater(len(used), 5)
        self.assertEqual(set(), used - locked, "blocks of the templates that inc/structure.php does not lock")


if __name__ == "__main__":
    unittest.main()
