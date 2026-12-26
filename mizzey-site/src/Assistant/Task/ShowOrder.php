<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant\Task;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\OrdersOpened;
use MizzeySite\Assistant\OrderView;
use MizzeySite\Assistant\Record;
use MizzeySite\Assistant\Task;
use MizzeySite\Assistant\Words;

/**
 * "Show order 5021" (FR-021). The order counts as opened, and its number is all the record keeps of it.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class ShowOrder implements Task
{
    public function name(): string
    {
        return 'show_order';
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
        return ['order' => ['type' => 'integer', 'description' => __('The order number.', 'mizzey-site')]];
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
        $order = OrderView::find((int) ($input['order'] ?? 0));
        if ($order === null) {
            return ['text' => Words::say('order_unknown', $language), 'outcome' => Record::RULE, 'reason' => 'order'];
        }
        $full = OrdersOpened::count($language);
        if ($full !== null) {
            return $full;
        }

        return [
            'text'   => OrderView::answer(Words::say('order_is', $language, $order->get_id()), OrderView::open($order, $language), true, $language),
            'orders' => [$order->get_id()],
        ];
    }
}
