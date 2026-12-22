# Feature Specification: shipping through Bosta

**Feature Branch**: `041-bosta`

**Created**: 2026-11-02

**Status**: Draft

**Work type**: requirement

**Input**: Issue #291 ("Shipping through Bosta with an explicit status mapping, governorate rates and cash-on-delivery
reconciliation"). Its predecessor #248 (the order status model, specs/010) is merged; the shipment fields on the order
are specs/030. The owner's instruction of 2 November 2026 puts it in the work that needs no client input: it is built
against the official Bosta plugin's documented behaviour and a mock, and the account, the rate card and the status
legend are filled in when they arrive (D-10, M-10).

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| SHIP-01 | P1 | S1 | Shipping zones and rates manageable from admin |
| SHIP-03 | P1 | S1 | Shipment created and tracking number linked to the order |
| SHIP-04 | P1-L | S1 | Delivery estimate shown to the customer where available |
| SHIP-05 | P1 | S1 | Free-shipping promotion overrides the shipping rate |
| SHIP-08 | P1-L | S1 | Bosta via its official WooCommerce integration, wrapped in an abstraction layer |
| SHIP-09 | P1-L | S1 | Order pushed to Bosta with a tracking code returned automatically |
| SHIP-12 | P1-L | S1 | Pickup requests created and tracked |
| SHIP-13 | P1-L | S1 | Carrier status retrieved and reflected on the order |
| SHIP-14 | P1 | S1 | Explicit carrier-status-to-order-status mapping, documented and visible in admin |
| SHIP-15 | P1 | S1 | Rates configured as manual zones by governorate, matching your carrier rate card |
| SHIP-16 | P1-L | S1 | Cash-on-delivery reconciliation: collected versus remitted recorded per order |
| SHIP-17 | P1 | S1 | Returned-to-origin handled as a distinct state, never silently recorded as delivered |
| INT-02 | P1-L | S1 | Shipping carrier, Bosta |

SHIP-14, SHIP-16 and SHIP-17 are marked [key] in the register.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ORD-13, ORD-14 | P1 | The statuses the mapping moves an order to (specs/010) |
| PAY-09 | P1 | Cash on delivery, the payment the reconciliation follows |
| ADM-106 | P1 | The shipment fields on the order (specs/030), which the carrier's tracking fills |
| SHIP-02, SHIP-06, SHIP-07, SHIP-18 | P2 | Live rates, several carriers, scheduled delivery, carrier tickets: not built |
| SHIP-10, SHIP-11, ADM-155, ADM-156 | DEF | Bulk dispatch and bulk airway bills: not built, even where the plugin offers them |

## Open contract items

- **CR-03.** The Bosta account, its API key and the rate card by governorate. Until then the plugin is not connected
  and the zones carry example rates.
- **I-08.** Bosta's status code legend. **Settled on 20 December 2026 (D-47)** from Bosta's published state codes:
  the default legend below maps every ordinary code, so no order waits in review at launch for an ordinary status,
  and staff keep full control on the Carrier statuses screen.
- **OD-20.** The remittance cycle. Remittances are entered by staff on the order until it is decided whether they are
  imported from a statement.
- **OD-05.** Whether cash on delivery is switched on at launch (PAY-09 leaves the switch to the client).

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Staff manage shipping zones by governorate with their rates in admin, and a free-shipping promotion overrides the rate | SHIP-01, SHIP-05, SHIP-15 | provisional |
| AC-2 | A rate shows the customer its delivery estimate, in their language, where staff gave one | SHIP-04 | provisional |
| AC-3 | Orders are pushed to Bosta through its official plugin, behind a carrier layer; the tracking number returned is linked to the order and shown to the customer; pickups are requested and followed in the plugin | SHIP-03, SHIP-08, SHIP-09, SHIP-12, INT-02 | provisional |
| AC-4 | A carrier status is reflected on the order through a mapping table visible and editable in admin; a code with no mapping, or a move the status model refuses, never moves the order and marks it for review | SHIP-13, SHIP-14 | provisional |
| AC-5 | Returned to origin is its own state and is never recorded as delivered | SHIP-17 | provisional |
| AC-6 | For each cash order, the amount collected and the amount remitted are recorded apart, and staff can list the orders collected and not remitted | SHIP-16 | pending OD-20 |

## Status legend (I-08, D-47)

Source: Bosta's developer documentation, "Get Shipment Status via Webhook" (docs.bosta.co), recorded in
[research-states.md](research-states.md). The table below matches `CarrierStatus::DEFAULT_MAP` code for code (checked
against docs.bosta.co on 20 December 2026). Used while staff have saved no table (the option
`mizzey_carrier_status_map` is absent) and shown on the Carrier statuses screen as the starting values. Once staff save
the screen, their table wins entirely: a row they leave blank needs review. Every other rule stands: a code is applied
once, never moves an order back, is never taken as delivered without a mapping, and delivered on a cash order is COD
Collected.

| Bosta code | Bosta's name | Default |
|---|---|---|
| 10, 11, 20, 40, 60 | Pickup requested, Waiting for route, Route assigned, Picking up, Returned to stock | Informational: no change |
| 21, 22, 23, 24, 25, 30 | Picked up from business, Picking up from consignee, Picked up from consignee, Received at warehouse, Fulfilled, In transit between hubs | In transit (Shipped) |
| 41 | Picked up | Out for delivery |
| 45 | Delivered | Delivered (cash: COD Collected) |
| 46 | Returned to business | No default: needs review. Bosta lists it for Exchange, Customer return pickup and RTO, never for Send (a failed Send comes back as RTO) |
| 47, 48, 49, 100, 101, 102, 103, 104, 105 | Exception, Terminated, Canceled, Lost, Damaged, Investigation, Awaiting your action, Archived, On hold | No default: needs review, so staff look at each |

Bosta's official plugin stores the state code and its description from the webhook (`bosta_state_code`,
`bosta_status`) but not the delivery `type`, and 46 does not tell a failed delivery from an expected return, so 46
always needs review. A review one code set stays until staff clear it: a later code does not clear it, even one that moves the order.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - A delivered cash order (Priority: High)

1. **Given** a cash order shipped through Bosta, **When** Bosta reports it delivered, **Then** the order is COD
   Collected with the amount and time kept; **When** staff record Bosta's remittance, **Then** the order is Delivered
   and the remittance is on the order.

### User Story 2 - A parcel that comes back (Priority: High)

1. **Given** a shipped order, **When** Bosta reports a code mapped to returned to origin, **Then** the order is
   Delivery Failed / Returned to Origin, never Delivered.

### User Story 3 - A code nobody mapped (Priority: High)

1. **Given** a code with no mapping, **When** Bosta sends it, **Then** the order stays where it is, is marked for
   review with the reason, and the code appears in the mapping table for staff to map.

### Edge Cases

- The same code sent twice: applied once.
- A move the status model refuses (for example delivered while still Processing): review, no move.
- A tracking number typed by staff: kept; the carrier's fills the shipment only when staff gave none.
- A remittance on a card order: not offered.
- A cash collection is dated by Bosta's own delivery time, as its plugin stores it, not by when the store read the code, so a code mapped later dates each order correctly (ADR-0002 item 3); both of the plugin's forms are read (its status refresh's, and its webhook's, which has no year).
- A remittance recorded from the order screen hands WooCommerce's own save the Delivered status, so the timeline records no refused change.
- The delivery estimate's language is part of the shipping package, so WooCommerce's cached rates are kept per language.
- A carrier status the store could not apply is logged (source `mizzey-shipping`, warning) as well as put in review.
- No table saved: the default legend applies (AC-4, AC-5); an exception (47) or a cancellation, loss or hold needs
  review; so does 46 (returned to business).
- Staff save the table: it wins entirely, so a code they leave blank needs review even where the default maps it.

## Native coverage

| Need | Native mechanism | Verdict |
|---|---|---|
| Zones by governorate, rates, free shipping by coupon | WooCommerce shipping zones (Egypt's governorates are its states), flat rate, free shipping | Native, verified |
| Push to Bosta, tracking number, pickups, webhook | The official Bosta plugin (D-24) | Native to the plugin; its own status mapping is switched off in the plugin |
| The status mapping, review, returned to origin | None (the plugin's own mapping takes code 46 as completed) | Gap: `CarrierStatus` |
| Collected versus remitted | None | Gap: `CodReconciliation` |
| Delivery estimate per rate and language | None | Gap: `DeliveryEstimate` |
| Carrier layer | None | Gap: `Carrier`, `BostaCarrier` |

## Requirements

### Functional Requirements

- **FR-001**: The carrier MUST be reached through a carrier interface; Bosta is its one implementation, reading what
  the official plugin writes on the order (AC-3).
- **FR-002**: The carrier's tracking number MUST fill the order's shipment when staff gave none, so the customer's
  order view and the Shipped email show it (AC-3).
- **FR-003**: Each new carrier code on an order MUST be applied once, through the mapping table (WooCommerce, Settings,
  Shipping, Carrier statuses), to one of: in transit, out for delivery, delivered, returned, informational (AC-4).
- **FR-004**: A code with no mapping, or a move the status model refuses, MUST leave the order where it is, mark it
  for review with the reason, and list the code in the table (AC-4).
- **FR-005**: Returned MUST move the order to Delivery Failed / Returned to Origin (AC-5).
- **FR-006**: Delivered on a cash order MUST move it to COD Collected and keep the amount and time once; staff MUST
  record the remittance's amount, date and reference, which moves the order to Delivered (AC-6).
- **FR-007**: The orders list MUST offer the cash orders collected and not remitted (AC-6).
- **FR-008**: Each rate MAY carry an English and an Arabic estimate; the customer sees the one of their language (AC-2).
- **FR-009**: The table and the remittance MUST need `manage_woocommerce` or `edit_shop_orders` and a nonce.
- **FR-010**: An order whose carrier status is in review MUST NOT reach Delivered or COD Collected by any route
  (carrier, staff, list, bulk, REST) until staff mark the status reviewed on the order (AC-4, AC-5).
- **FR-011**: A code that ranks behind what the order already reached (in transit, out for delivery, then delivered
  or returned) MUST NOT move it back (AC-4).
- **FR-012**: A remittance MUST be refused before the carrier reported the cash collected, while the status is in
  review, and with an amount that is not plain digits or a date that does not exist; staff moving a cash order to
  COD Collected MUST record what was collected and when (AC-6).
- **FR-013**: Saving the table MUST re-check every order in review, not a first page of them (AC-4).
- **FR-014**: While staff have saved no table, the default legend (I-08, D-47) MUST map Bosta's codes as listed in
  Status legend, show them on the screen as the starting values, and leave 46 to staff;
  once staff save the table, it MUST win entirely (AC-4, AC-5).

## Optional safeguards (not owed)

- None.

## Future or Option C items (not built)

- Live carrier rates, other carriers, scheduled delivery, carrier tickets (P2); bulk dispatch and bulk airway bills
  (DEF); importing remittance statements (OD-20).

## Success Criteria

- **SC-001**: On staging, with the Bosta plugin and a mock webhook, a mapped delivered code moves a cash order to COD
  Collected, a returned code to Returned to Origin, an unmapped code to review, and a recorded remittance to Delivered.

## Delivery stage

Contractual stage: S1. Engineering timing: November 2026 (D-22, D-27).

## Assumptions

- The Bosta plugin's webhook writes `bosta_state_code` and `bosta_status` on the order and saves it; its own mapping
  (which takes code 46 as completed) is commented out in the version installed (P-012).
- The default legend (D-47) follows Bosta's published codes; the official names were read through a summary of the
  page, so staff should compare the screen with Bosta's legend when the account is live. Codes with no default stay
  in review, the safe default ADR-0002 asks for.
- Known limit: on a returning (RTO) parcel, Bosta sends 41 for the leg heading back, so an order still at Shipped can
  show Out for delivery before 46 puts it in review.
- Known limit: 45 is taken as delivered because the plugin keeps neither `isConfirmedDelivery` nor `cod`. A cash order
  stays at COD Collected until staff record the remittance; on a card order Delivered is the end.
