<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

use MizzeySite\Catalogue\CanonicalProduct;
use MizzeySite\Catalogue\ProductFields;
use MizzeySite\Catalogue\ProductOriginals;
use MizzeySite\Stock\CardStock;
use MizzeySite\Wishlist\Wishlist;
use MizzeySite\Wishlist\WishlistRoutes;

defined('ABSPATH') || exit;

/**
 * The product card: one card everywhere a product is listed (rails, grids, search), as C1-Components 06 and 07 and
 * C1-Options (g, the chosen labels) draw it, and the loading card of C1-Components 09.
 *
 * What a card shows, each fact in its own zone:
 *
 * - **The image**, any shape, shown whole in its well (WooCommerce's uncropped size, never the square crop); with no
 *   image, the image glyph. While the photo loads, the well holds the tint and the breathing ZZ (slice 1).
 * - **One merchandising tag** at most (MER-01), a pill inside the photo's top start corner: the first of the product's
 *   badges in D-19's precedence (Limited, New, Best Seller, Trending; `ProductFields::badgesOf()`); a product that is
 *   out of stock shows "Out of stock" there instead, on Ink. The wishlist heart keeps the top end corner (PLP-05).
 * - **The name**, clamped to two lines, linking to the product; **the rating** (REV-04), the product page's figure,
 *   with the number of options of a variable product after it. No rating leaves the line empty.
 * - **The price line** (PLP-02, MER-07): the price, the struck regular price and the orange "-N%" tag; under 260 wide
 *   the struck price is line 2 and the tag line 3. A variable product shows its lowest price, with "From" over it.
 * - **Line 2**: the stock state (PLP-03) from `CardStock`: "Only a few left", or "Out of stock", which also dims the
 *   image to 60%, hides the sale and the add button; after an add, "Added". A product in stock that is not for sale
 *   online (no price is set) has no price and no add button: their place says what its page says.
 * - **Quick add** (PLP-04): the "+" adds one through WooCommerce's Store API (`cart/add-item`), which asks the stock
 *   source (specs/062); a product with options opens its options as a sheet on a phone and a popover on a desktop.
 *   Nothing claims success before the server answers.
 *
 * The behaviour is the block's script module (store `mizzey/card`, the Interactivity API); every word it shows comes
 * from here, translated. A card is the block `mizzey/product-card`, so its stylesheet and script load only on a page
 * that shows one; `ProductRail` places cards in a rail or a grid. Markup is built element by element (`el()`), never
 * from a template string, so every attribute is escaped where it is written.
 *
 * Register ids: PLP-01, PLP-02, PLP-03, PLP-04, PLP-05, MER-01, MER-07, REV-04. See specs/066-stage-2-shop-front,
 * slice 4. D-29's gift shows as the stock state of whichever source the product is set to.
 */
final class ProductCard
{
    public const BLOCK      = 'mizzey/product-card';
    public const RAIL_BLOCK = 'mizzey/product-rail';
    public const STORE      = 'mizzey/card';
    /** The image size: WooCommerce's single image size is never cropped, so every shape is shown whole. */
    public const IMAGE_SIZE = 'woocommerce_single';

    /** @var list<int>|null The visitor's saved canonical product ids, read once per request. */
    private static ?array $wished = null;
    private static bool $footer = false;

    public static function register(): void
    {
        add_action('init', [self::class, 'registerBlocks']);
    }

    public static function registerBlocks(): void
    {
        register_block_type(__DIR__ . '/blocks/product-card');
        register_block_type(__DIR__ . '/blocks/product-rail');
    }

    /**
     * One element. A null or false attribute is left out, true is written bare; the inner HTML is the caller's,
     * already escaped.
     *
     * @param array<string, string|int|bool|list<string>|null> $attributes A list (classes) is joined with a space.
     */
    public static function el(string $tag, array $attributes = [], string $inner = ''): string
    {
        $out = '';
        foreach ($attributes as $name => $value) {
            if (null === $value || false === $value) {
                continue;
            }
            if (is_array($value)) {
                $value = implode(' ', array_filter($value));
            }
            $out .= true === $value ? ' ' . esc_attr((string) $name) : ' ' . esc_attr((string) $name) . '="' . esc_attr((string) $value) . '"';
        }

        return '<' . $tag . $out . '>' . $inner . '</' . $tag . '>';
    }

    /**
     * One card, as a block, so its assets load with it.
     */
    public static function block(int $productId): string
    {
        return render_block(['blockName' => self::BLOCK, 'attrs' => ['productId' => $productId], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]);
    }

    /** A card for a product the visitor may see, or nothing. */
    public static function render(\WC_Product $product): string
    {
        if (! $product->is_visible() && ! current_user_can('read_post', $product->get_id())) {
            return '';
        }
        self::state();

        $id       = $product->get_id();
        $name     = $product->get_name();
        $stock    = CardStock::of($product);
        $out      = CardStock::OUT === $stock['state'];
        $closed   = ! $out && self::closed($product);
        $variable = $product instanceof \WC_Product_Variable && ! $out && ! $closed;
        $prices   = self::prices($product);
        $priced   = '' !== $product->get_price();
        $sale     = ! $out && $priced && null !== $prices['regular'];
        $wished   = in_array(self::canonical($id), self::wished(), true);

        $line = '';
        if ($out) {
            $line = __('Out of stock', 'mizzey-site');
        } elseif (CardStock::LOW === $stock['state']) {
            $line = __('Only a few left', 'mizzey-site');
        }

        $labels = [
            'add'    => $variable
                ? __('Add to cart, choose options', 'mizzey-site')
                /* translators: %s: the product's name. */
                : sprintf(__('Add %s to cart', 'mizzey-site'), $name),
            'adding' => __('Adding', 'mizzey-site'),
            /* translators: %s: the product's name. */
            'added'  => sprintf(__('%s is in your cart. Add one more', 'mizzey-site'), $name),
            'wish'   => __('Add to wishlist', 'mizzey-site'),
            'wished' => __('Remove from wishlist', 'mizzey-site'),
        ];
        $context = [
            'id'        => $id,
            'variable'  => $variable,
            'added'     => false,
            'busy'      => false,
            'loading'   => false,
            'loaded'    => false,
            'wished'    => $wished,
            'addLabel'  => $labels['add'],
            'wishLabel' => $wished ? $labels['wished'] : $labels['wish'],
            'labels'    => $labels,
            // How many are in the cart, read from the cart once for the page (the script fills it); `cartIds` are the
            // cart line ids that count for this card, in every language: the product and its variations.
            'qty'       => 0,
            'qtyText'   => '',
            'qtyLine'   => '',
            'bump'      => false,
            'cartIds'   => $out || $closed ? [] : self::cartIds($product),
        ];
        $picker = $product instanceof \WC_Product_Variable && $variable ? self::picker($product, $context) : '';

        $heart = self::el('button', [
            'type'                       => 'button',
            'class'                      => 'mizzey-card__heart',
            'aria-pressed'               => $wished ? 'true' : 'false',
            'aria-label'                 => $context['wishLabel'],
            'data-wp-on--click'          => 'actions.wish',
            'data-wp-on--pointerdown'    => 'actions.warm',
            'data-wp-bind--aria-pressed' => 'context.wished',
            'data-wp-bind--aria-label'   => 'context.wishLabel',
        ], self::icon('heart', 20, 'mizzey-card__heart-line') . self::icon('heart-filled', 20, 'mizzey-card__heart-fill'));

        /* translators: over the price of a product with options, which is its lowest, for example "From" above "EGP 2,450". */
        $prices_html  = $variable ? self::el('span', ['class' => 'mizzey-card__from'], esc_html__('From', 'mizzey-site')) : '';
        $prices_html .= $priced ? self::el('span', ['class' => 'mizzey-card__price'], self::money($prices['price'])) : '';
        if ($sale) {
            $prices_html .= self::el('s', ['class' => 'mizzey-card__old'], self::el('span', ['class' => 'mizzey-visually-hidden'], esc_html__('Was', 'mizzey-site')) . ' ' . self::money((float) $prices['regular']));
        }
        if ('' !== $line) {
            $prices_html .= self::el('span', ['class' => 'mizzey-card__line'], esc_html($line));
        }
        if (! $out && ! $closed) {
            $prices_html .= self::el('span', ['class' => 'mizzey-card__added', 'aria-hidden' => 'true'], self::icon('tick', 14, 'mizzey-card__added-tick') . esc_html__('Added', 'mizzey-site'));
            // After the add, line 2 keeps how many are in the cart ("2 in your cart"; the owner's ruling, 25 Nov 2026).
            $prices_html .= self::el('span', ['class' => 'mizzey-card__qty', 'data-wp-text' => 'context.qtyLine']);
        }
        if ($sale) {
            $prices_html .= self::saleTag((int) $prices['percent']);
        }
        $foot = $priced || ! $closed ? self::el('span', ['class' => 'mizzey-card__prices'], $prices_html) : '';
        if ($closed) {
            $foot .= self::el('span', ['class' => 'mizzey-card__closed'], esc_html(self::closedWords()));
        }
        if (! $out && ! $closed) {
            // The "+" and, beside it in the same place, the count bubble: outside the button, so the button's name is
            // its label alone (the number is in that label's words and on line 2).
            $foot .= self::el('span', ['class' => 'mizzey-card__action'], self::el('button', [
                'type'                     => 'button',
                'class'                    => 'mizzey-card__add',
                'aria-label'               => $labels['add'],
                'aria-haspopup'            => $variable ? 'dialog' : null,
                'aria-controls'            => $variable ? (string) ($context['pickerId'] ?? '') : null,
                'data-wp-on--click'        => 'actions.add',
                'data-wp-on--pointerdown'  => 'actions.warm',
                'data-wp-bind--aria-label' => 'context.addLabel',
                'data-wp-bind--aria-busy'  => 'context.busy',
            ], self::el('span', ['class' => 'mizzey-card__disc', 'aria-hidden' => 'true'], self::icon('plus', 24, 'mizzey-card__plus') . self::loader() . self::icon('tick', 24, 'mizzey-card__tick')))
                // The count: the header's count badge, over the disc's top end corner.
                . self::el('span', ['class' => ['mizzey-count', 'mizzey-card__bubble'], 'aria-hidden' => 'true', 'hidden' => true, 'data-wp-bind--hidden' => '!context.qty', 'data-wp-class--is-bumping' => 'context.bump', 'data-wp-text' => 'context.qtyText']));
        }

        // A simple suggestion can also be posted to WooCommerce with scripting off: in the action's place, above the
        // name's stretched link, as the scripted "+" is.
        if (! $out && ! $closed && $product->is_type('simple') && is_cart()) {
            $foot .= self::el('noscript', [], self::el('form', ['class' => ['mizzey-card__action', 'mizzey-card__action--post'], 'method' => 'post', 'action' => esc_url(wc_get_cart_url())],
                self::el('button', ['class' => 'mizzey-card__add', 'name' => 'add-to-cart', 'value' => (string) $id, 'aria-label' => $labels['add']],
                    self::el('span', ['class' => 'mizzey-card__disc'], self::icon('plus', 24, 'mizzey-card__plus')))));
        }

        $inner = self::el('div', ['class' => 'mizzey-card__well', 'data-wp-init' => 'callbacks.image', 'data-wp-class--is-loaded' => 'context.loaded'], self::image($product) . self::tag($product, $out) . $heart)
            . self::el('h3', ['class' => 'mizzey-card__name', 'dir' => self::direction($name)], self::el('a', ['href' => esc_url((string) $product->get_permalink())], esc_html($name)))
            . self::meta($product, $product instanceof \WC_Product_Variable && ! $out)
            . self::el('div', ['class' => 'mizzey-card__foot'], $foot)
            . $picker;

        return self::el('article', [
            'class'                     => ['mizzey-card', $out ? 'is-out' : '', $variable ? 'is-variable' : '', $sale ? 'has-sale' : '', '' !== $line ? 'has-line' : ''],
            'data-product-id'           => (string) $id,
            'data-wp-interactive'       => self::STORE,
            'data-wp-context'           => (string) wp_json_encode($context),
            'data-wp-class--is-added'   => 'context.added',
            'data-wp-class--is-busy'    => 'context.busy',
            'data-wp-class--is-loading' => 'context.loading',
            'data-wp-class--has-qty'    => 'context.qty',
            'data-wp-class--is-wished'  => 'context.wished',
            'data-wp-init'              => $out || $closed ? null : 'callbacks.quantity',
        ], $inner);
    }

    /** The loading card: the same box, the well's breathing ZZ, and bars at the size of what they stand for. */
    public static function skeleton(): string
    {
        $zz  = function_exists('MizzeySite\Theme\Components\zz') ? \MizzeySite\Theme\Components\zz() : '';
        $bar = static fn (string $modifier): string => self::el('span', ['class' => ['mizzey-skeleton', 'mizzey-card__bar', 'mizzey-card__bar--' . $modifier], 'aria-hidden' => 'true']);

        return self::el('div', ['class' => ['mizzey-card', 'mizzey-card--skeleton'], 'role' => 'img', 'aria-label' => __('Loading', 'mizzey-site')],
            self::el('span', ['class' => ['mizzey-card__well', 'mizzey-well']], $zz)
            . self::el('span', ['class' => 'mizzey-card__name'], $bar('name') . $bar('name-short'))
            . self::el('span', ['class' => 'mizzey-card__meta'], $bar('meta'))
            . self::el('span', ['class' => 'mizzey-card__foot'], $bar('price') . self::el('span', ['class' => ['mizzey-skeleton', 'mizzey-card__bar-add'], 'aria-hidden' => 'true']))
        );
    }

    /**
     * The price shown, and the regular price and percent when the product is on sale (null otherwise). A variable
     * product shows its lowest price, and its sale is that variation's.
     *
     * @return array{price:float,regular:float|null,percent:int|null}
     */
    public static function prices(\WC_Product $product): array
    {
        if ($product instanceof \WC_Product_Variable) {
            $prices = $product->get_variation_prices(true);
            $price  = (array) ($prices['price'] ?? []);
            if ([] === $price) {
                return ['price' => 0.0, 'regular' => null, 'percent' => null];
            }
            asort($price);
            $cheapest = (int) array_key_first($price);
            $now      = (float) $price[$cheapest];
            $regular  = (float) ($prices['regular_price'][$cheapest] ?? $now);

            return $regular > $now && $regular > 0
                ? ['price' => $now, 'regular' => $regular, 'percent' => (int) floor(($regular - $now) / $regular * 100)]
                : ['price' => $now, 'regular' => null, 'percent' => null];
        }
        $now = (float) wc_get_price_to_display($product);
        if (! $product->is_on_sale()) {
            return ['price' => $now, 'regular' => null, 'percent' => null];
        }
        $regular = (float) wc_get_price_to_display($product, ['price' => $product->get_regular_price()]);
        $saving  = ProductPage::saving($product);

        return $regular > $now
            ? ['price' => $now, 'regular' => $regular, 'percent' => (int) ($saving['percent'] ?? floor(($regular - $now) / $regular * 100))]
            : ['price' => $now, 'regular' => null, 'percent' => null];
    }

    /**
     * The direction a product's name is cut in: left to right for a name with no Arabic letter on a right to left page,
     * so the two lines kept are its first two; any other name follows the page.
     */
    public static function direction(string $name): ?string
    {
        return is_rtl() && ! preg_match('/\p{Arabic}/u', $name) ? 'ltr' : null;
    }

    /** In stock, and not for sale online: no price is set (on a product with options, on none of them). */
    public static function closed(\WC_Product $product): bool
    {
        return $product->is_in_stock() && ! $product->is_purchasable();
    }

    /** The empty line by a quantity: at its limit the script (stepper.js) opens it and says so there. */
    public static function limitLine(): string
    {
        return self::el('p', ['class' => 'mizzey-limit', 'role' => 'status'], self::el('span', ['class' => 'mizzey-limit__line'], self::icon('info', 16) . self::el('span', ['class' => 'mizzey-limit__text'])));
    }

    /** What a product that is not for sale online says in place of the way to buy it, wherever it stands. */
    public static function closedWords(): string
    {
        return __('This product cannot be bought online right now.', 'mizzey-site');
    }

    /**
     * A name or an option with no Arabic letter in it ("24 oz"), kept in its own direction inside a line of an Arabic
     * page (Unicode's isolates, for text a tag cannot be in); anything else as it is.
     */
    public static function isolate(string $text): string
    {
        return null !== self::direction($text) && '' !== trim($text) ? "\u{2066}" . $text . "\u{2069}" : $text;
    }

    /** The one tag: "Out of stock", or the first of the product's badges in D-19's precedence, or nothing. */
    private static function tag(\WC_Product $product, bool $out): string
    {
        if ($out) {
            // Said in words on the card's second line too, so it is read once.
            return self::el('span', ['class' => ['mizzey-badge', 'mizzey-badge--ink', 'mizzey-card__tag'], 'aria-hidden' => 'true'], esc_html__('Out of stock', 'mizzey-site'));
        }
        $badges = ProductFields::badgesOf($product);
        $names  = ProductFields::badges();
        if ([] === $badges || ! isset($names[$badges[0]])) {
            return '';
        }

        return self::el('span', ['class' => ['mizzey-badge', 'mizzey-badge--tint', 'mizzey-card__tag']], esc_html($names[$badges[0]]));
    }

    /** The photo, lazy, at WordPress's automatic sizes; the loading well under it; or the image glyph. */
    private static function image(\WC_Product $product): string
    {
        $imageId = (int) $product->get_image_id();
        $html    = $imageId > 0
            ? wp_get_attachment_image($imageId, self::IMAGE_SIZE, false, [
                'class'    => 'mizzey-card__image',
                'alt'      => (string) get_post_meta($imageId, '_wp_attachment_image_alt', true),
                'loading'  => 'lazy',
                'decoding' => 'async',
            ])
            : '';
        if ('' === $html) {
            return self::el('span', ['class' => 'mizzey-card__noimage'], self::icon('image', 32));
        }
        $zz = function_exists('MizzeySite\Theme\Components\zz') ? \MizzeySite\Theme\Components\zz() : '';

        return self::el('span', ['class' => 'mizzey-card__loading', 'aria-hidden' => 'true'], $zz) . $html;
    }

    /** The rating line: star, average, review count, and a variable product's number of options. */
    private static function meta(\WC_Product $product, bool $variable): string
    {
        $rating = ProductReviews::rating($product);
        $count  = $rating['count'];
        $parts  = '';
        if ($count > 0) {
            $average = number_format($rating['average'], 1);
            $parts  .= self::el('span', ['class' => 'mizzey-card__rating', 'aria-hidden' => 'true'],
                self::icon('star', 14, 'mizzey-card__star')
                . self::el('span', ['class' => 'mizzey-card__average'], esc_html($average))
                . self::el('span', ['class' => 'mizzey-card__count'], esc_html('(' . $count . ')'))
            );
            $parts .= self::el('span', ['class' => 'mizzey-visually-hidden'], esc_html(sprintf(
                /* translators: 1: the average rating, for example 4.7, 2: the number of reviews. */
                _n('Rated %1$s out of 5, %2$d review', 'Rated %1$s out of 5, %2$d reviews', $count, 'mizzey-site'),
                $average,
                $count
            )));
        }
        if ($variable && $product instanceof \WC_Product_Variable) {
            if ($count > 0) {
                $parts .= self::el('span', ['class' => 'mizzey-card__dot', 'aria-hidden' => 'true'], '&middot;');
            }
            $parts .= self::el('span', ['class' => 'mizzey-card__options'], esc_html(self::optionsLine($product)));
        }

        return self::el('p', ['class' => 'mizzey-card__meta'], $parts);
    }

    /**
     * What a variable product offers, as the boards' "3 sizes": with one option (attribute), how many values the
     * shopper picks from and the option's own name ("3 sizes", "2 flavours"); with two or more, "N options". The
     * values are counted, never the variations (3 sizes is 3, whatever the variations), and no option is assumed.
     */
    public static function optionsLine(\WC_Product_Variable $product): string
    {
        $attributes = array_filter($product->get_variation_attributes(), static fn ($values): bool => [] !== (array) $values);
        if (1 !== count($attributes)) {
            $many = count($attributes);

            /* translators: %d: how many options (such as size and flavour) a product has, shown on its card. */
            return sprintf(_n('%d option', '%d options', $many, 'mizzey-site'), $many);
        }
        $name   = (string) array_key_first($attributes);
        $values = count((array) $attributes[$name]);

        return sprintf(
            /* translators: 1: how many values of the product's one option there are, 2: the option's name, as the plural noun in English ("3 sizes"). Arabic may reorder it, for example "%2$s: %1$d". */
            _n('%1$d %2$s', '%1$d %2$s', $values, 'mizzey-site'),
            $values,
            self::optionNoun(wc_attribute_label($name, $product), $values)
        );
    }

    /**
     * The option's name as the noun after a number: in English lower-cased and, past one, in the plural ("sizes",
     * "flavours", "boxes", "capacities"); in another language the name as it is, which its translation places.
     */
    private static function optionNoun(string $label, int $count): string
    {
        if (0 !== strpos(determine_locale(), 'en')) {
            return $label;
        }
        $noun = mb_strtolower($label);
        if (1 === $count || '' === $noun) {
            return $noun;
        }
        if (preg_match('/(?:s|x|z|ch|sh)$/u', $noun)) {
            return $noun . 'es';
        }
        if (preg_match('/[^aeiou]y$/u', $noun)) {
            return mb_substr($noun, 0, -1) . 'ies';
        }

        return $noun . 's';
    }

    private static function saleTag(int $percent): string
    {
        if (function_exists('MizzeySite\Theme\Components\sale_tag')) {
            return \MizzeySite\Theme\Components\sale_tag($percent);
        }

        /* translators: %d: the discount in percent, shown as a tag beside a sale price, for example "-20%". */
        return self::el('span', ['class' => 'mizzey-sale-tag', 'dir' => 'ltr'], esc_html(sprintf(__('-%d%%', 'mizzey-site'), $percent)));
    }

    private static function money(float $amount): string
    {
        return wp_kses(wc_price($amount), ['span' => ['class' => true], 'bdi' => []]);
    }

    /** The i-dot loader in a button's busy face (slice 1's loader, its words already beside it). */
    private static function buttonLoader(): string
    {
        // Hidden from assistive technology: the button says "Adding" in words beside it.
        return function_exists('MizzeySite\Theme\Components\loader') ? self::el('span', ['aria-hidden' => 'true', 'class' => 'mizzey-card-picker__dots'], \MizzeySite\Theme\Components\loader(['label' => __('Adding', 'mizzey-site')])) : '';
    }

    /** The i-dot loader of slice 1, shown in the disc while the server has not answered. */
    private static function loader(): string
    {
        $dots = function_exists('MizzeySite\Theme\Components\loader') ? \MizzeySite\Theme\Components\loader(['label' => __('Adding', 'mizzey-site')]) : '';

        return self::el('span', ['class' => 'mizzey-card__loader'], $dots);
    }

    private static function icon(string $name, int $size = 24, string $class = ''): string
    {
        return function_exists('MizzeySite\Theme\Icons\icon') ? \MizzeySite\Theme\Icons\icon($name, ['size' => $size, 'class' => $class]) : '';
    }

    /**
     * The options of a variable product, chosen in the card: a sheet on a phone, a popover on a desktop
     * (C1-Category-Phone frame 5, C1-Category-Desktop). Options are the product's own attributes, whatever they are;
     * an option no in-stock variation has is marked sold out and cannot be chosen.
     *
     * @param array<string,mixed> $context The card's context; the picker's data is added to it.
     */
    private static function picker(\WC_Product_Variable $product, array &$context): string
    {
        $attributes = [];
        foreach ($product->get_variation_attributes() as $name => $options) {
            $key   = 'attribute_' . sanitize_title((string) $name);
            $terms = taxonomy_exists((string) $name) ? wc_get_product_terms($product->get_id(), (string) $name, ['fields' => 'all']) : [];
            $list  = [];
            foreach ((array) $options as $value) {
                $label = (string) $value;
                foreach ($terms as $term) {
                    if ($term->slug === $value) {
                        $label = $term->name;
                    }
                }
                $list[] = ['value' => (string) $value, 'label' => $label];
            }
            $attributes[] = ['key' => $key, 'name' => (string) $name, 'label' => wc_attribute_label((string) $name, $product), 'options' => $list];
        }
        $variations = [];
        foreach (ProductOriginals::variations($product) as $childId) {
            $variation = wc_get_product($childId);
            if (! $variation instanceof \WC_Product_Variation || ! $variation->variation_is_visible()) {
                continue;
            }
            $stock        = ProductBuy::stock($variation);
            $variations[] = [
                'id'    => $variation->get_id(),
                'attrs' => $variation->get_variation_attributes(),
                'in'    => 'out' !== $stock['state'] && $variation->is_purchasable(),
                'max'   => $stock['max'],
                'price' => self::money((float) wc_get_price_to_display($variation)),
            ];
        }
        // The first variation that can be bought is chosen to start with.
        $chosen = [];
        foreach ($variations as $variation) {
            if ($variation['in']) {
                foreach ($attributes as $attribute) {
                    $chosen[$attribute['key']] = (string) ($variation['attrs'][$attribute['key']] ?? '') ?: (string) ($attribute['options'][0]['value'] ?? '');
                }
                break;
            }
        }
        $id                  = 'mizzey-card-options-' . $product->get_id() . '-' . wp_unique_id();
        $context['picker']   = ['attributes' => $attributes, 'variations' => $variations, 'chosen' => $chosen, 'qty' => 1];
        $context['pickerId'] = $id;

        $groups = '';
        foreach ($attributes as $attribute) {
            $buttons     = '';
            $chosenLabel = '';
            foreach ($attribute['options'] as $option) {
                $checked = ($chosen[$attribute['key']] ?? '') === $option['value'];
                if ($checked) {
                    $chosenLabel = $option['label'];
                }
                $buttons .= self::el('button', [
                    'type'              => 'button',
                    'role'              => 'radio',
                    'class'             => 'mizzey-option',
                    'aria-checked'      => $checked ? 'true' : 'false',
                    'aria-disabled'     => self::available($variations, $chosen, $attribute['key'], $option['value']) ? 'false' : 'true',
                    'data-key'          => $attribute['key'],
                    'data-value'        => $option['value'],
                    'data-wp-on--click' => 'actions.choose',
                ], self::el('span', ['class' => 'mizzey-option__label'], esc_html($option['label'])) . self::el('span', ['class' => 'mizzey-option__note'], esc_html__('Sold out', 'mizzey-site')));
            }
            /* translators: %s: the name of a product option, for example "Flavour", followed by the chosen value. */
            $legend  = self::el('span', ['class' => 'mizzey-card-picker__name'], esc_html(sprintf(__('%s:', 'mizzey-site'), $attribute['label'])));
            $legend .= ' ' . self::el('span', ['class' => 'mizzey-card-picker__chosen', 'data-key' => $attribute['key']], esc_html($chosenLabel));
            $groups .= self::el('div', ['class' => 'mizzey-card-picker__group', 'role' => 'radiogroup', 'aria-label' => $attribute['label']],
                self::el('p', ['class' => 'mizzey-card-picker__legend'], $legend) . self::el('div', ['class' => 'mizzey-card-picker__options'], $buttons));
        }
        $price = '';
        foreach ($variations as $variation) {
            if (self::matches($variation, $chosen)) {
                $price = $variation['price'];
            }
        }
        $thumb = (int) $product->get_image_id() > 0
            ? wp_get_attachment_image((int) $product->get_image_id(), 'woocommerce_gallery_thumbnail', false, ['alt' => '', 'loading' => 'lazy', 'class' => 'mizzey-card-picker__image'])
            : self::icon('image', 24);
        $step  = static fn (int $by, string $label, string $icon): string => self::el('button', ['type' => 'button', 'class' => 'mizzey-stepper__button', 'aria-label' => $label, 'data-step' => (string) $by, 'data-wp-on--click' => 'actions.step'], self::icon($icon, 22));
        $stepper = self::el('div', ['class' => 'mizzey-stepper', 'role' => 'group', 'aria-label' => __('Quantity', 'mizzey-site'), 'data-limit-word' => __('You have reached the limit for this item', 'mizzey-site')],
            $step(-1, __('Decrease quantity', 'mizzey-site'), 'minus')
            . self::el('span', ['class' => 'mizzey-stepper__value', 'aria-live' => 'polite'], '1')
            . $step(1, __('Increase quantity', 'mizzey-site'), 'plus'));
        // Busy while the server has not answered: from 400 ms the i-dot loader and "Adding" in the same width (the
        // base button's busy face, C1-Motion-Playground).
        $add = self::el('button', [
            'type'                    => 'button',
            'class'                   => ['mizzey-button', 'mizzey-button--primary', 'mizzey-card-picker__add'],
            'data-wp-on--click'       => 'actions.addChosen',
            'data-wp-bind--aria-busy' => 'context.loading',
        ], self::el('span', ['class' => 'mizzey-card-picker__label'], esc_html__('Add to cart', 'mizzey-site'))
            . self::el('span', ['class' => 'mizzey-card-picker__busy'], self::buttonLoader() . esc_html__('Adding', 'mizzey-site')));

        // The card's own controls live in the card's store inside slice 1's overlay, whose store closes it on a press
        // on the scrim; showModal() keeps focus inside and closes on Escape.
        $body = self::el('div', ['class' => 'mizzey-card-picker__content', 'data-wp-interactive' => self::STORE],
            self::el('div', ['class' => 'mizzey-card-picker__product'],
                self::el('span', ['class' => 'mizzey-card-picker__thumb'], $thumb)
                . self::el('span', ['class' => 'mizzey-card-picker__summary'], self::el('span', ['class' => 'mizzey-card-picker__title'], esc_html($product->get_name())) . self::el('span', ['class' => 'mizzey-card-picker__price'], $price)))
            . $groups);
        // A refusal keeps the sheet open and says why here (the page's notices would sit under the modal sheet).
        $footer = self::el('p', ['class' => 'mizzey-card-picker__error', 'role' => 'alert', 'hidden' => true])
            . self::limitLine()
            . self::el('div', ['class' => 'mizzey-card-picker__actions', 'data-wp-interactive' => self::STORE], $stepper . $add);
        $title  = __('Choose options', 'mizzey-site');

        if (function_exists('MizzeySite\Theme\Components\overlay')) {
            $dialog = \MizzeySite\Theme\Components\overlay(['id' => $id, 'kind' => 'sheet', 'title' => $title, 'body' => $body, 'footer' => $footer]);

            // The picker's own class, beside the overlay's: the popover form and the card's spacing hang on it.
            $tags = new \WP_HTML_Tag_Processor($dialog);
            if ($tags->next_tag('dialog')) {
                $tags->add_class('mizzey-card-picker');
            }

            return $tags->get_updated_html();
        }

        // Without the theme's components (the site plugin on another theme): the same overlay, written here.
        $close = self::el('button', ['type' => 'button', 'class' => ['mizzey-button', 'mizzey-button--icon'], 'aria-label' => __('Close', 'mizzey-site'), 'data-wp-on--click' => 'actions.close'], self::icon('close'));
        $panel = self::el('span', ['class' => 'mizzey-overlay__handle', 'aria-hidden' => 'true'])
            . self::el('div', ['class' => 'mizzey-overlay__header'], self::el('h2', ['class' => 'mizzey-overlay__title', 'id' => $id . '-title'], esc_html($title)) . $close)
            . self::el('div', ['class' => 'mizzey-overlay__body'], $body)
            . self::el('div', ['class' => 'mizzey-overlay__footer'], $footer);

        return self::el('dialog', [
            'id'                      => $id,
            'class'                   => ['mizzey-card-picker', 'mizzey-overlay', 'mizzey-overlay--sheet'],
            'aria-labelledby'         => $id . '-title',
            'data-wp-interactive'     => 'mizzey/ui',
            'data-wp-on--pointerdown' => 'actions.scrimDown',
            'data-wp-on--click'       => 'actions.backdrop',
        ], self::el('div', ['class' => 'mizzey-overlay__panel'], $panel));
    }

    /**
     * Whether a value of one option can be bought together with every other option as chosen: with Red chosen, L is
     * sold out when no Red/L variation is in stock.
     *
     * @param list<array<string,mixed>> $variations
     * @param array<string,string>      $chosen
     */
    private static function available(array $variations, array $chosen, string $key, string $value): bool
    {
        $want       = $chosen;
        $want[$key] = $value;
        foreach ($variations as $variation) {
            if ($variation['in'] && self::matches($variation, $want)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a variation fits the values wanted (an empty value on the variation means any).
     *
     * @param array<string,mixed>  $variation
     * @param array<string,string> $want
     */
    private static function matches(array $variation, array $want): bool
    {
        foreach ($want as $key => $value) {
            $has = (string) ($variation['attrs'][$key] ?? '');
            if ('' !== $has && $has !== $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * The cart line ids that count for a card: the product, or every variation of a variable product, in every
     * language WPML serves (a cart line carries the id of the language it was added in).
     *
     * @return list<int>
     */
    private static function cartIds(\WC_Product $product): array
    {
        $ids = $product instanceof \WC_Product_Variable ? array_map('intval', $product->get_children()) : [$product->get_id()];
        $languages = array_keys((array) apply_filters('wpml_active_languages', null, ['skip_missing' => 0]));
        $all       = $ids;
        foreach ($ids as $id) {
            $type = 'product_variation' === get_post_type($id) ? 'product_variation' : 'product';
            foreach ($languages as $language) {
                $twin = (int) apply_filters('wpml_object_id', $id, $type, false, (string) $language);
                if ($twin > 0) {
                    $all[] = $twin;
                }
            }
        }

        return array_values(array_unique($all));
    }

    private static function canonical(int $productId): int
    {
        $canonical = CanonicalProduct::of($productId);

        return $canonical instanceof \WC_Product ? $canonical->get_id() : $productId;
    }

    /** @return list<int> */
    private static function wished(): array
    {
        if (null === self::$wished) {
            self::$wished = Wishlist::ids();
        }

        return self::$wished;
    }

    /** For a row of other tiles: the card's script, which moves every row, on a page that may show no card. */
    public static function prepare(): void
    {
        self::state();
        $type = \WP_Block_Type_Registry::get_instance()->get_registered(self::BLOCK);
        foreach ($type instanceof \WP_Block_Type ? (array) $type->view_script_module_ids : [] as $module) {
            wp_enqueue_script_module((string) $module);
        }
    }

    /** What every card on the page shares: the addresses, the nonces and the words the script shows. */
    private static function state(): void
    {
        if (self::$footer) {
            return;
        }
        self::$footer = true;
        wp_interactivity_state(self::STORE, [
            'cartApi'     => esc_url_raw(rest_url('wc/store/v1/cart/add-item')),
            'cartRead'    => esc_url_raw(rest_url('wc/store/v1/cart')),
            // The card's motion (the flight, the toast, the options sheet), loaded on first use with its own version.
            'extras'      => esc_url_raw((string) AssetVersions::source(plugins_url('blocks/product-card/card-extras.js', __FILE__))),
            'storeNonce'  => wp_create_nonce('wc_store_api'),
            'wishlistApi' => esc_url_raw(rest_url(WishlistRoutes::NS . '/wishlist/items')),
            'restNonce'   => wp_create_nonce('wp_rest'),
            'wishNonce'   => WishlistRoutes::nonce(),
            'words'       => [
                'failed'     => __('This could not be added. Please try again.', 'mizzey-site'),
                'wishFailed' => __('Your wishlist could not be changed. Please try again.', 'mizzey-site'),
                'over'       => __('99+', 'mizzey-site'),
                // Line 2 after an add, in each plural form the visitor's language has (picked by Intl.PluralRules).
                'inCart'     => self::inCartLabels(),
            ],
        ]);
        add_action('wp_footer', [self::class, 'toasts']);
    }

    /**
     * "N in your cart" in every CLDR plural category, so the script shows the right Arabic form for any number.
     *
     * @return array<string,string>
     */
    public static function inCartLabels(): array
    {
        $samples = ['zero' => 0, 'one' => 1, 'two' => 2, 'few' => 3, 'many' => 11, 'other' => 100];
        $out     = [];
        foreach ($samples as $category => $n) {
            /* translators: %d: how many of this product are in the cart, shown on its card under the price. */
            $out[$category] = _n('%d in your cart', '%d in your cart', $n, 'mizzey-site');
        }

        return $out;
    }

    /** Where the card's notices appear, and the two notices it clones: added to the cart, and an error. */
    public static function toasts(): void
    {
        $region = self::el('div', ['class' => 'mizzey-card-toasts', 'aria-live' => 'polite']);
        if (! function_exists('MizzeySite\Theme\Components\notice')) {
            echo $region; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by el().
            return;
        }
        $added = \MizzeySite\Theme\Components\notice([
            'type'   => 'cart',
            'text'   => __('Added to your cart', 'mizzey-site'),
            'action' => ['label' => __('View cart', 'mizzey-site'), 'url' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/')],
            'life'   => true,
        ]);
        $error = \MizzeySite\Theme\Components\notice(['type' => 'error', 'text' => __('This could not be added. Please try again.', 'mizzey-site'), 'life' => true]);
        // The notices are cloned by the card's script, which wires their close control: the slice 1 store is left off.
        $strip = static fn (string $html): string => (string) preg_replace('/\sdata-wp-interactive="[^"]*"/', '', $html, 1);
        echo $region // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by el() and notice().
            . self::el('template', ['id' => 'mizzey-card-toast-added'], $strip($added))
            . self::el('template', ['id' => 'mizzey-card-toast-error'], $strip($error));
    }
}
