<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Collections;

/**
 * Each category's, brand's and collection's page content (SSC-04, SSC-05, SSC-06): its description, its image and its
 * banner, set on its own admin screen.
 *
 * WooCommerce gives a category a description and an image, and a brand the same; a collection has its description. This
 * adds the banner the listing page opens with (an image from the media library, with its alternative text, and an
 * optional link), for all three, and an image for a collection. The description is the term's own, so it is written in
 * each language on the term's translation (SSC-12); the banner and image are set on the main-language term and shared,
 * unless the Arabic term sets its own. `GET mizzey/v1/term-content?taxonomy=&id=` reads them in the request's
 * language, for the designed listing page (PRE-03b).
 *
 * The pictures are chosen in WordPress's media library. A value that is not a picture there, or an empty one, keeps the
 * saved picture and says so; only Remove takes it away. A picture's alternative text is written beside it on the term of
 * each language, so a picture both share is described in both; left empty, it is the media library's own in the request's
 * language (TermPages::alt).
 *
 * A category also has a menu picture (specs/067): a wide picture for the menu's picture boxes, chosen with the same
 * picker and saved by the same rules, kept on the category in the main language like its picture (CategoryImage).
 *
 * Register ids: SSC-04, SSC-05, SSC-06, SSC-12, NAV-07. See specs/060-store-content and specs/067-menu-pictures.
 */
final class TermContent
{
    public const BANNER      = 'mizzey_banner_id';
    public const BANNER_LINK = 'mizzey_banner_link';
    public const IMAGE       = 'thumbnail_id';
    /** A category's menu picture (specs/067), kept on the main-language category. */
    public const MENU_IMAGE  = CategoryImage::MENU;
    /** Each picture's alternative text in the term's own language, before the media library's. */
    public const BANNER_ALT  = 'mizzey_banner_alt';
    public const IMAGE_ALT   = 'mizzey_image_alt';
    public const TAXONOMIES  = ['product_cat', 'product_brand', Collections::TAXONOMY];
    private const NONCE      = 'mizzey_term_content';

    public static function register(): void
    {
        foreach (self::TAXONOMIES as $taxonomy) {
            add_action("{$taxonomy}_add_form_fields", [self::class, 'addFields']);
            add_action("{$taxonomy}_edit_form_fields", [self::class, 'editFields'], 20);
            add_action("created_{$taxonomy}", [self::class, 'save']);
            add_action("edited_{$taxonomy}", [self::class, 'save']);
        }
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('admin_notices', [self::class, 'notices']);
    }

    /** @param mixed $taxonomy */
    public static function addFields($taxonomy = ''): void
    {
        if (! TermAccess::open('add')) {
            return;
        }
        wp_nonce_field(self::NONCE, 'mizzey_term_content_nonce');
        echo '<div class="form-field">' . self::picture('mizzey_banner', __('Banner picture', 'mizzey-site'), 0) . self::altField(self::BANNER_ALT, __('Banner picture, alternative text', 'mizzey-site'), '') . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
        echo '<div class="form-field"><label for="mizzey_banner_link">' . esc_html__('Banner link (optional)', 'mizzey-site') . '</label><input type="url" name="mizzey_banner_link" id="mizzey_banner_link" value=""></div>';
        echo '<div class="form-field">' . ($taxonomy === Collections::TAXONOMY ? self::picture('mizzey_term_image', __('Collection picture', 'mizzey-site'), 0) : '') . self::altField(self::IMAGE_ALT, self::imageAltLabel((string) $taxonomy), '') . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
        if ($taxonomy === 'product_cat') {
            echo '<div class="form-field">' . self::picture('mizzey_menu_image', __('Menu picture', 'mizzey-site'), 0) . '<p>' . esc_html(self::menuHelp()) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
        }
    }

    /** @param mixed $term */
    public static function editFields($term): void
    {
        if (! $term instanceof \WP_Term || ! TermAccess::open('edit')) {
            return;
        }
        echo '<tr class="form-field"><th scope="row">' . esc_html__('Banner', 'mizzey-site') . '</th><td>';
        wp_nonce_field(self::NONCE, 'mizzey_term_content_nonce');
        echo self::picture('mizzey_banner', __('Banner picture', 'mizzey-site'), (int) get_term_meta($term->term_id, self::BANNER, true)) . self::altField(self::BANNER_ALT, __('Banner picture, alternative text', 'mizzey-site'), (string) get_term_meta($term->term_id, self::BANNER_ALT, true)); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
        printf('<p><label for="mizzey_banner_link">%s</label><br><input type="url" name="mizzey_banner_link" id="mizzey_banner_link" value="%s"></p>', esc_html__('Banner link (optional)', 'mizzey-site'), esc_attr((string) get_term_meta($term->term_id, self::BANNER_LINK, true)));
        if ($term->taxonomy === Collections::TAXONOMY) {
            echo self::picture('mizzey_term_image', __('Collection picture', 'mizzey-site'), (int) get_term_meta($term->term_id, self::IMAGE, true)); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
        }
        echo self::altField(self::IMAGE_ALT, self::imageAltLabel($term->taxonomy), (string) get_term_meta($term->term_id, self::IMAGE_ALT, true)); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
        echo '<p class="description">' . esc_html__('A picture set on the English term shows in both languages; a picture set on the Arabic term shows on the Arabic page only. Write each alternative text in the language of this term: it is what a person who cannot see the picture is told. Left empty, the one in the media library is used.', 'mizzey-site') . '</p></td></tr>';
        if ($term->taxonomy === 'product_cat') {
            echo '<tr class="form-field"><th scope="row">' . esc_html__('Menu picture', 'mizzey-site') . '</th><td>'
                . self::picture('mizzey_menu_image', __('Menu picture', 'mizzey-site'), (int) get_term_meta(CategoryImage::original((int) $term->term_id), self::MENU_IMAGE, true)) // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped.
                . '<p class="description">' . esc_html(self::menuHelp()) . '</p></td></tr>';
        }
    }

    /** Where the menu picture shows and the shape it is made for (specs/067). */
    private static function menuHelp(): string
    {
        return __('For a top category, or one with sub-categories. Shows in the menu: the category panel on a computer and the banner on a phone. Make it 3 to 2 (for example 1536 x 1024) with what matters in the middle third of its height: the wide boxes keep that band, the computer panel keeps the middle. Left empty, the category picture shows there. It applies to both languages.', 'mizzey-site');
    }

    private static function imageAltLabel(string $taxonomy): string
    {
        return match ($taxonomy) {
            Collections::TAXONOMY => __('Collection picture, alternative text', 'mizzey-site'),
            'product_brand'       => __('Logo, alternative text', 'mizzey-site'),
            default               => __('Category picture, alternative text', 'mizzey-site'),
        };
    }

    /** A picture's alternative text, in the language of the term. */
    private static function altField(string $field, string $label, string $value): string
    {
        return sprintf('<p><label for="%1$s">%2$s</label><br><input type="text" name="%1$s" id="%1$s" value="%3$s"></p>', esc_attr($field), esc_html($label), esc_attr($value));
    }

    /** One picture field: the media library's button, the preview, Remove; without JavaScript, a text field. */
    private static function picture(string $field, string $label, int $id): string
    {
        $image = $id > 0 ? wp_get_attachment_image($id, 'medium', false, ['style' => 'max-width:240px;height:auto', 'alt' => '']) : '';
        $set   = $id > 0 ? (string) $id : '';

        return sprintf(
            '<div class="mizzey-picture" role="group" aria-label="%1$s" data-title="%1$s"><p><strong>%2$s</strong></p>'
            . '<div class="mizzey-picture__preview">%3$s</div>'
            . '<p class="hide-if-no-js"><button type="button" class="button mizzey-picture__choose" data-choose="%4$s" data-replace="%5$s">%6$s</button>'
            . '<button type="button" class="button-link button-link-delete mizzey-picture__remove"%7$s>%8$s</button></p>'
            . '<p class="hide-if-js"><label for="%9$s">%10$s</label><input type="text" class="mizzey-picture__value" name="%9$s" id="%9$s" value="%11$s"></p>'
            . '<p class="hide-if-js"><label><input type="checkbox" class="mizzey-picture__gone" name="%9$s_remove" value="1"> %8$s</label></p></div>',
            esc_attr($label),
            esc_html($label),
            $image,
            esc_attr__('Choose a picture', 'mizzey-site'),
            esc_attr__('Replace the picture', 'mizzey-site'),
            $id > 0 ? esc_html__('Replace the picture', 'mizzey-site') : esc_html__('Choose a picture', 'mizzey-site'),
            $id > 0 ? '' : ' hidden',
            esc_html__('Remove the picture', 'mizzey-site'),
            esc_attr($field),
            esc_html__('Address or id of the picture in the media library', 'mizzey-site'),
            esc_attr($set),
        );
    }

    /** The media library and the picture fields' script, on the screens that have them. */
    public static function assets(): void
    {
        $screen = get_current_screen();
        if (! $screen instanceof \WP_Screen || ! in_array($screen->base, ['edit-tags', 'term'], true) || ! in_array($screen->taxonomy, self::TAXONOMIES, true) || ! current_user_can(TermAccess::CAP)) {
            return;
        }
        wp_enqueue_media();
        $file = dirname(__DIR__, 2) . '/assets/admin-term-picture.js';
        wp_enqueue_script('mizzey-term-picture', plugins_url('assets/admin-term-picture.js', dirname(__DIR__, 2) . '/mizzey-site.php'), ['jquery', 'media-editor'], is_file($file) ? (string) filemtime($file) : false, true);
    }

    /** What the last save kept and why, once, to the person who saved. */
    public static function notices(): void
    {
        foreach (self::takeNotices() as $line) {
            printf('<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html($line));
        }
    }

    /** @param list<string> $lines What a save of the term's form has to say, beside what it already has. */
    public static function say(array $lines): void
    {
        if ($lines !== []) {
            $key = 'mizzey_term_notice_' . get_current_user_id();
            set_transient($key, array_values(array_unique([...(array) (get_transient($key) ?: []), ...$lines])), HOUR_IN_SECONDS);
        }
    }

    /** @return list<string> What the last save kept, no longer waiting to be said. */
    public static function takeNotices(): array
    {
        $key   = 'mizzey_term_notice_' . get_current_user_id();
        $lines = get_transient($key);
        if (! is_array($lines) || $lines === []) {
            return [];
        }
        delete_transient($key);

        return array_values(array_map('strval', $lines));
    }

    /** An attachment from an id or a media library address; 0 when it is neither. */
    public static function attachment(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $id = ctype_digit($value) ? (int) $value : (int) attachment_url_to_postid(esc_url_raw($value));

        return $id > 0 && wp_attachment_is_image($id) ? $id : 0;
    }

    public static function save(int $termId): void
    {
        $nonce = isset($_POST['mizzey_term_content_nonce']) ? sanitize_text_field(wp_unslash($_POST['mizzey_term_content_nonce'])) : '';
        if ($nonce === '' || wp_verify_nonce($nonce, self::NONCE) === false || ! current_user_can(TermAccess::CAP)) {
            return;
        }
        // Another term saved along the way (its translation, by WPML) is not the one the form is about.
        if (isset($_POST['tag_ID']) && (int) $_POST['tag_ID'] !== $termId) {
            return;
        }
        $fields = [self::BANNER => 'mizzey_banner', self::IMAGE => 'mizzey_term_image'];
        $term   = get_term($termId);
        if ($term instanceof \WP_Term && $term->taxonomy === 'product_cat') {
            $fields[self::MENU_IMAGE] = 'mizzey_menu_image';
        }
        $kept = [];
        foreach ($fields as $meta => $field) {
            if (! isset($_POST[$field])) {
                continue;
            }
            // The menu picture is kept on the category in the main language, so both languages show it (FR-002).
            $target = $meta === self::MENU_IMAGE ? CategoryImage::original($termId) : $termId;
            // The add form makes a new term: a translation it makes never changes the category it translates (the
            // form's reset ticks Remove after each add), and a new term has nothing to remove.
            if ($meta === self::MENU_IMAGE && ! isset($_POST['tag_ID']) && ($target !== $termId || ! empty($_POST[$field . '_remove']))) {
                continue;
            }
            $value  = trim(sanitize_text_field(wp_unslash($_POST[$field])));
            $has    = (int) get_term_meta($target, $meta, true) > 0;
            if ($value === '' && ! empty($_POST[$field . '_remove'])) {
                delete_term_meta($target, $meta);
                continue;
            }
            $id = self::attachment($value);
            if ($id > 0) {
                update_term_meta($target, $meta, $id);
                continue;
            }
            $name = match ($meta) {
                self::BANNER     => __('Banner picture', 'mizzey-site'),
                self::MENU_IMAGE => __('Menu picture', 'mizzey-site'),
                default          => __('Collection picture', 'mizzey-site'),
            };
            if ($value !== '') {
                /* translators: 1: which picture, 2: what was typed. */
                $kept[] = $has ? sprintf(__('%1$s: "%2$s" is not a picture in the media library, so the saved picture is kept.', 'mizzey-site'), $name, $value)
                    /* translators: 1: which picture, 2: what was typed. */
                    : sprintf(__('%1$s: "%2$s" is not a picture in the media library, so no picture was set.', 'mizzey-site'), $name, $value);
            } elseif ($has) {
                /* translators: %s: which picture. */
                $kept[] = sprintf(__('%s: the field was empty, so the saved picture is kept. Use Remove the picture to take it away.', 'mizzey-site'), $name);
            }
        }
        self::say($kept);
        foreach ([self::BANNER_ALT, self::IMAGE_ALT] as $meta) {
            if (isset($_POST[$meta])) {
                $text = sanitize_text_field(wp_unslash($_POST[$meta]));
                $text !== '' ? update_term_meta($termId, $meta, $text) : delete_term_meta($termId, $meta);
            }
        }
        if (isset($_POST['mizzey_banner_link'])) {
            $link = esc_url_raw(trim(wp_unslash((string) $_POST['mizzey_banner_link']))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            $link !== '' ? update_term_meta($termId, self::BANNER_LINK, $link) : delete_term_meta($termId, self::BANNER_LINK);
        }
    }

    /** A term's own value, or its main-language term's. */
    private static function meta(\WP_Term $term, string $key): string
    {
        $own = (string) get_term_meta($term->term_id, $key, true);
        if ($own !== '') {
            return $own;
        }
        $default  = (string) apply_filters('wpml_default_language', null);
        $original = $default !== '' ? (int) apply_filters('wpml_object_id', $term->term_id, $term->taxonomy, true, $default) : 0;

        return $original > 0 && $original !== (int) $term->term_id ? (string) get_term_meta($original, $key, true) : '';
    }

    /** @return array<string,mixed>|null */
    public static function content(\WP_Term $term): ?array
    {
        if (! in_array($term->taxonomy, self::TAXONOMIES, true)) {
            return null;
        }
        $banner = (int) self::meta($term, self::BANNER);
        $image  = (int) self::meta($term, self::IMAGE);
        $url    = get_term_link($term);

        return [
            'name'        => html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'url'         => is_wp_error($url) ? '' : (string) $url,
            'description' => (string) $term->description,
            'image'       => $image > 0 ? (string) wp_get_attachment_image_url($image, 'woocommerce_thumbnail') : '',
            'image_id'    => $image > 0 && wp_attachment_is_image($image) ? $image : 0,
            'banner'      => $banner > 0 ? [
                'id'   => $banner,
                'url'  => (string) wp_get_attachment_image_url($banner, 'full'),
                'alt'  => TermPages::alt($banner, '', $term, self::BANNER_ALT),
                'link' => self::meta($term, self::BANNER_LINK),
            ] : null,
        ];
    }

    public static function routes(): void
    {
        register_rest_route('mizzey/v1', '/term-content', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'args'                => ['taxonomy' => ['required' => true, 'type' => 'string', 'enum' => self::TAXONOMIES], 'id' => ['required' => true, 'type' => 'integer']],
            'callback'            => static function (\WP_REST_Request $request) {
                $taxonomy = (string) $request->get_param('taxonomy');
                $id       = (int) apply_filters('wpml_object_id', (int) $request->get_param('id'), $taxonomy, true);
                $term     = get_term($id, $taxonomy);
                $content  = $term instanceof \WP_Term ? self::content($term) : null;

                return $content === null ? new \WP_Error('mizzey_no_term', __('No such category, brand or collection.', 'mizzey-site'), ['status' => 404]) : new \WP_REST_Response($content);
            },
        ]);
    }
}
