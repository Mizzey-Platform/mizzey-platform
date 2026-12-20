<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSourceUnavailable;

defined('ABSPATH') || exit;

/**
 * The ERP stock exchange on WooCommerce > Settings > Products > Inventory, under the Stock source settings (FR-006):
 * the switch, the ERP's address (HTTPS only), the key (written, stored encrypted, never shown back), the alert
 * addresses, and the queue: its state, its counts, the parked changes, the items without a SKU (never sent), and three
 * actions (test the connection, send now, retry parked). The actions are links to admin-post.php, each with its own
 * nonce and the manage_woocommerce capability, as WooCommerce's status tools are, so none sits inside the settings form.
 * Every change of a setting and every action is logged with the user.
 *
 * Admin screens are English only (M-9); the words still pass through the mizzey-site text domain.
 *
 * See specs/079-erp-stock-exchange, FR-006 and FR-008.
 */
final class ErpSettings
{
    public const SCREEN      = 'admin.php?page=wc-settings&tab=products&section=inventory';
    public const KEY_FIELD   = 'mizzey_erp_key_new';
    public const KEY_TYPE    = 'mizzey_erp_key';
    public const STATUS_TYPE = 'mizzey_erp_status';
    public const COMPARISON_TYPE = 'mizzey_erp_comparison';
    public const ACTION      = 'mizzey_erp';
    public const ACTIONS     = ['test', 'send', 'retry', 'discard', 'compare'];
    public const LIST_MAX    = 50;
    private const NOTICE     = 'mizzey_erp_notice_';

    public static function register(): void
    {
        add_filter('woocommerce_get_settings_products', [self::class, 'settings'], 25, 2);
        add_action('woocommerce_admin_field_' . self::KEY_TYPE, [self::class, 'renderKey']);
        add_action('woocommerce_admin_field_' . self::STATUS_TYPE, [self::class, 'renderStatus']);
        add_action('woocommerce_admin_field_' . self::COMPARISON_TYPE, [self::class, 'renderComparison']);
        add_filter('woocommerce_admin_settings_sanitize_option_' . ErpExchange::URL_OPTION, [self::class, 'sanitizeUrl'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_' . self::KEY_FIELD, [self::class, 'sanitizeKey'], 10, 3);
        add_filter('woocommerce_admin_settings_sanitize_option_' . ErpAlert::TO_OPTION, [self::class, 'sanitizeTo'], 10, 3);
        foreach ([ErpExchange::SWITCH_OPTION, ErpExchange::URL_OPTION, ErpAlert::TO_OPTION] as $option) {
            add_action('update_option_' . $option, [self::class, 'changed'], 10, 3);
            add_action('add_option_' . $option, [self::class, 'added'], 10, 2);
        }
        add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
        add_action('admin_notices', [self::class, 'notice']);
    }

    /**
     * @param mixed $settings
     * @param mixed $section
     * @return mixed
     */
    public static function settings($settings, $section)
    {
        if (! is_array($settings) || $section !== 'inventory') {
            return $settings;
        }
        $settings[] = ['type' => 'title', 'id' => 'mizzey_erp', 'title' => __('ERP stock exchange', 'mizzey-site'), 'desc' => __('Sends each change of the store\'s own stock to the ERP. A change the ERP has not taken yet waits in the queue below; the store keeps selling meanwhile.', 'mizzey-site')];
        $settings[] = [
            'type'    => 'checkbox',
            'id'      => ErpExchange::SWITCH_OPTION,
            'title'   => __('Exchange', 'mizzey-site'),
            'desc'    => __('Send stock changes to the ERP', 'mizzey-site'),
            'default' => 'no',
        ];
        $address = [
            'type'        => 'text',
            'id'          => ErpExchange::URL_OPTION,
            'title'       => __('ERP address', 'mizzey-site'),
            'desc'        => __('The address the ERP team gives, starting with https://. Moving it to another server needs the ERP key typed again in the same save.', 'mizzey-site'),
            'default'     => '',
            'placeholder' => 'https://',
        ];
        if (ErpKey::fromConstant()) {
            $address['custom_attributes'] = ['disabled' => 'disabled'];
            $address['value']             = ErpExchange::url();
            $address['desc']              = __('The ERP key is set in wp-config.php, so the address is too (MIZZEY_ERP_URL). It cannot be changed here.', 'mizzey-site');
        }
        $settings[] = $address;
        $settings[] = ['type' => self::KEY_TYPE, 'id' => self::KEY_FIELD, 'title' => __('ERP key', 'mizzey-site')];
        $settings[] = [
            'type'        => 'text',
            'id'          => ErpAlert::TO_OPTION,
            'title'       => __('Alert addresses', 'mizzey-site'),
            'desc'        => __('Who hears when changes wait more than an hour or the ERP refuses one. Separate addresses with commas. Empty: the stock notification recipient above.', 'mizzey-site'),
            'default'     => '',
            'placeholder' => implode(', ', ErpAlert::recipients()),
        ];
        $settings[] = ['type' => self::STATUS_TYPE, 'id' => 'mizzey_erp_status', 'title' => __('Queue', 'mizzey-site'), 'is_option' => false];
        $settings[] = ['type' => self::COMPARISON_TYPE, 'id' => 'mizzey_erp_comparison_view', 'title' => __('Last comparison', 'mizzey-site'), 'is_option' => false];
        $settings[] = ['type' => 'sectionend', 'id' => 'mizzey_erp'];

        return $settings;
    }

    /**
     * The address: HTTPS only. Anything else keeps the address saved before and says why. Empty clears it.
     *
     * The key is only ever sent to the server it was typed for (FR-008): moving the address to another server (host or
     * port) while a key is saved needs the key typed again in the same save, and then the old key is deleted before the
     * new one is stored (the key field is saved after this one). Without it the address saved before is kept. When the
     * key is set in wp-config.php the field is locked and never saved (null): the address is MIZZEY_ERP_URL.
     *
     * @param mixed $value
     * @param mixed $option
     * @param mixed $raw
     */
    public static function sanitizeUrl($value, $option, $raw): ?string
    {
        if (ErpKey::fromConstant()) {
            return null;
        }
        $old = (string) get_option(ErpExchange::URL_OPTION, '');
        $url = trim(is_string($raw) ? $raw : '');
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            \WC_Admin_Settings::add_error(__('The ERP address must start with https:// and be a full address. The address saved before is kept.', 'mizzey-site'));

            return $old;
        }
        if (self::server($url) === self::server($old) || ! ErpKey::isSet()) {
            return $url;
        }
        // WooCommerce checked the settings form's nonce before saving it.
        $typed = isset($_POST[self::KEY_FIELD]) && is_string($_POST[self::KEY_FIELD]) ? trim((string) wp_unslash($_POST[self::KEY_FIELD])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a key, never shown or stored as given.
        if ($typed === '') {
            \WC_Admin_Settings::add_error(__('The ERP address points to another server, so type the ERP key again in the same save. The address saved before is kept.', 'mizzey-site'));

            return $old;
        }
        ErpKey::store('');
        self::log('notice', 'erp key removed: the address moved to another server, by user ' . get_current_user_id());

        return $url;
    }

    /**
     * The key: stored encrypted (ErpKey) when one is typed, kept when the field is left blank. Always null, so
     * WooCommerce never saves the field itself.
     *
     * @param mixed $value
     * @param mixed $option
     * @param mixed $raw
     */
    public static function sanitizeKey($value, $option, #[\SensitiveParameter] $raw): ?string
    {
        $key = trim(is_string($raw) ? $raw : '');
        if ($key === '') {
            return null;
        }
        if (ErpKey::fromConstant()) {
            \WC_Admin_Settings::add_error(__('The ERP key is set in wp-config.php, so it cannot be changed here.', 'mizzey-site'));

            return null;
        }
        if (! ErpKey::store($key)) {
            \WC_Admin_Settings::add_error(__('The ERP key could not be saved: wp-config.php needs its security keys set first.', 'mizzey-site'));

            return null;
        }
        self::log('notice', 'erp key replaced by user ' . get_current_user_id());

        return null;
    }

    /**
     * The alert addresses: the valid ones, separated by commas. Says which were left out.
     *
     * @param mixed $value
     * @param mixed $option
     * @param mixed $raw
     */
    public static function sanitizeTo($value, $option, $raw): string
    {
        $list  = is_string($raw) ? $raw : '';
        $valid = ErpAlert::addresses($list);
        $given = preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wrong = array_values(array_diff($given, $valid));
        if ($wrong !== []) {
            /* translators: %s: the addresses left out. */
            \WC_Admin_Settings::add_error(sprintf(__('These alert addresses are not valid and were left out: %s', 'mizzey-site'), implode(', ', array_map('sanitize_text_field', $wrong))));
        }

        return implode(', ', $valid);
    }

    /**
     * @param mixed $old
     * @param mixed $value
     * @param mixed $option
     */
    public static function changed($old, $value, $option): void
    {
        if ((string) $old !== (string) $value) {
            self::log('notice', 'erp setting ' . (string) $option . ' changed to "' . self::shown($option, $value) . '" by user ' . get_current_user_id());
        }
    }

    /**
     * @param mixed $option
     * @param mixed $value
     */
    public static function added($option, $value): void
    {
        self::log('notice', 'erp setting ' . (string) $option . ' set to "' . self::shown($option, $value) . '" by user ' . get_current_user_id());
    }

    /**
     * A setting as the log shows it: the address without its query or fragment, which may carry a secret.
     *
     * @param mixed $option
     * @param mixed $value
     */
    private static function shown($option, $value): string
    {
        $value = (string) $value;
        if ((string) $option === ErpExchange::URL_OPTION) {
            $value = (string) preg_replace('/[?#].*$/s', '', $value);
        }

        return ErpAnswer::clean($value);
    }

    /** The server of an address, as host and port, for telling whether the address moved to another one. */
    private static function server(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['host'] ?? '') === '') {
            return '';
        }

        return strtolower((string) $parts['host']) . ':' . (int) ($parts['port'] ?? 443);
    }

    /**
     * The key field: an empty password box (the key is never sent back to the browser) and whether one is saved.
     *
     * @param array<string,mixed> $field
     */
    public static function renderKey($field): void
    {
        $id       = self::KEY_FIELD;
        $constant = ErpKey::fromConstant();
        if ($constant) {
            $state = __('Set in wp-config.php. It cannot be changed here.', 'mizzey-site');
        } elseif (ErpKey::isSet()) {
            $state = __('A key is saved. Type a new one to replace it, or leave this blank to keep it.', 'mizzey-site');
        } else {
            $state = __('No key is saved yet.', 'mizzey-site');
        }
        printf(
            '<tr valign="top"><th scope="row" class="titledesc"><label for="%1$s">%2$s</label></th><td class="forminp forminp-text"><input type="password" name="%1$s" id="%1$s" value="" autocomplete="new-password" spellcheck="false" class="regular-input"%3$s><p class="description">%4$s</p></td></tr>',
            esc_attr($id),
            esc_html((string) (is_array($field) ? ($field['title'] ?? '') : '')),
            $constant ? ' disabled' : '',
            esc_html($state)
        );
    }

    /**
     * The queue: whether the exchange is on or paused, the safety check, the counts, the actions, the parked changes
     * and the items without a SKU.
     *
     * @param array<string,mixed> $field
     */
    public static function renderStatus($field): void
    {
        $now = time();
        printf('<tr valign="top"><th scope="row" class="titledesc">%s</th><td class="forminp">', esc_html((string) (is_array($field) ? ($field['title'] ?? '') : '')));
        $state = ErpOutbox::state();
        if (! ErpExchange::on()) {
            printf('<p><strong>%s</strong></p>', esc_html__('Off: stock changes are not sent to the ERP.', 'mizzey-site'));
        } elseif ($state['until'] > $now) {
            /* translators: 1: date and time, 2: number of failed tries. */
            printf('<p><strong>%s</strong></p>', esc_html(sprintf(__('Paused until %1$s after %2$d failed tries. The queue tries again then; Send now tries at once.', 'mizzey-site'), self::when($state['until']), $state['failures'])));
        } else {
            printf('<p><strong>%s</strong></p>', esc_html__('On: stock changes are sent as they happen.', 'mizzey-site'));
        }
        $next = ErpExchange::on() && function_exists('as_next_scheduled_action') ? as_next_scheduled_action(ErpExchange::WATCH_HOOK, [], ErpExchange::GROUP) : false;
        if (is_int($next) && $next > 0) {
            /* translators: %s: date and time. */
            printf('<p>%s</p>', esc_html(sprintf(__('A safety check runs every five minutes while the exchange is on. Next check: %s.', 'mizzey-site'), self::when($next))));
        } else {
            printf('<p>%s</p>', esc_html__('A safety check runs every five minutes while the exchange is on.', 'mizzey-site'));
        }
        if (! ErpOutbox::installed()) {
            printf('<p>%s</p></td></tr>', esc_html__('The queue table is not ready yet.', 'mizzey-site'));

            return;
        }
        try {
            $counts = ErpOutbox::counts((new \DateTimeImmutable('today', wp_timezone()))->getTimestamp());
            $parked = $counts['parked'] > 0 ? ErpOutbox::parkedRows(self::LIST_MAX) : [];
        } catch (StockSourceUnavailable $e) {
            printf('<p>%s</p></td></tr>', esc_html__('The queue could not be read. Reload the page to try again.', 'mizzey-site'));

            return;
        }
        $never = __('never', 'mizzey-site');
        $rows  = [
            __('Waiting', 'mizzey-site')          => number_format_i18n($counts['waiting']),
            __('Parked', 'mizzey-site')           => number_format_i18n($counts['parked']),
            __('Sent today', 'mizzey-site')       => number_format_i18n($counts['sent']),
            __('Last success', 'mizzey-site')     => $state['last_success'] > 0 ? self::when($state['last_success']) : $never,
            __('Oldest waiting', 'mizzey-site')   => $counts['oldest'] > 0 ? self::when($counts['oldest']) : __('none', 'mizzey-site'),
        ];
        echo '<ul>';
        foreach ($rows as $label => $value) {
            printf('<li>%s: <strong>%s</strong></li>', esc_html($label), esc_html((string) $value));
        }
        echo '</ul><p>';
        $labels = ['test' => __('Test the connection', 'mizzey-site'), 'send' => __('Send now', 'mizzey-site'), 'retry' => __('Retry parked', 'mizzey-site')];
        foreach ($labels as $do => $label) {
            printf('<a class="button" href="%s">%s</a> ', esc_url(self::link($do)), esc_html($label));
        }
        echo '</p>';
        if ($parked !== []) {
            self::parkedTable($parked);
        }
        self::withoutSku();
        echo '</td></tr>';
    }

    /** A moment in the site's own date and time format, as the other staff screens show it. */
    public static function when(int $time): string
    {
        return (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $time);
    }

    /** The link of one action, with its own nonce; `discard` names its row, and its nonce is that row's. */
    public static function link(string $do, int $row = 0): string
    {
        $args = ['action' => self::ACTION, 'do' => $do];
        if ($row > 0) {
            $args['row'] = $row;
        }

        return wp_nonce_url(add_query_arg($args, admin_url('admin-post.php')), self::nonce($do, $row));
    }

    private static function nonce(string $do, int $row): string
    {
        return self::ACTION . '_' . $do . ($row > 0 ? '_' . $row : '');
    }

    /** An action link was followed: checks the capability and the nonce, acts, and returns to the screen with a note. */
    public static function handle(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to change the ERP stock exchange.', 'mizzey-site'), '', ['response' => 403]);
        }
        $do  = isset($_GET['do']) ? sanitize_key(wp_unslash($_GET['do'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
        $row = $do === 'discard' && isset($_GET['row']) ? absint($_GET['row']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line.
        check_admin_referer(self::nonce($do, $row));
        set_transient(self::NOTICE . get_current_user_id(), self::act($do, time(), $row), 120);
        wp_safe_redirect(admin_url(self::SCREEN));
        exit;
    }

    /**
     * One action: `test` calls the ERP's health check, `send` ends the queue's wait and runs the sender now, `retry`
     * puts the parked changes back in the queue, `discard` drops parked change `$row` for good (never sent, no longer
     * counted against a feed "set"), so staff settle a refused change without a developer.
     *
     * @return array{ok:bool,message:string}
     */
    public static function act(string $do, int $now, int $row = 0): array
    {
        $user = get_current_user_id();
        if ($do === 'test') {
            try {
                $answer = ErpExchange::adapter()->health();
            } catch (\Throwable $e) {
                $answer = ErpAnswer::paused('ERROR', $e->getMessage());
            }
            self::log('notice', 'erp connection test by user ' . $user . ': ' . $answer->line());
            if ($answer->kind === ErpAnswer::SENT) {
                /* translators: %s: what the ERP answered. */
                return ['ok' => true, 'message' => sprintf(__('The ERP answered: %s', 'mizzey-site'), $answer->message !== '' ? $answer->message : __('ready', 'mizzey-site'))];
            }

            /* translators: %s: the ERP's answer or the error. */
            return ['ok' => false, 'message' => sprintf(__('The ERP did not answer as expected: %s', 'mizzey-site'), $answer->line())];
        }
        if ($do === 'send') {
            if (! ErpExchange::on() || ! ErpOutbox::installed()) {
                return ['ok' => false, 'message' => __('The exchange is off. Switch it on to send.', 'mizzey-site')];
            }
            $outbox = new ErpOutbox();
            $outbox->pause(0, $outbox->failures());
            if (function_exists('as_unschedule_all_actions')) {
                as_unschedule_all_actions(ErpExchange::HOOK, [], ErpExchange::GROUP);
            }
            ErpExchange::wake(0);
            self::log('notice', 'erp send now by user ' . $user);

            return ['ok' => true, 'message' => __('The queue is being sent now.', 'mizzey-site')];
        }
        if ($do === 'retry') {
            if (! ErpOutbox::installed()) {
                return ['ok' => false, 'message' => __('The queue table is not ready yet.', 'mizzey-site')];
            }
            try {
                $count = (new ErpOutbox())->retryParked();
            } catch (StockSourceUnavailable $e) {
                self::log('warning', 'erp retry parked by user ' . $user . ' failed: the queue could not be written');

                return ['ok' => false, 'message' => __('The parked changes could not be put back in the queue. Try again.', 'mizzey-site')];
            }
            ErpExchange::wake(0);
            self::log('notice', 'erp retry parked by user ' . $user . ': ' . $count);

            /* translators: %d: number of changes. */
            return ['ok' => true, 'message' => sprintf(_n('%d parked change is back in the queue.', '%d parked changes are back in the queue.', $count, 'mizzey-site'), $count)];
        }

        if ($do === 'discard') {
            if (! ErpOutbox::installed()) {
                return ['ok' => false, 'message' => __('The queue table is not ready yet.', 'mizzey-site')];
            }
            try {
                $key = ErpOutbox::discard($row);
            } catch (StockSourceUnavailable $e) {
                return ['ok' => false, 'message' => __('The change could not be discarded. Try again.', 'mizzey-site')];
            }
            if ($key === null) {
                return ['ok' => false, 'message' => __('That change is no longer parked, so nothing was discarded.', 'mizzey-site')];
            }
            self::log('notice', 'erp change ' . $key . ' discarded by user ' . $user);

            return ['ok' => true, 'message' => __('The change was discarded. It will never be sent to the ERP.', 'mizzey-site')];
        }

        if ($do === 'compare') {
            if (! ErpExchange::on() || ! ErpOutbox::installed()) {
                return ['ok' => false, 'message' => __('The exchange is off. Switch it on to compare.', 'mizzey-site')];
            }
            $result = ErpComparison::run($now, ErpComparison::PAGE_SIZE, ErpComparison::NOW_SECONDS, true);
            self::log('notice', 'erp comparison run now by user ' . $user);
            if ($result === null) {
                return ['ok' => false, 'message' => __('A comparison is already running. Reload the page in a minute.', 'mizzey-site')];
            }
            if (! empty($result['late'])) {
                return ['ok' => false, 'message' => __('The catalogue is too large to compare here in time. Nothing was changed: the nightly comparison reads it all, and its result will show here.', 'mizzey-site')];
            }
            if ($result['state'] !== 'done') {
                /* translators: %s: what went wrong. */
                return ['ok' => false, 'message' => sprintf(__('The comparison failed: %s', 'mizzey-site'), $result['answer'])];
            }

            return ['ok' => true, 'message' => sprintf(
                /* translators: 1: items compared, 2: differences, 3: store SKUs not in the ERP, 4: ERP SKUs not in the store, 5: items whose stock changed during the comparison. */
                __('%1$d items compared: %2$d differences, %3$d store SKUs not in the ERP, %4$d ERP SKUs not in the store, %5$d changed during the comparison. Nothing was changed.', 'mizzey-site'),
                $result['compared'],
                $result['difference_count'],
                $result['not_in_erp_count'],
                $result['not_in_store_count'],
                $result['changed']
            )];
        }

        return ['ok' => false, 'message' => __('Unknown action.', 'mizzey-site')];
    }

    /**
     * The last comparison with the ERP (FR-005): when it ran, what it compared, every difference (the first fifty in
     * view, the rest behind "show"), each with its product and edit link, and the SKUs only one side knows; or why it
     * failed. Everything shown is escaped: SKUs come from the ERP and from product data.
     *
     * @param mixed $field
     */
    public static function renderComparison($field): void
    {
        printf('<tr valign="top"><th scope="row" class="titledesc">%s</th><td class="forminp">', esc_html((string) (is_array($field) ? ($field['title'] ?? '') : '')));
        $last = get_option(ErpComparison::RESULT_OPTION);
        if (! is_array($last) || ! isset($last['state'])) {
            printf('<p>%s</p>', esc_html__('No comparison yet. It runs every night at 03:00 while the exchange is on.', 'mizzey-site'));
        } elseif ($last['state'] !== 'done') {
            /* translators: 1: date and time, 2: what went wrong. */
            printf('<p><strong>%s</strong></p>', esc_html(sprintf(__('The comparison of %1$s failed: %2$s. Nothing was changed; it runs again next night.', 'mizzey-site'), self::when((int) $last['started']), (string) ($last['answer'] ?? ''))));
        } else {
            printf('<p><strong>%s</strong></p>', esc_html(sprintf(
                /* translators: 1: date and time, 2: items compared, 3: differences, 4: items whose stock changed during the comparison. */
                __('%1$s: %2$d items compared, %3$d differences, %4$d changed during the comparison and not compared. Nothing was changed.', 'mizzey-site'),
                self::when((int) $last['started']),
                (int) $last['compared'],
                (int) $last['difference_count'],
                (int) ($last['changed'] ?? 0)
            )));
            self::differenceTable((array) $last['differences'], (int) $last['difference_count']);
            self::skuList(__('Store SKUs the ERP does not know', 'mizzey-site'), (array) $last['not_in_erp'], (int) $last['not_in_erp_count']);
            self::skuList(__('ERP SKUs the store does not have', 'mizzey-site'), (array) $last['not_in_store'], (int) $last['not_in_store_count']);
        }
        $next = ErpExchange::on() && function_exists('as_next_scheduled_action') ? as_next_scheduled_action(ErpComparison::HOOK, [], ErpExchange::GROUP) : false;
        if (is_int($next) && $next > 0) {
            /* translators: %s: date and time. */
            printf('<p>%s</p>', esc_html(sprintf(__('Next comparison: %s.', 'mizzey-site'), self::when($next))));
        }
        printf('<p><a class="button" href="%s">%s</a></p></td></tr>', esc_url(self::link('compare')), esc_html__('Compare now', 'mizzey-site'));
    }

    /** @param list<array<string, mixed>> $rows */
    private static function differenceTable(array $rows, int $count): void
    {
        if ($rows === []) {
            return;
        }
        self::differenceRows(array_slice($rows, 0, self::LIST_MAX));
        $rest = array_slice($rows, self::LIST_MAX);
        if ($rest !== []) {
            /* translators: %d: number of differences not in view. */
            printf('<details><summary>%s</summary>', esc_html(sprintf(_n('%d more difference', '%d more differences', count($rest), 'mizzey-site'), count($rest))));
            self::differenceRows($rest);
            echo '</details>';
        }
    }

    /** @param list<array<string, mixed>> $rows */
    private static function differenceRows(array $rows): void
    {
        echo '<table class="widefat striped"><thead><tr>';
        foreach ([__('SKU', 'mizzey-site'), __('Product', 'mizzey-site'), __('Store figure', 'mizzey-site'), __('ERP figure', 'mizzey-site'), __('Waiting changes', 'mizzey-site')] as $head) {
            printf('<th scope="col">%s</th>', esc_html($head));
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html((string) $row['sku']),
                self::productLink((int) ($row['item'] ?? 0), (string) ($row['name'] ?? '')), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
                esc_html(number_format_i18n((int) $row['store'])),
                esc_html(ErpComparison::erpFigure($row)),
                esc_html(number_format_i18n((int) $row['waiting']))
            );
        }
        echo '</tbody></table>';
    }

    /** A product's name linked to its edit screen (a variation's parent), escaped. */
    private static function productLink(int $id, string $name): string
    {
        if ($id <= 0) {
            return esc_html($name);
        }
        $parent = (int) wp_get_post_parent_id($id);
        $link   = get_edit_post_link($parent > 0 ? $parent : $id, 'raw');
        $text   = $name !== '' ? $name : '#' . $id;

        return is_string($link) && $link !== '' ? sprintf('<a href="%s">%s</a>', esc_url($link), esc_html($text)) : esc_html($text);
    }

    /** @param list<string|array<string, mixed>> $skus SKUs, or SKUs with their product. */
    private static function skuList(string $title, array $skus, int $count): void
    {
        if ($count === 0) {
            return;
        }
        $shown = array_slice($skus, 0, self::LIST_MAX);
        $items = array_map(static fn ($entry): string => is_array($entry)
            ? esc_html((string) $entry['sku']) . ' (' . self::productLink((int) ($entry['item'] ?? 0), (string) ($entry['name'] ?? '')) . ')'
            : esc_html((string) $entry), $shown);
        printf('<p>%s: %s', esc_html($title), implode(', ', $items)); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
        if ($count > count($shown)) {
            /* translators: %d: number of SKUs not shown. */
            printf(' %s', esc_html(sprintf(__('and %d more', 'mizzey-site'), $count - count($shown))));
        }
        echo '</p>';
    }

    /** The note an action left for this user, once. */
    public static function notice(): void
    {
        $key  = self::NOTICE . get_current_user_id();
        $note = get_transient($key);
        if (! is_array($note) || ! isset($note['message'])) {
            return;
        }
        delete_transient($key);
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', ! empty($note['ok']) ? 'success' : 'error', esc_html((string) $note['message']));
    }

    /**
     * Stock records that keep their own stock, take it from the store (not the ERP) and have no SKU: their changes
     * are never sent, so they are listed here. Only source-language records are read when WPML runs, so language
     * copies never fill the list; without it a copy is still listed once, as its source-language record.
     *
     * @return list<int>|null Null when the list cannot be read.
     */
    public static function itemsWithoutSku(int $limit): ?array
    {
        global $wpdb;
        $wpml   = (string) apply_filters('wpml_default_language', '') !== '';
        $join   = $wpml ? " LEFT JOIN {$wpdb->prefix}icl_translations t ON t.element_id = p.ID AND t.element_type IN ('post_product', 'post_product_variation')" : '';
        $source = $wpml ? ' AND t.source_language_code IS NULL' : '';
        $ids    = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT p.ID FROM {$wpdb->posts} p"
            . " INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_manage_stock' AND m.meta_value = 'yes'"
            . " LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_sku'"
            . $join // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
            . " WHERE p.post_type IN ('product', 'product_variation') AND p.post_status NOT IN ('trash', 'auto-draft')"
            . " AND (s.meta_value IS NULL OR s.meta_value = '')" . $source . ' ORDER BY p.ID LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
            max(1, $limit) * 4
        ));
        if (! is_array($ids) || $wpdb->last_error !== '') {
            return null;
        }
        $out = [];
        foreach ($ids as $id) {
            $item = StockIdentity::resolve((int) $id);
            if ($item !== null && $item->id === (int) $id && $item->sku === '' && StockMode::sourceFor($item) === StockMode::STORE && ! in_array($item->id, $out, true)) {
                $out[] = $item->id;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** @param list<object> $rows */
    private static function parkedTable(array $rows): void
    {
        printf('<h4>%s</h4>', esc_html__('Parked changes (refused by the ERP)', 'mizzey-site'));
        echo '<table class="widefat striped"><thead><tr>';
        foreach ([__('SKU', 'mizzey-site'), __('Change', 'mizzey-site'), __('Reason', 'mizzey-site'), __('Order', 'mizzey-site'), __('ERP answer', 'mizzey-site'), __('Tries', 'mizzey-site'), __('Since', 'mizzey-site'), __('Action', 'mizzey-site')] as $head) {
            printf('<th scope="col">%s</th>', esc_html($head));
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $change = (int) $row->quantity;
            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><a href="%s">%s</a></td></tr>',
                esc_html((string) $row->sku),
                esc_html(($change > 0 ? '+' : '') . $change),
                esc_html((string) $row->reason),
                esc_html((string) $row->order_ref),
                esc_html((string) $row->last_answer),
                esc_html((string) (int) $row->attempts),
                esc_html(self::when((int) strtotime((string) $row->updated_at . ' UTC'))),
                esc_url(self::link('discard', (int) $row->id)),
                esc_html__('Discard (never sent)', 'mizzey-site')
            );
        }
        echo '</tbody></table>';
    }

    private static function withoutSku(): void
    {
        $ids = self::itemsWithoutSku(self::LIST_MAX);
        if ($ids === null) {
            printf('<p>%s</p>', esc_html__('The items without a SKU could not be listed.', 'mizzey-site'));

            return;
        }
        if ($ids === []) {
            return;
        }
        printf('<h4>%s</h4><p>%s</p><ul>', esc_html__('Items without a SKU', 'mizzey-site'), esc_html__('These items keep their own stock but have no SKU, so their changes are not sent to the ERP. Give each one its SKU.', 'mizzey-site'));
        foreach ($ids as $id) {
            $title  = get_the_title($id);
            $parent = (int) wp_get_post_parent_id($id);
            printf('<li><a href="%s">%s</a></li>', esc_url((string) get_edit_post_link($parent > 0 ? $parent : $id, 'raw')), esc_html($title !== '' ? $title : '#' . $id));
        }
        echo '</ul>';
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
