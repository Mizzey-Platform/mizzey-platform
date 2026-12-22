"""The address lines in one language (specs/074, FR-019): the real `AddressDirectory` over the bundled list. Every city and
district is found by its stored name and printed by the page's name of it, and its governorate in that same language,
whatever language WooCommerce's own list of governorates was first read in, spelled as Arabic is written.
"""

import json
import subprocess
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parents[2] / "mizzey-site"

RUN = r"""
$root = $argv[1]; $GLOBALS['ar'] = false; $GLOBALS['o'] = [];
const ABSPATH = '/'; const MINUTE_IN_SECONDS = 60;
function __($t, $d = null) { return $t; }
function _x($t, $c, $d = null) { return $t; }
function is_rtl() { return $GLOBALS['ar']; }
function apply_filters($h, $v) { return $v; }
function get_option($k, $d = false) { return $GLOBALS['o'][$k] ?? $d; }
function update_option($k, $v, ...$a) { $GLOBALS['o'][$k] = $v; return true; }
function add_option($k, $v, ...$a) { $GLOBALS['o'][$k] = $v; return true; }
function get_transient($k) { return false; }
function has_action(...$a) { return true; }
function did_action($a) { return 1; }
function get_file_data(...$a) { return []; }
function wp_json_file_decode($f, $o = []) { return json_decode(file_get_contents($f), true); }
function WC() { return (object) ['countries' => new class { public function get_states($c) { return ['EG-02' => 'first read', 'XX' => 'Only WooCommerce']; } }]; }
spl_autoload_register(static function ($class) use ($root) {
    $file = $root . '/src/' . str_replace('\\', '/', substr($class, 11)) . '.php';
    if (is_file($file)) { require $file; }
});
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\CheckoutAddress;
$out = ['districts' => 0, 'governorates' => 0, 'wrong' => [], 'unknown' => AddressDirectory::stateName('XX'), 'none' => AddressDirectory::stateName('')];
foreach (AddressDirectory::governorates() as $code => $governorate) {
    $out['governorates']++;
    foreach ([false, true] as $ar) {
        $GLOBALS['ar'] = $ar;
        $say = static fn (array $place): string => $ar && '' !== ($place['ar'] ?? '') ? $place['ar'] : $place['en'];
        $name = AddressDirectory::stateName((string) $code);
        // Printed as it is written; the list's own short spelling differs in the hamza and the last letter only.
        $short = static fn (string $t): string => strtr($t, ['أ' => 'ا', 'إ' => 'ا', 'ة' => 'ه', 'بورسعيد' => 'بور سعيد']);
        if ($ar ? $short($name) !== $say($governorate) && 'EG-28' !== (string) $code : $name !== $say($governorate)) { $out['wrong'][] = [$code, $ar, $name]; }
        if ($ar && 1 === preg_match('/ه$|^الا[سق]|^اس|^ال?بحر الاحمر/u', $name)) { $out['wrong'][] = [$code, 'spelling', $name]; }
        foreach ($governorate['cities'] as $city => $place) {
            foreach ($place['districts'] as $district => $item) {
                $out['districts'] += $ar ? 0 : 1;
                $shown = AddressDirectory::shown((string) $code, (string) $city, (string) $district);
                if ($shown !== [$say($place), $say($item)]) { $out['wrong'][] = [$code, $city, $district, $ar, $shown]; }
            }
        }
    }
}
$out['area'] = $out['line'] = [];
$places = [['city' => '6 October', 'district' => 'Abu Rawash'], ['city' => '٦ اكتوبر', 'district' => 'ابو رواش'], ['city' => 'My town', 'district' => 'My corner']];
foreach ([false, true] as $ar) {
    $GLOBALS['ar'] = $ar;
    $out['area'][] = CheckoutAddress::area(['state' => 'EG-02']);
    // The done Address line and the saved cards hold the places as they were stored, in either language.
    foreach ($places as $kept) { $out['line'][] = CheckoutAddress::line($kept + ['full_name' => 'Salma', 'place' => 'villa', 'building' => '14', 'address_1' => 'Nile St', 'state' => 'EG-25']); }
}
$out['wrong'] = array_slice($out['wrong'], 0, 5);
echo json_encode($out, JSON_UNESCAPED_UNICODE);
"""


class AddressNames(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        run = subprocess.run(["php", "-r", RUN, "--", str(SITE)], capture_output=True, text=True, encoding="utf-8", check=False)
        assert run.returncode == 0 and run.stdout.startswith("{"), (run.stdout + run.stderr)[:2000]
        cls.out = json.loads(run.stdout)

    def test_every_place_is_printed_by_the_page_languages_name(self):
        self.assertGreater(self.out["districts"], 1000)
        self.assertGreater(self.out["governorates"], 20)
        self.assertEqual([], self.out["wrong"])

    def test_the_governorate_does_not_follow_woocommerces_first_read(self):
        self.assertEqual(["Alexandria", "الإسكندرية"], self.out["area"])

    def test_the_address_line_prints_the_city_and_district_in_the_page_language_too(self):
        english = "Salma, Villa 14, Nile St, Abu Rawash, 6 October, Giza"
        arabic = "Salma, Villa 14, Nile St, ابو رواش, ٦ اكتوبر, الجيزة"
        self.assertEqual([english, english, "Salma, Villa 14, Nile St, My corner, My town, Giza",
                          arabic, arabic, "Salma, Villa 14, Nile St, My corner, My town, الجيزة"], self.out["line"])

    def test_a_governorate_the_list_does_not_hold_keeps_woocommerces_name(self):
        self.assertEqual(("Only WooCommerce", ""), (self.out["unknown"], self.out["none"]))


if __name__ == "__main__":
    unittest.main()
