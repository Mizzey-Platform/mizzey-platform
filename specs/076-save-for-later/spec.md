# Feature Specification: save for later

**Feature Branch**: `076-save-for-later`

**Created**: 2026-12-12

**Status**: Approved for build

**Work type**: change request

**Input**: The owner's request of 12 December 2026 to let shoppers set a cart line aside and bring it back from
the cart page, with the Wishlist inside My Account for signed-in shoppers.

## Register trace [checked]

Save for later is a change request under MS-CHG-2026-028 with no Feature Register id.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| CART-01 to CART-07, CART-10 to CART-12 | P1 | The cart lines, actions, totals, stock check, empty cart and mini cart of 072 |
| CART-08 | P1-L | The cart's suggestions stay as drawn |
| CART-09, CART-13 to CART-16, CART-18 | P1 | The existing cart persists and joins before the saved lists join |
| CART-17 | P1-L | The guest Wishlist transfers separately |
| WISH-01 to WISH-07, ACCT-08 | P1 | The Wishlist of 015 opens inside My Account for signed-in shoppers (069 slice 8) |

## Open contract items

- Decision, 21 December 2026: built now, alongside the Stage 3 work and ahead of the change request's paperwork. It
  stays a change request (MS-CHG-2026-028) and reaches the client repository only with the stage-end release.

## Design

The closed board C1-Save-For-Later (14 December 2026) draws Save for later beside Remove, the Saved for later section
under the cart lines, its cards and actions, the signed-in Move to Wishlist, the price, availability, refused and
waiting states, the notices with Undo and the mini cart, in both languages. The board is the authority for the look.
What it draws, beyond the requirements below:

- The mini cart: with lines in the cart, one saved row pinned above the footer, the small box and "Saved for later (N)",
  which closes the drawer and opens the section. With an empty cart, the first two saved products in the box, each
  with its actions, and Undo inside the drawer after a removal; Start shopping shows at the foot of the empty drawer,
  under the saved box.
- The section folds at 12 saves: the first row shows, then "Show all N saved items" and "Show fewer".
- Under the section, the line "Saved items are kept for 180 days." for an account, or "Saved items are kept for 30
  days on this device." for a guest.
- While a saved action is in flight, the cart totals wait at 60% and the Checkout press is held until it ends. A move
  in flight shows the loader in that card's Move to cart, its links greyed and not pressable; other cards stay as
  they are.
- A refused move (not that many) turns the card's quantity into a stepper (140 by 52), capped at the saved quantity,
  with the sentence under the links; the shopper can choose a lower quantity and move it. A move where nothing more
  fits (the cart's line is sold individually or already at its maximum) has no lower quantity to choose: no stepper,
  only the sentence "Your cart already has as many of this item as it can take. It stays in your saved items."
- Without script, a refused move (not that many) comes back to the cart with `?mizzey_fewer=<id>`, and that card shows
  a quantity field (80 by 52, its label for screen readers only) beside Move to cart. With script, Move to cart posts
  the quantity typed there.
- A product no longer sold offers Remove only.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Save for later moves the whole cart line, with its options and quantity, below the cart. Only active lines count towards the cart, mini cart and checkout | FR-001 | provisional |
| AC-2 | A guest sees their saves in the same session. A signed-in shopper sees theirs on another device. Neither can read or change another shopper's saves | FR-002, FR-008 | provisional |
| AC-3 | Sign-in and registration each join the lists once. For the same product, variation and options the newest save supplies the quantity | FR-002 | provisional |
| AC-4 | A 51st distinct line drops the oldest with a note, including on merge. A signed-in shopper's line expires 180 days after saving, a guest's 30 days | FR-003 | provisional |
| AC-5 | A saved row shows current price and availability without a stock figure. An unavailable line stays saved with "Not available now" | FR-004 | provisional |
| AC-6 | Move to cart restores the chosen quantity once if the combined quantity passes the cart checks. On refusal the saved line remains | FR-005 | provisional |
| AC-7 | Remove affects only the chosen save. Undo restores it with its original expiry: it is offered for 5 seconds, longer while the notice has the pointer or the focus, and the server honours it for up to 120 seconds | FR-006 | provisional |
| AC-8 | Only a signed-in shopper can move a save to the Wishlist in My Account. An existing favourite appears just once | FR-006 | provisional |
| AC-9 | Every action answers in place in English and Arabic and gives the same result by form submission without script | FR-007 | provisional |
| AC-10 | A bad nonce, a cross-origin request or a request over either limit changes nothing. A retry records no duplicate outcome | FR-008, FR-009 | provisional |

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Setting a line aside (Priority: High)

1. **Given** one line in the cart, **When** the shopper chooses Save for later, **Then** the cart is empty and
   the saved line is still on the page with its options, quantity and expiry date.
2. **Given** the last saved line, **When** the shopper removes it, **Then** the section leaves the page, as the
   board hides it when empty, and Undo brings the line back.

### User Story 2 - Bringing a line back (Priority: High)

1. **Given** one unit in the cart and two saved with the same options, **When** the shopper chooses Move to cart,
   **Then** the cart holds three if allowed and the saved row leaves.
2. **Given** three cannot be supplied, **Then** both lines stay as they were and the shopper can try a lower
   quantity. If none is available, the row reads "Not available now" and offers no Move to cart until it is
   available again (owner review, 13 December 2026); Remove stays.

### User Story 3 - Signing in (Priority: High)

1. **Given** the same variation saved in English on the account and later in Arabic as a guest, **When** the
   shopper signs in, **Then** one row remains with the guest's quantity and save date.
2. **Given** that row, **When** the shopper chooses Move to Wishlist, **Then** the favourite appears in My Account
   and the saved row leaves. The active cart stays as it was.

### Edge Cases

- Two tabs restore the same save. Only one adds it to the cart.
- A failed move leaves the source intact. Signing out on a shared device leaves no account saves in the guest list.
- A product no longer sold stays removable. A temporary shortage can clear on the next view.
- Every saved action, its answer and the saved list's read run under one lock per cart session: the stored session
  is reloaded inside it and saved before it is released, so two tabs or a double tap never undo each other's cart.
  Limit: WooCommerce's own requests outside this feature (a page load, the Store API, a no-script post that WooCommerce
  goes on to handle) still save the session last-writer-wins, as they do without this feature.
- Limit: a guest's very first save whose answer is lost may leave that save unreachable (its new owner cookie never
  arrived). The cart page sends its actions one at a time, so its own saves never race each other.
- Limit: a guest who drops the owner cookie gets a new guest owner with the next save, so each such save starts a new
  list. The per-address write window (60 a minute) bounds how many can be made.
- The list's read writes nothing for a visitor with no saves (no session, no event). The mini cart's read is a glance:
  it shows "Back in stock" without using it up and leaves the merge note for the cart page. Reads have their own
  generous window, 120 a minute per network address, refused with HTTP 429 and `Retry-After`. WordPress answers a
  HEAD request with the GET handler, so a HEAD read is charged to the same read window as a GET read.

## Requirements

### Functional Requirements

- **FR-001**: Each cart line MUST offer Save for later beside Remove. Saving MUST move the whole line, reserve
  neither stock nor price and recalculate the cart and mini cart from active lines. The mini cart MUST link to
  the saved list with its count even when no active line remains.
- **FR-002**: Saves MUST belong to the account or to a guest key held in a first-party, HTTP-only cookie that lasts 30 days
  (longer than WooCommerce's guest cart session, so a guest who returns next week still finds them). After the usual cart merge
  on sign-in or registration, join the saved lists once, then clear the transferred guest saves. Match the same
  product, variation and supported options across languages. Keep the newest record in full for each match.
- **FR-003**: The list MUST show newest first with each expiry date. Discard expired saves 180 days after saving for an account and 30 days for a guest.
  After deduplication keep the newest 50 per shopper. If any older saves fall away, tell the shopper how many
  were dropped and why.
- **FR-004**: Each row MUST show the current unit price and availability, never a stock number. On a rise or drop,
  show the saved unit price on the same basis. Show "Back in stock" on a detected return and "No longer sold"
  for a delisted product. Keep Remove available in either case.
- **FR-005**: Move to cart MUST check the current price, purchasability, stock through 072's adapter and any
  active order cap. Validate the requested quantity together with any matching cart quantity before combining,
  asking the stock adapter once for each move. If the quantity fails, refuse with "Not that many are available.
  Choose a lower quantity." and give no number and no offered quantity. If nothing more fits beside the cart's line
  (sold individually, or the line already at its maximum), refuse with "Your cart already has as many of this item
  as it can take. It stays in your saved items." If availability cannot be confirmed,
  refuse with 072's "could not confirm" sentence. On any refusal keep the save. On success remove the save and use
  072's "Price changed" when the price differs from the saved one. A move of fewer than the saved quantity keeps
  the rest saved with its saved time, expiry and unit price.
- **FR-006**: Remove MUST offer Undo for 5 seconds (the store's standard; owner, 14 Dec), longer while the notice has the
  pointer or the focus, and the server MUST honour it for up to 120 seconds. Move to Wishlist MUST require sign-in, add or reuse the
  product or variation in 015's Wishlist and only then remove the saved line. The Wishlist entry keeps the exact
  options the shopper chose (the variation and every chosen attribute), so nothing has to be picked again (owner's
  ruling, 12 December 2026). Any View wishlist link MUST lead
  to `/my-account/wishlist/` (069). The guest's temporary Wishlist stays separate.
- **FR-007**: Every action MUST answer in place through `fetch`, update the affected lines, counts and totals,
  and announce the result to screen readers. Without script, a full POST MUST run the same checks. Translate
  every word and mirror the layout and reading order in Arabic, keeping amounts and quantities left to right.
- **FR-008**: Every write MUST check the nonce, same origin, ownership and bounded input on the server. Moves
  MUST be atomic and safe to retry. Use the shared database counter for each action on both paths, with 30 writes
  a minute per account or guest session and 60 per visitor network address (070 FR-000 and FR-005). Refuse the
  next request with HTTP 429 and `Retry-After`.
- **FR-009**: The store MUST count each outcome once.
- **FR-010** (owner, 22 December 2026, "where do I find them easily"): While a signed-in customer has something saved, the
  header's account menu and My Account's pills MUST show "Saved for later" with its number after Wishlist, leading to the
  list on the cart page, opened. With nothing saved there is no link. A guest reaches the list from the cart and the mini cart.

| English | Arabic |
|---|---|
| Save for later | احفظ لوقت لاحق |
| Saved for later | محفوظ لوقت لاحق |
| Move to cart | انقل إلى السلة |
| Remove | إزالة |
| Undo | تراجع |
| Move to Wishlist | انقل إلى المفضلة |
| Not available now | غير متوفر حاليًا |
| Back in stock | عاد إلى المخزون |
| No longer sold | لم يعد متاحًا للبيع |
| Price dropped | انخفض السعر |
| Price rose | ارتفع السعر |

**Analytics events**

`saved_list_viewed`, `cart_item_saved`, `saved_item_restored`, `item_moved_to_wishlist`, `saved_item_removed`,
`remove_undone`, `guest_saves_merged`, `saved_action_blocked`.

The mini cart reads the list again on each repaint; only its first read that succeeds after the drawer opens sends
`X-Mizzey-Mini: open` (the later ones send `1`), so each drawer open records one `saved_list_viewed`.

### Key Entities

- **Saved line**: account or guest session, canonical product and variation, selected attributes and supported
  line options, requested quantity, unit price when saved and time saved. Attributes follow the product's own names.

## Success Criteria

- **SC-001**: Saving the last active line leaves the saved list reachable and nothing to check out.
- **SC-002**: No failed or repeated move loses a line or adds it twice.
- **SC-003**: No saved action loads a new page with script running or reveals a stock figure.

## Delivery stage

Stage 3, by the owner's decision of 21 December 2026. The board C1-Save-For-Later is closed.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Compare visible states with the new board in English at 360, 390, 768, 1024, 1440 and 1920 wide where drawn. Measure and resolve differences with the owner |
| K-2 | Repeat in Arabic, right to left, with amounts and quantities left to right |
| K-3 | Every colour, size, space, radius and font comes from a token |
| K-4 | Every word is translatable and translated |
| K-5 | Check keyboard focus, announcements, touch in WebKit and reduced motion. No serious or critical axe-core finding |
| K-6 | Test ownership, retries, both limits and their reset. The cart, account, Wishlist and full suites pass |
| K-7 | Check real browser requests on staging in both languages, with and without script |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | Data and server actions with tests for expiry, eviction, stock, quantity, failed moves and request checks | No screen | None |
| 2 | The cart page list and actions, notices, Undo and mini cart link | New cart and mini cart frames required first | None |
| 3 | Merge on sign-in and registration, including duplicates and the limit note | New merge state | None |
| 4 | Move to Wishlist and the My Account link if drawn | New signed-in state and 069's Wishlist | None |

## Native coverage (M-4)

| Need | Native part used | Custom part, and why |
|---|---|---|
| The cart line, its options and quantity | WooCommerce cart (`WC_Cart`), its session and persistent cart | None |
| Quantity rules on a move | WooCommerce Store API `QuantityLimits` and sold-individually | None |
| Stock on a move and on the list | 072's stock adapter (`StockGateway`) | None |
| A line named the same in every language | `CartLines::key` (018) and WPML | None |
| Moving to the Wishlist | 015's Wishlist | None |
| Write limits | The shared database counter (`WindowCounter`) used by 070 | None |
| Saves kept apart from the cart, beyond its session | None: WooCommerce has no saved-for-later list | A table of saves and a short-lived table of answered requests |

## Assumptions

- The order cap follows 072. This change introduces no new cap.
- The expiry runs from the original save through a merge. A guest needs the same browser (the 30-day cookie) to retrieve it.
- Layout follows the board C1-Save-For-Later: a visible text action beside Remove on every line,
  the Saved for later section with its count directly under the cart lines, open on desktop and collapsed on phones,
  hidden when empty; a compact row with Move to cart as the primary action; never the word Wishlist on the cart control.
  Owner review, 13 December 2026: the section heading takes the Order summary heading's type at every width; below
  768 the order (and the reading order) is the cart lines, the order summary, then the saved section, while from 1024
  the section stays under the lines in their column; the Save for later Undo toasts live 5 seconds, the server's Undo.

- Fix round, 22 December 2026 (records):
  - Heading type: the board of 14 December, later than the review of 13 December, draws the section heading in the
    body type (Black) on a phone and at 21/30 in Arabic on a desktop, where the Order summary heading is 22/32. The
    board is followed; in English on a desktop the two headings match.
  - Reading order (16a): one DOM at every width, read as the cart lines, the order summary, then the saved section
    (the phone order above). In the mini cart the saved row follows the footer in the DOM (Checkout, then the saved
    row) and is drawn above the footer, as the board pins it.
  - Focus (16b): after a keyboard Save for later, or a keyboard Remove of a saved card, on the cart page, focus goes to
    that notice's Undo; after a keyboard Undo, to the restored line or card. Plain cart line removals keep cart part
    4's behaviour (the notice is the next Tab stop and focus does not move). A tap moves no focus and leaves no ring.
  - The notice stays at the bottom end of the screen, in the shared notice region (the 30 November ruling).
  - The mini cart keeps the refusal sentence and offers no stepper: its board draws only "Qty 2".
  - The notice words name the item: "[name] saved for later." and "[name] removed from your saved items.", each
    with Undo.
  - Motion (C1-Account-Motion-Additions 5.1, 5.2):
    - Save for later lifts the line and carries it to where it will be: it lands as a card where the box is open, and
      on the box's lid, which lifts 4, where the box is closed. The line's place closes and what is under it follows.
      Move to cart carries the card to its new line at the end of the cart while the box below moves down.
    - The page never scrolls by itself, for a save, a move, a removal or an Undo. What the shopper is looking at keeps
      its place on the screen while what is above it grows or shrinks. Where the place a picture goes to is out of view,
      the picture leaves toward it and fades by the window's edge. A tap moves nothing else; from the keyboard, focus
      goes to its place as before, and only a focus outside the window comes into view, by the least distance.
    - Everything that changes place does so in the same movement: a second waiting card keeps its waiting look and its
      own movement when the first answer lands, the box and its heading come in with the first saved item, and a box
      left empty closes over 320 ms. A long close may take longer, so that no frame steps over 24 px on the screen (at
      60 frames a second): the shortest time that does it, by what is seen of the way, and all that moves takes that one
      time, the order summary too. What starts or ends outside the window moves only over the part that is seen, and
      what is outside it at both ends (the footer under a long cart) does not move at all. The footer comes in from
      the window's edge, and goes out to it, under the lowest block that crosses it too, never over what the cart
      still shows. The cards and the places in the saved box always go their whole way, for a picture in the air follows them. Lines saved one after
      another close one after another, so their steps never add up. New words come in on the change's own time (340
      ms), never on a longer one. The place kept for a saved item shows its picture from the press to its card,
      at full strength even when the card it is measured from is not available.
      Between an empty cart and its first line the two headings are never both readable.
      The count rolls from the old number to the new one. The totals come back in a fade, a row of the summary that
      leaves closes, and a refusal's sentence makes its room. A picture not loaded yet travels with its tile.
    - In the drawer, the card shows at the press that it is working, and Move to cart takes it up to its line as the
      answer arrives. Remove closes the card's place and its Undo opens it. The foot is never blank. The answer is a
      notice over the drawer, clear of what is round it, which moves nothing. A drawer closed in mid-flight leaves
      nothing.
    - On the cart page the request goes with the press, for every action of a line or a saved card, and never depends on
      the motion. The cart is held from the press (busy, and Checkout waits for it), its motion is loaded when the page
      is idle or a pointer or the focus reaches the cart, and the answer waits for a slow one at most 1 second. If the
      motion fails, the change is made without it.
    - Reduced motion: only the changed row, the count and the notice fade (200 ms); every other row takes its place at
      once and nothing travels.
    - Limits. A motion that could not be loaded in that second is not shown: the cart is repainted in one step.
      The answer always comes all the same: the notice with its Undo, the words of a refusal, the note of the 50
      most recent, and the focus. A save
      pressed while an earlier change is still on its way waits for it, so another link followed in that time (not
      Checkout, which waits) can lose it, as before. In the drawer, the words of the answer wait for the motion's file,
      and the last saved card's removal changes to the empty state in one step. When a code goes the browser's own way
      (specs/072 FR-012) and that navigation is then stopped (Escape, or the browser's Stop), the cart stays busy until
      a reload. A Checkout that waited, went on and is stopped the same way keeps its waiting look until the next change
      is answered or the page is loaded again; pressed again, it goes on, after a change still on its way if there is one.
      While lines are saved one quickly after another, the footer can drop 186 to 340 px in one frame while it is below
      the window (it lands 2018 to 2151 px down the screen): it is never in view in a window under about 2100 px high.
      If the answer of Remove all lands while the list is still closing, Continue shopping jumps about 490 px while it
      fades. On an Undo the footer slides over the lines coming back. Continue shopping and the saved box can overlap
      while they come in from the edge.
  - Second fix round of the day. The options of a save are one list of label and value pairs at both ends, shown as
    "Colour: Beige". An Undo of Save for later puts the line back in its old place in the cart, on the page and in the
    mini cart. A name in a notice is shortened, and the sentence takes two lines at most. The 50 item note is a notice
    in the page's own region (without script, a note above the box). In the mini cart only the changed card waits.
  - Every Undo shows for 5 seconds (the owner's answer of 14 December). A notice stays while it has the pointer or the
    focus, so the server still honours an Undo for up to 120 seconds; the notice, not the server, ends the offer.

- Without script, Remove does not offer Undo: a full page load can outlast the 5 seconds, so the no-script form
  removes the save and returns to the cart (decided in slice 1).

### Open items

1. **Wishlist**. Settled 12 December 2026: the move keeps the chosen options (FR-006). Open: whether the board
   includes a link to My Account after the move.
