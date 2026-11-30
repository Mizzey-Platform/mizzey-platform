<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\StoreWords;

defined('ABSPATH') || exit;

/**
 * One owner for each kind of text (the owner's ruling of 30 November 2026): the store's own sentences are Store words',
 * all else is WPML's. Where WPML's String Translation holds sentences of the store, staff hand them over once, and the
 * Arabic somebody wrote there becomes staff words. Nothing here runs outside the screen.
 *
 * Register ids: SSC-01. See specs/066-stage-2-shop-front.
 */
final class WpmlOverlap
{
    /** @return list<array<string,mixed>> The store's sentences WPML holds, with the Arabic written there. */
    public static function strings(): array
    {
        global $wpdb;
        if (! function_exists('wpml_unregister_string_multi')) {
            return [];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WPML has no function that lists a domain's strings.
        return (array) $wpdb->get_results($wpdb->prepare('SELECT s.id, s.value AS text, s.gettext_context AS context, t.value AS arabic FROM %i s LEFT JOIN %i t ON t.string_id = s.id AND t.language = %s WHERE s.context = %s', $wpdb->prefix . 'icl_strings', $wpdb->prefix . 'icl_string_translations', 'ar', StringScanner::DOMAIN), ARRAY_A);
    }

    /**
     * Unregisters them in WPML. A written Arabic that differs from the shipped one is kept first, unless staff already
     * have words there; one the rules refuse stays in WPML, to be corrected, so nothing written is lost.
     *
     * @return array{kept:int,left:int}
     */
    public static function take(): array
    {
        if (self::strings() === []) {
            return ['kept' => 0, 'left' => 0];
        }
        $at = []; // WPML names a plural's forms: the single, the plural, then "single [plural 2]" and on.
        foreach (WordsList::all() as $row) {
            foreach (array_keys($row['ar']) as $form) {
                $text = $form === 0 ? $row['single'] : ($form === 1 ? $row['plural'] : $row['single'] . sprintf(\WPML_ST_Translations_File_JED::PLURAL_SUFFIX_PATTERN, $form));
                $at[WordsList::key($row['context'], $text)][] = [$row, $form];
            }
        }
        $done = [];
        $kept = 0;
        foreach (self::strings() as $string) {
            $written = (string) $string['arabic'];
            $key     = WordsList::key((string) $string['context'], (string) $string['text']);
            // A sentence that is not on the list keeps its words under its own name.
            $none    = ['key' => $key, 'single' => (string) $string['text'], 'plural' => '', 'ar' => ['']];
            foreach ($written === '' ? [] : $at[$key] ?? [[$none, 0]] as [$row, $form]) {
                $text = WordsRules::clean($written, str_contains($row['single'], "\n"));
                $own  = StoreWords::kept()['ar'][$row['key']] ?? ($row['plural'] !== '' ? [] : '');
                if ($text === $row['ar'][$form] || (is_array($own) ? isset($own[$form]) : $own !== '')) {
                    continue;
                }
                if (WordsRules::problem($text, [$row['ar'][$form], $row['single'], $row['plural']]) !== '') {
                    continue 2;
                }
                $kept += StoreWords::set('ar', $row['key'], is_array($own) ? [$form => $text] + $own : $text) ? 1 : 0;
            }
            $done[] = (int) $string['id'];
        }
        if ($done !== []) {
            wpml_unregister_string_multi($done);
        }

        return ['kept' => $kept, 'left' => count(self::strings())];
    }
}
