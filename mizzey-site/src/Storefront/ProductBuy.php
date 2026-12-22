<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

use MizzeySite\Catalogue\CanonicalProduct;
use MizzeySite\Catalogue\ProductFields;
use MizzeySite\Catalogue\ProductOriginals;
use MizzeySite\Wishlist\Wishlist;
use MizzeySite\Wishlist\WishlistRoutes;

defined('ABSPATH') || exit;

/**
 * The top of the product page: the gallery and the buying area, as C1-Product-Phone, C1-Product-Desktop and
 * C1-Arabic-Stage-2 (G1) draw them. The lower page (description, specifications, reviews, rails) is slice 10's.
 *
 * What it shows, each read from where it is kept, none rebuilt:
 *
 * - **The gallery** (PDP-01, PDP-02): WooCommerce's product image and gallery, any shape shown whole; the first photo
 *   loads first (not lazy, fetchpriority high, its size written), the others when they are shown, over the breathing
 *   ZZ; a variant with its own photo leads its own set ("Showing Vanilla"), and one with more photos of its own
 *   (WooCommerce's variation images, 11.1) shows those and no others. Zoom opens the photos in a dialog with a
 *   level control. The video of specs/036 plays in the gallery when pressed, muted, with its controls; never by itself.
 *   No photo: the image glyph and "No photo yet".
 * - **Name and brand** (PDP-03), the name clamped to three lines with "Show full name"; **the rating** (REV-04).
 * - **Price, sale price and saving** (PDP-04): the price, the struck regular price, "Save N%" and "You save" (the
 *   saving of specs/055, here for the variant chosen).
 * - **The options** (PDP-05): one variation is chosen when the page opens (the owner's ruling, 28 November 2026): the
 *   address's attributes, else the store's default, else the first in stock in the store's order (both the original's, in
 *   every language); with none in stock,
 *   nothing. The choice is read from the catalogue alone, so one stored page serves every guest. The options are
 *   the product's own attributes, whatever they are; a value no variant in stock has with the
 *   other choices is struck "Sold out"; a combination that is not made, or sold out, says so in a plain line and Add
 *   to Cart waits. A value with a colour of its own (`SWATCH` on the attribute term) shows as a swatch.
 * - **Stock per variant** (PDP-06, PDP-22): WooCommerce's figure, which the stock source keeps (D-28, D-29): "In stock
 *   in ...", "Only a few left in ...", "Out of stock", or, on backorder, "Availability is being confirmed". Read only.
 * - **Not for sale online** (no price is set): no price, no stock line and nothing to press; it says so.
 * - **Quantity, Add to Cart, Buy Now** (PDP-07 to PDP-09): Add to Cart posts to WooCommerce's Store API, which asks the
 *   stock source (specs/062); Buy Now is the address of specs/055. Without a script the form is WooCommerce's own.
 * - **The wishlist heart** (PDP-10, specs/015), **share** (PDP-21, the addresses of specs/055), **key features**
 *   (PDP-11, the short description), **the delivery box** (PDP-14, PDP-15: the free-delivery amount of the store's own
 *   rule, the estimate, the returns summary) **and the authenticity statement** (PDP-16, the texts of specs/055).
 *
 * The block `mizzey/product-buy` carries it, so its stylesheet and script load only on a product page. Markup is built
 * element by element (`ProductCard::el()`), every attribute escaped where it is written.
 *
 * Register ids: PDP-01 to PDP-11, PDP-14 to PDP-16, PDP-21, PDP-22. See specs/066-stage-2-shop-front, slice 9.
 */
final class ProductBuy
{
    public const BLOCK = 'mizzey/product-buy';
    public const STORE = 'mizzey/buy';
    /** A colour for an attribute value, as a hex code, on the attribute's term: the option shows as a swatch. */
    public const SWATCH = \MizzeySite\Catalogue\AttributeSwatch::META;
    /** WooCommerce's uncropped size, so every shape is shown whole. */
    public const IMAGE_SIZE = 'woocommerce_single';
    public const THUMB_SIZE = 'woocommerce_gallery_thumbnail';

    public static function register(): void
    {
        add_action('init', [self::class, 'registerBlock']);
        add_filter('woocommerce_breadcrumb_defaults', [self::class, 'crumbs']);
        add_filter('woocommerce_store_api_product_quantity_limit', [self::class, 'cartLimit'], 10, 2);
    }

    /**
     * The most of a translation the cart takes is its original's too (see stock()).
     *
     * @param mixed $limit
     * @param mixed $product
     * @return mixed
     */
    public static function cartLimit($limit, $product)
    {
        $original = $product instanceof \WC_Product ? CanonicalProduct::of($product->get_id()) : null;
        if (! $original instanceof \WC_Product || $original->get_id() === $product->get_id() || ! $original->managing_stock() || $original->backorders_allowed()) {
            return $limit;
        }

        return min($limit, max(0, (int) $original->get_stock_quantity()));
    }

    /**
     * The product page's breadcrumb as drawn: its separators their own element, 8 either side.
     *
     * @param mixed $defaults
     * @return mixed
     */
    public static function crumbs($defaults)
    {
        if (is_array($defaults) && function_exists('is_product') && is_product()) {
            $defaults['delimiter'] = '<span class="mizzey-crumb-sep" aria-hidden="true">/</span>';
        }

        return $defaults;
    }

    public static function registerBlock(): void
    {
        register_block_type(__DIR__ . '/product/buy');
    }

    private static function el(string $tag, array $attributes = [], string $inner = ''): string
    {
        return ProductCard::el($tag, $attributes, $inner);
    }

    /** Whether the name is cut, asked as the page is laid out (product/buy/name.js, which says why). */
    private static function nameScript(): string
    {
        $file   = __DIR__ . '/product/buy/name.js';
        $source = is_readable($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions

        return '' === $source ? '' : wp_get_inline_script_tag($source);
    }

    private static function icon(string $name, int $size = 24, string $class = ''): string
    {
        return function_exists('MizzeySite\Theme\Icons\icon') ? \MizzeySite\Theme\Icons\icon($name, ['size' => $size, 'class' => $class]) : '';
    }

    private static function money(float $amount): string
    {
        return wp_kses(wc_price($amount), ['span' => ['class' => true], 'bdi' => []]);
    }

    private static function loader(): string
    {
        $dots = function_exists('MizzeySite\Theme\Components\loader') ? \MizzeySite\Theme\Components\loader(['label' => __('Adding', 'mizzey-site')]) : '';

        return self::el('span', ['class' => 'mizzey-buy__loader'], $dots);
    }

    /**
     * The stock state of one sellable record, read from WooCommerce's figure. A translation is sold as its original (one
     * stock identity, StockIdentity), and its own copy of the stock can be missing: StockWriteGuard refuses the stock
     * WooCommerce Multilingual would copy to a translation made later. So the count is the original's.
     *
     * @return array{state:string,max:int}
     */
    public static function stock(\WC_Product $product): array
    {
        $shown    = $product;
        $language = (string) apply_filters('wpml_default_language', '');
        if ($language !== '' && (string) apply_filters('wpml_current_language', '') !== $language) {
            $product = CanonicalProduct::of($product->get_id()) ?? $product;
        }
        if (! $shown->is_in_stock() || ! $product->is_in_stock()) {
            return ['state' => 'out', 'max' => 0];
        }
        if ($product->get_stock_status() === 'onbackorder') {
            return ['state' => 'unknown', 'max' => 99];
        }
        if ($product->managing_stock() && ! $product->backorders_allowed()) {
            $count = max(0, (int) $product->get_stock_quantity());
            $low   = $count > 0 && $count <= (int) wc_get_low_stock_amount($product);

            return ['state' => $low ? 'low' : 'in', 'max' => min(99, $count)];
        }

        return ['state' => 'in', 'max' => 99];
    }

    /**
     * The price facts of one sellable record, as the page shows them.
     *
     * @return array{price:string,old:string,save:string,saving:string}
     */
    private static function priceOf(\WC_Product $product): array
    {
        if ($product->get_price() === '') {
            return ['price' => '', 'old' => '', 'save' => '', 'saving' => ''];
        }
        $now     = (float) wc_get_price_to_display($product);
        $regular = (float) wc_get_price_to_display($product, ['price' => $product->get_regular_price()]);
        if (! $product->is_on_sale() || $regular <= $now || $regular <= 0) {
            return ['price' => self::money($now), 'old' => '', 'save' => '', 'saving' => ''];
        }
        $percent = (int) floor(($regular - $now) / $regular * 100);

        return [
            'price'  => self::money($now),
            'old'    => self::money($regular),
            /* translators: %d: the discount in percent, beside a sale price on the product page. */
            'save'   => sprintf(__('Save %d%%', 'mizzey-site'), $percent),
            'saving' => self::money($regular - $now),
        ];
    }

    /** @return list<int> The product's photos: its image, then its gallery. */
    private static function photos(\WC_Product $product): array
    {
        $ids = array_merge([(int) $product->get_image_id()], array_map('intval', $product->get_gallery_image_ids()));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0 && wp_attachment_is_image($id))));
    }

    /** @return array{kind:string,src:string}|null The product video: an uploaded file, or a YouTube or Vimeo page. */
    public static function video(\WC_Product $product): ?array
    {
        $url = ProductFields::webAddress((string) $product->get_meta(ProductFields::VIDEO));
        if ($url === '') {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([\w-]{6,})~', $url, $m) === 1) {
            return ['kind' => 'embed', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&mute=1&rel=0'];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m) === 1) {
            return ['kind' => 'embed', 'src' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&muted=1'];
        }

        return ['kind' => 'file', 'src' => $url];
    }

    /**
     * The options of a variable product: its attributes with their values, each value's label and swatch.
     *
     * @return list<array{key:string,name:string,label:string,options:list<array{value:string,label:string,swatch:string}>}>
     */
    private static function attributes(\WC_Product_Variable $product): array
    {
        $out = [];
        foreach ($product->get_variation_attributes() as $name => $values) {
            $name  = (string) $name;
            $terms = taxonomy_exists($name) ? wc_get_product_terms($product->get_id(), $name, ['fields' => 'all']) : [];
            $list  = [];
            foreach ((array) $values as $value) {
                $label  = (string) $value;
                $swatch = '';
                foreach ($terms as $term) {
                    if ($term->slug === $value) {
                        $label  = $term->name;
                        $swatch = (string) sanitize_hex_color((string) get_term_meta($term->term_id, self::SWATCH, true));
                    }
                }
                $list[] = ['value' => (string) $value, 'label' => $label, 'swatch' => $swatch];
            }
            $out[] = ['key' => 'attribute_' . sanitize_title($name), 'name' => $name, 'label' => wc_attribute_label($name, $product), 'options' => $list];
        }

        return $out;
    }

    /** One product's page top, or nothing for a product the visitor may not see. */
    public static function render(\WC_Product $product): string
    {
        if (! $product->is_visible() && ! current_user_can('read_post', $product->get_id())) {
            return '';
        }
        self::state();
        // The structured data WooCommerce writes for its own summary (specs/038): the designed page keeps it.
        if (function_exists('WC') && isset(WC()->structured_data)) {
            WC()->structured_data->generate_product_data($product);
        }

        $id      = $product->get_id();
        $view    = self::view($product);
        $video   = self::video($product);
        $page    = ProductPage::data($product);
        $context = ['wished' => in_array(self::canonical($id), Wishlist::ids(), true), 'buyNow' => (string) $page['buy_now']] + $view['context'];
        $gallery = self::gallery($product, $view['images'], $view['first'], $video);
        $summary = self::summary($product, $page, $view, (bool) $context['wished']);
        $bar     = $view['closed'] ? '' : self::bar($product, $view['out']);
        $back    = self::back($product);

        return self::el('section', [
            'class'               => ['mizzey-buy', $view['out'] ? 'is-out' : '', $view['variable'] ? 'is-variable' : ''],
            'aria-label'          => $product->get_name(),
            'data-product-id'     => (string) $id,
            'data-wp-interactive' => self::STORE,
            'data-wp-context'     => (string) wp_json_encode($context),
            'data-wp-init'        => 'callbacks.init',
        ], $back . $gallery . $summary . $bar . self::zoom($view['images']) . self::share($product, $page));
    }

    /**
     * What a product shows, whoever looks at it (Quick Look shows the same): its photos and their sets, its options, its
     * variations, what is chosen to start with, and the script's data. Nothing in it is one visitor's.
     *
     * @return array{context:array<string,mixed>,images:list<int>,first:list<int>,attributes:list<array<string,mixed>>,chosen:array<string,string>,match:array<string,mixed>|null,variable:bool,out:bool,closed:bool,stock:array{state:string,max:int}}
     */
    public static function view(\WC_Product $product): array
    {
        $id       = $product->get_id();
        $variable = $product instanceof \WC_Product_Variable;
        $photos   = self::photos($product);
        $images   = [];
        $sets     = ['' => []];
        foreach ($photos as $photo) {
            $images[]   = $photo;
            $sets[''][] = count($images) - 1;
        }

        $attributes = $variable ? self::attributes($product) : [];
        $variations = [];
        if ($variable) {
            $rest = array_slice($sets[''], 1);
            foreach (ProductOriginals::variations($product) as $childId) {
                $variation = wc_get_product($childId);
                if (! $variation instanceof \WC_Product_Variation || ! $variation->variation_is_visible()) {
                    continue;
                }
                $set   = '';
                $photo = (int) $variation->get_image_id();
                $more  = self::ownPhotos($variation);
                if ($more !== []) {
                    // Photos of its own: they are the gallery, its main photo first.
                    $own = array_values(array_unique(array_merge($photo > 0 && wp_attachment_is_image($photo) ? [$photo] : [], $more)));
                    $set = 'g' . implode('-', $own);
                    $sets[$set] = [];
                    foreach ($own as $image) {
                        if (! in_array($image, $images, true)) {
                            $images[] = $image;
                        }
                        $sets[$set][] = (int) array_search($image, $images, true);
                    }
                } elseif ($photo > 0 && $photo !== ($photos[0] ?? 0) && wp_attachment_is_image($photo)) {
                    $set = 'p' . $photo;
                    if (! isset($sets[$set])) {
                        $at = array_search($photo, $images, true);
                        if ($at === false) {
                            $images[] = $photo;
                            $at       = count($images) - 1;
                        }
                        // Its photo leads; the product's others follow, without it a second time.
                        $sets[$set] = array_merge([(int) $at], array_values(array_diff($rest, [(int) $at])));
                    }
                }
                $variations[] = ['id' => $variation->get_id(), 'attrs' => $variation->get_variation_attributes(), 'set' => $set, 'buyable' => $variation->is_purchasable()]
                    + self::stock($variation) + self::priceOf($variation);
            }
        }
        $chosen = [];
        if ($variable) {
            $defaults = ProductOriginals::defaults($product);
            foreach ($attributes as $attribute) {
                $want  = (string) ($defaults[sanitize_title($attribute['name'])] ?? '');
                $known = array_column($attribute['options'], 'value');
                if ($want === '' && count($known) === 1) {
                    $want = (string) $known[0];
                }
                $chosen[$attribute['key']] = in_array($want, $known, true) ? $want : '';
            }
            $chosen = self::opening($attributes, $variations, $chosen);
        }
        $stock = self::stock($product);
        $closed = ProductCard::closed($product) && ($variable || $stock['state'] !== 'out');
        $out   = ! $variable ? $stock['state'] === 'out' : ! $closed && ! array_filter($variations, static fn (array $v): bool => $v['state'] !== 'out');

        $context = [
            'id'         => $id,
            'variable'   => $variable,
            'attributes' => $attributes,
            'variations' => $variations,
            'chosen'     => (object) $chosen,
            'sets'       => $sets,
            'set'        => '',
            'index'      => 0,
            'qty'        => 1,
            'max'        => $variable ? 99 : $stock['max'],
            'busy'       => false,
            'simple'     => self::priceOf($product) + $stock,
            // The lowest price, shown after "From" while no variant is chosen or the combination is not made.
            'from'       => $variable && $product->get_price() !== '' ? self::money(ProductCard::prices($product)['price']) : '',
            'zoom'       => 100,
        ];

        // A default variant with a photo of its own leads with it: its photo is the first one the page loads.
        $chosenVariation = self::matching($variations, $chosen);
        if ($chosenVariation !== null && $chosenVariation['set'] !== '') {
            $context['set'] = $chosenVariation['set'];
        }

        return ['context' => $context, 'images' => $images, 'first' => $sets[$context['set']], 'attributes' => $attributes, 'chosen' => $chosen, 'match' => $chosenVariation, 'variable' => $variable, 'out' => $out, 'closed' => $closed, 'stock' => $stock];
    }

    /** @param list<array<string,mixed>> $variations @param array<string,string> $chosen @return array<string,mixed>|null */
    private static function matching(array $variations, array $chosen): ?array
    {
        if ($chosen === [] || in_array('', $chosen, true)) {
            return null;
        }
        foreach ($variations as $variation) {
            $fits = true;
            foreach ($chosen as $key => $value) {
                $has = (string) ($variation['attrs'][$key] ?? '');
                if ($has !== '' && $has !== $value) {
                    $fits = false;
                }
            }
            if ($fits) {
                return $variation;
            }
        }

        return null;
    }

    /**
     * What is chosen when the page opens: the attributes of the address, then the store's default, each completed with
     * the first variation in stock, in the store's order, that has them; else the first in stock. With none in stock,
     * or no variation that can be bought, what was given is left as it is.
     *
     * @param list<array<string,mixed>> $attributes
     * @param list<array<string,mixed>> $variations
     * @param array<string,string> $default
     * @return array<string,string>
     */
    private static function opening(array $attributes, array $variations, array $default): array
    {
        $asked = array_fill_keys(array_keys($default), '');
        foreach ($attributes as $attribute) {
            $value = $_GET[$attribute['key']] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- only a value the product has is taken.
            $value = is_string($value) ? wp_unslash($value) : '';
            if (in_array($value, array_column($attribute['options'], 'value'), true)) {
                $asked[$attribute['key']] = $value;
            }
        }
        // A choice named by the address is kept, whole or completed; one that cannot be completed is said by the page.
        if (array_filter($asked, 'strlen') !== []) {
            return self::matching($variations, $asked) !== null ? $asked : (self::firstInStock($attributes, $variations, $asked) ?? $asked);
        }
        if (self::matching($variations, $default) !== null) {
            return $default;
        }
        if (array_filter($default, 'strlen') !== []) {
            $filled = self::firstInStock($attributes, $variations, $default);
            if ($filled !== null) {
                return $filled;
            }
        }

        return self::firstInStock($attributes, $variations, array_fill_keys(array_keys($default), '')) ?? $default;
    }

    /**
     * The first variation in stock, in the store's order, that has the values already given; an option it leaves open
     * takes the value given, or its first.
     *
     * @param list<array<string,mixed>> $attributes
     * @param list<array<string,mixed>> $variations
     * @param array<string,string> $given
     * @return array<string,string>|null
     */
    private static function firstInStock(array $attributes, array $variations, array $given): ?array
    {
        foreach ($variations as $variation) {
            if ($variation['state'] === 'out' || ! $variation['buyable'] || ! self::available([$variation], $given)) {
                continue;
            }
            $out = [];
            foreach ($attributes as $attribute) {
                $key       = $attribute['key'];
                $out[$key] = (string) ($variation['attrs'][$key] ?? '') ?: ($given[$key] ?: (string) ($attribute['options'][0]['value'] ?? ''));
            }

            return $out;
        }

        return null;
    }

    /**
     * The photos a variation has beside its main one (WooCommerce's own, set on its edit panel); a translation without
     * them shows its canonical record's.
     *
     * @return list<int>
     */
    private static function ownPhotos(\WC_Product_Variation $variation): array
    {
        $ids = $variation->get_gallery_image_ids();
        if ($ids === []) {
            $canonical = CanonicalProduct::of($variation->get_id());
            $ids       = $canonical instanceof \WC_Product ? $canonical->get_gallery_image_ids() : [];
        }

        return array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => wp_attachment_is_image($id)));
    }

    /** The way back on a phone: the product's first category, or the shop. */
    private static function back(\WC_Product $product): string
    {
        $terms = get_the_terms($product->get_id(), 'product_cat');
        $term  = is_array($terms) && $terms !== [] ? $terms[0] : null;
        $url   = $term instanceof \WP_Term ? get_term_link($term) : (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/'));
        $name  = $term instanceof \WP_Term ? $term->name : __('Shop', 'mizzey-site');

        return self::el('a', ['class' => 'mizzey-buy__back', 'href' => esc_url(is_string($url) ? $url : home_url('/'))], self::icon('back', 20) . self::el('span', ['dir' => ProductCard::direction($name)], esc_html($name)));
    }

    /**
     * The gallery: the stage with its slides, counter, arrows and zoom, the thumbnails and the video.
     *
     * @param list<int> $images
     * @param list<int> $first The indices of the photos shown first: the product's own, or the default variant's.
     * @param array{kind:string,src:string}|null $video
     */
    public static function gallery(\WC_Product $product, array $images, array $first, ?array $video, bool $zoom = true): string
    {
        $zz     = function_exists('MizzeySite\Theme\Components\zz') ? \MizzeySite\Theme\Components\zz() : '';
        $total  = count($first);
        $slides = '';
        foreach ($images as $index => $photo) {
            $lead = $index === ($first[0] ?? 0);
            $img  = wp_get_attachment_image($photo, self::IMAGE_SIZE, false, [
                'class'         => 'mizzey-gallery__image',
                'alt'           => (string) get_post_meta($photo, '_wp_attachment_image_alt', true),
                'loading'       => $lead ? 'eager' : 'lazy',
                'fetchpriority' => $lead ? 'high' : 'low',
                'decoding'      => $lead ? 'sync' : 'async',
            ]);
            if (! $lead) {
                // The photos after the first load when they are shown, so the first one is the page's largest paint.
                $img = (string) preg_replace('/\s(src|srcset)="/', ' data-$1="', $img);
            }
            $slides .= self::el('li', [
                'class'       => ['mizzey-gallery__slide', $lead ? 'is-current' : ''],
                'data-index'  => (string) $index,
                'data-full'   => (string) wp_get_attachment_image_url($photo, 'full'),
                'aria-hidden' => $lead ? null : 'true',
            ], self::el('span', ['class' => 'mizzey-gallery__loading', 'aria-hidden' => 'true'], $zz) . $img);
        }
        if ($video !== null) {
            $slides .= self::el('li', ['class' => ['mizzey-gallery__slide', 'mizzey-gallery__slide--video'], 'data-index' => 'video', 'aria-hidden' => 'true', 'data-kind' => $video['kind'], 'data-src' => esc_url($video['src'])], '');
        }

        $stage = '';
        if ($images === []) {
            $stage .= self::el('div', ['class' => 'mizzey-gallery__none'], self::icon('image', 32) . self::el('span', ['class' => 'mizzey-gallery__none-label'], esc_html__('No photo yet', 'mizzey-site')));
        } else {
            $stage .= self::el('ul', ['class' => 'mizzey-gallery__slides', 'data-wp-on--click' => $zoom ? 'actions.zoomOpen' : null], $slides);
            $stage .= self::el('span', ['class' => 'mizzey-gallery__showing', 'hidden' => true], '');
            if ($total > 1 || $video !== null) {
                $stage .= function_exists('MizzeySite\Theme\Components\gallery_counter') ? \MizzeySite\Theme\Components\gallery_counter(1, $total + ($video !== null ? 1 : 0)) : '';
            }
            if ($total > 1) {
                $stage .= self::el('button', ['type' => 'button', 'class' => ['mizzey-gallery__arrow', 'mizzey-gallery__arrow--prev'], 'aria-label' => __('Previous photo', 'mizzey-site'), 'data-step' => '-1', 'data-wp-on--click' => 'actions.step'], self::icon('back'))
                    . self::el('button', ['type' => 'button', 'class' => ['mizzey-gallery__arrow', 'mizzey-gallery__arrow--next'], 'aria-label' => __('Next photo', 'mizzey-site'), 'data-step' => '1', 'data-wp-on--click' => 'actions.step'], self::icon('fwd'));
            }
            $stage .= ! $zoom ? '' : self::el('button', ['type' => 'button', 'class' => 'mizzey-gallery__zoom', 'aria-label' => __('Zoom image', 'mizzey-site'), 'aria-haspopup' => 'dialog', 'data-wp-on--click' => 'actions.zoomOpen'], self::icon('search'));
        }

        $thumbs = '';
        if (count($images) > 1 || ($images !== [] && $video !== null)) {
            foreach ($images as $index => $photo) {
                $in      = in_array($index, $first, true);
                $thumbs .= self::el('button', [
                    'type'              => 'button',
                    'class'             => 'mizzey-gallery__thumb',
                    'data-index'        => (string) $index,
                    'aria-current'      => $index === ($first[0] ?? 0) ? 'true' : 'false',
                    /* translators: %d: a photo's place in the product's gallery. */
                    'aria-label'        => sprintf(__('Photo %d', 'mizzey-site'), $index + 1),
                    'hidden'            => $in ? null : true,
                    'data-wp-on--click' => 'actions.show',
                ], wp_get_attachment_image($photo, self::THUMB_SIZE, false, ['alt' => '', 'loading' => 'lazy', 'class' => 'mizzey-gallery__thumb-image']));
            }
            if ($video !== null) {
                $poster  = $images !== [] ? wp_get_attachment_image($images[0], self::THUMB_SIZE, false, ['alt' => '', 'loading' => 'lazy', 'class' => 'mizzey-gallery__thumb-image']) : '';
                $thumbs .= self::el('button', ['type' => 'button', 'class' => ['mizzey-gallery__thumb', 'is-video'], 'data-index' => 'video', 'aria-current' => 'false', 'aria-label' => __('Play the product video', 'mizzey-site'), 'data-wp-on--click' => 'actions.show'],
                    $poster . self::el('span', ['class' => 'mizzey-gallery__play', 'aria-hidden' => 'true'], self::el('span', ['class' => 'mizzey-gallery__play-disc'], self::icon('play', 20))))
                    . self::el('span', ['class' => 'mizzey-gallery__video-label', 'aria-hidden' => 'true'], esc_html__('Video', 'mizzey-site'));
            }
        }

        return self::el('div', ['class' => 'mizzey-gallery'],
            self::el('div', ['class' => ['mizzey-gallery__stage', $images === [] ? 'is-empty' : '']], $stage)
            . ($thumbs !== '' ? self::el('div', ['class' => 'mizzey-gallery__thumbs'], $thumbs) : ''));
    }

    /**
     * The buying area.
     *
     * @param array<string,mixed> $page specs/055's data.
     * @param array<string,mixed> $view
     */
    private static function summary(\WC_Product $product, array $page, array $view, bool $wished): string
    {
        [$variable, $out, $closed, $match, $chosen] = [$view['variable'], $view['out'], $view['closed'], $view['match'], $view['chosen']];
        $html = self::brand($product);
        $html .= self::el('h1', ['class' => 'mizzey-buy__name', 'id' => 'mizzey-buy-name-' . $product->get_id(), 'dir' => ProductCard::direction($product->get_name())], esc_html($product->get_name()));
        $html .= self::el('button', ['type' => 'button', 'class' => 'mizzey-buy__more', 'aria-expanded' => 'false', 'aria-controls' => 'mizzey-buy-name-' . $product->get_id(), 'data-wp-on--click' => 'actions.more', 'hidden' => true], esc_html__('Show full name', 'mizzey-site'))
            . self::nameScript();

        // One figure in every language: the approved reviews of the product and its translations (ProductReviews).
        $rating = ProductReviews::rating($product);
        $count  = $rating['count'];
        if ($count > 0) {
            $average = number_format($rating['average'], 1);
            $html   .= self::el('p', ['class' => 'mizzey-buy__rating'],
                self::icon('star', 16, 'mizzey-buy__star')
                . self::el('span', ['class' => 'mizzey-buy__average', 'aria-hidden' => 'true'], esc_html($average))
                . self::el('span', ['class' => 'mizzey-visually-hidden'], esc_html(sprintf(
                    /* translators: %s: the average rating, for example 4.7. */
                    __('Rated %s out of 5', 'mizzey-site'),
                    $average
                )))
                /* translators: %d: the number of reviews. */
                . self::el('a', ['class' => 'mizzey-buy__reviews', 'href' => '#reviews'], esc_html(sprintf(_n('%d review', '%d reviews', $count, 'mizzey-site'), $count))));
        }

        // Kept in the page where it is not shown: the script writes in it.
        $html .= $product->get_price() === '' ? self::el('div', ['hidden' => true], self::prices($product, $view)) : self::prices($product, $view);

        $authentic = (array) $page['authenticity'];
        if ((string) ($authentic['statement'] ?? '') !== '') {
            $text  = esc_html((string) $authentic['statement']);
            $html .= self::el('p', ['class' => 'mizzey-buy__authentic'], self::icon('shield', 20) . ((string) ($authentic['url'] ?? '') !== '' ? self::el('a', ['href' => esc_url((string) $authentic['url'])], $text) : self::el('span', [], $text)));
        }
        $html .= $closed ? self::el('div', ['hidden' => true], self::stockPart($view)) : self::stockPart($view);

        if ($closed) {
            $html .= self::el('p', ['class' => ['mizzey-buy__out', 'mizzey-buy__closed']], self::icon('unavailable', 20) . self::el('span', [], esc_html(ProductCard::closedWords())));
        } elseif ($out) {
            $html .= self::el('p', ['class' => 'mizzey-buy__out'], self::icon('unavailable', 20) . self::el('span', [], esc_html__('Out of stock in every option. Add it to your wishlist to find it again.', 'mizzey-site')));
        }

        $form = self::fields($product, $view);
        $form .= self::el('div', ['class' => 'mizzey-buy__actions'], self::actions($view));
        if (! $out && ! $closed) {
            // While an option is missing the boards draw no Buy Now (E4): it comes once a variant is chosen.
            $form .= self::el('a', [
                'class' => ['mizzey-button', 'mizzey-button--secondary', 'mizzey-buy__now'],
                'hidden'            => $variable && $match === null,
                'href'              => esc_url($match === null ? (string) $page['buy_now'] : add_query_arg(['variation_id' => $match['id']] + array_combine(array_map('rawurlencode', array_keys($chosen)), array_map('rawurlencode', $chosen)), (string) $page['buy_now'])),
                'data-wp-on--click' => 'actions.buyNow',
            ], self::el('span', ['class' => 'mizzey-buy__label'], esc_html__('Buy now', 'mizzey-site')) . self::loader());
        }
        $html .= $closed ? '' : self::el('form', ['class' => 'mizzey-buy__form', 'method' => 'post', 'action' => esc_url((string) $product->get_permalink()), 'enctype' => 'multipart/form-data', 'data-wp-on--submit' => 'actions.submit'], $form);

        $html .= self::el('div', ['class' => 'mizzey-buy__links'],
            self::el('button', ['type' => 'button', 'class' => 'mizzey-buy__wish', 'aria-pressed' => $wished ? 'true' : 'false', 'data-wp-on--click' => 'actions.wish'],
                self::el('span', ['class' => 'mizzey-buy__heart', 'aria-hidden' => 'true'], self::icon('heart', 20, 'mizzey-buy__heart-line') . self::icon('heart-filled', 20, 'mizzey-buy__heart-fill'))
                . self::el('span', ['class' => 'mizzey-buy__wish-label'], esc_html($wished ? __('In your wishlist', 'mizzey-site') : __('Add to wishlist', 'mizzey-site'))))
            . self::el('button', ['type' => 'button', 'class' => 'mizzey-buy__share', 'aria-haspopup' => 'dialog', 'data-wp-on--click' => 'actions.share'], self::icon('share', 20) . self::el('span', [], esc_html__('Share', 'mizzey-site'))));

        $html .= self::delivery($page);
        $features = trim((string) $product->get_short_description());
        if ($features !== '') {
            $html .= self::el('section', ['class' => 'mizzey-buy__features', 'aria-labelledby' => 'mizzey-buy-features-' . $product->get_id()],
                self::el('h2', ['id' => 'mizzey-buy-features-' . $product->get_id()], esc_html__('Key features', 'mizzey-site'))
                // Each point carries its Indigo dot, as drawn.
                . self::el('div', ['class' => 'mizzey-buy__features-text'], (string) preg_replace('/<li(\s[^>]*)?>/i', '$0<span class="mizzey-buy__dot" aria-hidden="true"></span>', self::directed(wp_kses_post(wpautop($features))))));
        }

        return self::el('div', ['class' => 'mizzey-buy__summary'], $html);
    }

    /** On an Arabic page, each point and paragraph with no Arabic letter in it takes its own direction. */
    private static function directed(string $html): string
    {
        return (string) preg_replace_callback('~<(li|p)(\s[^>]*)?>((?:(?!<(?:li|p|ul|ol)\b).)*?)(?=</\1>)~is', static function (array $m): string {
            return ProductCard::direction(wp_strip_all_tags($m[3])) === null ? $m[0] : '<' . $m[1] . ($m[2] ?? '') . '>' . self::el('span', ['class' => 'mizzey-buy__feature', 'dir' => 'ltr'], $m[3]);
        }, $html);
    }

    /** The brand and the way to its page, or nothing. */
    public static function brand(\WC_Product $product): string
    {
        $brands = taxonomy_exists('product_brand') ? get_the_terms($product->get_id(), 'product_brand') : false;
        if (! is_array($brands) || $brands === []) {
            return '';
        }
        $link = get_term_link($brands[0]);

        return self::el('a', ['class' => 'mizzey-buy__brand', 'href' => esc_url(is_string($link) ? $link : ''), 'dir' => ProductCard::direction($brands[0]->name)], esc_html($brands[0]->name));
    }

    /**
     * The price, the struck price, the saving: the chosen variant's, "From" the lowest while none is.
     *
     * @param array<string,mixed> $view
     */
    public static function prices(\WC_Product $product, array $view): string
    {
        // The price: the chosen variant's, "From" the lowest while nothing is chosen.
        $prices = self::priceOf($product);
        $from   = '';
        [$variable, $match] = [$view['variable'], $view['match']];
        if ($variable) {
            $lowest = ProductCard::prices($product);
            $prices = ['price' => self::money($lowest['price']), 'old' => '', 'save' => '', 'saving' => ''];
            $from   = self::el('span', ['class' => 'mizzey-buy__from', 'hidden' => true], esc_html__('From', 'mizzey-site'));
            if ($match !== null) {
                $prices = array_intersect_key($match, $prices);
            } elseif ($from !== '') {
                $from = self::el('span', ['class' => 'mizzey-buy__from'], esc_html__('From', 'mizzey-site'));
            }
        }
        $html = self::el('div', ['class' => 'mizzey-buy__prices'],
            $from
            . self::el('span', ['class' => 'mizzey-buy__price'], $prices['price'])
            . self::el('s', ['class' => 'mizzey-buy__old', 'hidden' => $prices['old'] === ''], $prices['old'])
            . self::el('span', ['class' => 'mizzey-buy__save', 'hidden' => $prices['save'] === ''], esc_html($prices['save'])));
        // A variable product with a sale anywhere keeps the saving's line, so a choice moves nothing below it.
        $keep  = $variable && array_filter(array_column($view['context']['variations'], 'saving')) !== [];
        $html .= self::el('p', ['class' => ['mizzey-buy__saving', $prices['saving'] === '' ? 'is-blank' : ''], 'hidden' => $prices['saving'] === '' && ! $keep],
            /* translators: %s: the amount saved, with its currency. */
            sprintf(esc_html__('You save %s', 'mizzey-site'), self::el('strong', ['class' => 'mizzey-buy__saving-amount'], $prices['saving'])));

        return $html;
    }

    /** @param array<string,mixed> $view The stock line. */
    public static function stockPart(array $view): string
    {
        // The state is the one the line states: the chosen variant's, none while an option is missing.
        [$variable, $match, $stock] = [$view['variable'], $view['match'], $view['stock']];
        $shown = $stock['state'];
        if ($variable) {
            $shown = $match !== null ? (string) $match['state'] : '';
        }
        // No line while an option is missing, as E4 draws.
        return self::el('p', ['class' => 'mizzey-buy__stock', 'data-state' => $shown, 'aria-live' => 'polite', 'hidden' => $variable && $shown === ''], self::stockLine($variable, $stock, $view));
    }

    /**
     * What the form sends and shows over its buttons: the options, and the line that says what to do.
     *
     * @param array<string,mixed> $view
     * @param string              $scope Before the options' ids, where two products may show on one page.
     */
    public static function fields(\WC_Product $product, array $view, string $scope = 'mizzey-buy'): string
    {
        // The form: WooCommerce's own add-to-cart post, so it works without a script.
        $form = self::el('input', ['type' => 'hidden', 'name' => 'add-to-cart', 'value' => (string) $product->get_id()]);
        if ($view['variable']) {
            $form .= self::el('input', ['type' => 'hidden', 'name' => 'product_id', 'value' => (string) $product->get_id()])
                . self::el('input', ['type' => 'hidden', 'name' => 'variation_id', 'value' => (string) ($view['match']['id'] ?? 0), 'class' => 'mizzey-buy__variation']);
            foreach ($view['attributes'] as $attribute) {
                $form .= self::group($attribute, (string) ($view['chosen'][$attribute['key']] ?? ''), $view['context']['variations'], $view['chosen'], $scope);
            }
        }
        $form .= self::el('p', ['class' => 'mizzey-buy__message', 'hidden' => true, 'aria-live' => 'polite'], self::icon('info', 20) . self::el('span', ['class' => 'mizzey-buy__message-text'], ''));

        // Its place, under the quantity, is the stylesheet's.
        return $view['out'] ? $form : $form . ProductCard::limitLine();
    }

    /** @param array<string,mixed> $view The quantity (none when it is sold out) and Add to Cart. */
    public static function actions(array $view): string
    {
        return self::quantity($view) . self::addButton($view);
    }

    /** @param array<string,mixed> $view Add to Cart, or Out of stock when it is sold out. */
    public static function addButton(array $view): string
    {
        $out   = $view['out'];
        $label = $out ? __('Out of stock', 'mizzey-site') : __('Add to cart', 'mizzey-site');

        return self::el('button', [
            'type'              => 'submit',
            'class' => ['mizzey-button', 'mizzey-button--primary', 'mizzey-buy__add'],
            'disabled'          => $out,
        ], self::el('span', ['class' => 'mizzey-buy__label'], esc_html($label)) . self::loader() . self::el('span', ['class' => 'mizzey-buy__done'], self::icon('tick', 20, 'mizzey-buy__tick') . self::el('span', [], esc_html__('Added', 'mizzey-site'))));
    }

    /** @param array<string,mixed> $view The quantity's label and stepper; none when it is sold out. */
    public static function quantity(array $view): string
    {
        [$variable, $out, $stock] = [$view['variable'], $view['out'], $view['stock']];
        $actions = '';
        if (! $out) {
            $step     = static fn (int $by, string $text, string $icon, bool $off): string => self::el('button', ['type' => 'button', 'class' => 'mizzey-buy__step', 'aria-label' => $text, 'data-step' => (string) $by, 'disabled' => $off, 'data-wp-on--click' => 'actions.qty'], self::icon($icon, 22));
            $stepper  = self::el('span', ['class' => 'mizzey-buy__stepper', 'role' => 'group', 'aria-label' => __('Quantity', 'mizzey-site'), 'data-limit-word' => __('You have reached the limit for this item', 'mizzey-site')],
                $step(-1, __('Decrease quantity', 'mizzey-site'), 'minus', true)
                . self::el('output', ['class' => 'mizzey-buy__count', 'aria-live' => 'polite'], '1')
                . $step(1, __('Increase quantity', 'mizzey-site'), 'plus', ! $variable && $stock['max'] <= 1))
                . self::el('input', ['type' => 'hidden', 'name' => 'quantity', 'value' => '1', 'class' => 'mizzey-buy__quantity']);
            $actions .= self::el('div', ['class' => 'mizzey-buy__qty'], self::el('span', ['class' => 'mizzey-buy__qty-label', 'aria-hidden' => 'true'], esc_html__('Quantity', 'mizzey-site')) . $stepper);
        }

        return $actions;
    }

    /** @param array<string,mixed> $view */
    private static function stockLine(bool $variable, array $stock, array $view): string
    {
        if ($variable) {
            $match = $view['match'];
            if ($match === null) {
                return self::el('span', ['class' => 'mizzey-buy__stock-text'], '');
            }
            $stock = ['state' => $match['state']];
            $which = self::chosenLabel($view['attributes'], $view['chosen']);
        }
        $icons = '';
        foreach (['in' => 'check', 'low' => 'warning', 'out' => 'unavailable', 'unknown' => 'info'] as $state => $icon) {
            $icons .= self::icon($icon, 16, implode(' ', ['mizzey-buy__stock-icon', 'mizzey-buy__stock-icon--' . $state]));
        }

        return $icons . self::el('span', ['class' => 'mizzey-buy__stock-text'], esc_html(self::stockText($stock['state'], $which ?? '')));
    }

    /** @param list<array<string,mixed>> $attributes @param array<string,string> $chosen */
    private static function chosenLabel(array $attributes, array $chosen): string
    {
        $parts = [];
        foreach ($attributes as $attribute) {
            foreach ($attribute['options'] as $option) {
                if ($option['value'] === ($chosen[$attribute['key']] ?? null)) {
                    $parts[] = ProductCard::isolate($option['label']);
                }
            }
        }

        /* translators: the separator between the chosen options, for example "24 oz, Vanilla". */
        return implode(__(', ', 'mizzey-site'), $parts);
    }

    private static function stockText(string $state, string $which): string
    {
        switch ($state) {
            case 'out':
                return __('Out of stock', 'mizzey-site');
            case 'unknown':
                return __('Availability is being confirmed', 'mizzey-site');
            case 'low':
                return $which === ''
                    ? __('Only a few left', 'mizzey-site')
                    /* translators: %s: the chosen options, for example "24 oz, Vanilla". */
                    : sprintf(__('Only a few left in %s', 'mizzey-site'), $which);
            default:
                return $which === ''
                    ? __('In stock', 'mizzey-site')
                    /* translators: %s: the chosen options, for example "24 oz, Vanilla". */
                    : sprintf(__('In stock in %s', 'mizzey-site'), $which);
        }
    }

    /**
     * One option group: its legend with the chosen value, and its values as pills or swatches.
     *
     * @param array<string,mixed> $attribute
     * @param list<array<string,mixed>> $variations
     * @param array<string,string> $chosen
     */
    private static function group(array $attribute, string $current, array $variations, array $chosen, string $scope): string
    {
        $buttons = '';
        $value   = '';
        $swatch  = array_filter(array_column($attribute['options'], 'swatch')) !== [];
        foreach ($attribute['options'] as $option) {
            $checked = $current === $option['value'];
            if ($checked) {
                $value = $option['label'];
            }
            $want             = $chosen;
            $want[$attribute['key']] = $option['value'];
            $outHere          = ! self::available($variations, $want);
            $label            = self::el('span', ['class' => 'mizzey-buy__option-label'], esc_html($option['label']));
            $note             = self::el('span', ['class' => 'mizzey-buy__option-note'], esc_html__('Sold out', 'mizzey-site'));
            $inner            = $swatch && $option['swatch'] !== ''
                ? self::el('span', ['class' => 'mizzey-buy__disc', 'style' => sprintf('--mizzey-swatch:%s', $option['swatch'])], '') . $label . $note
                : $label . $note;
            $buttons         .= self::el('button', [
                'type'              => 'button',
                'role'              => 'radio',
                'class'             => ['mizzey-buy__option', $swatch ? 'mizzey-buy__option--swatch' : '', $outHere ? 'is-out' : ''],
                'aria-checked'      => $checked ? 'true' : 'false',
                'tabindex'          => $checked || ($current === '' && $option === $attribute['options'][0]) ? '0' : '-1',
                'data-key'          => $attribute['key'],
                'data-value'        => $option['value'],
                'data-wp-on--click' => 'actions.choose',
                'data-wp-on--keydown' => 'actions.arrows',
            ], $inner);
        }
        $legend = self::el('span', ['class' => 'mizzey-buy__legend-name'], esc_html(sprintf(
            /* translators: %s: the name of a product option, for example "Flavour", followed by the chosen value. */
            __('%s:', 'mizzey-site'),
            $attribute['label']
        ))) . self::el('span', ['class' => 'mizzey-buy__legend-value', 'data-key' => $attribute['key']], esc_html($value === '' ? '' : ' ' . $value));
        $id = $scope . '-group-' . sanitize_html_class($attribute['key']);

        // Beside the label, once something is chosen and there is another to choose. Shown by the script, which clears.
        $clear = count($attribute['options']) < 2 ? '' : self::el('button', [
            'type'              => 'button',
            'class'             => 'mizzey-buy__clear',
            'data-key'          => $attribute['key'],
            /* translators: %s: the name of a product option, for example "Flavour". */
            'aria-label'        => sprintf(__('Clear %s', 'mizzey-site'), $attribute['label']),
            'hidden'            => true,
            'data-wp-on--click' => 'actions.clear',
        ], esc_html__('Clear', 'mizzey-site'));

        return self::el('div', ['class' => 'mizzey-buy__group', 'role' => 'radiogroup', 'aria-labelledby' => $id, 'data-key' => $attribute['key'], 'data-label' => $attribute['label']],
            self::el('div', ['class' => 'mizzey-buy__legend-row'], self::el('p', ['class' => 'mizzey-buy__legend', 'id' => $id], $legend) . $clear)
            // Shown in another product's place (Quick Look): "Choose a flavour first." when Add is pressed before this
            // group is chosen (filled by the script). The product page has no prompt and keeps its drawn message.
            . ('mizzey-buy' === $scope ? '' : self::el('p', ['class' => 'mizzey-buy__prompt', 'role' => 'alert', 'hidden' => true], self::icon('alert', 16) . self::el('span', ['class' => 'mizzey-buy__prompt-text'], '')))
            . self::el('div', ['class' => 'mizzey-buy__options'], $buttons)
            . self::el('input', ['type' => 'hidden', 'name' => $attribute['key'], 'value' => $current]));
    }

    /** @param list<array<string,mixed>> $variations @param array<string,string> $want */
    private static function available(array $variations, array $want): bool
    {
        foreach ($variations as $variation) {
            if ($variation['state'] === 'out') {
                continue;
            }
            $fits = true;
            foreach ($want as $key => $value) {
                $has = (string) ($variation['attrs'][$key] ?? '');
                if ($value !== '' && $has !== '' && $has !== $value) {
                    $fits = false;
                }
            }
            if ($fits) {
                return true;
            }
        }

        return false;
    }

    /**
     * The delivery box (the owner's ruling of 29 November 2026, the concept's box): the van with the fast delivery line
     * and, when the store has one, its free-delivery amount; the estimate; the line between; the returns and their page.
     *
     * @param array<string,mixed> $page specs/055's data.
     */
    private static function delivery(array $page): string
    {
        $estimate = $page['delivery'] ?? null;
        $returns  = (array) ($page['returns'] ?? []);
        $van      = function_exists('get_theme_file_uri') ? get_theme_file_uri(is_rtl() ? 'assets/images/van-rtl.webp' : 'assets/images/van.webp') : '';
        $says     = self::deliverySays();
        // What the store's own shipping settings back, and nothing more: no speed, and the whole country only when covered.
        $promise  = $says['egypt'] ? esc_html__('Delivery across Egypt.', 'mizzey-site') : esc_html__('Delivery options are shown at checkout.', 'mizzey-site');
        $from     = self::freeDeliveryFrom();
        if ($from !== null) {
            /* translators: %s: the order amount delivery is free from, with its currency. */
            $promise .= ' ' . sprintf(esc_html__('Free delivery on orders over %s', 'mizzey-site'), self::el('span', ['class' => 'mizzey-buy__free'], self::money($from)));
        }
        $when = is_array($estimate)
            ? \MizzeySite\Shipping\DeliveryDates::sentence(['min' => (int) ($estimate['min'] ?? 0), 'max' => (int) ($estimate['max'] ?? 0)])
            : ($says['estimate'] ? esc_html__('Delivery estimate shown at checkout', 'mizzey-site') : '');
        // The staff's own summary, with the days they give; none of ours: with none, the policy's page alone, or nothing.
        $summary = trim((string) ($returns['summary'] ?? ''));
        $url     = (string) ($returns['url'] ?? '') !== '' ? (string) $returns['url'] : self::refundPage();
        $link    = $url !== '' ? self::el('a', ['href' => esc_url($url)], esc_html__('Return & refund policy', 'mizzey-site')) : '';

        return self::el('div', ['class' => 'mizzey-buy__delivery'],
            self::el('p', ['class' => 'mizzey-buy__promise'], self::el('img', ['class' => 'mizzey-buy__van', 'src' => esc_url($van), 'alt' => '', 'width' => '64', 'height' => '31', 'loading' => 'lazy', 'decoding' => 'async'], '') . self::el('span', [], $promise))
            . ($when !== '' ? self::el('p', ['class' => 'mizzey-buy__when'], $when) : '')
            . ($summary === '' && $link === '' ? '' : self::el('span', ['class' => 'mizzey-buy__rule', 'aria-hidden' => 'true'], '')
            . self::el('p', ['class' => 'mizzey-buy__returns'], self::icon('returns', 20) . self::el('span', ['class' => 'mizzey-buy__policy'], ($summary !== '' ? self::el('span', ['dir' => ProductCard::direction($summary)], esc_html($summary)) : '') . $link))));
    }

    /**
     * What the shipping settings back: that the store delivers to every governorate of Egypt, and that a delivery
     * method says its estimate at the checkout in the page's language.
     *
     * @return array{egypt:bool,estimate:bool}
     */
    public static function deliverySays(): array
    {
        $says = ['egypt' => false, 'estimate' => false];
        if (! class_exists(\WC_Shipping_Zones::class)) {
            return $says;
        }
        $field  = 'mizzey_estimate_' . (is_rtl() ? 'ar' : 'en');
        $states = array_keys((array) WC()->countries->get_states('EG'));
        $uncovered   = $states;
        $rest   = false;
        foreach (array_merge(array_map('intval', array_column(\WC_Shipping_Zones::get_zones(), 'zone_id')), [0]) as $id) {
            $zone    = new \WC_Shipping_Zone($id);
            $methods = array_filter($zone->get_shipping_methods(true), static fn (\WC_Shipping_Method $m): bool => $m->id !== 'local_pickup');
            foreach ($methods as $method) {
                $says['estimate'] = $says['estimate'] || trim((string) $method->get_option($field, '')) !== '';
            }
            $places = array_map(static fn (object $l): string => "{$l->type}:{$l->code}", $zone->get_zone_locations());
            // A zone of some postcodes is part of a place, not all of it.
            if (array_filter($places, static fn (string $p): bool => str_starts_with($p, 'postcode')) !== []) {
                continue;
            }
            $whole = $places === [] || array_intersect(['country:EG', 'continent:AF'], $places) !== [];
            $here  = $whole ? $uncovered : array_filter($uncovered, static fn (string $s): bool => in_array("state:EG:{$s}", $places, true));
            // The first zone that fits an address is the one it gets, so a zone with no delivery leaves its places without.
            $uncovered  = array_diff($uncovered, $here);
            $rest  = $rest || ($here !== [] && $methods === []);
        }
        $says['egypt'] = $states !== [] && $uncovered === [] && ! $rest;

        return $says;
    }

    /** WooCommerce's own refund and returns page, in the page's language, when it is published. */
    private static function refundPage(): string
    {
        $id = function_exists('wc_get_page_id') ? wc_get_page_id('refund_returns') : 0;
        $id = $id > 0 ? (int) apply_filters('wpml_object_id', $id, 'page', true) : 0;

        return $id > 0 && get_post_status($id) === 'publish' ? (string) get_permalink($id) : '';
    }

    /**
     * The amount an order must reach for free delivery: the minimum of the store's free shipping methods, or null with
     * none. The page is one for every guest, so it holds for every address: each zone that delivers has such a minimum,
     * and the highest of them is the one said. A rule that counts items (specs/016, specs/018) has no amount.
     */
    public static function freeDeliveryFrom(): ?float
    {
        if (! class_exists(\WC_Shipping_Zones::class)) {
            return null;
        }
        $from  = 0.0;
        $zones = array_map('intval', array_column(\WC_Shipping_Zones::get_zones(), 'zone_id'));
        foreach (array_merge($zones, [0]) as $zone) {
            $methods = array_filter((new \WC_Shipping_Zone($zone))->get_shipping_methods(true), static fn (\WC_Shipping_Method $m): bool => $m->id !== 'local_pickup');
            if ($methods === []) {
                continue;
            }
            $least = null;
            foreach ($methods as $method) {
                $requires = (string) $method->get_option('requires');
                if ($method->id !== 'free_shipping' || ! in_array($requires, ['', 'min_amount', 'either'], true)) {
                    continue;
                }
                $minimum = $requires === '' ? 0.0 : (float) wc_format_decimal($method->get_option('min_amount'));
                $least   = $least === null ? $minimum : min($least, $minimum);
            }
            if ($least === null) {
                return null;
            }
            $from = max($from, $least);
        }

        return $from > 0 ? $from : null;
    }

    /** The phone's buy bar: the price and the chosen options, and the same Add to Cart. */
    private static function bar(\WC_Product $product, bool $out): string
    {
        $label = $out ? __('Out of stock', 'mizzey-site') : __('Add to cart', 'mizzey-site');

        return self::el('div', ['class' => 'mizzey-buy-bar', 'aria-hidden' => 'true', 'inert' => true],
            self::el('div', ['class' => 'mizzey-buy-bar__summary'],
                self::el('span', ['class' => 'mizzey-buy-bar__price'], '')
                . self::el('span', ['class' => 'mizzey-buy-bar__note'], '')
                . self::el('a', ['class' => 'mizzey-buy-bar__cart', 'href' => esc_url(function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/')), 'hidden' => true], esc_html__('View cart', 'mizzey-site')))
            . self::el('button', ['type' => 'button', 'class' => ['mizzey-button', 'mizzey-button--primary', 'mizzey-buy-bar__add'], 'disabled' => $out, 'data-wp-on--click' => 'actions.barAdd'],
                self::el('span', ['class' => 'mizzey-buy__label'], esc_html($label)) . self::loader() . self::el('span', ['class' => 'mizzey-buy__done'], self::icon('tick', 20, 'mizzey-buy__tick') . self::el('span', [], esc_html__('Added', 'mizzey-site')))));
    }

    /** @param list<int> $images The zoom dialog: one photo at a time, its level, its thumbnails. */
    private static function zoom(array $images): string
    {
        if ($images === []) {
            return '';
        }
        $thumbs = '';
        foreach ($images as $index => $photo) {
            $thumbs .= self::el('button', ['type' => 'button', 'class' => 'mizzey-zoom__thumb', 'data-index' => (string) $index, 'aria-current' => 'false',
                /* translators: %d: a photo's place in the product's gallery. */
                'aria-label' => sprintf(__('Photo %d', 'mizzey-site'), $index + 1), 'data-wp-on--click' => 'actions.show'],
                wp_get_attachment_image($photo, self::THUMB_SIZE, false, ['alt' => '', 'loading' => 'lazy']));
        }
        $step = static fn (string $class, string $text, string $icon, int $by): string => self::el('button', ['type' => 'button', 'class' => 'mizzey-zoom__' . $class, 'aria-label' => $text, 'data-level' => (string) $by, 'data-wp-on--click' => 'actions.level'], self::icon($icon, 22));

        return self::el('dialog', ['class' => 'mizzey-zoom', 'aria-label' => __('Product photos', 'mizzey-site'), 'data-wp-on--close' => 'actions.zoomClosed', 'data-wp-on--click' => 'actions.zoomBackdrop'],
            self::el('div', ['class' => 'mizzey-zoom__panel'],
                self::el('div', ['class' => 'mizzey-zoom__head'],
                    self::el('span', ['class' => 'mizzey-zoom__counter'], '')
                    . self::el('button', ['type' => 'button', 'class' => 'mizzey-zoom__close', 'aria-label' => __('Close photos', 'mizzey-site'), 'data-wp-on--click' => 'actions.zoomClose'], self::icon('close')))
                . self::el('div', ['class' => 'mizzey-zoom__view'],
                    self::el('img', ['class' => 'mizzey-zoom__image', 'src' => '', 'alt' => ''], '')
                    . self::el('button', ['type' => 'button', 'class' => ['mizzey-gallery__arrow', 'mizzey-gallery__arrow--prev'], 'aria-label' => __('Previous photo', 'mizzey-site'), 'data-step' => '-1', 'data-wp-on--click' => 'actions.step'], self::icon('back'))
                    . self::el('button', ['type' => 'button', 'class' => ['mizzey-gallery__arrow', 'mizzey-gallery__arrow--next'], 'aria-label' => __('Next photo', 'mizzey-site'), 'data-step' => '1', 'data-wp-on--click' => 'actions.step'], self::icon('fwd'))
                    . self::el('span', ['class' => 'mizzey-zoom__level'],
                        $step('out', __('Zoom out', 'mizzey-site'), 'minus', -30)
                        . self::el('span', ['class' => 'mizzey-zoom__value', 'aria-live' => 'polite'], '100%')
                        . $step('in', __('Zoom in', 'mizzey-site'), 'plus', 30)))
                . self::el('div', ['class' => 'mizzey-zoom__thumbs'], $thumbs)));
    }

    /** Share: Copy link and the addresses of specs/055, as a popover on a desktop and a sheet on a phone. */
    private static function share(\WC_Product $product, array $page): string
    {
        $share = (array) ($page['share'] ?? []);
        $links = (array) ($share['links'] ?? []);
        $names = ['whatsapp' => [__('WhatsApp', 'mizzey-site'), 'whatsapp'], 'facebook' => [__('Facebook', 'mizzey-site'), 'facebook'], 'x' => [__('X', 'mizzey-site'), 'x'], 'email' => [__('Email', 'mizzey-site'), 'mail']];
        $items = self::el('button', ['type' => 'button', 'class' => ['mizzey-share__item', 'mizzey-share__copy'], 'data-url' => esc_url((string) ($share['url'] ?? '')), 'data-text' => (string) ($share['text'] ?? ''), 'data-wp-on--click' => 'actions.copy'],
            self::el('span', ['class' => 'mizzey-share__icon'], self::icon('link', 20)) . self::el('span', ['class' => 'mizzey-share__copy-label'], esc_html__('Copy link', 'mizzey-site')));
        foreach ($names as $key => [$label, $icon]) {
            // ProductPage::share() builds these from fixed addresses with every part encoded, and el() escapes them:
            // esc_url() would take the new line out of WhatsApp's words.
            if (preg_match('#^(https://|mailto:)#', (string) ($links[$key] ?? ''))) {
                $items .= self::el('a', ['class' => 'mizzey-share__item', 'href' => (string) $links[$key], 'target' => $key === 'email' ? null : '_blank', 'rel' => 'noopener'],
                    self::el('span', ['class' => 'mizzey-share__icon'], self::icon($icon, 20)) . self::el('span', [], esc_html($label)));
            }
        }
        $thumb = (int) $product->get_image_id() > 0 ? wp_get_attachment_image((int) $product->get_image_id(), self::THUMB_SIZE, false, ['alt' => '', 'loading' => 'lazy', 'class' => 'mizzey-share__thumb']) : '';

        return self::el('dialog', ['class' => ['mizzey-share', 'mizzey-overlay', 'mizzey-overlay--sheet'], 'aria-labelledby' => 'mizzey-share-title-' . $product->get_id(), 'data-wp-on--close' => 'actions.shareClosed', 'data-wp-on--pointerdown' => 'mizzey/ui::actions.scrimDown', 'data-wp-on--click' => 'mizzey/ui::actions.backdrop'],
            self::el('div', ['class' => ['mizzey-share__panel', 'mizzey-overlay__panel']],
                self::el('span', ['class' => 'mizzey-share__handle', 'aria-hidden' => 'true'], '')
                . self::el('div', ['class' => 'mizzey-share__head'],
                    self::el('h2', ['class' => 'mizzey-share__title', 'id' => 'mizzey-share-title-' . $product->get_id()], esc_html__('Share', 'mizzey-site'))
                    . self::el('button', ['type' => 'button', 'class' => 'mizzey-share__close', 'aria-label' => __('Close', 'mizzey-site'), 'data-wp-on--click' => 'mizzey/ui::actions.close'], self::icon('close')))
                . self::el('p', ['class' => 'mizzey-share__product'], $thumb . self::el('span', ['dir' => ProductCard::direction($product->get_name())], esc_html($product->get_name())))
                . self::el('div', ['class' => 'mizzey-share__list'], $items)));
    }

    private static function canonical(int $productId): int
    {
        $canonical = CanonicalProduct::of($productId);

        return $canonical instanceof \WC_Product ? $canonical->get_id() : $productId;
    }

    private static bool $stated = false;

    /** What the script needs: the addresses, the nonces and every word it shows, translated. */
    private static function state(): void
    {
        if (self::$stated) {
            return;
        }
        self::$stated = true;
        wp_interactivity_state(self::STORE, self::script() + ['storeNonce' => wp_create_nonce('wc_store_api'), 'restNonce' => wp_create_nonce('wp_rest'), 'wishNonce' => WishlistRoutes::nonce()]);
        add_action('wp_footer', [self::class, 'toasts']);
    }

    /**
     * The addresses and the words, the same for every visitor of a language.
     *
     * @return array<string,mixed>
     */
    public static function script(): array
    {
        return [
            'cartApi'     => esc_url_raw(rest_url('wc/store/v1/cart/add-item')),
            // The zoom's gestures, a module of their own fetched on the first zoom, versioned by its change time.
            'zoomModule'  => esc_url_raw(add_query_arg('ver', (string) filemtime(__DIR__ . '/product/buy/zoom.js'), plugins_url('product/buy/zoom.js', __FILE__))),
            // The flight to the cart and the share popover's place, fetched on the first press.
            'motionModule' => esc_url_raw(add_query_arg('ver', (string) filemtime(__DIR__ . '/product/buy/motion.js'), plugins_url('product/buy/motion.js', __FILE__))),
            // The magnifier (its stylesheet beside it), fetched as a mouse first comes over the photo, never on a phone.
            'lensModule'  => esc_url_raw(add_query_arg('ver', (string) max((int) filemtime(__DIR__ . '/product/buy/lens.js'), (int) filemtime(__DIR__ . '/product/buy/lens.css')), plugins_url('product/buy/lens.js', __FILE__))),
            'wishlistApi' => esc_url_raw(rest_url(WishlistRoutes::NS . '/wishlist/items')),
            'words'       => [
                'in'         => __('In stock', 'mizzey-site'),
                /* translators: %s: the chosen options, for example "24 oz, Vanilla". */
                'inWhich'    => __('In stock in %s', 'mizzey-site'),
                /* translators: %s: the chosen options, for example "24 oz, Vanilla". */
                'lowWhich'   => __('Only a few left in %s', 'mizzey-site'),
                'low'        => __('Only a few left', 'mizzey-site'),
                'out'        => __('Out of stock', 'mizzey-site'),
                'unknown'    => __('Availability is being confirmed', 'mizzey-site'),
                /* translators: 1: the first chosen option, 2: the others, as in "24 oz in Chocolate". */
                'combo'      => __('%1$s in %2$s', 'mizzey-site'),
                /* translators: 1: a list of option names, 2: the last one, as in "flavour or size". */
                'or'         => __('%1$s or %2$s', 'mizzey-site'),
                /* translators: 1: the chosen options, as in "24 oz in Chocolate", 2: the option names, as in "flavour or size". */
                'soldOut'    => __('%1$s is sold out. Choose another %2$s.', 'mizzey-site'),
                /* translators: 1: the chosen options, as in "10 oz in Salted caramel", 2: the option names, as in "flavour or size". */
                'notMade'    => __('%1$s is not made. Choose another %2$s.', 'mizzey-site'),
                /* translators: %s: the name of an option not chosen yet, for example "size", in the buy bar. */
                'chooseShort' => __('Choose a %s', 'mizzey-site'),
                'unknownShort' => __('Availability being confirmed', 'mizzey-site'),
                /* translators: %s: the name of an option not chosen yet, for example "Size". */
                'choose'     => __('Choose a %s to add this to your cart.', 'mizzey-site'),
                /* translators: %s: the name of the first option not chosen yet, in lower case, for example "flavour". */
                'chooseFirst' => __('Choose a %s first.', 'mizzey-site'),
                'chooseBtn'  => __('Choose options', 'mizzey-site'),
                'add'        => __('Add to cart', 'mizzey-site'),
                'sep'        => __(', ', 'mizzey-site'),
                /* translators: 1: the photo shown, 2: the number of photos. */
                'counter'    => __('%1$d / %2$d', 'mizzey-site'),
                /* translators: %s: the option whose photos the gallery shows, after the photo's number, as in "1 / 5 · Vanilla". */
                'counterOf'  => __(' · %s', 'mizzey-site'),
                /* translators: %s: the option whose photos the gallery shows, for example "Vanilla". */
                'showing'    => __('Showing %s', 'mizzey-site'),
                /* translators: %d: a photo's place in the product's gallery. */
                'photoShown' => __('Photo %d, shown', 'mizzey-site'),
                /* translators: %d: a photo's place in the product's gallery. */
                'photo'      => __('Photo %d', 'mizzey-site'),
                'more'       => __('Show full name', 'mizzey-site'),
                'less'       => __('Show less', 'mizzey-site'),
                'wish'       => __('Add to wishlist', 'mizzey-site'),
                'wished'     => __('In your wishlist', 'mizzey-site'),
                'copied'     => __('Link copied', 'mizzey-site'),
                'copy'       => __('Copy link', 'mizzey-site'),
                'uncopied'   => __('Link not copied', 'mizzey-site'),
                'failed'     => __('This could not be added. Please try again.', 'mizzey-site'),
                'wishFailed' => __('Your wishlist could not be changed. Please try again.', 'mizzey-site'),
            ],
        ];
    }

    /** Where the page's notices appear, and the three it clones: added to the cart, removed from the wishlist, an error. */
    public static function toasts(): void
    {
        $region = self::el('div', ['class' => 'mizzey-buy-toasts', 'aria-live' => 'polite']);
        if (! function_exists('MizzeySite\Theme\Components\notice')) {
            echo $region; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by el().
            return;
        }
        $added   = \MizzeySite\Theme\Components\notice(['type' => 'cart', 'text' => __('Added to your cart', 'mizzey-site'), 'action' => ['label' => __('View cart', 'mizzey-site'), 'url' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/')], 'life' => true]);
        $removed = \MizzeySite\Theme\Components\notice(['type' => 'info', 'text' => __('Removed from your wishlist', 'mizzey-site'), 'action' => ['label' => __('Undo', 'mizzey-site'), 'url' => '#undo'], 'life' => true]);
        $error   = \MizzeySite\Theme\Components\notice(['type' => 'error', 'text' => __('This could not be added. Please try again.', 'mizzey-site'), 'life' => true]);
        $strip   = static fn (string $html): string => (string) preg_replace('/\sdata-wp-interactive="[^"]*"/', '', $html, 1);
        echo $region // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by el() and notice().
            . self::el('template', ['id' => 'mizzey-buy-toast-added'], $strip($added))
            . self::el('template', ['id' => 'mizzey-buy-toast-removed'], $strip($removed))
            . self::el('template', ['id' => 'mizzey-buy-toast-error'], $strip($error));
    }
}
