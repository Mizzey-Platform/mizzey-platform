<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\I18n;

use MizzeySite\Blocks\SectionLibrary;

defined('ABSPATH') || exit;

/**
 * A page built from the library's sections is written in WordPress's editor, in each language (G11, SSC-12): editing
 * one language never overwrites the other.
 *
 * WPML's translation editor rebuilds the translated page from the main language's page and the words of its own form.
 * On a page whose Arabic was written in the editor, that form opens with the English words, so one save put English
 * on the whole Arabic page. So, for pages holding sections (and the front page), and for nothing else:
 *
 * - WPML's own list of pages its editor does not take holds them: the pencil opens WordPress's editor in either
 *   language, and WPML's dashboard says why it cannot send them.
 * - A translation job that is open all the same, or runs on its own, never replaces the sections of a page that has
 *   them; staff are told. A page that has no translation yet may still be made by WPML.
 * - A copy WPML keeps in step with its original becomes a page of its own when staff edit it.
 *
 * The words of each section (`words()`) are the ones `wpml-config.xml` declares and LanguagesCheck compares.
 *
 * Register ids: SSC-12 (G11). See specs/066-stage-2-shop-front.
 */
final class SectionPages
{
    private const NOTICE = 'mizzey_sections_kept_';

    /** The page whose sections are kept while WPML rebuilds it; 0 otherwise. */
    private static int $held = 0;

    public static function register(): void
    {
        add_filter('wpml_tm_editor_exclude_posts', [self::class, 'exclude'], 10, 2);
        add_filter('wpml_pre_save_pro_translation', [self::class, 'keepOnJob'], 20, 1);
        add_action('wpml_pb_finished_adding_string_translations', [self::class, 'hold'], PHP_INT_MIN, 1);
        add_action('wpml_pb_finished_adding_string_translations', [self::class, 'release'], PHP_INT_MAX, 0);
        add_filter('wp_insert_post_data', [self::class, 'keepOnRebuild'], 99, 2);
        add_action('rest_after_insert_page', [self::class, 'independent'], 10, 3);
        add_action('admin_notices', [self::class, 'notice']);
    }

    /**
     * Every word, link and alternative text of each section, by its path in the block's attributes ("*" is each entry
     * of a list), with the name staff know it by.
     *
     * @return array<string,array<string,string>>
     */
    public static function words(): array
    {
        $label   = __('label', 'mizzey-site');
        $heading = __('heading', 'mizzey-site');
        $title   = __('title', 'mizzey-site');
        $line    = __('line', 'mizzey-site');
        $button  = __('button words', 'mizzey-site');
        $address = __('button address', 'mizzey-site');
        $alt     = __('picture description', 'mizzey-site');
        $link    = __('link address', 'mizzey-site');
        $words   = __('link words', 'mizzey-site');
        $text    = __('text', 'mizzey-site');

        return [
            'mizzey/hero'                 => ['label' => $label, 'slides.*.title' => $title, 'slides.*.line' => $line, 'slides.*.ctaLabel' => $button, 'slides.*.ctaUrl' => $address, 'slides.*.imageAlt' => $alt],
            'mizzey/trust-signals'        => ['label' => $label, 'items.*.title' => $title, 'items.*.line' => $line, 'items.*.url' => $link],
            'mizzey/category-shortcuts'   => ['heading' => $heading, 'allLabel' => $words, 'allUrl' => $link],
            'mizzey/products'             => ['heading' => $heading, 'link' => $link],
            'mizzey/featured-collections' => ['heading' => $heading],
            'mizzey/deals'                => ['heading' => $heading, 'line' => $line, 'link' => $link],
            'mizzey/offer-banner'         => ['imageAlt' => $alt, 'tag' => __('tag', 'mizzey-site'), 'heading' => $heading, 'text' => $text, 'ctaLabel' => $button, 'ctaUrl' => $address],
            'mizzey/brand-highlights'     => ['heading' => $heading, 'allLabel' => $words, 'allUrl' => $link],
            'mizzey/signup'               => ['heading' => $heading, 'text' => $text, 'ctaLabel' => $button],
        ];
    }

    public static function hasSections(string $content): bool
    {
        foreach (SectionLibrary::names() as $name) {
            if (has_block($name, $content)) {
                return true;
            }
        }

        return false;
    }

    /** Whether a page, or its record in another language, is the front page or is built from sections. */
    public static function covers(int $postId): bool
    {
        $post = get_post($postId);
        if (! $post instanceof \WP_Post || $post->post_type !== 'page') {
            return false;
        }
        if (self::hasSections($post->post_content) || SectionLibrary::isFrontPage($postId)) {
            return true;
        }
        $group = apply_filters('wpml_element_trid', null, $postId, 'post_page');
        foreach ($group ? (array) apply_filters('wpml_get_element_translations', null, $group, 'post_page') : [] as $record) {
            $other = get_post((int) ($record->element_id ?? 0));
            if ($other instanceof \WP_Post && self::hasSections($other->post_content)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The pages WPML's translation editor does not take, with the reason WPML shows.
     *
     * @param mixed $posts Post id to reason.
     * @param mixed $asked The posts WPML asks about.
     * @return mixed
     */
    public static function exclude($posts, $asked = [])
    {
        if (! is_array($posts)) {
            return $posts;
        }
        foreach (array_filter(array_map('intval', (array) $asked), [self::class, 'covers']) as $id) {
            $posts[$id] = __('This page is built from sections. Open each language in the page editor.', 'mizzey-site');
        }

        return $posts;
    }

    /**
     * A job saved over a page that has its own sections leaves them as they are.
     *
     * @param mixed $post The translated page, as WPML is about to save it.
     * @return mixed
     */
    public static function keepOnJob($post)
    {
        $existing = is_array($post) && ! empty($post['ID']) ? get_post((int) $post['ID']) : null;
        if ($existing instanceof \WP_Post && $existing->post_type === 'page' && self::hasSections($existing->post_content)) {
            $post['post_content'] = $existing->post_content;
            set_transient(self::NOTICE . get_current_user_id(), (int) $existing->ID, HOUR_IN_SECONDS);
        }

        return $post;
    }

    /**
     * After a job, WPML rebuilds the translated page from the main language's blocks, or copies them: while it does,
     * a page that has its own sections keeps them. A page the job has only just made is WPML's to fill.
     *
     * @param mixed $translatedId
     */
    public static function hold($translatedId = 0): void
    {
        $post       = get_post((int) $translatedId);
        self::$held = $post instanceof \WP_Post && $post->post_type === 'page' && self::hasSections($post->post_content)
            && ! get_post_meta($post->ID, \WPML_Save_Translation_Data_Action::JUST_CREATED_META, true) ? (int) $post->ID : 0;
    }

    public static function release(): void
    {
        self::$held = 0;
    }

    /**
     * @param mixed $data
     * @param mixed $postarr
     * @return mixed
     */
    public static function keepOnRebuild($data, $postarr)
    {
        $id = is_array($postarr) ? (int) ($postarr['ID'] ?? 0) : 0;
        if (self::$held > 0 && $id === self::$held && is_array($data)) {
            $data['post_content'] = wp_slash((string) get_post_field('post_content', $id, 'raw'));
        }

        return $data;
    }

    /**
     * A copy WPML keeps in step with its original is a page of its own once staff edit it.
     *
     * @param mixed $post
     * @param mixed $request
     * @param mixed $creating
     */
    public static function independent($post, $request = null, $creating = false): void
    {
        if (! $creating && $post instanceof \WP_Post && self::hasSections($post->post_content)) {
            delete_post_meta($post->ID, '_icl_lang_duplicate_of');
        }
    }

    public static function notice(): void
    {
        $key = self::NOTICE . get_current_user_id();
        $id  = (int) get_transient($key);
        if ($id <= 0) {
            return;
        }
        delete_transient($key);
        printf('<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>', esc_html__('The sections of this page were not changed: a page built from sections is edited in the page editor, in each language.', 'mizzey-site'), esc_url((string) get_edit_post_link($id)), esc_html__('Open the page', 'mizzey-site'));
    }
}
