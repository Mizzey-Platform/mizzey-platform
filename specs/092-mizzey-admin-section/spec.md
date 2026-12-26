# Feature Specification: the store's own settings inside CoreX

**Feature Branch**: `092-mizzey-admin-section`

**Created**: 2026-12-25

**Status**: Draft, rewritten on 25 December 2026 after the owner's correction. Slice 1 of the first draft is built on
this branch and is not merged; this spec replaces its page (see "What becomes of slice 1").

**Work type**: requirement

**PBI**: the rows stay where they are owned: #278 (ADM-159), #251 (ROLE-09) and #324 (HND-03). This spec changes
where the store's own settings are opened and saved, and how they are laid out. It moves no register row, and adds
no setting, role, capability or permission.

**Input**: the owner's request of 21 December 2026: gather the settings built for this store into one clear place
under the CoreX menu. His correction of 25 December 2026: a page of links is not that. The settings themselves are
inside CoreX, where a change is made and saved. His rule: whatever would break what was built in WooCommerce, or
make it harder to use there, stays under WooCommerce; every setting that can belong to CoreX goes into CoreX. On the
same day he agreed to the store's identity in the admin, on his terms (see "The store's identity in the admin").
Every line below was checked against the code on 25 December 2026 by reading only; nothing was run on a site.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |
| ROLE-09 | P1-L | S1 | Role-based access applied using the standard commerce role set: no staff account receives owner-level access by default |
| HND-03 | DLV | S1 | Documentation: setup, deployment, environment variables, integrations, and an Arabic administrator guide covering the English interface |

**What the rows carry, and what they do not.** ADM-159's "presented consistently" carries the screens built in this
engagement being presented in one place, with one frame, one naming and one way of saving. ROLE-09 carries every
setting keeping exactly the people who open and save it today. HND-03 carries the documents naming the new paths.
The rest is internal organisation and is no contracted row: which page a setting sits on, its address, the redirect
of an old address, saving without a page load, and the wording and layout repairs of "Refining the settings pages".
They add no function and are how the three rows are met. The store's identity in the admin is supported by no row;
it is kept apart under "Optional safeguards (not owed)" and is never presented as a deliverable.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ADM-140, ADM-143, ADM-145 | DEF | The Operations Console, today's summary and quick actions are deferred. No page here shows an order, a figure of the day, a queue or a shortcut that is not a setting |
| ADM-159a | P2 | No Arabic admin text is written. Right to left is handled as layout only |
| ROLE-05 | DEF | The Marketing account of specs/064 holds one setting of ours, Marketing tags. It keeps exactly that |
| SSC-13 | P1 | "Preview" is offered on Store words, Store contact and Product page (`Storefront/Preview.php`). It moves with those three forms and is not changed |
| PDP-14, PDP-15, PDP-16, CMS-10, ADM-92, AUTH-10, AUTH-13 | P1, P1-L | The rows whose fields move out of WooCommerce's settings tabs. Their options, their rules and what the storefront reads stay as they are |
| SHIP-14 | P1 | "visible in admin": Carrier statuses stays at the path specs/087 names |
| ADM-85 to ADM-93 | P1, P1-L | The order list and order screen are WooCommerce's and are not moved |

## Open contract items

- None opened by this spec. No open contradiction in `docs/scope/open-items.json` touches a traced row.

## What was found (read on 25 December 2026)

| # | Where | What it is |
|---|---|---|
| F-1 | CoreX 0.47.0 (`corex.lock`), `corex-config/src/Options/OptionPage.php`, `OptionPageScreen.php`, `Settings/SettingsStore.php` | A declared option page stores each field as one text value under the name `corex_<key>`, and offers text, email, address, media, select, tick box and password. It has no text area that keeps lines, no number, no list of choices, no page picker, no list of rows, no rule of the setting's own, and its address is `corex-page-<slug>` |
| F-2 | Our sixteen settings | Their options are named `mizzey_*` and are read by name all over the store. Seven are lists, tables or arrays (Popular now, Search synonyms, Site credit, the limits, the bot check keys, the delivery days, the sitemap's kinds). Three are read-only lists (Sign-ups, Activity log, Languages check). One holds no option at all (Email delivery). None fits F-1 without renaming or reshaping what is stored |
| F-3 | `corex-core/src/Admin/AdminPage.php` | `open()` and `close()` return the CoreX frame as text: the side list, the heading, the notices' place and the content. `tabs()` returns CoreX's tab strip. They check nothing and store nothing. The side list is built from the live CoreX menu, which holds only the lines the signed-in person may open |
| F-4 | `corex-config/src/AdminUi/CorexScreens.php`, the same on CoreX's main branch | CoreX loads its look, its notices' place and its help only on a screen whose address starts `corex-`. A page of ours with another address under the CoreX menu gets none of it |
| F-5 | `AdminPage.php`, `railItems()` | A screen CoreX does not know is given the section `option-page`. Drawn with that section, every unknown line in the side list is marked current at once; drawn with any other, none is. CoreX's specification 133 says the new frame matches the current screen by its address |
| F-6 | CoreX's specification 133 (admin redesign), on its main branch and in no release: User Story 5, FR-010 to FR-012 | A page added under the CoreX menu and drawn with `AdminPage::open()`, and the classes `corex-surface`, `corex-toast` and `corex-settings__save`, keep working in the new look with no change. A screen that declares nothing sits under a last group, More. The filter `corex_admin_screens` lets a screen name its group, icon and order |
| F-7 | `Invoices/InvoiceSettings.php`, `Storefront/ContactLinks.php`, `Accounts/GoogleSignIn.php`, `Storefront/ProductPage.php`, `Shipping/DeliveryDates.php` | Four settings are fields inside WooCommerce's settings tabs, declared as WooCommerce field lists. `Storefront/Preview.php:270-272` already saves two of those lists outside WooCommerce's screen, with WooCommerce's own `save_fields`, so the same lists can be drawn and saved on a screen of ours with the stored form and the rules unchanged |
| F-8 | `Marketing/TagManager.php`, `SecondRelease/ReleaseSwitch.php`, `Security/SiteCredit.php` | Three screens save through WordPress's `options.php`. The "saved" line and Site credit's refusal are printed for them by WordPress only because they sit under Settings; under another menu the screen prints them itself |
| F-9 | `Marketing/TagManager.php:37` | Marketing tags saves with `mizzey_manage_tracking` through the filter `option_page_capability_mizzey-marketing-tags`. The other fifteen check `manage_woocommerce` or `manage_options` when they draw and again when they save |
| F-10 | `Security/StaffDoor.php:146` | The staff sign-in page is the store's own and switches CoreX's sign-in look off. CoreX's "Admin logo" setting (`brand.logo_url`) is read only by that look (`corex-config/src/Branding/AdminBranding.php`), so on this site it is shown nowhere today. The side list of a CoreX screen always draws CoreX's own mark |
| F-11 | `tests/email-inventory.json`, `tools/tests/test_launch_security_s6.py`, `test_staff_sends.py`, `test_site_credit.py`, t85, t99, t104, t132, t137 | Addresses such as `admin.php?page=mizzey-limits`, and the place of Store contact and Product page inside WooCommerce's settings, are written in alert emails and read by tests |
| F-12 | `I18n/LanguagesCheck.php:630-631`, `LanguagesCheckScreen.php:118` | The languages check links to, and counts on, WooCommerce's General and Products tabs for the WhatsApp greeting, the returns summary and the authenticity statement |

## The split

Sixteen settings go inside CoreX. Seven stay under WooCommerce. The code moved none from one column to the other.

| Setting | Where | Why, from the code |
|---|---|---|
| Store words, Popular now, Search synonyms, Languages check, Sign-ups, Search engines, Marketing tags, Limits and bot check, Activity log, Email delivery, Second release, Site credit | Inside CoreX | Twelve screens of our own with their own forms. Nothing of WooCommerce's holds them but a menu line |
| Store contact, Invoices, Google sign-in | Inside CoreX | Headings of ours appended to WooCommerce's General tab. No field of WooCommerce's reads them or sits among them |
| Product page (with the delivery dates) | Inside CoreX | A section of ours on the Products tab that holds only our fields |
| Card payments | WooCommerce | A WooCommerce payment gateway. Its form, its save and its on or off switch are WooCommerce's (`PayTabsGateway`) |
| Carrier statuses, Address list | WooCommerce | Sections of the Shipping tab beside the carrier's own section. specs/087 and SHIP-14 name that path |
| Stock source and ERP | WooCommerce | Fields among WooCommerce's own stock settings on the Inventory tab, with action links and field types made for that screen |
| Cart and promotions | WooCommerce | The guest cart's days sit inside WooCommerce's coupon settings, after one of its own fields (`GuestCartRetention.php`), and the combining rule beside them |
| Shop pages | WooCommerce | The default product order is WooCommerce's own option `woocommerce_default_catalog_orderby`. One setting has one home, and it is WooCommerce's. Quick look sits beside it |
| Promotional banners | WooCommerce | Content that staff add to, like products, with WooCommerce's list screen. Not a setting |

## The pages

Four pages under the CoreX menu, each with tabs. The names are for a shop owner, not for the code.

| Page (address) | The one line under its title | Tabs, in order | Who |
|---|---|---|---|
| Shop details (`corex-mizzey-shop`) | What the shop tells its customers about itself | Store contact, Invoices, Product page, Popular now | Manager |
| Words and languages (`corex-mizzey-words`) | The shop's own sentences, and what a search understands | Store words, Search synonyms, Languages check | Manager |
| Customers and marketing (`corex-mizzey-customers`) | Who signed up, how customers sign in, and how the shop is measured and found | Sign-ups, Google sign-in, Marketing tags, Search engines | Manager; the Marketing account for Marketing tags alone |
| Site and security (`corex-mizzey-site`) | The limits, the log, email and what is released | Limits and bot check, Activity log, Email delivery, Second release, Site credit | Owner |

A tab's address is `admin.php?page=<page>&tab=<tab>`, for example `admin.php?page=corex-mizzey-site&tab=limits`.
A page opens on the first tab the person may open.

**Untouched and not listed**: the seven settings that stay under WooCommerce; the order list and order screen with
our panels, filters and buttons; product, page and category fields; the customer panel on a user profile; the
dashboard widget; our notices. They belong to the record or the screen they sit on.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | The sixteen settings of "The split" are opened, changed and saved on the four pages of "The pages", under the CoreX menu, each page with one title, one line and its tabs | ADM-159 | provisional |
| AC-2 | Every option keeps its name and its stored form, and every rule that cleans or refuses a value still runs. A value saved before this change reads the same after it, in the admin and on the storefront | ADM-159 | provisional |
| AC-3 | No setting is in two places: the WooCommerce, Settings and Users menus hold none of the twelve lines, and WooCommerce's General and Products tabs hold none of the moved headings or the Product page section | ADM-159 | provisional |
| AC-4 | Every old address of a moved setting leads to its new tab, for the same people, with what the address carried. No alert, notice or document of ours sends anyone to an address that is gone | ADM-159, HND-03 | provisional |
| AC-5 | Each setting is opened and saved by exactly the people who open and save it today: the Shop manager, the Administrator and the Marketing account see their own tabs and no other, and a request without the right is refused | ROLE-09 | provisional |
| AC-6 | With CoreX's menu absent, the same four pages stand under a top menu entry of the store's own, in WordPress's frame, and every setting is still opened and saved | ADM-159 | provisional |
| AC-7 | A save answers in place: the page is not loaded again, the answer is said beside the save button and to a screen reader, and a refused value is named beside its field. With scripts off the same form saves by an ordinary post | ADM-159 | provisional |
| AC-8 | Every page works with the keyboard alone, keeps a visible focus that a touch does not leave behind, mirrors when the admin is right to left, and at 375 px scrolls sideways nowhere but inside a table's own frame | ADM-159 | provisional |
| AC-9 | The pages are in English, with the plain titles, labels and help of "Refining the settings pages", and the faults named there are gone | ADM-159 | provisional |
| AC-10 | The operation settings document and every staff-facing text of ours name the new path of the sixteen, and keep the WooCommerce path of the seven | HND-03, ADM-159 | provisional |

Provisional until checked on staging through real browser requests and accepted under MS-UAT-2026-027.

## Criteria and their tests

| # | Unit (harness, `tools/tests/test_store_section.py`) | Site (over HTTP, `tests/integration/t196-mizzey-store-section.php`) |
|---|---|---|
| AC-1 | The list holds four pages and sixteen tabs in the order of "The pages"; every `add_submenu_page`, `add_options_page` and `add_users_page` under `mizzey-site/src` is either a page of the list or on a short named list of screens that are not settings | Each of the sixteen tabs answers 200 for a person who holds its right and carries its title |
| AC-2 | For each moved option, the name posted and the name stored are those of the code before this change; each cleaning rule is called by the new save path | One value saved through every tab that saves reads back with `get_option` in its old form; a value written before the change is shown by the tab |
| AC-3 | `woocommerce_general_settings` and `woocommerce_get_settings_products` return none of the moved field ids, and `woocommerce_get_sections_products` no Product page | The menu printed on an admin page holds none of the twelve lines; WooCommerce's General and Products tabs hold no moved heading |
| AC-4 | The table of old addresses names all twelve screens and the Product page section, each with its tab | Each old address answers a redirect to its tab, with `s`, `paged` and the like carried; `tests/email-inventory.json` holds no old address |
| AC-5 | For each of the three capabilities, the tabs offered are exactly those the capability opens today | As Administrator, Shop manager, the Marketing account and a customer: the tabs shown, a save accepted and a save refused are the same sets as before the change |
| AC-6 | With no `corex-settings` menu, the pages are registered under a top entry and the frame is WordPress's | With CoreX itself (`corex-core`) off for the scenario's own requests, one tab of each page opens and saves. CoreX's settings plugin alone is not enough: at 0.47.0 the core starts its code, menu included, while the plugin is off |
| AC-7 | The answer to a save asked for in place is JSON with the message, the values kept and the fields refused; the same request without that header is a redirect | A browser run: a save with no navigation, the message in the status place, a refused value beside its field; the same with scripts off |
| AC-8 | The sheet holds no `left` or `right` property and no hover rule outside `@media (hover: hover)` | A browser run at 1280 px and 375 px, left to right and right to left, with Tab alone; WebKit with touch for the focus mark |
| AC-9 | Each fault of "Refining the settings pages" has a check of its own | The titles, lines and labels of the drawings are on the pages |
| AC-10 | No file under `mizzey-site/src` or `docs` names an old menu path of the sixteen; the operation document names the four pages and their tabs | A notice or alert that names a moved setting carries the new path |

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Changing a store setting where it lives (Priority: High)

1. **Given** I am a Shop manager, **When** I open the CoreX menu, **Then** I see Shop details, Words and languages,
   and Customers and marketing, and no Site and security (AC-1, AC-5).
2. **Given** Shop details, **When** I open Invoices, change the legal name and press Save, **Then** the page stays,
   "Saved." is said beside the button, and the next invoice carries the new name (AC-1, AC-2, AC-7).
3. **Given** the Product page tab, **When** I type a cut-off of 25:70 and save, **Then** the field is marked, its
   line says it is not a time and that 14:00 is kept, and nothing else of the form is lost (AC-2, AC-7).
4. **Given** WooCommerce, Settings, General, **Then** it holds no Invoices, Store contact or Google sign-in heading,
   and one line says where they are now (AC-3).

### User Story 2 - Nothing lost, nobody gains (Priority: High)

1. **Given** an alert email sent last month that links to `admin.php?page=mizzey-limits`, **When** the Administrator
   follows it, **Then** the Limits tab opens. **When** a Shop manager follows it, **Then** it is refused (AC-4, AC-5).
2. **Given** the Marketing account, **Then** the CoreX menu shows Customers and marketing with the Marketing tags tab
   alone, and its save is accepted (AC-5).
3. **Given** CoreX itself is switched off, **Then** "Mizzey store" is a top menu entry with the four
   pages under it, and each setting opens and saves (AC-6).

### User Story 3 - On a phone, with a keyboard, right to left (Priority: Medium)

1. **Given** a 375 px screen, **Then** the tabs can be reached, the save button is in reach without scrolling to the
   end of a long form, and only a table scrolls sideways, inside its frame (AC-8).
2. **Given** the keyboard alone, **Then** Tab goes through the tabs, the fields and the save button in reading
   order, and after a refused save the focus is on the first refused field (AC-7, AC-8).

### Edge Cases

- **A person who holds none of the three capabilities.** No page, and each address is refused.
- **A tab the person may not open, asked for by its address.** Refused with 403, as the screen refuses today.
- **A tab that does not exist.** The page's first tab the person may open.
- **WooCommerce is off.** The tabs whose fields WooCommerce saves (Store contact, Invoices, Product page, Google
  sign-in) and Popular now are not offered. The others open.
- **Two people save one setting at once.** As today: the last save wins, except Search synonyms, which refuses a
  list changed since it was opened and now keeps what was typed in the box (see fault U-9).
- **A save asked for in place fails on the way** (no answer, or a sign-in that has ended). The form says it was not
  saved and what to do, and what was typed stays.
- **A setting added later.** It joins by one entry in the list of FR-001; a unit test fails when a screen of ours
  is registered and not listed.

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| A settings page declared in one line | CoreX `OptionPage` | It cannot hold our options as they are stored (F-1, F-2). Not used |
| The CoreX frame, tabs, cards, save row and notices on a page of our own | CoreX `AdminPage::open()`, `close()`, `tabs()`, and the classes `corex-surface`, `corex-field`, `corex-settings__save` | None. Used as they are |
| Drawing a WooCommerce field list outside its screen | WooCommerce `output_fields` draws its own table, hover tips and scripts | The help would stay in hover tips and a secret would be printed (U-1, U-3). A small renderer of ours for the eight field types in use |
| Saving a WooCommerce field list outside its screen | WooCommerce `woocommerce_update_options()`, with its cleaning by type and the `woocommerce_admin_settings_sanitize_option_*` filters | None. Used as it is, as `Preview.php` already does |
| A menu shown to staff who cannot open its first line | WordPress opens a menu at the first of its lines the person may open | None |
| Sending an old address on | Nothing: WordPress refuses an address whose page is gone | The table and redirect of FR-006 |
| The current line in CoreX's side list for a page it does not know | Nothing in 0.47.0 (F-5) | FR-004, until the upgrade |
| An admin colour scheme a person may choose | WordPress `wp_admin_css_color()` and the profile's picker | None for choosing. The scheme's sheet is ours (identity) |

## Requirements

### Functional Requirements

- **FR-001 One list.** `mizzey-site/src/Admin/StoreSection.php` holds the four pages and their tabs: page address,
  title, line, tab key, tab name, the class and method that draws the tab's content, the capability, and the old
  address. The menu, the frame, the redirects, the documents' check and the tests read this list and nothing else
  (AC-1).
- **FR-002 Our own screens, CoreX's frame.** No setting is declared as a CoreX `OptionPage` (F-1, F-2). Each page
  is registered with `add_submenu_page( 'corex-settings', ... )` under an address that starts `corex-mizzey-`, so
  that CoreX loads its look there (F-4), and is drawn by `Admin/StoreFrame.php` with `AdminPage::open()`, CoreX's
  tab strip and `close()`. No file of CoreX, WooCommerce or any other plugin is edited (AC-1).
- **FR-003 What a tab is.** Each of the twelve screens keeps its class. Its drawing is split in two: the content,
  which the tab prints, and the outer frame and title, which go. Its save handler, its nonce, its action name and
  its capability checks stay where they are; only the address it returns to changes (AC-2, AC-5).
- **FR-004 Reading as one of CoreX's screens.** In 0.47.0 the frame is opened with a section of the store's own, so
  that no line is wrongly marked, and the frame then marks its own line current in the side list it was given:
  the class and `aria-current` on the one link whose address is the page's. A unit test pins the markup this
  relies on; where the markup differs, nothing is added. The breadcrumb ends with the page's title. This
  requirement is taken out when CoreX is upgraded to the frame that matches by address (F-5, F-6) (AC-1).
- **FR-005 Names and stored form kept.** No option name, stored form, capability, nonce, admin-post action or WPML
  admin text (`wpml-config.xml`) changes. The three settings that saved through `options.php` keep their
  `register_setting` call, so their cleaning rule still runs on every `update_option`, and are saved by an
  admin-post handler of their own with the same capability (Marketing tags: `mizzey_manage_tracking`) (AC-2, AC-5).
- **FR-006 The fields that sat in WooCommerce.** The field lists of Store contact, Invoices, Google sign-in and
  Product page with the delivery dates stay declared where they are, as WooCommerce field lists. They are no longer
  added to `woocommerce_general_settings`, `woocommerce_get_settings_products` or
  `woocommerce_get_sections_products`. `Admin/StoreFields.php` draws them, and one handler saves them with
  `woocommerce_update_options()`, so WooCommerce's cleaning by type and our rules for the cut-off
  and the holidays run as before. The Preview button of SSC-13 is offered on the new forms of Store contact,
  Product page and Store words and keeps its own handler (AC-2, AC-3).
- **FR-007 Old addresses.** A request for an old address of the twelve, or for
  `wc-settings&tab=products&section=mizzey_product_page`, is sent to its tab before WordPress checks access to the
  page, with the rest of its query kept. Every address our code writes (alert emails, notices, the languages check,
  links between screens) comes from the list of FR-001. WooCommerce's General tab shows one line naming where
  Invoices, Store contact and Google sign-in are, until the person dismisses it (AC-3, AC-4).
- **FR-008 Rights.** A page is registered with the first capability, of those its tabs ask for, that the person
  holds; a person with none gets no page. A tab is offered, drawn and saved only with its own capability, which is
  the one its screen checks today. No role or capability is written. CoreX's own rights are not asked for: the
  frame checks nothing (F-3) (AC-5).
- **FR-009 Without CoreX.** When no `corex-settings` menu exists at the time ours is added, or CoreX's frame cannot
  be had, the four pages are added under a top entry "Mizzey store" with the same addresses, and `StoreFrame` draws
  WordPress's own frame, title and tabs. The content of a tab is the same markup in both frames (AC-6).
- **FR-010 Saving in place.** A form marked for it is sent by a script of ours with `fetch`, asking for JSON. The
  handler answers with the message, the values as kept and the fields refused, each with its reason. The script
  writes the message into a status place beside the save button, marks each refused field and ties its reason to
  it, moves the focus to the first one, and puts the kept values back in the fields. A tab opened from the strip is
  loaded in place, with the address and the browser's Back in step. Leaving with unsaved changes asks first. With
  scripts off, the form posts and the tab links load as ordinary pages, and the answer is printed in the same
  places (AC-7).
- **FR-011 Keyboard, focus, direction, phone.** One `h1` a page, the tabs as CoreX's own strip, an `h2` for each
  group of fields. Every control is reached by Tab in reading order. The focus mark is shown for the keyboard and
  is not left behind by a touch. The sheet of ours uses logical properties only. At 375 px a form is one column,
  each press target is at least 44 px, and a table scrolls inside its own frame (AC-8).
- **FR-012 The words.** Every string, comment and document of ours that names an old menu path of the sixteen says
  "CoreX, <page>, <tab>" instead. `docs/settings-needed-for-operation.md` and `docs/security-baseline.md` follow,
  and the first gains a short part on the four pages. Paths of the seven that stay are not changed (AC-10).
- **FR-013 Not a console.** No page shows an order, a figure of the day, a queue or a shortcut that is not a
  setting (ADM-140, ADM-143 and ADM-145 are deferred). The figures a screen already shows about its own subject
  (the limits' last 24 hours, the sign-ups' count) stay with it.

## Refining the settings pages

CoreX's own parts are used: its frame, tab strip, cards, fields, save row and notices. No part is designed anew.

**The layout of every tab.** One title and one plain line for the page. Related fields under one `h2`, in a card.
A label above its field, and the help as a visible line under it, never only in a hover tip. The save button in
CoreX's save row, which stays in reach on a long form, with the answer beside it. A refusal beside its field. A
list with nothing in it says so in words. A long list has its search above it and its pages below it. Arabic fields
are marked right to left inside an English form.

**The faults read in the present screens.** Each is repaired in the slice that moves its screen, and nothing else
is redesigned.

| # | Screen | Fault | Repair |
|---|---|---|---|
| U-1 | Google sign-in | The saved client secret is printed back into the page, and saving the form with the box empty erases it | The secret is never printed. An empty box keeps the one saved, and a tick removes it, as the bot check keys already work |
| U-2 | Google sign-in | Nothing says whether sign-in with Google is on, and the return address the Google project must be given is not shown | A line says on or off and why; the return address is shown to copy |
| U-3 | Store contact, Invoices, Product page | The help is in hover tips, which a touch or a keyboard reaches poorly | Each help is a visible line under its field |
| U-4 | Store contact | A WhatsApp number of the wrong length is saved and silently gives no link | The line under the field says the number cannot be used and how to write it. What is stored does not change |
| U-5 | Marketing tags | A container id of the wrong form is saved as empty, under "Settings saved" | The id is refused beside its field, with the form it must have, and the one saved before stays. An empty box still removes it |
| U-6 | Limits and bot check | One "Nothing was saved" for the whole table, though the code knows which rows were wrong; the title says Limits only | The wrong number or window is marked in its row. The tab is named Limits and bot check |
| U-7 | Search engines | Three unrelated forms run on one page; a table with nothing in it is an empty frame; every row's button reads "Remove"; the missing pages stop at 100 without saying so | Three groups under headings; an empty list says so; each button names its row; the list says it shows the 100 asked for most |
| U-8 | Activity log | The outcome is printed as the code's word (success, failure, denied) while the filter says Succeeded, Failed, Refused; an order note's date is not in the site's format; seven columns at phone width | The filter's words in the table; the site's date format; the table scrolls in its own frame |
| U-9 | Search synonyms | A save refused because the list changed elsewhere tells the person to press the browser's Back to find what they typed | With saving in place, what was typed stays in the box and the message says so |
| U-10 | Sign-ups, Activity log | "Newer" and "Older" with no word on where one is | "Page 2 of 7" between them |

## The store's identity in the admin

The owner agreed on 25 December 2026, on these terms: only if it really looks better; a refinement of one screen is
fine where something needs repair; modest effort; the best practice for an interface; not rushed and not half done.
It is no register row (see "Optional safeguards (not owed)") and it restyles no screen of WordPress or WooCommerce
beyond what a WordPress colour scheme does.

**The colour scheme.** One scheme, "Mizzey", registered with `wp_admin_css_color()`. Its colours come from
`design/tokens/tokens.json` and from no other place. Its sheet is generated from WordPress's own scheme sheet of
the version in `stack.lock.json`, with the colours replaced, in both reading directions; a test fails when the
committed sheet is not what the generator gives, and a WordPress upgrade regenerates it.

| Painted by the scheme | Proposed token | On | Contrast to reach | Computed from the token values |
|---|---|---|---|---|
| Menu and toolbar text | `brand.cream` #F3F1E9 | `indigo.700` #1A2850 | 4.5:1 | 12.7:1 |
| Menu, hover and open | `brand.white` on `indigo.500` #3A55A0 | the fill | 4.5:1 | 7.0:1 |
| Current item | `brand.white` on `brand.royal-indigo` #263B73, with a `brand.persimmon` #FF6A4A edge at the start side | the fill; the edge against the fill | 4.5:1; 3:1 | 10.7:1; 3.8:1 |
| Count bubbles | `brand.ink` #1E1E1E on `brand.persimmon` | the fill | 4.5:1 | 5.9:1 |
| Primary buttons | `brand.white` on `brand.royal-indigo`; hover on `indigo.700` | the fill | 4.5:1 | 10.7:1 |
| Links | `brand.royal-indigo` | white and WordPress's grey page | 4.5:1 | 10.7:1 and about 9:1 |
| Focus ring | `indigo.500` on light surfaces, `brand.cream` on the menu | what it sits against | 3:1 | 7.0:1; 12.7:1 |

Persimmon is 2.8:1 on white, so it is never text, never a link and never a fill under white text. The fill of the
current item is 1.3:1 against the menu, which is why the edge carries the mark. Every pair is measured again in the
browser, in each state, by the slice's test; a pair below its figure is changed before the slice is done.

**Who gets it.** A member of staff created after the release starts with it. A member of staff whose stored scheme
is WordPress's default is moved to it once, at the release; anyone whose stored scheme is another one chose it, and
is left alone. WordPress stores the default for every account, so a person who chose the default on purpose cannot
be told from one who never chose: they are moved once, and their next choice holds. Everyone can change the scheme
in their profile, as today, and nothing overrides that choice. Customer accounts are not touched.

**CoreX's screens.** Around a CoreX screen the WordPress menu and toolbar take the scheme. Inside its frame CoreX
paints with its own colours, light or dark, in 0.47.0 and in its new design, and the scheme does not reach in. The
new design shows the CoreX menu as one item on a CoreX screen, by style alone; the scheme is checked against that
at the upgrade.

**The logo.** The store's mark is saved through CoreX's own "Admin logo" setting, so that it is right wherever
CoreX shows it. On this site at 0.47.0 that is nowhere (F-10). Where staff see the mark is therefore a question for
the drawings: the proposal is one place, the heading of the store's four pages, and the icon of the "Mizzey store"
entry when CoreX is off.

## Drawings first

No slice that a person sees is built before the owner has seen its pictures and said yes. The pictures are made in
the design workspace, with CoreX's own parts and the store's tokens, and are filed under `design/` with the date.
They must show:

1. **The four pages**, each at 1280 px and 375 px, with its title, line and tab strip, in CoreX 0.47.0's frame.
2. **One tab of each kind**: a plain form (Invoices), a form in two languages (Product page), a list with search
   and pages (Sign-ups), a table of numbers (Limits and bot check), a long text list (Search synonyms), and a
   read-only report (Languages check).
3. **The states of a save**: untouched, changed and not yet saved, saving, saved, one field refused, and the
   request failed.
4. **An empty list**, and a secret that is saved and not shown.
5. **The same page without CoreX**, in WordPress's frame, to show nothing is lost.
6. **The same page in CoreX's new design**, as far as its specification 133 describes it: under the group More,
   and under a named group, so the owner can choose.
7. **The colour scheme** on the dashboard, on a WooCommerce order list and around a CoreX screen: menu, current
   item, hover, an open submenu, a count bubble, a primary button, a link and the focus ring, with the measured
   contrast of each written beside it, next to WordPress's default for comparison.
8. **The mark**: each place it could sit, and the page with none.
9. **Right to left**: one page and the menu.

## What becomes of slice 1

Slice 1 built one page of 23 cards (`StoreSection.php`, `StoreSectionScreen.php`, `admin-store-section.css`, t196,
`test_store_section.py`). It is on this branch only and was never released, so no address of it is kept.

- The page and its menu entry are removed. With four pages in the menu, an index of the same sixteen would be the
  second place the owner asked not to have.
- `StoreSection.php` is kept as the one list, rewritten to pages and tabs. Its rule that every screen of ours must
  be listed, and its test, stay.
- `StoreSectionScreen.php` gives way to `StoreFrame.php`. The sheet is replaced by the pages' sheet.
- The seven settings that stay under WooCommerce are named, with their paths, in the operation document. A list of
  links to them inside CoreX is a default the owner may change (D-6).

## Admin design

Admin design is outside the design scope (owner, 2 December 2026) except for what he released on 25 December 2026:
the pictures of "Drawings first". No board exists beyond them. The pages follow CoreX's own parts.

## Decisions taken

Decided here with the recommended option, under the owner's standing instruction of 20 December 2026. Each may be
overruled by the owner.

| # | Decision | Reason |
|---|---|---|
| D-1 | Screens of our own in CoreX's frame, not CoreX's `OptionPage` | F-1 and F-2: `OptionPage` would rename and reshape every option, and has no place for a list, a table or a rule of the setting's own |
| D-2 | Addresses start `corex-mizzey-` | F-4: it is how CoreX recognises a screen to dress, now and on its main branch. The old addresses redirect |
| D-3 | Four pages with tabs, not sixteen menu lines and not one page | Three to five tabs a page, each page one subject a shop owner would name. A Shop manager never sees the fourth |
| D-4 | The four settings from WooCommerce's tabs keep their field lists and are saved by WooCommerce's own function | The stored form and every rule stay byte for byte, and `Preview.php` already proves the route |
| D-5 | The three `options.php` forms get an admin-post handler | `options.php` cannot answer in place and prints its messages only under Settings (F-8). `register_setting` stays, so the cleaning rule still runs |
| D-6 | No list of links to the seven WooCommerce settings inside CoreX | The owner's correction was against a page of links. The document names them |
| D-7 | The frame marks its own line in CoreX 0.47.0's side list | Without it the side list shows no current line on our pages (F-5). It is guarded by a test and leaves with the upgrade |
| D-8 | A dismissible line on WooCommerce's General tab says where the three headings went | Staff who learned the old place are told once, without a second copy of the fields |
| D-9 | Alert emails and notices written from now carry the new address | One hop fewer. Emails already sent keep working through the redirect |
| D-10 | No Arabic admin text; right to left by layout only | ADM-159 makes the admin English; ADM-159a is P2 |
| D-11 | The site scenario stays t196 and is rewritten | t197 and t198 are taken on other branches |

## Defaults the owner may change

| # | Default | The other choice |
|---|---|---|
| O-1 | The four page names and which tab sits on which page | Any regrouping; it is one list (FR-001) |
| O-2 | The page order: Shop details, Words and languages, Customers and marketing, Site and security | Any order |
| O-3 | Invoices sits on Shop details | On a page of its own, or with Customers and marketing |
| O-4 | No list of the seven WooCommerce settings inside CoreX (D-6) | A fifth line, "In WooCommerce", with seven links |
| O-5 | The line on WooCommerce's General tab (D-8) | No line |
| O-6 | In CoreX's new design, the pages sit where it puts an undeclared screen (More) until the upgrade names a group | A named group, chosen from the drawings |
| O-7 | Staff on WordPress's default scheme are moved to the Mizzey scheme once | Only new staff get it; the others choose it themselves |
| O-8 | The mark in the heading of the four pages | No mark, or another place from the drawings |
| O-9 | A malformed Tag Manager id is refused and the id saved before stays (U-5) | Save it as empty, as today, with a message |

## Notes

- **The top label is CoreX's**, "COREX FRAMEWORK". A plainer label is CoreX's to change; its specification 133
  makes the visible word "CoreX".
- **CoreX's refusal.** A person refused one of the four pages is refused by WordPress, and CoreX may draw its own
  denied screen there. The site scenario checks that the answer is a refusal and that nothing of the page is shown.
- **A CoreX task is raised**, not built here, for F-5: the side list marks every unknown screen or none.

## Optional safeguards (not owed)

| # | Item | Standing |
|---|---|---|
| OS-1 | The store's identity in the admin: the Mizzey colour scheme and the mark | Supported by no register row. Agreed by the owner on 25 December 2026 on his terms. Before its slice is built he records how it stands under M-1; until then it is not built, and it is never presented as a deliverable |

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| Moving the seven WooCommerce settings | Against the owner's rule; "The split" |
| Today's figures, queues or quick actions on a page | ADM-140, ADM-143, ADM-145 (DEF) |
| Arabic admin text | ADM-159a (P2) |
| A search box over the settings | CoreX's new design brings WordPress's command palette |
| A restyle of WordPress's or WooCommerce's own screens | Not asked for |
| Naming a group and an icon through `corex_admin_screens` | With the CoreX upgrade, when its set of icons is released |

## Success Criteria

- **SC-001**: Each of the sixteen settings is changed and saved from its tab without the page loading again, by
  each role that holds it.
- **SC-002**: Every address of the twelve screens that worked before this change reaches the same setting after it,
  for the same people.
- **SC-003**: A search of WooCommerce's settings, and of the WooCommerce, Settings and Users menus, finds none of
  the sixteen.
- **SC-004**: A value of every moved option, written before the change, is read unchanged after it.

## Delivery stage

Contractual stage: S1. Engineering timing: after Stage 4 is on staging, before the full regression.

## Slices

Each slice is one pull request, test first, and can be released alone: a setting not yet moved stays where it is
today, whole. Unit tests use the PHP harness pattern of `tools/tests`; the site scenario is t196, grown slice by
slice. Every slice a person sees waits for the pictures of "Drawings first", and ends with the guards, the review,
and a check through real browser requests as Administrator, Shop manager and the Marketing account (#246).

### Slice 2: the frame, and Site and security

Criteria: AC-1, AC-2, AC-4, AC-5, AC-6. FR-001 to FR-005, FR-007 to FR-009, FR-013. Faults U-6, U-8, U-10.
The smallest audience first: only the Administrator sees this page.

Files: `mizzey-site/src/Admin/StoreSection.php` (rewritten), `Admin/StoreFrame.php` (new),
`Admin/StoreSectionScreen.php` (removed), `mizzey-site/assets/admin-store-section.css` (replaced),
`Security/LimitsScreen.php`, `Security/TurnstileSettings.php`, `Security/StaffActivityScreen.php`,
`Emails/Transport.php`, `SecondRelease/ReleaseSwitch.php`, `Security/SiteCredit.php`,
`Security/SecurityAlerts.php` (the alert's address), `mizzey-site/mizzey-site.php`, `StoreWords/WordsList.php`
(the staff files list), `tests/email-inventory.json`, `tools/tests/test_store_section.py`, t196.

- Unit: the list; the frame with CoreX and without; the current line (FR-004); the five old addresses; the two
  `options.php` settings saved by their own handler with the cleaning rule called; the row marked in a refused
  limit.
- Site: the five tabs as Administrator; refused as Shop manager; each old address redirects; one save a tab.
- Changed knowingly: `test_launch_security_s6.py` (`page=mizzey-limits`), `test_staff_sends.py` and t85 (Email
  delivery's address), `test_site_credit.py`. What they test stays.

### Slice 3: Words and languages

Criteria: AC-1, AC-2, AC-4, AC-5. FR-003, FR-006 (the Preview button of Store words), FR-007.

Files: `StoreWords/StoreWordsScreen.php`, `Search/Synonyms.php`, `I18n/LanguagesCheckScreen.php`,
`Storefront/Preview.php` (where the Store words button is offered), `Admin/StoreSection.php`, t196,
`tools/tests/test_store_section.py`.

- Site: the three tabs as Shop manager; Store words' search, place filter and pages keep working inside the tab; a
  save and a Preview from the tab; the old addresses redirect.
- Changed knowingly: t137 (`admin.php?page=mizzey-store-words`), the header comments of t133 and
  `test_store_words.py`.

### Slice 4: Customers and marketing

Criteria: AC-1 to AC-5. FR-003, FR-005, FR-006, FR-008. Faults U-1, U-2, U-5, U-7, U-10. The first fields to leave
WooCommerce's tabs.

Files: `Admin/StoreFields.php` (new: the renderer and the one save handler), `Signups/SignupScreen.php`,
`Marketing/TagManager.php`, `Marketing/Events.php` (its fields on the Marketing tags form),
`Seo/SearchSettings.php`, `Accounts/GoogleSignIn.php`, `Admin/StoreSection.php`, t196,
`tools/tests/test_store_section.py`.

- Unit: the Google fields are gone from `woocommerce_general_settings`; the secret is not in the markup; an empty
  box keeps it and the tick removes it; a malformed container id answers with its message.
- Site: the Marketing account sees and saves Marketing tags alone, and is refused the other three tabs; the Shop
  manager sees four.
- Changed knowingly: t104 (the Marketing tags address), `_signup-cycle.php` if it names the Sign-ups address.

### Slice 5: Shop details

Criteria: AC-1 to AC-5. FR-006, FR-007. Faults U-3, U-4. The largest slice: it carries the Preview of SSC-13.

Files: `Storefront/ContactLinks.php`, `Invoices/InvoiceSettings.php`, `Storefront/ProductPage.php`,
`Shipping/DeliveryDates.php`, `Cart/PopularNow.php`, `Storefront/Preview.php`, `I18n/LanguagesCheck.php` and
`LanguagesCheckScreen.php` (the links and the count move from WooCommerce's tabs to ours, F-12),
`Admin/StoreSection.php`, t196, `tools/tests/test_store_section.py`.

- Unit: the three field lists are gone from WooCommerce's filters and the Product page section from its sections;
  each option id is posted and stored under its old name; the cut-off and holiday rules refuse as before and name
  their field.
- Site: a value of each kind saved and read back (text, text in two languages, page picker, number, choice, days,
  cut-off, holidays, a shipping zone's estimate); the old Product page address redirects; the line on WooCommerce's
  General tab; Preview from Store contact and from Product page opens the storefront with the unsaved words.
- Changed knowingly: t137 parts B and D (the forms' address), t132 (the links the languages check gives), t99 (the
  contact fields are no longer in `woocommerce_general_settings`). t57 and t59 pin Cart and promotions, which stay.

### Slice 6: saving in place

Criteria: AC-7, AC-8, AC-9. FR-010, FR-011. Fault U-9.

Files: `mizzey-site/assets/admin-store-settings.js` (new), `Admin/SaveAnswer.php` (new: JSON or redirect, one
place), the save handlers of the sixteen (they hand their result to `SaveAnswer`), `Admin/StoreFrame.php`, the
pages' sheet, t196, `tools/tests/test_store_section.py`, and a browser scenario.

- Unit: each handler's answer in both forms; the sheet's rules of AC-8.
- Browser: the rows of AC-7 and AC-8 in "Criteria and their tests".

### Slice 7: the words and the documents

Criteria: AC-10. FR-012. Released with slice 6 or after it.

Files: the strings and comments under `mizzey-site/src` that name an old path,
`docs/settings-needed-for-operation.md`, `docs/security-baseline.md`, `tools/tests/test_store_section.py`,
`tools/tests/test_settings_document.py`, t196.

- Unit: no file under `mizzey-site/src` or `docs` names an old menu path of the sixteen; the operation document
  names the four pages, their sixteen tabs and the seven WooCommerce paths.

### Slice 8: the store's identity

Not started before the owner's record of OS-1 and his yes to pictures 7 and 8. No criterion of this spec depends on
it.

Files: `mizzey-site/src/Admin/AdminScheme.php` (new), `mizzey-site/assets/admin-scheme.css` and its right-to-left
twin (generated), the generator under `tools/`, `mizzey-site/mizzey-site.php`, a unit test and a browser scenario.

- Unit: the committed sheets are what the generator gives from `design/tokens/tokens.json`; the scheme is
  registered; a new staff account starts with it; an account on another scheme is not moved; the move runs once.
- Browser: each pair of the table measured in each state it paints, on the dashboard, a WooCommerce screen and
  around a CoreX screen; a pair below its figure fails.

Run: `python -m unittest tools.tests.test_store_section`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t196`.

## Files shared with other branches

Branches `093-own-stock-sheet-and-returns` and `093-put-back` are open beside this one.

| File | Who else changes it | What to do |
|---|---|---|
| `mizzey-site/mizzey-site.php` | Both: each adds its `require_once` and `register()` lines | Lines only; whoever merges second rebases |
| `mizzey-site/src/StoreWords/WordsList.php` | Both: each adds to the staff files list, as slice 1 did | The same |
| `docs/settings-needed-for-operation.md` | `093-own-stock-sheet-and-returns` adds its line | Slice 7 is written after it is merged |
| `tools/tests/test_store_section.py` | Not changed there, but it sweeps every menu page under `mizzey-site/src`, and that branch adds the stock sheet under Products | The sweep's named list of screens that are not settings (AC-1) holds the stock sheet |
| `specs/093-own-stock-sheet-and-returns/spec.md`, `Stock/*`, `Orders/*`, `Checkout/OrderStock.php`, t194, t197, t198 | Theirs alone | Not touched here. Stock source and ERP stays under WooCommerce, so no file under `Stock/` is in any slice |

## Known limits

- The top menu label stays "COREX FRAMEWORK", and the side list inside CoreX's frame draws CoreX's mark.
- In CoreX 0.47.0 our pages take the side list's plain icon, and the breadcrumb begins with CoreX's own words.
- In CoreX's new design the pages sit under More until the upgrade names a group for them.
- A page is loaded once for each tab when scripts are off.
- Text already sent or stored (an old alert email, an order note) keeps the old path words. Its link still works.
- With WooCommerce off, five tabs are not offered, because WooCommerce saves or serves them.
- The colour scheme's sheet follows WordPress's own. It is regenerated at each WordPress upgrade, and a screen of
  another plugin that ignores the scheme keeps its own colours.
- A person who chose WordPress's default scheme on purpose is moved once (O-7).
- The Arabic administrator guide, if already drafted with the old paths, is updated with the operation document.

## Assumptions

- CoreX stays at the version in `corex.lock` (0.47.0), where the menu is `corex-settings`, a screen is recognised
  by an address that starts `corex-`, and `AdminPage` returns the frame as text.
- Shop manager holds `manage_woocommerce` and not `manage_options`, as WooCommerce ships it; the Marketing account
  holds `mizzey_manage_tracking` and neither of the others (specs/064).
- WordPress keeps opening a menu at the first of its lines that the person may open.
- WooCommerce keeps `woocommerce_update_options()` and its `woocommerce_admin_settings_sanitize_option_*`
  filters, as in the version in `stack.lock.json`.
