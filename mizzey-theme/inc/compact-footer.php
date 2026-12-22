<?php
/**
 * The compact footer of the pages with the secure header (specs/074 FR-016): the checkout, Order confirmed and Pay for
 * your order, as C1-Order-Confirmed and C1-Pay-For-Order draw it (19 December 2026). Its stylesheet is
 * assets/css/compact-footer.css, loaded by inc/checkout-page.php for all of them.
 *
 * @package MizzeyTheme
 */

declare(strict_types=1);

namespace MizzeySite\Theme\CompactFooter;

use function MizzeySite\Theme\Components\element;

if (! defined('ABSPATH')) {
    exit;
}

/** The site footer block's own settings (its Indigo logo, Customer care menu and legal line), or none. */
function site_footer(): array
{
    $part = function_exists('get_block_template') ? get_block_template(get_stylesheet() . '//footer', 'wp_template_part') : null;
    foreach (parse_blocks($part ? (string) $part->content : '') as $block) {
        if ('mizzey/site-footer' === ($block['blockName'] ?? '')) {
            return is_array($block['attrs'] ?? null) ? $block['attrs'] : [];
        }
    }

    return [];
}

/** A published page by its slug in this language, or none. */
function page_url(string $slug): string
{
    $page = get_page_by_path($slug);
    $id = $page ? (int) apply_filters('wpml_object_id', $page->ID, 'page', true) : 0;

    return $id > 0 && 'publish' === get_post_status($id) ? (string) get_permalink($id) : '';
}

/** One column: its title over its links; a column with no link is not drawn. */
function column(string $title, array $links, string $class = '', string $control = ''): string
{
    $items = '';
    foreach ($links as [$label, $url, $extra]) {
        $items .= '' !== $url ? element('a', ['class' => 'mizzey-after__link', 'href' => esc_url($url)] + $extra, $label) : '';
    }
    $items .= $control;

    return '' === $items ? '' : element('nav', ['class' => implode(' ', ['mizzey-after__column', $class]), 'aria-label' => $title], element('h3', ['class' => 'mizzey-after__title'], esc_html($title)) . element('div', ['class' => 'mizzey-after__links'], $items));
}

/**
 * The Indigo logo and the other language, Help and contact, Returns and delivery, Legal, and the copyright.
 *
 * @param bool $steps The checkout's steps, whose typed answers a link must not leave behind: Privacy and Terms open the
 *                    page's terms popup (checkout-page.js; without script, a new tab) and the other pages a new tab.
 */
function footer(bool $steps = false): string
{
    $lang = \MizzeySite\Theme\Footer\language();
    $site = site_footer();
    $email = '';
    $care = \MizzeySite\Theme\Footer\menu_for($site['care'] ?? [], $lang);
    foreach ($care ? \MizzeySite\Theme\Footer\menu_links($care) : [] as $link) {
        if ('mailto' === wp_parse_url((string) $link['url'], PHP_URL_SCHEME)) {
            $email = (string) $link['url'];
            break;
        }
    }
    $whatsapp = class_exists('MizzeySite\\Storefront\\ContactLinks') ? \MizzeySite\Storefront\ContactLinks::whatsappUrl($lang) : '';
    $away = ['target' => '_blank', 'rel' => 'noopener noreferrer'];
    $new = element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('(opens in a new tab)', 'mizzey-site'));
    $page = static fn (string $label, string $slug): array => [esc_html($label) . ($steps ? $new : ''), page_url($slug), $steps ? $away : []];
    $help = column(__('Help and contact', 'mizzey-site'), [
        $page(__('Help & FAQ', 'mizzey-site'), 'help'),
        $page(__('Contact us', 'mizzey-site'), 'contact-us'),
        [esc_html__('Chat on WhatsApp', 'mizzey-site') . $new, $whatsapp, $away],
        [element('span', ['dir' => 'ltr', 'class' => 'mizzey-after__email'], esc_html(substr($email, 7))), $email, []],
    ], 'mizzey-after__column--help');
    $policy = static fn (string $tab): array => $steps ? $away + ['data-mizzey-policies' => $tab] : [];
    $more = column(__('Returns and delivery', 'mizzey-site'), [
        $page(__('Returns and refunds', 'mizzey-site'), 'returns-and-refunds'),
        $page(__('Shipping policy', 'mizzey-site'), 'shipping-policy'),
    ]) . column(__('Legal', 'mizzey-site'), [
        [esc_html__('Privacy policy', 'mizzey-site'), page_url('privacy-policy'), $policy('privacy')],
        [esc_html__('Terms and conditions', 'mizzey-site'), page_url('terms-and-conditions'), $policy('terms')],
    ], '', \MizzeySite\Theme\Footer\preferences_button(__('Cookie settings', 'mizzey-site'), implode(' ', ['mizzey-after__link', 'mizzey-cookie-settings'])));
    // Cookie settings (specs/043) sits in the Legal column, so the banner's own strip is not printed under this footer.
    do_action('mizzey_footer_consent_link');
    $legal = is_array($site['legal'] ?? null) ? trim(wp_strip_all_tags((string) ($site['legal'][$lang] ?? ''))) : '';
    /* translators: %d: the year */
    $legal = '' !== $legal ? $legal : sprintf(__('© %d Mizzey. Mizzey is a registered trademark.', 'mizzey-site'), (int) wp_date('Y'));

    // Inside <main> a footer is no landmark by itself.
    return element('footer', ['role' => 'contentinfo', 'class' => 'mizzey-after', 'aria-label' => __('Site footer', 'mizzey-site')],
        element('div', ['class' => 'mizzey-after__inner'],
            element('div', ['class' => 'mizzey-after__brand'], \MizzeySite\Theme\Footer\logo('indigo', (int) ($site['darkLogo'] ?? 0)) . \MizzeySite\Theme\Footer\language_link($lang))
            . element('div', ['class' => 'mizzey-after__columns'], $help . ('' !== $more ? element('div', ['class' => 'mizzey-after__more'], $more) : ''))
            . element('p', ['class' => 'mizzey-after__legal'], esc_html($legal))));
}
