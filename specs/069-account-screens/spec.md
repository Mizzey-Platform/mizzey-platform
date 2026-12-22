# Feature Specification: the account screens

**Feature Branch**: `069-account-screens`

**Created**: 2026-12-03

**Status**: Draft

**Work type**: requirement

**Input**: The owner's order for Stage 3 (3 December 2026: "nothing blocks us, let's work on Stage 3 and finish it"),
item 2 of the Stage 3 screens: My Account, the hub and its inner pages, built to the closed boards C1-Account-Phone
and C1-Account-Desktop, on the function layer already built in `022-my-account` (#308), `010-order-status-model`,
`023-invoice` and `030-order-management`.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ACCT-01 | P1 | S1 | Dashboard overview |
| ACCT-02 | P1 | S1 | Profile details, editable |
| ACCT-03 | P1 | S1 | Change password |
| ACCT-04 | P1 | S1 | Address book: add, edit, delete, set default |
| ACCT-05 | P1 | S1 | Order history list |
| ACCT-06 | P1 | S1 | Order detail view with full breakdown |
| ACCT-07 | P1 | S1 | Order tracking |
| ACCT-08 | P1 | S1 | Saved wishlist |
| ACCT-12 | P1-L | S1 | Download invoice |
| ORD-01 | P1 | S1 | Pending Payment |
| ORD-02 | P1 | S1 | Payment Failed |
| ORD-03 | P1 | S1 | Confirmed |
| ORD-04 | P1 | S1 | Preparing |
| ORD-05 | P1 | S1 | Shipped |
| ORD-06 | P1 | S1 | Out for Delivery |
| ORD-07 | P1 | S1 | Delivered |
| ORD-08 | P1 | S1 | Cancelled |
| ORD-12 | P1-L | S1 | Refunded, fully or partially, using the standard WooCommerce refund states |
| ORD-13 | P1 | S1 | Delivery Failed / Returned to Origin |

Stories: Functional Specification MS-SPC-2026-032 v1.4, US-10-01 to US-10-05, US-09-04 to US-09-06 and US-08-04, the
criteria that trace to the rows above. PBIs: #308 (ACCT), #248 (ORD), #307 (tracking).

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ORD-14 | P1-L | COD Collected, Awaiting Remittance: staff and accounting only; the customer sees Delivered (010, DQ-05) |
| ACCT-09, ACCT-11, ACCT-13 | P1-L S2 | Reorder, notification preferences, the deletion request: the second release, not drawn, not built here |
| ACCT-10, ORD-09 to ORD-11 | DEF | Returns from the account: deferred; the hub has no returns entry |
| AUTH-05 | P1 | An unconfirmed account's notice on the hub follows 068 (open item 3 there): the code, not a link |
| ADM-92 | P1-L | The invoice document is 023's; this spec only offers it from the order |
| WISH-01 to WISH-07 | P1 | 015's wishlist, unchanged: slice 8 shows a signed-in customer's list inside My Account; a guest's temporary list (WISH-03) stays on the storefront page. The list's own look is the C1-Wishlist boards' |

## Open contract items

- None in `docs/scope/open-items.json` touches these ids.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | A signed-in customer sees an overview of their account: their latest orders with status, and routes to every section | ACCT-01, ACCT-08 | provisional |
| AC-2 | Profile details and the password can be changed; the current password is required to change it. An account made with Google that has no password sets one with "Set a password", without a current one | ACCT-02, ACCT-03 | provisional |
| AC-3 | Addresses can be added, edited, deleted and set as default | ACCT-04 | provisional |
| AC-4 | The customer's orders are listed with number, date, status and total, and each opens a full breakdown | ACCT-05, ACCT-06 | provisional |
| AC-5 | An order shows its status in the register's states, never shows a failed or returned order as delivered, and shows each refund and the net paid | ORD-01, ORD-02, ORD-03, ORD-04, ORD-05, ORD-06, ORD-07, ORD-08, ORD-12, ORD-13 | provisional |
| AC-6 | An order can be tracked from the account, and without signing in by order number and email | ACCT-07 | provisional |
| AC-7 | A paid order's invoice can be downloaded from the order | ACCT-12 | provisional |

Provisional: verified by automated tests; acceptance follows manual testing on staging and the client's approval.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - The hub (Priority: High)

1. **Given** a signed-in customer with orders, **When** they open My Account, **Then** they see the greeting, one
   status line, the latest order as a card (number, date, status label, timeline, thumbnails, total as charged, View
   order, and Track your parcel while it is not delivered), two more recent orders, All orders, then the routes and
   Sign out, as ac-dashboard draws it on each width.
2. **Given** a new customer with no orders, **When** they open the hub, **Then** the empty orders block with Start
   shopping leads, and each route shows its empty summary (ac-dashboard new_customer).
3. **Given** a visitor who is signed out, **When** they open the account address, **Then** they see the sign-in page
   of 068, with no return line (ac-dashboard signed_out).

### User Story 2 - Orders and one order (Priority: High)

1. **Given** a customer's orders, **When** they open Orders, **Then** each order is one card linking to the order,
   newest first, ten to a page with the numbered pagination when there are more (ac-orders).
2. **Given** an order in any customer status, **When** it is opened, **Then** its label, line and timeline are the
   ones ord-status-labels and ord-status-timeline draw for that status; Pending payment and Payment failed have no
   timeline; Cancelled and Returned to origin end the line; COD Collected reads Delivered.
3. **Given** a shipped order, **Then** the tracking block shows the number (left to right, selectable), the carrier's
   latest status, and Track your parcel, which opens the carrier's page and says so; before shipping it shows only the
   line that a number appears once the order is handed to the carrier.
4. **Given** a refunded order, **Then** the summary keeps every amount as charged, then one row per refund and Net
   paid.
5. **Given** a paid order, **Then** Download invoice is offered; an unpaid, failed or cancelled order says only "The
   invoice isn't available yet." or offers nothing, as 023 decides.
6. **Given** another customer's order, **Then** the page reveals nothing about it (sy-sign-in-required
   not_permitted); signed out, the order address asks to sign in and returns to the order.

### User Story 3 - Track without signing in (Priority: High)

1. **Given** the tracking page, **When** a visitor enters an order number (with or without #) and the order's email,
   **Then** the order's label, timeline and tracking block are shown, and nothing else: no items, addresses or payment.
2. **Given** a lookup that matches nothing, **Then** one notice is shown that never says whether the number or the
   email exists, and the fields keep what was typed.

### User Story 4 - Addresses (Priority: High)

1. **Given** the address book, **Then** the default comes first and tagged, the others in the order added, each with
   Edit and Delete, and one Add an address (ac-addresses).
2. **Given** Delete, **Then** a dialog (a sheet on the phone) asks once and says that past orders keep their address;
   deleting the default says no default remains until one is chosen.
3. **Given** Save, Delete or a change of default, **Then** the book shows one success notice above the list.

### User Story 5 - Profile and password (Priority: High)

1. **Given** Profile and password, **Then** four cards stand on the page, each its own form: Personal details (first
   name, last name, display name) and Sign-in details (email, phone) each with its own Save, Emails from Mizzey with
   one switch saved as it is pressed, and Password with its own Save (ac-account-details, ac-password).
2. **Given** a wrong current password, **Then** only that field carries a message and is emptied; the new password and
   its confirmation keep their values.

### User Story 6 - The account menu and the Wishlist in My Account (Priority: High)

The owner's rulings of 7 December 2026, after trying the hub: the account should feel like one place, and signing out
should be easy to reach.

1. **Given** a signed-in customer on a desktop width, **When** they choose the account control in the header, **Then**
   a small menu opens under it, in the header's More list style: their first name (or "My account" when none is
   known), then Overview, Orders, Addresses, Wishlist, Profile, and Sign out, the current section marked.
2. **Given** the menu open, **When** they press Escape, choose outside it or change page, **Then** it closes, and
   Escape returns focus to the account control.
3. **Given** Sign out in the menu, **Then** the customer is signed out as the hub's Sign out does (WooCommerce's
   sign-out address with its nonce) and lands on the home page in their language. The link never
   carries the staff sign-in address, as WordPress's own would (specs/070 FR-001a).
4. **Given** a signed-in customer, **When** they choose the Wishlist pill, the header's heart or the phone's Wishlist
   tab, **Then** their list opens inside My Account: the member card, the section pills with Wishlist current, the
   breadcrumbs on desktop and the inner title, with the list itself as the wishlist draws it.
5. **Given** a guest, **Then** the heart and the Wishlist tab open the storefront wishlist page as today, and the
   account control is a plain link to sign in, with no menu.
6. **Given** a phone width, **Then** the Account tab still opens My Account; the menu is a desktop control.

### Edge Cases

- Long product names, long addresses, eight-line orders (three thumbnails and "+5"), five-digit totals and the longest
  status name wrap inside their boxes; amounts keep their digit order (long_content states).
- A carrier status that is stale, missing or not mapped reads "Unknown at the moment" and never moves the timeline.
- An order placed in one language and viewed in the other shows the viewer's language.
- Arabic: the same design mirrored; order numbers, tracking numbers, emails, phones and prices stay left to right.

## Native coverage

| Need | Native mechanism | Verdict |
|---|---|---|
| Account pages, endpoints, the view-order permission | WooCommerce My Account endpoints | Native: kept as routes; the screens are replaced by the storefront's own components, as the board says ("Not WooCommerce's My Account") |
| Profile and password save | `save_account_details` | Native, one handler; each card posts it with its own Save |
| Tracking without signing in | `[woocommerce_order_tracking]`, `form-tracking.php` | Native lookup; the label, timeline and tracking block are additions |
| Address book, progress, shipment fields | 022 (`AddressBook`, `AccountPages`), 021 | Built; presented here |
| Status labels and their order | 010 | Built; presented here |

## Requirements

### Functional Requirements

- **FR-001**: The hub MUST present ac-dashboard's states as drawn, built from the storefront's components (header,
  page head, order card, status label, timeline, route tiles), not WooCommerce's menu column (AC-1).
- **FR-002**: The section links (ac-navigation) MUST be the member card and the section pills the frames draw, on
  every width, with the current item marked, and no returns entry (AC-1). The board's note says "side list"; the drawn
  frames show the pills, and the drawing wins (the board is the authority, 25 November 2026; recorded 7 December
  2026).
- **FR-003**: Orders MUST be listed as cards, newest first, ten to a page, with sf-pagination only when there are
  more (AC-4).
- **FR-004**: One map from order status to customer label, line and timeline step MUST serve the hub, the orders list,
  the order and the tracking page, following 010's status model: COD Collected shows as Delivered; Delivery Failed shows
  as Returned to origin and never as Delivered; On hold, which the boards do not draw, shows as Pending payment (AC-5).
- **FR-005**: The order page MUST show the summary as charged (items at the prices charged, the breakdown, each refund
  with its date, Net paid), the delivery address, the payment method and the invoice block (AC-4, AC-5, AC-7).
- **FR-006**: The tracking block MUST show the tracking number and the carrier's latest status from 021's shipment
  fields, and a labelled link to the carrier's page; no courier name, phone, map or delivery time (AC-6).
- **FR-007**: Payment failed MUST offer one action, Try the payment again, using WooCommerce's order-pay route (AC-5).
- **FR-008**: The tracking page MUST accept the order number with or without "#", match on the order's billing email
  case-insensitively, show one identical notice for every failed lookup, and keep the native lookup's rate limit or
  add 10 lookups per network address in 15 minutes if there is none (AC-6).
- **FR-009**: The address book MUST be presented as drawn, with the add and edit form as a focused inner page using
  050's Egyptian address fields and dependent selects (AC-3).
- **FR-010**: Deleting the default address MUST NOT make another address the default; the book has no default until
  the customer chooses one (owner rule of 20 October 2026, drawn on the board). This replaces 022's behaviour, where the
  first remaining address became the default (AC-3).
- **FR-011**: Profile MUST be the cards drawn on C1-Profile-Reorganised (D-41, 13 Dec): Personal details, Sign-in
  details, Emails from Mizzey and Password, each saving on its own with its own Save, quiet until that card changes,
  and the saved moment 5.4 per card. The server takes only the posted card's fields. "Set a password", without the
  current one, for an account made with Google that never set one; "Change password" opens in place otherwise. One
  switch for news emails, recorded as consent. The first and last name are required on Personal details. The display
  name kept with its hint; the email change step is 068 slice 5's and is kept as it is (AC-2). No phone sign-in
  wording (D-42).
- **FR-012**: Every word MUST be translatable and translated, in the board's words (FIX-04).
- **FR-013**: On desktop widths a signed-in customer's header account control MUST open a menu built from the header's
  More list (its popover, look and behaviour, no new design): the first name or "My account", the six section links
  in the pills' words and order, the current one marked, and Sign out through WooCommerce's sign-out address with its
  nonce. It is a button that names what it opens and says whether it is open, closes on Escape (focus back on the
  button), on a choice outside it and on every page change (071), and shows no ring after a tap. Signed out, the
  control stays a link to sign in; on the phone the Account tab is unchanged (AC-1). A seventh link, Saved for
  later, follows Wishlist only while something is saved (specs/076 FR-010).
- **FR-014**: A signed-in customer's wishlist MUST open inside My Account at its own account address
  (`/my-account/wishlist/`, a WooCommerce account endpoint), in the account's inner layout with Wishlist current; the
  header's heart, the phone's Wishlist tab and the pill lead there when signed in, and the storefront wishlist address
  sends a signed-in customer there (a temporary redirect that keeps nothing private in the address). A guest keeps the
  storefront page and its temporary list (015, WISH-03); signed out, the account address asks to sign in and returns to
  the list. The list's content and actions are 015's, unchanged (AC-1). Moving an item to the cart follows
  C1-Motion-Moments 4.8 (final round, 19 December 2026): the card stays while its picture lifts, flies and lands
  (0 to 800 ms), the cart's count changes once as it lands, and at 800 ms the card's place shows the confirmation
  ("Moved to your cart", the product, View cart); the grid does not close up and no notice comes. Reduced motion
  shows the final state at once. Ruling of 21 December 2026 (D-45): the lift (0 to 200 ms) starts at the press; the
  flight waits for the server's answer (400 ms from the answer, or from the lift's end if the answer came first); a
  refusal settles the picture back into the card with no flight and shows the reason. Also 21 December (D-45): the
  address book's Arabic phone field puts the number 16 inside next to +20 (16/24, tabular figures), its alert icon
  16 from the right clear of the number and the error icon 2 down; Order details, Order confirmed and the hub's
  thumbnails take the failed-picture tile of 066 FR-007 at the picture's size.

### Key Entities

- **Customer status view**: the label, its line, the timeline steps reached and how the line ends, derived from the
  order's status and 010's first-entered dates. Not stored.

## Optional safeguards (not owed)

- None.

## Future or Option C items (not built)

- Reorder, notification preferences, the deletion request (second release); returns from the account (deferred).

## Success Criteria

- **SC-001**: No failed or returned order is ever shown as delivered, on any account screen or the tracking page.
- **SC-002**: A failed tracking lookup reveals nothing about whether the order or the email exists.
- **SC-003**: Every account screen matches its board within the measured tolerances of K-1 and K-2.

## Delivery stage

Contractual stage: S1, delivered with Stage 3 (D-22). Engineering timing: after 068, December 2026.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Each screen is compared with its board at 390 (and 360 where drawn), 1440 and 1920 wide, in English; differences in order, spacing, type, colour and states are measured and listed, and each is fixed or recorded as accepted by the owner |
| K-2 | The same in Arabic, right to left, against the Arabic frame where drawn, otherwise the mirror; numbers, emails, phones and prices stay left to right |
| K-3 | Every colour, size, space, radius and font comes from a token |
| K-4 | Every word is translatable and translated |
| K-5 | Accessibility (D-21): no serious or critical axe-core finding; keyboard use with a visible focus; no focus ring or stuck highlight after a tap (tested in WebKit with touch); motion respects reduced motion |
| K-6 | The tests of 022, 010, 023, 015 and 030 (t63, t51, t56, t70 and the invoice checks) pass, except the t63 check of FR-010, which is rewritten; the full suite passes |
| K-7 | Checked in a real browser on staging through the requests a browser makes, both languages |

### The slices, in order

| # | Slice | Boards (states) | PBIs |
|---|---|---|---|
| 1 | Status label and timeline components and the one status map | C1-Account-Phone and -Desktop (ord-status-labels, ord-status-timeline), C1-Order-Status-Icons | #248 |
| 2 | The hub and the section links | ac-dashboard, ac-navigation | #308 |
| 3 | Orders list | ac-orders | #308 |
| 4 | One order: status, tracking, summary, refunds, invoice | ac-order-detail | #308, #307 |
| 5 | Track your order without signing in | ac-tracking | #307 |
| 6 | Addresses, with FR-010 | ac-addresses | #308 |
| 7 | Profile and password | ac-account-details, ac-password | #308 |
| 8 | The header account menu and the Wishlist in My Account | The header's More list (C1-Global), ac-navigation, C1-Wishlist | #308 |

Slices 2 to 5 need 1. Slice 7 needs 068 slice 5. Slice 8 needs 2 and 071 slices 1 and 3 (merged).

### Slice 1: status components

- **Rows**: ORD-01 to ORD-08, ORD-12, ORD-13. **FRs**: FR-004. Test first: every status maps to its drawn label, line
  and end of line; COD Collected to Delivered; Delivery Failed never to Delivered; On hold to Pending payment.

### Slice 2: the hub

- **Rows**: ACCT-01, ACCT-08. **FRs**: FR-001, FR-002. The unconfirmed notice as 068 open item 3 settles it.

### Slice 3: orders list

- **Rows**: ACCT-05. **FRs**: FR-003. Only the customer's own orders (US-10-01).

### Slice 4: one order

- **Rows**: ACCT-06, ACCT-07, ACCT-12, ORD-12, ORD-13. **FRs**: FR-005, FR-006, FR-007. Every drawn state, with orders
  made by the tests in each status.

### Slice 5: tracking page

- **Rows**: ACCT-07. **FRs**: FR-008. Test first: the same notice for a wrong number, a wrong email and both.

### Slice 6: addresses

- **Rows**: ACCT-04. **FRs**: FR-009, FR-010. Test first: deleting the default leaves no default and WooCommerce's
  copy as it is.

### Slice 7: profile and password

- **Rows**: ACCT-02, ACCT-03. **FRs**: FR-011. Test first: each card saves only its own fields; empty names are
  refused on Personal details; "Set a password" saves without a current password and the password signs in, quotes
  and backslashes included; the news switch records consent only for on or off.

### Slice 8: the account menu and the Wishlist in My Account

- **Rows**: ACCT-01, ACCT-08. **FRs**: FR-002, FR-013, FR-014. Test first: signed in, the menu lists the six sections
  (and, only while something is saved, a seventh, Saved for later: specs/076 FR-010) and Sign out, marks the current one, closes on Escape with focus back and on a page change, and Sign out signs out;
  signed out there is no menu; the heart, the tab and the pill open `/my-account/wishlist/` inside the account layout
  with Wishlist current; the storefront address sends a signed-in customer there and leaves a guest's list where it
  is; both languages, Chromium and WebKit with touch at 390 and 1440. The owner sees the menu before the merge.

## Assumptions

- The board is the authority for look and content (GOVERNING, 25 November 2026); the wireframe brief of 2 December
  only fills behaviour the board leaves silent.
- On hold (WooCommerce's own state, kept by 010) is not drawn; it reads Pending payment, the nearest drawn state.
- Ten orders a page, as the board's paging state draws ("Showing 11-20 of 37 orders").
- The hub's member card and Language row are drawn on the board; the Language row presents D-31 as built.
- The invoice for a cancelled or returned order follows 023 as built: none, and no Invoice action.
- The account menu and the Wishlist inside My Account are the owner's rulings of 7 December 2026 on the account
  screens (ACCT-01, ACCT-08): ways into the contracted sections, not a new feature, and not charged. The menu reuses the
  drawn More list, so no design round is needed; the owner sees it before the merge.
- Sign out, from the menu or the hub, lands on the home page (22 December 2026): a customer who has just signed out is
  not asked to sign in again. It was WooCommerce's default, the sign-in page.

### Open items

1. **FR-010 reverses a built fix.** 022's review (analysis item 1) made the first remaining address the default when
   the default is deleted. The board, citing the owner's rule of 20 October 2026, draws the opposite. The board wins;
   the checkout then preselects no address until one is chosen, which the checkout spec carries.
