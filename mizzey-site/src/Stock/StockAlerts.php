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
 * emails do the rest.
 *
 * The sale only notes the crossing, from the figures its ledger row holds before and after, so two orders at the same
 * moment cannot both note it. The note is kept while the order's own lock is held, dropped when the order is refused,
 * and otherwise queued as one background action per item and kind. The action reads the figure again and tells only
 * what is still true. No email is sent inside a shopper's request, and nothing that fails here reaches the sale.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-024.
 */
final class StockAlerts
{
    public const HOOK  = 'mizzey_stock_alert';
    public const GROUP = 'mizzey';

    public const LOW = 'low';
    public const OUT = 'out';

    /** @var list<array<string, array{0: int, 1: string}>> What each order now holding its lock has noted. */
    private static array $held = [];

    /** @var array<string, array{0: int, 1: string}> What stands and is still to be queued: item and kind. */
    private static array $notes = [];

    public static function register(): void
    {
        add_action(self::HOOK, [self::class, 'send'], 10, 2);
    }

    /** An order's stock work begins: what it notes waits for its end. */
    public static function hold(): void
    {
        self::$held[] = [];
    }

    /** The order's work is over and its lock let go: what it noted is queued if the work stands, and forgotten if not. */
    public static function letGo(bool $stands): void
    {
        $noted = array_pop(self::$held) ?? [];
        if ($stands) {
            self::$notes += $noted;
        }
        self::queue();
    }

    /**
     * Notes a sale that is saved, under the item's lock, when it crossed one of the two amounts.
     *
     * @param StockItem $item     the item that holds the stock
     * @param bool      $finished the sale of an earlier request, completed now: it stands whatever becomes of this order
     */
    public static function note(StockItem $item, int $before, int $after, bool $finished = false): void
    {
        try {
            $kind = self::crossed($item, $before, $after);
            if ($kind === null) {
                return;
            }
            $key = $item->id . $kind;
            if ($finished || self::$held === []) {
                self::$notes[$key] = [$item->id, $kind];
            } else {
                self::$held[array_key_last(self::$held)][$key] = [$item->id, $kind];
            }
        } catch (\Throwable $e) {
            self::log($item->id, $e->getMessage());
        }
    }

    /** Queues what stands, once no order and no item is held. An alert that already waits is not queued twice. */
    public static function queue(): void
    {
        if (self::$held !== []) {
            return;
        }
        $notes       = self::$notes;
        self::$notes = [];
        foreach ($notes as [$id, $kind]) {
            try {
                if (! function_exists('as_enqueue_async_action') || ! function_exists('as_get_scheduled_actions')) {
                    throw new \RuntimeException('no background queue');
                }
                // Not Action Scheduler's own "unique": it compares the hook and the group, not the item.
                $waiting = as_get_scheduled_actions(['hook' => self::HOOK, 'args' => [$id, $kind], 'group' => self::GROUP, 'status' => 'pending', 'per_page' => 1], 'ids');
                if ($waiting === [] && (int) as_enqueue_async_action(self::HOOK, [$id, $kind], self::GROUP) === 0) {
                    throw new \RuntimeException('not queued');
                }
            } catch (\Throwable $e) {
                self::log($id, $e->getMessage());
            }
        }
    }

    /**
     * The background action: tells staff what is still true of the item.
     *
     * @param mixed $itemId
     * @param mixed $kind
     */
    public static function send($itemId, $kind): void
    {
        $id = (int) $itemId;
        try {
            $item   = StockIdentity::resolve($id);
            $figure = $item === null ? null : StoreStockSource::current($item);
            // Switched to the ERP since: its stock is no longer ours to tell of.
            if ($item === null || $figure === null || StockMode::sourceFor($item) !== StockMode::STORE) {
                return;
            }
            $product = wc_get_product($item->id);
            if (! $product instanceof \WC_Product) {
                return;
            }
            $none = self::none();
            if ($kind === self::OUT && $figure <= $none) {
                do_action('woocommerce_no_stock', $product);
            } elseif ($kind === self::LOW && $figure > $none && $figure <= self::low($product)) {
                do_action('woocommerce_low_stock', $product);
            }
        } catch (\Throwable $e) {
            self::log($id, $e->getMessage());
        }
    }

    /** Which amount the sale crossed: nothing, else the low amount, else neither. */
    private static function crossed(StockItem $item, int $before, int $after): ?string
    {
        // Pieces reserved here may be changed after the item was switched to the ERP: its stock is no longer ours.
        if (StockMode::sourceFor($item) !== StockMode::STORE) {
            return null;
        }
        $none = self::none();
        if ($after <= $none) {
            return $before > $none ? self::OUT : null;
        }
        $product = wc_get_product($item->id);
        if (! $product instanceof \WC_Product) {
            return null;
        }
        $low = self::low($product);

        return $before > $low && $after <= $low ? self::LOW : null;
    }

    private static function none(): int
    {
        return absint(get_option('woocommerce_notify_no_stock_amount', 0));
    }

    private static function low(\WC_Product $product): int
    {
        return absint(wc_get_low_stock_amount($product));
    }

    private static function log(int $id, string $why): void
    {
        try {
            wc_get_logger()->error(sprintf('stock alert of record %d failed: %s', $id, $why), ['source' => StockGateway::LOG_SOURCE]);
        } catch (\Throwable) {
            // The log failing too changes nothing for the sale.
        }
    }
}
