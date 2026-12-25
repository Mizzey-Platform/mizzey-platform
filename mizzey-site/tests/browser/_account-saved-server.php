<?php

/**
 * What the server prints for My Account > Saved for later (specs/076, slice 5), from the theme's and the plugin's own
 * code on the theme's test shim, for the checks that use no site: tools/tests/test_account_saved.py and
 * account-saved-unit.cjs. Run: php _account-saved-server.php <what> <language> <json>.
 *
 * what: page, cart, links, menu, head, look, state, back. json: count, ids, kinds, wished, signed, current, action, code, place.
 */

declare(strict_types=1);

namespace MizzeySite\Cart {
    final class SavedForLater
    {
        public const UNDO = 5;

        public static function count(): int
        {
            return count($GLOBALS['saves']);
        }

        public static function items(bool $glance = false): array
        {
            $GLOBALS['reads'][] = $glance;
            return $GLOBALS['saves'];
        }

        /** As the real one: which saves have a line of options or a quantity under the name. */
        public static function lined(): array
        {
            return array_map(static fn (array $save): bool => [] !== $save['options'] || $save['quantity'] > 1, $GLOBALS['saves']);
        }

        public static function mergeNote(): array
        {
            return [];
        }
    }
}

namespace MizzeySite\Wishlist {
    final class Wishlist
    {
        public static function ids(): array
        {
            return $GLOBALS['wished'] > 0 ? range(1, $GLOBALS['wished']) : [];
        }
    }
}

namespace MizzeySite\Storefront {
    final class HeaderData
    {
        public static function header(): array
        {
            return ['wishlist' => ['count' => $GLOBALS['wished'], 'url' => '/wishlist/']];
        }

        public static function categories(): array
        {
            return [];
        }
    }
}

namespace MizzeySite\Marketing {
    final class Events
    {
        public static function queue(array $event): void
        {
            $GLOBALS['events'][] = $event;
        }
    }
}

namespace {
    [, $what, $lang] = $argv;
    $given = json_decode($argv[3] ?? '{}', true) + ['count' => 5, 'wished' => 0, 'signed' => true, 'current' => 'saved'];
    $GLOBALS['mizzey_preview_locale'] = $lang;
    $GLOBALS['signed'] = $given['signed'];
    $GLOBALS['wished'] = $given['wished'];
    $GLOBALS['events'] = $GLOBALS['reads'] = $GLOBALS['sent'] = [];
    $theme = dirname(__DIR__, 3) . '/mizzey-theme';
    require $theme . '/tests/wp-shim.php';

    foreach ([
        'esc_html__' => static fn ($t, $d = '') => esc_html(__($t, $d)), 'esc_attr__' => static fn ($t, $d = '') => esc_attr(__($t, $d)),
        '_x' => static fn ($t, $c, $d = '') => __($t, $d), 'add_action' => static fn () => true, 'add_filter' => static fn () => true,
        'apply_filters' => static fn ($name, $value = null) => 'wpml_current_language' === $name ? $GLOBALS['mizzey_preview_locale'] : $value,
        'get_current_user_id' => static fn () => $GLOBALS['signed'] ? 7 : 0, 'is_user_logged_in' => static fn () => $GLOBALS['signed'],
        'wp_interactivity_state' => static fn (...$a) => $GLOBALS['state'] = $a, 'number_format_i18n' => static fn ($n) => (string) $n,
        'get_locale' => static fn () => 'ar' === $GLOBALS['mizzey_preview_locale'] ? 'ar' : 'en_US', 'wp_unslash' => static fn ($v) => $v, 'absint' => static fn ($v) => abs((int) $v),
        'wc_get_cart_url' => static fn () => '/cart/', 'wc_get_account_endpoint_url' => static fn ($e) => 'dashboard' === $e ? '/my-account/' : '/my-account/' . $e . '/',
        'wc_get_page_permalink' => static fn ($p) => 'myaccount' === $p ? '/my-account/' : '/shop/', 'wc_logout_url' => static fn () => '/out/', 'rest_url' => static fn ($p = '') => '/wp-json/' . $p,
        'wp_create_nonce' => static fn ($a) => 'nonce-' . $a, 'wp_generate_uuid4' => static fn () => '00000000-0000-4000-8000-000000000000',
        'get_theme_file_uri' => static fn ($p) => '/' . $p, 'get_theme_file_path' => static fn ($p) => $GLOBALS['theme'] . '/' . $p, 'get_stylesheet' => static fn () => 'mizzey-theme',
        'nocache_headers' => static fn () => $GLOBALS['sent'][] = 'nocache', 'wc_get_product' => static fn ($id) => null,
        'wc_placeholder_img' => static fn ($size, $args) => '<img class="mizzey-saved__image" alt="" width="300" height="300" src="/picture.webp">',
        'esc_url_raw' => static fn ($u) => $u, 'wp_strip_all_tags' => static fn ($t) => strip_tags($t), 'home_url' => static fn ($p = '') => $p,
        'sanitize_key' => static fn ($k) => preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $k)),
        'get_page_by_path' => static fn () => null, 'get_option' => static fn ($k, $d = false) => $d, 'wp_parse_url' => static fn ($u, $part = -1) => parse_url($u, $part), 'trailingslashit' => static fn ($p) => rtrim($p, '/') . '/', 'get_user_meta' => static fn () => '', 'taxonomy_exists' => static fn ($t) => false,
        'WC' => static fn () => (object) ['query' => new class {
            public function get_current_endpoint(): string
            {
                return 'saved';
            }

            public function get_query_vars(): array
            {
                return [];
            }
        }, 'cart' => new class {
            public function get_cart_contents_count(): int
            {
                return 2;
            }

            public function get_cart(): array
            {
                return [];
            }
        }],
        // The footer carries the light logo, which the box prints over its cards.
        'get_block_template' => static fn () => (object) ['content' => 'footer'],
        'parse_blocks' => static fn () => [['blockName' => 'mizzey/site-footer', 'attrs' => ['darkLogo' => 9], 'innerBlocks' => []]],
        'wp_get_attachment_image' => static fn ($id, $size, $icon, $args) => '<img class="' . $args['class'] . '" alt="" width="300" height="80" src="/picture.webp">',
        'add_query_arg' => static fn ($k, $v, $u) => $u . '?' . $k . '=' . $v,
    ] as $name => $stand) {
        if (! function_exists($name)) {
            $GLOBALS['stubs'][$name] = $stand;
            eval("function $name(...\$a) { return (\$GLOBALS['stubs']['$name'])(...\$a); }");
        }
    }
    $GLOBALS['theme'] = $theme;
    defined('ABSPATH') || define('ABSPATH', __DIR__);
    if (! class_exists('WP_User')) {
        class WP_User
        {
            public int $ID = 7;
            public string $first_name = 'Nour';
            public string $display_name = 'Nour';
            public string $user_email = 'nour@example.test';
        }
    }
    if (! function_exists('wp_get_current_user')) {
        function wp_get_current_user(): WP_User
        {
            return new WP_User();
        }
    }
    if (! function_exists('wp_hash')) {
        function wp_hash(string $data): string
        {
            return md5($data);
        }
    }

    $words = 'ar' === $lang
        ? ['dropped' => 'انخفض السعر', 'rose' => 'ارتفع السعر', 'gone' => 'غير متاح الآن', 'sold' => 'لم يعد يُباع', 'back' => 'عاد إلى المخزون', 'price' => '1,750 ج.م', 'was' => '2,035 ج.م', 'name' => 'اسم منتج طويل يأخذ سطرين كاملين على البطاقة في هذه القائمة رقم ']
        : ['dropped' => 'Price dropped', 'rose' => 'Price rose', 'gone' => 'Not available now', 'sold' => 'No longer sold', 'back' => 'Back in stock', 'price' => 'EGP 1,750', 'was' => 'EGP 2,035', 'name' => 'A long product title that runs over two lines on the card for sure '];
    $kinds = $given['kinds'] ?? ['', 'dropped', 'rose', 'gone', 'back'];
    $GLOBALS['saves'] = [];
    foreach ($given['ids'] ?? ($given['count'] > 0 ? range(1, $given['count']) : []) as $id) {
        $kind = $kinds[($id - 1) % count($kinds)];
        $GLOBALS['saves'][] = [
            'id' => $id, 'product_id' => 100 + $id, 'variation_id' => 0, 'name' => $words['name'] . $id, 'url' => 'sold' === $kind ? '' : '/product/' . $id . '/',
            'options' => 0 === $id % 2 || 'plain' === $kind ? [] : [['label' => 'ar' === $lang ? 'اللون' : 'Colour', 'value' => 'ar' === $lang ? 'رمادي' : 'Rain']],
            'quantity' => 1 === $id && 'plain' !== $kind ? 3 : 1, 'price' => 'sold' === $kind ? '' : $words['price'], 'was' => $words['was'],
            'price_change' => in_array($kind, ['dropped', 'rose'], true) ? $kind : null, 'price_note' => $words[$kind] ?? '',
            'availability' => ['gone' => 'not_available', 'sold' => 'no_longer_sold', 'back' => 'back_in_stock'][$kind] ?? 'available',
            'label' => in_array($kind, ['gone', 'sold', 'back'], true) ? $words[$kind] : '', 'image' => '', 'srcset' => '',
        ];
    }

    foreach (['icons', 'components', 'mini-cart', 'cart-page', 'account-hub', 'header'] as $file) {
        require_once $theme . '/inc/' . $file . '.php';
    }
    require_once dirname(__DIR__, 2) . '/src/Wishlist/WishlistPage.php';
    require_once dirname(__DIR__, 2) . '/src/Cart/SavedRoutes.php';

    $out = match ($what) {
        'page'  => \MizzeySite\Theme\CartPage\account_saved(),
        'cart'  => \MizzeySite\Theme\CartPage\saved_section(true),
        'links' => \MizzeySite\Theme\AccountHub\section_links($given['current']),
        'menu'  => \MizzeySite\Theme\Header\account_menu(\MizzeySite\Storefront\HeaderData::header()),
        'head'  => \MizzeySite\Theme\AccountHub\inner_head(),
        'look'  => (static function () use ($theme): array {
            require_once $theme . '/inc/navigation.php';
            return \MizzeySite\Theme\Navigation\loading_look();
        })(),
        'state' => \MizzeySite\Theme\CartPage\page_state('', 'cart' !== ($given['place'] ?? '')),
        'back'  => \MizzeySite\Cart\SavedRoutes::back($given['action'], ['code' => $given['code'] ?? ''], $given['id'] ?? 0, ...(isset($given['place']) ? [$given['place']] : [])),
    };
    echo json_encode(['html' => $out, 'events' => $GLOBALS['events'], 'sent' => $GLOBALS['sent']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
