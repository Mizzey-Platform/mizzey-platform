"""Every class file in mizzey-site/src is loaded by the plugin.

The plugin has no autoloader: mizzey-site.php requires each class file by name, and a few files are required lazily by
the class that uses them (an email class by its mailer, the gateway by the checkout). A class file nobody requires
takes the site down with "Class not found" the first time it is called. Unit tests require their files directly and
never see it; only a real request does (spec 078 shipped three security classes that way once, and a phone sentence
class once more on 21 December 2026).
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
PLUGIN = ROOT / "mizzey-site"
SRC = PLUGIN / "src"
DECLARES = re.compile(r"^(?:final |abstract |readonly )*(?:class|interface|trait|enum) \w", re.M)
# Kept in the tree but loaded by nothing on purpose.
UNUSED = {"MizzeySiteServiceProvider.php"}


def loaders() -> str:
    """Every PHP file outside the tests that may require a class file."""
    return "\n".join(p.read_text(encoding="utf-8") for p in PLUGIN.rglob("*.php") if "tests" not in p.parts)


class EveryClassFileIsLoaded(unittest.TestCase):
    def test_every_class_file_is_required_by_the_plugin_or_its_user(self) -> None:
        code = loaders()
        for path in sorted(SRC.rglob("*.php")):
            if path.name in UNUSED or not DECLARES.search(path.read_text(encoding="utf-8")):
                continue
            rel = path.relative_to(PLUGIN).as_posix()
            with self.subTest(file=rel):
                named = f"'/{rel}'" in code or f"'/{path.name}'" in code or f"/{rel}';" in code
                self.assertTrue(named, f"{rel} declares a class but no file requires it (add it to mizzey-site.php)")


if __name__ == "__main__":
    unittest.main()
