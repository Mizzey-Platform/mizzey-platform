# Feature Specification: the ERP stock exchange, the store's side

**Feature Branch**: `079-erp-stock-exchange`

**Created**: 2026-12-20

**Status**: Draft (slice 1 built; slice 2 built, not merged; slice 3 built, not merged)

**Work type**: requirement

**Input**: the Agreement Record of 12 November 2026 (signed 25 November), items 2.1 and 2.2, and the owner's ruling of
20 December 2026 (D-44). Item 2.1 replaces the stock points of the Services Agreement section 4.5: "The website keeps
its own stock figures, and the two systems exchange every stock change. If the connection drops, the website keeps
selling and the waiting changes are sent once it is back. Each night the two systems compare their figures." Item 2.2:
the store may launch on its own stock, with the ERP switched on later.

This spec builds the store's side only. The ERP's interface, how the ERP sends its changes, the switch-over day and the
Stage 4 acceptance criteria are set in the ERP Integration Specification (PRE-09), which Mizzey approves separately
(ERP-10). Every wire detail here is behind one adapter, so the ERP's real interface replaces the stand-in without
touching the rest.

**Timing (M-6)**: built ahead of PRE-09, at the developer's risk, on the owner's ruling of 20 December 2026 (D-44). It
is not presented as the Stage 4 ERP work, not switched on, and not offered for acceptance until PRE-09 is approved and
its criteria replace the pending ones below. The contractual stage of every row is unchanged.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ERP-04 | P1 | S1 | A sale on the website reduces the corresponding stock in your ERP |
| ERP-06 | P1-E | S1 | Stock is restored in your ERP when a payment fails or an order is cancelled |
| ERP-07 | P1-E | S1 | How stock appears in, and is changed through, the store admin (Part One 1.7) |
| ERP-08 | P1-E | S1 | How products and variants are matched to your ERP, in both languages |
| ERP-10 | P1 | S1 | The integration is specified in the ERP Integration Specification (PRE-09) ... against a test environment |
| INT-16 | P1 | S1 | Every integration behind an adapter with retries, logging and webhook handling |

## Context rows (no obligation here)

| ID | Why it matters here |
|---|---|
| ERP-01, ERP-02, ERP-05 | Their method is replaced by Agreement Record item 2.1 (D-44): the store keeps its own figures and exchanges every change, and keeps selling when the ERP is down |
| ERP-09 | Agreement Record item 2.2 is the separate written agreement it asks for (D-44) |
| specs/049 | Unchanged. The exchange covers items on the store's own stock only. An item routed to the ERP source keeps 049's rules: never queued here, and an ERP that does not answer is an outage (049 S-5, FR-006; OD-41) |
| Agreement 3.1, 3.2 | Products from the ERP and order data for the ERP are separate items, after launch, once the ERP team confirms the message format. Not in this spec |

## Open contract items

- PRE-09: the ERP's interface and authentication; whether the ERP calls the store's feed route or the store reads its
  changes; the switch-over day and its starting alignment; which figure wins when the nightly comparison disagrees;
  the Stage 4 criteria. Until then the adapter speaks the operations proposed in the ERP Technical Requirements
  (section 11) to a stand-in, and the comparison only reports.
- PRE-09 (the ERP's address): the adapter sends through WordPress's safe request, which refuses a private or local
  address and any port other than 80, 443 and 8080. An ERP reached on a private network or another port needs that
  settled in PRE-09 before the exchange can reach it.
- PRE-09 (the "set"'s as-of marker): a set must say which of the store's changes the ERP had already counted, by the
  last Idempotency-Key it applied or a time, so the store subtracts only the changes after it. Without it the timing
  gap in slice 2's feed figure stays (see "Details settled in slice 2").

## Contractual acceptance criteria [checked]

The model each criterion follows is the Agreement Record of 12 November 2026: item 2.1 (AC-1 to AC-4) and item 2.2
(AC-5). Each stays pending until PRE-09 is approved.

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Every stock change the store makes to an item on its own stock (a sale, a restoration, a staff adjustment) is sent to the ERP once, by its own key | ERP-04, ERP-06, ERP-07 | pending PRE-09 |
| AC-2 | When the ERP cannot be reached the store keeps selling items on its own stock, and the waiting changes are sent once it is back | ERP-04, INT-16 | pending PRE-09 |
| AC-3 | Each night the store compares its figures with the ERP's and reports every difference | ERP-07, ERP-08 | pending PRE-09 |
| AC-4 | A change the ERP sends is applied once and is never sent back to the ERP | ERP-07, INT-16 | pending PRE-09 |
| AC-5 | The exchange can be switched off and on by staff; switched off, nothing is sent | ERP-07 | pending PRE-09 |

## Developer safeguards (approved by the owner, D-44; not presented as contracted deliverables)

| # | Safeguard |
|---|---|
| S-1 | The connection test button, the queue figures and the "Send now" and "Retry parked" buttons on the settings screen |
| S-2 | The alert email when the queue has waited past the alert time, and when it drains |
| S-3 | The ERP key held in a constant or encrypted at rest, never shown back |

## Native coverage

| Need | Native | Verdict |
|---|---|---|
| A background sender with retries | WooCommerce's Action Scheduler | Used |
| A stock change ledger with an operation key | specs/049 `StoreStockSource` ledger | Used: the queue row is written with the ledger row |
| Sending stock changes to another system | Nothing in WooCommerce or WPML | Our own code (M-4) |
| Encrypting a secret at rest | PHP sodium (in core PHP) | Used through one small helper |

## User Scenarios & Testing *(mandatory)*

### User Story 1: a sale reduces the ERP's stock (P1)

A shopper buys two units of an item on the store's own stock. The store reduces its figure as it does today
(specs/049 FR-002), and in the same transaction records one outgoing change with the ledger's operation key: the SKU,
minus two, the order reference, the reason "sale". The sender passes it to the adapter, which calls the ERP once. A
repeat send with the same key is harmless.

**Acceptance**: the stand-in ERP receives exactly one change per ledger row; replaying the queue sends nothing new; an
item routed to the ERP source queues nothing.

### User Story 2: the ERP is down (P1)

The ERP stops answering. Sales go on; each change waits in the queue. The sender, one at a time under a lock, retries
the queue with a growing wait (1, 2, 4 ... up to 60 minutes). When the ERP answers again, the waiting changes go out
oldest first. After the oldest change has waited longer than the alert time (default 60 minutes), the alert is sent
once, and once more when the queue has drained.

**Acceptance**: with the stand-in refusing, a sale completes; the queue grows; the stand-in recovers; every change
arrives once.

### User Story 3: the ERP sends a change (P1)

The ERP calls the existing feed route (specs/049 FR-005) with a SKU, a change or a figure, and its own key. The store
applies it once and marks it as coming from the ERP, so it is never queued back. A figure ("set") is applied as the
ERP's figure less the store's changes for that SKU still waiting in the queue, so a sale the ERP has not yet seen is
not lost.

**Acceptance**: a feed call changes the figure and adds nothing to the queue; the same key again changes nothing; a
set of 10 with two unsent sales of one leaves the store at 8.

### User Story 4: the nightly comparison (P2)

At 03:00 Cairo time (scheduled in the store's timezone) the store reads the ERP's figures page by page through the
adapter (a run that fails or is interrupted starts again from the first page the next night, never resumed
mid-way), and compares them SKU by SKU with its own figures less the changes
still waiting. Each difference is listed on the settings screen and sent in one email: SKU, product, the store's
figure, the ERP's figure. Nothing is changed. A SKU the ERP does not know, or an item without a SKU, is listed apart
(ERP-08).

**Acceptance**: the stand-in seeded with two differences produces a report of exactly those two and changes nothing.

### User Story 5: the switch (P1)

Staff holding `manage_woocommerce` turn the exchange on or off on the stock settings screen (WooCommerce, Settings,
Products, Stock source: the screen of specs/049), with the ERP's address and key. Off is the launch state: nothing is
queued or sent and the comparison does not run. On: changes are queued from that moment. A restoration is queued only
for a sale whose change was queued, so an order placed before the switch and cancelled after it sends nothing.

**Acceptance**: off, a sale queues nothing; on, it queues one change; a pre-switch order cancelled after the switch
queues nothing; the test button reports the stand-in's answer.

### Edge cases

- An item without a SKU is not queued; it is listed on the settings screen (ERP-08).
- A variation whose stock is held on its parent product sends the parent's SKU; a variation with its own stock sends
  its own.
- One change sends one row, whatever the number of WPML language copies of the product (the ledger is per stock
  record, specs/049 FR-002).
- The ERP refuses a change for a business reason it names (an unknown SKU, an invalid quantity): that change is parked
  and listed, and the queue goes on. "Retry parked" puts it back with its original key.
- The ERP refuses the key (401, 403) or does not answer: the whole queue pauses and backs off; nothing is parked.
- Refunds do not restock in the store (specs/049, `LocalStockWriters`); a returned parcel comes back through the ERP's
  own feed (ERP-06). The courier writes no stock (`StockWriteGuard`).

## Requirements

### Functional Requirements

- **FR-001**: When the exchange is on, every change to an item on the store's own stock MUST be recorded in the
  outgoing queue in the same transaction as its ledger row, with the ledger's operation key, the SKU (see Edge cases),
  the signed quantity, the reason (sale, restoration, adjustment), the order reference read through the order API
  (HPOS) and the staff user for an adjustment (AC-1). Changes made by the feed route MUST NOT be queued (AC-4).
- **FR-002**: One sender at a time (a lock), run by Action Scheduler, MUST pass queued changes to the adapter oldest
  first in small batches, each with its own key as the idempotency key. A success marks it sent; a business refusal
  parks it; an authentication refusal or no answer pauses the queue with a growing wait capped at 60 minutes (AC-2,
  INT-16). The ERP's figure is a sum of changes, so a parked change retried later still lands correctly.
- **FR-003**: The adapter MUST be one interface (`send`, `snapshot`, `health`) with one HTTP implementation built to the
  proposed operations (a sale as a commitment, a restoration, a staff change as an adjustment, the paged snapshot, the
  health check; ERP Technical Requirements section 11) and a stand-in for tests. Nothing else in the store calls the
  ERP. Requests use `wp_safe_remote_request` over HTTPS only, carry a correlation id, and log the status, never the key
  (INT-16).
- **FR-004**: A feed "set" MUST be applied as the ERP's figure less the store's changes for that SKU still waiting
  (AC-4).
- **FR-005**: The nightly comparison MUST report each difference without changing any figure (AC-3).
- **FR-006**: The settings screen MUST show the switch, the address, the key (written, never shown back), the test
  button, the queue (waiting, parked, sent today, last success, oldest waiting) with "Send now" and "Retry parked", the
  alert addresses and the last comparison. Only `manage_woocommerce` may change them, with a nonce; every change is
  logged (AC-5, S-1). Admin words are English only (M-9).
- **FR-007**: The alert MUST go to the addresses set on the screen, defaulting to WooCommerce's stock notification
  recipient, never to the developer (S-2).
- **FR-008**: The key MUST be read from the constant `MIZZEY_ERP_KEY` when it is defined, otherwise stored encrypted with
  sodium under a key derived from the site's salts, and never printed (S-3).

### Key Entities

- **Outgoing change**: key, SKU, quantity, reason, order reference, user, created, attempts, state (waiting, sent,
  parked), last answer.
- **Comparison run**: started, finished, pages and SKUs read, items compared, items changed during the run, every
  difference (SKU, product, store figure, ERP figure, waiting), not matched; or failed with its answer and whether the
  recipients were told. A failed run is not resumed: the next night starts from the first page.

## Success Criteria

- **SC-001**: With the stand-in ERP, 1,000 changes, the ERP down for part of the run, each arrive exactly once.
- **SC-002**: A sale never waits for the ERP: checkout timing is unchanged with the exchange on.

## Slices

| # | Slice | Proves | PBIs |
|---|---|---|---|
| 1 | The queue written with the ledger, the adapter with its stand-in, the sender with its lock, backoff and parking, the switch, the key | US1, US2, US5; FR-001 to FR-003, FR-008 | #299, #300 |
| 2 | Feed changes never echoed and "set" less waiting changes; the settings screen with the queue and its buttons; the alert | US3; FR-004, FR-006, FR-007 | #315, #316 |
| 3 | The nightly comparison and its report | US4; FR-005 | #315 |

Slice 1 is built (branch `079-erp-s1`): unit tests `tools/tests/test_erp_exchange.py`, integration scenario
`t168-erp-exchange`. Slice 2 is built (branch `079-erp-s2`, stacked on slice 1): the same unit tests, integration
scenario `t169-erp-settings`. Slice 3 is built (branch `079-erp-s3`, stacked on slice 2): the same unit tests,
integration scenario `t170-erp-comparison`.

### Details settled in slice 1

- **What is queued.** A sale (an order change taking stock; a checkout line made larger only when that line's own
  sale was queued), a restoration (an order change giving back stock under a
  checkout line's key, `order-<order>-item-<line>-g<n>-<step>`), and a staff change (sent as an adjustment by the
  change the ledger recorded, so a staff "set" sends its difference, with the staff user and reason). Not queued: a
  change of zero, the starting figure written when an item is switched to its own stock (`switch-` keys; aligning the
  two figures is PRE-09's switch-over), a return under any other key, the feed, an item routed to the ERP, and an
  item without a SKU (logged under the `mizzey-erp` source; listed on the screen in slice 2).
- **A restoration** is queued only when its sale's row exists in the queue (US5), even when the item has been
  routed to the ERP source since: it goes where its sale went. The sender holds it back, parked
  with the answer "HELD", while that sale is parked; "Retry parked" puts both back and the sale goes first. Its ERP
  reason comes from the order's status: failed is `PAYMENT_FAILED`, pending or draft is `PAYMENT_ABANDONED`, any other
  is `CANCELLED`.
- **The queue row** is written inside the ledger's transaction after the ledger row; a row that cannot be written
  fails the stock change (fail closed), and a failed change withdraws its row as it withdraws its ledger row. The queue
  table sits on the ledger's table engine. With the exchange on and the table not installed (or its recorded version
  out of date), own stock takes no change, and a lookup of the queue that fails fails the change too. Only rows whose
  ledger change is done are sent.
- **The sender** runs as the Action Scheduler action `mizzey_erp_send` (group `mizzey-erp`) under the database lock
  `mz_<prefix>erp_sender`, ten changes a run, oldest first. A committed change asks for a run once the request ends
  (a `shutdown` hook added once a request, outside the stock lock), scheduled when none is pending. Every run, on
  its way out, schedules the next while done changes wait: at once after a full batch, at the end of the wait when
  paused, in 60 seconds when it found the lock taken or died on an error. A safety action, `mizzey_erp_watch`, runs
  every five minutes while the switch is on (it is added and removed with the switch) and schedules a run when
  changes wait and none is pending, so a chain that stops is picked up again. The wait is 1, 2, 4 ... minutes,
  capped at 60, for the whole queue.
- **The adapter's answers.** A 2xx with a JSON object is a success; a send counts as sent only when that object
  names the ERP's id for it (`commitmentId`, `restorationId` or `adjustmentId`, a non-empty string or number). A
  2xx with an empty body, HTML, a list or no id pauses the queue as `BAD_ANSWER`. 401 and 403 pause the queue (key
  refused); 408, 429, 5xx, a redirect, no answer, an address that is not HTTPS or not set, or an answer marked
  retryable pause it; any other 4xx parks the change. The ERP's code is kept to letters, digits, `_`, `.` and `-`
  (64 characters) and its message to plain text of 200 characters before it is stored or logged. Requests carry
  `Idempotency-Key` (the operation key) and `X-Correlation-Id`, time out within 10 seconds, follow no redirect and
  read at most 1 MB of answer. The `mizzey_erp_adapter` filter replaces the adapter (the stand-in, in tests).
- **The switch and the settings.** Options `mizzey_erp_exchange` (`yes` is on; anything else, including unset, is
  off), `mizzey_erp_url`, `mizzey_erp_key` (encrypted, not autoloaded) and `mizzey_erp_queue_state`. The screen that
  sets them is slice 2.
- **The key** is sealed with sodium secretbox under a key derived (BLAKE2b) from the `AUTH_KEY`, `AUTH_SALT`,
  `SECURE_AUTH_KEY` and `SECURE_AUTH_SALT` constants in `wp-config.php`, with a fresh nonce each time. WordPress's
  own salts fall back to values kept in the database when those constants are missing, so the key does not use
  them: with any constant missing, empty or left as the sample phrase the key is not stored and reads as not set.
  Salts that change make the stored key unreadable: it reads as not set and must be written again. A key that cannot
  be read (including a sodium failure) reads as not set and is logged; it never stops the sender. Without PHP's
  sodium extension WordPress's sodium_compat does the sealing, and the copies are not wiped from memory (it cannot).

### Details settled in slice 2

- **The feed figure (FR-004).** A "set" from the feed is applied as the ERP's figure plus the store's changes for that
  item not yet sent (a sale of one is -1, so a set of 10 with two such sales leaves 8). Changes still waiting and
  parked changes count; sent ones do not, and neither do rows whose ledger change never happened. The figure never
  goes below 0. It is read and written under the item's stock lock, so no sale slips between. A queue that cannot be
  read answers the entry `refused`; with the queue table not installed the set is applied as given. A `change` from
  the feed is applied as it was. Changes made by the feed are never queued (slice 1). A timing gap remains: it runs
  from the moment the ERP reads the figure it sends to the moment the store applies the set. A sale sent and marked
  sent inside that gap is lost (the ERP's figure did not count it, and the store no longer subtracts it); a change
  the ERP counted that is still waiting here is subtracted twice. The nightly comparison (slice 3) reports either,
  and PRE-09's as-of marker (Open contract items) closes the gap. A discarded change no longer counts.
- **The screen (FR-006)** is a group of its own, "ERP stock exchange", on WooCommerce > Settings > Products >
  Inventory, under 049's "Stock source" group: the switch, the address (HTTPS only, no user name or password in it;
  anything else is refused with a message and the old address kept; empty clears it and keeps the key), the key,
  the alert addresses
  and the queue. The key field is always empty: a key typed in is stored encrypted (WooCommerce saves nothing
  itself), a blank field keeps the stored key, and the field says whether a key is saved or set in `wp-config.php`
  (then it is disabled). **The address and the key go together**, so the key is never sent to a server staff
  chose without it: when a key is stored and the address moves to another server (another host or port, including
  from no address), the save must carry the key typed again. Then the stored key is deleted, the typed one stored and
  the move logged; without it the move is refused with a message and the old address kept. When the key comes from
  the `MIZZEY_ERP_KEY` constant the address field is disabled, and the address comes from a `MIZZEY_ERP_URL` constant
  in `wp-config.php` when defined (else the saved address stays as it is). The queue shows the switch's state (with the pause and its failed tries), the five-minute
  safety check and its next run, waiting, parked, sent today (since midnight in the store's time zone), the last
  success and the oldest waiting change, the parked rows (SKU, change, reason, order, the ERP's answer, tries,
  when), and up to 50 items that keep their own stock but have no SKU (language copies listed once, as their
  source-language record, read from the source-language records so copies never fill the 50; only items whose
  source is the store's own stock). Every change of the switch, the address (without its query string), the key and
  the alert addresses is logged with the user. Switched off, the exchange counts no unsent changes against a set.
- **The actions** are links to `admin-post.php?action=mizzey_erp&do=test|send|retry|discard` with a nonce per
  action (per row for Discard), and need `manage_woocommerce` (else 403; a link without its nonce is refused); the
  result comes back as a notice. Test connection calls `health()`. Send now lifts the
  pause (the count of failed tries stays, so the next failure waits as long as it would have) and asks for a run at
  once; it needs the exchange on. Retry parked puts every parked change back in the queue and asks for a run; a
  queue that cannot be written is reported as a failure. **Discard** (one per parked row, "Discard (never sent)")
  settles a change the ERP refused, so staff need no developer after handover: the row is marked discarded, is never
  sent and no longer counts against a set; restorations of that sale still queued are discarded with it, and one
  queued later is held (parked) for staff to discard too. It is logged with the user and the row's key; a row that
  is no longer parked is left alone with a message.
- **The alert (FR-007)** goes to the addresses on the screen (commas, semicolons or spaces between them; invalid ones
  are dropped with a message), else to WooCommerce's stock notification recipient, else the site's admin address
  (also when the stock recipient is empty).
  It is checked by the five-minute safety action. Two incidents: a change waiting longer than an hour (which is
  what a paused queue leads to), and changes parked. Each sends one email when it opens, however many rows it
  holds; both opening together send one email. The waiting incident sends one more when changes flow again: the
  queue has drained, or it is not paused and its oldest waiting change is younger than the five-minute check (the
  note then says how many are still on their way); the
  parked incident closes silently once nothing is parked. An email that cannot be sent is tried again at the next
  check. The last comparison on the screen comes with slice 3.

### Details settled in slice 3

- **When (FR-005).** One Action Scheduler action (`mizzey_erp_compare`, group `mizzey-erp`) at the next 03:00 in the
  site's time zone (Cairo), scheduled one night at a time so summer time never moves it. It is scheduled when the
  switch goes on, removed when it goes off, scheduled again after every run (even one that dies), and the
  five-minute safety action puts it back if it was lost. With the switch off the action does nothing. One comparison
  runs at a time, under a database lock; a second one asked meanwhile does nothing.
- **What is compared.** The store's records are read first; then the ERP's figures through the adapter's
  `snapshot()`, 200 a page, following the cursor, keeping figures only for SKUs the store has (the ERP's other SKUs
  are counted, the first 500 kept), so memory follows the store's catalogue. Each record is compared once (deduped by
  id). Every source-language product or variation that keeps its own stock, has a SKU and takes its stock from the
  store is compared: the ERP's figure must equal the store's figure less its changes still waiting or parked (the
  changes a feed set counts, FR-004). An ERP item without a figure, or a SKU the ERP lists twice, counts as a difference. SKUs match exactly. An item
  whose stock moved after the run started (a ledger change, or a change delivered to the ERP, since the start) is not
  compared that run: it is counted as "changed during the comparison", so a sale at 03:00 is never a false
  difference. A language copy is compared once, as its source record; a variation whose stock is on its parent is
  compared on the parent (its own SKU is known, not reported).
  Records whose stock comes from the ERP, or that do not keep stock, are not compared, but their SKUs are not
  reported as unknown to the store. Items without a SKU stay in the slice 2 list on the same screen.
- **Report only (AC-3).** The run writes nothing but its result (option `mizzey_erp_comparison`, not autoloaded):
  when it ran, pages and SKUs read, items compared and changed meanwhile, every difference (SKU, item, product name,
  store figure, ERP figure, waiting changes; bounded by the store's catalogue), the store SKUs the ERP does not know
  and the ERP SKUs the store does not have, each of those two lists kept to 500 with its full count. It never changes a figure, the queue or the ERP.
- **Failure.** A page that fails or times out, a cursor that repeats or never ends (2,000 pages), a run past its
  time (240 seconds at night, 25 for Compare now; filter `mizzey_erp_comparison_seconds`), or a store or queue that
  cannot be read fails the whole run: no half report. The result says failed with the answer, the next night starts
  again from the first page (the snapshot is not resumed mid-way: a night's run must read one consistent list), and
  the recipients hear once per run of failures. The result records whether they were told: an alert that could not
  be sent is sent the next failed night. A Compare now that fails answers on the screen and emails nobody; one that
  runs out of time says the catalogue is too large to compare there and the nightly run reads it all.
- **The screen.** "Last comparison" on the ERP group shows when it ran, the counts, every difference (the first 50
  in a table, the rest in a second table behind "N more differences"), each with its product name linked to its edit
  screen (a variation's parent), the SKUs only one side knows (50 each, with the rest counted), the next run, and
  **Compare now** (`do=compare`, its own nonce, `manage_woocommerce`, the exchange on), which runs it at once and
  answers with the counts. Everything shown is escaped.
- **The email.** One per run, to the alert recipients (FR-007), only when figures differ: the count, the first 20
  differences, each as SKU (product), the counts of SKUs only one side knows, and the screen's address. SKUs only one side knows never send
  an email on their own.

Tests run against the stand-in only, never a live ERP.

## Assumptions

- The ERP accepts an idempotency key on writes and offers a paged snapshot (ERP Technical Requirements, sections 9.2
  and 11); if its real interface differs, only the HTTP adapter changes.
- The launch state is: exchange off, store default source = the store's own stock (Agreement Record 2.2).
