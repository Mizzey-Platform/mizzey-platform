"""Run the product-cost integration scenarios against the disposable runtime.

Usage: python mizzey-site/tests/integration/run.py --wp ../app/wp [--only t05] [--timeout 3600]

Each t*.php scenario runs in its own `wp eval-file` process and prints one JSON verdict line. The runner prints a
table and exits 1 if any contract scenario fails (pass is false). A scenario with pass null is fact-finding only.
A scenario still running after --timeout seconds is ended, with every process it started, and reported as failed.
Never point --wp at production.
"""

from __future__ import annotations

import argparse
import json
import os
import shutil
import signal
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent


TIMEOUT_SECONDS = 3600


def end_tree(proc: subprocess.Popen) -> None:
    """Ends the process and everything it started (wp starts php, which starts node, which starts browsers)."""
    if os.name == "nt":
        subprocess.run(["taskkill", "/F", "/T", "/PID", str(proc.pid)], capture_output=True)
    else:
        try:
            os.killpg(proc.pid, signal.SIGKILL)
        except ProcessLookupError:
            pass
    proc.kill()
    proc.wait()


def run_scenario(wp: str, path: Path, script: Path, timeout: float = TIMEOUT_SECONDS) -> dict:
    command = [wp, f"--path={path}", "--skip-themes", "eval-file", str(script)]
    # Files, not pipes: a process left behind would hold a pipe open and keep the runner waiting.
    with tempfile.TemporaryFile() as out, tempfile.TemporaryFile() as err:
        proc = subprocess.Popen(command, stdout=out, stderr=err, start_new_session=os.name != "nt")
        timed_out = False
        try:
            proc.wait(timeout=timeout)
        except subprocess.TimeoutExpired:
            timed_out = True
            end_tree(proc)
        except BaseException:
            end_tree(proc)
            raise
        out.seek(0)
        err.seek(0)
        stdout = out.read().decode("utf-8", errors="replace").replace("\r\n", "\n")
        stderr = err.read().decode("utf-8", errors="replace").replace("\r\n", "\n")
    if timed_out:
        return {"test": script.stem, "criterion": "?", "pass": False,
                "observed": [f"timed out after {timeout:g} seconds", stderr.strip()[-600:], stdout.strip()[-600:]]}
    for line in reversed(stdout.splitlines()):
        line = line.strip()
        if line.startswith("{") and '"test"' in line:
            return json.loads(line)
    return {"test": script.stem, "criterion": "?", "pass": False,
            "observed": [f"no verdict (exit {proc.returncode})", stderr.strip()[-600:], stdout.strip()[-600:]]}


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    ap.add_argument("--wp", required=True, type=Path, help="WordPress path of the disposable runtime")
    ap.add_argument("--only", help="run only scenarios whose file name starts with this")
    ap.add_argument("--json", type=Path, help="also write all verdicts to this file")
    ap.add_argument("--timeout", type=float, default=TIMEOUT_SECONDS,
                    help=f"seconds one scenario may take before it is ended and failed (default {TIMEOUT_SECONDS})")
    a = ap.parse_args(argv)
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    wp = shutil.which("wp") or "wp"
    scripts = sorted(p for p in HERE.glob("t*.php") if not a.only or p.name.startswith(a.only))
    results = [run_scenario(wp, a.wp.resolve(), s, a.timeout) for s in scripts]
    failed = 0
    for r in results:
        state = {True: "PASS", False: "FAIL", None: "FACT"}[r["pass"]]
        failed += r["pass"] is False
        print(f"{state}  {r['test']:<28} {r['criterion']}")
        for line in r.get("observed", []):
            print(f"      {line}")
    if results and results[0].get("versions"):
        print("versions:", json.dumps(results[0]["versions"]))
    if a.json:
        a.json.write_text(json.dumps(results, indent=1, ensure_ascii=False) + "\n", encoding="utf-8")
    print(f"{len(results)} scenarios, {failed} failed")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
