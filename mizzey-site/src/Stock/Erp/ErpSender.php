<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * Passes the queued changes to the adapter: one sender at a time (the lock), oldest first, a small batch per run, each
 * change with its own key. A change the ERP takes is marked sent; one it refuses for a business reason is parked and
 * the queue goes on; a refused key or no answer pauses the whole queue for 1, 2, 4 ... minutes, at most 60, and parks
 * nothing. A restoration goes with the ERP's id for the sale it reverses, and is parked while that sale is parked, so
 * the ERP never gets units back that it never took. The ERP's figure is a sum of changes, so a parked change sent
 * later still lands right.
 *
 * Run by Action Scheduler (ErpExchange). See specs/079-erp-stock-exchange, FR-002, US1 and US2.
 */
final class ErpSender
{
    public const BATCH    = 10;
    public const MAX_WAIT = 60;

    /** @var callable(): bool */
    private $lock;

    /**
     * @param callable(): bool $lock Takes the one sender lock; false when another sender holds it.
     * @param callable(string,string): void|null $logger
     */
    public function __construct(
        private readonly ErpQueue $queue,
        private readonly ErpAdapter $adapter,
        callable $lock,
        private readonly int $batch = self::BATCH,
        private readonly mixed $logger = null,
    ) {
        $this->lock = $lock;
    }

    /** Minutes the queue waits after `$failures` failed attempts in a row: 1, 2, 4 ... at most 60. */
    public static function wait(int $failures): int
    {
        return min(self::MAX_WAIT, 2 ** max(0, min(6, $failures - 1)));
    }

    /**
     * One run at `$now`. The caller releases the lock.
     *
     * @return array{locked:bool,paused:bool,sent:int,parked:int,more:bool}
     */
    public function run(int $now): array
    {
        $result = ['locked' => false, 'paused' => false, 'sent' => 0, 'parked' => 0, 'more' => false];
        if (! ($this->lock)()) {
            $result['locked'] = true;

            return $result;
        }
        if ($now < $this->queue->pausedUntil()) {
            $result['paused'] = true;

            return $result;
        }
        $due = $this->queue->due($this->batch);
        foreach ($due as $change) {
            if ($change->reason === ErpChange::RESTORATION) {
                $sale = $this->queue->find($change->saleKey);
                if ($sale === null || $sale['state'] === 'parked' || $sale['state'] === 'discarded') {
                    $this->queue->park($change->id, ErpAnswer::refused('HELD', $sale === null ? 'its sale was never queued' : ($sale['state'] === 'parked' ? 'its sale is parked' : 'its sale was discarded'))->line());
                    $result['parked']++;
                    continue;
                }
                $change = $change->withOriginal($sale['remote']);
            }
            $answer = $this->adapter->send($change);
            if ($answer->kind === ErpAnswer::SENT) {
                $this->queue->sent($change->id, $answer->remoteId);
                $this->queue->resume($now);
                $result['sent']++;
                continue;
            }
            if ($answer->kind === ErpAnswer::REFUSED) {
                $this->queue->park($change->id, $answer->line());
                $this->log('warning', sprintf('change %s parked: %s', $change->key, $answer->line()));
                $result['parked']++;
                continue;
            }
            $failures = $this->queue->failures() + 1;
            $this->queue->attempted($change->id, $answer->line());
            $this->queue->pause($now + self::wait($failures) * 60, $failures);
            $this->log('warning', sprintf('queue paused for %d min after %d failed attempts: %s', self::wait($failures), $failures, $answer->line()));
            $result['paused'] = true;

            return $result;
        }
        $result['more'] = count($due) >= $this->batch;

        return $result;
    }

    private function log(string $level, string $line): void
    {
        if (is_callable($this->logger)) {
            ($this->logger)($level, $line);
        }
    }
}
