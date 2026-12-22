# Feature Specification: orders admin, next-step buttons and a tidy list

**Feature Branch**: `084-orders-admin-tidy`

**Created**: 2026-12-22

**Status**: Draft

**Work type**: requirement

**PBI**: the rows stay where they are owned: #248 (ADM-87), #280 (ADM-85, ADM-90, ADM-91) and #278 (ADM-159). This
spec refines how those accepted controls are presented. It moves no row and adds no capability.

**Input**: the owner's request of 21 December 2026, after looking at the WooCommerce Orders screen: the list is
cluttered, and changing a status through the dropdown is hard. After handover the store's staff manage orders with no
developer, so the common step must be one obvious click and the list must show what staff use.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ADM-87 | P1 | S1 | Update status with validation |
| ADM-90 | P1 | S1 | Cancel order |
| ADM-91 | P1 | S1 | Full or partial refund, subject to permissions |
| ADM-85 | P1 | S1 | Search/filter by order number, customer, phone, email, status, payment, date, carrier |
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |

A button is one more way to make the status change ADM-87 already owes, checked by the same validation. It is not a
new status, a new move or a new permission.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ORD-08 | P1 | "Cancelled with recorded reason": Cancel order still needs the reason field of specs/010 |
| ORD-13, ORD-14 | P1, P1-L | Delivery Failed and COD Collected keep their register names and the cash route of specs/010 |
| ADM-124 | P1 | A refund is recorded from the standard order screen: the Refund button opens that screen's own refund panel |
| ADM-154 | P1-L | Bulk status change on the list is the standard capability and is not changed |
| ADM-160 | P1-L | Order status checks on a phone: the buttons and the list must stay usable at phone width |
| SHIP-08, SHIP-12, SHIP-13, SHIP-14 | P1-L, P1-L, P1-L, P1 | The courier plugin's pickup, send and refresh controls and the status mapping of specs/041 keep working |
| SHIP-16 | P1-L | Our "Cash collected, not remitted" filter stays on the list |
| ROLE-07, ROLE-08, ROLE-09 | P1, P1, P1-L | The two launch staff roles, Shop manager (Admin) and Administrator (Owner), are the only ones that open orders |
| ROLE-03, ROLE-04, ROLE-10 | DEF | No customer service or warehouse role is built, so no order role exists that does not ship |
| PAY-13 | P1 | The register names Paymob. The switch to PayTabs and its open written line are recorded in specs/073 |

## Open contract items

- None opened by this spec. No open contradiction in `docs/scope/open-items.json` touches a traced row. The written
  line that names PayTabs in place of Paymob is already recorded in specs/073 and is not decided here.

## What was found (read on 22 December 2026, nothing run on a site)

| # | Where | What it does |
|---|---|---|
| F-1 | `mizzey-site/src/Orders/StatusModel.php` (`TRANSITIONS`, `routeProblem`) and `TransitionGuard.php` (`check`, `screen`) | The allowed moves, the cash route, the carrier review hold, the refund permission and the cancellation reason are all enforced on the server for the order screen, the list, bulk actions, REST and every save. The order screen offers every status in one dropdown and refuses a wrong one after the save |
| F-2 | `mizzey-site/src/Shipping/CarrierStatus.php` (`apply`, `move`) | Bosta's status arrives when the courier plugin saves the order. Our mapping moves the order with `update_status()` through the same guard: in transit to Shipped, out for delivery to Out for Delivery, delivered to Delivered (COD Collected for a cash order), returned to Delivery Failed. An unmapped or refused code leaves the order in place and marks it "needs review" |
| F-3 | Courier plugin 4.5.7, `bosta-woocommerce.php:968-969` | Adds five list columns: Customer Info, Bosta Tracking Number, Bosta Status, Delivered at, Bosta Sync Status |
| F-4 | Courier plugin, `bosta-woocommerce.php:2455` (`bosta_add_extra_tablenav_components_hpos` on `woocommerce_order_list_table_extra_tablenav`, 20) | Prints three buttons (Create Pickup, Send all Orders to Bosta, Refresh Bosta Status) and three filters with labels and an Apply button, and handles the first and third button in that same callback. specs/063 already restyles them, on two rows |
| F-5 | Courier plugin, `Css/main.css:188` (`.tablenav .no-pages { display: block !important }`) and `:208` (`.wrap .tablenav .actions` at full width) | The two rules that change the list's top bar; our sheet answers both. They do not size the pagination box: Paymob's `assets/css/admin.css`, loaded on the order screens only, does (unscoped `input[type=text]` at `admin.css:253-263` and its repeats, `button` at `:279`, `.subsubsub` at `:1156-1210`). Removing the plugin (FR-014) removes the cause |
| F-6 | Paymob plugin, `init-paymob.php:159-170` | Adds the two Paymob columns. The plugin is not in the repository, the release or `stack.lock.json` since specs/073; a site shows the columns only while the old plugin folder is still active on it |
| F-7 | `mizzey-site/src/Payments/PayTabs/PayTabsCheckout.php:173` (`keyNotice`) | Our PayTabs notice prints only when no PayTabs provider is registered (a key is missing in `wp-config.php`), the gateway is enabled, the user manages the store and has not dismissed it. Covered by t157, t158 and t68 |
| F-8 | WPML's own installer (`vendor/otgs/installer`) | The registration notice is WPML's, printed for a site address that holds no site key. Our code neither prints nor hides it. Staging is registered; an unregistered local address shows it |
| F-9 | `mizzey-site/src/Roles/` and specs/013, specs/064 | Orders open only to Administrator and Shop manager. The Marketing (agency) role and the Stock feed role hold no order capability. Refunding is the separate capability `mizzey_refund_orders` |

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | On the order screen, an order shows one button for each next step the status model allows for it, as listed in FR-002, and no button for a move the model, the cash route or the carrier review hold refuses | ADM-87 | provisional |
| AC-2 | Pressing a next-step button changes the status through the same validation as the dropdown, with the same timeline note naming the staff member and the same emails; a refused or out-of-date press changes nothing and says why | ADM-87 | provisional |
| AC-3 | The status dropdown stays on the order screen and still makes every move the model allows, the back steps and payment states included | ADM-87 | provisional |
| AC-4 | Cancel order asks for confirmation and still needs the recorded reason; without a reason nothing is cancelled | ADM-90 | provisional |
| AC-5 | Refund is offered only to staff who hold the refund permission, opens the standard refund panel with its own confirmation, and never moves the status by itself | ADM-91 | provisional |
| AC-6 | A status the courier reports still moves the order with no staff action, exactly as before, on an order whose earlier steps were made with the buttons | ADM-87 | provisional |
| AC-7 | The order list shows the courier's buttons and filters on one row in WordPress's own button and field style, pagination at WordPress's own size, and status tabs that never break inside a status name | ADM-159 | provisional |
| AC-8 | Order, date, status, total, the courier tracking number, the courier status and the courier sync status show by default; the courier's Customer Info and Delivered at columns start hidden and staff can show them from Screen Options | ADM-159 | provisional |
| AC-9 | After the tidy, the list still filters by payment method, carrier, date range and status and searches by order number, customer, phone and email, and "Cash collected, not remitted" still works | ADM-85 | provisional |
| AC-10 | No Paymob column, filter or notice is on the order list of a released site | ADM-159 | provisional |

Provisional until checked on staging through real browser requests and accepted under MS-UAT-2026-027.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Moving an order to its next step (Priority: High)

A shop manager opens a paid order and sees, in the order details under Customer, the one thing to do next.

1. **Given** a Confirmed order, **When** I open it, **Then** I see "Mark as preparing" as the main button, with
   "Cancel order" and "Refund" beside it, and the status dropdown above them (AC-1, AC-3).
2. **Given** I press "Mark as preparing", **Then** the order is saved as Preparing, the timeline says who changed it,
   and the buttons now offer "Mark as shipped" (AC-2).
3. **Given** a Shipped card order, **Then** I see "Mark as out for delivery", "Mark as delivered" and "Delivery
   failed". **Given** a Shipped cash order, **Then** "COD collected" stands in place of "Mark as delivered" (AC-1).
4. **Given** the courier reported the parcel out for delivery while my screen was open, **When** I press a button
   that no longer fits, **Then** nothing changes and the notice names the status the order is in and what is allowed
   next (AC-2, AC-6).

### User Story 2 - Cancelling and refunding with care (Priority: High)

1. **Given** a Preparing order, **When** I press "Cancel order" with no reason typed, **Then** the reason field is
   marked as an error in WordPress's own error look, with a line under it asking for the reason in space kept free
   beforehand so nothing below moves, the field is focused, and nothing is sent. The error clears once a reason is
   typed (AC-4).
2. **Given** a reason, **When** I press "Cancel order", **Then** I am asked to confirm, and only on OK is the order
   cancelled with its reason in the timeline (AC-4).
3. **Given** I hold the refund permission, **When** I press "Refund", **Then** the standard refund panel opens in the
   items box, where I enter the amount and reason and confirm. **Given** I do not hold it, **Then** there is no
   Refund button (AC-5).

### User Story 3 - Reading the order list (Priority: High)

1. **Given** the order list at 1440 wide, **Then** the list's own filters wrap over as many rows as they need, the
   courier's buttons and filters sit together on a line of their own under them, the page numbers come last at the size
   they have on the Products list (at the end of that line where it has room, as from about 1600 wide, otherwise on a
   line of their own at its end, as at 1440), where they also come last for the keyboard, and each status
   tab stays on one line (AC-7).
2. **Given** a member of staff who never changed Screen Options, **Then** the table shows the columns of AC-8 and no
   Paymob column (AC-8, AC-10).
3. **Given** I filter by carrier and by "Cash collected, not remitted", **Then** the list answers as before (AC-9).

### Edge Cases

- **New order.** The screen for a new or draft order shows no next-step button.
- **Unsaved edits.** A button saves the order form as Update does, so other edits on the screen are saved with it.
- **Carrier review hold.** While the order is marked "needs review", the buttons to Delivered and COD collected are
  not shown, and a line points to the "mark reviewed" box of specs/041.
- **COD Collected.** No one-click Delivered: the next step is the remittance panel of specs/041 (amount, date,
  reference), which moves the order to Delivered. A line under the status says so.
- **A manual step, then an older courier code.** A button does not write the courier rank. A courier code that would
  move the order backwards is refused by the model and lands in "needs review", as it does today.
- **A forged or stale button value.** It is handed to the guard like a dropdown choice and gets the guard's answer.
  The buttons give no power the dropdown did not already give.
- **Phone width.** At 782 px and below the buttons wrap and stay full height, and the courier row stacks the way
  WordPress stacks its own filters: the courier's buttons and selects and the bulk Apply are 40 px high, WordPress's
  phone size, and the courier's take the full content width.
- **A courier plugin update.** If it renames a class or handle, its controls show as the plugin prints them and the
  scenario fails by name (the rule of specs/063).

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| Changing a status with validation | WooCommerce's dropdown, and `TransitionGuard` on every route (specs/010) | The dropdown lists every status and gives no hint of the next step. `NextSteps` prints buttons from the model |
| Refund with amount, reason, gateway call and confirmation | WooCommerce's refund panel in the items box, with `RefundCapability` and specs/029 | None. The button only opens that panel |
| Cancel with a reason | `CancellationField` and the guard (specs/010) | No confirmation step. A small script adds one |
| Hiding list columns | WordPress Screen Options and its `default_hidden_columns` filter | None |
| One row, pagination, tabs | WordPress's list styles | The courier plugin's sheet overrides them on the order list. Our sheet of specs/063 is extended |

## Requirements

### Functional Requirements

- **FR-001 Where the buttons are.** `MizzeySite\Orders\NextSteps` prints a "Next step" row in the order data panel,
  in the order details under Customer (no script moves it), titled and spaced like the fields beside it, on `woocommerce_admin_order_data_after_order_details` at a priority before
  `CancellationField` (10). It prints nothing for a new or draft order (AC-1).
- **FR-002 Which buttons.** The candidates are this fixed list, a subset of `StatusModel::TRANSITIONS`. A candidate
  is shown only when `TransitionGuard::check()` allows it for this order and this user, with the cancellation reason
  taken as given (AC-1).

  | Order is in | Buttons, in order |
  |---|---|
  | Pending Payment, Payment Failed | Cancel order |
  | On hold | Mark as confirmed, Cancel order, Refund |
  | Confirmed | Mark as preparing, Cancel order, Refund |
  | Preparing | Mark as shipped, Cancel order, Refund |
  | Shipped | Mark as out for delivery, Mark as delivered (COD collected for a cash order), Delivery failed, Refund |
  | Out for Delivery | Mark as delivered (COD collected for a cash order), Delivery failed, Refund |
  | COD Collected | Refund, and the line that points to the remittance panel |
  | Delivered, Delivery Failed, Cancelled | Refund |
  | Refunded | none |

  The first forward step is WordPress's primary button; the rest, Cancel order, Delivery failed and Refund included,
  are its secondary buttons. Back steps (Preparing to Confirmed, Out for Delivery to Shipped) and payment states
  (Pending, Failed, On hold between themselves, Cancelled to Confirmed) are made from the dropdown only.
- **FR-003 One validation path.** A status button is a submit button of the order form (`mizzey_next_status`). On
  `woocommerce_process_shop_order_meta`, before `TransitionGuard::screen` (priority 1), a value that is a registered
  order status replaces the posted `order_status`; any other value is ignored. From there the save is the dropdown's
  save: the guard, WooCommerce's own handler at 40, the timeline note and the emails. No second rule set exists on
  the server (AC-2, AC-3). Each row also carries the status the screen was built for (`mizzey_next_from`). When the
  stored status differs from it, the field is missing or empty, or the pressed status is the one the order is
  already in, the posted status is set
  back to the stored one, so nothing moves, and the notice names the current status and the pressed one. This is a
  freshness check only; the guard still decides every move.
- **FR-004 Cancel.** "Cancel order" needs the reason field filled before it submits, then a browser confirmation
  that names the order number. The server rule is unchanged: no reason, no cancellation (AC-4).
- **FR-005 Delivery failed.** It asks for confirmation too, since only Refunded can follow it and it voids the
  invoice number (specs/023).
- **FR-006 Refund.** Shown only with `mizzey_refund_orders`, where the model allows Refunded and the order has an
  amount left to refund. It opens WooCommerce's refund panel (the items box's own Refund control) and scrolls to it.
  It submits nothing and sets no status: the order becomes Refunded when WooCommerce records the full refund (AC-5).
- **FR-007 Roles.** The buttons use the order screen's own capability (`edit_shop_orders`) and the refund capability.
  No capability is added and no role is changed (AC-1, AC-5).
- **FR-008 Courier statuses.** `CarrierStatus` is not changed. Nothing in this spec writes `_mizzey_carrier_rank`,
  `_mizzey_carrier_code_applied` or `_mizzey_carrier_needs_review` (AC-6).
- **FR-009 Columns.** `MizzeySite\Admin\OrderListTidy` adds `bosta_customer_info` and `bosta_delivery_date` to the
  hidden columns on WordPress's `default_hidden_columns` filter (after WooCommerce's own callback at 10), for the
  screen `woocommerce_page_wc-orders` only. A saved Screen Options choice is never overwritten (AC-8).
- **FR-010 One courier row.** In `assets/admin-plugin-styles.css`, loaded by `PluginAdminStyles` on
  `admin_print_styles` (15, after the plugin's sheet), the list's own filters keep their row with the pagination at
  its end, and the courier's buttons and filters form one group on a line of their own below it; the
  three "Filter with..." captions are hidden from sight and kept for screen readers, since each select's first option
  already names it. The plugin's callback on `woocommerce_order_list_table_extra_tablenav` stays hooked, because it
  also handles Create Pickup and Refresh Bosta Status (AC-7).
- **FR-011 Pagination and tabs.** The pagination block sits at the end of the list's filter row (FR-010). Its current
  page field and arrows measure the same as on the Products list, and each status tab keeps its name whole on one line
  with WordPress's own separators and counts, once Paymob's admin sheet is gone: its unscoped `input[type=text]`
  (`admin.css:253-263` and repeats), `button` (`:279`) and `.subsubsub` (`:1156-1210`) rules load on the order screens
  only and are what make both differ. Those clauses of AC-7 become true with slice 3 (FR-014); WordPress already keeps
  each tab item on one line, so no rule of ours is added (AC-7).
- **FR-012 Nothing of ours is lost.** `OrderFilters` (20) and `CodReconciliation::filter` (30) on
  `woocommerce_order_list_table_restrict_manage_orders`, and the invoice and packing slip list actions, are not
  changed (AC-9).
- **FR-013 Third-party files.** No file of WooCommerce, the courier plugin, WPML or any other plugin is edited.
  Everything here is a WordPress or WooCommerce hook, or our own sheet printed after theirs.
- **FR-014 Paymob.** No code hides Paymob's columns. The plugin is deactivated and deleted on any site that still has
  its folder, and `docs/release-pipeline.md` gains that one step (AC-10).
- **FR-015 Admin text.** Every label is English, in the `mizzey-site` text domain (ADM-159). Focus rings show for
  keyboard use, as WordPress's own buttons do.

### Hooks used, one per change

| Change | Hook or mechanism | Ours or theirs |
|---|---|---|
| Next-step row | `woocommerce_admin_order_data_after_order_details` (action) | WooCommerce's hook, our callback |
| Button value into the save | `woocommerce_process_shop_order_meta` (action), before priority 1 | WooCommerce's hook, our callback |
| Confirmations, reason focus, opening the refund panel | One small script enqueued on `admin_enqueue_scripts` for the order edit screen only | Ours |
| Courier's Customer Info and Delivered at start hidden | `default_hidden_columns` (filter), priority 20 | WordPress's hook |
| Courier buttons and filters on one row | Our sheet after the plugin's on `admin_print_styles` (15); the plugin's `woocommerce_order_list_table_extra_tablenav` callback is left in place | Existing `PluginAdminStyles` |
| Pagination size and place | Same sheet | Existing `PluginAdminStyles` |
| Status tabs | Same sheet; WordPress's `views_woocommerce_page_wc-orders` output is not filtered | Existing `PluginAdminStyles` |
| Paymob columns | None: the plugin is removed from the site | Site step |
| WPML and PayTabs notices | None | Not changed |

## Notices (confirmed by reading, scoped out)

- **PayTabs.** The notice shows only without keys (F-7) and is covered by t157, t158 and t68. No change.
- **WPML registration.** WPML's own notice for an unregistered address (F-8). Staging is registered under Mizzey's
  licence, and production is registered when its server is set up, so staff do not see it there. It is not hidden
  by code: hiding a licence notice would also hide a real lapse. Kept as one line in the staging check of slice 3.

## Admin design

Admin design is outside the design scope (owner, 2 December 2026). There is no board for these screens and none is
drawn. They follow the WordPress admin's own look: its buttons, fields, notices, colours and spacing. The reference
for any measurement is another standard list (Products) or WordPress's own component, never a storefront token.

## Decisions taken

Decided here with the recommended option, under the owner's standing instruction of 20 December 2026.

| # | Decision | Reason |
|---|---|---|
| D-1 | Buttons cover the forward steps, Cancel and Refund. Back steps and payment states stay in the dropdown | His request: the dropdown stays for exceptions. A Pending Payment order waits for the gateway; confirming it by hand ships unpaid goods, so it is not one click |
| D-2 | "Refund" opens WooCommerce's refund panel. It does not set the status to Refunded | Setting Refunded by hand makes WooCommerce record a full refund and email the customer with no amount, reason, reference or gateway call. ADM-124 records a refund from the standard order screen, and that panel already confirms |
| D-3 | No one-click Delivered from COD Collected; the remittance panel is the step | SHIP-16 keeps collected apart from remitted. One click would mark cash received with no amount, date or reference |
| D-4 | A button submits the order form, with a page load | It is how the WordPress order screen saves, it keeps one validation path, and the "answer in place" ruling of 7 December is for the shop's screens |
| D-5 | The server does not check that a posted value was one of the shown buttons; the guard decides | One authority for the rules (ADR-0003). The buttons add no power over the dropdown |
| D-6 | Confirmation for Cancel, Refund (WooCommerce's own) and Delivery failed; none for the forward steps | He asked for cancel and refund. Delivery failed is as final as a cancellation. Forward steps stay one click, which is the point |
| D-7 | Buttons on the order screen only, not in the list's Actions column | That is what he asked for, and the list's bulk change (ADM-154) already covers many orders at once |
| D-8 | The courier row is one row for everyone who opens the list. Nothing is hidden by role | Only Administrator and Shop manager open orders, and both ship. A role that handles orders without shipping is DEF in the register (ROLE-03, ROLE-04), so hiding by role has no subject and would build towards a deferred row |
| D-9 | The one row is made with our sheet, not by unhooking the courier's callback | That callback also handles Create Pickup and Refresh Bosta Status (SHIP-12, SHIP-13). Unhooking it to reprint the row would copy plugin markup that an update can change |
| D-10 | Two courier columns start hidden (Customer Info, Delivered at); tracking number, courier status and sync status stay | The Order column already names the customer and the Date and Status columns say when and what. A failed sync is something staff act on. Screen Options brings any column back with no developer |
| D-11 | Status tabs keep the full register names; only the layout changes | The names are the register's (ORD-13, ORD-14, specs/010). Short names on the tabs alone would be a second vocabulary |
| D-12 | Paymob columns are removed by removing the plugin, not by filtering its columns | Paymob was dropped (specs/073) and is in no release. Hiding the columns of a live plugin leaves its other hooks running (ADR-0003) |
| D-13 | The WPML notice is not hidden by code | It is WPML's licence signal. Staging is registered and production will be; a local unregistered address is the developer's own |
| D-14 | The site scenario is t181 | t178 is the highest on main; t179 (specs/080) and t180 are taken by open branches |

## For the owner

- No contradiction with the contract or the register was found.
- The "oversized pagination box" and the restyled status tabs come from the old Paymob plugin's admin sheet, which
  loads on the order screens only (F-5). They go when the plugin is removed (slice 3); if his screen still differs
  after that, a screenshot settles it.
- Removing the old Paymob plugin folder from staging is a server change, made in the next staging deploy.

## Optional safeguards (not owed)

None.

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| An order role that does not ship, with the courier row hidden for it | ROLE-03, ROLE-04 (DEF) |
| Next-step buttons in the list's Actions column | Not requested; ADM-154 covers bulk changes |
| A dedicated operations console | Register G10: DEF |

## Success Criteria

- **SC-001**: From Confirmed to Delivered a card order needs four presses and no dropdown.
- **SC-002**: For every status and both payment kinds, the buttons shown are exactly FR-002's row, less what the
  guard refuses for that order and user.
- **SC-003**: At 1440 wide the order list's top bar is the list's own filters, wrapping over as many rows as they
  need, then the courier's buttons and filters kept together as one group on a line of their own, with the pagination
  last (at the end of that line where it has room, otherwise on a line of its own at its end), where it also comes last
  for the keyboard: the keyboard order follows what is seen.

## Delivery stage

Contractual stage: S1. Engineering timing: Stage 4, December 2026, on specs/010, 030, 041 and 063.

## Slices

Each slice is one pull request, test first. Unit tests use the PHP harness pattern of `tools/tests`
(`test_bosta_off_checkout.py` is the model); the site scenario is
`mizzey-site/tests/integration/t181-orders-admin-tidy.php`, grown slice by slice. Every slice ends with the guards,
the review, and a check through real browser requests as Administrator and as Shop manager (#246).

### Slice 1: next-step buttons on the order screen

Criteria: AC-1 to AC-6. FR-001 to FR-008, FR-015.

Files: `mizzey-site/src/Orders/NextSteps.php`, `mizzey-site/assets/order-next-steps.js`,
`mizzey-site/mizzey-site.php` (require and register), `tools/tests/test_order_next_steps.py`, t181 part A.

- Unit (harness, no site): for every status, cash and card, review hold on and off, refund permission on and off,
  the button list equals FR-002; every candidate pair is allowed by `StatusModel::allowed()`, so a change to
  `TRANSITIONS` that drops a move fails the test; a posted `mizzey_next_status` replaces `order_status` only when it
  is a registered status.
- Site (t181 A, over HTTP as a signed-in Shop manager): the Confirmed order's screen has the three buttons and the
  dropdown; posting "Mark as preparing" saves Preparing with the staff member's timeline note; a stale press is
  refused with the guard's notice; a user without `mizzey_refund_orders` gets no Refund button; a courier status
  applied after two button steps still moves the order (AC-6).

Run: `python -m unittest tools.tests.test_order_next_steps`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t181`. t51 and t70 stay green.

### Slice 2: the order list

Criteria: AC-7, AC-8, AC-9. FR-009 to FR-013.

Files: `mizzey-site/src/Admin/OrderListTidy.php`, `mizzey-site/assets/admin-plugin-styles.css`,
`mizzey-site/mizzey-site.php`, `tools/tests/test_order_list_tidy.py`, t181 part B.

- First, find the rule: the pagination block's box and the current page field differ from the Products list because of
  Paymob's admin sheet (F-5, FR-011). Slice 3 removes it; the numbers against the Products list go in its pull request.
- Unit (harness): the hidden-columns callback adds the two columns for `woocommerce_page_wc-orders`, keeps what
  WooCommerce hid, and leaves every other screen alone; the sheet holds the courier-row and pagination-placement
  rules and no tab rule.
- Site (t181 B, as Administrator): the list's HTML carries the two columns as hidden for a new user and shown for a
  user who saved them; the courier's three buttons and three selects are present; our payment, carrier, date and
  cash filters are present and each returns the right orders. t103 and t70 stay green.
- Browser check at 1440, 1024 and 390: one courier row at 1440, no tab broken inside a name, pagination equal to the
  Products list within 1 px.

### Slice 3: Paymob gone, notices checked

Criteria: AC-10. FR-014.

Files: `docs/release-pipeline.md` (the step that deactivates and deletes `paymob-for-woocommerce` where its folder is
found), t181 part C.

- Site (t181 C): the order list has no column or filter whose key or label names Paymob, and no Paymob notice.
- On staging, after the deploy: the order list shows no Paymob column, no WPML registration notice and no PayTabs
  notice (keys are set). Recorded as a scripted check, not as acceptance.

## Known limits

- A member of staff who already saved Screen Options keeps their own column choice; the new default reaches new users
  and users who never changed it.
- The confirmations are script-side, like WooCommerce's own. With script off, Cancel order still needs its reason on
  the server and the forward buttons still work; only the confirmation question is missing.
- The courier's three filters are the plugin's own and send the browser to the classic list address. Whether each
  returns results on the current order tables is recorded in slice 2; a filter that does nothing is reported, not
  repaired here.
- The courier's three bulk actions and its order preview are unchanged.
- Between 783 and 1247 px wide the order list scrolls sideways. The table is WooCommerce's own with the courier's
  columns; our table header has WordPress's size and padding, so it adds no width of its own.
- A next-step button keeps WordPress's own focus ring after a mouse press when the press does not submit (a
  confirmation answered Cancel, or Cancel order without a reason). The ring is WordPress core's `:focus` rule.
- On a phone the order list's top bar is tall: it holds some twenty controls, each at WordPress's 40 px phone height.

## Assumptions

- The order screen and list are WooCommerce's order tables screens (`woocommerce_page_wc-orders`), as specs/030 and
  063 already assume.
- The courier plugin stays at the version in `stack.lock.json` (4.5.7) until an upgrade follows
  `docs/stack-and-upgrades.md`.
