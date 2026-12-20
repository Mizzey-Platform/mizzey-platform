# Feature Specification: the ERP stock exchange, the store's side

**Feature Branch**: `079-erp-stock-exchange`

**Created**: 2026-12-20

**Status**: Draft

**Work type**: requirement

**Input**: the Agreement Record of 12 November 2026, items 2.1 and 2.2. Item 2.1 replaces the stock points of the
Services Agreement section 4.5: "The website keeps its own stock figures, and the two systems exchange every stock
change. If the connection drops, the website keeps selling and the waiting changes are sent once it is back. Each
night the two systems compare their figures." Item 2.2: the store may launch on its own stock, with the ERP switched
on later. The owner, 20 December 2026: build the store's side completely now, against a stand-in ERP, so that only the
ERP team's side is left; launch on the store's own stock with the switch as agreed.

This spec builds the store's side only. The ERP side, its interface and the acceptance criteria that need the ERP are
set in the ERP Integration Specification (PRE-09), which Mizzey approves separately (ERP-10). Every wire detail here is
therefore behind one adapter, so the ERP's real interface replaces the stand-in without touching the rest.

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
| ERP-01, ERP-02, ERP-05 | Their method is replaced by item 2.1 of the Agreement Record (the store keeps its own figures and exchanges every change) |
| ERP-09 | Item 2.2 is the written agreement it asks for: the store may run on its own stock until the ERP is switched on |
| specs/049 | The stock source switch and the feed route (`/mizzey/v1/stock`) stay; this spec adds the exchange beside them |
| EX-35 | Only stock is exchanged: an order reference, a SKU and a quantity, never order synchronisation |

## Open contract items

- PRE-09 sets the ERP's interface, authentication, how the ERP sends its changes (it calls the feed route, or the
  store reads them), and the Stage 4 acceptance criteria. Until then the adapter speaks the operations proposed in the
  ERP Technical Requirements (section 11: adjustments and the paged snapshot) to a stand-in.
- Which figure wins when the nightly comparison disagrees is the ERP Integration Specification's to set. Until it is,
  the store reports the difference and changes nothing by itself.

## Contractual acceptance criteria [checked]

The model each criterion follows is the Agreement Record of 12 November 2026, item 2.1 (AC-1 to AC-4) and item 2.2 (AC-5).


| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Every stock change the store makes (a sale, a restoration, a staff adjustment) is sent to the ERP once, by its own key | ERP-04, ERP-06, ERP-07 | pending PRE-09 |
| AC-2 | When the ERP cannot be reached the store keeps selling, and the waiting changes are sent in order once it is back | ERP-04, INT-16 | pending PRE-09 |
| AC-3 | Each night the store compares its figures with the ERP's and reports every difference to the stock role | ERP-07, ERP-08 | pending PRE-09 |
| AC-4 | A change the ERP sends is applied once and is never sent back to the ERP | ERP-04, INT-16 | pending PRE-09 |
| AC-5 | The exchange can be switched off and on by staff; switched off, the store runs on its own stock and nothing is sent | ERP-07 | pending PRE-09 |

## User Scenarios & Testing *(mandatory)*

### User Story 1: a sale reduces the ERP's stock (P1)

A shopper buys two units. The store reduces its own figure as it does today, and records one outgoing change (SKU,
minus two, the order reference, the reason "sale") with its own key. The sender passes it to the ERP adapter, which
calls the ERP once. A repeat send with the same key is harmless.

**Acceptance**: the stand-in ERP receives exactly one change per stock change; replaying the queue sends nothing new.

### User Story 2: the ERP is down (P1)

The ERP stops answering. Sales go on; each change waits in the queue with its attempt count. The sender retries with a
growing wait (1, 2, 4 ... up to 60 minutes). When the ERP answers again, the waiting changes go out oldest first. After
the queue has waited longer than the alert time (default 60 minutes), the stock role is told once, by email and on the
admin screen; and once more when it has drained.

**Acceptance**: with the stand-in refusing, a sale completes; the queue grows; the stand-in recovers; the changes
arrive in order, each once.

### User Story 3: the ERP sends a change (P1)

The ERP calls the existing feed route (specs/049, FR-005) with a SKU and a figure or a change, and its own key. The
store applies it once and marks it as coming from the ERP, so it is never queued back.

**Acceptance**: a feed call changes the figure and adds nothing to the outgoing queue; the same key again changes
nothing.

### User Story 4: the nightly comparison (P2)

At 03:00 Cairo time the store reads the ERP's figures (paged) through the adapter and compares them, SKU by SKU, with
its own, counting changes still in the queue. Each difference is listed on the admin screen and sent to the stock role
in one email: SKU, product, the store's figure, the ERP's figure. Nothing is changed. A SKU the ERP does not know, or
a product without a SKU, is listed apart (ERP-08).

**Acceptance**: the stand-in seeded with two differences produces a report of exactly those two, and changes nothing.

### User Story 5: the switch (P1)

Staff holding `manage_woocommerce` turn the exchange on or off on the stock settings screen, with the ERP's address and
key. Off (the launch state): nothing is queued or sent and the nightly comparison does not run. On: changes are queued
from that moment; earlier changes are not sent. A "Test the connection" button calls the adapter's health check and
says the answer in words.

**Acceptance**: off, a sale queues nothing; on, it queues one change; the test button reports the stand-in's answer.

### Edge cases

- A change for an item without a SKU is not queued; it is listed on the admin screen (ERP-08).
- The ERP answers that a SKU is unknown: the change is parked (not retried) and listed for staff.
- A change the ERP refuses for a reason it names (for example a negative result) is parked and listed with that reason.
- Two sales of the last unit at once: the store's own stock already refuses the second (specs/049 FR-002); only the
  first is queued.
- The key sent with each change is stable across retries, so the ERP applies it once even if the first answer was lost.

## Requirements

### Functional Requirements

- **FR-001**: Every change the store makes to its own stock MUST be recorded in an outgoing queue with: a key unique to
  the change, the SKU, the signed quantity, the reason (sale, restoration, adjustment, initial), the order reference
  when there is one, the user for an adjustment, the time and the attempt count (AC-1). Changes made by the feed route
  MUST NOT be queued (AC-4).
- **FR-002**: A sender running on WooCommerce's Action Scheduler MUST pass queued changes to the ERP adapter oldest
  first, in small batches, with the change's key as the idempotency key; on success mark them sent; on a refusal that
  names a reason park them; on no answer retry with a growing wait, capped at 60 minutes (AC-2, INT-16).
- **FR-003**: The ERP adapter MUST be one interface (`send`, `snapshot`, `health`) with one HTTP implementation built to
  the proposed operations (an adjustment write and the paged availability snapshot), configured by an address and a key
  kept out of the database's plain options (an encrypted option or a constant), and a stand-in for tests. Nothing else
  in the store may call the ERP directly (INT-16).
- **FR-004**: The nightly comparison MUST read the ERP's figures through the adapter, compare them with the store's own
  figures less the changes still queued, and report each difference without changing any figure (AC-3).
- **FR-005**: The stock settings screen MUST show the switch, the address, the key (written, never shown back), the
  test button, the queue (waiting, parked, sent today, last success, oldest waiting) with "Send now" and "Retry parked",
  and the last comparison's differences. Only `manage_woocommerce` may change them, with a nonce, and every change is
  logged (AC-5, ERP-07).
- **FR-006**: The alert MUST go to the stock role's addresses set by Mizzey (specs/037), never to the developer, once
  when the queue has waited past the alert time and once when it has drained.
- **FR-007**: The ERP's address and key MUST be sent only over HTTPS; requests carry a correlation id that is logged with
  the answer's status, never the key. A failure never shows a stock figure to a shopper.

### Key Entities

- **Outgoing change**: key, SKU, quantity, reason, order reference, user, created, attempts, next attempt, state
  (waiting, sent, parked), last answer.
- **Comparison run**: started, finished, SKUs read, differences (SKU, store figure, ERP figure, queued), not matched.

## Success Criteria

- **SC-001**: With the stand-in ERP, 1,000 changes, the ERP down for part of the run, arrive each exactly once, in order.
- **SC-002**: A sale never waits for the ERP: checkout timing is unchanged with the exchange on.

## Slices

| # | Slice | Proves | PBIs |
|---|---|---|---|
| 1 | The queue, the adapter with its stand-in, the sender with retries and parking, the switch | US1, US2, US5; FR-001 to FR-003, FR-007 | - |
| 2 | Feed changes never echoed; the settings screen with the queue and its buttons; the alert | US3; FR-005, FR-006 | - |
| 3 | The nightly comparison and its report | US4; FR-004 | - |

Each slice ships both languages for every staff word, and its tests run against the stand-in only, never a live ERP.

## Assumptions

- The ERP accepts an idempotency key on writes and offers a paged snapshot (ERP Technical Requirements, sections 9.2
  and 11); if its real interface differs, only the HTTP adapter changes.
- The launch state is off (Agreement Record 2.2).
