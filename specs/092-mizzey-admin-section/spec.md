# Feature Specification: one Mizzey store section for the store's own settings

**Feature Branch**: `092-mizzey-admin-section`

**Created**: 2026-12-25

**Status**: Draft

**Work type**: requirement

**PBI**: the rows stay where they are owned: #278 (ADM-159), #251 (ROLE-09) and #324 (HND-03). This spec changes
where the store's own settings screens are found and how they are named. It moves no row and adds no setting, role,
capability or permission.

**Input**: the owner's request of 21 December 2026: gather the settings built for this store into one clear section
under the CoreX menu, so it is obvious which parts are the store's own. Staff are not technical and no developer is
there after handover. Order screens stay where WooCommerce staff expect them. Option names, capabilities, WPML
strings and the tests that pin a location are kept, or a test is changed knowingly. The screens were listed and each
line used here was checked against the code on 25 December 2026 by reading only; nothing was run on a site.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |
| ROLE-09 | P1-L | S1 | Role-based access applied using the standard commerce role set: no staff account receives owner-level access by default |
| HND-03 | DLV | S1 | Documentation: setup, deployment, environment variables, integrations, and an Arabic administrator guide covering the English interface |

The section is how ADM-159's "presented consistently" is met for our own screens: they are presented in one place,
with one naming, beside the standard store screens. It adds no function.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ADM-140, ADM-143, ADM-145 | DEF | "Operations Console: a dedicated admin landing page combining the day's outstanding work", today's summary and quick actions are deferred. The new page is an index of settings only: no orders, figures, queues or actions (FR-008) |
| ADM-159a | P2 | No Arabic admin text is written. Right-to-left is handled as layout only (FR-010) |
| ROLE-07, ROLE-08 | P1 | Shop manager (Admin) and Administrator (Owner) are the launch staff roles |
| ROLE-05 | DEF | The Marketing account of specs/064 holds one setting of ours, Marketing tags, and keeps exactly that |
| ADM-85 to ADM-93 | P1, P1-L | The order list and order screen are WooCommerce's and are not moved or linked differently |
| SHIP-14 | P1 | "visible in admin": Carrier statuses stays at the path specs/087 names |

## Open contract items

- None opened by this spec. No open contradiction in `docs/scope/open-items.json` touches a traced row.

## What was found (read on 25 December 2026)

| # | Where | What it is |
|---|---|---|
| F-1 | `mizzey-site/src`: `Cart/PopularNow.php:105`, `I18n/LanguagesCheckScreen.php:40`, `Security/LimitsScreen.php:40`, `Signups/SignupScreen.php:38`, `StoreWords/StoreWordsScreen.php:42`, `Search/Synonyms.php:354` | Six screens of ours under the WooCommerce menu |
| F-2 | `Emails/Transport.php:137`, `Marketing/TagManager.php:72`, `SecondRelease/ReleaseSwitch.php:39`, `Security/SiteCredit.php:173`, `Seo/SearchSettings.php:52`, `Security/StaffActivityScreen.php:36` | Five under Settings and one under Users. Twelve menu lines in three menus, none marked as the store's own |
| F-3 | The same twelve files | Five open with `manage_options` (Limits, Email delivery, Second release, Site credit, Activity log), six with `manage_woocommerce`, and Marketing tags with `mizzey_manage_tracking`. Each checks its capability again when it draws and when it saves |
| F-4 | `woocommerce_general_settings`: `Invoices/InvoiceSettings.php:33`, `Storefront/ContactLinks.php:34`, `Accounts/GoogleSignIn.php:59`, `Cart/GuestCartRetention.php:33`, `Promotions/Combination.php:32` | Our fields inside WooCommerce, Settings, General |
| F-5 | `woocommerce_get_settings_products`: `Storefront/DefaultSorting.php:28` and `ProductQuickLook.php:66` (General), `Stock/StockSourceAdmin.php:36` and `Stock/Erp/ErpSettings.php:43` (Inventory), `Storefront/ProductPage.php:51-52` and `Shipping/DeliveryDates.php:43` (our section Product page) | Our fields inside WooCommerce, Settings, Products |
| F-6 | `Address/AddressDirectoryAdmin.php:35-36`, `Shipping/CarrierStatus.php:118-119`, `Payments/PayTabs/PayTabsGateway.php` | Two sections of ours under Shipping and our gateway under Payments |
| F-7 | CoreX 0.47.0 (`corex.lock`), `corex-config/src/Settings/AdminDashboard.php:66` | The CoreX menu is the slug `corex-settings`, made with `manage_options`. A plugin joins with a plain `add_submenu_page( 'corex-settings', ... )`. CoreX's own Guides entry opens with `read` (`corex-guides/src/GuidesScreen.php:47`), so WordPress already shows the CoreX menu to staff who cannot open its first entry |
| F-8 | `corex-config/src/AdminUi/CorexScreens.php` and `corex-core/src/Admin/AdminPage.php` (`railItems`) | A page whose slug starts with `corex-` gets the CoreX look, with a side list of CoreX's own screens. For a user without `manage_options` WordPress re-points the menu, and the side list then falls back to its fixed list of every CoreX screen, which that user cannot open |
| F-9 | `mizzey-site/tests/email-inventory.json`, `tools/tests/test_launch_security_s6.py`, `test_staff_sends.py`, t85, t104, t137 | Addresses such as `admin.php?page=mizzey-limits` and `options-general.php?page=mizzey-email-delivery` are written in alert emails and read by tests |
| F-10 | `docs/settings-needed-for-operation.md`, `docs/security-baseline.md`, and strings or comments in thirteen files under `mizzey-site/src` | Staff-facing text names the old menu paths ("WooCommerce, Limits", "Settings, Email delivery") |

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | One entry, "Mizzey store", under the CoreX menu opens a page that lists every settings screen built for this store, in the groups and order of "The layout", each with its name and one line saying what it is for | ADM-159 | provisional |
| AC-2 | The twelve screens of F-1 and F-2 are opened from that page and have no line of their own in the WooCommerce, Settings or Users menus. Each still opens at its old address with the same title, fields and saved values | ADM-159 | provisional |
| AC-3 | The store's fields inside WooCommerce's settings stay where they are, and the page links to each by tab and section and names the heading to look for. The order list and order screen are not changed | ADM-159 | provisional |
| AC-4 | Every member of staff finds on the page exactly the screens they could open before this change. A screen only the Administrator could open is not listed for, and still refuses, anyone else | ROLE-09 | provisional |
| AC-5 | When the CoreX menu is not there, the same page stands as a top menu entry of its own, and every screen is still reached from it and from its old address | ADM-159 | provisional |
| AC-6 | The page works with the keyboard alone and reads in order with a screen reader, is in English, and mirrors when the admin is shown right to left | ADM-159 | provisional |
| AC-7 | The operation settings document and every staff-facing text of ours name the new path for the twelve screens, and keep the old path for what stayed | HND-03, ADM-159 | provisional |

Provisional until checked on staging through real browser requests and accepted under MS-UAT-2026-027.

## The layout

One menu entry, one page, five groups. "Moved" means the screen's menu line is gone and the page is how staff reach
it. "Linked" means the setting stays inside WooCommerce and the card opens it there.

| Group | Card | The one line | Opens | Who |
|---|---|---|---|---|
| Shop front | Store words | The store's own sentences, in English and Arabic | Moved | Manager |
| Shop front | Popular now | The products an empty cart suggests | Moved | Manager |
| Shop front | Search synonyms | Words and spellings that find the same products | Moved | Manager |
| Shop front | Languages check | What one language has and the other is missing | Moved | Manager |
| Shop front | Product page | Returns, authenticity and delivery lines, and delivery dates | Linked: Products, Product page | Manager |
| Shop front | Shop pages | The default product order and how Quick look opens | Linked: Products, General | Manager |
| Shop front | Store contact | The WhatsApp number and greeting | Linked: General, heading "Store contact" | Manager |
| Shop front | Promotional banners | The banners, their dates and their places | Linked: WooCommerce, Promotional banners | Manager |
| Orders, delivery and payment | Carrier statuses | Which order status each carrier status means | Linked: Shipping, Carrier statuses | Manager |
| Orders, delivery and payment | Address list | The places a customer can choose for delivery | Linked: Shipping, Address list | Manager |
| Orders, delivery and payment | Invoices | The legal name, numbers and note printed on an invoice | Linked: General, heading "Invoices" | Manager |
| Orders, delivery and payment | Card payments | Card payment on or off, and whether it is connected | Linked: Payments, PayTabs | Manager |
| Orders, delivery and payment | Cart and promotions | How long a guest's cart is kept, and whether promotions combine | Linked: General | Manager |
| Stock | Stock source and ERP | Where stock figures come from, and the exchange with the ERP | Linked: Products, Inventory | Manager |
| Customers and marketing | Sign-ups | The email sign-up list, to read and search | Moved | Manager |
| Customers and marketing | Marketing tags | The Tag Manager container and the product feeds | Moved | Manager, Marketing |
| Customers and marketing | Search engines | Redirects, missing pages, sitemap and verification codes | Moved | Manager |
| Customers and marketing | Google sign-in | The keys for "Continue with Google" | Linked: General, heading "Google sign-in" | Manager |
| Owner only | Limits and bot check | How many requests each limit allows, and the bot check keys | Moved | Owner |
| Owner only | Activity log | What staff changed, and when | Moved | Owner |
| Owner only | Email delivery | How email is sent, and a test message | Moved | Owner |
| Owner only | Second release | Turns on the second release's customer features | Moved | Owner |
| Owner only | Site credit | The credit line in the browser console and `/humans.txt` | Moved | Owner |

A linked card carries a second,
smaller line, for example "Opens WooCommerce, Settings, General. Look for the heading Invoices."

**Untouched and not listed**: the order list and order screen with our panels, filters and buttons; product, page
and category fields; the price history, schedule and search engine boxes; the customer panel on a user profile; the
dashboard widget; our notices. They belong to the record they sit on, and staff find them there.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Finding a store setting (Priority: High)

1. **Given** I am a Shop manager, **When** I open the CoreX menu, **Then** I land on "Mizzey store" and see the
   groups Shop front, Orders, delivery and payment, Stock, and Customers and marketing, with no Owner only group
   (AC-1, AC-4).
2. **Given** that page, **When** I choose "Store words", **Then** the Store words screen opens as before, the menu
   still shows Mizzey store as where I am, and a "Mizzey store" link above the title takes me back (AC-2).
3. **Given** that page, **When** I choose "Invoices", **Then** WooCommerce, Settings, General opens, and the card
   had told me to look for the heading Invoices (AC-3).
4. **Given** I am the Administrator, **Then** I see all five groups, and the WooCommerce, Settings and Users menus
   hold none of the twelve lines (AC-1, AC-2).

### User Story 2 - Nothing lost, nothing gained (Priority: High)

1. **Given** an alert email that links to `admin.php?page=mizzey-limits`, **When** the Administrator follows it,
   **Then** Limits opens. **When** a Shop manager follows it, **Then** it is refused, as before (AC-2, AC-4).
2. **Given** the Marketing account, **Then** the page shows one card, Marketing tags, and
   `options-general.php?page=mizzey-marketing-tags` still opens and saves (AC-4).
3. **Given** the CoreX settings plugin is switched off, **Then** "Mizzey store" is a top menu entry and every card
   still opens (AC-5).

### Edge Cases

- **A user who holds none of the three capabilities.** No entry, and the address is refused by WordPress.
- **A group with no card the user may open.** The group and its heading are not printed.
- **CoreX renames its menu slug.** The page finds no `corex-settings` menu and stands as its own top entry (AC-5).
- **WooCommerce is off.** Linked cards are not printed; moved screens that need no WooCommerce still open.
- **A setting added later.** It joins by one line in the list of FR-001; a unit test fails when a screen of ours is
  registered and not listed.
- **Phone width.** The cards stack in one column and each is at least 44 px high.

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| A menu entry under another plugin's menu | WordPress `add_submenu_page`, with a position | None |
| A menu shown to staff who cannot open its first entry | WordPress re-points the top entry to the first one the user may open | None. CoreX's Guides entry already relies on it |
| One place that lists the store's own settings across WooCommerce's tabs and our screens | Nothing. WordPress and WooCommerce list by their own menus | The page of FR-002, and the list behind it |
| A registered screen with no menu line | WordPress keeps a page registered when its menu line is taken out after the page is resolved | None |

## Requirements

### Functional Requirements

- **FR-001 One list.** A class in `mizzey-site/src/Admin` holds the table of "The layout": group, name, line,
  target (a page slug with its present parent, or a WooCommerce tab, section and heading), capability, and moved or
  linked. The page, the menu changes and the tests all read this one list (AC-1).
- **FR-002 The entry and the page.** `add_submenu_page( 'corex-settings', ... )` adds "Mizzey store" with the slug
  `mizzey-store`, after CoreX has made its menu: second for a user who has CoreX's own Overview, first for everyone
  else, so that the CoreX menu opens it and not the CoreX guides. The page prints a heading, one sentence ("The
  settings built for this store. WooCommerce's own settings stay under WooCommerce."), then each group as a heading
  and a list of cards. A card is one link whose text is the name, followed by its line (AC-1).
- **FR-003 The look.** The page uses the WordPress admin's own page frame, headings and cards, like the screens it
  opens, and one small sheet of ours. It does not use the CoreX shell (D-4) (AC-1, AC-6).
- **FR-004 Who sees it.** The entry is registered with the first of `manage_woocommerce`, `manage_options` and
  `mizzey_manage_tracking` that the user holds; a user with none gets no entry. A card is printed only when the
  user holds that card's own capability, which is the capability its screen checks today. No role or capability is
  written (AC-4).
- **FR-005 Moved screens.** Each of the twelve stays registered exactly as now: same parent, slug, capability and
  callback, so its address, its screen id and its saves do not change. Its menu line is taken out only after
  WordPress has resolved the page, and while one of them is open the menu marks Mizzey store as the current entry.
  Each prints a "Mizzey store" link above its title. Its own capability checks stay in place (AC-2, AC-4).
- **FR-006 Linked settings.** No field, section, option, save handler or heading inside WooCommerce's settings is
  moved or renamed. A card links to the tab and section, and names the heading where the fields share a tab. The
  path "WooCommerce, Settings, Shipping, Carrier statuses" of specs/087 stays true (AC-3).
- **FR-007 Names kept.** No option name, capability, nonce, form action, page slug or WPML admin text
  (`wpml-config.xml`) is changed (AC-2).
- **FR-008 An index only.** The page shows no order, figure, count, queue, status or action button (ADM-140,
  ADM-143 and ADM-145 are deferred). It reads nothing but the list and the user's capabilities (AC-1).
- **FR-009 Without CoreX.** When no `corex-settings` menu exists at the time ours is added, the same page is added
  as a top menu entry "Mizzey store" with the same slug. Nothing else depends on CoreX: no CoreX class is called
  (AC-5).
- **FR-010 Keyboard, screen reader, direction.** One `h1`, one `h2` a group, each group a list; every card is
  reached by Tab in reading order and shows WordPress's own focus ring; a card's line is tied to its link as its
  description; nothing needs a script or a pointer. The sheet uses logical properties only, so the page mirrors
  when the admin is right to left. Text is English, in the `mizzey-site` text domain (AC-6).
- **FR-011 The words.** Every string, comment and document of ours that names an old menu path of the twelve says
  "CoreX, Mizzey store, <name>" instead. `docs/settings-needed-for-operation.md` gains a short section on the page
  and its groups. Paths into WooCommerce's settings are not changed (AC-7).
- **FR-012 Third-party files.** No file of CoreX, WooCommerce or any other plugin is edited.

## Admin design

Admin design is outside the design scope (owner, 2 December 2026). The page follows the WordPress admin's own
headings, cards and links. No board exists and none is drawn.

## Decisions taken

Decided here with the recommended option, under the owner's standing instruction of 20 December 2026. Each may be
overruled by the owner.

| # | Decision | Reason |
|---|---|---|
| D-1 | The twelve screens of our own move into the section; their menu lines go | They are the store's own and sat in three menus with nothing marking them. One place is what staff can learn |
| D-2 | Fields inside WooCommerce's settings stay and are linked | Moving them means rebuilding WooCommerce's save, field types and previews for some thirty fields, and changing t137, t132 and the paths of specs/087 and the operation document, for no gain a link does not give. Staff also expect invoice, shipping and payment settings under WooCommerce |
| D-3 | Order screens and fields on products, pages, categories and customers are untouched and not listed | They are part of daily work on a record, not settings. The owner asked for orders to stay |
| D-4 | The page uses the WordPress look, with the slug `mizzey-store`, not the CoreX shell | The twelve screens it opens have the WordPress look; the shell's side list would show a Shop manager CoreX screens they cannot open (F-8); and the page then needs nothing from CoreX but the menu slug |
| D-5 | One menu entry, five groups, ordered by how often staff need them, Owner only last | Fewer entries. A Shop manager never sees the last group |
| D-6 | The entry is second in the CoreX menu for a user with CoreX's Overview, and first for everyone else | A press on the CoreX menu opens its first line, which would otherwise be the CoreX guides |
| D-7 | The entry opens with whichever of the three capabilities the user holds, and each card keeps its screen's own | The CoreX menu itself needs `manage_options`, most of our screens `manage_woocommerce`. Nobody loses a screen and nobody gains one |
| D-8 | Screens keep their registration and old address; only the menu line goes | Alert emails, documents, bookmarks and tests point at those addresses (F-9). No redirect is needed and none can break |
| D-9 | With no CoreX menu, the page becomes its own top entry | The settings must stay reachable whatever happens to CoreX |
| D-10 | No Arabic admin text; right to left by layout only | ADM-159 makes the admin English, ADM-159a (Arabic admin) is P2 |
| D-11 | Promotional banners keeps its line under WooCommerce and is also linked | It is content staff add to, like products, not a setting |
| D-12 | The site scenario is t196 | t195 is the highest on main and on every pushed branch (checked 25 December 2026) |

## Notes

- **A landing page is deferred (ADM-140).** The page is kept to a list of settings so that it is not the Operations
  Console. Figures or shortcuts on it would be that deferred row.
- **The top label is CoreX's**, "COREX FRAMEWORK". A plainer label for store staff is a CoreX task, not done here.
- **Seen, not changed**: the CoreX shell's side list offers every CoreX screen to a user who cannot open them (F-8,
  read in the code, not run). It affects CoreX's Guides screen today and is a CoreX task.

## Optional safeguards (not owed)

None.

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| Moving WooCommerce-tab fields into screens of our own | Not requested; D-2 |
| Today's figures, queues or quick actions on the page | ADM-140, ADM-143, ADM-145 (DEF) |
| Arabic admin text | ADM-159a (P2) |
| A search box over the settings | Not requested |

## Success Criteria

- **SC-001**: From the Mizzey store page, every card opens its setting in one press, for each of the three roles.
- **SC-002**: Every address of the twelve screens that worked before this change works after it, for the same users.
- **SC-003**: The WooCommerce, Settings and Users menus hold no line of ours except Promotional banners.

## Delivery stage

Contractual stage: S1. Engineering timing: after Stage 4 is on staging, before the full regression.

## Slices

Each slice is one pull request, test first. Unit tests use the PHP harness pattern of `tools/tests`; the site
scenario is `mizzey-site/tests/integration/t196-mizzey-store-section.php`, grown slice by slice. Every slice ends
with the guards, the review, and a check through real browser requests as Administrator, Shop manager and the
Marketing account (#246).

### Slice 1: the page and who sees it

Criteria: AC-1, AC-3, AC-4, AC-5, AC-6. FR-001 to FR-004, FR-006, FR-008 to FR-010, FR-012. The old menu lines are
still there after this slice, so nothing is lost if it ships alone.

Files: `mizzey-site/src/Admin/StoreSection.php` and `StoreSectionScreen.php` (new), the plugin's registration list,
`mizzey-site/assets/admin-store-section.css` (new), `tools/tests/test_store_section.py`, t196 part A.

- Unit (harness): the list holds the 23 cards of "The layout" in order; every `add_submenu_page`, `add_options_page`
  and `add_users_page` in `mizzey-site/src` is in the list with the capability its file uses; for each of the three
  capabilities the cards printed are exactly those the capability opens; an empty group prints nothing; with no
  `corex-settings` menu the page is a top entry; the markup has one `h1`, an `h2` a group and a described link a
  card; the sheet holds no `left` or `right` property; the page prints no figure and no form.
- Site (t196 A, over HTTP): as Administrator, Shop manager and the Marketing account, the page answers 200 with the
  cards of that role and no other; a customer account is refused; each linked address answers 200 for the Shop
  manager and carries the heading its card names.

### Slice 2: the menu lines move

Criteria: AC-2, AC-4. FR-005, FR-007.

Files: `StoreSectionScreen.php`, the twelve files of F-1 and F-2 (the back link only), t196 part B.

- Unit (harness): with the list loaded, the twelve lines are taken out of the three menus and the registration
  calls are unchanged.
- Site (t196 B, over HTTP): for each of the twelve, the old address answers 200 for a role that holds its
  capability and is refused for one that does not; the menu printed on any admin page holds none of the twelve
  lines; on a moved screen the menu marks Mizzey store as current and the back link is there; one option saved
  through Store words and one through Marketing tags reads back.
- Existing tests that pin an address, all to stay green unchanged: t85 and `test_staff_sends.py`
  (`options-general.php?page=mizzey-email-delivery`), t104 (`options-general.php?page=` Marketing tags),
  t137 (`admin.php?page=mizzey-store-words`), t133, t98, t132, t159, t182, t183, `_signup-cycle.php`,
  `test_launch_security_s6.py` (`page=mizzey-limits`), `test_site_credit.py`, and `tests/email-inventory.json`.
  t103, t137, t162, t81 and t194 pin WooCommerce settings addresses, which do not change.

### Slice 3: the words and the document

Criteria: AC-7. FR-011. Released to staging together with slice 2.

Files: the strings and comments that name an old path under `mizzey-site/src` (thirteen files, among them
`Security/StaffActivityScreen.php`, `LimitsScreen.php`, `TurnstileSettings.php`, `Signups/SignupScreen.php`,
`StoreWords/StoreWordsScreen.php`), `docs/settings-needed-for-operation.md`, `docs/security-baseline.md`,
`tools/tests/test_store_section.py`, t196 part C.

- Unit (harness): no file under `mizzey-site/src` or `docs` names one of the twelve by its old menu path; the
  operation document names each of the 23 cards.
- Changed knowingly: the check messages of t85 ("Settings, Email delivery") and t104 ("Settings, Marketing tags"),
  and the header comments of t133, t183, `test_site_credit.py` and `test_store_words.py`. They are words only;
  what they test stays.
- Site (t196 C): a notice or alert that names one of the twelve screens carries the new path.

Run: `python -m unittest tools.tests.test_store_section`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t196`.

## Known limits

- The top menu label stays "COREX FRAMEWORK"; staff are told in the operation document that Mizzey store is under it.
- A linked card opens the right tab and section, not the exact field; the card names the heading to look for.
- A moved screen has no menu line, so it is reached from the page, a link, or its address.
- Text already sent or stored (an old alert email, an order note) keeps the old path words. Its link still works.
- The Arabic administrator guide, if already drafted with the old paths, is updated with the operation document.

## Assumptions

- CoreX stays at the version in `corex.lock` (0.47.0), where the menu slug is `corex-settings`.
- Shop manager holds `manage_woocommerce` and not `manage_options`, as WooCommerce ships it; the Marketing account
  holds `mizzey_manage_tracking` and neither of the others (specs/064).
- WordPress keeps re-pointing a top menu entry to the first entry a user may open, as it does for CoreX's Guides.
