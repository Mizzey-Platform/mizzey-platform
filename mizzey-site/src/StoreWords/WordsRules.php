<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\StoreWords;

defined('ABSPATH') || exit;

/**
 * What staff may write in place of shipped words. The words print wherever the shipped ones do, so they may hold no
 * more than those: the same placeholders (a missing or a changed one would lose the number, or stop the page), the
 * same tags and the same character codes.
 *
 * Register ids: SSC-01. See specs/066-stage-2-shop-front.
 */
final class WordsRules
{
    public const LONGEST = 1000;

    private const PLACEHOLDER = '/%(?:\d+\$)?[-+0]*\d*(?:\.\d+)?[bcdeEfFgGosuxX]|\{[a-z_]+\}/';

    /** The words as they are kept: one line unless the shipped ones have more, no control characters, no space at the ends. */
    public static function clean(string $words, bool $lines = false): string
    {
        $words = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', '', wp_check_invalid_utf8(str_replace("\r\n", "\n", $words)));
        $words = (string) preg_replace($lines ? '/[\x20\t\r]+/' : '/[\x20\t\r\n]+/', ' ', $words);

        return trim($words);
    }

    /**
     * Why these words are refused, or '' when they may be kept.
     *
     * @param list<string> $shipped The shipped words they stand for, any of which they may follow: the language's own,
     *                              the English, and for a plural form the other forms.
     */
    public static function problem(string $words, array $shipped): string
    {
        $shipped = array_values(array_filter($shipped, static fn (string $s): bool => $s !== ''));
        if (mb_strlen($words) > self::LONGEST) {
            /* translators: %d: how many characters. */
            return sprintf(__('Use at most %d characters.', 'mizzey-site'), self::LONGEST);
        }
        $wanted = array_map([self::class, 'placeholders'], $shipped);
        if (! in_array(self::placeholders($words), $wanted, true)) {
            $keep = array_values(array_unique(array_merge(...array_map([self::class, 'found'], $shipped))));

            return $keep === []
                ? __('Remove the codes such as %s: these words have none, so nothing would fill them.', 'mizzey-site')
                /* translators: %s: the codes, such as "%1$s, %2$d". */
                : sprintf(__('Keep these codes exactly as they are: %s. The store puts a number, a name or a date in their place.', 'mizzey-site'), implode(', ', $keep));
        }
        // Where the shipped words take values, a lone percent sign would be read as the start of a code.
        $takes = array_filter($shipped, static fn (string $s): bool => self::found($s) !== [] || str_contains($s, '%%')) !== [];
        if ($takes && str_contains((string) preg_replace(self::PLACEHOLDER, '', str_replace('%%', '', $words)), '%')) {
            return __('Write a percent sign as %% in these words.', 'mizzey-site');
        }
        if (! $takes && str_contains($words, '%%')) {
            return __('Write one percent sign, not two, in these words.', 'mizzey-site');
        }
        foreach (['/<[a-z!?\/][^>]*>?/i', '/&(?:#\w+|[a-z][a-z0-9]+);/i'] as $i => $pattern) {
            if (! in_array(self::all($pattern, $words), [...array_map(static fn (string $s): array => self::all($pattern, $s), $shipped)], true)) {
                return $i === 0
                    ? __('Use plain words: tags such as <b> are not allowed here.', 'mizzey-site')
                    : __('Use plain words: codes such as &amp; are not allowed here. Type the sign itself.', 'mizzey-site');
            }
        }

        return '';
    }

    /**
     * The placeholders of a text, compared: the numbered ones whatever their order, the others in theirs.
     *
     * @return array{0:list<string>,1:list<string>}
     */
    private static function placeholders(string $words): array
    {
        $found    = self::found($words);
        $numbered = array_values(array_unique(array_filter($found, static fn (string $p): bool => str_contains($p, '$') || $p[0] === '{')));
        sort($numbered);

        return [$numbered, array_values(array_filter($found, static fn (string $p): bool => ! str_contains($p, '$') && $p[0] !== '{'))];
    }

    /** @return list<string> */
    public static function found(string $words): array
    {
        return self::all(self::PLACEHOLDER, str_replace('%%', '', $words), false);
    }

    /** @return list<string> */
    private static function all(string $pattern, string $words, bool $sorted = true): array
    {
        preg_match_all($pattern, $words, $m);
        if ($sorted) {
            sort($m[0]);
        }

        return $m[0];
    }
}
