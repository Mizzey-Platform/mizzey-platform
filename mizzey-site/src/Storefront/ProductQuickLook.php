<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * Quick Look (D-26), a recorded gift: no register row names it. A product shown over the page from its card, and added
 * to the cart there, without leaving the list. From 1024 wide, by a mouse or the keyboard; never by touch.
 *
 * - **The control** is put on a card by `quick-look/open.js` when the mouse or the keyboard is on it, so a page's HTML
 *   carries nothing for it. That script, loaded where there is a card, is all a page pays: the window and its stylesheet
 *   come with the first control, the buying area's and the product when they are wanted.
 * - **The window** (`quick-look/look.js`) is C1-Category-Desktop's, as the concept draws it: 920 wide, the photos, the
 *   brand, the name, the rating, the price, the stock, three key features, the options, the quantity, Add to cart, the
 *   heart and the way to the product's page.
 * - **The product** is `GET mizzey/v1/quick-look/{id}`: the markup `ProductBuy` makes for the product page, in the
 *   product's language, the same for every visitor. It carries nothing of anyone's: no nonce, no cart, no wishlist. A
 *   browser may keep it and asks each time whether it still stands (`ETag`), so a price or a stock change shows at the
 *   next opening.
 * - **The buying** is the product page's own script (`product/buy/view.js`): there is no second copy of it.
 *
 * To take it away: the one line in mizzey-site.php that registers this class.
 *
 * See specs/066-stage-2-shop-front, slice 11.
 */
final class ProductQuickLook
{
    public const ROUTE  = '/quick-look/(?P<id>\d+)';
    public const OPEN   = 'mizzey-site/quick-look-open';
    public const WINDOW = 'mizzey-site/quick-look';
    /** How many of the key features it shows. */
    public const FEATURES = 3;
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
        wp_register_script_module(self::WINDOW, $file('look.js'), [
            ['id' => '@wordpress/interactivity', 'import' => 'static'],
            ['id' => self::BUY_SCRIPT, 'import' => 'dynamic'],
            ['id' => 'mizzey-theme/stepper', 'import' => 'dynamic'],
            ['id' => 'mizzey-theme/toast', 'import' => 'dynamic'],
        ], (string) filemtime(__DIR__ . '/quick-look/look.js'));
        wp_register_script_module(self::OPEN, $file('open.js'), [['id' => self::WINDOW, 'import' => 'dynamic']], (string) filemtime(__DIR__ . '/quick-look/open.js'));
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

        return $data + [
            'url'   => esc_url_raw($lang !== '' ? (string) apply_filters('wpml_permalink', $url, $lang) : $url),
            'css'   => esc_url_raw((string) AssetVersions::source(plugins_url('quick-look/look.css', __FILE__))),
            'buy'   => $style instanceof \_WP_Dependency ? esc_url_raw((string) AssetVersions::source((string) $style->src)) : '',
            'eye'   => self::eye(),
            'close' => self::icon('close', 20),
            'zz'    => function_exists('MizzeySite\Theme\Components\zz') ? \MizzeySite\Theme\Components\zz() : '',
            'dots'  => function_exists('MizzeySite\Theme\Components\loader') ? \MizzeySite\Theme\Components\loader(['label' => '']) : '',
            'words' => [
                'open'    => __('Quick look', 'mizzey-site'),
                /* translators: %s: the product's name. The name of the control on a product's card, read aloud. */
                'openOf'  => __('Quick look: %s', 'mizzey-site'),
                'close'   => __('Close', 'mizzey-site'),
                'loading' => __('Loading the product', 'mizzey-site'),
                'failed'  => __('This product could not be loaded.', 'mizzey-site'),
                'again'   => __('Try again', 'mizzey-site'),
                'details' => __('View full details', 'mizzey-site'),
            ],
        ];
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
        $product = wc_get_product((int) $request['id']);
        if (! $product instanceof \WC_Product || ! self::shown($product)) {
            return new \WP_Error('mizzey_no_product', __('This product could not be found.', 'mizzey-site'), ['status' => 404]);
        }
        $body     = ['html' => self::html($product), 'state' => ProductBuy::script()];
        $tag      = '"' . md5((string) wp_json_encode($body)) . '"';
        $same     = in_array($tag, array_map(static fn (string $t): string => (string) preg_replace('~^\s*W/|\s~', '', $t), explode(',', (string) $request->get_header('if_none_match'))), true);
        $response = new \WP_REST_Response($same ? null : $body, $same ? 304 : 200);
        $response->header('Cache-Control', 'public,no-cache');
        $response->header('ETag', $tag);

        return $response;
    }

    /** Only what any visitor may see: whoever asks, the answer is the same. */
    private static function shown(\WC_Product $product): bool
    {
        return ! $product->is_type('variation') && $product->get_status() === 'publish' && $product->is_visible()
            && (string) get_post_field('post_password', $product->get_id()) === '';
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

    /** One product in the window: the product page's own parts, in the order the window draws them. */
    private static function html(\WC_Product $product): string
    {
        $view = ProductBuy::view($product);
        // Not for sale online (a product with no price): said, and nothing to press.
        $closed = $view['closed'];

        $html  = ProductBuy::brand($product);
        $html .= self::el('h2', ['class' => ['mizzey-buy__name', 'mizzey-look__name'], 'dir' => ProductCard::direction($product->get_name())], esc_html($product->get_name()));
        $html .= self::rating($product);
        $html .= self::el('div', ['class' => 'mizzey-look__prices', 'hidden' => $product->get_price() === ''], ProductBuy::prices($product, $view));
        $html .= self::el('div', ['hidden' => $closed], ProductBuy::stockPart($view));
        if ($view['out']) {
            $html .= self::el('p', ['class' => 'mizzey-look__out'], self::icon('unavailable', 16) . self::el('span', [], esc_html__('Out of stock. Add it to your wishlist to find it again.', 'mizzey-site')));
        }
        $html .= self::features($product);

        $heart = self::el('span', ['class' => 'mizzey-tooltip-host'], self::el('button', ['type' => 'button', 'class' => 'mizzey-look__heart', 'aria-pressed' => 'false'],
            self::icon('heart', 24, 'mizzey-look__heart-line') . self::icon('heart-filled', 24, 'mizzey-look__heart-fill'))
            . self::el('span', ['class' => ['mizzey-tooltip', 'mizzey-tooltip--top'], 'role' => 'tooltip', 'aria-hidden' => 'true'], ''));
        $form  = $closed
            ? self::el('p', ['class' => 'mizzey-look__closed'], esc_html(ProductCard::closedWords()))
            : ProductBuy::fields($product, $view, 'mizzey-look');
        $html .= self::el('form', ['class' => 'mizzey-buy__form', 'method' => 'post', 'action' => esc_url((string) $product->get_permalink()), 'data-wp-on--submit' => 'actions.submit'],
            $form . self::el('div', ['class' => ['mizzey-buy__actions', 'mizzey-look__actions']], ($closed ? '' : ProductBuy::actions($view)) . $heart));

        // What an add says, in the window: the words are put in the status line when the server has answered.
        $html .= self::el('div', ['class' => 'mizzey-look__said', 'role' => 'status'])
            . self::el('template', ['class' => 'mizzey-look__added'], self::el('span', [], esc_html__('Added to your cart.', 'mizzey-site'))
                . ' ' . self::el('a', ['class' => 'mizzey-look__link', 'href' => esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/'))], esc_html__('View cart', 'mizzey-site')));
        $html .= self::el('a', ['class' => ['mizzey-look__link', 'mizzey-look__details'], 'href' => esc_url((string) $product->get_permalink())], esc_html__('View full details', 'mizzey-site'));

        return self::el('div', [
            'class'           => ['mizzey-buy', 'mizzey-look__product', $view['out'] ? 'is-out' : '', $view['variable'] ? 'is-variable' : ''],
            'data-product-id' => (string) $product->get_id(),
            'data-wp-context' => (string) wp_json_encode(['quick' => true] + $view['context']),
        ], ProductBuy::gallery($product, $view['images'], $view['first'], null, false) . self::el('div', ['class' => 'mizzey-look__column'], $html));
    }

    /** The star, the average and the number of reviews, as the window draws them; one figure in every language. */
    private static function rating(\WC_Product $product): string
    {
        $rating = ProductReviews::rating($product);
        if ($rating['count'] <= 0) {
            return '';
        }
        $average = number_format($rating['average'], 1);

        return self::el('p', ['class' => 'mizzey-look__rating'],
            self::icon('star', 16, 'mizzey-buy__star')
            . self::el('span', ['class' => 'mizzey-look__average', 'aria-hidden' => 'true'], esc_html($average))
            . self::el('span', ['class' => 'mizzey-look__count', 'aria-hidden' => 'true'], esc_html('(' . $rating['count'] . ')'))
            . self::el('span', ['class' => 'mizzey-visually-hidden'], esc_html(sprintf(
                /* translators: 1: the average rating, for example 4.7, 2: the number of reviews. */
                _n('Rated %1$s out of 5, %2$d review', 'Rated %1$s out of 5, %2$d reviews', $rating['count'], 'mizzey-site'),
                $average,
                $rating['count']
            ))));
    }

    /** The first of the key features: the short description's points, or its lines. */
    private static function features(\WC_Product $product): string
    {
        $text  = (string) $product->get_short_description();
        $lines = preg_match_all('~<li\b[^>]*>(.*?)</li>~is', $text, $found) > 0 ? $found[1] : (array) preg_split('~<br\s*/?>|</p>|\R~i', $text);
        $items = '';
        $lines = array_filter(array_map(static fn ($line): string => trim(html_entity_decode(wp_strip_all_tags((string) $line), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $lines), 'strlen');
        foreach (array_slice($lines, 0, self::FEATURES) as $line) {
            $items .= self::el('li', [], self::el('span', ['class' => 'mizzey-look__dot', 'aria-hidden' => 'true']) . self::el('span', ['class' => 'mizzey-look__feature', 'dir' => ProductCard::direction($line)], esc_html($line)));
        }

        return $items === '' ? '' : self::el('ul', ['class' => 'mizzey-look__features', 'aria-label' => __('Key features', 'mizzey-site')], $items);
    }
}
