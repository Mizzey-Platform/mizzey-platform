"""Every class in mizzey-site/src/Security is loaded by the plugin.

The plugin loads its classes from an explicit require list in mizzey-site.php, not an autoloader. Security.php calls
each class's register() at start-up, so a class whose file is missing from the list takes the whole site down with
"Class not found" (spec 078: the staff door, challenge and reset shipped that way once, and only the integration
scenarios saw it, because the unit tests require their files directly).
"""

from __future__ import annotations

import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
PLUGIN = ROOT / "mizzey-site"
SECURITY = PLUGIN / "src" / "Security"


class EverySecurityClassIsLoaded(unittest.TestCase):
    def setUp(self) -> None:
        self.main = (PLUGIN / "mizzey-site.php").read_text(encoding="utf-8")

    def test_every_file_in_the_security_folder_is_required(self) -> None:
        for path in sorted(SECURITY.glob("*.php")):
            with self.subTest(file=path.name):
                self.assertIn(f"require_once __DIR__ . '/src/Security/{path.name}';", self.main)

    def test_every_class_security_registers_has_its_file(self) -> None:
        registry = (SECURITY / "Security.php").read_text(encoding="utf-8")
        for name in sorted(set(re.findall(r"\b([A-Z][A-Za-z]+)::register\(", registry))):
            with self.subTest(cls=name):
                self.assertTrue((SECURITY / f"{name}.php").is_file(), name)
                self.assertIn(f"/src/Security/{name}.php'", self.main)


if __name__ == "__main__":
    unittest.main()
