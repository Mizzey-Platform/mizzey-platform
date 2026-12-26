<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

/**
 * Text that somebody else wrote: a customer's name, address or note, a note on an order, a product's name. It leaves
 * the store only through here, and only in a field named customer_text, so that an instruction written in it is read
 * as information: no markup, no invisible or direction-changing characters, one line, 500 characters at most.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class CustomerText
{
    /** The longest text of a field, in characters. */
    public const LONGEST = 500;

    private const HIDDEN = '***';

    /** What cannot be seen: format and direction marks, joiners, variation selectors and the blank fillers. */
    private const INVISIBLE = '/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{3164}\x{FFA0}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u';

    public static function clean(string $text): string
    {
        return mb_substr(self::plain($text), 0, self::LONGEST);
    }

    /** A note: also without the name part of an email, a network address or the number of a card. */
    public static function note(string $text): string
    {
        return mb_substr(self::withoutContacts(self::plain($text)), 0, self::LONGEST);
    }

    /** A word or two for a row of a list: no phone and no email, even when one was typed in the wrong field. */
    public static function short(string $text): string
    {
        $text = self::withoutContacts(self::plain($text));

        return mb_substr((string) preg_replace('/\+?\p{Nd}(?:[\s.\-]*\p{Nd}){6,}/u', self::HIDDEN, $text), 0, self::LONGEST);
    }

    /** An email with its name part hidden. */
    public static function email(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : self::HIDDEN . self::clean(substr($email, $at));
    }

    private static function plain(string $text): string
    {
        $text = html_entity_decode(mb_scrub($text, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Before the markup: a mark inside a tag's name would otherwise hide the tag.
        $text = (string) preg_replace(self::INVISIBLE, '', $text);
        $text = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/isu', ' ', $text);
        do {
            $text = (string) preg_replace('/<[\/!?]?[a-z\-\[][^<>]*>/iu', ' ', $text, -1, $removed);
        } while ($removed > 0);

        return trim((string) preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $text));
    }

    private static function withoutContacts(string $text): string
    {
        return (string) preg_replace(
            [
                '/[\p{L}\p{N}._%+\-]+(?=@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)+)/u',
                '/(?<![\p{Nd}.])\p{Nd}{1,3}(?:\.\p{Nd}{1,3}){3}(?![\p{Nd}.])/u',
                '/(?<![\p{L}\p{N}])[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){4,7}(?![\p{L}\p{N}])/iu',
                '/(?<!\p{Nd})\p{Nd}(?:[ \-]?\p{Nd}){12,18}(?!\p{Nd})/u',
                '/(?:\p{Nd}{4}[ \-]?\p{Nd}{0,2}[ \-]?)?[*xX\x{2022}#]{2,}(?:[ \-]?[*xX\x{2022}#]+)*[ \-]?\p{Nd}{4}(?!\p{Nd})/u',
            ],
            self::HIDDEN,
            $text,
        );
    }
}
