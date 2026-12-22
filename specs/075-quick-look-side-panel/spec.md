# Feature Specification: the Quick Look side panel

**Feature Branch**: `075-quick-look-side-panel`

**Created**: 2026-12-12

**Status**: In progress. Slices 1 (2026-12-20), 2 (2026-12-21) and 3 (2026-12-21) built, awaiting review

**Work type**: recorded gift (D-26)

**Input**: The owner's choice on C1-Quick-Look-Options, "The side panel is chosen. Alternative 1 is the design."
The chosen frames are the default look: a drawer on desktop and a bottom sheet on the phone. The centred Quick
Look of `066-stage-2-shop-front` slice 11 is kept beside it as a store setting (owner ruling, 21 December 2026). After an add, the same panel becomes the mini cart of `072-cart-screens`.

## Register trace [checked]

Quick Look is the owner's recorded gift (D-26, 1 November 2026). No register row names the preview. This redraw
has no obligation id or PBI of its own and changes no row's scope or acceptance. The rows below are the
contracted actions the preview reuses; the preview window itself is the gift.

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| PLP-04 | P1 | S1 | Quick add to cart |
| PLP-05 | P1 | S1 | Quick add to wishlist |
| PDP-01 | P1 | S1 | Image gallery with zoom |
| PDP-03 | P1 | S1 | Product name and brand |
| PDP-04 | P1 | S1 | Price, sale price, saving displayed |
| PDP-05 | P1 | S1 | Variant selection (size, colour, etc.) |
| PDP-06 | P1 | S1 | Stock status per variant, read from your ERP (ERP-02) |
| PDP-07 | P1 | S1 | Quantity selector |
| PDP-08 | P1 | S1 | Add to Cart |
| PDP-09 | P1 | S1 | Buy Now |
| PDP-10 | P1 | S1 | Add to Wishlist |
| PDP-11 | P1 | S1 | Short description / key features |
| WISH-01 | P1 | S1 | Add / remove from wishlist |
| CART-01 | P1 | S1 | Line items with image, name, variant, price, quantity |
| CART-12 | P1 | S1 | Mini-cart in header |
| ERP-03 | P1-E | S1 | Adding to the cart and viewing the cart take account of your ERP stock |
| NFR-05 | P1 | S1 | HTTPS, secure password storage, RBAC, admin protection, input validation, rate limiting, secret management, dependency updates |

## Open contract items

- No new contract item. The delivery rule (OD-04), returns window (OD-08) and authenticity wording (OD-13)
  stay with the shop's existing decisions and client inputs. A sentence on the board does not settle them.
- Stock validation stays with `062-add-to-cart-stock` and the existing adapter. PRE-09 stays open for ERP specifics.

## Contractual acceptance criteria [checked]

These are checks on the gift only. Each trace names the contracted action the check exercises; the board frame or owner rule is named in the criterion.

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | From a listing, search result or rail, the shopper can open Quick Look by keyboard, mouse or touch. The drawer opens at the end edge and the phone sheet at the bottom. A delayed answer leaves a full shell with skeletons and a working close button. Board or rule: D-26, loading. | PLP-04 | provisional |
| AC-2 | A simple product shows its whole picture, counter, name, details link, current price, any sale saving, quantity, trust lines, Add to cart and heart. Saving it updates the card too. Board or rule: Simple product. | PDP-01 | provisional |
| AC-3 | With two attributes of arbitrary names, changing a choice updates its label, pressed chip, picture, price and availability. A struck sold-out choice cannot be selected. The cart receives the chosen variation and quantity. Board or rule: Product with options. | PDP-05 | provisional |
| AC-4 | Scarcity is words only. An unavailable product has a muted price, an explanation, no stepper, a disabled Out of stock button and a working heart. No response or message exposes a stock number. Board or rule: Out of stock, owner rule. | ERP-03, PDP-06 | provisional |
| AC-5 | A 200-character name ends in an ellipsis after two lines. The footer stays reachable and View full details opens the whole name with the shopper's choices. Board or rule: A 200-character title. | PDP-01, PDP-03 | provisional |
| AC-6 | One confirmed add turns the open panel into Your cart. The affected line comes first with Added, the subtotal and counts agree with the cart, and one Back closes the panel. A refused add leaves the product open. Board or rule: Added, 072. | CART-12 | provisional |
| AC-7 | All states work in both languages. In Arabic the drawer opens from the left, the sheet mirrors, and prices, counts and quantities keep their digit order. Board or rule: Options and added, AR. | PDP-01 | provisional |
| AC-8 | Focus stays inside and returns to the opener on dismissal. Keyboard focus is visible. Touch leaves no ring or highlight. Reduced motion gives the completed state without travel, scale or spring. Board or rule: D-21, C1-System 11. | PLP-04 | provisional |
| AC-9 | With script, opening, choosing, saving, adding, retrying and following the panel's links cause no document reload. Without script the card links to the product page. Board or rule: Owner rule, 071. | PLP-04 | provisional |
| AC-10 | The read-only preview returns public products only. Private products and unknown ids give the same missing answer. Exceeding the configured limit at one visitor address leaves a second address able to read. Board or rule: Owner's launch security rule. | NFR-05 | provisional |
| AC-11 | The store's Quick look setting serves only the chosen look's scripts, stylesheet and markup: the side panel by default, or 066's centred popup, a 920 window in the middle with a 400 square photo. A tab loaded before the setting changed shows its failed state with Try again and View full details. Board or rule: Owner ruling, 21 December 2026 (D-26 gift extension). | PLP-04 | provisional |
| AC-12 | With a mouse, in either look, a round lens of 160 shows the photo at twice its size under the pointer, and previous and next arrows of 44 at 12 from the well's edges move the photo and the counter. Neither shows on touch. Board or rule: Owner ruling, 21 December 2026 (D-26 gift extension). | PDP-01 | provisional |

Provisional checks await implementation and verification. Passing them records technical evidence for the gift.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Looking without leaving the list (Priority: High)

1. **Given** a product card, **When** the shopper opens Quick look, **Then** the list stays where it was under
   a light scrim covering the header too. The heading and Close quick look are there at once.
2. **Given** a slow answer, **Then** "Loading the product" is announced. The picture's place holds the ZZ mark,
   blocks stand in for the text, controls and footer, and the moving dots sit beside the words, in the panel and in
   the popup alike (22 December 2026). The blocks pulse
   three times and the dots four, then rest; the ZZ mark breathes until the answer comes.
3. **Given** a simple product, **Then** the picture and current position over picture count come first, followed
   by the name, View full details, price, Quantity and trust lines. On sale the old price is struck beside the
   current price and the percentage saving is in a pill. Add to cart and Save to wishlist stay at the foot.
4. **Given** a close by X, Escape, Back, a press beginning and ending on the scrim or a completed drag,
   **Then** the shopper is back at the same card and scroll position, even during loading or after an add.

### User Story 2 - Choosing what to buy (Priority: High)

1. **Given** a product with options, **Then** each group names the attribute and its current value. The product
   page's opening choice is filled. **When** the shopper picks another value, **Then** the panel shows that
   combination's picture, price and stock words. View full details carries the choices through.
2. **Given** a sold-out value, **Then** it stays in its group, struck through and labelled "sold out". Other
   available values still work. **Given** scarce stock, **Then** the price is followed by "Only a few left".
3. **Given** the whole product is out of stock, **Then** the information notice reads "This product is out of
   stock right now. Save it to your wishlist and we will keep it there for you." The heart still saves it.
4. **Given** a long name and many options, **Then** the name takes at most two lines, the chips wrap, and the
   shopper scrolls the body between the header and the purchase controls.

### User Story 3 - Seeing what was added (Priority: High)

1. **Given** a valid choice and quantity, **When** the store confirms Add to cart, **Then** the heading becomes
   "Your cart" with the item count beside it. The same close button, scrim and phone handle stay in place.
2. **Given** other lines already in the cart, **Then** the added line appears first with "Added", followed by
   the others. Each shows its picture, name, quantity and price. The foot shows "Subtotal", "Delivery and any
   code are worked out in the cart.", View cart and Checkout. Each link opens its named destination once.
3. **Given** Arabic, **Then** "نظرة سريعة" becomes "سلتك", the first line says "أُضيف", and "المجموع الفرعي"
   and "يُحسب التوصيل وأي كود في السلة." sit above "عرض السلة" and "إتمام الشراء". These are the mini cart's own
   words, as the mini cart board draws them: the Quick Look board's "إتمام الطلب" and its note naming a discount
   code ("خصم") give way to them, because the panel shows the header's own mini cart (owner ruling, 2026-12-21).

### Edge Cases

- Close during a fetch and open a different card. The earlier answer cannot replace it or take focus.
- Close before an add answers. The page reports the result once through the existing toast and updates the
  cart on success. The panel stays closed.
- A second press while an add is pending sends no second add. A change in availability since opening is
  handled by the store's check at add time.

## Requirements

### Functional Requirements

- **FR-001**: Quick Look MUST open from the existing cards, including on touch without hover. Keep the product
  link and quick add. Fetch the product on demand, retain the existing desktop intent fetch and revalidate on
  reopening. No list-wide product fetch or shift of the listing (AC-1).
- **FR-002**: At 1440 by 900 the white drawer MUST be 420 wide, full height, flush at inline end with a hairline,
  elevation-3 and only the page-facing corners rounded to 28. At 390 by 844 the sheet MUST span the width,
  start 96 from the top for simple and 56 for the other states, and round only its top corners to 28. Centre
  the 36 by 4 handle 8 from the top. Keep the 64 header, 44 close target and fixed footer outside the scroll
  area. Body insets are 24 on desktop and 16 on the phone, with 16 between groups (AC-1, AC-5).
- **FR-003**: The picture MUST fit whole in the rounded well, 372 by 240 on desktop and 358 by 168 on the phone.
  Loading wells are 260 and 200 high respectively. Use the drawn counter, two-line name and details link.
  Show the delivery, original product and returns lines on all desktop product frames and on phone simple only.
  Use the 140 by 52 stepper from one and the 56-high Add to cart and heart 12 apart (AC-2, AC-5).
- **FR-004**: Choices MUST use the product's own attribute names, values and order, with no assumption of size,
  colour or a fixed number of groups. Chips are 44 high with 8 gaps, outlined when available, royal-indigo
  with white text when selected and muted on indigo-50 when sold out. Expose pressed and unavailable states
  to assistive technology. Add only a complete, purchasable choice (AC-3). Add pressed before every group is chosen
  adds nothing: the sentence "Choose a %s first." sits under the first missing group's name, built from that
  attribute's own label in lower case ("Choose a flavour first.", "اختر النكهة أولًا."), Ink 13/20 with the red
  16 icon, as an alert; the panel scrolls it into view, the focus goes to the group's first option, and choosing in
  that group takes it away (C1-Quick-Look-Options, an incomplete choice, final round of 19 December 2026).
- **FR-005**: Shoppers MUST never see a stock number, including in limits, errors, accessible names or returned
  data. Scarce stock reads "Only a few left" or "بقيت كمية قليلة". Sold-out values say "sold out" or "نفد".
  For the unavailable product disable purchase and omit Quantity. Never promise a restock alert (AC-4).
- **FR-006**: Every action MUST answer in place through fetch where a request is needed. Use the product page's
  buying behaviour, the card's heart and the store's existing cart checks. Use 071 navigation for details,
  cart and checkout. Only the no-script fallback loads a page through the card's product link (AC-2, AC-9).
- **FR-007**: Success MUST reuse the mini cart's live lines, count, money formatting and subtotal in the same
  dialog. Keep one history entry and announce the new heading and result. Use the added frame's quantity text
  and 52-high actions. The header's usual editable mini cart and delivery progress stay unchanged (AC-6).
- **FR-008**: Open, close, drag and focus return MUST follow `mizzey-theme/assets/js/overlay-motion.js` and
  `ui.js` except where the board specifies otherwise. Use the shared modal, inert background and scroll lock.
  Keyboard opening focuses Close, pointer opening focuses the dialog. Keep focus inside through the swap.
  A touch drag towards the edge dismisses past 35% for the drawer or 30% for the sheet, or on a flick over
  0.5 px/ms. Sheet content must be at its top. A cancelled drag cannot activate a control. Focus rings are
  keyboard only. No tap leaves a ring or stuck highlight (AC-8).
- **FR-009**: Enter from inline end or below in 320 ms ease-out. Loading blocks MUST pulse from full opacity
  to 60% and back over 1.4 seconds, ease-loop, at most three times. On success the board's caption calls for
  picture and name to rise into the first line over 0 to 200 ms, subtotal to count up from 200 to 600 ms
  and header count to change once at 600 ms. Reduced motion MUST show end states immediately, including
  on drag release, without movement, scale, spring, pulse or counting. Only short fades allowed by C1-System 11
  may remain. No orange smile or arc shape or motion anywhere (AC-6, AC-8).
- **FR-010**: Every state and accessible label MUST be translated. Mirror the layout in Arabic, keep the logo
  upright and Western digits left to right, including mixed names, counters and prices (AC-7).
- **FR-011**: `GET mizzey/v1/quick-look/{id}` MUST be read-only and rate limited per visitor address across
  products. Return only public product data in the requested language. Exclude cart, wishlist, nonce, private
  fields and stock figures. Return 404 for missing, unpublished, hidden or password-protected products and
  direct variation ids. Reject writes and return 429 when the address limit is exceeded (AC-10).
- **FR-012** (D-26 gift extension, 21 December 2026): A WooCommerce setting, "Quick look" under Settings,
  Products, MUST choose the side panel (default) or 066's centred popup. Only the chosen look's scripts,
  stylesheet and markup are served, and the answer names its look, so a tab loaded before a change shows the
  failed state instead of the wrong window (AC-11).
- **FR-013** (D-26 gift extension): For a fine pointer with hover, a 160 round lens MUST follow the pointer over
  the shown photo at twice its size, in both looks, with none on touch and no motion under reduced motion (AC-12).
  From 22 December 2026 it is drawn as a glass with a straight handle in place of the cursor; where it cannot show,
  the cursor over the photo is the same glass, small. The product page has the same one (specs/055 FR-004).
- **FR-014** (D-26 gift extension): For a mouse or keyboard focus, previous and next arrows of 44 at 12 from the
  well's edges MUST move the photo and the counter, in both looks, with none on touch (AC-12).

### Key Entities

- **Product preview**: the public product, its pictures, translated choices, current price and availability.
- **Added line**: the line the cart confirms for this product and variation, including its resulting quantity.

## Success Criteria

- **SC-001**: All 16 chosen frames pass K-1 and K-2.
- **SC-002**: One successful add produces one cart change, one open panel and one header count update.
- **SC-003**: No scripted action reloads the document and no shopper sees a stock figure.

## Delivery stage

No contractual stage of its own (D-26). Engineering timing is Stage 3, after the cart screens.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Compare each English frame at desktop 1440 by 900 and phone 390 by 844. Measure and list differences, then fix each or record the owner's acceptance. |
| K-2 | Check direction, mixed names and digit order in Arabic. Slice 3 checks all states in Arabic and measures the two drawn pairs as in K-1. |
| K-3 | Use the storefront tokens for colour, type, spacing, size, radius, shadow and motion. Check short screens and both sides of the mini cart breakpoint. |
| K-4 | Translate every word and accessible name. Check loading, errors, selection and the cart announcement with a screen reader. |
| K-5 | Meet D-21. No serious or critical axe-core finding. Exercise every interactive part by keyboard and in WebKit with touch, including dismissal, drag cancellation and focus return. Repeat with reduced motion. |
| K-6 | Automate price, stock, endpoint and cart checks. Update 066 slice 11 tests for the redraw. Run the product, wishlist, 062, 071 and mini cart regressions and the full suite. |
| K-7 | Check through real browser requests on staging in both languages. Record scripted evidence separately from a person's review. |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | Panel shell, loading, simple product and endpoint checks | C1-Quick-Look-Options, loading and simple product, each desktop 1440 and phone 390 EN | None (D-26) |
| 2 | Options, out of stock and long title | Product with options, out of stock and a 200-character title, each desktop 1440 and phone 390 EN | None (D-26) |
| 3 | Added becomes the mini cart in place, Arabic across all states | Added, desktop 1440 and phone 390 EN. Product with options and added, each desktop 1440 and phone 390 AR | None (D-26) |

Slice 1 is built: the panel shell (drawer from 1024, bottom sheet below), loading, the simple product and the address
limit, with AC-1, AC-2, AC-8, AC-9 and AC-10 exercised for those frames by `tools/tests/test_quick_look.py` and
`mizzey-site/tests/browser/quick-look-unit.cjs` (Chromium and WebKit, touch and keyboard). The AC statuses stay
provisional until every slice is built and verified.

Slice 2 is built (2026-12-21), awaiting review: the product with options (the product page's option groups as the
board's chips, any attribute, long values wrapping inside the body; a value is drawn muted with "Sold out" and
cannot be chosen only when no in-stock variation has it, any other value moves to the first in-stock combination
that has it), "Only a few left" under the price read from the product page's stock state (no figure in words or
page data), the sale price with the old price and its percentage pill, the out of stock frame (the board's notice
with its info icon, muted price, Add disabled) and the 200-character title held to two lines. AC-2 to AC-5 are
exercised for those frames by `tools/tests/test_quick_look.py` and `mizzey-site/tests/browser/quick-look-unit.cjs`
(Chromium and WebKit, the product page's own option script, touch and keyboard); `t138` and `t139` (with the
variable product's part in `quick-look.cjs`) carry the slice's words and states but are not yet run for this slice.

Rulings taken for slice 2 (2026-12-21, working defaults for review):

- **R1 choices**: a value is drawn sold out, and blocked, only when no in-stock variation has it; any other value
  stays pressable and moves to the first in-stock combination that has it, keeping the other choices where it can.
  The panel opens on the first in-stock combination when the store's default is sold out. The chosen chip is
  Indigo; the product page's Clear link is hidden.
- **R2 sale price**: the old price at 14px, the saving as a "-14%" pill (12px, bold), no "You save" line; nothing
  under the price moves between a sale and a plain product, and "Only a few left" sits 4 under the price.
- **R3 words**: Quick Look has its own context ("quick look") for "View full details", "Only a few left" and
  "Sold out", with the board's Arabic; the product page keeps its own words.
- **R4 swatches**: a colour value renders as a 44-high chip with its name, as the board's other chips.
- **R5 counter**: the undrawn "Showing" chip and the counter's value suffix are hidden.

### K-1 differences kept in slice 2

| Difference | Board | Built | Reason |
|---|---|---|---|
| Option chips | Buttons with `aria-pressed`; the sold-out choice a plain text item | The product page's radio chips (`role="radio"`, `aria-checked`); the sold-out chip stays a radio marked `aria-disabled` and ignores a press | The product page and Quick Look share one picker so the two never disagree. |
| Clear choice | Not drawn | The product page's Clear link hidden in Quick Look | The board draws none; a choice is changed by pressing another chip. |
| Out of stock notice | "This product is out of stock right now. Save it to your wishlist and we will keep it there for you." | As drawn; the product page keeps its own sentence | The board's sentence governs the panel; aligning the product page is a separate change. |
| Quick Look words (R3) | Arabic "عرض التفاصيل الكاملة", "بقيت كمية قليلة", "نفد" | As drawn, under the "quick look" context; the product page keeps its own stock words ("نفدت الكمية" on its sold-out chip) | The board's Arabic governs the panel without changing the product page. |
| Colour swatch (R4) | Not drawn | A 44-high chip with the value's name, as the other chips | Every value is read as a word, as the board's chips are. |
| Showing chip and counter suffix (R5) | Not drawn | Hidden | The board draws the counter as the picture number and count only ("1 / 5"). |

Slice 3 is built (2026-12-21), awaiting review: one confirmed add turns the open panel into the header's own mini
cart in place. The mini cart's body and footer nodes move into the dialog and go back on close, so there is no
second copy of its markup or logic and no new endpoint. The cart is read from the add answer, the added line comes
first with "Added" and "Qty n" (digits left to right), and the heading becomes "Your cart" with the count. The focus
moves to the heading with no ring; Back, Escape and close return the parts and the focus to the opener. A refused add
leaves the product open, with its refusal. Only the panel's own add answers it: the add's event names the form it came
from, so another panel's late answer, or a card's quick add, is not taken for it. Where one variation is two lines,
the line with the options chosen at the add is marked. The motion is the 200 ms rise of the first line's picture
and name, the subtotal counting up from 200 to 600 ms and the header count landing at 600 ms (FR-009); nothing flies
from the panel, and reduced motion shows the end values at once. On the cart and checkout pages, which have no mini
cart, nothing is lent and the add is said in the panel. AC-6 and AC-7 are exercised by `mizzey-site/tests/browser/quick-look-unit.cjs` (Chromium and WebKit,
EN and AR, 1440 and 390, touch). `t138` and `quick-look.cjs` carry the cart state but are not yet run for this slice.

### K-1 differences kept in slice 3

| Difference | Board | Built | Reason |
|---|---|---|---|
| Line price | The line total (EGP 940 for 2 x 470) | The unit price | Owner ruling (2026-12-21): the unit price stays, as the header mini cart's own board draws it; the two boards disagree and the shared line follows the component's board. |
| Option line | Not drawn | The mini cart's option line is kept for a variation | The line names what was added, as for any attribute. |
| Arabic words | "إتمام الطلب", "5 منتجات" and a note naming a discount code | The mini cart's own Arabic words ("إتمام الشراء", the note without "خصم") | Owner ruling (2026-12-21): the mini cart's own words stay, as the mini cart board draws them; User Story 3.3 follows. |
| Phone footer bottom | 34 (the home indicator area) | The safe area, at least 24 | Owner ruling (2026-12-21, recorded): the device supplies the indicator area. |
| Phone add whose panel closed before the answer | Not drawn | The header count lands on the answer, as on the product page | Owner ruling (2026-12-21, recorded). |

## Assumptions

- The chosen `sf-quick-look` frames in `C1-Quick-Look-Options.dc.html` govern. They draw no separate brand,
  rating, feature list or Buy now action. All sample names, pictures,
  attributes, prices, savings, counts, thresholds and policy values are board specimens, never store content.
- **Native coverage** follows the existing division of work.

| Existing coverage | Gap this redraw fills |
|---|---|
| WooCommerce and WPML supply the product and language through `ProductQuickLook.php` and `ProductBuy` | `quick-look/open.js` excluded touch and `look.js` opened the centred dialog; the side panel is now the default and the centred popup a store setting beside it (FR-012). The public route needs its address limit. |
| The theme's `inc/mini-cart.php` and `assets/js/mini-cart.js` read the shopper's cart | Opening the header dialog would add a second overlay. The added frame needs the same cart inside Quick Look. |

**Optional safeguards (not owed)**: none proposed. **Future or Option C items (not built)**: comparison and
back-in-stock signup stay outside this gift.

### Open design gaps

These are working defaults for review. They carry no client confirmation.

| Gap | Working default |
|---|---|
| Phone opener and intermediate widths | Reuse the card's Quick look control at the foot of the picture, visible without hover on touch. Keep quick add separate. Follow the mini cart's switch to a drawer at 1024. Built to the working default in slice 1. |
| Moving between pictures | Keep the product gallery's swipe and keyboard movement and update the counter. The chosen frames draw no arrows, dots or thumbnail strip. Built to the working default in slice 1. Owner ruling (2026-12-21): for a mouse the gallery's own previous and next show on the picture on hover or keyboard focus (none on touch), and move the photo and the counter. |
| Incomplete choice | Use the product page's inline prompt at the first missing group and keep Add unavailable until a valid choice is made. |
| Quantity limit | Disable minus at one. On a refused increase retain the last valid quantity and use the cart's inline quantity notice (072 E5), without a stock count. |
| Failed load or timeout | Keep Close and use slice 11's "This product could not be loaded.", Try again and View full details in the body. Retry in place. Built to the working default in slice 1; an address past its limit gets the same state. |
| Address limit | 120 reads a minute for each visitor address (`ProductQuickLook::LIMIT`), then 429 with `Retry-After`. Built to the working default in slice 1. IPv6 addresses count by their /64 network; a request with no address is not counted (`limited()` returns 0); shared addresses (carrier NAT) may need a higher figure. |
| Add refused or connection lost | Use the failed-add sentence pattern (072 E4) by the action and preserve choices. If the result is unknown, refresh the cart before offering another add. Never resend automatically. |
| Wishlist answer | Use the card's saved heart and announce its answer in the panel. Restore the prior heart and show the existing notice on failure. |
| Existing cart line or delayed cart read | Mark the merged line once with its confirmed quantity. While waiting use the mini cart's loading rows. Retry the cart read alone on failure. |
| Added motion | The caption specifies the sequence in FR-009. The board's first row also fades in from 16 above over 450 ms after 100 ms. Use the caption for picture, name and totals and the row reveal for the remaining line content pending owner review. |

### K-1 differences kept in slice 1

These differ from the board on purpose and wait for the owner's acceptance under K-1.

| Difference | Board | Built | Reason |
|---|---|---|---|
| Entry motion | The panel's entry is not drawn; the board's moving parts use cubic-bezier(.22, 1, .36, 1) | 0.32 s ease-out, the theme's overlay entry (`duration-6`) | The mini cart and every other overlay enter the same way; one panel moving differently reads as a fault. The way out is the theme's 0.24 s ease-in, as drawn. |
| Phone footer bottom padding | 24 | The larger of 24 and the device's safe area | On phones with a home indicator a fixed 24 puts Add under the system bar. |
| Scrim | Light wash | `role.scrim-light`, rgba(16, 24, 48, 0.24), a new token taken from the board | The theme's scrim (0.48) is darker than the drawn frames; the mini cart keeps the darker one. |

### Known limit

Quick Look carries the same stepper limit as the product page under the owner's 1 December 2026 ruling: the shop shows no stock figure in words, but the stepper's highest quantity (up to 99) stays in the page data, and Quick Look's answer can be read at most 120 times a minute for each visitor address (FR-005, FR-011). The planned cap of 10 an order closes both.

### Owner rulings of 21 December 2026

- **Magnifier.** For a mouse (fine pointer with hover) a round lens of 160 follows the pointer over the shown photo, at twice the photo's size, from the full-size picture already in the gallery markup. A rim in the primary colour with a thin surface line inside, a straight handle with an accent tip (22 December 2026), and the raised shadow. None on touch, no popup, no easing with reduced motion. The well clips the lens at its edges.
- **Arrows.** See "Moving between pictures" above.
- **A click that opened nothing.** Two causes, both fixed: a panel closed by Escape under a mouse at rest left the card's control hidden until the mouse moved (WebKit), and a press on a card while the panel was on its way out (0.24 s) landed on the scrim. Now the card under the mouse is found again when a panel closes, and a press during the way out opens the card it is on once the panel has closed.
- **Look setting.** A store setting chooses the centred popup (066 slice 11) or this side panel, side panel by default, each look's script and style loaded only when chosen. Built: "Quick look" in WooCommerce, Settings, Products (option `mizzey_quick_look_look`, `panel` or `popup`, anything else reads as the panel). The popup keeps 066's look and words and gains the magnifier and the arrows; it stays desktop only, as in 066. Each look has its own byte budget (14 KB of styles, 40 KB of scripts).
- **t138.** The scenario follows this spec: the panel is named by its heading ("Quick look"), and after a confirmed add it is the mini cart (FR-007), so the scenario waits for the cart or for a said line.

### Fix round of 21 December 2026

- **Popup sizes.** The popup is 066's: a 920 window in the middle and a 400 square photo, from its own tokens (`overlay.quick-look-popup`, `overlay.quick-look-popup-photo`). Both looks use the lens of 160 and arrows of 44 at 12; the earlier 112 lens and 36 arrows are gone with their tokens.
- **One file for both.** The way out and the wait for the closing step are in `quick-look/shared.js`, which both looks import; the lens is the product page's own `product/buy/lens.js` (22 December 2026); the theme's `overlay-motion.js` exports `settled()`, the end of the history step. A double click that opened a look leaves it open: its second click, on the scrim, closes nothing. The wait for the step back is proven in Chromium and WebKit by `quick-look-unit.cjs`, which holds the step 300 ms in that check.
- **A hidden control.** A press made on the way out opens a card only when that card's control is shown. That limit bites only where the control is not shown: on touch before the page is idle, for the popup under 1024 or without hover, and on a card the page's script has not yet taken; there the press opens nothing, as before the fix.
- **A tab from before a change.** The answer carries its look; a tab that loaded the other look shows the failed state with Try again and View full details.
- **The way out.** Both looks open the card pressed during the way out once the dialog has closed, with a 600 ms fallback, and a dialog opened between its close and the history step back stays open when that step lands.
- **The lens** shows only once the full-size picture has loaded; the first hover starts the load, and nothing shows while it loads.
- **One glow.** Add to cart (Quick Look, the product page and its sticky bar) casts only the shared button glow, not a second shadow of its own.
- **Prices** use tabular figures in Quick Look and on the product page, as the product boards draw them.
- **Trust lines.** With no free-delivery amount, no authenticity statement and no returns statement, no list is drawn.

### Limits kept (21 December 2026)

- A press on the leaving panel itself, in about its first 160 ms out, opens nothing.
- The arrows wrap from the last picture to the first; neither end is disabled.
- After Escape the opener's control keeps focus while another card under the mouse shows its own control.
- At 200% text on the phone the drag handle touches the heading.
- The look setting shows in English for an admin whose profile is Arabic, as ADM-159 keeps the admin in English.
