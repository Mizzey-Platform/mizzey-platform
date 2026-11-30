"""The sign-up welcome's tries and its staff words (spec 066, slice 5; HOME-09).

`MizzeySite\Signups\Welcome::delay()` says when a refused welcome is tried again (10 minutes, 1 hour, 6 hours, 24
hours, then never); `state()` says what the staff list shows, from the row alone. Neither needs WordPress.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

RUN = r"""
define('ABSPATH', __DIR__);
foreach (['Signups/SignupStore', 'Signups/Welcome'] as $file) {
    require $argv[1] . '/' . $file . '.php';
}
use MizzeySite\Signups\Welcome;
$row = static fn (array $set): array => $set + ['status' => 'subscribed', 'welcomed_at' => null, 'welcome_tries' => '0', 'welcome_due' => null];
$at  = '2026-11-29 10:00:00';
echo json_encode([
    'delays' => array_map([Welcome::class, 'delay'], [1, 2, 3, 4, 5, 6]),
    'owed'   => Welcome::OWED_FOR,
    'states' => [
        Welcome::state($row(['welcomed_at' => $at, 'welcome_tries' => '2']), true),
        Welcome::state($row(['welcomed_at' => $at, 'status' => 'left']), false),
        Welcome::state($row(['welcome_due' => $at]), true),
        Welcome::state($row(['welcome_due' => $at, 'welcome_tries' => '1']), true),
        Welcome::state($row(['welcome_tries' => '5']), true),
        Welcome::state($row(['welcome_due' => $at]), false),
        Welcome::state($row(['status' => 'left', 'welcome_due' => $at]), true),
    ],
]);
"""


class SignupWelcome(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        done = subprocess.run([php, "-r", RUN, str(SRC)], capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0:
            raise AssertionError(done.stderr or done.stdout)
        cls.out = json.loads(done.stdout)

    def test_a_refused_welcome_is_tried_again_four_times_then_never(self) -> None:
        self.assertEqual([600, 3600, 21600, 86400, None, None], self.out["delays"])

    def test_owed_welcomes_go_back_seven_days(self) -> None:
        self.assertEqual(7 * 24 * 3600, self.out["owed"])

    def test_the_staff_list_tells_every_state_from_the_row(self) -> None:
        self.assertEqual(["sent", "sent", "waiting", "again", "failed", "off", "left"], self.out["states"])

    def test_without_corex_config_nothing_is_listed_and_nothing_breaks(self) -> None:
        run = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/Signups/SignupData.php';
MizzeySite\Signups\SignupData::list(new class { public function container(): never { exit('asked'); } });
MizzeySite\Signups\SignupData::list(null);
echo class_exists('MizzeySite\Signups\SignupSource', false) ? 'loaded' : 'quiet';
"""
        done = subprocess.run([shutil.which("php") or "php", "-r", run, str(SRC)], capture_output=True, text=True)
        self.assertEqual("quiet", done.stdout, done.stderr)


if __name__ == "__main__":
    unittest.main()
