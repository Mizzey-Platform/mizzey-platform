# Mizzey: Progress

Live status. First action each session: read this, then continue from **Next**.

## Now (25 December 2026)

- **Every piece of Stage 3 is built and merged.** Merged since 22 December: every press answers at once (071, #710) and My
  Account's sections in place (#722); every email in the store's design (077, #725); Place order takes only the order the
  shopper reviewed (074, #727); cart notices and dropped items (072, #723); the cart's code box (#718); the checkout's
  footer (#705), the buying screens and their refusals (#716); the magnifier and shared links (#708); turned pictures
  (#704); signing out (#703); the password rule answers several times faster with the same verdicts (068, #726); the small
  email icons on soft chips (077, #728); search and cart repairs (#706, #709, #711 to #714,
  #721); a press on a card's plus that outlives the page's quiet refresh (071, #732); scenario repairs (#707, #715, #717, #720, #724, #729 to #731), with every browser unit now run by one suite. Save for later in My Account (076, #719) is change request
  MS-CHG-2026-028, not Stage 3 work. D-49 to D-52 record the rulings.
- **The full regression has passed** on the joined main: every site scenario has a pass (the last ones, t112, t118, t121
  and t135, after repairs of the scenarios themselves in #733, #735 and #737), and every browser unit passes but one line
  of `save-for-later-unit` that reads a smooth 172 px glide as a step when the test browser's frame clock wobbles. It
  found one fault of the store: on Apache the page cache took every guest for a signed-in caller (#734). Staging and its
  server were not affected.
- **Staging runs v0.1.57** (25 December): a signed-in page no longer loads itself again and again (#749). Cloudflare
  rewrites the email address in the pages it sends, and the in-place navigation matched the customer by its words; it
  now reads a mark in the header, and a page just loaded again is never loaded once more. No local site and no tunnel
  to staging passes through Cloudflare, so a browser unit now plays its part. Backup `20261225-124840-before-v0.1.57`;
  the security baseline all pass; the staging check 5 of 6, as before. Walked there signed in, on a phone in WebKit and
  a desktop in Chromium, both languages: the Wishlist, Quick look, its product and Back.
- **Open on staging, not in the store's code:** PayTabs' own notices are answered 400, because its constants stand after
  `wp-settings.php` in staging's `wp-config.php` and so come too late for the listener. A payment is still confirmed when
  the customer returns to the store. The lines move above that call; the live server needs the same order.
- **v0.1.56 on staging** (24 December, evening): faults the owner saw on a phone. The cart's free delivery, items and
  totals stand on white cards on a phone and an upright tablet (#746); the staff code page marks one box at a time (#745);
  the address list stays above the phone's keyboard and each checkout step opens at its title (#744); the bottom bar marks
  where the shopper is, and several cart items can be removed one after another, with Checkout waiting for the last answer
  (#747). Backup `20261224-194157-before-v0.1.56`; build without problems; the security baseline all pass; the staging
  check 5 of 6, as before. Walked there at 390 in Chromium and WebKit, both languages: cart, small cart, checkout.
- **A page view no longer writes the cart** (#747, scenario t195). WooCommerce emptied its removed lines on each page view
  and so saved an older cart over a removal made meanwhile: the line came back. The list now keeps the newest 50.
- **After each staging release PHP is reloaded** (USR2 to the PHP container). The opcode cache had filled up over the
  releases, and every page was slow; the cart now answers in about 0.3 s. The live server needs the same step.
- **Known limits:** a page left while removals wait can show the older cart once; the header's count can be one behind
  after a product is opened during a removal; at 375 wide the plus moves 20 px from 1 to 2.
- **Not proven:** the address list above a real iPhone's keyboard, and a card payment on this release.
- **v0.1.55** (24 December, second release of the three in D-53): all of Stage 3, and the owner's three
  requests: the products of an order lead to their pages and the Overview is seen to move into a section (086, #738), and
  the saved items' own page in My Account (076, #736, change request). With it: what the order screens tell staff (087,
  #739), descriptions for search engines that keep a list's lines apart (038, #741), and a scenario repair (#742). Backup
  `20261224-063602-before-v0.1.55`; build without problems; the security baseline all pass; the staging check 5 of 6 (the
  sixth, mail captured and not sent, fails by design since staging sends real mail). Seen there in a browser at 1440 and
  390: the main pages, the movement and the saved page in both languages, an order's product link and Back to the same
  scroll, with no script error.
- **The courier's status messages are proven on staging** (041 T006): on the way, out for delivery, delivered by card and
  by cash, a failed attempt, a return, a delivery after each of them, and a wrong secret refused, on temporary orders in
  both languages that were deleted after it. No email or outside call left.
- **Not proven:** how the Overview's movement feels on a real iPhone. The WebKit test browser on Windows draws too few
  frames to say.
- **v0.1.54** (24 December) was the first release with all of Stage 3; a guest's order was followed there up to PayTabs'
  payment page in test mode. No card was entered; the last sandbox payment is of 20 December.
- **Left for Stage 3:** its submission and the client's acceptance.

## Now (22 December 2026): history

- **Stage 3 is mostly merged.** Sign-in and account (068, 069), the cart (072, parts 1 to 4), checkout (074), the
  PayTabs card method (073, slices 1 to 3), Quick Look (075), in-place navigation (071, slices 1 to 3, now also for
  staff with the toolbar), the emails and the invoice (077), staff sign-in (078), the ERP stock exchange on our side
  (079), checkout that never waits on the courier (080), the orders admin (084, #679), the drawn busy buttons and the
  storefront text check that reads strings (#683). D-41 to D-46 record the rulings.
- **Merged on 22 December:** launch security (070, slices 1 to 6: sign-in locks, the bot check on public forms, request,
  scraping and order limits, longest inputs, the daily summary: #687, #689, #693, #698, #699, #701); the order confirmed
  page and the invoice's address (#700); the Wishlist in place when signed in and the no-results page (#690); typing kept
  on return (#696); the Wishlist and address repairs (#695); the courier's status table and reviews (#694); the console
  warning (085, #685); scenario repairs (#686, #688, #691); Quick Look's loading frame (#702). Save for later (076, #697) is change request
  MS-CHG-2026-028, not Stage 3 work. D-48 to D-51 record the rulings.
- **Staging:** v0.1.52 (19 December: accounts, sign-in and the PayTabs card method). The rest of the Stage 3 work is not
  on staging yet.

## Now (3 December 2026): history

- **Staging runs v0.1.50** (3 December): the shop front never shows a stock number (#600) and each category has its
  own menu picture (#601), both seen in English and Arabic. Backup `20261203-180255-before-v0.1.50`; check 6 of 6;
  security check all pass.
- **Stage 3 has started.** Its specs: 068 (email code sign-in and account creation, #602) and 069 (My Account,
  #604) are merged; D-37 is amended to the round 8 boards (code only to confirm an address; the passwordless sign-in
  stays a link). 068 slice 1 (the code service) is built and in its full test run.
- **Launch security**: the owner's request of 3 December. The challenge service is Cloudflare Turnstile (D-21 item 7,
  settled). Spec 070 (#605) maps each threat to a control and waits for the owner's review. Done in Cloudflare with his
  OK: the Turnstile widget; the new bot feature in monitor mode (arming it at launch, after callback exceptions); leaked
  credentials detection on. Bot Fight Mode stays off (it challenges callbacks); AI crawlers stay allowed (his choice).

## Now (30 November 2026): history

- **Stage 2 is built.** Every slice of specs/066 is merged (the last in #595), with its administration screens, search
  in both languages, the sign-up letter, and the corrections of the owner's review of 26 to 30 November. The rulings
  are D-40; none is client-confirmed.
- **Left for Stage 2:** the release on staging with its measurements, the closing read of its rows there, then its
  submission.

## Now (26 November 2026): history

- **Stage 2 is built up to slice 12 except slices 7, 8 and 11.** Merged and on staging since 25 November: the
  product page's gallery and buying area (slice 9, #571, then #580 and #585), the category listing (slice 6, #575),
  the product page's details, reviews and rails (slice 10, #583), the mini cart (slice 12, #582), prices as the boards
  draw them (#570), the home sign-up (HOME-09, #572), first taps, Safari drawers and lighter pages (#573), the card's
  add sequence and in-cart count (#568, #586), the home page, header and footer corrected to the boards (#590), a
  visible loading line (#581), and server caching (#587, #588; #591 goes out with the next release).
- **Staging runs v0.1.46.** The page cache has been live since v0.1.45; the object cache waits for PhpRedis in the
  shared PHP image. Staging data was brought to the boards (sample catalogue, eight collections, reviews, galleries,
  a video, the site icon) and the word "Sample" is gone from it.
- **The owner's rulings of 25 and 26 November** are recorded in `DECISIONS.md` (D-39). None is
  client-confirmed.

## Now (25 November 2026): history

- **Stage 1 is approved** (3 November 2026). The storefront's function layer (specs/050 to specs/064) is merged
  and on staging.
- **The Stage 2 design is closed** in the Concept 1 (Clay) direction the client chose on 24 November (D-36): every
  Stage 2 screen and state is drawn, checked rendered in two correction rounds and a closing round, and recorded in
  `specs/066-stage-2-shop-front/`, "The design this builds" (#556).
- **The Stage 2 build has started** (D-38, #557): the design-first freeze of D-14 is lifted for Stage 2. The
  client's written approval of the interface design (Project Plan 3.2) is asked for in the email of 24 November.
- **Slices 1 to 5 are merged and on staging** (25 November): the foundation (#560, with #558 and #559), the header
  and menus (#562, fixes #563 and #564), the footer, strip and consent (#565), the product card and rail (#561) and
  the home page (#566). Staging runs v0.1.31 with staging-only sample content (home page, menus, strip, logo); the
  logo files sit on the server, not in this repository.

## Next (23 December 2026)

1. The full regression on the joined main: two local test sites on the newest WordPress and WooCommerce, and a third on
   the versions the release ships, with the page cache scenario. Every scenario needs a pass; one that ran out of time on
   a loaded machine is run again.
2. The Stage 3 staging release, with the order limits' baseline and a check that the staff sign-in address is on.
3. Three owner requests of 23 December, then a second staging release: product links in the order summary and a visible
   motion between My Account's Overview and its sections (spec 086), and a Saved for later page inside My Account (spec 076,
   change request MS-CHG-2026-028). That page has an address of its own, so `wp mizzey languages provision` runs after
   the deploy.
4. Stage 4, then a third staging release: the payment sandbox on staging, the courier proof, an SEO check on staging (spec 038 is built; the Google
   and Bing codes are entered at go-live), and analytics last.
5. The full regression across the four stages.
6. At go-live: set the store's stock source to its own stock (a new site starts on the ERP source, which nothing reads yet),
   the trusted proxy ranges, the request limits' baseline, and the search engine codes. The mail provider adds no
   unsubscribe header to code and order emails.

## Next (3 December 2026): history

1. 068 slice 1 to a PR, then slices 2 to 5, one at a time, each checked against its board.
2. The owner's review of #605 (launch security), then its slices; the server list only with his OK each time.
3. 069's slices, then the cart, checkout and order screens (Stage 3).

## Next (30 November 2026): history

1. The Stage 2 release on staging: deploy, the page cache scenario with Redis, the D-21 measurements, the walk of
   every link in both languages and both engines.
2. The closing read of Stage 2's register rows on staging, then Stage 2's submission.
3. The owner's later list (filters without page loads, load more, other Quick Look ideas, the content pages' design)
   and the buying cycle (cart, checkout, thank-you, account), each drawn before it is built.

## Next (26 November 2026): history

1. Category imagery: sharper, correctly cropped category pictures (mega menu panel, banners, tiles) and the
   placeholder for a category without a picture, in the phone menu too.
2. Slices 7 (collection and brand pages), 8 (search) and 11 (Quick Look) of specs/066.
3. The home page's leftovers against its boards (the owner's comments of 26 November are live in v0.1.46 and their
   board comparison on staging is being read), then "home page done, please review" to the owner.
4. Open owner questions: how more than four featured collections show on the home page (a slider or a second row);
   the wording of the "New in ..." pill beside "Shop all" in the mega menu; whether the gift-card panel shows its
   gradient or its picture; whether the placeholder's tint or white shows on the tinted category banner; whether
   staging's PHP runtime gets the PhpRedis extension for the object cache; whether the brands index the boards draw
   (`/brand/`, reached from "All brands" and the header's "Brands") is built, given D-20 B8 (no index pages are
   contracted); where a promotional banner sits on collection, brand and category pages (no board draws it).
5. Closing Stage 2, as before: a tagged release on staging, the D-21 measurements, the browser check, then the
   client's browse.

## Next (25 November 2026): history

1. Slices 6 to 12 of specs/066 (category listing, collection and brand, search, product page, Quick Look, mini
   cart), each one pull request compared with its boards with measured spacing (K-1 to K-8).
2. The owner's open points on the design (price display, the hero slider's motion, consent preferences, Arabic
   "Wishlist") are settled before the slices they touch.
3. Closing Stage 2: a tagged release on staging, the D-21 measurements, the browser check, then the client's
   browse.

## Now (11 October 2026): history

- **Staging on the developer's own server: D-16 is applied, and nothing is carried out yet.** PR #344, approved
  by the owner, squash-merged on 11 October 2026 as `d45aca9`. The reviewed staging copy moves to the
  developer's server at `https://staging.mizzey.com`, behind Cloudflare Access, on MariaDB 11.4 as a second
  engine, and stays up between reviews on the three conditions of item 5. It runs a tagged release:
  `.github/workflows/release.yml` (#346, `1b21d25`) builds one on a tag `vX.Y.Z` of `main` with
  `tools/release_pack.py` (#345, `14a8188`) and publishes `mizzey-<tag>.zip` and its checksum as a pre-release
  of this repository, **without the translation plugin family while the repository is public**: the manifest
  lists the five plugins and the server adds and checks them. `mizzey-site/tests/staging/staging_server.py`
  (#347, `de5d4d8`) runs the staging tool there through `docker exec`, with the guards of the local copy.
  **The first release exists.** Tag `v0.1.0` on `70b13df`, pushed on the owner's instruction on 11 October
  2026, was built by the workflow's first run and published as the pre-release "Staging build v0.1.0": 13,965
  files, 51.6 MB, its checksum equal to the one GitHub records for the file, no translation plugin in it, and no
  workflow artifact or cache kept. **Not run: nothing is deployed, and nothing of the server profile has met a
  container or MariaDB 11.4.** The local copy's commands are unchanged. `stack.lock.json` is unchanged until
  the engine is tested. How: `docs/release-pipeline.md`, and `docs/staging-environment.md`, "The copy on the
  developer's server". Internal tooling and a record, no client-facing change, and not production (OD-27).
- **Design first: D-14 is applied.** PR #336 was approved by the owner and squash-merged on 6 October 2026 as
  `124c064` (`124c0641cc8a33129bb0d311fe748d9c9455b267`), after the path policy for `design/` merged on its own as PR #337 (`3937786`). Functional PBI
  implementation is frozen by the owner's instruction: #249 is not started, no `006-` spec exists, and Spec Kit is
  not run for a functional PBI. The order is: signed scope and PBIs, the complete inventory of surfaces, flows and
  states, the low-fidelity pass for the first-release surfaces, a stable structural component and interaction
  system, a second low-fidelity pass for the contracted second-release surfaces, the brand identity, the
  high-fidelity design for all contracted storefront surfaces, the contracted working HTML and CSS design, PRE-03b
  approved by the client, then storefront implementation. Second-release surfaces are designed before PRE-03b and
  still built in the second release (DQ-04). Delivery order only: the scope,
  PRE-03b, the register and every acceptance obligation are unchanged, and a wireframe is not a client deliverable.
- **The wireframe production workflow is on `main`, and D-15 is applied** (PR #339 for the path policy, PR #340
  for the workflow, merged as `a059e40`). The low-fidelity wireframe is a standalone static HTML and CSS design
  prototype under `design/wireframes/`, never theme or application code. The format, the workflow, the production
  manifest, the brief generator (`tools/design_briefs.py`) and the check that keeps a wireframe from carrying
  script, outside resources, a library or colour (`tools/design_wireframes.py`) are in place, with 98 generated
  briefs: the calibration surfaces, the rest of batch-01 (PR #356, `52d8600`), the rest of batch-02, the rest of
  batch-03, the rest of batch-04, the rest of batch-05, batch-06, batch-07 and batch-08. The shared neutral stylesheet,
  `design/wireframes/_shared/wireframe.css`, completes the supporting preparation for execution. **The calibration
  set is drawn and reviewed.** Claude
  Design's 39 files for directions A, B and C were merged on 18 October 2026 as the review record (PR #343,
  `e8373e3`). The owner selected Direction C with named elements A1 to A5 and B2, and locked DQ-03 and IX-01 to
  IX-09; DQ-01 and DQ-02 stay provisional. **Recorded in PR #353, merged on 18 October 2026 as `c139c45`**: the
  selection in `design/wireframes/manifest.json` and the locks in `design/inventory/interaction-options.json`.
  **The owner then deliberately reconfirmed the direction on 18 October 2026**: C as the structural baseline with
  A-inspired restraint across the whole storefront, IX-02 refined so that a quick add confirms in place without
  opening the drawer, and the product-page confirmation recorded as IX-10, open for batch-03. **Recorded in PR
  #358**, approved by the owner and squash-merged on 18 October 2026: `selection.reconfirmation` in the manifest,
  beside the #353 fields, which are kept as first recorded. **Batch-01 is reviewed and closed**: Claude Design's 24
  files, twelve surfaces in English and Arabic, were imported in PR #359 (`0ee1772`), and the owner reviewed and
  approved them on 19 October 2026. The record, with the seven deferred questions and their references, is the
  batch-01 entry under `batches` in the manifest. It is the internal structural wireframe review only: not client
  acceptance, not brand or high-fidelity approval, and not PRE-03b. **Batch-02 is reviewed and closed**: Claude Design's 30
  files, fifteen surfaces in English and Arabic, were imported in PR #362 (`f8ddd44`), and the owner reviewed and
  approved them on 19 October 2026, locking DQ-02 (numbered pagination) and setting the badge precedence. The
  record is the batch-02 entry under `batches` in the manifest, beside its import record. **Batch-03 is reviewed and
  closed**: Claude Design's 14 files, seven surfaces in English and Arabic, were imported in PR #368 (`8b96f03`)
  and corrected on the owner's direction in PR #369 (`91f54be`). He reviewed and approved them on 19 October 2026,
  locking IX-10: the add is confirmed in place, with a persistent confirmation on the mobile buy bar. The record is
  the batch-03 entry under `batches` in the manifest, beside its import and correction records. **Batch-04 is
  reviewed and closed**: Claude Design's 30 files, fifteen surfaces in English and Arabic, were imported in PR #372
  (`238c4fc`). Before closing, the owner directed two corrections: the free-shipping prompt as a rule-neutral
  placement in the sample carts (OD-04), and decisions D1 to D6, made on 20 October 2026 after the pre-batch-05
  quality-gate review. These are one form-and-notice pattern, one order summary with five variants, desktop sign-in
  in one column, a return line when sign-in starts from a context, the order summary on the checkout entry, and a
  shared component layer, `design/wireframes/_shared/components.css`, that batch-05 onward link. He approved
  closure on 20 October 2026. The record is the batch-04 entry under `batches` in the manifest, beside its import
  and correction records. **Batch-05 is reviewed and closed**: Claude Design's 24 files, twelve surfaces in English
  and Arabic (checkout, payment and order received), were imported with the owner's corrections in one closure on
  20 October 2026: phone required at checkout, landmark optional pending confirmation, the handoff notes no longer
  promising what stays filled in, and one narrowed shared rule. The record is the batch-05 entry under `batches`
  in the manifest: import, corrections and review, with the platform additions and the open inputs it names.
  **Batch-06 is reviewed and closed**: Claude Design's 22 files, eleven surfaces in English and Arabic (the hub-led
  account, orders, tracking, the address book, profile and invoice), were imported with the owner's corrections in
  one closure on 20 October 2026: the email change confirmed from the new address before it takes effect (US-10-05
  kept), no silent default when the default address is deleted, and a required display name. US-10-01's returns
  route is to be corrected in the Functional Specification before the Stage 1 submission (ACCT-10 is DEF). The
  record is the batch-06 entry under `batches` in the manifest.
  **Batch-07 is reviewed and closed**: Claude Design's 30 files, fifteen surfaces in English and Arabic (the wishlist,
  recently viewed, the review list, form and pending message, the trust and policy pages, help, contact and the
  campaign template), were imported with the owner's corrections in one closure on 20 October 2026: the contact
  layout class renamed so it no longer inherits the batch-03 confirmation card, one labelled Remove action on the
  wishlist cards (the heart removed there only), and REV-01 traced to the review form. US-01-07's sender
  acknowledgement stays open for Stage 1, and the batch-01 promotional link (18 px) is a stabilisation item. The
  record is the batch-07 entry under `batches` in the manifest. **D-17 (applied 20 October 2026 as an owner working
  decision; client acceptance pending at Stage 1)** revises DQ-06: a review needs a delivered purchase. `rv-form`
  gains `not_eligible` and `already_reviewed`, drawn by the D-17
  correction (PR #390) and reviewed by the owner on 21 October 2026: it is `reviewed`, 7 of 7 states. The batch-07
  and batch-03 closures are unchanged, and client acceptance of the eligibility criteria waits for Stage 1.
  **Batch-08 is reviewed and closed**: Claude Design's final corrected files, eleven surfaces (the email layout,
  the eight customer emails and the store notices in English and Arabic, the platform's staff emails in English),
  were imported for review in PR #388 with the batch-04 Undo correction, and the owner approved them as
  low-fidelity structural wireframes on 21 October 2026. The shipped, payment-failed and delivered emails carry
  his three clarifications. Nine items stay open and undecided, among them the review-invitation consent, the
  email-change verification (US-10-05) and the native email configuration (#285). The record is the batch-08
  entry under `batches` in the manifest.
- **`design/` is the UX source of truth, and it holds an inventory, not a design.** 154 surfaces, 22 flows, 72
  components and 34 open design inputs, each surface on its exact register rows. Of the 595 delivery rows, 409
  are carried by a surface and 186 are marked as having no surface with a reason; none is unaccounted for
  (`design/coverage.md`, generated and checked by `tools/design_inventory.py`). **No token exists. Batch-01 to batch-10 are drawn, each reviewed and closed, 62 files frozen, and the low-fidelity wireframe phase closed on 28 October 2026**; nothing committed is approved UI or UX. The signed documents stay in `final docs/`:
  `design/sources.json` points at them and copies none.
- **A surface records two PBIs: the one that accepts its rows, and the one that builds it.** No row changed
  owner. Five surfaces are built by a PBI other than the accepting one, the order confirmation among them
  (accepted by #242, built by #255). Six platform surfaces have no build PBI and none is invented for them.
- **UX is locked only at its decision stage (D-14, items 12 and 13).** Thirteen interaction choices are recorded
  in `design/inventory/interaction-options.json`: ten locked at the calibration review (DQ-03 and IX-01 to IX-09),
  DQ-02 (numbered pagination) locked at the batch-02 review, IX-10 (the product-page add confirmation) locked at
  the batch-03 review, and one provisional baseline (DQ-01 Western digits). A provisional baseline is not a requirement or a final owner decision. Four boundaries are locked owner decisions: second-release surfaces
  out of the first wireframe pass, the cash-collected state for staff only, reviews from signed-in customers with
  no verified-purchase badge, and the consent banner within what the selected tool supports.
- **The experience target is `design/direction.md`**, and it is not the brand identity. No implementation library
  is chosen.
- **Design dependency.** #248, #283, #285, #288 and #301 build a customer-facing surface in the first release and
  are now marked `needs design`, as are the three second-release slices that build customer-facing surfaces
  (E-FND-2b, E-SF-3b, E-SF-9b), which stay second release. Eighteen PBIs that build additions to the standard
  administration only stay `none`. The live Project's Design dependency field was set to match for those five on 6 October 2026, on
  Mustafa's approval, and nothing else on the board changed. The board snapshot in
  `docs/2026-10-04-github-project-proposal.md` was regenerated from the live Project on 6 October 2026 and shows
  them.
- **CoreX stays a separate, pinned, disposable checkout.** The merged `sites/` layout is not adopted. The upgrade
  to v0.47.0 (D-18 section 6, approved by the owner on 29 October 2026, D-20 row A2) is made in its own
  infrastructure PR (#351); the pin moves from v0.42.0 when that PR merges. The readiness assessment is
  `docs/2026-10-21-corex-v0.47.0-migration-readiness.md`.
- **Option C material is history and is not moved yet.** `scripts/stories.json` and the two retired task
  templates under `discovery/tasks/` are marked as not to be used for design.
- **Repository visibility: PUBLIC**, deliberately, for an authorized external review period. Mustafa made it
  public so the live repository, pull requests and issues can be inspected independently. **This is intentional
  and authorized. Visibility is not to be changed**, and it is reconsidered only when Mustafa explicitly declares
  the review period complete. Recorded as D-08, which amends only the visibility part of D-07.
- Engagement: Option B, the Launch Platform. Contract pack MZ-02 REV4, register MS-ANX-2026-006 v1.5.
- Repository `Mizzey-Platform/mizzey-platform`, history intact and not rewritten.
- Governance foundation merged (PR #235, 22 Sep 2026): constitution, Spec Kit, skills, scope traceability, CI,
  trusted-checker runner, push guard.
- **The product-cost pilot is merged.** PR #237 squash-merged on 4 October 2026 as `93d647b`
  (`specs/001-product-cost-capture`; ADM-27, RPT-11, MIG-13; contractual stage S1), from the reviewed head
  `4068b32`, whose tree the squash commit matches exactly. CI on `main` green (`main-push` and `baseline` pass).
  Workflow pilot: completed. Unblocked technical functionality: verified. Contractual acceptance: pending CX-01 and
  OD-12. **ADM-27 and RPT-11 are technically verified, not contractually accepted**, and must not be described as
  fully delivered while the spec's AC-6 and AC-7 are open. The pilot's own evidence is its **12 scenarios, t02 to
  t16, 0 failed** on a clean baseline (`specs/001-product-cost-capture/evidence/final-suite.txt`); scenarios added
  afterwards are not product-cost acceptance evidence. The closure record, with the twelve findings it preserves,
  is the "Pilot closed" section of `verification.md`. **The feature was reopened once, on 6 October 2026, for one
  repair to AC-3** (below, "#252 was repaired"); nothing else about it is reopened.
- **`main` was `8d994351f866e38c781678da26de18078e0b7c35` before the D-11 record merged**: the D-10 record
  (#264, `3f074a9`), the inventory report correction (#265, `8d99435`), and before them the pilot (#237, squash `93d647b`), its close-out
  and corrected planning package (#239, `b7b3a98`), the runtime version record (#238, `2206dd6`), the B1 and A12
  probes with the exposure assessment (#240, `eadd254`), the A11 and price-matrix probes with three rounds of
  record corrections (#256, `7e39c4b`), the backlog-template reconciliation (#257, `b158a1c`), the
  one-accepting-owner board correction (#258, `e291ce6`), and **the bilingual platform baseline, the first real
  Option B feature (#259, squash `405a113`, merged 4 October 2026)**, its post-merge progress record (#260,
  `6bde6b4`), the stale #243 scope sentence corrected in two documents (#261, `276b50c`), and **the information
  architecture and URL structure, the second Option B feature (#262, squash `3ff7488`, merged 5 October 2026)**,
  and its post-merge progress record (#263, `c60d68b`). Each merged with green CI; `main-push` and `baseline` pass
  at `c60d68b`.
- **t17, t18, t19 and t20 are fact-finding scenarios**: they return no pass or fail verdict and record defects as
  findings. A suite line reading `0 failed` means the harness held and the contract scenarios t02 to t16 passed,
  **not** that every measured behaviour was correct.
- **Probes B1 and A12 have run** (`t17-multilingual-stock.php`, `t18-synced-fields.php`). Results and
  classifications are in `docs/2026-10-04-multilingual-data-integrity-workstream.md`. B1: stock is **not** a
  second cost defect, because WCML hooks the WooCommerce stock write directly, so stock never depended on
  `save_post`. **Closed hypothesis.** A12: nine of fourteen fields do not reach the Arabic record on a code-level
  save, because thirteen of WCML's fourteen synchronisation components run from `save_post`. No fix implemented.
- **The Option B delivery board exists**: https://github.com/orgs/Mizzey-Platform/projects/1,
  "Mizzey Option B Delivery", organisation-owned, with 11 custom fields, 6 views and **the first 15 PBIs seeded,
  #241 to #255**. The remaining 45 to 55 PBIs are **not** created. Status separates **Verified** from
  **Accepted**; #252 is the reference case, Verified and not Accepted. Project #4 and the 232 historical Option C
  issues are untouched.
- **The complete Stage 1 backlog is seeded (D-11, 5 October 2026): 74 PBIs on the board, #241 to #255 and #266 to
  #324.** After the D-12 closure: 5 are `Verified` (#241, #242, #246, #252, #266), 2 `In progress` (#243 awaiting
  ERP input, #244 open for production), 28 `Ready`, 39 `Blocked` on predecessor PBIs. Nine
  second-release slices are recorded and not created. **Every one of the 595 delivery rows has exactly one
  accepting owner, and each of the 572 Stage 1 rows is owned by a PBI that exists**:
  `docs/scope/backlog-ownership.json`, asserted by `tools/tests/test_backlog_ownership.py`. #244, #249 and #250
  were re-sliced because they cited rows that were not their outcome, and the register extraction was corrected
  for the customer journey rows (572 Stage 1 rows, not 562).
- **The inventory report correction is merged (#265, squash `8d99435`, 5 October 2026)**: `specs/004-inventory-report-one-item-once/`,
  RPT-10. AC-246-01 to AC-246-08 technically verified, 21 scenarios 0 failed on a clean baseline; AC-246-11
  `pending PRE-09`; not contractually accepted. Scope by D-246-1: the current standard stock report only.
- **The two verifications staging disproved are repaired, merged and re-run on staging (D-13, 5 October 2026).**
  Both issues went from Verified to In progress first, and came back only on the staging result.
  **#246** (PR #329, squash `f44caa0`): the correction had switched the session language to "all languages",
  which the multilingual plugin honours only inside wp-admin and WP-CLI, so it did nothing in the REST request the
  screen makes, and the scenario that passed ran in WP-CLI. The report's query now carries the plugin's own
  per-query switch, and the summary under the table counts physical items. `t26` reads the report through the
  signed-in HTTP request. **#242** (PR #331, squash `25c391e`): WooCommerce's default address word for the brand
  taxonomy is a translatable string, so an Arabic request built links nothing routed; the site now supplies
  `brand` in every language. The repair also found the collection archive answering 200 with nothing on it, now
  served with the platform's product archive template. `t28` follows every address a term archive points at.
  Staging, reset and reseeded from `25c391e`: stock pass 7 of 7, URL pass 54 of 54:
  `docs/2026-10-05-staging-regression-after-repairs.md`. Neither is contractually accepted.
- **A storefront scenario can no longer pass on a placeholder (PR #330, squash `c0a523f`).** The development
  baseline had left WooCommerce's "coming soon" page in front of every store page, and four scenarios had been
  reading it on fourteen fetches. The test baseline now opens the store, `_storefront.php` fails a scenario that
  is served a placeholder, and `t27` proves it against the real one. The suite on `main` is **24 scenarios, 0
  failed**: `docs/2026-10-05-storefront-placeholder-guard.md`.
- **The browser matrix has three rows exercised on real, current browsers**: Chrome 154, Edge 154 and the
  release Firefox 157. Playwright's Firefox build does not count (D-13). **AC-9 of #241 is still not verified**:
  Safari on a Mac, Safari on iOS and Chrome on Android are owed, on the devices or on a device cloud that really
  runs them.
- **D-10, 5 October 2026: owner decisions, CX-01 closed, blockers classified.** Constitution 1.1.0 adds M-10: a
  missing client or vendor value blocks development only when no default, placeholder, fixture, mock, contract or
  sandbox can stand in for it. **None of the owner decisions is a client confirmation.** OD-27 and OD-14 are
  production gates; development and staging run on the developer's machine, staging on synthetic data through a
  Cloudflare Tunnel. CX-01 is resolved: the Accountant role exists at launch, least privilege, refunds a separate
  capability. The ERP stays behind the adapter boundary on fixed invariants, and structural design proceeds on
  neutral tokens.
- **D-11, 5 October 2026: the pre-development closure.** Constitution 1.2.0: a spec may trace ROLE-06 only with
  every dependent criterion `pending CX-01`, so #251 can build the Accountant role while its acceptance waits for
  the client. Five further contradictions, CX-02 to CX-06, were recorded. Cash on delivery carries no
  value ceiling and no fee. PRE-01 to PRE-09 have owners and a status matrix; PRE-07, the store operations
  walkthrough, is **overdue and not held**.
- **D-12, 5 October 2026: CX-02 to CX-06 resolved by the owner, and two statuses for "pre-development
  complete".** None is a client confirmation and none makes a deferred row traceable: a restricted Marketing
  access profile only as far as MKT-21 to MKT-26 need it (not ROLE-05); a narrow shared audit-event record for
  the rows that explicitly require history (not ROLE-10); a persisted Import Run record for developer-operated
  runs (not MIG-18); ADM-12 and ADM-13 as dashboard counts with links (not ADM-120 or ADM-141); scheduling on the
  promotional banner alone (HOME-12 and ADM-62 stay P2). A criterion resting on one is `provisional` or
  `pending CX-nn`, never `final`. From now on *engineering pre-development readiness* and *contractual
  pre-development acceptance* are reported as two separate statuses.
- **The staging and demonstration environment exists (#244, PR #327, squash `b5a7bd3`, 5 October 2026)**:
  `specs/005-local-staging-environment/`, NFR-08 and NFR-09. A separate runtime on the developer's machine, on
  `http://127.0.0.1:8088`: own web server process, database, account, keys and uploads, the code of a named
  commit, invented data only, all mail captured, every screen marked. Backed up, and **restored from its backup
  and compared: PASS**. AC-244-01 to AC-244-11 technically verified; production is not provisioned (`pending
  OD-27`), so #244 is `In progress`. **It has no public address**, and since D-16 it is not given one: the fixed address belongs to the copy on the
  server. How to
  run it: `docs/staging-environment.md`.
- **Staging found defects on its first day** (`docs/2026-10-05-staging-verification.md`), none corrected:
  #246's stock report omits an Arabic-only item outside the Arabic context and lists nothing shared inside it,
  although its scenario passes; #242's Arabic brand archive points its canonical and language links at addresses
  that answer 404; the empty cart page is 8 pixels too wide; simultaneous orders oversell the last units in
  every run (B6). #241's browser matrix was exercised on Chrome, Edge and a Firefox build, and **AC-9 is still
  not verified**: three rows need devices. The passes were scripted, in real browser windows: a person has not
  looked.
- **Staging and development did not end with the same translation settings, and now do (6 October 2026).** Both
  run the same baseline files, but WPML also works from a configuration it downloads from its publisher, and
  staging refuses outside requests. Staging was one custom field and one post type short: `_cogs_total_value`,
  the stored product cost, had no setting there. The staging reset now copies development's downloaded
  configuration, ends by comparing the two runtimes and fails on a difference (`staging.py parity`), and the
  seed switches cost capture on, which it never had: until then no product on staging held a cost and the cost
  field was not on the product form. Explained in `docs/staging-environment.md`, "The same translation settings
  as development". Internal test infrastructure, no client-facing change.
- **#252 was repaired and is `Verified` again (PR #334, squash `7856774`, 6 October 2026).** The investigation above showed that
  part of its verification rested on WPML's downloaded configuration: without WPML's setting for
  `_cogs_total_value`, a cost that is on the English product before its Arabic record is created does not reach
  the Arabic record in three of four cases. The update paths were never affected. The repair is one declaration,
  `mizzey-site/wpml-config.xml`, with the stored key, and no change to the logic of `CostTranslationSync`. On a
  clean baseline built without the download (`MIZZEY_WPML_REMOTE_CONFIG=off`) the new scenario t29 fails 1 of 4
  before it and passes 4 of 4 after, and the suite is 25 scenarios, 0 failed; on staging reset without
  development's configuration the same four cases and the wp-admin product form pass. The record that said no
  declaration was needed is corrected in `specs/001-product-cost-capture/`, "Reopened, 6 October 2026". **After
  the merge, staging was rebuilt from `main` at `7856774`: with no download present WPML holds the setting as
  copy and locked from the site's own file and t29 passes 4 of 4, and after an ordinary reset the settings
  comparison of staging and development passes. Contractual acceptance is unchanged: pending CX-01 and OD-12,
  not accepted.** The pilot and audit work on product cost ends here; the next work is #249.
- **The pre-development documents are technically complete (#266, `Verified`)**: `docs/pre-development/`. Two
  companions were written, a sitemap with the principal user flows (PRE-03a) and an inventory of integrations,
  accounts and inputs (PRE-05). The sitemap companion was included in the Stage 1 submission on 21 October 2026; delivery of the PRE-05 companion
  is not established here. **PRE-08: the Stage 1 set was submitted by dated email on 21 October
  2026**; its review period ends on 4 November 2026. Formal Stage 1 closure still requires the signed Approval Record and
  the staging and repository demonstration.
- **The ERP requirements were sent on 21 October 2026** (MS-ERP-2026-040 v1.0, in place of `docs/erp-pack/`) and
  forwarded to the ERP team on 22 October; the joint meeting is not yet set. The SKU is the contracted matching baseline
  (CR-18, ADM-34); the pack confirms how the SKU behaves and no longer asks what the key should be.
- **The Accountant clarification MS-CLR-2026-037 is at version 1.1**: "P1-L, S1" is the proposed classification
  of ROLE-06, effective only on signature. Not sent, not acknowledged; the signed register is untouched.
- **Probes A11 and the price matrix have run** (`t19`, `t20`), are **merged**, and **both questions are closed as
  probes, with no fix built from either.** None of A11, A12, B1 or the price matrix is reopened. A11: the translation-group corruption needs the WCML translation editor **plus** product
  creation in the same process; wp-admin one-save-per-request, the WPML duplicate method and the native CSV
  importer do **not** reproduce it, and creating all sources first and translating second prevents it entirely.
  The correction is therefore a **migration sequencing invariant, not runtime code**, and it is the contracted
  outcome represented by **#247** (MIG-02, MIG-09, MIG-13, SSC-21); the probe itself stays
  `internal:test-infrastructure` and is not a requirement PBI. Price: every contracted price-maintenance path
  already keeps the Arabic price correct, including WooCommerce's scheduled-sales cron, so the native-first rule
  applies. **No price implementation exists and none is planned**; the stale-price risk on REST, WP-CLI and custom
  code is a developer-quality safeguard for any future slice that writes prices programmatically, not a PBI.
- **Git history is not rewritten and will not be.** D-07 stands on its substance: no rewrite, no force-push, no
  blob purge, the backup bundle retained, and the old embedded developer signature image exposed and deprecated
  and not reused in future signing packs. The purge stays a future explicit decision only. **Only D-07's
  visibility clause is superseded**, by D-08.
- Phase change: out of the pilot, into controlled Option B delivery. The planning records:
  - `docs/2026-10-04-option-b-backlog-structure.md`, the epic and slice structure over the 595 delivery rows
    (P1, P1-L, P1-E, DLV), with the live board's field model, the exact delivery ids per register section, and an
    **ownership map assigning every one of the 595 rows to the slice that would own it**. Range shorthand is
    section context only and is never a scope citation.
  - `docs/2026-10-04-multilingual-data-integrity-workstream.md`, the cross-feature risk matrix the pilot exposed,
    classified per area and mapped to register ids.
  - `docs/2026-10-04-erp-technical-meeting-questions.md`, eighteen "Must answer" decisions plus the full
    questionnaire as an appendix.
  - `docs/2026-10-04-github-project-proposal.md`, now the **record of the board that exists**: its fields, views,
    issue templates, and the fifteen seeded PBIs exactly as the live Project holds them.
  - `docs/2026-10-04-public-exposure-assessment.md`, the exposure and purge-impact assessment.
- **The first implemented feature's records** are `specs/002-bilingual-platform-baseline/`: spec, clarification
  outcome, research (including the measured WordPress 7.1.2 lazy translation loading, evidence for 7.1.2 only),
  plan, checklist, tasks, implementation analysis, verification record, and the committed suite evidence. Two
  checks came with it: `tools/tests/test_storefront_strings.py`, which fails on hard-coded user-facing storefront
  text, and `tools/tests/test_spec_consistency.py`, which fails when the feature's artifacts contradict each
  other or when a browser row is marked verified.
- **The second implemented feature's records** are `specs/003-information-architecture-urls/`: spec, research,
  plan, checklist, tasks, implementation analysis, the URL map in both languages, the verification record, and
  the committed suite evidence. Two scenarios came with it, `t22-information-architecture.php` and
  `t23-seo-fundamentals.php`.

## Next (October 2026): history

**Design first (D-14, applied). No functional PBI starts, #249 included, until Mustafa says so. Batches 01 to 10 and
the supplementary stabilisation review are closed under the recorded review authority, and CoreX is not upgraded until he says so either.** In order:

1. **The calibration review is done and recorded**: Direction C with named elements (PR #353, `c139c45`), and
   the owner's reconfirmation of 18 October 2026 (PR #358).
2. **Then batch-01**: its twelve briefs are on `main` (PR #356, `52d8600`), two of them regenerated by the
   reconfirmation (`gl-header`, `gl-header-mobile`). Claude Design drew it on Mustafa's instruction; he reviewed it
   and closed it on 19 October 2026 (PR #359, with the closure record in the manifest). Batch-02 opens on his instruction
   of 19 October 2026: its fifteen surfaces are briefed, six of them newly, and Claude Design draws it from a
   private manual-transfer package built from `main` at `8247de7`. Claude Design drew it; the 30 files were imported
   (PR #362), and he reviewed and closed it on 19 October 2026. A narrow correction of the 44 px targets carried
   from batch-01 followed (the `corrections` record on the batch-01 entry in the manifest). Batch-03 opens on his
   instruction of 19 October 2026: its seven surfaces are briefed, one of them newly (`sf-pdp-recently-viewed`),
   and Claude Design draws it from a private manual-transfer package built from `main` at `5aefe22`. Claude Design
   drew it; the 14 files were imported (PR #368, `8b96f03`) and he reviewed them on 19 October 2026, selecting the
   inline confirmation for IX-10. The focused correction he directed merged in PR #369 (`91f54be`): a mobile
   buy-bar confirmation without a timeout, and 44 px targets for the reused header, logos and footer. He then
   closed the batch on 19 October 2026, with IX-10 locked (the closure record in the manifest). DQ-01 stays
   provisional. Batch-04 (cart and authentication) opens on his instruction of 19 October 2026: its fifteen
   surfaces are briefed, twelve of them newly, and Claude Design draws it from a private manual-transfer package
   built from `main` at `fcadab5`. Claude Design drew it; the 30 files were imported (PR #372, `238c4fc`). He
   directed the free-shipping correction and decisions D1 to D6, which Claude Design carried out in one review
   round, and closed the batch on 20 October 2026 (the correction and closure records in the manifest). IX-02 and
   IX-10 stay locked, and DQ-01 stays provisional. Batch-05 (checkout, payment and order received) opens on his
   instruction of 20 October 2026: its twelve surfaces are briefed, six of them newly, and Claude Design draws it
   from a private manual-transfer package built from the opening, linking the shared component layer. Claude Design
   drew it, and he reviewed and closed it on 20 October 2026 with his corrections in one PR (the import, correction
   and closure records in the manifest). DQ-03 stays locked (one page). Batch-06 (account, orders and tracking)
   opens on his instruction of 20 October 2026, with three decisions: the hub-led account (IX-11, locked), the
   account inventory corrected on platform evidence, and the ACCT-04 address book kept consistent with checkout's
   saved addresses. Its eleven surfaces are briefed, and Claude Design draws it from a private manual-transfer
   package built from the opening. Claude Design drew it, and he reviewed and closed it on 20 October 2026 with his
   corrections in one PR (the import, correction and closure records in the manifest). Batch-07 (wishlist, reviews,
   content and trust pages) opens on his instruction of 20 October 2026: its fifteen surfaces are briefed, with the
   review and wishlist boundaries he had already decided recorded on them (the author's display name, no store-owner
   replies at launch, nothing from REV-06 to REV-09, and no wishlist capability beyond the contracted one), and Claude
   Design draws it from a private manual-transfer package built from the opening. The design sources now name the
   Functional Specification version 1.3 and the Sitemap version 1.1. Claude Design drew it, and he reviewed and
   closed it on 20 October 2026 with his corrections in one PR (the import, correction and closure records in the
   manifest). Batch-08 (transactional emails and customer messages) opened on his instruction of 20 October 2026
   (PR #383); Claude Design drew it from the private package, the final corrected files were imported for his
   review in PR #388, and he reviewed and closed it on 21 October 2026, with nine items left open in the
   manifest. US-01-07's sender acknowledgement stays unresolved, and no email surface is added for it. Batch-09
   (additions to the standard administration, and reports) opens on his instruction of 21 October 2026 in five
   review groups: its forty surfaces are briefed, each in one group, in English on desktop (the staging marker also in Arabic). 09-A sets the shared
   administration patterns and is drawn and reviewed first; 09-B to 09-E are drawn from it only after he accepts it,
   and their outputs come in one pull request at a time. Claude Design drew 09-A, and it is imported for his review
   with the corrections he approved on 21 October 2026 (the real CoreX, Bosta and WPML menus by role, and CoreX's own
   page for a full-page refusal); he accepted it on 21 October 2026 and its ten files are frozen. Claude Design drew
   09-B from that baseline in three controlled correction rounds on his rulings of 21 and 22 October 2026; he accepted
   it on 22 October 2026 (PR #397) and its eight files are frozen. Claude Design drew 09-C from the frozen baseline,
   with one controlled correction round on his review of 22 October 2026; he accepted it on 23 October 2026 (PR #399),
   with three text-only label corrections, and its eight files are frozen. The related-products mechanism stays
   open pending D-19. Claude Design drew 09-D from the frozen baseline (version 2 package, 25 October 2026), and it
   is imported for his review. On 26 October 2026 he ruled D1 and D2 (the shipment and refund surfaces become
   constrained), D4, D5, D7, the ADDED-marker exception and the ORD-14 boundary; Claude Design redrew the two
   surfaces in one correction round, and he accepted 09-D on 26 October 2026 (PR #401): its ten files are frozen.
   The Bosta and Paymob mechanisms stay with #291 and #293. Claude Design drew 09-E from the version 2 package,
   and it is imported for his review in its own pull request. He ruled E9 on 26 October 2026 (the native stock
   lines are not marked as additions); Claude Design corrected that one file, and he accepted 09-E on 26 October
   2026 (PR #402), E1 to E4 as working structural decisions: its ten files are frozen. All five batch-09 groups
   are accepted. For the batch-09 closure he chose, on 26 October 2026, a pattern catalogue only (no CSS
   consolidation) and one Claude Design correction round (ad-redirect-manager redrawn annotate-only on
   Redirection, the unrelated sample rows replaced, WooCommerce's Apply button added in eight 09-D files), with
   related products open pending D-19. Claude Design returned the round, and he accepted the closure on 26 October
   2026 (PR #403), adopting recommendations C1 to C5 and re-freezing the ten corrected files: batch-09 is closed.
   Batch-10 (the eight contracted second-release surfaces) opens on his instruction of 26 October 2026 in two
   review groups, 10-A customer-facing (English and Arabic, mobile first) and 10-B administration (English): its
   eight surfaces and 25 states are briefed and stay stage S2 (DQ-04). Claude Design drew 10-A, imported for his
   review in its own pull request (PR #406); he ruled A1 to A12 on 27 October 2026 and, after one correction
   round, accepted 10-A the same day: its five surfaces are reviewed and its eleven files frozen (in force on his
   merge approval). Claude Design drew 10-B, imported for his review in its own draft pull request (PR #407);
   he ruled B1 to B9 on 27 October 2026, and Claude Design returned correction round 1 the same day, imported
   to that pull request. He ruled B10 and B11 the same day, and Claude Design returned the second, minimal round,
   imported there. Correction round 3 followed in ce311a0. On 28 October 2026, Claude Code and Codex accepted
   and froze the corrected 10-B result under the owner's delegated review instruction; this was not the owner's
   own review.
3. **The low-fidelity wireframe phase is closed under delegated review**, as `stabilisation.phase_closure`
   records. Next: receive and apply the brand identity, pending OD-01; then high-fidelity design, motion, working
   HTML and CSS and PRE-03b. Residuals remain carried. No functional implementation is authorised.
4. **The CoreX upgrade to v0.47.0** (D-18 section 6, approved by the owner on 29 October 2026), made in its own
   infrastructure PR before the non-storefront work resumes. Its gates are in
   `docs/2026-10-21-corex-v0.47.0-migration-readiness.md`.
5. **When the PBIs that are not storefront screens resume** (#249, #245, #248 and the rest of the queue below) is
   Mustafa's decision. The queue is kept as the order they would follow.

The pre-development closure (D-12) is accepted, and the repairs staging showed were owed are merged and pass on
staging: `docs/2026-10-05-staging-regression-after-repairs.md`. No known engineering defect is open.

**Two statuses, reported separately (D-12):**

| Status | State |
|---|---|
| **Engineering pre-development readiness** | **Complete.** Normal Stage 1 development can proceed continuously; remaining external items are isolated to explicit acceptance, integration or launch gates |
| **Contractual pre-development acceptance** | **Pending.** PRE-07 is not held, PRE-03b is not approved, PRE-08 was submitted on 21 October 2026 and awaits approval, PRE-09 is not written, and the Accountant clarification is not acknowledged |

1. **Mustafa's review of the repair report**, still owed from D-13. `DECISIONS.md` D-13,
   `docs/2026-10-05-staging-regression-after-repairs.md`, `docs/2026-10-05-storefront-placeholder-guard.md`, and
   the "Repair" sections of `specs/003-information-architecture-urls/verification.md` and
   `specs/004-inventory-report-one-item-once/verification.md`.
2. **The two corrections staging showed were owed are done.** Nothing is owed here before the queue.
3. **The queue, frozen by D-14, in the delivery order it would follow:** #249 the import specification on a fixture, #245 the ERP adapter seam
   on mocks, #248 the order status model, #250 the interface design (now the design-first work above), #251 roles, #270
   observability, #273 the data model, #275 staff accounts and the log, #276 product management, #280 order
   management. #247 follows #249. #268, #269, #271 and #272 are standing records kept alongside.
4. **Owner actions that are not engineering:**
   - **Bring up staging on the server (D-16).** `cloudflared tunnel login` on the Windows machine is no longer
     owed (D-16 item 3). The first release, `v0.1.0`, is published. In order: on
     the development machine, with development running, `staging.py parity-export`; on the server, the five
     translation plugins, the `wp-config.php` that `staging.py server-config` prints, the deploy, the Access
     policy and the tunnel route, then `build`, `reset`, `check` and `restore-test`. Their output is the
     evidence `stack.lock.json` waits for. `docs/staging-environment.md`, "The copy on the developer's server".
   - **Send the ERP pack**, after filling in the recipient and the dates: `docs/erp-pack/`.
   - **Send the Accountant clarification** MS-CLR-2026-037, version 1.1, for acknowledgement, **and the two PRE
     companions**, now rendered as client documents MS-CMP-2026-038 and MS-CMP-2026-039, for information. The
     package and a draft covering email are prepared outside this repository. Nothing has been sent.
   - **Hold the store operations walkthrough**, once the fixed address exists:
     `docs/2026-10-05-pre07-store-operations-walkthrough.md`, section 5a for the conditions and for what is shown
     as still to be completed.
   - **Look at staging**, and run the three device rows of the browser matrix on a Mac, an iPhone and an Android
     phone, or on a device cloud that really runs them.
5. **One browser pass on the board**: the six view filters and groupings listed in
   `docs/2026-10-04-github-project-proposal.md`. The GraphQL schema has no filter input, so the API cannot set
   them. Accepted, and no tooling is to be invented for it.
6. **Collect the client's answers for acceptance and launch**, none of which stops development: OD-01, CR-06,
   OD-12, then the rest of the table below.

## Inputs still open, by class (D-10, constitution M-10)

**No client, vendor or ERP input blocks development of a Stage 1 PBI now.** A `Blocked` PBI is waiting for a
predecessor PBI and for nothing else; `docs/scope/backlog-ownership.json` names each predecessor. Two PBIs
outside Stage 1, #318 and #319, hold rows the register itself stages "Per PRE-09" and wait for #243.

| Class | Item | Waiting on |
|---|---|---|
| Blocks final acceptance | **AC-9 of #241**: three device rows of the browser matrix. **DOD-04 of #242 and #246**: a person's pass. The corrections staging showed were owed are merged and pass on staging | A Mac, an iPhone and an Android phone through the tunnel, or a device cloud that really runs them; Mustafa |
| Blocks final acceptance | DOD-09, client approval of acceptance criteria, on every PBI | Client, through MS-UAT-2026-027 |
| Blocks final acceptance | OD-01 brand name, logo, visual identity: approval of the interface design | Client |
| Blocks final acceptance | CR-06 a real, unmodified Amazon sample export; CR-07 the account type | Client |
| Blocks final acceptance | OD-12 product cost basis, who enters it, zero versus missing (AC-7 of #252) | Client |
| Blocks final acceptance | The Accountant Scope Clarification MS-CLR-2026-037, prepared and **not acknowledged**, for the ROLE-06 criteria | Client |
| Blocks final acceptance | CX-02 to CX-06, resolved by the owner (D-12) and **not client-confirmed**: dependent criteria are `provisional` or `pending CX-nn` | Client confirmation of each reading |
| Blocks final acceptance | PRE-07 the store operations walkthrough, **overdue and not held**, prepared with a runbook, and not held until the fixed staging address exists; PRE-08 approval of the Functional Specification, **submitted 21 October 2026, approval pending** | Client, with Mustafa |
| Blocks production or launch only | OD-27 written instruction on hosting outside Egypt, **not client-approved**; OD-14 operating budget | Client |
| Blocks production or launch only | OD-18 domain and legal entity details; CR-04 policy text; CR-05 photographs; CR-09 the full catalogue export | Client |
| Content or client input | D-242-1 to D-242-4, the page copy for IA-24 to IA-32, the final Arabic endpoint slug wording | Client |
| Content or client input | OD-08 return window; OD-09 VAT and invoicing; OD-13 authenticity and warranty policy; CR-08 / OD-26 image and content rights | Client |
| Vendor or account input | The Paymob merchant account and wallet approval; the carrier account, API key and rate card | Client and provider |
| Vendor or account input | COD remittance cycle OD-20 (SHIP-16). The Bosta status code legend (SHIP-14, ADR-0002) is settled by D-47 (20 December 2026) | Client or Bosta |
| Vendor or account input | The Google, Meta and TikTok accounts | Client |
| ERP input | PRE-09 ERP Integration Specification (the 19 P1-E rows, MIG-14 among them) and AC-246-11. The ERP requirements were sent on 21 October 2026 and forwarded on 22 October; PRE-09 is not yet written | Joint meeting and ERP responses; then preparation and client approval of PRE-09 |
| Configurable working default | OD-03, OD-04, OD-05, OD-15, OD-19, OD-21: owner decisions, **not client-confirmed** | Client confirmation, at any time |
| Repository visibility | The end of the external review period | Mustafa, explicitly |

CX-01 is **resolved by the owner** (D-10): the Accountant role exists at launch. The full decision list is in
`DECISIONS.md` D-10 and `docs/scope/open-items.json`.

## Deferred by decision

Closing and labelling the 232 Option C issues (D-07), creating the remaining 45 to 55 PBIs, a paid GitHub plan,
ERP implementation and general storefront implementation. Option C material
(`scripts/stories.json`, Project #4) is kept as historical reference only.
