# Feature Specification: account links and motion

**Feature Branch**: `086-account-links-motion`

**Created**: 2026-12-23

**Status**: Draft

**Work type**: requirement

**Input**: Two of the owner's comments of 23 December 2026 on the built My Account (`069-account-screens`,
`071-in-place-navigation`). One: in one order's page, each product's name and picture in "Order summary" open that
product's page. Two: going from the Overview to a section and back, the movement is still not seen; the large member
card must visibly shrink and travel to its small place (and grow back) and the links travel with it, while both
resting looks stay exactly as they are; and on a phone in Arabic the row of links gives no hint that there is more to
swipe to. The third comment of that day (a page for Saved for later inside My Account) belongs to a change request and
is specified only in `specs/076-save-for-later/spec.md`, slice 5.

## Register trace [checked]

Checked against `docs/scope/register-ids.json` and the trace of `specs/069-account-screens/spec.md`, which this spec
continues.

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ACCT-06 | P1 | S1 | Order detail view with full breakdown |
| ACCT-01 | P1 | S1 | Dashboard overview |
| ACCT-08 | P1 | S1 | Saved wishlist |

ACCT-06 carries slice 1 (the breakdown's lines lead to their products). ACCT-01 and ACCT-08 carry slices 2 and 3 as
they carry 069 slices 2 and 8: the card and the row of links are the ways between the Overview and the contracted
sections. Nothing here adds a feature; it finishes how the contracted screens behave. PBI: #308.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ACCT-02 to ACCT-05, ACCT-07, ACCT-12 | P1, P1-L | The other sections the row of links leads to; their content is not changed |
| ORD-01 to ORD-08, ORD-12, ORD-13 | P1, P1-L | The order page's states; every one keeps its summary, now with links |

## Open contract items

None. No price, date or scope changes.

## Design

- Slice 1 has no new frame. The closed boards C1-Account-Phone and C1-Account-Desktop draw the Order summary; the name
  and the picture keep that look exactly. The link's look is the one the closed cart boards give a product name.
- Slices 2 and 3 follow the board **C1-Account-Saved** (23 December 2026), sections 4 to 6: the movement as
  storyboards for phone 390 and desktop 1440 with every time and box, the interrupted case, reduced motion, and the row
  of links with the cut edge. They are built as drawn under the owner's standing word to decide and go on while
  Stages 3 and 4 close; the owner judges them on staging, and a change there is a correction of this spec. The closed C1-Motion-Moments and the motion tokens give the curve and
  the durations.
- Both resting looks (the Overview and a section) stay as built and as their closed frames draw them. Only what
  happens between them is new.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | In one order's page, each line's name and picture open the product's page when the product can be seen in the store | ACCT-06 | provisional |
| AC-2 | The Overview and every section keep their ways to each other, and the change between them is seen as one movement of the card and the links, in both languages and with reduced motion respected | ACCT-01, ACCT-08 | provisional |

## User Scenarios & Testing *(mandatory)*

### User Story 1 - From an order to its products (Priority: High)

A customer opens one order and presses the name or the picture of a line. The product's page opens in place.

1. **Given** an order with a simple product still sold, **When** the name or the picture is pressed, **Then** the
   product's page opens, in the page's language.
2. **Given** a line bought as a variation, **When** it is pressed, **Then** the parent product's page opens with that
   line's options chosen.
3. **Given** a product that was deleted, moved to the bin, set to draft or private, or hidden from the catalogue,
   **When** the order opens, **Then** the line shows its name and picture as before, with no link and no dead address.

### User Story 2 - Seeing the way between the Overview and a section (Priority: High)

A customer presses a link on the Overview. The card visibly shrinks and goes to its small place with the links beside
it; pressing Overview brings both back.

1. **Given** the Overview at 1440, **When** Orders is pressed and its page lands, **Then** the card goes from 340 by
   214 to 300 by 96 and the links from under it to beside it, in one movement of 600 ms, and the page ends in the
   section's own look.
2. **Given** a section on a phone, **When** Overview is pressed, **Then** the card and the links go to their Overview
   places in 450 ms and the greeting comes in last.
3. **Given** a movement half way, **When** another link is pressed, **Then** nothing snaps: the next movement starts
   from where the card and the links are.
4. **Given** reduced motion, **When** any link is pressed, **Then** nothing travels and the page lands as it does today.

### User Story 3 - Knowing the row goes on (Priority: Medium)

On a phone the row of links runs past the edge. At rest the edge always cuts a pill's words, so the row reads as one
that can be swiped.

### Edge Cases

- The answer takes longer than 300 ms: the skeleton shows under the card and the links, which stay where they are
  (071 FR-025); the movement starts when the page lands.
- The card and the row are both out of view at the press (the page was scrolled down): nothing travels.
- Section to section (Orders to Addresses) and section to one order: the card and the links do not change place, so
  nothing travels; the filled pill slides as it does today, and the phone's row glides to a pill that was cut (FR-016).
- Back and forward in the browser between the Overview and a section: the same movement.
- A failed landing (the layer falls back to a page load): no movement, no leftover copy of the card.
- The window is resized or turned during a movement: the movement ends at once in the resting look.
- Without script: page loads as today, no movement.

## Native coverage (M-4)

| Need | Native part used | Custom part, and why |
|---|---|---|
| A product's address, with a variation's options | `WC_Product::get_permalink()` (a variation gives the parent's address with its attributes) | None |
| Whether a product can be seen | `WC_Product::is_visible()` and the post status | None |
| The product in the page's language | WPML's object filter (`wpml_object_id`) | None |
| Opening in place | The navigation layer (071) | None |
| Moving a box from one place to another | The Web Animations API (`Element.animate`) | A small module that measures the two places and plays the movement: the platform's same-document view transition is not usable in WebKit here (see FR-006) |

## Requirements

### Functional Requirements

**Slice 1: the Order summary's links**

- **FR-001**: In the Order summary of one order's page (`mizzey-theme/inc/account-order.php`), the picture and the
  name of each product line MUST each be a link to the product's page. The picture's link is hidden from assistive
  technology and taken out of the tab order (`aria-hidden`, `tabindex="-1"`), so a line is one stop named by the
  product.
- **FR-002**: The link MUST exist only when the product still exists, is published, and is visible in the catalogue.
  Otherwise the line renders exactly as today (name and picture, no link). A variation links to its parent with the
  line's attributes in the address, so the page opens with those options chosen; when the variation itself is gone but
  the parent can be seen, the link goes to the parent without options. An option the variation leaves open ("any") is
  known only from the line: on a page in another language it is said in that language when its translation is known,
  and otherwise left out of the address, never written in the other language's words.
- **FR-003**: The address MUST be the product's in the language of the page (WPML). When the product has no published
  translation in that language, there is no link.
- **FR-004**: The look MUST not change at rest: the name keeps its colour, size and weight and has no underline; the
  picture keeps its size and frame. With a pointer, hover underlines the name (the cart's product name link). The
  keyboard gets the store's focus ring; a tap or click leaves no ring and no stuck highlight. The price, the options
  line and the quantity are not links.
- **FR-005**: The link MUST open in place through the navigation layer like every storefront link, and the browser's
  Back returns to the order at the same scroll position.

**Slice 2: the movement between the Overview and a section**

- **FR-006** (method): The movement MUST be made with the Web Animations API on the page's own elements, measured
  first and last (the "FLIP" way), in every browser. It MUST NOT use a same-document view transition: `swap.js`
  already gives WebKit none, because WebKit renders one that swaps the region badly (seen 7 December 2026), and one
  method for all browsers keeps iPhone Safari and Chromium alike. For a change between two account pages the layer
  therefore takes its region path in every browser.
- **FR-007** (when): The movement MUST start at the landing, not at the press. On `navigation:before-leave` the
  module records the boxes of the card and of the row of links on the screen; on `navigation:swapped` (the new page in
  place, before paint) it records the new boxes and plays from the old to the new. Up to the landing the card and the
  links stay where they are, with the skeleton under them after 300 ms, as 071 FR-025 already builds. From the landing
  everything that is to move is on the page and stands still at its old place until the page's scripts have run and
  50 ms of frames came in time, at most 320 ms: what a browser prepares the first time it draws such a layer stops
  every frame, a transform's too, so it is done before the way starts and not on it.
- **FR-008** (what moves): The card and the row of links MUST move together as one movement, on a straight line each,
  never on a curve.
  - The row of links is the real row, moved with `transform` only; its links stay pressable all the way.
  - The card travels as a copy that holds both faces, placed over the page (`position: absolute` in the page's own
    measures, so it scrolls with it; `aria-hidden`, `pointer-events: none`), whose width, height, radius and shadow go from the old box to the new; the real card is
    hidden in place meanwhile and shown at the end, when the copy is removed. Nothing in the page's flow changes size,
    so nothing else moves. The large face gives way to the small one (or back) by opacity in the first 200 ms. Each
    face rounds its own corners; the copy clips nothing (a rounded clip on a moving layer is such a first drawing).
  - The card is drawn above the links, so where their ways cross the links pass under it.
  - While a movement runs, what stands past the page's sides is clipped (`overflow-x: clip` on the store's page box),
    so the row on its way makes no sideways scrollbar. Nothing else changes: the header stays, no shadow is cut.
- **FR-009** (measures; from the header's lower edge, left to right, mirrored in Arabic):

| Width | The card, Overview | The card, section | The links, Overview | The links, section | Time |
|---|---|---|---|---|---|
| 390 | 358 by 96 at 16, 16 | 358 by 96 at 16, 24 | row at 202 | row at 132 | 450 ms |
| 1440 | 340 by 214 at 84, 32 | 300 by 96 at 100, 40 | 84, 278 | 424, 66 | 600 ms |

  The boxes are read from the page at run time, never written into the script; the table is what the tests expect at
  those two widths. The time is 450 ms under 1024 and 600 ms from 1024 (the way there is about 400 px; at 450 ms one
  frame would step over 30 px). The curve is the travel curve, `cubic-bezier(.3,.1,.2,1)`. Every value comes from a
  motion token; no new token is needed.
- **FR-010** (what lies under): What the links pass over MUST come in after them, and no moment may show neither the
  placeholder nor the page. To a section: the content fades in over 320 ms from 15% of the time (68 ms on a phone, 90
  ms at 1440); the breadcrumbs and the title, the only words that lie under the links' words on their way, from 25%
  (113 ms and 150 ms). When the answer was slow, the placeholder stays whole until the content starts and the two
  cross: together at least 0.85 of one of them shows at every frame. When it was quick, with no placeholder yet, the
  content of the page left does the same: a copy of it stays where it stood, never faded at the press, and the new page
  keeps the old one's height until the copy is gone, so that the footer does not jump. The copy is taken while the page
  is whole, with what the store's runtime draws in it (product cards, notices). Where the row does not travel (between
  two sections, one order included) the copy starts below the new row and never lies over the card or the links. What
  has not started to come in MUST NOT take a press: a tap on the old content meets nothing of the new page. The links
  and the header take one all the way, also where a link passes over the title. At 1440 the strip's tinted
  ground fades in over 320 ms from the start. To the Overview: the tiles fade in over the first 320 ms and the greeting
  over the last 200 ms.
- **FR-011** (interrupted): A press during a movement MUST work at once. When its page lands, the movement in progress
  is stopped where it is and the next one starts from the boxes on the screen at that instant; its time is the full
  time multiplied by the share of the way still to go, never under 240 ms. Nothing jumps to an end state first.
- **FR-012** (when nothing moves): No movement when reduced motion is asked for (the page lands as today), when
  neither the card nor the row is in the window at the press, when the landing fails, or when the two pages have the
  same places. A resize during a movement ends it in the resting look.
- **FR-013** (scroll and focus): The module MUST NOT call `focus()` or `scrollTo()`. The layer's own behaviour
  stands: the page's heading takes the focus without scrolling, the scroll position is the layer's. A tap leaves no
  focus ring and no stuck highlight on a link (WebKit with touch); a keyboard press keeps its ring on the heading as
  today. The copy of the card is never reachable by keyboard or announced.
- **FR-014** (bytes): No recorded byte budget is raised. The movement lives in one new module
  (`assets/js/account-morph.js`, 2,357 bytes compressed as the budget test counts it), loaded after the page is idle on
  account pages only, by the import that already brings `going.js`; it gets its own new budget entry in
  `tools/tests/test_byte_budgets.py` in the form of the other lazy modules (the runtime plus the module, 18 KB). The
  import in `going.js` is about 0.1 KB and the part in `swap.js` (the copy of the page left included) about 0.45 KB, both
  in files outside the page budgets. Styles are about 0.2 KB in `account-hub.css`, which no page budget counts. If the
  module cannot fit, the slice stops and reports; it does not raise a number.

**Slice 3: the row of links on a phone**

- **FR-015**: Where the row of links overflows its box, the edge MUST cut a pill's words where the row rests: at its
  start, or scrolled to where the current pill shows whole. At least 8 px of the words are hidden and at least 24 px
  show; where no padding gives 24, 20 is enough. The closed 16 px fade lies over the cut. Only the pills' side padding
  changes, the same on every pill: of 16 (as drawn), 14, 18, 12 and 20 px, the one that gives the cut in the most
  sections, and the first in that order where several do. If none does, the row stays as drawn. Height, type, gap and
  fade do not change. Where the row fits, nothing changes. From 1024 the row stands on one line: up to 1139 px the
  pills have 12 px at each side and the strip closer spaces (in Arabic, whose words are longer, 8 px up to 1079), the
  same in the Overview's row and the placeholder's; type and press height stay.
- **FR-016**: The padding MUST be chosen by `account-hub.js`, once more when the store's letters arrive after it,
  whether or not the browser announces them (Safari does not), and be one for every page of the account, so that the
  pills stand still from section to section and when the account is entered from another page. It is one custom
  property on the root element, always a plain value (16 px too), read by the row and by the placeholder's row alike.
  It is chosen again only when the width, the words or the letters of the row change; the remembered value is then kept
  unless another cuts in more sections, or it was chosen for other letters. On the way in from outside the account the
  same choice is made on the placeholder's row before it is seen; for that `going.js` asks for the row's two weights of
  letters, then for the script, once a page of a signed-in shopper has loaded. It MUST NOT move the row while it is
  being swiped or during the movement of slice 2. From one section to another whose pill is cut or out of view (pressed
  in the row, or in the header's menu) the next section's row MUST start where that one stood and glide until its
  current pill shows whole, at once only with reduced motion; the press itself moves nothing, only the keyboard's focus
  brings a pill into view before that. Built, at 360, 390, 430 and 1440: English 16, 18, 14 and 16; Arabic 18, 12, 12
  and 16.
- **Limits of FR-015 and FR-016**, taken so that the pills stand still:
  - Profile is the last pill, so with it filled the row rests at its end, where at several widths no pill is cut. A
    page opened from Profile can keep that scroll and show no cut either.
  - A full page load draws the row at 16 px until the script runs, so the pills may move by a step once per full load.
    The same holds for a press made before the script and the letters have been loaded.
  - Full loads of two different sections can choose paddings a step apart; within one load the choice stands. A
    section where that one padding gives no cut goes without it.

### Key Entities

None. No stored data is added or changed.

## Optional safeguards (not owed)

- The product links carry no tracking parameter and no order number.

## Future or Option C items (not built)

- Links from the line pictures on the Overview's recent orders, the Order confirmed page and the emails: not asked.
- A movement between one section and another: their places are the same.

## Success Criteria

- **SC-001**: Every line of every order whose product can be seen opens that product; no line leads to a page that is
  not found.
- **SC-002**: At 390 and 1440, in English and Arabic, in Chromium and WebKit, a recording of the change shows the card
  and the links at places between the two resting boxes in at least three frames, and both resting looks match their
  frames to the pixel as before.
- **SC-003**: No byte budget recorded before this spec changes its number.

## Delivery stage

Stage 3 (My Account), as comments on built work, built after the Stage 3 staging deploy alongside Stage 4.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Compare with the board in English at 390 and 1440, and at 360, 768, 1024 and 1920 for anything that breaks; measure the boxes |
| K-2 | Repeat in Arabic, right to left, numbers left to right |
| K-3 | Every colour, size, space, radius, duration and curve comes from a token |
| K-4 | Keyboard focus, announcements, touch in WebKit (no ring after a tap), reduced motion; no serious or critical axe-core finding |
| K-5 | No error or warning in the console; the byte budgets pass unchanged |
| K-6 | The account, navigation and full suites pass; real browser requests checked on staging in both languages |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | The Order summary's links | C1-Account-Phone and C1-Account-Desktop, the order page's summary (closed) | #308 |
| 2 | The movement between the Overview and a section | C1-Account-Saved sections 4 and 5 | #308 |
| 3 | The row of links: the edge cuts a pill | C1-Account-Saved section 6 | #308 |

Slice 1 stands alone. Slice 3 is built before or with
slice 2, since the padding sets the row's width that slice 2 measures.

### Slice 1: the Order summary's links

- **Rows**: ACCT-06. **FRs**: FR-001 to FR-005. Test first (PHP): a simple product, a variation with two options, a
  variation whose parent is the only thing left, a deleted product, a draft, a product hidden from the catalogue, and
  an Arabic page with and without a translation; each asserts the link's address or its absence and that the markup
  without a link is byte for byte today's; an open option in the words of the page's language. Browser (in t152): the
  press opens the product in place and Back returns to the order
  at its scroll position; a tap in WebKit leaves no ring; the look at rest matches the frame to the pixel.

### Slice 2: the movement

- **Rows**: ACCT-01, ACCT-08. **FRs**: FR-006 to FR-014. Test first (browser, Chromium and WebKit, 390 and 1440, both
  languages): with the animations paused at 0, a half and the end, the card's and the row's boxes are the old, between,
  and the new (the table of FR-009); the copy is gone and the real card shown at the end; a second press at half way
  starts from the measured boxes and never under 240 ms; reduced motion plays nothing; a slow answer shows the skeleton
  with the card and links unmoved, then the movement; a link pressed during the movement takes the press; the focus is
  on the heading and the scroll position is the layer's; a failed landing leaves no copy; no frame is wider than the
  window, and no frame shows neither the placeholder nor the page, nor after a quick answer neither the old content nor
  the new (`quick`); a tap while the old content stands presses nothing of the new page and works right after, and a second
  landing or a new width then leaves no copy and no held height (`unseen`). The time for a shortened way is covered in the
  browser too, by the second press in `morph`: its share of the full time, never under 240 ms. The byte budget test gains
  the module's entry and passes.

### Slice 3: the row of links

- **Rows**: ACCT-01, ACCT-08. **FRs**: FR-015, FR-016. Test first (browser, 360, 390 and 430 wide, both languages,
  with and without a count in "Saved for later"): where the row rests the edge lies inside a pill's words by the two measures, or
  the row fits; the padding is one of the five values; height, gap and fade are unchanged; at 768 and up nothing
  changes; no pill moves from section to section or on the way in from outside, but for the current one's bold words;
  from 1024 to 1440 the six links stand on one line, counts included (`line`); a tap on a cut pill at 390 glides the row
  (`glide`).

## Assumptions

- The measures of FR-009 are computed from `account-hub.css` and the tokens, and agree with the leftover moves
  recorded in 071 FR-025 (the links up to 212 px at 1440); the builder confirms them on the running pages before
  writing the tests.
- Decisions taken while specifying, each for the reason given:
  1. The movement runs at the landing, not at the press: 071 already keeps the real card and links in place until the
     page lands, and the skeleton belongs under them; moving at the press would move them over a page that is not
     there yet.
  2. One method for every browser (FR-006), so that what the owner sees on an iPhone is what the tests see.
  3. The card travels as a copy; the row is the real row. A card that changed size in the page's flow would push
     everything under it for the length of the movement.
  4. 600 ms at desktop widths, 450 ms on a phone, one curve, straight lines. The owner asked for a movement that is
     plain to see without feeling slow; the content starts at 15% of the time, so no moment is blank.
  5. An interrupted movement goes on from where it is, with the time cut to the way left and a floor of 240 ms.
  6. The rule of FR-015 is about the words, because a pill that is not current is only its words; the padding is the
     one thing that changes, by at most 4 px, so the drawn pills stay. Where standing still and the cut cannot both
     be had, standing still wins.
  7. A product that cannot be seen keeps its line without a link, rather than a link to a page that is not found.
  8. The picture's link is not a second stop for the keyboard or a screen reader.

### Open items

1. The owner's look at the movement and the row of links on staging.
