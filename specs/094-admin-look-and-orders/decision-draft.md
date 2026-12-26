# Draft entry for DECISIONS.md (no number yet)

This is the text of the decision that specs/094 needs. It is a draft: it gets its number, and its place in
`DECISIONS.md`, in the day's records pull request, after the owner has read it.

## 2026-12-25 - D-nn: the store's look in the admin, the orders list, and technical tools

**Status: the owner's decision of 25 December 2026. `client_confirmed: false`.** It adds no register row and changes
no fee, stage or date.

| Question | Ruling or decision |
|---|---|
| How this work stands under M-1 | In two parts. What the register rows carry is kept and tested as contractual criteria: the admin in English and presented consistently (ADM-159), the order search and filters (ADM-85, ADM-157), the order detail (ADM-86), the one status validation (ADM-87), the standard bulk actions (ADM-154), the invoice and packing slip (ADM-92, ADM-93), order status checks on a phone (ADM-160), finding a product (ADM-152), the dashboard's figures (ADM-01 to ADM-15 as traced) and the roles (ROLE-08, ROLE-09). Everything else in specs/094 is **the owner's own improvement, not owed under the contract**: the Mizzey colour scheme and its sheet, the logo, the orders list's own columns, queues, marks, row button, folds and phone rows, the same on the products list, the new order of the boxes on the order page and the product page, the folded notices, the six dashboard boxes and "Show technical tools". It reduces nothing that is owed and is never presented as a contracted deliverable. This is the record that specs/092, OS-1, waited for |
| The look | The storefront's look in the admin with the light menu (direction A), as one WordPress admin colour scheme, "Mizzey", with one style sheet that WordPress loads only for a person on that scheme. Staff on WordPress's default scheme are moved to it once and may change back; anyone on another scheme is left alone |
| How far it reaches | Every admin page, through a common base on WordPress's own classes and admin colour variables, not page by page. In the block editor the frame takes the colours and the page being edited keeps the storefront's look. The sign-in page is not touched. Screens that paint themselves keep the parts specs/094 names, each with its reason |
| Admin design | The ruling of 2 December 2026 ("admin design is outside the design scope") is lifted for the approved pictures of 25 December 2026, which are the authority for how those screens look |
| The orders list | Picture 13 replaces the earlier orders drawings. Our own Order, Placed, Items, Total and Status columns; the courier's three kept; seven queues first; the search first; filters and the courier's controls each behind one button; bulk actions as a bar; phone rows |
| A next step in the list | Yes, for the forward status steps only, through the same decision code and guard as the order page, answering in place. **This changes specs/084 D-7.** A row never cancels, refunds, marks a delivery failed or records a remittance. It asks first only where the step emails the customer or cannot be undone: confirmed, shipped, delivered, COD collected |
| Short status names | In the list only, with the register name beside each for a pointer and a screen reader. **This changes specs/084 D-11.** specs/087 D-9 is changed for the list alone: the row's button reads "Mark as COD collected" |
| Other earlier decisions changed | specs/084 D-10 in part (WooCommerce's own columns start hidden behind ours; the courier columns stand as it left them), specs/084 D-9 and FR-010 (the courier's row is now behind a button; its callback stays hooked), specs/084 FR-001 and specs/087 FR-010 (Next step, the reason and the documents move to a box of their own). specs/087 D-10 and D-11 stand. specs/092 slice 8 and its scheme text are replaced by specs/094 slice 1 |
| Waiting | An order in On hold, Confirmed or Preparing is marked when it has been in that status longer than a set number of days, 2 by default, counted from its last status change |
| Technical tools | One option, off by default, for Administrators only. While it is off, the listed boxes, tab and menu lines are not printed for anyone; they are removed, never hidden by styles. Hiding is not a permission and the page says so: a hidden page still opens by its address for a person whose role allows it |
| Not hidden, though drawn | WooCommerce's Status page, the Site Editor, the personal data tools and CoreX's Access and Abilities: each carries a contracted staff task, a warning's link or the only screen for its job. Customize is not in the menu of this theme, so there is nothing to hide |
| The products list | Works the way the approved orders list does, with the same script and classes; its columns and what starts hidden are as drawn |
| The logo | The full Mizzey logo as supplied, small, at the end of the page heading of the store's own pages and the dashboard only |
| The dashboard | The one box becomes six, with only the figures it already has |
| Left to the owner, with the default taken | Whether the order page asks first as the list does (default: no); who sets the waiting days (default: the Administrator); whether Short description stays open on the product page (default: open, since staff fill it); whether WordPress's Connectors and Fonts pages join the hidden list (default: yes) |
