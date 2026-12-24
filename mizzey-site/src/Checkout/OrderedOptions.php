<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

defined('ABSPATH') || exit;

/**
 * The options of an ordered line in the words of its product's other language record, for the link to that record
 * (specs/086 FR-002). A variation fixes some of its options and may leave some open ("any size"): the record of the
 * page's language already says the fixed ones in its own words, and an open one is known from the order alone.
 */
final class OrderedOptions
{
    /**
     * By attribute key, as WooCommerce's variation permalink takes them. An open option whose words in the page's
     * language are not known is left out, so the shopper chooses it there.
     *
     * @param \WC_Product_Variation $variation The ordered variation's record in the page's language.
     * @return array<string,string>
     */
    public static function shown(\WC_Order_Item_Product $line, \WC_Product_Variation $variation, \WC_Product $product): array
    {
        $options = array_map('strval', $variation->get_variation_attributes());
        foreach ($options as $key => $value) {
            if ('' === $value) {
                $name = substr((string) $key, strlen('attribute_'));
                $chosen = (string) $line->get_meta($name);
                // The line has the encoded name of an attribute named in Arabic; WordPress has its taxonomy decoded.
                $taxonomy = urldecode($name);
                $options[$key] = '' === $chosen ? '' : (taxonomy_exists($taxonomy) ? self::term($taxonomy, $chosen) : self::own($name, $chosen, $line, $product));
            }
        }

        return array_filter($options, static fn (string $value): bool => '' !== $value);
    }

    /** A shared option: its term's translation. */
    private static function term(string $taxonomy, string $slug): string
    {
        global $wpdb;
        // Asked of the tables, as CartLines does: WordPress's own lookup answers in the page's language only.
        $id = (int) $wpdb->get_var($wpdb->prepare("SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s AND t.slug = %s", $taxonomy, $slug)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $local = $id > 0 ? (int) apply_filters('wpml_object_id', $id, $taxonomy, false) : 0;
        $term = $local > 0 ? get_term($local, $taxonomy) : null;

        return $term instanceof \WP_Term ? $term->slug : '';
    }

    /** A product's own option: the same place in the other record's list, while the two lists are as long. */
    private static function own(string $name, string $value, \WC_Order_Item_Product $line, \WC_Product $product): string
    {
        $list = static function ($record) use ($name): array {
            $attribute = $record instanceof \WC_Product ? ($record->get_attributes()[$name] ?? null) : null;

            return $attribute instanceof \WC_Product_Attribute ? array_values(array_map('strval', $attribute->get_options())) : [];
        };
        [$ordered, $shown] = [$list(wc_get_product((int) $line->get_product_id())), $list($product)];
        $at = array_search($value, $ordered, true);

        return false !== $at && count($ordered) === count($shown) ? $shown[$at] : '';
    }
}
