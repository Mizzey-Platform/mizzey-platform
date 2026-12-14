"""The store's address list seed (SHIP-08, CHK-01): `mizzey-site/tests/staging/address_seed.py` turns the courier's
district list, as `staging.py parity-export` writes it (`bosta-districts.json`), into the JSON list the plugin loads
when nothing is stored and no courier is available (`mizzey-site/src/Address/address-directory-seed.json`).

The seed keeps the courier's own shape, only the names, governorate codes and drop-off flags the store reads, and no
courier id: the public repository bundles names only, and ids come only from the live refresh. It refuses an empty or
malformed list, so a failed export never becomes an empty seed.
"""

from __future__ import annotations

import importlib.util
import json
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "mizzey-site" / "tests" / "staging" / "address_seed.py"
SEED = ROOT / "mizzey-site" / "src" / "Address" / "address-directory-seed.json"


def load():
    spec = importlib.util.spec_from_file_location("address_seed", SCRIPT)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


ZONING = [
    {"_id": "c1", "cityId": "g1", "cityCode": "EG-01", "cityName": "Cairo", "cityOtherName": "القاهرة", "dropOffAvailability": True,
     "pickupAvailability": True, "sector": 1,
     "districts": [{"zoneId": "z1", "zoneName": "Nasr City", "zoneOtherName": "مدينة نصر", "districtId": "d1",
                    "districtName": "It's 7th District", "districtOtherName": "الحي السابع",
                    "dropOffAvailability": True, "pickupAvailability": False},
                   {"zoneId": "z1", "zoneName": "Nasr City", "zoneOtherName": "مدينة نصر", "districtId": "d2",
                    "districtName": "It's 7th District\t", "districtOtherName": "الحي السابع ",
                    "dropOffAvailability": True}]},
    {"_id": "c2", "cityCode": "EG-02", "cityName": "Alexandria", "cityOtherName": "الإسكندرية",
     "dropOffAvailability": False, "districts": []},
]


IDS = {"_id", "cityId", "zoneId", "districtId"}


class AddressSeedTest(unittest.TestCase):
    def setUp(self) -> None:
        self.seed = load()

    def test_seed_keeps_the_courier_names_and_codes_only(self) -> None:
        kept = self.seed.keep(ZONING)
        self.assertEqual(kept[0]["cityCode"], "EG-01")
        self.assertNotIn("sector", kept[0])
        self.assertEqual(kept[0]["districts"][0]["districtOtherName"], "الحي السابع")
        self.assertNotIn("pickupAvailability", kept[0]["districts"][0])
        self.assertIs(kept[1]["dropOffAvailability"], False)

    def test_seed_drops_every_courier_id(self) -> None:
        kept = self.seed.keep(ZONING)
        for governorate in kept:
            self.assertFalse(IDS & set(governorate))
            for district in governorate["districts"]:
                self.assertFalse(IDS & set(district))

    def test_seed_trims_names_and_keeps_a_district_once(self) -> None:
        # The live list carries "...(10th of Ramadan)\t" next to the same name without the tab (EG-10).
        districts = self.seed.keep(ZONING)[0]["districts"]
        self.assertEqual([d["districtName"] for d in districts], ["It's 7th District"])
        self.assertEqual(self.seed.keep([{"cityCode": " EG-09 ", "cityName": "Giza\t", "districts": []}])[0],
                         {"cityCode": "EG-09", "cityName": "Giza", "districts": []})

    def test_seed_names_hold_single_spaces_as_a_form_gives_them_back(self) -> None:
        # The live list has "Obour Buildings  (Masr ElGedida)" and village names with tabs inside; a form's text comes
        # back with one space (sanitize_text_field), so the seed holds them that way.
        district = {"zoneName": "Cairo\t ", "districtName": "Obour Buildings  (Masr\tElGedida)", "districtOtherName": "عرب الحصن  والمسله"}
        kept = self.seed.keep([{"cityCode": "EG-01", "cityName": "Cairo", "districts": [district]}])[0]["districts"][0]
        self.assertEqual(kept, {"zoneName": "Cairo", "districtName": "Obour Buildings (Masr ElGedida)", "districtOtherName": "عرب الحصن والمسله"})
        names = [value for governorate in json.loads(SEED.read_text(encoding="utf-8")) for item in [governorate, *governorate["districts"]]
                 for value in item.values() if isinstance(value, str)]
        self.assertTrue(names)
        self.assertEqual([name for name in names if re.search(r"[\r\n\t]|  ", name) or name != name.strip()], [])

    def test_seed_reads_the_parity_export_and_a_bare_list(self) -> None:
        with tempfile.TemporaryDirectory() as folder:
            wrapped = Path(folder) / "bosta-districts.json"
            wrapped.write_text(json.dumps({"success": True, "data": ZONING}, ensure_ascii=False), encoding="utf-8")
            bare = Path(folder) / "zoning.json"
            bare.write_text(json.dumps(ZONING, ensure_ascii=False), encoding="utf-8")
            self.assertEqual(self.seed.read(wrapped), self.seed.read(bare))

    def test_seed_refuses_an_empty_or_malformed_list(self) -> None:
        for bad in ([], [{"cityName": "Cairo"}], [{"cityCode": "EG-01", "cityName": ""}], {"success": False}):
            with self.subTest(bad=bad), self.assertRaises(SystemExit):
                self.seed.keep(bad if isinstance(bad, list) else self.seed.unwrap(bad))

    def test_seed_is_json_that_php_reads_back(self) -> None:
        php = shutil.which("php")
        if php is None:
            self.skipTest("php is not on PATH")
        with tempfile.TemporaryDirectory() as folder:
            out = Path(folder) / "seed.json"
            out.write_text(self.seed.render(self.seed.keep(ZONING)), encoding="utf-8", newline="\n")
            echoed = subprocess.run([php, "-r", "echo json_encode(json_decode(file_get_contents($argv[1]), true), JSON_UNESCAPED_UNICODE);",
                                     "--", str(out)], capture_output=True, text=True, encoding="utf-8", check=True).stdout
        self.assertEqual(json.loads(echoed), self.seed.keep(ZONING))

    def test_bundled_seed_is_in_the_courier_shape(self) -> None:
        seed = json.loads(SEED.read_text(encoding="utf-8"))
        self.assertTrue(seed)
        for governorate in seed:
            self.assertTrue(governorate["cityCode"] and governorate["cityName"])
            self.assertIsInstance(governorate["districts"], list)
        self.assertEqual(seed, self.seed.keep(seed))
        self.assertNotRegex(SEED.read_text(encoding="utf-8"), r'"(_id|cityId|zoneId|districtId)"')

    def test_bundled_seed_is_the_real_list_names_only(self) -> None:
        # Ruling 4: the real names-only list, every governorate the courier serves, not a test fixture.
        seed = json.loads(SEED.read_text(encoding="utf-8"))
        codes = {governorate["cityCode"] for governorate in seed}
        self.assertGreaterEqual(len(codes), 27)
        self.assertGreater(sum(len(governorate["districts"]) for governorate in seed), 1000)
        for governorate in seed:
            self.assertFalse(IDS & set(governorate), governorate["cityCode"])
            self.assertTrue(governorate.get("cityOtherName"), governorate["cityCode"])
            for district in governorate["districts"]:
                self.assertFalse(IDS & set(district), district)
                self.assertTrue(district["zoneName"] and district["districtName"], district)


if __name__ == "__main__":
    unittest.main()
