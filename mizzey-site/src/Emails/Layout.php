<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Storefront\ContactLinks;
use MizzeySite\Storefront\ProductPage;

defined('ABSPATH') || exit;

/**
 * The layout every Mizzey email shares (board C1-Email, direction E1): the Indigo strip with the White logo, the body,
 * the "Need help?" row, the three promises and the footer lines. Strip, body and footer are three rows of one 552 px
 * table (board Email-Header), so they keep one edge in a program that drops the style block, margins, positioning or
 * background pictures: no email uses any of those, or overflow, to hold its shape. An email gives it its body
 * (Layout::status, heading, text and box build the drawn parts) and gets back the whole document, written for mail
 * programs: tables, inline styles only, 552 px at most, one column, and a small style block for narrow screens and dark
 * mode that the programs without it simply ignore.
 *
 * Colours are the theme's tokens (mizzey-theme/theme.json), written as their values because a mail program reads no
 * stylesheet. Words are the shop's, in the language of the moment (the sender switches it).
 *
 * Register ids: AUTH-05, AUTH-08, ACCT-02. See specs/068-email-code-sign-in, slice 2.
 */
final class Layout
{
    // Brand tokens (theme.json palette), by name.
    public const INDIGO     = '#263B73'; // color-brand-royal-indigo
    public const INDIGO_700 = '#1A2850'; // color-indigo-700
    public const INDIGO_500 = '#3A55A0'; // color-indigo-500
    public const INDIGO_100 = '#DCE0E9'; // color-indigo-100, the line down the card's sides and under it
    public const INDIGO_200 = '#BAC0D2'; // color-indigo-200, Indigo text lifted in dark mode
    public const QUIET      = '#EEF1FA'; // color-indigo-50, color-role-surface-quiet
    /** The most characters a product's name takes in the drawn emails. */
    private const NAME = 66;
    public const INK        = '#1E1E1E'; // color-brand-ink
    public const MUTED      = '#5B6480'; // color-neutral-muted
    public const WHITE      = '#FFFFFF'; // color-brand-white
    public const HAIRLINE   = 'rgba(38,59,115,.12)'; // color-neutral-hairline-strong
    public const INDIGO_300 = '#7B84A0'; // color-indigo-300, the ring of a step not reached
    public const DANGER_BG  = '#FBE9ED'; // color-feedback-danger-bg, behind the failed payment mark
    /** The lines between rows and around pictures (the board's #E3E7F0, drawn with the hairline token). */
    public const LINE = self::HAIRLINE;
    /** The non-breaking space that keeps an empty cell or rule open in the programs that collapse it. */
    private const SPACE = '&nbsp;';

    /**
     * The whole HTML email around a body, in a language ('ar' reads right to left); $reason replaces the footer's "why you
     * get this" line for an email that does not go to an account or an order (a code sent to an address being confirmed).
     * $trust false leaves out the three promises and their rule, as the letters draw it (Email-Letters). $preview is the
     * line the boards draw under the subject in the inbox, given to mail programs as hidden text at the top of the body.
     */
    public static function html(string $language, string $title, string $body, string $reason = '', bool $trust = true, string $preview = ''): string
    {
        $font = self::font($language);
        $card = sprintf('<tr><td class="mz-strip" align="center" bgcolor="%1$s" style="padding:24px;border-radius:24px 24px 0 0;background-color:%1$s;background-image:linear-gradient(135deg,%2$s 0%%,%1$s 55%%,%3$s 100%%);text-align:center;">', self::INDIGO, self::INDIGO_700, self::INDIGO_500)
            . sprintf('<img src="%s" width="112" height="38" alt="%s" style="display:block;margin:0 auto;width:112px;max-width:112px;height:38px;border:0;white-space:nowrap;font-family:%s;font-size:20px;line-height:38px;font-weight:bold;color:%s;text-align:center;">', esc_url(self::image('logo-white')), esc_attr__('Mizzey', 'mizzey-site'), $font, self::WHITE)
            . '</td></tr>'
            . sprintf('<tr><td class="mz-in mz-line" style="padding:24px 23px 32px;background:%1$s;border-left:1px solid %2$s;border-right:1px solid %2$s;text-align:center;font-family:%3$s;">', self::WHITE, self::INDIGO_100, $font)
            . $body . (self::links($language) !== [] ? self::rule(24, 0) . self::help($language) : '') . ($trust ? self::rule(24, 0, 16) . self::promises($language) : '')
            . '</td></tr>'
            . sprintf('<tr><td class="mz-foot mz-line" style="padding:24px 23px 32px;background:%1$s;border-left:1px solid %2$s;border-right:1px solid %2$s;border-bottom:1px solid %2$s;border-top:1px solid %3$s;border-radius:0 0 24px 24px;text-align:center;">', self::WHITE, self::INDIGO_100, self::HAIRLINE)
            . self::footer($language, $reason)
            . '</td></tr>';

        return self::frame($language, $title, $card, $preview);
    }

    /** The page around a card's rows: head, styles, hidden preview line, page and card tables. The staff notices use it too. */
    public static function frame(string $language, string $title, string $card, string $preview = ''): string
    {
        $rtl  = self::rtl($language);
        $lang = $rtl ? 'ar' : 'en';
        $dir  = $rtl ? 'rtl' : 'ltr';

        return sprintf('<!DOCTYPE html><html lang="%s" dir="%s">', $lang, $dir)
            . '<head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">'
            . sprintf('<title>%s</title><style>%s%s</style></head>', esc_html($title), self::fontFaces(), self::style())
            . sprintf('<body class="mz-bg" style="margin:0;padding:0;background:%s;">', self::WHITE)
            . self::preheader($preview)
            . sprintf('<table role="presentation" class="mz-bg" width="100%%" cellpadding="0" cellspacing="0" border="0" dir="%s" style="border-collapse:collapse;background:%s;">', $dir, self::WHITE)
            . '<tr><td class="mz-page" align="center" style="padding:12px;word-break:normal;overflow-wrap:break-word;">'
            . '<table role="presentation" class="mz-card" width="552" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:552px;border-collapse:separate;border-spacing:0;">'
            . $card . '</table>'
            . '</td></tr></table></body></html>';
    }

    /**
     * The inbox preview line, hidden in the opened email; the spaces after it keep mail programs from adding the
     * email's first words to the preview.
     */
    private static function preheader(string $preview): string
    {
        if ('' === trim($preview)) {
            return '';
        }

        return '<div class="mz-pre" style="display:none;max-height:0;max-width:0;mso-hide:all;font-size:1px;line-height:1px;opacity:0;color:transparent;">'
            . esc_html($preview) . str_repeat('&#847;&zwnj;&nbsp;', 40) . '</div>';
    }

    /**
     * A link in a plain-text email: its label, then the address on a line of its own, so an Arabic line never moves the
     * address's end to its front.
     */
    public static function plainLink(string $label, string $url): string
    {
        return $label . ":\n" . $url;
    }

    /** The plain-text email around a body: the same words, the links written out. */
    public static function plain(string $language, string $body, string $reason = '', bool $trust = true): string
    {
        $lines = [trim($body), ''];
        $links = self::links($language);
        if ($links !== []) {
            $lines[] = __('Need help?', 'mizzey-site');
            foreach ($links as [$label, $url]) {
                $lines[] = self::plainLink($label, $url);
            }
            $lines[] = '';
        }
        if ($trust) {
            $lines[] = implode('. ', array_column(self::promiseItems($language), 0));
            $lines[] = '';
        }
        $lines[] = '' !== $reason ? $reason : __('You get this email because you have an account or an order at Mizzey.', 'mizzey-site');
        $address = self::address($language);
        if ($address !== '') {
            $lines[] = $address;
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * The round Indigo status mark at the top of the card, with its icon. The disc is the span's own fill and the white
     * glyph has no fixed height: with pictures blocked it takes no room, and the plain disc is left without a box.
     */
    public static function status(string $icon, string $background = self::INDIGO, string $label = ''): string
    {
        return sprintf('<p style="margin:0;font-size:0;line-height:0;text-align:center;"><span role="img" aria-label="%s" style="display:inline-block;width:56px;height:56px;line-height:0;border-radius:999px;background:%s;text-align:center;max-width:56px;max-height:56px;">', '' !== $label ? esc_attr($label) : esc_attr__('Status', 'mizzey-site'), $background)
            . sprintf('<img src="%s" width="56" alt="" style="display:block;width:56px;max-width:56px;height:auto;border:0;font-size:0;color:%s;"></span></p>', esc_url(self::image($icon)), self::INDIGO);
    }

    /** The card's heading; more than one sentence goes on lines of its own, as the board breaks them. */
    public static function heading(string $language, string $text, string ...$more): string
    {
        $tag = self::rtl($language)
            ? '<h1 class="mz-h1 mz-ink" style="margin:16px 0 0;font-family:Tajawal,Inter,Tahoma,Arial,sans-serif;font-size:25px;line-height:32px;font-weight:900;letter-spacing:0;color:%s;text-align:center;text-wrap:balance;overflow-wrap:anywhere;">%s</h1>'
            : '<h1 class="mz-h1 mz-ink" style="margin:16px 0 0;font-family:Inter,\'Arial Black\',Arial,sans-serif;font-size:25px;line-height:32px;font-weight:900;letter-spacing:-.02em;color:%s;text-align:center;text-wrap:balance;overflow-wrap:anywhere;">%s</h1>';

        return sprintf($tag, self::INK, implode('<br>', array_map('esc_html', [$text, ...$more])));
    }

    /** The order pill under the lead (14/20 bold Indigo on the quiet fill); $html is escaped markup already. */
    public static function pill(string $language, string $html): string
    {
        return sprintf('<p style="margin:16px 0 0;text-align:center;"><span class="mz-box mz-amt" style="display:inline-block;padding:8px 16px;border-radius:999px;background:%s;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;">%s</span></p>', self::QUIET, self::font($language), self::INDIGO, $html);
    }

    /** The card's main action: the Indigo button, 24 px under what comes before it. */
    public static function button(string $language, string $label, string $url): string
    {
        return sprintf('<p style="margin:24px 0 0;text-align:center;"><a class="mz-btn" href="%s" style="display:inline-block;padding:14px 24px;border-radius:999px;background:%s;font-family:%s;font-size:16px;line-height:24px;font-weight:500;color:%s;text-decoration:none;">%s</a></p>', esc_url($url), self::INDIGO, self::font($language), self::WHITE, esc_html($label));
    }

    /**
     * A second action as an underlined Indigo link on a 22 px line, as the boards draw it in Chromium (they leave the line
     * to the page font, so WebKit draws it 20 px); $top is the space above it in pixels.
     */
    public static function link(string $language, string $label, string $url, int $top = 12): string
    {
        return sprintf('<p style="margin:%s;font-family:%s;font-size:14px;line-height:22px;text-align:center;"><a class="mz-amt" href="%s" style="font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;text-decoration:underline;">%s</a></p>', self::px($top, 0, 0), self::font($language), esc_url($url), self::font($language), self::INDIGO, esc_html($label));
    }

    /** A paragraph: 'lead' is body text in Ink, 'small' the muted caption; the margin in pixels, as in CSS order. */
    public static function text(string $language, string $text, string $kind, int ...$margin): string
    {
        [$size, $line, $colour, $class] = $kind === 'lead' ? [16, 24, self::INK, 'mz-ink'] : [12, 18, self::MUTED, 'mz-muted'];

        return sprintf('<p class="%s" style="margin:%s;font-family:%s;font-size:%dpx;line-height:%dpx;color:%s;text-align:center;">%s</p>', $class, self::px(...$margin), self::font($language), $size, $line, $colour, esc_html($text));
    }

    /**
     * The small print under a button that carries a link: "If the button does not work, copy this link into your
     * browser:" and the link written out, left to right in Arabic too, in Inter, breaking anywhere (Email-Password).
     */
    public static function fallback(string $language, string $url): string
    {
        return sprintf('<p class="mz-muted" style="margin:12px 0 0;font-family:%s;font-size:12px;line-height:18px;color:%s;text-align:center;">%s<br>', self::font($language), self::MUTED, esc_html__('If the button does not work, copy this link into your browser:', 'mizzey-site'))
            . sprintf('<a class="mz-amt" dir="ltr" href="%1$s" style="display:block;font-family:Inter,Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:%2$s;text-decoration:underline;word-break:break-all;text-align:center;">%1$s</a></p>', esc_url($url), self::INDIGO);
    }

    /** A thin rule across the card; the margin in pixels, as in CSS order. */
    public static function rule(int ...$margin): string
    {
        return sprintf('<div class="mz-rule" style="height:1px;margin:%s;background:%s;font-size:0;line-height:0;">%s</div>', self::px(...$margin), self::HAIRLINE, self::SPACE);
    }

    /** Pixel values as a CSS list: px(24, 0, 16) is "24px 0 16px". */
    public static function px(int ...$values): string
    {
        return implode(' ', array_map(static fn (int $v): string => $v === 0 ? '0' : $v . 'px', $values));
    }

    /** The address of an image the emails use. */
    public static function image(string $name): string
    {
        return plugins_url('mizzey-site/assets/email/' . $name . '.png');
    }

    public static function rtl(string $language): bool
    {
        return $language === 'ar';
    }

    public static function font(string $language): string
    {
        return self::rtl($language) ? 'Tajawal,Inter,Tahoma,Arial,sans-serif' : 'Inter,Arial,Helvetica,sans-serif';
    }

    /** The comma that joins the parts of an address or a list, in the language of the moment ("، " in Arabic). */
    public static function comma(): string
    {
        /* translators: the comma and space that join the parts of an address or a list, as in "Mizzey, 12 Nile Street, Cairo". */
        return _x(', ', 'list joiner in emails', 'mizzey-site');
    }

    /**
     * A product's name as board Email-Order-Long shows it: at most 66 characters, two lines of the 600 email's name
     * column, cut at a word and ended with an ellipsis; a word longer than half of that is cut where it must be. For
     * the drawn email only: the text part keeps the name whole. A name may be stored with "&amp;" in it, which must not
     * be cut in the middle; whoever prints the name escapes it.
     */
    public static function shortName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($name, 'UTF-8') <= self::NAME) {
            return $name;
        }
        $cut = mb_substr($name, 0, self::NAME - 1, 'UTF-8');
        if (' ' !== mb_substr($name, self::NAME - 1, 1, 'UTF-8')) {
            $whole = (string) preg_replace('/\s\S*$/u', '', $cut);
            $cut   = mb_strlen($whole, 'UTF-8') > self::NAME / 2 ? $whole : $cut;
        }

        return (string) preg_replace('/[\s,،;:(&–-]+$/u', '', $cut) . '…';
    }

    /**
     * One label and its value, in a table of their own: a long value or label on one row never narrows the others.
     */
    public static function row(string $cells): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;border-spacing:0;"><tr>' . $cells . '</tr></table>';
    }

    /** The store's postal address from WooCommerce, General, on one line; empty when no street or city is set. */
    public static function address(string $language = ''): string
    {
        $street = trim(implode(self::comma(), array_filter([self::storeLine('woocommerce_store_address', $language), self::storeLine('woocommerce_store_address_2', $language)])));
        $city   = self::storeLine('woocommerce_store_city', $language);
        if ($street === '' && $city === '') {
            return '';
        }
        $code    = explode(':', (string) get_option('woocommerce_default_country', ''))[0];
        $country = $code !== '' && function_exists('WC') && WC()->countries ? (string) (WC()->countries->get_countries()[$code] ?? '') : '';
        $parts   = array_filter([__('Mizzey', 'mizzey-site'), $street, $city, trim((string) get_option('woocommerce_store_postcode', '')), $country], static fn (string $v): bool => $v !== '');

        return wp_strip_all_tags(html_entity_decode(implode(self::comma(), $parts), ENT_QUOTES, 'UTF-8'));
    }

    /**
     * A store address line in the email's language: the WPML admin text staff translated in String Translation
     * (wpml-config.xml offers it), or the stored text when there is no translation or no WPML.
     */
    private static function storeLine(string $option, string $language): string
    {
        $stored = trim((string) get_option($option, ''));
        if ($stored === '') {
            return '';
        }

        return trim((string) apply_filters('wpml_translate_single_string', $stored, 'admin_texts_' . $option, $option, $language !== '' ? $language : null));
    }

    /** @return list<array{0:string,1:string,2:string}> The help links that have an address: label, address, icon. */
    public static function links(string $language): array
    {
        $links = [
            // The emails' own wording, as both governing boards draw it in Arabic; the site keeps its own label.
            [_x('Chat on WhatsApp', 'email help link', 'mizzey-site'), ContactLinks::whatsappUrl(self::rtl($language) ? 'ar' : 'en'), 'help-whatsapp'],
            [__('Help and FAQ', 'mizzey-site'), self::helpPage($language), 'help-faq'],
            [__('Returns', 'mizzey-site'), self::page((int) get_option(ProductPage::RETURNS_PAGE, 0), $language), self::rtl($language) ? 'help-returns-rtl' : 'help-returns'],
        ];

        return array_values(array_filter($links, static fn (array $link): bool => $link[1] !== ''));
    }

    private static function help(string $language): string
    {
        $links = self::links($language);
        $out   = sprintf('<p class="mz-ink" style="margin:0 0 8px;font-family:%s;font-size:16px;line-height:24px;font-weight:bold;color:%s;text-align:center;">%s</p>', self::font($language), self::INK, esc_html__('Need help?', 'mizzey-site'));
        if ($links === []) {
            return '';
        }
        $out .= '<p style="margin:0;text-align:center;">';
        foreach ($links as [$label, $url, $icon]) {
            $out .= sprintf('<a class="mz-pill" href="%s" style="display:inline-block;margin:4px;padding:12px 16px;border-radius:999px;background:%s;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;text-decoration:none;white-space:nowrap;">', esc_url($url), self::QUIET, self::font($language), self::INDIGO)
                . sprintf('<img class="mz-lt" src="%s" width="18" height="18" alt="" style="display:inline-block;width:18px;height:18px;border:0;vertical-align:middle;max-width:18px;max-height:18px;white-space:nowrap;font-size:10px;line-height:18px;">', esc_url(self::image($icon)))
                . sprintf('<img class="mz-dk" src="%s" width="18" height="18" alt="" style="display:none;width:18px;height:18px;border:0;vertical-align:middle;mso-hide:all;max-width:18px;max-height:18px;white-space:nowrap;font-size:10px;line-height:18px;"> %s</a>', esc_url(self::image($icon . '-dark')), esc_html($label));
        }

        return $out . '</p>';
    }

    /**
     * @return list<array{0:string,1:string,2:int,3:int}> The promises: words, icon, drawn width and height. The van is a
     * picture with its own colours, so in dark mode it sits on a small white chip; the other two have dark-mode copies.
     */
    private static function promiseItems(string $language): array
    {
        $rtl = self::rtl($language);

        return [
            [_x('Authentic products, guaranteed', 'email promise', 'mizzey-site'), 'promise-authentic', 20, 20],
            [__('Fast delivery', 'mizzey-site'), $rtl ? 'promise-van-rtl' : 'promise-van', 40, 19],
            [_x('Easy returns', 'email promise', 'mizzey-site'), $rtl ? 'promise-returns-rtl' : 'promise-returns', 20, 20],
        ];
    }

    private static function promises(string $language): string
    {
        $out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;"><tr>';
        foreach (self::promiseItems($language) as [$words, $icon, $width, $height]) {
            $out .= sprintf('<td class="mz-muted" width="33%%" style="padding:0 4px;text-align:center;vertical-align:top;font-family:%s;font-size:12px;line-height:18px;color:%s;">', self::font($language), self::MUTED);
            if (str_starts_with($icon, 'promise-van')) {
                $out .= sprintf('<img class="mz-chip" src="%1$s" width="%2$d" height="%3$d" alt="" style="display:inline-block;width:%2$dpx;height:%3$dpx;border:0;vertical-align:middle;max-width:%2$dpx;max-height:%3$dpx;white-space:nowrap;font-size:10px;line-height:%3$dpx;">', esc_url(self::image($icon)), $width, $height);
            } else {
                $out .= sprintf('<img class="mz-lt" src="%1$s" width="%2$d" height="%3$d" alt="" style="display:inline-block;width:%2$dpx;height:%3$dpx;border:0;vertical-align:middle;max-width:%2$dpx;max-height:%3$dpx;white-space:nowrap;font-size:10px;line-height:%3$dpx;">', esc_url(self::image($icon)), $width, $height)
                    . sprintf('<img class="mz-dk" src="%1$s" width="%2$d" height="%3$d" alt="" style="display:none;width:%2$dpx;height:%3$dpx;border:0;vertical-align:middle;mso-hide:all;max-width:%2$dpx;max-height:%3$dpx;white-space:nowrap;font-size:10px;line-height:%3$dpx;">', esc_url(self::image($icon . '-dark')), $width, $height);
            }
            $out .= '<br><span style="display:inline-block;margin-top:4px;">' . esc_html($words) . '</span></td>';
        }

        return $out . '</tr></table>';
    }

    private static function footer(string $language, string $reason = ''): string
    {
        $address = self::address($language);

        // In dark mode the White logo, straight on the dark footer, as the strip shows it. Both are aligned by their middle,
        // so a blocked logo, whose alt text has another baseline, leaves the lines under it where they are.
        return sprintf('<img class="mz-lt" src="%s" width="156" height="64" alt="%s" style="display:inline-block;width:156px;height:64px;border:0;vertical-align:middle;max-width:156px;max-height:64px;white-space:nowrap;color:%s;font-family:%s;font-size:16px;font-weight:bold;line-height:64px;">', esc_url(self::image('logo-footer')), esc_attr__('Mizzey', 'mizzey-site'), self::INK, self::font($language))
            . sprintf('<img class="mz-dk" src="%s" width="140" height="47" alt="%s" style="display:none;width:140px;height:47px;border:0;vertical-align:middle;margin:8px 8px 9px;mso-hide:all;max-width:140px;max-height:47px;white-space:nowrap;color:%s;font-family:%s;font-size:16px;font-weight:bold;line-height:47px;">', esc_url(self::image('logo-white')), esc_attr__('Mizzey', 'mizzey-site'), self::WHITE, self::font($language))
            . sprintf('<p class="mz-lift" style="margin:12px 0 0;font-family:%s;font-size:12px;line-height:18px;color:%s;">', self::font($language), self::INDIGO)
            . esc_html('' !== $reason ? $reason : __('You get this email because you have an account or an order at Mizzey.', 'mizzey-site'))
            . ($address !== '' ? '<br>' . esc_html($address) : '') . '</p>';
    }

    /**
     * One column at 375; in dark mode the van sits on a small light chip, the logo turns White and Indigo text is lifted. The rules are
     * in assets/email/email.css (comments and line breaks dropped here), since a mail program reads no linked sheet.
     */
    private static function style(): string
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/email/email.css');
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

        return trim((string) preg_replace('~\s*\n\s*~', '', $css));
    }

    /**
     * The theme's own Inter and Tajawal, served by the site itself (theme.json, font families "latin" and "arabic"), for
     * the mail programs that load web fonts; the others keep the fall-backs (Arial, Tahoma). The theme ships Tajawal at
     * 300, 400, 500 and 900 only, so bold (700) would land on Black: in the email the 500 file also serves 600 and 700.
     */
    private static function fontFaces(): string
    {
        $families = function_exists('wp_get_global_settings') ? (array) wp_get_global_settings(['typography', 'fontFamilies', 'theme']) : [];
        $rule     = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/email/font-face.css');
        $rule     = trim((string) preg_replace('~/\*.*?\*/~s', '', $rule));
        $out      = '';
        foreach ($families as $family) {
            if (! in_array($family['slug'] ?? '', ['font-family-latin', 'font-family-arabic'], true)) {
                continue;
            }
            foreach ((array) ($family['fontFace'] ?? []) as $face) {
                $file = (string) (((array) ($face['src'] ?? []))[0] ?? '');
                if (! str_starts_with($file, 'file:./') || ! str_ends_with($file, '.woff2')) {
                    continue;
                }
                $name    = (string) preg_replace('/[^A-Za-z\x20]/', '', (string) ($face['fontFamily'] ?? ''));
                $weight  = (string) preg_replace('/[^0-9\x20]/', '', (string) ($face['fontWeight'] ?? '400'));
                $weights = 'Tajawal' === $name && '500' === $weight ? ['500', '600', '700'] : [$weight];
                foreach ($weights as $each) {
                    $out .= strtr($rule, [
                        '{family}' => $name,
                        '{weight}' => $each,
                        '{src}'    => esc_url(get_theme_file_uri(substr($file, 7))),
                        '{range}'  => (string) preg_replace('/[^A-Fa-f0-9U+,\x20-]/', '', (string) ($face['unicodeRange'] ?? 'U+0-10FFFF')),
                    ]);
                }
            }
        }

        return $out;
    }

    private static function helpPage(string $language): string
    {
        $page = get_page_by_path('help');

        return $page instanceof \WP_Post ? self::page($page->ID, $language) : '';
    }

    /** A page in $language, or nothing when it, or its translation, is not published. */
    public static function page(int $id, string $language): string
    {
        if ($id <= 0 || get_post_status($id) !== 'publish') {
            return '';
        }
        $local = (int) apply_filters('wpml_object_id', $id, 'page', true, self::rtl($language) ? 'ar' : 'en');
        $local = $local > 0 ? $local : $id;

        // A translation counts only when it is published itself: a draft is never linked.
        return $local === $id || get_post_status($local) === 'publish' ? (string) get_permalink($local) : '';
    }
}
