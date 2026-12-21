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
- A session that expired while browsing: the next request answers as a page load would (sign-in required).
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

The sign-in card and the code step are made in-place inside 068 slice 4 (run C), and joined to this layer in slice 1.

## Assumptions

- The WordPress Interactivity API router can swap the content region of the block templates and the classic
  WooCommerce templates the theme overrides; slice 1 proves it first and records the choice (FR-012).
- The page cache keeps serving full pages; in-place requests fetch the same pages, so they are cached the same way.
- WebKit was left out of cross-document view transitions on 30 November 2026 because going back closed its page; a
  same-document transition does not have that fault, which slice 1 confirms.

### Open items

None. The owner set the order on 7 December 2026: after 068, before 069.
