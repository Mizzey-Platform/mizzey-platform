<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Sheet;

defined('ABSPATH') || exit;

use MizzeySite\Roles\StockSheetCapability;

/**
 * Products, Stock sheet: staff download the items on the store's own stock with their figures, type what they counted,
 * and upload the file to see what each row would do. Until they apply it with a reason, no figure changes; the last
 * sheet applied can be undone, and what became of the last five is shown.
 *
 * Every request asks for the permission first and then for its own nonce, which stands in the form's address, so an
 * upload larger than the server takes (which arrives with no fields at all) still gets its answer. The check, the
 * apply and the undo run in batches: the page's script asks for one after another, and without scripts a button does.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-001 to FR-009, FR-011 to FR-014, FR-026.
 */
final class StockSheetScreen
{
    public const SLUG = 'mizzey-stock-sheet';

    /** The bulk action on the products list. */
    public const BULK = 'mizzey_stock_sheet';

    public const DOWNLOAD = 'mizzey_stock_sheet_download';
    public const UPLOAD   = 'mizzey_stock_sheet_upload';
    public const CHECK    = 'mizzey_stock_sheet_check';
    public const DISCARD  = 'mizzey_stock_sheet_discard';
    public const APPLY    = 'mizzey_stock_sheet_apply';
    public const UNDO     = 'mizzey_stock_sheet_undo';

    /** When this user last downloaded a sheet. */
    public const DOWNLOADED = 'mizzey_stock_sheet_downloaded';

    /** The sheet's columns are read back by their names, so they are the same in every language. */
    private const HEADER = ['SKU', 'Product', 'Stock now', 'Held for open orders', 'Counted'];

    /** How many items with no SKU are named on the screen. */
    private const NAMED = 100;

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 60);
        add_action('admin_enqueue_scripts', [self::class, 'script']);
        add_action('admin_post_' . self::DOWNLOAD, [self::class, 'download']);
        add_action('admin_post_' . self::UPLOAD, [self::class, 'upload']);
        add_action('admin_post_' . self::CHECK, [self::class, 'check']);
        add_action('admin_post_' . self::DISCARD, [self::class, 'discard']);
        add_action('admin_post_' . self::APPLY, [self::class, 'apply']);
        add_action('admin_post_' . self::UNDO, [self::class, 'undo']);
        add_filter('bulk_actions-edit-product', [self::class, 'bulkAction']);
        add_filter('handle_bulk_actions-edit-product', [self::class, 'bulkDownload'], 10, 3);
    }

    public static function menu(): void
    {
        add_submenu_page('edit.php?post_type=product', __('Stock sheet', 'mizzey-site'), __('Stock sheet', 'mizzey-site'), StockSheetCapability::CAP, self::SLUG, [self::class, 'render']);
    }

    public static function script(string $hook): void
    {
        if ($hook !== 'product_page_' . self::SLUG) {
            return;
        }
        $file = WP_PLUGIN_DIR . '/mizzey-site/assets/stock-sheet.js';
        $look = WP_PLUGIN_DIR . '/mizzey-site/assets/stock-sheet.css';
        wp_enqueue_style('mizzey-stock-sheet', plugins_url('mizzey-site/assets/stock-sheet.css'), [], is_readable($look) ? (string) filemtime($look) : null);
        wp_enqueue_script('mizzey-stock-sheet', plugins_url('mizzey-site/assets/stock-sheet.js'), [], is_readable($file) ? (string) filemtime($file) : null, true);
    }

    /**
     * @param array<string,string> $actions
     * @return array<string,string>
     */
    public static function bulkAction(array $actions): array
    {
        return current_user_can(StockSheetCapability::CAP) ? $actions + [self::BULK => __('Download stock sheet', 'mizzey-site')] : $actions;
    }

    public static function render(): void
    {
        self::allow();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which message and page to show, not an action.
        $error = isset($_GET['sheet_error']) && is_string($_GET['sheet_error']) ? sanitize_key(wp_unslash($_GET['sheet_error'])) : '';
        $page  = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $kept  = isset($_GET['kept']) ? absint($_GET['kept']) : 0;
        $done  = isset($_GET['sheet_done']) && is_string($_GET['sheet_done']) ? sanitize_key(wp_unslash($_GET['sheet_done'])) : '';
        // phpcs:enable
        printf('<div class="wrap" id="mizzey-stock-sheet-screen"><h1>%s</h1>', esc_html__('Stock sheet', 'mizzey-site'));
        if ($error !== '') {
            printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($error === 'same' ? self::sameAgain($kept) : self::refusal($error)));
        }
        self::downloadPart();
        echo '<div id="mizzey-stock-sheet">' . self::sheetPart($page, $kept, self::ended($done)) . '</div><p id="mizzey-stock-sheet-said" class="screen-reader-text" role="status"></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where it is made.
    }

    public static function download(): void
    {
        self::allow(self::DOWNLOAD);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in allow().
        $category = isset($_POST['category']) ? absint($_POST['category']) : 0;
        $error = self::send($category > 0 ? SheetItems::inCategory($category) : null);
        if (isset($_POST['json'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in allow().
            nocache_headers();
            wp_send_json(['error' => self::refusal($error)]);
        }
        self::back($error);
    }

    /**
     * The products ticked on the products list. WordPress has checked the list's own nonce before this runs; it is
     * checked here too.
     *
     * @param mixed        $redirect
     * @param mixed        $action
     * @param array<mixed> $ids
     * @return mixed
     */
    public static function bulkDownload($redirect, $action, $ids)
    {
        if ($action !== self::BULK) {
            return $redirect;
        }
        self::allow('bulk-posts');

        return self::url(['sheet_error' => self::send(array_values(array_map('absint', (array) $ids)))]);
    }

    public static function upload(): void
    {
        self::allow(self::UPLOAD);
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in allow().
        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            self::back('too_big'); // PHP drops every field of a request over its own limit.
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- PHP's own array; each part is checked below.
        $file = isset($_FILES['sheet']) && is_array($_FILES['sheet']) ? $_FILES['sheet'] : [];
        $path = $file['tmp_name'] ?? '';
        $name = $file['name'] ?? '';
        $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (! is_string($path) || ! is_string($name) || ! is_int($code)) {
            self::back('unreadable');
        }
        if ($code !== UPLOAD_ERR_OK) {
            self::back(match ($code) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'too_big',
                UPLOAD_ERR_NO_FILE                        => 'no_file',
                default                                   => 'unreadable',
            });
        }
        if (! is_uploaded_file($path)) {
            self::back('unreadable');
        }
        $started = SheetRows::countStarted(isset($_POST['started']) && is_string($_POST['started']) ? sanitize_text_field(wp_unslash($_POST['started'])) : '', wp_timezone(), time());
        // phpcs:enable
        if (is_string($started)) {
            self::back($started);
        }
        if (SheetRows::current() !== null) {
            self::back('busy');
        }
        wp_raise_memory_limit('admin');
        try {
            $rows = SheetFile::read($path, $name);
        } catch (\DomainException $e) {
            self::back($e->getMessage());
        }
        if ($rows === []) {
            self::back('no_rows');
        }
        $same = SheetRows::sameAs($started, $rows);
        if ($same !== null) {
            self::back('same', ['kept' => $same['id']]);
        }
        try {
            $sheet = SheetRows::create(get_current_user_id(), $name, $started, $rows);
        } catch (\RuntimeException) {
            self::back('not_stored');
        }
        self::back($sheet > 0 ? '' : 'busy');
    }

    /** Checks the next batch. */
    public static function check(): void
    {
        self::run(self::CHECK, static function (int $sheet): string {
            SheetRows::check($sheet);

            return '';
        });
    }

    /** Applies the next batch of the open sheet; the first request brings the reason and the tick. */
    public static function apply(): void
    {
        self::run(self::APPLY, static function (int $sheet): string {
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in run().
            $reason = isset($_POST['reason']) && is_string($_POST['reason']) ? sanitize_text_field(wp_unslash($_POST['reason'])) : '';

            return SheetApply::apply($sheet, get_current_user_id(), $reason, isset($_POST['read']));
            // phpcs:enable
        });
    }

    /** Undoes the next batch of the last sheet applied. */
    public static function undo(): void
    {
        self::run(self::UNDO, static fn (int $sheet): string => SheetApply::undo($sheet, get_current_user_id()));
    }

    /**
     * One batch of a check, an apply or an undo. The page's script gets how far it is, and the whole part of the
     * screen with the first batch it asked for by a press and with the last one; without scripts the page comes back.
     *
     * @param callable(int): string $work Takes the sheet, answers why it was refused.
     */
    private static function run(string $action, callable $work): void
    {
        self::allow($action);
        try {
            $error = $work(self::sheetAsked());
        } catch (\RuntimeException) {
            $error = 'not_stored';
        }
        // To an upload, busy means that another sheet is open. Here it is this sheet, for the length of one batch.
        $error = $error === 'busy' ? 'working' : $error;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in allow().
        $json = isset($_POST['json']) && is_string($_POST['json']) ? sanitize_key($_POST['json']) : '';
        if ($json === '') {
            self::back($error);
        }
        nocache_headers();
        if ($error !== '') {
            wp_send_json(['error' => self::refusal($error), 'busy' => $error === 'working']);
        }
        $sheet = SheetRows::current();
        $going = $sheet !== null && $sheet['state'] === [self::CHECK => SheetRows::CHECKING, self::APPLY => SheetRows::APPLYING, self::UNDO => SheetRows::UNDOING][$action];
        wp_send_json([
            'done'  => $sheet['done'] ?? 0,
            'total' => $sheet['total'] ?? 0,
            'text'  => $sheet === null ? '' : self::progress($sheet),
            'html'  => $going && $json !== 'start' ? '' : self::sheetPart(1),
            'said'  => $action === self::CHECK && ! $going && $sheet !== null ? self::checked($sheet) : '',
        ]);
    }

    public static function discard(): void
    {
        self::allow(self::DISCARD);
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in allow().
        $stop = isset($_POST['stop']);
        $json = isset($_POST['json']);
        // phpcs:enable
        try {
            $error = SheetRows::discard(self::sheetAsked(), $stop);
        } catch (\RuntimeException) {
            $error = 'not_stored';
        }
        $error = $error === 'busy' ? 'working' : $error;
        $done  = $stop ? 'stopped' : 'discarded';
        if (! $json) {
            self::back($error, $error === '' ? ['sheet_done' => $done] : []);
        }
        nocache_headers();
        wp_send_json($error === '' ? ['html' => self::sheetPart(1, 0, self::ended($done))] : ['error' => self::refusal($error)]);
    }

    /** What a discard did, in words. */
    private static function ended(string $done): string
    {
        return match ($done) {
            'discarded' => __('The sheet was discarded. No stock figure was changed by it.', 'mizzey-site'),
            'stopped'   => __('The sheet was stopped. The rows applied before that stay applied.', 'mizzey-site'),
            default     => '',
        };
    }

    /** The permission, then the request's own nonce. */
    private static function allow(string $nonce = ''): void
    {
        if (! current_user_can(StockSheetCapability::CAP)) {
            wp_die(esc_html__('You are not allowed to use the stock sheet.', 'mizzey-site'), '', ['response' => 403]);
        }
        if ($nonce !== '') {
            check_admin_referer($nonce);
        }
    }

    /** The sheet a request is about, so an old page cannot act on a newer one. */
    private static function sheetAsked(): int
    {
        return isset($_POST['sheet']) ? absint($_POST['sheet']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in allow().
    }

    /**
     * Sends the sheet of these products and ends the request, or says why there is none.
     *
     * @param list<int>|null $products
     */
    private static function send(?array $products): string
    {
        wp_raise_memory_limit('admin');
        // Taken before the figures are read: a sale while they are being read is then one after the count started.
        $now   = time();
        $items = SheetItems::survey($products)['rows'];
        if ($items === []) {
            return 'no_items';
        }
        if (count($items) > SheetFile::MAX_ROWS) {
            return 'too_many_items';
        }
        $ids   = array_column($items, 'id');
        try {
            $held = SheetItems::held($ids, $now);
        } catch (\RuntimeException) {
            return 'not_made';
        }
        $names = SheetItems::names($ids);
        $rows  = array_map(static fn (array $item): array => [$item['sku'], $names[$item['id']] ?? '', $item['figure'], $held[$item['id']] ?? 0, null], $items);
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a[1], $b[1]) ?: strnatcasecmp($a[0], $b[0]));
        $zip = class_exists(\ZipArchive::class);
        try {
            $file = $zip ? SheetFile::workbook(self::HEADER, $rows) : SheetFile::csv(self::HEADER, $rows);
        } catch (\RuntimeException) {
            return 'not_made';
        }
        update_user_meta(get_current_user_id(), self::DOWNLOADED, $now);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        nocache_headers();
        header('Content-Type: ' . ($zip ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8'));
        header('Content-Disposition: attachment; filename="stock-sheet-' . wp_date('Y-m-d-Hi', $now) . ($zip ? '.xlsx' : '.csv') . '"');
        header('Content-Length: ' . strlen($file));
        header('X-Content-Type-Options: nosniff');
        header('X-Mizzey-Downloaded: ' . self::started($now));
        echo $file; // phpcs:ignore WordPress.Security.EscapeOutput -- a file, not a page.
        exit;
    }

    /** The time of a download as the upload's field holds it, by the store's clock. */
    private static function started(int $at): string
    {
        return $at > 0 ? (string) wp_date('Y-m-d\TH:i:s', $at) : '';
    }

    /** @param array<string,string|int> $args */
    private static function back(string $error, array $args = []): never
    {
        wp_safe_redirect(self::url(($error === '' ? [] : ['sheet_error' => $error]) + $args));
        exit;
    }

    /** @param array<string,string|int> $args */
    private static function url(array $args = []): string
    {
        return add_query_arg(['post_type' => 'product', 'page' => self::SLUG] + $args, admin_url('edit.php'));
    }

    /** The start of a form that posts to one of the requests, its nonce in the address. */
    private static function form(string $action, string $attributes = ''): string
    {
        return sprintf('<form method="post" action="%s"%s>', esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . $action), $action)), $attributes);
    }

    private static function downloadPart(): void
    {
        $survey = SheetItems::survey();
        printf('<h2>%s</h2>', esc_html__('1. Download', 'mizzey-site'));
        printf('<p>%s</p>', esc_html(sprintf(
            /* translators: %s: how many items. */
            _n('%s item is on the store\'s own stock and has an SKU, so it has a row in the sheet.', '%s items are on the store\'s own stock and have an SKU, so each has a row in the sheet.', count($survey['rows']), 'mizzey-site'),
            number_format_i18n(count($survey['rows']))
        )));
        echo '<ul class="ul-disc">';
        foreach ([
            [__('Left out because their stock comes from the ERP: %s', 'mizzey-site'), $survey['erp']],
            [__('Left out because they hold no stock (virtual, grouped or external): %s', 'mizzey-site'), $survey['not_stocked']],
            [__('Left out because they have no SKU: %s', 'mizzey-site'), count($survey['no_sku'])],
        ] as [$text, $count]) {
            if ($count > 0) {
                printf('<li>%s</li>', esc_html(sprintf($text, number_format_i18n($count))));
            }
        }
        echo '</ul>';
        self::withoutSku($survey['no_sku']);
        echo self::form(self::DOWNLOAD, ' id="mizzey-stock-sheet-download"'); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where it is made.
        printf('<p><label for="mizzey-stock-sheet-category">%s</label> ', esc_html__('Which items', 'mizzey-site'));
        wp_dropdown_categories(['taxonomy' => 'product_cat', 'name' => 'category', 'id' => 'mizzey-stock-sheet-category', 'show_option_all' => __('All of them', 'mizzey-site'), 'hierarchical' => true, 'hide_empty' => false, 'orderby' => 'name']);
        printf(' <button type="submit" class="button button-primary">%s</button></p>', esc_html__('Download stock sheet', 'mizzey-site'));
        echo self::stopped(__('The sheet was not downloaded. Try again.', 'mizzey-site')) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where it is made.
        printf('<p class="description">%s</p>', esc_html__('For chosen products only, tick them on the products list and pick "Download stock sheet" from its bulk actions.', 'mizzey-site'));
    }

    /** @param list<int> $ids */
    private static function withoutSku(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        printf('<details><summary>%s</summary><ul class="ul-disc">', esc_html__('Items with no SKU', 'mizzey-site'));
        foreach (SheetItems::names(array_slice($ids, 0, self::NAMED)) as $id => $name) {
            printf('<li><a href="%s">%s</a></li>', esc_url((string) get_edit_post_link(wp_get_post_parent_id($id) ?: $id, 'raw')), esc_html($name));
        }
        if (count($ids) > self::NAMED) {
            /* translators: %s: how many more items there are. */
            printf('<li>%s</li>', esc_html(sprintf(__('and %s more', 'mizzey-site'), number_format_i18n(count($ids) - self::NAMED))));
        }
        printf('</ul><p>%s</p></details>', esc_html__('Give each one an SKU, or set its stock on the product itself.', 'mizzey-site'));
    }

    /** The upload, and the open sheet with its result, or the last ones applied when none is open. */
    private static function sheetPart(int $page, int $kept = 0, string $message = ''): string
    {
        $sheet = SheetRows::current();
        $begun = in_array($sheet['state'] ?? '', [SheetRows::APPLYING, SheetRows::UNDOING], true);
        $html  = sprintf('<h2>%s</h2>', esc_html__('2. Upload', 'mizzey-site'));
        $html .= $sheet === null ? self::uploadForm() : sprintf('<p>%s</p>', $begun ? esc_html__('One sheet at a time: finish the open one below to upload another.', 'mizzey-site') : esc_html__('One sheet at a time: discard the open one below to upload another.', 'mizzey-site'));
        // The script moves the focus here when a press put a new result in place. It is no control, so it shows no ring.
        $html .= sprintf('<h2 id="mizzey-stock-sheet-heading" tabindex="-1" style="outline:none">%s</h2>', esc_html__('3. The sheet', 'mizzey-site'));
        if ($message !== '') {
            $html .= sprintf('<div class="notice notice-success inline" id="mizzey-stock-sheet-message" tabindex="-1"><p>%s</p></div>', esc_html($message));
        }
        if ($sheet === null) {
            return $html . self::keptPart($page, $kept);
        }
        $html .= self::about($sheet, $begun ? '' : ' ' . __('It is discarded by itself after 24 hours.', 'mizzey-site'));
        $html .= match ($sheet['state']) {
            SheetRows::CHECKED  => self::result($sheet, $page) . self::likeAnother($sheet) . self::applyForm($sheet),
            SheetRows::APPLYING => self::going($sheet, self::APPLY, __('Applying the sheet', 'mizzey-site'), __('Continue applying', 'mizzey-site')) . self::undoForm($sheet['id']),
            SheetRows::UNDOING  => self::going($sheet, self::UNDO, __('Undoing the sheet', 'mizzey-site'), __('Continue undoing', 'mizzey-site')),
            default             => self::going($sheet, self::CHECK, __('Checking the sheet', 'mizzey-site'), __('Check the next rows', 'mizzey-site')),
        };

        return $sheet['state'] === SheetRows::UNDOING ? $html : $html . self::discardPart($sheet['id'], $begun);
    }

    /** The way out of an open sheet. It asks first; of a part applied one it asks to stop, and says what stays. */
    private static function discardPart(int $sheet, bool $begun): string
    {
        return sprintf('<details><summary class="button">%s</summary>', $begun ? esc_html__('Stop here and keep what was applied', 'mizzey-site') : esc_html__('Discard this sheet', 'mizzey-site'))
            . self::form(self::DISCARD, ' data-sheet-discard') . sprintf(
                '<p>%s</p><p><input type="hidden" name="sheet" value="%d" />%s<button type="submit" class="button">%s</button> <button type="button" class="button" data-sheet-keep>%s</button></p>%s</form></details>',
                $begun
                    ? esc_html__('The rows applied so far stay applied, and the rest are left as they are. This sheet cannot be continued after that. What was applied can still be undone.', 'mizzey-site')
                    : esc_html__('None of it is applied, so no stock figure changes. To use it later, upload the file again.', 'mizzey-site'),
                $sheet,
                $begun ? '<input type="hidden" name="stop" value="1" />' : '',
                $begun ? esc_html__('Yes, stop here', 'mizzey-site') : esc_html__('Yes, discard it', 'mizzey-site'),
                $begun ? esc_html__('Go back', 'mizzey-site') : esc_html__('Keep it', 'mizzey-site'),
                self::stopped(__('There was no answer. Press the button again.', 'mizzey-site'))
            );
    }

    /**
     * Who uploaded a sheet, when its count started, and who applied and undid it.
     *
     * @param array<string,int|string> $sheet
     */
    private static function about(array $sheet, string $after = ''): string
    {
        $lines = [
            /* translators: 1: who uploaded the sheet, 2: when. */
            sprintf(__('Uploaded by %1$s on %2$s.', 'mizzey-site'), self::who($sheet['user_id']), self::time($sheet['created_at'])) . $after,
            /* translators: %s: the date and time. */
            sprintf(__('Counting started on %s.', 'mizzey-site'), self::time($sheet['count_started'])),
        ];
        if ($sheet['applied_at'] > 0) {
            // Naming who began it matters most while it is part applied, to whoever finds it open.
            $lines[] = sprintf($sheet['state'] === SheetRows::APPLYING
                /* translators: 1: who began to apply the sheet, 2: when, 3: the reason they gave. */
                ? __('Applying was started by %1$s on %2$s and has not finished. Reason: %3$s', 'mizzey-site')
                /* translators: 1: who applied the sheet, 2: when, 3: the reason they gave. */
                : __('Applied by %1$s on %2$s. Reason: %3$s', 'mizzey-site'), self::who($sheet['applied_by']), self::time($sheet['applied_at']), $sheet['reason']);
        }
        if ($sheet['undone_at'] > 0) {
            $lines[] = sprintf($sheet['state'] === SheetRows::UNDONE
                /* translators: 1: who undid the sheet, 2: when. */
                ? __('Undone by %1$s on %2$s.', 'mizzey-site')
                /* translators: 1: who began to undo the sheet, 2: when. */
                : __('Undo was started by %1$s on %2$s and has not finished.', 'mizzey-site'), self::who($sheet['undone_by']), self::time($sheet['undone_at']));
        }

        return sprintf('<p><strong>%s</strong><br />%s</p>', esc_html($sheet['file_name']), implode('<br />', array_map('esc_html', $lines)));
    }

    /** What became of the last sheet applied, or of the one asked for, and a way to the others kept. */
    private static function keptPart(int $page, int $asked): string
    {
        $all = array_column(SheetRows::kept(), null, 'id');
        if ($all === []) {
            return sprintf('<p>%s</p>', esc_html__('No sheet is open.', 'mizzey-site'));
        }
        $sheet  = $all[$asked] ?? reset($all);
        $counts = SheetRows::tally($sheet['id']);
        $html   = sprintf('<p>%s</p>', esc_html(match (true) {
            $sheet['state'] === SheetRows::UNDONE  => __('No sheet is open. This one was undone:', 'mizzey-site'),
            // Only an undo with rows it could not take back leaves a stopped sheet with the time of an undo.
            $sheet['state'] === SheetRows::STOPPED && $sheet['undone_at'] > 0 => __('No sheet is open. Some rows of this one could not be undone yet:', 'mizzey-site'),
            $sheet['state'] === SheetRows::STOPPED => __('No sheet is open. This one was stopped before its last row:', 'mizzey-site'),
            default                                => __('No sheet is open. This one was applied:', 'mizzey-site'),
        })) . self::about($sheet);
        $html  .= '<table class="widefat striped" style="max-width:40em"><tbody>';
        foreach ([
            'applied' => __('Applied', 'mizzey-site'),
            'skipped' => __('Skipped', 'mizzey-site'),
            'failed'  => __('Failed', 'mizzey-site'),
            'waiting' => __('Not reached: the sheet was stopped first', 'mizzey-site'),
            'undone'  => __('Undone', 'mizzey-site'),
            'kept'    => __('Not undone', 'mizzey-site'),
        ] as $name => $label) {
            if ($counts[$name] > 0 || in_array($name, ['applied', 'skipped', 'failed'], true)) {
                $html .= sprintf('<tr data-count="%s"><th scope="row">%s</th><td>%s</td></tr>', esc_attr($name), esc_html($label), esc_html(number_format_i18n($counts[$name])));
            }
        }
        // Rows that were applied and changed nothing are neither undone nor refused, so they are named.
        $nothing = $counts['applied'] - $counts['undone'] - $counts['kept'];
        if ($sheet['state'] === SheetRows::UNDONE && $nothing > 0) {
            $html .= sprintf('<tr data-count="nothing"><th scope="row">%s</th><td>%s</td></tr>', esc_html__('Applied with no change, so there was nothing to undo', 'mizzey-site'), esc_html(number_format_i18n($nothing)));
        }
        $html .= '</tbody></table>';
        if ((SheetApply::undoable()['id'] ?? 0) === $sheet['id']) {
            $html .= self::undoForm($sheet['id']);
        }
        if ($counts['left'] > 0) {
            $pages = (int) ceil($counts['left'] / SheetRows::PER_PAGE);
            $page  = min($page, $pages);
            $html .= sprintf('<h3>%s</h3>', esc_html__('Rows to look at', 'mizzey-site')) . self::rows(SheetRows::leftOut($sheet['id'], $page), true) . self::pages($page, $pages, ['kept' => $sheet['id']]);
        }
        if (count($all) > 1) {
            $html .= sprintf('<h3>%s</h3><ul class="ul-disc">', esc_html__('The last sheets', 'mizzey-site'));
            foreach ($all as $one) {
                $html .= sprintf('<li><a href="%s">%s</a>, %s</li>', esc_url(self::url(['kept' => $one['id']])), esc_html($one['file_name']), esc_html(self::time($one['applied_at'])));
            }
            $html .= '</ul>';
        }

        return $html;
    }

    /**
     * A warning when an applied sheet has the same rows with another counting time. It is not refused: counting again
     * can give the same figures.
     *
     * @param array<string,int|string> $sheet
     */
    private static function likeAnother(array $sheet): string
    {
        $like = SheetRows::likeIt($sheet);

        return $like === null ? '' : sprintf('<div class="notice notice-warning inline"><p>%s</p></div>', esc_html(sprintf(
            /* translators: 1: who applied the earlier sheet, 2: when, 3: when its counting started. */
            __('A sheet with the same SKUs and counts was already applied by %1$s on %2$s. Its counting started on %3$s. If this is the same count, discard this sheet.', 'mizzey-site'),
            self::who($like['applied_by']),
            self::time($like['applied_at']),
            self::time($like['count_started'])
        )));
    }

    /**
     * The end of a check in one sentence, for a screen reader: nobody pressed anything, so the focus stays.
     *
     * @param array<string,int|string> $sheet
     */
    private static function checked(array $sheet): string
    {
        return sprintf(
            /* translators: 1: how many rows can be applied, 2: how many there are. */
            __('The sheet was checked. %1$s of %2$s rows can be applied. Nothing is applied yet.', 'mizzey-site'),
            number_format_i18n(array_sum(array_intersect_key(SheetRows::counts($sheet['id']), array_flip(SheetRows::TAKEN)))),
            number_format_i18n($sheet['total'])
        );
    }

    /** @param array<string,int|string> $sheet */
    private static function applyForm(array $sheet): string
    {
        $counts = SheetRows::counts($sheet['id']);
        if (array_sum(array_intersect_key($counts, array_flip(SheetRows::TAKEN))) === 0) {
            return sprintf('<p>%s</p>', esc_html__('This sheet has no row to apply.', 'mizzey-site'));
        }
        $html  = sprintf('<h3>%s</h3><p>%s</p>', esc_html__('Apply it', 'mizzey-site'), esc_html__('Each figure is worked out again when it is applied, so what sells until then is taken off too. An item changed in the meantime by staff or the ERP is left as it is.', 'mizzey-site'));
        $html .= self::form(self::APPLY, ' data-sheet-run="first"') . sprintf('<input type="hidden" name="sheet" value="%d" />', $sheet['id']);
        $html .= sprintf('<p><label for="mizzey-stock-sheet-reason">%s</label><br /><input type="text" class="regular-text" id="mizzey-stock-sheet-reason" name="reason" required minlength="%d" maxlength="%d" aria-describedby="mizzey-stock-sheet-reason-help" /></p><p class="description" id="mizzey-stock-sheet-reason-help">%s</p>', esc_html__('Reason', 'mizzey-site'), SheetApply::REASON_MIN, SheetApply::REASON_MAX, esc_html__('At least 3 characters. It is kept in the stock history of every item.', 'mizzey-site'));
        $html .= sprintf('<p><label><input type="checkbox" name="read" value="1" required /> %s</label></p>', esc_html__('I have read what this sheet would do', 'mizzey-site'));

        return $html . sprintf('<p><button type="submit" class="button button-primary">%s</button></p>', esc_html__('Apply this sheet', 'mizzey-site')) . self::stopped() . '</form>';
    }

    private static function undoForm(int $sheet): string
    {
        return self::form(self::UNDO, ' data-sheet-run="first"') . sprintf(
            '<input type="hidden" name="sheet" value="%d" /><p>%s</p><p><button type="submit" class="button">%s</button></p>%s</form>',
            $sheet,
            esc_html__('Undo takes back what this sheet changed. What was sold since stays counted, and an item changed by staff since is left as it is. It is offered for 7 days, for the last sheet only.', 'mizzey-site'),
            esc_html__('Undo what was applied', 'mizzey-site'),
            self::stopped()
        );
    }

    /** Where the script says why it stopped, always after the button: above it, it would move what is being pressed. */
    private static function stopped(string $lost = ''): string
    {
        return sprintf('<div class="notice notice-error inline" data-sheet-stopped role="alert" hidden><p>%s</p></div>', esc_html($lost !== '' ? $lost : __('It stopped. Press the button to go on from where it was.', 'mizzey-site')));
    }

    private static function who(int $user): string
    {
        $user = get_userdata($user);

        return $user instanceof \WP_User ? $user->display_name : __('a removed user', 'mizzey-site');
    }

    private static function sameAgain(int $id): string
    {
        $sheet = array_column(SheetRows::kept(), null, 'id')[$id] ?? null;

        return $sheet === null ? self::refusal('same') : sprintf(
            /* translators: 1: who applied the sheet, 2: when. */
            __('This sheet, with this counting time, was already applied by %1$s on %2$s. Nothing was done.', 'mizzey-site'),
            self::who($sheet['applied_by']),
            self::time($sheet['applied_at'])
        );
    }

    private static function uploadForm(): string
    {
        $last  = (int) get_user_meta(get_current_user_id(), self::DOWNLOADED, true);
        $html  = sprintf(
            '<p>%s<br />%s</p>',
            esc_html__('Counted: the pieces free to sell. Count what is on the shelf, not what is packed or put aside for an order.', 'mizzey-site'),
            esc_html__('Held for open orders: what orders not yet Shipped were holding when the sheet was downloaded. Do not count those pieces.', 'mizzey-site')
        );
        $html .= self::form(self::UPLOAD, ' enctype="multipart/form-data"') . '<table class="form-table" role="presentation"><tr>';
        $html .= sprintf('<th scope="row"><label for="mizzey-stock-sheet-file">%s</label></th>', esc_html__('The sheet', 'mizzey-site'));
        $html .= sprintf('<td><input type="file" id="mizzey-stock-sheet-file" name="sheet" accept=".xlsx,.csv" required /><p class="description">%s</p></td></tr><tr>', esc_html__('An .xlsx or .csv file with the columns SKU and Counted, up to 5,000 rows and 2 MB. A blank Counted leaves the item as it is; a 0 means none left.', 'mizzey-site'));
        $html .= sprintf('<th scope="row"><label for="mizzey-stock-sheet-started">%s</label></th>', esc_html__('When did counting start?', 'mizzey-site'));
        $html .= sprintf(
            '<td><input type="datetime-local" step="1" id="mizzey-stock-sheet-started" name="started" value="%s" required autocomplete="off" />%s<p class="description">%s</p></td></tr></table>',
            esc_attr(self::started($last)),
            sprintf(
                '<div role="status"><div data-sheet-typed hidden><p>%s</p><p><button type="button" class="button" data-sheet-use>%s</button></p></div></div>',
                /* translators: %s: the date and time of the download. */
                sprintf(esc_html__('You typed this time, so it was kept. You last downloaded a sheet at %s.', 'mizzey-site'), '<strong data-sheet-time></strong>'),
                esc_html__('Use the time of the download', 'mizzey-site')
            ),
            esc_html__('Your last download, unless you change it, and at most 7 days ago. What sells after this time is taken off your count.', 'mizzey-site')
        );

        return $html . sprintf('<p><button type="submit" class="button button-primary">%s</button></p></form>', esc_html__('Upload and check', 'mizzey-site'));
    }

    /**
     * How far a check, an apply or an undo is, with the button that does its next rows. The check goes on by itself
     * when the page opens; an apply or an undo only when it is pressed.
     *
     * @param array<string,int|string> $sheet
     */
    private static function going(array $sheet, string $action, string $label, string $button): string
    {
        $html = sprintf('<p><progress id="mizzey-stock-sheet-bar" max="%d" value="%d" aria-label="%s"></progress> <span id="mizzey-stock-sheet-text" role="status">%s</span></p>', max(1, $sheet['total']), $sheet['done'], esc_attr($label), esc_html(self::progress($sheet)));

        return $html . self::form($action, $action === self::CHECK ? ' data-sheet-run="itself"' : ' data-sheet-run="next"') . sprintf('<p><input type="hidden" name="sheet" value="%d" /><button type="submit" class="button button-primary">%s</button></p>', $sheet['id'], esc_html($button)) . self::stopped() . '</form>';
    }

    /** @param array<string,int|string> $sheet */
    private static function progress(array $sheet): string
    {
        $text = match ($sheet['state']) {
            /* translators: 1: how many rows are applied, 2: how many there are. */
            SheetRows::APPLYING => __('%1$s of %2$s rows applied', 'mizzey-site'),
            /* translators: 1: how many rows are undone, 2: how many there are. */
            SheetRows::UNDOING  => __('%1$s of %2$s rows undone', 'mizzey-site'),
            /* translators: 1: how many rows are checked, 2: how many there are. */
            default             => __('%1$s of %2$s rows checked', 'mizzey-site'),
        };

        return sprintf($text, number_format_i18n($sheet['done']), number_format_i18n($sheet['total']));
    }

    /** @param array{id:int,total:int} $sheet */
    private static function result(array $sheet, int $page): string
    {
        $html   = sprintf('<div class="notice notice-info inline"><p>%s</p></div>', esc_html__('This sheet was checked and is not applied. No stock figure has been changed yet.', 'mizzey-site'));
        $counts = SheetRows::counts($sheet['id']);
        $html  .= '<table class="widefat striped" style="max-width:40em"><tbody>';
        foreach (self::kinds() as $kind => $label) {
            if (($counts[$kind] ?? 0) > 0) {
                $html .= sprintf('<tr data-kind="%s"><th scope="row">%s</th><td>%s</td></tr>', esc_attr($kind), esc_html($label), esc_html(number_format_i18n($counts[$kind])));
            }
        }
        $html    .= '</tbody></table>';
        $recounts = SheetRows::recounts($sheet['id']);
        if ($recounts > 0) {
            $html .= sprintf('<p>%s</p>', esc_html(sprintf(
                /* translators: %s: how many rows. */
                _n('%s row has more sold since the count than was counted. Count that item again.', '%s rows have more sold since the count than was counted. Count those items again.', $recounts, 'mizzey-site'),
                number_format_i18n($recounts)
            )));
        }
        $pages = max(1, (int) ceil($sheet['total'] / SheetRows::PER_PAGE));
        $page  = min($page, $pages);

        return $html . self::rows(SheetRows::page($sheet['id'], $page)) . self::pages($page, $pages);
    }

    /**
     * @param list<array<string,string|null>> $rows
     * @param bool                            $kept Whether they are of a sheet that was applied.
     */
    private static function rows(array $rows, bool $kept = false): string
    {
        $kinds = self::kinds();
        $names = SheetItems::names(array_values(array_unique(array_filter(array_map(static fn (array $row): int => (int) $row['item_id'], $rows)))));
        $html  = sprintf('<div class="mizzey-stock-sheet-table" role="region" tabindex="0" aria-label="%s"><table class="widefat striped"><thead><tr>', $kept ? esc_attr__('Rows to look at', 'mizzey-site') : esc_attr__('Rows of the sheet', 'mizzey-site'));
        foreach ([__('Line', 'mizzey-site'), __('SKU', 'mizzey-site'), __('Product', 'mizzey-site'), $kept ? __('Figure before', 'mizzey-site') : __('Figure now', 'mizzey-site'), __('Counted', 'mizzey-site'), __('Sold or given back since', 'mizzey-site'), $kept ? __('Set to', 'mizzey-site') : __('Becomes', 'mizzey-site'), __('Result', 'mizzey-site')] as $heading) {
            $html .= sprintf('<th scope="col">%s</th>', esc_html($heading));
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $result = $kept ? self::became($row) : ($kinds[$row['kind']] ?? '');
            if ((int) $row['recount'] === 1) {
                $result .= '. ' . __('More sold than counted: count it again', 'mizzey-site');
            }
            $html .= '<tr>';
            foreach ([$row['place'], $row['sku'], $names[(int) $row['item_id']] ?? '', $row['figure_now'], $row['typed'], $row['moved'], $row['becomes'], $result] as $cell) {
                $html .= sprintf('<td>%s</td>', esc_html((string) $cell));
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }

    /**
     * What became of a row of an applied sheet, in words.
     *
     * @param array<string,string|null> $row
     */
    private static function became(array $row): string
    {
        if (! in_array($row['kind'], SheetRows::TAKEN, true)) {
            return self::kinds()[$row['kind']] ?? '';
        }
        $why = [
            'staff'          => __('its stock was changed by staff or the ERP', 'mizzey-site'),
            'erp'            => __('its stock comes from the ERP now', 'mizzey-site'),
            'unknown'        => __('the product was deleted', 'mizzey-site'),
            'on_product'     => __('its stock is kept on its product now', 'mizzey-site'),
            'has_variations' => __('its variations keep the stock now', 'mizzey-site'),
            'not_stocked'    => __('this product holds no stock now', 'mizzey-site'),
            'failed'         => __('the figure could not be saved', 'mizzey-site'),
            'nothing'        => __('there was nothing to take back', 'mizzey-site'),
        ];
        $text = match ($row['outcome']) {
            ''                     => __('Not reached: the sheet was stopped first', 'mizzey-site'),
            SheetRows::ROW_APPLIED => __('Applied', 'mizzey-site'),
            /* translators: %s: why. */
            default                => sprintf(__('Left as it was: %s', 'mizzey-site'), $why[$row['outcome']] ?? ''),
        };

        return $text . match ($row['undo_state']) {
            ''       => '',
            'undone' => '. ' . __('Undone', 'mizzey-site'),
            'short'  => '. ' . __('Undone down to 0: fewer pieces were left than the sheet had added', 'mizzey-site'),
            /* translators: %s: why. */
            default  => '. ' . sprintf(__('Not undone: %s', 'mizzey-site'), $why[$row['undo_state']] ?? ''),
        };
    }

    /** @param array<string,int> $args What else the links carry. */
    private static function pages(int $page, int $pages, array $args = []): string
    {
        if ($pages < 2) {
            return '';
        }
        $html = '<p>';
        if ($page > 1) {
            $html .= sprintf('<a class="button" href="%s">%s</a> ', esc_url(self::url(['paged' => $page - 1] + $args)), esc_html__('Previous', 'mizzey-site'));
        }
        /* translators: 1: the page shown, 2: how many pages. */
        $html .= esc_html(sprintf(__('Page %1$s of %2$s', 'mizzey-site'), number_format_i18n($page), number_format_i18n($pages)));
        if ($page < $pages) {
            $html .= sprintf(' <a class="button" href="%s">%s</a>', esc_url(self::url(['paged' => $page + 1] + $args)), esc_html__('Next', 'mizzey-site'));
        }

        return $html . '</p>';
    }

    /** @return array<string,string> Each kind of row in words, in the order they are counted. */
    private static function kinds(): array
    {
        return [
            'change'         => __('Would change', 'mizzey-site'),
            'first'          => __('Would get its first figure', 'mizzey-site'),
            'zero'           => __('Would be set to 0', 'mizzey-site'),
            'same'           => __('No change', 'mizzey-site'),
            'blank'          => __('Left as it is: Counted is blank', 'mizzey-site'),
            'unknown'        => __('Not used: no item has this SKU', 'mizzey-site'),
            'shared'         => __('Not used: more than one item has this SKU', 'mizzey-site'),
            'bad'            => __('Not used: Counted is not a whole number from 0 to 999999', 'mizzey-site'),
            'repeated'       => __('Not used: the item is in the sheet more than once', 'mizzey-site'),
            'erp'            => __('Not used: its stock comes from the ERP', 'mizzey-site'),
            'on_product'     => __('Not used: its stock is kept on its product', 'mizzey-site'),
            'has_variations' => __('Not used: its variations keep the stock', 'mizzey-site'),
            'not_stocked'    => __('Not used: this product holds no stock', 'mizzey-site'),
            'staff'          => __('Not used: its stock was changed by staff or the ERP after counting started', 'mizzey-site'),
        ];
    }

    private static function refusal(string $code): string
    {
        return match ($code) {
            'no_file'            => __('Choose a file to upload.', 'mizzey-site'),
            'too_big'            => __('The file is over 2 MB, or over what this server takes. Nothing was read. Split it into smaller sheets, or remove the columns you do not need: only SKU and Counted are read.', 'mizzey-site'),
            'too_many_rows'      => __('The file has more than 5,000 rows. Split it into smaller sheets.', 'mizzey-site'),
            'too_large_unpacked' => __('The workbook is too large once opened. Save only the sheet\'s own tab as a new file and try again.', 'mizzey-site'),
            'wrong_type'         => __('Upload an .xlsx or a .csv file.', 'mizzey-site'),
            'no_zip'             => __('This server cannot open .xlsx files. Save the sheet as .csv and upload that.', 'mizzey-site'),
            'no_columns'         => __('The first row must have a column named SKU and one named Counted.', 'mizzey-site'),
            'two_columns'        => __('The first row names SKU or Counted more than once. Keep one of each.', 'mizzey-site'),
            'no_rows'            => __('The file has no rows to check.', 'mizzey-site'),
            'no_time'            => __('Say when counting started.', 'mizzey-site'),
            'future'             => __('Counting cannot have started in the future.', 'mizzey-site'),
            'too_old'            => __('Counting started more than 7 days ago. Download a new sheet and count again.', 'mizzey-site'),
            'other_tab'          => __('The workbook has a second tab with other columns. Keep only the sheet\'s own tab and upload it again.', 'mizzey-site'),
            'working'            => __('Another request is working on this sheet. Try again in a moment.', 'mizzey-site'),
            'busy'               => __('Another sheet is open. Finish it or discard it first.', 'mizzey-site'),
            'same'               => __('This sheet, with this counting time, was already applied. Nothing was done.', 'mizzey-site'),
            'not_open'           => __('That sheet is not open any more, or its check has not finished. Nothing was changed.', 'mizzey-site'),
            'part_applied'       => __('Applying this sheet has begun, so it was not discarded. Open this page again to go on with it, or to stop it.', 'mizzey-site'),
            'undoing'            => __('This sheet is being undone, so it cannot be discarded.', 'mizzey-site'),
            'no_reason'          => __('Give a reason of at least 3 characters. Nothing was changed.', 'mizzey-site'),
            'not_read'           => __('Read what the sheet would do and tick the box. Nothing was changed.', 'mizzey-site'),
            'no_undo'            => __('This sheet cannot be undone. Only the last one can, for 7 days, while no other is open.', 'mizzey-site'),
            'no_items'           => __('None of these products has a row in a stock sheet.', 'mizzey-site'),
            'too_many_items'     => __('That is more than 5,000 items. Download one category at a time.', 'mizzey-site'),
            'not_made'           => __('The sheet could not be made. Try again.', 'mizzey-site'),
            'not_stored'         => __('The sheet could not be saved. Try again.', 'mizzey-site'),
            default              => __('The file could not be read. Save it again as .xlsx or .csv and upload it.', 'mizzey-site'),
        };
    }

    private static function time(int $at): string
    {
        return (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $at);
    }
}
