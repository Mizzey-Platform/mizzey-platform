<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Search;

defined('ABSPATH') || exit;

/**
 * The curated synonym and correction list (SRCH-06, SRCH-07), managed by staff in WooCommerce > Search synonyms.
 *
 * One group per line: every way a shopper may write one thing, separated by commas, in English, in Arabic and in
 * Franco-Arabic, misspellings included, for example `lipstick, lip stick, روج, احمر شفاه, ahmar shafayef`. A search for
 * any form of a group finds what any other form finds. A form may be several words (`hair dryer, سشوار, seshwar`).
 * Forms are compared normalised (`Normalise`), so a group need not repeat the alef or taa marbuta variants.
 *
 * The list is the client's content (D-27: its first entries are a content input); it starts empty. Coverage is what it
 * contains: there is no automatic typo tolerance (Annex A section 1.2).
 *
 * Register ids: SRCH-06, SRCH-07. See specs/058-search.
 */
final class Synonyms
{
    public const OPTION = 'mizzey_search_synonyms';
    private const PAGE  = 'mizzey-search-synonyms';
    private const NONCE = 'mizzey_search_synonyms';

    /** The list as it is read, kept compiled: made again when it is saved, or when it is not this list's. */
    public const COMPILED = 'mizzey_search_synonyms_compiled';
    private const COMPILER = '1';

    /** The most words of a query the list is read for, the most ways it is read, and the most alternatives it is given. */
    private const WORDS = 12;
    private const READINGS = 6;
    public const ALTERNATIVES = 64;
    /** How many lines that need a look are named above the list. */
    private const PROBLEMS = 20;

    /** @var list<array{forms:list<string>,first:array<string,string>,norm:array<string,string>}>|null */
    private static ?array $read = null;

    /** @var array<string,list<int>>|null The groups of each form. */
    private static ?array $by = null;

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 60);
        add_action('admin_post_mizzey_search_synonyms', [self::class, 'save']);
        add_action('update_option_' . self::OPTION, static function (): void {
            self::forget();
            self::read();
        });
    }

    /**
     * The groups, each a list of normalised forms, two forms or more.
     *
     * @return list<list<string>>
     */
    public static function groups(): array
    {
        return array_column(self::read(), 'forms');
    }

    /** @return list<list<string>> */
    public static function parse(string $text): array
    {
        return array_column(self::lines($text), 'forms');
    }

    /**
     * The groups of a text, with the first form of each script as it is written: the one the store shows.
     *
     * @return list<array{forms:list<string>,first:array<string,string>,norm:array<string,string>}>
     */
    private static function lines(string $text): array
    {
        $groups = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $forms = [];
            $first = [];
            $named = [];
            foreach (self::split($line) as $form) {
                $norm = Normalise::text($form);
                if ($norm !== '') {
                    $named      += [self::script($norm) => $norm];
                    $forms[$norm] = $norm;
                    $first       += [self::script($norm) => $form];
                }
            }
            if (count($forms) >= 2) {
                $groups[] = ['forms' => array_map('strval', array_values($forms)), 'first' => $first, 'norm' => $named];
            }
        }

        return $groups;
    }

    /** @return list<string> The forms of a line, as written. */
    private static function split(string $line): array
    {
        return array_values(array_filter(array_map('trim', explode(',', str_replace('،', ',', $line))), 'strlen'));
    }

    /** @return list<array{forms:list<string>,first:array<string,string>}> */
    private static function read(): array
    {
        if (self::$read !== null) {
            return self::$read;
        }
        $text = (string) get_option(self::OPTION, '');
        $of   = implode(':', [self::COMPILER, md5($text)]);
        $kept = $text === '' ? [] : get_option(self::COMPILED);
        if (! is_array($kept) || ($kept['of'] ?? '') !== $of) {
            $kept = ['of' => $of, 'read' => self::lines($text), 'by' => []];
            foreach ($kept['read'] as $i => $group) {
                foreach ($group['forms'] as $form) {
                    $kept['by'][$form][] = $i;
                }
            }
            if ($text !== '') {
                update_option(self::COMPILED, $kept, false);
            }
        }
        self::$by = $kept['by'];

        return self::$read = $kept['read'];
    }

    /** Clears what was read, for a list changed during this request. */
    public static function forget(): void
    {
        self::$read = null;
        self::$by   = null;
    }

    /** The script a text is in: Arabic when it has an Arabic letter. */
    public static function script(string $text): string
    {
        return preg_match('/\p{Arabic}/u', $text) === 1 ? 'ar' : 'latin';
    }

    /**
     * What the list offers a shopper who types in a script: the first form of each group in it, never the others, which
     * may be misspellings.
     *
     * @param string $holding Only those that hold this, normalised.
     * @return list<string> As written.
     */
    public static function offered(string $script, string $holding = ''): array
    {
        $out = [];
        foreach (self::read() as $group) {
            if (isset($group['first'][$script]) && ($holding === '' || str_contains($group['norm'][$script], $holding))) {
                $out[] = $group['first'][$script];
            }
        }

        return $out;
    }

    /** The first form, in its own script, of the group a form is in: never a misspelling of it. */
    public static function called(string $form): string
    {
        return self::read()[self::by()[$form][0] ?? -1]['first'][self::script($form)] ?? $form;
    }

    /** @return array<string,list<int>> */
    private static function by(): array
    {
        self::read();

        return self::$by ?? [];
    }

    /**
     * The ways the list reads a normalised query: each a list of segments from left to right, every segment either the
     * words typed or every form of the groups those words are a form of. The longest forms first; then, for a shorter
     * form or another group the first reading passed over, one reading each. Empty when the list names none of it.
     *
     * @return list<list<array{typed:string,groups:list<int>,forms:list<string>}>>
     */
    public static function readings(string $query): array
    {
        $words = $query === '' ? [] : explode(' ', $query);
        $n     = count($words);
        if ($n === 0 || $n > self::WORDS || self::by() === []) {
            return [];
        }
        $at = [];
        for ($i = 0; $i < $n; $i++) {
            for ($length = $n - $i; $length >= 1; $length--) {
                $form = implode(' ', array_slice($words, $i, $length));
                if (isset(self::by()[$form])) {
                    $at[$i][$length] = $form;
                }
            }
        }
        if ($at === []) {
            return [];
        }
        $read = static function (int $from, int $to) use ($at, $words): array {
            $out = [];
            while ($from < $to) {
                $length = 0;
                foreach (array_keys($at[$from] ?? []) as $l) {
                    $length = $length === 0 && $from + $l <= $to ? $l : $length;
                }
                $out[] = [$from, max(1, $length), $length > 0];
                $from += max(1, $length);
            }

            return $out;
        };
        $ways = [$read(0, $n)];
        $seen = [];
        foreach ($ways[0] as [$from, $length]) {
            $seen[$from . ':' . $length] = true;
        }
        foreach ($at as $i => $lengths) {
            foreach (array_keys($lengths) as $length) {
                if (! isset($seen[$i . ':' . $length]) && count($ways) < self::READINGS) {
                    $ways[] = array_merge($read(0, $i), [[$i, $length, true]], $read($i + $length, $n));
                }
            }
        }
        $segment = static function (array $part) use ($words): array {
            $typed  = implode(' ', array_slice($words, $part[0], $part[1]));
            $groups = $part[2] ? self::by()[$typed] : [];
            $forms  = [];
            foreach ($groups as $g) {
                $forms = array_merge($forms, self::read()[$g]['forms']);
            }

            return ['typed' => $typed, 'groups' => $groups, 'forms' => $forms === [] ? [$typed] : array_values(array_unique($forms))];
        };

        return array_map(static fn (array $way): array => array_map($segment, $way), $ways);
    }

    /**
     * What else a query may be written as: every listed part of it replaced by another form of its group. One listed
     * part: each of its forms. Several: all of them together in one script, the first forms first, so a query with two
     * words in another language is translated whole. `ALTERNATIVES` at most.
     *
     * @return list<string> Normalised alternatives to the query, the query itself not included.
     */
    public static function alternatives(string $query): array
    {
        $query = Normalise::text($query);
        $out   = [];
        foreach (self::readings($query) as $reading) {
            $listed = count(array_filter($reading, static fn (array $s): bool => $s['groups'] !== []));
            foreach ($listed > 1 ? ['latin', 'ar'] : ['any'] as $script) {
                $made = [''];
                foreach ($reading as $segment) {
                    $forms = $listed > 1 && $segment['groups'] !== [] ? array_slice(array_values(array_filter($segment['forms'], static fn (string $f): bool => self::script($f) === $script)), 0, 4) : $segment['forms'];
                    $next  = [];
                    foreach ($made as $before) {
                        foreach ($forms === [] ? [$segment['typed']] : $forms as $form) {
                            $next[] = trim(sprintf('%s %s', $before, $form));
                        }
                    }
                    $made = array_slice($next, 0, self::ALTERNATIVES);
                }
                $out = array_merge($out, $made);
            }
        }

        return array_slice(array_values(array_unique(array_diff($out, [$query]))), 0, self::ALTERNATIVES);
    }

    /**
     * What the results page says the list read: for each listed part of the query, its group's first form in each
     * script, the form typed left out.
     *
     * @return list<string> Normalised.
     */
    public static function also(string $query): array
    {
        $out = [];
        foreach (self::readings(Normalise::text($query))[0] ?? [] as $segment) {
            foreach ($segment['groups'] as $g) {
                foreach (self::read()[$g]['first'] as $form) {
                    $out[] = Normalise::text($form) === $segment['typed'] ? '' : Normalise::text($form);
                }
            }
        }

        return array_values(array_unique(array_filter($out, 'strlen')));
    }

    /**
     * The lines of a list that need a look: a line with one form only (its forms may be the same word as the search
     * compares it), and a form an earlier line has.
     *
     * @return list<array{line:int,form:string,other:int}> `other` is the earlier line, 0 for a line with one form.
     */
    public static function problems(string $text): array
    {
        $out  = [];
        $seen = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $i => $line) {
            $forms = [];
            foreach (self::split($line) as $form) {
                $norm = Normalise::text($form);
                if ($norm !== '' && ! isset($forms[$norm])) {
                    $forms[$norm] = $form;
                }
            }
            if (count($forms) === 1) {
                $out[] = ['line' => $i + 1, 'form' => (string) reset($forms), 'other' => 0];
            }
            foreach ($forms as $norm => $form) {
                if (isset($seen[$norm])) {
                    $out[] = ['line' => $i + 1, 'form' => $form, 'other' => $seen[$norm]];
                }
                $seen[$norm] ??= $i + 1;
            }
        }

        return $out;
    }

    /** Adds a form to the group another form is in, or makes a group of the two. */
    public static function add(string $form, string $to): void
    {
        self::alone(static fn () => self::put($form, $to));
    }

    private static function put(string $form, string $to): void
    {
        $lines = preg_split('/\r\n|\r|\n/', (string) get_option(self::OPTION, '')) ?: [];
        $norm  = Normalise::text($to);
        foreach ($lines as $i => $line) {
            $forms = array_map([Normalise::class, 'text'], self::split($line));
            if (in_array($norm, $forms, true)) {
                $lines[$i] = in_array(Normalise::text($form), $forms, true) ? $line : implode(', ', [$line, $form]);
                self::store(implode("\n", $lines));

                return;
            }
        }
        $lines[] = implode(', ', [$to, $form]);
        self::store(implode("\n", $lines));
    }

    public static function menu(): void
    {
        add_submenu_page('woocommerce', __('Search synonyms', 'mizzey-site'), __('Search synonyms', 'mizzey-site'), 'manage_woocommerce', self::PAGE, [self::class, 'screen']);
    }

    public static function screen(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }
        $saved = isset($_GET['saved']) ? (int) $_GET['saved'] : -1; // phpcs:ignore WordPress.Security.NonceVerification
        $list  = (string) get_option(self::OPTION, '');
        echo '<div class="wrap"><h1>' . esc_html__('Search synonyms', 'mizzey-site') . '</h1>';
        if ($saved >= 0) {
            echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
                /* translators: %d: number of groups. */
                _n('Saved: %d group.', 'Saved: %d groups.', $saved, 'mizzey-site'),
                $saved,
            )) . '</p></div>';
        }
        if (isset($_GET['changed'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-error"><p>' . esc_html__('Not saved: the list was changed in another window after you opened it. This is the list as it is now. Use your browser\'s Back button to copy your changes.', 'mizzey-site') . '</p></div>';
        }
        self::showProblems($list);
        echo '<p>' . esc_html__('One group per line: every way a shopper may write one thing, separated by commas, in English, Arabic and Franco-Arabic, misspellings included. A search for any of them finds what the others find. Example: lipstick, lip stick, روج, احمر شفاه, ahmar shafayef', 'mizzey-site') . '</p>';
        echo '<p>' . esc_html__('Write the correct form first in each language: it is the one suggested to shoppers.', 'mizzey-site') . '</p>';
        echo '<p>' . esc_html__('Searches already treat the forms of alef, taa marbuta and alef maqsura as the same, and ignore short vowels, so they need not be listed. Only what is listed here is corrected: there is no automatic typo correction.', 'mizzey-site') . '</p>';
        SynonymAdditions::show();
        echo '<h2>' . esc_html__('Groups', 'mizzey-site') . '</h2>';
        printf('<p><label for="mizzey-synonyms-find">%s</label> <input type="search" id="mizzey-synonyms-find" class="regular-text" dir="auto" autocomplete="off"></p>', esc_html__('Find a group', 'mizzey-site'));
        printf('<p id="mizzey-synonyms-count" role="status" data-found="%s"></p><ul id="mizzey-synonyms-found"></ul>',
            /* translators: %d: number of groups found. */
            esc_attr__('Groups found: %d', 'mizzey-site'));
        printf('<form method="post" action="%s" id="mizzey-synonyms">', esc_url(admin_url('admin-post.php')));
        echo '<input type="hidden" name="action" value="mizzey_search_synonyms">';
        printf('<input type="hidden" name="mizzey_search_synonyms_was" value="%s">', esc_attr(md5($list)));
        wp_nonce_field(self::NONCE);
        printf('<p><label for="mizzey-synonyms-list">%s</label></p>', esc_html__('The list, one group per line', 'mizzey-site'));
        echo '<textarea id="mizzey-synonyms-list" name="mizzey_search_synonyms" rows="20" class="large-text code" dir="auto">' . esc_textarea($list) . '</textarea>';
        submit_button(__('Save synonyms', 'mizzey-site'));
        echo '</form></div>';
        wp_print_inline_script_tag((string) file_get_contents(dirname(__DIR__, 2) . '/assets/search-synonyms.js'), ['id' => 'mizzey-search-synonyms']);
    }

    /** Names the lines that need a look, above the list. */
    private static function showProblems(string $list): void
    {
        $problems = self::problems($list);
        if ($problems === []) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__('Some lines need a look:', 'mizzey-site') . '</p><ul>';
        foreach (array_slice($problems, 0, self::PROBLEMS) as $problem) {
            echo '<li>' . esc_html($problem['other'] === 0
                /* translators: 1: line number, 2: a form. */
                ? sprintf(__('Line %1$d has one form only (%2$s), so it does nothing. Add another form, or delete the line.', 'mizzey-site'), $problem['line'], $problem['form'])
                /* translators: 1: line number, 2: a form, 3: another line number. */
                : sprintf(__('Line %1$d: "%2$s" is already in line %3$d. A form belongs in one group.', 'mizzey-site'), $problem['line'], $problem['form'], $problem['other'])) . '</li>';
        }
        $more = count($problems) - self::PROBLEMS;
        if ($more > 0) {
            /* translators: %d: how many more. */
            echo '<li>' . esc_html(sprintf(__('And more: %d.', 'mizzey-site'), $more)) . '</li>';
        }
        echo '</ul></div>';
    }

    public static function save(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to change the search synonyms.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::NONCE);
        $was = isset($_POST['mizzey_search_synonyms_was']) ? sanitize_text_field(wp_unslash($_POST['mizzey_search_synonyms_was'])) : '';
        $text = isset($_POST['mizzey_search_synonyms']) ? sanitize_textarea_field(wp_unslash($_POST['mizzey_search_synonyms'])) : '';
        $same = static fn (): bool => $was === '' || $was === md5((string) get_option(self::OPTION, ''));
        self::back(self::alone(static fn (): array => $same() ? ['saved' => self::store($text)] : ['changed' => 1]));
    }

    /**
     * Runs a change of the list, or of the pairs answered, from the list as it is now: two staff saving at once each read
     * it whole and write it back, so one at a time.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function alone(callable $work)
    {
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'search_synonyms', 0, 64);
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        try {
            foreach (['alloptions', 'notoptions', self::OPTION, SynonymAdditions::IGNORED] as $cached) {
                wp_cache_delete($cached, 'options');
            }
            self::forget();

            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * Back to the screen.
     *
     * @param array<string,int|string> $with
     */
    public static function back(array $with): never
    {
        wp_safe_redirect(add_query_arg(['page' => self::PAGE] + $with, admin_url('admin.php')));
        exit;
    }

    /** Keeps the list as written, one group per line, empty lines dropped. Returns the number of groups. */
    public static function store(string $text): int
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $forms = array_values(array_unique(array_filter(array_map('trim', explode(',', str_replace('،', ',', $line))), 'strlen')));
            if ($forms !== []) {
                $lines[] = implode(', ', $forms);
            }
        }
        self::alone(static fn () => update_option(self::OPTION, implode("\n", $lines), false));
        self::forget();

        return count(self::parse(implode("\n", $lines)));
    }
}
