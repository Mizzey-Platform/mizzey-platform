"""The integration runner ends a scenario that never returns and goes on with the next.

`wp` is replaced by a stub: the scenario whose name contains "hang" starts a child process (standing for node and its
browser) that keeps writing a beat to a file, and then never returns.
"""

from __future__ import annotations

import importlib.util
import io
import os
import sys
import tempfile
import time
import unittest
from contextlib import redirect_stdout
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[2]
RUNNER = ROOT / "mizzey-site" / "tests" / "integration" / "run.py"

STUB = r'''
import json, subprocess, sys, time
from pathlib import Path
script = Path(sys.argv[-1])
if "hang" in script.name:
    beat = script.parent / "beat.txt"
    child = "import sys, time\nwhile True:\n    open(sys.argv[1], 'a').write('.')\n    time.sleep(0.1)\n"
    subprocess.Popen([sys.executable, "-c", child, str(beat)])
    time.sleep(120)
print(json.dumps({"test": script.stem, "criterion": "STUB", "pass": True, "observed": []}))
'''


def load_runner():
    spec = importlib.util.spec_from_file_location("integration_runner", RUNNER)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


class IntegrationRunnerTimeout(unittest.TestCase):
    def test_a_hung_scenario_fails_as_timed_out_its_processes_end_and_the_next_one_runs(self) -> None:
        runner = load_runner()
        with tempfile.TemporaryDirectory() as folder:
            here = Path(folder)
            (here / "stub.py").write_text(STUB, encoding="utf-8")
            if os.name == "nt":
                wp = here / "wp.bat"
                wp.write_text(f'@"{sys.executable}" "%~dp0stub.py" %*\n', encoding="utf-8")
            else:
                wp = here / "wp"
                wp.write_text(f'#!/bin/sh\n"{sys.executable}" "$(dirname "$0")/stub.py" "$@"\n', encoding="utf-8")
                wp.chmod(0o755)
            (here / "t01-hang.php").write_text("", encoding="utf-8")
            (here / "t02-next.php").write_text("", encoding="utf-8")
            printed = io.StringIO()
            started = time.monotonic()
            with mock.patch.object(runner, "HERE", here), mock.patch.object(runner.shutil, "which", return_value=str(wp)), redirect_stdout(printed):
                code = runner.main(["--wp", folder, "--timeout", "5"])
            text = printed.getvalue()
            self.assertLess(time.monotonic() - started, 60)
            self.assertEqual(1, code, text)
            self.assertRegex(text, r"FAIL  t01-hang")
            self.assertIn("timed out after 5 seconds", text)
            self.assertRegex(text, r"PASS  t02-next")
            beat = here / "beat.txt"
            self.assertTrue(beat.exists(), "the stub's child process never started")
            size = beat.stat().st_size
            time.sleep(1)
            self.assertEqual(size, beat.stat().st_size, "the child of the timed-out scenario is still running")

    def test_the_default_limit_is_45_minutes(self) -> None:
        self.assertEqual(3600, load_runner().TIMEOUT_SECONDS)


if __name__ == "__main__":
    unittest.main()
