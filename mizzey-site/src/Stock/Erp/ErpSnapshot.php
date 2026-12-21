<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * One page of the ERP's figures (the proposed paged snapshot, ERP Technical Requirements 11.3 OP2): each item's SKU,
 * status and available figure, and the cursor of the next page (null on the last). A page that could not be read
 * carries the answer instead. Read by the nightly comparison (specs/079 slice 3).
 */
final class ErpSnapshot
{
    /**
     * @param list<array{sku:string,status:string,available:int|null}> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly ?string $nextCursor,
        public readonly ?ErpAnswer $failure = null,
    ) {
    }

    public static function failed(ErpAnswer $answer): self
    {
        return new self([], null, $answer);
    }
}
