"""The staff sign-in address stays private (specs/070, `Security/PrivateDoor.php`): CoreX's login protection moves
wp-login.php to an address of its own and writes it wherever WordPress builds a sign-in link. Only staff may be given it.
"""

from __future__ import annotations

import json
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = r"""
define('ABSPATH', __DIR__);
class WP_User { public $ID; public array $caps; public function __construct($id, array $caps = []) { $this->ID = $id; $this->caps = $caps; } }
class WC_Session_Handler { public $cookie = false; public function has_session() { return false; } public function set_customer_session_cookie($on) { $this->cookie = $on; } }
class Sent extends Exception {}
function add_filter(...$a) {} function add_action(...$a) {} function __($t, $d = '') { return $t; }
function user_can($user, $cap) { return in_array($cap, $user->caps, true); }
function wp_get_current_user() { return $GLOBALS['me']; }
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function apply_filters($name, $value, ...$a) { return match ($name) { 'wpml_current_language' => 'en', 'wpml_object_id' => 'ar' === ($a[2] ?? '') ? 12 : 11, default => $value }; }
function wc_get_page_id($page) { return 11; }
function get_permalink($id) { return 'https://store.test/' . (12 === $id ? 'ar/' : '') . 'my-account/'; }
function add_query_arg($args, $url) { $q = []; foreach ($args as $k => $v) { $q[] = "$k=$v"; } return $url . '?' . implode('&', $q); }
function wc_get_endpoint_url($e, $v, $base) { return $base . $e . '/'; }
function is_account_page() { return $GLOBALS['on_account']; }
function absint($n) { return abs((int) $n); } function sanitize_text_field($t) { return trim($t); } function wp_unslash($t) { return $t; }
function nocache_headers() {}
function wp_validate_user_request_key($id, $key) { return 12 === $id && 'k3y' === $key ? true : (object) ['error' => 'expired']; }
function do_action($name, $id) { $GLOBALS['did'][] = [$name, $id]; }
function WC() { return (object) ['session' => $GLOBALS['session']]; }
function wc_add_notice($text, $kind) { $GLOBALS['notice'] = [$kind, $text]; }
function wp_safe_redirect($url) { throw new Sent($url); }
require 'mizzey-site/src/Security/StaffActivityLog.php';
require 'mizzey-site/src/Security/PrivateDoor.php';
use MizzeySite\Security\PrivateDoor as Door;
$door = 'https://store.test/private-door/';
$who = ['guest' => new WP_User(0), 'customer' => new WP_User(7, ['read']), 'staff' => new WP_User(3, ['edit_shop_orders'])];
$out = [];
foreach ($who as $name => $GLOBALS['me']) {
    $out['address'][$name] = [Door::address($door . '?redirect_to=x&reauth=1'), Door::address('https://store.test/wp-login.php')];
}
$GLOBALS['me'] = $who['guest'];
$GLOBALS['pagenow'] = 'wp-login.php';
$out['on_the_door'] = Door::address($door);
$GLOBALS['pagenow'] = 'index.php';
$out['redirect'] = array_map([Door::class, 'redirect'], ['https://store.test/shop/?x=wp-login.php', 'https://store.test/wp-login.php?action=rp', 'wp-login.php?checkemail=confirm', 'https://store.test/cart/']);
$reset = $door . '?login=l%40x&key=K3y%2B1&action=rp&wp_lang=en_US';
$confirm = $door . '?action=confirmaction&request_id=12&confirm_key=k3y';
$out['letters'] = ['customer' => Door::letterLink($reset, $who['customer'], 'ar'), 'staff' => Door::letterLink($reset, $who['staff'], 'en'), 'confirm' => Door::letterLink($confirm, $who['customer'], 'en'), 'no_account' => Door::letterLink($confirm, null, 'ar'), 'confirm_staff' => Door::letterLink($confirm, $who['staff'], 'en')];
$ask = static function (array $get, bool $account = true): array {
    $_GET = $get; $GLOBALS['on_account'] = $account; $GLOBALS['did'] = []; $GLOBALS['notice'] = null; $GLOBALS['session'] = new WC_Session_Handler(); $to = null;
    try { Door::confirm(); } catch (Sent $s) { $to = $s->getMessage(); }
    return [$to, $GLOBALS['did'], $GLOBALS['notice'][0] ?? null, $GLOBALS['session']->cookie];
};
$good = ['action' => 'confirmaction', 'request_id' => '12', 'confirm_key' => 'k3y'];
$out['confirm'] = ['good' => $ask($good), 'wrong_key' => $ask(['confirm_key' => 'no'] + $good), 'arrays' => $ask(['request_id' => ['12'], 'confirm_key' => ['k3y']] + $good), 'elsewhere' => $ask($good, false), 'nothing' => $ask([])];
echo json_encode($out, JSON_UNESCAPED_SLASHES);
"""
ACCOUNT = "https://store.test/my-account/"


class PrivateDoor(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        done = subprocess.run(["php", "-r", SCRIPT], cwd=ROOT, capture_output=True, text=True, encoding="utf-8", timeout=30)
        if done.returncode or not done.stdout.startswith("{"):
            raise AssertionError(done.stderr or done.stdout)
        cls.out = json.loads(done.stdout)

    def test_only_staff_are_given_the_private_address(self) -> None:
        public = "https://store.test/wp-login.php"
        self.assertEqual([ACCOUNT, public], self.out["address"]["guest"])
        self.assertEqual([ACCOUNT, public], self.out["address"]["customer"])
        self.assertEqual(["https://store.test/private-door/?redirect_to=x&reauth=1", public], self.out["address"]["staff"])
        self.assertEqual("https://store.test/private-door/", self.out["on_the_door"], "the sign-in page's own links stay")

    def test_a_redirect_that_only_mentions_the_sign_in_file_is_not_moved_to_it(self) -> None:
        self.assertEqual(
            ["https://store.test/shop/?x=wp-login%2Ephp", "https://store.test/wp-login.php?action=rp", "wp-login.php?checkemail=confirm", "https://store.test/cart/"],
            self.out["redirect"],
        )

    def test_a_customers_letters_lead_to_my_account_and_staff_keep_wordpress_s(self) -> None:
        letters = self.out["letters"]
        self.assertEqual("https://store.test/ar/my-account/lost-password/?key=K3y%2B1&id=7", letters["customer"])
        self.assertEqual(ACCOUNT + "?action=confirmaction&request_id=12&confirm_key=k3y", letters["confirm"])
        self.assertEqual("https://store.test/ar/my-account/?action=confirmaction&request_id=12&confirm_key=k3y", letters["no_account"])
        self.assertIn("/private-door/", letters["staff"])
        self.assertIn("/private-door/", letters["confirm_staff"])

    def test_a_request_is_confirmed_on_my_account_by_its_own_key_only(self) -> None:
        confirm = self.out["confirm"]
        self.assertEqual([ACCOUNT, [["user_request_action_confirmed", 12]], "success", True], confirm["good"])
        self.assertEqual([ACCOUNT, [], "error", True], confirm["wrong_key"])
        self.assertEqual([ACCOUNT, [], "error", True], confirm["arrays"])
        self.assertEqual([None, [], None, False], confirm["elsewhere"])
        self.assertEqual([None, [], None, False], confirm["nothing"])


if __name__ == "__main__":
    unittest.main()
