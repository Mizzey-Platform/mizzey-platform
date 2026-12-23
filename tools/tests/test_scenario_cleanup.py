"""The site scenarios leave a test site as they found it, also after one of them was stopped half way.

A scenario ended from outside (a time limit) never reaches its own clean-up. t108 left its menu, with the slug the header
reads, and a long store name behind, and other scenarios failed on them. PHP runs here with stand-ins for WordPress.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parents[2] / "mizzey-site" / "tests" / "integration"

STUBS = r"""
namespace {
    class WooCommerce {}
    $GLOBALS['options'] = array();
    function add_filter() {}
    function remove_filter() {}
    function add_action() {}
    function doing_action() { return false; }
    function did_action() { return 0; }
    function get_bloginfo() { return ''; }
    function wp_json_encode($v) { return json_encode($v); }
    function get_option($n, $d = false) { return $GLOBALS['options'][$n] ?? $d; }
    function update_option($n, $v) { $GLOBALS['options'][$n] = $v; return true; }
    function delete_option($n) { unset($GLOBALS['options'][$n]); return true; }
    function set_theme_mod($n, $v) { $GLOBALS['options']["mod:$n"] = $v; }
    function get_theme_mod($n) { return $GLOBALS['options']["mod:$n"] ?? false; }
    function remove_theme_mod($n) { unset($GLOBALS['options']["mod:$n"]); }
"""


def php(body: str) -> dict:
    exe = shutil.which("php")
    if exe is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([exe, "-r", STUBS + body + "}", str(HERE)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode:
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout.strip().splitlines()[-1])


class ScenarioCleanup(unittest.TestCase):
    def test_a_clean_up_that_fails_does_not_stop_the_others_and_fails_the_scenario(self) -> None:
        said = php(r"""
            require $argv[1] . '/_bootstrap.php';
            $s = new \MizzeySite\Tests\Integration\Scenario('t00-stub', 'STUB');
            $s->on_finish(static function () { throw new \RuntimeException('the first one broke'); });
            $s->on_finish(static function () use ($s) { $s->note('the second one ran'); });
            $s->finish(true);
        """)
        self.assertIn("the second one ran", said["observed"])
        self.assertIn("the first one broke", " ".join(said["observed"]))
        self.assertFalse(said["pass"])

    def test_only_what_t108_named_counts_as_its_leftover(self) -> None:
        names = ["s2-fafnv Beauty", "s2-fafnv \u0627\u0644\u062c\u0645\u0627\u0644", "s2-fafnv-customer", "s2-fafnv header",
                 "Beauty", "S2-pack speaker", "s2-fafnvx Beauty", "Our s2-fafnv Beauty", "s2-set", "s3-t109-mjywd-footer"]
        said = php("require $argv[1] . '/_leftovers.php'; $out = array();"
                   f"foreach (json_decode({json.dumps(names)!r}, true) as $n) "
                   "{ $out[$n] = \\MizzeySite\\Tests\\Integration\\is_t108_leftover($n); } echo json_encode($out);")
        self.assertEqual(names[:4], [name for name in names if said[name]])

    def test_the_store_name_and_logo_come_back_as_recorded_before_the_change(self) -> None:
        said = php(r"""
            require $argv[1] . '/_leftovers.php';
            $GLOBALS['options'] = array('blogname' => 'The store', 'site_logo' => 7, 'mod:custom_logo' => 7);
            \MizzeySite\Tests\Integration\t108_keep_identity();
            update_option('blogname', 's2-fafnv Mizzey (staging) demonstration store of the long name');
            delete_option('site_logo');
            remove_theme_mod('custom_logo');
            \MizzeySite\Tests\Integration\t108_keep_identity();
            $first = \MizzeySite\Tests\Integration\t108_restore_identity();
            $second = \MizzeySite\Tests\Integration\t108_restore_identity();
            echo json_encode(array('first' => $first, 'second' => $second, 'options' => $GLOBALS['options']));
        """)
        self.assertEqual({"blogname": "The store", "site_logo": 7, "mod:custom_logo": 7}, said["options"])
        self.assertTrue(said["first"])
        self.assertFalse(said["second"])

    def test_a_long_name_with_no_record_goes_back_to_the_brand(self) -> None:
        said = php(r"""
            require $argv[1] . '/_leftovers.php';
            $GLOBALS['options'] = array('blogname' => 's2-fafnv Mizzey (staging) demonstration store of the long name');
            \MizzeySite\Tests\Integration\t108_restore_identity();
            echo json_encode($GLOBALS['options']);
        """)
        self.assertEqual({"blogname": "Mizzey"}, said)


if __name__ == "__main__":
    unittest.main()
