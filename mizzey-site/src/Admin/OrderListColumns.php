<?php
/**
 * The orders list's columns, queues and marks (specs/094-admin-look-and-orders, FR-011 to FR-015; ADM-83, ADM-159).
 *
 * WooCommerce keeps the list: its table, its queries, its filters and its bulk actions. This class only adds columns
 * beside its own, puts its status links in the order staff work in, and marks the orders that need a look. Every value
 * is read from the order the row is already drawn from, so a longer list asks the database nothing more (FR-013). The
 * courier's three columns stay its own. WooCommerce's four start hidden (OrderListTidy) and Screen Options brings any
 * of them back. The layout is in assets/admin-lists.css.
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Shipping\CarrierStatus;

defined('ABSPATH') || exit;

final class OrderListColumns
{
    public const HANDLE = 'mizzey-admin-lists';

    /** The number of days after which an order still with the store is marked. */
    public const WAITING_OPTION  = 'mizzey_order_waiting_days';
    public const WAITING_DEFAULT = 2;

    /** Set once a person's saved columns have been brought up to date, so their later choices are never undone. */
    public const SEEN_META = 'mizzey_order_columns_seen';

    /** The orders that wait on the store itself; the others wait on the courier, the bank or the customer. */
    private const WAITING = ['on-hold', 'processing', StatusModel::PREPARING];

    /** Always shown, in the order an order moves through them, after All. */
    private const QUEUES = [
        'wc-on-hold',
        'wc-processing',
        'wc-' . StatusModel::PREPARING,
        'wc-' . StatusModel::SHIPPED,
        'wc-' . StatusModel::OUT_FOR_DELIVERY,
        'wc-' . StatusModel::DELIVERY_FAILED,
        'wc-' . StatusModel::COD_COLLECTED,
    ];

    /** Shown after the queues, when there is an order in them. */
    private const REST = ['wc-completed', 'wc-pending', 'wc-failed', 'wc-cancelled', 'wc-refunded', 'wc-checkout-draft', 'draft', 'trash'];

    public static function register(): void
    {
        $screen = OrderListTidy::SCREEN;
        // After the courier (10), which takes three of WooCommerce's columns out and puts them back at the end.
        add_filter("manage_{$screen}_columns", [self::class, 'columns'], 20);
        // After the courier's own cell, which our words for a failed sync follow.
        add_action("manage_{$screen}_custom_column", [self::class, 'cell'], 20, 2);
        add_filter('list_table_primary_column', [self::class, 'primary'], 10, 2);
        add_filter('woocommerce_shop_order_list_table_sortable_columns', [self::class, 'sortable']);
        add_filter('woocommerce_shop_order_list_table_order_css_classes', [self::class, 'rowClasses'], 10, 2);
        add_filter("views_{$screen}", [self::class, 'views'], 20);
        add_action("load-{$screen}", [self::class, 'keepChoice']);
        add_action('admin_print_styles', [self::class, 'sheet'], 15);
    }

    /** The layout of the orders and the products list, for everyone whatever their colour scheme (FR-003). */
    public static function sheet(): void
    {
        $screen = get_current_screen();
        if ($screen === null || ! in_array($screen->id, [OrderListTidy::SCREEN, 'edit-product'], true)) {
            return;
        }
        $file = dirname(__DIR__, 2) . '/assets/admin-lists.css';
        $deps = array_values(array_filter(['woocommerce_admin_styles', 'myCSS'], static fn (string $handle): bool => wp_style_is($handle, 'enqueued')));
        wp_enqueue_style(self::HANDLE, plugins_url('mizzey-site/assets/admin-lists.css'), $deps, is_readable($file) ? (string) filemtime($file) : '1');
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public static function columns($columns): array
    {
        $columns = (array) $columns;
        $first   = isset($columns['cb']) ? ['cb' => $columns['cb']] : [];
        $first  += [
            'mizzey_order'  => __('Order', 'mizzey-site'),
            'mizzey_placed' => __('Placed', 'mizzey-site'),
            'mizzey_items'  => __('Items', 'mizzey-site'),
            'mizzey_total'  => __('Total', 'mizzey-site'),
            'mizzey_status' => __('Status', 'mizzey-site'),
        ];
        // The courier's own columns and cells, under shorter headings.
        $first += array_intersect_key([
            'bosta_tracking_number' => __('Tracking', 'mizzey-site'),
            'bosta_status'          => __('Bosta', 'mizzey-site'),
            'bosta_sync_status'     => __('Sync', 'mizzey-site'),
        ], $columns);
        $first['mizzey_next'] = __('Next step', 'mizzey-site');
        // Screen Options lists every heading, so WooCommerce's four say whose they are.
        foreach (OrderListTidy::WOOCOMMERCE as $key) {
            if (isset($columns[$key])) {
                /* translators: %s: the heading of one of WooCommerce's own columns, for example Order. */
                $columns[$key] = sprintf(__('%s (WooCommerce)', 'mizzey-site'), $columns[$key]);
            }
        }

        return $first + $columns;
    }

    /**
     * A person who chose their columns before ours existed would see WooCommerce's four beside ours: they are hidden
     * for them once, and what they show or hide afterwards is theirs.
     */
    public static function keepChoice(): void
    {
        $user = get_current_user_id();
        if ($user === 0 || get_user_meta($user, self::SEEN_META, true) !== '') {
            return;
        }
        $key   = 'manage' . OrderListTidy::SCREEN . 'columnshidden';
        $saved = get_user_option($key);
        if (is_array($saved)) {
            update_user_meta($user, $key, array_values(array_unique(array_merge($saved, OrderListTidy::WOOCOMMERCE))));
        }
        update_user_meta($user, self::SEEN_META, '1');
    }

    /**
     * @param mixed $column
     * @param mixed $screen
     * @return mixed
     */
    public static function primary($column, $screen)
    {
        return $screen === OrderListTidy::SCREEN ? 'mizzey_order' : $column;
    }

    /**
     * WooCommerce's own sorting fields under our keys.
     *
     * @param mixed $columns
     * @return array<string, mixed>
     */
    public static function sortable($columns): array
    {
        return ['mizzey_order' => 'ID', 'mizzey_placed' => 'date', 'mizzey_total' => 'order_total'] + (array) $columns;
    }

    /**
     * @param mixed $classes
     * @param mixed $order
     * @return mixed
     */
    public static function rowClasses($classes, $order)
    {
        if (! is_array($classes) || ! $order instanceof \WC_Order) {
            return $classes;
        }
        if (self::waitingDays($order) !== null) {
            $classes[] = 'mizzey-waiting';
        }
        if ($order->get_status() === StatusModel::DELIVERY_FAILED) {
            $classes[] = 'mizzey-returned';
        }

        return $classes;
    }

    /** How many whole days an order has waited on the store, once past the limit; null when it is not late. */
    public static function waitingDays(\WC_Order $order): ?int
    {
        if (! in_array($order->get_status(), self::WAITING, true)) {
            return null;
        }
        $since = StatusModel::inStatusSince($order);
        if ($since === null) {
            return null;
        }
        $limit = filter_var(
            get_option(self::WAITING_OPTION, self::WAITING_DEFAULT),
            FILTER_VALIDATE_INT,
            ['options' => ['default' => self::WAITING_DEFAULT, 'min_range' => 1, 'max_range' => 30]]
        );
        $past = time() - $since;

        return $past > $limit * DAY_IN_SECONDS ? intdiv($past, DAY_IN_SECONDS) : null;
    }

    /** The courier's own rule for "Failed": it gave no tracking number and its last answer was a failure. */
    public static function syncFailed(\WC_Order $order): bool
    {
        return empty($order->get_meta('bosta_tracking_number', true)) && $order->get_meta('bosta_sync_status', true) === 'failed';
    }

    /**
     * Whether the courier itself said the parcel came back. Staff may put items back on the strength of the words, so
     * a Delivery Failed set by hand, or a code still in review, is not enough (N-5).
     */
    public static function parcelReturned(\WC_Order $order): bool
    {
        return $order->get_status() === StatusModel::DELIVERY_FAILED
            && preg_match('/^[^:]+:(\d+)$/', (string) $order->get_meta(CarrierStatus::APPLIED, true), $code) === 1
            && CarrierStatus::stateFor($code[1]) === 'returned';
    }

    /**
     * @param mixed $column
     * @param mixed $order
     */
    public static function cell($column, $order): void
    {
        if (! $order instanceof \WC_Order) {
            return;
        }
        match ($column) {
            'mizzey_order'      => self::order($order),
            'mizzey_placed'     => self::placed($order),
            'mizzey_items'      => self::items($order),
            'mizzey_total'      => self::total($order),
            'mizzey_status'     => print self::pill($order),
            'mizzey_next'       => self::next($order),
            'bosta_sync_status' => self::sync($order),
            'bosta_tracking_number', 'bosta_status', 'bosta_delivery_date' => self::courier($order, $column),
            default             => null,
        };
    }

    /** The courier writes "---" where it has nothing to say; the sheet hides that, and this is what is seen and heard. */
    private static function courier(\WC_Order $order, string $column): void
    {
        if (empty($order->get_meta($column, true))) {
            echo self::dash(__('Nothing from the courier yet', 'mizzey-site'));
        }
    }

    private static function order(\WC_Order $order): void
    {
        $name = trim(sprintf(
            /* translators: 1: first name, 2: last name. */
            _x('%1$s %2$s', 'full name', 'mizzey-site'),
            $order->get_billing_first_name(),
            $order->get_billing_last_name()
        ));
        $name = $name !== '' ? $name : trim($order->get_billing_company());
        // The same filter as WooCommerce's own Order column.
        $name  = (string) apply_filters('woocommerce_admin_order_buyer_name', $name !== '' ? $name : self::accountName($order), $order);
        $label = '<strong><span class="mizzey-number">#' . esc_html($order->get_order_number()) . '</span>'
            . ($name !== '' ? ' <span class="mizzey-name">' . esc_html($name) . '</span>' : '') . '</strong>';
        // As in WooCommerce's column, an order in the trash has no preview and cannot be opened. The preview is its own:
        // its script, and what the courier adds to it, look for this class and this number.
        if ($order->get_status() === 'trash') {
            echo $label;
        } else {
            printf(
                '<a href="#" class="order-preview" data-order-id="%1$s" title="%2$s">%3$s</a>',
                esc_attr((string) $order->get_id()),
                esc_attr__('Preview', 'mizzey-site'),
                esc_html__('Preview', 'mizzey-site') . self::heard(' #' . $order->get_order_number())
            );
            printf('<a href="%s" class="order-view">%s</a>', esc_url($order->get_edit_order_url()), $label);
        }
        echo '<span class="mizzey-sub">' . self::place($order) . '</span>';
        // A closed row on a phone shows this cell alone, so the status and the marks are in it there. The sheet draws
        // them here or in their own columns, never in both, and a screen reader follows it.
        echo '<span class="mizzey-phone">' . self::pill($order) . self::marks($order)
            . (self::syncFailed($order) ? self::mark('sync', 'warning', __('Sync failed', 'mizzey-site')) : '') . '</span>';
    }

    /**
     * The account's name for an order that carries none, as WooCommerce prints it. The accounts of the whole page are
     * read together the first time one is needed.
     */
    private static function accountName(\WC_Order $order): string
    {
        $customer = (int) $order->get_customer_id();
        if ($customer === 0) {
            return '';
        }
        $ids = [$customer];
        foreach ((array) wc_get_container()->get(ListTable::class)->items as $other) {
            if ($other instanceof \WC_Order) {
                $ids[] = (int) $other->get_customer_id();
            }
        }
        cache_users(array_values(array_unique(array_filter($ids))));
        $user = get_user_by('id', $customer);

        return $user ? ucwords($user->display_name) : '';
    }

    private static function place(\WC_Order $order): string
    {
        $city = trim($order->get_billing_city());
        if ($city === '') {
            return self::dash(__('No city', 'mizzey-site'));
        }
        $state  = $order->get_billing_state();
        $states = WC()->countries->get_states($order->get_billing_country());
        $state  = trim(is_array($states) ? (string) ($states[$state] ?? $state) : $state);
        /* translators: 1: city, 2: governorate. */
        return esc_html($state === '' || $state === $city ? $city : sprintf(__('%1$s, %2$s', 'mizzey-site'), $city, $state));
    }

    /** The date as WooCommerce's own column prints it, and under it what makes the order late or back. */
    private static function placed(\WC_Order $order): void
    {
        $date = $order->get_date_created();
        if ($date === null) {
            echo self::dash(__('No date', 'mizzey-site'));
        } else {
            $at    = $date->getTimestamp();
            $shown = $at > time() - DAY_IN_SECONDS && $at <= time()
                /* translators: %s: a length of time, for example 2 hours. */
                ? sprintf(_x('%s ago', '%s = human-readable time difference', 'mizzey-site'), human_time_diff($at, time()))
                : $date->date_i18n((string) apply_filters('woocommerce_admin_order_date_format', __('M j, Y', 'mizzey-site')));
            printf(
                '<time datetime="%1$s" title="%2$s">%3$s</time>',
                esc_attr($date->date('c')),
                esc_attr($date->date_i18n(get_option('date_format') . ' ' . get_option('time_format'))),
                esc_html($shown)
            );
        }
        echo self::marks($order);
    }

    private static function marks(\WC_Order $order): string
    {
        $marks = '';
        $days  = self::waitingDays($order);
        if ($days !== null) {
            /* translators: %s: number of days. */
            $marks .= self::mark('waiting', 'clock', sprintf(_n('Waiting %s day', 'Waiting %s days', $days, 'mizzey-site'), number_format_i18n($days)));
        }
        if (self::parcelReturned($order)) {
            $marks .= self::mark('returned', 'undo', __('Parcel returned', 'mizzey-site'));
        }

        return $marks;
    }

    /** The count and the first name, with the whole list for a pointer, the keyboard and a screen reader. */
    private static function items(\WC_Order $order): void
    {
        $lines = [];
        foreach ($order->get_items() as $item) {
            $lines[] = [esc_html(wp_strip_all_tags($item->get_name())), (int) $item->get_quantity()];
        }
        if ($lines === []) {
            echo self::dash(__('No items', 'mizzey-site'));

            return;
        }
        $count = count($lines);
        /* translators: %s: number of different items in the order. */
        $words = sprintf(_n('%s item', '%s items', $count, 'mizzey-site'), number_format_i18n($count));
        $all   = '';
        foreach ($lines as [$name, $quantity]) {
            $all .= '<span dir="auto">' . $name . ($quantity !== 1 ? ' &times; ' . esc_html(number_format_i18n($quantity)) : '') . '</span> ';
        }
        // no-link: WooCommerce opens the order on a press anywhere else in the row, and a tap here is for the list.
        echo '<span class="mizzey-items no-link" tabindex="0"><span class="mizzey-count">' . esc_html($words) . '</span>'
            . '<span class="mizzey-sub" dir="auto" aria-hidden="true">' . $lines[0][0] . '</span>'
            . '<span class="mizzey-all">' . $all . '</span></span>';
    }

    private static function total(\WC_Order $order): void
    {
        $method = trim(wp_strip_all_tags((string) $order->get_payment_method_title()));
        echo '<span class="mizzey-amount">' . wp_kses_post($order->get_formatted_order_total()) . '</span>'
            . ($method !== '' ? '<span class="mizzey-sub">' . esc_html($method) . '</span>' : '');
    }

    private static function pill(\WC_Order $order): string
    {
        $status = $order->get_status();
        $sign   = $status === StatusModel::DELIVERY_FAILED ? self::sign('warning') : '';

        return sprintf(
            '<mark class="order-status status-%1$s" title="%2$s"><span>%3$s</span></mark>',
            esc_attr(sanitize_html_class($status)),
            esc_attr(self::fullName($status)),
            $sign . self::named($status)
        );
    }

    /** The way into the order until the row carries its own step, and always with scripts off (AC-3). */
    private static function next(\WC_Order $order): void
    {
        if ($order->get_status() === 'trash') {
            return;
        }
        printf(
            '<span class="mizzey-next" data-order="%1$s"><a class="button" href="%2$s">%3$s</a></span>',
            esc_attr((string) $order->get_id()),
            esc_url($order->get_edit_order_url()),
            esc_html__('Open the order', 'mizzey-site') . self::heard(' #' . $order->get_order_number())
        );
    }

    /** The courier's badge says "Failed"; a screen reader also hears what failed (N-1). */
    private static function sync(\WC_Order $order): void
    {
        if (self::syncFailed($order)) {
            echo self::heard(__('Sync failed', 'mizzey-site'));
        }
    }

    /**
     * WooCommerce's status links in the order staff work in: the seven queues always, 0 included, then the rest. The
     * counts are the ones WooCommerce has just made; it gives no link to a status with none.
     *
     * @param mixed $views
     * @return mixed
     */
    public static function views($views)
    {
        if (! is_array($views) || $views === []) {
            return $views;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which list is on the screen; nothing is changed.
        $current = is_string($_REQUEST['status'] ?? null) ? sanitize_key(wp_unslash($_REQUEST['status'])) : '';
        $sorted  = isset($views['all']) ? ['all' => $views['all']] : [];
        foreach (self::QUEUES as $slug) {
            $sorted[$slug] = $views[$slug] ?? self::emptyQueue($slug, $slug === $current);
        }
        foreach (self::REST as $slug) {
            if (isset($views[$slug])) {
                $sorted[$slug] = $views[$slug];
            }
        }
        $sorted += $views;
        foreach ($sorted as $slug => $link) {
            $sorted[$slug] = self::link((string) $slug, (string) $link);
        }

        return $sorted;
    }

    private static function emptyQueue(string $slug, bool $current): string
    {
        return sprintf(
            $current ? '<a href="%1$s" class="current">%2$s <span class="count">(0)</span></a>' : '<a href="%1$s">%2$s <span class="count">(0)</span></a>',
            esc_url(add_query_arg('status', $slug, admin_url('admin.php?page=wc-orders'))),
            esc_html(StatusModel::name($slug))
        );
    }

    /** One of the list's links, with our short name where there is one and its brackets kept out of the drawing. */
    private static function link(string $slug, string $link): string
    {
        $full = StatusModel::name($slug);
        if (StatusModel::shortName($slug) !== $full) {
            $link = str_replace('>' . esc_html($full) . ' <', '>' . self::named($slug) . ' <', $link);
            $link = str_replace('<a ', sprintf('<a title="%s" ', esc_attr($full)), $link);
        }
        $link = str_replace('class="current"', 'class="current" aria-current="page"', $link);

        return (string) preg_replace('/\(([^()<>]*)\)(<\/span>)/', '<span class="mizzey-bracket">(</span>$1<span class="mizzey-bracket">)</span>$2', $link);
    }

    /** The registered name; trash and drafts are not order statuses, so WordPress has theirs, as in WooCommerce's list. */
    private static function fullName(string $status): string
    {
        $known = in_array($status, ['trash', 'draft', 'auto-draft'], true) ? get_post_status_object($status) : null;

        return $known ? (string) $known->label : StatusModel::name($status);
    }

    /** The short name to look at and the register's full name to hear; one name when they are the same. */
    private static function named(string $status): string
    {
        $name  = StatusModel::name($status);
        $full  = self::fullName($status);
        $short = StatusModel::shortName($status);

        return $short === $name
            ? esc_html($full)
            : '<span aria-hidden="true">' . esc_html($short) . '</span>' . self::heard($full);
    }

    private static function mark(string $kind, string $icon, string $words): string
    {
        return sprintf('<span class="mizzey-mark mizzey-mark-%s">%s</span>', $kind, self::sign($icon) . esc_html($words));
    }

    private static function sign(string $icon): string
    {
        return sprintf('<span class="mizzey-sign dashicons dashicons-%s" aria-hidden="true"></span>', $icon);
    }

    private static function heard(string $words): string
    {
        return '<span class="screen-reader-text">' . esc_html($words) . '</span>';
    }

    /** Nothing to show, said quietly to the eye and in words to a screen reader. */
    private static function dash(string $words): string
    {
        return '<span class="mizzey-none">' . '<span aria-hidden="true">&#8211;</span>' . self::heard($words) . '</span>';
    }
}
