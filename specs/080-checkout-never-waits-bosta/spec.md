# Feature Specification: placing an order never waits on Bosta

**Feature Branch**: `080-checkout-never-waits-bosta`

**Created**: 2026-12-21

**Status**: Draft (slice 1 built, not merged)

**Work type**: requirement

**Input**: the owner's ruling of 14 December 2026 (DECISIONS.md, "Bosta (14 Dec)"): "Placing an order never waits on
Bosta: a slow or failed courier call leaves the order placed and is retried." And the ruling of 13 December 2026: the
address form reads the store's own copy of the address list (specs/050).

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| SHIP-08 | P1-L | S1 | Bosta via its official WooCommerce integration, wrapped in an abstraction layer |
| INT-16 | P1 | S1 | Every integration behind an adapter with retries, logging and webhook handling |
| CHK-10 | P1 | S1 | Mobile-optimised checkout |

## Context rows (no obligation here)

| ID | Why it matters here |
|---|---|
| INT-02 | Bosta is the carrier; the plugin stays on and unchanged (owner, 14 December) |
| CHK-01 | The Egyptian address: its governorates are read on Place order, from the store's own list (specs/050) |

## What was found

The official Bosta plugin (read only, `app/wp/wp-content/plugins/bosta-woocommerce`) calls the courier inside the
shopper's request in four places. Every call goes through `bosta_send_api_request()` (`bosta-woocommerce.php:136`),
which waits up to **300 seconds** (`'timeout' => 300`).

| # | Where | When it runs | Calls Bosta |
|---|---|---|---|
| F-1 | `includes/class-bosta-auto-sync.php:24,27,30,33` hand to `bosta_auto_sync_order` (line 570, `sync_order`) at once; the queued call (lines 106, 159) is commented out | Classic checkout, Store API checkout, an order made by staff, every change to processing or completed (a gateway's callback, PayTabs included), when auto sync is on | POST `/deliveries/bulk` |
| F-2 | `includes/class-bosta-consignee-ranking.php:24-26` (`fetch_consignee_ranking`), `:29` (`handle_order_update`) | Every new order (checkout drafts included) and every order save while no ranking is stored | POST `/consignee/ranking` |
| F-3 | `bosta-woocommerce.php:721` (`bosta_custom_woocommerce_states` → `bosta_get_cities()` → `bosta_get_zoning()`, line 237) | Every read of Egypt's governorates, Place order's address check included, while the plugin's one-day copy (`bosta_zoning`) is cold; a failed answer is not cached, so every request asks again | GET `/cities/getAllDistricts` |
| F-4 | `bosta-woocommerce.php:800` (`bosta_enqueue_dynamic_area_dropdown_script` → `bosta_get_city_areas()` → `bosta_get_zoning()`) | Every page footer while that copy is cold | GET `/cities/getAllDistricts` |

The store's own code makes no courier call on the order path: `BostaZoningSource` is read by the daily refresh and
by staff, and the address form reads `AddressDirectory`'s stored copy. Its one synchronous read is the first read on
a site with nothing stored (`AddressDirectory::governorates()`), once per install.

**Measured** (the unit harness below, a fake courier that takes 10 s): with the plugin's hooks as they are, placing
and paying an order took 80.0 s (eight calls; the real plugin's lock and stored ranking cut that to two calls, about
20 s against a 10 s courier and up to 600 s against one that hangs) and reading the governorates three times with a
cold copy took 30.0 s. With slice 1 both make no call and take under a second. Not yet measured on a site: t179.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Placing an order and its payment moving it to processing make no request to Bosta: with a Bosta that takes 10 s, they take the normal checkout time, and the sync and the ranking run after the request | SHIP-08, INT-16, CHK-10 | built (unit), t179 not run |
| AC-2 | A failed or slow courier call never removes, fails or changes the order: a try Bosta did not answer is tried again after 5 and 30 minutes, and the last failure, or an order Bosta refuses, leaves a private note for staff | SHIP-08, INT-16 | built (unit), t179 not run |
| AC-3 | With the plugin's copy of the district list cold, the governorates and every page make no request to Bosta: the store's own address list stands, and one refresh is queued | SHIP-08, CHK-01 | built (unit), t179 not run |

## Native coverage

Action Scheduler, which WooCommerce ships, runs the calls (`as_enqueue_async_action`, `as_schedule_single_action`),
with its own log and its Tools, Scheduled Actions screen. The plugin is not changed: its callbacks are taken off its
hooks after `init` and run from the queue, through its own functions (`Bosta_Auto_Sync::sync_order`,
`Bosta_Consignee_Ranking`, `bosta_get_zoning`). The sync status and error the plugin writes on the order stay as they
are.

## Requirements

- **FR-001** `MizzeySite\Shipping\BostaQueue` replaces `Bosta_Auto_Sync::sync_order` on `bosta_auto_sync_order` with
  a queued action (`mizzey_bosta_sync`, order id and try), once per order.
- **FR-002** The queued sync runs only while the order is processing or completed. A try that ends in
  `API_REQUEST_FAILED`, `INVALID_RESPONSE` or an exception is queued again (5 minutes, then 30); after the third try,
  or at once for any other failure (Bosta refused the order, no API key), a private order note names Bosta's answer.
- **FR-003** The ranking (`mizzey_bosta_ranking`) is queued for a placed order, never for a checkout draft, and on a
  save only when the plugin would ask (none stored, or the phone changed).
- **FR-004** While `bosta_zoning` is empty, the plugin's states filter and footer script are skipped and one refresh
  (`mizzey_bosta_zoning_warm`) is queued, at most once in 15 minutes. While it is warm they run unchanged.
- **FR-005** Without the plugin's classes or functions, or without Action Scheduler, nothing is taken over.
- **FR-006** Inside the queued sync, ranking and warm-up, every request to a `bosta.co` host waits at most 15 s
  (`BostaQueue::TIMEOUT`, an `http_request_args` filter added when the job starts and removed in a `finally`, so a
  job that throws leaves no cap behind). Other hosts and the shopper's request keep their own timeouts. A call that
  times out is a retryable failure under FR-002. Decided by the main session on 21 Dec 2026.

## Slices

### Slice 1: the courier's calls leave the request (built)

Files: `mizzey-site/src/Shipping/BostaQueue.php`, `mizzey-site/mizzey-site.php` (require and register),
`tools/tests/test_bosta_off_checkout.py` (14 tests, AC-1 to AC-3 and FR-006, through a PHP harness with a fake plugin whose
calls take 10 s), `mizzey-site/tests/integration/t179-checkout-never-waits-bosta.php` (AC-1 to AC-3 on a site, with
every request to Bosta held 10 s then failed).

Run: `python -m unittest tools.tests.test_bosta_off_checkout`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t179`.

## Open items

- The first read on a site with no stored address list still asks the source during the request (once per install).

## Assumptions

- The PayTabs callback and return reach processing through `payment_complete()`, so they meet F-1's status-change
  hook; nothing else on that path calls Bosta.
