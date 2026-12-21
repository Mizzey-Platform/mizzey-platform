<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The stand-in ERP the exchange is tested against, never a live one: figures per SKU in memory, each key applied once
 * (a repeat returns the first answer), an unknown SKU refused, and told to be down or to refuse the key. Records what
 * it received.
 *
 * See specs/079-erp-stock-exchange, FR-003.
 */
final class StandInErp implements ErpAdapter
{
    public const UP   = 'up';
    public const DOWN = 'down';
    public const AUTH = 'auth';

    public string $mode = self::UP;

    /** @var list<array{key:string,sku:string,quantity:int,reason:string,order:string,original:string}> */
    public array $received = [];

    /** @var list<string> every key sent, repeats included */
    public array $keys = [];

    /** @var array<string,ErpAnswer> */
    private array $answers = [];

    private int $ids = 0;

    /** @param array<string,int> $figures */
    public function __construct(public array $figures = [])
    {
    }

    public function send(ErpChange $change): ErpAnswer
    {
        if ($this->mode !== self::UP) {
            return $this->mode === self::AUTH ? ErpAnswer::paused('UNAUTHORIZED') : ErpAnswer::paused('NO_ANSWER');
        }
        $this->keys[] = $change->key;
        if (isset($this->answers[$change->key])) {
            return $this->answers[$change->key];
        }
        if (! array_key_exists($change->sku, $this->figures)) {
            return ErpAnswer::refused('UNKNOWN_SKU', 'unknown sku');
        }
        $this->figures[$change->sku] += $change->quantity;
        $this->received[] = ['key' => $change->key, 'sku' => $change->sku, 'quantity' => $change->quantity, 'reason' => $change->reason, 'order' => $change->orderReference, 'original' => $change->originalId];

        return $this->answers[$change->key] = ErpAnswer::sent('S-' . (++$this->ids));
    }

    public function snapshot(string $cursor, int $pageSize): ErpSnapshot
    {
        if ($this->mode !== self::UP) {
            return ErpSnapshot::failed(ErpAnswer::paused($this->mode === self::AUTH ? 'UNAUTHORIZED' : 'NO_ANSWER'));
        }
        $skus  = array_keys($this->figures);
        $start = max(0, (int) $cursor);
        $page  = array_slice($skus, $start, max(1, $pageSize));
        $items = array_map(fn (string $sku): array => ['sku' => $sku, 'status' => 'OK', 'available' => $this->figures[$sku]], $page);
        $next  = $start + count($page);

        return new ErpSnapshot($items, $next < count($skus) ? (string) $next : null);
    }

    public function health(): ErpAnswer
    {
        return match ($this->mode) {
            self::UP   => ErpAnswer::sent('', 'test stand-in'),
            self::AUTH => ErpAnswer::paused('UNAUTHORIZED'),
            default    => ErpAnswer::paused('NO_ANSWER'),
        };
    }
}
