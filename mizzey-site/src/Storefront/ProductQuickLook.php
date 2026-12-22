<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;

defined('ABSPATH') || exit;

require_once __DIR__ . '/quick-look/popup.php';

/**
 * Quick Look (D-26), a recorded gift: no register row names it. A product shown over the page from its card, and added
 * to the cart there, without leaving the list: by a mouse, the keyboard or a touch.
 *
 * - **The control** is put on a card by `quick-look/open.js` when the mouse or the keyboard is on it, so a page's HTML
 *   carries nothing for it. That script, loaded where there is a card, is all a page pays: the window and its stylesheet
 *   come with the first control, the buying area's and the product when they are wanted.
 * - **The panel** (`quick-look/look.js`) is C1-Quick-Look-Options' `sf-quick-look`: a drawer at the inline end from
 *   1024 wide, a sheet from the bottom under it. Its body scrolls (the photo, the name, the way to the product's page,
 *   the price, the quantity and the store's own facts); its footer holds Add to cart and the heart.
 * - **The product** is `GET mizzey/v1/quick-look/{id}`: the markup `ProductBuy` makes for the product page, in the
 *   product's language, the same for every visitor. It carries nothing of anyone's: no nonce, no cart, no wishlist. A
 *   browser may keep it and asks each time whether it still stands (`ETag`), so a price or a stock change shows at the
 *   next opening. Each address may ask it `LIMIT` times a minute; past that it answers 429 with its wait (AC-10).
 * - **The buying** is the product page's own script (`product/buy/view.js`): there is no second copy of it.
 *
 * - **The look** is the store's choice (the owner's ruling of 21 Dec 2026): the side panel, or the centred popup of
 *   spec 066 slice 11 (`quick-look/popup.*`), on WooCommerce's Products tab. Only the chosen look's files are sent.
 *
 * To take it away: the one line in mizzey-site.php that registers this class.
 *
 * See specs/066-stage-2-shop-front, slice 11, and specs/075-quick-look-side-panel.
 */
final class ProductQuickLook
{
    use QuickLookPopup;

    public const ROUTE  = '/quick-look/(?P<id>\d+)';
    public const OPEN   = 'mizzey-site/quick-look-open';
    public const WINDOW = 'mizzey-site/quick-look';
    /** What both looks share (shared.js): the magnifier, the press on the way out, the wait for the history's step. */
    public const SHARED = 'mizzey-site/quick-look-shared';
    /** How many products one address may ask for in a minute: a shopper's browsing, not a copy of the catalogue. */
    public const LIMIT = 120;
    /** The store's choice of look: 'panel' (the default) or 'popup'. */
    public const OPTION = 'mizzey_quick_look_look';
    /** The product page's script and stylesheet, as WordPress names them for the block. */
    private const BUY_SCRIPT = 'mizzey-product-buy-view-script-module';
    private const BUY_STYLE  = 'mizzey-product-buy-style';

    public static function register(): void
    {
        add_action('init', [self::class, 'scripts']);
        add_action('rest_api_init', [self::class, 'routes']);
        add_filter('render_block_' . ProductCard::BLOCK, [self::class, 'card']);
        add_filter('script_module_data_' . self::OPEN, [self::class, 'data']);
        add_filter('mizzey_navigation_modules', [self::class, 'named']);
        add_filter('woocommerce_get_settings_products', [self::class, 'settings'], 10, 2);
    }

    /** The look the store chose; anything else is the side panel. */
    public static function look(): string
    {
        return get_option(self::OPTION, 'panel') === 'popup' ? 'popup' : 'panel';
    }

    /**
     * The choice, on the Products tab's general section, after the shop pages' options.
     *
     * @param mixed $settings
     * @param mixed $section
     * @return mixed
     */
    public static function settings($settings, $section)
    {
        if ($section !== '' || ! is_array($settings)) {
            return $settings;
        }
        $out = [];
        foreach ($settings as $field) {
            if (is_array($field) && ($field['type'] ?? '') === 'sectionend' && ($field['id'] ?? '') === 'catalog_options') {
                $out[] = ['type' => 'select', 'id' => self::OPTION, 'title' => __('Quick look', 'mizzey-site'), 'default' => 'panel', 'class' => 'wc-enhanced-select', 'options' => [
                    'panel' => __('Side panel', 'mizzey-site'),
                    'popup' => __('Centred popup', 'mizzey-site'),
                ], 'desc_tip' => __('How a product opens from its card without leaving the list.', 'mizzey-site')];
            }
            $out[] = $field;
        }

        return $out;
    }

    /**
     * Its window is named in every store page's import map, so a page reached in place can open it (spec 071).
     *
     * @param list<string> $ids
     * @return list<string>
     */
    public static function named(array $ids): array
    {
        $ids[] = self::WINDOW;

        return $ids;
    }

    public static function scripts(): void
    {
        $file = static fn (string $name): string => plugins_url('quick-look/' . $name, __FILE__);
        $popup = self::look() === 'popup';
        wp_register_script_module(self::SHARED, $file('shared.js'), [
            ['id' => 'mizzey-theme/overlay-motion', 'import' => 'static'],
        ], (string) filemtime(__DIR__ . '/quick-look/shared.js'));
        wp_register_script_module(self::WINDOW, $file($popup ? 'popup.js' : 'look.js'), [
            ['id' => '@wordpress/interactivity', 'import' => 'static'],
            ['id' => self::SHARED, 'import' => 'static'],
            ['id' => self::BUY_SCRIPT, 'import' => 'dynamic'],
            ['id' => 'mizzey-theme/stepper', 'import' => 'dynamic'],
            ['id' => 'mizzey-theme/toast', 'import' => 'dynamic'],
            ['id' => 'mizzey-theme/mini-cart', 'import' => 'dynamic'],
        ], (string) filemtime(__DIR__ . '/quick-look/' . ($popup ? 'popup.js' : 'look.js')));
        $open = $popup ? 'popup-open.js' : 'open.js';
        wp_register_script_module(self::OPEN, $file($open), [['id' => self::WINDOW, 'import' => 'dynamic']], (string) filemtime(__DIR__ . '/quick-look/' . $open));
    }

    /** A page that shows a card loads the script that offers Quick Look. */
    public static function card(string $html): string
    {
        wp_enqueue_script_module(self::OPEN);

        return $html;
    }

    /**
     * What the scripts need before any product: the addresses, the words and the icons.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public static function data(array $data): array
    {
        $url   = rest_url('mizzey/v1/quick-look/');
        $lang  = (string) apply_filters('wpml_current_language', null);
        $style = wp_styles()->query(self::BUY_STYLE);

        $panel = [
            'url'   => esc_url_raw($lang !== '' ? (string) apply_filters('wpml_permalink', $url, $lang) : $url),
            'css'   => esc_url_raw((string) AssetVersions::source(plugins_url('quick-look/' . (self::look() === 'popup' ? 'popup.css' : 'look.css'), __FILE__))),
            'buy'   => $style instanceof \_WP_Dependency ? esc_url_raw((string) AssetVersions::source((string) $style->src)) : '',
            'eye'   => self::eye(),
            'close' => self::icon('close', 24),
            // The loading marks, the same in both looks.
            'zz'    => function_exists('MizzeySite\Theme\Components\zz') ? \MizzeySite\Theme\Components\zz() : '',
            'dots'  => function_exists('MizzeySite\Theme\Components\loader') ? \MizzeySite\Theme\Components\loader(['label' => '']) : '',
            'words' => [
                'open'    => __('Quick look', 'mizzey-site'),
                /* translators: %s: the product's name. The name of the control on a product's card, read aloud. */
                'openOf'  => __('Quick look: %s', 'mizzey-site'),
                'close'   => __('Close quick look', 'mizzey-site'),
                'loading' => __('Loading the product', 'mizzey-site'),
                'failed'  => __('This product could not be loaded.', 'mizzey-site'),
                'again'   => __('Try again', 'mizzey-site'),
                'details' => _x('View full details', 'quick look', 'mizzey-site'),
            ],
        ];

        // The popup's own icon size and words come first.
        return $data + (self::look() === 'popup' ? self::popupData() + $panel : $panel);
    }

    public static function routes(): void
    {
        register_rest_route('mizzey/v1', self::ROUTE, [
            'methods'             => 'GET',
            // Public, as the product's own page is.
            'permission_callback' => '__return_true',
            'args'                => ['id' => ['type' => 'integer', 'required' => true, 'minimum' => 1]],
            'callback'            => [self::class, 'answer'],
        ]);
    }

    public static function answer(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $wait = self::limited();
        if ($wait > 0) {
            $refused = new \WP_REST_Response(['code' => 'mizzey_quick_look_limit', 'message' => __('Too many requests in a short time. Please wait a minute and try again.', 'mizzey-site')], 429, ['Retry-After' => (string) $wait]);
            $refused->header('Cache-Control', 'no-store');

            return $refused;
        }
        $product = wc_get_product((int) $request['id']);
        if (! $product instanceof \WC_Product || ! self::shown($product)) {
            return new \WP_Error('mizzey_no_product', __('This product could not be found.', 'mizzey-site'), ['status' => 404]);
        }
        // The look it is drawn for: a tab loaded before the store chose the other one shows its failed state (look.js).
        $body     = ['html' => self::look() === 'popup' ? self::popupHtml($product) : self::html($product), 'state' => ProductBuy::script(), 'look' => self::look()];
        $tag      = '"' . md5((string) wp_json_encode($body)) . '"';
        $same     = in_array($tag, array_map(static fn (string $t): string => (string) preg_replace('~^\s*W/|\s~', '', $t), explode(',', (string) $request->get_header('if_none_match'))), true);
        $response = new \WP_REST_Response($same ? null : $body, $same ? 304 : 200);
        $response->header('Cache-Control', 'public,no-cache');
        $response->header('ETag', $tag);

        return $response;
    }

    /** The name of an address's counter: a keyed hash of its network (an IPv6 visitor is one /64), not read back. */
    public static function counter(string $address): string
    {
        return 'mizzey_quick_look_' . substr(wp_hash('address|' . SignupService::network($address)), 0, 32);
    }

    /**
     * Seconds this address waits, 0 when it may read: each answer is counted at once, so none pass on one free place.
     * WindowCounter asks its callers for a lock; one per address, as the search suggestions take it, so no visitor
     * waits for another. A request with no address (not over the network) is not counted.
     */
    private static function limited(): int
    {
        $address = RecoveryLimiter::address();
        if ($address === '') {
            return 0;
        }
        global $wpdb;
        $key  = self::counter($address);
        $lock = substr($key . '_' . $wpdb->prefix, 0, 64);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, 3)) !== '1') { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return MINUTE_IN_SECONDS;
        }
        try {
            $now    = time();
            $window = WindowCounter::read($key, $now, MINUTE_IN_SECONDS);
            if ($window['count'] >= self::LIMIT) {
                return max(1, $window['until'] - $now);
            }
            WindowCounter::write($key, $window['count'] + 1, $window['until']);

            return 0;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** Only what any visitor may see: whoever asks, the answer is the same. */
    private static function shown(\WC_Product $product): bool
    {
        return ! $product->is_type('variation') && $product->get_status() === 'publish' && $product->is_visible()
            && (string) get_post_field('post_password', $product->get_id()) === '';
    }

    /**
     * The product page's choices, with Quick Look's own word on a chip that is sold out (spec 075, R3: the board's
     * Arabic is not the product page's).
     */
    private static function fields(\WC_Product $product, array $view): string
    {
        $note = '<span class="mizzey-buy__option-note">';

        return str_replace($note . esc_html__('Sold out', 'mizzey-site') . '</span>', $note . esc_html_x('Sold out', 'quick look', 'mizzey-site') . '</span>', ProductBuy::fields($product, $view, 'mizzey-look'));
    }

    private static function el(string $tag, array $attributes = [], string $inner = ''): string
    {
        return ProductCard::el($tag, $attributes, $inner);
    }

    private static function icon(string $name, int $size = 24, string $class = ''): string
    {
        return function_exists('MizzeySite\Theme\Icons\icon') ? \MizzeySite\Theme\Icons\icon($name, ['size' => $size, 'class' => $class]) : '';
    }

    /** The eye on the control, which only this gift draws (C1-Category-Desktop). */
    private static function eye(): string
    {
        return '<svg class="mizzey-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . '<path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    }

    /**
     * One product in the panel, as sf-quick-look draws it: the body that scrolls, and the footer that stays. The form
     * holds both, so Add to cart in the footer sends the quantity in the body.
     */
    private static function html(\WC_Product $product): string
    {
        $view = ProductBuy::view($product);
        // Not for sale online (a product with no price): said, and nothing to press.
        $closed = $view['closed'];

        $body  = ProductBuy::gallery($product, $view['images'], $view['first'], null, false);
        $body .= self::el('h3', ['class' => ['mizzey-buy__name', 'mizzey-look__name'], 'dir' => ProductCard::direction($product->get_name())], esc_html($product->get_name()));
        $body .= self::el('a', ['class' => ['mizzey-look__link', 'mizzey-look__details'], 'href' => esc_url((string) $product->get_permalink())], esc_html_x('View full details', 'quick look', 'mizzey-site'));
        // Under the price the board draws only "Only a few left": the product page's stock line stays for its state
        // (the chosen variant's, kept by the product page's script) and the stylesheet shows the short line from it.
        $few   = self::el('p', ['class' => 'mizzey-look__few', 'aria-live' => 'polite'], esc_html_x('Only a few left', 'quick look', 'mizzey-site'));
        $body .= self::el('div', ['class' => 'mizzey-look__prices', 'hidden' => $product->get_price() === ''], ProductBuy::prices($product, $view) . $few . ProductBuy::stockPart($view));
        if ($view['out']) {
            // The board's notice card: no promise of an alert when it is back (FR-005).
            $body .= self::el('div', ['class' => 'mizzey-look__out', 'role' => 'status'], self::el('span', ['class' => 'mizzey-look__out-icon', 'aria-hidden' => 'true'], self::icon('info', 20))
                . self::el('span', [], esc_html__('This product is out of stock right now. Save it to your wishlist and we will keep it there for you.', 'mizzey-site')));
        }
        $body .= $closed ? self::el('p', ['class' => 'mizzey-look__closed'], esc_html(ProductCard::closedWords())) : self::fields($product, $view) . ProductBuy::quantity($view);
        $body .= self::trust();
        // What an add says, in the panel: the words are put in the status line when the server has answered.
        $body .= self::el('div', ['class' => 'mizzey-look__said', 'role' => 'status'])
            . self::el('template', ['class' => 'mizzey-look__added'], self::el('span', [], esc_html__('Added to your cart.', 'mizzey-site'))
                . ' ' . self::el('a', ['class' => 'mizzey-look__link', 'href' => esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/'))], esc_html__('View cart', 'mizzey-site')));

        $heart = self::el('button', ['type' => 'button', 'class' => 'mizzey-look__heart', 'aria-pressed' => 'false'],
            self::icon('heart', 24, 'mizzey-look__heart-line') . self::icon('heart-filled', 24, 'mizzey-look__heart-fill'));
        $foot  = self::el('div', ['class' => ['mizzey-overlay__footer', 'mizzey-look__foot']], ($closed ? '' : ProductBuy::addButton($view)) . $heart);
        $form  = self::el('form', ['class' => 'mizzey-buy__form', 'method' => 'post', 'action' => esc_url((string) $product->get_permalink()), 'data-wp-on--submit' => 'actions.submit'],
            self::el('div', ['class' => ['mizzey-overlay__body', 'mizzey-look__body']], $body) . $foot);

        return self::el('div', [
            'class'           => ['mizzey-buy', 'mizzey-look__product', $view['out'] ? 'is-out' : '', $view['variable'] ? 'is-variable' : ''],
            'data-product-id' => (string) $product->get_id(),
            'data-wp-context' => (string) wp_json_encode(['quick' => true] + $view['context']),
        ], $form);
    }

    /**
     * The store's own facts under the quantity, as the board draws them: free delivery from the store's threshold and
     * the staff's authenticity statement (PDP-16, as the product page shows it), each with the tick, then the staff's
     * returns summary (PDP-15) with the returns arrow. Each line only when the store says it; nothing is promised the
     * settings do not back.
     */
    private static function trust(): string
    {
        $lines    = [];
        $delivery = '';
        $from     = ProductBuy::freeDeliveryFrom();
        if ($from !== null) {
            /* translators: %s: the order amount delivery is free from, with its currency. */
            $delivery = sprintf(esc_html__('Free delivery on orders over %s', 'mizzey-site'), wp_kses(wc_price($from), ['span' => ['class' => true], 'bdi' => []]));
        } elseif (ProductBuy::deliverySays()['egypt']) {
            $delivery = esc_html__('Delivery across Egypt.', 'mizzey-site');
        }
        if ($delivery !== '') {
            $lines[] = ['tick', $delivery];
        }
        $statements = ProductPage::statements();
        $authentic  = trim($statements['authenticity']);
        if ($authentic !== '') {
            $lines[] = ['tick', esc_html($authentic)];
        }
        $returns = trim($statements['returns']);
        if ($returns !== '') {
            $lines[] = ['returns', esc_html($returns)];
        }
        $items = '';
        foreach ($lines as [$icon, $text]) {
            $items .= self::el('li', [], self::icon($icon, 18) . self::el('span', [], $text));
        }
        if ($items === '') {
            return '';
        }

        return self::el('ul', ['class' => 'mizzey-look__trust', 'role' => 'list'], $items);
    }
}
