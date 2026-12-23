<?php
/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Account;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Invoices\InvoiceReceipt;

defined('ABSPATH') || exit;

/** ACCT-04: one form adapter for normal and fetched requests; the theme renders its answer. */
final class AddressForm
{
    private static array $answer = [];

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'handle'], 5);
    }

    /** Request-local refused input, never in a URL, session or second address store. */
    public static function state(): array
    {
        return self::$answer;
    }

    /** Called only inside AddressBook's per-customer database lock, including REST and refresh. */
    public static function limit(int $userId): ?\WP_Error
    {
        $key = 'address_user_' . $userId;
        $counter = WindowCounter::read($key, time(), 15 * MINUTE_IN_SECONDS);
        if ($counter['count'] >= 30) {
            return new \WP_Error('mizzey_address_limit', __('Too many changes in a short time. Please wait a few minutes and try again.', 'mizzey-site'), ['status' => 429]);
        }
        WindowCounter::write($key, $counter['count'] + 1, $counter['until']);
        return null;
    }

    /** Browser POSTs stay on this origin; a missing Origin still needs identity and nonce intent. */
    private static function sameOrigin(): bool
    {
        if (! isset($_SERVER['HTTP_ORIGIN'])) { return true; }
        $origin = wp_parse_url(sanitize_url(wp_unslash($_SERVER['HTTP_ORIGIN'])));
        $site = wp_parse_url(home_url('/'));
        return is_array($origin) && is_array($site)
            && ($origin['scheme'] ?? '') === ($site['scheme'] ?? '')
            && ($origin['host'] ?? '') === ($site['host'] ?? '')
            && ($origin['port'] ?? null) === ($site['port'] ?? null);
    }

    /** Intent precedes every entry to the book's lock and its ownership checks. */
    public static function change(array $input): true|string|\WP_Error
    {
        if (! is_user_logged_in() || ! self::sameOrigin() || ! wp_verify_nonce($input['_wpnonce'] ?? '', 'wp_rest')) {
            return new \WP_Error('mizzey_address_session', __('Your session has expired. Refresh the page and try again.', 'mizzey-site'), ['status' => 403]);
        }
        $action = $input['mizzey_address_action'] ?? '';
        $id = $input['address_id'] ?? '';
        $user = get_current_user_id();
        if ('' !== ($input['mizzey_address_refresh'] ?? '') && in_array($action, ['add', 'edit'], true)) {
            return AddressBook::refresh($user, 'edit' === $action ? $id : '');
        }
        return match ($action) {
            'add' => AddressBook::add($user, $input),
            'edit' => AddressBook::edit($user, $id, $input),
            'delete' => AddressBook::delete($user, $id),
            'default' => AddressBook::makeDefault($user, $id),
            default => new \WP_Error('mizzey_address_action', __('Please try again in a moment.', 'mizzey-site'), ['status' => 400]),
        };
    }

    private static function input(): array
    {
        $input = [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- change() verifies before the lock or any write.
        foreach (array_merge(AddressBook::FIELDS, ['mizzey_address_action', 'address_id', '_wpnonce', 'use_default', 'mizzey_address_refresh']) as $key) {
            $typed = isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
            // Rejected text stays intact for redisplay; the book sanitizes persistence and the theme escapes output.
            $input[$key] = in_array($key, AddressBook::FIELDS, true) ? $typed : sanitize_text_field($typed);
        }
        // phpcs:enable
        return $input;
    }

    private static function resultState(array $input, true|string|\WP_Error $result): array
    {
        $action = $input['mizzey_address_action'];
        if (is_wp_error($result)) {
            $data = (array) $result->get_error_data();
            return ['view' => 'mizzey_address_missing' === $result->get_error_code() ? '' : (in_array($action, ['add', 'edit', 'delete'], true) ? $action : ''),
                'id' => $input['address_id'], 'values' => $input, 'errors' => $data['fields'] ?? [],
                'error' => empty($data['fields']) ? $result->get_error_message() : ''];
        }
        if ('' !== $input['mizzey_address_refresh']) {
            return ['view' => $action, 'id' => $input['address_id'], 'values' => $input];
        }
        return ['view' => '', 'id' => '', 'notice' => match ($action) { 'delete' => 'deleted', 'default' => 'default', default => 'saved' },
            'saved_id' => is_string($result) ? $result : ('edit' === $action ? $input['address_id'] : '')];
    }

    public static function handle(): void
    {
        if (! is_account_page() || ! is_wc_endpoint_url('edit-address') || ! isset($_POST['mizzey_address_action'])) { return; }
        nocache_headers();
        $input = self::input();
        $wasDefault = false;
        foreach (AddressBook::all(get_current_user_id()) as $address) {
            if ($address['id'] === $input['address_id']) { $wasDefault = $address['default']; }
        }
        $result = self::change($input);
        self::$answer = self::resultState($input, $result);
        $refresh = '' !== $input['mizzey_address_refresh'];
        if (! is_wp_error($result) && ! $refresh && 'edit' === $input['mizzey_address_action'] && $wasDefault !== ('1' === $input['use_default'])) {
            self::$answer['notice'] = 'default';
        }
        self::respond($result, $input['mizzey_address_refresh']);
    }

    /** JSON and Post/Redirect/Get share the same validated outcome and request-local presentation state. */
    private static function respond(true|string|\WP_Error $result, string $refresh): void
    {
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $data   = is_wp_error($result) ? (array) $result->get_error_data() : [];
            $status = is_wp_error($result) ? (int) ($data['status'] ?? 400) : 200;
            // Fields to put right are an answer, not a failed request, which a browser would print in its console
            // (as Profile's refused Save): the page reads them from the answer's body.
            // Any other refusal (an unknown action, an error without a status) keeps its own.
            $status = 400 === $status && ! empty($data['fields']) ? 200 : $status;
            wp_send_json(apply_filters('mizzey_address_response', ['ok' => ! is_wp_error($result) && '' === $refresh,
                'missing' => is_wp_error($result) && 'mizzey_address_missing' === $result->get_error_code(),
                'url' => wc_get_account_endpoint_url('edit-address')]), $status);
        }
        if (! is_wp_error($result) && '' === $refresh) {
            WC()->session->set('mizzey_address_notice', self::$answer['notice']);
            wp_safe_redirect(wc_get_account_endpoint_url('edit-address'), 303);
            exit;
        }
    }

    /**
     * The district as an address prints it, in the visitor's language; none where the street line is the district itself
     * in either language, so an address names its area once (specs/071 FR-024).
     *
     * @param array<string,mixed> $address
     */
    public static function district(array $address): string
    {
        $key = (string) ($address['district'] ?? '');
        $names = explode('|', (string) (AddressDirectory::names($address)['district'][$key] ?? ''));
        if (InvoiceReceipt::repeats((string) ($address['address_1'] ?? ''), $key, ...$names)) {
            return '';
        }

        return (string) (self::locations($address)['district'][$key] ?? $key);
    }

    /**
     * City and district choices for selects and all account readers, from the store's address list (never the courier
     * directly); English values remain the courier's identities.
     */
    public static function locations(array $values): array
    {
        return AddressDirectory::locations($values);
    }
}
