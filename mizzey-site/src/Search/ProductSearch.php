<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * The store's product search: Mizzey's own (D-27, D-20 B13), with no external engine and nothing licensed.
 *
 * - **Where it applies.** Every storefront product search: the search results page (WooCommerce's product archive, with
 *   its full filter set, SRCH-04) and the Store API's `search`, which WooCommerce's blocks use. Never the
 *   administration's own searches.
 * - **What it matches** (SRCH-01, SRCH-02, SRCH-06a). The index (`SearchIndex`): name, descriptions, SKUs, brands and
 *   categories, and the name, brands and categories of the product's translation, normalised (`Normalise`): a word in
 *   either language finds the product, shown in the language of the store. Every word of the query must be found, in
 *   one language's text or the other's; the query may also be found in any form the synonym list gives it (`Synonyms`,
 *   SRCH-06, SRCH-07). An exact SKU matches. A word of three letters or fewer is found as a whole word only, so "elf" is
 *   not found in "shelf": an Arabic one also with the article or a letter attached (ال وال بال لل ل ب و), a Latin one
 *   also in its plain plural (s, es); as one types, the last word may be the start of one.
 * - **Its order** (relevance, PLP-15). An exact SKU first, then a name equal to the query, a name starting with it, a
 *   name containing it (whole words first), a name containing a form the list gives it, a brand or category, the rest,
 *   each in the store's language before the same through the translation; then the staff's order, then newest.
 * - **Suggestions as one types** (SRCH-03): `GET mizzey/v1/search/suggest?q=`, from two characters: up to five
 *   completions of the words typed (`Completions`), products and categories or brands, and the address of the full
 *   results; when nothing matches, the popular searches (`PopularSearches`).
 * - **No result** (SRCH-05): the same route, and `emptySuggestions()` for the results page, offer the most stocked
 *   categories and the best sellers, the same for everyone (B13: nothing personal). The `zero_result_search` event is
 *   specs/044's.
 * - **The log** (SRCH-08): each search made on the results page or through the Store API (its first page) is recorded
 *   with its normalised term, language and result count, so a search with no result is told apart; no person, address
 *   or device is recorded. Kept for a year. Suggestions as one types are not recorded.
 *
 * Register ids: SRCH-01, SRCH-02, SRCH-03, SRCH-04, SRCH-05, SRCH-06, SRCH-06a, SRCH-07, SRCH-08, PLP-15.
 * See specs/058-search.
 */
final class ProductSearch
{
    public const LOG_SCHEMA = 'mizzey_search_log_schema';
    public const LOG_VERSION = '1';
    public const SUGGEST    = 'mizzey_suggest';
    private const KEEP_DAYS = 365;
    /** The most letters and words of a suggestion question that are read. */
    private const SUGGEST_LETTERS = 100;
    private const SUGGEST_WORDS   = 8;
    /** A word of this many letters or fewer is found as a whole word only. */
    private const SHORT = 3;

    /** @var array<string,true> Terms logged in this request. */
    private static array $logged = [];

    public static function register(): void
    {
        add_action('init', [self::class, 'installLog'], 1);
        add_filter('posts_join', [self::class, 'join'], 20, 2);
        add_filter('posts_search', [self::class, 'where'], 20, 2);
        add_filter('posts_search_orderby', [self::class, 'orderby'], 20, 2);
        // `the_posts`, not `found_posts`: WordPress skips the count, and its filter, when nothing is found.
        add_filter('the_posts', [self::class, 'logPosts'], 20, 2);
        // A Store API search asks for ids only, which no post filter sees: it is logged from its answer instead.
        add_filter('rest_post_dispatch', [self::class, 'logStoreApi'], 20, 3);
        // The Store API searches with its own `search` variable and its own clause (name or SKU): ours replaces it.
        add_filter('posts_clauses', [self::class, 'storeApiClauses'], 20, 2);
        add_action('rest_api_init', [self::class, 'routes']);
        add_action('mizzey_search_reindex_all', [SearchIndex::class, 'reindexAll']);
    }

    public static function logTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_search_log';
    }

    public static function installLog(): void
    {
        if (get_option(self::LOG_SCHEMA) === self::LOG_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::logTable();
        dbDelta("CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  term varchar(200) NOT NULL,
  normalised varchar(200) NOT NULL,
  language varchar(7) NOT NULL DEFAULT '',
  results int(10) unsigned NOT NULL DEFAULT 0,
  searched_at int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY normalised (normalised(64)),
  KEY searched_at (searched_at)
) " . $wpdb->get_charset_collate() . ';');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            update_option(self::LOG_SCHEMA, self::LOG_VERSION, true);
        }
    }

    /** The term of a storefront product search: WordPress's `s`, or the Store API's `search`. */
    public static function term(\WP_Query $query): string
    {
        $term = trim((string) $query->get('s'));

        return $term !== '' ? $term : trim((string) $query->get('search'));
    }

    /** Whether a query is a storefront product search this class answers. */
    public static function applies(\WP_Query $query): bool
    {
        if (self::term($query) === '' || ! SearchIndex::ready()) {
            return false;
        }
        if (is_admin() && ! wp_doing_ajax()) {
            return false;
        }
        $types = (array) $query->get('post_type');

        return in_array('product', $types, true) || $query->get('wc_query') === 'product_query';
    }

    /**
     * @param mixed $join
     * @param mixed $query
     * @return mixed
     */
    public static function join($join, $query)
    {
        if (! $query instanceof \WP_Query || ! self::applies($query) || trim((string) $query->get('s')) === '') {
            return $join;
        }
        global $wpdb;

        return $join . self::joinClause(self::names($query));
    }

    /** The join to the index, as `mzs`. */
    private static function joinClause(bool $names = false): string
    {
        global $wpdb;

        return $wpdb->prepare(' LEFT JOIN %i mzs ON mzs.product_id = %i.ID ', $names ? SearchIndex::namesTable() : SearchIndex::table(), $wpdb->posts);
    }

    /** Whether a query reads names, brands, categories and SKUs only: a suggestion's, until they do not answer. */
    private static function names(\WP_Query $query): bool
    {
        return $query->get(self::SUGGEST) === 'names' && SearchIndex::complete();
    }

    /** @return list<string> The query and its synonym forms, normalised; the query first. */
    public static function phrases(string $query): array
    {
        $own = Normalise::text($query);

        return array_values(array_filter(array_unique(array_merge([$own], Synonyms::alternatives($query))), 'strlen'));
    }

    /**
     * The search condition: any of the phrases, each with every word found in one of the indexed fields, or an exact
     * SKU.
     *
     * @param mixed $search
     * @param mixed $query
     * @return mixed
     */
    public static function where($search, $query)
    {
        if (! $query instanceof \WP_Query || ! self::applies($query) || trim((string) $query->get('s')) === '') {
            return $search;
        }

        return self::condition(trim((string) $query->get('s')), (bool) $query->get(self::SUGGEST), self::names($query));
    }

    /**
     * The condition for a term: every word of it found, or of a form the list gives each part of it, or its SKU.
     *
     * @param bool $typing The term is still being typed: its last word may be the start of one.
     * @param bool $names  The descriptions are not read: the names table's columns only.
     */
    public static function condition(string $raw, bool $typing = false, bool $names = false): string
    {
        global $wpdb;
        // The shortest texts first: the descriptions are read only for a word the others do not hold.
        $fields = SearchIndex::bilingual() ? ['title', 'terms', 'sku', 'other_title', 'other_terms', 'body'] : ['title', 'terms', 'sku', 'body'];
        $fields = $names ? array_values(array_diff($fields, ['body'])) : $fields;
        $any    = array_filter([self::found($raw, $fields, $typing), $wpdb->prepare('mzs.sku LIKE %s', '% ' . $wpdb->esc_like(mb_strtolower($raw)) . ' %')], 'strlen');

        return sprintf(' %s (%s) ', 'AND', implode(sprintf(' %s ', 'OR'), $any));
    }

    /**
     * Every word of a term, or of a form the list gives each part of it, found in these fields. Each part's forms are
     * asked once, however many parts the list reads: the question grows with the forms, not with their combinations.
     * Empty when there is no word to find.
     *
     * @param list<string> $fields
     */
    private static function found(string $raw, array $fields, bool $typing = false): string
    {
        $own      = Normalise::text($raw);
        $readings = Synonyms::readings($own);
        if ($typing || $readings === []) {
            array_unshift($readings, [['typed' => $own, 'groups' => [], 'forms' => [$own]]]);
        }
        $any = [];
        foreach ($readings as $reading) {
            $all = [];
            foreach ($reading as $i => $segment) {
                $forms = [];
                foreach ($segment['forms'] as $form) {
                    // A letter alone is a word only after another one: "vitamin c", never "c".
                    $words = self::words($form, $i > 0 && $segment['groups'] === []);
                    $last  = $typing && $segment['groups'] === [] && $i === count($reading) - 1 ? count($words) - 1 : -1;
                    $parts = array_map(static fn (int $w): string => self::word($words[$w], $fields, $w === $last), array_keys($words));
                    if ($parts !== []) {
                        $forms[] = sprintf('(%s)', implode(sprintf(' %s ', 'AND'), $parts));
                    }
                }
                if ($forms !== []) {
                    $all[] = sprintf('(%s)', implode(sprintf(' %s ', 'OR'), $forms));
                }
            }
            if ($all !== []) {
                $any[] = sprintf('(%s)', implode(sprintf(' %s ', 'AND'), $all));
            }
        }

        return implode(sprintf(' %s ', 'OR'), array_unique($any));
    }

    /**
     * The words of a normalised text that are looked for: not a letter alone at its start, which would name nothing.
     *
     * @return list<string>
     */
    private static function words(string $text, bool $after = false): array
    {
        $words = $text === '' ? [] : explode(' ', $text);

        return array_values(array_filter($words, static fn (string $w, int $i): bool => $after || $i > 0 || mb_strlen($w) > 1 || ctype_digit($w), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * A word found in one of these fields: anywhere in a word of the text, or, when it is short, as a whole word of it.
     *
     * @param list<string> $fields
     */
    private static function word(string $word, array $fields, bool $start): string
    {
        global $wpdb;
        $length = mb_strlen($word);
        $like   = $wpdb->esc_like($word);
        $any    = [];
        foreach ($fields as $field) {
            if ($length > self::SHORT) {
                $any[] = $wpdb->prepare('mzs.%i LIKE %s', $field, '%' . $like . '%');
                continue;
            }
            if ($field === 'sku') {
                // A part of a SKU starts with it; a letter alone names no SKU.
                foreach ($length > 1 ? ['% ' . $like . '%', '%-' . $like . '%'] : [] as $part) {
                    $any[] = $wpdb->prepare('mzs.sku LIKE %s', $part);
                }
                continue;
            }
            // The word anywhere first: most texts do not hold it, and are asked nothing more.
            $forms = array_map(static fn (string $form): string => $wpdb->prepare('CONCAT(%s, mzs.%i, %s) LIKE %s', ' ', $field, ' ', '% ' . $wpdb->esc_like($form) . ($start ? '' : ' ') . '%'), self::wholes($word));
            $any[] = sprintf('(%s %s (%s))', $wpdb->prepare('mzs.%i LIKE %s', $field, '%' . $like . '%'), 'AND', implode(sprintf(' %s ', 'OR'), $forms));
        }

        return sprintf('(%s)', implode(sprintf(' %s ', 'OR'), $any));
    }

    /**
     * The words a short word is found as: itself; in Arabic, with the article or one letter attached (to a word of two
     * letters the article only: a letter before it makes another word, بن and لبن); in Latin letters, its plain plural.
     *
     * @return list<string>
     */
    public static function wholes(string $word): array
    {
        if (mb_strlen($word) < 2) {
            return [$word];
        }
        if (Synonyms::script($word) === 'ar') {
            return array_map(static fn (string $before): string => $before . $word, mb_strlen($word) > 2 ? ['', 'ال', 'وال', 'بال', 'لل', 'ل', 'ب', 'و'] : ['', 'ال', 'وال', 'بال', 'لل']);
        }

        return ctype_alpha($word) ? [$word, $word . 's', $word . 'es'] : [$word];
    }

    /** Whether a normalised text holds a phrase: anywhere, or, when the phrase has a short word, at the start of words. */
    private static function has(string $text, string $phrase): bool
    {
        $short = array_filter(explode(' ', $phrase), static fn (string $w): bool => mb_strlen($w) <= self::SHORT) !== [];
        if (! $short) {
            return str_contains($text, $phrase);
        }
        $text = sprintf(' %s', $text);
        foreach (str_contains($phrase, ' ') ? [$phrase] : self::wholes($phrase) as $form) {
            if (str_contains($text, ' ' . $form)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What condition() asks of the names table, for several phrases at once: each word asked once of a row, whatever
     * phrases it is in. Of a row with `t`, its names, brands and categories (a space at each end), and `s`, its SKUs, both
     * as bytes: columns b0, b1 and so on with one bit for each word it holds, and of those each phrase's condition.
     *
     * @param list<string> $phrases
     * @return array{0:list<string>,1:list<string>}
     */
    public static function tally(array $phrases): array
    {
        global $wpdb;
        $words = []; // word => its place
        $asks  = [];
        $bit   = static function (string $word) use (&$words, &$asks, $wpdb): array {
            if (! isset($words[$word])) {
                $long         = mb_strlen($word) > self::SHORT;
                $any          = $long ? [['t', $word], ['s', $word]] : array_map(static fn (string $w): array => ['t', sprintf(' %s ', $w)], self::wholes($word));
                $any          = array_merge($any, $long || mb_strlen($word) < 2 ? [] : [['s', ' ' . $word], ['s', '-' . $word]]);
                $words[$word] = count($words);
                $asks[]       = implode(' OR ', array_map(static fn (array $ask): string => $wpdb->prepare('INSTR(%i, %s) > 0', ...$ask), $any));
            }

            return [intdiv($words[$word], 60), 1 << ($words[$word] % 60)];
        };
        $either = static fn (array $of): string => sprintf('(%s)', implode(sprintf(' %s ', 'OR'), array_map(static fn (string $one): string => sprintf('(%s)', $one), $of)));
        // Each phrase: any of its readings, each with every segment, each in any of its forms, each with every word.
        $conditions = [];
        foreach ($phrases as $phrase) {
            $own      = Normalise::text($phrase);
            $readings = Synonyms::readings($own) ?: [[['typed' => $own, 'groups' => [], 'forms' => [$own]]]];
            $any      = [];
            foreach ($readings as $reading) {
                $all = [];
                foreach ($reading as $i => $segment) {
                    $forms = [];
                    foreach ($segment['forms'] as $form) {
                        $held = [];
                        foreach (self::words((string) $form, $i > 0 && $segment['groups'] === []) as $word) {
                            [$mask, $value] = $bit($word);
                            $held[$mask]    = ($held[$mask] ?? 0) | $value;
                        }
                        $forms[] = implode(' AND ', array_map(static fn (int $mask): string => sprintf('(b%d & %d) = %d', $mask, $held[$mask], $held[$mask]), array_keys($held)));
                    }
                    $forms = array_filter($forms, 'strlen');
                    if ($forms !== []) {
                        $all[] = $either($forms);
                    }
                }
                if ($all !== []) {
                    $any[] = implode(' AND ', $all);
                }
            }
            $conditions[] = $any === [] ? '1 = 0' : $either($any);
        }
        $masks = [];
        foreach (array_chunk($asks, 60) as $n => $chunk) {
            $masks[] = sprintf('%s %s b%d', implode(' | ', array_map(static fn (int $i): string => sprintf('((%s) << %d)', $chunk[$i], $i), array_keys($chunk))), 'AS', $n);
        }

        return [$masks === [] ? [implode(' ', ['0', 'AS', 'b0'])] : $masks, $conditions];
    }

    /**
     * @param mixed $orderby
     * @param mixed $query
     * @return mixed
     */
    public static function orderby($orderby, $query)
    {
        if (! $query instanceof \WP_Query || ! self::applies($query)) {
            return $orderby;
        }
        global $wpdb;
        $raw     = self::term($query);
        $own     = Normalise::text($raw);
        $whole   = static fn (string $phrase): string => '% ' . $wpdb->esc_like($phrase) . ' %';
        $cases   = [$wpdb->prepare('WHEN mzs.sku LIKE %s THEN 0', '% ' . $wpdb->esc_like(mb_strtolower($raw)) . ' %')];
        $both    = SearchIndex::bilingual();
        $place   = 0;
        $others  = array_slice(self::phrases($raw), 1);
        // Each kind of match in the store's own language, then the same through the translation.
        $kinds = [
            ['title', false, [$wpdb->esc_like($own)]],
            ['title', true, [' ' . $wpdb->esc_like($own) . ' %']],
            ['title', false, [$wpdb->esc_like($own) . '%']],
            ['title', true, [$whole($own)]],
            ['title', false, ['%' . $wpdb->esc_like($own) . '%']],
            ['title', true, array_map($whole, $others)],
            ['terms', true, array_map($whole, array_merge([$own], $others))],
            ['terms', false, ['%' . $wpdb->esc_like($own) . '%']],
        ];
        foreach ($own === '' ? [] : $kinds as [$field, $padded, $likes]) {
            foreach ($likes === [] ? [] : ($both ? [$field, 'other_' . $field] : [$field]) as $column) {
                ++$place;
                foreach ($likes as $like) {
                    $cases[] = $padded
                        ? $wpdb->prepare('WHEN CONCAT(%s, mzs.%i, %s) LIKE %s THEN %d', ' ', $column, ' ', $like, $place)
                        : $wpdb->prepare('WHEN mzs.%i LIKE %s THEN %d', $column, $like, $place);
                }
            }
        }
        $words = $both ? self::found($raw, self::names($query) ? ['title', 'terms', 'sku'] : ['title', 'terms', 'sku', 'body'], (bool) $query->get(self::SUGGEST)) : '';
        if ($words !== '') {
            $cases[] = sprintf('%s %s THEN %d', 'WHEN', $words, ++$place);
        }

        return sprintf('(%s %s %s %d %s) %s, %s.%s %s, %s.%s %s, %s.%s %s', 'CASE', implode(' ', $cases), 'ELSE', $place + 1, 'END', 'ASC', $wpdb->posts, 'menu_order', 'ASC', $wpdb->posts, 'post_date', 'DESC', $wpdb->posts, 'ID', 'DESC');
    }

    /**
     * A Store API product search: WooCommerce's own clause (the name or the SKU containing the term) is taken out and
     * this search's condition put in, so the blocks find what the results page finds.
     *
     * @param mixed $clauses
     * @param mixed $query
     * @return mixed
     */
    public static function storeApiClauses($clauses, $query)
    {
        if (! is_array($clauses) || ! $query instanceof \WP_Query || trim((string) $query->get('search')) === '' || trim((string) $query->get('s')) !== '' || ! self::applies($query)) {
            return $clauses;
        }
        global $wpdb;
        $term   = trim((string) $query->get('search'));
        $like   = '%' . $wpdb->esc_like($term) . '%';
        $theirs = [
            $wpdb->prepare(sprintf(' %s ( %s.post_title %s %%s %s wc_product_meta_lookup.sku %s %%s ) ', 'AND', $wpdb->posts, 'LIKE', 'OR', 'LIKE'), $like, $like),
            $wpdb->prepare(sprintf(' %s %s.post_title %s %%s ', 'AND', $wpdb->posts, 'LIKE'), $like),
        ];
        $where = str_replace($theirs, '', (string) ($clauses['where'] ?? ''));
        if ($where === (string) ($clauses['where'] ?? '')) {
            return $clauses; // WooCommerce's clause was not found as written: nothing is changed.
        }
        $clauses['where'] = $where . self::condition($term);
        $clauses['join']  = (string) ($clauses['join'] ?? '') . self::joinClause();

        return $clauses;
    }

    /**
     * @param mixed $posts
     * @param mixed $query
     * @return mixed
     */
    public static function logPosts($posts, $query)
    {
        if ($query instanceof \WP_Query) {
            self::log(is_array($posts) && $posts !== [] ? max((int) $query->found_posts, count($posts)) : 0, $query);
        }

        return $posts;
    }

    /**
     * Records a search with its result count: the results page's own query, or a Store API search's first page.
     *
     * @param mixed $found
     * @param mixed $query
     * @return mixed
     */
    public static function log($found, $query)
    {
        if (! $query instanceof \WP_Query || ! self::applies($query) || $query->get(self::SUGGEST)) {
            return $found;
        }
        if ((defined('REST_REQUEST') && REST_REQUEST) || ! $query->is_main_query()) {
            return $found; // The results page's own query; the Store API is logged from its answer.
        }
        $term = mb_substr(wp_strip_all_tags(self::term($query)), 0, 200);
        if ($term === '' || isset(self::$logged[$term]) || get_option(self::LOG_SCHEMA) !== self::LOG_VERSION) {
            return $found;
        }
        self::$logged[$term] = true;
        self::record($term, (int) $found);

        return $found;
    }

    /**
     * @param mixed $response
     * @param mixed $server
     * @param mixed $request
     * @return mixed
     */
    public static function logStoreApi($response, $server, $request)
    {
        if (! $request instanceof \WP_REST_Request || ! $response instanceof \WP_HTTP_Response || preg_match('#^/wc/store(/v\d+)?/products$#', $request->get_route()) !== 1) {
            return $response;
        }
        $term = mb_substr(trim(wp_strip_all_tags((string) $request->get_param('search'))), 0, 200);
        if ($term === '' || max(1, (int) $request->get_param('page')) > 1 || $response->get_status() !== 200 || isset(self::$logged[$term]) || get_option(self::LOG_SCHEMA) !== self::LOG_VERSION) {
            return $response;
        }
        $headers = $response->get_headers();
        $total   = isset($headers['X-WP-Total']) ? (int) $headers['X-WP-Total'] : count((array) $response->get_data());
        self::$logged[$term] = true;
        self::record($term, $total);

        return $response;
    }

    public static function record(string $term, int $results): void
    {
        global $wpdb;
        $wpdb->insert(self::logTable(), [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'term'        => $term,
            'normalised'  => mb_substr(Normalise::text($term), 0, 200),
            'language'    => (string) apply_filters('wpml_current_language', null),
            'results'     => max(0, $results),
            'searched_at' => time(),
        ], ['%s', '%s', '%s', '%d', '%d']);
        if (wp_rand(1, 200) === 1) {
            $wpdb->query($wpdb->prepare('DELETE FROM ' . self::logTable() . ' WHERE searched_at < %d', time() - self::KEEP_DAYS * DAY_IN_SECONDS)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
    }

    public static function routes(): void
    {
        register_rest_route('mizzey/v1', '/search/suggest', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'args'                => ['q' => ['required' => true, 'type' => 'string']],
            'callback'            => static fn (\WP_REST_Request $request): \WP_REST_Response => new \WP_REST_Response(self::suggest((string) $request->get_param('q'))),
        ]);
    }

    /**
     * The suggestion route's answer with nothing in it: what `suggest()` fills.
     *
     * @return array<string,mixed>
     */
    public static function suggestNothing(string $q): array
    {
        // Asked by guests: what is read of a question is bounded, whatever is sent.
        $q = implode(' ', array_slice(preg_split('/\s+/u', trim(wp_strip_all_tags(mb_substr($q, 0, self::SUGGEST_LETTERS)))) ?: [], 0, self::SUGGEST_WORDS));

        return ['query' => $q, 'completions' => [], 'products' => [], 'terms' => [], 'url' => add_query_arg(['s' => $q, 'post_type' => 'product'], home_url('/')), 'alternatives' => null, 'popular' => null];
    }

    /** @return array<string,mixed> */
    public static function suggest(string $q, int $limit = 6): array
    {
        $out = self::suggestNothing($q);
        $q   = (string) $out['query'];
        if (mb_strlen(Normalise::text($q)) < 2) {
            return $out;
        }
        $asked = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            's'              => $q,
            'orderby'        => 'relevance',
            'posts_per_page' => $limit,
            'no_found_rows'  => true,
            self::SUGGEST    => 'names',
            'tax_query'      => [['taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => ['exclude-from-search'], 'operator' => sprintf('%s %s', 'NOT', 'IN')]], // phpcs:ignore WordPress.DB.SlowDBQuery
        ];
        $found = new \WP_Query($asked);
        if ($found->posts === [] && SearchIndex::complete()) {
            // No name, brand, category or SKU answers: the descriptions are read too.
            $found = new \WP_Query([self::SUGGEST => 'all'] + $asked);
        }
        foreach ($found->posts as $post) {
            $product = wc_get_product($post);
            if (! $product instanceof \WC_Product) {
                continue;
            }
            $out['products'][] = [
                'id'    => $product->get_id(),
                'name'  => html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url'   => (string) get_permalink($product->get_id()),
                'price' => (string) wc_get_price_to_display($product),
                'image' => (string) wp_get_attachment_image_url((int) $product->get_image_id(), 'woocommerce_gallery_thumbnail'),
            ];
        }
        $out['terms'] = self::suggestTerms($q);
        foreach (Completions::of($q) as $completion) {
            $out['completions'][] = ['term' => $completion['term'], 'url' => PopularSearches::url($completion['term'])];
        }
        if ($out['products'] === [] && $out['terms'] === []) {
            $out['alternatives'] = self::emptySuggestions();
        }
        if ($out['products'] === [] && $out['completions'] === []) {
            $out['popular'] = PopularSearches::chips();
        }

        return $out;
    }

    /**
     * The categories and brands that hold what was typed, or a form of it on the staff's list, in their own name or in
     * their translation's: shown in the request's language, own names first, four at most.
     *
     * @return list<array{taxonomy:string,name:string,url:string}>
     */
    private static function suggestTerms(string $q): array
    {
        $phrases  = self::phrases($q);
        $language = (string) apply_filters('wpml_current_language', null);
        $all      = Completions::terms();
        $others   = [];
        foreach ($all as $term) {
            if ($term['trid'] > 0 && $term['language'] !== $language) {
                $others[$term['trid']] = trim(implode(' ', [$others[$term['trid']] ?? '', Normalise::text($term['name'])]));
            }
        }
        $found = array_fill_keys(SearchText::TAXONOMIES, []);
        foreach ($all as $ttId => $term) {
            if ($language !== '' && $term['language'] !== '' && $term['language'] !== $language) {
                continue;
            }
            $rank = self::holds(Normalise::text($term['name']), $others[$term['trid']] ?? '', $phrases);
            if ($rank > 0) {
                $found[$term['taxonomy']][$ttId] = $rank;
            }
        }
        $used = self::used(array_merge(...array_map('array_keys', array_values($found))));
        $out  = [];
        foreach ($found as $taxonomy => $ranks) {
            $ranks = array_intersect_key($ranks, $used);
            $terms = $ranks === [] || ! taxonomy_exists($taxonomy) ? [] : get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'include' => array_map(static fn (int $ttId): int => $all[$ttId]['id'], array_keys($ranks))]);
            $terms = is_array($terms) ? array_values($terms) : [];
            usort($terms, static fn (\WP_Term $a, \WP_Term $b): int => ($ranks[$a->term_taxonomy_id] ?? 9) <=> ($ranks[$b->term_taxonomy_id] ?? 9));
            foreach (array_slice($terms, 0, 4 - count($out)) as $term) {
                $link  = get_term_link($term);
                $out[] = ['taxonomy' => $taxonomy, 'name' => html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'url' => is_wp_error($link) ? '' : (string) $link];
            }
        }

        return $out;
    }

    /**
     * How a category or brand holds one of the phrases: 1 in its own name, 2 in its translation's, 3 with its words in
     * the two together; 0 not at all.
     *
     * @param list<string> $phrases Normalised.
     */
    public static function holds(string $own, string $other, array $phrases): int
    {
        $rank = 0;
        foreach ($phrases as $phrase) {
            if (self::has($own, $phrase)) {
                return 1;
            }
            if (self::has($other, $phrase)) {
                $rank = 2;
                continue;
            }
            $words = explode(' ', $phrase);
            $only  = static fn (string $in, string $not): bool => array_filter($words, static fn (string $w): bool => self::has($in, $w) && ! self::has($not, $w)) !== [];
            $each  = array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 2 && (self::has($own, $w) || self::has($other, $w))) === $words;
            if ($rank === 0 && $each && $only($own, $other) && $only($other, $own)) {
                $rank = 3;
            }
        }

        return $rank;
    }

    /**
     * The terms that hold a product, counted by its products and not by its stored count, which WooCommerce updates later.
     *
     * @param list<int> $ttIds
     * @return array<int,true>
     */
    private static function used(array $ttIds): array
    {
        global $wpdb;
        $in = implode(',', SearchText::ids($ttIds));

        return $in === '' ? [] : array_fill_keys(array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ({$in})")), true); // phpcs:ignore WordPress.DB
    }

    /**
     * What a search with no result offers instead: the most stocked categories and the best sellers, the same for
     * everyone, in the request's language.
     *
     * @return array{categories:list<array{name:string,url:string}>,products:list<array{id:int,name:string,url:string}>}
     */
    public static function emptySuggestions(int $limit = 4): array
    {
        $categories = [];
        $default    = (int) get_option('default_product_cat', 0);
        $terms      = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => $limit + 1, 'exclude' => $default > 0 ? [$default] : []]);
        foreach (array_slice(is_array($terms) ? $terms : [], 0, $limit) as $term) {
            $link         = get_term_link($term);
            $categories[] = ['name' => html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'url' => is_wp_error($link) ? '' : (string) $link];
        }
        $products = [];
        foreach (wc_get_products(['status' => 'publish', 'visibility' => 'catalog', 'meta_key' => 'total_sales', 'orderby' => 'meta_value_num', 'order' => 'DESC', 'limit' => $limit]) as $product) { // phpcs:ignore WordPress.DB.SlowDBQuery
            $products[] = ['id' => $product->get_id(), 'name' => html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'url' => (string) get_permalink($product->get_id())];
        }

        return ['categories' => $categories, 'products' => $products];
    }
}
