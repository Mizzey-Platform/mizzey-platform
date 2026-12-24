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
 * own line, and the text between two of them holds no space. So a line that ends without a mark gets a full stop. A
 * line ends where a block opens or closes and at a blank line (the editor's paragraph); a line break or a table cell
 * inside one becomes a space.
 *
 * Register ids: NFR-03, MKT-05, MKT-06, MKT-16. See specs/038-seo-controls FR-009.
 */
final class PlainText
{
    private const LINE_ENDS = '#</?(?:address|article|aside|blockquote|dd|details|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|main|ol|p|pre|section|summary|table|tbody|tfoot|thead|tr|ul)\b[^>]*>|\R\s*\R#i';

    public static function register(): void
    {
        add_filter('woocommerce_structured_data_product', [self::class, 'structured'], 10, 2);
    }

    public static function of(string $html): string
    {
        $html  = strip_shortcodes((string) wp_check_invalid_utf8($html, true));
        $html  = (string) preg_replace(['#<!--.*?-->#s', '@<(script|style)\b.*?</\1>@si', '#<br\s*/?>|</t[dh]\s*>#i'], ['', '', ' '], $html);
        $lines = preg_split(self::LINE_ENDS, $html) ?: [];
        $said  = '';
        foreach ($lines as $line) {
            $line = trim((string) preg_replace('/(?:\s|\x{00A0}|&nbsp;)+/u', ' ', wp_strip_all_tags($line, true)));
            if ($line === '') {
                continue;
            }
            $said .= ($said === '' ? '' : (self::ended($said) ? ' ' : '. ')) . $line;
        }

        return $said;
    }

    /** Whether a line ends with a mark of its own, also one inside a closing quote or bracket. */
    private static function ended(string $line): bool
    {
        $end = html_entity_decode(mb_substr($line, -24), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/[.,:;!?\x{060C}\x{061B}\x{061F}\x{2026}]["\x27)\]\x{00BB}\x{2019}\x{201D}]*$/u', $end) === 1;
    }

    /** The description a product is told by: its short one, or its long one. */
    public static function ofProduct(\WC_Product $product): string
    {
        return self::of((string) ($product->get_short_description() ?: $product->get_description()));
    }

    /**
     * WooCommerce runs the text's shortcodes for its structured data, so what they print stays in it.
     *
     * @param mixed $markup
     * @param mixed $product
     * @return mixed
     */
    public static function structured($markup, $product)
    {
        if (is_array($markup) && $product instanceof \WC_Product && ($markup['description'] ?? '') !== '') {
            $text = self::of(do_shortcode((string) ($product->get_short_description() ?: $product->get_description())));
            $markup['description'] = $text !== '' ? $text : $markup['description'];
        }

        return $markup;
    }
}
