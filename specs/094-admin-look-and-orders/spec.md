# Feature Specification: the store's look in the admin, the orders list as the working place, and technical tools

**Feature Branch**: `094-admin-look-and-orders`

**Created**: 2026-12-25

**Status**: Draft

**Work type**: requirement (with parts that are the owner's own improvement, not owed under the contract; see
"What is owed and what is not")

**PBI**: the rows stay where they are owned: #278 (ADM-159, ADM-160, ADM-154, ADM-152,
ADM-157), #280 (ADM-85, ADM-92, ADM-93), #248 (ADM-86, ADM-87), #294 (the dashboard rows), #251 (ROLE-08, ROLE-09)
and #324 (HND-03). This spec changes how accepted
screens are presented and how staff reach accepted controls. It moves no row and adds no order status, move, role,
permission or figure.

**Input**: the owner's approval of 25 December 2026 of a set of pictures of the admin: the storefront's look across
the whole admin with the light menu (direction A), a new orders list, a reorganised order page, and what the store's
staff never use hidden behind one option. On the same day he added three things: the look must reach every admin
page, so the admin never looks patched together; the products list works the same way as the approved orders list;
and the orders list is the page staff will use most, so it comes first. Every line below was checked against the code
of the shipped versions on 25 December 2026 by reading only; nothing was run on a site.

## The pictures

The approved pictures are the authority for how each screen looks. They are held with the design work, outside this
repository, under the name `2026-12-25-admin-look/approved`, and stay there. Where a picture and the code disagree, "What cannot be built as drawn" says what is built instead.

| Picture | Shows | Standing |
|---|---|---|
| 01 | The two directions | Direction A is approved. Direction B is not built |
| 02 | The products list | Approved for its columns and what is hidden by default. Its controls follow picture 13 (FR-040) |
| 03 | Orders and the courier's controls | Replaced by 13 |
| 04 | Notices, before and after, and the fold | Approved |
| 05 | The dashboard at 1440 px | Approved |
| 06 | A CoreX page, by its own variables | Approved |
| 07 | The courier's settings | Approved |
| 08 | The phone: dashboard and orders | The dashboard is approved. Its orders drawing is replaced by 13b |
| 09 | One product | Approved |
| 10 | One order | Approved |
| 11 | Tables | The table standard and the products tables are approved. Its "Orders, after" tables are replaced by 13 |
| 12 | Technical tools | Approved, less what "Technical tools: each item checked" drops |
| 13, 13a, 13b, 13c | The orders list at 1440 px and 390 px, the filters open, three ticked | Approved |
| The working style sheet | The look, as it was drawn | The starting point of the sheet in slice 1, not a file to copy: FR-004 lists what it must lose first |

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ADM-159 | P1 | S1 | Administrative interface in English, presented consistently across the standard store screens and the screens built in this engagement |
| ADM-160 | P1-L | S1 | Admin usable on a mobile device for order status checks and stock updates, the stock part per PRE-09 |
| ADM-85 | P1 | S1 | Search/filter by order number, customer, phone, email, status, payment, date, carrier |
| ADM-157 | P1 | S1 | Order search by customer phone number |
| ADM-86 | P1 | S1 | Order detail: items, prices, discounts, customer, address, payment, shipment, notes, timeline |
| ADM-87 | P1 | S1 | Update status with validation |
| ADM-154 | P1-L | S1 | Bulk order status change, using the standard commerce bulk-action capability |
| ADM-92 | P1-L | S1 | Print / download invoice |
| ADM-93 | P1-L | S1 | Print / download packing slip |
| ADM-152 | P1 | S1 | Find any product within seconds by SKU, title or barcode |
| ADM-01 | P1 | S1 | Revenue |
| ADM-02 | P1 | S1 | Orders |
| ADM-03 | P1 | S1 | Units sold |
| ADM-04 | P1-L | S1 | Average order value |
| ADM-06 | P1-L | S1 | Refunds and returns |
| ADM-08 | P1-L | S1 | Charts by day, week, month, custom range |
| ADM-09 | P1 | S1 | Top products |
| ADM-10 | P1 | S1 | Low stock, as reported by your ERP |
| ADM-11 | P1 | S1 | Out of stock, as reported by your ERP |
| ADM-12 | P1 | S1 | Orders requiring action |
| ADM-13 | P1 | S1 | Pending returns and refunds |
| ADM-15 | P1 | S1 | Quick actions: add product, create coupon, view pending orders |
| ROLE-08 | P1 | S1 | Owner / Super Admin: full access including roles, sensitive settings, audit logs |
| ROLE-09 | P1-L | S1 | Role-based access applied using the standard commerce role set: no staff account receives owner-level access by default |
| HND-03 | DLV | S1 | Documentation: setup, deployment, environment variables, integrations, and an Arabic administrator guide covering the English interface |

## What is owed and what is not

The register says these rows are met in the standard commerce administration. So the contract owes the standard
screens working, in English, presented consistently. It does not owe a designed admin.

**Owed, and kept by every slice** (the contractual criteria below): the admin stays in English and is presented
consistently on the standard screens and on ours (ADM-159); every search and filter of the orders list still works,
the phone search included (ADM-85, ADM-157); the order page still holds everything ADM-86 names; a status changes
only through the one validation (ADM-87); WooCommerce's own bulk actions still change many orders (ADM-154); the
invoice and the packing slip are still printed (ADM-92, ADM-93); order status checks work on a phone (ADM-160); a
product is still found by SKU, title or barcode (ADM-152); the dashboard shows the same figures (ADM-01 to ADM-15 as
traced); no staff account gains a right (ROLE-08, ROLE-09); the documents name the new places (HND-03).

**The owner's own improvement, not owed under the contract** (the improvement criteria OI-1 to OI-12): the Mizzey
colour scheme and its sheet on every admin page; the Mizzey logo; the orders list's own columns, the queues first
with short names, the marks, the row's next step, the folded filters, the bulk bar and the phone rows; the same on
the products list; the boxes of the order page and the product page in a new order; the folded notices; the six
dashboard boxes; and the "Show technical tools" option. No register row asks for any of them. They are recorded as
the owner's own improvement in `DECISIONS.md` (the draft is `decision-draft.md` beside this file), they reduce
nothing that is owed, they change no fee, stage or date, and they are never presented as a contracted deliverable.
This record is the one that specs/092 "Optional safeguards", OS-1, asked for before the scheme is built.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| ADM-159a | P2 | No Arabic admin text is written. Right to left is handled as layout only |
| ADM-140, ADM-143, ADM-145 | DEF | The Operations Console, today's summary and quick actions are deferred. The orders list stays WooCommerce's own list, and the dashboard gains no figure |
| ADM-05, ADM-07, ADM-14 | P1-L, P1-L, P2 | Not on the dashboard today and not added |
| ADM-88, ADM-89, ADM-90, ADM-91, ADM-124 | P1, P1-L, P1, P1, P1 | Notes, shipment, cancel and refund stay on the order page, with their rules. The row never cancels or refunds |
| ORD-08, ORD-13, ORD-14 | P1, P1, P1-L | The statuses keep their register names. A short name is shown in the list only, with the full name beside it for a pointer and a screen reader |
| SHIP-08, SHIP-12, SHIP-13, SHIP-14, SHIP-16 | P1-L, P1-L, P1-L, P1, P1-L | The courier plugin stays on and unedited; its pickup, send and refresh controls, the status map and our cash filter keep working |
| ROLE-03, ROLE-04, ROLE-10 | DEF | No order role that does not ship is built, so nothing is hidden by role |
| CMS-09 | P1 | "Editable without a developer": the reason the Site Editor and the menus are not hidden (see "Technical tools: each item checked") |
| ERP-06, RET-08 | P1-E, P1-L | The returned parcel block and the refund row of specs/093 keep their place on the order page (FR-033) |
| PRE-03b | DLV | The contracted interface design is the storefront's. The admin look is not part of it |

## Open contract items

- None opened by this spec. No open contradiction in `docs/scope/open-items.json` touches a traced row beyond the
  two already recorded: CX-05 for ADM-12 and ADM-13, and PRE-09 for ADM-10 and ADM-11 (specs/035). Their criteria
  keep those statuses here.
- ADM-160's stock part is per PRE-09. This spec touches only its order status part.

## What was found (read on 25 December 2026)

Paths are in the shipped versions: WordPress 7.1.4, WooCommerce 11.1.0 (`woocommerce/`), CoreX 0.47.0 (`corex-*/`),
the courier plugin 4.5.7 (`bosta-woocommerce/`), and our plugin at this branch (`mizzey-site/`).

### The orders list: whose each part is

| # | Where | What it is |
|---|---|---|
| F-1 | `woocommerce/src/Internal/Admin/Orders/ListTable.php:1021-1030` | WooCommerce's columns, through the filter `woocommerce_shop_order_list_table_columns`: `cb`, `order_number`, `order_date`, `order_status`, `billing_address`, `shipping_address`, `order_total`, `wc_actions`. `billing_address`, `shipping_address` and `wc_actions` are hidden by default (`:1071-1073`). WooCommerce also hooks `manage_woocommerce_page_wc-orders_columns` at priority 0 (`:112`) |
| F-2 | `ListTable.php:195`, `:205` | A column of ours is drawn on `woocommerce_shop_order_list_table_custom_column` with the column name and the order object. Sorting is declared on `woocommerce_shop_order_list_table_sortable_columns` (`:1040-1049`), and only a declared field is accepted (`:492-503`) |
| F-3 | `wp-admin/includes/class-wp-list-table.php:1244-1251`, `:1296` | The primary column is the first one that is not the tick box, unless `list_table_primary_column` names another. Below 782 px WordPress shows the primary column and an arrow |
| F-4 | `bosta-woocommerce/bosta-woocommerce.php:968-987` | The courier adds five columns on `manage_woocommerce_page_wc-orders_columns` at priority 10: `bosta_customer_info`, `bosta_tracking_number`, `bosta_status`, `bosta_delivery_date`, `bosta_sync_status`. Its callback reads `order_date`, `order_status` and `order_total` and puts them back, so a filter that removes one of them before priority 10 breaks it. Ours runs after it |
| F-5 | `bosta-woocommerce.php:1021-1050` | The sync badge. A tracking number wins and prints "Synced". Otherwise the order meta `bosta_sync_status` decides: `failed` prints "Failed" with the class `bosta-status-failed` and the error (`bosta_sync_error`) as a tooltip; `processing` prints "Processing"; no value prints "Not Synced". The failure is written at `:1270-1271` and in `includes/class-bosta-auto-sync.php:209` |
| F-6 | `ListTable.php:278-280` | The status links are printed before the form. Search, filters, bulk actions and the table are inside one form, `<form id="wc-orders-filter" method="get">` |
| F-7 | `class-wp-list-table.php:528`; `ListTable.php:650-690`; `woocommerce/src/Utilities/OrderUtil.php:236` | The status links pass through `views_woocommerce_page_wc-orders`. Their counts are one grouped query, kept in WooCommerce's count cache. A status with no order gets no link (`ListTable.php:663`) |
| F-8 | `ListTable.php:779-818`, `:843`, `:623`, `:1001`, `:801` | The filters: WooCommerce's months (`m`), sales channel (`_created_via`), customer (`_customer_user`) and the Filter button (`filter_action`), then the action `woocommerce_order_list_table_restrict_manage_orders`, where ours are printed, then `woocommerce_order_list_table_extra_tablenav`, where the courier's are |
| F-9 | `mizzey-site/src/Orders/OrderFilters.php:26-27`; `Shipping/CodReconciliation.php:40-41` | Ours: `mizzey_payment`, `mizzey_carrier`, `mizzey_from`, `mizzey_to` and the tick box `mizzey_unremitted` |
| F-10 | `bosta-woocommerce.php:1937-2031`, `:2455` | The courier's: Create Pickup (`name="create_pickup"`, a submit of the list's form), Refresh Bosta Status (`name="fetch_status"`, with the hidden field `bosta_fetch_status_nonce_field`), Send all (`id="send-all-orders-btn"`, hidden by specs/087), three selects that have an id and no name, and Apply and Clear buttons. Its script finds them by id (`:2012-2054`) and sends the browser to another address itself |
| F-11 | `ListTable.php:1809`, `:1823-1845` | The search box is `name="s"`, with a select `name="search-filter"` beside it (order id, customer email, customers, products, all) |
| F-12 | `class-wp-list-table.php:598-651`; `ListTable.php:1416-1504`; `bosta-woocommerce.php:1063-1088`; `includes/class-bosta-fulfillment-ui.php:291-299` | Bulk actions are the selects `action` and `action2` and their Apply buttons, checked with the nonce `bulk-orders`. The courier adds three actions and its script looks the select up inside its form, so the select must stay inside that form |
| F-13 | `ListTable.php:444`; `woocommerce/src/Internal/DataStores/Orders/OrdersTableDataStore.php:1913-1970`, `:1936`, `:3344-3378`; `includes/data-stores/abstract-wc-order-data-store-cpt.php:594-696` | The page's orders are read at once: the order rows with both addresses and the operational data in one joined query, every order's meta in one query, and then the items, their meta and their products for all the page's orders in one query each. So the city, the payment method's name, the dates, the items and every meta value of a row are already in memory when a column is drawn |
| F-14 | `woocommerce/includes/class-wc-order.php:357-478`; `OrdersTableDataStore.php:3129` | WooCommerce keeps no date of the last status change. The date modified changes on any save |
| F-15 | `mizzey-site/src/Orders/TransitionGuard.php:266-268`; `StatusModel.php:169` | Ours keeps `_mizzey_status_entered_{status}`, written on the first entry into a status only. After a step back and a return it is out of date |
| F-16 | `mizzey-site/src/Admin/OrderListTidy.php:29-30`; `Invoices/InvoiceRoutes.php:39-45`; `Orders/PackingSlip.php:35-42` | Ours on the list today: two courier columns hidden by default, the status tips, and the Invoice and Packing slip links in WooCommerce's Actions column, which WooCommerce hides by default |

### The next step, and what each one does

| # | Where | What it is |
|---|---|---|
| F-17 | `mizzey-site/src/Orders/NextSteps.php:39-51`, `:59-62`, `:123`, `:133-146`, `:148-184`, `:208-270` | The order page's buttons. They are submit buttons of the order form (`mizzey_next_status`, with `mizzey_next_from`), they need `edit_shop_orders`, each is shown only when `TransitionGuard::check` allows it, and they have no nonce of their own: they ride the order form's, which WooCommerce checks before `take()` runs. `take()` refuses a press when the stored status is not the one the row was built for |
| F-18 | `TransitionGuard.php:49-53`, `:205-222`, `:346`, `:355`, `:305`, `:317` | The guard checks every route, WooCommerce's own list button (`wp_ajax_woocommerce_mark_order_status`) included, and refuses an out-of-date copy at save. That list button and the bulk actions compare nothing with what the screen showed |
| F-19 | `mizzey-site/src/Orders/StatusModel.php:47-62` | The moves. A direct step back exists only from Preparing to Confirmed, from Out for Delivery to Shipped, from Cancelled to Confirmed, and among the payment states |
| F-20 | `woocommerce/includes/emails/class-wc-email-customer-processing-order.php:43-46`; `class-wc-email-customer-completed-order.php:42`; `mizzey-site/src/Emails/Shipped.php:40`, `:96`; `Reviews/ReviewInvitation.php:35`; `Orders/StatusRegistry.php:64`; `Emails/HeldOffEmails.php:28` | The emails a forward step sends the customer: On hold to Confirmed, the order confirmation; to Shipped, our shipped email, once; to COD Collected, the review invitation; to Delivered, the completed order email, unless the order was ever COD Collected. Preparing and Out for Delivery send nothing. The cancelled order email is held off |

| Step | Emails the customer | Can be stepped back | Asks first |
|---|---|---|---|
| Mark as confirmed | Yes | No | Yes |
| Mark as preparing | No | Yes, to Confirmed | No |
| Mark as shipped | Yes | No | Yes |
| Mark as out for delivery | No | Yes, to Shipped | No |
| Mark as delivered (a card order) | Yes | No | Yes |
| Mark as COD collected (a cash order) | Yes | No | Yes |

### The look, the notices, the dashboard and the menus

| # | Where | What it is |
|---|---|---|
| F-21 | `wp-includes/general-template.php:5123`; `wp-admin/includes/admin-filters.php:41`; `wp-includes/script-loader.php:1618`, `:2114-2141`; `wp-admin/admin-header.php:98`, `:196` | A colour scheme is registered with `wp_admin_css_color()`. WordPress puts the sheet of the signed-in person's scheme on every admin page in place of the handle `colors`, and adds the body class `admin-color-<name>`. A person with another scheme gets neither |
| F-22 | `wp-login.php:100`; `script-loader.php:1643`; `wp-includes/block-editor.php:301`; `wp-admin/edit-form-blocks.php:394` | The sign-in page does not load `colors`. The block editor's outer page does; the framed page being edited is built from its own list of sheets, without it |
| F-23 | `wp-includes/user.php:2517`; `wp-admin/includes/misc.php:1004-1037`; `wp-admin/includes/user.php:145` | A new account is stored with the scheme `modern`. A person changes it on their profile. WordPress stores the default for every account, so one who chose the default cannot be told from one who never chose |
| F-24 | `corex-core/assets/css/corex-admin-tokens.css:40-55`, `:150-209`; `corex-core/src/Admin/AdminPage.php:59` | CoreX paints from variables named `--corex-admin-*`, set on `.corex-admin` and `body.corex-admin-screen`. Its gold is `--corex-admin-action` (`#c9a25e`, and `#ad8643` in its light theme) and appears in no other CoreX sheet |
| F-25 | `mizzey-site/src/Admin/PluginAdminStyles.php:47`; `mizzey-site/assets/admin-plugin-styles.css` | Our present sheet: 9,195 bytes, on the order list and the order page only, printed on `admin_print_styles` at 15, after the courier's. It brings WordPress's own look back over the courier's sheet, sets the courier's row and hides four of its parts. `t103` and `tools/tests/test_order_list_tidy.py` pin its rules as text |
| F-26 | `wp-admin/css/common.css:1476-1608`; `wp-admin/js/common.js:1088-1120`; `wp-admin/includes/update.php:347` | WordPress's notices carry `notice` and one of `notice-error`, `notice-warning`, `notice-success`, `notice-info`. Its script moves them under the page heading, except those marked `inline`, the update line among them |
| F-27 | WPML's installer, as specs/084 F-8 | The site key box is drawn by WPML's own script, for an address with no key. It holds a form |
| F-28 | `mizzey-site/src/Reporting/StoreDashboard.php:55-69`, `:88`, `:127`, `:180-355`, `:440`, `:506-515` | One dashboard box, `mizzey_store_glance`, for people who hold `view_woocommerce_reports`: the five period figures for today, 7 or 30 days, the top five products, the counts of four statuses (on hold, Confirmed, Preparing, Delivery Failed), the two refund counts, the three stock counts, a link to the charts and three buttons |
| F-29 | `wp-admin/includes/dashboard.php:68-92`; `woocommerce/includes/admin/class-wc-admin-dashboard-setup.php:53`; `class-wc-admin-dashboard.php:48`; `dashboard.php:411` | WordPress's boxes: Site Health, At a Glance, Activity, Quick Draft, Events and News. WooCommerce's: Setup and Status. At a Glance carries WordPress's warning that search engines are discouraged |
| F-30 | `wp-admin/includes/plugin.php:2197-2201`; `wp-admin/includes/menu.php:375-384`; `wp-admin/admin.php:163`; `wp-admin/admin-header.php:168`, `:268` | A plugin's page taken out of the menu with `remove_submenu_page()` while the menu is built answers "not allowed" by its address as well, because its registration is found through the menu. Taken out after the access check and before the menu is printed, the line is gone and the address still opens. WordPress's own pages open by address either way |
| F-31 | `woocommerce/src/Internal/Admin/Orders/Edit.php:78-84`, `:155-199`, `:244-276`; `woocommerce/includes/admin/meta-boxes/class-wc-meta-box-order-data.php:506` | The order page's boxes: `woocommerce-order-data`, `woocommerce-order-items`, `woocommerce-order-notes`, `woocommerce-order-actions`, `order_custom`, `woocommerce-order-source-data`, `woocommerce-customer-history`. The page and the list share one screen name, `woocommerce_page_wc-orders` |
| F-32 | `wp-admin/includes/screen.php:159-194`; `wp-admin/includes/template.php:1326`; `wp-admin/includes/post.php:1437`; `wp-includes/user.php:789` | The order of the boxes, the closed ones and the hidden ones are each person's own stored choice. A default can be given through `get_user_option_meta-box-order_<screen>`, `get_user_option_closedpostboxes_<screen>` and `default_hidden_meta_boxes`, and holds only until the person makes a choice |

## What cannot be built as drawn

| # | Picture | Drawn | Why not | Built instead |
|---|---|---|---|---|
| N-1 | 13a | "Sync failed" in the courier's Sync column | The column and its words are the courier's (F-5). It prints "Failed" | The courier's own badge, restyled with a warning sign, under a heading shortened to "Sync". Our words "Sync failed" are on the phone row and in the badge's name for a screen reader |
| N-2 | 13a, 13b | "Mark as delivered" on a "Cash to receive" row | From COD Collected the step is the remittance, with an amount, a date and a reference (specs/041, specs/084 D-3). One press would mark cash received with none of them | A link, "Record remittance", that opens the order at its Cash on delivery box |
| N-3 | 13a | The search box alone | WooCommerce's "search in" select (F-11) is a function of the list | It stays in the form and is placed first in the Filters panel, named "Search in" |
| N-4 | 13a | Queues with a count each | A status with no order gets no link from WooCommerce (F-7) | The seven queues are always shown, with 0 when empty, from the same grouped count |
| N-5 | 13, the note "Returned parcel" | The words "Parcel returned" on a Delivery Failed row | The status is set when the courier reports the return, or by staff, often before the parcel is back. Staff may put items back on the strength of the words (specs/093) | The words are shown only where the courier's applied code maps to "returned" in the carrier status map (`CarrierStatus`). Any other Delivery Failed row has the sign, the edge and no words |
| N-6 | 12 | A tab "Technical tools" on Site and security | That page is built by specs/092, not merged | Slice 6 follows 092's slice 2. See "Files shared with other branches" |
| N-7 | 05 | Quick Draft, Events and News, WooCommerce Setup, Site Health and At a Glance all removed | At a Glance carries a warning (F-29). WooCommerce's Setup box holds its task list until setup is done | Quick Draft and Events and News are removed. Site Health and WooCommerce Setup follow "Show technical tools". At a Glance stays, last. Activity and WooCommerce Status start hidden and come back from Screen Options |
| N-8 | 04 | WPML's box fully in the look | Its script draws it (F-27) | Its ground, corner, link and button take the look. Its icon and layout stay WPML's. It is never folded |
| N-9 | 07 | The courier's settings | Its labels and their order are its text | As the picture already says: the table becomes one card and its blue bar loses its colour |
| N-10 | 09 | Nothing above the editor | WordPress prints the description editor before every box | As the picture says: the editor is 120 px high and grows as text is typed |
| N-11 | 13b | Every row with a call link | An order with no billing phone has none | No link on that row |
| N-12 | 01 to 13 | One look on every screen | Some screens paint themselves. See "Screens that cannot take the look fully" | The frame, the buttons, the fields and the notices of those screens take it; the named parts keep their own |

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Every admin screen is in English and is presented in one consistent way for a person on the Mizzey scheme, and exactly as today for a person on any other scheme. No screen carries another plugin's styling outside that plugin's own parts | ADM-159 | provisional |
| AC-2 | After the change the orders list still searches by order number, customer, phone and email and still filters by status, payment method, date range and carrier, and "Cash collected, not remitted" still works. Each control still submits with the name it has today | ADM-85, ADM-157 | provisional |
| AC-3 | With scripts off, the orders list and the products list show every control they show today, in today's places, and every one works | ADM-85, ADM-159 | provisional |
| AC-4 | A status changed from a row of the list passes the same validation as on the order page, for the same people, with the same timeline note and the same emails. A refused or out-of-date press changes nothing and says why | ADM-87 | provisional |
| AC-5 | WooCommerce's own bulk actions, the courier's three among them, still act on the ticked orders, from the same form and with the same check | ADM-154 | provisional |
| AC-6 | At 390 px a member of staff can find an order, read its number, customer, status and total, and make its next status step, with no sideways scroll outside a table's own frame | ADM-160 | provisional |
| AC-7 | The order page still shows the items, prices, discounts, customer, address, payment, shipment, notes and timeline, and every control it has today still saves through the same order form | ADM-86, ADM-87 | provisional |
| AC-8 | The invoice and the packing slip are printed from the order page, and from the row's menu on the list, by the same addresses and checks as today | ADM-92, ADM-93 | provisional |
| AC-9 | The dashboard shows the same period figures, top products and quick actions as today, with the charts reached from it, to the same people | ADM-01, ADM-02, ADM-03, ADM-04, ADM-06, ADM-08, ADM-09, ADM-15 | provisional |
| AC-10 | The dashboard's orders requiring action and refunds still to make are the same counts, each linked to the same filtered list | ADM-12, ADM-13 | pending CX-05 |
| AC-11 | The dashboard's low, out of stock and unanswered counts are the same counts from the stock source | ADM-10, ADM-11 | pending PRE-09 |
| AC-12 | A product is still found on the products list by SKU, title or barcode, and its bulk edit, filters and language links still work | ADM-152, ADM-159 | provisional |
| AC-13 | No role gains or loses a right. "Show technical tools" is opened and changed by Administrators only, and a page it takes out of a menu still obeys the rights it has today | ROLE-08, ROLE-09 | provisional |
| AC-14 | The operation settings document names the option, the waiting days and the new places of what moved | HND-03 | provisional |

Provisional until checked on staging through real browser requests and accepted under MS-UAT-2026-027.

## Improvement criteria (the owner's own improvement, not owed under the contract)

Not offered for contractual acceptance. Each is tested like a criterion, so the improvement is not left half done.

| # | Criterion |
|---|---|
| OI-1 | A person on the Mizzey scheme sees the look of the pictures on every admin page reachable from the menu, at 1440 px and at 390 px: no leftover WordPress blue, no CoreX gold, no text below 4.5:1, no control edge or focus mark below 3:1, and no broken layout, except what "Screens that cannot take the look fully" names |
| OI-2 | Staff on WordPress's default scheme are moved to Mizzey once and may change back; anyone on another scheme is left alone; the sign-in page and the page being edited in the block editor do not change |
| OI-3 | The orders list is picture 13: our columns, the queues first, the search first, the marks, and the courier's three columns kept |
| OI-4 | The row's button makes the next status step in place, asks first exactly where F-20's table says yes, and never offers a cancel, a refund, a delivery failure or a remittance |
| OI-5 | Filters and the courier's controls each open from one button, the filters that are on are named beside it, and the bulk actions show as a bar once an order is ticked |
| OI-6 | An order waiting longer than the set number of days, a failed courier sync and a returned parcel are each marked without colour alone |
| OI-7 | The order page is picture 10: Next step first in the side column, the items inside the first screen at 1440 by 900 px, and a place for the returned parcel block |
| OI-8 | Notices take the look. Where there are three or more, those that are not errors and hold no form fold into one line that opens |
| OI-9 | With "Show technical tools" off, the items of FR-052 are not printed for anyone, and the option stays reachable |
| OI-10 | The dashboard is picture 05 at 1440 px and picture 08 at 390 px, with only the figures `StoreDashboard` has |
| OI-11 | The products list works the way picture 13 does and shows the columns of picture 02; the product page is picture 09 |
| OI-12 | The full Mizzey logo, as supplied, is at the end of the page heading of our own pages and the dashboard, and nowhere else |

## User Scenarios & Testing *(mandatory)*

### User Story 1 - The morning's orders (Priority: High)

1. **Given** the orders list at 1440 px, **Then** I see the queues On hold, Confirmed, Preparing, Shipped, Out for
   delivery, Delivery failed and Cash to receive with their counts, the search box, and the first order within the
   first 300 px (OI-3).
2. **Given** a Confirmed order, **When** I press "Mark as preparing" on its row, **Then** the row shows Preparing and
   "Mark as shipped" without the page loading again, and the timeline of the order names me (AC-4, OI-4).
3. **Given** I press "Mark as shipped", **Then** I am asked to confirm, told that the customer is emailed and that it
   cannot be undone, and only on yes is the order moved (OI-4).
4. **Given** a colleague moved the order while my list was open, **When** I press its button, **Then** nothing
   changes, the row is redrawn as the order is now, and a line says what it is in (AC-4).
5. **Given** I press a button twice quickly, **Then** the order moves one step (AC-4).

### User Story 2 - Finding and filtering (Priority: High)

1. **Given** I type a phone number and press Enter, **Then** the list answers as it does today (AC-2).
2. **Given** I press Filters, choose Cash on delivery and a date, and press Filter, **Then** the list is filtered,
   the button reads "Filters 2", and "Cash on delivery" and "Placed from 20 Dec 2026" stand beside it, each with a
   way to take it off, and "Clear all" (OI-5).
3. **Given** I tick three orders, **Then** a bar reads "3 orders selected" with the bulk actions and Apply, and
   applying "Change status to preparing" does what it does today (AC-5, OI-5).
4. **Given** scripts are off, **Then** the page is today's: every filter, the courier's controls and the bulk
   actions stand above the table, and the Next step cell holds a link that opens the order (AC-3).

### User Story 3 - On a phone (Priority: High)

1. **Given** the list at 390 px, **Then** each order is a card with its number, status, customer, city, phone as a
   call link, total, payment and its next step, and three orders start inside the first screen (AC-6).

### User Story 4 - One order (Priority: High)

1. **Given** a Confirmed cash order at 1440 by 900 px, **Then** Next step is the first box of the side column with
   the status, "Mark as preparing", "Cancel order", the reason field and the two documents, and the first item is
   inside the first screen (AC-7, OI-7).
2. **Given** I never moved a box, **Then** Customer history is closed and Order attribution is hidden. **Given** I
   did, **Then** my order of boxes is kept (OI-7).

### User Story 5 - A quiet admin (Priority: Medium)

1. **Given** an error, two warnings and one information notice, **Then** the error is shown and the other three are
   one line, "3 more notices, 2 warnings, 1 information", with Show (OI-8).
2. **Given** "Show technical tools" is off, **Then** the product has no Custom Fields box and no "Get more options"
   tab, and the menus hold none of FR-052's lines. **Given** an Administrator turns it on, **Then** they are back
   (OI-9).

### Edge Cases

- **A person on another scheme.** They get our columns, queues and row button, since those are printed by the
  server, in WordPress's own look. The folds work for them too (FR-003).
- **A person with a saved choice of columns.** WooCommerce's own four columns are added to their hidden list once;
  after that their choice holds (FR-011).
- **An order with no billing city, no phone or no items.** The quiet dash stands in its place.
- **A long status.** In the list the short name is one line. Anywhere the full name is shown it takes a second line
  and is never cut.
- **An order changed by the courier between the page and the press.** As User Story 1, step 4.
- **The request fails** (no network, an expired sign-in). The button comes back, a line says the step was not made,
  and nothing is assumed.
- **A row whose next step the guard refuses** (a carrier review is open, a cash route): no button, and "Open the
  order" in its place.
- **A notice added by a script after the page loaded** is counted when it appears.
- **A plugin update that renames a class.** Its part shows as the plugin prints it and the scenario fails by name
  (the rule of specs/063).
- **The option is off and a link points to a hidden page.** The page opens (FR-053).

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| A look only for those who choose it | WordPress's admin colour schemes (F-21) | None. One scheme, one sheet |
| WordPress's accent in its own parts | `--wp-admin-theme-color` and its two darker values, read by WordPress's components | None. They are set, not overridden rule by rule |
| CoreX's colours | Its own variables (F-24) | None. They are set on its own selectors |
| Columns, their order, sorting, hidden by default | WooCommerce's and WordPress's filters (F-1 to F-3) and Screen Options | None |
| Queues first | `views_woocommerce_page_wc-orders` (F-7) | No fold for the rest: a small script |
| One press to the next status | WooCommerce's own list buttons (`woocommerce_mark_order_status`) | They offer Processing and Complete only, compare nothing with what the screen showed (F-18), and load the page again. Ours uses `NextSteps` |
| Folding filters, a bulk bar | None in WordPress | One script, shared by the two lists |
| A date of the last status change | None (F-14, F-15) | One order meta, written where the guard already writes |
| Default box order, closed and hidden boxes | WordPress's per-person options (F-32) | None |
| Taking a box, a tab or a menu line away | `remove_meta_box`, `woocommerce_allow_marketplace_suggestions`, `remove_submenu_page` | The moment of removal (F-30) |
| Dashboard boxes | `wp_add_dashboard_widget`, `remove_meta_box` | None |
| Folding notices | None in WordPress | One small script |

## Requirements

### Functional Requirements

**The look**

- **FR-001 The scheme.** `MizzeySite\Admin\AdminLook` registers one admin colour scheme, `mizzey`, named "Mizzey",
  with `wp_admin_css_color()` on `admin_init`. Its sheet is `mizzey-site/assets/admin-look.css`, one file for both
  reading directions. WordPress loads it, on every admin page, only for a person whose scheme is `mizzey` (F-21).
  Every rule in it starts from `.admin-color-mizzey`, so it can do nothing for anyone else (AC-1, OI-1).
- **FR-002 Who gets it.** Once, on its first request to the admin after the release, each account that can open the admin and whose stored scheme is
  WordPress's default (`modern`, or `fresh`, or none) is moved to `mizzey`, and the move is recorded on the account
  so it never runs again. An account on any other scheme is left alone. A new staff account starts on `mizzey`.
  Everyone can change the scheme on their profile, as today, and nothing overrides that choice. Customer accounts
  are not touched (OI-2).
- **FR-003 Two sheets, two jobs.** The look (colours, corners, type, shadows) is in `admin-look.css` only. What a
  list needs to work (the fold, the bar, the phone card, the marks' shapes) is in `mizzey-site/assets/admin-lists.css`,
  loaded on the orders list and the products list for everyone, in WordPress's own colours, so a person on another
  scheme has working lists.
- **FR-004 The sheet's rules.** Checked by the unit test of slice 1:
  - at most 64 KB as written and 12 KB compressed;
  - colours only from `design/tokens/tokens.json`, declared once as variables at the top;
  - no `left` or `right` property and no physical margin, padding, border or inset: start and end only, so Arabic
    mirrors without a second sheet. Phone numbers, SKUs, tracking numbers and money stay left to right;
  - `!important` only against a rule of another plugin that carries it, each one with a comment naming that rule;
  - no hover rule outside `@media (hover: hover)`;
  - a focus mark of 2 px in indigo on `:focus-visible` only, at least 3:1 against what it sits on, and none left
    behind after a touch or a mouse press;
  - no address of a file outside the plugin. The Inter face is declared in a few lines printed with the sheet,
    pointing at the theme's own font file read from its `fonts.json`; without the theme the system face is used.
- **FR-005 The common base.** The sheet styles WordPress's own classes and sets WordPress's own admin colour
  variables, and not one page at a time, so a page of a plugin nobody listed also looks right. The base covers:
  the menu, the toolbar and the page ground; headings, links and small text; `.button`, `.button-primary`,
  `.page-title-action` and their states; every field type, `select`, tick box and radio; `.wp-list-table`,
  `.subsubsub`, `.tablenav`, `.search-box` and paging; `.notice` and its four kinds; `.postbox`, `.form-table`,
  `.nav-tab` and `.card`; the edit forms of posts, pages, categories and tags, and quick edit and bulk edit
  (`.inline-edit-row`); the media grid and the media window (`.media-modal`); WordPress's pop-ups (`#TB_window`,
  `.wp-pointer`, `.ui-dialog`); the date picker (`.ui-datepicker`); the enhanced select boxes of WooCommerce
  (`.select2-container`); plugin and theme cards and the update lines; the profile and the user list; and
  `--wp-admin-theme-color`, its `--rgb` and its two darker values, which WordPress's components, the block editor's
  frame and WooCommerce's own pages read (OI-1).
- **FR-006 The block editor.** The frame around the page (the top bar, the side panels, the buttons, the pop-overs)
  takes the colours through FR-005's variables. The page being edited keeps the storefront's own look: no rule of
  the sheet reaches inside the editor's frame, and none names `.editor-styles-wrapper` (OI-2).
- **FR-007 CoreX.** Inside a CoreX screen the sheet sets CoreX's own variables, on CoreX's own selectors and with
  their weight, to the values of picture 06: `-action`, `-action-hover`, `-action-ink`, `-action-subtle`, `-link`,
  `-link-hover`, `-focus`, `-canvas`, `-shell`, `-surface`, `-surface-alt`, `-text`, `-text-muted`, `-text-subtle`,
  `-border`, `-border-soft`, `-border-strong`, the three corner sizes, the two faces and the four state colours.
  CoreX's theme is held to light for a person on the scheme through its filter `corex_admin_appearance`. No CoreX
  file is edited and no CoreX rule is copied (OI-1).
- **FR-008 The table standard.** For every `.wp-list-table`, as picture 11 states it: widths by content, the name
  widest; no word broken inside a word; a long name on two lines at most, with the full name on hover and on keyboard
  focus; a status never cut; money and numbers aligned to the end in figures of one width; one quiet dash for
  nothing; one row height of 64 px, with 44 px targets on touch; a header at 13 px, weight 600, at least 5.9:1; row
  actions reachable on keyboard focus and always shown on touch. Our own tables (Limits, Sign-ups, the stock sheet)
  get the same classes directly (OI-1).
- **FR-009 What the old sheet gives up.** `admin-plugin-styles.css` keeps what is not look and not layout of the
  list's top bar: the courier's sheet kept off other screens, WordPress's look brought back over the courier's for a
  person on another scheme, the hidden Send all button, the hidden empty courier box, the captions kept for screen
  readers, and the next step and put-back rows. It gives up the rules of specs/084 FR-010 and FR-011 that set the
  courier's row and the paging (FR-021 replaces them). It prints at 15 and the scheme's sheet at 20 with a longer
  selector, so where both speak the scheme wins. `t103` still holds: neither the courier's sheet nor
  `admin-plugin-styles.css` is on posts, the dashboard or products.
- **FR-010 The sweep.** `mizzey-site/tests/browser/admin-look-sweep.cjs` reads the menu of an Administrator with
  "Show technical tools" on, opens every page it lists at 1440 px and 390 px, and fails on: a visible element whose
  colour, ground, border or outline is one of WordPress's blues or CoreX's golds (the list of values is in the test);
  text below 4.5:1; a control edge or focus mark below 3:1; a page wider than its screen; and two controls that
  overlap. What cannot take the look is named in `admin-look-exceptions.json`, each entry with its screen, its part
  and its reason; an entry without a reason fails. The pages opened and the exceptions are printed in the pull
  request (OI-1).

**The orders list: columns, queues and marks**

- **FR-011 Our columns.** `MizzeySite\Admin\OrderListColumns`, on `manage_woocommerce_page_wc-orders_columns` after
  the courier's callback (priority 20, F-4), sets the order: tick box, Order, Placed, Items, Total, Status, Tracking,
  Bosta, Sync, Next step. Ours are `mizzey_order`, `mizzey_placed`, `mizzey_items`, `mizzey_total`, `mizzey_status`
  and `mizzey_next`. The courier's `bosta_tracking_number`, `bosta_status` and `bosta_sync_status` stay its own,
  drawn by its own code, with their headings shortened to "Tracking", "Bosta" and "Sync". WooCommerce's
  `order_number`, `order_date`, `order_status` and `order_total` stay in the list of columns and start hidden, with
  the three WooCommerce hides and the two courier columns of specs/084; Screen Options brings any of them back.
  `mizzey_order` is the primary column (`list_table_primary_column`). Order, Placed and Total sort as WooCommerce's
  did, through its sortable filter. A person with a saved choice gets WooCommerce's four added to their hidden list
  once (OI-3).
- **FR-012 What each column holds.** Order: WooCommerce's own preview button, the number and the billing name (or the
  account's name) as one link to the order, the city under it, and on a phone the status and the marks. Placed: the date as WooCommerce prints it, and under it the waiting mark or the returned mark. Items: the count
  of lines and the first item's name, cut with the full list on hover and focus. Total: the total, and the payment
  method's name under it. Status: one pill with the short name of FR-014, the full name as its title and for a screen
  reader. Next step: FR-016 (OI-3).
- **FR-013 No query for a row.** Every value of FR-012 is read from the order objects WooCommerce already loaded for
  the page (F-13): the city and the payment method's name from the order row and its address, the items from the
  primed items, and every mark from the primed meta. The names of customers who gave no billing name are read
  together, once for the page. Our columns ask the database no more for a longer list. This promises what is ours:
  the courier's plugin loads the order again for every cell of every row, ours and WooCommerce's too, so where
  WooCommerce's order cache is off the whole list asks more as it grows, and that is the courier's code (OI-3).
- **FR-014 Queues first.** On `views_woocommerce_page_wc-orders` the links are put in this order: All, On hold,
  Confirmed, Preparing, Shipped, Out for delivery, Delivery failed, Cash to receive, then the rest (Delivered,
  Pending payment, Payment failed, Cancelled, Refunded, Draft, Trash). The seven queues are always printed, with 0
  when empty (N-4), from the count WooCommerce already made. "Delivery failed" and "Cash to receive" are short names
  of "Delivery Failed / Returned to Origin" and "COD Collected, Awaiting Remittance", used in the list only; the
  full name is the link's title and its name for a screen reader. The script folds the rest behind "More statuses",
  a button that says whether it is open; when the list is on one of the folded statuses the button carries its name.
  With scripts off all the links stand in a row in that order (OI-3, AC-3).
- **FR-015 The marks.** Each has a sign, words and, on the row, an edge, never colour alone (OI-6).
  - **Waiting.** `TransitionGuard` writes the order meta `_mizzey_status_since` (a UTC timestamp) at every status
    change, beside the first-entry value it already writes (F-15). An order in On hold, Confirmed or Preparing whose
    time in that status is longer than the set number of days shows "Waiting N days". For an order from before the
    release the first-entry value is used; an order with neither shows no mark. The number is the option
    `mizzey_order_waiting_days`, a whole number from 1 to 30, 2 by default. Shipped and Out for delivery wait on the
    courier, Cash to receive on the remittance and Pending payment on the payment, so they are not counted.
  - **Sync failed.** Shown where the courier's own rule says failed: no tracking number and `bosta_sync_status`
    equal to `failed` (F-5). The courier's badge is restyled; our words are on the phone row (N-1). The row has no
    edge, as picture 13 draws it: the order itself is not late, and the badge has its sign and word.
  - **Returned.** A Delivery Failed row has the sign in its status and the edge. The words "Parcel returned" are
    added only as N-5 says.

**The orders list: the row's next step, the folds and the phone**

- **FR-016 Which step a row offers.** At most one: the first forward status step `NextSteps` would show as the main
  button on the order page for this order and this person, when it is one of Mark as confirmed, Mark as preparing,
  Mark as shipped, Mark as out for delivery, Mark as delivered and Mark as COD collected. A row never offers Cancel
  order (it needs a reason), Refund, Delivery failed, or the remittance (N-2). A row with no such step shows "Record
  remittance" for a Cash to receive order, "Closed" for a Delivery Failed, Cancelled or Refunded one, and nothing
  otherwise. Beside it a menu holds Open the order, Print packing slip and Download invoice, the last two by the
  addresses and nonces they have today (F-16) (OI-4, AC-8).
- **FR-017 One decision, two doors.** The decision of `NextSteps::take` (F-17) is taken out into one function,
  `NextSteps::press`, that both doors call: the order, the status the screen showed, and the status pressed. It
  answers moved or not, and why. It refuses when the pressed step is not one `NextSteps::buttons` gives for this
  order and this person, when the stored status is not the one shown, and when the order is already there; otherwise
  it changes the status as a staff change, so the guard (F-18), the timeline note with the person's name and the
  emails are the order page's. The order page keeps riding the order form's nonce. A row cannot carry that form, so
  its request, `wp_ajax_mizzey_next_step`, has a nonce of its own made for that order, and checks it, then
  `edit_shop_orders` and the right to edit that order, before `press` is called. The row's door accepts only the
  steps of FR-016 (AC-4).
- **FR-018 In place, once, and never out of date.** The button sends one request and is switched off until the answer
  comes. The answer is the order as it is stored after the request: its status, its short and full names, its next
  step and its marks; the script redraws the row from it and says the result in a status line a screen reader hears.
  A second press, or a second request for the same step, finds the stored status changed and moves nothing. Two
  requests at the same moment are settled by the guard's refusal of an out-of-date copy at save (F-18). A refusal
  redraws the row as the order is now and says what it is in. With scripts off the cell holds a link that opens the
  order (AC-3, AC-4).
- **FR-019 Asking first.** Before the request is sent, the steps F-20's table marks yes ask once, in a small dialog
  that names the order number and says what happens: "The customer is emailed" and "This cannot be undone". Mark as
  preparing and Mark as out for delivery do not ask. The order page's own confirmations are those of specs/084 and
  are not changed (OI-4).
- **FR-020 The folds.** One script, `mizzey-site/assets/admin-lists.js`, for both lists. It moves no control out of
  its form and removes none: it wraps the filters that are already printed in a panel, hides the panel with the
  `hidden` attribute, and adds a "Filters" button that opens it and says whether it is open. A hidden control keeps
  its name and its value and is sent with the form as today. The same for the courier's controls behind a "Bosta"
  button, which stay inside the list's top bar and keep their ids, since the courier's script and sheet find them
  there (F-10). "Send all" stays hidden (specs/087 D-10). The Filters button carries the count of filters that are
  on, and each one is named beside it with a link that takes it off; "Clear all" takes them all off and keeps the
  queue. The search box stays first; the "search in" select is first in the panel (N-3) (AC-2, OI-5).
- **FR-021 The bulk bar.** The bulk select and its Apply stay where WordPress printed them, inside the form (F-12).
  The script hides that block until an order is ticked, then shows it as a bar above the table with "N orders
  selected" and "Clear the selection". The second bulk select under the table is not touched (AC-5, OI-5).
- **FR-022 The phone rows.** At 782 px and below each row is a card built from the primary column: the number and the
  status on one line, the name and city, the billing phone as a call link, the total and payment, the marks, the
  next step at 44 px, and the menu. The queues slide sideways on one line. The tick box is not shown on a phone, so
  bulk actions are a wider screen's (OI-5, AC-6).
- **FR-023 Nothing of ours or theirs is lost.** `OrderFilters`, `CodReconciliation::filter`, the courier's callback
  on `woocommerce_order_list_table_extra_tablenav`, its bulk actions and its order preview stay hooked and unchanged.
  No file of WooCommerce, the courier plugin, WPML or any other plugin is edited (AC-2, AC-5).

**The order page**

- **FR-030 The Next step box.** A box of ours, `mizzey-next-step`, added to the order page in the side column at the
  top (`add_meta_box` with `side` and `high`). It prints what `NextSteps::render` prints today under Customer, in
  this order: the status, the buttons, the cancellation reason field of `CancellationField`, the notes, the place of
  FR-033, then Download invoice and Print packing slip. They leave `woocommerce_admin_order_data_after_order_details`.
  The box is inside the order form, so every button and field saves as today. It is not printed for a new or draft
  order, whose reason field stays where it is (AC-7, OI-7).
- **FR-031 Cash and payment.** The Cash on delivery panel and the Payment record panel each become a box of their
  own under the items (`normal`), printed by the same code with the same field names (AC-7).
- **FR-032 Defaults a person can change.** For a person who never moved a box: Next step, Order actions, Order notes
  and Customer history in the side column, in that order; Customer history closed; Order attribution hidden. These
  are given through the filters of F-32 and stop applying the moment the person makes a choice (OI-7).
- **FR-033 A place for specs/093.** The Next step box fires one action after its notes, `mizzey_next_step_box`, with
  the order. The returned parcel block of specs/093 (FR-022 there) is printed on it, in place of its hook at
  priority 9 on the order details. The refund row of specs/093 (FR-019 there) is in WooCommerce's own refund panel
  inside the items box, which is not moved (OI-7).
- **FR-034 The courier's box.** "My Field" stays hidden by the sheet and is not removed (specs/087 D-11), so the
  courier's warning on a travelling parcel still appears.

**Notices**

- **FR-035 The look.** Every WordPress notice takes the ground, the corner and the 4 px edge of picture 04. Its text
  is ink on a tint at 14.7:1; the edge that carries the kind is at least 5.0:1 against the page; the kind is also
  said by the notice's own words, never by colour alone (OI-8).
- **FR-036 The fold.** A small script counts the notices under the page heading after WordPress has moved them
  (F-26). When there are three or more, those that are not errors and hold no form, field or button other than
  dismiss are put inside one disclosure, "N more notices", with the count of each kind and a "Show" button that says
  whether it is open. An error, the update line, anything with a form, and WPML's box are never folded. Nothing is
  removed or dismissed by the fold. A folded notice is still in the page: opening the fold moves focus to the first
  one, and a screen reader is told the count when the page loads. With scripts off every notice shows as today (OI-8).
- **FR-037 WPML's box.** As N-8.

**The products list and the product page**

- **FR-040 The products list follows picture 13.** The status links and WPML's language links are shown as the same
  tabs; the search box is first; the filters fold behind one "Filters" button with a label for each filter that is
  on; the bulk actions show as a bar once a product is ticked. It is the same script and the same classes as the
  orders list, with no second set, and the same rules: every control still submits with its own name inside its own
  form, and with scripts off the page is today's. The bar carries every bulk action in the select, the stock sheet
  download of specs/093 among them (AC-12, AC-3, OI-11).
- **FR-041 Its columns.** As picture 02: picture, Name, SKU, Stock, Price, Categories, Featured, Translation, Date,
  through `manage_edit-product_columns`. Tags, Brands and Collections start hidden and come back from Screen
  Options; Brands keeps its filter. A category list breaks only between categories (OI-11).
- **FR-042 The product page.** As picture 09: the description editor 120 px high; our video and badges fields and
  our search engine fields leave the General tab for two tabs of their own, "Video and badges" and "Search engines",
  with the same field names, the same save and the same rules; for a person who never moved a box, Publish, Product
  image, Gallery, Categories, Brands and Language in the side column, and Reviews, Tags, Collections and Price
  history closed. Short description stays open: staff fill it. Nothing staff must fill in is hidden (OI-11).

**The dashboard and the logo**

- **FR-045 Six boxes.** `StoreDashboard` registers six boxes in place of one, each for the people who see the one
  today, each printing a part it already computes: Orders requiring action (the four tiles, each a link to its
  filtered list), Refunds to make, Every day (the three buttons), Top products, The store at a glance (the period
  figures and the link to the charts), and Stock, as the stock source reports it. No figure is added and none
  changes. The default order is picture 05; a person can still drag, close or hide any box. The action
  `mizzey_dashboard_widget_end` still fires, at the end of the last box (AC-9, AC-10, AC-11, OI-10).
- **FR-046 The other boxes.** As N-7.
- **FR-047 The logo.** The full Mizzey logo, the supplied artwork unchanged, 28 px high, at the end of the page
  heading: on the dashboard, and on our own pages through the one frame of specs/092. It is a picture with the
  store's name as its text, it links nowhere, and it is not printed on a WordPress, WooCommerce, courier or CoreX
  screen. The file is added to `mizzey-site/assets/admin/` from the supplied set (OI-12).

**Technical tools**

- **FR-050 The option.** `mizzey_technical_tools`, yes or no, no by default, saved through the Settings API with a
  sanitise callback. Its page is the tab "Technical tools" of "Site and security" (specs/092), for `manage_options`
  only, at an address FR-052 never hides. From the command line it is `wp option update mizzey_technical_tools yes`
  (AC-13, OI-9).
- **FR-051 By removing, never by styles.** While the option is no, each item of FR-052 is not printed for anyone:
  a box by `remove_meta_box`, the tab by `woocommerce_allow_marketplace_suggestions`, a menu line by
  `remove_submenu_page`. No rule of a sheet hides any of them (OI-9).
- **FR-052 The list.** The rows marked "Hidden" in "Technical tools: each item checked".
- **FR-053 Hiding is not a permission.** Menu lines are taken out after WordPress has checked the right to the page
  and before the menu is printed (F-30), so every hidden page still opens by its address for a person whose role
  allows it, and every link to it from a notice or a page still works. The tab says so, in the words of picture 12:
  "Hiding is not a permission. A person whose role allows a page can still open it by its address; what each role
  may do is set under Users." No capability is added, removed or checked differently (AC-13).
- **FR-054 The document.** `docs/settings-needed-for-operation.md` gains the option, the waiting days, and the new
  places of the next step and the documents on the order page (AC-14).
- **FR-055 The waiting days.** The field for `mizzey_order_waiting_days` is a second tab, "Orders list", beside
  Technical tools.

**For all of it**

- **FR-060 Admin text.** Every new string is English, in the `mizzey-site` text domain, with a translators' comment
  where it has placeholders (ADM-159).
- **FR-061 Widths.** Every screen a slice changes is checked at 390, 782, 1024 and 1440 px, left to right and right
  to left, with the keyboard alone, and in WebKit with touch for the focus mark.

### Technical tools: each item checked

| Item of picture 12 | What depends on it | Verdict |
|---|---|---|
| Custom Fields box, product (`postcustom`) and order (`order_custom`) | Nothing. No plugin and none of our code reads the box; WooCommerce's order script leaves quietly when it is absent (`meta-boxes-order.js:1670`) | Hidden |
| "Get more options" tab | Nothing | Hidden |
| WooCommerce, Extensions | Only WooCommerce's own links | Hidden |
| WooCommerce, Status | Our security alert sends staff there in words and by a link (`Security/Monitoring.php:262`, `:271`); specs/012 and specs/039 name it as the log screen; WooCommerce's database update notice links to it | **Dropped.** It stays in the menu |
| Appearance, Themes | Nothing | Hidden |
| Appearance, Editor | The theme is a block theme, so the Site Editor is the only place for the menus, the header, the footer and the logo, which staff edit under the contract (`docs/settings-needed-for-operation.md:20`, `:37`; CMS-09). Our Languages check links to it (`I18n/LanguagesCheck.php:131`, `:276`) | **Dropped** |
| Appearance, Customize | Not in the menu of a block theme (`wp-admin/menu.php:246`; specs/066) | **Dropped**: nothing to hide |
| Settings, Connectors; Appearance, Fonts | Added to picture 12's list: no staff task, and a change there reaches the whole store. Slice 6 first checks that nothing of ours links to them and what the Settings and Appearance lines then open on | Hidden |
| Widgets and classic menus | Not in the menu: the theme registers neither | Not on the list |
| Tools, Available Tools; Site Health; the theme and plugin file editors; Scheduled Actions | None. Site Health's dashboard links still open it | Hidden |
| Tools, Export Personal Data and Erase Personal Data | A contracted staff task (specs/047 FR-003, FR-004; `docs/settings-needed-for-operation.md:229-230`); our privacy screen sends there (`SecondRelease/PrivacyRequests.php:208`) | **Dropped.** Not in picture 12's list by name, but under "Tools, except Import and Export" |
| Tools, Import and Export | Product import and export are contracted | Stay, as drawn |
| Settings: General, Permalinks, Reading, Writing, Media | No staff task names them. Links to them exist: WordPress's "search engines discouraged" warning to Reading, WooCommerce's and WPML's to Permalinks and General. They are WordPress's own pages, so the links still open them (F-30) | Hidden, with a test that each of those links answers |
| Our own pages under Settings (Search engines, Marketing tags, Email delivery, Second release, Site credit), Discussion, Privacy | Search engine settings are staff work | Stay |
| CoreX, Add-ons | CoreX's own links from two of its screens | Hidden |
| CoreX, Data | CoreX's "download the export" notice links there; the page opens by address | Hidden |
| CoreX, Access and Abilities | CoreX's access request notice tells the Administrator to approve "in Access & Abilities", it is the only screen for it, and the readiness document asks for a look at its role table after an upgrade | **Dropped** |

The option's own tab is under CoreX's menu, on our page, which nothing on this list touches. Plugins and Updates,
the product types and anything that is the only way to reach a function stay, as picture 12 says.

### Screens that cannot take the look fully

| Screen or part | What takes the look | What does not, and why |
|---|---|---|
| The page being edited in the block editor | The frame around it | The page itself, on purpose: it must look as the storefront will (FR-006) |
| WooCommerce's own pages (Home, Analytics, Payments, Extensions) | The accent, buttons, links, focus marks, tabs and cards, through WordPress's variables | Chart series colours, drawings and badges with a colour written into WooCommerce's compiled sheets or pictures |
| WPML's screens and its site key box | The frame, WordPress's buttons, fields, tables and notices | Its own icons, flags, drawings and the parts its scripts draw with their own colours |
| WP 2FA's screens and its setup steps | The same | Colours written into its own sheet and into its markup |
| The courier's own pages (pickups, shipments, its documentation) | The frame and WordPress's parts; its settings as picture 07 | Its labels, its marks and the colours of its own sheets, which specs/063 keeps on its own screens |
| CoreX's screens | Everything it paints from its variables (FR-007) | Its mark in its side list and the menu label "COREX FRAMEWORK" |
| A list a browser draws itself | The closed field | The open list of a plain select box and the calendar of a date field are drawn by the browser; only `accent-color` reaches them |
| Pictures and icons with their colour inside the file | Nothing | They are files of other plugins |
| The staff sign-in page | Nothing, on purpose | It is the store's own page (specs/078) |
| The redirects plugin | Not in the shipped set that was read | Swept when it is installed; expected to take the frame and the accent |

Each of these is an entry in `admin-look-exceptions.json` with its reason, and the sweep fails on anything else.

## Hooks used, one per change

| Change | Hook or mechanism | Ours or theirs |
|---|---|---|
| The scheme | `wp_admin_css_color()` on `admin_init` | WordPress's |
| The one move | A version step of our plugin, with a per-account record | Ours |
| CoreX light | `corex_admin_appearance` (filter) | CoreX's |
| Our columns, their order, the headings | `manage_woocommerce_page_wc-orders_columns` at 20 | WordPress's, after the courier |
| Drawing our columns | `woocommerce_shop_order_list_table_custom_column` | WooCommerce's |
| Sorting | `woocommerce_shop_order_list_table_sortable_columns` | WooCommerce's |
| Primary column | `list_table_primary_column` | WordPress's |
| Hidden by default | `default_hidden_columns` at 20 | WordPress's, as specs/084 |
| Queues | `views_woocommerce_page_wc-orders` | WordPress's |
| The date a status began | `TransitionGuard`, where it writes the first-entry value | Ours |
| The row's request | `wp_ajax_mizzey_next_step` | Ours |
| Folds, bar, phone rows | One script and one sheet on the two list screens | Ours |
| Order page boxes | `add_meta_box` on `add_meta_boxes_woocommerce_page_wc-orders`; the filters of F-32 | WordPress's |
| Notices | One script | Ours |
| Dashboard | `wp_add_dashboard_widget`, `remove_meta_box` on `wp_dashboard_setup`; `get_user_option_meta-box-order_dashboard` | WordPress's |
| Product tabs | `woocommerce_product_data_tabs`, `woocommerce_product_data_panels` | WooCommerce's |
| Technical tools | `remove_meta_box` on `add_meta_boxes`; `woocommerce_allow_marketplace_suggestions`; `remove_submenu_page` after the access check | WordPress's and WooCommerce's |

## Admin design

Admin design was outside the design scope (owner, 2 December 2026). On 25 December 2026 the owner released it for
the pictures listed above, and they are the authority for how these screens look. A screen with no picture follows
the common base of FR-005 and the table standard, and is not designed further here.

## Decisions taken

The first nine are the owner's, of 25 December 2026. The rest are decided here with the recommended option, under
the owner's standing instruction of 20 December 2026, and each may be overruled by him.

| # | Decision | Reason |
|---|---|---|
| D-1 | Direction A: the light menu | The owner's choice |
| D-2 | The look reaches every admin page, by a common base and not page by page; the block editor's frame takes it and the page being edited does not | The owner's word: the admin must never look patched together. This narrows "the block editor left alone" to the page being edited |
| D-3 | The orders list is picture 13, and it replaces picture 03, the orders drawing of 08 and the "Orders, after" tables of 11 | The owner's approval |
| D-4 | The products list works as picture 13 does, with one script and one set of classes | The owner's word |
| D-5 | A next step in the list. **This changes specs/084 D-7** ("Buttons on the order screen only, not in the list's Actions column") | The owner's approval of picture 13. The reason then was that he had asked for the order screen only |
| D-6 | Short status names in the list, and the queues before the other statuses. **This changes specs/084 D-11** ("Status tabs keep the full register names") | The owner's approval. The register names stay everywhere else and beside every short name |
| D-7 | Our own Order, Placed, Items, Total and Status columns; WooCommerce's start hidden. **This changes specs/084 D-10** in part: the two courier columns it hid stay hidden and the three it kept stay, with shorter headings | The owner's approval. "The Order column already names the customer" is now true of ours |
| D-8 | The courier's controls behind one "Bosta" button, the filters behind one "Filters" button. **This changes specs/084 D-9 and FR-010** (one courier row, always shown). The courier's callback still stays hooked, which was D-9's point | The owner's approval |
| D-9 | Next step, the reason and the documents in a box of their own, first in the side column. **This changes specs/084 FR-001** ("in the order details under Customer") and where specs/087 FR-010's reason field stands. specs/087 D-10 (Send all hidden) and D-11 (the empty courier box hidden by the sheet, not removed) stand | The owner's approval of picture 10 |
| D-10 | The row's button reads "Mark as COD collected". **This changes specs/087 D-9** for the list only; the order page keeps "Mark as COD collected, awaiting remittance" | Picture 13, and the rule of D-6: short in the list, full on the order |
| D-11 | A row asks first only for a step that emails the customer or cannot be undone (F-20's table). The order page keeps specs/084 D-6 | In a list a wrong row is one slip away. On the order page the person has already opened the order they mean |
| D-12 | The row has a nonce of its own and calls the same decision function as the order page | The order page's button has no nonce of its own to share (F-17). One function keeps one set of rules |
| D-13 | No "Mark as delivered" on a Cash to receive row (N-2) | specs/084 D-3 |
| D-14 | Waiting counts On hold, Confirmed and Preparing, from the last status change, 2 days by default | Those are the statuses where the next move is the staff's own |
| D-15 | "Parcel returned" only on the courier's word (N-5) | The words could lead to items put back before the parcel is in hand |
| D-16 | WooCommerce, Status; the Site Editor; the personal data tools; and CoreX's Access and Abilities are not hidden | Each has a contracted task, a warning's link in words, or is the only screen for its job |
| D-17 | Menu lines are removed after the access check, so a hidden page opens by its address | A link from a warning must never lead to "not allowed", and hiding must not pretend to be a permission |
| D-18 | Structure in `admin-lists.css` for everyone, look in `admin-look.css` for the scheme | A person who changes back to WordPress's scheme must still have working lists |
| D-19 | The scheme's sheet is written by hand on the common base, not generated from WordPress's scheme sheet. **This replaces slice 8 and OS-1 of specs/092**, and its line that the scheme "restyles no screen beyond what a WordPress colour scheme does" | The approved pictures change corners, tables and notices, which a generated colour sheet cannot |
| D-20 | The logo is the full logo at the end of the heading, on our pages and the dashboard. **This settles the open question of specs/092** ("where staff see the mark") | The owner's approval |
| D-21 | Site scenarios t207 to t214 | t195 is the highest on main; t196 to t206 belong to open branches |

## For the owner

Real decisions, each with the default this spec takes until he says otherwise.

1. **Should the order page ask first too**, where the list does (confirmed, shipped, delivered, COD collected)?
   Default: no, the order page stays as specs/084 left it.
2. **Who sets the waiting days.** Default: the Administrator, on a tab beside Technical tools. The other choice is
   the Shop manager.
3. **Short description on the product page.** Picture 09 closes it by default. Default: open, since staff fill it.
4. **WordPress's Connectors page and Appearance, Fonts** are technical and are not in picture 12. With General
   hidden, the Settings line would open on Connectors for an Administrator. Default: hidden with the rest.
5. **Bulk actions on a phone.** Default: none; the tick boxes are not shown at 390 px, as picture 13b draws.
6. **The move to the scheme** treats every account on WordPress's default as never having chosen. Default: moved
   once, as he said.

Seen, not changed: the courier's three filters send the browser to the classic list address (specs/084 "Known
limits"); its Clear button's script fails when the button is not printed, so Enter in its fields does nothing; an
order it left as "Processing" stays so. Each is the courier plugin's own.

## Optional safeguards (not owed)

| # | Item | Standing |
|---|---|---|
| OS-1 | Everything under "Improvement criteria" | The owner's own improvement, not owed under the contract. Recorded by the decision drafted in `decision-draft.md`. Never presented as a deliverable |

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| Direction B, the dark menu | Not chosen |
| An Arabic admin | ADM-159a (P2) |
| A dedicated operations console, today's summary | ADM-140, ADM-143 (DEF) |
| Cancel, refund or delivery failure from the list | Not requested; each needs the order page |
| Bulk actions on a phone | Not drawn |
| A look for the staff sign-in page | specs/078 has its own design |
| Hiding by role | ROLE-03, ROLE-04 (DEF) |

## Success Criteria

- **SC-001**: From the orders list, a Confirmed card order reaches Delivered with four presses and two
  confirmations, and the page never loads again.
- **SC-002**: At 1440 px the first order row starts within 300 px of the top of the page, with no notice open. At
  390 px three orders start inside the first screen.
- **SC-003**: Without the courier's cells, our columns add the same number of database queries with 5 orders on the
  page as with 20. WooCommerce asks one of its own for each order (its type, when it checks who may edit it), and
  nothing else grows. What the courier's plugin adds for each cell is its own, and t208 reports it (FR-013).
- **SC-004**: The sweep opens every page of the menu at both widths and passes with only the named exceptions.
- **SC-005**: For a person on another scheme, a picture of each of ten named screens before and after slice 1
  differs in nothing.
- **SC-006**: With scripts off, every control name the orders list and the products list send today is still sent.

## Delivery stage

Contractual stage: S1 for every traced row. Engineering timing: Stage 4, December 2026, on specs/010, 030, 035,
036, 037, 041, 063, 084 and 087, and beside specs/092 and specs/093.

## Slices

Each slice is one pull request by one builder in one session of about 120 steps, test first, orders first. Unit
tests use the PHP harness pattern of `tools/tests` (`test_order_next_steps.py` is the model). Site scenarios run on
the shipped versions (WordPress 7.1.4, WooCommerce 11.1.0, CoreX 0.47.0), over HTTP. Every slice ends with the
guards, the review, the rendered check against its pictures at 390, 782, 1024 and 1440 px in both reading
directions, and a check through real browser requests as Administrator and as Shop manager (#246). Each new class
file is required in `mizzey-site.php` (`test_class_files_loaded.py`).

### Slice 1: the colour scheme, the sheet's base and the table standard

Criteria: AC-1, OI-1, OI-2. FR-001 to FR-010, FR-060, FR-061.

Files: `mizzey-site/src/Admin/AdminLook.php`, `mizzey-site/assets/admin-look.css`, `mizzey-site/mizzey-site.php`,
`tools/tests/test_admin_look.py`, `mizzey-site/tests/integration/t207-admin-look.php`,
`mizzey-site/tests/browser/admin-look-sweep.cjs`, `mizzey-site/tests/browser/admin-look-exceptions.json`.

- Start from the working style sheet. Before anything is added it loses: direction B, the file address of the font,
  every `left` and `right`, every `!important` that answers no other plugin's rule, and the rules for the orders
  filters, which belong to slice 3.
- Unit: the scheme is registered with its sheet; the move takes an account on `modern`, `fresh` or none, leaves
  one on any other scheme and a customer, and runs once; a new staff account starts on it; every rule of FR-004 on
  the sheet as text (size, variables only from the tokens, no physical property, each `!important` commented, hover
  inside its media rule, `:focus-visible`); every selector starts from `.admin-color-mizzey`; no selector names
  `.editor-styles-wrapper`; the CoreX variables of FR-007 are all set.
- Site (t207): as an Administrator on the scheme, the dashboard, the posts list, a page's block editor, the orders
  list and a CoreX page each carry the sheet once and the body class; as a person on another scheme none does; the
  sign-in page does not; after the move the profile's choice of another scheme is kept on the next request.
- Rendered: the sweep over WordPress's own pages (posts, pages, media and its window, comments, users and the
  profile, plugins, themes, updates, tools, every settings page, categories, tags, the edit forms, quick edit) at
  1440 px and 390 px. The table standard measured on the posts and products lists against picture 11; the menu and
  toolbar against picture 01, direction A; contrast figures of the pictures measured, not copied.
- Pins: t103 (the courier's sheet and ours stay off other screens), t77 (the admin in English), t181, t194.

Run: `python -m unittest tools.tests.test_admin_look`; on a test site,
`python mizzey-site/tests/integration/run.py --wp ../site3/wp --only t207`.

### Slice 2: the orders list's columns, queues and marks

Criteria: AC-2, AC-3, OI-3, OI-6. FR-011 to FR-015, FR-023.

Files: `mizzey-site/src/Admin/OrderListColumns.php`, `mizzey-site/src/Admin/OrderListTidy.php` (the hidden
columns), `mizzey-site/src/Orders/TransitionGuard.php` (one meta written), `mizzey-site/src/Orders/StatusModel.php`
(the short names and the time in a status), `mizzey-site/assets/admin-lists.css`, `mizzey-site.php`,
`tools/tests/test_order_list_columns.py`, `tools/tests/test_order_list_tidy.py`,
`mizzey-site/tests/integration/t208-orders-list.php`.

- Unit: the column order and keys after the courier's callback; WooCommerce's four and the earlier five hidden for
  a new person, and added once for a person with a saved choice; the primary column; the sortable fields; the queue
  order, a queue with no order printed with 0, the short names with the full name as title; the time in a status
  from the new meta, from the first-entry value, and none; the waiting mark at each side of the limit and for each
  status; the sync mark for each of the courier's four states; the returned mark with and without the courier's
  code.
- Site (t208): the list's HTML has our columns in order and the courier's three; each cell of FR-012 for an order
  with and without a city, a phone and items; sorting by Order, Placed and Total answers as WooCommerce's did; the
  seven queues and their counts equal the database; a status change writes the meta, and a refused change, an
  out-of-date copy and a visit to the trash leave it; the query count with 5 and with 20 orders is equal without the
  courier's cells, and the count with them is reported (SC-003); every filter of AC-2 still returns the right orders.
- Rendered: picture 13a for the table, without the row button.
- Pins: t70, t77 (order search and bulk status), t81, t181 part B, t194 part D, t51.

### Slice 3: the row's next step, the filters, the Bosta button, the bulk bar and the phone rows

Criteria: AC-2 to AC-6, AC-8, OI-4, OI-5. FR-016 to FR-023.

Files: `mizzey-site/src/Orders/NextSteps.php` (`press`, taken out of `take`),
`mizzey-site/src/Admin/OrderRowStep.php` (the cell, the menu and the request), `mizzey-site/assets/admin-lists.js`,
`mizzey-site/assets/admin-lists.css`, `mizzey-site/assets/admin-plugin-styles.css` (the two rule sets it gives up),
`mizzey-site.php`, `tools/tests/test_order_row_step.py`, `tools/tests/test_order_next_steps.py`,
`tools/tests/test_order_list_tidy.py`, `mizzey-site/tests/browser/admin-lists-unit.cjs`,
`mizzey-site/tests/integration/t209-orders-list-steps.php`.

- Unit: for every status, cash and card, review hold on and off, the row's step equals FR-016 and is always one of
  `NextSteps::buttons`; `press` moves, refuses a stale status, refuses the status the order is in, and refuses a
  step the buttons do not give; `take` gives the same answers as before for every case of
  `test_order_next_steps.py`; the request refuses a missing or wrong nonce, a person without the right, and Cancel,
  Refund and Delivery failed even with a good nonce. Script unit: the fold keeps every control inside its form with
  its name; the labels of the filters that are on; the bar's count; which steps ask.
- Site (t209, over HTTP as a Shop manager): each step of F-20's table made by the request, with the timeline note
  naming the person and the email sent or not as the table says; the same request sent twice moves once; two
  requests at once move once; a request built for an order the courier has since moved changes nothing and answers
  the order as it is; the invoice and slip links of the menu answer as from the order page; with no script the
  list's HTML holds every control name of today and a link in the Next step cell; the courier's Create Pickup and
  Refresh still submit from the list's form.
- Rendered: pictures 13a, 13b and 13c, the dialog, and the keyboard order.
- Pins: t181 (all parts), t194, t70, t81, t77, t51, t54, t103. The rules of specs/084 FR-010 and FR-011 pinned as
  text in `test_order_list_tidy.py` and t103 are changed knowingly; what they protect (the courier's controls
  present and working) stays.

### Slice 4: the order page

Criteria: AC-7, AC-8, OI-7. FR-030 to FR-034.

Files: `mizzey-site/src/Orders/NextSteps.php` (printed by the box), `mizzey-site/src/Admin/OrderPageBoxes.php`,
`mizzey-site/src/Orders/CancellationField.php`, `mizzey-site/src/Invoices/InvoiceRoutes.php` and
`Orders/PackingSlip.php` (their buttons' place), `mizzey-site/src/Shipping/CodReconciliation.php` and
`Payments/PaymentRecord.php` (their panels' place), `mizzey-site/src/Orders/StockPutBack.php` (its hook),
`mizzey-site/assets/order-next-steps.js`, `mizzey-site/assets/admin-plugin-styles.css`, `mizzey-site.php`,
`tools/tests/test_order_page_boxes.py`, `mizzey-site/tests/integration/t210-order-page.php`.

- Unit: the box is added for a saved order and not for a new one; its parts in the order of FR-030; the action of
  FR-033 fires once with the order; the default order, the closed box and the hidden box for a person with no
  choice, and none of them for a person with one.
- Site (t210): the page of a Confirmed cash order has the box first in the side column with the status, buttons,
  reason and documents, and none of them under Customer; a button, a cancel with a reason, a shipment save, a
  remittance and a note each save as before; a Delivery Failed order shows the returned parcel block inside the box
  and its request still answers; the refund panel still opens from the Refund button.
- Rendered: picture 10, the three states, with the first item inside 900 px.
- Pins: t181 part A, t194 parts A to C, t198 (specs/093), t69, t70, t81.

### Slice 5: notices

Criteria: AC-1, OI-8. FR-035 to FR-037.

Files: `mizzey-site/src/Admin/NoticeFold.php`, `mizzey-site/assets/admin-notices.js`,
`mizzey-site/assets/admin-look.css`, `mizzey-site.php`, `mizzey-site/tests/browser/admin-notices-unit.cjs`.

- Script unit: three or more with one error folds the others; two never fold; a notice with a form, the update
  line and WPML's box never fold; the counts by kind; opening moves focus and changes the button's state; a notice
  added later is counted.
- Rendered: picture 04, both halves, with scripts on and off, and read by a screen reader's tree.
- Pins: t157, t158 and t68 (our PayTabs notice still prints and dismisses).

### Slice 6: technical tools

Criteria: AC-13, AC-14, OI-9. FR-050 to FR-055. After slice 2 of specs/092 is merged.

Files: `mizzey-site/src/Admin/TechnicalTools.php`, `mizzey-site/src/Admin/StoreSection.php` (two tabs added to the
list of specs/092), `docs/settings-needed-for-operation.md`, `mizzey-site.php`,
`tools/tests/test_technical_tools.py`, `tools/tests/test_settings_document.py`,
`mizzey-site/tests/integration/t211-technical-tools.php`.

- First, the moment of removal (F-30): the test that a hidden plugin page (Scheduled Actions, CoreX's Data) still
  answers 200 by its address is written before the code.
- Unit: the list equals the "Hidden" rows of the table and holds no dropped item; off by default; only
  `manage_options` saves it; the waiting days are held to 1 to 30.
- Site (t211): with the option off, as Administrator and as Shop manager, the menu holds none of the lines and the
  product and order pages hold neither box nor the tab, and the page's HTML holds no element of them; every hidden
  page still answers by its address for a person who may open it, and still refuses one who may not; the links from
  WordPress's, WooCommerce's and WPML's warnings to Reading, Permalinks and General answer; the option's tab opens;
  with it on, everything is back; a Shop manager cannot open or save the tab.
- Rendered: picture 12.
- Pins: t196 (specs/092), t54, t42 to t45.

### Slice 7: the dashboard and the logo

Criteria: AC-9, AC-10, AC-11, OI-10, OI-12. FR-045 to FR-047.

Files: `mizzey-site/src/Reporting/StoreDashboard.php`, `mizzey-site/src/Admin/AdminLook.php` (the logo),
`mizzey-site/assets/admin/` (the logo file), `mizzey-site/assets/admin-look.css`, `mizzey-site.php`,
`tools/tests/test_dashboard_boxes.py`, `mizzey-site/tests/integration/t212-dashboard-boxes.php`.

- Unit: six boxes with the parts of FR-045; the default order; which of WordPress's and WooCommerce's boxes are
  removed, follow the option or start hidden; the logo's markup and where it is printed.
- Site (t212): every figure, count and link of t75 read from the six boxes and equal to what one box gave; a person
  without the reports right sees none; the logo is on the dashboard and on one of our pages and on no other screen.
- Rendered: picture 05 at 1440 px and the dashboard of picture 08 at 390 px.
- Pins: t75 (changed knowingly: the box ids), t68.

### Slice 8: the products list and the product page

Criteria: AC-3, AC-12, OI-11. FR-040 to FR-042.

Files: `mizzey-site/src/Admin/ProductListColumns.php`, `mizzey-site/src/Catalogue/ProductFields.php` (two tabs),
`mizzey-site/src/Admin/ProductPageBoxes.php`, `mizzey-site/assets/admin-lists.js`,
`mizzey-site/assets/admin-lists.css`, `mizzey-site.php`, `tools/tests/test_product_list_and_page.py`,
`mizzey-site/tests/integration/t213-products-list-and-page.php`.

- Unit: the column order and the three hidden; the two tabs hold the fields that left General, with the same names;
  the default order and closed boxes for a person with no choice.
- Site (t213): search by SKU, title and barcode; each filter; WPML's language links; quick edit and bulk edit;
  the stock sheet download as a bulk action; with no script every control of today; a product saved from the two
  new tabs reads back the same values on the storefront in both languages.
- Rendered: picture 02 for the columns and picture 13 for the controls; picture 09; the products tables of
  picture 11 at 1440, 1024 and 390 px.
- Pins: t76, t77, t137, t67, t197 (specs/093).

### Slice 9: the other plugins' screens, and the whole sweep

Criteria: AC-1, OI-1. FR-005, FR-007, FR-010.

Files: `mizzey-site/assets/admin-look.css`, `mizzey-site/tests/browser/admin-look-sweep.cjs`,
`mizzey-site/tests/browser/admin-look-exceptions.json`, `tools/tests/test_admin_look.py`, t207.

- The sweep is widened to every page of the menu: WooCommerce's own pages, WPML, WP 2FA, the courier, CoreX and our
  own. Each failure is either answered in the common base or, when the part paints itself, entered in the
  exceptions with its reason. No rule is written for one page where a base rule can do it.
- Rendered: pictures 06 and 07.
- Site (t207, grown): a CoreX page carries CoreX's sheets unchanged and our variables after them.
- Pins: t103, t196.

## Files shared with other branches

| File | Who else changes it | What to do |
|---|---|---|
| `mizzey-site/src/Orders/NextSteps.php` | `093-put-back`: its notes split, `ownStock()`, one class name | It merges first. Slices 3 and 4 are built on main after it |
| `mizzey-site/src/Orders/StockPutBack.php` | `093-put-back` adds it, hooked on the order details at 9 | Slice 4 moves that one hook to the action of FR-033 and keeps t198 green |
| `mizzey-site/assets/admin-plugin-styles.css` | `093-put-back` adds eleven lines for its block | Slices 3 and 4 touch other rules; rebase |
| `mizzey-site/src/Admin/StoreSection.php` and the frame of specs/092 | `092-mizzey-admin-section` rewrites them | Its slice 2 merges before our slice 6, and before the logo of slice 7 reaches our pages. If it is late, slice 7 ships the dashboard's logo alone |
| The scheme of specs/092, slice 8 (`AdminScheme.php`, a generated sheet) | `092-mizzey-admin-section` | Not built there. D-19: this spec's slice 1 replaces it, and 092's text is changed in its own pull request |
| The bulk action "Download stock sheet" on the products list | `093-own-stock-sheet-and-returns` | Slice 8 follows it and tests it in the bar |
| `mizzey-site/mizzey-site.php` | Every open branch adds its lines | Lines only; whoever merges second rebases |
| `docs/settings-needed-for-operation.md` | specs/092 slice 7 and specs/093 | Slice 6 is written after them |
| `tools/tests/test_store_section.py` | specs/092: it sweeps every menu page under `mizzey-site/src` | This spec adds no menu page; the two tabs are entries of its list |

The order that avoids conflicts: slices 1 and 2 at once (they touch none of these files); `093-put-back` merged;
slices 3 and 4; slice 5 at any time; slice 2 of specs/092 merged; slices 6 and 7; `093-own-stock-sheet-and-returns`
merged; slice 8; slice 9 last.

## Known limits

- The look is for a person on the Mizzey scheme. A person who changes scheme sees WordPress's look, with our
  columns, queues and row button in it.
- The queue counts on the page are not redrawn after a row's step; they are right on the next load.
- A person who saved a choice of columns or boxes keeps it; the new defaults reach new people and those who never
  chose.
- The confirmations and the folds are script-side. With scripts off no step is made from the list.
- "Waiting" for an order from before the release that stepped back and forward is counted from its first entry into
  its status.
- The courier's "Failed" badge keeps its word.
- A page hidden by "Show technical tools" is hidden, not locked.
- Between 783 px and about 1250 px the orders table may scroll sideways inside its own frame.
- The sweep reads the pages of the menu. A screen reached only from inside another, such as a setup wizard, is
  covered by the common base and not by the sweep.

## Assumptions

- Orders are on WooCommerce's order tables screens (`woocommerce_page_wc-orders`), as specs/030, 084 and 087 assume
  and as the test baseline sets.
- The courier plugin stays at 4.5.7 and CoreX at 0.47.0 until an upgrade follows `docs/stack-and-upgrades.md`. A
  new CoreX design is checked against FR-007 at that upgrade.
- The theme's Inter font file and its `fonts.json` stay where they are.
- The supplied logo set is the one recorded under OD-01.
