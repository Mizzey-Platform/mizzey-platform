<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The outgoing queue as the sender sees it: the waiting changes oldest first, each change's state, and the queue's own
 * pause (one wait for the whole queue, not per change). The store's implementation is the outbox table (ErpOutbox).
 *
 * See specs/079-erp-stock-exchange, FR-002.
 */
interface ErpQueue
{
    /**
     * The oldest waiting changes whose ledger change is complete, at most `$limit`, oldest first.
     *
     * @return list<ErpChange> each carrying its row id
     */
    public function due(int $limit): array;

    public function sent(int $id, string $remoteId): void;

    public function park(int $id, string $answer): void;

    /** An attempt that paused the queue: counted and its answer kept, the change still waiting. */
    public function attempted(int $id, string $answer): void;

    /**
     * The state of the change queued under `$key`, and the ERP's id for it once sent; null when none was queued.
     *
     * @return array{state:string,remote:string}|null
     */
    public function find(string $key): ?array;

    /**
     * Puts every parked change back to waiting, with its original key. Returns how many.
     *
     * @throws \MizzeySite\Stock\StockSourceUnavailable When the queue cannot be written.
     */
    public function retryParked(): int;

    /** Until when (a Unix time) the queue waits; 0 when it does not. */
    public function pausedUntil(): int;

    /** How many attempts in a row found the ERP unreachable or refusing the key. */
    public function failures(): int;

    public function pause(int $until, int $failures): void;

    /** An answer came back: the wait ends and the success time is kept. */
    public function resume(int $now): void;
}
