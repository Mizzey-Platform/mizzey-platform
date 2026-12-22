"""Exercise navigation races without the shared WordPress integration database."""
import subprocess
import json
import unittest
from pathlib import Path


class NavigationRequests(unittest.TestCase):
    def test_request_and_history_regressions(self):
        root = Path(__file__).resolve().parents[2]
        result = subprocess.run(
            ["node", "--experimental-vm-modules", "--test", "mizzey-site/tests/browser/navigation-unit.cjs"],
            cwd=root, capture_output=True, text=True, encoding="utf-8", timeout=30,
        )
        self.assertEqual(0, result.returncode, result.stdout + result.stderr)

    def test_cross_site_page_and_count_readers_refuse_content(self):
        root = Path(__file__).resolve().parents[2]
        script = r'''
        $guard = null;
        function add_action($name, $callback, $priority = 10) { global $guard; if ($name === 'template_redirect') { $guard = $callback; } }
        function add_filter(...$args) {}
        function wp_unslash($value) { return $value; }
        function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $value)); }
        function esc_url_raw($value) { return $value; }
        function wp_parse_url($url) { return parse_url($url); }
        function home_url($path) { return 'https://store.test' . $path; }
        function nocache_headers() {}
        function status_header($status) { http_response_code($status); }
        require 'mizzey-theme/inc/navigation.php';
        [$_SERVER, $_GET] = json_decode($argv[1], true);
        ob_start();
        register_shutdown_function(function () { $body = ob_get_clean(); echo json_encode([http_response_code() ?: 200, $body]); });
        $guard();
        echo 'page content';
        '''
        cases = [
            ({"HTTP_X_IN_PLACE_NAVIGATION": "navigate", "HTTP_SEC_FETCH_SITE": "cross-site"}, {}, [403, ""]),
            ({"HTTP_X_IN_PLACE_NAVIGATION": "navigate", "HTTP_ORIGIN": "https://foreign.test"}, {}, [403, ""]),
            ({"HTTP_SEC_FETCH_SITE": "cross-site"}, {"mizzey_count": "1"}, [403, ""]),
            ({"HTTP_ORIGIN": "https://foreign.test"}, {"mizzey_count": "1"}, [403, ""]),
            ({"HTTP_X_IN_PLACE_NAVIGATION": "navigate", "HTTP_ORIGIN": "https://store.test:443", "HTTP_SEC_FETCH_SITE": "same-origin"}, {}, [200, "page content"]),
        ]
        for headers, query, expected in cases:
            with self.subTest(headers=headers, query=query):
                result = subprocess.run(["php", "-r", script, json.dumps([headers, query])], cwd=root, capture_output=True, text=True, timeout=10)
                self.assertEqual(0, result.returncode, result.stderr)
                self.assertEqual(expected, json.loads(result.stdout))

    def test_only_staff_are_told_the_private_sign_in_address(self):
        root = Path(__file__).resolve().parents[2]
        script = r'''
        [$staff, $signedIn] = json_decode($argv[1], true);
        function add_action(...$args) {}
        function add_filter(...$args) {}
        function apply_filters($name, $value, ...$args) { return $value; }
        function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
        function admin_url($path = '') { return 'https://store.test/wp-admin/'; }
        // As CoreX's login protection answers both.
        function wp_login_url() { return 'https://store.test/private-door/'; }
        function site_url($path = '') { return 'https://store.test/' . ('wp-login.php' === $path ? 'private-door/' : $path); }
        function is_admin_bar_showing() { global $staff; return $staff; }
        function is_user_logged_in() { global $signedIn; return $signedIn; }
        require 'mizzey-theme/inc/navigation.php';
        echo json_encode(InPlaceNavigation\config(), JSON_UNESCAPED_SLASHES);
        '''
        for who, staff, signed_in in (("a guest", False, False), ("a customer", False, True), ("staff", True, True)):
            with self.subTest(who=who):
                result = subprocess.run(["php", "-r", script, json.dumps([staff, signed_in])], cwd=root, capture_output=True, text=True, timeout=10)
                self.assertEqual(0, result.returncode, result.stdout + result.stderr)
                self.assertEqual(staff, "private-door" in result.stdout)
                self.assertIn("/wp-admin/", json.loads(result.stdout)["fullLoad"]["paths"])

    def test_speculative_renders_preserve_the_queued_event(self):
        root = Path(__file__).resolve().parents[2]
        script = r'''
        define('ABSPATH', __DIR__);
        class Session {
            public array $queue = [['id' => 'wishlist-action', 'event' => 'add_to_wishlist']];
            public function get($key, $default) { return $this->queue; }
            public function set($key, $value) { $this->queue = $value; }
        }
        $session = new Session();
        function WC() { global $session; return (object) ['session' => $session]; }
        require 'mizzey-site/src/Marketing/Events.php';
        $speculative = [];
        foreach (['HTTP_X_IN_PLACE_NAVIGATION' => 'prefetch', 'HTTP_SEC_PURPOSE' => 'prefetch;prerender', 'HTTP_PURPOSE' => 'prefetch'] as $name => $value) {
            $_SERVER[$name] = $value;
            $speculative[] = MizzeySite\Marketing\Events::drain();
            unset($_SERVER[$name]);
        }
        echo json_encode([$speculative, MizzeySite\Marketing\Events::drain(), MizzeySite\Marketing\Events::drain()]);
        '''
        result = subprocess.run(["php", "-r", script], cwd=root, capture_output=True, text=True, timeout=10)
        self.assertEqual(0, result.returncode, result.stderr)
        speculative, displayed, repeated = json.loads(result.stdout)
        self.assertEqual([[], [], []], speculative)
        self.assertEqual([{"id": "wishlist-action", "event": "add_to_wishlist"}], displayed)
        self.assertEqual([], repeated)
