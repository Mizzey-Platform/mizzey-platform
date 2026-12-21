"""The invoice PDF's fonts are the theme's own Inter and Tajawal, made by a tool (spec 077, slice 4; FR-008, K-1).

The board sets the receipt in Inter (Latin and figures) and Tajawal (Arabic). mPDF reads TrueType files, so
`tools/invoice_fonts.py` makes static TTFs from the WOFF2 files the theme already ships: Inter at the weights the board
uses, Tajawal as it is (it has no 700, so bold Arabic is 500, as in the emails). Nobody edits the binaries: the files in
the repository must be exactly what the tool makes from the theme, and the licences travel with them.
"""

from __future__ import annotations

import importlib
import io
import unittest
from pathlib import Path

try:
    import fontTools  # noqa: F401
except ImportError:  # CI has no fontTools: the fonts are made and checked where they are built
    raise unittest.SkipTest("fontTools is not installed; tools/invoice_fonts.py is tested where fonts are built")

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / "mizzey-site" / "assets" / "fonts" / "invoice"
FILES = ["Inter-400.ttf", "Inter-500.ttf", "Inter-700.ttf", "Inter-900.ttf", "Tajawal-400.ttf", "Tajawal-500.ttf", "Tajawal-900.ttf"]


class InvoiceFonts(unittest.TestCase):
    def test_fr008_the_committed_fonts_are_what_the_tool_makes_from_the_theme(self) -> None:
        tool = importlib.import_module("tools.invoice_fonts")
        built = tool.build(ROOT / "mizzey-theme" / "assets" / "fonts")
        self.assertEqual(sorted(FILES + ["Inter-OFL.txt", "Tajawal-OFL.txt"]), sorted(built))
        for name, data in built.items():
            with self.subTest(name=name):
                self.assertTrue((OUT / name).is_file(), f"{name} is missing: run python tools/invoice_fonts.py")
                self.assertEqual(data, (OUT / name).read_bytes(), f"{name} differs from the build: run python tools/invoice_fonts.py")

    def test_fr008_each_inter_file_is_one_static_weight(self) -> None:
        from fontTools.ttLib import TTFont

        for weight in (400, 500, 700, 900):
            with self.subTest(weight=weight):
                font = TTFont(io.BytesIO((OUT / f"Inter-{weight}.ttf").read_bytes()))
                self.assertNotIn("fvar", font)
                self.assertEqual(weight, font["OS/2"].usWeightClass)
                self.assertIn("glyf", font)

    def test_fr005_tajawal_keeps_its_arabic_shaping(self) -> None:
        from fontTools.ttLib import TTFont

        for weight in (400, 500, 900):
            with self.subTest(weight=weight):
                font = TTFont(io.BytesIO((OUT / f"Tajawal-{weight}.ttf").read_bytes()))
                self.assertIn("arab", [r.ScriptTag for r in font["GSUB"].table.ScriptList.ScriptRecord])
                self.assertIn(0x0644, font.getBestCmap())


if __name__ == "__main__":
    unittest.main()
