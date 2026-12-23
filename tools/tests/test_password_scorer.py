"""The quick password score is the library's own score (specs/068 FR-013).

PasswordScorer replaces one slow step of the bundled zxcvbn library. Here the real classes judge the same passwords both
ways: every part of the answer must be the same, and the slowest crafted password must cost well under the library's time.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parents[2] / "mizzey-site"

CODE = r"""
define('ABSPATH', '/'); require $argv[1] . '/lib/autoload.php'; require $argv[1] . '/src/Accounts/PasswordScorer.php';
$library = new \ZxcvbnPhp\Zxcvbn(); $ours = new \MizzeySite\Accounts\PasswordScorer(); mt_srand(3);
$parts = ['orange', 'river', 'mizzey', 'table', 'P4ssw0rd', 'p@55word', '1234', 'qu1et', 'blu3', '$un', '2026', 'Cairo', 'l4mp', ' ', '-', '!',
    'm00n', 'qwerty', 'aaaa', 'a|ex', 'l0v3', 'dr@g0n', 'شمس', 'é', 'İx', '7ree', '(at', 'moh4med'];
$all = static fn (array $x): array => [$x['score'], $x['guesses'], $x['feedback'], array_map('get_object_vars', $x['sequence'])];
$different = []; $swapped = 0;
for ($i = 0; $i < 400; $i++) {
    $password = '';
    while (mb_strlen($password) < 1 + $i % 40) { $password .= $parts[mt_rand(0, count($parts) - 1)]; }
    $password = mb_substr($password, 0, 40); $own = ['mizzey', 'moh4med', 'Someone@example.invalid', '12345', 'a-word-longer-than-any-in-the-lists'];
    $a = $library->passwordStrength($password, $own); $b = $ours->passwordStrength($password, $own);
    if ($all($a) != $all($b)) { $different[] = $password; }
    foreach ($a['sequence'] as $match) { if (! empty($match->l33t)) { $swapped++; break; } }
}
$own = ['a-word-longer-than-any-in-the-lists']; $long = '4-word-longer-than-any-in-the-lists';
$same_long = $all($library->passwordStrength($long, $own)) == $all($ours->passwordStrength($long, $own));
$again = $ours->passwordStrength('x4hm3d-lamp', []); $named = $ours->passwordStrength('x4hm3d-lamp', ['ahmed']);
$twice = $all($again) == $all($library->passwordStrength('x4hm3d-lamp', [])) && $all($named) == $all($library->passwordStrength('x4hm3d-lamp', ['ahmed'])) && $all($again) != $all($named);
$worst = substr(str_repeat('4@8({[<3691!|1|70$5+7%2z', 5), 0, 40); $repeated = str_repeat('4@8({[<3691!|70$5+%2', 2);
$best = static function ($scorer, string $worst): float { $best = INF; for ($i = 0; $i < 3; $i++) { $s = microtime(true); $scorer->passwordStrength($worst, ['x']); $best = min($best, microtime(true) - $s); } return $best; };
echo json_encode(['different' => $different, 'swapped' => $swapped, 'long' => $same_long, 'twice' => $twice, 'share' => $best($ours, $worst) / $best($library, $worst),
    'repeated' => $best($ours, $repeated) / $best($library, $repeated)]);
"""


class PasswordScorer(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("the PHP command line is needed")
        done = subprocess.run([php, "-d", "xdebug.mode=off", "-r", CODE, "--", str(SITE)], capture_output=True, text=True, encoding="utf-8", timeout=300)
        assert done.returncode == 0, done.stdout + done.stderr
        cls.said = json.loads(done.stdout)

    def test_every_answer_is_the_library_s(self) -> None:
        self.assertEqual([], self.said["different"])
        self.assertTrue(self.said["long"], "the shopper's own long word, with a letter swapped")
        self.assertGreater(self.said["swapped"], 100, "too few of the passwords had letter swaps for the check to mean anything")

    def test_the_same_password_with_other_words_is_judged_afresh(self) -> None:
        self.assertTrue(self.said["twice"])

    def test_the_slowest_passwords_cost_under_half(self) -> None:
        self.assertLess(self.said["share"], 0.5)
        self.assertLess(self.said["repeated"], 0.6, "a part said twice, which the library judges in its own way")


if __name__ == "__main__":
    unittest.main()
