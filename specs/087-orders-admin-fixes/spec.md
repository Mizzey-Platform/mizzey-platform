# Feature Specification: orders admin, eight faults staff would meet

**Feature Branch**: `087-orders-admin-fixes`

**Created**: 2026-12-24

**Status**: Draft

**Work type**: requirement

**PBI**: the rows stay where they are owned: #248 (ADM-87, ORD-13, ORD-14), #280 (ADM-89, ADM-90), #291 (SHIP-14,
SHIP-16), #278 (ADM-159) and #324 (HND-03). This spec repairs how accepted controls behave and what they say. It
moves no row and adds no status, move, role or permission.

**Input**: a list of eight faults on the order screens, found on 22 December 2026 while the staff guide was written.
After handover the store's staff run orders with no developer, so a screen must never drop what staff typed without
saying so, never send them to a file they cannot open, and never offer a step that does not fit the order. Each fault
was checked against the code on 24 December 2026 by reading only; nothing was run on a site.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| SHIP-16 | P1-L | S1 | Cash-on-delivery reconciliation: collected versus remitted recorded per order |
| SHIP-14 | P1 | S1 | Explicit carrier-status-to-order-status mapping, documented and visible in admin |
| ADM-89 | P1-L | S1 | Create and attach shipment and tracking |
| ADM-87 | P1 | S1 | Update status with validation |
| ADM-90 | P1 | S1 | Cancel order |
| ADM-91 | P1 | S1 | Full or partial refund, subject to permissions |
| ORD-08 | P1 | S1 | Cancelled with recorded reason |
| ORD-13 | P1 | S1 | Delivery Failed / Returned to Origin: Parcel not delivered and returned: a distinct state, never recorded as Delivered |
| ORD-14 | P1-L | S1 | COD Collected, Awaiting Remittance: Courier holds the cash; funds not yet received |
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |
| HND-03 | DLV | S1 | Documentation: setup, deployment, environment variables, integrations, and an Arabic administrator guide covering the English interface |

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ORD-12 | P1-L | "Refunded ... Financial compensation state": an order on which no money was taken has nothing to compensate |
| ERP-06 | P1-E | "parcels returned after dispatch are received in your ERP": the store does not put a returned parcel back in stock by a status change |
| BR-007 | P1 | "A cancelled or failed order releases its stock": read with ERP-06 as a failed payment, which specs/016 and specs/019 already build. Delivery Failed is not that case |
| ADM-124 | P1 | A refund is recorded from the standard order screen. That panel is not changed |
| SHIP-08, SHIP-12, SHIP-13 | P1-L | The courier plugin stays on and unedited; its pickup, send and refresh controls keep working |
| ADM-154 | P1-L | The list's bulk actions, the courier's "Send To Bosta" among them, are not changed |
| PAY-13 | P1 | The register names Paymob. The switch to PayTabs and its open written line are recorded in specs/073 |
| ROLE-07, ROLE-08 | P1 | Shop manager (Admin) and Administrator (Owner) are the staff who see these screens |

## Open contract items

- None opened by this spec. No open contradiction in `docs/scope/open-items.json` touches a traced row.
- PRE-09 (the ERP Integration Specification) is not approved. Nothing here sends or changes stock, so no criterion
  waits on it; FR-012 only keeps the store out of ERP-06's ground.
- OD-20 (the carrier's remittance cycle) stays open in specs/041. FR-001 and FR-002 change what the panel says, not
  how a remittance is entered.

## What was found (read on 24 December 2026)

| # | Where | What happens | True |
|---|---|---|---|
| F-1a | `mizzey-site/src/Shipping/CodReconciliation.php:82-108` (`remit`) | The amount typed is checked for its form only. It is never compared with `_mizzey_cod_collected`, so 950.00 against 1,000.00 collected is recorded, the order moves to Delivered and leaves the "Cash collected, not remitted" filter, with no word | Yes |
| F-1b | `CodReconciliation.php:144` (`save`, `empty($_POST['mizzey_cod_remitted'])`) | An empty amount ends the save at once. A date or reference typed without an amount is dropped, and emptying a recorded amount changes nothing; the screen comes back with the old figure and no message | Yes |
| F-2 | `mizzey-site/src/Shipping/CarrierStatus.php:371` | The review note says "map the code in Settings, Shipping, Carrier statuses". The screen is under WooCommerce (the class comment at `:20` has the full path) | Yes |
| F-3 | `mizzey-site/src/Orders/ShipmentBox.php:97`, `:124-130` (`url`) | An address that is not http or https, has no dotted host or is over 500 characters becomes '' and is saved as '': the address already on the order is erased, with no message. The timeline note (`:113-115`) names carrier and tracking number only, so a change of address is noted without the address | Yes |
| F-4 | `mizzey-site/src/Payments/PayTabs/PayTabsCheckout.php:173-188`, text at `:183` | "Card payments are hidden. Ask the site administrator to check the PayTabs keys in wp-config.php." It does not say which value is missing, what customers lose, or who can act; staff cannot open that file. The dismissal is kept per user for good | Yes |
| F-5 | `mizzey-site/src/Orders/CancellationField.php:33-45` | The reason box is printed for every status except Cancelled, so it shows on Shipped, Out for Delivery, COD Collected, Delivered, Delivery Failed and Refunded orders, which the model never cancels | Yes |
| F-6a | `mizzey-site/src/Orders/StatusModel.php:57`, `NextSteps.php:48`, `:81`, `:233` | Delivery Failed leads only to Refunded. On a cash order the amount left to refund is the whole total, so "Refund" is offered though no money was taken, and the Delivery failed confirmation says "the order can only be refunded". Choosing Refunded makes WooCommerce record a full refund and email the customer | Yes |
| F-6b | `StatusModel.php`, `mizzey-site/src/Checkout/OrderStock.php:150-166` | No status change after Shipped gives stock back. This is the agreed rule, not a fault: see "The Delivery Failed rule" | By design |
| F-6c | `mizzey-site/src/Reporting/StoreDashboard.php:55` | Delivery Failed counts as "waiting for staff" (specs/035 FR-003). An unpaid cash order can never leave it. Reported under "For the owner", not changed here | Yes |
| F-7 | `StatusModel.php:75`, `NextSteps.php:255` | The status is "COD Collected, Awaiting Remittance"; its button is "COD collected", the one forward button with no "Mark as" and a shorter name | Yes |
| F-8a | Courier plugin 4.5.7, `bosta-woocommerce.php:1938`, `:2709-2724` | "Send all Orders to Bosta" sends every order on the first page of orders, whatever its status and whatever filter the list shows, after one choice in a popup | Yes |
| F-8b | Courier plugin, `bosta-woocommerce.php:2739` | A side box titled "My Field" on the order screen. Its body is always empty: the callback only asks the courier about the parcel and, when it is already travelling, prints a warning at the top of the screen | Yes |

specs/084 did neither part of F-8: it keeps the three courier buttons on one row (084 FR-010, D-9) and hides two list
columns (084 FR-009). Its sheet `assets/admin-plugin-styles.css` is already loaded on the order list and the order
screen (`PluginAdminStyles::screen`), which is where FR-015 and FR-016 go.

## The Delivery Failed rule

The register, specs/010 and DECISIONS.md are not silent, and they agree:

- ORD-13 makes Delivery Failed a distinct state. specs/010 ends an order there, "or in Refunded for a paid order",
  and refuses a move to Cancelled because a cancellation gives stock back.
- specs/010 FR-010: the new statuses add no stock reduction or restoration of their own. ERP-06: a parcel returned
  after dispatch is received in the ERP. specs/079: a returned parcel comes back through the ERP's own feed.

So no move is added and no stock is written. What was missing is that the screen follows the rule: an unpaid cash
order in Delivery Failed is closed, nothing is refunded on it, and staff are told what happens to the goods.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | A remittance whose amount differs from the amount collected is recorded, and the order screen and the timeline both state the two amounts and the difference | SHIP-16 | provisional |
| AC-2 | An amount left empty beside a typed date or reference, or emptied on an order that holds a remittance, is never dropped without a message; the recorded remittance is kept and the message says so | SHIP-16 | provisional |
| AC-3 | The note for a carrier code with no mapping names the screen by its full path: WooCommerce, Settings, Shipping, Carrier statuses | SHIP-14, ADM-159 | provisional |
| AC-4 | A tracking address the store does not accept is refused with a message that says what is accepted; the address already on the order is kept and the rest of the shipment is saved | ADM-89 | provisional |
| AC-5 | When card payments are hidden for a missing PayTabs value, staff are told what is missing, what customers cannot do, that the value is set on the server and not in the dashboard, and who can set it; no key or profile value is shown or stored | ADM-159 | provisional |
| AC-6 | The operation settings document lists the PayTabs server values by name, what each is for and who sets them | HND-03 | provisional |
| AC-7 | The cancellation reason field shows only on an order the status model lets staff cancel | ADM-90 | provisional |
| AC-8 | A cash order on which no money was collected and which is not Delivered shows no Refund step and cannot be set to Refunded by staff, unless the carrier reported it delivered; in Delivery Failed the order screen says the order is closed and how the returned goods get back into stock; no status change puts stock back | ADM-87, ORD-13 | provisional |
| AC-9 | The button that moves a cash order to COD Collected, Awaiting Remittance carries that status's name | ORD-14, ADM-159 | provisional |
| AC-10 | The order list does not show "Send all Orders to Bosta" and the order screen does not show the empty "My Field" box; the courier's other controls and its warning on a travelling parcel still work | ADM-159 | provisional |

Provisional until checked on staging through real browser requests and accepted under MS-UAT-2026-027.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Recording what the carrier paid (Priority: High)

1. **Given** a cash order with 1,000.00 collected, **When** I record 950.00 remitted, **Then** the order is Delivered,
   a notice says the amount is 50.00 less than collected, the Cash on delivery panel keeps saying so, and the timeline
   note holds both amounts (AC-1).
2. **Given** the same order, **When** I empty the amount and update, **Then** the remittance is still 950.00 and a
   notice says a recorded remittance is corrected by typing the right amount, not by emptying it (AC-2).
3. **Given** a collected order with no remittance, **When** I type a date and no amount, **Then** nothing is recorded
   and I am asked for the amount and its date (AC-2).

### User Story 2 - An order that cannot be cancelled or refunded (Priority: High)

1. **Given** a Shipped order, **Then** there is no cancellation reason field. **Given** a Preparing order, **Then**
   the field is there and "Cancel order" still needs it (AC-7).
2. **Given** an Out for Delivery cash order, **When** I press "Delivery failed", **Then** the question says the order
   will be closed with nothing to refund. After OK there is no Refund button, and a line says the order is closed and
   how the goods return to stock (AC-8).
3. **Given** that order, **When** I choose Refunded in the dropdown, **Then** nothing changes and the notice says no
   payment was taken (AC-8).
4. **Given** a Delivery Failed card order, **Then** Refund is offered as before (AC-8).

### User Story 3 - Being told what is wrong and who fixes it (Priority: High)

1. **Given** the PayTabs server key is missing and Card is enabled, **Then** the notice says customers cannot pay by
   card, names the server key as missing, says it is set on the server by whoever manages the store's hosting, and
   links to the PayTabs settings screen, where the same status stands (AC-5).
2. **Given** I type `ftp://carrier.example/1` as the tracking address on an order that holds a valid one, **Then**
   the valid one stays, the carrier and number I changed are saved, and a notice says an address must start with
   http:// or https:// (AC-4).

### Edge Cases

- **Remitted equals collected.** No notice, no extra line; the timeline note is as today.
- **Remitted more than collected.** Said the same way, with "more".
- **An amount the panel cannot read** ("1,000", "950.005"). Refused with "Type the amount remitted in figures with no
  comma and at most two decimals, for example 1250.50."
- **Amount "0".** Refused with the existing "Give the amount remitted and its date."
- **Nothing typed, nothing recorded.** An ordinary save of a cash order says nothing about remittance.
- **Tracking address emptied on purpose.** It is cleared, and the timeline note says so.
- **A cash order on which cash was recorded as collected** (the carrier reported delivery, then staff set Delivery
  Failed after a review): money may have been taken, so Refund stays.
- **A full refund already recorded through WooCommerce's own panel.** WooCommerce's own move to Refunded is not
  refused; FR-011 is for the staff routes only.
- **PayTabs disabled by staff.** No notice, as today. The status block on its settings screen still shows.
- **A courier plugin update** that renames `send-all-orders-btn` or `wporg_box_id`: the control shows as the plugin
  prints it and the scenario fails by name (the rule of specs/063).
- **A new or draft order.** The reason field shows, since a new order may start as Cancelled (specs/010).

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| A message after the order form is saved | `WC_Admin_Meta_Boxes::add_error` and `TransitionGuard::tell`, both already used | None. No new notice channel |
| Hiding a meta box | WordPress Screen Options, per user | A default would still list "My Field" by that name. Our sheet hides the box and its tick |
| A gateway's settings screen | WooCommerce's `WC_Payment_Gateway` settings form | None. One read-only block is added to our own gateway's form |
| Refusing a status | `TransitionGuard::check` (specs/010) | None. One more reason in the same place |

## Requirements

### Functional Requirements

- **FR-001 Remitted against collected.** `CodReconciliation::remit` compares the amount with `_mizzey_cod_collected`
  as decimals at two places, never as floats. When they differ the remittance is still recorded and the order still
  moves (a carrier may remit less, and staff must be able to record what arrived), and: the timeline note adds the
  collected amount and the difference; `save` adds one notice, "Recorded. The amount remitted (%1$s) is %2$s less
  than the amount collected (%3$s). Check it with the carrier." (or "more"); the panel prints the same fact under the
  fields for as long as the two differ (AC-1).
- **FR-002 Nothing dropped in silence.** In `CodReconciliation::save`, an empty amount no longer ends the save
  unseen. With a remittance on the order: "The recorded remittance was not changed. To correct it, type the right
  amount and date." With none and a date or reference typed: "Give the amount remitted and its date." With none and
  nothing typed: no message. A recorded remittance cannot be cleared from the screen, because the order has already
  moved to Delivered and the model has no way back (AC-2).
- **FR-003 The path.** The string at `CarrierStatus.php:371` reads "... map the code in WooCommerce, Settings,
  Shipping, Carrier statuses." (AC-3).
- **FR-004 Tracking address.** In `ShipmentBox`, a typed address that is not empty and not accepted keeps the stored
  address; the carrier and tracking number of the same save are still saved; `save` adds one notice: "The tracking
  address was not saved: it must be a full web address that starts with http:// or https://, for example
  https://carrier.com/track/123.", and, when the order
  had one, "The address already on the order was kept." An empty field clears the address. The timeline note names
  the address when it changed (AC-4).
- **FR-005 What is missing.** `PayTabsProvider` gains a read-only answer listing what stops it, from the constants
  alone: profile id missing, profile id not a number, server key missing, address not https. It returns names of
  problems, never a value (AC-5).
- **FR-006 The notice.** `PayTabsCheckout::keyNotice` keeps its conditions and its dismissal and says, in order: what
  customers cannot do ("Customers cannot pay by card: the Card method is hidden at checkout."), what is missing (from
  FR-005), that other payment methods are not affected, that these values are kept on the server and cannot be typed
  in the dashboard, who acts ("Ask the person who manages the store's hosting to set them; the steps are in the
  handover documentation under PayTabs connection."), and what staff can do themselves meanwhile (a link to
  WooCommerce, Settings, Payments, PayTabs). The words "wp-config.php" leave the notice (AC-5).
- **FR-007 The status on a screen.** The PayTabs settings form shows a read-only "Connection" block above the
  enable box: Profile ID (Set, Missing or Not a number), Server key (Set or Missing), Address (the host, or Not a
  secure address) and Mode (Test or Live). It shows for every member of staff who opens the screen, dismissed notice
  or not (AC-5).
- **FR-008 No secret moves.** The profile id and server key stay constants read by `PayTabsProvider::fromConstants`.
  Nothing in FR-005 to FR-007 writes an option, a transient or a log line holding either, and no field accepts them
  (specs/073 FR-002 is unchanged) (AC-5).
- **FR-009 The document.** `docs/settings-needed-for-operation.md` gains the rows for the PayTabs server values:
  the four constant names, what each is for, "Set on the server" as where, the store's hosting contact as who, and
  what happens when one is missing. No value is written (AC-6).
- **FR-010 The reason field.** `CancellationField::render` prints the textarea only when
  `StatusModel::allowed($status, 'cancelled')` is true for the order's status; the line "Cancellation reason: ..."
  on a Cancelled order is unchanged. The server rule is unchanged (AC-7).
- **FR-011 Nothing to refund.** `TransitionGuard::check`, for staff, refuses Refunded on a cash order
  (`StatusModel::isCash`) whose `_mizzey_cod_collected` is empty, from every status but Delivered (`completed`) and
  COD Collected, where the cash was taken: "Order status not changed: no payment was taken for this cash on delivery
  order, so there is nothing to refund." From Delivery Failed it adds: "The order is closed as Delivery Failed."
  `NextSteps::buttons` asks the guard, so the Refund button goes with it. The rule does not apply once
  the carrier has reported the parcel delivered, applied or not: `CarrierStatus::move` keeps that word on the order
  (`_mizzey_carrier_reported_delivered`), because the cash may then have been taken whatever the status says, so the
  refund stays open and no text says that no payment was taken. Nor does it apply to a cash order that also holds a
  successful card payment (specs/073: the shopper went back, placed the order as cash, then paid in the old tab):
  that money was taken and can be refunded. Before the parcel leaves, Cancel is the way
  to end the order. `StatusModel::TRANSITIONS` is not changed, and `beforeSave` is not given the rule, so
  WooCommerce's own move after a recorded refund still passes (AC-8).
- **FR-012 The closing line, and no stock.** `NextSteps::notes` adds one line on a Delivery Failed order. Cash with
  nothing collected: "This order is closed: the parcel was not delivered and no payment was taken, so there is
  nothing to refund. When the parcel is back, its items return to stock through the ERP. For an item on the store's
  own stock, use Put returned items back in stock below when the parcel is with you." (specs/093 FR-023; this last
  sentence is gone once the parcel was handled). Any other: without the first sentence. The Delivery failed confirmation on such
  a cash order reads "Mark order %s as Delivery Failed? This closes the order: no payment was taken, so there is
  nothing to refund." No hook in this spec reserves, releases or adjusts stock, in WooCommerce or through
  `StockGateway`; a staff correction of an item on the store's own stock is the existing field of specs/049 (AC-8).
- **FR-013 One name.** The button label for `cod-collected` becomes "Mark as COD collected, awaiting remittance".
  This replaces the label in specs/084 FR-002; the rest of that table stands. The status keeps its register name
  (084 D-11) (AC-9).
- **FR-014 Third-party files.** No file of the courier plugin, WooCommerce or any other plugin is edited.
- **FR-015 Send all.** `assets/admin-plugin-styles.css` hides `#send-all-orders-btn` on the order list. The
  plugin's callback stays hooked (084 D-9), Create Pickup and Refresh Bosta Status stay, and staff send chosen
  orders with the bulk action "Send To Bosta" (AC-10).
- **FR-016 My Field.** The same sheet hides the box `#wporg_box_id` and its Screen Options tick on the order screen.
  The box is not removed, so its callback still runs and the plugin's warning on a parcel already with the courier
  still appears at the top of the screen (AC-10).
- **FR-017 Admin text.** Every new or changed string is English, in the `mizzey-site` text domain, with a
  translators' comment where it has placeholders (ADM-159).

## Admin design

Admin design is outside the design scope (owner, 2 December 2026). These screens follow the WordPress admin's own
notices, fields and buttons. No board exists and none is drawn.

## Decisions taken

Decided here with the recommended option, under the owner's standing instruction of 20 December 2026. Each may be
overruled by the owner.

| # | Decision | Reason |
|---|---|---|
| D-1 | A remittance that differs from the collected amount is recorded with a warning, not refused, and the order still moves to Delivered | Carriers deduct fees and correct later. Staff must be able to record what arrived; the difference stays on the order and in the timeline |
| D-2 | A recorded remittance cannot be cleared from the screen, only corrected | Clearing it would leave a Delivered order with no remittance and no way back to COD Collected in the model |
| D-3 | An address the store does not accept keeps the old one, and the rest of the shipment is saved | Losing a working tracking link to a typing slip is worse than keeping it |
| D-4 | The person who can act on PayTabs is named by role: whoever manages the store's hosting | The values are on the server. No member of staff can set them from the dashboard, and the store names that person |
| D-5 | The PayTabs dismissal stays per user and for good | The status block of FR-007 always shows. A notice that returns after every change would need the problem stored |
| D-6 | An unpaid cash order ends in Delivery Failed. No move to Cancelled or to a new status is added | The register and specs/010 agree: it is a distinct end state, and Refunded is for a paid order |
| D-7 | Staff cannot set Refunded on any cash order that is not Delivered and on which no money was collected, unless the carrier reported it delivered | It would record a refund of money never received and email the customer about it |
| D-8 | Delivery Failed puts no stock back, on any stock source | specs/010 FR-010, ERP-06 and specs/079. The parcel is still on its way back when the status changes, and may come back damaged; stock returns when the goods are received |
| D-9 | The button reads "Mark as COD collected, awaiting remittance" | One name for the status wherever it is a label, in the form of the other forward buttons. The shorter "Mark as COD collected" is the alternative |
| D-10 | "Send all Orders to Bosta" is hidden, not renamed | It sends a page of orders whatever their status. The backlog note on #291 already keeps the plugin's bulk sending out of the launch platform, and the bulk action covers chosen orders |
| D-11 | "My Field" is hidden by our sheet, not removed or retitled | Removing it would also remove the courier's warning on a travelling parcel; a title on an empty box helps no one |
| D-12 | The site scenario is t194 | t192 is the highest on main and t193 is taken by the open branch `076-saved-page` |

## For the owner

- **No contradiction with the register was found.** One reading was needed: BR-007 says a "cancelled or failed
  order" releases its stock. Read with ERP-06 this is a failed payment, which is built. If it was meant to cover a
  failed delivery too, D-8 changes and the ERP specification (PRE-09) must say how.
- **Seen, not changed** (outside the list, each a one-line change if wanted):
  - An unpaid cash order in Delivery Failed stays in the dashboard's "Orders requiring action" count for good
    (specs/035 FR-003), since nothing moves it on. Recommended next: a "Parcel received back" tick on the order that
    takes it off the count and, for an item on the store's own stock, puts the quantity back through `StockGateway`.
    It is a new control, so it waits for a word.
  - The "Delivery failed" button is shorter than its status, "Delivery Failed / Returned to Origin".
  - The payment gate's notices on test and live keys (`PaymentGate::keyNotice`) do not say who acts either.
  - `ErpSettings` says "set in wp-config.php" on a locked field. It informs and asks nothing of staff.

## Optional safeguards (not owed)

None.

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| "Parcel received back" on a Delivery Failed order, with the own-stock return through the gateway | Not requested; see "For the owner". ERP-06 covers the ERP side (P1-E, PRE-09) |
| A list filter for remittances that differ from the amount collected | Not requested; OD-20 decides whether statements are imported |
| Return statuses | ORD-09, ORD-10, ORD-11 (DEF) |
| PayTabs keys entered on an admin screen | Refused by specs/073 FR-002: keys are never stored in the database |

## Success Criteria

- **SC-001**: On the order screen, no save drops a value staff typed in the Cash on delivery or Shipment fields
  without a notice that names it.
- **SC-002**: No admin text printed by `mizzey-site` to store staff tells them to open or edit `wp-config.php`.
- **SC-003**: For every status, the cancellation reason field is on the screen exactly when "Cancel order" can be.

## Delivery stage

Contractual stage: S1. Engineering timing: Stage 4, December 2026, on specs/010, 030, 041, 073 and 084.

## Slices

Each slice is one pull request, test first. Unit tests use the PHP harness pattern of `tools/tests`
(`test_order_next_steps.py` is the model); the site scenario is
`mizzey-site/tests/integration/t194-orders-admin-fixes.php`, grown slice by slice. Every slice ends with the guards,
the review, and a check through real browser requests as Administrator and as Shop manager (#246).

### Slice 1: the order's status rules

Criteria: AC-7, AC-8, AC-9. FR-010 to FR-013, FR-017.

Files: `mizzey-site/src/Orders/CancellationField.php`, `NextSteps.php`, `TransitionGuard.php`,
`tools/tests/test_order_next_steps.py`, `tools/tests/test_order_admin_fixes.py`, t194 part A.

- Unit (harness): for every status the reason field is printed exactly when `StatusModel::allowed()` permits
  Cancelled; a Delivery Failed cash order with nothing collected gets no Refund button, the closing line, and a
  refusal from `TransitionGuard::check` for staff; the same at Confirmed, Preparing, Shipped, Out for Delivery, On hold
  and Cancelled, without the closing line; a Delivered cash order, one with cash collected, and a card order keep Refund;
  the `cod-collected` label is the new one (the two label assertions of `test_order_next_steps.py` change with it).
- Site (t194 A, over HTTP as Shop manager): a Shipped order's screen has no reason field and a Preparing one has;
  a cash order taken to Delivery Failed shows the closing line and no Refund; posting Refunded for it changes nothing
  and shows the notice; its stock figures are the same before and after. t51, t70 and t181 stay green.

Run: `python -m unittest tools.tests.test_order_next_steps tools.tests.test_order_admin_fixes`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t194`.

### Slice 2: remittance, tracking address and the mapping path

Criteria: AC-1 to AC-4. FR-001 to FR-004, FR-017.

Files: `mizzey-site/src/Shipping/CodReconciliation.php`, `CarrierStatus.php` (one string),
`mizzey-site/src/Orders/ShipmentBox.php`, `tools/tests/test_cod_remittance.py`, `tools/tests/test_shipment_box.py`,
`tools/tests/test_bosta_carrier_status.py`, t194 part B.

- Unit (harness): remitted less, more and equal against collected (the note, the notice, the panel line, and
  950 against 950.00 as equal); an emptied amount with and without a recorded remittance, and with only a date typed;
  an address with another scheme, with no dotted host and over 500 characters keeps the stored one and still saves
  the carrier and number; an emptied address clears; the unmapped-code note holds the full path.
- Site (t194 B, as Shop manager): the three saves of User Story 1 and the address save of User Story 3, each read
  back from the order and from the notice on the next screen. t70 and t81 stay green.

### Slice 3: the PayTabs connection

Criteria: AC-5, AC-6. FR-005 to FR-009, FR-017.

Files: `mizzey-site/src/Payments/PayTabs/PayTabsProvider.php`, `PayTabsCheckout.php`, `PayTabsGateway.php`,
`docs/settings-needed-for-operation.md`, `tools/tests/test_paytabs_connection.py`, t194 part C.

- Unit (harness): each combination of the four constants gives the right list of problems; the notice and the
  Connection block name what is missing and never hold a fixture key or profile id; the notice has no "wp-config".
- Site (t194 C): with no keys, a Shop manager's notice carries the missing names and the link, and the settings
  screen carries the block; no option or transient holds a key after both are rendered. t157, t158 and t68 stay
  green (t158 reads "PayTabs" and one warning, which hold).

### Slice 4: the courier plugin's leftovers

Criteria: AC-10. FR-014 to FR-016.

Files: `mizzey-site/assets/admin-plugin-styles.css`, `tools/tests/test_order_list_tidy.py`, t194 part D.

- Unit (harness): the sheet holds the two rules, scoped to the order list and the order screen.
- Site (t194 D, as Administrator): the list's HTML still carries the courier's three buttons (t181 B reads them) and
  our sheet after the plugin's; the order screen carries the box and our sheet. t103 and t181 stay green.
- Browser check at 1440 and 390: the button and the box are not seen and take no room; Create Pickup, Refresh Bosta
  Status, the bulk action "Send To Bosta" and the warning on a travelling parcel work.

## Known limits

- A review note written before this change keeps its old wording on the order; only new notes carry the full path.
- WooCommerce's own Refund control in the items box still opens on an unpaid cash order. FR-011 stops the status,
  not a refund typed by hand there.
- An order whose delivery report came before this change carries no such word until the carrier reports again. The store
  is not live, so this is staging's test orders only.
- A signed-in API request that changes the payment method, or writes the collection's own fields, and sets Refunded in
  one call is judged by the new values. It needs the refund permission.
- A tracking address that starts with `http://` is kept and linked in My Account, but the shipping email links only
  `https://` addresses, as before.
- A remittance corrected and Refunded chosen in the same save: the remittance is saved and the order stays Delivered.
- A member of staff who dismissed the PayTabs notice sees a later loss of keys only on the PayTabs settings screen.
- "Send all Orders to Bosta" is hidden from sight, not switched off: its address still answers a signed request.
- The "My Field" callback still asks the courier about the parcel each time an order with a tracking number opens.
- The confirmation wording of FR-012 is script-side, like the others of specs/084.

## Assumptions

- The order screen and list are WooCommerce's order tables screens (`woocommerce_page_wc-orders`), as specs/030, 063
  and 084 assume.
- The courier plugin stays at the version in `stack.lock.json` (4.5.7).
- Cash on delivery is WooCommerce's `cod` method, as `StatusModel::isCash` reads it.
