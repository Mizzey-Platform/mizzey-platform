<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant\Task;

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Utilities\OrderUtil;
use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Assistant\OrdersOpened;
use MizzeySite\Assistant\OrderView;
use MizzeySite\Assistant\Record;
use MizzeySite\Assistant\Task;
use MizzeySite\Assistant\Words;
use MizzeySite\Orders\OrderFilters;
use MizzeySite\Shipping\CarrierStatus;
use MizzeySite\Shipping\CodReconciliation;

/**
 * "Find orders" (FR-021), through the filters of the admin's own orders list. A phone and an email are looked for
 * whole, never in part, and the answer is rows: whose order it is by a first name and a city, and no contact detail.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class FindOrders implements Task
{
    public const ROWS  = 25;
    public const PAGES = 10;

    /** The rows of a page when the call does not say. */
    private const USUAL = 10;

    /** The most words of a name that are looked for. */
    private const WORDS = 8;

    public function name(): string
    {
        return 'find_orders';
    }

    public function kind(): string
    {
        return Task::READS;
    }

    public function permissions(): array
    {
        return ['edit_shop_orders'];
    }

    public function destructive(): bool
    {
        return false;
    }

    public function inputs(): array
    {
        return [
            'number'           => ['type' => 'integer', 'description' => __('An order number, on its own.', 'mizzey-site')],
            'phone'            => ['type' => 'string', 'description' => __('The whole mobile number of the customer. A part of one is refused.', 'mizzey-site')],
            'email'            => ['type' => 'string', 'description' => __('The whole email address of the customer. A part of one is refused.', 'mizzey-site')],
            'name'             => ['type' => 'string', 'description' => __('The name of the customer or a part of it, 3 letters or more.', 'mizzey-site')],
            'status'           => ['type' => 'string', 'enum' => OrderView::STATUSES, 'description' => __('The status: processing is Confirmed (waiting to be prepared) and completed is Delivered.', 'mizzey-site')],
            'placed_from'      => ['type' => 'string', 'description' => __('The first day, as YYYY-MM-DD.', 'mizzey-site')],
            'placed_to'        => ['type' => 'string', 'description' => __('The last day, as YYYY-MM-DD.', 'mizzey-site')],
            'payment'          => ['type' => 'string', 'description' => __('The code of the payment method: cod for cash on delivery, mizzey_paytabs for a card.', 'mizzey-site')],
            'cash_unremitted'  => ['type' => 'boolean', 'description' => __('Only orders whose cash the carrier collected and has not remitted.', 'mizzey-site')],
            'carrier_review'   => ['type' => 'boolean', 'description' => __('Only orders whose carrier status needs a review.', 'mizzey-site')],
            'page'             => ['type' => 'integer', 'description' => __('The page, 1 to 10.', 'mizzey-site')],
            'rows'             => ['type' => 'integer', 'description' => __('The rows of a page, 1 to 25. 10 when left out.', 'mizzey-site')],
        ];
    }

    public function before(array $input): array
    {
        return [];
    }

    public function run(array $input, string $language): array
    {
        $full = OrdersOpened::full($language);
        if ($full !== null) {
            return $full;
        }
        $refuse = static fn (string $why): array => ['text' => Words::say($why, $language), 'outcome' => Record::RULE, 'reason' => $why];
        // The check of the inputs lets a 0 or a "no" through as a boolean, and either would count as a yes here.
        if (! is_bool($input['cash_unremitted'] ?? false) || ! is_bool($input['carrier_review'] ?? false)) {
            return $refuse('find_yes_no');
        }
        $input  = array_filter($input, static fn ($value): bool => $value !== null && $value !== '' && $value !== false);
        $page   = (int) ($input['page'] ?? 1);
        $rows   = (int) ($input['rows'] ?? self::USUAL);
        if ($page < 1 || $page > self::PAGES || $rows < 1 || $rows > self::ROWS) {
            return $refuse('find_pages');
        }
        if (isset($input['number'])) {
            if (array_diff_key($input, array_flip(['number', 'language', 'page', 'rows'])) !== []) {
                return $refuse('find_number');
            }
            $full = OrdersOpened::searched($language);
            if ($full !== null) {
                return $full;
            }
            $order = OrderView::find((int) $input['number']);

            return $order === null ? $refuse('order_unknown') : self::answer([$order], 1, 1, 1, $language);
        }
        $why = self::problem($input);
        if ($why !== null) {
            return $refuse($why);
        }
        $full = OrdersOpened::searched($language);
        if ($full !== null) {
            return $full;
        }

        $query = [
            'type'     => 'shop_order',
            'status'   => isset($input['status']) ? ['wc-' . $input['status']] : OrderView::statuses(),
            'limit'    => $rows,
            'page'     => $page,
            'paginate' => true,
            'orderby'  => 'date',
            'order'    => 'DESC',
        ];
        $query = self::asked([
            'mizzey_payment' => (string) ($input['payment'] ?? ''),
            'mizzey_from'    => (string) ($input['placed_from'] ?? ''),
            'mizzey_to'      => (string) ($input['placed_to'] ?? ''),
        ], static fn (): array => (array) OrderFilters::query($query));
        if (isset($input['cash_unremitted'])) {
            $query = self::unremitted($query);
        }
        if (isset($input['carrier_review'])) {
            $query = self::reviewed($query);
        }
        $person = self::person($input);
        if ($person !== []) {
            // The older order storage ignores this part of a question, and would answer with everybody's orders.
            if (! OrderUtil::custom_orders_table_usage_is_enabled()) {
                throw new \RuntimeException('the order tables are not in use');
            }
            $query['field_query'] = $person;
        }
        $found = wc_get_orders($query);

        return self::answer(array_values($found->orders), (int) $found->total, $page, (int) $found->max_num_pages, $language);
    }

    /**
     * The orders whose cash is collected and not remitted, by the orders list's own filter.
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public static function unremitted(array $query): array
    {
        return self::asked(['mizzey_unremitted' => '1'], static fn (): array => (array) CodReconciliation::query($query));
    }

    /**
     * The orders the carrier's status holds for a review. The orders list has no filter for it, so it is asked here.
     *
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public static function reviewed(array $query): array
    {
        $query['meta_query']   = $query['meta_query'] ?? []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        $query['meta_query'][] = ['key' => CarrierStatus::REVIEW, 'compare' => 'EXISTS']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

        return $query;
    }

    /**
     * What the filters of the orders list make of a question. They read it from the address of the page, so it is
     * there while they work, on its own, and the address is what it was after.
     *
     * @param array<string,string> $filters
     * @param callable():array<string,mixed> $work
     * @return array<string,mixed>
     */
    private static function asked(array $filters, callable $work): array
    {
        $was = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- kept and put back, never read.
        try {
            $_GET = array_filter($filters, static fn (string $value): bool => $value !== '');

            return $work();
        } finally {
            $_GET = $was;
        }
    }

    /**
     * Why the question is refused: a filter that would be dropped would answer with more orders than were asked for.
     *
     * @param array<string,mixed> $input
     */
    private static function problem(array $input): ?string
    {
        foreach (['placed_from', 'placed_to'] as $day) {
            if (isset($input[$day]) && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $input[$day], $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
                return 'find_dates';
            }
        }
        if (isset($input['placed_from'], $input['placed_to']) && $input['placed_from'] > $input['placed_to']) {
            return 'find_dates';
        }
        if (isset($input['payment']) && ! isset(WC()->payment_gateways()->payment_gateways()[(string) $input['payment']])) {
            return 'find_payment';
        }
        if (isset($input['phone']) && CustomerKey::phone((string) $input['phone']) === null) {
            return 'find_phone';
        }
        if (isset($input['email']) && ! is_email((string) $input['email'])) {
            return 'find_email';
        }
        if (! isset($input['name'])) {
            return null;
        }
        $words = self::words((string) $input['name']);
        if ($words === []) {
            return 'find_name';
        }

        return count($words) > self::WORDS ? 'find_name_long' : null;
    }

    /** @return list<string> The words of a name; none when no word has 3 letters. */
    private static function words(string $name): array
    {
        $words = preg_split('/[\s,]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : $words;
        $long  = array_filter($words, static fn (string $word): bool => preg_match_all('/\p{L}/u', $word) >= 3);

        return $long === [] ? [] : $words;
    }

    /**
     * The customer asked for, on the columns of the billing address.
     *
     * @param array<string,mixed> $input
     * @return array<int,array<string,mixed>>
     */
    private static function person(array $input): array
    {
        $person = [];
        if (isset($input['phone'])) {
            $phone    = (string) CustomerKey::phone((string) $input['phone']);
            $person[] = ['field' => 'billing_phone', 'value' => [$phone, '+2' . $phone, '2' . $phone, '002' . $phone], 'compare' => 'IN'];
        }
        if (isset($input['email'])) {
            $person[] = ['field' => 'billing_email', 'value' => (string) $input['email'], 'compare' => '='];
        }
        foreach (self::words((string) ($input['name'] ?? '')) as $word) {
            $person[] = [
                'relation' => 'OR',
                ['field' => 'billing_first_name', 'value' => $word, 'compare' => 'LIKE'],
                ['field' => 'billing_last_name', 'value' => $word, 'compare' => 'LIKE'],
            ];
        }

        return $person;
    }

    /**
     * @param list<\WC_Order> $orders
     * @return array{text:string}
     */
    private static function answer(array $orders, int $found, int $page, int $pages, string $language): array
    {
        $rows     = array_map(static fn (\WC_Order $order): array => OrderView::row($order, $language), $orders);
        $sentence = Words::say('orders_found', $language, $found);
        if ($pages > self::PAGES) {
            $sentence .= ' ' . Words::say('find_narrower', $language);
        }

        return ['text' => OrderView::answer($sentence, ['found' => $found, 'page' => $page, 'pages' => min($pages, self::PAGES), 'orders' => $rows], $rows !== [], $language)];
    }
}
