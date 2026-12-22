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

/** A page by its slug in this language, or none. */
function page_url(string $slug): string
{
    $page = get_page_by_path($slug);
    $id = $page ? (int) apply_filters('wpml_object_id', $page->ID, 'page', true) : 0;

    return $id > 0 ? (string) get_permalink($id) : '';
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
 * @param bool $popup The page prints the terms popup and its script opens it (checkout-page.js): the two legal links
 *                    open it, as the Review step's do, so nothing typed is left behind. Without script they open a new tab.
 */
function footer(bool $popup = false): string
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
    $help = column(__('Help and contact', 'mizzey-site'), [
        [esc_html__('Help & FAQ', 'mizzey-site'), page_url('help'), []],
        [esc_html__('Contact us', 'mizzey-site'), page_url('contact-us'), []],
        [esc_html__('Chat on WhatsApp', 'mizzey-site') . element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('(opens in a new tab)', 'mizzey-site')), $whatsapp, ['target' => '_blank', 'rel' => 'noopener noreferrer']],
        [element('span', ['dir' => 'ltr', 'class' => 'mizzey-after__email'], esc_html(substr($email, 7))), $email, []],
    ], 'mizzey-after__column--help');
    $policy = static fn (string $tab): array => $popup ? ['target' => '_blank', 'rel' => 'noopener', 'data-mizzey-policies' => $tab] : [];
    $more = column(__('Returns and delivery', 'mizzey-site'), [
        [esc_html__('Returns and refunds', 'mizzey-site'), page_url('returns-and-refunds'), []],
        [esc_html__('Shipping policy', 'mizzey-site'), page_url('shipping-policy'), []],
    ]) . column(__('Legal', 'mizzey-site'), [
        [esc_html__('Privacy policy', 'mizzey-site'), page_url('privacy-policy'), $policy('privacy')],
        [esc_html__('Terms and conditions', 'mizzey-site'), page_url('terms-and-conditions'), $policy('terms')],
    ], '', \MizzeySite\Theme\Footer\preferences_button(__('Cookie settings', 'mizzey-site'), implode(' ', ['mizzey-after__link', 'mizzey-cookie-settings'])));
    // Cookie settings (specs/043) sits in the Legal column, so the banner's own strip is not printed under this footer.
    do_action('mizzey_footer_consent_link');
    $legal = is_array($site['legal'] ?? null) ? trim(wp_strip_all_tags((string) ($site['legal'][$lang] ?? ''))) : '';
    /* translators: %d: the year */
    $legal = '' !== $legal ? $legal : sprintf(__('© %d Mizzey. Mizzey is a registered trademark.', 'mizzey-site'), (int) wp_date('Y'));

    return element('footer', ['class' => 'mizzey-after', 'aria-label' => __('Site footer', 'mizzey-site')],
        element('div', ['class' => 'mizzey-after__inner'],
            element('div', ['class' => 'mizzey-after__brand'], \MizzeySite\Theme\Footer\logo('indigo', (int) ($site['darkLogo'] ?? 0)) . \MizzeySite\Theme\Footer\language_link($lang))
            . element('div', ['class' => 'mizzey-after__columns'], $help . ('' !== $more ? element('div', ['class' => 'mizzey-after__more'], $more) : ''))
            . element('p', ['class' => 'mizzey-after__legal'], esc_html($legal))));
}
