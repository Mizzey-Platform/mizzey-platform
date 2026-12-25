"""The stock sheet of specs/093-own-stock-sheet-and-returns, slice 1: a file read safely, and each row told apart.

The PHP classes run under the command line with the few WordPress functions they call stood in for, so these are the
rules themselves: the number in a cell (FR-004, edge cases), the header, the limits on an uploaded file (FR-004), the
files the store writes (FR-002), when counting started (FR-005), the kinds of row (FR-006, FR-010) and the permission
(FR-026). What the screen does on a running store is t197's.
"""

from __future__ import annotations

import io
import json
import shutil
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
PHP = shutil.which("php")

RUN = r"""<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('MB_IN_BYTES', 1048576);
$GLOBALS['caps'] = [];
$GLOBALS['options'] = [];
$GLOBALS['roles'] = ['administrator' => [], 'shop_manager' => [], 'editor' => []];
$GLOBALS['nonces'] = [];
final class Halt extends \Exception {}
final class Role {
    public function __construct(private string $name) {}
    public function add_cap(string $cap): void { $GLOBALS['roles'][$this->name][$cap] = true; }
}
function __($text, $domain = '') { return $text; }
function esc_html__($text, $domain = '') { return $text; }
function add_action(...$a): void {}
function add_filter(...$a): void {}
function get_role(string $name): ?Role { return isset($GLOBALS['roles'][$name]) ? new Role($name) : null; }
function get_option(string $name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function wp_load_alloptions(): array { return $GLOBALS['options']; }
function wp_set_option_autoload(string $name, bool $on): void {}
function update_option(string $name, $value, $autoload = null): void { $GLOBALS['options'][$name] = $value; }
function current_user_can(string $cap): bool { return in_array($cap, $GLOBALS['caps'], true); }
function check_admin_referer(string $action): int { $GLOBALS['nonces'][] = $action; return 1; }
function wp_die($text, $title = '', $args = []): void { throw new Halt((string) ($args['response'] ?? 500)); }
$site = $argv[1];
require $site . '/src/Catalogue/Import/Workbook.php';
require $site . '/src/Stock/StockMode.php';
require $site . '/src/Roles/StockSheetCapability.php';
require $site . '/src/Stock/Sheet/SheetFile.php';
require $site . '/src/Stock/Sheet/SheetItems.php';
require $site . '/src/Stock/Sheet/SheetRows.php';
require $site . '/src/Stock/Sheet/StockSheetScreen.php';
use MizzeySite\Catalogue\Import\Workbook;
use MizzeySite\Roles\StockSheetCapability;
use MizzeySite\Stock\Sheet\SheetFile;
use MizzeySite\Stock\Sheet\SheetItems;
use MizzeySite\Stock\Sheet\SheetRows;
use MizzeySite\Stock\Sheet\StockSheetScreen;
$out = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $case) {
    switch ($case['do']) {
        case 'number':
            $out[] = SheetFile::number($case['cell']);
            break;
        case 'read':
            try {
                $out[] = ['rows' => SheetFile::read($case['path'], $case['name'])];
            } catch (\DomainException $e) {
                $out[] = ['refused' => $e->getMessage()];
            }
            break;
        case 'csv':
            $out[] = SheetFile::csv($case['header'], $case['rows']);
            break;
        case 'workbook':
            file_put_contents($case['path'], SheetFile::workbook($case['header'], $case['rows']));
            $out[] = Workbook::read($case['path']);
            break;
        case 'started':
            $out[] = SheetRows::countStarted($case['typed'], new \DateTimeZone('Africa/Cairo'), $case['now']);
            break;
        case 'place':
            $out[] = SheetItems::place($case['item']);
            break;
        case 'kind':
            $out[] = SheetRows::judge($case['count'], $case['repeated'], $case['matches'], $case['item'], $case['moved'], $case['staff']);
            break;
        case 'grant':
            foreach ($case['removed'] as $role) {
                unset($GLOBALS['roles'][$role]['mizzey_stock_sheet']);
            }
            StockSheetCapability::grant();
            $out[] = $GLOBALS['roles'];
            break;
        case 'request':
            $GLOBALS['caps'] = $case['caps'];
            $GLOBALS['nonces'] = [];
            try {
                StockSheetScreen::{$case['handler']}(...$case['args']);
                $out[] = 'answered';
            } catch (Halt $e) {
                $out[] = [$e->getMessage(), $GLOBALS['nonces']];
            }
            break;
    }
}
echo json_encode($out);
"""

ITEM = {"id": 7, "type": "simple", "virtual": False, "manage": True, "pooled": False, "shares": False,
        "source": "store", "figure": 4}


def workbook(rows: list[list[object]], parts: dict[str, bytes] | None = None, sheet: str | None = None) -> bytes:
    """A small workbook made without the code under test: a number as a number, anything else as text."""
    def cell(value: object) -> str:
        if isinstance(value, (int, float)):
            return f"<c><v>{value}</v></c>"
        return f'<c t="inlineStr"><is><t>{value}</t></is></c>'

    main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    body = "".join("<row>" + "".join(cell(v) for v in row) + "</row>" for row in rows)
    files = {
        "xl/workbook.xml": f'<workbook {main} xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/'
                           'relationships"><sheets><sheet name="A" sheetId="1" r:id="rId1"/></sheets></workbook>',
        "xl/_rels/workbook.xml.rels": '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/'
                                      'relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/>'
                                      "</Relationships>",
        "xl/worksheets/sheet1.xml": sheet or f"<worksheet {main}><sheetData>{body}</sheetData></worksheet>",
    }
    files.update(parts or {})
    out = io.BytesIO()
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as bundle:
        for name, content in files.items():
            bundle.writestr(name, content)
    return out.getvalue()


@unittest.skipUnless(PHP, "PHP is not on the path")
class StockSheet(unittest.TestCase):
    def setUp(self) -> None:
        self.dir = Path(tempfile.mkdtemp(prefix="stock-sheet-"))
        self.addCleanup(shutil.rmtree, self.dir, True)

    def run_php(self, cases: list[dict]) -> list:
        script = self.dir / "run.php"
        script.write_text(RUN, encoding="utf-8", newline="\n")
        done = subprocess.run([PHP, "-d", "display_errors=stderr", str(script), str(SITE)], input=json.dumps(cases).encode(),
                              capture_output=True, timeout=120)
        self.assertEqual(done.returncode, 0, done.stderr.decode(errors="replace") + done.stdout.decode(errors="replace")[:500])
        return json.loads(done.stdout)

    def read(self, content: bytes, name: str) -> dict:
        path = self.dir / "upload"
        path.write_bytes(content)
        return self.run_php([{"do": "read", "path": str(path), "name": name}])[0]

    # The number in a cell.

    def test_a_counted_cell_reads_the_ways_people_write_a_whole_number(self) -> None:
        cells = {"12": 12, "0": 0, "007": 7, "١٢": 12, "۱۲": 12, " 12 ": 12, "\u00a012\t": 12, "10.0": 10, "999999": 999999,
                 "": None, "   ": None, "\u00a0": None}
        got = self.run_php([{"do": "number", "cell": cell} for cell in cells])
        self.assertEqual(dict(zip(cells, got)), cells)

    def test_a_cell_that_is_not_a_count_is_a_bad_number(self) -> None:
        cells = ["-1", "1.5", "1,000", "1,0", "12 pcs", "abc", "1000000", "99999999999999999999", "1 000", "+5", "1e3", "=5", "٫5", "10."]
        got = self.run_php([{"do": "number", "cell": cell} for cell in cells])
        self.assertEqual(dict(zip(cells, got)), dict.fromkeys(cells, False))

    # The header and the separators.

    def test_the_two_columns_are_found_in_any_case_and_order_and_the_rest_is_ignored(self) -> None:
        wanted = [{"place": "2", "sku": "A-1", "counted": "5"}]
        for text in ("sku,counted\nA-1,5\n", "Product, COUNTED ,Stock now,Sku\nSoap,5,9,A-1\n", "Quantity,SKU\n5,A-1\n",
                     "\ufeffSKU,Quantity,Counted\nA-1,9,5\n"):
            with self.subTest(text=text):
                self.assertEqual(self.read(text.encode(), "count.csv"), {"rows": wanted})

    def test_a_file_without_both_columns_is_refused(self) -> None:
        for text in ("SKU,Stock\nA,1\n", "Counted\n1\n", "", "A-1,5\n"):
            with self.subTest(text=text):
                self.assertEqual(self.read(text.encode(), "count.csv"), {"refused": "no_columns"})
        self.assertEqual(self.read(b"SKU,Counted,Counted\nA,1,2\n", "count.csv"), {"refused": "two_columns"})

    def test_a_csv_may_be_separated_by_a_comma_a_semicolon_or_a_tab(self) -> None:
        for mark in (",", ";", "\t"):
            text = mark.join(["SKU", "Product", "Counted"]) + "\r\n" + mark.join(["A-1", '"Soap, 2; big"', "5"]) + "\r\n\r\n" + mark.join(["B", "x", ""])
            with self.subTest(mark=mark):
                self.assertEqual(self.read(text.encode(), "count.csv"),
                                 {"rows": [{"place": "2", "sku": "A-1", "counted": "5"}, {"place": "4", "sku": "B", "counted": ""}]})

    def test_a_workbook_is_read_by_the_same_two_columns(self) -> None:
        got = self.read(workbook([["Product", "Counted", "SKU"], ["Soap", 10.0, "007"], ["Oil", "٣", "B"]]), "Count.XLSX")
        self.assertEqual(got, {"rows": [{"place": "2", "sku": "007", "counted": "10"}, {"place": "3", "sku": "B", "counted": "٣"}]})

    # The limits on a file.

    def test_a_file_over_two_megabytes_is_refused(self) -> None:
        self.assertEqual(self.read(b"SKU,Counted\n" + b"A,1\n" + b" " * (2 * 1024 * 1024), "count.csv"), {"refused": "too_big"})

    def test_a_file_over_five_thousand_rows_is_refused(self) -> None:
        def csv(rows: int) -> bytes:
            return ("SKU,Counted\n" + "".join(f"S{i},1\n" for i in range(rows))).encode()

        self.assertEqual(len(self.read(csv(5000), "count.csv")["rows"]), 5000)
        self.assertEqual(self.read(csv(5001), "count.csv"), {"refused": "too_many_rows"})
        rows = [["SKU", "Counted"]] + [[f"S{i}", 1] for i in range(5001)]
        self.assertEqual(self.read(workbook(rows), "count.xlsx"), {"refused": "too_many_rows"})

    def test_a_workbook_that_unpacks_to_over_25_megabytes_is_refused(self) -> None:
        rows = [["SKU", "Counted"], ["A", 1]]
        small = workbook(rows, {"xl/media/a.bin": b"0" * (24 * 1024 * 1024)})
        self.assertIn("rows", self.read(small, "count.xlsx"))
        large = workbook(rows, {"xl/media/a.bin": b"0" * (13 * 1024 * 1024), "xl/media/b.bin": b"0" * (13 * 1024 * 1024)})
        self.assertLess(len(large), 2 * 1024 * 1024)
        self.assertEqual(self.read(large, "count.xlsx"), {"refused": "too_large_unpacked"})
        many = workbook(rows, {f"xl/media/{i}.bin": b"" for i in range(600)})
        self.assertEqual(self.read(many, "count.xlsx"), {"refused": "too_large_unpacked"})

    def test_a_workbook_with_an_entity_or_another_encoding_is_refused(self) -> None:
        main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        secret = self.dir / "secret.txt"
        secret.write_text("SECRET", encoding="utf-8")
        body = f'<worksheet {main}><sheetData><row><c t="inlineStr"><is><t>SKU</t></is></c><c t="inlineStr"><is><t>Counted</t></is></c></row><row><c t="inlineStr"><is><t>&x;</t></is></c></row></sheetData></worksheet>'
        doctype = f'<!DOCTYPE a [<!ENTITY x SYSTEM "{secret.as_uri()}">]>'
        for sheet in (doctype + body, doctype.replace("DOCTYPE", "doctype") + body):
            self.assertEqual(self.read(workbook([], sheet=sheet), "count.xlsx"), {"refused": "unreadable"})
        hidden = {"xl/sharedStrings.xml": ('<?xml version="1.0" encoding="UTF-16"?>' + doctype + "<sst/>").encode("utf-16")}
        self.assertEqual(self.read(workbook([["SKU", "Counted"]], hidden), "count.xlsx"), {"refused": "unreadable"})
        named = {"xl/sharedStrings.xml": b'<?xml version="1.0" encoding="UTF-7"?><sst/>'}
        self.assertEqual(self.read(workbook([["SKU", "Counted"]], named), "count.xlsx"), {"refused": "unreadable"})

    def test_a_cell_far_to_the_right_is_refused_before_the_row_is_filled_up_to_it(self) -> None:
        main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        for reference in ("XFD1", "ZZZZZZZ1", "&#65;AAAAAA1"):
            sheet = f'<worksheet {main}><sheetData><row><c r="{reference}"><v>1</v></c></row></sheetData></worksheet>'
            with self.subTest(reference=reference):
                self.assertEqual(self.read(workbook([], sheet=sheet), "count.xlsx"), {"refused": "unreadable"})

    def test_a_file_that_is_not_what_its_name_says_is_refused(self) -> None:
        self.assertEqual(self.read(b"SKU,Counted\nA,1\n", "count.xlsx"), {"refused": "unreadable"})
        self.assertEqual(self.read(b"PK\x03\x04 broken", "count.xlsx"), {"refused": "unreadable"})
        self.assertEqual(self.read(workbook([["SKU", "Counted"], ["A", 1]]), "count.csv"), {"refused": "wrong_type"})
        for name in ("count.xls", "count.php", "count", "count.csv.php"):
            self.assertEqual(self.read(b"SKU,Counted\nA,1\n", name), {"refused": "wrong_type"})

    # The files the store writes.

    def test_a_written_workbook_reads_back_with_its_text_unchanged(self) -> None:
        header = ["SKU", "Product", "Stock now", "Held for open orders", "Counted"]
        rows = [["00123", "=1+1 & <b>\"x\"</b>", None, 0, None], ["1E5", "صابون - أحمر", 12, 3, None], ["-5", " two  spaces\u0001 ", 0, 1, None]]
        got = self.run_php([{"do": "workbook", "path": str(self.dir / "out.xlsx"), "header": header, "rows": rows}])[0]
        self.assertEqual(got["header"], header)
        cells = [(row["cells"] + [""] * 5)[:5] for row in got["rows"]]
        self.assertEqual(cells, [["00123", "=1+1 & <b>\"x\"</b>", "", "0", ""], ["1E5", "صابون - أحمر", "12", "3", ""],
                                 ["-5", " two  spaces ", "0", "1", ""]])
        with zipfile.ZipFile(self.dir / "out.xlsx") as bundle:
            sheet = bundle.read("xl/worksheets/sheet1.xml").decode()
            self.assertIsNone(bundle.testzip())
        self.assertNotIn("<f", sheet)
        self.assertIn('t="inlineStr"', sheet)

    def test_a_written_csv_guards_a_cell_a_spreadsheet_would_run(self) -> None:
        cells = ["=1+1", "+1", "-1", "@a", "\ta", "\ra", "\na", "a=b", "00123"]
        text = self.run_php([{"do": "csv", "header": ["SKU", "Counted"], "rows": [[cell, -3] for cell in cells]}])[0]
        self.assertTrue(text.startswith("\ufeffSKU,Counted"))
        for cell in cells[:7]:
            self.assertIn("'" + cell, text)
        self.assertNotIn("'a=b", text)
        self.assertNotIn("'00123", text)
        self.assertIn("00123,-3", text)

    # When counting started.

    def test_the_counting_time_is_the_stores_own_and_within_seven_days(self) -> None:
        now = 1766664000  # 25 December 2025, 12:00 UTC, 14:00 in Cairo.
        cases = {"2025-12-25T14:00": now, "2025-12-25T13:59:30": now - 30, "2025-12-18T14:00:00": now - 7 * 86400,
                 "2025-12-25T14:01": "future", "2025-12-18T13:59:59": "too_old", "": "no_time", "yesterday": "no_time",
                 "2025-02-31T10:00": "no_time"}
        got = self.run_php([{"do": "started", "typed": typed, "now": now} for typed in cases])
        self.assertEqual(dict(zip(cases, got)), cases)

    # The kinds of row.

    def test_only_what_holds_its_own_stock_has_a_row(self) -> None:
        cases = [({}, "row"), ({"virtual": True}, "not_stocked"), ({"type": "grouped"}, "not_stocked"), ({"type": "external"}, "not_stocked"),
                 ({"type": "variation"}, "row"), ({"type": "variation", "manage": False}, "row"),
                 ({"type": "variation", "manage": False, "pooled": True}, "on_product"), ({"type": "variation", "pooled": True}, "row"),
                 ({"type": "variable", "manage": False}, "has_variations"), ({"type": "variable"}, "has_variations"),
                 ({"type": "variable", "shares": True}, "row")]
        got = self.run_php([{"do": "place", "item": ITEM | change} for change, _ in cases])
        self.assertEqual(got, [wanted for _, wanted in cases])

    def judge(self, count: object = 6, repeated: bool = False, matches: int = 1, item: dict | None = None, moved: int = 0, staff: bool = False) -> dict:
        case = {"do": "kind", "count": count, "repeated": repeated, "matches": matches, "item": item, "moved": moved, "staff": staff}
        return self.run_php([case])[0]

    def test_each_row_is_one_of_the_kinds(self) -> None:
        none = ITEM | {"figure": None}
        cases = [
            ({"item": ITEM}, ("change", 6, False)),
            ({"item": ITEM, "count": 4}, ("same", 4, False)),
            ({"item": ITEM, "count": 0}, ("zero", 0, False)),
            ({"item": none}, ("first", 6, False)),
            ({"item": none, "count": 0}, ("zero", 0, False)),
            ({"item": ITEM, "count": None}, ("blank", None, False)),
            ({"item": ITEM, "count": False}, ("bad", None, False)),
            ({"item": ITEM, "repeated": True}, ("repeated", None, False)),
            ({"item": ITEM, "repeated": True, "count": None}, ("repeated", None, False)),
            ({"matches": 0}, ("unknown", None, False)),
            ({"matches": 2}, ("shared", None, False)),
            ({"item": ITEM | {"source": "erp"}}, ("erp", None, False)),
            ({"item": ITEM | {"type": "variation", "manage": False, "pooled": True}}, ("on_product", None, False)),
            ({"item": ITEM | {"type": "variable"}}, ("has_variations", None, False)),
            ({"item": ITEM | {"virtual": True}}, ("not_stocked", None, False)),
            ({"item": ITEM, "staff": True}, ("staff", None, False)),
        ]
        for case, (kind, becomes, recount) in cases:
            with self.subTest(case=case):
                self.assertEqual(self.judge(**case), {"kind": kind, "becomes": becomes, "recount": recount})

    def test_what_sold_since_the_count_comes_off_it_and_never_below_nothing(self) -> None:
        self.assertEqual(self.judge(count=10, item=ITEM, moved=-2), {"kind": "change", "becomes": 8, "recount": False})
        self.assertEqual(self.judge(count=10, item=ITEM, moved=3), {"kind": "change", "becomes": 13, "recount": False})
        self.assertEqual(self.judge(count=2, item=ITEM, moved=-3), {"kind": "zero", "becomes": 0, "recount": True})
        self.assertEqual(self.judge(count=3, item=ITEM, moved=-3), {"kind": "zero", "becomes": 0, "recount": False})
        self.assertEqual(self.judge(count=0, item=ITEM, moved=2), {"kind": "change", "becomes": 2, "recount": False})

    # The permission.

    def test_the_permission_is_given_once_and_a_later_removal_is_kept(self) -> None:
        first, second = self.run_php([{"do": "grant", "removed": []}, {"do": "grant", "removed": ["shop_manager"]}])
        self.assertEqual(first, {"administrator": {"mizzey_stock_sheet": True}, "shop_manager": {"mizzey_stock_sheet": True}, "editor": []})
        self.assertEqual(second["shop_manager"], [])

    def test_every_request_refuses_a_user_without_the_permission(self) -> None:
        handlers = [("render", []), ("download", []), ("upload", []), ("check", []), ("discard", []),
                    ("bulkDownload", ["/", "mizzey_stock_sheet", [1]])]
        got = self.run_php([{"do": "request", "handler": name, "args": args, "caps": ["edit_products", "manage_woocommerce"]}
                            for name, args in handlers])
        self.assertEqual(got, [["403", []]] * len(handlers))

    def test_nothing_in_the_sheet_writes_stock(self) -> None:
        for file in sorted((SITE / "src/Stock/Sheet").glob("*.php")):
            text = file.read_text(encoding="utf-8")
            for call in ("set_stock_quantity", "wc_update_product_stock", "update_post_meta", "StoreStockSource(", "->save(", "StockWriteGuard", "move_uploaded_file"):
                self.assertNotIn(call, text, file.name)


if __name__ == "__main__":
    unittest.main()
