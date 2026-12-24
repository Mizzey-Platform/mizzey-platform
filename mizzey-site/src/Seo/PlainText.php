<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Seo;

defined('ABSPATH') || exit;

/**
 * Written content as one plain sentence line, for the places that take no markup: the search description, the sharing
 * tags, the product's structured data and the product feeds (specs/038 FR-009).
 *
 * Taking the tags away alone joins the lines of a list ("60 capsulesRelaxation support"): a page draws each on its
 * own line, and the text between two of them holds no space. So a line that ends without a mark gets a full stop,
 * and a line break inside one becomes a space.
 */
final class PlainText
{
    private const LINE_ENDS = '#</(?:p|div|li|h[1-6]|tr|dt|dd|blockquote|figcaption)\s*>#i';

    public static function register(): void
    {
        add_filter('woocommerce_structured_data_product', [self::class, 'structured'], 10, 2);
    }

    public static function of(string $html): string
    {
        $html  = (string) preg_replace(['@<(script|style)\b.*?</\1>@si', '#<br\s*/?>#i'], ['', ' '], strip_shortcodes($html));
        $lines = preg_split(self::LINE_ENDS, $html) ?: [];
        $said  = '';
        foreach ($lines as $line) {
            $line = trim((string) preg_replace('/(?:\s|\x{00A0}|&nbsp;)+/u', ' ', wp_strip_all_tags($line, true)));
            if ($line === '') {
                continue;
            }
            if ($said !== '') {
                $said .= preg_match('/[.,:;!?\x{060C}\x{061B}\x{061F}\x{2026}]$/u', $said) ? ' ' : '. ';
            }
            $said .= $line;
        }

        return $said;
    }

    /** The description a product is told by: its short one, or its long one. */
    public static function ofProduct(\WC_Product $product): string
    {
        return self::of((string) ($product->get_short_description() ?: $product->get_description()));
    }

    /**
     * @param mixed $markup
     * @param mixed $product
     * @return mixed
     */
    public static function structured($markup, $product)
    {
        if (is_array($markup) && $product instanceof \WC_Product && ($markup['description'] ?? '') !== '') {
            $markup['description'] = self::ofProduct($product);
        }

        return $markup;
    }
}
