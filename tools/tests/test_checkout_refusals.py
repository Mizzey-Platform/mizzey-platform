"""A refused step, delivery method or discount code at checkout (specs/074): the page says it in place, so the answer to the page's own
request is a 200 that carries the refusal, and the browser writes no failed request in its console. A post without
script keeps the refusal's own status, and so does every other request to the store.
"""

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RUN = r"""
namespace MizzeySite\Checkout {
// PHP's own header() sends nothing under the CLI, so the step's call to it is written down here instead.
function header($line) { $GLOBALS['lines'][] = $line; }
}
namespace {
const ABSPATH = '/'; const MINUTE_IN_SECONDS = 60;
class Sent extends Exception {}
function __($t, $d = null) { return $t; }
function add_action(...$a) {}
function add_filter($hook, $call, $at = 10) { $GLOBALS['hooks'][$hook][] = [$at, $call]; }
function is_checkout() { return true; }
function nocache_headers() {}
function wp_unslash($v) { return $v; }
function sanitize_text_field($v) { return trim($v); }
function status_header($status) { $GLOBALS['status'] = $status; }
function wp_send_json($body, $status = null) { throw new Sent(json_encode([$status ?? 200, $body])); }
class WP_REST_Request {
    public function __construct(private string $route, private bool $page) {}
    public function get_route() { return $this->route; }
    public function get_header($name) { return $this->page && 'X-Mizzey-Checkout' === $name ? '1' : null; }
}
class WP_REST_Response {
    public function __construct(private $data, private int $status, private array $headers = []) {}
    public function get_data() { return $this->data; }
    public function set_data($data) { $this->data = $data; }
    public function get_status() { return $this->status; }
    public function set_status($status) { $this->status = $status; }
    public function get_headers() { return $this->headers; }
    public function header($name, $value) { $this->headers[$name] = $value; }
}
// The lock is busy, so every step is refused at its first check: the limit, before the nonce and the address.
$GLOBALS['wpdb'] = new class { public string $prefix = 'wp_'; public function prepare($q, ...$a) { return $q; } public function get_var($q) { return 0; } };
spl_autoload_register(static function ($class) use ($argv) {
    $file = $argv[1] . '/mizzey-site/src/' . str_replace('\\', '/', substr($class, 11)) . '.php';
    if (is_file($file)) { require $file; }
});
require $argv[1] . '/mizzey-theme/inc/checkout-page.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$out = ['steps' => [], 'writes' => []];
foreach (['Address' => '_mizzey_checkout', 'Shipping' => '_mizzey_shipping', 'Payment' => '_mizzey_payment'] as $step => $field) {
    $_POST = [$field => 'nonce'];
    foreach (['script' => 'application/json', 'plain' => 'text/html'] as $kind => $accept) {
        $_SERVER['HTTP_ACCEPT'] = $accept;
        $GLOBALS['status'] = null;
        $GLOBALS['lines'] = [];
        try {
            ("\\MizzeySite\\Checkout\\Checkout" . $step)::handle();
            $out['steps'][$step][$kind] = [$GLOBALS['status']];
        } catch (Sent $sent) {
            $out['steps'][$step][$kind] = array_merge(json_decode($sent->getMessage(), true), [$GLOBALS['lines']]);
        }
    }
}
$served = static function (string $route, bool $page, int $status) use (&$out): array {
    $answer = new WP_REST_Response(['code' => 'refused', 'message' => 'We could not find this code.'], $status, ['Retry-After' => '30']);
    $hooks = $GLOBALS['hooks']['rest_post_dispatch'] ?? [];
    foreach ($hooks as [$at, $call]) {
        if (is_string($call) && str_starts_with($call, 'MizzeySite\\Theme\\Checkout\\')) { $out['late'] = $at; $answer = $call($answer, null, new WP_REST_Request($route, $page)); }
    }
    return [$answer->get_status(), $answer->get_data(), $answer->get_headers()];
};
$cases = static fn (string $code): array => ['wrong' => $served($code, true, 400), 'limit' => $served($code, true, 429), 'good' => $served($code, true, 200), 'broken' => $served($code, true, 500),
    'session' => $served($code, true, 403), 'nonce' => $served($code, true, 401), 'order limit' => $served('/wc/store/v1/checkout', true, 429), 'elsewhere' => $served($code, false, 400), 'order' => $served('/wc/store/v1/checkout', true, 400), 'near' => $served($code . 's', true, 400)];
foreach (['apply-coupon', 'remove-coupon', 'select-shipping-rate'] as $write) { $out['writes'][$write] = $cases('/wc/store/v1/cart/' . $write); }
echo json_encode($out);
}
"""


class CheckoutRefusals(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        run = subprocess.run([php, "-r", RUN, "--", str(ROOT)], capture_output=True, text=True, encoding="utf-8")
        if run.returncode != 0 or not run.stdout.startswith("{"):
            raise AssertionError(run.stdout + run.stderr)
        cls.out = json.loads(run.stdout)

    def test_a_refused_step_answers_the_page_in_place_and_a_plain_post_with_its_status(self) -> None:
        self.assertEqual(["Address", "Shipping", "Payment"], list(self.out["steps"]))
        for step, answers in self.out["steps"].items():
            status, body, headers = answers["script"]
            self.assertEqual((200, False), (status, body["ok"]), step)
            self.assertIn("Too many changes in a short time.", body["message"], step)
            self.assertEqual([429], answers["plain"], step)
            # The limit's wait goes with the 200: a caller that reads headers still learns when to come back.
            self.assertEqual(1, len(headers), (step, headers))
            self.assertRegex(headers[0], r"^Retry-After: [1-9]\d*$", step)

    def test_a_refused_code_or_method_is_a_200_that_carries_its_refusal_for_the_checkout_page_only(self) -> None:
        self.assertEqual(["apply-coupon", "remove-coupon", "select-shipping-rate"], list(self.out["writes"]))
        for write, answers in self.out["writes"].items():
            for case, status in (("wrong", 400), ("limit", 429)):
                with self.subTest(write=write, case=case):
                    self.assertEqual(200, answers[case][0])
                    self.assertEqual({"code": "refused", "message": "We could not find this code.", "mizzey_refused": status}, answers[case][1])
                    self.assertEqual({"Retry-After": "30", "Cache-Control": "no-store"}, answers[case][2])
            # Place order and a failed nonce keep their status, and so does a request from anywhere else.
            for case, status in (("good", 200), ("broken", 500), ("session", 403), ("nonce", 401), ("elsewhere", 400), ("order", 400), ("order limit", 429), ("near", 400)):
                with self.subTest(write=write, case=case):
                    self.assertEqual([status, {"code": "refused", "message": "We could not find this code."}, {"Retry-After": "30"}], answers[case])
        # After the limits have said their wait in the answer's header (TooManyRequests::header(), at 10).
        self.assertGreater(self.out["late"], 10)


if __name__ == "__main__":
    unittest.main()
