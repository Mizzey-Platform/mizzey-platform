"""The page cache's rule for credentials (specs/066, NFR-02), without a web server or Redis.

On Apache, the rewrite rule WordPress writes in .htaccess hands PHP an Authorization variable on every request, empty
when the visitor sent none. An empty one is a guest; one with a value is never looked up or stored. The real class is
run by the PHP command line. t121 proves the cache itself over HTTP.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parents[2] / "mizzey-site"
RUN = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/src/Performance/PageCacheRequest.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $server) {
    $rule  = MizzeySite\Performance\PageCacheRequest::from($server + ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/shop/', 'QUERY_STRING' => '', 'HTTP_HOST' => 'shop.example'], [], ['en', 'ar'], true);
    $out[] = [$rule->lookup, $rule->store, $rule->reason];
}
echo json_encode($out);
"""


def rules(*servers: dict[str, str]) -> list[list]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SITE)], input=json.dumps(servers), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


class Credentials(unittest.TestCase):
    def test_an_empty_authorization_variable_is_a_guest(self) -> None:
        self.assertEqual(rules({}, {"HTTP_AUTHORIZATION": ""}), [[True, True, "lookup"]] * 2)

    def test_a_request_with_credentials_is_never_looked_up_or_stored(self) -> None:
        got = rules({"HTTP_AUTHORIZATION": "Basic x"}, {"HTTP_AUTHORIZATION": "Bearer y"}, {"HTTP_AUTHORIZATION": "0"},
                    {"HTTP_AUTHORIZATION": "", "PHP_AUTH_USER": "someone"}, {"PHP_AUTH_USER": ""})
        self.assertEqual(got, [[False, False, "authorization"]] * 5)


if __name__ == "__main__":
    unittest.main()
