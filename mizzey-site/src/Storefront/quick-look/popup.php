<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The centred popup, the look the store may choose instead of the side panel (the owner's ruling of 21 Dec 2026): the
 * window of spec 066 slice 11 as it was, C1-Category-Desktop's, 920 wide, the photos, the brand, the name, the rating,
 * the price, the stock, three key features, the options, the quantity, Add to cart, the heart and the way to the
 * product's page. From 1024 wide, by a mouse or the keyboard; never by touch (popup-open.js). Used by ProductQuickLook.
 */
trait QuickLookPopup
{
    /** How many of the key features it shows. */
    private static int $features = 3;

    /**
     * What the popup's scripts need before any product, besides the addresses.
     *
     * @return array<string,mixed>
     */
    private static function popupData(): array
    {
        return [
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

    /** One product in the popup: the product page's own parts, in the order the window draws them. */
    private static function popupHtml(\WC_Product $product): string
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
        foreach (array_slice($lines, 0, self::$features) as $line) {
            $items .= self::el('li', [], self::el('span', ['class' => 'mizzey-look__dot', 'aria-hidden' => 'true']) . self::el('span', ['class' => 'mizzey-look__feature', 'dir' => ProductCard::direction($line)], esc_html($line)));
        }

        return $items === '' ? '' : self::el('ul', ['class' => 'mizzey-look__features', 'aria-label' => __('Key features', 'mizzey-site')], $items);
    }
}
