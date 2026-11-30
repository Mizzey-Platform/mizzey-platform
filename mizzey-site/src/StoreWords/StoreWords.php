<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\StoreWords;

defined('ABSPATH') || exit;

/**
 * The staff's own words in place of the shipped ones, in each language, wherever the store's code uses them.
 *
 * They are kept in one autoloaded option and put in by WordPress's translation filters of the store's domain, hooked
 * when the plugin loads, before any of the store's code translates anything. With none kept nothing is hooked: such a
 * page costs the read of that option, which is already in memory. The language is the one WordPress translates into at
 * that moment, so an email in its order's language, a switch inside a request and a REST call each get their own.
 *
 * The domain's filters run after the general ones WPML's String Translation may use, so the staff's words here win.
 * The sentences themselves are not WPML's to hold: WpmlOverlap takes back any it does.
 *
 * The words are text: each prints where and as the shipped one does, escaped there.
 *
 * Register ids: SSC-01. See specs/066-stage-2-shop-front.
 */
final class StoreWords
{
    /** [language => [the string's key => its words, or the plural's words by form]]. Autoloaded. */
    public const OPTION = 'mizzey_store_words';
    /** [language => [the string's key => [the user, the time, whether it went back to the shipped words]]]. */
    public const LOG = 'mizzey_store_words_log';

    public const LANGUAGES = ['en', 'ar'];

    /** @var array<string,array<string,string|array<int,string>>> */
    private static array $words = [];
    private static bool $hooked = false;

    public static function register(): void
    {
        // Read from the options already in memory: an option that was never saved would cost a query on every page.
        $raw         = wp_load_alloptions()[self::OPTION] ?? '';
        $kept        = is_string($raw) ? maybe_unserialize($raw) : $raw;
        self::$words = self::valid($kept);
        self::hook();
    }

    /** @return array<string,array<string,string|array<int,string>>> */
    private static function valid(mixed $kept): array
    {
        $out = [];
        foreach (self::LANGUAGES as $language) {
            foreach (is_array($kept) && is_array($kept[$language] ?? null) ? $kept[$language] : [] as $key => $words) {
                $words = is_array($words) ? array_filter($words, static fn ($w): bool => is_string($w) && $w !== '') : $words;
                if ((is_string($words) && $words !== '') || (is_array($words) && $words !== [])) {
                    $out[$language][$key] = $words;
                }
            }
        }

        return $out;
    }

    /** For this request only: these words instead of the kept ones (Preview). */
    public static function use(mixed $words): void
    {
        self::$words = self::valid($words);
        self::hook();
    }

    private static function hook(): void
    {
        if (self::$hooked || self::$words === []) {
            return;
        }
        self::$hooked = true;
        add_filter('gettext_' . StringScanner::DOMAIN, [self::class, 'text'], PHP_INT_MAX, 2);
        add_filter('gettext_with_context_' . StringScanner::DOMAIN, [self::class, 'textInContext'], PHP_INT_MAX, 3);
        add_filter('ngettext_' . StringScanner::DOMAIN, [self::class, 'plural'], PHP_INT_MAX, 4);
        add_filter('ngettext_with_context_' . StringScanner::DOMAIN, [self::class, 'pluralInContext'], PHP_INT_MAX, 5);
        add_filter('load_script_translations', [self::class, 'script'], PHP_INT_MAX, 4);
        add_filter('pre_load_script_translations', [self::class, 'scriptWithoutFile'], PHP_INT_MAX, 4);
    }

    /** The language words are translated into now. */
    public static function language(): string
    {
        return str_starts_with(determine_locale(), 'ar') ? 'ar' : 'en';
    }

    /** The plural form of a number: one or other in English, Arabic's six. */
    public static function form(string $language, int $number): int
    {
        if ($language !== 'ar') {
            return $number === 1 ? 0 : 1;
        }
        $rest = $number % 100;

        return match (true) {
            $number >= 0 && $number <= 2 => $number,
            $rest >= 3 && $rest <= 10    => 3,
            $rest >= 11                  => 4,
            default                      => 5,
        };
    }

    /** @return string|array<int,string>|null */
    private static function find(string $key): string|array|null
    {
        // Most strings have no words of their own: the language is asked for only when one has.
        if (! isset(self::$words['en'][$key]) && ! isset(self::$words['ar'][$key])) {
            return null;
        }

        return self::$words[self::language()][$key] ?? null;
    }

    public static function text(mixed $translation, mixed $text): mixed
    {
        $words = self::find(WordsList::key('', (string) $text));

        return is_string($words) ? $words : $translation;
    }

    public static function textInContext(mixed $translation, mixed $text, mixed $context): mixed
    {
        $words = self::find(WordsList::key((string) $context, (string) $text));

        return is_string($words) ? $words : $translation;
    }

    public static function plural(mixed $translation, mixed $single, mixed $plural, mixed $number): mixed
    {
        return self::pluralInContext($translation, $single, $plural, $number, '');
    }

    public static function pluralInContext(mixed $translation, mixed $single, mixed $plural, mixed $number, mixed $context): mixed
    {
        $words = self::find(WordsList::key((string) $context, (string) $single, (string) $plural));

        return is_array($words) ? $words[self::form(self::language(), absint($number))] ?? $translation : $translation;
    }

    /** A script's translations, read from its file. */
    public static function script(mixed $translations, mixed $file, mixed $handle, mixed $domain): mixed
    {
        return $domain === StringScanner::DOMAIN && is_string($translations) ? self::json($translations) : $translations;
    }

    /** A script with no file of translations, as every one in English: the staff's words are all it gets. */
    public static function scriptWithoutFile(mixed $translations, mixed $file, mixed $handle, mixed $domain): mixed
    {
        return $domain === StringScanner::DOMAIN && $translations === null && $file === false && (self::$words[self::language()] ?? []) !== []
            ? self::json('') : $translations;
    }

    private static function json(string $json): string
    {
        $language = self::language();
        $data     = json_decode($json, true);
        $data     = is_array($data) ? $data : [];
        $in       = isset($data['locale_data'][StringScanner::DOMAIN]) ? StringScanner::DOMAIN : 'messages';
        $messages = (array) ($data['locale_data'][$in] ?? []);
        $forms    = $language === 'ar' ? 6 : 2;

        $messages[''] ??= [
            'domain'       => $in,
            'lang'         => $language,
            'plural-forms' => $language === 'ar'
                ? 'nplurals=6;plural=(n==0?0:n==1?1:n==2?2:n%100>=3&&n%100<=10?3:n%100>=11?4:5);'
                : 'nplurals=2;plural=(n!=1);',
        ];
        foreach (self::$words[$language] ?? [] as $key => $words) {
            $at     = explode('|c|', (string) $key, 2);
            $text   = explode('|n|', end($at), 2);
            $id     = (count($at) === 2 ? $at[0] . "\4" : '') . $text[0];
            $before = array_values((array) ($messages[$id] ?? []));
            if (is_string($words)) {
                $messages[$id] = [$words];
                continue;
            }
            for ($form = 0, $list = []; $form < $forms; $form++) {
                $list[] = $words[$form] ?? $before[$form] ?? ($form === 0 ? $text[0] : $text[1] ?? $text[0]);
            }
            $messages[$id] = $list;
        }
        $data['locale_data'][$in] = $messages;

        return (string) wp_json_encode($data);
    }

    /** @return array<string,array<string,string|array<int,string>>> */
    public static function kept(): array
    {
        return self::valid(get_option(self::OPTION, []));
    }

    /** @return array{user:int,time:int,back:bool}|null The last change of a string in a language. */
    public static function last(string $language, string $key): ?array
    {
        $log = get_option(self::LOG, []);
        $row = is_array($log) ? $log[$language][$key] ?? null : null;

        return is_array($row) && count($row) === 3 ? ['user' => (int) $row[0], 'time' => (int) $row[1], 'back' => (bool) $row[2]] : null;
    }

    /**
     * Keeps words for a string in one language, or with '' or none takes it back to the shipped ones. They are trusted
     * to have passed WordsRules. Returns whether anything changed.
     *
     * @param string|array<int,string> $words
     */
    public static function set(string $language, string $key, string|array $words): bool
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            return false;
        }
        // Two staff saving at once each read the whole list and write it back: one at a time, from the list as it is now.
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'store_words', 0, 64);
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        try {
            if (! \MizzeySite\Storefront\Preview::holding()) {
                foreach (['alloptions', self::OPTION, self::LOG] as $cached) {
                    wp_cache_delete($cached, 'options');
                }
            }

            return self::write($language, $key, $words);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** @param string|array<int,string> $words */
    private static function write(string $language, string $key, string|array $words): bool
    {
        $kept = self::kept();
        $was  = $kept[$language][$key] ?? '';
        unset($kept[$language][$key]);
        $kept[$language][$key] = $words;
        $kept                  = self::valid($kept);
        $is                    = $kept[$language][$key] ?? '';
        if ($was === $is) {
            return false;
        }
        update_option(self::OPTION, $kept, true);
        $log                  = get_option(self::LOG, []);
        $log                  = is_array($log) ? $log : [];
        $log[$language][$key] = [get_current_user_id(), time(), $is === ''];
        update_option(self::LOG, $log, false);
        if (\MizzeySite\Storefront\Preview::holding()) {
            return true; // Nothing was written: no page changes, and this request keeps its words.
        }
        self::$words = $kept;
        self::hook();
        // An option's change drops the stored pages (PageCachePurge); asked for here too, so it never hangs on that list.
        \MizzeySite\Performance\PageCachePurge::purge();

        return true;
    }
}
