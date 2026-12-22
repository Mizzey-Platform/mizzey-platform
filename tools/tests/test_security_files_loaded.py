"""Every class in mizzey-site/src is loaded by the plugin, and each one in Security from its start file.

The plugin loads its classes from an explicit require list in mizzey-site.php, not an autoloader. Security.php calls
each class's register() at start-up, so a class whose file is missing from the list takes the whole site down with
"Class not found" (spec 078: the staff door, challenge and reset shipped that way once, and only the integration
scenarios saw it, because the unit tests require their files directly). A class outside Security that nothing loads
fails only on the pages that use it, so every class file is looked for.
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


class EveryClassIsLoaded(unittest.TestCase):
    # CoreX's own provider, which the plugin names nowhere.
    NOT_OURS_TO_LOAD = {"MizzeySiteServiceProvider.php"}

    def test_every_class_file_is_named_in_a_line_that_loads_it(self) -> None:
        sources = [p for p in PLUGIN.rglob("*.php") if "tests" not in p.relative_to(PLUGIN).parts]
        loads = "\n".join(
            line for p in sources for line in p.read_text(encoding="utf-8").splitlines() if re.search(r"\b(require|include)(_once)?\b", line)
        )
        declares = re.compile(r"^(?:final |abstract |readonly )*(?:class|interface|trait|enum) \w", re.M)
        classes = [p for p in (PLUGIN / "src").rglob("*.php") if declares.search(p.read_text(encoding="utf-8"))]
        self.assertGreater(len(classes), 100)
        missing = [p.relative_to(PLUGIN).as_posix() for p in classes if p.name not in self.NOT_OURS_TO_LOAD and f"/{p.name}" not in loads]
        self.assertEqual([], missing, "nothing loads these: add them to mizzey-site.php")


if __name__ == "__main__":
    unittest.main()
