<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Blocks\Section;

/**
 * The promotional strip (SSC-09), as the owner chose it on 30 November 2026: one Indigo strip with a title, a line, one
 * white button and a picture that fades in at its end. Its content is one block, `mizzey/promo-strip`, which a new
 * banner starts with; each language's banner has its own (SSC-12). A banner written in other blocks shows them in the
 * same frame. Where a strip stands is PromoPlaces'; when it is live is Promotions'.
 *
 * Every word is the staff's, printed as text. It is a region named by its title, an h2 as it always stands under the
 * page's own title.
 *
 * Register ids: SSC-09, SSC-12. See specs/066-stage-2-shop-front, slice 7.
 */
final class PromoStrip
{
    public const BLOCK = 'mizzey/promo-strip';
    public const STYLE = 'mizzey-promo-strip-style';
    /** The fields of the block that each language writes for itself. */
    public const WORDS = ['title', 'text', 'ctaLabel', 'ctaUrl', 'imageAlt'];
    /** The picture's width: 46 in 100 of the strip on a desktop; on a phone its height decides, which is wider. */
    private const SIZES = ['(min-width:600px)', '600px', '480px'];

    public static function registerBlock(): void
    {
        register_block_type(__DIR__ . '/promo-strip', ['render_callback' => [self::class, 'render']]);
        wp_set_script_translations(generate_block_asset_handle(self::BLOCK, 'editorScript'), 'mizzey-site', dirname(__DIR__, 2) . '/languages');
    }

    /** The block where it stands by itself (the REST route). @param mixed $attributes */
    public static function render($attributes = []): string
    {
        return self::strip(is_array($attributes) ? $attributes : [], '', 0, false);
    }

    /** The strip's attributes when a banner's content is the strip and nothing else. @return array<string,mixed>|null */
    public static function only(string $content): ?array
    {
        $blocks = array_values(array_filter(parse_blocks($content), static fn (array $block): bool => $block['blockName'] !== null || trim($block['innerHTML']) !== ''));

        return count($blocks) === 1 && $blocks[0]['blockName'] === self::BLOCK ? (array) $blocks[0]['attrs'] : null;
    }

    /**
     * A banner, ready to place, or '' when it says nothing.
     *
     * @param bool $first Above the fold: its picture is not lazy.
     */
    public static function banner(\WP_Post $post, bool $first): string
    {
        $name  = html_entity_decode(wp_strip_all_tags($post->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $attrs = self::only($post->post_content);
        if ($attrs !== null) {
            return self::strip($attrs, $name, (int) $post->ID, $first);
        }
        $free = trim(do_blocks($post->post_content));

        return $free === '' ? '' : self::frame(Section::el('div', ['class' => 'mizzey-promo__free'], $free), (int) $post->ID, $name);
    }

    /** @param array<string,mixed> $a */
    private static function strip(array $a, string $name, int $post, bool $first): string
    {
        $title  = Section::text($a['title'] ?? '');
        $text   = Section::text($a['text'] ?? '');
        $button = Section::button(Section::text($a['ctaLabel'] ?? ''), trim((string) ($a['ctaUrl'] ?? '')), 'secondary', 'mizzey-promo__button');
        $image  = Section::image((int) ($a['imageId'] ?? 0), Section::plain($a['imageAlt'] ?? ''), 'mizzey-promo__image', vsprintf('%s %s, %s', self::SIZES), ['loading' => $first ? false : 'lazy', 'fetchpriority' => $first ? 'auto' : 'low']);
        if ($title === '' && $text === '' && $button === '' && $image === '') {
            return '';
        }
        $id    = wp_unique_id('mizzey-promo-');
        $words = ($title !== '' ? Section::el('h2', ['class' => 'mizzey-promo__title', 'id' => $id], esc_html($title)) : '')
            . ($text !== '' ? Section::el('p', ['class' => 'mizzey-promo__text'], esc_html($text)) : '');

        return self::frame(
            Section::el('div', ['class' => 'mizzey-promo__body'], ($words !== '' ? Section::el('div', ['class' => 'mizzey-promo__words'], $words) : '') . $button)
            . ($image !== '' ? Section::el('div', ['class' => 'mizzey-promo__art', 'style' => Section::focus($a['focus'] ?? null)], $image) : ''),
            $post,
            $name,
            $title !== '' ? $id : '',
            $image !== ''
        );
    }

    private static function frame(string $inner, int $post, string $name, string $titleId = '', bool $picture = false): string
    {
        return Section::el('section', [
            'class'           => ['mizzey-promo', $picture ? 'has-picture' : '', 'mizzey-on-brand'],
            'aria-labelledby' => $titleId !== '' ? $titleId : null,
            'aria-label'      => $titleId === '' && $name !== '' ? $name : null,
            'data-promo'      => $post > 0 ? (string) $post : null,
        ], $inner);
    }
}
