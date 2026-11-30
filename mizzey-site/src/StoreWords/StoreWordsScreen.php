<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\StoreWords;

defined('ABSPATH') || exit;

/**
 * WooCommerce, Store words: every sentence of the shop a customer reads, in English and in Arabic side by side, with
 * the words the store ships and the staff's own. Staff search them in either language, by where they show, or only the
 * changed ones; an empty box means the shipped words. Each change keeps who made it and when, and one button takes a
 * string back.
 *
 * Only what the page was opened with and then changed is saved, so two people on the screen do not undo each other.
 * Words the rules refuse (WordsRules) are shown again with the reason, and everything else on the page is saved.
 *
 * Register ids: SSC-01. See specs/066-stage-2-shop-front.
 */
final class StoreWordsScreen
{
    public const PAGE     = 'mizzey-store-words';
    public const CAP      = 'manage_woocommerce';
    public const ACTION   = 'mizzey_store_words';
    public const FORM     = 'mizzey-store-words-form';
    public const PER_PAGE = 25;
    private const RESULT  = 'mizzey_store_words_result_';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 71);
        add_action('admin_post_' . self::ACTION, [self::class, 'post']);
        add_action('admin_enqueue_scripts', [self::class, 'styles']);
    }

    public static function menu(): void
    {
        add_submenu_page('woocommerce', __('Store words', 'mizzey-site'), __('Store words', 'mizzey-site'), self::CAP, self::PAGE, [self::class, 'render']);
    }

    public static function styles(mixed $hook): void
    {
        if (is_string($hook) && str_ends_with($hook, '_page_' . self::PAGE)) {
            $file = 'assets/store-words.css';
            wp_enqueue_style(self::PAGE, plugins_url($file, dirname(__DIR__, 2) . '/mizzey-site.php'), [], (string) filemtime(dirname(__DIR__, 2) . '/' . $file));
        }
    }

    /** @return array{s:string,place:string,changed:bool,paged:int} */
    private static function filters(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- what the screen shows; nothing changes.
        $place = isset($_GET['place']) && is_string($_GET['place']) ? sanitize_text_field(wp_unslash($_GET['place'])) : '';

        return [
            's'       => isset($_GET['s']) && is_string($_GET['s']) ? mb_substr(sanitize_text_field(wp_unslash($_GET['s'])), 0, 100) : '',
            'place'   => in_array($place, WordsList::places(), true) ? $place : '',
            'changed' => ! empty($_GET['changed']),
            'paged'   => isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1,
        ];
        // phpcs:enable
    }

    /**
     * @param array<string,array<string,mixed>>        $all
     * @param array{s:string,place:string,changed:bool} $f
     * @return array<string,array<string,mixed>>
     */
    public static function match(array $all, array $f): array
    {
        $kept = StoreWords::kept();
        $want = mb_strtolower($f['s']);

        return array_filter($all, static function (array $row) use ($kept, $want, $f): bool {
            $own = [$kept['en'][$row['key']] ?? '', $kept['ar'][$row['key']] ?? ''];
            if ($f['place'] !== '' && ! in_array($f['place'], $row['places'], true)) {
                return false;
            }
            if ($f['changed'] && $own === ['', '']) {
                return false;
            }
            $text = implode("\n", [...$row['en'], ...$row['ar'], ...(array) $own[0], ...(array) $own[1]]);

            return $want === '' || str_contains(mb_strtolower($text), $want);
        });
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to change the store words.', 'mizzey-site'), '', ['response' => 403]);
        }
        $f     = self::filters();
        $found = self::match(WordsList::all(), $f);
        $pages = max(1, (int) ceil(count($found) / self::PER_PAGE));
        $page  = min($f['paged'], $pages);
        $rows  = array_slice($found, ($page - 1) * self::PER_PAGE, self::PER_PAGE, true);
        $args  = array_filter(['page' => self::PAGE, 's' => $f['s'], 'place' => $f['place'], 'changed' => $f['changed'] ? '1' : '', 'paged' => $page > 1 ? (string) $page : '']);
        $saved = get_transient(self::RESULT . get_current_user_id());
        delete_transient(self::RESULT . get_current_user_id());
        $saved = is_array($saved) ? $saved + ['count' => 0, 'refused' => []] : ['count' => null, 'refused' => []];

        printf('<div class="wrap mizzey-words"><h1>%s</h1>', esc_html__('Store words', 'mizzey-site'));
        printf(
            '<p>%s <a href="%s">%s</a> <a href="%s">%s</a></p>',
            esc_html__('Change the shop\'s own sentences here, in each language: an empty box means the shipped words. Pages, products, menus and settings are changed where they are written, and translated in WPML, as is all that other plugins say.', 'mizzey-site'),
            esc_url(admin_url('admin.php?page=wpml-string-translation/menu/string-translation.php')),
            esc_html__('WPML String Translation', 'mizzey-site'),
            esc_url(admin_url('admin.php?page=' . \MizzeySite\I18n\LanguagesCheckScreen::PAGE)),
            esc_html__('Languages check', 'mizzey-site')
        );
        self::wpml($saved['wpml'] ?? null);
        if ($saved['count'] !== null && ! isset($saved['wpml']) && ($saved['count'] > 0 || $saved['refused'] === [])) {
            /* translators: %s: how many. */
            $line = $saved['count'] > 0 ? sprintf(_n('%s change saved.', '%s changes saved.', (int) $saved['count'], 'mizzey-site'), number_format_i18n((int) $saved['count'])) : __('Nothing was changed.', 'mizzey-site');
            printf('<div class="notice notice-success inline" role="status"><p>%s</p></div>', esc_html($line));
        }
        if ($saved['refused'] !== []) {
            printf('<div class="notice notice-error inline" role="alert"><p>%s</p></div>', esc_html__('Some words were not saved. The reason is under each.', 'mizzey-site'));
        }
        self::search($f);
        /* translators: %s: how many. */
        printf('<p class="mizzey-words__count">%s</p>', esc_html(sprintf(_n('%s sentence', '%s sentences', count($found), 'mizzey-site'), number_format_i18n(count($found)))));
        if ($rows !== []) {
            printf('<form method="post" id="%s" action="%s">', esc_attr(self::FORM), esc_url(admin_url('admin-post.php')));
            // Enter in a box saves; without this first button it would press the first "Back to the shipped words".
            printf('<button type="submit" class="screen-reader-text" tabindex="-1" aria-hidden="true">%s</button>', esc_html__('Save the words', 'mizzey-site'));
            printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
            printf('<input type="hidden" name="back" value="%s">', esc_attr(add_query_arg(array_map('rawurlencode', $args), admin_url('admin.php'))));
            wp_nonce_field(self::ACTION);
            $place = '';
            foreach ($rows as $id => $row) {
                $at = $f['place'] !== '' ? $f['place'] : $row['places'][0];
                if ($at !== $place) {
                    $place = $at;
                    printf('<h2>%s</h2>', esc_html(WordsList::placeName($place)));
                }
                self::row((string) $id, $row, (array) $saved['refused']);
            }
            submit_button(__('Save the words', 'mizzey-site'));
            echo '</form>';
            self::paging($args, $page, $pages);
        }
        echo '</div>';
    }

    /** @param array{s:string,place:string,changed:bool} $f */
    private static function search(array $f): void
    {
        printf('<form method="get" class="mizzey-words__search"><input type="hidden" name="page" value="%s">', esc_attr(self::PAGE));
        printf('<label>%s <input type="search" name="s" value="%s" dir="auto"></label> ', esc_html__('Search in either language', 'mizzey-site'), esc_attr($f['s']));
        printf('<label>%s <select name="place"><option value="">%s</option>', esc_html__('Where it shows', 'mizzey-site'), esc_html__('Everywhere', 'mizzey-site'));
        foreach (WordsList::places() as $place) {
            printf('<option value="%s"%s>%s</option>', esc_attr($place), selected($f['place'], $place, false), esc_html(WordsList::placeName($place)));
        }
        printf('</select></label> <label><input type="checkbox" name="changed" value="1"%s> %s</label> ', checked($f['changed'], true, false), esc_html__('Only what was changed', 'mizzey-site'));
        submit_button(__('Show', 'mizzey-site'), 'secondary', '', false);
        echo '</form>';
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $refused
     */
    private static function row(string $id, array $row, array $refused): void
    {
        $elsewhere = array_slice($row['places'], 1);
        printf('<div class="mizzey-words__row" id="words-%s">', esc_attr($id));
        if ($row['note'] !== '' && WordsRules::found($row['single'] . $row['plural']) !== []) {
            /* translators: %s: what the codes of a sentence stand for, as in "%s: the name of a brand". */
            printf('<p class="description">%s</p>', esc_html(sprintf(__('The codes: %s', 'mizzey-site'), $row['note'])));
        } elseif ($row['context'] !== '') {
            printf('<p class="description">%s</p>', esc_html($row['context']));
        }
        if ($elsewhere !== []) {
            /* translators: %s: the other places a sentence shows in. */
            printf('<p class="description">%s</p>', esc_html(sprintf(__('Also in: %s', 'mizzey-site'), implode(', ', array_map([WordsList::class, 'placeName'], $elsewhere)))));
        }
        echo '<div class="mizzey-words__languages">';
        foreach (StoreWords::LANGUAGES as $language) {
            self::side($id, $row, $language, (array) ($refused[$language][$id] ?? []));
        }
        echo '</div></div>';
    }

    /** @return list<string> The names of a plural's forms, '' for a string that has one. */
    private static function forms(string $language, int $count): array
    {
        if ($count === 1) {
            return [''];
        }

        return $language === 'en'
            ? [__('For one', 'mizzey-site'), __('For any other number', 'mizzey-site')]
            : [__('For none', 'mizzey-site'), __('For one', 'mizzey-site'), __('For two', 'mizzey-site'), __('For 3 to 10', 'mizzey-site'), __('For 11 to 99', 'mizzey-site'), __('For 100 and more', 'mizzey-site')];
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $refused By form: the words that were refused and why.
     */
    private static function side(string $id, array $row, string $language, array $refused): void
    {
        $kept    = StoreWords::kept()[$language][$row['key']] ?? '';
        $shipped = $row[$language];
        $forms   = self::forms($language, $row['plural'] === '' ? 1 : count($shipped));
        $title   = $language === 'ar' ? __('Arabic', 'mizzey-site') : __('English', 'mizzey-site');
        $dir     = $language === 'ar' ? 'rtl' : 'ltr';
        printf('<fieldset class="mizzey-words__side"><legend>%s</legend>', esc_html($title));
        foreach ($forms as $i => $form) {
            $own   = is_array($kept) ? (string) ($kept[$i] ?? '') : ($i === 0 ? (string) $kept : '');
            $bad   = $refused[$i] ?? null;
            $field = sprintf('words-%s-%s-%d', $language, $id, $i);
            $why   = is_array($bad) ? (string) $bad[1] : '';
            printf(
                '<p class="mizzey-words__shipped" id="%s-words">%s<bdi lang="%s" dir="%s">%s</bdi></p>',
                esc_attr($field),
                $form !== '' ? '<strong>' . esc_html($form) . ':</strong> ' : '',
                esc_attr($language),
                esc_attr($dir),
                esc_html($shipped[$i] ?? '')
            );
            printf(
                '<label class="screen-reader-text" for="%1$s">%2$s</label><textarea id="%1$s" name="words[%3$s][%4$s][%5$d]" rows="%9$d" lang="%3$s" dir="%6$s" aria-describedby="%1$s-words%7$s"%8$s>',
                esc_attr($field),
                /* translators: 1: a language, 2: the shipped sentence. */
                esc_html(sprintf(__('Your words in %1$s for: %2$s', 'mizzey-site'), $title . ($form !== '' ? ', ' . $form : ''), $row['single'])),
                esc_attr($language),
                esc_attr($id),
                (int) $i,
                esc_attr($dir),
                esc_attr($why !== '' ? " {$field}-why" : ''),
                $why !== '' ? ' aria-invalid="true"' : '',
                (mb_strlen($shipped[$i] ?? '') > 60 ? 2 : 1) + substr_count($shipped[$i] ?? '', "\n")
            );
            echo esc_textarea($why !== '' ? (string) $bad[0] : $own), '</textarea>';
            printf('<input type="hidden" name="was[%s][%s][%d]" value="%s">', esc_attr($language), esc_attr($id), (int) $i, esc_attr(md5($own)));
            if ($why !== '') {
                printf('<p class="mizzey-words__why" id="%s-why">%s</p>', esc_attr($field), esc_html($why));
            }
        }
        $last = StoreWords::last($language, $row['key']);
        echo '<p class="mizzey-words__last">';
        if ($last !== null) {
            $user = get_userdata($last['user']);
            $who  = $user instanceof \WP_User ? $user->display_name : __('A removed account', 'mizzey-site');
            $when = wp_date(get_option('date_format') . ' ' . get_option('time_format'), $last['time']);
            echo esc_html($last['back']
                /* translators: 1: who, 2: when. */
                ? sprintf(__('Back to the shipped words: %1$s, %2$s', 'mizzey-site'), $who, $when)
                /* translators: 1: who, 2: when. */
                : sprintf(__('Changed by %1$s, %2$s', 'mizzey-site'), $who, $when)), ' ';
        }
        if ($kept !== '') {
            printf('<button type="submit" class="button-link" name="reset" value="%s">%s<span class="screen-reader-text"> (%s)</span></button>', esc_attr("{$language}:{$id}"), esc_html__('Back to the shipped words', 'mizzey-site'), esc_html($title . ': ' . $row['single']));
        }
        echo '</p></fieldset>';
    }

    /**
     * What a handover did, and the button for the store's sentences WPML still holds.
     *
     * @param array{kept:int,left:int}|null $done
     */
    private static function wpml(?array $done): void
    {
        if ($done !== null) {
            /* translators: %s: how many sentences. */
            $line = sprintf(_n('%s sentence written in WPML was kept as your words.', '%s sentences written in WPML were kept as your words.', $done['kept'], 'mizzey-site'), number_format_i18n($done['kept']));
            $left = $done['left'] > 0 ? ' ' . __('Those still counted here have codes or tags Store words refuses: correct them in WPML, then press again.', 'mizzey-site') : '';
            printf('<div class="notice notice-success inline" role="status"><p>%s</p></div>', esc_html($line . $left));
        }
        $count = count(WpmlOverlap::strings());
        if ($count > 0) {
            /* translators: %s: how many sentences. */
            $line = sprintf(_n('WPML String Translation also holds %s of these sentences.', 'WPML String Translation also holds %s of these sentences.', $count, 'mizzey-site'), number_format_i18n($count));
            printf('<form method="post" action="%s" class="notice notice-warning inline"><p>%s <button type="submit" class="button" name="wpml" value="1">%s</button></p><input type="hidden" name="action" value="%s">', esc_url(admin_url('admin-post.php')), esc_html($line), esc_html__('Leave these to Store words', 'mizzey-site'), esc_attr(self::ACTION));
            wp_nonce_field(self::ACTION);
            echo '</form>';
        }
    }

    /** @param array<string,string> $args */
    private static function paging(array $args, int $page, int $pages): void
    {
        if ($pages < 2) {
            return;
        }
        unset($args['paged']);
        $links = paginate_links(['base' => add_query_arg(array_map('rawurlencode', $args), admin_url('admin.php')) . '%_%', 'format' => '&paged=%#%', 'current' => $page, 'total' => $pages]);
        printf('<nav class="mizzey-words__paging" aria-label="%s">%s</nav>', esc_attr__('Pages of sentences', 'mizzey-site'), wp_kses_post((string) $links));
    }

    public static function post(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to change the store words.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput -- each text is cleaned and judged in save().
        $posted = wp_unslash($_POST);
        // phpcs:enable
        $result = isset($posted['wpml']) ? ['count' => 0, 'refused' => [], 'wpml' => WpmlOverlap::take()] : self::save(is_array($posted) ? $posted : []);
        set_transient(self::RESULT . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS);
        $back = isset($posted['back']) && is_string($posted['back']) ? $posted['back'] : '';
        wp_safe_redirect(wp_validate_redirect($back, admin_url('admin.php?page=' . self::PAGE)));
        exit;
    }

    /**
     * @param array<string,mixed> $posted Unslashed.
     * @return array{count:int,refused:array<string,array<string,array<int,array{0:string,1:string}>>>}
     */
    public static function save(array $posted): array
    {
        $all     = WordsList::all();
        $count   = 0;
        $refused = [];
        if (is_string($posted['reset'] ?? null)) {
            [$language, $id] = array_pad(explode(':', $posted['reset'], 2), 2, '');

            return ['count' => isset($all[$id]) && StoreWords::set($language, $all[$id]['key'], '') ? 1 : 0, 'refused' => []];
        }
        foreach (StoreWords::LANGUAGES as $language) {
            $fields = is_array($posted['words'][$language] ?? null) ? $posted['words'][$language] : [];
            foreach ($fields as $id => $forms) {
                $row = $all[(string) $id] ?? null;
                if ($row === null || ! is_array($forms)) {
                    continue;
                }
                $plural = $row['plural'] !== '';
                $before = StoreWords::kept()[$language][$row['key']] ?? '';
                $words  = $plural ? (array) ($before === '' ? [] : $before) : (string) (is_array($before) ? '' : $before);
                foreach (array_keys($row[$language]) as $i) {
                    $lines = str_contains($row['single'], "\n");
                    $was   = $posted['was'][$language][$id][$i] ?? null;
                    if (! is_string($forms[$i] ?? null) || (is_string($was) && $was === md5(WordsRules::clean($forms[$i], $lines)))) {
                        continue; // As the page was opened with.
                    }
                    $text = WordsRules::clean($forms[$i], $lines);
                    $why  = $text === '' || $text === $row[$language][$i] ? '' : WordsRules::problem($text, $plural ? [$row[$language][$i], $row['single'], $row['plural']] : [$row[$language][0], $row['single']]);
                    if ($why !== '') {
                        $refused[$language][(string) $id][$i] = [mb_substr($text, 0, 2 * WordsRules::LONGEST), $why];
                        continue;
                    }
                    // The shipped words typed back are the shipped words.
                    $text = $text === $row[$language][$i] ? '' : $text;
                    if ($plural) {
                        $words[$i] = $text;
                    } else {
                        $words = $text;
                    }
                }
                $count += StoreWords::set($language, $row['key'], $words) ? 1 : 0;
            }
        }

        return ['count' => $count, 'refused' => $refused];
    }
}
