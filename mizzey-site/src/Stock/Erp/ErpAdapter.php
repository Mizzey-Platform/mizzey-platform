<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The one way the store talks to the ERP about its own stock's changes (INT-16). Nothing else in the store calls the
 * ERP for the exchange. The ERP's real interface (PRE-09) replaces the HTTP implementation behind this, and nothing
 * else changes. An implementation never throws: every outcome is an answer.
 *
 * See specs/079-erp-stock-exchange, FR-003.
 */
interface ErpAdapter
{
    /** Sends one change, with its key as the idempotency key: a repeat of the same key is applied once. */
    public function send(ErpChange $change): ErpAnswer;

    /** One page of the ERP's figures, from `$cursor` ('' for the first page). */
    public function snapshot(string $cursor, int $pageSize): ErpSnapshot;

    /** Whether the ERP answers, and as which environment: sent when it is up. */
    public function health(): ErpAnswer;
}
