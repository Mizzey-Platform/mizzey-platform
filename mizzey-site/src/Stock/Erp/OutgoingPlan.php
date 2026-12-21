<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * Which ledger change of the store's own stock goes to the ERP, and as what, from where it came and its key:
 *
 * - a change from an order taking stock is a sale (a line made larger only when that line's sale was queued); one
 *   giving stock back (a release, an undo, a smaller line) is a restoration of that line's sale, named by the sale's
 *   key, so it is queued only when that sale was queued;
 * - a staff change is an adjustment, except the starting figure set when an item is switched to its own stock, which
 *   is an alignment with the ERP, not a change (its starting alignment is PRE-09's);
 * - a change the ERP itself sent through the feed is never queued back (AC-4).
 *
 * The keys are the checkout's (OrderStock::key) and the stock screen's (StockSourceAdmin).
 *
 * See specs/079-erp-stock-exchange, FR-001.
 */
final class OutgoingPlan
{
    private const ORDER_KEY = '/^order-(\d+)-item-(\d+)-g(\d+)-([a-z0-9]+)$/';

    /**
     * @return array{reason:string,order:int,sale:string}|null null when the change is not queued
     */
    public static function for(string $origin, string $key, int $delta): ?array
    {
        if ($delta === 0) {
            return null;
        }
        if ($origin === 'staff') {
            return str_starts_with($key, 'switch-') ? null : ['reason' => ErpChange::ADJUSTMENT, 'order' => 0, 'sale' => ''];
        }
        if ($origin !== 'order') {
            return null;
        }
        if (preg_match(self::ORDER_KEY, $key, $match) !== 1) {
            // Not a checkout line: a sale stands on its own; a return cannot be tied to a queued sale.
            return $delta < 0 ? ['reason' => ErpChange::SALE, 'order' => 0, 'sale' => ''] : null;
        }
        $sale = sprintf('order-%s-item-%s-g%s-reserve', $match[1], $match[2], $match[3]);
        if ($delta < 0) {
            // The line's own sale stands alone; a line made larger is a sale too, queued only when the line's sale was.
            return ['reason' => ErpChange::SALE, 'order' => (int) $match[1], 'sale' => $match[4] === 'reserve' ? '' : $sale];
        }

        return ['reason' => ErpChange::RESTORATION, 'order' => (int) $match[1], 'sale' => $sale];
    }
}
