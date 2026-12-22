<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

use MizzeySite\Performance\PageCachePurge;

defined('ABSPATH') || exit;

/**
 * A hero's, an offer's, a promotional strip's and a brand's picture stands beside its words, so in Arabic, where the
 * words change sides, the picture turns with them (the stylesheets' part). A picture with writing or a logo in it would
 * then read backwards: staff tick it once, on the picture, and it is shown as it is everywhere.
 *
 * Register ids: SSC-09, SSC-05, SSC-12. See specs/066-stage-2-shop-front, slice 7.
 */
final class PictureTurn
{
    public const META = '_mizzey_as_is';
    /** On the printed picture; the stylesheets turn only a picture without it. */
    public const KEPT = 'mizzey-as-is';

    public static function register(): void
    {
        add_filter('attachment_fields_to_edit', [self::class, 'field'], 20, 2);
        add_filter('attachment_fields_to_save', [self::class, 'save'], 10, 2);
        add_filter('wp_get_attachment_image_attributes', [self::class, 'mark'], 10, 3);
        add_filter('rest_prepare_attachment', [self::class, 'inEditor'], 10, 2);
        // A picture copied to the other language keeps its tick, whichever of the two WPML takes as the original later.
        add_filter('wpml_media_meta_data_duplicate', static fn ($keys): array => array_merge((array) $keys, [self::META]));
    }

    /**
     * @param mixed $fields
     * @param mixed $post
     * @return mixed
     */
    public static function field($fields, $post)
    {
        if (! is_array($fields) || ! $post instanceof \WP_Post || ! wp_attachment_is_image($post)) {
            return $fields;
        }
        $name = sprintf('attachments[%d][mizzey_as_is]', $post->ID);
        $box  = sprintf('attachments-%d-mizzey_as_is', $post->ID); // what WordPress's own label is for
        $fields['mizzey_as_is'] = [
            'label' => __('Has writing', 'mizzey-site'),
            'input' => 'html',
            'html'  => sprintf(
                '<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" id="%4$s" name="%1$s" value="1"%2$s> %3$s</label>',
                esc_attr($name),
                checked(self::kept($post->ID), true, false),
                esc_html__('This picture has words or a logo in it', 'mizzey-site'),
                esc_attr($box)
            ),
            'helps' => esc_html__('Banner pictures turn round on the Arabic pages. Tick this so the words in the picture never read backwards.', 'mizzey-site'),
        ];

        return $fields;
    }

    /**
     * WordPress has checked the nonce and that the person may edit the picture sent; the tick is kept on its original.
     *
     * @param mixed $post
     * @param mixed $sent
     * @return mixed
     */
    public static function save($post, $sent)
    {
        if (! is_array($post) || ! is_array($sent) || ! isset($sent['mizzey_as_is'])) {
            return $post;
        }
        $id = self::original((int) ($post['ID'] ?? 0));
        if ($id <= 0 || ! current_user_can('edit_post', $id) || self::kept($id) === ('1' === $sent['mizzey_as_is'])) {
            return $post;
        }
        '1' === $sent['mizzey_as_is'] ? update_post_meta($id, self::META, '1') : delete_post_meta($id, self::META);
        PageCachePurge::purge();

        return $post;
    }

    /**
     * @param mixed $attributes
     * @param mixed $picture
     * @param mixed $size
     * @return mixed
     */
    public static function mark($attributes, $picture, $size)
    {
        // The pictures that turn are printed at 'full', as the home's brand logos are; a product's photo never is, and
        // is not looked up.
        if (is_array($attributes) && $picture instanceof \WP_Post && 'full' === $size && ! is_admin() && self::kept($picture->ID)) {
            $attributes['class'] = trim(($attributes['class'] ?? '') . ' ' . self::KEPT);
        }

        return $attributes;
    }

    /**
     * The tick beside the picture's address, for the editor's own drawing of a banner.
     *
     * @param mixed $answer
     * @param mixed $picture
     * @return mixed
     */
    public static function inEditor($answer, $picture)
    {
        if ($answer instanceof \WP_REST_Response && $picture instanceof \WP_Post && is_array($answer->get_data())) {
            $answer->set_data($answer->get_data() + ['mizzey_as_is' => self::kept($picture->ID)]);
        }

        return $answer;
    }

    public static function kept(int $id): bool
    {
        return '1' === get_post_meta(self::original($id), self::META, true);
    }

    /** One tick for a picture and its copy in the other language. */
    private static function original(int $id): int
    {
        $first = (int) apply_filters('wpml_object_id', $id, 'attachment', true, (string) apply_filters('wpml_default_language', ''));

        return $first > 0 ? $first : $id;
    }
}
