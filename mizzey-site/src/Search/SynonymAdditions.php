<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * "Suggested additions" on WooCommerce > Search synonyms: words shoppers searched that found nothing and that are close
 * to a word of the catalogue or to a form on the list, each with one button to add it and one to ignore it (SRCH-06,
 * SRCH-07; the owner's ruling of 30 November 2026).
 *
 * A help for the curated list, and only that: nothing is applied without a press (Annex A section 1.2), and it is no
 * report: a word is shown alone, with no count, date, order of popularity or export, and never the search it came from.
 *
 * - **Where they come from**: the searches of the last 90 days that found nothing (SRCH-08), word by word: letters, four
 *   or more, not a word of the catalogue and not on the list already.
 * - **What they are close to**: the nearest word, in the same script, of the published products' names, brands and
 *   categories in either language, or of the list: one letter apart for words of four or five letters, two for longer.
 * - **When**: once a day in the background (Action Scheduler), over a bounded number of searches and words; never on a
 *   shopper's request. What is kept is the pairs to show, fifty at most, and the words ignored.
 *
 * Register ids: SRCH-06, SRCH-07. See specs/058-search, AC-9.
 */
final class SynonymAdditions
{
    public const HOOK    = 'mizzey_search_additions_daily';
    public const FOUND   = 'mizzey_search_additions';
    public const IGNORED = 'mizzey_search_additions_ignored';
    public const ACTION  = 'mizzey_search_addition';
    public const SHOWN   = 50;
    private const DAYS     = 90;
    private const SEARCHES = 1000;
    private const WORDS    = 500;
    private const CATALOGUE = 20000;
    private const PART     = 1000;
    private const KEPT     = 2000;
    private const LONGEST  = 30;

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'schedule']);
        add_action(self::HOOK, [self::class, 'find']);
        add_action('admin_post_' . self::ACTION, [self::class, 'answer']);
    }

    /** Once a day in the background, from the first time staff open the administration. */
    public static function schedule(): void
    {
        if (! wp_doing_ajax() && function_exists('as_has_scheduled_action') && ! as_has_scheduled_action(self::HOOK, [], SearchIndex::GROUP)) {
            as_schedule_recurring_action(time() + MINUTE_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, [], SearchIndex::GROUP);
        }
    }

    /** Finds the pairs again and keeps them. */
    public static function find(): void
    {
        $listed  = self::listed();
        $known   = self::catalogue();
        $ignored = array_flip(self::ignored());
        $asked   = array_diff_key(self::searched(), $known, $listed, $ignored);
        update_option(self::FOUND, self::pairs(array_map('strval', array_keys(array_slice($asked, 0, self::WORDS, true))), $known, $listed), false);
    }

    /**
     * The words of the searches that found nothing.
     *
     * @return array<string,true>
     */
    private static function searched(): array
    {
        if (get_option(ProductSearch::LOG_SCHEMA) !== ProductSearch::LOG_VERSION) {
            return [];
        }
        global $wpdb;
        $terms = (array) $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT normalised FROM %i WHERE results = 0 AND searched_at >= %d GROUP BY normalised ORDER BY COUNT(*) DESC, normalised ASC LIMIT %d',
            ProductSearch::logTable(),
            time() - self::DAYS * DAY_IN_SECONDS,
            self::SEARCHES
        ));
        $out = [];
        foreach ($terms as $term) {
            $out += self::wordsOf((string) $term);
        }

        return $out;
    }

    /**
     * The words of the published products' names, brands and categories, in either language.
     *
     * @return array<string,true>
     */
    private static function catalogue(): array
    {
        if (! SearchIndex::bilingual()) {
            return [];
        }
        global $wpdb;
        $out   = [];
        $after = 0;
        do {
            $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT mzs.product_id, mzs.title, mzs.terms, mzs.other_title, mzs.other_terms FROM %i mzs JOIN {$wpdb->posts} p ON p.ID = mzs.product_id WHERE p.post_status = 'publish' AND mzs.product_id > %d ORDER BY mzs.product_id LIMIT %d", SearchIndex::table(), $after, self::PART), ARRAY_N); // phpcs:ignore WordPress.DB
            foreach ($rows as $row) {
                $after = (int) array_shift($row);
                $out  += self::wordsOf(implode(' ', $row));
            }
        } while (count($rows) === self::PART && count($out) < self::CATALOGUE);

        return array_slice($out, 0, self::CATALOGUE, true);
    }

    /** @return array<string,true> The list's forms of one word. */
    private static function listed(): array
    {
        $out = [];
        foreach (Synonyms::groups() as $forms) {
            foreach ($forms as $form) {
                $out += str_contains($form, ' ') ? [] : [$form => true];
            }
        }

        return $out;
    }

    /**
     * The words of a normalised text that can be a misspelling: letters, four or more. A number, or a word with a digit,
     * may be a telephone or an order number and is never shown.
     *
     * @return array<string,true>
     */
    public static function wordsOf(string $text): array
    {
        preg_match_all('/(?<![\p{L}\p{N}])\p{L}{4,' . self::LONGEST . '}(?![\p{L}\p{N}])/u', $text, $m);

        return array_fill_keys($m[0], true);
    }

    /**
     * Each word with the nearest word of the same script: of the list or of the catalogue, the list first when equal.
     *
     * @param list<string>         $words
     * @param array<string,true> $known
     * @param array<string,true> $listed
     * @return list<array{word:string,near:string}>
     */
    public static function pairs(array $words, array $known, array $listed): array
    {
        $code = new class () {
            /** @var array<string,string> */
            private array $bytes = [];

            /** A text with each letter as one byte, so letters and not bytes are counted; empty past 255 letters. */
            public function of(string $text): string
            {
                $out = '';
                foreach (mb_str_split($text) as $letter) {
                    if (! isset($this->bytes[$letter]) && count($this->bytes) >= 255) {
                        return '';
                    }
                    $out .= $this->bytes[$letter] ??= chr(count($this->bytes) + 1);
                }

                return $out;
            }
        };
        $to = [];
        foreach ([$listed, array_diff_key($known, $listed)] as $from) {
            foreach (array_keys($from) as $near) {
                $coded = $code->of((string) $near);
                if (strlen($coded) >= 3) {
                    $to[Synonyms::script((string) $near)][strlen($coded)][$coded] = (string) $near;
                }
            }
        }
        $out = [];
        foreach ($words as $word) {
            $coded  = $code->of($word);
            $length = strlen($coded);
            $best   = $length >= 6 ? 3 : 2;
            $near   = '';
            foreach (range(1 - $best, $best - 1) as $by) {
                foreach ($to[Synonyms::script($word)][$length + $by] ?? [] as $other => $text) {
                    $apart = levenshtein($coded, (string) $other);
                    if ($apart > 0 && ($apart < $best || ($apart === $best && $near !== '' && isset($listed[$text]) && ! isset($listed[$near])))) {
                        $best = $apart;
                        $near = $text;
                    }
                }
            }
            if ($near !== '') {
                $out[] = ['word' => $word, 'near' => $near];
            }
            if (count($out) === self::SHOWN) {
                break;
            }
        }
        usort($out, static fn (array $a, array $b): int => $a['word'] <=> $b['word']); // Never by how often it was searched.

        return $out;
    }

    /** @return list<string> */
    private static function ignored(): array
    {
        return array_values(array_map('strval', (array) get_option(self::IGNORED, [])));
    }

    /** @return list<array{word:string,near:string}> The pairs still to answer: not on the list since, not ignored. */
    public static function open(): array
    {
        $done = self::listed() + array_fill_keys(self::ignored(), true);

        return array_values(array_filter((array) get_option(self::FOUND, []), static fn ($p): bool => is_array($p) && isset($p['word'], $p['near']) && ! isset($done[$p['word']])));
    }

    /** The list on the screen. */
    public static function show(): void
    {
        $said = isset($_GET['addition']) ? sanitize_key((string) $_GET['addition']) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $word = isset($_GET['word']) ? sanitize_text_field(wp_unslash($_GET['word'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $says = [
            /* translators: %s: a word. */
            'add'    => __('Added to the list: %s', 'mizzey-site'),
            /* translators: %s: a word. */
            'ignore' => __('Ignored, and not shown again: %s', 'mizzey-site'),
            /* translators: %s: a word. */
            'gone'   => __('No longer suggested, so nothing was changed: %s', 'mizzey-site'),
        ];
        if (isset($says[$said])) {
            printf('<div class="notice notice-success" role="status"><p>%s</p></div>', esc_html(sprintf($says[$said], $word)));
        }
        printf('<h2 id="mizzey-additions">%s</h2>', esc_html__('Suggested additions', 'mizzey-site'));
        $open = self::open();
        if ($open === []) {
            printf('<p>%s</p>', esc_html__('Nothing to suggest now. The store looks once a day for searched words that found nothing and are close to a word it knows.', 'mizzey-site'));

            return;
        }
        printf('<p>%s</p>', esc_html__('Searched words that found nothing and are close to a word the store knows. Nothing is added until you press Add. Save your changes to the list first.', 'mizzey-site'));
        printf('<table class="widefat striped" aria-labelledby="mizzey-additions"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>', esc_html__('Searched word', 'mizzey-site'), esc_html__('Close to', 'mizzey-site'), esc_html__('Your answer', 'mizzey-site'));
        $listed = self::listed();
        foreach (array_slice($open, 0, self::SHOWN) as $pair) {
            /* translators: %s: a form of a group. */
            $to = isset($listed[$pair['near']]) ? sprintf(__('the group of "%s"', 'mizzey-site'), Synonyms::called($pair['near'])) : $pair['near'];
            printf('<tr><th scope="row"><bdi>%s</bdi></th><td><bdi>%s</bdi></td><td><form method="post" action="%s" class="mizzey-addition">', esc_html($pair['word']), esc_html($to), esc_url(admin_url('admin-post.php')));
            printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="word" value="%s">', esc_attr(self::ACTION), esc_attr($pair['word']));
            wp_nonce_field(self::nonce($pair['word']), '_wpnonce', true);
            /* translators: 1: a searched word, 2: the word or group it would be added to. */
            $add = sprintf(__('Add %1$s to %2$s', 'mizzey-site'), $pair['word'], $to);
            /* translators: %s: a searched word. */
            $ignore = sprintf(__('Ignore %s', 'mizzey-site'), $pair['word']);
            printf('<button type="submit" class="button button-primary" name="answer" value="add" aria-label="%s">%s</button> ', esc_attr($add), esc_html__('Add', 'mizzey-site'));
            printf('<button type="submit" class="button" name="answer" value="ignore" aria-label="%s">%s</button></form></td></tr>', esc_attr($ignore), esc_html__('Ignore', 'mizzey-site'));
        }
        echo '</tbody></table>';
    }

    public static function nonce(string $word): string
    {
        return implode('_', [self::ACTION, md5($word)]);
    }

    /** The answer to one pair: what it is added to is read from the pairs kept, never from the request. */
    public static function answer(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to change the search synonyms.', 'mizzey-site'), '', ['response' => 403]);
        }
        $word = isset($_POST['word']) ? sanitize_text_field(wp_unslash($_POST['word'])) : '';
        check_admin_referer(self::nonce($word));
        $answer = isset($_POST['answer']) ? sanitize_key(wp_unslash($_POST['answer'])) : '';
        Synonyms::back(['addition' => self::take($word, $answer), 'word' => rawurlencode($word)]);
    }

    /** Adds or ignores a pair still open. Returns what was done: add, ignore, or gone. */
    public static function take(string $word, string $answer): string
    {
        return Synonyms::alone(static fn (): string => self::answered($word, $answer));
    }

    private static function answered(string $word, string $answer): string
    {
        foreach (self::open() as $pair) {
            if ($pair['word'] !== $word || ! in_array($answer, ['add', 'ignore'], true)) {
                continue;
            }
            if ($answer === 'add') {
                Synonyms::add($word, $pair['near']);
            } else {
                update_option(self::IGNORED, array_slice(array_merge(self::ignored(), [$word]), -self::KEPT), false);
            }

            return $answer;
        }

        return 'gone';
    }
}
