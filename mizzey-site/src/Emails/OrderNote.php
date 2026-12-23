<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * The note staff write to a customer from an order, as board Email-Order-Other draws it: the note, its order number and
 * one link, and nothing else of the order. OrderUpdates reads the order and draws it here (its kind "note").
 *
 * The text is staff's own: links and simple emphasis stay, everything else is cleaned out. WordPress's typographic
 * rewriting (wptexturize) is not run, so what staff wrote is what the customer reads.
 *
 * Register id: NOTF-11. See specs/077-emails-invoice-as-drawn, slice 6.
 */
final class OrderNote
{
    /** What of a note's markup reaches the email; pictures and tables do not fit the panel. */
    private const ALLOWED = ['a' => ['href' => true], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'br' => [], 'p' => [], 'ul' => [], 'ol' => [], 'li' => []];
    private const PREVIEW = 90;

    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $l    = (string) $f['language'];
        $view = (string) ($f['view'] ?? '');
        $note = self::styled($l, self::clean((string) ($f['note'] ?? '')));

        return Layout::status(Layout::rtl($l) ? 'status-note-rtl' : 'status-note', Layout::INDIGO, _x('Note', 'email picture label', 'mizzey-site'))
            . Layout::heading($l, self::title())
            . Layout::pill($l, OrderUpdates::pillLine($f))
            . ('' !== $note ? OrderUpdates::panel($l, $note) : '')
            . ('' !== $view ? Layout::button($l, __('View your order', 'mizzey-site'), $view) : '');
    }

    public static function title(): string
    {
        return __('A note about your order.', 'mizzey-site');
    }

    /** @param array<string, mixed> $f @return list<string> */
    public static function plain(array $f): array
    {
        $note = self::words((string) ($f['note'] ?? ''));

        return array_merge([self::title(), '', OrderUpdates::pillLine($f, false), ''], '' !== $note ? [$note, ''] : []);
    }

    /** The note's first words on one line, cut at a word. */
    public static function preview(string $note): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags((string) preg_replace('/<(?:br|\/p|\/li)\b[^>]*>/i', ' ', self::clean($note))), ENT_QUOTES, 'UTF-8')));
        if (mb_strlen($line) <= self::PREVIEW) {
            return $line;
        }
        $cut = mb_substr($line, 0, self::PREVIEW + 1);
        $end = mb_strrpos($cut, ' ');

        return rtrim(mb_substr($cut, 0, false === $end ? self::PREVIEW : $end));
    }

    /** Safe markup of a note: its links live, its line breaks paragraphs. */
    private static function clean(string $note): string
    {
        $note = trim((string) preg_replace('/<(script|style)\b.*?<\/\1>/is', '', $note));

        return '' === $note ? '' : trim(wp_kses(wpautop(make_clickable($note)), self::ALLOWED));
    }

    private static function styled(string $language, string $note): string
    {
        $first = true;
        $note  = (string) preg_replace_callback('/<(p|ul|ol)>/', static function (array $tag) use ($language, &$first): string {
            $margin = $first ? '0' : '12px 0 0';
            $first  = false;

            // The note is data: it may be written in another language than the email, so its direction follows its words.
            return sprintf('<%s class="mz-note mz-ink" dir="auto" style="margin:%s;font-family:%s;font-size:16px;line-height:24px;color:%s;text-align:%s;word-break:break-word;">', $tag[1], $margin, Layout::font($language), Layout::INK, Layout::rtl($language) ? 'right' : 'left');
        }, $note);

        return (string) preg_replace('/<a (?=href=)/', sprintf('<a class="mz-amt" style="color:%s;font-weight:bold;text-decoration:underline;" ', Layout::INDIGO), $note);
    }

    /** The note as plain text: a link reads as its words and its address. */
    private static function words(string $note): string
    {
        $text = (string) preg_replace_callback('/<a [^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', static function (array $link): string {
            $label = trim(wp_strip_all_tags($link[3]));

            return '' === $label || $label === $link[2] ? $link[2] : $label . ': ' . $link[2];
        }, self::clean($note));
        $text = (string) preg_replace(['/\s*\n\s*/', '/<br\b[^>]*>\s*/i', '/<li>/i', '/<\/li>/i', '/<\/(?:p|ul|ol)>/i'], [' ', "\n", '- ', "\n", "\n\n"], $text);
        $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES, 'UTF-8');

        // WooCommerce takes the tags out of the plain part once more and then reads its entities: a bare "<" would cut
        // everything after it, the links and the footer included.
        return str_replace('<', '&lt;', trim((string) preg_replace(['/[ \t]*\n[ \t]*/', '/\n{3,}/'], ["\n", "\n\n"], $text)));
    }
}
