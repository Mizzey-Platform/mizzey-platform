# Feature Specification: placing an order never waits on Bosta

**Feature Branch**: `080-checkout-never-waits-bosta`

**Created**: 2026-12-21

**Status**: Draft (slice 1 built, not merged)

**Work type**: requirement

**PBI**: #291 (SHIP-08, E-ORD-3). The checkout rows CHK-01 and CHK-10 (E-SF-8, #255) are context only.

**Input**: the owner's ruling of 14 December 2026 (DECISIONS.md, "Bosta (14 Dec)"): "Placing an order never waits on
Bosta: a slow or failed courier call leaves the order placed and is retried." And the ruling of 13 December 2026: the
address form reads the store's own copy of the address list (specs/050).

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| SHIP-08 | P1-L | S1 | Bosta via its official WooCommerce integration, wrapped in an abstraction layer |
| INT-16 | P1 | S1 | Every integration behind an adapter with retries, logging and webhook handling |

## Context rows (no obligation here)

| ID | Why it matters here |
|---|---|
| INT-02 | Bosta is the carrier; the plugin stays on and unchanged (owner, 14 December) |
| CHK-01 | The Egyptian address: its governorates are read on Place order, from the store's own list (specs/050) |
| CHK-10 | Mobile-optimised checkout: a courier wait inside Place order is the slowest step a phone shopper meets |

## What was found

The official Bosta plugin (read only, `app/wp/wp-content/plugins/bosta-woocommerce`) calls the courier inside the
shopper's request in five places. Every call goes through `bosta_send_api_request()` (`bosta-woocommerce.php:136`),
which waits up to **300 seconds** (`'timeout' => 300`).

| # | Where | When it runs | Calls Bosta |
|---|---|---|---|
| F-1 | `includes/class-bosta-auto-sync.php:24,27,30,33` hand to `bosta_auto_sync_order` (line 570, `sync_order`) at once; the queued call (lines 108, 159) is commented out | Classic checkout, Store API checkout, an order made by staff, every change to processing or completed (a gateway's callback, PayTabs included), when auto sync is on | POST `/deliveries/bulk` |
| F-2 | `includes/class-bosta-consignee-ranking.php:24-26` (`fetch_consignee_ranking`), `:29` (`handle_order_update`) | Every new order (checkout drafts included) and every order save while no ranking is stored | POST `/consignee/ranking` |
| F-3 | `bosta-woocommerce.php:721` (`bosta_custom_woocommerce_states` → `bosta_get_cities()` → `bosta_get_zoning()`, line 237) | Every read of Egypt's governorates, Place order's address check included, while the plugin's one-day copy (`bosta_zoning`) is cold; a failed answer is not cached, so every request asks again | GET `/cities/getAllDistricts` |
| F-4 | `bosta-woocommerce.php:800` (`wp_footer`) and `:801` (`admin_footer`), `bosta_enqueue_dynamic_area_dropdown_script` → `bosta_get_city_areas()` → `bosta_get_zoning()` | Every shop and admin page footer while that copy is cold | GET `/cities/getAllDistricts` |
| F-5 | `includes/class-bosta-product-sync.php:26-27` (`handle_product_create`, `handle_product_update` on `woocommerce_new_product` and `woocommerce_update_product`, hooked on `init` at 10) | Every product save while the plugin's product auto sync (`EnableProductAutoSync`) is on, including paying an order, which reduces the stock and so saves each product it holds | PUT or POST to Bosta's products |

The store's own code makes no courier call on the order path: `BostaZoningSource` is read by the daily refresh and
by staff, and the address form reads `AddressDirectory`'s stored copy. Its one synchronous read was the first read on
a site with nothing stored (`AddressDirectory::governorates()`), once per install; t179 met it on 21 December 2026
(one 10 s call while placing and paying, on a site whose list had been emptied).

**First read on a cold install (ruled 21 December 2026, FR-009).** With nothing stored and the plugin's copy cold, the
bundled seed is stored at once and one refresh is queued (`mizzey_address_directory_refresh`, Action Scheduler); with
the plugin's copy warm, the first read may take the courier's list from that copy, with no request. An order sent to
the courier before that refresh lands goes without the courier's district id; its district is in the notes. The queued
and daily refresh limit each request to the courier to 30 s while they run. Every release refreshes the list on deploy
(`docs/release-pipeline.md`), so production never sees the window unless the courier does not answer at deploy; the
release step checks that Last attempt says Updated.

**Measured** (the unit harness below, a fake courier that takes 10 s): with the plugin's hooks as they are, placing
and paying an order took 90.1 s (nine calls, each up to 300 s against a courier that hangs) and a cold read of the
governorates took 10.0 s (one call). With slice 1 both make no call and take under a second. On a site, t179 ran on
21 December 2026 and failed on the cold address list (one 10 s call while placing and paying); the fixed scenario has
not been rerun.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Placing an order and its payment moving it to processing make no request to Bosta, the product saves of the stock it reduces included: with a Bosta that takes 10 s, they take the normal checkout time, and the sync, the ranking and the product sync run after the request | SHIP-08, INT-16 | provisional |
| AC-2 | A failed or slow courier call never removes, fails or changes the order: a try Bosta did not answer is tried again after 5 and 30 minutes, and the last failure, or an order Bosta refuses, leaves a private note for staff | SHIP-08, INT-16 | provisional |
| AC-3 | With the plugin's copy of the district list cold, reading the governorates and the footer script of every shop or admin page make no request to Bosta: the store's own address list stands, and one refresh is queued | SHIP-08, INT-16 | provisional |

## Native coverage

Action Scheduler, which WooCommerce ships, runs the calls (`as_enqueue_async_action`, `as_schedule_single_action`),
with its own log and its Tools, Scheduled Actions screen. The plugin is not changed: its callbacks are taken off its
hooks after `init` and run from the queue, through its own functions (`Bosta_Auto_Sync::sync_order`,
`Bosta_Consignee_Ranking`, `Bosta_Product_Sync`, `bosta_get_zoning`). The sync status and error the plugin writes on the order stay as they
are.

## Requirements

- **FR-001** `MizzeySite\Shipping\BostaQueue` replaces `Bosta_Auto_Sync::sync_order` on `bosta_auto_sync_order` with
  a queued action (`mizzey_bosta_sync`, order id and try), once per order: none is queued while any try of that order
  is pending or running, and Action Scheduler's unique flag is set on every queued action but the product sync's.
- **FR-002** The queued sync does nothing for an order Bosta already has (`bosta_tracking_number`) or when the
  plugin's auto sync is off. It runs while the order is paid and not yet with the courier: processing or preparing
  (`StatusModel`). In any other status it stops and logs that, completed included (completed is Delivered, reached
  only after shipped; ruled 21 December 2026), and it deletes the plugin's lock
  (`bosta_sync_lock_<id>`), so an order moved back to processing later is queued again. With the plugin's district
  list cold it fetches that list first, under the 15 s limit. A try that ends in
  `API_REQUEST_FAILED`, `INVALID_RESPONSE` or an exception is queued again (5 minutes, then 30); after the third try,
  or at once for any other failure (Bosta refused the order, no API key), a private order note names Bosta's answer.
- **FR-003** The ranking (`mizzey_bosta_ranking`) is queued for a placed order, never for a checkout draft, and on a
  save only when the plugin would ask (none stored, or the phone changed).
- **FR-004** While `bosta_zoning` is empty, the plugin's states filter and footer script (shop and admin) are skipped
  and one refresh (`mizzey_bosta_zoning_warm`) is queued, at most once in 15 minutes. While it is warm they run
  unchanged. A refresh that gets no list is logged.
- **FR-005** Without the plugin's classes or functions, or without Action Scheduler, nothing is taken over. A plugin
  callback that is no longer where it was hooked (an update moved it) is left alone and named in one warning, written
  at most once an hour (transient `mizzey_bosta_takeover_warned`).
- **FR-007** While the plugin's product auto sync is on, a product save queues `mizzey_bosta_product` (product id),
  once while one is pending (one already running may have read the stock before the save, so a save then queues one
  more, without Action Scheduler's unique flag); the job runs the plugin's update handler, which creates the product on Bosta or updates it.
- **FR-008** Queueing never fails the order or product save that asked for it: an error while queueing is logged.
  Every log line goes to the WooCommerce log, source `mizzey-bosta`.
- **FR-006** Inside the ranking, product sync and warm-up jobs, every request to a `bosta.co` host waits at most 15 s
  (`BostaQueue::TIMEOUT`); inside the order sync job, at most 45 s (`BostaQueue::SYNC_TIMEOUT`, since a try cut short
  while Bosta is still creating the delivery would be sent again by the retry), its district list fetch at 15 s. The
  cap is an `http_request_args` filter added when the job starts and removed in a `finally`, so a
  job that throws leaves no cap behind). Other hosts and the shopper's request keep their own timeouts. A call that
  times out is a retryable failure under FR-002. Ruled 21 December 2026. The store's address list refresh, queued or
  daily, caps its requests to the courier at 30 s (FR-009).
- **FR-009** On a read of the store's address list with nothing stored, when only the courier could answer (the
  plugin's copy is cold), `AddressDirectory` stores the bundled seed at once and queues one refresh
  (`mizzey_address_directory_refresh`, group `mizzey-address-list`, Action Scheduler's unique flag); read before
  Action Scheduler is ready, the queueing waits for `init`. A queued or daily refresh that does not update the list
  while the seed still stands queues one more try 15 minutes later (unique, same group), and that try queues none.
  While the refresh runs, every request to a `bosta.co` host waits at most 30 s (`AddressDirectory::REFRESH_TIMEOUT`,
  an `http_request_args` filter removed in a `finally`). A missing or failing queue is logged; every line goes to the
  WooCommerce log, source `mizzey-address-list`. Ruled 21 December 2026.

## Slices

### Slice 1: the courier's calls leave the request (built; t179 failed on 21 Dec 2026, fixed, not yet rerun)

Files: `mizzey-site/src/Shipping/BostaQueue.php`, `mizzey-site/mizzey-site.php` (require and register),
`mizzey-site/src/Address/AddressDirectory.php` and `mizzey-site/src/Address/BostaZoningSource.php` (FR-009),
`tools/tests/test_bosta_off_checkout.py` (41 tests: 31 for AC-1 to AC-3 and FR-001 to FR-008 through a PHP harness
with a fake plugin whose calls take 10 s, and 10 for AC-1 and FR-009 through a harness with the store's address list
and a fake courier that takes 3 s), `mizzey-site/tests/integration/t179-checkout-never-waits-bosta.php` (AC-1 to AC-3
on a site, with every request to Bosta held 10 s then failed, the product auto sync on, a product on the store's own
stock, mail held and the store's address list cold), `docs/release-pipeline.md` (the release step) and
`specs/050-egyptian-address/spec.md` (the first-read rule). t179 ran on a site on 21 December 2026 and failed on the
cold address list; the fixed scenario has not been rerun, so the criteria stay provisional.

Run: `python -m unittest tools.tests.test_bosta_off_checkout`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t179`.

## Open items

- The plugin's order hooks (`handle_new_order`, `handle_order_status_change`) set a 60 s lock
  (`bosta_sync_lock_<id>`) before they hand the order on, and drop silently any second event for that order while it
  is held. The first event has already queued the sync by then, so nothing is lost. A sync that stops (FR-002) deletes
  the lock, so an order moved back to processing inside that minute is queued again; a resend by staff inside the
  minute while the sync is still queued is dropped by the plugin, not by us.
- To test on the demo key: what a second POST `/deliveries/bulk` with the same `uniqueBusinessReference` (`WC_<id>`)
  returns (a duplicate delivery, a refusal, or the first one), which decides how safe a retry after a timeout is; and
  the plugin's second call whose result it swallows (`bosta-woocommerce.php:1525`).
- Action Scheduler runs on WP-Cron, which runs only when someone visits. Production needs a real cron: set
  `DISABLE_WP_CRON` and call `wp-cron.php` (or `wp action-scheduler run`) from a server timer every minute.
- Statuses shipped, out-for-delivery, cod-collected and completed stop a waiting try (logged), as they come after
  Bosta has the order. Completed was ruled 21 December 2026; the others follow the same reading.

## Known limits

- The order edit screen's area dropdown (`bosta-woocommerce.php:769`, `:778`) still asks Bosta while the copy is cold;
  it is staff-only and outside AC-3.
- A wrong API key's 4xx answer comes back as `API_REQUEST_FAILED`, so it is retried twice before the note.
- The plugin's payment method handler sends a PUT to Bosta at shutdown; it is not taken over.
- A job the server kills (out of time or memory) gets no retry and no note; Action Scheduler marks it failed in its
  own log.
- A replacement address source set through the `mizzey_address_directory_source` filter (anything but
  `BostaZoningSource`) is still fetched in the shopper's request when nothing is stored, and its requests are not
  capped. No such source is set today.

## Assumptions

- The PayTabs callback and return reach processing through `payment_complete()`, so they meet F-1's status-change
  hook; nothing else on that path calls Bosta.
