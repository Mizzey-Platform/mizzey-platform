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
        $language = (string) $order->get_meta('wpml_language');
        $locale   = (string) (((array) apply_filters('wpml_active_languages', null))[$language]['default_locale'] ?? '');
        if ($language !== '') {
            do_action('wpml_switch_language', $language);
        }
        $switched = $locale !== '' && switch_to_locale($locale);
        self::calendar();
        try {
            return $work();
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
            if ($language !== '') {
                // Null gives our switch back. Naming the language found would add another one: WooCommerce
                // Multilingual, which has made its own switch around its emails, would then give back ours, and the
                // rest of the page would stay in the order's language.
                do_action('wpml_switch_language', null);
            }
        }
    }

    /**
     * Fills the month and day names of the language of the moment before a date is written. WPML's switch leaves a
     * locale whose names load only when one is first asked for, and WordPress's date functions write English months
     * while those names are still empty (the Arabic data ready date read "24 December 2026").
     */
    public static function calendar(): void
    {
        $locale = $GLOBALS['wp_locale'] ?? null;
        if (is_object($locale) && method_exists($locale, 'get_month')) {
            $locale->get_month(1);
        }
    }
}
