<?php

/**
 * The script modules a page's import map names, from the theme's own functions.php on its test shim, for
 * tools/tests/test_account_saved.py (specs/071: a page changes in place only when the page it is opened from names
 * every module in its map). Run: php _import-map-server.php <guest|customer> <shop|home|wishlist|saved>.
 *
 * The map is WordPress's (WP_Script_Modules::get_import_map): what the enqueued modules depend on, statically or
 * dynamically, at any depth, among the registered ones; a module with a dependency nobody registered is not loaded.
 * The blocks' own modules are not here: they are registered and named on every page alike (named_modules()).
 */

declare(strict_types=1);

[, $who, $page] = $argv;
$signed = 'customer' === $who;
$GLOBALS['mizzey_preview_locale'] = 'en';
$theme = dirname(__DIR__, 3) . '/mizzey-theme';
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
define('WP_PLUGIN_DIR', dirname($theme));
define('EP_PAGES', 4096);
require $theme . '/tests/wp-shim.php';

$GLOBALS['hooks'] = $GLOBALS['modules'] = $GLOBALS['queue'] = [];

function add_filter(string $hook, callable|string|array $run, int $at = 10, int $args = 1): bool
{
    $GLOBALS['hooks'][$hook][$at][] = [$run, $args];
    return true;
}

function add_action(string $hook, callable|string|array $run, int $at = 10, int $args = 1): bool
{
    return add_filter($hook, $run, $at, $args);
}

function apply_filters(string $hook, mixed $value = null, mixed ...$more): mixed
{
    $runs = $GLOBALS['hooks'][$hook] ?? [];
    ksort($runs);
    foreach (array_merge([], ...$runs) as [$run, $args]) {
        $value = $run(...array_slice([$value, ...$more], 0, $args));
    }
    return $value;
}

function wp_register_script_module(string $id, string $src = '', array $deps = [], mixed $version = false): void
{
    // As WordPress: the first registration stands.
    $GLOBALS['modules'][$id] ??= array_map(static fn($dep): string => is_array($dep) ? $dep['id'] : $dep, $deps);
}

function wp_enqueue_script_module(string $id, string $src = '', array $deps = [], mixed $version = false): void
{
    if ('' !== $src) {
        wp_register_script_module($id, $src, $deps);
    }
    $GLOBALS['queue'][$id] = true;
}

final class WP_Block_Type_Registry
{
    public static function get_instance(): self
    {
        return new self();
    }

    public function get_registered(string $name): object
    {
        return (object) ['style_handles' => []];
    }

    public function get_all_registered(): array
    {
        return [];
    }
}

final class WP_Post
{
    public int $ID = 9;
    public string $post_content = '';
}

final class WP_User
{
    public int $ID = 7;
    public string $first_name = 'Nour';
    public string $display_name = 'Nour';
    public string $user_email = 'nour@example.test';
}

// What the theme asks WordPress and WooCommerce on these pages; everything not named here answers with nothing.
$account = 'saved' === $page;
$answers = [
    'is_user_logged_in' => $signed, 'get_current_user_id' => $signed ? 7 : 0, 'is_account_page' => $account, 'is_wc_endpoint_url' => static fn($at = '') => $account && 'saved' === $at,
    'is_page' => 'shop' !== $page && 'home' !== $page, 'is_front_page' => 'home' === $page, 'is_shop' => 'shop' === $page, 'is_woocommerce' => 'shop' === $page,
    'is_post_type_archive' => 'shop' === $page, 'has_block' => static fn($name) => 'wishlist' === $page && 'mizzey/wishlist' === $name,
    'get_queried_object' => static fn() => 'shop' === $page ? null : new WP_Post(), 'get_queried_object_id' => 9,
    'get_theme_file_path' => static fn($file = '') => $theme . '/' . $file, 'get_theme_file_uri' => static fn($file = '') => '/' . $file,
    'get_stylesheet_directory' => $theme, 'get_template_directory' => $theme, 'home_url' => static fn($path = '') => 'http://store.test' . $path,
    'wp_parse_url' => static fn($url, $part = -1) => parse_url($url, $part), 'wp_script_modules' => new class {
        public function get_registered(string $id): ?array
        {
            return $GLOBALS['modules'][$id] ?? null;
        }
    },
    'WC' => (object) ['query' => new class {
        public function get_current_endpoint(): string
        {
            return 'saved' === $GLOBALS['argv'][2] ? 'saved' : '';
        }

        public function get_query_vars(): array
        {
            return ['saved' => 'saved'];
        }
    }],
    'wp_create_nonce' => 'nonce', 'rest_url' => static fn($path = '') => 'http://store.test/wp-json/' . $path, 'get_permalink' => 'http://store.test/page/',
    'wp_get_current_user' => static fn() => new WP_User(), 'wp_strip_all_tags' => static fn($text) => strip_tags((string) $text), 'wc_get_orders' => (object) ['orders' => [], 'total' => 0, 'max_num_pages' => 0], '_x' => static fn($text) => $text, 'taxonomy_exists' => false, 'trailingslashit' => static fn($path) => rtrim((string) $path, '/') . '/', 'untrailingslashit' => static fn($path) => rtrim((string) $path, '/'),
    'add_query_arg' => static fn($key, $value = '', $url = '') => $url . '?' . (is_array($key) ? http_build_query($key) : $key . '=' . $value),
    'admin_url' => 'http://store.test/wp-admin/', 'site_url' => 'http://store.test/', 'wp_login_url' => 'http://store.test/sign-in/',
    'get_option' => static fn($key, $or = false) => $or, 'wc_get_page_permalink' => static fn($name) => 'http://store.test/' . $name . '/', 'wc_get_cart_url' => 'http://store.test/cart/',
    'wc_get_account_endpoint_url' => static fn($name) => 'http://store.test/my-account/' . $name . '/',
];
// Every other WordPress or WooCommerce function the theme's files call: there, and answering with nothing.
foreach ([$theme . '/functions.php', ...glob($theme . '/inc/*.php')] as $file) {
    preg_match_all('/(?<![\w>:$\\\\])((?:wp|wc|is|get|has|add|remove|register|load|current|esc|sanitize|do|did|unregister|enqueue|rest|admin|site|human|number|trailingslashit|untrailingslashit|absint|selected|checked)(?:_\w+)?)\(/', (string) file_get_contents($file), $called);
    foreach ($called[1] as $name) {
        $answers += [$name => preg_match('/^(?:is|has|did|doing)_/', $name) ? false : null];
    }
}
foreach ($answers as $name => $answer) {
    $GLOBALS['answers'][$name] = $answer;
    if (! function_exists($name)) {
        eval("function $name(...\$a) { \$it = \$GLOBALS['answers']['$name']; return \$it instanceof Closure ? \$it(...\$a) : \$it; }");
    }
}

// The plugin's own classes, as the theme asks for them.
spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__, 2) . '/src/' . str_replace('\\', '/', substr($class, strlen('MizzeySite\\'))) . '.php';
    if (str_starts_with($class, 'MizzeySite\\') && is_file($file)) {
        require_once $file;
    }
});

require $theme . '/functions.php';
apply_filters('init');
apply_filters('wp_enqueue_scripts');

// Only what stays loaded: a module whose dependency is registered nowhere is dropped, with all it asks for.
$stands = static function (string $id, array $seen = []) use (&$stands): bool {
    foreach ($GLOBALS['modules'][$id] ?? [] as $dep) {
        if (str_starts_with($dep, '@wordpress/') || isset($seen[$dep])) {
            continue;
        }
        if (! isset($GLOBALS['modules'][$dep]) || ! $stands($dep, $seen + [$id => true])) {
            return false;
        }
    }
    return isset($GLOBALS['modules'][$id]);
};
$loaded = array_values(array_filter(array_keys($GLOBALS['queue']), $stands));
$map = [];
for ($left = $loaded; null !== ($id = array_shift($left));) {
    foreach ($GLOBALS['modules'][$id] ?? [] as $dep) {
        if (! isset($map[$dep])) {
            $map[$dep] = true;
            $left[] = $dep;
        }
    }
}
echo json_encode(['map' => array_keys($map), 'loaded' => $loaded, 'dropped' => array_values(array_diff(array_keys($GLOBALS['queue']), $loaded))], JSON_THROW_ON_ERROR);
