<?php

/**
 * What a no-script post of the Saved for later forms does before WooCommerce's own handlers, from the plugin's own code
 * with no site (specs/076 FR-008, FR-013), for tools/tests/test_account_saved.py: CartLimits::form(), then
 * SavedRoutes::form(), as wp_loaded runs them. Run: php _saved-refused-server.php <language> <json>.
 *
 * json: post, signed, nonce (whether it is good), origin, full (the saved limit is reached).
 */

declare(strict_types=1);

namespace MizzeySite\Cart {
    final class SavedForLater
    {
        public static function identity(): string
        {
            return 'account_7';
        }

        public static function change(string $action, array $args): array
        {
            $GLOBALS['did']['changed'][] = $action;
            return ['status' => 200, 'message' => 'done'];
        }

        /** As the real one: the session is read afresh, so what this request queued before is gone. */
        public static function inSession(callable $work): mixed
        {
            $GLOBALS['did']['events'] = [];
            return $work();
        }
    }
}

namespace MizzeySite\Marketing {
    final class Events
    {
        public static function queue(array $event): void
        {
            $GLOBALS['did']['events'][] = $event['event'];
        }
    }
}

namespace MizzeySite\Security {
    final class RecoveryLimiter
    {
        public static function address(): string
        {
            return '192.0.2.1';
        }
    }

    final class WindowCounter
    {
        public static function read(string $key, int $now, int $window): array
        {
            return ['count' => $GLOBALS['given']['full'] ? 9999 : 0, 'until' => $now + 60];
        }

        public static function write(string $key, int $count, int $until): void
        {
        }
    }
}

namespace {
    $GLOBALS['mizzey_preview_locale'] = $argv[1];
    $GLOBALS['given'] = $given = json_decode($argv[2], true) + ['post' => [], 'signed' => true, 'nonce' => true, 'origin' => 'http://store.test', 'full' => false];
    $GLOBALS['did'] = ['changed' => [], 'events' => [], 'notices' => [], 'to' => null];
    define('ABSPATH', __DIR__);
    define('MINUTE_IN_SECONDS', 60);
    require dirname(__DIR__, 3) . '/mizzey-theme/tests/wp-shim.php';

    foreach ([
        'WC' => static fn () => (object) ['session' => new class {
        }], 'wp_hash' => static fn ($text) => md5($text), 'is_user_logged_in' => static fn () => $given['signed'], 'wp_verify_nonce' => static fn () => $given['nonce'],
        'wp_unslash' => static fn ($value) => $value, 'absint' => static fn ($value) => abs((int) $value), 'sanitize_text_field' => static fn ($text) => trim(strip_tags($text)),
        'sanitize_key' => static fn ($key) => preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $key)), 'home_url' => static fn ($path = '') => 'http://store.test' . $path, 'site_url' => static fn ($path = '') => 'http://store.test' . $path,
        'wp_parse_url' => static fn ($url, $part = -1) => parse_url($url, $part), 'wc_get_cart_url' => static fn () => '/cart/', 'wc_get_account_endpoint_url' => static fn ($name) => '/my-account/' . $name . '/',
        'wc_add_notice' => static function ($text, $kind) {
            $GLOBALS['did']['notices'][] = [$kind, $text];
        },
        // The redirect ends the request, as the exit after it does.
        'wp_safe_redirect' => static function ($to) {
            $GLOBALS['did']['to'] = $to;
            throw new RuntimeException('sent');
        },
    ] as $name => $stand) {
        if (! function_exists($name)) {
            $GLOBALS['stubs'][$name] = $stand;
            eval("function $name(...\$a) { return (\$GLOBALS['stubs']['$name'])(...\$a); }");
        }
    }
    $GLOBALS['wpdb'] = new class {
        public string $prefix = 'wp_';

        public function prepare(string $sql, ...$with): string
        {
            return $sql;
        }

        public function get_var(string $sql): string
        {
            return '1';
        }
    };
    foreach (['Accounts/InPlace', 'Cart/CartLimits', 'Cart/SavedRoutes'] as $file) {
        require dirname(__DIR__, 2) . '/src/' . $file . '.php';
    }

    $_SERVER['HTTP_ORIGIN'] = $given['origin'];
    $_POST = $_REQUEST = $given['post'];
    try {
        \MizzeySite\Cart\CartLimits::form();
        \MizzeySite\Cart\SavedRoutes::form();
    } catch (RuntimeException $sent) {
        if ('sent' !== $sent->getMessage()) {
            throw $sent;
        }
    }
    echo json_encode($GLOBALS['did'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
