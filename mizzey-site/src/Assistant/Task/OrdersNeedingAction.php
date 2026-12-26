<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant\Task;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\OrdersOpened;
use MizzeySite\Assistant\OrderView;
use MizzeySite\Assistant\Task;
use MizzeySite\Assistant\Words;
use MizzeySite\Reporting\StoreDashboard;

/**
 * "What needs doing?" (FR-021): the dashboard's own counts and refund lists, the carrier reviews and the cash not yet
 * remitted. Counts and order numbers, and nothing of any customer.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class OrdersNeedingAction implements Task
{
    /** The most order numbers a part of the answer lists. */
    public const NUMBERS = 25;

    public function name(): string
    {
        return 'orders_needing_action';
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
        return [];
    }

    public function before(array $input): array
    {
        return [];
    }

    public function run(array $input, string $language): array
    {
        $full = OrdersOpened::full($language) ?? OrdersOpened::searched($language);
        if ($full !== null) {
            return $full;
        }
        $waiting = [];
        foreach (StoreDashboard::needingAction() as $status => $count) {
            $waiting[] = ['status' => OrderView::status($status, $language), 'status_code' => $status, 'orders' => $count];
        }
        $data = [
            'waiting'           => $waiting,
            'carrier_review'    => self::listed(FindOrders::reviewed(self::query())),
            'cash_not_remitted' => self::listed(FindOrders::unremitted(self::query())),
        ];
        $sentence = Words::say('action_is', $language);
        // The dashboard fills in the times of old payment flags the first time it is opened, and a task only reads.
        if (get_option(StoreDashboard::ATTENTION_FILLED) === '1') {
            $refunds = StoreDashboard::pendingRefunds();
            $data   += [
                'cancelled_and_paid_not_refunded' => self::refunds($refunds['cancelled_paid']),
                'payment_needs_a_look'            => self::refunds($refunds['flagged']),
            ];
        } else {
            $sentence .= ' ' . Words::say('refunds_not_ready', $language);
        }

        return ['text' => OrderView::answer($sentence, $data, false, $language)];
    }

    /** @return array<string,mixed> */
    private static function query(): array
    {
        return ['type' => 'shop_order', 'status' => OrderView::statuses(), 'limit' => self::NUMBERS, 'paginate' => true, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC'];
    }

    /**
     * @param array<string,mixed> $query
     * @return array{orders:int,newest:list<int>}
     */
    private static function listed(array $query): array
    {
        $found = wc_get_orders($query);

        return ['orders' => (int) $found->total, 'newest' => array_map('intval', array_values($found->orders))];
    }

    /**
     * A refund list of the dashboard, which stops at the dashboard's own limit.
     *
     * @param list<int> $ids
     * @return array{orders:int,or_more:bool,newest:list<int>}
     */
    private static function refunds(array $ids): array
    {
        return ['orders' => count($ids), 'or_more' => count($ids) >= StoreDashboard::limit(), 'newest' => array_slice($ids, 0, self::NUMBERS)];
    }
}
