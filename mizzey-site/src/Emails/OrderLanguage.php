<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * Runs work in an order's language: WPML's language (the order's `wpml_language`, which WooCommerce Multilingual keeps)
 * and the WordPress locale are switched before it and restored after, as they were found.
 *
 * See specs/021-emails.
 */
final class OrderLanguage
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function during(\WC_Order $order, callable $work)
    {
        return self::in((string) $order->get_meta('wpml_language'), $work);
    }

    /**
     * Runs work in a language, and gives the switch back after it. An empty language leaves the one of the moment.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function in(string $language, callable $work)
    {
        $locale = (string) (((array) apply_filters('wpml_active_languages', null, ['skip_missing' => 0]))[$language]['default_locale'] ?? '');
        if ($language !== '') {
            do_action('wpml_switch_language', $language);
        }
        $switched = $locale !== '' && switch_to_locale($locale);
        self::ready();
        try {
            return $work();
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
            if ($language !== '') {
                // Null gives our switch back. Naming the language found would add another one: WooCommerce
                // Multilingual, which has made its own switch around its emails, would then give back ours, and the
                // rest of the request would stay in this language.
                do_action('wpml_switch_language', null);
            }
        }
    }

    /** Makes the words and the calendar of the language just switched to ready to use. */
    private static function ready(): void
    {
        self::words();
        self::calendar();
    }

    /**
     * Lets every word list that is held as empty load again when it is next asked for. WPML keeps the lists of each
     * language and gives them back on a switch. Lists kept while WordPress was in English come back empty as the
     * Arabic ones, and an Arabic email later in the same request was then written in English.
     */
    private static function words(): void
    {
        foreach ((array) ($GLOBALS['l10n'] ?? []) as $domain => $list) {
            if ('default' !== $domain && $list instanceof \NOOP_Translations) {
                unset($GLOBALS['l10n'][$domain]);
            }
        }
    }

    /**
     * Fills the month and day names of the language of the moment before a date is written. WPML's switch leaves a
     * locale whose names load only when one is first asked for, and WordPress's date functions write English months
     * while those names are still empty (the Arabic data ready date read "24 December 2026").
     */
    private static function calendar(): void
    {
        $locale = $GLOBALS['wp_locale'] ?? null;
        if (is_object($locale) && method_exists($locale, 'get_month')) {
            $locale->get_month(1);
        }
    }
}
