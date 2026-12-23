"""A discount code refused on the cart page (specs/072 C3, C4; specs/076): the page says it in place, so the answer to the
page's own request is a 200 that carries the refusal, and the browser writes no failed request in its console. A session
that ran out, the lines' own writes and every request from elsewhere keep their status.
"""

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RUN = r"""
const ABSPATH = '/';
function add_action(...$a) {}
function add_filter($hook, $call, $at = 10) { $GLOBALS['hooks'][$hook][] = [$at, $call]; }
class WP_REST_Request {
    public function __construct(private string $route, private bool $page) {}
    public function get_route() { return $this->route; }
    public function get_header($name) { return $this->page && 'X-Mizzey-Cart' === $name ? '1' : null; }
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
require $argv[1] . '/mizzey-theme/inc/cart-page.php';
$out = ['late' => 0, 'writes' => []];
$served = static function (string $route, bool $page, int $status) use (&$out): array {
    $answer = new WP_REST_Response(['code' => 'mizzey_code_refused', 'message' => 'This code has expired.'], $status, ['Retry-After' => '30']);
    foreach ($GLOBALS['hooks']['rest_post_dispatch'] ?? [] as [$at, $call]) {
        $out['late'] = $at;
        $answer = $call($answer, null, new WP_REST_Request($route, $page));
    }
    return [$answer->get_status(), $answer->get_data(), $answer->get_headers()];
};
$cart = '/wc/store/v1/cart/';
foreach (['apply-coupon', 'remove-coupon'] as $write) {
    $out['writes'][$write] = [
        'wrong' => $served($cart . $write, true, 400), 'limit' => $served($cart . $write, true, 429),
        'good' => $served($cart . $write, true, 200), 'nonce' => $served($cart . $write, true, 401), 'session' => $served($cart . $write, true, 403),
        'broken' => $served($cart . $write, true, 500), 'elsewhere' => $served($cart . $write, false, 400),
        'line' => $served($cart . 'update-item', true, 400), 'order' => $served('/wc/store/v1/checkout', true, 400), 'near' => $served($cart . $write . 's', true, 400),
    ];
}
echo json_encode($out);
"""


class CartCodeRefusals(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        run = subprocess.run([php, "-r", RUN, "--", str(ROOT)], capture_output=True, text=True, encoding="utf-8")
        if run.returncode != 0 or not run.stdout.startswith("{"):
            raise AssertionError(run.stdout + run.stderr)
        cls.out = json.loads(run.stdout)

    def test_a_refused_code_is_a_200_that_carries_its_refusal_for_the_cart_page_only(self) -> None:
        said = {"code": "mizzey_code_refused", "message": "This code has expired."}
        self.assertEqual(["apply-coupon", "remove-coupon"], list(self.out["writes"]))
        for write, answers in self.out["writes"].items():
            for case, status in (("wrong", 400), ("limit", 429)):
                with self.subTest(write=write, case=case):
                    # The limit's wait stays with it, and nothing may keep the answer.
                    self.assertEqual([200, {**said, "mizzey_refused": status}, {"Retry-After": "30", "Cache-Control": "no-store"}], answers[case])
            for case, status in (("good", 200), ("nonce", 401), ("session", 403), ("broken", 500), ("elsewhere", 400), ("line", 400), ("order", 400), ("near", 400)):
                with self.subTest(write=write, case=case):
                    self.assertEqual([status, said, {"Retry-After": "30"}], answers[case])

    def test_it_runs_after_the_limits_have_said_their_wait(self) -> None:
        # TooManyRequests::header() runs at 10.
        self.assertGreater(self.out["late"], 10)


if __name__ == "__main__":
    unittest.main()
