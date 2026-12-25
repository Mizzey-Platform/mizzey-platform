# Feature Specification: in-place navigation, the store without page loads

**Feature Branch**: `071-in-place-navigation`

**Created**: 2026-12-07

**Status**: Draft

**Work type**: requirement (our addition, not owed; see Classification)

**Input**: The owner's instruction of 7 December 2026: the whole store should feel like a single-page application,
smooth, fast and light. Wherever it is applicable, moving between pages and acting on a page happen without a page
reload. Security stays as strong as it is. Built after 068 closes and before 069, so the account, cart and checkout
screens are built on it from the start.

## Classification

No register row asks for navigation without reloads. The nearest rows are context: the store is fast (NFR-02), works on
current Safari and mobile browsers (NFR-14), is keyboard usable (NFR-11), secure (NFR-05) and found by search engines
(NFR-03), and discovery and purchase meet the standard of leading regional stores (VIS-03). This spec is our addition,
recorded as such (a gift, not a reduction of anything owed, and not a promised outcome: EX-31). It changes how pages are
reached, never what a page contains or what any owed row does.

## Register trace [checked]

The rows this layer must keep whole while it changes how pages are reached. None of them asks for the layer itself.

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| NFR-02 | P1 | S1 | Image optimisation, lazy loading, caching and CDN |
| NFR-03 | P1 | S1 | Clean URLs, meta, sitemap, robots, canonical, breadcrumbs, structured data, alt text |
| NFR-05 | P1 | S1 | HTTPS, secure password storage, RBAC, admin protection, input validation, rate limiting, secret management, dependency updates |
| NFR-11 | P1-L | S1 | Keyboard usability, labels, contrast, alt text, semantic structure |
| NFR-14 | P1 | S1 | Current Chrome, Safari, Edge, Firefox plus mobile browsers |
| PLP-06 | P1 | S1 | Filter by category |
| PLP-07 | P1 | S1 | Filter by brand |
| PLP-08 | P1 | S1 | Filter by price range |
| PLP-09 | P1 | S1 | Filter by attribute (size, colour, etc.) |

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| VIS-03 | P1 | The standard of leading regional stores; the layer serves it, it is not owed by it |
| EX-31 | - | No performance or conversion outcome is promised |

## Open contract items

- None in `docs/scope/open-items.json` touches these ids.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Every storefront address still answers a direct request with the complete page, its clean URL, meta, canonical, breadcrumbs and structured data | NFR-03 | provisional |
| AC-2 | Image optimisation, lazy loading and caching work on pages reached in place as on pages loaded in full | NFR-02 | provisional |
| AC-3 | Every in-place request keeps the full request's input validation, nonces and rate limits | NFR-05 | provisional |
| AC-4 | Pages reached in place are keyboard usable with a visible focus and their semantic structure intact | NFR-11 | provisional |
| AC-5 | Navigation and actions work on current Chrome, Safari, Edge, Firefox and mobile browsers, falling back to a full load where in-place cannot run | NFR-14 | provisional |
| AC-6 | Listings filter by category, brand, price range and attribute, applied in place, with the filter kept in the address | PLP-06, PLP-07, PLP-08, PLP-09 | provisional |

Provisional: verified by automated tests; acceptance follows manual testing on staging and the client's approval.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Moving through the store (Priority: High)

A shopper on an iPhone opens the home page, taps a category, a product, then goes Back twice. The header, the tab bar
and the mini cart never redraw; only the content changes, with the drawn transition; Back returns to the same scroll
position; the address bar shows each page's real address.

**Acceptance**: 1. Given any link between storefront pages, when it is followed, then no top-level document load
happens and the content changes in place. 2. Given Back or Forward, then the earlier page shows at its scroll position.
3. Given the page is reloaded or the address is opened in a new tab, then the same page shows in full.

### User Story 2 - Acting on a page (Priority: High)

Filters, sorting and pages of a listing, a product's options, add to cart, quantities and the wishlist answer in place.

**Acceptance**: 1. Given a filter is chosen, then the results change in place and the address carries the filter, so
it can be shared and reloaded. 2. Given add to cart, then the mini cart updates without a load (as today).

### User Story 3 - Nothing breaks when it cannot work (Priority: High)

**Acceptance**: 1. Given script is off, or the in-place request fails or takes too long, then the shopper reaches the
page by a normal load. 2. Given a page that must load in full (Classification of pages, FR-006), then it does.

### Edge Cases

- A link to another site, a file (the invoice PDF), a `#` on the same page, a new tab (Ctrl or Cmd click, middle
  click), a download: the browser's normal behaviour.
- The language switch: a full load (every word and the direction change).
- Signing in or out, and the payment step: a full load (FR-006).
- Staff signed in with the WordPress toolbar: pages change in place too; the toolbar stays (its menus keep working)
  and its page items (Edit Product, Edit Category) follow the page shown. A page whose toolbar state differs from the
  one shown (signed in or out in another tab) loads in full.
- A page whose scripts or styles differ from the current one: its assets load before it shows, once.
- A session that expired while browsing: the next request answers as a page load would (sign-in required). In My Account the
  answer is the sign-in card, so the address loads in full: never the card under a signed-in header (FR-025).
- The server answers an error or a redirect to another site: a normal load of that address.
- Two quick taps: the last one wins; the first request is abandoned.

## Requirements

### Functional Requirements

- **FR-001**: Links between storefront pages MUST change the page in place: the content region is fetched and swapped,
  the header, the announcement strip, the tab bar and the mini cart persist, and the address and title update.
- **FR-002**: The drawn page transition MUST play on every supported browser, WebKit (every iPhone) included, and
  nothing moves under reduced motion.
- **FR-003**: Back and Forward MUST show the earlier page at its scroll position; a reload or a new tab MUST show the
  same page in full (every address answers with the complete page, as today: NFR-03).
- **FR-004**: After each change, focus and announcements MUST behave as a page load would: focus to the page's main
  heading or start, the new title announced, the skip link working (NFR-11, D-21).
- **FR-005**: Every script that acts on page content MUST start on swapped content and stop cleanly on the content it
  leaves (no duplicate listeners, timers or observers; nothing left from the earlier page).
- **FR-006**: These MUST load in full: the language switch, sign in and sign out completion, the payment step and any
  page the payment provider controls, wp-admin and the staff sign-in, a link to another origin, and any page marked to
  opt out. The list lives in one place.
- **FR-007**: Actions on a page (filters, sorting, pagination, product options, add to cart, quantities, wishlist, the
  sign-in card and its code step) MUST answer in place, through the same server handlers as the full request, with the
  address updated where the page's state changes.
- **FR-008**: Security MUST be unchanged: the same nonces, permissions, limits and answers; in-place requests refused
  when cross-site (`Sec-Fetch-Site` or `Origin`); responses that carry anything private sent `Cache-Control: no-store`;
  no CORS headers; nothing private placed in a URL.
  *Whose page* (25 December 2026): a fetched page is matched to the customer by the header's mark, never by the words
  of the email address, which a service in front of the site may rewrite. A page the browser has just loaded again is
  never loaded once more by its own quiet refresh.
- **FR-009**: Analytics MUST count each in-place page change as one page view (the tag manager's history change, the
  Meta pixel's PageView), and never twice for one change.
- **FR-010**: A failed, refused or slow in-place request (about 15 seconds), or an error answer that carries no page
  the theme draws, MUST fall back to a normal load of the same address, so the shopper is never stuck. A drawn 404,
  410 or 500 page shows in place instead (FR-016).
- **FR-011**: Pages likely to be opened next MAY be fetched ahead on hover or touch start, within a small budget, never
  for pages that change state or for signed-in private pages that must not be cached.
- **FR-012**: No new plugin. The mechanism uses what the store already runs (the WordPress Interactivity API and its
  router, already used by the header, the listing and the mini cart), or a small router of our own if slice 1 shows
  the core router cannot meet FR-001 to FR-010.

- **FR-013** (the owner, 7 December 2026: "a way of working we are known for, usable in other projects"): the layer
  MUST be a self-contained module with a documented public interface, and nothing Mizzey-specific inside it: the
  router core, a lifecycle registry where a page script declares itself once (a name, the elements it owns,
  `mount(root, context)` returning its own `unmount`), named events (before leave, after swap, page ready, failed),
  and configuration passed in (the content region, the persistent parts, the full-load rules, the transition, the
  analytics hook) from the theme. Every page script of the store is written against that interface, so a developer
  extends one documented contract instead of guessing. The module carries a short README (how to add a page script,
  how to opt a link out, how to listen for the events) and its own tests. It is written so it can later move into a
  shared package unchanged.
- **FR-014**: The store MUST feel instant, following current practice: the next page is fetched on intent (pointer
  resting on a link about 65 ms, or touch start) and pages in view may be prefetched when idle, within a small budget
  and never on a slow connection or with Save-Data; a page seen in the last minutes shows at once from memory and
  refreshes quietly; the tapped link reacts on pointer down; when the answer is not back within 300 ms the
  loading state the owner chose on 7 December 2026 shows: the skeletons in place of the changing content and a 3px
  Persimmon line on the header's bottom edge; and full loads (language switch, checkout) use the browser's speculation rules where
  supported. Requests are aborted when superseded.

## Success Criteria

- **SC-001**: Following any storefront link (home, category, collection, brand, brands index, search, product, content
  pages, wishlist) causes no top-level document load, measured in Chromium and WebKit.
- **SC-002**: Largest Contentful Paint of a full page load is not worse than on `main` (lab measure, 390 and 1440).
- **SC-003**: The in-place change shows new content faster than a full load of the same page on staging (median of ten).
- **SC-004**: No serious or critical axe-core finding after a change; focus lands as FR-004 says.
- **SC-005**: The full suite passes; every page still answers in full for a direct request.
- **SC-006** (the owner, 7 December 2026): the home page, a category listing and a product page score 100 in
  Lighthouse Performance, Accessibility, Best Practices and SEO, on mobile and desktop, on staging behind its real
  cache, and pass every agentic-browsing audit Lighthouse runs (the owner's "4 of 4, 6 of 6"); any audit that cannot
  reach its target is named with its cause and the measured value.

### Added by the owner on 7 December 2026

- **FR-015 Freshness**: Nothing that changes may show stale after an in-place change, a cached page or Back: the cart
  count and mini cart, a placed order, the signed-in state, prices and stock. The memory cache MUST obey the server's
  `Cache-Control` (`no-store`, `private`), and MUST be emptied on sign in, sign out, any cart change and any order
  placed; pages for signed-in customers are never cached in memory. The page cache on the server keeps its own rules
  (the cart fragments and the session cookie bypass it as today).
- **FR-016 Status pages**: When a page answers 404, 410 or 500 and the theme draws a page for it, that drawn page
  MUST show in place, with the real status kept for search engines on a direct request and the address unchanged. A
  network failure still falls back to a full load (FR-010).
- **FR-017 Performance and SEO first**: Nothing in this layer may lower a full page load's score: the module loads as
  a deferred module after the first paint, adds no render-blocking request, keeps the page within the byte budgets of
  `tools/tests/test_byte_budgets.py`, and keeps every page's own title, meta, canonical and structured data in the
  full response.

### Added by the owner on 22 December 2026

Every press MUST feel answered at once, whether the next page is put in place or loads in full.

- **FR-018 Press**: Every link and button MUST show its press in the first frame after the pointer goes down. A quick
  tap's press stays 160 ms, then eases out. One shared mechanism; a component that draws its own press keeps it.
  Nothing stays pressed or ringed after a tap. Reduced motion changes the ground without movement.
- **FR-019 Header**: The header's controls MUST press one step deeper than the ground they have under a pointer (indigo 100
  over indigo 50), and on the indigo header on the ground they have there. A category link has no ground: the row's line goes to it at once, its words take the primary
  colour and give a little. The Wishlist heart MUST fill at once with the motion of the product card's heart, stay
  filled while the Wishlist is the current page, and empty when the press comes to nothing; a product saved gives it
  that motion once, unfilled. The cart's picture gives the same small motion and is filled while the mini cart is open.
- **FR-020 Places**: Pressing an account section, a header category or a tab bar item MUST move the current look to it
  at once. `aria-current` changes only with the page. Never for a modified press, a new tab or the current place.
- **FR-021 Return**: The look MUST return when the change is cancelled or given up, or the page is shown again from the
  browser's cache. Of two quick presses the last one wins. A change that fails and loads its address in full (FR-010)
  keeps the look, the title and the loading state of the place it goes to until that page is here. They go back only
  when it will not come: Escape, a newer press, or about 15 seconds.
  A newer move on the page (a press on a link that opens in place, on the page shown, or Back within this visit) MUST
  stop a page still on its way in full, by its link or by a change that failed, so that page never lands over the newer
  one. About 15 seconds end the look only: a slower page can still be stopped after them. A search is such a page too. A
  window (a menu, a panel) that takes its own entry out of the history is no newer move: the page pressed in it, or
  just after it closed, comes with its press. Two things are never stopped. A form that posts, on its way to its own
  page: its answer is the page that opens, unless it is stopped with Escape or the browser's own Stop. And a
  request the page may still be saving with: for 15 seconds after any press on a control that is not a link, any field
  changed or any form sent, nothing is stopped, and the newer page loads in full and takes the first one's place. After
  a press on Sign out it is the same with no time limit, also for the page shown, which may be private.
  Known limits: WebKit itself cuts a page's requests the moment another page is asked for in full, with this layer or
  without it. In the first moments of a page, before going.js has loaded, no load is stopped. A page
  the server drew before it finished signing the shopper out can still show until the next change. Back that only closes a
  window leaves a page on its way in full to come; a window that closes while a change in place loads ends that change.
  On a phone so slow that a pressed page is asked for more than 100 ms after its press, a second such press while the
  first page loads can lose its pressed look.
  The quiet refresh of a page shown again by Back waits while a card's press is not answered, for 15 seconds at most,
  then asks for the page again, so neither the press nor the header's count is lost (D-53, #732).
- **FR-022 Full loads**: A link that loads in full MUST keep its press until the page leaves, with the loading line
  after 300 ms. No invented progress and no skeleton. Safari draws nothing more once the next page starts to load, so
  there the press is drawn first and the page asked for one frame later; Safari's own bar shows the loading. A link to a file (the invoice) leaves no page: neither.
  Leaving for another page MUST end a change still in flight, so the page asked for last is the one that opens.
- **FR-023 Waiting**: A button or link that waits for an answer MUST show it within 100 ms.
- **FR-024 Address card**: The account's address card has even space on its sides (24, and 32 from 1024), measured to
  the words. An address names an area once when the street line is the area itself: on the card, on the Overview and on
  an order's page. Stored addresses do not change.
- **FR-025 My Account in place**: For a signed-in shopper the Overview, Orders with its pages, one order, Addresses,
  Profile and Wishlist MUST open in place from each other, the header's menu and the tab bar, in English and Arabic.
  Each section shows its own skeleton when the answer takes longer than 300 ms, with its first content where the real
  one lands; between Orders, Addresses, Profile and Wishlist the head and the links stay still and only the panel under
  them changes. The account's pages stay `no-store`: never kept in memory, fetched ahead or stored, and Back asks the
  server again. Signing in or out, a new account, a password reset, guest tracking, checkout, payment and any address
  with a key or a nonce still load in full (FR-006).
- **FR-026 The header's form**: The header stays through a change and MUST take the form the next page is drawn with
  (the home page's chips, the search row, a product's search control), also over the skeleton, so the content does not
  move on landing. The tab bar, the page's offset under the header and the skeleton's own frame MUST follow the page
  that lands too, whatever page printed the first header, and with WordPress's toolbar shown to staff as without it. A skeleton's parts stand at most 8 px from the landed ones,
  and nothing moves after the landing, in every engine. The home page's and a drawn 404's chips come with the page, so
  its content lands lower than its skeleton (36 px at 390 for the home page). A header printed without the search
  control MUST keep the search row on a product, without the chips.
- **FR-027 A refused address save**: An address form asked for in place MUST answer a save with fields to put right
  with status 200, `ok` false and the errors in its body, as Profile does, so the browser reports no failed request.
  Any other refusal keeps its own status.
- **FR-028 A corrected field**: A field put right MUST drop its error at once, without a save. A form being filled MUST keep
  its typing through a link to a part of its own page (the skip link), Back and Forward.

### Added on 23 December 2026 from review

- **FR-029 A tap around a landing**: The second tap of a double tap on a link MUST press nothing on the page it opened,
  also where a script presses for the finger. Before that page shows, a tap on another link still wins (FR-021). A tap
  while the browser still draws a landing, once the old page has faded, MUST reach the link under it once, and never a
  button: there it only ends the drawing; a mouse press on a button then is treated the same. This is the one exception to
  FR-018, during the landing only (about 400 ms).
  Known limits: with the iPhone press script loaded after this layer, a touch or key within 350 ms of a double tap can
  press the control under the double tap; and an Enter on a button within a second of a double tap can be lost. Both
  need a double tap on a link that lands within about 200 ms, so they are recorded rather than fixed.
- **FR-025, the head's words**: "The head stays still" means its place, not its words. In every change between two
  sections, the Wishlist included, the head names the new one at the press, where it stands: the H1 has the destination
  page's own title ("Profile and password"); the breadcrumb, the section's name ("Profile"). A title that takes a second
  line (Profile's in Arabic on a phone) takes it at the press. Where the page left keeps its title in its own section
  (the Wishlist), the title shows with the placeholder. A change that is given up puts the old words back, and Back or
  Forward during a change names the section it goes to.
  A destination whose title stands elsewhere (the Wishlist, the Overview, one order) MUST NOT write it in the old head:
  the words come with the placeholder, where the page lands them, and nothing moves at the press. The Overview's greeting
  and an order's number are known from the page left and the link pressed. Where the words are not known, a bar stands.
  Words stand only between account pages, beside the real card and links. From a page outside My Account the whole
  placeholder is grey, its title too: a bar in the landed title's place and of its size. Profile's title has a smaller
  size on a phone, and the head takes it at the press.
- **FR-025, the card and the links between account pages** (the owner's comment, 23 December 2026): on every change from
  one account page to another the member card and the row of section links that are on the screen MUST stay, real and
  where they stand, until the page lands, and are never replaced by grey boxes or faded. Only the part that changes shows
  the placeholder. The filled link is the pressed one's, also when the press is on a tile, in the header's menu or on the
  tab bar, where the tab bar's own look moves too. A press on the row of section links or on a tile does not move the tab
  bar until the landing. A placeholder of the card and the links is used only on the way in
  from a page that has none. The motion between the two places, from the landing on, is specs/086 slice 2. On a slow line the
  placeholder waits for its own stylesheet: shown without it, it would push the real card down. The loading line and its
  words come after 300 ms all the same, and if that stylesheet fails to load, no placeholder is drawn.
  Known limits: the Overview, a section and one order have the card and the links in places of their own, so on such a
  change they take their new place from the landing on, moving as specs/086 says (at once with reduced motion). What waits
  stands under the links of the page left, so from the Overview it can stand off where it lands: a section's first part
  up to 27 px on a phone and 43 px from 1024, the Wishlist's 65 px and 102 px, one order's 27 px on a phone. Every other
  change keeps the 4 px of FR-026. The title of a section opened from the Overview or from one order comes with the
  page. From the Overview's link to one order, no section link is pressed, so Overview stays filled until the landing.
  The links with the card (up to 212 px at 1440) move since specs/086, where the greeting and the tiles fade in at
  their places. During
  the short fade WebKit draws on a phone, from the Overview to one order, the title can show twice, up to 27 px apart.
- **FR-025, leaving My Account in full**: a link from My Account that loads its page in full (the cart, the checkout, sign
  out) MUST keep the store's page transition and leave the console clean, for a shopper and for staff with the toolbar.
  The store's pages opt in to the transition first in the head, before any other style. From base.css the opt-in could
  come after the browser's first reading of the page's styles, and Chromium then ended the transition with an error.
- **FR-025 and FR-026, the landing on a phone**: The row of section links MUST wait at the scroll the real row lands
  with, and not move after the landing. Between the placeholder and the page no frame may show neither, in WebKit as
  in Chromium, no placeholder may start once the page left is fading, and the header has the landed page's form from its
  first frame, also while the placeholder goes.
- **FR-026, the sizes**: The account placeholders land within 4 px of the page (but for the limits above), in English and in Arabic, and draw a
  place for a notice the server knows will show, at 390, 768 and 1440. Orders and Addresses are as long as the shopper's
  own lists. The row of links has the links of the page's own row, "Saved for later" (specs/076) with them, never a fixed
  list.
  Known limit: where the length is not known, the placeholder keeps the height of the screen, so on a short page the
  footer comes up at the landing. That is a change from a page outside My Account, an empty list, and the Wishlist.
  Known limits: a card whose height follows its data can differ (an address with more lines, 24 to 48 px; the footer then
  16 to 71 px), and the text bars in a card stand up to 24 px from the nearest line. From a page outside My Account the
  row is the one the server printed with that page, so a saved item added or removed since then shows at the landing.

## Delivery stage

Built after 068 slice 5, before 069. Every later screen spec (069, cart, checkout, order confirmed) states that it is
built on this layer and in place from the start.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | No top-level document load for the slice's links and actions (Chromium and WebKit with touch) |
| K-2 | Back, Forward, reload and a new tab behave as FR-003 says |
| K-3 | Focus and announcements as FR-004; no focus ring after a tap; reduced motion |
| K-4 | Every script on the swapped pages starts and stops cleanly (FR-005): no console error, no duplicate handler after ten changes |
| K-5 | Security as FR-008, with a test for a cross-site in-place request |
| K-6 | The full suite passes |
| K-7 | Checked on staging through the requests a browser makes, both languages |

### The slices, in order

| # | Slice | Covers |
|---|---|---|
| 1 | The navigation core: the router on the storefront, the persistent parts, the transition everywhere, history and scroll, focus, the full-load list, the fallback, analytics page views, loading feedback and the current page in the menu; then the module structure and its public interface (FR-013) and the speed practices (FR-014). Proven on home, category, product and Back | FR-001 to FR-006, FR-009, FR-010, FR-012 to FR-014 |
| 2 | Every Stage 2 page through it, and each of its scripts starting and stopping cleanly; prefetch | FR-005, FR-011 |
| 3 | Actions in place: filters, sorting, pagination with the address kept; product options; wishlist | FR-007 |
| 4 | The signed-in My Account sections open in place, each with its skeleton and its scripts starting and stopping cleanly | FR-005, FR-011, FR-025 to FR-029 |

The sign-in card and the code step are made in-place inside 068 slice 4 (run C), and joined to this layer in slice 1.

### Slice 2 notes: the inventory

The pages. Since slice 1 every storefront link goes in place unless the full-load list names it, so the work of this
slice is the scripts on each page.

| Page type | Links in place | Scripts on its content | Before slice 2 | After |
|---|---|---|---|---|
| Home | Yes | hero slider, sign-up, product cards and rails | Hero and sign-up ran once a document (dead on a later visit; the hero's timer and page listeners kept running); cards and rails left listeners and an observer | Page scripts with an unmount; the cards' and rails' init returns its cleanup |
| Category, tag, shop, search results | Yes | listing.js, product cards | listing.js registered (slice 1); cards as home | Cards as home |
| Brand and collection pages | Yes | term-pages.js (Read more), listing.js, product cards | term-pages.js ran once a document, its resize listener kept | Page script with an unmount |
| Brands index | Yes | brands.js (find a brand) | Ran once a document, its scroll listener kept | Page script with an unmount |
| Product | Yes | product details, buy box, gallery, quantity stepper (ui.js loads stepper.js and toast.js), Quick Look opener, product cards | Details and opener registered; the buy box's init left its scroll, resize, back-forward cache and screen listeners, its name observer and the bar's mark on the body; the stepper's script loaded only when the first page loaded in full had a stepper | The buy box's init returns its cleanup; ui.js registers a page script that loads the stepper's and the toasts' scripts on a page with a stepper reached in place (a page loaded in full keeps the after-load timing, D-21) |
| Text and policy pages, 404 | Yes | reveal.js only | Registered | Unchanged |
| Wishlist | Yes (the one account page in place until slice 4) | wishlist-page.js, product cards | Registered; cards as home | Cards as home |
| Other My Account sections | No in this slice; signed in, yes since slice 4 (FR-025) | account scripts | Out of this slice | Slice 4: page scripts with an unmount |
| Cart, checkout, order pay, order received | No, full load by design (FR-006) | cart and checkout scripts | Out of this slice | Unchanged |

The scripts that stay as they are: header.js, header-lazy.js, mini-cart.js, search.js, search-panel.js, site-parts.js,
ui.js (apart from the stepper loader above), toast.js, stepper.js, overlay-motion.js, haptics.js, early-taps.js, after-load.js and Quick Look's look.js act on the
persistent parts or by delegation on the document, once a document, which is right across changes. The cards' and the
buy box's document listeners at module level are the same kind. A card on a page reached in place starts from the
last cart the page heard of, not from the cart read when the store was first loaded. That cart is dropped, and the
next cards read it again, when a change tells only the count, when a read fails, and when the tab is shown again
(another tab may have changed the cart); a read that fails, is refused or never reaches the site is dropped only if no
later read has taken its place. Whether there is a cart to read is asked of WooCommerce's cookie, not of the header's
count: Back may show a page the browser kept from before the first add. A card that showed its number on the page left
starts with it on the new one (header-lazy.js), so the quiet refresh after Back does not blink it. The hero's focus listeners are on its stop signal too: a focused arrow taken
away with the page fires focusout after the hero has stopped, which restarted its timer on a hero no longer shown.

Prefetch (FR-011) is slice 1's prefetch.js: it asks only for links that change in place, so the cart, checkout
and sign-out are never prefetched. The account's sections change in place but are private, so the theme names them
in `prefetch.exclude` (those of `fullLoad.except`, and the storefront Wishlist page in the language
shown), checked for every intent (hover, touch, press, idle); unit tests prove both, and t147 checks the theme's values
for a guest and signed in. The speculation rules exclude the full-load paths and are off for a signed-in visitor. A change to
the wishlist (the card's heart, the buy box's, the Wishlist page) says `mizzey-wishlist-changed`, one of the events
that empty the memory cache, so a page kept or used once cannot show an old heart.

Proof: `mizzey-site/tests/browser/page-scripts-unit.cjs` (K-4, ten changes per page type, Chromium and WebKit with
touch, English and Arabic, no site needed; hero, sign-up, term pages and brands also from a page loaded in full) and
the FR-011 tests in `navigation-unit.cjs`. Not proven by a test: the buy box's one-time `load` listener on its stop
signal (the harness page has always loaded by the time the buy box starts).

## Assumptions

- The WordPress Interactivity API router can swap the content region of the block templates and the classic
  WooCommerce templates the theme overrides; slice 1 proves it first and records the choice (FR-012).
- The page cache keeps serving full pages; in-place requests fetch the same pages, so they are cached the same way.
- WebKit was left out of cross-document view transitions on 30 November 2026 because going back closed its page; a
  same-document transition does not have that fault, which slice 1 confirms.

### Open items

None. The owner set the order on 7 December 2026: after 068, before 069.
