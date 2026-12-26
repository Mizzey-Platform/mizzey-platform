"""The activity log names who was locked out, with either form of CoreX's lockout event (specs/031, AC-2)."""
import json
import pathlib
import shutil
import subprocess
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[2]
LOG = ROOT / "mizzey-site" / "src" / "Security" / "StaffActivityLog.php"

HARNESS = r"""<?php
define('ABSPATH', __DIR__);
class WP_User { public $ID = 7; public $user_login = 'sara'; }
function get_user_by($by, $value) {
    $known = ['login' => 'sara', 'email' => 'sara@example.test', 'id' => 7];
    return ($known[$by] ?? null) === $value ? new WP_User() : false;
}
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return $value; }
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1];
$out = [];
MizzeySite\Security\StaffActivityLog::$sink = function (array $entry) use (&$out) { $out[] = $entry; };
$until = new DateTimeImmutable('2026-12-25T12:00:00+00:00');
$events = [
    (object) ['identity' => 'sara', 'clientIp' => '203.0.113.71', 'lockedUntil' => $until],
    (object) ['identity' => 'ghost', 'clientIp' => '203.0.113.71', 'lockedUntil' => $until],
    (object) ['userId' => 7, 'identityFingerprint' => 'a1', 'networkFingerprint' => 'b2', 'lockedUntil' => $until],
    (object) ['userId' => null, 'identityFingerprint' => 'a1', 'networkFingerprint' => 'b2', 'lockedUntil' => $until],
];
foreach ($events as $event) { MizzeySite\Security\StaffActivityLog::lockedOut($event); }
echo json_encode($out);
"""


@unittest.skipUnless(shutil.which("php"), "PHP is not on this machine")
class LockoutLog(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        run = subprocess.run(["php", "--", str(LOG)], input=HARNESS, capture_output=True, text=True, encoding="utf-8", timeout=60)
        assert run.returncode == 0, run.stdout + run.stderr
        cls.typed, cls.ghost, cls.by_id, cls.nobody = json.loads(run.stdout)

    def test_the_typed_name_and_the_address_of_the_event_are_kept(self):
        self.assertEqual((7, "sara", "sara", "203.0.113.71"), self.row(self.typed))

    def test_a_name_with_no_account_is_kept_as_it_was_typed(self):
        self.assertEqual((0, "ghost", "203.0.113.71"), (self.ghost["actor_id"], self.ghost["target_label"], self.ghost["context"]["address"]))

    def test_an_event_with_only_the_account_id_still_names_the_account_and_the_address(self):
        self.assertEqual((7, "sara", "sara", "203.0.113.9"), self.row(self.by_id))

    def test_every_entry_says_until_when(self):
        for entry in (self.typed, self.ghost, self.by_id, self.nobody):
            self.assertEqual("2026-12-25T12:00:00+00:00", entry["context"]["locked_until"])

    def test_an_event_for_no_account_is_recorded_with_its_address(self):
        self.assertEqual((0, "203.0.113.9"), (self.nobody["actor_id"], self.nobody["context"]["address"]))
        self.assertEqual(self.nobody["actor_label"], self.nobody["target_label"])

    @staticmethod
    def row(entry):
        return entry["actor_id"], entry["actor_label"], entry["target_label"], entry["context"]["address"]


if __name__ == "__main__":
    unittest.main()
