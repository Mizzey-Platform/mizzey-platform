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
 * as information: no markup, no working link, no invisible or direction-changing characters, one line, 500 characters
 * at most.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class CustomerText
{
    /** The longest text of a field, in characters. */
    public const LONGEST = 500;

    private const HIDDEN = '***';

    /** How much of a text is read, in characters. Only the first 500 are ever shown, and a longer one costs time. */
    private const READ = 4000;

    /** What is dropped from the end of a text that was cut there: the cut can leave a part of a number or an email. */
    private const EDGE = 100;

    /** What cannot be seen: format and direction marks, joiners, variation selectors and the blank fillers. */
    private const INVISIBLE = '/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{3164}\x{FFA0}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u';

    /** The address part of a Markdown link, with its brackets. */
    private const TARGET = '\(\s*+(?:[^\s()]|\([^\s()]*+\))*+(?:\s++["\'][^()]*+)?\s*+\)';

    public static function clean(string $text): string
    {
        return self::read($text, false, false, true);
    }

    /** A note: also without the name part of an email, a network address or the number of a card. */
    public static function note(string $text): string
    {
        return self::read($text, true, false, true);
    }

    /** A word or two for a row of a list: no phone and no email, even when one was typed in the wrong field. */
    public static function short(string $text): string
    {
        return self::read($text, true, true, true);
    }

    /** The first word of a name, for a row of a list. */
    public static function first(string $text): string
    {
        $short = self::short($text);

        return $short === self::unreadable() ? $short : explode(' ', $short)[0];
    }

    /** What the store or the carrier wrote, like a tracking link: cleaned the same, and its address still works. */
    public static function own(string $text): string
    {
        return self::read($text, false, false, false);
    }

    /** An email with its name part hidden. */
    public static function email(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : self::HIDDEN . self::clean(substr($email, $at));
    }

    /** The cleaned text, or a sentence that says it could not be cleaned: never nothing, and never the text as it was. */
    private static function read(string $text, bool $contacts, bool $phones, bool $links): string
    {
        try {
            $text = html_entity_decode(mb_scrub($text, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Before the markup: a mark inside a tag's name would otherwise hide the tag.
            $text = self::replace(self::INVISIBLE, '', $text);
            $cut  = mb_strlen($text) > self::READ;
            $text = self::withoutMarkup($cut ? mb_substr($text, 0, self::READ) : $text);
            $text = $contacts ? self::withoutContacts($text) : $text;
            $text = $phones ? self::replace('/\+?\p{Nd}(?:[\s.\-\/()]*+\p{Nd}){6,}+/u', self::HIDDEN, $text) : $text;
            $text = $links ? self::withoutLinks($text) : $text;

            $text = $cut ? trim(mb_substr($text, 0, -self::EDGE)) : $text;

            // A long text that was nearly all markup: its few words went with the edge, and the reader is told.
            return $cut && $text === '' ? self::unreadable() : mb_substr($text, 0, self::LONGEST);
        } catch (\UnexpectedValueException) {
            return self::unreadable();
        }
    }

    private static function unreadable(): string
    {
        return Words::sentence('text_unreadable', Words::ENGLISH) . ' / ' . Words::sentence('text_unreadable', Words::ARABIC);
    }

    /** One line without tags and without Markdown links. The words inside a tag that is not HTML stay. */
    private static function withoutMarkup(string $text): string
    {
        $text = self::replace('/<(script|style)\b[^>]*+>.*?<\/\1\s*+>/isu', ' ', $text);
        $text = self::replace('/<([a-z][a-z0-9+.\-]{1,15}:[^<>\s]*+)>/iu', '$1', $text);
        do {
            $before = $text;
            $text   = self::replace('/<[\/!?]?[a-z\-\[][^<>]*+>/iu', ' ', $text);
            $text   = self::replace('/<\s*+[\/!?]?\s*+([\p{L}\-\[][^<>]*+)>/u', ' $1 ', $text);
            $text   = self::replace('/!?\[([^\[\]]*+)\]' . self::TARGET . '/u', '$1', $text);
        } while ($text !== $before);
        // Words with brackets of their own: the address goes, the brackets stay.
        $text = self::replace('/\](?:' . self::TARGET . ')++/u', ']', $text);

        return trim(self::replace('/[\p{Z}\p{Cc}]+/u', ' ', $text));
    }

    private static function withoutContacts(string $text): string
    {
        $text = self::replace('/(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]++(?=@[\p{L}\p{N}\-]++(?:\.[\p{L}\p{N}\-]++)++)/u', self::HIDDEN, $text);
        $text = self::replace('/(?<![\p{Nd}.])\p{Nd}{1,3}(?:\.\p{Nd}{1,3}){3}(?![\p{Nd}.])/u', self::HIDDEN, $text);
        $text = self::replace('/(?<![\p{L}\p{N}])(?=[0-9a-f]*+:)[0-9a-f:]++(?![\p{L}\p{N}])/iu', static fn (array $run): string => self::isNetworkAddress($run[0]) ? self::HIDDEN : $run[0], $text);
        $text = self::replace('/(?<!\p{Nd})\p{Nd}(?:[ \-]?\p{Nd}){12,18}(?!\p{Nd})/u', self::HIDDEN, $text);

        return self::replace('/(?:\p{Nd}{4}[ \-]?\p{Nd}{0,2}[ \-]?)?[*xX\x{2022}#]{2,}+(?:[ \-]?[*xX\x{2022}#]++)*+[ \-]?\p{Nd}{4}(?!\p{Nd})/u', self::HIDDEN, $text);
    }

    /** Whether a run of hexadecimal digits and colons is a long or a short network address, or a device's; a time is not. */
    private static function isNetworkAddress(string $run): bool
    {
        $colons = substr_count($run, ':');
        if ($colons >= 4 && $colons <= 7 && trim($run, ':') !== '') {
            return true;
        }
        $whole = str_ends_with($run, '::') ? $run : rtrim($run, ':');

        return preg_match('/[0-9]/', $run) === 1 && filter_var($whole, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /**
     * An address somebody typed stays readable, and its dots are written [.] so that no program makes it a link. One
     * without a dot loses its colon the same way, and what is left of a Markdown link is pulled apart.
     */
    private static function withoutLinks(string $text): string
    {
        $address = '~[a-z][a-z0-9+.\-]{1,15}://[^\s/?#]++'
            . '|(?<![\p{L}\p{N}@.\-])(?:www\.[^\s/?#]++|(?:[a-z0-9\-]++\.)+(?:[a-z]{2,}(?=/)|(?:com|net|org|info|co|io|me|ly|app|biz|eg|link|shop|site|store|online|top|xyz)(?![\p{L}\p{N}\-])\.?))~iu';

        // The full stops of other scripts work as a dot in an address too.
        $broken = static function (array $found): string {
            $host = self::replace('/[.\x{3002}\x{FF0E}\x{FF61}]/u', '[.]', $found[0]);

            return $host === $found[0] ? str_replace('://', '[:]//', $host) : $host;
        };

        return self::replace($address, $broken, str_replace('](', '] (', $text));
    }

    /** @param string|callable(array<array-key,string>):string $with */
    private static function replace(string $pattern, string|callable $with, string $text): string
    {
        $done = is_string($with) ? preg_replace($pattern, $with, $text) : preg_replace_callback($pattern, $with, $text);
        if ($done === null) {
            throw new \UnexpectedValueException('text not cleaned');
        }

        return $done;
    }
}
