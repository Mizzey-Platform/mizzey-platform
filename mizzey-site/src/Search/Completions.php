<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * The completions the search field suggests as one types (SRCH-03; spec 066 slice 8, C1-Menus-Desktop 3 and
 * C1-Menus-Phone 4: "colla" + "gen peptides").
 *
 * - **What they are made of**: only what the store already holds, never one visitor's searches: phrases of the
 *   store's product names that start with the words typed, cut at a word boundary, two to four words long; the
 *   category and brand names; and the first form of each group of the staff's list in the script typed, never its
 *   other forms, which may be misspellings (SRCH-07). In the store's
 *   language, Arabic as written (Normalise compares; the words shown are the store's own). When none of its names
 *   holds what was typed, in the language typed: the same phrases of the translations of its products, categories and
 *   brands, which its search finds too (SRCH-06a).
 * - **Their order**: by how many products in stock each completion finds with the store's own search
 *   (ProductSearch::condition), so a completion that finds nothing is never offered; five at most. A product hidden
 *   from search is neither read nor counted.
 * - **Close searches** (SRCH-05, C1-Search-Desktop 7): the same completions, of the longest leading part of a search
 *   that found nothing. By prefix only: no other comparison of spellings is made (AC-3; Annex A section 1.2).
 * - **What a question costs**: a few queries, however long it is and whether it finds anything or not, and never the
 *   catalogue read into PHP: names are read by what they hold, NAMES at most, and products are counted in the database.
 *
 * Register ids: SRCH-03, SRCH-06a. See specs/058-search, AC-5 (as changed by spec 066 slice 8).
 */
final class Completions
{
    public const LIMIT = 5;
    /** How many phrases are counted, at most, for one question. */
    private const COUNTED = 12;
    /** How many product names are read for one question. */
    private const NAMES = 300;
    /** How many letters of a search with no result are read for its close searches. */
    private const CLOSE_LETTERS = 40;
    /** How many phrases of all its leading parts are counted, at most. */
    private const CLOSE_COUNTED = 60;
    private const WORDS_MIN = 2;
    private const WORDS_MAX = 4;

    /** @var array<string,mixed> What one request has already read: names, term names and counts. */
    private static array $read = [];

    /**
     * The close searches of a search that found nothing: the completions of its longest leading part, of two letters
     * or more, that has any, best first.
     *
     * @return list<array{term:string,count:int}>
     */
    public static function close(string $typed, int $limit): array
    {
        $part  = mb_substr(implode(' ', array_column(self::tokens(mb_substr($typed, 0, 200)), 'norm')), 0, self::CLOSE_LETTERS);
        $parts = [];
        for (; mb_strlen(str_replace(' ', '', $part)) >= 2; $part = mb_substr($part, 0, -1)) {
            $parts[trim($part)] = explode(' ', trim($part));
        }
        if ([] === $parts) {
            return [];
        }
        // The names that hold the longest part first, in one reading: no part is asked for by itself.
        $read = [];
        foreach ([0, 1] as $other) {
            $read[$other] = [self::tokenised(self::names(array_map('strval', array_keys($parts)), (bool) $other, true)), self::tokenised(self::termNames((bool) $other))];
        }
        // The longest part that has phrases is counted, then, when none of them is in stock, the shorter ones together.
        $sets = [];
        $seen = [];
        foreach ($parts as $part => $words) {
            $found = self::found($words, static fn (int $other): array => $read[$other]);
            if ([] === array_diff_key($found, $seen)) {
                continue; // Nothing, or what a longer part has and its counts answer.
            }
            $seen       += $found;
            $sets[$part] = $found;
            if (count($sets) === 1) {
                $out = self::closest((string) $part, $found, $limit, count($read[0][0]));
                if ([] !== $out) {
                    return $out;
                }
            }
            if (count($seen) >= self::CLOSE_COUNTED) {
                break;
            }
        }
        self::counts(array_map('strval', array_keys($seen)));
        foreach ($sets as $part => $found) {
            $out = self::closest((string) $part, $found, $limit, count($read[0][0]));
            if ([] !== $out) {
                return $out;
            }
        }

        return [];
    }

    /**
     * The completions of a part of a search, from the phrases found for it; when more names than are read hold it, from
     * the names its own question reads.
     *
     * @param array<int|string,string> $found
     * @return list<array{term:string,count:int}>
     */
    private static function closest(string $part, array $found, int $limit, int $names): array
    {
        $out = self::ranked($found, $limit);

        return [] === $out || $names < self::NAMES ? $out : (self::of($part, $limit) ?: $out);
    }

    /**
     * The completions of what was typed, best first.
     *
     * @return list<array{term:string,count:int}>
     */
    public static function of(string $typed, int $limit = self::LIMIT): array
    {
        $words = self::tokens($typed);
        if ([] === $words || mb_strlen(implode('', array_column($words, 'norm'))) < 2) {
            return [];
        }
        $typed = array_column($words, 'norm');

        return self::ranked(self::found($typed, static fn (int $other): array => [self::tokenised(self::names([$typed[0]], (bool) $other)), self::tokenised(self::termNames((bool) $other))]), $limit);
    }

    /**
     * The phrases that complete the words typed, those seen most often first, then the shorter: COUNTED at most.
     *
     * @param list<string> $typed Normalised.
     * @param callable(int): array{0:list<list<array{norm:string,display:string}>>,1:list<list<array{norm:string,display:string}>>} $read
     *        The product names and the category and brand names, of the store's own language (0) or the other (1).
     * @return array<int|string,string> By the phrase normalised, as the store writes it.
     */
    private static function found(array $typed, callable $read): array
    {
        $own   = implode(' ', $typed);
        $found = []; // normalised phrase => [display, times seen]
        $add   = static function (array $tokens, bool $product) use (&$found, $own, $typed): void {
            foreach (self::phrases($tokens, $typed, $product) as [$norm, $display]) {
                if ('' !== $norm && $norm !== $own) {
                    $found[$norm] = [$found[$norm][0] ?? $display, ($found[$norm][1] ?? 0) + 1];
                }
            }
        };
        foreach ([0, 1] as $other) {
            [$names, $terms] = $read($other);
            foreach ($names as $tokens) {
                $add($tokens, true);
            }
            foreach ($terms as $tokens) {
                $add($tokens, false);
            }
            if ([] !== $found) {
                break; // The store's own language has them: the other's are not mixed in.
            }
        }
        foreach (Synonyms::offered(Synonyms::script($own), $typed[0]) as $form) {
            $add(self::tokens($form), false);
        }
        uksort($found, static fn ($a, $b): int => [$found[$b][1], mb_strlen((string) $a)] <=> [$found[$a][1], mb_strlen((string) $b)]);

        return array_map(static fn (array $phrase): string => $phrase[0], array_slice($found, 0, self::COUNTED, true));
    }

    /**
     * Those of the phrases that find a product in stock, the most products first.
     *
     * @param array<int|string,string> $found
     * @return list<array{term:string,count:int}>
     */
    private static function ranked(array $found, int $limit): array
    {
        $out    = [];
        $counts = [] === $found ? [] : self::counts(array_map('strval', array_keys($found)));
        foreach ($found as $norm => $display) {
            $count = $counts[$norm] ?? 0;
            if ($count > 0) {
                $out[] = ['term' => $display, 'count' => $count];
            }
        }
        usort($out, static fn (array $a, array $b): int => [$b['count'], mb_strlen($a['term'])] <=> [$a['count'], mb_strlen($b['term'])]);

        return array_slice($out, 0, $limit);
    }

    /**
     * @param list<string> $names
     * @return list<list<array{norm:string,display:string}>>
     */
    private static function tokenised(array $names): array
    {
        return array_map(static fn (string $name): array => self::tokens($name), $names);
    }

    /**
     * A searched term in the store's own writing, when it equals a completion the store would offer, compared
     * normalised: a phrase of a product's name, a category or brand name, or a group's first form on the staff's list, finding a
     * product in stock. Otherwise empty: the words are a visitor's, and may be about a person.
     */
    public static function own(string $term): string
    {
        return self::owned([$term])[0];
    }

    /**
     * The same for several terms, in the same few queries as one.
     *
     * @param list<string> $terms
     * @return list<string>
     */
    public static function owned(array $terms): array
    {
        $same = static function (string $norm, array $names, bool $product): string {
            foreach ($names as $tokens) {
                foreach (self::phrases($tokens, [explode(' ', $norm)[0]], $product) as [$phrase, $display]) {
                    if ($phrase === $norm) {
                        return $display;
                    }
                }
            }

            return '';
        };
        $norms = array_map([Normalise::class, 'text'], array_values($terms));
        $own   = [];
        $left  = [];
        $named = [] === $norms ? [] : self::tokenised(self::termNames());
        foreach (array_unique($norms) as $norm) {
            if (mb_strlen(str_replace(' ', '', $norm)) < 2) {
                continue;
            }
            $own[$norm] = $same($norm, $named, false);
            if ('' === $own[$norm]) {
                $own[$norm] = $same($norm, self::tokenised(Synonyms::offered(Synonyms::script($norm), explode(' ', $norm)[0])), false);
            }
            if ('' === $own[$norm] && str_contains($norm, ' ')) {
                $left[] = $norm; // A phrase of a product's name is two words or more.
            }
        }
        foreach (self::namesWith($left) as $norm => $names) {
            $own[$norm] = $same((string) $norm, self::tokenised($names), true);
        }
        $own    = array_filter($own, 'strlen');
        $counts = self::counts(array_map('strval', array_keys($own)), true);

        return array_map(static fn (string $norm): string => ($counts[$norm] ?? 0) > 0 ? $own[$norm] : '', $norms);
    }

    /**
     * A text's words as written (lower case, punctuation at their ends taken off) and as compared (normalised).
     *
     * @return list<array{norm:string,display:string}>
     */
    public static function tokens(string $text): array
    {
        $out = [];
        foreach (preg_split('/\s+/u', trim(html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?: [] as $word) {
            $norm = Normalise::text($word);
            if ('' === $norm) {
                continue;
            }
            $out[] = ['norm' => $norm, 'display' => mb_strtolower((string) preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $word), 'UTF-8')];
        }

        return $out;
    }

    /**
     * The phrases of a name that complete the words typed: they start with the typed words (the last one may be the
     * start of a word). From a product name, two to four words; from a category, a brand or a list form, the rest of
     * the name, up to four words.
     *
     * @param list<array{norm:string,display:string}> $tokens
     * @param list<string>                             $typed
     * @return list<array{0:string,1:string}>
     */
    public static function phrases(array $tokens, array $typed, bool $product): array
    {
        $k   = count($typed);
        $n   = count($tokens);
        $out = [];
        for ($i = 0; $i + $k <= $n; $i++) {
            $match = true;
            for ($j = 0; $j < $k - 1; $j++) {
                if ($tokens[$i + $j]['norm'] !== $typed[$j]) {
                    $match = false;
                    break;
                }
            }
            if (! $match || ! str_starts_with($tokens[$i + $k - 1]['norm'], $typed[$k - 1])) {
                continue;
            }
            $most = max($product ? 0 : $k, min(self::WORDS_MAX, $n - $i));
            for ($length = $product ? max(self::WORDS_MIN, $k) : $most; $length <= $most; $length++) {
                $slice   = array_slice($tokens, $i, $length);
                $out[]   = [implode(' ', array_column($slice, 'norm')), implode(' ', array_column($slice, 'display'))];
            }
        }

        return $out;
    }

    /**
     * The names of products in the request's language that hold the last of these (normalised), NAMES at most; or, of
     * the other language, the names of their translations that do.
     *
     * @param list<string> $holding
     * @param bool         $start Each the start of the one before it: the names that hold the longest come first, from the
     *                            start of a word.
     * @return list<string>
     */
    private static function names(array $holding, bool $other = false, bool $start = false): array
    {
        global $wpdb;
        $language = self::language();
        $key      = implode(':', ['names', $language, (int) $other, (int) $start, ...$holding]);
        if (isset(self::$read[$key])) {
            return self::$read[$key];
        }
        $like  = $wpdb->prepare('mzs.title LIKE %s', '%' . $wpdb->esc_like((string) end($holding)) . '%');
        $order = '';
        if ($start) {
            // As bytes: what is compared is normalised on both sides.
            $cases = '';
            foreach ($holding as $i => $part) {
                $cases .= $wpdb->prepare(' WHEN INSTR(CAST(CONCAT(%s, mzs.title) AS BINARY), %s) > 0 THEN %d', ' ', ' ' . $part, $i);
            }
            $order = $wpdb->prepare(" ORDER BY (CASE {$cases} ELSE %d END)", count($holding)); // phpcs:ignore WordPress.DB
        }
        if ($other) {
            return self::$read[$key] = self::translatedNames($like, $order, $language);
        }
        $where = ('' !== $language ? $wpdb->prepare(' AND mzs.language = %s', $language) : '') . self::searchable();

        return self::$read[$key] = array_map('strval', (array) $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT p.post_title FROM %i mzs JOIN {$wpdb->posts} p ON p.ID = mzs.product_id WHERE p.post_type = 'product' AND p.post_status = 'publish' AND {$like}{$where}{$order} LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            SearchIndex::complete() ? SearchIndex::namesTable() : SearchIndex::table(),
            self::NAMES
        )));
    }

    /**
     * A few names, of products in the request's language, that hold each of these phrases as whole words: one query for
     * all of them, with one row of an answer.
     *
     * @param list<string> $phrases Normalised.
     * @return array<string,list<string>>
     */
    private static function namesWith(array $phrases): array
    {
        if ([] === $phrases) {
            return [];
        }
        global $wpdb;
        $where = ('' !== self::language() ? $wpdb->prepare(' AND mzs.language = %s', self::language()) : '') . self::searchable();
        $holds = array_map(static fn (string $phrase): string => $wpdb->prepare('INSTR(CAST(CONCAT(%s, mzs.title, %s) AS BINARY), %s) > 0', ' ', ' ', sprintf(' %s ', $phrase)), $phrases);
        $sums  = implode(', ', array_map(static fn (int $i): string => $wpdb->prepare("GROUP_CONCAT(CASE WHEN {$holds[$i]} THEN p.post_title END SEPARATOR %s) AS %i", "\n", 'n' . $i), array_keys($holds)));
        $row   = (array) $wpdb->get_row(sprintf("SELECT %s FROM %s mzs JOIN {$wpdb->posts} p ON p.ID = mzs.product_id WHERE p.post_type = 'product' AND p.post_status = 'publish'%s", $sums, SearchIndex::complete() ? SearchIndex::namesTable() : SearchIndex::table(), $where), ARRAY_A); // phpcs:ignore WordPress.DB
        $out   = [];
        foreach ($phrases as $i => $phrase) {
            $names = explode("\n", (string) ($row['n' . $i] ?? ''));
            // The database keeps the first 1,024 letters or so of the list: the name it cut is left out.
            $out[$phrase] = count($names) > 1 && strlen((string) $row['n' . $i]) > 1000 ? array_slice($names, 0, -1) : $names;
        }

        return $out;
    }

    /**
     * The names in the other language that hold these words, of products the request's language shows. Two queries, so
     * neither depends on how well the engine joins the index to itself.
     *
     * @return list<string>
     */
    private static function translatedNames(string $like, string $order, string $language): array
    {
        if ('' === $language || ! SearchIndex::bilingual()) {
            return [];
        }
        global $wpdb;
        $table = SearchIndex::complete() ? SearchIndex::namesTable() : SearchIndex::table();
        $found = (array) $wpdb->get_results($wpdb->prepare("SELECT p.post_title, mzs.trid FROM %i mzs JOIN {$wpdb->posts} p ON p.ID = mzs.product_id WHERE p.post_type = 'product' AND p.post_status = 'publish' AND mzs.trid > 0 AND mzs.language <> %s AND {$like}{$order} LIMIT %d", $table, $language, self::NAMES)); // phpcs:ignore WordPress.DB
        $in    = implode(',', SearchText::ids(array_column($found, 'trid')));
        $where = $wpdb->prepare(' AND mzs.language = %s', $language) . self::searchable();
        $shown = '' === $in ? [] : array_map('intval', (array) $wpdb->get_col("SELECT mzs.trid FROM {$table} mzs JOIN {$wpdb->posts} p ON p.ID = mzs.product_id WHERE p.post_type = 'product' AND p.post_status = 'publish' AND mzs.trid IN ({$in}){$where}")); // phpcs:ignore WordPress.DB

        return array_values(array_column(array_filter($found, static fn (object $name): bool => in_array((int) $name->trid, $shown, true)), 'post_title'));
    }

    /** @return array<int,array<string,mixed>> Every category and brand, read once in a request (SearchText::terms). */
    public static function terms(): array
    {
        return self::$read['all terms'] ??= SearchText::terms();
    }

    /** @return list<string> The category and brand names of the request's language, or their translations'. */
    private static function termNames(bool $other = false): array
    {
        $key = implode(' ', ['terms', self::language(), (int) $other]);
        if (isset(self::$read[$key])) {
            return self::$read[$key];
        }
        $out = [];
        foreach ($other ? self::terms() : [] as $term) {
            if ($term['trid'] > 0 && $term['language'] !== self::language()) {
                $out[] = $term['name'];
            }
        }
        foreach ($other ? [] : SearchText::TAXONOMIES as $taxonomy) {
            if (! taxonomy_exists($taxonomy)) {
                continue;
            }
            $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'names', 'number' => 500]);
            $out   = array_merge($out, is_array($terms) ? array_map('strval', $terms) : []);
        }

        return self::$read[$key] = $out;
    }

    /** A product hidden from search is left out, as the results page leaves it out. */
    private static function searchable(): string
    {
        global $wpdb;
        $hidden = (int) (wc_get_product_visibility_term_ids()['exclude-from-search'] ?? 0);

        return $hidden > 0 ? $wpdb->prepare(' AND NOT EXISTS (SELECT 1 FROM %i tr WHERE tr.object_id = p.ID AND tr.term_taxonomy_id = %d)', $wpdb->term_relationships, $hidden) : '';
    }

    /** How many products in stock, in the request's language, the store's search finds for a phrase. */
    public static function count(string $phrase): int
    {
        return self::counts([$phrase])[$phrase];
    }

    /**
     * The same for several phrases, in one query, or two when names do not answer.
     *
     * @param list<string> $phrases
     * @param bool         $each The descriptions are read for each phrase no name answers, and not only when none is.
     * @return array<int|string,int>
     */
    private static function counts(array $phrases, bool $each = false): array
    {
        $language = self::language();
        $key      = static fn (string $phrase): string => implode(':', ['count', $language, $phrase]);
        $asked    = array_values(array_filter($phrases, static fn (string $phrase): bool => ! isset(self::$read[$key($phrase)])));
        if ([] !== $asked && SearchIndex::complete()) {
            [$masks, $sums] = ProductSearch::tally($asked);
            $counts         = self::sums(SearchIndex::namesTable(), $sums, implode(', ', $masks));
            foreach ($asked as $i => $phrase) {
                self::$read[$key($phrase)] = $counts[$i];
            }
            // Only when no name, brand, category or SKU answers are the descriptions read.
            $asked = $each ? array_values(array_filter($asked, static fn (string $phrase): bool => self::$read[$key($phrase)] === 0)) : (array_sum($counts) > 0 ? [] : $asked);
        }
        if ([] !== $asked) {
            $counts = self::sums(SearchIndex::table(), array_map(static fn (string $phrase): string => sprintf('(1 = 1 %s)', ProductSearch::condition($phrase)), $asked));
            foreach ($asked as $i => $phrase) {
                self::$read[$key($phrase)] = $counts[$i];
            }
        }
        $out = [];
        foreach ($phrases as $phrase) {
            $out[$phrase] = self::$read[$key($phrase)];
        }

        return $out;
    }

    /**
     * How many of the products in stock a shopper may find, in the request's language, answer each condition: counted by
     * the database, one row of an answer.
     *
     * @param list<string> $conditions
     * @param string       $masks What each row holds, for conditions of that (ProductSearch::tally).
     * @return list<int>
     */
    private static function sums(string $table, array $conditions, string $masks = ''): array
    {
        global $wpdb;
        $where = ('' !== self::language() ? $wpdb->prepare(' AND mzs.language = %s', self::language()) : '') . self::searchable();
        $from  = $wpdb->prepare("%i mzs JOIN {$wpdb->posts} p ON p.ID = mzs.product_id JOIN {$wpdb->wc_product_meta_lookup} l ON l.product_id = p.ID WHERE p.post_type = 'product' AND p.post_status = 'publish' AND l.stock_status = 'instock'{$where}", $table); // phpcs:ignore WordPress.DB
        if ('' !== $masks) {
            // A limit on each keeps the database from working a row's text, or what it holds, out again for every use of it.
            $from = $wpdb->prepare("(SELECT CAST(CONCAT_WS(' ', '', mzs.title, mzs.terms, mzs.other_title, mzs.other_terms, '') AS BINARY) AS t, CAST(mzs.sku AS BINARY) AS s FROM {$from} LIMIT %d) x", PHP_INT_MAX); // phpcs:ignore WordPress.DB
            $from = $wpdb->prepare("(SELECT {$masks} FROM {$from} LIMIT %d) y", PHP_INT_MAX); // phpcs:ignore WordPress.DB
        }
        $sums = implode(', ', array_map(static fn (int $i): string => $wpdb->prepare("SUM(CASE WHEN {$conditions[$i]} THEN 1 ELSE 0 END) AS %i", 'c' . $i), array_keys($conditions))); // phpcs:ignore WordPress.DB
        $row  = (array) $wpdb->get_row("SELECT {$sums} FROM {$from}", ARRAY_A); // phpcs:ignore WordPress.DB

        return array_map(static fn (int $i): int => (int) ($row['c' . $i] ?? 0), array_keys($conditions));
    }

    private static function language(): string
    {
        return (string) apply_filters('wpml_current_language', null);
    }
}
