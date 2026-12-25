<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock;

defined('ABSPATH') || exit;

/**
 * Tells staff that an order has brought an item on the store's own stock down to its low stock amount, or to nothing
 * (ADM-74, ADM-75).
 *
 * WooCommerce raises these two alerts only while it takes an order's stock itself, which LocalStockWriters switches
 * off. They are raised here instead, for the item's source-language record; WooCommerce's own switches, recipient and
 * emails do the rest. The store's stock source hands over the figures its ledger row holds before and after, so a
 * crossing is told once however many orders run at the same moment.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-024.
 */
final class StockAlerts
{
    /**
     * Called once the changes are saved and no item is locked. Nothing that fails here reaches the sale.
     *
     * @param list<array{0: StockItem, 1: int, 2: int}> $sold the item that holds the stock, its figure before and after
     */
    public static function raise(array $sold): void
    {
        foreach ($sold as [$item, $before, $after]) {
            try {
                self::tell($item, $before, $after);
            } catch (\Throwable $e) {
                self::log($item, $e);
            }
        }
    }

    private static function tell(StockItem $item, int $before, int $after): void
    {
        // Pieces reserved here may be changed after the item was switched to the ERP: its stock is no longer ours.
        if (StockMode::sourceFor($item) !== StockMode::STORE) {
            return;
        }
        $product = wc_get_product($item->id);
        if (! $product instanceof \WC_Product) {
            return;
        }
        $none = absint(get_option('woocommerce_notify_no_stock_amount', 0));
        $low  = absint(wc_get_low_stock_amount($product));
        if ($after <= $none) {
            if ($before > $none) {
                do_action('woocommerce_no_stock', $product);
            }
        } elseif ($before > $low && $after <= $low) {
            do_action('woocommerce_low_stock', $product);
        }
    }

    private static function log(StockItem $item, \Throwable $e): void
    {
        try {
            wc_get_logger()->error(sprintf('stock alert of record %d failed: %s', $item->id, $e->getMessage()), ['source' => StockGateway::LOG_SOURCE]);
        } catch (\Throwable) {
            // The log failing too changes nothing for the sale.
        }
    }
}
