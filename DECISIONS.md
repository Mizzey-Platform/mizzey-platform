# Mizzey — Decision Log

Record each non-trivial decision (context · decision · why · status).

> **Entries dated before 21 September 2026 were made under Option C**, the Operations Platform, which was never
> signed. They are kept as engineering history and evidence. They are not Option B obligations, and where they
> cite register ids or scope values those are the Option C register's (MS-ANX-2026-001). The Option B register is
> MS-ANX-2026-006 v1.5. Architecture decisions from 22 September 2026 on are also recorded as ADRs in `docs/adr/`.

## 2026-09-09 - Product cost basis and the cost snapshot

**OD-12 is the client's decision.** Recommendation to put to them: **purchase cost, a single field**,
entered through the product screen and the catalogue import mapping, restricted to roles carrying
financial permission per ROLE-06.

**Why not landed cost.** It is purchase price plus freight, duty and clearing, all of which arrive on
a purchase order. ENT-18 Supplier and Purchase Order is P2 and explicitly not built, so there is no
entity to hold those values and no process producing them. Landed cost at launch would be a hand
typed number with nothing behind it. The Technical Design already sent to the client commits to a
"New field", singular.

**Decided regardless of the answer:** store the cost with a **basis label**, and **freeze the cost
onto the order line at sale**. ENT-08 makes the price snapshot native and says nothing about cost, so
as designed, editing a cost silently rewrites every historical margin. ADM-27 promises accurate
history and cannot deliver it without the snapshot, which is why this is treated as lane one rather
than as new scope. It must exist before the first order; no later work recovers the cost that applied
on the day.

Full reasoning, the lane one and lane two split, and the corrections to three gaps I raised that turn
out to be contracted already (SRCH-08, ADM-86, and the actor and timestamp design rule):
[docs/decisions/2026-09-09-product-cost-and-data-capture.md](docs/decisions/2026-09-09-product-cost-and-data-capture.md).

Probes P-016 and P-017 added rather than assuming the answer: US-16-05 is classified `native` while
the Technical Design calls ADM-27 a new field, and one of the two is wrong.

## 2026-09-09 - Cost snapshot: corrected by evidence

P-016 and P-017 run against WooCommerce 11.1.0. The previous entry's central claim was wrong.

**WooCommerce freezes cost onto the order** during `calculate_totals` (P-017, refuted): an order for
2 units at cost 100 recorded 200, the product cost was changed to 999, and the same order re-read from
storage still read 200. Mizzey does not need to build a snapshot. ADM-27 accurate history holds
natively.

**But the feature is off by default** (P-016, partial): `woocommerce_feature_cost_of_goods_sold_enabled`
is `no` on a fresh install, and an order placed while it is off carries no cost at all. Enabling it
later does not backfill.

So the unrecoverable risk moved rather than disappeared, and it is now cheap: **enable
`cost_of_goods_sold` before the first order, and prove it is on.** Added to the go-live gate rather
than treated as a build task, because nothing about a working store reveals the flag is off.

Consequences for the register: **US-16-05 `native` is defensible.** **Technical Design section 9 is
wrong** to call ADM-27 a "New field on product and variation"; it is a native field behind a flag.
That document is with the client, so the correction goes through the normal route.

## 2026-09-09 - Shipment status timestamps on ENT-10

P-018 run against WooCommerce 11.1.0. **There is no structured record of order status transitions.**
Checked for a status-history table and found none; the only per-transition record is an English
sentence in an order note ("Order status changed from On hold to Completed"), timestamped but not
queryable. `date_paid` and `date_completed` are the only structured milestones and neither is dispatch
or delivery.

**US-18-02 `native` is right for displaying a timeline and wrong for measuring one.** ADM-86 is
satisfied by the notes; nothing measurable comes out of them.

**Decided: three timestamp columns on ENT-10, not a transition log.** `dispatched_at`, `delivered_at`,
`returned_at`. The shipment lifecycle is short and its states are known, so a general history table is
more machinery than the problem needs.

The grounds differ per column and that is recorded deliberately. **`delivered_at` is contractual**:
SHIP-16 records collected versus remitted per order, and outstanding remittance cannot be aged or
chased without knowing when collection happened. **`dispatched_at` and `returned_at` are prudence**,
nothing contracts them. They are the same trade as the cost flag: near zero to add while the table is
being designed, permanently unrecoverable for every shipment closed before anyone notices.

Recorded as a choice rather than a requirement so nobody later mistakes them for assumed scope.
C-RPT-15, which consumes them, stays lane two and is charged.

## 2026-09-09 - BR-003 concurrency: booked, not assumed

P-009 established the mechanism and could not settle the question. The stock write is atomic per
statement but does not refuse to go negative: two sequential decreases of 1 from a stock of 1 left the
quantity at -1. The guard against overselling is the validation step before payment, not the write, so
validation and decrement are separate steps with a gap in principle. One PHP process cannot create
simultaneity, so whether two buyers of the last unit both succeed is still open.

Technical Design section 6 classifies this **Native**. On the evidence, Native is not yet earned for
the concurrent case.

Booked as [#233](https://github.com/MustafaShaaban/mizzey-platform/issues/233), **sprint 8, Stage 3**,
linked from [#120](https://github.com/MustafaShaaban/mizzey-platform/issues/120) US-07-06 with a note
that acceptance of that story should wait on it.

**Why sprint 8.** Checkout is built in sprint 8, so it is the first sprint the test can run at all, and
at 53 points against a 55 average it is the least loaded sprint in Stage 3. Sprints 9 to 11 run at 61,
64 and 64; sprints 12 and 13 at 75 and 82. Every sprint after this one is worse. The only other place
BR-003 is verified today is US-27-04 Data integrity (#222) in **Stage 6, sprint 14**, which would mean
discovering an overselling store after the operations system and the migration are built on it.

**New label `type:task`**, for verification or enabling work that is not a story. The two-lanes rule
still binds it: #233 cites BR-003, CHK-12, AC-05 and AC-15, so it is lane one. A task that cannot cite
an Annex A id is still a change request. The issue generator is additive and keeps its state in
`scripts/issues.json`, so a hand-made issue is not at risk from a regeneration.

## 2026-09-09 - Bosta carrier status mapping, tested

P-012 re-run against the real integration: Bosta WooCommerce 4.5.7, the official plugin SHIP-08 names,
installed on the discovery runtime.

**The plugin never changes order status from a webhook.** In `handle_status_update` the call to
`map_bosta_state_to_wc_status` is commented out. Driving the handler with state 46 on a `processing`
order left it `processing` and wrote only `bosta_state_code` and `bosta_status` meta. So **SHIP-13 is
not delivered by the plugin as shipped**: carrier status is stored, not reflected in order status.

**The feared failure is refuted.** An unrecognised state falls back to `processing`, not `completed`.
Nothing is silently marked Delivered today.

**The real exposure is different.** The dormant table maps 45 to `completed` and **46 to `completed`
as well**, grouped as "Finished successfully", while only 45 sets a delivery date. Two distinct
terminal outcomes collapse into one Woo status, and whoever enables that mapping inherits it silently.

**The plugin ships no legend for the state codes anywhere in its source.** What 46 means cannot be
established from the integration and must come from Bosta documentation or an account. That is a
blocking input for SHIP-14: if 46 is a return-to-origin outcome, enabling the stock mapping records a
returned parcel as delivered, which SHIP-17 forbids. This absence is the argument for SHIP-14 existing.
Raised as [#234](https://github.com/MustafaShaaban/mizzey-platform/issues/234), in Stage 1 rather than
sprint 11 where the carrier stories sit: the answer costs an email and then waiting, so the lead time is
free, and Stage 4 runs at 64 points against a 55 average with no slack to absorb an unknown. It is
developer-side vendor documentation, deliberately not labelled `blocked:client-input`, because nothing
in it is owed by Mizzey.

**Direction for the build:** do not enable the plugin's mapping. Write the Mizzey mapping explicitly,
code by code, with a named legend visible in admin per SHIP-14, and an unmapped code must land
somewhere inert and visible rather than in any terminal state.

Recorded on the board at [#166](https://github.com/MustafaShaaban/mizzey-platform/issues/166) and
[#165](https://github.com/MustafaShaaban/mizzey-platform/issues/165). `bosta_delivery_date`, set only
on state 45, is a candidate source for the `delivered_at` column decided for ENT-10.

## 2026-09-09 - WPML is the translation plugin, and P-006 confirms the licence buys something

**No translation plugin is named in any client document.** The Technical Design section 11 and the
Statement of Work section 8 both say only "translation plugin", commercial, about 107 USD a year, and
R-14 has the client buying the licence in their own name. The choice was open. It is now WPML, on
Mustafa's judgement that it is the most stable and the most compatible with WooCommerce.

**CoreX does not constrain the choice, and its config implies otherwise.** `.env.example` carries
`MWP_I18N_DRIVER=polylang` and describes it as the "driver behind the I18nHandler abstraction, see
FRAMEWORK §16". There are **zero references to `I18nHandler` anywhere in `plugins/`, `addons/`,
`packages/` or `theme/`**. The abstraction does not exist. Unlike the WooCommerce kit, which the
Technical Design declares honestly as not built, this one reads as a working configuration key with a
default value.

**P-006, run against WPML 4.9.7 with WooCommerce Multilingual 5.5.7 and String Translation:
confirmed.** An English variable product with a global attribute and two variations produced a linked
Arabic product of type variable, carrying both variations and the attribute, with the pair sharing one
translation group and the attribute taxonomy registered in `icl_translations`.

**What it settles and what it does not.** It shows the data model supports translated product data, so
the recurring licence buys something real and the section 11 claim is sound. It does **not** measure
translation quality, and it does **not** test the free alternatives, so it justifies the line item
without proving it is the cheapest way to satisfy FIX-04. If that ever matters commercially, the
comparison is a second probe, not an argument.

**Environment finding.** The stack exhausts PHP's 128M default and dies mid-request. `WP_MEMORY_LIMIT`
and `WP_MAX_MEMORY_LIMIT` are now 512M in the runtime `wp-config.php`, and `run_probes.py` raises the
limit for every probe process. This bears on hosting sizing: the Statement of Work budgets 28 to 88 USD
a month, and a 128M PHP limit is not enough to run this plugin set.

## 2026-09-09 - Product reporting splits by language, and the licence does not fix it

P-019, run against WooCommerce 11.1.0 with WPML 4.9.7 and WooCommerce Multilingual 5.5.7 on the
discovery runtime.

WPML gives every product its own post per language and `wc_order_product_lookup` records the id that
was actually ordered, so one product reaches the analytics layer as two rows. Seeded: an English
product sold 3, its Arabic translation sold 5, and a single-language control sold 6. The lookup table
held two rows for the pair, 3 and 5. Aggregated the pair is the best seller at 8. Split, neither half
beats the control.

**WCML does ship a merge for this**, in `classes/Reports/Products/Query.php`, and it half works. On
one full page it recovered the pair as a single row carrying 8. Three things then went wrong.

**The ranking does not survive.** The ORDER BY runs in SQL before the merge runs in PHP, so the
8-unit row sat at position 2 of 2, behind the control's 6. A best sellers list ranks products on split
figures and then displays merged ones.

**A paginated page reports a wrong number under the right name.** At 2 per page the English original
fell to page 2, so the Arabic half found nothing to merge into, `translateProductTitles` relabelled it
with the original's title, and page 1 showed "P-019 probe product" at 5 units. That is not a missing
figure. It is a plausible wrong one, and nothing on the screen marks it.

**It fires only on `wc-analytics` REST requests**, gated on `WCML\Rest\Functions::isAnalyticsRestRequest`.
Any query Mizzey writes against the lookup tables gets none of it, and E24 is classified partial
precisely because Mizzey writes queries on top of the base.

**What this settles, and what it does not.** RPT-03 best sellers cannot be built on the analytics base
as it stands: the probe drove that exact report and it returned a wrong figure. RPT-01 is order-level and
is not threatened, so US-24-03 is untouched. RPT-10 is split: its dead stock and adjustment figures read
the same product-level path and inherit the same fault, but low stock and out of stock read product stock
rather than the analytics tables, and that query was **not** tested here. Whether WCML's stock
synchronisation makes a translated pair one stock row or two is a separate question and needs its own
probe before US-24-04 is accepted.

**Direction for the build.** Correct it in SQL rather than in PHP after the fact: resolve `product_id`
to its translation group before ordering and paginating, by joining `icl_translations` and grouping on
`trid`. Do it once, in whatever query helper the reporting layer ends up with, so it covers Mizzey's
own reports and not only the Woo screens.

**Lane one, not a change request.** RPT-03 and RPT-10 are contracted and FIX-04 is contracted. A
contracted report that counts one product twice is a defective contracted report, not an extra.

**Not the same trade as RPT-11.** The cost field had to be captured from day one or the history was
gone for good. This one is recoverable at any time, because `icl_translations` carries the language
mapping whenever the order was placed, so historical figures recompute. Nothing is lost by building
the reports in sprints 12 and 16 as planned. What must not happen is the query layer being written as
though the problem is not there.

Recorded on the board at [#194](https://github.com/MustafaShaaban/mizzey-platform/issues/194)
US-24-04 and [#232](https://github.com/MustafaShaaban/mizzey-platform/issues/232) US-24-06.

**A second finding, in the toolchain.** `discovery/run_probes.py` defaults `MIZZEY_WP` to
`C:/wamp64/www/corex/wp`, where WooCommerce is not active and WPML is not installed. The first P-019
run against that default returned a valid JSON object with verdict `partial` and observed
"Probe error: WooCommerce is not active on this site", and the runner wrote it to the row. A wrong
runtime produces a recorded verdict instead of a failure, which is the exact thing this dataset exists
to prevent. Re-running with `MIZZEY_WP=C:/wamp64/www/mizzey/app/wp` gave the real verdict, refuted.
Correcting the default, and making a wrong runtime abort loudly, is booked separately.

## 2026-09-09 - The low stock list counts one physical item twice

P-020, the probe P-019 raised and did not answer. Same runtime: WooCommerce 11.1.0, WPML 4.9.7,
WooCommerce Multilingual 5.5.7. Verdict refuted.

**The root is in storage, not in the report.** `WCML\Synchronization\Component\Stock` copies `_stock`
and `_stock_status` onto every translation. The probe seeded one item with a managed stock of 1 and
`wc_product_meta_lookup` came back holding two rows, 68=1 and 69=1. Two stockable products describe
one physical item, each claiming the full quantity.

**The report then repeats it.** `GET /wc-analytics/reports/stock?type=lowstock`, dispatched as an
administrator, returned both halves of the pair as separate rows, with nothing marking them as one
item. A purchasing decision taken off that list is taken off a double count.

**What the probe could not reach.** The two language views returned identical lists, so no language
scoping ran on this query in an internal dispatch. That bounds the claim: the double count is proved
for the query as `Reports\Stock\Controller` builds it, and the opposite fault is not ruled out for a
browser admin request, where WPML's `posts_where` filter may scope the list to one language and hide
an Arabic-only product instead. WCML removes the All languages option from the analytics switcher, in
`classes/Reports/Hooks.php`, which suggests the admin normally is scoped.

**It does not matter which way it falls.** Both branches come off the same root, and the probe proved
the root. Either the list shows one item as two, or it shows one language and silently omits the rest.
Both are wrong for a report an operator restocks from, and a silent omission is the worse of the two.
One manual check in the browser before US-24-04 is accepted will say which failure the client would
actually have seen, and it changes the wording of the acceptance note, not the work.

**Direction for the build, unchanged from P-019 and now shared by both reports.** Resolve the product
to its translation group before the list is built, by joining `icl_translations` and grouping on
`trid`, so one physical item is one row whatever language the operator is in. This is the second
report to need the same resolution, which settles that it belongs in a shared query helper in the
reporting layer rather than being written twice.

**Lane one.** RPT-10 and FIX-04 are both contracted. Recorded on the board at
[#194](https://github.com/MustafaShaaban/mizzey-platform/issues/194).

## 2026-09-09 - Gutenberg is the mechanism for SSC, and the page-builder part is not contracted

Mustafa's instruction, 9 September 2026: the home page and the static pages are built in Gutenberg,
every component is a block, and the client controls the home page including header, footer and mega
menus.

**Most of that is already contracted, and it is contracted as an outcome, not as a mechanism.**
SSC-01 puts every storefront text, image and link under admin control with nothing a customer reads
locked in code. SSC-02 covers home page sections including their order, SSC-03 show and hide without
deleting, SSC-07 header navigation and mega menu structure, SSC-08 footer content links and columns,
SSC-10 static and policy pages, SSC-11 campaign landing pages built without a developer, SSC-12 all of
it independently in both languages, SSC-13 preview before live. CMS-01 to CMS-10 carry the static
pages and CMS-09 requires them editable without a developer.

**So choosing Gutenberg blocks to deliver those rows is a build decision, not a scope increase.** No
Annex A row names a mechanism, so the mechanism is the developer's to pick, and picking blocks costs
the client nothing extra. Post-Signature-Build-Notes item 1 keeps "a Gutenberg block editor for
content pages, with colour customisation" out of the register, and that still holds in the sense that
matters: no story, epic or ticket is opened called Gutenberg. The stories stay the SSC and CMS ids and
blocks are how they are satisfied. The two-lanes rule is about what is owed, not about how it is built.

**Three things in the instruction do exceed the register, and they are the expensive ones.**

- **Per-block presentation control**: style, rows, column count, limits on a product block. SSC-02
  contracts section content, images, calls to action and order. It does not contract layout controls.
- **Layout direction toggles**, for example swapping an image-right text-left section to the reverse.
  Nothing in Annex A contracts it.
- **Editor canvas parity with the front end**, "like Elementor and Bricks". This is the big one.
  SSC-13 contracts **preview before a change goes live**, which WordPress preview satisfies. A live
  WYSIWYG editing canvas that renders the theme's real output inside the editor is a different and far
  larger thing, and no row asks for it.

Together those three are a page builder. The register does not price one.

**Why this cannot be absorbed quietly.** Stages 4 and 5 already run at 68 and 92 points a week against
a 55 average, which is why nine stories were pulled forward into Stage 2. Block work of this grade
lands in E22, Self Service Storefront Control, which is one of the five custom epics where WooCommerce
contributes nothing. Absorbing an unpriced page builder into the two stages that are already the worst
loaded is how a fixed-price engagement loses its schedule.

**Recommendation, not a decision.** Build SSC and CMS in Gutenberg with well-made blocks: that is
free, it is better than option panels, and it is the right call. Treat the three items above as a
priced change under MS-CHG-2026-014, or as a deliberate goodwill extra decided once the contracted
work is under control, which is exactly the position Post-Signature-Build-Notes section 3 takes.
What must not happen is acceptance criteria quietly appearing for a page builder inside the same
290,000 EGP.

**One technical warning, recorded now because it is cheap now and expensive later.** A layout direction
toggle fights the Arabic mirroring. FIX-04 and NFR-04 put the storefront in RTL, where the whole layout
flips, so an image-right block in English is image-left in Arabic before any toggle is applied. A
reverse control has to mean "swap the logical order", not "put the image on the right", or every
toggled section breaks in one of the two languages. Any block built with a direction control needs
that decided in the block's data model, not in its CSS.

**Effect on the discovery pass.** The E22 verdict agent was told to classify against the register as it
stands and to record any story that appears to need a block editor in `open`, which will surface this
tension as evidence rather than as an assumption. That instruction stays.

## 2026-09-09 - The plugin register closes at 107 USD, and one need did not survive contact

All six plugin needs decided. Every version, date, install count and price below was read from the
WordPress.org plugin information API, the vendor's own pricing page, or the plugin installed on the
discovery runtime, on 9 September 2026. Nothing was recalled.

| Need | Decision | Annual |
|---|---|---|
| PL-01 translation | WPML Multilingual CMS | 107 USD |
| PL-02 Google sign in | Nextend Social Login and Register | nil |
| PL-03 redirects | Redirection | nil |
| PL-04 admin 2FA | WP 2FA | nil |
| PL-05 product feeds | Product Feed Manager for WooCommerce (CTX Feed) | nil |
| PL-06 campaign attribution | No plugin. WooCommerce is native | nil |

**Total 107 USD a year against the about 107 USD in Technical Design section 11.** The register does
not exceed what the client has been told, and nothing needs acknowledging as an overage.

**PL-06 did not survive being asked about.** P-021: WooCommerce 11.1.0 ships an order attribution
controller with the feature flag on by default, recording sixteen fields including utm_source,
utm_medium, utm_campaign, utm_content, utm_term and utm_id onto the order. The probe wrote them to a
real order, re-read them from storage and selected orders by campaign, so the data is queryable and
not merely captured. MKT-09 needs no plugin. Section 7 row 18 groups feeds and attribution and
classes the pair Plugin plus Extend: it is right about the feeds half and wrong about this one.
Section 11 never listed attribution as a cost, so nothing the client was told changes.

**The one commercial thing worth raising with the client. The 107 USD figure is a conversion, and the
obligation is in euros.** wpml.org lists Multilingual CMS at 99 EUR a year, and that is the lowest
tier including WooCommerce support, which this build needs. So what the client actually owes is
99 EUR annually, and the 107 USD printed in the Technical Design will drift with the exchange rate
in either direction. It is not wrong today and it was not wrong when written. It is simply not a
dollar obligation, and a client budgeting in EGP should be told the currency it is really in. The
renewal price is not stated on the vendor's purchase page and is deliberately left unverified rather
than guessed.

**Two risks recorded on the free rows rather than smoothed over.**

Nextend's own comparison chart marks WooCommerce integration as Pro only: the free version places
buttons on the WordPress login page and on forms using the wp_login_form action, while automatic
placement on WooCommerce forms sits in a Pro addon priced at 49 EUR as a one time payment, not an
annual licence. Mizzey builds the account templates under SSC-01 anyway, so placing the button by
hand is plausible, but it is unverified and it is the risk on PL-02. Section 11 promised the client
"nil, or low" here, and a 49 EUR one off is still inside that phrasing.

Neither two factor candidate declares support for WordPress 7.1, which is the runtime version.
WP 2FA is tested to 7.0.4 and Two Factor to 6.9.7. WP 2FA was chosen on maintenance recency, and
compatibility has to be verified before ADM-131 is accepted, which matters more than usual because
this one is a security control.

**One decision deliberately deferred.** PL-03 went to Redirection, which is single purpose, has two
million installs, is tested to 7.1 and states plainly that it has no premium version. Rank Math would
also satisfy MKT-13 and MKT-14 from its free tier, and would additionally answer the question E23
raised about which plugin owns the SEO fields the catalogue migration imports at US-23-12. That
question is unanswered, and adopting an SEO suite for its redirect feature is the tail wagging the
dog. If Rank Math is later chosen for SEO, PL-03 should be revisited and dropped rather than running
two plugins that both manage redirects.

**Test change, recorded because it was a test change and not a data change.**
`test_nothing_is_decided_yet` asserted that no plugin need had a decision. That could only pass
before this pass ran, so it was a seed guard rather than an invariant. It is replaced by two checks
that outlive the seed and that the gate does not make: a decision must name one of the candidates the
row actually weighed, and a decided row must have weighed at least two options, with PL-06 exempt
because researching a second plugin for a problem nobody has is not diligence. The PL-01 candidate
test was loosened from equality to membership; its intent was never "exactly one candidate", it was
that the figure already in the client's hands is on the table to be beaten.

## 2026-09-09 - Block architecture and the ERP position

Verified against the running install rather than assumed, 9 September 2026.

**The theme is already a block theme.** `wp_is_block_theme()` returns true on the active
`mizzey-theme`, which carries `theme.json` version 3, a `templates/` directory and a `parts/`
directory. Full Site Editing is therefore available now. That matters commercially: SSC-02, SSC-03,
SSC-07 and SSC-08, the home sections, show and hide, header and mega menu, and footer, can be
delivered through the Site Editor rather than through custom admin screens. The mechanism is free.
What is not free is the per-block presentation control and the editor canvas parity recorded in the
Gutenberg entry above.

**`theme.json` is empty.** Version 3, `appearanceTools` on, and then nothing: zero colour palette
entries, zero font families, no `styles` block. So the site-wide font, the unified colour palette and
the text colour control are all natively available and none of them is defined yet. Populating
`theme.json` is the whole job, and it aligns exactly with the contracted deliverable, which is
working HTML and CSS with design tokens. `theme.json` is the token file. This is cheap work with a
high return and it should happen before any block is written, because every block then inherits it.

**PHP or JavaScript blocks is not a choice, it is a split.** Every block needs a JavaScript `edit`
component, because that is the editor interface and there is no other way to provide one. The front
end should be server rendered PHP. Evidence: all 175 WooCommerce blocks registered on this install
are dynamic, every one of them carrying a `render_callback`. Server rendering is also what the rest
of this dataset demands, because saved static markup is not translatable by WPML and not queryable
for the reporting corrections P-019 and P-020 force.

**Cart and checkout are already blocks, and that is not the same as editable.** WooCommerce ships
`woocommerce/cart` and `woocommerce/checkout` with granular inner blocks: billing address, contact
information, fields, order note, order summary and its sub blocks, express payment, actions. They
extend through a narrow documented API rather than free editing. Checkout is the hardest surface in
WooCommerce to customise, not the easiest. Nothing should be said to the client that implies the
checkout is theirs to rearrange.

**ERP. INT-14 is P3 and is not in this release.** The Feature Register puts ERP and accounting
synchronisation at P3 with no stage, and the exclusions table carries advanced ERP synchronisation
at 12 and 16.4. Mustafa confirmed on 9 September that a client meeting raised it and that it is
outside the agreed scope. It does not become a story and it does not get a ticket.

**But the architecture that makes it possible later is contracted, at INT-16, P1 and marked key:**
every integration behind an adapter with retries, logging and webhook handling. So accounting for the
ERP now costs nothing extra if INT-16 is honoured properly rather than treated as boilerplate. Two
concrete build rules follow: keep every stock mutation on one path so a webhook can be attached to it
later without hunting call sites, and keep the payment and carrier adapters free of provider specific
assumptions leaking into checkout, which is US-08-01.

**Webhooks are native and broader than expected.** WooCommerce accepts webhook topics of the form
`action.woocommerce_*` and `action.wc_*`, so any WooCommerce action hook can fire a webhook, on top of
the resource topics for order, product, customer and coupon. Three hooks are explicitly blocked:
`woocommerce_login_credentials`, `woocommerce_product_csv_importer_check_import_file_path` and
`woocommerce_webhook_should_deliver`.

**The risk to record while it is cheap.** Woo webhook delivery is a log plus automatic deactivation
after repeated failures. It is not a guaranteed delivery queue. An ERP that must never miss a stock
change needs a durable queue with replay in front of it, and that is a design decision for whenever
INT-14 is actually commissioned, not something the P1 adapter work silently owes.

## 2026-09-22 - Option B engineering governance foundation

**Context.** The client chose Option B, the Launch Platform, on 21 September 2026. The repository still described
Option C. Its agent instructions pointed at a `develop` branch that does not exist, and its PR template promised an
audit trail that Option B excludes (ROLE-10). The repository was transferred to `Mizzey-Platform/mizzey-platform`
the same day, with history intact.

**Decided (approved by Mustafa as G-1, G-2 and G-3):**

- Spec Kit 0.10.1 is the only system for specs, plans and tasks. The constitution is at
  `.specify/memory/constitution.md` and inherits CoreX v1.2.2. Task-to-issue generation is disabled, and so are the
  agent-context hooks.
- Scope traceability: `docs/scope/register-ids.json` is generated from register v1.5 (754 ids), and its source hash
  is recorded. A register id is necessary but not sufficient.
- Work categories: `requirement`, or internal (`governance`, `ci`, `test-infrastructure`, `tooling`,
  `security-maintenance`, `documentation`). Internal work needs no register id and may not add client-facing
  behaviour.
- Contradictions are recorded in `docs/scope/open-items.json`, never resolved in code. CX-01 (the Accountant role)
  is open.
- Versions are recorded in `stack.lock.json`, with an upgrade regression path in `docs/stack-and-upgrades.md`.
- CI reports on every PR. On the free plan it cannot block a merge. The local pre-push hook is advisory.
- ADR-0001 (native Cost of Goods Sold) and ADR-0002 (minimum shipment record) are proposed, not accepted.
- The Option C board scripts are retired behind a guard. The 9 Sep entries above stay as history.

**Not decided here:** D-03 (removing `docs/engagement/`) is a separate PR. D-07 (the 232 legacy issues), the Option B
Project, the backlog and a paid plan are deferred.

## 2026-09-22 - PR #235 corrective pass: the governance exception is closed by path policy

**Context.** The PR #235 review package (REVIEW.md, findings F-1 to F-12) and ChatGPT's independent test of the
checker showed that internal work could add client-facing code outside `mizzey-site/` and `mizzey-theme/`. It could
also change build tooling or version locks, and use free-text security claims. The checker accepted an invented id
next to a real one in a criterion, and P1-E criteria marked `approved` or `finalized` before PRE-09. Approved as a
single corrective pass on the same branch.

**Decided:**

- Every added, modified, renamed and deleted path is classified by an explicit allow-list (`PATH_POLICY`), and
  each work category may touch only its path classes. Unlisted paths, including new top-level directories, fail
  for everyone until the policy is extended by an `internal:governance` PR.
- Governance-sensitive paths need `Sensitive changes:`. Delivery-affecting paths need `Delivery impact:`.
  `security-maintenance` needs `Security evidence:` (CVE, GHSA, advisory URL, or a local defect with a regression
  test) and `Security change:`. A declaration makes a change reviewable. It does not prove it safe.
- Every token in a criterion's Traces must be a traced register id. Statuses are exactly `final`, `provisional`,
  or `pending CX-nn / PRE-09 / OD-nn`. P1-E criteria are never `final` while PRE-09 is open.
- A duplicated PR field fails. Feature specs are never deleted or moved. A new spec's directory must match the
  branch name.
- `tools/run_trusted.py` runs the base branch's checker next to the PR's own. PR #235 is the bootstrap, because
  `main` has no checker yet. This does not prevent a PR from editing the workflow, and the free plan still enforces
  nothing server-side.
- Spec Kit 0.10.1 does not create git branches here. The branch comes first, from the dry-run name, and
  `SPECIFY_FEATURE_DIRECTORY` is passed explicitly. `.specify/feature.json` is ignored. The agent-context
  extension and skill are removed.
- The authority model follows Agreement MS-AGR-2026-023 section 2.1. The Agreement governs; Annex A (the Feature
  Register) defines contracted scope; specs and ADRs implement and cannot override.

**Unchanged:** ADR-0001 and ADR-0002 remain Proposed. CX-01 and PRE-09 remain open.

## 2026-09-22 - D-03: Option C contract copies removed from the tree

**Decided (approved by Mustafa):** the 35 files in `docs/engagement/` are removed from the current tree: 17
markdown sources and 18 PDFs of the unsigned Option C pack, about 14 MB. Git history is not rewritten. The files
stay in every commit before this one, and in the full-history bundle at
`C:\Mizzey-Backups\mizzey-platform\2026-09-22\`.

**Checked first:** no script, tool, test or CI step reads those files. The remaining mentions are historical text
(this log, `scripts/README.md`, and a string inside the retired `scripts/make_issues.py`) and are left as written.
The 232 Option C issues and Project #4 still name the old paths. They are not edited. `tools/house_rules.py`
still blocks anything new under `docs/engagement/`.

## 2026-10-04 - D-04: the product-cost pilot is closed, and the identity risk becomes a workstream

**Decided:** the pilot `specs/001-product-cost-capture` is complete and closed. PR #237 was squash-merged on
4 October 2026 as `93d647b`, from the reviewed head `4068b32`, whose tree it matches exactly. It is not
reopened. **ADM-27 and RPT-11 are technically verified by the pilot; contractual acceptance remains pending CX-01
and OD-12.** Neither is described as fully delivered anywhere while those criteria are open: merged code can be
complete while acceptance is not. No margin or profitability reporting is built under it (RPT-02 is P2), and no general catalogue
synchronisation infrastructure is added. Later work that touches product cost cites the closure record in
`specs/001-product-cost-capture/verification.md` instead of rediscovering it.

Three states, reported separately as the constitution requires: **workflow pilot completed**, **unblocked
technical functionality verified** (AC-1 to AC-5, clean baseline, 12 scenarios, 0 failed), **contractual
acceptance pending client decisions** (CX-01 for AC-6, OD-12 for AC-7).

**Two corrections recorded with the closure:**

- **MIG-13 carries a required migration precondition, not a note.** Product costs are imported before translations
  are created, unless the migration implementation explicitly resolves the canonical source-language product or
  variation when duplicate SKUs exist. A WPML duplicate is created with its original's SKU, so one SKU identifies
  two products and `wc_get_product_id_by_sku()` returns whichever the query reaches first. A cost import run after
  translations exist can therefore address the translation, where the ownership rule refuses the value: the import
  reports success and the cost does not change. It cannot corrupt data, because the pair agrees either way. It
  breaks the expectation that an import changes a cost. Carried into the migration runbook and a migration test,
  not left in a spec.
- **The Store API is not a cost write channel.** The WooCommerce REST API (`/wc/v3`) is the administrative product
  write channel and was tested as one. The Store API (`/wc/store/v1`) is the customer-facing read surface and was
  used only to verify that cost is not exposed. One sentence in `spec.md` had listed them together. Corrected, with
  an explicit table, so no later feature treats the two as interchangeable.

**Decided:** the multilingual identity risk the pilot exposed is handled as a cross-feature workstream rather than
as an extension of the cost feature. `docs/2026-10-04-multilingual-data-integrity-workstream.md` classifies six
areas (identity, stock, ERP identity, orders, reporting, returns) as verified working, verified defect, not yet
tested, requires ERP clarification, requires client clarification, or future and Option C only, and maps each item
to register ids and to one of five kinds: contractual functionality, developer-quality safeguard, verification or
probe, client or ERP decision, future capability. **A risk does not create a feature**: where the behaviour behind
a risk is outside Option B (RPT-02, RPT-03), the risk is recorded and nothing is built.

**The reason it is a workstream and not a second cost fix.** The cost defect had two causes, and neither is
specific to cost. First, `WC_Product_Data_Store_CPT::update()` skips `wp_update_post()` on a meta-only save, so
`save_post` never fires and WPML and WCML never copy the field; any copied field is exposed through the same
channels. Second, one commercial item is two WordPress posts with their own meta rows, which already splits a
product report (P-019) and double-counts a stock report (P-020). The highest-priority consequence is untested and
is recorded as a hypothesis, not a finding: `WCML\Synchronization\Component\Stock` copies `_stock` on `save_post`
while order stock reduction goes through `wc_update_product_stock()`, which issues arithmetic SQL. If that write
does not fire `save_post`, each language version holds its own quantity and one physical unit could be sold twice.
That probe (item B1) is the first work after the merge.

**Decided:** planning moves to Option B delivery, built from the register's 595 delivery rows (P1 435, P1-L 117,
P1-E 19, DLV 24) grouped into epics that follow the register's own sections, with vertical PBI slices.
`docs/2026-10-04-option-b-backlog-structure.md` is a proposal for review. Nothing is created from it: no Project,
no issues, no specs. DEF, P2, P3 and OUT are not delivery items. Option C material is historical reference.

**Decided:** the ERP identity constraint is settled by us, before the ERP meeting, because it follows from ERP-01
rather than from the ERP's interface: the Arabic and English versions of a product are **one** ERP stock item,
never two, and the mapping is held once against the source-language element and resolved through WPML identity.
What the meeting decides is which key to map to. The question set is
`docs/2026-10-04-erp-technical-meeting-questions.md`, covering authentication, API availability, identifiers,
lookup, availability, reservation, decrement, restoration, idempotency, errors, limits, downtime, environments,
logging, reconciliation ownership and acceptance criteria. The integration is not expanded beyond stock: a
proposal to add order, customer, price or accounting synchronisation is routed to Change Control, not agreed at
the table.

**Unchanged:** ADR-0001 and ADR-0002 remain Proposed. CX-01 and PRE-09 remain open. No P1-E row receives final
acceptance criteria while PRE-09 is unapproved.

## 2026-10-04 - D-05: correction pass on the Option B planning package

**Decided (from review of the three planning documents):** the package is corrected before it becomes the
authoritative delivery plan. Five corrections, all of them to records rather than to code.

**The delivery-row total is 595, and one hand count caused the contradiction.** The first draft of the backlog
gave a scope summary of 595 and an epic table totalling 594, with a DLV column of 23. Recomputed from
`docs/scope/register-ids.json`: P1 435, P1-L 117, P1-E 19, DLV 24, which is 595. The cause is a single series:
the pre-development deliverables are labelled PRE-01 to PRE-09, which reads as nine rows, but the register splits
PRE-03 into **PRE-03a** and **PRE-03b**, so the series holds ten ids. The epic table and the DLV composition
sentence both inherited the nine. Nothing else was wrong: the Part Three sections account for 573 delivery rows
and Part Seven for the remaining 22. The total was not chosen between 594 and 595; it was recomputed.

**A check now stops it recurring.** `tools/tests/test_backlog_totals.py` recomputes the per-scope delivery totals
from `register-ids.json` and fails if the scope summary, any epic row, the epic column sums or the Total row
disagree with it or with each other. Eight cases, including the exact drift that occurred, a row whose columns do
not sum, a wrong scope summary and a reissued register. It runs through the tooling unit-test step CI already has,
and it reproduced the 594-against-595 failure before the correction, which is how it was confirmed to work. It
lives in the test rather than in a `tools/` script because a `requirement` PR may touch `tools/tests/` and not
`tools/*.py`; that was verified against the checker, not assumed.

**Commercial pricing is out of the engineering backlog.** The sentence naming Option B's fee is removed and not
replaced with another figure. Fees, invoices and signatures are not needed to build the software, and the backlog
covers scope, stages, dependencies and acceptance only.

**Three wording corrections, each one a distinction worth keeping:**

- **Technically verified is not contractually accepted.** Every place the backlog called ADM-27, RPT-11 or the
  product-cost feature "delivered" now reads: technically verified by the product-cost pilot, contractual
  acceptance pending CX-01 and OD-12. Merged code can be complete while acceptance is open.
- **Stock integrity is partly measured, not wholly unverified.** The workstream had opened that area by saying
  nothing in it is verified, which was wrong in both directions. Corrected to state the three things separately:
  translated records hold separate stock rows (measured, P-020), the low-stock report double-counts one physical
  item (measured defect, B10), and reduction and restoration across translations are not yet verified (B1, B7 to
  B9, the largest unverified risk).
- **A10 is a measured anomaly in the path that was tested, not a contracted storefront defect.** The Arabic parent
  of a translated variable product was observed registered `simple` with no variations, with translations created
  from WP-CLI, which is the only path tested. The wp-admin translation workflow has not been tested (A11), and
  that is what decides the final classification. The finding is not softened or hidden; it is scoped to the path
  it was measured in.

**Decided:** the ERP identity rule separates an invariant from a proposal. The invariant is mandatory and follows
from ERP-01: the Arabic and English translations of one commercial item must resolve to the same single ERP stock
item, and must never become two ERP stock balances. The meeting determines the external key; it does not get to
redefine the invariant. The proposal, which is an architecture position and not a contractual requirement, is to
resolve the canonical commercial item through WPML translation identity, maintain one canonical ERP mapping per
commercial item, and have translations resolve to it. **Where that mapping is physically stored is an architecture
decision to finalise with PRE-09 and the implementation design**; holding it on the source-language record is a
candidate, and a mapping table keyed by translation group would satisfy the invariant equally. ERP-01 requires the
single balance, not a storage location, and the earlier draft overstated it.

**Decided:** ERP acceptance criterion 11.5 is conditional, because PRE-09 has not chosen the reservation and
decrement timing. If stock has already been reserved or decremented, a failed payment or cancellation releases or
reverses that effect exactly once, linked to the original so a repeat is refused. If no stock mutation has
occurred, no compensating mutation is sent. Either way the state is reconcilable per order. Writing it
unconditionally would have asserted a decision nobody has made.

**Decided:** the ERP question set gains a fifteen-item "Must answer in the meeting" section, ahead of the full
questionnaire, which stays as the appendix and working checklist. The fifteen are the decisions that can change
the architecture or the schedule: ERP-side development, authentication and connectivity, test environment, the
canonical item and variant key, key uniqueness and stability, stock value semantics, lookup mechanism and
freshness, reservation support, decrement mechanism and timing, partial success, idempotency, timeout outcome
lookup, concurrent last-unit behaviour, reversal mechanism, and ownership of reconciliation.

**Next technical work, in this order and no other:** probe **B1** (multilingual stock reduction), then **A12**
(which fields WPML and WCML synchronise on `save_post`). Both are specified in
`docs/2026-10-04-multilingual-data-integrity-workstream.md`. **No stock synchronisation fix is implemented until
B1 has measured the actual behaviour**, and no fix is created for a field A12 finds outside Option B.

**Unchanged:** ADR-0001 and ADR-0002 remain Proposed. CX-01, OD-12 and PRE-09 remain open. No P1-E row receives
final acceptance criteria while PRE-09 is unapproved. No GitHub Project, no bulk issues, no Option C issue
closures, no ERP implementation.

## 2026-10-04 - D-06: repository private again, and what B1 and A12 measured

**Decided:** the repository is **private** again. It had been made public for external review; that is complete,
and the visibility was reversed before any further delivery work. Confirmed by two independent reads. 0 forks,
0 stars, network count 0.

**Not decided, and deliberately not done: the history purge.** `docs/engagement/` was removed from the tree by
D-03 but remains in 57 of the repository's 60 commits, so the engagement pack was reachable while the repository
was public. Nothing has been rewritten, nothing force-pushed, and the backup bundle is intact. The assessment is
`docs/2026-10-04-public-exposure-assessment.md`, and it was measured rather than assumed:

- 35 files, 13.7 MB, of which 8 are commercial or signed.
- The two SIGNED PDFs each hold exactly one embedded image, the same signature graphic, and three counterparty
  form fields (`name`, `title`, `date`) that are **empty in both**. The client never signed; Option C was never
  executed.
- No national ID, passport number, phone number, email address, account number, IBAN or SWIFT reference appears in
  any text layer of the Agreement, Statement of Work or Invoice.
- No private key, certificate or credential was ever committed, in any commit.
- **The one genuine sensitivity is the developer's own signature image.** Everything else is a superseded,
  unsigned engagement's commercial terms and the client's specification material.

A purge would rewrite 57 commits, break the commit links in 232 historical Option C issues and in five merged PR
records, require every clone to be re-cloned, and still not un-publish what was already fetched. The D-03
"preserve history" position is therefore **reconsidered and left open for a separate explicit approval**, with a
narrow option (the two signed PDFs only) recorded beside the full one. **Recommended regardless of that decision:
rotate the signature asset**, since a publicly reachable signature graphic should be treated as compromised for
future use.

**Measured, probe B1 (`t17-multilingual-stock.php`): the hypothesis was refuted, and a different defect found.**

The pre-probe hypothesis was that stock shared the cost gap. It does not. `WCML\Synchronization\Hooks::syncProductStock`
is registered on `woocommerce_product_set_stock` and `woocommerce_variation_set_stock`, which fire on the
arithmetic stock write itself, so stock never depended on `save_post`. **Simple products hold one effective
balance**: either language's order reduces both records, a cancellation restores both, and the last unit cannot be
sold twice. **Variations behave the same while their translation group is intact**, verified in eight sequences.

What was found instead: **creating any new product after a WCML translation of a variable product, in the same
process, corrupts the Arabic variations.** Reproduced deterministically. WPML associates the new post with the
Arabic variations' group, WCML copies the new product's title onto them (visible Arabic content corruption), and
the first save of such a variation **rewrites its `icl_translations` row** into the neighbouring trid, read
directly from the database as `db=71` before and `db=70` after. From then on stock does not synchronise in either
direction, and **overselling becomes possible**, for variations only.

This is the same defect class the cost pilot found, and `CostTranslationSync::noteCreation()` is the guard that
protects cost from it. WCML's own synchronisation has no equivalent guard. **Production relevance:** the trigger
needs several product creations in one process, which a human in wp-admin does not do but **a catalogue migration
or CSV import does**. It therefore blocks **E-MIG** and is a second, more serious reason for the MIG-13
precondition than cost was.

**Measured, probe A12 (`t18-synced-fields.php`): the cost gap is not unique, and price is in it.**

One field at a time on the `crud-cli` channel, 14 fields, both product types. **Nine of fourteen do not reach the
Arabic record**: `regular_price`, `sale_price`, `sku`, `manage_stock`, `weight`, `length`, `catalog_visibility`, a
custom field, and `product_cat`. Three do: `cost` (only because `CostTranslationSync` exists), `stock_quantity`
(WCML hooks the write, not `save_post`), and `status` and `name` for products (a post field changed, so `save_post`
fired). For variations, `status` did **not** follow even though `save_post` fired. A SKU change on a translated
variation is **refused** by WooCommerce, because the duplicate holds the same SKU.

Thirteen of WCML's fourteen synchronisation components run from `save_post`; only Stock does not. That is the
shape of the problem, and it is now bounded rather than suspected.

**The highest-severity finding is `regular_price`.** It is the same mechanism as cost, on the field the customer
pays: an Arabic customer would be shown, and charged, a stale price after a code-level price change.

**Decided: no fix is implemented from either probe in this checkpoint**, and no general multilingual
synchronisation framework is built. Each finding attaches to the PBI that owns the behaviour: price to the pricing
slices, the group corruption to E-MIG and the translation workflow (US-16-03, A10, A11), dimensions to shipping,
visibility to the catalogue admin. `manage_stock` is recorded for PRE-09 because ERP-07 is P1-E. `product_cat`
needs interpretation before it is called anything, since WPML translates taxonomies as their own elements, and a
custom field not being copied is a configuration rule rather than a defect. Neither created work.

**Decided: three questions are added to the ERP meeting's must-answer list** (M16 to M18), from these results: how
a SKU change is handled at all if the SKU is the ERP key, given it is refused on a translated variation and does
not propagate on a simple product; whether the ERP holds stock per variant, which is the level where the
translation group was measured to detach; and what the ERP expects when `manage_stock` differs between language
versions. The invariant is unchanged: one commercial item resolves to one ERP stock item, and the meeting
determines the external key, not the invariant.

**Decided: the delivery board stays a proposal.** `docs/2026-10-04-github-project-proposal.md` sets out the
fields, views, two issue templates and the first fifteen PBIs with every field filled, and records what B1 and A12
changed in the backlog: a new first PBI for the price gap, a data-integrity dependency and a new PBI on E-MIG,
A11 promoted ahead of the migration, and the removal of anticipated work on the stock mechanism, which needs no
fix. No Project, no fields, no views, no templates and no issues are created. Project #4 and the 232 historical
Option C issues are untouched.

**Unchanged:** ADR-0001 and ADR-0002 remain Proposed. CX-01, OD-12 and PRE-09 remain open. ADM-27 and RPT-11 are
technically verified and not contractually accepted. No P1-E row receives final acceptance criteria. No ERP
implementation.

## 2026-10-04 - D-07: the exposure decision, A11, the price verdict, and the delivery board

**Decided (approved by Mustafa): the Git history is not rewritten.** No force-push, no purge of historical blobs.
The backup bundle stays intact and the repository stays private. The reasoning is the assessment in
`docs/2026-10-04-public-exposure-assessment.md`: no client signature, no client personal identity data, no banking
data, no credentials, no private keys and no certificates were in the historical engagement material. A rewrite
would change most of the repository's commits, break historical links and clones, and could not undo any copy
already fetched during the public window. **The purge stays documented as a future explicit decision only**, to be
revisited if legal or business requirements change.

**Decided: the old embedded developer signature image is exposed and deprecated.** It is not reused in any future
generated signing pack. No replacement signature is generated or imitated; when a new signature asset is needed,
Mustafa supplies it separately. The brand-render signing step must not reuse the deprecated asset.

**Measured, A11 (`t19-translation-group-integrity.php`): a same-process sequencing defect, and sequencing alone
prevents it.** Seven workflows compared, with the translation group read from `icl_translations` directly:

| Workflow | Result |
|---|---|
| WCML editor translation, then a product created in the same process | **CORRUPTED** |
| The same with nothing created afterwards | intact |
| A migration-shaped batch of ten products afterwards | **CORRUPTED** |
| Interleaved create and translate | **CORRUPTED** |
| **All sources created first, translations second** | **intact** |
| **WPML duplicate** instead of the WCML editor | **intact** |
| **The native CSV importer** creating the later products | **intact** |

Four conclusions. It is **not** a general wp-admin defect, because the admin is one request per save and the
nothing-afterwards case is intact; the classification stays **Partial / workflow-dependent** and is not
generalised. It needs the **WCML translation editor** specifically. The **native importer does not reproduce it**,
so the contracted import path is not the danger; a scripted migration using WooCommerce CRUD is. And **sequencing
alone prevents it**, so the correction is a **migration runbook invariant, not runtime code**.

The damage is wider than B1 could see: the Arabic parent loses its `icl_translations` registration entirely, the
Arabic variations' titles are overwritten with the later product's name, **their attributes are wiped** so the
variation can no longer be selected, variations detach from the English parent, and stock stops synchronising in
both directions. That is a direct failure of **MIG-02** ("Arabic content is not corrupted" by the import) and
**SSC-21** ("product content maintained separately in English and Arabic"), which is why the outcome owns a
requirement PBI (#247) while the probe itself stays `internal:test-infrastructure`.

**Measured, the price matrix (`t20-price-integrity.php`): every launch-supported path is already correct, so no
custom code is justified.** Six channels, both price fields, both product types, including the amount an Arabic
order actually charges:

- **wp-admin product form (ADM-25, ADM-26), wp-admin variations AJAX (ADM-33), the native CSV importer
  (MIG-13): all FOLLOWED**, both regular and sale price, and the Arabic order charges the new price.
- **The scheduled-sales cron: no divergence.** Tested specifically, because it is the one price write a store
  makes without anybody scripting anything. A sale and both dates were set in one wp-admin submission, the end
  date was then moved into the past by a raw meta write on both records so the cron was the only product-object
  save, and afterwards both agreed. The expiry is evaluated per record at read time from each record's own
  `_sale_price_dates_to`, which WCML copies on the admin save.
- **REST `/wc/v3`, WP-CLI CRUD and front-end or cron code: stale Arabic price, and the Arabic order charges the
  old amount.** None of these is a contracted price-maintenance path, and **ADM-28, scheduled price changes, is
  P2**, so no contracted feature performs programmatic bulk price updates either.

**Decided: no price synchronisation is built, and no price requirement PBI is created.** The native-first rule
applies as written. The residual risk is recorded as a development rule instead: any code that writes a product
price must go through a path that fires `save_post` or synchronise the translation explicitly. That attaches to
whichever slice ever writes a price programmatically; it is not a PBI and not a class built for a caller that does
not exist. `CostTranslationSync` is not reused, and no general multilingual metadata synchronisation framework is
created.

**Decided: a risk or a probe does not create a contractual PBI.** Applied in both directions this round. A11 the
probe is verification, attached to the catalogue and migration work; the outcome it protects is a requirement PBI
because MIG-02 and SSC-21 independently oblige it. The price gap creates **no** PBI, because no contracted path is
defective and inventing one would be inventing scope.

**Decided: the Option B delivery board is created**, organisation-owned and private, at
https://github.com/orgs/Mizzey-Platform/projects/1, titled **Mizzey Option B Delivery**. The suggested title
carried an em dash; `tools/house_rules.py` forbids one in added markdown, and CI caught it on the first push, so
the board is named plainly rather than having the document describe one name and the board use another. Eleven custom fields and six views. **Status separates
Verified from Accepted** in its own option descriptions, and #252 (product cost) is the reference case: Verified,
not Accepted, carrying CX-01 and OD-12 to the Stage 1 gate. The first **15** PBIs are seeded, #241 to #255, and no
more; the remaining 45 to 55 wait for review. Project #4 and the 232 Option C issues are untouched, verified after
creation.

**A governance lesson worth keeping: cite exact register ids, never a range.** The first seeding used ranges, and
a check against `docs/scope/register-ids.json` caught **IA-36 (P2)** and **CHK-13 (P2)** inside them. Expanding
the ranges exposed three more leaks: ORD-09 to ORD-11 (DEF), ROLE-03 to ROLE-06 and ROLE-10 (DEF) with ROLE-06a
(P2) and ROLE-11 (P3), and PDP-20 with PDP-23 (P2). All corrected; each issue now names its excluded neighbours
and their scope. 131 cited ids were re-validated: all real, all delivery scope, no ranges left. A range is how
non-delivery scope gets into a delivery board.

**Unchanged:** ADR-0001 and ADR-0002 remain Proposed. CX-01, OD-12 and PRE-09 remain open. ADM-27 and RPT-11 are
technically verified and not contractually accepted. No P1-E row receives final acceptance criteria. OD-41, OD-42
and OD-11 stay settled and are not reopened. No ERP implementation.

## 2026-10-04 - D-08: the repository is public for an authorized external review period

**Amends D-07 on one point only: visibility.** Every substantive security decision in D-07 stands unchanged and is
restated here so the amendment cannot be read as weakening it:

- **no Git history rewrite**;
- **no force-push**;
- **no blob purge**;
- the **backup bundle is retained** (`C:\Mizzey-Backups\mizzey-platform\2026-09-22\`);
- the **old embedded developer signature image remains exposed and deprecated**;
- the **deprecated signature must not be reused** in any future generated signing pack, and no replacement is
  generated or imitated: when a new signature asset is needed, Mustafa supplies it separately;
- the **purge remains a future explicit decision only**, to be revisited if legal or business requirements change.

**Decided (by Mustafa, superseding only D-07's visibility clause):** the repository
`Mizzey-Platform/mizzey-platform` is **public** for the duration of an external review period, so the live
repository, its pull requests and its issues can be inspected independently.

- **Public visibility during this period is intentional and authorized.** It is not a defect, not an incident, and
  not something to be corrected.
- **Claude must not change the repository's visibility**, in either direction, and must not ask for it to be
  changed back. No warning to that effect belongs in `PROGRESS.md` or anywhere else.
- **Visibility is reconsidered only when Mustafa explicitly declares the external review period complete.**

Why this is recorded as an amendment rather than an edit: D-07 was the right decision on the facts at the time it
was taken, and the log is append-only by practice. Rewriting it would hide that the position changed and why.
D-07 remains readable as written; this entry is what supersedes its visibility clause.

**What has not changed about the exposure itself.** The assessment in
`docs/2026-10-04-public-exposure-assessment.md` still holds: the historical engagement material contains no client
signature, no client personal identity data, no banking data, no credentials, no private keys and no certificates.
The material sensitivity is the reusable developer signature graphic, which is deprecated above. Being public
again does not add a category of exposure that was not already assessed.

## 2026-10-04 - D-09: one accepting owner per register row, and the #241 planning decisions

Four decisions taken together by Mustafa at the #241 planning checkpoint.

**1. One accepting owner per register row. Approved and applied to the live board.** Three delivery rows were
cited by two PBIs each, which left the board unable to say which acceptance closed them:

| Row | Accepting owner | Second citation moved to the Dependencies field of |
|---|---|---|
| FIX-04 | #241, which delivers the bilingual baseline | #246 |
| NFR-04 | #241 | #246 |
| ERP-10 | #245, the adapter seam | #243 |

Applied to the Project, not only to the document. Two field values recompute as a consequence, and are recorded
because they are visible on the board: **#246** moves from Scope class `mixed` to `P1-L`, RPT-10 being its only
row, and **#243** from `mixed` to `DLV` with Stage `per PRE-09`, PRE-09 being unstaged in the register. The
exact-id total moved from 129 to **126**.

**No row left the backlog.** A citation became a dependency, and the ownership map still accounts for all 595
delivery rows. `tools/tests/test_backlog_totals.py` now fails on any duplicate and asserts that its exception set
is empty, so the allowance cannot creep back. `tools/tests/test_board_metadata.py` gained a declared one-value
spelling, the board's `per PRE-09` for the register's `-`, with a case proving a real stage cannot hide behind it.
Done as its own change, deliberately kept out of the #241 implementation.

**2. AC-5 is technical acceptance, not a restatement of FIX-04.** Translation identity stays an acceptance
criterion of the bilingual baseline, because later bilingual slices need a deterministic English-to-Arabic record
relationship. FIX-04 does not mention it, so AC-5 is **not** presented as that row's wording and is **not** a
client deliverable. The need is measured rather than argued: a WPML duplicate shares its original's SKU, so one
SKU addresses two products, and A11 showed a translation group can detach an Arabic record from its source.

**3. The NFR-14 browser matrix is approved**: current Chrome, Safari, Edge and Firefox on desktop, current Chrome
on Android and current Safari on iOS, each tested in both reading directions. Internet Explorer, Opera Mini,
in-app browsers and named device models are excluded by the same decision, and none is added unless separately
required.

**4. Safeguards S-1 and S-2 are approved**, and stay classified as engineering safeguards and evidence. Neither is
presented to the client as a deliverable. S-1 is the continuous-integration form of the FR-007 check, so the
contractual obligation is FR-007 and the safeguard is only that it runs on every pull request rather than on
demand. S-2 is a test assertion and changes no behaviour.

**Status:** applied. The board edits are live, the records follow in this pull request, and #241 implementation
proceeds from `tasks.md`.

## 2026-10-05 - D-10: owner decisions on open client items, CX-01 closed, and blockers classified

Decided by Mustafa on 5 October 2026, to finish pre-development and stop avoidable interruptions during
implementation. **Every decision here is the owner's. None is a client confirmation, and none may be described as
one unless the client later confirms it explicitly.** The machine-readable record is
`docs/scope/open-items.json`, where each carries `client_confirmed: false`.

**1. The standing rule, now constitution M-10.** A missing client or vendor value does not block development when
the functionality can be built safely through configuration, a professional working default, a placeholder, a
fixture, a fake or mock adapter, an interface or contract, sandbox credentials, or a later acceptance or launch
gate. Every open input is placed in one of seven classes: blocks development now; blocks final acceptance; blocks
production or launch only; content or client input; vendor or account input; ERP input; configurable working
default. The rule never invents client approval and never weakens contractual acceptance: a criterion resting on
a working default is `provisional` or `pending OD-nn`, never `final`.

**2. OD-27 and OD-14: production gates, not development blockers. OD-27 is not client-approved.** Development and
the staging and demonstration environment run on the developer's own machine. The staging and demonstration
environment is isolated from development where practical, uses a separate database, holds synthetic and test data
only and no real customer or personal production data, is exposed for review through a Cloudflare Tunnel, is
suitable for browser, UAT and manual staging verification, supports the DOD-04 staging checks, and uses sandbox
or fake integrations where a real provider is unavailable. This is the approved engineering approach for
development. **Production hosting location and provider remain a later client decision**: the contract requires
the client's written instruction before production infrastructure is provisioned (R-03, CR-10), and OD-14, the
operating budget, is decided with it. #244 can therefore start; its production environment cannot be accepted
until both are answered.

**3. CX-01 is closed: the Accountant role exists at launch.** The contradiction stood from ratification: the
register's narrative promises the role twice ("There is no period during which your accountant has no role"),
while the ROLE-06 row reads DEF and the Client Scope Summary lists the profile as not included. The reading that
favours the client is taken. The role follows least privilege:

| Rule | Recorded as |
|---|---|
| Who holds financial permission | Owner / Super Admin; Admin where appropriate; the Accountant for its accounting and financial responsibilities |
| What the Accountant covers | The Stage 1 financial functions it needs: payment and financial visibility, invoices, product cost where permitted, reconciliation information inside contracted Stage 1 scope |
| What the Accountant never holds | General administration; plugin, theme or file management; user or role administration; unrelated system configuration |
| Refunds | A separate granular capability. Being an Accountant does not grant it |
| Advanced reporting | Unchanged: ROLE-06a stays P2 and arrives with RPT-02 and RPT-04 |

**The history is preserved, not rewritten.** `docs/scope/open-items.json` keeps the six pieces of evidence and
gains a `resolution`; its status moves from `open` to `resolved`. **One contract-side step is outstanding and is
not taken here:** ROLE-06 still reads DEF in the signed register and in `docs/scope/register-ids.json`, so no
criterion can trace it as an obligation yet (M-1), and the checker keeps refusing it. The correction goes through
the document route as an engagement-document edit, which needs its own approval. Until then #251 builds the five
rows it owns and the Accountant criteria wait on that correction. Constitution M-2 now states how a contradiction
is closed.

**4. Working and delivery decisions, owner-approved.**

| Id | Decision | What it still gates |
|---|---|---|
| OD-15 | Starting sizing baseline of 5,000 products. The architecture supports growth beyond 5,000 without redesign. The 300 orders a day planning assumption stays unless testing or evidence requires a revision | Nothing in development |
| OD-19 | Launch-capable payment methods are cards and mobile wallets. Provider credentials or activation do not block payment architecture or development | Activation depends on the payment provider and the merchant account (PAY-15) |
| OD-21 | Google Analytics with Tag Manager, Meta and TikTok are all in the launch tracking plan, where the contracted Stage 1 rows require them | Provider and account setup, an integration and launch input |
| OD-03 | Example default, admin-configurable under BR-001: 10 percent off the first order, capped at 200 EGP, minimum order 500 EGP, valid 14 days from account creation, one use, new customers only, not combined with other coupons | The client's real values, set in the admin |
| OD-04 | "Two items" means two or more units in the cart, any mix of products, no exclusions. The condition stays admin-configurable under BR-002 | The client's confirmation before launch |
| OD-05 | The cash on delivery capability is built and tested as PAY-09 requires. A value limit and a fee are example values only: neither is native to WooCommerce, so neither is promised until the checkout rows are checked | The launch switch, which PAY-09 leaves to the client |

OD-03, OD-04 and OD-05 were delegated by Mustafa to a professional default; the values are examples the client is
expected to change.

**5. The ERP stays behind the adapter boundary.** The question pack continues to be prepared and sent, and PRE-09
does not block unrelated development. ERP design proceeds against mocks and contracts on these fixed invariants:
the ERP is the stock source of truth; one commercial item or variant is one ERP stock identity regardless of
language; the store holds no independent authoritative stock; a final sale fails closed if authoritative stock
cannot be validated; no duplicate decrement; idempotency, retry, logging and reconciliation paths exist.
Production ERP specifics stay pending PRE-09, and M-3 is unchanged: no P1-E criterion is final before it.

**6. Missing brand identity does not stop structural design.** Feature-driven wireframes, professional ecommerce
patterns, responsive states, English left to right and Arabic right to left, component architecture and neutral
design tokens all proceed. The final identity is applied later through tokens and assets without rebuilding the
structural experience. **Approval of the interface design still waits for OD-01**: PRE-03b says the design is
produced after the brand identity is approved and that the screens are the approved artefact, so the structural
work is an engineering step and is not presented to the client as a separate wireframe deliverable.

**7. The inputs, classified.**

| Class | Items |
|---|---|
| Blocks development now | No client or vendor item. Only sequencing between PBIs: #247 behind #249; #253 behind #250; #254 behind #250 and #253; #255 behind #250, #254 and #245 |
| Blocks final acceptance | Staging checks (DOD-04) on #241, #242 and later PBIs, until the local staging environment of #244 exists; client approval (DOD-09) throughout; OD-01 for the interface design; CR-06 and CR-07 for the import specification and the migration; OD-12 for the product cost; the ROLE-06 register correction for the Accountant criteria |
| Blocks production or launch only | OD-27, OD-14, OD-18, CR-04 legal and policy text, CR-05 product photographs, CR-09 the full catalogue export |
| Content or client input | The #242 content inputs D-242-1 to D-242-4, page copy for IA-24 to IA-32, the Arabic endpoint slug wording; OD-08 return window; OD-13 authenticity and warranty policy; OD-09 VAT and invoicing; OD-26 image and content rights |
| Vendor or account input | The Paymob merchant account and wallet approval; the carrier account, API key and rate card (CR-03); the Bosta status code legend; OD-20 the COD remittance cycle; the Google, Meta and TikTok accounts |
| ERP input | PRE-09 and the ERP technical meeting; CR-18 SKUs matching the ERP; the 19 P1-E rows and MIG-14 |
| Configurable working default | OD-03, OD-04, OD-05, OD-15, OD-19, OD-21 |

**8. The board follows.** `Blocked` now means only that development cannot start: a predecessor PBI is not
delivered. #243, #244, #245, #246, #248, #249, #250 and #251 move to `Ready`; #247, #253, #254 and #255 stay
`Blocked` on predecessor PBIs alone. The `Client decision` field of each PBI now says which class its inputs fall
in. Approved by Mustafa as a Project change in the same instruction.

**Not decided here, and still the client's:** OD-01, OD-08, OD-09, OD-12, OD-13, OD-18, OD-20, OD-26, OD-29, and
OD-27 and OD-14 for production. **OD-29** stays out of scope: COD verification, PAY-10, is P2.

**Status:** applied. Constitution 1.1.0 (M-2 clarified, M-10 added), `AGENTS.md`, `docs/scope/open-items.json`,
the affected issue bodies and the live Project.

## 2026-10-05 - D-11: #246 scope, the pre-development closure, and the complete Stage 1 backlog

Decided by Mustafa on 5 October 2026, after reviewing the signed Feature Register against the findings of #246
and of the first ownership check. As with D-10, **every decision here is the owner's, and none is a client
confirmation.**

**1. D-246-1: #246 is the current standard stock report and nothing else.** RPT-10 is accepted on the Analytics
Stock report. The dashboard figures are owned separately by the register, as ADM-10 and ADM-11, and are not
absorbed into RPT-10; the older Reports, Stock screen has no row, and an obsolete screen being reachable does not
create scope. Both measurements are kept in `specs/004-inventory-report-one-item-once/research.md` R-9. #246
merged as `8d99435` (PR #265) and is `Verified`, not `Accepted`.

**2. Three PBIs cited rows that were not their outcome. Corrected.**

| PBI | Cited | The register words those rows as | Now owns |
|---|---|---|---|
| #244 Infrastructure | PRE-01, PRE-02, PRE-03a, PRE-03b | The technical design, the stack proposal, the sitemap and flows, the interface design | `NFR-08, NFR-09`. Epic E-NFR |
| #250 Interface design | PRE-07, PRE-08 | The store operations walkthrough, the functional specification | `PRE-03b` |
| #249 Import specification | PRE-05, PRE-06 | The integrations list, the register itself | `MIG-01, MIG-03, MIG-04, MIG-06, MIG-19` |

The seven document rows are owned by **#266**, and PRE-07 by **#267**. No row was kept on a PBI to make it look
like a pre-development PBI, and no further row was added to #244: nine candidates were read and none is provably
infrastructure (`docs/2026-10-05-stage1-ownership-audit.md` section 3.2).

**3. The register extraction mis-staged the customer journey rows. Corrected.** The journey table has two columns
headed Stage; the extractor read the first, which names the journey step, and recorded all eleven rows as
unstaged. The signed register stages ten of them S1 and JRN-11 S2. `tools/extract_register_ids.py` now reads the
last Stage column and the mirror is regenerated from the same register file, hash unchanged. **The Stage 1
delivery rows are 572, not 562.** No scope value changed.

**4. The complete Stage 1 backlog is seeded.** Mustafa authorised creating the remaining PBIs. Fifty-nine issues,
#266 to #324, were created from `docs/scope/backlog-ownership.json` and added to the Project with every field
set.

| Measure | Count |
|---|---|
| PBIs on the board | 74 |
| Second-release slices, recorded and not created | 9 |
| Delivery rows, each owned exactly once | 595 |
| Stage 1 delivery rows, each owned by a PBI that exists | 572 |
| Orphan rows | 0 |
| Rows with two owners | 0 |
| P1-E rows with an owner | 19 of 19 |

`tools/tests/test_backlog_ownership.py` asserts all of it in CI and is shown to fail on each fault it exists to
catch. `tools/gen_backlog_docs.py` regenerates the ownership map and the board snapshot from their sources.

**5. Two PBIs hold unstaged P1-E rows.** #318 and #319 own the seven rows the register stages "Per PRE-09". They
are created so that the rows have an owner, carry Stage `per PRE-09`, receive no acceptance criteria, and wait for
#243. They are not Stage 1 rows.

**6. The Accountant role: engineering proceeds, acceptance waits.** The signed register is not edited. A Scope
Clarification and Register Correction, MS-CLR-2026-037, is prepared for the client's acknowledgement and is not
acknowledged. Until it is, and until the register carries the row as an obligation, **a spec may trace ROLE-06
only with every dependent criterion `pending CX-01`** (constitution 1.2.0, M-2; `tools/scope_trace.py`). That
keeps #251 buildable and keeps the checker honest: nothing about ROLE-06 can be marked final.

**7. "Admin where appropriate", defined.** The launch policy, unless an exact signed row contradicts it,
implemented through granular capabilities so that it can be adjusted without rebuilding roles:

| Role | Holds | Does not hold |
|---|---|---|
| Owner / Super Admin | Full authorised launch financial capability; refunds; role and user management | |
| Admin | Operational financial visibility needed to manage orders; payment transaction and reference visibility; invoices; product cost where the contracted admin role needs it; refunds where the launch refund flow permits | Unrestricted owner-only governance |
| Accountant | Financial and payment visibility; invoices; product cost; reconciliation information; the financial reporting actually present at launch | Refunds by default; user and role management; plugins, themes and files; unrelated system configuration |

The exact capability matrix is written in the roles PBI, #251.

**8. Cash on delivery: no value ceiling and no fee.** Every PAY, CHK, ADM and BR row was read. None supports an
order-value eligibility, a configurable payment-method condition or a fee. PAY-09 contracts the capability and
its launch switch. So cash on delivery is the native capability, switched on or off, restricted by shipping
method or zone where that is native, and a value ceiling or a fee is a later scope decision. The example limit
and fee recorded under D-10 are **withdrawn**. The Functional Specification promises "any value limit, zone
restriction or fee" in two stories whose rows do not support it; the register governs, and the stories are
corrected at the Stage 1 review.

**9. Five further contradictions are recorded, and none is resolved.** The ownership audit found five places
where a contracted row presupposes something the register defers. They are open in
`docs/scope/open-items.json` as CX-02 to CX-06, each with a proposal that is only a proposal:

| Id | The contradiction | First PBI it touches |
|---|---|---|
| CX-02 | Two contracted rows restrict "the Marketing role" while its profile is deferred | #298 |
| CX-03 | Three contracted rows need an audit trail the register defers | #273 |
| CX-04 | An Import Run entity is contracted while import history is deferred | #273 |
| CX-05 | Two dashboard rows name queues whose workflow is deferred | #294 |
| CX-06 | Banner scheduling is contracted while section scheduling is a later phase | #311 |

A spec touching one cites it and marks the dependent criteria `pending CX-nn`. None stops a PBI from starting.

**10. PRE-07 is an overdue gate, and is recorded as one.** The store operations walkthrough reads "before
development begins", and development has begun. It has not been held, offered or scheduled, and nothing says
otherwise. The package is prepared so that holding it is a short review event:
`docs/2026-10-05-pre07-store-operations-walkthrough.md`. It needs the staging environment of #244.

**11. PRE-08 is an acceptance gate.** The Functional Specification exists, is in the pack as a review document,
and is not rebuilt. Its approval is required before Stage 2 is accepted; no clause makes a dependent
implementation impossible without it. `docs/2026-10-05-pre08-functional-specification-status.md`.

**12. The plans D-10 called for are written.** `docs/2026-10-05-structural-design-plan.md` for #250,
`docs/2026-10-05-local-environments-plan.md` for #244, and `docs/2026-10-05-erp-question-pack.md` for #243. The
Cloudflare sign-in is raised only when the tunnel is ready to connect.

**13. No production PBI starts until Mustafa reviews this closure.**

**Status:** applied. Constitution 1.2.0, `AGENTS.md`, `docs/scope/`, the tools and their tests, the issue bodies
and the live Project.

## 2026-10-05 - D-12: CX-02 to CX-06 resolved, and what "pre-development complete" means

Decided by Mustafa on 5 October 2026, after reviewing D-11 and the live repository. PR #265 (#246) and PR #325
are accepted at the engineering and governance level. As with D-10 and D-11, **every decision here is an owner
engineering decision. None is a client confirmation, and none may be described as one.** The signed Feature
Register is not edited by anything below.

**1. The five contradictions D-11 recorded are resolved.** Each keeps its evidence and the audit's proposal in
`docs/scope/open-items.json` exactly as recorded, and gains a `resolution` with `client_confirmed: false`, as was
done for CX-01. None grants an engineering id: the rows the register defers stay untraceable.

| Id | Decision | What is not built |
|---|---|---|
| CX-02 | A restricted Marketing access profile exists at launch only to the extent needed to satisfy the contracted Stage 1 marketing and security rows. It is the minimal access principal that MKT-21, MKT-22, MKT-23, MKT-24, MKT-25 and MKT-26 need in order to work, on least privilege, and it performs only the marketing, content and tracking functions actually contracted for Stage 1 | It cannot install software; edit plugins, themes, files or templates outside the contracted content controls; hold owner-level or administrator-level access; reach customer personal data beyond what a contracted campaign function genuinely requires; or hold unrelated financial or system administration access. **The full deferred ROLE-05 profile has not moved into Stage 1** |
| CX-03 | Stage 1 has a narrow shared audit-event mechanism, because explicit Stage 1 rows require recorded history. The record supports at least: actor, action, entity or type, entity identifier, before value or state and after value or state where applicable, timestamp, and a request or correlation reference where technically useful. Only a Stage 1 behaviour whose own row explicitly requires an audit or history record writes to it: the relevant portions of MKT-25, ENT-17 and ADM-50, and any other Stage 1 row that says so | The deferred ROLE-10 general sensitive-operation audit system. No unrestricted "log every admin action" feature, unless another exact Stage 1 row requires it. The boundaries of ADM-132 and ROLE-10 stay as the register words them |
| CX-04 | ENT-19 is a real persisted Import Run record for the developer-operated Stage 1 import and validation process. Each relevant run records its source file or reference, the mapping used and its version, row counts, outcome, actor, timestamp, and a validation or error summary reference where applicable. The data may support several developer-operated runs during migration, and the migration report and its evidence can reference the records | The deferred MIG-18 self-service or admin import-history product: no generic history browser merely because the records exist, no reusable self-service re-upload workflow, and no customer-operated import management interface unless another contracted row requires it |
| CX-05 | ADM-12 and ADM-13 are dashboard information: counts and links. "Orders requiring action" is a count or list entry derived from the launch order and status model, linking to an appropriate standard filtered order view. "Pending returns and refunds" is a count or list entry derived only from return or refund state that actually exists in the contracted Stage 1 platform, linking to the appropriate standard or native filtered view | No dedicated return-case workflow is invented to populate ADM-13, and no return-case entity is manufactured where none is contracted at Stage 1. Not the ADM-120 custom return queue. Not the ADM-141 Operations Console order queue |
| CX-06 | SSC-09 explicitly contracts scheduling for promotional banners. Each promotional banner may carry its own start date and time, an optional end date and time, a target or page placement, and an enabled or disabled state as appropriate | Generic home-section scheduling. HOME-12 and ADM-62 remain P2 |

**How the record applies them.** This paragraph is the engineering application of M-2 and M-10 to the table
above, not a further decision. The contracted rows (MKT-21 to MKT-26, ENT-17, ENT-19, ADM-50, ADM-12, ADM-13,
SSC-09) were always traceable and stay so. A criterion whose reading rests on one of these resolutions is written
against the contracted row, cites the CX id under the spec's open contract items, and is `provisional` or
`pending CX-nn`, never `final`, until the client confirms the reading. Where a criterion depends on the ROLE-05
contradiction, the contractual distinction stays explicit until the clarification route is complete. One fact
from the register is carried with CX-03 because it limits it: the stock part of ADM-50 is P1-E, so it waits for
PRE-09 (M-3). The shared audit-event record is the ENT-17 entity, owned by #273; the price history of ADM-50
(#276) and MKT-25 (#298) write to it.

**2. ROLE-06: the clarification stays separate, and the proposed classification is only proposed.**
MS-CLR-2026-037 remains its own client clarification. The signed register is not modified until the clarification
is acknowledged through the document route, and engineering continues under D-10. One correction to its drafting:
"P1-L, S1" is the **proposed** corrected classification of ROLE-06 and becomes effective only after the required
acknowledgement and signature. It is not to be presented as already contractually effective. The substance is
unchanged: the Accountant access profile exists at launch, on least privilege, for the Stage 1 financial
functions only; advanced profitability, lifetime-value and other reporting stays later scope; general system
administration is excluded; refund capability stays granular and is not granted merely by assigning the
Accountant profile.

**3. PRE-01 to PRE-08: everything that can be produced internally is completed, and nothing signed is
rewritten.** Where a signed or review document already exists it is reused and referenced. Where something is
missing, a new versioned companion artefact is created rather than altering contractual history.

| Row | Instruction |
|---|---|
| PRE-01 | The issued Technical Design is the artefact. Its status is recorded accurately |
| PRE-02 | The issued stack proposal and Technical Design are the evidence. No commercial figure is exposed in the public repository |
| PRE-03a | Partial until now. Completed as an actual sitemap and principal user flows, grounded in the Feature Register, the Functional Specification, the implemented information architecture and Stage 1 scope, with the English and Arabic URL and flow considerations, and with no new functionality |
| PRE-04 | The existing milestones and project plan are referenced. Only a genuine evidence gap is filled |
| PRE-05 | Completed as a concise authoritative inventory of integrations, accounts and inputs, with purpose, Stage 1 owner, the account or input required, credentials needed later, sandbox or mock availability, cost status without confidential figures, and whether each blocks development or launch |
| PRE-06 | The Feature Register and the risk and change records already issued |
| PRE-08 | The Functional Specification is not rebuilt. Existence and approval are kept apart. **If the date it was sent cannot be proven, the 10 Working Day deemed-approval rule is not applied**, and the record reads "approval pending / sent date not evidenced". No submission date is guessed |

#266 is to become technically complete for every artefact that can be delivered internally, with client
approval separately outstanding where the wording requires it.

**4. PRE-07 is overdue in literal timing, and that is neither hidden nor pretended away.** It does not stop
unrelated engineering. It is treated as: technically prepared now; session and confirmation pending; an
acceptance event once #244 provides the staging and demonstration environment; held before implementation of
the G10 operational rows wherever that is still possible. Once staging is available, the exact runbook is
prepared: the demonstration URL, synthetic credentials, the tasks the client performs, the G10 checklist, the gap
and change-control record, and the acknowledgement and sign-off section. **PRE-07 is not marked complete until the
session actually occurs.**

**5. #244 is the highest-priority internal pre-development execution**, completed as far as possible before
another normal production feature. Development is the existing local runtime. Staging and demonstration is a
separate runtime and configuration with a separate database, synthetic and test data only, no production
personal data, sandbox or fake payment, ERP and shipping, test or sink email delivery, a visible environment
marker, reproducible setup, reset and reseed, a backup and an **actual restore test**, browser-test capability,
the B6 concurrency and load-test capability, and an HTTPS external demonstration through a Cloudflare Tunnel.
Production stays pending OD-27 and OD-14. Everything for the tunnel is prepared before the account
authentication step, and that one-time sign-in is reported as the single remaining action without holding up the
rest of #244. Once staging runs: #241 AC-9, and the DOD-04 staging verification of #242 and #246, are executed
and recorded honestly, with no claim of client acceptance.

**6. The ERP pack is made externally sendable, and its reading of the SKU is corrected.** The signed register
already establishes the store-side matching baseline: every sellable product and variant carries a SKU matching
the ERP exactly (CR-18), and variant stock is read from the ERP by variant SKU (ADM-34). The pack therefore does
not ask the ERP team an open question equivalent to "what should the product matching key be". It asks them to
confirm the technical behaviour around that baseline: the endpoint or query that resolves a SKU; whether an
immutable internal item id also exists, and whether it should be persisted in addition to the SKU for resilience;
how simple products and variants are represented; uniqueness; case and whitespace normalisation; what happens
when a SKU changes; how a renamed or replaced SKU is reconciled; whether old aliases are retained; whether stock
exists per variant or only per parent; and what happens when a SKU is unknown, inactive or duplicated. An ERP
internal id may supplement the mapping if PRE-09 decides that is safer. It never contradicts the contract
requirement that store SKUs match the ERP. The pack gains a cover note, a concise reply sheet, a technical
appendix and a list of material to provide, with internal repository terminology removed from the external
version. PRE-09 stays pending the ERP team's answers and the client's approval.

**7. Cash on delivery: the D-11 correction stands.** There is no custom value ceiling and no fee in current
scope, and neither is built. Cash on delivery is whatever the exact PAY and CHK rows contract: the capability,
its switch, and restriction by supported shipping method or zone where that is native or configurable. A future
ceiling or fee goes through Change Control unless another exact signed row is found.

**8. PRE-03b and design: the distinction is kept.** Structural design proceeds now: flows, neutral wireframes,
responsive structure, component architecture, states, both reading directions and neutral tokens. Final visual
approval waits for OD-01. Structural wireframes are never called "approved interface design", and no final
branded storefront implementation starts as though PRE-03b were approved. #250 will: complete the structural
design; apply the final brand identity when supplied; produce the working HTML and CSS screens; go through the
required approval rounds; and only then satisfy PRE-03b.

**9. "Pre-development complete" is two statuses from now on, never one.**

| Status | Complete when | May stay pending for |
|---|---|---|
| **A. Engineering pre-development readiness** | Stage 1 backlog ownership is complete; the owner contradictions are resolved; every internally producible PRE artefact is complete; the local development and staging path is ready or operational; the ERP pack is ready or sent; the structural design path is ready; external inputs are classified; and no known owner, client, vendor or ERP decision blocks starting the next executable PBIs | Nothing: it is complete or it is not |
| **B. Contractual pre-development acceptance** | Each acceptance condition is really met | The PRE-07 walkthrough and confirmation; PRE-03b final design approval; PRE-08 written or deemed approval; PRE-09 ERP specification approval; the ROLE-06 clarification acknowledgement; and the other explicit client acceptance gates |

Status B is not described as a development blocker unless a specific dependent PBI genuinely cannot proceed. The
objective is uninterrupted engineering, not falsified acceptance. "Contractual pre-development is complete" is
not said unless PRE-07, PRE-03b, PRE-08 and PRE-09 really satisfy their contract conditions.

**10. The queue.** No further normal production feature starts inside this closure. The order: record D-12 and
resolve CX-02 to CX-06; finish the internally producible documents of #266; execute the local staging and
demonstration infrastructure of #244; prepare #267 to run as soon as staging is reachable; make the ERP pack of
#243 send-ready; make the structural-design package of #250 ready; re-run the ownership, blocker and readiness
audit; then report the first continuous production queue. #243 waiting for ERP replies does not occupy the main
development path: it stays in progress, awaiting ERP input, while unrelated PBIs continue.

**Status:** items 1 and 9 applied here: `docs/scope/open-items.json`, `docs/scope/backlog-ownership.json`, the
contradiction consistency tests in `tools/tests/test_scope_trace.py`, `AGENTS.md` and the affected issue bodies.
The constitution is unchanged: M-2 already says how a contradiction is closed, and no principle is added or
redefined. Items 2 to 8 are applied by the pull requests that follow this one.

**Applied, 5 October 2026.** Items 1 and 9: PR #326, squash `5f161d9`. Item 5: PR #327, squash `b5a7bd3`, the
staging and demonstration environment, with a restore performed and compared; no tunnel was opened. Items 2, 3,
4, 6 and 8, and the readiness audit of item 10: the pull request that carries this paragraph. Item 2 also revised
MS-CLR-2026-037 to version 1.1 through the document route, outside this repository; it is not sent. Item 7
needed no change. What the first staging checks found in #241, #242 and #246 is recorded in
`docs/2026-10-05-staging-verification.md` and was not corrected under this decision.

## 2026-10-05 - D-13: verification disproved on staging is reopened, repaired and re-run before the queue starts

Decided by Mustafa on 5 October 2026, after the engineering-readiness closure (D-12) was accepted and before #249
could start. **These are owner engineering decisions. None is a client confirmation, and nothing here is
contractual acceptance.**

**1. An issue does not stay Verified after staging has directly disproved one of its criteria.** #246 and #242
moved from Verified to In progress. The earlier local evidence is kept as historical evidence and is not
rewritten; the staging finding is recorded as the reason verification was reopened. An issue returns to Verified
only after its repair is merged, staging is rebuilt from the new `main`, and the real staging path passes.

**2. A repair starts with a regression that reproduces the real failure.** It goes through the request actually
made in use, signed in where the screen is signed in, in each language context, at the address the browser uses,
and it must fail on `main` before the fix. The cause is identified, not patched around. For #246: corrected at
the shared query layer, no deduplication in PHP after paging, the report's own summary included, and no dashboard
scope (ADM-10, ADM-11), no legacy report and no stock storage or synchronisation touched. For #242: corrected at
the cause, with no SEO plugin and no second URL system.

**3. The test baseline does not leave the commerce "coming soon" page on.** The test, development and staging
baselines serve the real store, and any storefront scenario fails clearly when it is served that page, a
maintenance page or another shell. Status 200 is not evidence that a page rendered. The production launch-mode
policy is not changed by this.

**4. The staging tunnel is a named, fixed Cloudflare Tunnel, not a temporary one.** A stable address for the
walkthrough, for documents and for acceptance checks. `cloudflared tunnel login` is the one manual account
action. The tunnel routes to staging only, keeps staging's sign-in and its instruction to search engines not to
index, and exposes neither the development runtime nor any database or admin service.

**5. The browser matrix counts real browsers only.** Playwright's bundled Firefox build is not the contractual
"current Firefox" row: the current stable release is. A WebKit build is not Safari and device emulation is not a
phone. A reputable device cloud may satisfy a device row if it really runs the named browser on the named system
and the evidence records that. The remaining device rows are acceptance verification and do not block
development.

**6. Two staging findings are attached to their owners and not corrected now.** The 8 pixel empty-cart overflow
is evidence and a dependency for the cart PBI, #306, and is not fixed under #241, #242 or #246. The oversale of
the last units under simultaneous orders (B6) belongs to checkout and stock validation, #255, with BR-003 (#290)
and ERP-05 (#301), and is not fixed under infrastructure. Its architectural consequence is recorded: the final
checkout must not assume the platform's native local validation and decrement are sufficient for the last
units, and the ERP invariant stands, that a final sale fails closed unless authoritative stock can be validated
under the design PRE-09 fixes. No ERP behaviour is built ahead of PRE-09.

**7. The store operations walkthrough (PRE-07) is not held until** the fixed staging address exists, both
repairs are deployed on staging, and staging is reset and reseeded cleanly. The phone-format finding on ADM-157
is listed as "Stage 1 functionality still to be completed" while its owning PBI, #278, is undelivered, and no
known-broken behaviour is demonstrated as complete. PRE-07 is accepted only by the actual walkthrough and the
client's confirmation.

**8. The external documents are prepared for issue and not sent.** The ERP pack is ready to issue once the
recipient and dates are filled, and unrelated development does not wait for its answers. The Accountant
clarification MS-CLR-2026-037 version 1.1 is ready for acknowledgement, and the signed register is not updated
before it is acknowledged. The PRE-03a and PRE-05 companions are issued as client documents through the document
route, and the historical signed documents are not rewritten. PRE-08 stays "approval pending / sent date not
evidenced", and deemed approval is not invoked without an evidenced submission date. Nothing is sent by the
agent.

**9. #249 does not start until Mustafa has reviewed the repair report.**

**Applied, 5 October 2026.** Item 1: both issues moved, commented, repaired and returned to Verified on the
staging result. Item 2: PR #329, squash `f44caa0`, for #246, and PR #331, squash `25c391e`, for #242, which also
corrected a second defect the repair uncovered, a collection archive that answered 200 with nothing on it. Item
3: PR #330, squash `c0a523f`; four scenarios had been reading the placeholder on fourteen fetches. Item 5: the
Firefox row was run on the installed release Firefox 157. Item 6: comments on #306, #255, #290 and #301. Items 7
and 8: the walkthrough record, and the client documents MS-CMP-2026-038 and MS-CMP-2026-039 rendered through the
document route outside this repository. Item 4 waits for the sign-in. The staging regression is
`docs/2026-10-05-staging-regression-after-repairs.md`. One thing found on the way and corrected: staging's web
server was writing its database password into its own local PHP error log, through a debugging extension; the
old credential was searched for and is not present in the repository, its history or any retained evidence.

## 2026-10-06 - D-14: design first, the design source of truth, and the CoreX model kept

Decided by Mustafa on 6 October 2026, on the read-only assessment of the repository made that day. **These are
owner decisions on delivery order and repository structure. None is a client confirmation, and none changes the
contract.**

**1. Functional PBI implementation is frozen while the structural UX package is prepared.** #249 does not start,
no `006-` spec is created, and Spec Kit is not run for a functional PBI. The approved sequence is:

1. the signed scope and the PBIs;
2. the complete inventory of UX surfaces, flows and states;
3. the low-fidelity wireframe pass for the first-release (S1) surfaces;
4. the structural component and interaction system, established and stable;
5. a second low-fidelity pass, for the contracted second-release (S2) surfaces;
6. the brand identity, received from the client and applied;
7. the high-fidelity design for all contracted storefront surfaces, S1 and S2;
8. the contracted working HTML and CSS design;
9. PRE-03b approved by the client;
10. only then, storefront implementation.

Steps 5 and 7 are design sequencing. They do not move any S2 row into Stage 1 implementation (item 13, DQ-04).

**2. What this does not change.** Delivery order only. The contracted scope, PRE-03b, the Feature Register and
every acceptance obligation are as they were. A low-fidelity wireframe is not a client deliverable: PRE-03b says
no separate wireframe stage is produced, and the approved artefact is still the working screens.

**3. Low-fidelity structural wireframes are prepared as design artefacts first.** They are not built in
`mizzey-theme/`, and nothing is implemented in the theme until the design reaches the contracted working HTML and
CSS stage. This replaces section 3 of `docs/2026-10-05-structural-design-plan.md`, which had them built in the
theme, and the matching sentence in #250. **No wireframe is drawn until the owner approves the start of the
wireframe pass.**

**4. The CoreX architecture stays as it is.** Mizzey remains its own repository. CoreX remains a separate
framework repository. Mizzey uses a pinned, disposable CoreX checkout through `corex.lock` and
`tools/corex-sync.mjs`, neither of which is retired. Mizzey is not migrated into CoreX's merged `sites/mizzey/`
layout. **CoreX v0.43.0 is recorded as the next framework upgrade**, to be evaluated and made in a separate
infrastructure PR before application and storefront implementation resumes. The pin stays at v0.42.0 until then.

**5. The existing technical foundation is kept, and none of it is approved UI or UX.** The assessment found no
premature production code to remove.

| Class | What | Treatment |
|---|---|---|
| A. Technical foundation | The site plugin's classes (language loading, cost translation sync and its WPML declaration, brands, collections, the three search-engine outputs, the stock report correction), the theme header files, the integration suite and its baseline, the staging tool and seed, specs 001 to 005, `docs/scope/` and the governance tooling | Kept as the baseline |
| B. Validated spike or reference, not the final baseline | The theme's two stub templates and two parts, the collection archive template fallback, the unregistered service provider and its empty directories, the fact-finding scenarios t17 to t20, and the four information-architecture choices recorded as OP-14, OP-18, OP-19 and OP-20 | Kept. Each may be replaced or challenged by the design, the four choices through a requirement PR to spec 003 |
| C. Premature implementation | None in code | Nothing removed |

**6. `design/` is the single UX and design source of truth**, a new top-level directory, approved in
`PATH_POLICY` as the path class `design` for `requirement`, `internal:governance` and `internal:documentation`
work, markdown and JSON only. Its authority order is: the signed Services Agreement and governing engagement
documents; the signed Feature Register; the Functional Specification and the client's requirements document; the
acceptance and UAT requirements; Option B PBI ownership and the exact register ids; approved decisions and open
items; the verified sitemap, flows and URL map; existing technical evidence where it constrains design; and
historical Option C material last, as reference only and never as scope.

**7. The signed documents are not copied into the public repository.** They stay in `final docs/`.
`design/sources.json` references each by document id, name, version, local path, hash and role. Whoever designs
is given the repository and the original documents. The derived inventory is in Git; the confidential sources are
not.

**8. Every design surface carries a scope type**: `contracted`, backed by exact delivery rows;
`native_required`, a standard platform experience no row contracts as a custom feature; `internal_operational`,
engineering or launch support; `provider_hosted`, a third party's interface that is not redesigned. A surface
that is not contracted cites no register row, says why it exists and is never presented as contracted scope.
Rulings: the 404 page is `native_required`; Coming Soon is `internal_operational` and is not a client
deliverable; for the hosted payment step, our handoff, loading, failure, return and success are designed and the
provider's interface is not.

**9. The standard administration is not redesigned.** Only the additions this engagement makes are inventoried,
each naming the standard screen it extends. The administration stays English only (ADM-159).

**10. Option C material is historical reference only, and is not moved now.** `scripts/stories.json` is not
design authority, and `discovery/tasks/WIREFRAME.md` and `JOURNEY.md` must not drive design. `discovery/`,
`scripts/` and the large historical documents stay where they are. Moving them, for example to
`history/option-c/`, is a separate housekeeping task for after the design source of truth is stable.

**11. Accepting a row and building its screen are two facts, and both are recorded.** The one-row,
one-accepting-PBI model does not change, and no row moves owner to make the design model convenient. A surface
record carries `owner_pbi`, the PBI that accepts its register rows, and `build_pbi`, the PBI that implements the
visible surface. They are usually the same. Where they differ the surface says why, and the coverage report lists
it. The order confirmation is accepted through IA-10 by #242 and built with the checkout, #255. The brand page is
built by #303, while #277 and #311 own the admin and editing rows that shape it. **No PBI is invented to fill the
field**: the 404 page, the maintenance message, Coming Soon, the store notices and the sign-in-required state
have no build PBI until there is a real implementation owner, and each records where it comes from.

**12. UX is not locked early.** A wireframe must not turn a choice the contract leaves open into a permanent
product decision. The inventory keeps five kinds of statement apart: a contractual requirement, a technical or
platform constraint, a locked owner decision, a provisional UX pattern and an open design choice. A requirement
fixes an outcome and rarely a pattern. Where more than one normal pattern can meet it and neither the contract
nor the platform fixes one, the choice is recorded in `design/inventory/interaction-options.json` as `open`,
`provisional` or `locked`. **A provisional pattern is not a requirement and not an owner-confirmed final product
decision**: it is where the first wireframes start, and it may change in UX review without a scope change,
provided the pattern chosen still satisfies the signed requirement and the technical constraints.

**13. Of the seven design questions the inventory raised, three are provisional baselines and four are locked
owner decisions.** None is a client confirmation and none adds scope.

| Id | Question | Status | Position |
|---|---|---|---|
| DQ-01 | Numerals in Arabic | Provisional | Working baseline: Western digits 0 to 9. The Arabic design may later choose a different locale-appropriate numeral treatment if justified in the design and localisation review and compatible with the requirements |
| DQ-02 | Product-list continuation | Provisional | Working baseline: numbered pagination. Load More and controlled continuous or infinite loading are candidates. Selected in UX review on usability, mobile behaviour, accessibility, SEO, performance, catalogue size, native platform behaviour and technical cost |
| DQ-03 | Checkout structure | Provisional | Working baseline: one page with clear sections and the review before Place Order. Progressive or accordion sections, and a stepped checkout that stays compatible with the contracted behaviour and the commerce implementation, are candidates |
| DQ-04 | Second-release surfaces in the design sequence | Locked | S2 surfaces are excluded from the initial S1 low-fidelity wireframe pass and stay in the master inventory. Their attachment points are preserved during S1. They receive their own low-fidelity structural pass before PRE-03b is approved, and are included in the high-fidelity design and in the final contracted interface-design package, because the signed documents measure that design by every contracted storefront screen. They are contracted surfaces and are not left undesigned. Sequencing only: no S2 row moves into Stage 1 implementation |
| DQ-05 | The cash-collected state | Locked | Cash collected and remitted is a staff and accounting state. The customer sees the normal delivered or completed state |
| DQ-06 | Review eligibility | Locked | The Stage 1 design assumes a signed-in customer may submit a review. No verified purchase is required and no verified-purchase badge is shown, because that requirement is not contracted |
| DQ-07 | The consent banner | Locked | The structural design covers Accept, Decline and Preferences. The exact visual and layout implementation stays constrained by the consent tool selected in #288 |

Nine further interaction choices are recorded as open, with no baseline: where filters sit on desktop and tablet,
how the mini-cart is presented, whether the buy actions stay in reach on the product page, gallery navigation and
zoom, how the category navigation opens, how the mobile menu shows levels, the search interaction, the product
information layout, and whether the home hero is one banner or a slider. The mobile filter drawer is not among
them: PLP-22 names it.

**Not every choice is equally open, and the record says which.** Each constraint on an interaction option is
typed: a `contract_pattern` is a part of the pattern the signed wording fixes, a `contract_condition` is a
contracted requirement every candidate must meet, and `platform` is what the platform limits. **A contract
pattern is not a design alternative**: every candidate keeps it, and changing it needs a requirement decision,
not a design review. Eight are recorded, among them the order and the review step of the checkout (JRN-07,
CHK-05), the mobile filter drawer (PLP-22), the mini-cart in the header (CART-12) and the description tab:
PDP-12 reads "Full description tab", so the description stays a tab on every viewport: IX-08 explores how the
other information is arranged around that tab, and does not offer a product page, or a mobile layout, in which
the description is no longer a tab. The home hero (IX-09) is genuinely open, because HOME-01 names a
banner or a slider and fixes neither.

**14. The experience target is recorded, and it is not the brand identity.** `design/direction.md`: a
contemporary, polished, modern ecommerce product, clean without being empty, simple without being generic,
product-led, with tasteful motion and feedback, and not an old store-template appearance, a wireframe-looking
production interface or an animation showcase. It chooses no colour, typeface, logo treatment or imagery.
Low-fidelity wireframes stay neutral. **No implementation library is chosen**: design determines the component
system first, and libraries are selected later against WordPress, CoreX and WooCommerce compatibility,
accessibility, performance, right to left, maintainability and what the platform already solves. Mizzey must not
look like a default library theme.

**15. The designer proposes, and presentation is not scope.** Whoever designs works as a professional product, UI
and UX designer: proposes patterns, recommends one, shows alternatives where the choice changes the experience,
and adds no uncontracted functionality. The owner chooses between meaningful alternatives and does not specify
pixels. A control that creates a new customer capability or business behaviour needs scope authority. A treatment
that only presents an authorised capability, such as feedback states, a drawer's animation, a skeleton for an
existing load, layout, hierarchy and responsive behaviour, is a design decision and needs no register row.
`design_freedom` governs how a requirement is expressed, never what functionality exists.

**16. Five PBIs that build a customer-facing surface in the first release are design-dependent.** #248 (the order
status labels the customer sees), #283 (the payment handoff and failure experience), #285 (the customer
transactional emails), #288 (the consent banner) and #301 (the message when stock cannot be validated) are marked
`needs design` in `docs/scope/backlog-ownership.json`. Their customer-visible experience is not implemented
visually before its design direction is established. No row, owner, dependency edge or status changes with this.
The live Project's Design dependency field was set to match for these five on 6 October 2026, on the owner's
approval, and nothing else on the board changed; its snapshot document was regenerated from the live Project
after #336 merged.
The three second-release slices that build customer-facing surfaces, E-FND-2b, E-SF-3b and E-SF-9b, are marked
`needs design` as well, because DQ-04 puts their surfaces in the design before PRE-03b is approved; their stage,
scope, ownership and second-release timing are unchanged, and they have no issue or board item.
The eighteen PBIs that build only additions to the standard administration stay `none`. #277 stays
`needs design`: it builds an admin surface, and its rows shape the catalogue pages customers see.

**Applied, 6 October 2026.** PR #336 was reviewed and approved by the owner and squash-merged as `124c064`
(`124c0641cc8a33129bb0d311fe748d9c9455b267`). The path policy for `design/` was prepared separately and merged first as PR #337 (`3937786`), because
a PR may not authorise its own new top-level directory. #336 was then brought up to date with `main` by a merge:
the push guard refuses a non-fast-forward push, it was not bypassed, and the owner accepted the merge-based
history. Merged: `design/` with the authority order, `sources.json`, `direction.md` and the inventory (154
surfaces, 22 flows, 72 components, 34 open design inputs, the four locked decisions and twelve interaction
options, three of them provisional and nine open); `tools/design_inventory.py`, which checks the inventory
against the register mirror and PBI ownership and writes `design/coverage.md` (of the 595 delivery rows, 409 are
carried by a surface, 186 are marked as having no surface with a reason, and none is unaccounted for); the eight
`design_dependency` values of item 16; and the amended `AGENTS.md`, structural design plan, `README.md`, the two
Option C task templates and `scripts/README.md`. It created no wireframe, brief or token, touched no theme or
plugin file, left the CoreX pin unchanged, and moved no register row between PBIs. The board snapshot in
`docs/2026-10-04-github-project-proposal.md` was regenerated from the live Project on 6 October 2026 and shows
the five Design dependency values. **Applied means the decision and its records are on `main`.** No step of the
sequence after the inventory has started: no wireframe exists, and PRE-03b is not approved and not presented.

## 2026-10-06 - D-15: the wireframe format and the wireframe production workflow

Decided by Mustafa on 6 October 2026, opening the wireframe-production preparation that follows D-14. **Owner
decisions on how the low-fidelity design is produced and reviewed. None is a client confirmation, none changes the
contract, and none draws a wireframe.**

**1. The low-fidelity wireframe is a standalone static HTML and CSS file**, under `design/wireframes/`, reviewed
in a real browser. These files are design prototypes only. They are not production frontend code, WordPress
templates, theme code, WooCommerce overrides, the contracted working HTML and CSS of PRE-03b, or reusable
application components. HTML and CSS only: no JavaScript, no PHP, no WordPress or WooCommerce integration, no
framework or library (no Tailwind, Bootstrap, shadcn, GSAP, Swiper or other), no production asset, no brand
colour, no final typography, no logo, no final imagery. Greys only, with realistic content lengths and a
realistic ecommerce structure. `design/wireframes/_shared/wireframe.css` is a small neutral structural system
and is not the design system.

**2. The path policy accepts HTML and CSS under `design/wireframes/` only**, as approval of a design-artefact
format and not as permission to place application code under `design/`. Script and every other file type stay
refused anywhere under `design/`. The policy merges on its own before any file that needs it, as it did for
`design/` itself, and no repository guard is bypassed. `tools/design_wireframes.py` checks what a path policy
cannot: that no wireframe carries script, a server tag, an outside resource, a library, a colour or a web font.

**3. Briefs are generated, never written.** `tools/design_briefs.py` produces one brief per surface from the
inventory, the direction and the manifest. The inventory stays the source, and no requirement is typed into the
generator. A committed brief carries ids and structure, not the wording of the signed register; working copies
with the wording are written outside the repository only.

**4. The first exercise is a calibration set, in three structural directions.** Eight frames on existing surface
ids: the desktop frame, the mobile header and navigation, the home page, the category listing, the product page,
the mini-cart and cart, the checkout, and one mobile shopping composition. Three directions, with descriptive
labels only: A, Clean Premium Commerce; B, Editorial Modern Retail; C, Dynamic Contemporary Ecommerce. They are
approaches to hierarchy, density, composition and interaction, **not three brand identities**. All three satisfy
the same scope and keep every pattern the contract fixes. They differ in presentation and in interaction choices
that are genuinely open, and none adds a feature. The project is committed to no composition until the owner
selects. Arabic, right to left, is drawn for five of the eight frames (`cal-01`, `cal-02`, `cal-05`, `cal-07`,
`cal-08`), the most direction-sensitive structures, because the calibration chooses a structural direction and
does not complete the production wireframes. Every applicable customer-facing surface is still drawn in English
and in Arabic in its production batch.

**5. The owner reviews direction, not detail.** Not an exact radius, pixel spacing, an animation curve or the
internals of a component, but the overall direction, hierarchy and density, whether it feels like modern
ecommerce and polished, the meaningful alternatives, and whether the shopping experience feels right. The
calibration result is A, B, C, or one direction with named elements from another. **Selecting a structural
direction is not approval of the brand identity and not approval of the interface design.**

**6. Motion is annotated at low fidelity, not implemented.** A motion note states the trigger, the intended
effect, whether it is essential or decorative, and the behaviour under reduced motion. Final motion is specified
after the high-fidelity design.

**7. After the calibration, the work runs in review batches.** Lock the selected direction; resolve the
interaction options that review decided; generate the remaining first-release briefs; wireframe the first-release
surfaces in batches, reviewing and closing each; stabilise the structural component and interaction system;
brief and wireframe the second-release surfaces; review the complete structural UX; receive and apply the brand
identity; produce the high-fidelity UI and UX; specify motion and detailed interaction; produce the contracted
working HTML and CSS design; obtain PRE-03b approval; and only then resume storefront implementation. This
refines the order of D-14 item 1 and replaces nothing in it. The ten batches follow the shopping experience and
not one PBI at a time, every surface stays traceable by its canonical id, the additions to the standard
administration are annotated and not redesigned, and the second-release surfaces are their own later batch
(DQ-04).

**8. Production is tracked in `design/wireframes/manifest.json`, and it tracks nothing else.** Per surface: its
batch, its brief, its artefacts, English and Arabic, mobile and desktop, the states covered, the interaction
decisions pending, and the review status. It restates no requirement.

**9. Two roles, kept apart.** Claude Code maintains the repository workflow: the canonical inventories, the
generators and the checkers, the briefs, the validation of wireframe artefacts, and the manifest and status
records after approved design work. It reports scope conflicts. It does not choose the visual or UX direction,
does not create the calibration layouts, and does not silently resolve a design alternative. Claude Design is
the UI and UX design executor: it reads the repository, the working briefs, the signed source wording supplied
outside Git and `design/direction.md`, creates the calibration wireframes, proposes the three directions,
recommends UX alternatives and produces the structural design artefacts. Claude Design does not edit the Feature
Register, the SRS or a contract document, does not edit canonical scope ownership, does not change
`surfaces.json` to make its design easier, does not change a contractual constraint, does not invent a customer
or business capability, and does not resolve a scope conflict itself. A missing requirement, an apparent
contradiction, a design need that looks like new capability, or a constraint that makes a professional solution
impossible is reported back, not designed around. **Claude Design changes only the approved design artefacts
under `design/wireframes/`**: not `design/inventory/`, `design/briefs/`, `docs/scope/`, `DECISIONS.md`,
`PROGRESS.md`, a PBI or application code, unless the owner later explicitly authorises another path. It creates
the calibration files at the paths the manifest already declares, and Claude Code updates the manifest after
the design review. When design begins, Claude Design is given the repository, the working briefs with the
signed wording, generated outside the repository, and the original signed documents from `final docs/` as
read-only reference. The signed documents are never committed.

**Status: applied, 6 October 2026.** The wireframe-production workflow is on `main`: PR #340, merged as
`a059e400eb927660b309e2e5e331061dc9039fc8`, after the path policy (PR #339, `e4587fa`). The owner keeps this as
its own decision, separate from D-14: D-14 sets the design-first sequence and the UX source of truth, and D-15
sets how the wireframes are produced. The shared stylesheet, `design/wireframes/_shared/wireframe.css`, arrives
in the pull request after #340. It is supporting preparation for execution, and this decision does not depend
on it. **No wireframe is drawn, and the calibration set has not started**: it begins on the owner's instruction
to Claude Design.

## 2026-10-11 - D-16: staging on the developer's own server, at a fixed address, built from a tagged release

**Status: applied on `main`, 11 October 2026.** PR #344 was approved by the owner and squash-merged as `d45aca9`
(`d45aca9310f3bc758b8fc94244f79192e92de026`), with item 5 put to him as an open question and ruled by him the
same day. The tooling it describes followed in order, each approved by him: the release packer (#345,
`14a8188`), the release workflow (#346, `1b21d25`) and the staging tool on the server (#347, `de5d4d8`). **What
is applied is the decision and the tooling. At the merge nothing had been carried out. Since then the first
tag, `v0.1.0`, was pushed on the owner's instruction on 11 October 2026, and the release workflow built and
published it on its first run. Nothing is deployed, and nothing has run on the server or on MariaDB 11.4.**
`stack.lock.json` is unchanged, as item 4 requires.

Proposed on Mustafa's instruction of 11 October 2026. **Owner engineering decisions. None is a client
confirmation, none is contractual acceptance, and none decides production hosting (OD-27, OD-14).**

**1. The reviewed staging and demonstration copy is hosted on a server the developer owns and operates, at one
fixed address, `https://staging.mizzey.com`.** It is still not production, it still holds invented data only,
and every rule of D-10 and D-12 about staging stands. The server opens no inbound port: a request arrives through
a Cloudflare Tunnel the server opens outwards, then the server's own web server, a PHP container, and a database
only that container's account can reach. The server's configuration is kept in the developer's private
repository and is not copied here.

**2. The address is closed by Cloudflare Access, with a one-time code sent to a named email address.** This
replaces, on the server, the web server sign-in the local copy asks of a request that arrived through a tunnel.
The public host name is not routed before the Access policy exists. Every response carries the instruction to
search engines not to index, set by the server's web server and not by WordPress, for the reason D-13 and the
staging plugin already record: the sitemap and `robots.txt` have to stay inspectable (#242).

**3. This supersedes D-13 item 4 in one respect.** The fixed address stands. The tunnel is the server's own, and
no tunnel is opened from the Windows machine: `cloudflared tunnel login` there is no longer an owed owner
action.

**4. The server's database engine is MariaDB 11.4, and that is a second engine, not a replacement.** Every
discovery probe and every integration scenario ran on MySQL 8.3.0, which stays the engine of the development
runtime and of the automated suite. `stack.lock.json` records MariaDB 11.4 as a second engine only after the
staging reset, the seed, the restore test and the scripted staging passes have run on it, with the observed PHP
patch version of the server beside it. Until then the lock is unchanged, and a result on one engine is never
reported as evidence for the other (constitution M-8). A difference between the two engines is a finding to
report, not something to code around silently. The production engine is still set with hosting (OD-27). The
server also offers an object cache service; the stack has no object cache component, and adding one is a stack
change this decision does not make.

**5. Staging stays up between reviews, behind Access.** `docs/staging-environment.md` says today "Staging is
not meant to be reachable when nobody is reviewing", written for a tunnel opened from the developer's machine
behind a shared password. Two options were put to the owner:

| | Stays up, behind Access | Up for reviews only |
|---|---|---|
| How | The Access policy lists named addresses only, with a session that expires | The Access policy, or the tunnel route, is closed between reviews and opened for each one |
| For | The fixed address can be written into the walkthrough and acceptance documents once; the device rows of the browser matrix and the client's own checks happen at times the developer does not choose | The smallest exposure: nothing answers at all outside a review |
| Against | A running copy of unreleased work answers a sign-in page at all times | Every review needs the developer to open it first, and a document that cites the address is wrong most of the time |

**Ruled by the owner on 11 October 2026: the recommended option on each open question, which here is the
first.** Staging stays up, behind Access, on three conditions: the policy names individual addresses and has no
"everyone" or domain-wide rule, the session lasts no longer than a day, and the list is read again before each
client review. The sentence in `docs/staging-environment.md` goes on describing the local copy, where it still
holds. An owner engineering decision: not a client confirmation and not a scope change.

**6. Staging on the server runs a tagged release, built by CI and pulled by the server.** A tag `vX.Y.Z` on a
commit of `main` builds the flat WordPress tree with `tools/corex-sync.mjs` and `tools/build-dist.mjs`, adds the
plugins published on wordpress.org at the versions `stack.lock.json` records, and publishes one archive and its
checksum as a release of this repository. The server downloads it; nothing is pushed to the server, and no
self-hosted runner is attached to this public repository. **Nothing paid is ever placed in this repository, its
releases or its workflow artifacts.** While the repository is public the release therefore does not contain the
translation plugin family: its manifest lists those five plugins with the versions `stack.lock.json` records,
and the server adds them at deploy time from a folder of its own and checks them against that list. Moving them
into the release is a later pull request, made only after the owner has made the repository private. A tag is
an engineering build number. It is not the contract's first or second release, and it claims no acceptance.

**7. CoreX stays pinned at v0.42.0 for this.** The third-party plugins are added by Mizzey tooling after the
CoreX builder has run, because that builder packages CoreX and the client source only. Nothing in CoreX is
changed.

**8. The copy on the Windows machine stays**, as the developer's own check before a tag. Once the server copy
has been reset, seeded and restore-tested and that run is recorded, the server copy is the one reviews and the
DOD-04 check of a feature are run on. Until then they stay on the local copy. The criteria of
`specs/005-local-staging-environment` were verified on the local copy: their verification on the server is a
separate record, made when it has been run, and is not implied by this decision.

**9. The translation plugin on the server is the same unregistered test copy development and local staging
use**, as `docs/staging-environment.md` already says of them. The client holds the production licence. The copy
reaches the server by the owner's own hand, into a folder on the server, and through nothing this repository
publishes.

**Owner actions this needs, none of which the agent performs without instruction:** placing the translation
plugin family in the server's folder; the Cloudflare Access policy and the tunnel route for the host name; and
the commands on the server.

## 2026-10-20 - D-17: a review needs a delivered purchase, and DQ-06 is revised

**Status: applied on `main`, 20 October 2026, as an owner working decision; client acceptance pending.** PR #385 was
approved by the owner and squash-merged as `67fd6b8` (`67fd6b88a23289265f6f93eb32ed2c3b77dbb153`), and
PR #386 (`6a1abf5`) records DQ-06 in `docs/scope/open-items.json` as decided by the owner, not client-confirmed,
and blocking acceptance. Final acceptance of the US-11-01 and US-11-03 eligibility criteria waits for the client's
signed Stage 1 Approval Record.

Owner decision of Mustafa, 20 October 2026. **Not a client confirmation, adds no scope, and not contractual
acceptance.** It is presented to the client as a clarification of REV-01 and REV-02 in the Functional
Specification MS-SPC-2026-032 version 1.4 change note, and is acknowledged only when the client signs the Stage 1
Approval Record. Until then the Feature Register reads exactly as signed.

**1. What changes.** DQ-06, locked on 6 October 2026 under D-14, said that a signed-in customer may submit a review
and that no purchase is required. It is revised: a review can be submitted only by a signed-in customer whose
account holds an order for the product, for any of its variations or for its version in the other language,
whose delivery has been confirmed. D-14's table is not edited; it is the record of what was decided then. The
inventory keeps the earlier text in DQ-06's `history`.

**2. Why it is a clarification and not a change.** The register contracts review submission (REV-01, REV-02) and
says nothing about who may submit. Its reduced boundary excludes only the verified-purchase *badge* (REV-07, P2),
and the client's SRS section 6.11 ties "verified" to delivered orders. No row is added or moved, and the fee and
timeline do not change (Change Control MS-CHG-2026-028 section 2.1). **REV-07 is not added: no badge is shown.**

**3. The policy, as the owner approved it.**

- An authenticated account and a qualifying purchase of the specific product.
- Delivery confirmed. ORD-14 (cash collected, awaiting remittance) qualifies only where delivery is already
  established. Processing, Shipped, Out for Delivery, Cancelled, Returned to Origin and fully refunded order lines
  do not qualify.
- A guest order qualifies only once it is linked to the account after the account's email address is verified. A
  matching billing email alone does not.
- One active review per customer and product, across variations and both languages. Pending and approved reviews
  block a second; a rejected one stays with the moderator, who may remove it to allow a new submission.
- An ineligible customer sees a short explanation instead of the form; a customer who has reviewed sees that.
- Enforced on the server on every submission route: the classic form post, the REST comments endpoint, XML-RPC,
  and WooCommerce's beta review request, which stays off. Administrative moderation is unaffected.
- Moderation, the required rating and text, and the display name are unchanged.
- A delivered-order invitation may reach a guest purchaser; it does not make anyone eligible.

**4. What it does to the design record.** `rv-form` gains two states, `not_eligible` and `already_reviewed`, and is
`wireframed` until they are drawn and reviewed: it is not described as reviewed before then. Batch-07's closure
record and the original Claude Design archive are not changed. The DQ-06 notes drawn in the batch-07 `rv-form`
and batch-03 `sf-pdp-reviews` frames are superseded and are corrected by a follow-up drawing after batch-08.

**5. What stays open, recorded as dependencies of #309 rather than decided here.** Which WooCommerce statuses carry
Delivered and ORD-14 (#248, ADR-0002, the Bosta code legend); whether the email verification that links guest
orders is active at launch (the AUTH rows); the order of the purchase check after WooCommerce Multilingual's own
filter; and whether XML-RPC is disabled outright.

## 2026-10-21 - D-18: who owns what between CoreX, WooCommerce and Mizzey, how the site is opened and closed, and the CoreX v0.47.0 legacy target

**Status: sections 1 to 5 approved by the owner on 21 October 2026, carried by PR #395 (merged as `b106d33`);
sections 6 to 9 approved by the owner on 29 October 2026 (decision sheet rows A1 and A2, recorded in D-20),
carried by PR #396.** Owner decision of Mustafa, recorded from his instructions of 21 October 2026 after the
read-only CoreX architecture audit. **An internal architecture decision: not a client confirmation, adds no scope,
changes no signed document.** It changes no code, plugin activation, release package or CoreX pin; the CoreX upgrade
is made only in its own infrastructure PR under its own security and regression review (section 6). PRs #350 and
#351 are not changed.

**1. Ownership.** Verified against the pinned CoreX v0.42.0 (`corex.lock`), WordPress 7.1 and WooCommerce 11.1.0.

| Component | Owns | Does not own |
|---|---|---|
| CoreX | The framework, shared services, the security foundation, technical operations (planned maintenance) and framework administration under COREX FRAMEWORK | Commerce, the storefront, Mizzey business controls |
| WooCommerce | The commerce engine: products, variations, orders, checkout, commerce records, the native commerce administration, the customer account and the transactional customer emails | A bespoke replacement administration |
| mizzey-site | Mizzey's contracted business rules, integrations and administration extensions | Framework services |
| mizzey-theme | The standalone storefront presentation | Anything in wp-admin |
| corex-kit-woo | Nothing: disabled and excluded from the intended launch package unless a demonstrated requirement changes this | |

There is one commerce engine. No second engine or application framework is introduced.

**2. Environments and operating modes are separate.** The environment (development, staging, production) is fixed per
server in its configuration. The operating mode is chosen at runtime:

| Mode | Owner | Who gets through |
|---|---|---|
| Live | WooCommerce Site Visibility set to live, CoreX mode production | everyone |
| Coming Soon | **WooCommerce Site Visibility**, with search engines discouraged at the same time | `manage_woocommerce`, the share link |
| Planned maintenance | **CoreX** maintenance mode (503) | `manage_options` |
| Emergency maintenance | **Hosting**: a 503 before WordPress loads | nobody |
| Staging access | **Hosting**: the server login on local staging, Cloudflare Access on server staging (D-16), and a no-index header | testers |

Rules: CoreX's own Coming Soon mode (from v0.43.0) is not used while WooCommerce owns Coming Soon. No mechanism is
switched on automatically because another is off. Hosting's controls fail closed; CoreX maintenance fails open if
corex-config is unavailable; neither CoreX nor WooCommerce closes the WooCommerce Store API, `wc-ajax` or `wc-api`.

**3. Add-ons.** Required: corex-core, corex-config. Conditional, kept only on a demonstrated requirement or
dependency: corex-forms, corex-email, corex-blocks, corex-media, corex-captcha. Not enabled because they exist:
corex-guides, corex-ui, corex-newsletter, corex-profile, corex-kit-woo and the unrelated kits. Before any deployment,
the release is packaged from an explicit allowlist with its dependencies checked and a rollback, instead of every
CoreX plugin the builder copies. Nothing is activated, deactivated or removed by this decision.

**4. The administration boundary.** CoreX framework screens stay under COREX FRAMEWORK and administrator-only
framework capabilities stay restricted. Mizzey business controls sit in the standard WordPress and WooCommerce menus,
which stay recognisable. Mizzey administration styles are scoped to Mizzey's own screens; mizzey-theme never restyles
wp-admin. CoreX's admin footer and sign-in branding are reviewed for a Mizzey or neutral presentation through
supported configuration or hooks, never by hiding them with CSS or editing the framework. The batch-09 design record
already follows this (09-A, PR #394, merged as `2618d88`).

**5. Open, and not decided here.**

Implementation decisions (owner, before the work they block):

- **Transaction control during maintenance, before production readiness:** how order creation and checkout are
  stopped when required, without blocking payment callbacks or integrations.
- The explicit release allowlist and the production activation list, with dependency checks and rollback.
- Whether the contact page (CMS-04) uses corex-forms, and with it corex-email and corex-captcha; until then its public
  submission endpoint stays as the framework ships it.
- Whether corex-media's WebP copies are served (NFR-02), or the feature is turned off.
- **HOME-09:** the signup prompt stays contracted; the minimal storage and consent behaviour is decided at
  implementation, not with corex-newsletter and without campaign automation (INT-06 is P2).
- The CoreX footer and sign-in branding settings.
- A read-only check that flags conflicting visibility settings, and the hosting-level emergency maintenance page.
- Aligning the `sy-coming-soon` and `sy-maintenance` design baselines with section 2 (batch-01 is closed; a separate
  design follow-up).

Client decisions, not presented as approved: the consent wording for HOME-09 signups, and production hosting
(OD-27, hosting outside Egypt, which blocks launch).

**6. The CoreX target.** CoreX v0.47.0 (commit `3a5476593b5fdab3975ecf47d327b3cacb43b71d`, published on 21 October
2026, https://github.com/MustafaShaaban/corex/releases/tag/v0.47.0) is the proposed final release of the current
CoreX generation and the version Mizzey's next upgrade moves to. It replaces the v0.43.0 target named in D-14 item
4; the rest of D-14 item 4 stands, and D-14 itself is not edited. The pin stays at v0.42.0, and `corex.lock` and
`stack.lock.json` are unchanged, until a separate upgrade PR is approved and made under D-14 and
`docs/stack-and-upgrades.md`. A future CoreX revamp has no released version or API, and nothing is built against it.

**7. The architecture rule.** ADR-0003: framework fixes and capabilities belong to CoreX, contracted behaviour and
thin adapters to `mizzey-site/`, presentation to `mizzey-theme/`, native WordPress and WooCommerce first; no patch
to the CoreX checkout; one authority per setting or business concept, with derived assets rather than duplicate
uploads; a hidden control is not a disabled capability; `corex-kit-woo` stays inactive (section 1); contracted
operational conditions use CoreX's existing inbox and no second notification system; no new paid dependency without
written approval; a feature flag is never a version switch.

**8. The evidence.** `docs/2026-10-21-corex-mizzey-ownership-audit.md` and
`docs/2026-10-21-corex-v0.47.0-migration-readiness.md`, both static source reviews. The Bosta plugin writes stock
through a webhook route and a manual sync, against the ERP invariant; that needs the PBIs that own it (#291, #317)
and is not resolved here. The second coming-soon mechanism CoreX adds from v0.43.0 is settled by section 2:
WooCommerce owns Coming Soon and CoreX's stays off.

**9. Also open, from the ownership audit (section 5 of the audit).** The roles that see the CoreX inbox; the
generator tag; the staff log's storage (#275); how two-factor sign-in is provided (ADM-131: the Technical Design
names WP 2FA, free tier, which is evaluated before any paid component is raised); and the redirect and missing-page
log mechanism (MKT-13, MKT-14: the Technical Design names Redirection, a free component, and the frozen 09-A design
draws a custom screen). Whether PR #351 (v0.42.0 to v0.46.1) is retargeted to v0.47.0 or closed, and PR #350 with
it. The sign-in identity is the branding item in section 5. Whether corex-ui is active follows section 3. Each is
the owner's to decide, before the work it blocks.

## 2026-10-23 - D-19: badges and curated rails stay manual, related products are the staff's assignment, and only the ERP moves stock

**Status: applied on `main`, 27 October 2026 (PR #409, merged as `2b4aa90`); recorded as applied by D-20.** D-18 is also on `main`, through PRs #395 and #396.

Owner decisions of Mustafa, 23 October 2026, given on the read-only merchandising and ERP stock audit of 22 and 23
October. **None is a client confirmation, none adds or removes scope, and the Feature Register reads exactly as
signed.** Each one applies a signed row or story as written, or chooses between readings it leaves open. The three
design decisions are recorded as DQ-08, DQ-09 and DQ-10 in `design/inventory/placeholders.json`.

**1. Badges are assigned by hand (DQ-08).** New, Trending, Limited and Best Seller are set per product by the staff
(MER-01, SSC-22, ADM-42, US-14-09). No badge is calculated from dates, sales or stock, and no badge expires by
itself. The batch-02 precedence ruling of 19 October is confirmed here: at most one merchandising badge per card,
Limited, then New, then Best Seller, then Trending. Any automatic badge would be new behaviour, and reaches the
store only through Change Control.

**2. The two home product rails (DQ-09).** HOME-03 New arrivals shows the newest products first, by publish date,
using WooCommerce's native ordering. The staff select that source in the section's settings; it is not fixed in
code, which is what US-02-01 asks ("the rule or curation set in admin, not from code"). HOME-02 Trending is
curated: it shows the products that carry the Trending badge, which is the reading US-02-01's own example gives
("no products currently flagged trending"). No trending algorithm is built, and all-time best sellers are not
presented as trending.

**3. Related products and cart suggestions (DQ-10).** WooCommerce has three separate mechanisms, and they are not
interchangeable: *Related Products* is automatic (products sharing a category or tag, chosen at random, upsells
excluded); *Upsells* are chosen by staff and shown on the product page; *Cross-sells* are chosen by staff and shown
in the cart.

- Related products (PDP-18, MER-05, SSC-25, ADM-45, US-04-08) are the products the staff assign. They are stored
  in WooCommerce's Upsells field on the product's Linked products tab and shown through that field.
- WooCommerce's automatic Related Products rail is not shown on the product page.
- There is no automatic fallback at launch. A product with nothing assigned shows no rail (`sf-pdp-related`, state
  `empty`). An automatic fallback would change what US-04-08 says customers see, so it would need a client
  clarification or Change Control first.
- Cart suggestions (CART-08) read the same assignment, from the products in the cart, as US-05-05 already says
  ("shown from the related product assignment"). The Cross-sells field is not used at launch, so staff keep one
  list, not two. Reading the Upsells field in the cart is a small build item for #306; WooCommerce's own cart
  cross-sells read the other field.

**4. Manual merchandising and automatic ordering stay apart.** Badges and curated rails are always set by people.
Sections and listings may be ordered automatically (newest first; best selling for PLP-14), but nothing automatic
assigns a badge. A product may therefore sit in the New arrivals rail without the New badge, and a manual Best
Seller badge may differ from the best-selling sort. Both are accepted.

**5. Stock authority.** The owner's invariant, in his words: **"Only the ERP is authoritative for stock. No
independent local stock writer may alter the effective available stock. Any permitted ERP-derived projection write
must be controlled through the designated adapter."** It restates ERP-01 and the D-10 invariants and makes one
consequence explicit: every local path that can write stock is refused on the server, not hidden. The audit found
these paths in WooCommerce 11.1.0 and WooCommerce Multilingual 5.5.7, and none is guarded today: the product and
variation editors, variation bulk actions, quick edit and bulk edit, the CSV importer, the REST API and WP-CLI,
checkout holds, order stock reduction and restoration, refund restocking, order line edits, the Bosta stock webhook,
and direct database writes. Hiding a field is not enforcement.

**Which WooCommerce stock configuration carries the ERP figure is not decided.** Two candidates are on record:
WooCommerce's own stock fields as a protected projection, or WooCommerce stock management switched off with a
separate availability projection. The choice waits for the ERP team's answers and the ERP Integration
Specification (PRE-09), under the constitution's rule that no ERP mechanism is chosen before it.

**6. The Bosta stock route, and a gate until it is closed.** Bosta 4.5.7 registers `bosta/v1/webhook/stock-sync`
on every request, guarded by one shared secret, and its handler changes WooCommerce stock directly: a second stock
authority. D-18 (PR #396) proposes removing it; this decision adopts that as required before Bosta is connected
anywhere. **Until the route is neutralised and a test shows it absent, no Bosta API key is entered, no Bosta webhook
is registered and no server deployment runs with Bosta configured, in any environment.** On 23 October the route
answered on the developer's loopback only: no tunnel was running and no environment held real stock. Building the
neutralisation is functional work and waits for the D-14 release or an owner exception.

**7. Best-seller counts across languages are measured before they are accepted.** WooCommerce Multilingual 5.5.7
copies each recorded sale to the product's other language, but always as an increase, including when WooCommerce
records a cancellation as a decrease. This is read from the code and not yet measured. Before PLP-14 (#303) and
ADM-09 (#294) are accepted, one measurement checks the count in both languages across a sale and a cancellation. A
wrong count there is a defect in contracted rows, not a change.

**8. What it does to the design record.** `placeholders.json` gains DQ-08, DQ-09 and DQ-10, and the surfaces they
govern cite them. `sf-pdp-related`'s native baseline no longer names WooCommerce's automatic Related Products block.
The product rail's proposed sources add "newest" and "by badge". OP-12's placeholder no longer calls every rail
hand-picked. The files of closed batches are not edited; their superseded notes are listed here instead:
`batch-01/sf-home` traces HOME-02 to MER-02 and lists only manual, collection and category sources (DQ-09 governs);
`batch-02/sf-product-badges` gives "Expires by itself" as the reason New ranks second (DQ-08: no badge expires).
`batch-03/sf-pdp-related` (its empty state) and `batch-04/sf-cart` (the suggestions rail) already agree. Group 09-C
was accepted and frozen on 23 October 2026 with the related-products mechanism left open; this decision settles it.
`ad-product-storefront-controls` draws the Upsells field as the recommendation, which is the mechanism chosen here;
the separate site field it draws as the alternative is superseded and is not built, and the Cross-sells field is not
used at launch. `ad-stock-from-erp` displays figures and enforces nothing. The frozen 09-C files are not redrawn for
this; batch-09's K4 closes on this record when it is merged.

**9. What stays open, and where.** #282: how badges are stored, the label staff see on the Upsells field, where a
product lands when it joins a collection, and how the featured flag affects prominence. #302: the order of products
inside the Trending rail. #254: taking the automatic rail out of the product template. #306: the cart's read of the
assignment. #303 and #294: the measurement in item 7. #245, #316 and #317: the stock configuration, after PRE-09.
Outside this repository, and needing the owner's separate approval: the Technical Design v1.3 classes ADM-42 to
ADM-45 as standard platform capability, which is not true of badges or per-collection position; it is corrected in
its next version with the Stage 1 response. `AGENTS.md` carries the D-10 form of the stock invariant ("the store
holds no independent authoritative stock") and is not changed here: aligning it with item 5 is a governance-control
change, for a separate pull request if the owner wants it.

## 2026-10-29 - D-20: the decisions closed while the brand identity is awaited

**Status: approved by the owner on 29 October 2026 ("approve all decisions as recommended"); applied by this pull
request.** Owner decisions of Mustafa, from a decision sheet Claude Code prepared on an independent inventory of every
open item by Codex (gpt-6.1-sol, read-only), cross-checked by both. **Internal decisions: not client confirmations, add
no scope, change no signed document.** Approving a row decides the direction; it does not mean the work is built or
verified, and every row stays subject to the build checks its pull request carries.

**The rule they follow.** The owner's rule of 29 October 2026: a framework capability that exists in CoreX is used from
CoreX; anything commerce-related stays with WooCommerce; native WordPress and WooCommerce come first (D-18, ADR-0003).

**1. The approved directions** (56 inventory items in 55 rows; C9 covers ADR-0001 and ADR-0002).

**Architecture, CoreX and operations.**

| Id | Question | Approved direction |
|---|---|---|
| A1 | Adopt D-18 (who owns what, operating modes)? | Yes. Merge PR #395 then #396. Add one line: the Paymob demo on mizzey.com keeps CoreX Coming soon as a temporary exception until it is replaced by the real store |
| A2 | CoreX target: v0.46.1 (PR #351) or v0.47.0 (D-18 section 6)? | v0.47.0. Retarget #351 to it, keep its tooling work, rerun every gate on v0.47.0. One upgrade, not two |
| A3 | PR #350 (the tested-version record may change with the CoreX pin)? | Merge it. Needed whichever version wins |
| A4 | Which CoreX add-ons ship? | Core and config required; other add-ons only for a demonstrated requirement or dependency, from a dependency-checked allowlist with rollback. Kits, guides, ui, newsletter and profile stay disabled unless separately justified |
| A5 | Build CoreX's admin screen assets during release preparation? | Yes, when CoreX administration ships |
| A6 | Allow installing packages from CoreX's Releases screen? | No. Disable it: releases arrive only as CI-built tags (D-16) |
| A7 | How are orders stopped during maintenance without breaking payment callbacks? | Through supported WooCommerce paths, callbacks kept open, hosting's emergency 503 kept, plus a check that flags conflicting visibility settings |
| A8 | Contact form (CMS-04): CoreX forms? | Yes, CoreX forms with its email and bot protection, a thin Mizzey adapter only for a proven gap |
| A9 | CoreX WebP copies (NFR-02)? | Serve them through supported integration; switch generation off if serving cannot be shown |
| A10 | Signup prompt storage (HOME-09)? | One small signup and consent record as the working baseline; no implicit customer account and no campaign engine. Ruled by the owner on 25 November 2026: the sign-up is built as the boards draw it on this baseline (a small record, a read-only staff list, a welcome email with a leave link, no account, no export, no campaigns). Whether HOME-09 means marketing signup or account signup, and its wording, still needs client confirmation |
| A11 | CoreX branding on the login screen and admin footer? | Mizzey or neutral through supported settings or hooks; reuse the authoritative site-logo asset where supported, without assuming automatic login-logo synchronisation. Never hide branding with CSS or edit CoreX |
| A12 | Who sees and resolves the CoreX notifications inbox? | Only staff responsible for operational incidents; not the restricted Marketing access |
| A13 | CoreX generator meta tag? | Remove it through its filter |
| A14 | Staff log (#275): CoreX Activity or a second log? | CoreX Activity behind a thin adapter; a CoreX task for any framework gap |
| A15 | Two-factor sign-in for staff (ADM-131)? | WP 2FA free tier, tested first; no paid component without your written approval |

**Storefront and product rules.**

| Id | Question | Approved direction |
|---|---|---|
| B1 | Review invitations and consent (REV-05, NOTF-06)? | Invitations follow recorded marketing consent and stay separate from delivery notices |
| B2 | Digits on Arabic pages, emails and invoices (DQ-01)? | Lock Western digits 0 to 9 everywhere, with locale formatting. It is the baseline already drawn |
| B3 | The 19 px "Privacy policy" link inside the cookie notice's sentence (S4)? | Record an exception for links inside a sentence; 44 px stays the rule for every standalone control |
| B4 | Mobile mini-cart: full-height drawer or bottom sheet? | Keep the reviewed full-height drawer |
| B5 | Remember the visitor's language (OP-14)? | The address decides the language. A remembered choice applies only to an explicitly defined unqualified entry, never overriding an English or Arabic route. Absence of an /en/ prefix does not make an English address unqualified; #253 defines how the preference is applied |
| B6 | What survives a language switch mid-task (OP-15)? | The search query and the cart carry over; a warning before unsaved checkout fields are lost; order pages keep their access rules |
| B7 | Separate addresses for sign-in and register, collections and curated collections (OP-17)? | No. One native account address, one collection route |
| B8 | Index pages for all categories, collections or brands (OP-18)? | No. Reached from navigation and the home page; none is contracted |
| B9 | Where profile and password editing live (OP-19)? | WooCommerce's account-details page, with its password section |
| B10 | Public tracking page and tracking in the account (OP-20)? | Keep both; the public one shows only approved tracking details |
| B11 | Home page: static page or posts (D-242-1)? | A static page built from the section library |
| B12 | Author archives in the sitemap (OP-22)? | Excluded |
| B13 | Search (#304): component and defaults? | Mizzey's own search and synonym list; an exact SKU opens the result page; text suggestions; staff order then newest as fallback; non-personal empty-state suggestions |
| B14 | Link earlier guest orders to an account (D-17)? | Yes, only after the account's email is verified; a matching billing email alone is not enough |
| B15 | XML-RPC (a route around review eligibility)? | Switch it off unless a demonstrated dependency needs it; if retained, enforce the same review eligibility on XML-RPC submissions |
| B16 | Sign-in policies (link lifetime, sessions, throttling)? | Configurable, single-use, time-limited sign-in links, with no mandatory same-browser restriction; native reset, session and password policies; shared account and IP protection and non-disclosing public responses. Record the numeric limits in #305 before implementation |
| B17 | Wishlist (#307)? | One minimal implementation keyed to the canonical WooCommerce product or variation across languages, with a defined guest lifetime and an idempotent transfer or merge on registration or sign-in. Save, view, remove and move to cart; no other wishlist capability |
| B18 | An ended campaign page (#310)? | Unpublished by staff; a redirect only when staff choose a successor page. No automatic campaign lifecycle |
| B19 | Collection image and search fields (09-B Q6)? | Yes, the image and content US-03-09 needs, feeding the one SEO mechanism |
| B20 | Category banner: a second image or the category image (09-B Q7)? | Reuse one authoritative category image with derived crops unless the supplied imagery shows a separate image is needed |
| B21 | Edit synonym entries, not only add and delete (09-B Q10)? | Yes, as drawn |
| B22 | Keyboard ordering of categories (09-B D3)? | Approve it explicitly as a separately recorded accessibility safeguard attached to the proper accepting work; it creates no additional contracted scope |

**Merchandising, orders and reports.**

| Id | Question | Approved direction |
|---|---|---|
| C1 | Where a product joins a collection (D-19)? | At the end, until staff reorder it |
| C2 | Where manual badges are stored (D-19)? | Four flags on the WooCommerce product, edited in one place; no expiry, no calculation |
| C3 | What staff see for the related-products field? | WooCommerce's Upsells field, labelled "Related products"; no second field |
| C4 | What the Featured flag changes? | Only placements that explicitly choose featured products; no ranking algorithm |
| C5 | Order of the Trending rail? | Staff-controlled order with a stable tie-break |
| C6 | Compare-at price check (#276)? | Use WooCommerce's native validation where it prevents an invalid effective sale price; add only the gap #276 proves |
| C7 | Coupon combination and welcome discount defaults? | Ship the recorded example as configurable, keep native individual-use rules and the free-shipping override (BR-009). The client's real values follow |
| C8 | Which staff see each report? | Least privilege per report; financial access separate from refunds and system settings (CX-01) |
| C9 | ADR-0001 (native WooCommerce cost of goods) and ADR-0002 (minimum shipment record)? | Accept ADR-0001. Accept ADR-0002's minimum model subject to the carrier facts; mapping, collection-event source and lifecycle rules stay conditional. Proposed default: decline its optional dispatched and returned timestamps and the raw-code order-note safeguard unless separately approved. Do not build the rejected measurement-grade event log |

**Process, records and the next phase.**

| Id | Question | Approved direction |
|---|---|---|
| D1 | Correct the Technical Design's stock classification and governance wording after D-19? | Yes: align the repository governance wording in a separate governance PR, and correct the Technical Design's capability classification through the external document route in the Stage 1 response |
| D2 | Build Stage 3 before Stage 2 while the brand identity is awaited? | No. The stage order stays; the interval is used for decisions, the CoreX upgrade and staging |
| D3 | Show the client a structure preview before the brand identity? | Yes: one clean walkthrough on a private link, marked structure only, outside the contractual review clock |
| D4 | End the public-repository review period (D-08) and prepare the clean client copy? | Yes, when the review is finished; the client copy goes to their GitHub organisation once it exists |
| D5 | The owner actions for the Stage 1 demonstration and the client emails? | The owner keeps the weekly written progress update, sends the prepared emails himself, holds the demonstration and records the dates |
| D6 | Rewrite repository history? | No |
| D7 | Separate the WordPress compatibility pin from the exact tested patch in `stack.lock.json`? | Yes, a small checker correction |
| D8 | **When may the non-storefront work resume (D-14)?** | Approval authorises the agreed non-storefront PBI queue after the CoreX v0.47.0 upgrade passes. Fixtures, mocks and contracts stand in while external inputs are pending; PRE-07 and PRE-09 conditions stay for dependent work. Storefront implementation stays frozen until PRE-03b |
| D9 | Reconcile the specification with the locked decisions and contracted scope? | Yes, through the document route, only where the current v1.4 still needs correction: preserve IX-02/IX-10, remove superseded promises of deferred returns, saved views or self-service import, and repair the identified traces and deliverable wording. Client scope clarifications stay separate |

**2. What D-20 settles in earlier records.** D-18 sections 6 to 9 are approved (A1, A2; PR #396 merged). Rows A1 to
A15 record the owner directions for the items D-18 sections 5 and 9 left open; ruling R1 of 21 October 2026 selects
Redirection as the single redirect mechanism. These approvals do not complete the concrete release allowlist,
activation and role assignments, implementation settings, visibility-baseline design follow-up or runtime
verification. Client inputs remain open as recorded below. The Paymob demonstration site on the production domain keeps CoreX Coming soon as
a temporary exception to D-18 section 2 until the delivered store replaces it (A1). D-19 is applied (PR #409); K4 is
closed. DQ-06's current guidance is D-17. CoreX's issue 201 is fixed upstream in v0.42.1; the workaround stays on the
v0.42.0 pin until the v0.47.0 upgrade passes.

**3. What stays open.** The inventory's 72 external-input families and 26 verification families remain subject to
their recorded gates. Owner approval is not client confirmation or technical verification.

D1's repository governance alignment goes through a separate governance PR. Its Technical Design correction and D9's
specification corrections go through the external document route with the Stage 1 response. The stale PRE-03a and
PRE-03b ownership note in feature 002 waits for the requirement PR that next touches it.

Dated audits and closed-batch records are preserved as history: R1 governs Redirection; the stabilisation record
establishes the reviewed email-change surfaces; D-16 governs server staging; later locks and closure rulings supersede
earlier batch open lists; and D-19 item 8 governs the superseded frozen merchandising annotations. Retaining those
historical records does not reopen their decisions.

Current operational records affected by D-20, including DQ-01's interaction lock, ADR statuses and current guidance,
still need synchronisation through the appropriate governance or documentation follow-up before dependent work. This
PR does not claim that reconciliation is complete.

**Restart (D8):** the agreed non-storefront queue resumes only after the CoreX v0.47.0 upgrade passes, retaining PRE-07
and PRE-09 conditions for dependent work. Storefront implementation stays frozen until PRE-03b.

## 2026-10-29 - D-21: the quality standard for performance, accessibility and security

**Status: approved by the owner on 29 October 2026 ("record the quality standard as D-21"); recorded by this pull
request.** An owner decision of Mustafa. **Internal: not a client confirmation, adds no scope, changes no signed
document.** It sets how well the contracted non-functional rows are met and how that is proved. Each check below is
built in its own correctly classified pull request; recording the standard does not mean any check exists yet.

**Why.** The register names the non-functional areas (NFR-02, NFR-03, NFR-05, NFR-08, NFR-10, NFR-11, NFR-12, NFR-14)
but not a level or a test. The owner wants a level he can stand behind publicly: fast, accessible to a screen-reader
user through a whole purchase, and hardened against the usual WordPress weaknesses. Without a written level, each pull
request would choose its own.

**1. Performance (serves NFR-02).**

| Measure | Level |
|---|---|
| Lighthouse, mobile profile, pinned Lighthouse version, median of three runs per page | Performance, Accessibility, Best Practices and SEO each 98 or more. On staging, the deliberate `noindex` is excluded from the SEO score |
| Laboratory budgets on the same runs | Largest Contentful Paint 2.0 s or less, Cumulative Layout Shift 0.05 or less, Total Blocking Time 150 ms or less |
| Field Core Web Vitals after launch, 75th percentile | LCP 2.5 s or less, INP 200 ms or less, CLS 0.1 or less |
| Byte budgets for scripts, styles and images per template | Set from the approved design in the first storefront pull request, then enforced |

Pages: home, a category, a simple and a variable product, search results, cart, checkout and the account, in English
and in Arabic. Means already decided elsewhere stay: images converted on upload (A9), lazy loading, skeleton states with
fixed dimensions, each block loading only its own assets, a page cache for anonymous visitors that skips cart, checkout,
account and cart sessions, and the CDN. Staging is not the production host (OD-27), so staging results are indicative;
the launch measurement is taken on the production host.

**2. Accessibility (serves NFR-11, and NFR-14 for the browsers).**

- **Target:** WCAG 2.2 level AA.
- **Automated:** axe-core reports no serious or critical violation on the pages above, including their open states
  (menus, dialogs, filters, form errors).
- **Manual, per release candidate before client UAT:** a complete purchase by screen reader and by keyboard alone, from
  the home page through search or a category, a product and its variation, the cart, checkout and the confirmation, to
  the account, in English and in Arabic. NVDA with Firefox on Windows and VoiceOver with Safari on iOS.

**3. Security baseline (serves NFR-05, with NFR-08, NFR-10 and NFR-12 where named).** CoreX is used wherever it provides
the control (D-18, ADR-0003); Mizzey adds code only for a real gap.

| Area | Level |
|---|---|
| Sign-in | Failed attempts throttled and locked out on every sign-in surface, WordPress and WooCommerce, by the real client address behind the proxy; lost-password requests throttled; messages that do not reveal whether an account exists |
| Staff accounts | Two-factor sign-in for administrators and shop managers; no account named `admin` |
| Public forms | Spam protection on every public form (contact, newsletter, registration, reviews), with a honeypot always and a challenge service whose keys sit in the client's own account |
| Disclosure | No version disclosed: no generator tags, no readme or licence files, no `Server` or `X-Powered-By` detail |
| Exposed interfaces | XML-RPC refused; user enumeration closed for guests (the users endpoint, numeric author queries, the users sitemap); application passwords for administrators only; comments only where the store takes them (product reviews), pingbacks and trackbacks off; every endpoint that is not public requires authentication; what the open Store API exposes is a deliberate, documented decision |
| Production configuration | File editing and file changes off; debug output hidden; unique salts; a revision limit |
| Uploads | An allow-list of file types, size and count limits, PHP never executed from uploads, images converted for performance |
| Server and edge | HTTPS only with HSTS; the security headers, with a Content Security Policy in report-only mode first and then enforced; sensitive and archive files refused; the edge proxy in front, with rate limits on sign-in and the APIs |
| Dependencies and secrets | Every version pinned; an automated check of the pinned versions against a public vulnerability feed; fixes through `internal:security-maintenance` pull requests; the WPML licence active in the client's account; no secret in the repository |
| Backups (NFR-08) | An offsite copy, a retention period, a documented restore procedure, and one restore rehearsal before launch |
| Monitoring (NFR-10) | Lockouts and failed scheduled actions alerted |
| Consent (NFR-12) | No third-party cookie or request before consent or after it is refused |

**4. Search and agent readiness (serves NFR-03).** Organization data, `noindex` on utility pages, one main heading and
a unique description per template, a crawl of staging with no broken image or link. An `llms.txt` file and an
agent-readable product feed are part of this standard.

**5. Against the contract.** Where this standard asks more than a row's wording (the score thresholds, WCAG 2.2 AA as the
measure, the screen-reader purchase, agent readiness), it is the developer's own engineering standard: not a client
obligation, not an acceptance criterion, not a Change Request and not billed. A shortfall is a defect against this
standard, not a breach of the Agreement. Whether any part is offered to the client in writing, which would make it a
commitment, is the owner's choice; the recommendation is to offer only what has been measured.

**6. When it applies.** The security baseline applies now, to every pull request. The performance and accessibility
levels apply from the first storefront pull request; storefront implementation stays frozen until PRE-03b (D-14), and
the checks are built ahead of it against staging. A server or edge change still needs the owner's approval each time.

**7. Not decided here.** The challenge service for forms (the owner asked for reCAPTCHA; Cloudflare Turnstile sets no
Google cookies) is the owner's choice. The byte budgets wait for the approved design.

**8. Item 7 settled on 3 December 2026 (the owner, in chat): the challenge service is Cloudflare Turnstile**, not
reCAPTCHA. It sits on sign-in, account creation, lost password, the review form and guest order tracking, and in its
invisible mode on guest checkout. It adds to the limits per account, phone, email and network address and never
replaces them. Machine callbacks are never challenged. Built in specs/070.

## 2026-10-30 - D-22: Stage 3 is built now and delivered in contract order

**Status: the owner's ruling of 30 October 2026 ("build Stage 3 now while the brand identity is pending, deliver in
contract order"); the function and presentation split in item 2 is proposed with it and is approved when the owner
approves this pull request.** Internal: not a client confirmation, adds no scope, changes no signed document. The plan
is `docs/2026-10-30-stage3-build-plan.md`.

**1. What changes in earlier records.** D-20 row D2 ("No. The stage order stays") is replaced: Stage 3 is built now.
The stage order of delivery, acceptance and invoicing stays: Stage 3 is not demonstrated, offered for acceptance or
invoiced before Stage 2 is accepted, and no request to reorder the stages is made to the client. D-20 row D8 is
narrowed for the Stage 3 slices of the plan only, as item 2 sets out.

**2. Function now, presentation after PRE-03b.** For #248, #281, #245, #290, #289, #305, #306, #307, #255, #308,
#309, #285 and the migration track (#247, #295, #296, #297), the function layer is built now: server-side behaviour,
data, validation, admin settings, integration seams, email triggers and content, and their tests, with customer
screens on WooCommerce's native blocks and neutral tokens. The presentation layer (the designed screens, the status
labels customers see and the shared email layout) is built from the approved design after PRE-03b, as D-14 requires,
with its own budget: parts of it are block extensions, not styling. For the function layer only, the design system
(#250), the header and navigation (#253) and the product page (#254) stop being blocking predecessors; they stay
blocking for the presentation layer, and every other recorded dependency stands. The ADM-92 invoice part of #280 and
the Stage 3 capabilities of #251 are scheduled with them, because #308 and the admin screens depend on them. The
Stage 2 storefront slices (#253, #254, #302, #303, #304) stay frozen until PRE-03b.

**Stock.** D-19 item 5 holds: checkout and cart ship with tests proving that every stock question and change goes
through the adapter and fails closed, and that no WooCommerce path changes stock on its own.

**3. What stays.** Every register row, acceptance criterion and stage boundary. PRE-09 conditions for ERP-dependent
work (seams and mocks only, M-3). Client inputs stand in as defaults, fixtures or mocks (D-10), each keeping the
class the backlog records. Each slice is its own requirement pull request with its spec and evidence.

## 2026-10-30 - D-23: photos in reviews, a recorded gift

**Status: the owner's decision of 30 October 2026, in his words: "Photos in reviews as a recorded gift: up to 5 images
per review, no video, moderated with the review. Record it as a gift, not REV-06."** Internal record. It adds no
register row, changes no fee and is not a Change Request.

**1. What is given.** A customer who may review a product (D-17: a delivered purchase) may attach up to 5 images to
the review. No video. The images are moderated with the review: nothing is public before the review is approved, and
a rejected or removed review takes its images out of public view.

**2. Why it is a gift and not REV-06.** REV-06 ("Photo and video reviews") is P2, and the register's launch scope lists
photo and video reviews as not included. This gift is images only, so it does not deliver REV-06, and REV-06 stays P2.
It is given on the owner's choice, recorded so it is never read as owed: more images, video, galleries or any other
P2 row are not owed because this was given. When Stage 3 is presented, the client is told in writing that review
photos are included at no charge, beyond the contracted scope. Defects in it are fixed like any delivered code;
extensions to it are not owed.

**3. Engineering limits (D-21 security).** JPEG, PNG and WebP only, checked by the file's content, not its name; a
per-image size and dimension cap set in the spec; location and camera data removed before storage; stored as images
only, never executable, under names that cannot be guessed; only the reviewer can attach; the review form's spam
protection (D-21) applies; each image has alternative text. The values are set in #309's spec.

**4. Where it is built.** Inside #309 (E-SF-11), under D-22: upload, checks, storage and moderation now; the designed
form and display after PRE-03b.


## 2026-10-31 - D-24: our own code over ready-made plugins

**Status: the owner's decision of 31 October 2026, in his words: "i don't want to use plugins ! if we can create
something custom and will be better and more compatible with our flows and business we should do that ... don't use
ready made plugin, create ours".** Internal record. It changes no register row, no fee and no stage, and is not a
Change Request. It amends constitution M-4 (version 2.0.0).

**1. The rule.** Where WooCommerce or WPML/WCML do not cover a requirement, it is built as our own code on CoreX and
`mizzey-site`, not with a ready-made third-party plugin. A named plugin is used only when the owner approves it over
our own code, with the reason recorded here or in the spec: for example a carrier's own integration, or security code
that gains from a maintained, audited plugin.

**2. What it settles now.**
- #280's invoice and packing slip (ADM-92, ADM-93, and the download of ACCT-12) are our own code, with a PDF library
  that shapes Arabic correctly, not an invoice plugin.
- Google sign-in (#305) is our own code, not Nextend Social Login, which was proposed and never installed.
- Redirection, approved on 21 October 2026 and never installed, is weighed again under this rule before any install.

**3. What stays.** WooCommerce and the WPML stack (WPML, String Translation, WooCommerce Multilingual) are the
contracted base. Bosta for WooCommerce is the carrier's own integration. WP 2FA, the staff two-factor sign-in of
specs/008, stays until the owner decides otherwise: it is security code, where a maintained, audited plugin is the
safer choice.

**4. Constitution.** M-4 is redefined, so the constitution moves from 1.2.0 to 2.0.0 (MAJOR: a principle redefined).


## 2026-11-01 - D-25: Paymob through its official plugin, and a second payment refunded automatically

**Status: the owner's decisions of 1 November 2026.** Internal record. It changes no register row, no fee and no
stage, and is not a Change Request.

**1. Paymob's official plugin is used, under D-24's exception.** PAY-13 contracts "Paymob via its official
WooCommerce integration, wrapped in an abstraction layer", so the plugin (Paymob for WooCommerce, from wordpress.org,
version in `stack.lock.json`) takes the payment and makes refunds, and Mizzey's own code is the layer around it
(`mizzey-site/src/Payments/`, specs/028-payments). The contract decides this, not a preference. The layer verifies
every callback itself before the plugin acts, and does not rely on the plugin's own checks.

**2. A second payment of a paid order is refunded at once.** Asked whether a duplicate payment should be refunded
automatically or only flagged, the owner said: "do the right decision and secured". Decided: the layer refunds it in
full through the provider, at once. PAY-05 says a double click must never create a duplicate charge, and leaving the
money with the store until staff notice breaks that. The refund runs only for a second signed and verified successful
payment of an order already paid by a different recorded payment; it runs once (the payment is recorded first, so a
repeat of its notice stops), and the provider's notice of the refund is acknowledged without a second record. When
the provider does not make the refund, staff are flagged to make it. A payment that arrives for a cancelled order is
not refunded automatically: staff may restore the order, so it stays a flag.

**3. The plugin's weaknesses are reported to Paymob privately.** The details stay out of this public repository until
Paymob has fixed them or a date is agreed with them.

## 2026-11-01 - D-26: Quick Look on product cards, a recorded gift

**Status: the owner's decision of 1 November 2026, in his words: "Add it as a gift".** Internal record. It adds no
register row, changes no fee and is not a Change Request.

**1. What is given.** On a product card in a listing, search result or product rail, a Quick Look control opens a
preview of the product without leaving the page: its images, name and brand, price and saving, stock status, key
features, the option picker where the product has options, Add to cart, Add to wishlist, and a link to the full product
page. The preview uses only behaviour the register already contracts (PDP-01, PDP-03 to PDP-11, PLP-04, PLP-05); the
preview window itself is the gift.

**2. Why it is a gift and not owed.** No register row names a quick view or preview, and neither did the Option C
register, so giving it does not blur the difference between the two offers. It is given on the owner's choice and
recorded so it is never read as owed: comparison (IA-12, WISH-08), frequently bought together (PDP-20) or any other P2
row are not owed because this was given. The client is told in writing, when the storefront is presented, that Quick
Look is included at no charge beyond the contracted scope. Defects in it are fixed like any delivered code; extensions
to it are not owed.

**3. Working design default.** Desktop and larger screens. On phones the contracted quick add and its in-place option
picker (the frozen product card wireframe) stay the fast path, and a card opens the product page. The low-fidelity
addition and the high-fidelity design settle the details; nothing in the frozen wireframes changes until that pass.
It meets D-21: keyboard and screen reader complete (focus moved in, kept in and returned), no layout shift, and the
preview's data loaded only when it is opened. It must absorb the real catalogue data: long names, images of any shape
shown whole.

**4. Where it is built.** With the storefront, after PRE-03b, beside the product card (PLP-04, PLP-05).


## 2026-11-02 - D-27: the storefront function layer is built now, and search is our own

**Status: the owner's rulings of 2 November 2026, in his words (translated from Arabic): "The storefront function
layer proposal: if you recommend approving it, it is approved. Search decision: we won't buy plugins or licences for
it, we build our own, the professional way."** Internal record: not a client confirmation, adds no scope, changes no
register row, fee, stage or signed document, and is not a Change Request.

**1. The storefront function layer is built now.** D-22 item 2 is extended to #253 (header and navigation), #254
(product page), #302 (home page sections), #303 (listing, filters, sorting and pagination), #304 (search), #310
(trust and support pages), #311 (self-service storefront control), #277 (categories, brands and collections admin)
and #282 (badges, featured products, manual ordering), exactly as it was applied to Stage 3:

- **Built now, the function layer:** server-side behaviour, data, validation, admin settings, Store API and REST
  data, and their tests. Customer screens run on WooCommerce's and WordPress's native blocks with neutral tokens.
- **After PRE-03b, the presentation layer:** the designed screens, built from the approved design (D-14), with D-26's
  Quick Look among them. The D-21 performance and accessibility gates apply to every customer screen a slice ships,
  native ones included.
- **Dependencies.** For the function layer only, the design system (#250), the header and navigation (#253) and the
  product page (#254) stop being blocking predecessors of these slices. They stay blocking for the presentation
  layer, and every other recorded dependency stands: #304 still follows #303.
- **Delivery order is unchanged.** These are Stage 2 slices. Building them early shortens the work after the design
  arrives; it does not move Stage 2's acceptance or payment, and Stage 3 and later are still not demonstrated,
  offered for acceptance or invoiced before Stage 2 is accepted (D-22 item 1).

**2. Search is built in-house, with no licensed component or plugin.** The search component decision left open in
the Statement of Work (section 8, "confirmed at technical design") is closed: Mizzey's own search, as D-20 row B13
directed, with the curated Arabic synonym and correction list managed by staff in the admin (SRCH-06, SRCH-06a,
SRCH-07). SRCH-06 is P1-L, so the launch boundary in the Feature Register section 1.2 holds: a curated synonym and
correction list across the main categories and brands, common Franco-Arabic spellings included, and not full
automatic typo tolerance across the whole catalogue, an external search engine or a licensed linguistic component. Nothing is bought, and the client is asked to buy nothing
for search. The initial entries of the list stay a content input from the client.

**3. PR #443 is approved** ("PR #443: fine, approve"): #249 Verified, and #247, #295 and #296 Ready.

**4. Status synchronised with this record.** #283 was verified on staging against Paymob's sandbox on 1 November 2026
(v0.1.12 and v0.1.13, recorded on the issue), so it is Verified, not Accepted, and its dependants #292 and #293 are
Ready by the status rule (D-10, D-12). #253, #254, #302, #303, #310 and #311 move from Blocked to Ready under item 1;
#304 stays Blocked until #303 is verified.

## 2026-11-02 - D-28: the store keeps its own stock as well, and each product can be switched between the two

**Status: the owner's ruling of 2 November 2026, in his words (translated from Arabic): "I want our system to have
something so that if we use the ERP we work with the ERP, and we can switch whether a product reads from the ERP or
from internal stock. Either the whole store reads from the ERP; or per product, this product reads from the ERP or
from normal stock in our database; or everything reads from our own stock in our database, and then we expose APIs
that the ERP calls to update stock. If the ERP is not there we work without it; if it is there but has stock problems
we work mixed; if it has problems completely we switch it off and work with our internal stock."** Internal record:
not a client confirmation, adds no register row, changes no fee, stage or signed document, and is not a Change
Request. The ERP integration stays contracted as signed (ERP-01 to ERP-07, INT-16): this is resilience around it,
not a replacement for it, and the ERP team is asked for nothing new.

**1. Two stock sources, one gateway.** Every stock read and change still goes through `StockGateway` (specs/012).
Behind it a router chooses, per stock item, between the ERP adapter (bound when PRE-09 is approved; the mock until
then, D-22 and M-3) and the store's own stock, held in the store's database with the same contract: one level per
stock item, every change applied once per operation key, every change recorded with its reason.

**2. The switch.** A store-wide setting chooses the default source, ERP or the store's own stock. Each product or
variation can follow the default or name its own source, so the store can run wholly on the ERP, wholly on its own
stock, or mixed. A master switch, "ERP off", sends every item to the store's own stock at once, whatever the
products say, for the day the ERP cannot be relied on. Turning it back on restores each product's own choice.
Every change of the setting, the master switch or a product's source is written to the stock log.

**3. The store's own stock can be fed by the ERP.** For items on the store's own stock an authenticated REST route
lets an outside system (the ERP, or a person's tool) set a level or apply a change, by SKU, singly or in batches,
each change once per operation key, refused for an item on the ERP source so the two never fight. Staff set an item's
own stock from the product editor, with a reason, recorded with their name (ADM-73). The 31 October ruling ("I
shouldn't enter stock by hand") stands for every item on the ERP source: its stock is never typed in.

**4. No silent fail-over.** When the ERP does not answer, the store does what specs/012 and 019 already do: it
refuses to sell what it cannot confirm, and logs an outage for operations. It never switches itself to its own
stock, because the store's figure may be stale; switching is a person's decision, through the master switch.

**5. Not changed.** D-19 item 5 holds for items on the ERP source: no local writer alters their stock. The ERP
adapter, its mechanism and its reconciliation still wait on PRE-09; the route is offered to PRE-09, not chosen (M-3).
With nothing set, every item reads the ERP, as before this record. Built in specs/049-stock-source-switch.


## 2026-11-04 - D-29: the store's own stock and the per-product switch (D-28), a recorded gift

**Status: the owner's decision of 4 November 2026, in his words: "Yes, a gift".** Internal record. It adds no
register row, changes no fee and is not a Change Request.

**1. What is given.** D-28's resilience around the contracted ERP integration: the store's own stock, held in the
store's database behind the same stock contract, and the switch that sets, for the whole store or for each product,
whether stock is read from the ERP or from the store's own stock, or that the ERP is switched off. It lets the store
keep selling when the ERP is missing, partly unreliable or down.

**2. Why it is a gift and not owed.** The register contracts the ERP integration (ERP-01 to ERP-07, INT-16) and
expressly excludes an interim operation on a separately maintained stock balance (ERP-09, OD-42, OUT). The switch is
built and given; trading on the store's own stock for a period still needs the separate written agreement that ERP-09
and OD-42 require. It is recorded so it is never read as owed: it does not make the ERP integration optional, it does
not deliver ERP-09, and no P2 or OUT row is owed because it was given. The client is told in writing that it is
included at no charge beyond the contracted scope. Defects in it are fixed like any delivered code; extensions to it
are not owed.

**3. Where it is.** Built in specs/049-stock-source-switch (D-28) and on staging. Nothing in D-28 changes.


## 2026-11-04 - D-30: the assistant connection for the Mizzey team, a recorded gift

**Status: the owner's decision of 4 November 2026, in his words: "Run the store by asking Claude or ChatGPT is a
gift".** Internal record. It adds no register row, changes no fee and is not a Change Request.

**1. What is given.** An MCP server that connects the store to an assistant the Mizzey team already uses, Claude or
ChatGPT, so staff can ask in plain words, in English or Arabic, and the assistant answers with the store's figures or
carries out the request. It works only through a fixed list of tasks set by the developer: reports (sales, best
sellers, orders, customers), finding and updating orders, adding and editing products, a daily summary, and a
description of what it is allowed to do. It cannot do anything outside that list: no design, layout, block,
template or code changes, and no change to stock that comes from the ERP. Every request and every action is
recorded.

**2. Why it is a gift and not owed.** No register row names an assistant, a chat interface or an MCP connection.
EX-06 and HOME-13 (AI and personalised recommendations, a personalised home page) stay excluded: this does not
deliver them, and nothing in them is owed because this was given. Mizzey's own Claude or ChatGPT subscription is a
third-party cost, not part of the gift. Defects in it are fixed like any delivered code; new tasks or extensions are
not owed. The client is told in writing that it is included at no charge beyond the contracted scope.

**3. How it is built.** Through the same code paths, permissions and checks as the store's admin, under a
restricted role, and inside the ERP rules: no stock edits once the ERP is live, product edits only on the fields
the website owns, and SKUs never changed. Before go-live.

**4. Every action is traceable** (the owner's instruction of 4 November 2026: anything done through the MCP server
must be logged and tracked, so the source of a problem can be found).

- **A named person behind every action.** Each staff member connects with a personal key tied to their own staff
  account. There is no shared key, and a key can be revoked on its own.
- **One reference per action.** Every call the assistant makes gets a reference (for example `A-20261204-0012`), and
  everything it touches carries that reference.
- **The assistant log.** Each call is written to the staff log (specs/031, CoreX Activity) with source "assistant":
  the time, the staff account, the assistant app (Claude or ChatGPT), the task, its inputs, the products and orders
  touched, the value before and after for every field changed, and the outcome (done, refused as outside its tasks,
  or failed). Reads are recorded as the task and its filters, not the data returned. The log is searchable by
  source, person, task, product, order, outcome and date, cannot be changed or deleted from the interface (ADM-133),
  and is kept for a year like the rest of the staff log.
- **On the record itself.** A change to an order adds an order note, and a change to a product adds an entry to the
  product's change history, each naming the assistant, the person and the reference, so the trail is visible where
  a problem shows. An update this causes towards the ERP carries the same reference.
- **Watching it.** The daily summary lists what the assistant changed the day before. Repeated refusals or an
  unusual number of changes alert the website operations contact. An off switch in the admin stops the connection
  and all its keys at once.
- **Putting a change back.** The value before each change is kept, so any assistant change can be reversed by hand.

This covers what the assistant does. It does not deliver ROLE-10 (the audit trail of sensitive operations done by
hand in the admin), which stays DEF.

## 2026-11-04 - D-31: the language follows the customer's profile, a recorded gift

**Status: the owner's decision of 4 November 2026, in his words (translated from Arabic): "the language switch will
be from the profile; we will make it as a gift, we will not charge him for it, but I feel it is important".**
Internal record. It adds no register row, changes no fee and is not a Change Request.

**1. What is owed already.** NAV-02 and story US-01-02 contract the language switcher on every page, the same page in
the other language, "the chosen language persists for the session and for a returning visitor on the same device",
and "given items are in the cart, when the language is switched, then the cart is unchanged". OP-14 records that
persistence is not built yet. That part is built as owed, not as a gift.

**2. What is given.** A signed-in customer's language is kept on their account: it is chosen on the account page and
by the header switcher, and it follows them on every device. Wherever a signed-in customer opens a store page in the
other language (a link in an Arabic order, an email, a shared link), they are taken to the same page in their own
language, never switched silently. A guest gets the same from their device's choice (the owed part). The order page
shows the order's items in the customer's language.

**3. Why it is a gift and not owed.** The register's wording is a device-level choice; a preference kept on the
account across devices goes beyond it. It is given on the owner's choice and recorded so it is never read as owed:
an Arabic administration (ADM-159a, P2) and any other P2 row are not owed because this was given. The administration
stays English only (ADM-159). The client is told in writing that it is included at no charge beyond the contracted
scope. Defects in it are fixed like any delivered code; extensions are not owed.

**4. Where it is built.** With the header and navigation function layer (#253, NAV-02), now, under D-27; the switcher's
designed look is PRE-03b's.

## 2026-11-04 - D-32: the recommended choice where the owner's answer is awaited

**Status: the owner's instruction of 4 November 2026, in his words (translated from Arabic): "work, do not stop until
you finish everything that can be finished and does not wait on the client. If there is something you are waiting on
me for, do the recommended, the best recommendation, the choice you see as right from the project's and the product's
point of view, and go ahead."** Internal record. It decides engineering and preparation choices only: it adds no
scope, changes no fee, stage or signed document, and makes no client decision. Each choice taken under it is listed
here or in its PR, so it can be reviewed and reversed.

| Question | Choice taken | Why |
|---|---|---|
| The Arabic for categories, brands and options in the product sheet | The sheet carries them: `category_ar`, `brand_ar` and `option_<name>_ar` columns beside the English ones; a category or brand already translated in the store is used as it is | The client fills the sheet by hand, so the Arabic is written once, where the product is described; nothing is left to translate after the load |
| The client fills the sheet in Google Sheets, possibly one tab per category | The importer reads the workbook as downloaded (Excel, `.xlsx`), every tab with the same columns, as one file; a CSV of one tab still works | MIG-01 accepts CSV, tab-delimited or Excel; the client keeps their own way of organising the sheet |
| Merging requirement PRs | Merged once CI is green and the local and staging checks named in the PR pass, then reported | The owner asked for work to continue without waiting |
| The store's server (private note `pm/2026-11-04-server-recommendation.md`) | 4 GB, staging as a Cloudways staging copy on the production server, MySQL 8.4; offered to Mizzey with 2 GB as the contracted baseline | The note's reasons; hosting is the client's cost and choice (OD-14, OD-27) |

## 2026-11-18 - D-34: the brand's open points

**Status: the owner's rulings of 18 November 2026, in chat.** They settle the points left open when the client's
brand identity arrived (OD-01, 17 November 2026) and the tokens were built (#552). They add no scope and change no
fee, stage or signed document.

| Question | Ruling | Why |
|---|---|---|
| The brand orange: the colour sheet gives Persimmon #E65A42, the supplied logo files colour the i-dot and the wave #FF6A4A | **#FF6A4A** for the interface, the logo's own orange (the owner first ruled #E65A42, then corrected it the same day: "this is the correct Persimmon colour #ff6a4a"). Because #FF6A4A is 2.83:1 on White, text on it is Ink, and light surfaces use derived steps for text (#C63D1F) and icons or the focus ring (#EE5A3B). **The logo is used exactly as supplied**, in its own colours for each background, #FF6A4A accent included; nothing in it is recoloured | Owner's correction: #FF6A4A is the correct Persimmon. The logo is the designers' finished artwork |
| Mizzey Ink #1E1E1E, in the proposal palette but not on the final colour sheet | **Part of the palette.** It stays the main text colour | Owner's ruling |
| Body text weight: the brand gives Light for body | **Regular (400) for body text on screen**; Light (300) for large running text only, the `lead` role, 20px and up | Delegated to Claude Code ("take the right decision"). Light reads thin at 16px on a phone, Tajawal Light most, and body text carries product details, prices and checkout terms. Inter and Tajawal both have a Regular weight under the same open licence |
| The main logo on light grounds: the final pack's white-ground logo has a Royal Indigo wordmark | **The Mizzey Ink wordmark with the #FF6A4A i-dot and wave**, the proposal's Option 01 primary logo: in the header the wordmark with the Arabic name under it (no "Online Shopping Platform"), in the footer the full logo with "Online Shopping Platform" on the left, the Arabic name and the registered trademark sign (the owner confirms the mark is registered; the sign's shapes are taken from the proposal's primary logo); the wordmark alone only where space is too small. The file is the supplied artwork with only the wordmark fill set to Ink #1E1E1E, as the proposal draws it; Royal Indigo grounds keep the supplied royal-bg versions | Owner's ruling, 18 Nov 2026 |
| How much of each brand colour a screen carries | **White is the page ground; Royal Indigo leads (about 30% of the coloured area); Persimmon up to 8%, for the find moments; Cream at most 2%**, never a page, section or card ground | Owner's ruling, 18 Nov 2026, after the brand designer advised against Cream as a main colour; the percentages are Claude Code's, delegated |
| Written approval of the brand direction (CR-02) | **Not needed again.** The client approved the brand identity with its designers before handing it over | Owner's ruling. The interface design built on it is still presented for the client's approval under PRE-03b; `docs/scope/backlog-ownership.json` is updated in the next record sync |

## 2026-11-22 - D-35: one orange, and the colour balance of the chosen design

**Status: the owner's rulings of 22 November 2026, in chat, made while the design direction was settled.** The
client chose that direction on 24 November 2026. These rulings replace two parts of D-34 and add no scope.

| Question | Ruling | Replaces |
|---|---|---|
| Where orange appears | **One orange, Persimmon #FF6A4A, as a fill in fixed places only**: the logo (with its i-dot as the phone tab bar mark), the cart count, the Offers tag, sale badges, the slider's active dot and banner images. The add-confirmation tick is White. It is never text, never an icon or line on a light surface, and never reads as a warning | The derived steps #C63D1F (text) and #EE5A3B (icons, focus) in D-34, which are removed from the tokens |
| Sale prices and highlight words | **Royal Indigo** (`color.role.accent-text`) | #C63D1F |
| The focus ring | **Royal Indigo, 2px, on White and Cream; White on Indigo surfaces** (`focus`, `focus-inverse`) | #EE5A3B |
| The loader | **Royal Indigo** | |
| How much colour a screen carries | **Royal Indigo leads; orange stays in its fixed places above.** White is the page ground, with a light Indigo glow (#E9EEF9 at the top, #F4F6FC lower); gradients use the Indigo family only, never orange | The 30% / 8% / 2% split in D-34 |

The design boards of the chosen direction carry these rules; `design/tokens/tokens.json` and its README now match
them.

## 2026-11-24 - D-36: the chosen design, and each stage is designed before it is built

**Status: the owner's rulings of 24 November 2026, in chat.** They add no scope and change no fee or stage.

| Question | Ruling |
|---|---|
| The design direction | The client chose Concept 1, Clay, on 24 November 2026 (passed on by phone; written confirmation to follow). It is the direction the storefront is built in. The interface design (PRE-03b) is still presented for the client's written approval |
| The order of work | Stage 2, the shop front, is closed first: its screens and states are drawn in full in the design workspace, then built from specs/066. Each later stage's screens are drawn just before that stage is built |
| How a design return is accepted | Each return is checked rendered, against the approved Version 1 of the direction and the owner's rulings, not only against the rules; the shared components are corrected first and every page reuses them |

## 2026-11-24 - D-37: sign-in and verification codes by email, a recorded gift

**Status: the owner's decision of 24 November 2026, in chat: verification by a code is more professional, easier and
safer than a link alone, and is added as a gift.** Internal record. It adds no register row, changes no fee and is
not a Change Request.

**1. What is given.** Email verification (AUTH-05) and passwordless sign-in (AUTH-12) send a six-digit code by email,
which the customer types or taps in on the site. The same email still carries the link, so AUTH-12's sign-in link is
delivered as worded. The password reset stays a single-use link (AUTH-16).

**2. Why it is a gift.** AUTH-12 names a link and AUTH-05 names no mechanism. Codes by SMS and phone OTP stay P2
(INT-07) and are not delivered by this: the code goes by email only. Given on the owner's choice and recorded so it is
never read as owed. When Stage 3 is presented, the client is told in writing that it is included at no charge.

**3. How it reads.** The email subject starts with the code ("482913 is your Mizzey code", Arabic the same order,
Western digits, no spaces), the preview line repeats it with its purpose and expiry, and the code is the first thing
in the body, so it can be read from the notification and mail apps can offer to copy it. The site has one code field
marked as a one-time code (`autocomplete="one-time-code"`, numeric keyboard), accepts paste, and submits when six
digits are in. Phone keyboards that support it (for example Safari with Apple Mail) offer the code; where they do
not, the customer copies it.

**4. Engineering limits (D-21 security).** Six digits; valid 10 minutes; single use; only the newest code works; five
wrong entries end it; resend after 60 seconds and a cap per hour; rate limits per account and per address; codes
stored hashed and compared in constant time; never written to logs. The code is visible on a lock screen, the usual
trade-off for convenience, kept small by the expiry and single use. Built in the Stage 3 sign-in spec.

**5. Amended on 3 December 2026 (the owner, in chat), to the round 8 boards** (C1-Sign-In-Phone, C1-Email,
C1-Account-Phone). Where this differs from sections 1 and 3, this wins:

- The code confirms an email address only: a new account (AUTH-05) and a changed address (ACCT-02). Its email
  carries no link.
- The passwordless sign-in (AUTH-12) stays a single-use link, as the register words it, with no code. The password
  reset stays a link (AUTH-16).
- The code is never in the subject. The subject names the purpose ("Confirm your email for Mizzey", Arabic as
  drawn) and the code is in the body.
- The site shows six boxes, one digit each, still one field to the browser (`autocomplete="one-time-code"`, numeric
  keyboard, paste fills all six, submits when full).

Section 4 stands. Built in specs/068 (#602).

## 2026-11-25 - D-38: the Stage 2 build starts

**Status: the owner's instruction of 25 November 2026, in chat ("Start the build").** It adds no scope and changes
no fee, stage or date.

| Question | Ruling |
|---|---|
| What starts | The Stage 2 shop front is built from specs/066, slice by slice, now that its design is closed (D-36). The design-first freeze of D-14 is lifted for Stage 2 only |
| The client's written approval | The Project Plan (section 3.2) lists the client's written approval of the interface design as needed before Stage 2 starts. It is requested in writing; the client chose the direction on 24 November 2026. Building before that approval is the supplier's own choice and risk: it moves no date and no payment, and a change the client asks for in the approval is made in the screens |
| Later stages | Each is drawn just before it is built (D-36), and its implementation starts when its design is closed |

## 2026-11-26 - D-39: the owner's rulings of 25 and 26 November 2026 on the Stage 2 build

**Status: the owner's rulings in chat, 25 and 26 November 2026. They are working defaults for the build; none of
them is client-confirmed.** They add no register row, change no fee, stage or date, and are not Change Requests. The
merged work they shaped is in `PROGRESS.md`.

| Question | Ruling (the owner's, with its date) |
|---|---|
| The card's in-cart count (25 Nov) | After the add sequence's 1.5 s tick, the "+" on a product card shows how many of that product are in the cart (#586) |
| Notices on a phone (25 Nov) | Toasts swipe away with a flick (#586) |
| HOME-09, the home sign-up (25 Nov) | Built as the boards draw it, on the A10 baseline: one small sign-up and consent record, a read-only list for staff, a welcome email with a leave link, no customer account, no export, no campaigns (#572). The field, box, success and welcome words are working defaults; the client's wording stays open under A10 |
| Price format (25 Nov) | "EGP 5,099" as the boards draw it, with a space after EGP and no ".00"; piasters are shown when present, so no amount is ever rounded; Arabic "5,099 ج.م" (#570). Question 1 of the overnight list is answered |
| Scroll reveal (25 Nov) | A subtle reveal as sections scroll into view is a design addition the owner asked for, with its reduced-motion form |
| Server caching on staging (25 Nov) | Yes: a Redis object cache through the Redis Object Cache drop-in (GPLv3, kept unchanged with its licence; the delivery as a whole stays GPLv3-compatible, WordPress being GPLv2 or later), downloaded with the owner's OK, and our own guest page cache (#587, #588, #591). Page cache live on staging in v0.1.45 (repeat guest visit 28 ms to first byte instead of 1.3 to 1.9 s); cart, account, search and signed-in visits are never stored. The object cache waits for PhpRedis in the shared PHP image, which changes every site on the server and is the owner's call. Server steps: `WP_CACHE` in the site's config, `REDIS_*` in the PHP-FPM environment, a separate Redis database per site |
| Browsers for tests (25 Nov) | WebKit is installed beside Chromium, and every interactive component is checked in both |
| Merge gate (25 Nov) | A Stage 2 change is compared with its boards by measurement before it merges; a difference is fixed or explained in the pull request |
| Cookie bar sentence (25 Nov) | "We use cookies to keep your cart, see how the store is used and show relevant ads." |
| Where boards disagree (25 Nov) | Badges follow the English board; the sale stays in the price line; a rail's "previous" is disabled at the start; slice 6's "Previous" is disabled on page 1; the brand row bleeds to the screen edge |
| No "Sample" anywhere (26 Nov) | The word is removed from every page, tag, label, address and text. Staging data was cleaned (v0.1.40); the footer tags and the Deals label were removed in v0.1.46 (#590) |
| The footer's ZZ mark (26 Nov) | Its size and place follow the design the client was shown (the Clay concept page), not another board; the phone footer is matched to its own boards |
| The category picture placeholder (26 Nov) | A category without a picture shows the same glyph on the tint as the product "No image" state (C1-Components 10 and C1-Menus-Phone 12), drawn at each place's own size (menu level-1 row, category shortcut tile, header chip, category banner tile) so rows stay aligned, never an empty gap. Built after the home work merges |
| The site icon (26 Nov) | Made from the brand pack's ZZ monogram, live on staging in v0.1.40 |
| The phone gallery (26 Nov) | On a phone the product photo swipes left and right to change it; the thumbnails stay (#585) |
| Script budgets (26 Nov, D-21) | The product page's scripts may weigh 50 KB gzip; every other page stays at 45 KB (the term pages' scripts raised to 46 KB by D-45, 2026-12-20). The speed targets (LCP 2.0 s, TBT 150 ms) still gate it on staging (#583) |
| What the release ships (26 Nov) | The release trims comments that stand on lines of their own from the storefront's own styles and scripts. The repository keeps them, and the byte budget counts the shipped files (#589) |

Staging only, not a ruling: the "Free delivery" method (free shipping, minimum 1,000, first in zone 1) was added by
hand on staging on 26 November so the strip and the mini cart can be seen working. The real store's rule stays the
client's setting.

## 2026-11-30 - D-40: the owner's rulings of 29 and 30 November 2026 on the Stage 2 build

**Status: the owner's rulings in chat, 29 and 30 November 2026. They are working defaults for the build; none of
them is client-confirmed.** They add no register row, change no fee, stage or date, and are not Change Requests.

| Question | Ruling (the owner's, with its date) |
|---|---|
| Where the concept page and a closed board differ (29 Nov) | Compared side by side and ruled part by part: brand tiles, card badges, category header, delivery box, "+" of 44, hero on one slide at every width and the sold-out pill follow the concept; the sign-up band, the saving label and the corner of the filters follow the board. Every look and check includes 1920 |
| Type sizes (29 Nov) | The concept's: 12, 13, 16, 20, 25, 31, 39, 56, an Arabic role one step over its English one |
| The card's in-cart count (29 Nov) | The "+" stays a "+"; the count is a small orange circle over its corner. Replaces D-39's row |
| The brands index (30 Nov) | Built, as the boards draw it, as a recorded gift. It is not contracted (D-20 B8 stands for the other index pages) |
| Featured products (30 Nov) | Amends D-20 C4: a product flagged featured comes first in a category, collection or brand list, after the positions staff set by hand; the rest are newest first. Still no ranking algorithm |
| Promotional banners (30 Nov) | A strip on the home page, the shop, pages and categories, and a picture inside a brand's header card; chosen by place, scheduled, with their own Arabic image and alternative text |
| Who owns which words (30 Nov) | One owner per kind of text. Store words owns our interface sentences in both languages; WPML owns content and everything that is not ours |
| Claims (30 Nov) | "Fast" does not show without proof of it; "Delivery across Egypt" shows only while the zones cover it |
| Search (30 Nov) | One index finds words of either language on both stores; misspellings come from the list staff edit, and a search with no result offers its correction in one click (SRCH-06's wording: no automatic correction) |
| Sign-up's answer (29 Nov) | The sealed letter; the words say the welcome note is on its way, because it is queued. A welcome the mailer refuses is tried again; export and erasure know the record |
| A missing design (29 Nov) | Designed first, then built; no stopgap look, emails included |
| Phones (30 Nov) | Toasts rise from the bottom above the tab bar; a haptic tick on the few controls that earn it; holding the quantity repeats it; no flash and no ring after a tap |
| Wishlist page (30 Nov) | Until the account screens are drawn, the saved products show with the store's own product cards, so the header's heart leads somewhere |
| Safari and page transitions (30 Nov) | No cross-page transition in WebKit: going back crashed its page (proven, then proven gone) |
| Delivery in the cart | The store hides paid rates while delivery is free (WooCommerce's own setting, listed in the settings document) |

Known limits, recorded rather than built: two saves to the wishlist made within one slow request and followed at once
by leaving the page may keep only the first; a listing whose script fails to load keeps its long filters closed; on
Windows an Arabic line may move 2 to 3 px when its font arrives; the maintenance page waits for a filter in CoreX.

## 2026-12-14 - D-41: the owner's rulings of 7 to 14 December 2026 on the Stage 3 build

**Status: the owner's rulings in chat, 7 to 14 December 2026. They are working defaults for the build; none of them
is client-confirmed.** They add no register row, change no fee, stage or date, and are not Change Requests. Where a
ruling departs from a closed board, the ruling wins and the board is not redrawn.

| Question | Ruling (the owner's, with its date) |
|---|---|
| Page loads (7 Dec) | None where the work can answer in place: forms, tabs and steps answer in place, moving between pages included; a full page load only as the fallback without script. Every tap shows at once that it is working |
| Errors on a form (7 Dec, 13 Dec) | No error summary above a form; each error under its field, as Ink text with a red icon and a red field border |
| Terms and privacy at sign-up (7 Dec, 13 Dec) | Read in a popup with two tabs; "I agree" works only after both are read to the end, and ticks the box; pressing the box opens the popup. The server still requires and records consent |
| Passwords (7 Dec, 13 Dec, 14 Dec) | At least 10 characters, judged by strength (zxcvbn score 3 or more) with "mizzey" and the account's own email, name and phone counted against; no composition rules; on registration, reset, edit account and checkout. A live four-segment meter; red for Weak, amber for Fair, green for Good and Strong (14 Dec, departs from the board's single colour). The server's score decides |
| Sign-up (13 Dec) | Email, password and consent only; the email code first, then "Complete your profile" (name and phone), which can be skipped and returns the shopper where they were going. A card with no name shows "Member since" only; no part of the email is ever shown as a name |
| The name at sign-up (14 Dec) | Required: "Complete your profile" asks for the first and last name and cannot skip them; the phone stays optional. AUTH-01 asks only for email and password, so this adds a field and departs from nothing contracted |
| The checkout's frame (14 Dec) | The secure header and no footer, as the board draws it (the footer: replaced by D-51 on 22 December) |
| Bosta (14 Dec) | The account and its mode are the owner's to settle with Bosta; nothing Bosta is switched off. Placing an order never waits on Bosta: a slow or failed courier call leaves the order placed and is retried |
| Keep me signed in (7 Dec) | On the sign-in form, unticked by default |
| My Account (7 Dec) | The Wishlist opens inside My Account; the header's account icon opens a small menu with Sign out; the first pill is "Overview"; the greeting uses the first name or a plain "Hello"; the Overview shows the section links like every inner page |
| Profile (13 Dec) | Three cards, each with its own Save; "Set a password" for an account made with Google or Apple; one switch for news |
| Delivery country (13 Dec) | Egypt only: the country is not asked |
| The address list (13 Dec) | The store keeps its own copy of the governorates, cities and districts in English and Arabic, refreshed from the courier when it answers and never emptied by a bad answer; a shopper whose area is not listed types it; the courier reads every saved address. No map pin for now |
| Pickers (14 Dec) | Governorate, city and district use the one drawn searchable picker; the browser's own list only without script. An Arabic name in the list is shown whole, without the board's regular-weight typed part, because a weight change inside an Arabic word breaks its joined letters in Safari (Arabic for sense) |
| Mobile number (14 Dec) | The "+20" stays outside the field; the field holds the number from "10", grouped 2-4-4 ("10 1699 9700", departs from the board's 3-3-4), and a typed or pasted 0, +20 or 0020 is removed as the shopper types; the server corrects the same way. Every phone field in the store, not only checkout, and only an Egyptian mobile is taken (10, 11, 12 or 15, then 8 digits), stored as one normal form, so a code can later go to it by SMS |
| The order note (14 Dec) | Where the board draws it, in the Review step, as "Order notes (optional)", shown open as drawn; cleared once an order is placed |
| The terms popup (13 Dec) | The Privacy tab shows no "I agree" until both are read; the policies carry no section numbers |
| The code row (14 Dec) | No ring after typing or after a wrong code; the ring shows only when Tab brought the focus |
| Home page styles budget (14 Dec) | Raised from 60 to 62 KB: the shared design tokens grew with the account screens (raised to 63 KB by D-45, 2026-12-20; the term pages' styles to 61 KB) |
| Placing an order (14 Dec) | The store's checks (address, delivery, payment method, terms, limits, the amount from the server) run on every placement however it arrives, with one order per attempt; no test-only way around them |
| Signing in from checkout (14 Dec) | The sign-in page returns the shopper to checkout; the guest's cart comes with them and joins any cart the account already had (CART-18); a signed-in shopper sees no choice |
| A refused code (14 Dec) | Confirm with an empty or short code turns the code boxes red and keeps the digits typed |
| Panels while scrolling (14 Dec) | The side panels stay under the header while it is tucked and scroll with the page when taller than the window |
| The terms box at Place order (14 Dec) | Place order stays live without the tick, as the board draws it (terms_unticked); pressing it shows the message at the box. The spec's "stays disabled" follows the board |
| Comments and the main line (14 Dec) | The owner's comments are worked on the side, in parallel, with their own builder and branch; the contracted Stage 3 line (checkout) never waits on them |
| Waiting buttons (14 Dec) | Every button that waits on the store shows the drawn i-dot loader named by its busy word, keeps its width and ignores a second press |

Recorded limits, not defects to fix in these slices: WooCommerce's own new-account email still greets by the
username until the order and account emails slice; the sign-up tests leave guest sessions and a few old test
accounts that share a phone on the test site, cleared by hand until a test helper does it; the address refresh runs
by schedule, so a refused courier answer leaves the last good copy in place until the next good one. The whole
checkout page carries more script than the 45 KB rule allows (our own code about 49 KB with the runtime, plus
WooCommerce's classic checkout scripts and plugins' scripts); the rule stands and the page is taken under it in the
speed review.

## 2026-12-19 - D-42: the owner's rulings of 15 to 19 December 2026 and the Order confirmed decisions

**Status: the owner's rulings in chat, 15 to 19 December 2026, and the decisions taken in the reviews of the Order
confirmed slice (#654). Working defaults for the build; none of them is client-confirmed.** They add no register row,
change no fee, stage or date, and are not Change Requests.

| Question | Ruling or decision |
|---|---|
| Order confirmed celebration (owner, 19 Dec) | The five brand dots drawn on "Option: brand dots": five of the logo's orange i-dots appear once around the disc from 500 ms and settle; off under reduced motion. No expanding outline pulse |
| Sign-in by phone number (owner, 19 Dec) | Not offered at launch: there is no text-message code. The Profile note about signing in with the phone is removed; the phone stays a contact detail |
| The footer on Order confirmed and Pay for your order (owner, 19 Dec) | To be redrawn; built in the current look until it is drawn |
| A form posted to Order confirmed from elsewhere (#654) | Answered with a 303 to the same page, so nothing is acted on from a foreign POST; the payment check reads only the stored attempts |
| The order key gate (#654) | A passed check lasts 30 minutes in the shopper's session; at most 10 tries a quarter hour; the in-place answer counts as the first full view |
| A cash order still pending or on hold (#654) | Shows the pending frame, not the paid one |
| /my-account/order-received/ (#654) | Not a page: answered with 404 |
| The price on each order line (#654) | The regular price is stored on the line when the order is placed, so the "Was" price never changes later; hidden from staff screens |
| Waiting on Continue and Apply (19 Dec) | Each checkout step's Continue and the code's Apply show the drawn i-dot loader with "Checking" or "Applying" |
| An empty code (19 Dec) | The store's own message under the field ("Enter a code."), never the browser's |

## 2026-12-19 - D-43: the name on Create an account, the Signed in hold, and the closed design

**Status: the owner's rulings in chat on 19 December 2026, and the final design round closed the same day. Working
defaults for the build; none of them is client-confirmed.** They add no register row, change no fee, stage or date,
and are not Change Requests.

| Question | Ruling or decision |
|---|---|
| Where the name is asked (owner, 19 Dec) | On Create an account itself: the first and last name, both required, printed on the card beside the form as they are typed, so the card carries the name when it is sealed and the store knows what to call the shopper. "Complete your profile" asks only for the phone (optional); only an account with no name yet (a Google account that gave none) is asked the name there. This replaces D-41's name-after-the-code |
| Signed in (owner, 19 Dec) | The card fills with the name (0 to 400 ms), holds still to 1,200 ms so the name can be read, and flies to the account entry (1,200 to 1,800 ms) |
| After the card lands (owner, 19 Dec) | It goes into the account entry (it shrinks and fades in 160 ms, the entry answers with one small bump) before the next page opens, so nothing is left over the header while the page loads |
| A field the page scrolls to (owner, 19 Dec) | Lands below the sticky header, never under it, on every page |
| The carried card (bug, #660) | Keeps its own padding and colour while it flies |
| The design (19 Dec) | The final design round is closed: every frame on the approved boards is closed and the store is built to them only. On desktop, the card through sign-up (5.3) keeps its size and only straightens after the seal; it glides to its compact size on the phone only. The footer on Order confirmed and Pay for your order is now drawn (D-42's "to be redrawn") |

## 2026-12-20 - D-44: the ERP stock exchange, the store's side, and Stage 4 order

Recorded by the main session from the owner's rulings in chat on 20 December 2026.

| Question | Ruling or decision |
|---|---|
| The stock model (Agreement Record of 12 November 2026, signed 25 November, item 2.1) | Replaces the method of ERP-01, ERP-02 and ERP-05 and the stock points of the Services Agreement section 4.5: the store keeps its own figures, the two systems exchange every stock change, the store keeps selling when the ERP is down and sends the waiting changes once it is back, and the figures are compared each night. OD-41 and 049's S-5 still govern an item routed to the ERP source |
| ERP-09 | Item 2.2 of the same record is the separate written agreement ERP-09 asks for: the store may launch on its own stock and the ERP is switched on later |
| Building the store's side now (owner, 20 Dec) | Built ahead of the ERP Integration Specification (PRE-09), against a stand-in, at the developer's risk (M-6), so only the ERP team's side is left. Off at launch, not presented as the Stage 4 ERP work and not offered for acceptance until PRE-09 is approved (specs/079) |
| Payments (owner, 20 Dec) | PayTabs stays on its sandbox on staging; Mizzey completes the buying cycle there themselves |
| Delivery (owner, 20 Dec) | Bosta moves the account from demo to live only when the store goes live, so the Bosta work is finished and proven now on the demo account |
| Analytics (owner, 20 Dec) | Last: the functions are built, and Mizzey's accounts are connected at the end |
| Decisions while closing Stages 3 and 4 (owner, 20 Dec) | The main session takes the recommended option that fits the business, the Feature Register and the earlier decisions, records it here, and reports it |

**A cash-on-delivery order lowered or cancelled before the cash is collected, the main session's decision of 20
December 2026 under the owner's governing rule to decide (recorded with D-44's "Decisions while closing Stages 3 and
4" row; no new D-number).** Such an order was never paid, so its email never says the money was refunded. A full
cancellation is titled "Your order is cancelled." and says nothing is owed; a partial one is titled "Your order was
updated.", lists each amount taken off with its date and states the new amount to pay on delivery. The cash counts as
collected once the order reaches a delivered status or Bosta records its delivery date, whichever is first. A refund
after that is a refund of money paid; amounts taken off before it stay "Taken off" rows and are not counted in the
refunded total. My Account's order status still reads only the store's delivered status, not Bosta's delivery date
(specs/077, slice 3).

## 2026-12-20 - D-45: checkout and cart, closed-design rulings

**Status: decided in the build on 20 December 2026 from the closed boards of 19 December, under the owner's word to
take the recommended option. Working defaults for the build; none of them is client-confirmed.** They add no
register row, change no fee, stage or date, and are not Change Requests.

| Question | Ruling or decision |
|---|---|
| The order key gate (spec 074 FR-015) | At most 5 email checks a quarter hour, as C1-Order-Confirmed draws it; this replaces the 10 at D-42. A stale form says "That did not work. Please try again." and does not say the email is wrong |
| The Fair hint on the password meter | "Getting there. Add a number or a symbol." everywhere the meter shows: Create an account, Profile and the offer on Order confirmed. It replaces "A longer password is stronger." |
| Good on the password meter | Three green segments, as drawn |
| A picture that fails to load | Takes the no-picture tile (C1-Components 10) at the size of the picture, as the page boards state |
| Byte budgets (19 December lines) | Home styles 63 KB, term pages 61 KB of styles and 46 KB of scripts, so the boards fit; the speed targets still gate every page |

**The terms at checkout, the owner's ruling of 20 December 2026 (recorded with D-45; it extends D-41's "Terms and
privacy at sign-up" and "The terms popup" rows, no new D-number).** The checkout's "Read the terms and conditions"
and "Read the privacy policy" links and pressing the consent box open the sign-up popup (C1-Terms-Popup): two tabs,
and I agree ticks the box only after both are read to the end. A signed-in shopper whose recorded consent matches the
current version of both pages (each page's id and last change) ticks the box directly; the links still open the
popup, and a change to either page asks for the popup again. The order keeps the consent given at Place order (the
time and both versions), and a signed-in shopper's account keeps it too. The popup's files load only on the first
press of the box or a link.

**The consent version and Pay for your order (decided in the build on 21 December 2026, recorded with D-45, no new
D-number; proposed for the owner's confirmation).** The version of the terms and of the privacy policy is read from
the page in the default language: its id and its last change. An edit to the Arabic translation alone does not ask a
shopper to agree again; an edit to the default-language page does. Pay for your order (C1-Pay-For-Order) lists only
the enabled online methods and never cash on delivery. Pay now is refused until the box is ticked, unless the order
already keeps the consent given at Place order; the server decides this, never a flag the page sends. A tick on this
page is kept on the order, and on the account when the shopper is signed in. A cash order being prepared says
"Nothing to pay here. You pay in cash when your order arrives." An order on hold says "Your payment is being
confirmed". A refunded order says "This order was refunded." Each of these offers View order. Only a cancelled order
or one past its time says it can no longer be paid and offers to order again.

## 2026-12-22 - D-46: orders admin, save for later, Arabic busy words, emails and staff page changes

**Status: decided in the build and by the owner between 20 and 22 December 2026, under the owner's word to take the
recommended option. Working defaults for the build; none of them is client-confirmed.** They add no register row,
change no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| Orders admin (spec 084, #679) | Each order shows next-step buttons taken from the status transitions; the orders list is tidier; the old Paymob plugin is removed by a documented release step. Page numbers are placed last: at the end of the courier line where there is room, otherwise on their own line. Known limits, recorded and not fixed: a sideways scroll between 783 and 1247 px, a tall bar on a phone, and the core focus ring after a mouse press |
| Save for later (spec 076) | A change request (MS-CHG-2026-028), built now alongside the Stage 3 work ahead of its paperwork (21 December). It stays a change request, and it reaches the client repository only with the stage-end release |
| Busy words in Arabic | Spelled "جاري" (never with tanween) across the store |
| Emails with pictures blocked (spec 077, #680) | Emails keep their drawn layout when pictures are blocked: fixed picture sizes and alt text, and no lazy loading in email |
| Page changes for staff (spec 071, #674) | The in-place router runs for staff with the WordPress toolbar showing. This reverses the earlier exclusion of that case |

## 2026-12-20 - D-47: Bosta status legend default

Follows the owner's rulings of 20 December 2026 (take the recommended option) and 4 November 2026 (staff run the store
from the admin screens after handover). Settles I-08 (specs/041-bosta).

| Question | Ruling or decision |
|---|---|
| The legend (I-08) | A default map from Bosta's published state codes (docs.bosta.co, "Get Shipment Status via Webhook"): 21, 22, 23, 24, 25, 30 in transit; 41 out for delivery; 45 delivered (cash: COD Collected); 10, 11, 20, 40 informational |
| Returned to business (46) | Always needs review. Bosta's page lists 46 only for Exchange, Customer return pickup and RTO, never for Send (a failed Send comes back as RTO), and its plugin stores no delivery type |
| Codes with no default | 46, 47, 48, 49, 60, 100 to 105 (returned to business, exception, terminated, cancelled, returned to stock, lost, damaged, investigation, awaiting action, archived, on hold): review, so staff look at each |
| A delivery while a review is open | It is never lost. After a failed attempt (47) alone it closes the review and applies. Behind any other review it is held, named in the review, and applied on the save where staff mark the order reviewed. Other later codes do not clear a review |
| Repeats and order of codes | A second code joins the open review, which mapping closes only when every code in it is mapped. A code Bosta sends again after staff cleared its review opens a new one; a plain save does not. A late code never moves an order back from where the carrier or staff put it |
| Known limit | With the default table no code sets Delivery Failed by itself: staff set it after a review, and the failed delivery limit (specs/070) counts only that. A parcel the courier lost or damaged (100, 101) should not be set to it |
| Staff control | The default applies while no table is saved and is shown on WooCommerce, Settings, Shipping, Carrier statuses as the starting values; once staff save the screen, their table wins entirely, a blank row included. Applied once, never backwards, never delivered without a mapping, unchanged |

## 2026-12-22 - D-48: a Change Request the owner releases may be built before its paperwork

**Status: approved by the owner on 22 December 2026.** It amends M-1 of the
constitution (version 2.1.0). It adds no register row and changes no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| May a Change Request be built before the client agrees to it? | Only when the owner releases it, at his own risk, by listing its spec under `change_requests` in `docs/scope/open-items.json` with `client_confirmed: false` |
| How is it recorded? | Its pull request is `change-request`, cites no register row and never passes as contracted work. It cannot list itself |
| What does the client owe? | Nothing. It is not delivered or charged until it is agreed in writing under MS-CHG-2026-028 |
| First entry | Save for later (spec 076), released on 21 December 2026 (D-46) |

## 2026-12-22 - D-49: launch security limits, the courier's codes, and the known limits of the Stage 3 build

**Status: decided in the build on 22 December 2026, under the owner's word to take the recommended option. Working
defaults, `client_confirmed: false`.** They add no register row and change no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| Launch security numbers (spec 070) | Every request limit has a recommended number that the store changes on WooCommerce, Limits. The numbers are sized for a new store and are reviewed after the first month of real orders |
| Email limits for the whole store (spec 070, slice 3) | Sign-in links and email change codes, 300 an hour; sign-up codes, 200 an hour. Staff are told at 80 percent |
| The order rule (spec 070 FR-007, #422) | Narrowed to cash on delivery: at most 3 open cash orders in the last 90 days for each phone number and each email. A card order is never counted and never refused by it |
| The daily security summary (spec 070, slice 6) | Sent at 08:00 for the day before, to administrators until the owner names others. An empty day sends nothing |
| A delivery the courier reports while a review is open (spec 041) | It waits for staff, and applies once when they mark the review done. A delivery after one failed attempt applies at once |
| Paying by card, how long the page stays open (spec 070, slice 5) | 20 minutes, inside the time the order holds its stock |

**Known limits, recorded and not fixed.** On a phone the cart can move sideways by 4 to 8 px for about 0.2 of a second.
The empty Wishlist words show under the "Moved" cards until the page is opened again. A screen reader on a phone may
not stay on the address notice. A card's add to cart that is still on its way when a Wishlist move lands can show the
older cart number until the next change.

## 2026-12-22 - D-50: the order confirmed moment, and the way back to saved items

**Status: decided by the owner on 22 December 2026, `client_confirmed: false`.** It adds no register row and changes no
fee, stage or date.

| Question | Ruling or decision |
|---|---|
| The order confirmed page's celebration (spec 074 FR-010) | A short burst of paper pieces from behind the mark, which falls and is gone in about two seconds. It replaces the board's "brand dots", which stayed on the page; the owner's newer word wins over the drawn option. With reduced motion there is no burst |
| Where a customer finds what they saved for later (spec 076 FR-010, change request MS-CHG-2026-028) | "Saved for later" and its number follow Wishlist in the account menu and in My Account, while there is something saved. A guest reaches the list from the cart and the mini cart |

## 2026-12-22 - D-51: presses, the checkout's footer, signing out, turned pictures and shared links

**Status: decided by the owner on 22 December 2026, the details marked "build" taken in the build under the owner's word to take
the recommended option. `client_confirmed: false`.** It adds no register row and changes no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| A press (spec 071 FR-018 to FR-024) | Every press answers at once and stays drawn while the next page is on its way. In the menu only the line marks the place, with no round ground behind it. The heart and the cart move when pressed. Moving between My Account's sections shows the section's skeleton |
| The end of the checkout (spec 074 FR-016) | Every step ends with the compact footer of Order confirmed and Pay for your order. Its Privacy and Terms open the terms popup; its other pages open a new tab, so nothing typed is left behind (build). It replaces the 14 December line "no footer" |
| Signing out (spec 069 FR-013) | A customer lands on the home page in the shopper's language |
| The staff sign-in address (spec 070 FR-001a, build) | No page, redirect or letter tells a visitor or a customer the staff address. WordPress's usual address keeps working by specs/009 FR-001 and FR-002; blocking it is the owner's switch |
| Quick Look while it loads (spec 075) | The side panel shows the same loading frame as the popup |
| The product page's photo (spec 055, a recorded gift with D-26) | A mouse over the photo shows the magnifier beside the zoom window that a press opens; the cursor is Mizzey's own magnifying glass, in both places |
| A shared product (spec 055, a recorded gift with D-26) | A sentence goes before the link: "Found this on Mizzey: " and the product's name, in the shopper's language, on WhatsApp, X, email, the phone's share sheet and Copy link. Facebook takes no words from a site |
| Pictures in Arabic (spec 066) | Banner and brand pictures turn with their words. A picture marked "Has writing" in the media library never turns |
| The language link on the checkout (spec 074 FR-018, build, a recorded gift beside NAV-02) | What the open step holds and the store does not have yet is kept in the browser's tab, for the same shopper and 15 minutes at most, and shown once on the same step in the other language. Never a password, a card field or a one-time code |
| My Account (spec 071 FR-025) | The sections open in place. No page of the account is kept in the store's page memory or asked for before it is pressed, and a page whose sign-in ended is loaded in full, whatever was typed in it (build) |
| The empty cart on a phone (SSC-07, SSC-08) | The compact header with its search button, and the tab bar, as the board draws it (C1-Cart-Phone 8) |
| Leaving while a page changes (spec 071 FR-022, build) | The page asked for last is the one that opens, in Safari too |
| Save for later's motion (spec 076, change request MS-CHG-2026-028) | The item travels as one object, as drawn. The page never scrolls by itself: what the shopper is looking at keeps its place (build) |

**Known limits, recorded and not fixed.** In Safari a full page load shows the browser's own bar, not the store's line. The
development tools name one advisory, in PHPUnit's own tree (random_compat); it is a test dependency and is not shipped.

## 2026-12-23 - D-52: the emails' design, the order the shopper reviewed, and dropped items

**Status: decided in the build on 23 December 2026, under the owner's word to take the recommended option; the lines marked
"owner" are the owner's own. `client_confirmed: false`.** They add no register row and change no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| Which emails wear the store's design (spec 077, owner) | Every email a customer gets, and the notices staff act on. About 19 rare WordPress system notices keep their plain look |
| The emails' header (spec 077, owner) | One calm band with the logo. No curve or arc |
| How an email is judged (spec 077) | As Gmail shows it on a phone, not only in a browser |
| Small pictures in an email (spec 077) | Icons and the footer logo carry a light ground with soft corners, so they stay readable when a mail app darkens the email |
| The verification code (spec 077) | The subject and the first words say it is a code, so a mail program can offer to copy it. An email cannot hold a copy button of its own |
| WordPress's "Password Changed" notice to staff | Switched off: a customer changing a password is not staff work |
| Placing an order whose total moved (spec 074 FR-004) | Place order takes only the order the shopper reviewed. When a price, an item, a discount or the delivery cost changed since, nothing is placed, the page says "Your order changed." and shows it, and the next press places that |
| The delivery address in that check | Left out: WooCommerce rewrites address text, and a shopper who changed nothing would be refused |
| An item the store dropped from a cart (spec 072) | Said once, on the cart or the checkout, in the language being read. A name is given only while the store still shows the product |
| Long product names in a message | Two lines, from 60 characters. In Arabic the verb before the name stays on its first line |
| The password check's speed (spec 068) | The scorer looks each piece of a password up once. The rule and its verdicts did not change |

**Known limits, recorded and not fixed.** In Gmail on a phone some total labels take two or three lines, and Outlook on a computer
shows the phone's paddings. When the answer that names a dropped item is lost on the way, the next press still says the order
changed, but not which item.

## 2026-12-24 - D-53: three staging releases, the shipped versions as a test site, and the refresh that waits

**Status: the order of the releases is the owner's (23 December 2026); the rest was decided in the build.
`client_confirmed: false`.** It adds no register row and changes no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| When staging is updated (owner) | Three times: with Stage 3, then with the owner's three requests of 23 December, then with Stage 4 |
| Which WordPress and WooCommerce the tests run on | The local sites follow the newest versions. A third local site runs the exact versions the release ships (WordPress 7.1.4, WooCommerce 11.1.0), with InnoDB tables as on staging. Which versions go live is decided at go-live and tested there first |
| A plus pressed while a page shown again by Back refreshes itself (spec 071) | The refresh waits until the card is answered, then asks for the page again, so neither the press nor the header's count is lost. When that second answer does not come, the page on screen stays |

**Known limit, recorded and not fixed.** A shopper who keeps adding from card after card for 15 seconds while that refresh
waits gets the page loaded in full, as for any page that takes that long.
