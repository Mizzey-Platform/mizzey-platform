"""A browser script that a scenario runs ends, whatever is still open, and nothing it printed is cut.

The browser is a stand-in: launching it opens a server that nothing closes, and every page it is asked for fails, as
after a step that failed. No site, database or real browser is needed, only node.
"""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPTS = ROOT / "mizzey-site" / "tests" / "browser"
NODE = shutil.which("node")

# The stand-in Playwright: close() resolves but the server stays, as a browser that did not go.
PLAYWRIGHT = """
const http = require( 'node:http' );
const no = async () => { throw new Error( 'the step failed' ); };
const engine = {
	executablePath: () => __filename,
	launch: async () => {
		http.createServer().listen( 0 );
		return { newContext: no, newPage: no, close: async () => {}, browserType: () => engine };
	},
};
module.exports = { chromium: engine, webkit: engine };
"""

# Scripts that reach the browser with a plan this empty, and print one JSON line.
PLAIN = [
    "banners", "card-motion", "error-and-shop-pages", "in-place-signed-in", "order-links",
    "price-display", "product-card", "product-details", "product-page", "search", "term-pages",
]


@unittest.skipUnless(NODE, "node is needed")
class BrowserScriptsEnd(unittest.TestCase):
    def setUp(self) -> None:
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.folder = Path(folder.name)

    def run_node(self, *args: str, env: dict | None = None) -> subprocess.CompletedProcess:
        return subprocess.run([NODE, *args], capture_output=True, text=True, encoding="utf-8", timeout=30,
                              env={**os.environ, **(env or {})})

    def test_the_answer_is_whole_and_the_script_ends_with_a_server_still_open(self) -> None:
        stub = self.folder / "stub.cjs"
        stub.write_text(
            "require( 'node:http' ).createServer().listen( 0 );\n"
            f"const {{ answer }} = require( {json.dumps(str(SCRIPTS / '_answer.cjs'))} );\n"
            "answer( { long: 'x'.repeat( 4 * 1024 * 1024 ) }, 3 );\n"
            "answer( { second: true } );\n",
            encoding="utf-8",
        )
        done = self.run_node(str(stub))
        self.assertEqual(3, done.returncode, done.stderr)
        self.assertEqual({"long": "x" * (4 * 1024 * 1024)}, json.loads(done.stdout))

    def test_a_scripts_failed_run_prints_its_answer_and_ends(self) -> None:
        package = self.folder / "playwright"
        package.mkdir()
        (package / "index.js").write_text(PLAYWRIGHT, encoding="utf-8")
        plan = self.folder / "plan.json"
        plan.write_text(json.dumps({"urls": {}, "en": {}, "ar": {}, "languages": {}, "engine": "chromium",
                                    "shots": str(self.folder), "tag": "stub", "run": 0,
                                    "listing": "http://127.0.0.1:1/", "signIn": None}), encoding="utf-8")
        for name in PLAIN:
            with self.subTest(script=name):
                done = self.run_node(str(SCRIPTS / f"{name}.cjs"), str(plan), env={"PLAYWRIGHT_DIR": str(package)})
                lines = done.stdout.strip().splitlines()
                self.assertTrue(lines, done.stderr[-1500:])
                said = json.loads(lines[-1])
                failed = [check for check in said.get("checks", []) if not check["ok"]]
                self.assertTrue(failed or said.get("error"), said)


if __name__ == "__main__":
    unittest.main()
