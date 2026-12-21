<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * One change of the store's own stock on its way to the ERP: the ledger's operation key (the ERP's idempotency key),
 * the SKU, the signed quantity, why, and the order or staff user it came from. A restoration names the sale it
 * reverses by that sale's key, and by the ERP's id for it once that sale was sent.
 *
 * See specs/079-erp-stock-exchange, FR-001 and Key Entities.
 */
final class ErpChange
{
    public const SALE        = 'sale';
    public const RESTORATION = 'restoration';
    public const ADJUSTMENT  = 'adjustment';

    public function __construct(
        public readonly string $key,
        public readonly string $sku,
        public readonly int $quantity,
        public readonly string $reason,
        public readonly string $orderReference = '',
        public readonly int $userId = 0,
        public readonly string $note = '',
        public readonly string $erpReason = '',
        public readonly string $saleKey = '',
        public readonly string $originalId = '',
        public readonly int $id = 0,
    ) {
    }

    /** The same change, as the queue row `$id`. */
    public function withId(int $id): self
    {
        return new self($this->key, $this->sku, $this->quantity, $this->reason, $this->orderReference, $this->userId, $this->note, $this->erpReason, $this->saleKey, $this->originalId, $id);
    }

    /** The same restoration, naming the ERP's id for the sale it reverses. */
    public function withOriginal(string $originalId): self
    {
        return new self($this->key, $this->sku, $this->quantity, $this->reason, $this->orderReference, $this->userId, $this->note, $this->erpReason, $this->saleKey, $originalId, $this->id);
    }
}
