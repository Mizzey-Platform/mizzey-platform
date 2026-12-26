# Feature Specification: the store's own stock, a stock sheet and items put back from orders

**Feature Branch**: `093-own-stock-sheet-and-returns`

**Created**: 2026-12-25

**Status**: Draft

**Work type**: requirement

**PBI**: the rows stay where they are owned: #318 (ADM-73, ADM-74, ADM-75, ADM-77, ADM-149), #320 (MIG-14), #315
(ERP-06), #316 (ERP-07), #292 (RET-08), #293 (ADM-124), #278 (ADM-159). This spec moves no row and adds no order
status, move or role.

**Input**: the store launches on its own stock (D-44). An item never given a figure holds 0 and sells nothing, and
staff can give a figure only one product or variation at a time, so about 1,500 products cannot be given their first
figure, or counted later, in any practical way. Nothing puts stock back after a refund or when a parcel comes back,
while the refund panel shows a ticked "Restock refunded items" box that does nothing. Checked against the code on 25
December 2026 by reading only; nothing was run on a site.

**Timing (M-6)**: five of the traced rows have no stage of their own in the register: it reads "Per PRE-09", written "-"
in the trace below. Their contractual stage does not move. The
work is built now, for items on the store's own stock only, because the store launches on that stock.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| MIG-14 | P1-E | S1 | Stock quantity at the initial load, into your ERP or the store as PRE-09 settles |
| ADM-73 | P1-E | - | Stock adjustments with reason and user recorded |
| ADM-74 | P1-E | - | Low stock threshold, per SKU or global |
| ADM-75 | P1-E | - | Low and out-of-stock alerts |
| ADM-77 | P1-E | - | Bulk stock import |
| ADM-149 | P1-E | - | Bulk stock change across a selection |
| ERP-06 | P1-E | S1 | Stock is restored in your ERP when a payment fails or an order is cancelled ...; parcels returned after dispatch are received in your ERP |
| ERP-07 | P1-E | S1 | How stock appears in, and is changed through, the store admin (Part One 1.7) |
| RET-08 | P1-L | S1 | Refund, full or partial, recorded from the standard WooCommerce order screen ... |
| ADM-124 | P1 | S1 | Record a refund, full or partial, with its payment reference, from the standard order screen (RET-08) |
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |
| ROLE-07 | P1 | S1 | Admin: products, orders, customers, offers, integrations, users |
| ROLE-08 | P1 | S1 | Owner / Super Admin: full access including roles, sensitive settings, audit logs |

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| RET-05, RET-07, RET-09 | P2 | Not owed and not built: no pickup arrangement, no disposition (return to stock, damaged, discard) and no return analytics. Putting a quantity back is a stock adjustment (ADM-73); it asks for no disposition and keeps none |
| RET-06 | DEF | Not built: no receipt or condition record. The order note of a put-back names quantities only |
| ADM-76 | P2 | No inventory transaction log screen. The history stays the last changes on the product (specs/049) |
| ADM-71 | P1-E | Reserved stock. The sheet prints what open orders hold as a help for counting; it is not a reserved-stock report |
| BR-007 | P1 | A cancelled or failed order releases its stock: built in specs/019. Its release must never repeat a put-back (FR-017) |
| ERP-09 | OUT | The separate written agreement it asks for exists (D-44, item 2.2 of the Agreement Record): the store may launch on its own stock |
| PLP-03, PDP-06, CART-10 | P1 | Shoppers never see a stock figure (`StockFigures`). Nothing here prints one outside wp-admin |
| ORD-13, ADM-87 | P1 | specs/087 AC-8 stays true: no status change puts stock back. A put-back is a separate act by staff |
| PAY-17 | P1 | A refund recorded from the provider's notice (`PaymentGate::dashboardRefund`) puts nothing back |

## How the "per PRE-09" rows are treated

MIG-14, ADM-73, ADM-74, ADM-75, ADM-77 and ADM-149 are P1-E. The ERP Integration Specification (PRE-09) decides
whether each task is done in the ERP or in the store, and it is not approved. Until then:

- each is built for an item on the store's own stock only, the way specs/049 built ADM-73. For an item on the ERP
  source every one of them is refused or not offered, as today;
- every criterion that cites one is `pending PRE-09` (M-3), is not offered for acceptance, and chooses no ERP
  mechanism. A change reaches the ERP only through the existing queue of specs/079, as a staff adjustment;
- if PRE-09 later places a task in the ERP, the store's screen for it stays for items on the store's own stock.

## Open contract items

- PRE-09: whether a returned piece has its own message to the ERP. Until it says so, a put-back is queued as an
  adjustment with its reason (FR-018).
- PRE-09: where the first figures are loaded once the ERP is on (MIG-14). At launch they are loaded in the store.
- No open contradiction in `docs/scope/open-items.json` touches a traced row.

## What was found (read on 25 December 2026)

| # | Where | What happens |
|---|---|---|
| F-1 | `mizzey-site/src/Stock/StockSourceAdmin.php:232-280` | The only way staff set a figure: one product or variation, one save, with a reason |
| F-2 | `Stock/StockWriteGuard.php:79-97`, `:549-576` | Quick edit, bulk edit, the CSV importer, the REST API and WP-CLI are refused on purpose. This stays |
| F-3 | `Catalogue/Import/CatalogueLoad.php`, t86 | The catalogue load writes no stock |
| F-4 | `Stock/StoreStockSource.php:403-411` | An item whose stock is not counted yet reads 0 and sells nothing |
| F-5 | `Stock/LocalStockWriters.php:29`; WooCommerce `html-order-items.php:352-357` | `woocommerce_can_restock_refunded_items` is false, yet the refund panel prints "Restock refunded items", ticked by default. Ticked or not, nothing happens |
| F-6 | `Orders/NextSteps.php:110-115` | On Delivery Failed staff are told to "correct its stock figure by hand" |
| F-7 | `Checkout/OrderStock.php:157-164`, `:668-702` | A cancelled or failed order gives back each line's whole quantity, once. A partial refund leaves the line's quantity as it was, so a later cancellation would give back pieces already put back |
| F-8 | `Payments/PaymentGate.php:337-346` | The provider's refund notice calls `wc_create_refund` with `restock_items` false and no lines |
| F-9 | `Stock/Erp/OutgoingPlan.php:33-49` | A staff change goes to the ERP as an adjustment; a change giving stock back under an order key goes as a restoration of that line's sale, with a reason read from the order's status |
| F-10 | `Catalogue/Import/Workbook.php`, `ExportReader.php` | A reader for `.xlsx` and delimited text exists. It was written for a trusted command-line run: no size limit, the encoding and delimiter are declared, never detected, and every tab must carry one header. There is no workbook writer |

### Low-stock and out-of-stock alerts today (ADM-74, ADM-75)

None fires on the store's own stock. `StoreStockSource::write` (`:339-351`) changes the figure with
`wc_update_product_stock`, which raises `woocommerce_product_set_stock` only. WooCommerce 11.1 raises
`woocommerce_low_stock` and `woocommerce_no_stock` in two places: `wc_trigger_stock_change_notifications`, inside its
own order reduction, which `LocalStockWriters` switches off; and `wc_trigger_stock_change_actions`, which nothing
calls. The staff emails exist and work when those actions are raised (`Emails/StaffNotices.php:60-61`, specs/077;
t192 raises them by hand). The dashboard's low and out-of-stock counts work (specs/035), on the store-wide amount
only. The per-item amount cannot be set: `assets/admin-stock.js` hides and disables `_low_stock_amount`. Slice 4.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Permitted staff download a sheet of the items on the store's own stock, all of them, one category or a selection made on the products list, with each item's figure | ADM-77, ADM-149 | pending PRE-09 |
| AC-2 | An uploaded sheet changes nothing until staff apply it. Before that they see every row that will change, from what to what, and every row that will not, with the reason | ADM-77, ERP-07 | pending PRE-09 |
| AC-3 | An applied sheet sets each item's figure once, through the stock adapter, with the reason typed and the user in the item's stock history. The same screen gives the first figures and every later count | MIG-14, ADM-73, ADM-77, ADM-149 | pending PRE-09 |
| AC-4 | A count applied after sales were made keeps those sales: the figure becomes the count less what was sold since the count started | ADM-77 | pending PRE-09 |
| AC-5 | An apply that stopped is continued without changing any item twice; the same sheet uploaded again changes nothing; an applied sheet can be undone without losing the sales made since | ADM-73, ADM-77 | pending PRE-09 |
| AC-6 | No sheet and no put-back changes an item on the ERP source | ERP-07 | pending PRE-09 |
| AC-7 | On the refund panel the box that puts items back is offered only when it will do so, is unticked until staff tick it, and says how many pieces can go back. No control on the panel does nothing | RET-08, ADM-124, ADM-159 | provisional |
| AC-8 | With the box ticked, the refunded quantity of each item on the store's own stock is put back once, with the user and the refund in the item's stock history and on the order | ADM-73, ERP-06 | pending PRE-09 |
| AC-9 | On an order whose parcel came back, staff put the returned items back in stock with one button, once, with the user in the stock history and on the order | ADM-73, ERP-06 | pending PRE-09 |
| AC-10 | Across a cancellation, any number of refunds and a returned parcel, an order never puts back more of an item than it took | ADM-73, ERP-06 | pending PRE-09 |
| AC-11 | A refund recorded from the payment provider's notice, a refund through the REST API and a change of order status put nothing back | RET-08, ADM-124 | provisional |
| AC-12 | Only staff holding the permission use the stock sheet, and only staff who may refund or edit orders put items back; every request is checked on the server | ROLE-07, ROLE-08 | provisional |
| AC-13 | When a sale takes an item on the store's own stock down to its low stock amount or to nothing, the staff alert is sent once; the amount is the store's, or the item's own where one is set | ADM-74, ADM-75 | pending PRE-09 |

Provisional until checked on staging through real browser requests and accepted under MS-UAT-2026-027. The pending
criteria wait for PRE-09 as well.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - The first figures (Priority: High)

1. **Given** 1,500 products with no figure, **When** I download the sheet, type a number beside 900 of them and upload
   it, **Then** the preview says 900 will get their first figure and 600 are left as they are, and nothing has changed.
2. **Given** that preview, **When** I type the reason "Opening stock" and apply, **Then** a bar counts to 900 without
   the page loading again, each product is in stock at its number in both languages, and its history shows the
   change, the reason and my name (AC-2, AC-3).

### User Story 2 - A count while the shop sells (Priority: High)

1. **Given** an item at 12, counted as 10 at noon, and two sold at one o'clock, **When** I upload the sheet at two
   with "Counting started" at noon, **Then** the preview reads "10 counted, 2 sold since, becomes 8" (AC-4).
2. **Given** the apply stops at row 400 of 1,500, **When** I open the screen again, **Then** it offers Continue and
   Undo, and Continue changes rows 401 onwards only (AC-5).
3. **Given** the sheet was wrong, **When** I press Undo, **Then** each item moves back by what the sheet changed, and
   a sale made since stays taken off.

### User Story 3 - Items coming back (Priority: High)

1. **Given** a Delivered order of 3 pieces on the store's own stock, **When** I refund 1 and tick "Put the refunded
   items back in stock", **Then** the figure rises by 1 and the order note names the item, the quantity and me (AC-8).
2. **Given** that order, **When** I refund 1 more without the tick, **Then** nothing is put back, and the panel
   offers 1: the order holds 2, and one piece is left to refund (AC-7).
3. **Given** a Delivery Failed order, **When** I press "Put returned items back in stock" and confirm, **Then** its
   pieces are back, the button is gone, and a later refund of the same order offers nothing to put back (AC-9, AC-10).
4. **Given** an order of ERP items only, **Then** the refund panel has no such box and the order has no such button
   (AC-6).

### Edge Cases

- **Blank and zero.** A blank Counted cell leaves the item as it is. A 0 sets it to nothing; the preview counts these
  apart ("Will be set to 0") so a column emptied by mistake is seen before it is applied.
- **Numbers.** Arabic-Indic and Persian digits are read as digits; spaces around are dropped; "10.0" is 10. A minus,
  a fraction, a comma, text or more than 999999 is a bad row, named with its line.
- **The same SKU twice in one sheet.** Neither row is applied, even when the numbers agree.
- **A SKU the store does not hold**, or one typed as a number in Excel so its leading zeros went: listed as unknown.
- **Variations.** Each variation with its own SKU is a row. A variation whose stock is kept on its product is not a
  row; the product is. A variable product whose variations keep their own stock is not a row.
- **Translations.** One row per item: the SKU resolves to the stock identity (specs/012), and the figure is written
  to every language record, as every change is (specs/049).
- **No SKU.** The item cannot be in a sheet. The screen says how many there are and lists them; they are set on the
  product, or given a SKU first.
- **An item switched to the ERP between the preview and the apply.** Skipped at apply, and reported.
- **A staff change, another sheet or the ERP's feed changed the item after the count started.** That figure is
  newer than the count: the row is skipped and reported.
- **More sold since the count than counted.** The figure becomes 0 and the row is marked for a recount.
- **Refund with no quantity** (an amount only), or of shipping or a fee: nothing to put back. With the box ticked, an
  order note says so (FR-020).
- **An order cancelled before dispatch.** Its stock came back at the cancellation, so nothing is offered.
- **A refund deleted afterwards.** What it put back stays; see Known limits.

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| Bulk stock import | WooCommerce's product CSV importer | Refused on purpose (specs/026): it writes stock fields directly, past the adapter, with no reason, no key and no ledger row. Recorded gap: the stock sheet |
| Restock on refund | `wc_restock_refunded_items` | Switched off (specs/018): it writes the stock field directly and counts per order item, not against what the order took. The panel's own box and its posted flag are reused; the write is ours |
| Low and out-of-stock emails | WooCommerce's notices, already styled by specs/077 | Never raised on the store's own stock (see above). Only the trigger is added |
| Per-item low stock amount | WooCommerce's `_low_stock_amount` and `wc_get_low_stock_amount` | The field is hidden with the locked stock fields. One field on our own panel writes the same value |
| Reading a sheet | `Catalogue\Import\Workbook` and `ExportReader` | No limits and no detection (F-10). Limits are added in front; the readers are not changed |

## Requirements

### Functional Requirements

**The stock sheet**

- **FR-001 The screen.** "Stock sheet" under Products, for staff holding `mizzey_stock_sheet`. It has three parts:
  Download, Upload, and the last sheet with its result. English only (ADM-159).
- **FR-002 The download.** An `.xlsx` file, one row per item on the store's own stock: SKU, Product (name and
  variation), Stock now (blank when the item has no figure yet), Held for open orders, Counted (blank). All items, one
  category, or the products ticked on the products list (a bulk action, "Download stock sheet", which changes
  nothing). Items on the ERP source, items with no SKU, and virtual, grouped and external products are left out and
  counted on the screen. Every text cell is written as text, so Excel keeps a SKU's leading zeros and never runs a
  cell as a formula. On a server with no zip support the file is CSV in UTF-8 with a byte-order mark, and a cell that
  starts with `=`, `+`, `-`, `@`, a tab or a line break gets a leading apostrophe (AC-1).
- **FR-003 What the number means.** Counted is the pieces free to sell: on the shelf, not packed and not put aside
  for an order. Held for open orders is what orders not yet Shipped hold of the item at the download, read from their
  reservation records, so staff who count a whole shelf know how many to leave out. The screen says this in two lines
  above the upload.
- **FR-004 The upload.** `.xlsx`, or `.csv` separated by a comma, a semicolon or a tab. Only two columns are read, by
  their header: `SKU`, and `Counted` (or `Quantity`); any other column is ignored, so a sheet of two columns made by
  hand works. At most 2 MB and 5,000 rows; a workbook whose parts unpack to more than 25 MB is refused. The file is
  read from PHP's upload and is never kept, in the media library or anywhere else; the rows are kept in a table.
- **FR-005 Counting started.** The upload asks "When did counting start?", a date and time, filled in with the time
  of this user's last download. Not in the future and not more than 7 days ago. After each download the field takes
  that download's time, by the store's clock and with no page load. A time the person typed is kept: the page says so
  beside the field, with the time of the download and a button that uses it.
- **FR-006 The check.** Each row is one of: will change, first figure, will be set to 0, no change, or not applied
  (blank, unknown SKU, bad number, repeated SKU, on the ERP source, stock kept on its product, has variations, not a
  stocked product, changed by staff since the count). Nothing is written to stock (AC-2).
- **FR-007 The preview.** The counts of each kind, then the rows, 50 to a page, each with its line in the file, SKU,
  product, the figure now, what was counted, what was sold or given back since the count started, and the figure it
  becomes. The rows not applied come first. On a narrow screen this table and the result's scroll inside a box of their
  own, which the keyboard reaches; the page itself never scrolls sideways.
- **FR-008 Apply.** Needs a reason of at least three characters and a tick that the preview was read. Each row is
  applied by `StoreStockSource::count` (FR-010) under the key `sheet-{sheet id}-{stock record}`, origin staff, reason
  "Stock sheet: " and the reason typed, and the user. The figure is worked out again at that moment, not taken from
  the preview (AC-3). A refusal is announced and shown below the button, which keeps the focus and does not move.
- **FR-009 Batches.** The check runs 200 rows a request and the apply 50, each request stopping after 10 seconds of
  work and answering how far it is. The page asks for the next batch by itself and shows a bar and a count; nothing
  loads again. With scripts off, a button applies the next batch.
- **FR-010 A count against sales.** `StoreStockSource::count`, inside the lock every change of the item takes:
  finishes any unfinished change first; skips the row when a staff, sheet, switch or feed change of the item is newer
  than the count; otherwise sets the figure to the count plus every order change (a sale, a release, a put-back)
  recorded after the count started, never below 0. One ledger row, once per key (AC-4). A put-back counts as an order
  change although staff made it, the changes of an undone sheet and of its undo are not looked at, and every row is
  skipped when the whole store's stock source was switched after the count started.
- **FR-011 One sheet at a time.** While a sheet is checked, waiting or part applied, no other can be uploaded; the
  screen names who started it and offers Continue, Undo what was applied, or Stop here and keep what was applied. A
  sheet not applied yet offers Discard instead. Both ask first, in place, and say what stays applied; neither can be
  pressed while rows are being applied, and the server refuses a plain discard of a part applied sheet: stopping half
  way is asked for by that name. An unapplied sheet is discarded after 24 hours. Two requests for the same batch change nothing twice: the key decides (AC-5).
  A request that finds another one working on the sheet changes nothing, and is told so and to try again in a moment.
- **FR-012 The same sheet twice.** A file with the same contents and the same counting time as an applied sheet is
  refused, naming who applied it and when. Retyped into a new file it changes nothing either, since every item then
  carries a newer sheet change (FR-010) (AC-5). The same rows with another counting time are not refused, since a true
  recount can be identical: the checked sheet warns, naming who applied the earlier one, when, and its counting time.
- **FR-013 Undo.** For 7 days the last applied or part applied sheet can be undone by staff holding the permission.
  Each applied row moves back by what the sheet changed, under `sheet-{sheet id}-undo-{stock record}`, so sales made
  since stay taken off. A row whose item has a newer staff or sheet figure is left; one that would go below 0 stops
  at 0. Both are listed (AC-5). When some rows could not be undone, the sheet stays stopped and Undo is offered again,
  for those rows only.
- **FR-014 The result.** Applied, skipped and failed counts, who, when, the file's name and the reason, with the
  rows that were skipped or failed. After an undo it also counts the applied rows that had changed nothing, so had
  nothing to undo. The last five sheets are kept; no log screen is built (ADM-76).

**Items put back from an order**

- **FR-015 What an order still holds.** The order's reservation record (`OrderStock::RECORD`) gains, per line, the
  quantity put back. What a line holds is its reserved quantity less that, never below 0. A put-back is offered for
  a line only when its reserve went to the store's own stock, it is reserved with nothing unanswered, the item reads
  the store's own stock now, and it holds at least 1 (AC-6, AC-10).
- **FR-016 Putting back.** `OrderStock::putBack`, under the order's lock, on the order as stored: the quantity and
  its key are written to the record before the change is sent, as a resize is, so one a crash cut short is finished
  and never repeated. The change is `StoreStockSource::move`, origin staff, with the user and a reason naming the
  order ("Returned from order 1234, refund 567" or "... returned parcel"). Keys:
  `order-{id}-item-{item}-g{generation}-back-{refund id}` and `...-back-parcel`. An order note names each item and
  quantity, and each line left out with why (AC-8, AC-9). An item whose stock is busy, or that gives no answer, stays
  on the record and the background retry finishes it, with a note naming the member of staff. Each send reads again
  whether the item is still on the store's own stock: one moved to the ERP meanwhile is not written.
- **FR-017 Never twice.** A release, an undo and a smaller line give back what the line holds (FR-015), not its
  whole quantity. So: put back 1 of 3 on a refund, then cancel, gives back 2; a line released by a cancellation holds
  0 and offers nothing; a parcel put back leaves nothing for a later refund (AC-10). Once the
  parcel button was used, no line of the order can be put back by a refund, whatever staff left out of the parcel: a
  piece left out as damaged stays out. The panel's row is absent, and a ticked refund sent all the same puts nothing
  back and notes "the returned parcel was already handled". No later release gives that piece back either: Delivery
  Failed may only move to Refunded and Refunded to nothing (`StatusModel`), and neither move releases stock.
- **FR-018 The ERP.** A put-back is a staff change in the ledger, so with the exchange on (specs/079) it is queued as
  an adjustment with its reason and user, and `OutgoingPlan` is not changed. The line's later release is a
  restoration of the smaller quantity, so the ERP's sum stays right.
- **FR-019 The refund panel.** `woocommerce_restock_refunded_items` answers false, so the box starts unticked. A
  script on the order screen renames the row "Put the refunded items back in stock", adds "Only pieces that are back
  with you and fit to sell. Up to %d can go back." in a row of its own under the box, and removes both rows
  when no line can be put back. The number is, line by line, the smaller of what can go back and what is left to
  refund; it does not follow the quantities being typed.
  `woocommerce_can_restock_refunded_items` stays false: WooCommerce's own restock stays off (AC-7).
- **FR-020 The refund.** On `woocommerce_refund_created`, when the refund came from the order screen's own refund
  request with the box ticked, by a signed-in user holding `mizzey_refund_orders`, each product line's refunded
  quantity is put back, up to what the line holds. A failure to put back never undoes the refund: the note says the
  item was not put back and why. A ticked refund with no item quantity leaves the note "Nothing was put back in
  stock: no item quantity was refunded." (AC-8).
- **FR-021 Not by itself.** Nothing is put back for a refund made with no signed-in user (the provider's notice),
  through the REST API whatever `api_restock` says, by WooCommerce's own full refund on a status change, or by any
  status change (AC-11).
- **FR-022 The returned parcel.** On an order that has entered Delivery Failed, in that status or Refunded after
  it, the Next step area lists each line that can be put back with a number field filled with what it holds, and one
  button, "Put returned items back in stock". Staff may lower a number for pieces that are not fit to sell; no reason
  or condition is asked. It asks to confirm, answers in place, and is used once: the order keeps who and when, and
  the button does not show again; the screen then reads "Returned parcel handled on (date) at (time) by (name)". While
  it sends, the button says "Putting back..." and cannot be pressed. An error looks like one and is announced as an
  alert; the next send clears it. With every number at 0 it says "Enter at least 1 for an item." at once and sends
  nothing. The answer takes the focus, with the admin's focus look for a keyboard only. It needs `edit_shop_orders`
  on that order (AC-9).
- **FR-023 The line on the order.** The Delivery Failed note of specs/087 FR-012 ends: "For an item on the store's
  own stock, use Put returned items back in stock below when the parcel is with you." in place of "correct its stock
  figure by hand". The rest of that note stands. The sentence is a paragraph of its own, and is
  gone once the returned parcel was handled.

**Alerts**

- **FR-024 The trigger.** A change of origin order that lowers the figure of an item on the store's own stock notes a
  crossing: "out" when the figure went to or below the out-of-stock amount, else "low" when it went to or below the
  item's low stock amount. When the whole reservation has succeeded and the order's lock is let go, one background
  action is queued for each item and kind, unless the same one already waits. A refused reservation queues none. A
  sale an earlier request left unfinished queues its alert when it is completed. When the action runs it reads the
  figure again: "out" raises `woocommerce_no_stock` only if the figure is still at or below the out-of-stock amount,
  "low" raises `woocommerce_low_stock` only if it is still at or below the low amount and above the out-of-stock
  amount, and neither for an item now on the ERP source. Each names the item's source-language product. WooCommerce's
  own switches and recipient still decide. No email is sent inside a shopper's request; an alert that cannot be
  queued or sent is logged and never touches the sale. A sheet or a staff change raises none: staff made it and the
  result lists it (AC-13).
- **FR-025 The item's own amount.** For an item on the store's own stock, the stock panel of specs/049 gains "Low
  stock alert at", blank for the store-wide amount, saved to WooCommerce's `_low_stock_amount` (AC-13). A wrong
  number is refused by the server, with a message that says why. The same
  amount decides when shoppers read "Only a few left", and the field's help text says so.

**For all of it**

- **FR-026 Permission.** `mizzey_stock_sheet` is given once to the Administrator and the Shop manager, as
  `RefundCapability` gives its own; a later removal by the owner is kept. Every request of the screen (download,
  upload, check, apply, undo, discard) checks it and its own nonce (AC-12).
- **FR-027 No figure for shoppers.** No figure is printed or answered outside wp-admin and its signed-in requests.
  t139 stays green.
- **FR-028 Third-party files.** No file of WooCommerce or any plugin is edited.

## Admin design

Admin design is outside the design scope (owner, 2 December 2026). The screen uses the WordPress admin's own
tables, notices, fields and progress bar. No board exists and none is drawn.

## Decisions taken

Decided here with the recommended option, under the owner's standing instruction of 20 December 2026. Each may be
overruled by the owner.

| # | Decision | Reason |
|---|---|---|
| D-1 | One screen for the first load and every count | One thing to learn, one writer, one history |
| D-2 | The number counted is what is free to sell | It is what the store's figure means: reserved pieces are already taken off at placement (specs/019). A count of the whole shelf would add them back and sell them twice |
| D-3 | A count is dated by when counting started, and sales after it are taken off | It needs one answer from staff and no pause in selling. A sale that falls during the count can only make the figure lower than the truth, never higher |
| D-4 | A blank cell changes nothing; 0 must be typed | A half-filled sheet is the normal first load. A blank that meant 0 would close hundreds of products by accident |
| D-5 | A newer staff or sheet figure beats an older count | The person who set it saw the shelf later |
| D-6 | Undo moves each item back by the sheet's own change, not to its old figure | Sales made since stay sold |
| D-7 | One sheet at a time for the whole store | Two counts of one item cannot both be right, and a small team does not need two |
| D-8 | Download as `.xlsx`, upload `.xlsx` or `.csv` | Excel damages a SKU in CSV (leading zeros, long numbers), and a workbook cell cannot inject a formula. A small writer is added; the reader exists |
| D-9 | The restock box starts unticked | A refund is often made before the goods are back, or for goods that never come back. Stock that is not there gets sold |
| D-10 | The limit is what the order took, kept on the order's own record | One number covers a cancellation, every refund and the parcel, on any path and in any order |
| D-11 | A put-back goes to the ERP as an adjustment | It needs no new message and chooses nothing PRE-09 has not settled; the sums stay right |
| D-12 | The parcel button works once, with a number per line that staff may lower | A parcel is received once. Lowering a number covers damaged pieces without a disposition record (RET-07) |
| D-13 | The REST refund route puts nothing back | An outside system would restock by default (`api_restock` is true unless sent false) with nobody looking at the goods |
| D-14 | Alerts fire for sales only, once per crossing | A sheet that sets 300 items to 0 must not send 300 emails; staff who made the change saw it |
| D-15 | A permission of its own for the sheet | A role that may edit product text does not thereby change 1,500 figures |
| D-16 | Site scenarios t197, t198 and t199 | t195 is the highest on main and t196 belongs to specs/092 on its branch |

## Notes

- **Earlier specs changed.** specs/087 D-8 and its "Future" row for a parcel received back, and the specs/079 edge
  case "Refunds do not restock in the store", are replaced for items on the store's own stock. specs/087 AC-8 holds.
- **Questions, with the default taken:**
  - How does the team count: only what is free to sell, or everything on the shelf? Default: free to sell (D-2).
  - Should the restock box start ticked? Default: unticked (D-9).
  - Who may use the stock sheet? Default: Administrator and Shop manager (FR-026).
  - How long may a sheet be undone? Default: 7 days, the last sheet only.
- **Seen, not changed:** a Delivery Failed cash order stays in the dashboard's "Orders requiring action" (specs/035)
  after its parcel is put back. The dashboard's low stock count uses the store-wide amount only.

## Optional safeguards (not owed)

None.

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| Disposition of a returned item, its condition, return pickup, return analytics | RET-07, RET-05, RET-09 (P2); RET-06 (DEF) |
| A screen of every stock change | ADM-76 (P2) |
| A count of the whole shelf, with the store taking off what open orders hold | Not requested; see D-2 |
| Taking a put-back out again when its refund is deleted | Not requested |
| Stock sheets for items on the ERP source | PRE-09 |

## Success Criteria

- **SC-001**: 1,500 rows are checked and applied on the staging server with no request longer than 15 seconds.
- **SC-002**: For every order in the tests, the pieces given back by all paths together never exceed the pieces taken.
- **SC-003**: No control on the refund panel or the order screen offers a stock change that does not happen.
- **SC-004**: No page or answer a shopper can reach holds a stock figure after any slice.

## Delivery stage

Contractual stage: S1 for MIG-14, ERP-06, ERP-07, RET-08, ADM-124, ADM-159, ROLE-07 and ROLE-08; "Per PRE-09" for
ADM-73, ADM-74, ADM-75, ADM-77 and ADM-149. Engineering timing: Stage 4, December 2026, on specs/012, 018, 019, 026,
049, 079 and 087.

## Slices

Each slice is one pull request by one builder, test first. Unit tests use the PHP harness pattern of `tools/tests`
(`test_order_next_steps.py` is the model). Every slice ends with the guards, the review, and a check through real
browser requests as Administrator and as Shop manager (#246). Slices 1 and 2 follow each other; slice 3 touches other
files and may run beside them; slice 4 follows slice 2 (`StoreStockSource.php`). Each new class file is required in
`mizzey-site.php` (`test_class_files_loaded.py`).

### Slice 1: the sheet, read and checked, nothing written

Criteria: AC-1, AC-2, AC-6, AC-12. FR-001 to FR-007, FR-009 (the check), FR-026 to FR-028.

Files: `mizzey-site/src/Stock/Sheet/StockSheetScreen.php`, `SheetFile.php` (limits, reading through `Workbook` and
its own CSV read, the `.xlsx` writer), `SheetRows.php` (the two tables and the row kinds),
`mizzey-site/src/Roles/StockSheetCapability.php`, `mizzey-site/assets/stock-sheet.js`, `mizzey-site.php`,
`tools/tests/test_stock_sheet.py`, `mizzey-site/tests/integration/t197-stock-sheet.php` part A.

- Unit (harness): a number cell in Latin, Arabic-Indic and Persian digits, with spaces, as "10.0", blank and 0; each
  bad number; the header found in any case and any column order; comma, semicolon and tab; a file over each limit;
  the apostrophe guard in CSV; a written workbook read back by `Workbook` with a SKU of leading zeros and a name
  starting with `=` unchanged.
- Site (t197 A, over HTTP): a Shop manager downloads all, one category and a selection; a user without the permission
  gets 403 on the screen and on each request; an upload with one row of every kind of FR-006 is checked and each kind
  is counted; a variation on its product's stock, an Arabic record's SKU and an ERP item land where the edge cases
  say; every stock figure and the ledger are the same before and after.
- Pins: t67 (no local writer), t86 (the load writes no stock), t88, t139.

Run: `python -m unittest tools.tests.test_stock_sheet`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../app/wp --only t197`.

### Slice 2: apply, continue, undo

Criteria: AC-3, AC-4, AC-5. FR-008 to FR-014.

Files: `mizzey-site/src/Stock/StoreStockSource.php` (`count`), `mizzey-site/src/Stock/Sheet/SheetApply.php`,
`StockSheetScreen.php`, `stock-sheet.js`, `tools/tests/test_stock_sheet.py`, t197 part B.

- Site (t197 B): the first load of User Story 1, read back in both languages with reason and user in the history;
  the noon count of User Story 2 with a real order placed after the counting time; an order cancelled after it (the
  release is added); more sold than counted; a staff change after the counting time skips the row; the same batch
  sent twice and two batches at once change each item once; an apply cut after one batch is continued; a second
  upload is refused while one is open; the same file again is refused; Undo after a sale leaves the sale taken off;
  an item switched to the ERP before the apply is skipped; with the ERP exchange on, each applied row queues one
  adjustment and an undo one more.
- Pins: t88 (set, move, once per key), t168 (what is queued), t102, t60.

### Slice 3: items put back from an order

Criteria: AC-6 to AC-12. FR-015 to FR-023, FR-027.

Files: `mizzey-site/src/Checkout/OrderStock.php` (what a line holds, `putBack`, the release and resize amounts),
`mizzey-site/src/Orders/StockPutBack.php` (the refund hook, the panel's filter, the parcel form and its request),
`mizzey-site/src/Orders/NextSteps.php` (one sentence), `mizzey-site/assets/order-put-back.js`,
`mizzey-site/assets/admin-plugin-styles.css`, `mizzey-site.php`, `mizzey-site/tests/browser/order-put-back-unit.cjs`,
`tools/tests/test_stock_put_back.py`, `tools/tests/test_order_admin_fixes.py` (the sentence),
`mizzey-site/tests/integration/t198-stock-put-back.php`, t194 part A (the sentence).

- Unit (harness): what a line holds for each state of the record; the quantity put back for a refund of less, the
  same and more than the line holds; the keys; the release amount after a put-back.
- Site (t198, over HTTP for the refund request and the parcel request): the three steps of User Story 3; refund with
  the tick, then cancel a Preparing order, gives back the rest only; cancel, then refund, offers nothing; refund,
  put back, refund again; the parcel, then a refund; a refund, then the parcel; the provider's notice
  (`_fake_payment_provider.php`) and a REST refund with `api_restock` true put nothing back; a user without
  `mizzey_refund_orders` cannot; an ERP line is left out and named in the note; the same refund request sent twice
  puts back once; the parcel request sent twice puts back once; the ledger row carries the user and the reason.
- Pins: t69 (every refund path, unchanged), t194 (no stock change on Delivery Failed; its sentence changes), t60
  (WooCommerce's own restock stays off, line 120), t88, t70, t181, t168, t165, t167.

### Slice 4: alerts on the store's own stock

Criteria: AC-13. FR-024, FR-025.

Files: `mizzey-site/src/Stock/StoreStockSource.php` (the figure before and after, noted once the change is done),
`mizzey-site/src/Checkout/OrderStock.php` (the alerts wait for the order's lock and its success),
`mizzey-site/src/Stock/StockAlerts.php`, `mizzey-site/src/Stock/StockSourceAdmin.php` (one field), `mizzey-site.php`,
`mizzey-site/tests/integration/t199-own-stock-alerts.php`, `tools/tests/test_stock_alerts.py`.

- Unit (`test_stock_alerts`, with the order's lock and the item's): a refused second line queues none, its retry one,
  three lines crossing three; nothing is queued or sent before the order's lock is let go; the figure is read again
  when the action runs; a queue that fails leaves the sale as it is.
- Site (t199, running the queued action after each event): an order that takes an item from above its low amount to it
  sends one low stock email, a second sale below it sends none, the sale that empties it sends one out-of-stock email;
  the item's own amount beats the store's; a sheet and a staff change send none; an item on the ERP source sends none;
  with the email failing, the sale stands.
- Pins: t192 (the staff emails), t75 (the dashboard counts), t107 and t139 (no figure on the shop front).

## Known limits

- A sale made while the shelf is being counted may be taken off twice, so the figure reads one lower than the shelf
  until the next count. It never reads higher.
- A download made in the repeated hour when the clocks go back is read an hour early.
- Rows continued by another member of staff carry that person's name in the stock history.
- A count is only as good as the rule of FR-003: pieces counted that an open order is waiting for will be sold twice.
- Deleting a refund does not take its pieces out of stock again; staff lower the figure on the product.
- A cancelled order brought back by a late payment reserves its whole lines again, pieces refunded before included.
- A put-back for a line whose reserve went to the ERP is never offered, even if the item is on the store's own stock
  today.
- The parcel button is used once. A piece found fit to sell later is added on the product or by the next sheet.
- A line that was busy is finished in the background. If it is then refused, or its item has moved to the ERP, the order's
  note says so and the parcel button does not come back; staff correct the figure on the product.
- The ledger and the figure are written together, which needs tables with transactions (InnoDB, as WooCommerce creates
  them). On a table without them a change cut off midway could be finished after the item moved to the ERP.
- An item with no SKU cannot be in a sheet.
- A `.csv` saved by Excel in the computer's own encoding is read only as far as its SKU and number columns are plain
  Latin letters and digits; a SKU with other letters needs `.xlsx`.
- The refund panel's row is renamed and removed by script; the server decides whatever the page shows.
- Alerts start with the first sale after this change; an item already low gets no email until it crosses again.
- Stock given back and then sold again is a new crossing, so the same item may be told of again.
- An item restocked before its alert runs is not told of.
- A request that stops after its sale is saved and before its alert is queued loses that alert.
- When a refused order's pieces, held for a moment, are what let another order's sale pass the amount, or when a
  change that stays was made in an attempt that is then refused, that crossing may go untold.

## Assumptions

- WooCommerce's "Enable stock management" setting is on, as the refund panel's row needs it.
- Orders are on WooCommerce's order tables screens (`woocommerce_page_wc-orders`), as specs/030, 084 and 087 assume.
- The ledger's times are UTC to the second (`mizzey_stock_moves.created_at`), which FR-010 compares with.
- The products list is WooCommerce's own (`edit-product`), where the bulk action of FR-002 is added.
