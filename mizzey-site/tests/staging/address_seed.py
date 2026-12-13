"""Write the store's address list seed from the courier's district list (SHIP-08, CHK-01).

    python mizzey-site/tests/staging/address_seed.py <bosta-districts.json> [<out.json>]

The input is what `staging.py parity-export` writes (`{"success": true, "data": [...]}`) or the bare list
`bosta_get_zoning()` returns. The output is the JSON list `MizzeySite\\Address\\SeedSource` loads when nothing is
stored and no courier is available; by default `mizzey-site/src/Address/address-directory-seed.json`. It is data,
not code, so the courier's place names are never taken for interface text. Only the
names, the governorate codes and the drop-off flag are kept: the public repository bundles no courier ids, which
come only from the live refresh. An empty or malformed list writes nothing.
"""

from __future__ import annotations

import json
import sys
from pathlib import Path

OUT = Path(__file__).resolve().parents[2] / "src" / "Address" / "address-directory-seed.json"
GOVERNORATE = ("cityCode", "cityName", "cityOtherName", "dropOffAvailability")
DISTRICT = ("zoneName", "zoneOtherName", "districtName", "districtOtherName", "dropOffAvailability")


def unwrap(data):
    if isinstance(data, dict):
        data = data.get("data") if data.get("success", True) else None
    if not isinstance(data, list):
        raise SystemExit("the courier's district list is not a list: nothing was written")
    return data


def read(path: Path) -> list:
    return keep(unwrap(json.loads(Path(path).read_text(encoding="utf-8"))))


def keep(zoning: list) -> list:
    if not zoning:
        raise SystemExit("the courier's district list is empty: nothing was written")
    out = []
    for row in zoning:
        if not isinstance(row, dict) or not str(row.get("cityCode") or "") or not str(row.get("cityName") or ""):
            raise SystemExit(f"a governorate has no code or no English name: {row!r}: nothing was written")
        governorate = {key: row[key] for key in GOVERNORATE if key in row}
        governorate["districts"] = [{key: d[key] for key in DISTRICT if key in d}
                                    for d in row.get("districts") or [] if isinstance(d, dict)]
        out.append(governorate)
    return out


def render(zoning: list) -> str:
    return json.dumps(zoning, ensure_ascii=False, indent=1) + "\n"


def main(argv: list[str]) -> None:
    if len(argv) not in (2, 3):
        raise SystemExit(__doc__)
    zoning = read(Path(argv[1]))
    out = Path(argv[2]) if len(argv) == 3 else OUT
    out.write_text(render(zoning), encoding="utf-8", newline="\n")
    print(f"written: {out} ({len(zoning)} governorates)")


if __name__ == "__main__":
    main(sys.argv)
