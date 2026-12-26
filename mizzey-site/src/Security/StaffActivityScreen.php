<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

use MizzeySite\Admin\StoreSection;

defined('ABSPATH') || exit;

/**
 * The log, searchable in the standard administration (ADM-132): CoreX, Site and security, Activity log. Sign-ins and security events are
 * read from CoreX Activity and filtered by account, event, outcome and dates; order notes, which WooCommerce keeps on
 * each order, are searched by their text. The screen only reads: no entry can be changed or deleted from the interface
 * (ADM-133), and CoreX's own activity routes are read-only too. Entries leave only when CoreX's retention expires them.
 *
 * Only the owner and administrators see it (`manage_options`, as CoreX's activity routes ask).
 *
 * Register ids: ADM-132, ADM-133. See specs/031-staff-activity-log.
 */
final class StaffActivityScreen
{
    public const SLUG     = StoreSection::SITE;
    public const CAP      = 'manage_options';
    public const PER_PAGE = 50;

    /** @return array<string,string> */
    public static function kinds(): array
    {
        return [
            StaffActivityLog::SIGNIN          => __('Staff sign-in', 'mizzey-site'),
            StaffActivityLog::SIGNIN_FAILED   => __('Failed sign-in', 'mizzey-site'),
            StaffActivityLog::SECOND_FACTOR   => __('Failed second factor', 'mizzey-site'),
            StaffActivityLog::LOCKOUT         => __('Locked out', 'mizzey-site'),
            StaffActivityLog::SIGNOUT         => __('Staff sign-out', 'mizzey-site'),
            StaffActivityLog::RESET_REQUESTED => __('Password reset requested', 'mizzey-site'),
            StaffActivityLog::RESET_DONE      => __('Password reset', 'mizzey-site'),
            StaffActivityLog::AGENCY_CONTENT  => __('Agency: content saved', 'mizzey-site'),
            StaffActivityLog::AGENCY_DELETED  => __('Agency: content deleted', 'mizzey-site'),
            StaffActivityLog::AGENCY_MEDIA    => __('Agency: media added', 'mizzey-site'),
            StaffActivityLog::AGENCY_TRACKING => __('Agency: tracking changed', 'mizzey-site'),
            StaffActivityLog::ASSISTANT_REFUSED => __('Assistant: refused', 'mizzey-site'),
        ];
    }

    /** @return array<string,string> CoreX's word for how it ended => ours */
    private static function outcomes(): array
    {
        return ['success' => __('Succeeded', 'mizzey-site'), 'failure' => __('Failed', 'mizzey-site'), 'denied' => __('Refused', 'mizzey-site')];
    }

    /**
     * The filters in the request, checked.
     *
     * @return array{account:string,kind:string,outcome:string,from:string,to:string,page:int,notes:string}
     */
    public static function request(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only screen.
        $get  = static fn (string $key): string => isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
        $date = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : '';
        $kind = $get('kind');
        $out  = $get('outcome');
        $values = [
            'account' => mb_substr($get('account'), 0, 100),
            'kind'    => array_key_exists($kind, self::kinds()) ? $kind : '',
            'outcome' => array_key_exists($out, self::outcomes()) ? $out : '',
            'from'    => $date($get('from')),
            'to'      => $date($get('to')),
            'page'    => max(1, absint($get('paged'))),
            'notes'   => mb_substr($get('notes'), 0, 100),
        ];
        // phpcs:enable

        return $values;
    }

    /**
     * The log's entries for the filters: CoreX's query, kept to the security area and to Mizzey's events.
     *
     * @param array{account:string,kind:string,outcome:string,from:string,to:string,page:int} $f
     * @return list<\Corex\Activity\ActivityEvent>|null Null when the account searched for does not exist.
     */
    public static function entries(array $f): ?array
    {
        $filters = self::filters($f);
        if ($filters === null) {
            return null;
        }

        return array_values(array_filter(self::query($filters, $f['page']), static fn ($e): bool => str_starts_with((string) $e->kind, StaffActivityLog::PREFIX)));
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<mixed>
     */
    private static function query(array $filters, int $page): array
    {
        if (! class_exists('\Corex\Boot') || ! \Corex\Boot::booted()) {
            return [];
        }

        return \Corex\Boot::app()->container()->make(\Corex\Activity\ActivityService::class)->query($filters, $page, self::PER_PAGE);
    }

    /**
     * The number of the last page that holds anything, at least 1. CoreX's log has no count, so pages are asked for:
     * twice as far each time until one is empty, then halfway between.
     *
     * @param callable(int): bool $has whether a page holds an entry
     */
    public static function lastPage(callable $has): int
    {
        $full = 1;
        $empty = 2;
        while ($has($empty)) {
            $full = $empty;
            $empty *= 2;
        }
        while ($empty - $full > 1) {
            $middle = intdiv($full + $empty, 2);
            if ($has($middle)) {
                $full = $middle;
            } else {
                $empty = $middle;
            }
        }

        return $full;
    }

    /**
     * CoreX's filters for the ones asked for, or null when the account does not exist.
     *
     * @param array{account:string,kind:string,outcome:string,from:string,to:string} $f
     * @return array<string,mixed>|null
     */
    private static function filters(array $f): ?array
    {
        // The word for the area is CoreX's ActivityEvent::AREA_SECURITY, written out so that a store without CoreX still opens.
        $filters = ['area' => 'security'];
        if ($f['account'] !== '') {
            $user = get_user_by('login', $f['account']) ?: get_user_by('email', $f['account']);
            if (! $user instanceof \WP_User) {
                return null;
            }
            $filters['actor_id'] = $user->ID;
        }
        if ($f['kind'] !== '') {
            $filters['kind'] = $f['kind'];
        }
        if ($f['outcome'] !== '') {
            $filters['outcome'] = $f['outcome'];
        }
        $tz = wp_timezone();
        if ($f['from'] !== '') {
            $filters['date_from'] = (new \DateTimeImmutable($f['from'] . ' 00:00:00', $tz))->setTimezone(new \DateTimeZone('UTC'));
        }
        if ($f['to'] !== '') {
            $filters['date_to'] = (new \DateTimeImmutable($f['to'] . ' 23:59:59', $tz))->setTimezone(new \DateTimeZone('UTC'));
        }

        return $filters;
    }

    /**
     * Order notes whose text contains the words searched for, newest first.
     *
     * @return list<object{comment_ID:string,comment_post_ID:string,comment_date:string,comment_author:string,comment_content:string}>
     */
    public static function notes(string $text): array
    {
        if ($text === '') {
            return [];
        }
        global $wpdb;
        $like = '%' . $wpdb->esc_like($text) . '%';

        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT comment_ID, comment_post_ID, comment_date, comment_author, comment_content FROM {$wpdb->comments} WHERE comment_type = 'order_note' AND comment_content LIKE %s ORDER BY comment_date_gmt DESC, comment_ID DESC LIMIT 50",
            $like
        )); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to see the activity log.', 'mizzey-site'), '', ['response' => 403]);
        }
        $f = self::request();
        $filters = self::filters($f);
        $last = 1;
        $entries = null;
        $read = true;
        try {
            $last = $filters === null ? 1 : self::lastPage(static fn (int $page): bool => self::query($filters, $page) !== []);
            $f['page'] = min($f['page'], $last);
            $entries = self::entries($f);
        } catch (\Throwable $e) {
            // The rest of the page still opens, and says that this log is not an empty one.
            $read = false;
            wc_get_logger()->error('staff log: cannot be read: ' . $e->getMessage(), ['source' => 'mizzey-staff-log']);
        }

        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Sign-ins and security events', 'mizzey-site') . '</h2>';
        printf('<p>%s</p>', esc_html__('Kept for a year. Entries cannot be changed or deleted here.', 'mizzey-site'));
        self::filterForm();
        printf(
            '<p class="corex-field mizzey-settings__field"><label for="mizzey-log-account">%s</label><input type="search" id="mizzey-log-account" name="account" value="%s" aria-describedby="mizzey-log-account-help"><span class="description" id="mizzey-log-account-help">%s</span></p>',
            esc_html__('Account', 'mizzey-site'),
            esc_attr($f['account']),
            esc_html__('Username or email', 'mizzey-site')
        );
        self::choice('kind', __('Event', 'mizzey-site'), __('All events', 'mizzey-site'), self::kinds(), $f['kind']);
        self::choice('outcome', __('Outcome', 'mizzey-site'), __('Any', 'mizzey-site'), self::outcomes(), $f['outcome']);
        foreach (['from' => __('From', 'mizzey-site'), 'to' => __('To', 'mizzey-site')] as $name => $label) {
            printf('<p class="corex-field mizzey-settings__field"><label for="mizzey-log-%1$s">%2$s</label><input type="date" id="mizzey-log-%1$s" name="%1$s" value="%3$s"></p>', esc_attr($name), esc_html($label), esc_attr($f[$name]));
        }
        printf('<p class="corex-field mizzey-settings__field"><button type="submit" class="button">%s</button></p></form>', esc_html__('Search', 'mizzey-site'));

        if (! $read) {
            printf('<p role="alert">%s</p>', esc_html__('The log cannot be read. The reason is in WooCommerce, Status, Logs (mizzey-staff-log).', 'mizzey-site'));
        } elseif ($entries === null) {
            printf('<p>%s</p>', esc_html__('No account has that username or email.', 'mizzey-site'));
        } else {
            self::log($entries);
            self::pages($f['page'], $last);
        }
        echo '</section>';

        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Order notes', 'mizzey-site') . '</h2>';
        self::filterForm();
        printf('<p class="corex-field mizzey-settings__field"><label for="mizzey-log-notes">%s</label><input type="search" id="mizzey-log-notes" name="notes" value="%s"></p>', esc_html__('Words in the note', 'mizzey-site'), esc_attr($f['notes']));
        printf('<p class="corex-field mizzey-settings__field"><button type="submit" class="button">%s</button></p></form>', esc_html__('Search notes', 'mizzey-site'));
        if ($f['notes'] !== '') {
            self::noteRows(self::notes($f['notes']));
        }
        echo '</section>';
    }

    private static function filterForm(): void
    {
        printf('<form class="mizzey-settings__pairs" method="get" action="%s">', esc_url(admin_url('admin.php')));
        printf('<input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="activity">', esc_attr(self::SLUG));
    }

    /** @param array<string,string> $options */
    private static function choice(string $name, string $label, string $any, array $options, string $chosen): void
    {
        printf('<p class="corex-field mizzey-settings__field"><label for="mizzey-log-%1$s">%2$s</label><select id="mizzey-log-%1$s" name="%1$s"><option value="">%3$s</option>', esc_attr($name), esc_html($label), esc_html($any));
        foreach ($options as $key => $text) {
            printf('<option value="%s"%s>%s</option>', esc_attr($key), selected($chosen, $key, false), esc_html($text));
        }
        echo '</select></p>';
    }

    /** @param list<string> $headings */
    private static function table(string $name, array $headings): void
    {
        printf('<div class="mizzey-settings__table" role="region" tabindex="0" aria-label="%s"><table class="widefat striped"><thead><tr>', esc_attr($name));
        foreach ($headings as $heading) {
            printf('<th scope="col">%s</th>', esc_html($heading));
        }
        echo '</tr></thead><tbody>';
    }

    /** @param list<\Corex\Activity\ActivityEvent> $entries */
    private static function log(array $entries): void
    {
        self::table(__('Sign-ins and security events', 'mizzey-site'), [__('When', 'mizzey-site'), __('Event', 'mizzey-site'), __('Account', 'mizzey-site'), __('As typed', 'mizzey-site'), __('Outcome', 'mizzey-site'), __('Address', 'mizzey-site'), __('Detail', 'mizzey-site')]);
        $kinds    = self::kinds();
        $outcomes = self::outcomes();
        foreach ($entries as $e) {
            $ctx    = (array) $e->context;
            $detail = array_filter([
                isset($ctx['reason']) ? (string) $ctx['reason'] : '',
                /* translators: %s: the time a lockout ends. */
                isset($ctx['locked_until']) && $ctx['locked_until'] !== '' ? sprintf(__('until %s', 'mizzey-site'), (string) $ctx['locked_until']) : '',
            ]);
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $e->occurredAt->getTimestamp())),
                esc_html($kinds[$e->kind] ?? $e->kind),
                esc_html($e->actorLabel),
                esc_html($e->targetLabel),
                esc_html($outcomes[$e->outcome] ?? $e->outcome),
                esc_html((string) ($ctx['address'] ?? '')),
                esc_html(implode(', ', $detail))
            );
        }
        if ($entries === []) {
            printf('<tr><td colspan="7">%s</td></tr>', esc_html__('No entries match.', 'mizzey-site'));
        }
        echo '</tbody></table></div>';
    }

    private static function pages(int $page, int $last): void
    {
        if ($last === 1) {
            return;
        }
        $base = remove_query_arg('paged');
        printf('<nav class="mizzey-settings__pages" aria-label="%s">', esc_attr__('Pages of the log', 'mizzey-site'));
        if ($page > 1) {
            printf('<a class="button" href="%s">%s</a>', esc_url(add_query_arg('paged', $page - 1, $base)), esc_html__('Newer', 'mizzey-site'));
        }
        /* translators: 1: the page shown, 2: the number of pages. */
        printf('<span>%s</span>', esc_html(sprintf(__('Page %1$d of %2$d', 'mizzey-site'), $page, $last)));
        if ($page < $last) {
            printf('<a class="button" href="%s">%s</a>', esc_url(add_query_arg('paged', $page + 1, $base)), esc_html__('Older', 'mizzey-site'));
        }
        echo '</nav>';
    }

    /** @param list<object{comment_ID:string,comment_post_ID:string,comment_date:string,comment_author:string,comment_content:string}> $rows */
    private static function noteRows(array $rows): void
    {
        self::table(__('Order notes', 'mizzey-site'), [__('When', 'mizzey-site'), __('Order', 'mizzey-site'), __('By', 'mizzey-site'), __('Note', 'mizzey-site')]);
        foreach ($rows as $n) {
            $order = wc_get_order((int) $n->comment_post_ID);
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html((string) mysql2date(get_option('date_format') . ' ' . get_option('time_format'), (string) $n->comment_date)),
                $order instanceof \WC_Order ? sprintf('<a href="%s">#%s</a>', esc_url($order->get_edit_order_url()), esc_html((string) $order->get_order_number())) : esc_html((string) $n->comment_post_ID),
                esc_html((string) $n->comment_author),
                esc_html(wp_strip_all_tags((string) $n->comment_content))
            );
        }
        if ($rows === []) {
            printf('<tr><td colspan="4">%s</td></tr>', esc_html__('No order notes match.', 'mizzey-site'));
        }
        echo '</tbody></table></div>';
    }
}
