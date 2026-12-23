# Feature Specification: the cart screens

**Feature Branch**: `072-cart-screens`

**Created**: 2026-12-07

**Status**: Draft

**Work type**: requirement

**Input**: The owner's order for Stage 3 (3 December 2026: "nothing blocks us, let's work on Stage 3 and finish it")
and his build order of 7 December 2026 (the account first, then the cart, checkout, the order confirmed page, the order
emails and the invoice): the cart page and the mini cart, built to the closed boards C1-Cart-Desktop, C1-Cart-Phone,
C1-Cart-Arabic, C1-Cart-Widths and C1-Mini-Cart, on the function layer already built and verified in `018-cart`
(#452), `062-add-to-cart-stock` and `066-stage-2-shop-front` slice 12 (the mini cart).

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| CART-01 | P1 | S1 | Line items with image, name, variant, price, quantity |
| CART-02 | P1 | S1 | Update quantity |
| CART-03 | P1 | S1 | Remove item |
| CART-04 | P1 | S1 | Move to wishlist |
| CART-05 | P1 | S1 | Subtotal, discount, shipping, total breakdown |
| CART-06 | P1 | S1 | Coupon entry with clear success and failure messages |
| CART-07 | P1 | S1 | Free-shipping progress indicator, "add one more item to qualify" |
| CART-08 | P1-L | S1 | Cross-sell suggestions in cart |
| CART-10 | P1 | S1 | Stock re-validated against your ERP when the cart is viewed |
| CART-11 | P1 | S1 | Empty cart state with suggestions |
| CART-12 | P1 | S1 | Mini-cart in header |
| CART-18 | P1 | S1 | Merge conflicts resolved predictably: quantities combined, stock limits respected, prices re-validated |

Register stage S1 is the first release; the build plan delivers the cart page with Stage 3 (D-22). Stories: Functional
Specification MS-SPC-2026-032 v1.4, US-05-01 to US-05-09, the criteria that trace to the rows above. PBI: #306.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| CART-09 | P1 | Carts persist across devices: built and verified in 018; this spec only shows the result |
| CART-13 to CART-16 | P1 | The guest cart survives registration, sign-in, Google sign-in and a closed browser: built in 018; the page shows the drawn notes (frame F) |
| CART-17 | P1-L | The guest wishlist transfers: 015 |
| WISH-01 to WISH-07 | P1 | Move to wishlist lands in the wishlist inside My Account (owner's ruling, 7 December 2026) |
| ERP-03 | P1 | The stock source the cart asks: 012 and 062; the cart never shows a stock figure |
| NOTF-10 | P2 | The abandoned cart email: not contracted for launch (enhancement E2), not built here |

## Open contract items

- **OD-04** (working default, client_confirmed false): free delivery at two or more units, any mix. The client confirms
  the rule before launch. The cart shows whichever rule staff set.
- **Free delivery counts items or money.** BR-002 and CART-07 count items; the board and the chosen concept draw an
  amount. Escalated in the 1 December triage, not answered here: the board draws both forms (B1 to B4) and the page
  shows the sentence of the rule staff set, so neither reading is ruled out.
- **The guest cart window** (CART-16): 018 works with 30 days as the owner's default, client_confirmed false.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | The cart lists each item with its picture, name, options, price and quantity; the quantity can be changed and the item removed or moved to the wishlist | CART-01, CART-02, CART-03, CART-04 | provisional |
| AC-2 | The cart shows the subtotal, any discount, the delivery and the total | CART-05 | provisional |
| AC-3 | A code can be entered, with a clear message when it applies and when it does not | CART-06 | provisional |
| AC-4 | The cart shows how far the shopper is from free delivery, and when it is reached | CART-07 | provisional |
| AC-5 | The cart suggests other products, and the empty cart shows suggestions | CART-08, CART-11 | provisional |
| AC-6 | Stock is checked again when the cart is viewed; a line that cannot be supplied says so and checkout waits | CART-10 | provisional |
| AC-7 | The header holds a mini cart | CART-12 | provisional |
| AC-8 | When carts join, quantities are combined within stock and prices are checked again, and a changed price is shown | CART-18 | provisional |

Provisional: verified by automated tests; acceptance follows manual testing on staging and the client's approval.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - The cart page (Priority: High)

1. **Given** a cart with items, **When** the shopper opens the cart, **Then** they see "Your cart", each line (picture,
   full name wrapping, options, price with any struck old price under it, the unit price under a line of more than one,
   the quantity stepper, Remove, Move to wishlist), the free delivery line, "Add to your order", and the order summary
   with Checkout, as each width draws it (frame A, C1-Cart-Widths at 360, 768, 1024 and 1920).
2. **Given** no address is known, **Then** the delivery row reads "Worked out at checkout" and the total reads "Total
   before delivery"; with an address, the real price; "Free" when the rule gives it. The total never includes a guessed
   price.
3. **Given** an empty cart, **Then** "Your cart is empty", its sentence, Start shopping and "Popular now", a staff-picked
   list of products shown only while in stock (frame G).

### User Story 2 - Changing the cart in place (Priority: High)

1. **Given** a line, **When** the quantity changes, **Then** the line and the summary update in place, the old amount
   kept until the new one is back (A10); minus is disabled at one (A9).
2. **Given** Remove, **Then** the line leaves at once and a toast "<name> removed." with Undo sits 12 above the Checkout
   bar (E1); several removals in a row each keep their own Undo; Undo puts the line back where it was.
3. **Given** Move to wishlist, **Then** the line leaves and "Moved to your wishlist" offers View wishlist (E2).
4. **Given** a suggestion's "+", **Then** its card shows the tick and the new line appears at the end of the list (E3);
   a failed add returns the card to "+" with its sentence (E4); a failed change restores the old quantity with its
   sentence on the line (E5).
5. **Given** a slow answer, **Then** the drawn skeletons show after 300 ms (E6), the owner's loading look.

### User Story 3 - Codes (Priority: High)

1. **Given** "Have a code?", **Then** the field opens; Apply answers in place with the drawn states: applied, not found
   ("We could not find this code. Check it and try again. Your total has not changed."), expired, not for these items,
   used up, cannot be combined, and an automatic offer row (C1 to C5).

### User Story 4 - Lines that need attention (Priority: High)

1. **Given** stock checked again on view, **Then** a line over what can be supplied, out of stock, or that cannot be
   confirmed shows its drawn sentence; the shopper lowers or removes it; Checkout is held with its sentence (D1 to D8).
   No stock figure is ever shown ("Only a few left" at most).
2. **Given** a price that changed since the item was added, **Then** the line says so with both prices (D6; the
   board names D6 for this, D7 is the one notice above the lines).

### User Story 5 - Who is shopping (Priority: Medium)

1. **Given** a guest, **Then** one quiet line under Checkout: "No account needed. You can check out as a guest." and no
   prompt to sign in (F1). After signing in with a cart, the joined cart shows its drawn note (F2), and a quantity
   lowered when carts joined says so (F3).

### User Story 6 - The mini cart (Priority: High)

1. **Given** the header's cart, **Then** the mini cart follows C1-Mini-Cart (a 420 drawer from the end edge on desktop,
   a bottom sheet on the phone), with the free delivery box under "Your cart" and the delivery wording of User Story 1.

### Edge Cases

- Long names, long option lists, five-digit totals and twenty lines wrap inside their boxes; amounts keep their digit
  order; Arabic mirrors with prices, codes and quantities left to right.
- A line removed on another device disappears on the next answer without an error.
- A code that stops applying after a change (minimum not met) says so on the code row.

## Requirements

### Functional Requirements

- **FR-001**: The cart page MUST be the theme's own template on WooCommerce's cart, built from the storefront's
  components (header, product card for suggestions, notices, toasts, skeletons, stepper), in every drawn state (AC-1, AC-2).
- **FR-002**: Every action (quantity, remove, Undo, move to wishlist, add a suggestion, code) MUST answer in place
  through WooCommerce's Store API or the theme's own endpoint with the same server checks, with a full POST fallback
  without script (the owner's rule of 7 December 2026, no page loads).
- **FR-003**: Remove MUST be undoable from its toast for as long as the toast shows; several removals each keep their
  own Undo. "Remove all" (it says "Your cart is empty.", as C1-Notices) with one Undo is the owner's request: it sits in the list head beside the item
  count, away from Checkout (the owner, 8 December 2026), as the 14 December round draws it (C1-Cart-Phone,
  C1-Cart-Desktop). After its Undo the keyboard is back on "Remove all". In a toast and in the page's notices a long
  product name takes at most two lines, whole for a screen reader, so "removed" and Undo are always seen.
- **FR-004**: The free delivery line MUST read the rule staff set (items or amount) from 018's data, in the drawn forms
  B1 to B4, and nothing when no rule is set (AC-4).
- **FR-005**: The delivery row and total MUST follow the 1 December ruling: "Worked out at checkout" and "Total before
  delivery" until an address is known; never a guessed price (AC-2).
  Slice 4 (built): the summary says "Total" only when its Delivery row shows a price or "Free" (or nothing needs
  delivery); a zero rate only an out of stock line earned reads "Worked out at checkout" with "Total before delivery".
- **FR-006**: Stock MUST be checked again on every view through 018's `CartStock` and the adapter; Checkout is held
  while a line needs attention; no stock figure is shown anywhere (AC-6).
  Slice 4 (built): `CartAttention` gives each line one state (at the limit, too many, out of stock, not confirmed,
  price changed). At the limit comes from the stock source's answer (no more can be added) or from WooCommerce's
  "sold one at a time", never from WooCommerce's stock field (D-19), and is said without a figure: "You have reached
  the limit for this item", in Arabic on the cart and the mini cart "وصلت إلى الحد المتاح من هذا المنتج" (the cart
  boards' sentence, its own msgid with the context "cart"; the product page, Quick Look and the card keep "وصلت إلى
  الحد المتاح لهذا المنتج"). It only turns "+" off (D1) and does not hold Checkout; too many, out of stock and not
  confirmed hold it (D2, D3, D5): the button stays, marked unavailable, with "Check the marked items before you
  continue." under it in the summary and the bar (D8). An out of stock line is left out of the total and says "Not
  counted in your total" (D3); a code's share on that line comes off the discount rows, so Subtotal, the discounts and
  Delivery add up to the total. More than one line that needs the shopper makes one notice above the lines with a row
  per item, linked to its line on the cart page and to the product's page in the mini cart (a lowered row by its
  product or variation, not its name), with no Close (D7, cart page and mini cart; the mini cart lists no rows for
  lowered lines, the cart page does, the owner's ruling of 21 December 2026); a lone line says it on its line only (as C1-Cart-Desktop D7 draws), and a single removed item
  (D4) or lowered quantity (F3) has its own notice. An item WooCommerce removes because its product changed since it
  was added is said the same way: named in the grouped notice, or alone in its own ("Mug changed since you added it and
  was removed from your cart."), never lost behind another message. A dropped item is told once, on the cart page or
  the checkout: it is kept in the shopper's session apart from WooCommerce's notices, so a page fetched ahead, a
  script's request or another page never uses it up; a change made on the open cart page says it in its answer. It goes
  when the cart is emptied or the item is added again. A product deleted for good is said without its name. The
  mini cart does not say it (its boards have no place for it). A quantity lowered when the carts joined (F3) is kept and
  told the same way, by name, until its line leaves the cart or the cart is emptied. Closing a notice leaves the page as a cart without one.
  WooCommerce's own notices never stack: of several,
  an error is shown first, then an Undo, then the last said; beside any of the notices above only an error or an Undo
  stays.
  An arrival after adding says "Added to your cart" in the Indigo tile with no link, as the shopper is on the cart
  (C1-Notices draws "View cart" on other pages), with or without script, and gives way to any other notice. The lines
  follow the notice at the grid's own gap. WooCommerce's own "not in stock" error is not shown beside them.
  The line states are worked out on every read, the Store API's too (its own stock check stops before
  `woocommerce_check_cart_items`), without a notice. A held Checkout leads nowhere: the mini cart's has no address
  while held (still in the keyboard's order, told why), and a held cart that opens the checkout's address goes back to
  the cart page.
- **FR-007**: A price changed since the item was added MUST be detected and shown on the line with both prices; when
  carts join, quantities are combined within stock and the lowered quantity is said (AC-8). This detection is new
  (not in 018).
  Slice 4 (built): the price is kept on the line when added (filled on first view for older lines) and compared with
  the price now, in the price shown to the shopper (D6); the price kept on a line is common to every language's
  line, so a language switch keeps one item one line (018). The joined cart says "Your saved cart and the items you just
  added are together here." once, after sign-in, when nothing was lowered (F2); a guest sees the quiet line under
  Checkout (F1). When the checkout says the joined carts (`joined()`), the cart page's F2 note is cleared with it, so
  it is not said twice; an emptied cart clears it too.
  The owner's rulings of 21 December 2026: a quantity a Store API read lowers (the mini cart, a change in place) is
  said once with the F3 sentence ("We lowered the quantity of ... to what is available."), never with a stock figure
  (U3); a changed price, once shown on the cart page, its fragment or the mini cart, becomes the line's price, so the
  sentence and the notice clear on the next view (C9); where the frames word D5 and D6 differently, the wording most
  frames draw is used ("We could not confirm that this is in stock. Please try again in a few minutes." and "The price
  changed from %1$s to %2$s since you added it.").
- **FR-008**: "Popular now" MUST be a staff-picked list kept by staff in the admin, shown only while in stock, with no
  automatic ranking (1 December ruling). The list's admin screen is new.
- **FR-009**: Suggestions ("Add to your order") MUST come from 018's `CartSuggestions` (the staff's related products)
  and use the built product card (AC-5). A product that cannot be bought now (out of stock, not published, no price) is
  not suggested, and the section is not drawn when none is left.
- **FR-010**: The mini cart MUST follow C1-Mini-Cart in its drawn states; its note takes the wording the final board
  draws, "Delivery and any code are worked out in the cart." ("يُحسب التوصيل وأي كود في السلة."), not the 1 December
  wording (the owner's ruling of 21 December 2026: the board wins) (AC-7).
  Status (slice 4): met. The drawn line states, the grouped notice, the held Checkout and its sentence are built as
  the 14 December frames draw them, and the note reads as the board draws it.
- **FR-011**: Every word MUST be translatable and translated, in the board's words; new sentences not already in the
  shop are drafts for the owner.
- **FR-012**: Limits and checks on every cart action (rate per session and per network address through the shared
  database counter), so the cart cannot be used to probe stock or codes (the owner's launch security rule, 3 December).
  The code on the cart page, 23 December 2026:
  - A code refused (400) or over the limit (429) answers the cart page's own apply and remove requests
    (`X-Mizzey-Cart`) as a 200 that says so in `mizzey_refused`, with the same words and Retry-After, so the browser
    writes no failed request in its console. A session that ran out and every other caller keep their status.
  - Apply and Remove hold the cart from the press: the button waits, the totals stay as they are and Checkout waits.
    A Checkout pressed meanwhile, for a code or any other change, wears the same waiting look (the loader, busy)
    until the page goes. A code that is not applied keeps the shopper on the cart: Checkout is at rest again, the
    refusal is said under the code field and the field has the focus.
  - The code's script comes as a pointer or the focus reaches the code box. Lost, or 1 second late after a press,
    the same press goes the browser's own way (WooCommerce's form or link), and the cart stays held until the page
    goes.

### Key Entities

- **Cart line**: product, options, quantity, the price when added (new, for FR-007), the stock answer.
- **Popular now list**: an ordered list of product ids kept by staff.

## Success Criteria

- **SC-001**: No cart action loads a new page when script runs.
- **SC-002**: The total shown never includes a delivery price that was guessed.
- **SC-003**: No shopper ever sees a stock figure.
- **SC-004**: Every cart screen matches its board within the measured tolerances of K-1 and K-2.

## Native coverage

| Need | Native | Gap and how it is closed |
|---|---|---|
| The cart page | WooCommerce's Cart block and its page-cart template | Not used: no "Saved on offers" row, no 1 December delivery wording, delivery priced for the shop's own location before an address, no staff-picked "Popular now". The theme's `mizzey/cart` block in its own page-cart template, on WooCommerce's cart, totals, cart form and remove address |
| Lines, quantity, remove | WooCommerce's cart and its cart form | Used as they are, with their nonce |
| Suggestions | Related products (upsells) set by staff | 018's `CartSuggestions`, reading the original's in the shopper's language |
| Popular now | None | A small screen under WooCommerce, with WooCommerce's own product search field |

## Delivery stage

Contractual stage: S1, delivered with Stage 3 (D-22). Engineering timing: after 069, December 2026.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Each screen is compared with its board at 360, 390, 768, 1024, 1440 and 1920 wide where drawn, in English; differences are measured and listed, and each is fixed or recorded as accepted by the owner |
| K-2 | The same in Arabic against C1-Cart-Arabic; numbers, codes and prices stay left to right |
| K-3 | Every colour, size, space, radius and font comes from a token |
| K-4 | Every word is translatable and translated |
| K-5 | Accessibility (D-21): no serious or critical axe-core finding; keyboard use with a visible focus; no focus ring or stuck highlight after a tap (tested in WebKit with touch); motion respects reduced motion |
| K-6 | The tests of 018, 062 and the mini cart's pass; the full suite passes |
| K-7 | Checked in a real browser on staging through the requests a browser makes, both languages |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | The cart page: lines, summary, delivery wording, empty state with Popular now | A, G; C1-Cart-Widths | #306 |
| 2 | Changing in place: quantity, remove with Undo, move to wishlist, suggestions | E1 to E6 | #306 |
| 3 | Codes | C1 to C5 | #306 |
| 4 | Lines that need attention, price changed, who is shopping (built) | D1 to D8, F1 to F3 | #306 |
| 5 | The free delivery forms and the mini cart (built; the failed-picture tile left) | B1 to B4, C1-Mini-Cart | #306 |

Slices 2 to 5 need 1.

## Assumptions

- The board is the authority for look and content (GOVERNING, 25 November 2026); the 1 December cart brief's calls
  (names wrap in full, the unit price under a line of more than one, "You have free delivery", toasts 12 above the
  Checkout bar) are drawn on the board and stand.
- No cap of ten per order now (the owner: "yes, later").

### Open items

- **Slice 4, not answered by the board** (for the owner): the D7 rows use the full product name (the board shows
  short names and there is no short-name field); an out of stock line is left out of the subtotal and total, but a
  per-item code still counts it in WooCommerce's total, so the summary takes that line's share off its discount rows
  (the free delivery threshold no longer counts it, slice 5); F2 is not shown beside another notice. The Arabic board
  was not measured in this slice.
- **Slice 5 (built)**: the box draws B1 to B4 from `FreeShippingProgress` (the amount or items rule, its
  share of the minimum, reached, or nothing), above the lines on a phone (8 under the head) and in the summary from a
  tablet up (16 under "Order summary"; the tablet placement is not drawn and is the builder's choice). It counts the
  lines the total counts: an out of stock line counts towards no minimum, and a free rate only it reaches reads
  "Worked out at checkout". A change moves the fill and the van from where they were; the tick pops only when a change
  reaches free delivery. Not answered by the board (for the owner): the cart boards draw the box in Tint (#EEF1FA),
  the mini cart keeps #F1F4FB (the owner's comment 19); the mini cart note reads as the final board draws it,
  "Delivery and any code are worked out in the cart." (FR-010 met, the owner's ruling of 21 December 2026); the mini
  cart draws no items form (its board shows two forms). The mini cart (C1-Mini-Cart, 14 December round) reads the
  same line states from the Store API (`extensions.mizzey.attention`: each line's state, the price a changed line was
  added at, and whether Checkout is held): the grouped notice under the head, a line's sentence under its stepper, an
  out of stock line dimmed with "Not counted in your total" and left out of the subtotal, and Checkout held with the
  sentence under the buttons (the delivery note is not shown while held). The round's frames draw the lines with a 72
  tile, line totals and no remove control, unlike the main C1-Mini-Cart frames; the built line layout is kept (for the
  owner). The notice's rows are drawn as the board draws them (a 4 by 4 Muted dot 8 before each name, rows 24 high,
  the underline 3 below the name), inside the D-21 style budget of the term pages. Left: the 19 December failed-picture tile ("Picture not available"), drawn on
  C1-Cart-Desktop for the cart, the mini cart, the order summary and Order confirmed, which no slice yet owns.

1. **"Remove all"** with one Undo: settled by the owner on 8 December 2026, in the list head beside the item count; drawn in the
   14 December round.
2. **Free delivery, items or amount**: settled by the owner on 8 December 2026 for the build: both drawn forms are
   built and the page shows the rule staff set; the local preview and staging use the amount (EGP 1,000, as the
   announcement bar says). The launch rule stays the client's to confirm (OD-04); the register rows count items.
