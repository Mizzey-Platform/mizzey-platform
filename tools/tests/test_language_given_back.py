"""Work done in another language gives the page its own language back (specs/021, 066 and 020).

WPML keeps its switches on a stack: naming a language adds one, null takes the last away. WooCommerce Multilingual makes
its own switch around its emails and gives it back with null, so a switch of ours closed by naming the language found
leaves one behind, and the page goes on in the email's language: the new account email of an Arabic account made on an
English page.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

RUN = r"""
define('ABSPATH', __DIR__);
$GLOBALS['stack'] = ['en'];
function do_action($hook, $language = null) {
    if ('wpml_switch_language' !== $hook) { return; }
    if (null === $language) { count($GLOBALS['stack']) > 1 && array_pop($GLOBALS['stack']); } else { $GLOBALS['stack'][] = $language; }
}
function apply_filters($hook, $value = null) {
    return match ($hook) {
        'wpml_current_language' => end($GLOBALS['stack']),
        'wpml_active_languages' => ['en' => ['default_locale' => 'en_US'], 'ar' => ['default_locale' => 'ar']],
        default => $value,
    };
}
function switch_to_locale($locale) { return true; }
function restore_previous_locale() {}
class WC_Order { public function get_meta($key) { return 'ar'; } }
foreach (['Emails/OrderLanguage', 'Signups/SignupStore', 'Signups/Welcome'] as $file) { require $argv[1] . '/' . $file . '.php'; }
$wrapped = static function (callable $ours): array {
    $GLOBALS['stack'] = ['en'];
    // As WooCommerce Multilingual does around an email it sends in Arabic.
    do_action('wpml_switch_language', 'ar');
    $in = $ours(static fn () => end($GLOBALS['stack']));
    do_action('wpml_switch_language', null);

    return [$in, end($GLOBALS['stack']), count($GLOBALS['stack'])];
};
echo json_encode([
    'welcome' => $wrapped(static fn (callable $work) => MizzeySite\Signups\Welcome::during('ar', $work)),
    'order'   => $wrapped(static fn (callable $work) => MizzeySite\Emails\OrderLanguage::during(new WC_Order(), $work)),
    'none'    => $wrapped(static fn (callable $work) => MizzeySite\Signups\Welcome::during('', $work)),
]);
"""


# Word lists and a calendar as WPML gives them back after WordPress was in English: empty, or filled in English.
STALE = r"""
define('ABSPATH', __DIR__);
class NOOP_Translations {}
class Filled {}
class WP_Locale { public $month; public function __construct() { $this->month = $GLOBALS['l10n']['default'] instanceof Filled ? 'ديسمبر' : 'December'; } }
function do_action() {}
function apply_filters($hook, $value = null) { return 'wpml_active_languages' === $hook ? ['ar' => ['default_locale' => 'ar']] : $value; }
function switch_to_locale($locale) { return false; } // WordPress already counts itself in Arabic, so it loads nothing.
function determine_locale() { return 'ar'; }
function load_default_textdomain($locale) { $GLOBALS['l10n']['default'] = new Filled(); $GLOBALS['loaded'][] = $locale; }
require $argv[1] . '/Emails/OrderLanguage.php';
$GLOBALS['loaded'] = [];
$GLOBALS['l10n'] = ['default' => new NOOP_Translations(), 'mizzey-site' => new NOOP_Translations(), 'woocommerce' => new Filled()];
$GLOBALS['wp_locale'] = new WP_Locale();
$before = $GLOBALS['wp_locale']->month;
echo json_encode(MizzeySite\Emails\OrderLanguage::in('ar', static fn () => [$before, $GLOBALS['wp_locale']->month, array_keys($GLOBALS['l10n']), $GLOBALS['loaded']]));
"""


class LanguageGivenBack(unittest.TestCase):
    def test_an_arabic_email_leaves_an_english_page_english(self) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        done = subprocess.run([php, "-r", RUN, str(SRC)], capture_output=True, text=True, encoding="utf-8")
        self.assertEqual(0, done.returncode, done.stderr or done.stdout)
        self.assertEqual({way: ["ar", "en", 1] for way in ("welcome", "order", "none")}, json.loads(done.stdout))

    def test_an_arabic_email_after_an_english_one_has_arabic_words_and_months(self) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        done = subprocess.run([php, "-r", STALE, str(SRC)], capture_output=True, text=True, encoding="utf-8")
        self.assertEqual(0, done.returncode, done.stderr or done.stdout)
        before, month, lists, loaded = json.loads(done.stdout)
        self.assertEqual("December", before)
        self.assertEqual("ديسمبر", month)
        self.assertEqual(["ar"], loaded)
        self.assertCountEqual(["default", "woocommerce"], lists, "the plugin's empty list is dropped, so it loads when next asked for")

    def test_the_review_invitation_is_sent_through_the_orders_language(self) -> None:
        sent = (SRC / "Reviews" / "ReviewInvitation.php").read_text(encoding="utf-8")
        self.assertIn("OrderLanguage::during($order,", sent)
        self.assertNotIn("wpml_switch_language", sent)

    def test_no_email_closes_its_switch_by_naming_the_language_found(self) -> None:
        named = [path.relative_to(SRC).as_posix() for part in ("Emails", "Reviews", "Signups") for path in (SRC / part).rglob("*.php")
                 if re.search(r"wpml_switch_language', \$(current|found|before)\w*", path.read_text(encoding="utf-8"))]
        self.assertEqual([], named)


if __name__ == "__main__":
    unittest.main()
