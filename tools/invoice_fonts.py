"""Make the invoice PDF's fonts from the theme's own WOFF2 files (spec 077, slice 4; FR-008).

The board sets the receipt in Inter (Latin and figures) and Tajawal (Arabic), the theme's fonts. mPDF reads TrueType,
not WOFF2, and cannot use a variable font, so this tool makes static TTFs from the files `tools/theme_fonts.py` already
put under `mizzey-theme/assets/fonts/` (listed in its `fonts.json`). Nothing is downloaded and nobody edits the
binaries: run the tool again after the theme's fonts change.

- Inter: the variable file instanced at 400, 500, 700 and 900, the weights the board uses;
- Tajawal: 400, 500 and 900 unpacked as they are. Tajawal has no 700, so bold Arabic is 500, as in the emails;
- the two OFL licences, copied beside the files.

    python tools/invoice_fonts.py [--check]

It writes `mizzey-site/assets/fonts/invoice/`. With `--check` it writes nothing and exits 1 when a file there differs
from what it would make.
"""

from __future__ import annotations

import argparse
import io
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
THEME = ROOT / "mizzey-theme" / "assets" / "fonts"
OUT = ROOT / "mizzey-site" / "assets" / "fonts" / "invoice"
INTER = {400: "Regular", 500: "Medium", 700: "Bold", 900: "Black"}
TAJAWAL = (400, 500, 900)
LICENCES = ("Inter-OFL.txt", "Tajawal-OFL.txt")


def _save(font) -> bytes:
    buffer = io.BytesIO()
    font.flavor = None
    font.save(buffer, reorderTables=True)
    return buffer.getvalue()


def _faces(theme: Path) -> list[dict]:
    return json.loads((theme / "fonts.json").read_text(encoding="utf-8"))["faces"]


def _inter(source: Path, weight: int) -> bytes:
    from fontTools.ttLib import TTFont
    from fontTools.varLib import instancer

    font = TTFont(str(source), recalcTimestamp=False)
    font = instancer.instantiateVariableFont(font, {"wght": weight})
    style = INTER[weight]
    names = font["name"]
    for record in list(names.names):
        if record.nameID in (1, 2, 3, 4, 6, 16, 17) or record.nameID >= 256:
            names.removeNames(nameID=record.nameID)
    for name_id, text in ((1, "Inter " + style if style != "Regular" else "Inter"), (2, "Regular"), (3, f"Inter-{style};invoice"), (4, f"Inter {style}"), (6, f"Inter-{style}"), (16, "Inter"), (17, style)):
        names.setName(text, name_id, 3, 1, 0x409)
    font["OS/2"].usWeightClass = weight
    del font["STAT"]  # Its axis names point at name records a static file no longer has.
    return _save(font)


def _tajawal(source: Path) -> bytes:
    from fontTools.ttLib import TTFont

    return _save(TTFont(str(source), recalcTimestamp=False))


def build(theme: Path = THEME) -> dict[str, bytes]:
    """The files of `mizzey-site/assets/fonts/invoice/`, by name, made from the theme's fonts."""
    faces = _faces(theme)
    inter = next(f for f in faces if f["fontFamily"] == "Inter" and f["fontStyle"] == "normal")
    out = {f"Inter-{w}.ttf": _inter(theme / inter["file"], w) for w in INTER}
    for weight in TAJAWAL:
        face = next(f for f in faces if f["fontFamily"] == "Tajawal" and f["fontWeight"] == str(weight))
        out[f"Tajawal-{weight}.ttf"] = _tajawal(theme / face["file"])
    for licence in LICENCES:
        out[licence] = (theme / licence).read_bytes()
    return out


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--check", action="store_true", help="write nothing; exit 1 when a file differs from the build")
    args = parser.parse_args(argv)
    built = build()
    if args.check:
        stale = sorted(name for name, data in built.items() if not (OUT / name).is_file() or (OUT / name).read_bytes() != data)
        for name in stale:
            print(f"invoice-fonts: {name} differs from the build; run python tools/invoice_fonts.py")
        return 1 if stale else 0
    OUT.mkdir(parents=True, exist_ok=True)
    for old in OUT.iterdir():
        if old.name not in built:
            old.unlink()
    for name, data in built.items():
        (OUT / name).write_bytes(data)
        print(f"invoice-fonts: {name} {len(data)} bytes")
    return 0


if __name__ == "__main__":
    sys.exit(main())
