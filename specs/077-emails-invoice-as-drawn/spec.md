# Feature Specification: the emails and the invoice as drawn

**Feature Branch**: `077-emails-invoice-as-drawn`

**Created**: 2026-12-12

**Status**: In build, slices 1, 2 and 3 built with their review fixes; slice 4 built; slice 5 built, with its review fixes (21 December 2026); slice 6 built, with its review fixes (23 December 2026)

**Work type**: requirement

**Input**: The owner's Stage 3 build order, after the order confirmed page. Bring the customer emails of
`021-emails`, sent through `045-email-transport`, and the mPDF invoice of `023-invoice` to the final Concept 1
boards `C1-Email.dc.html` and `C1-Invoice.dc.html` in `design/working-briefs/2026-12-03-stage-3-boards/project/`.
Keep the events, recipients, payment rules and rights to the document already built.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| NOTF-01 | P1 | S1 | Account created: welcome, verification, discount details |
| NOTF-02 | P1 | S1 | Order confirmed: order number and summary |
| NOTF-03 | P1 | S1 | Payment failed: retry prompt |
| NOTF-04 | P1 | S1 | Shipped: carrier and tracking number |
| NOTF-06 | P1 | S1 | Delivered: confirmation and review invitation |
| NOTF-08 | P1-L | S1 | Refund completed, using the standard WooCommerce refunded-order email |
| NOTF-11 | P1 | S1 | Sending governed by marketing and transactional consent |
| NOTF-12 | P1-L | S1 | Frequency limits respected |
| NOTF-13 | P1 | S1 | Compliance with email provider policies |
| ADM-92 | P1-L | S1 | Print / download invoice |
| ACCT-12 | P1-L | S1 | Download invoice |
| AUTH-04 | P1 | S1 | Forgot / reset password |
| AUTH-16 | P1 | S1 | Password reset link is single-use and time-limited |
| AUTH-12 | P1-L | S1 | Passwordless email sign-in link as an alternative to remembering a password |
| ACCT-03 | P1 | S1 | Change password |
| HOME-09 | P1 | S1 | Newsletter / account signup prompt |
| NFR-12a | P1-L | S2 | Privacy: Automated data export and deletion request handling |
| ACCT-13 | P1-L | S2 | Account deletion request |

Register stage S1 is the first release. The build plan delivers these surfaces with Stage 3 (D-22). NFR-12a and
ACCT-13 are register stage S2; slice 5 only draws the emails WordPress already sends for them, built at Stage 3
timing with the other letters, and owes nothing more of S2 here.
Stories in Functional Specification MS-SPC-2026-032 v1.4 are the notification stories of 021, US-18-06
(the invoice part) and US-10-03 (download). #285 owns the notifications, #280 the invoice and #308 its
download from My Account. Each row stays with its PBI.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| INT-05 | P1 | #284, the sender, relay and failure reporting in 045 |
| AUTH-05 | P1 | The separate verification code already sent by 068 |
| REV-05 | P1 | #309, the invitation and its review links in 020 |
| PAY-22 | P3 | The InstaPay frames are outside launch scope (073) |
| INT-17 | OUT | The Egyptian Tax Authority e-receipt belongs to the accounting or ERP system (EX-32) |

## Open contract items

- **OD-11** fixes email only at launch. NOTF-08 keeps the standard WooCommerce refund email. NOTF-12 keeps
  one send per event as in 021.
- **OD-09, CR-12 and OD-18** leave tax treatment and legal details with the client. Use order tax lines and
  synthetic seller settings for checks. Acceptance of those details in 023 still waits for the client's inputs.
- **I-10 and OD-18** leave the live relay account, sender and domain authentication with the client. They gate
  live sending. Staging captures mail.
- **CX-01** relates to invoice access. D-10 and D-11 stand pending client acknowledgement. This work changes
  no role or permission and takes no acceptance of the Accountant role.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | The shopper receives the verification code in the message body and, on account creation, a welcome with the terms and code of any welcome discount issued | NOTF-01 | provisional |
| AC-2 | The confirmation identifies the order and shows its items, quantities, savings, delivery and total as recorded, in the order's language | NOTF-02 | provisional |
| AC-3 | On a failed payment that can be retried, Try again opens payment for that same order | NOTF-03 | provisional |
| AC-4 | The shipped email gives the carrier and tracking number or says they will follow. If both arrive later while the parcel is on its way, one follow-up gives both | NOTF-04, NOTF-12 | provisional |
| AC-5 | A delivered order brings a delivery confirmation and the existing invitation with links to review the eligible items | NOTF-06 | provisional |
| AC-6 | A partial or full refund brings WooCommerce's standard refunded-order email with the correct order and refund amount | NOTF-08 | provisional |
| AC-7 | With marketing declined, the shopper still receives the transactional messages and receives no marketing message | NOTF-11 | provisional |
| AC-8 | Replaying the same shipment event or correcting tracking after the follow-up produces no duplicate email | NOTF-12 | provisional |
| AC-9 | Captured mail uses the configured transactional sender and goes only to the intended account or order address through the existing mail service | NOTF-13 | provisional |
| AC-10 | Staff can download and print the paid order's A4 invoice from the order and the orders list. A second download keeps its number and issue date | ADM-92 | provisional |
| AC-11 | The signed-in shopper can download the same invoice from their orders. Another shopper and a request without a valid order nonce are refused | ACCT-12 | provisional |
| AC-12 | In English and Arabic the PDF shows the configured seller, billing customer, items and amounts charged. The total, refunds and net agree with the order across page breaks | ADM-92, ACCT-12 | provisional |

All criteria are provisional. Automated checks and manual staging review precede client acceptance under
MS-UAT-2026-027. Record workflow completion, technical verification and contractual acceptance separately.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - The order is confirmed (Priority: High)

1. **Given** a placed order, **When** the shopper opens Order confirmed, **Then** the tick and thank you come
   first, followed by what happens next, the order number and date, and Confirmed, Packed, On its way and
   Delivered with Confirmed marked in Indigo. The next update is by email.
2. **Given** several items, **Then** each has its picture where available, full name, options, quantity and line
   amount. Subtotal, Saved on offers when earned, Delivery and Total precede the delivery address and payment
   details. Cash on delivery shows what is due on arrival. Show the actual service and estimate when known.
3. **Given** the phone frame, **Then** the address and payment stack. Track your order and View order details
   use the shopper's existing routes. The help links, store promises and reason for receiving the email follow.

### User Story 2 - Trying payment again (Priority: High)

1. **Given** a failed payment, **When** the shopper opens Payment failed, **Then** they see the failure, order
   and date, the numbered What to do panel, the lines and totals, then Try again. Choose another way to pay
   appears only when another method is available through the existing payment page.
2. **Given** an uncertain charge or no recorded reservation, **Then** the message makes no assurance about
   a debit or how long items are held. An order that no longer needs payment offers no retry.

### User Story 3 - Following the parcel and the refund (Priority: High)

1. **Given** Shipped before tracking is complete, **When** both details become known during Shipped or Out for
   Delivery, **Then** the short follow-up shows them and links to the carrier page when supplied. After delivery
   no tracking follow-up goes out.
2. **Given** delivery, **Then** the confirmation marks Delivered and the existing invitation keeps its review
   links. **Given** a refund, **Then** the standard message distinguishes a partial refund from a full one.

### User Story 4 - Confirming the address and receiving the welcome (Priority: High)

1. **Given** registration, **When** the shopper opens Confirm your email, the code, **Then** the default subject
   is “Confirm your email for Mizzey” or “تأكيد بريدك في ميزي”. The instruction, six selectable digits in a
   quiet panel, ten-minute lifetime and advice to ignore an unrequested code follow the heading. The code
   appears only in the body, never in the subject or headers.
2. **Given** the account is now confirmed, **Then** Welcome greets the shopper and shows the first-order gift
   panel with the actual benefit, code, use limit, minimum and expiry where applicable. Without a gift the
   panel is absent. There is no second verification step.

### User Story 5 - Keeping a printable receipt (Priority: High)

1. **Given** an eligible order, **When** the shopper or staff download it, **Then** the receipt card has an
   Indigo head with the supplied logo, Invoice, the prominent order number, invoice number and date. Seller
   and Customer sit side by side above Date of issue and Order date.
2. **Given** one item or three, **Then** Item, Qty, Unit price and Amount include full names and options.
   The shaded totals panel follows the last line (owner's ruling, 21 December 2026; see Slice 4). A discount carries its code and rate where known,
   between Subtotal and Delivery. Fees and tax follow the order. Included tax is identified and never added twice.
   Total precedes the payment pill, Paid by card or Cash on delivery as applicable.
3. **Given** the twelve-item specimen, **Then** eight lines precede “Continues on page 2”. The short continued
   head repeats the order and invoice numbers above the column headings and remaining four lines. Totals and
   payment appear once, on the last page. Each page carries the applicable tax and returns note and Page x of y.

### Edge Cases

- On the invoice, long bilingual names and options wrap. Keep each item together and move the break earlier if needed.
  The twelve-item example sets no fixed row limit.
- In the customer emails a long product name is cut as board Email-Order-Long draws it: at a word, ended with "…", 66
  characters at most with the ellipsis, about two lines of the 600 email's name column, in both languages, in the order rows and
  the review rows (`Layout::shortName`). A word longer than half of that is cut where it must be. The plain-text part,
  the picture texts and the links keep the full name. Options wrap.
- Departure from the 375 frame of Email-Delivered: on a phone (up to 600) "Write a review" stands under the product's
  name, not beside it, so the name has the row's full width; the link stays a 44 px target. The frame draws the card 351
  wide, but the Gmail app adds its own margin and shows it 319 wide, where a name beside the link has too little room. At 600 it
  stays beside the name, as drawn.
- A mail program that drops the style block (the Gmail app with an address that is not Google's) shows the phone form:
  the inline paddings are the phone's and a `min-width: 601px` rule gives a wide screen the 600 ones. The address and
  payment boxes stand side by side from 440 px of room and stack below it by their own widths, with no media query.
- A totals label takes one line while its row has room; a long payment value wraps instead. An amount never splits. A
  long unbroken word in an address breaks inside its box.
- In the plain text, the quantity and the price of an item each take a line of their own, in both languages.
- Pictures with dark lines carry their own light ground (white, or the box's Indigo 50), so they read when Gmail darkens
  the email and ignores our dark rules. The ground is a soft chip (corners of 6 px, 8 px for the footer logo, as the dark
  frame draws them): on the light email it cannot be seen. The footer logo's file has 8 px of white round the artwork; the logo itself is
  drawn at the same size and place.
- An unpaid order gets no number. Cancelled, failed and undelivered orders offer no invoice and keep any number
  already issued. A refunded order retains its invoice and shows refunds and net paid.
- A missing first name leaves a complete greeting. Missing pictures, addresses or links leave no empty controls.
  A free delivery line reads “Free” only when the order supports it.
- Blocked or broken pictures never move the layout (the owner's report of 21 December 2026: in Gmail the logo
  circle and the "Fast delivery" box went wide). Every picture carries its drawn width and height as attributes
  and as inline width, height and max-width, has a short translated alt text (empty for a decorative icon) in a
  small size that cannot wrap, and has no lazy loading, srcset or sizes. Each box that holds a picture has a fixed
  width and height and hides what spills out. This sharpens FR-003.
- Every email fits a 375 and a 320 px screen without web fonts, in English and Arabic (the owner's ruling of
  21 December 2026). The 376 to 382 px overflow came from an order item without a picture: its row had two cells, so
  the name sat in the 64 px picture column. Every item row keeps the 64 column and its empty 62 by 62 box (board
  Email-Order-Long), the name in the name column, the amount in its own, the top rule full width, in every order
  email in both languages. Text breaks at spaces first; a word splits only when it alone is wider than its cell
  (a product name on a 320 screen), and a label (Total, Subtotal, Refund reference) never splits inside a word.
  An amount, also inside a sentence, the order number, the date in the Order confirmed pill (board Email-Delivered splits its own line inside the date at 375, so that
  one follows the board), the six-digit code and a refund
  reference or tracking number of up to 16 characters each stay on one line; a longer code may break anywhere.
  "Write a review" stays on one line as drawn. The delivery vans are decorative
  (empty alt); the footer logo's alt text is set like the band logo's, white on dark and Royal Indigo on light.

## Native coverage

| Need | Native mechanism | Verdict |
|---|---|---|
| Account and order mail | WooCommerce new account, processing, on-hold, failed, completed and refunded emails, WCML and `OrderLanguage` | Keep the events and language. The standard bodies lack the board's panels and progress line. Reuse `Emails/Layout` and `CodeEmail`; `EmailAdditions` is retired by slice 3 |
| Shipment and review | `Shipped`, `ShippedEmail` and `Reviews/ReviewInvitationEmail` | Keep their checks and links. Their existing bodies need the shared layout |
| Delivery | WooCommerce and WordPress mail through `Emails/Transport` | Covered by 045. No transport or preview change |
| Printable invoice | `Invoices/InvoiceDocument` and `InvoicePdf` currently print simple tables in mPDF | The receipt card, payment pill and continued pages need invoice-specific styling. Keep `InvoiceSettings`, `InvoiceNumber` and `InvoiceRoutes` and leave the shared renderer's packing slip unchanged |

## Requirements

### Functional Requirements

- **FR-001**: Every in-scope HTML email MUST use E1, the white panel over the Deep Indigo band with the white
  logo. At 600 px maximum the 552 px card overlaps by 72 px. At 375 px the 351 px card overlaps by 56 px in
  one column. Keep the rounded corners, centred status and heading, quiet panels and one primary Indigo pill
  where an action is drawn. Use solid #263B73 when gradients fail and square button corners in Outlook.
  Slice 6 replaces the overlap: the header follows board Email-Header and nothing depends on a negative margin.
- **FR-002**: Layout MUST use presentation tables and inline styles. Gmail, Outlook and Apple Mail MUST retain
  the message and actions without a style sheet or web fonts. Use Inter, Arial Black, Arial, sans-serif for
  English headings, Inter, Arial, Helvetica, sans-serif for body text and Tajawal, Inter, Tahoma, Arial,
  sans-serif for Arabic. In dark mode, as Emails-Main draws it, show the white logo straight on the footer
  140 wide, height from the file (47), with no chip, the authenticity and returns icons plain, only the van on a 48 by 21 light chip, and
  lighten Indigo text for contrast.
- **FR-003**: Images MUST be optional. Give meaningful images text alternatives and decorative ones empty alt
  text. Status, products, codes, totals and actions MUST remain readable with images off. Each send MUST
  include a plain-text part with the same facts, codes and usable link addresses.
- **FR-004**: The shared foot MUST show the configured help links (Chat on WhatsApp, Help and FAQ, Returns),
  the authenticity, delivery and returns promises, logo, reason for receipt and configured postal address.
  WhatsApp is shopper-initiated help only. Launch notifications MUST be email only. No email may promise
  a call, phone message, SMS or automated WhatsApp update.
- **FR-005**: The shopper's language MUST govern account mail and the saved order language MUST govern order
  mail and the PDF, even for staff downloads. Translate subjects, labels, actions, notes and page counts.
  Mirror Arabic right to left. Isolate Western digits, codes, references, email addresses and amounts left to
  right. PDF money follows the board: it ends at its column's or the totals panel's end, the right in English
  and the left in Arabic, as C1-Invoice draws it (slice 4, on the owner's standing word to take the recommended option, 20 December).
- **FR-006**: Emails and PDFs MUST use the supplied logo artwork unchanged. No orange smile or arc shape
  anywhere. No orange text or orange progress marker. Never expose a stock number. Ordered quantities remain.
- **FR-007**: Order mail MUST keep 021's triggers, consent, frequency and recipient checks and 045's sender,
  relay and masked failure reporting. Only test addresses may be used in tests. The existing preview tool
  MUST stay unchanged and send only to the owner's addresses.
- **FR-008**: The PDF MUST follow the A4 receipt card chosen on 2 December, centred at the board's 620 px
  card width on a 794 px page at 96 dpi, with a fine Indigo outline and rounded corners. Render locally
  through mPDF with joined Arabic letters and a legible black and white print. Keep 023's numbering, paid
  status rules, per-order nonce and ownership or staff permission checks.
- **FR-009**: The seller's legal name, address, contact details, tax registration number, commercial register
  number and legal note MUST be placeholders the owner fills in settings. Reuse existing settings and omit
  empty lines. Never hard-code legal details, a tax rate or a specimen value.
- **FR-010**: All amounts MUST come from the saved order in its currency and precision, including discounts,
  fees, delivery, tax and refunds. Changing a catalogue price or the viewer's currency MUST leave the invoice
  unchanged. Keep amounts together and clear of page breaks and footers.

### Key Entities

- **Customer email**: the existing event, recipient, language, subject, HTML and plain-text parts.
- **Invoice**: the existing number and issue date, seller settings, billing details and the order's recorded lines,
  totals, payment method and refunds.

## Optional safeguards (not owed)

- None.

## Future or Option C items (not built)

- C1-Email also draws four InstaPay frames in English and Arabic at 600 px only. “Pay for your order with
  InstaPay” and “InstaPay reminder, a few hours left” show transfer instructions and a deadline. “Payment
  confirmed” shows the reference and tracking action. “Order cancelled, no payment arrived” offers Order
  again and reply help. These and the invoice's “InstaPay confirmed” pill stay outside launch (PAY-22).
- No tax authority integration, generated UUID or QR code, invoice email attachment, new notification event,
  template editor or additional channel.

## Success Criteria

- **SC-001**: Every in-scope message can be read and acted on in both languages with images and web fonts off.
- **SC-002**: Every eligible download agrees with the order down to the last line, including after a refund.
- **SC-003**: Every drawn launch frame has a recorded comparison. No stock number or board specimen reaches a shopper.

## Delivery stage

Contractual stage: S1, delivered with Stage 3 (D-22). Engineering timing: December 2026, after the order confirmed page.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Compare each affected output with its named frame at the drawn size. Measure spacing, type, colours and alignment. List differences and fix each or record the owner's acceptance |
| K-2 | Repeat in Arabic with mixed names and long lines. Check direction, digit order, PDF money at its column's end as drawn, translation and absence of stock figures, specimen data and added logo decoration |
| K-3 | For mail, inspect the received HTML and plain text at 600 and 375 in Gmail, Outlook and Apple Mail, light and dark, with images and web fonts blocked. Check links, text contrast, no horizontal scrolling and one send per intended event |
| K-4 | For invoices, compare rendered A4 pages and a monochrome print. Check the one, three, discounted and twelve-item cases, refunds, missing settings, page counts, access refusals and the unchanged packing slip |
| K-5 | Automate event, recipient, consent, payment, shipment, amount and permission checks as applicable. Run the regression tests of 021, 023, 045 and 068 and the full suite |
| K-6 | On isolated staging use synthetic orders and real browser requests in both languages. Inspect captured mail and downloaded PDFs. Record scripted checks separately from manual review |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | Shared layout and order received | C1-Email E1, Order confirmed EN and AR at 600 and 375, Dark mode as mail apps show it EN 600 | #285 |
| 2 | Failed payment, shipment, tracking, delivery, review and refund | C1-Email Payment failed EN and AR at 600 and 375, Order confirmed progress and summary reused for undrawn updates | #285 |
| 3 | Account welcome and verification | C1-Email Welcome and Confirm your email, the code, each EN and AR at 600 and 375 | #285 |
| 4 | Printable receipt and download | C1-Invoice ac-invoice default three items A4 EN and AR, payment status strip, one item, with a discount, twelve items pages 1 and 2 A4 EN | #280, #308 |
| 5 | Sign-in link, passwords, letters and Stay in touch | Email-Sign-In, Email-Password, Email-Letters, Email-Stay-In-Touch (Email-Address and Emails-Main govern where frames differ) | #285 |
| 6 | Every remaining email, and one header that holds in Gmail (6a customer, 6b staff) | Email-Header, Email-Order-Other (Note, Order details), Email-Staff; the brief of 1 December 2026 for subjects | #285 |

Slices 2 and 3 need 1. Slice 4 can proceed independently. Slice 6 needs 1 to 5 and the Email-Header and Email-Staff boards; 6b needs 6a. Both languages are checked in each slice.

Slice 1 built: `MizzeySite\Emails\OrderConfirmed` draws WooCommerce's own processing-order email (its event,
recipient, settings and subject kept) in the shared layout, through one template, `templates/emails/order-confirmed.php`,
sent as HTML with a plain-text part. `Layout` gained the two-line heading, the order pill, the button and the link;
`email.css` the 375 stacking and the dark colours for the new parts. Proved by `tools/tests/test_order_confirmed_email.py`
and `mizzey-site/tests/browser/order-confirmed-email-unit.cjs` (Chromium and WebKit, 600 and 375, dark); the send
scenario is `t171-order-confirmed-email`. The on-hold email (card payment being confirmed) stays WooCommerce's until
slice 2.

Slice 2 built: `MizzeySite\Emails\OrderUpdates` draws WooCommerce's own failed, on-hold, completed and refunded
(partial and full) emails in the shared layout through `templates/emails/order-update.php`, their events, recipients,
settings and subjects kept, sent as HTML with a plain-text part. The Shipped email and its tracking follow-up
(`ShippedEmail`) and the review invitation (`ReviewInvitationEmail`) render through the same class. Failed shows Try
again only when the order still needs payment, linked to its own pay page. The tracking panel and Track shipment show
only with a tracking number. The completed email is the Delivered email and carries the review ask, so the separate
invitation is not sent for a completed order while that email is on; the cash-collected path keeps the invitation,
drawn as Delivered. Refunds show the refunded amount exactly, the refund rows, Net paid and the refund reference.
Undrawn states reuse Order confirmed's progress and summary. Proved by `tools/tests/test_order_update_emails.py`;
the send scenario is `t172-order-update-emails`.

Slice 2 rules settled on 20 December 2026: one Delivered email per order (order meta `_mizzey_delivered_emailed`), whichever path sends it first; a staff resend still sends, without the review block once the shopper was invited. A shopper who opted out of review invitations still receives the Delivered email, without the review block, because delivery is a transactional notice. The pay-again line that `EmailAdditions` added and the refund reference that `RefundReference` added after the order table are removed: the templates draw both.

Slice 2 follow-up (20 December 2026): a cash-on-delivery order refunded or cancelled before the cash was collected was never paid, so its email never says "we have refunded". A full cancellation is titled "Your order is cancelled." and says nothing is owed; a partial one is titled "Your order was updated.", lists each amount taken off and the new amount to pay on delivery. No refund amount is shown as money returned, and the subject says cancelled or updated. Once the cash is collected (a delivered status or Bosta's delivery date), a later refund is a refund of money paid, and amounts taken off before it stay "Taken off" rows outside the refunded total (slice 3 review). Proved by `tools/tests/test_order_update_emails.py` (`CashOrderCancelledBeforeCollection`).

Slice 3 built: `MizzeySite\Emails\AccountWelcome` draws WooCommerce's own new-account email (its event, recipient, on and off setting and subject kept; it ignores the email's Heading and Additional content settings, as the board draws neither; sent once as HTML with a plain-text part) in the shared layout through `templates/emails/account-welcome.php`: the greeting by first name (or without one), Go to your account, the set-password link only when WooCommerce made the password, and the first-order gift panel (what it gives, the code on its chip in upper case on one line, one use, the minimum, the most it takes off when the gift has a maximum, the days left) only while the gift can be used (BR-001). The Welcome is written in the language the shopper signed up in, saved with the account before WooCommerce sends it. It replaces the welcome line `EmailAdditions` added, and `EmailAdditions` is removed. `CodeEmail` keeps the code step as it is (lifetime, tries, limits, one send per code) and now words its lead, its ignore line and the footer reason for the purpose: a new account or a changed email. The code appears once, in the body only, left to right in Arabic too. Neither email carries marketing content. Proved by `tools/tests/test_account_emails.py` and `mizzey-site/tests/browser/account-emails-unit.cjs` (Emails-Main, Email-Welcome-States and Email-Address frames, EN and AR at 600 and 375, Chromium and WebKit); the send scenario is `t173-account-emails`.

Slice 5 built (AUTH-04, AUTH-16, AUTH-12, ACCT-03, HOME-09, NFR-12a, ACCT-13): `MizzeySite\Emails\AccountLetters` draws the sign-in link, password reset, set-password, password changed, email address changed, the privacy confirm (export and erasure), data ready, request complete and Stay in touch emails in the shared layout, HTML with a plain-text part, each with its board's hidden preview line. `MizzeySite\Emails\LetterMail` takes each over in place: WordPress's own filters for the reset, set-password, password and email changed and privacy emails (their events and recipients kept, and the reset and set-password links keep WordPress's own key and expiry), WooCommerce's own reset email through its template, our sign-in link sender (its rate limits kept) and the Stay in touch email (its List-Unsubscribe headers kept). Subjects follow the boards, in the recipient's language (the body's): Reset your password (WordPress's reset; WooCommerce's only while staff have written no subject of their own), Set your password, Your password was changed, Your email address was changed, Confirm your request (export and erasure requests only), Your request is complete, Your data is ready, and the Arabic Stay in touch subject as drawn. The email changed letter greets the name as it was before the change and never shows the new address. The data ready date is now plus the lifetime WordPress passes in seconds. Another request kind, or an email without the core link, is left as WordPress wrote it. Proving tests: `tools/tests/test_letter_mail.py`, `tools/tests/test_account_letters.py` (with the preview lines of slices 1 to 3 in their own unit tests), the browser check `mizzey-site/tests/browser/account-letters-unit.cjs`, and the scenario `t175-account-letters` (WooCommerce's reset, the plain part at PHPMailer, the Arabic subjects and the language restored after the send).

Slice 4 is built (branch `077-invoice-s4`): the receipt card in mPDF set in Inter and Tajawal, embedded as subsets
from static TTFs that `tools/invoice_fonts.py` makes from the theme's own woff2 files (kept in
`mizzey-site/assets/fonts/invoice/` with their OFL licences; DejaVu Sans only as the fallback for a missing glyph), the download from the account order, unit tests and an A4 render check against the frames, and
scenario t174. It waits for review and the staging checks of K-6.

Slice 4 fix round (21 December, after review): every line set in the receipt is isolated in its own text's direction
against the receipt's, so a Latin name, address or option reads whole on an Arabic receipt and an Arabic name keeps its
brackets on an English one; figures and "14%" in Arabic text read left to right as drawn; Arabic money keeps the space
between the figures and "ج.م"; the seller's legal name, address and note are WPML admin texts, printed in the order's
language; a totals label that wraps takes its height; a long payment title is cut inside its pill, clear of "Payment
method"; a customer block that leaves no room moves the lines to the next page; the Arabic outline sits on the card;
the tick and the head's Persimmon dot are as drawn. The download gives an unknown order, a missing or wrong nonce and a
refused user the same answer, and limits a customer to 10 downloads a minute (then the same answer with 429); staff are
not limited. Limit: the A4 render check needs
PyMuPDF, which CI does not install, so it runs locally before each merge.

Slice 4 seller fix (21 December, the owner's preview of an order with no invoice settings): a seller with no name and
no lines prints no Seller block and no label, and the customer block takes the start position (the left in English, the
right in Arabic); any one seller detail set brings the block back as drawn (FR-009). Kept as drawn: the A4 794 by 1123
page with the 620 px card centred (87 to 707, 40 px page padding); the totals panel's place is the owner's ruling of the
same day, below. Proved by `tools/tests/test_invoice_pdf_render.py` (`bare`, `bare_ar`, `phone_only`).

Slice 4 totals ruling (owner's ruling, 21 December 2026, in chat, departing from C1-Invoice's totals panel pinned to the
card foot): "the totals come right after the items". On the last page the panel starts the card body's 20 px section gap
(the board's gap between the parties, the dates and the lines) after the last line, for any number of lines, and the card
ends its 28 px bottom padding after the panel; it no longer stretches to the page foot. The page foot (note and page
count) keeps its place at the foot of the page, and pages that continue, the A4 page and the 620 px card are unchanged.
Proved by `test_us5_the_totals_follow_the_last_line_and_the_card_ends_after_them` (one and three lines, EN and AR, twelve
lines over two pages).

Pictures fix (owner's report, 21 December 2026; second round 22 December after review): every email picture keeps its
drawn size with pictures blocked or broken, and the emails fit 375 and 320 by the rules in Edge Cases (the unpictured
item row, breaking at spaces first, whole labels and one-line amounts, numbers, dates and codes, decorative vans, the
styled footer alt). Proved by `tools/tests/test_email_pictures.py` (every email, EN and AR) and
`mizzey-site/tests/browser/email-pictures-blocked-unit.cjs` (Chromium and WebKit, 600, 375 and 320, without web fonts,
pictures served and blocked, light and, at 375 and 320, dark; the code with and without the style block at 375, 360
and 320); Delivered also with long review names, one 66 characters whose first word is wider than its cell). A review
name, like an item name, may split a word only when it alone is wider than its cell (re-check, 22 December).

### Slice 6: every remaining email, and one header that holds in Gmail

**Why.** Slices 1 to 5 drew the customer emails that had frames and kept WooCommerce's subjects. The owner's ruling
of 23 December 2026: every email the store can send is finished in Stage 3, in the Mizzey design, in both languages.
This slice closes the list below. Nothing in it adds an event, a recipient or a channel.

**Register trace.** Customer emails: NOTF-01, NOTF-02, NOTF-03, NOTF-04, NOTF-06, NOTF-08, NOTF-11, NOTF-12, NOTF-13,
and AUTH-05 for the code. Staff emails present what other rows already send: REV-03 (a review waits, 020), NFR-10
(security alerts, 070), INT-16 and ERP-10 (the ERP alerts, 079 S-2), ADM-90 and ORD-02 (cancelled and failed
orders). Context only, nothing owed here: ADM-75 (P1-E, low and out-of-stock alerts as a capability, behind PRE-09),
NOTF-14 (P1-L S2, admin-editable templates), NOTF-10 (P2, abandoned cart), INT-05 (the mail service, 045). The
customer note and Order details emails are WooCommerce's own behaviour with no register row of their own; they are
drawn (brief of 1 December 2026, 1.6 and 1.7) and are presented here, not added. PBI #285.

**The inventory.** Built from the code on 23 December 2026 (WooCommerce 11.1.3's `WC_Emails::init` and its direct
`wp_mail` and `wc_mail` calls, every `wp_mail` call in WordPress core, in `mizzey-site` and `mizzey-theme`, and in
the installed third-party plugins). "State" is the store's setting on that day where it was seen, else the code's
default; the automatic check of S6-9 reads the real state. "Look" is WC (WooCommerce's template), text (plain
text), own (the sender's own HTML) or drawn (the shared layout). {n} is the order number.

Customer emails:

| # | Email (id) | Trigger | State | Language | Look | Subject today (EN) | This slice |
|---|---|---|---|---|---|---|---|
| C1 | Order confirmed (`customer_processing_order`) | Order reaches processing | on | order's | drawn (s1) | Your Mizzey order has been received! | 6a: subject |
| C2 | Payment being confirmed (`customer_on_hold_order`) | Order on hold | on | order's | drawn (s2) | Your Mizzey order has been received! | 6a: subject |
| C3 | Payment failed (`customer_failed_order`) | Order failed | on | order's | drawn (s2) | Your order at Mizzey was unsuccessful | 6a: subject |
| C4 | Shipped (`mizzey_customer_shipped`) | Order shipped | on | order's | drawn (s2) | Your order #{n} is on its way | 6a: subject |
| C5 | Tracking details (same class, follow-up) | Tracking arrives after Shipped | on | order's | drawn (s2) | Tracking details for your order #{n} | 6a: subject |
| C6 | Delivered (`customer_completed_order`) | Order completed | on | order's | drawn (s2) | Your order from Mizzey is on its way! (wrong) | 6a: subject |
| C7 | Delivered, cash collected (`mizzey_review_invitation`) | Cash collected | on | order's | drawn (s2) | Your order #{n} was delivered | 6a: subject |
| C8 | Refund, whole order (`customer_refunded_order`) | Full refund | on | order's | drawn (s2) | Your Mizzey order #{n} has been refunded | 6a: subject |
| C9 | Refund, part (same class) | Partial refund | on | order's | drawn (s2) | Your Mizzey order #{n} has been partially refunded | 6a: subject |
| C10 | Cash order lowered before delivery (same class) | Partial refund of uncollected cash | on | order's | drawn (s2) | Your Mizzey order {n} was updated | 6a: subject |
| C11 | Cash order cancelled before delivery (same class) | Full refund of uncollected cash | on | order's | drawn (s2) | Your Mizzey order {n} is cancelled | 6a: subject |
| C12 | Note about the order (`customer_note`) | Staff add a note to the customer | on | site's, so Arabic orders get English parts | WC | A note has been added to your order from Mizzey | 6a: build to Email-Order-Other, Note |
| C13 | Order details (`customer_invoice`) | Staff order action, also for an order waiting for payment | off in settings | site's | WC | (WooCommerce's) | 6a: build to Email-Order-Other, Order details, both variants |
| C14 | Welcome (`customer_new_account`) | Account created | on | shopper's | drawn (s3) | Your Mizzey account has been created! (also in Arabic) | 6a: subject |
| C15 | Code, new account (`mizzey_email_code`) | Registration | on | shopper's | drawn (s3), HTML only | Confirm your email for Mizzey | 6a: copy-code wording, plain part |
| C16 | Code, new email address (same class) | Email change | on | shopper's | drawn (s3), HTML only | Confirm your email for Mizzey | 6a: as C15 |
| C17 | Sign-in link (`LetterMail::send`) | Shopper asks for a link | on | shopper's | drawn (s5) | Your sign-in link | done |
| C18 | Reset your password (`customer_reset_password` and WordPress's) | Forgotten password | on | shopper's | drawn (s5) | Reset your password | done |
| C19 | Set your password (WordPress new user, to the user) | Account made by the store | on | shopper's | drawn (s5) | Set your password | done |
| C20 | Password changed (WordPress, to the user) | Password changed | on | shopper's | drawn (s5) | Your password was changed | done |
| C21 | Email address changed (WordPress, to the old address) | Email changed | on | shopper's | drawn (s5) | Your email address was changed | done |
| C22 | Confirm a data request (WordPress) | Export or erasure asked | on | shopper's | drawn (s5) | Confirm your request | done |
| C23 | Your data is ready (WordPress) | Export built | on | shopper's | drawn (s5) | Your data is ready | done |
| C24 | Data request complete (WordPress) | Erasure done | on | shopper's | drawn (s5) | Your request is complete | done |
| C25 | Stay in touch (`mizzey_signup_welcome`) | Home page sign-up | on | form's | drawn (s5) | You are on the Mizzey list | done |
| C26 | Cancelled order, to the customer (`customer_cancelled_order`) | Order cancelled | off | site's | WC | (WooCommerce's) | Stays off: no frame (O-4) |
| C27 | POS completed, POS refunded (`customer_pos_*`, two) | Point of sale order | off | site's | WC | (WooCommerce's) | Stay off: the store has no point of sale |
| C28 | Confirm email address, WooCommerce's link (`customer_verify_email`) | A signed-in request carrying a nonce that only WooCommerce's prompt on its own orders template prints; the theme's orders template does not print it | on, unreachable from our screens | site's | WC | Confirm your email address for Mizzey | 6a: switched off and held off; the code email is the only confirmation (068) |
| C29 | Partially refunded (block editor), fulfilment created, updated, deleted, review request, abandoned cart, back-in-stock (three) | WooCommerce features | features off, classes not registered | n/a | WC | n/a | Left: cannot send. The check fails if one becomes registered and enabled |
| C30 | Withdrawal request received (WooCommerce order withdrawal, `wc_mail`) | Withdrawal form | feature off | site's | WC | We received your withdrawal request | Left: cannot send; same check |

Staff emails:

| # | Email | To | Trigger | State | Look | Subject today | This slice |
|---|---|---|---|---|---|---|---|
| S1 | New order (`new_order`) | WooCommerce recipient setting | Order placed | on | WC | [Mizzey]: You've got a new order: #{n} | 6b |
| S2 | Cancelled order (`cancelled_order`) | same | Order cancelled | on | WC | [Mizzey]: Order #{n} has been cancelled | 6b |
| S3 | Failed order (`failed_order`) | same | Order failed | on | WC | [Mizzey]: Order #{n} has failed | 6b |
| S4 | Payment method switched on (`admin_payment_gateway_enabled`) | Site address | A gateway is enabled | on | WC | [Mizzey] Payment gateway "..." enabled | 6b |
| S5 | Low stock | Stock recipient setting | Stock at the low threshold | on | text | [Mizzey] Product low in stock | 6b (O-5) |
| S6 | Out of stock | same | Stock at the out threshold | on | text | [Mizzey] Product out of stock | 6b (O-5) |
| S7 | Product on backorder | same | A backordered sale, only if backorders with notice are allowed | setting | text | [Mizzey] Product backorder | 6b, same frame as S5 |
| S8 | A review waits for approval (WordPress `wp_notify_moderator`) | Site address and moderators | Review held | on | text | [Mizzey] Please moderate: "..." | 6b |
| S9 to S11 | ERP: changes waiting, changes refused, working again (`ErpAlert`) | ERP alert recipients, else stock recipient, else site address | Queue state (079) | on | text | Stock changes are waiting to reach the ERP, and two more | 6b |
| S12, S13 | ERP: nightly comparison found differences, failed (`ErpComparison`) | same | Nightly run (079) | on | text | The nightly stock comparison found N differences with the ERP, and one more | 6b |
| S14, S15 | Security: many requests refused, daily summary (`SecurityAlerts`) | Holders of the alert role, else site address | Limits (070) | on | text | Many requests refused: ..., Store limits: daily summary, date | 6b |
| S16 | Email delivery test (`Transport`) | The staff member who presses the button | Settings test | on | text | Mizzey: email delivery test | 6b |
| S17 | New user, to the site address (WordPress) | Site address | Staff add a user in the admin | on | text | [Mizzey] New User Registration | 6b |
| S18 | Data request confirmed (WordPress) | Site address | A shopper confirms an export or erasure | on | text | [Mizzey] Action Confirmed | 6b |
| S19 | Password changed, to the site address (WordPress) | Site address | Any user resets a password, shoppers included | on | text | [Mizzey] Password Changed | Switched off (O-6) |
| S20 | New review on your product (WordPress `wp_notify_postauthor`) | The product's author | Review published | setting | text | [Mizzey] Comment: "..." | Switched off (O-6): S8 already tells staff |
| S21 | Report export ready (WooCommerce `ReportCSVEmail`) | The staff member | A large analytics export | on | WC | (WooCommerce's) | 6b, general staff frame |
| S22 | Left as the platform writes them: site address change (two), a staff member's own email change request, application password created, mention in an editor note, recovery mode, automatic update results (three), WP 2FA's own notices (backup codes, account locked and unlocked, setup; its email code method is off), WPML translation job notices, WooCommerce's log alert, merchant notes and mobile app sign-in notice (off or unused), withdrawal request to the store (feature off) | Site address or the staff member concerned | Rare admin events | as shipped | text or own | The platform's | Left (O-7) |

Not applicable: WordPress's multisite and installation emails (single site, installed). No sender of their own:
WCML (it translates WooCommerce's emails), the Bosta plugin, the PayTabs code (ours, in `Payments/PayTabs`), and
the CoreX packages in use (the forms package can send, and no form on this store uses it).

Totals: 39 customer emails, of which 23 are drawn (14 change here, 9 are already right), 2 are built here (C12,
C13), 4 stay or are switched off (C26, C27 twice, C28) and 10 cannot send (C29, C30). Staff: 19 are built to
Email-Staff (S1 to S18, S21), 2 are switched off (S19, S20) and about 19 rare platform notices are left (S22). Found
beyond the list that started this slice: S7, S17 to S22, C29, C30, the missing plain-text part of the code email,
and subjects that differ from the brief on C4, C5 and C7 to C11.

**Behaviour.**

- **S6-1, the header.** Every email, customer and staff, uses the header of board **Email-Header**
  (`design/working-briefs/2026-12-23-email-header/SPEC.md` holds its sizes at 600 and 375, both languages, light and
  dark). `Layout::html()` loses its negative margin and its `position`: no part of any email may depend on a
  negative margin, on `position`, on overlap, on a background image, on flex or on grid, in the inline styles and in
  the style block alike. This replaces the overlap of FR-001 and of the brief's E1 table. The rest of E1 stays.
- **S6-2, the note (C12).** Board Email-Order-Other, frames "Note" and "ملاحظة": the mark, the heading, the order
  pill, the note in a tint panel at 16/24 exactly as staff wrote it (links kept, cleaned as WooCommerce cleans a
  note), View your order, Need help, the trust row and the footer. No items, no totals, no address, no payment
  text: the English parts of today's Arabic note go with them. Written in the order's language through
  `OrderLanguage`. The preview is the note's first words, tags removed, cut at a word at 90 characters. View your
  order follows slice 1's authorised links and is left out when there is none. Event, recipient and the on and off
  setting are WooCommerce's.
- **S6-3, Order details (C13).** Same board, frames "Order details" and "Order details, to be paid": heading, the
  line with the order's date, items, totals, the two small cards, one button. An order that still needs payment
  gets the to-be-paid line and "Pay for this order", linked to its own pay page; any other gets "View your order".
  Sent by the staff order action, in the order's language. The store's setting for it is switched on by this slice,
  because it is now drawn.
  **What the Payment box says (review of slice 6a).** It never asks for money that is not owed. Cash already collected
  reads "Cash on delivery, paid", as the Delivered email says it. An order that is cancelled, or has nothing left to
  pay, names its method only and has no pay button; a card payment that was taken and not returned still reads as paid.
  An order with refunds shows them in the summary with the refund email's own rows (Refund or Taken off, Net paid or To
  pay on delivery, the reference), so a card order refunded in full never reads as simply paid, and cash lowered
  before delivery asks for what is left. No new wording.
- **S6-4, subjects and previews.** The table below replaces WooCommerce's defaults and our own earlier ones, in the
  email's language. This departs from the Assumption above that WooCommerce's own subjects stay. A subject staff
  have written in WooCommerce's settings still wins, as in slice 5 (NOTF-14 is not built here). The order number is
  written as the store shows it, without "#", left to right in Arabic. No subject carries a code, an amount or the
  shopper's name.
- **S6-5, the code email and Gmail's Copy code (C15, C16; the owner's request of 23 December 2026).** Gmail's phone
  apps offer a Copy code button on some code emails. Google publishes no rule for it, so no wording here is
  promised to bring it. What the store controls: the subject names a verification code; the line right above the
  code says "Your verification code is:" / "رمز التحقق هو:", followed by the six digits as one unbroken number (one
  text run, no spaces, no markup between digits); the plain-text part carries the same sentence with the code set
  apart from the words around it. The final wording is fixed by the test of four wordings in the Gmail app, and the
  table's row is the default until then. The code never appears in the subject or a header (068, and this spec).
  The preview does not carry it either, unless the test shows only that brings the button: see O-1. Today the email goes as HTML only:
  `CodeEmail` is not in the list that makes the others multipart. It MUST go as HTML with a plain-text part
  (FR-003). Lifetime, tries, limits and one send per code are unchanged.
- **S6-6, staff emails (S1 to S18, S21).** Board **Email-Staff** gives each its subject, preview and text in both
  languages; this spec does not restate them. Each keeps its event, its recipients and its facts (order, product,
  SKU, counts, the link to the admin screen), and goes as HTML with a plain-text part holding the same facts and
  links. No Need help row, no trust row, no marketing line. A staff email with no frame of its own (S17, S18, S21)
  uses the board's general staff frame. A stock figure may appear in a staff email only (S5 to S7, S12).
- **S6-7, staff email language.** An address that belongs to a staff account gets the email in that account's
  language (its WordPress profile language). Any other address, and the settings' recipient lists, get the store's
  default language. Recipients in different languages get separate sends, each sent once. See O-3.
- **S6-8, switched-off emails.** C26, C27, C28, S19 and S20 are off and are held off in code, not only in settings,
  so a settings change or an update cannot bring back an undrawn email. C29, C30 and the off features in S22 are
  not touched; the check of S6-9 fails when one of them can send. Switching one on later needs a frame first.
- **S6-9, the inventory in the repository.** The tables above live as one data file beside the tests (id, audience,
  state expected, board or reason). It is the single list the automatic check reads.
- **S6-10, kept from slices 1 to 5 for every new email.** A plain-text part with the same facts and usable links;
  dark mode as FR-002 and the Known limits say (Gmail chooses its own dark colours); pictures optional, each with
  its drawn size as attributes and inline, per the Edge Cases; fits 375 and 320 without web fonts; no orange text,
  no smile or arc; no stock figure to a shopper; one send per event.
- **S6-11, failures.** A send that fails or throws never stops what caused it: placing an order, a payment
  callback, a status change, adding a note, a stock write, the nightly comparison, a sign-up. The failure is
  recorded as 045 records it, masked. Staff emails are never sent to a shopper's address, and a shopper's email
  never carries an admin link. An account counts as a shopper's only once its owner confirmed the address: until then
  the address is treated as one without an account, so an account made by somebody else silences no notice. No account
  is made from an order for the site's own address or one on a notice list.

**Subjects and previews (customer).**

| # | English subject | Arabic subject | English preview | Arabic preview | Source |
|---|---|---|---|---|---|
| C1 | Order {n} is confirmed | تم تأكيد الطلب {n} | We are getting it ready. | as built | not drawn (O-2) |
| C2 | We have your order {n} | وصلنا الطلب {n} | We are confirming your payment. | نؤكد الدفع الآن. | brief 1.5 |
| C3 | Payment for order {n} did not go through | لم يكتمل دفع الطلب {n} | none | none | not drawn (O-2) |
| C4 | Order {n} has shipped | تم شحن الطلب {n} | Your order is on its way. | طلبك في الطريق إليك. | brief 1.1 |
| C5 | Tracking details for order {n} | تفاصيل تتبّع الطلب {n} | Here is your tracking number. | إليك رقم التتبّع. | brief 1.2 |
| C6, C7 | Order {n} was delivered | تم توصيل الطلب {n} | Tell us what you think of it. (only with the review block) | يسعدنا أن نعرف رأيك. | brief 1.3 |
| C8 | Order {n} has been refunded | تم استرداد قيمة الطلب {n} | The refund is recorded on your order. | الاسترداد مسجّل على الطلب. | brief 1.4 |
| C9 | Part of order {n} has been refunded | تم استرداد جزء من قيمة الطلب {n} | The refund is recorded on your order. | الاسترداد مسجّل على الطلب. | brief 1.4 |
| C10 | Order {n} was updated | تم تعديل الطلب {n} | none | none | not drawn (O-2) |
| C11 | Order {n} is cancelled | تم إلغاء الطلب {n} | none | none | not drawn (O-2) |
| C12 | A note about order {n} | ملاحظة بخصوص الطلب {n} | the note's first words | the note's first words | brief 1.7 |
| C13 | Details of order {n} | تفاصيل الطلب {n} | Here are the details of your order. | إليك تفاصيل الطلب. | brief 1.6 |
| C14 | Welcome to Mizzey | أهلًا بك في ميزي | Your account is ready. | حسابك جاهز. | Email-Welcome-States |
| C15, C16 | Your Mizzey verification code | رمز التحقق من ميزي | Use this code to confirm your email address. (C16: to start using this address.) | استخدم هذا الرمز لتأكيد بريدك الإلكتروني. (C16: لبدء استخدام هذا العنوان.) | default, fixed by the Gmail test (O-1) |

C17 to C25 keep the subjects and previews of slice 5. Staff subjects and previews: board Email-Staff.

**The split.** Two builder passes, 6a first.

| Pass | Holds | Files, as far as they can be kept apart |
|---|---|---|
| 6a | S6-1 to S6-5, S6-8 for the customer rows, S6-9, S6-10, S6-11 for customer sends | `Emails/Layout.php`, `assets` email style, new note and order details classes and templates under `Emails/` and `templates/emails/`, the subject lines in `OrderConfirmed`, `OrderUpdates`, `ShippedEmail`, `ReviewInvitationEmail`, `AccountWelcome`, `CodeEmail`, the inventory file and its check |
| 6b | S6-6, S6-7, S6-8 for S19 and S20, S6-11 for staff sends | One new staff mail class and template under `Emails/`, and the call sites only: `Stock/Erp/ErpAlert.php`, `Stock/Erp/ErpComparison.php`, `Security/SecurityAlerts.php`, `Emails/Transport.php` (the test email), the filters on WooCommerce's staff emails and stock notices and on WordPress's moderation, new user and data request notices |

6b reads `Layout` and adds its rows' checks to the inventory file; it does not edit 6a's classes. 6a cannot start
on the header, and 6b cannot start at all, until `SPEC.md` of the header brief exists with Email-Header and
Email-Staff closed.

**Acceptance.** K-1 to K-6 apply. In addition:

| # | Point |
|---|---|
| A6-1 | One automatic check draws every email of the inventory that this store builds, customer and staff, in English and Arabic, and fails on: a negative margin anywhere (inline or in the style block); `position` anywhere; an Arabic email holding a run of Latin letters outside the allowed places (the brand name, product and customer data, codes, numbers, addresses and links, each inside a left-to-right span); an English email holding Arabic outside data; a missing plain-text part; a subject that is not the table's or the board's |
| A6-2 | The same check compares the store's real senders with the inventory and fails on an email missing from it: every class WooCommerce's mailer registers on the test site, every `wp_mail` and `wc_mail` call site in `mizzey-site` and `mizzey-theme`, and the on or off state of every row against the state the inventory expects |
| A6-3 | Arabic note on an Arabic order: no English word outside the note's own text and data; the four phrases reported ("Pay in cash when your order arrives", "Delivery", "District or neighbourhood", "Type of place") are absent |
| A6-4 | Note of one line and of 600 characters with a link, English 600 and Arabic 375, match their frames; the link works; the preview is the note's first words |
| A6-5 | Order details for a paid order shows View your order; for an order that needs payment shows the to-be-paid line and Pay for this order, opening that order's pay page; both match their frames in both languages. Collected cash reads as paid; a cancelled order or one with nothing left to pay names its method only, with no pay button; refunds are in the summary, in both parts |
| A6-6 | Each subject and preview of the table is what the captured email carries, in both languages; the Delivered subject no longer says the order is on its way; the Arabic Welcome subject is Arabic; a subject written in the settings wins |
| A6-7 | The code email: captured at the mailer it has an HTML part and a plain-text part; both hold the agreed sentence with the six digits unbroken; the subject and every header are free of the code; both purposes, both languages |
| A6-8 | The store itself adds no List-Unsubscribe header to any email except Stay in touch (C25) |
| A6-9 | Each staff email keeps its recipients and facts, in the language S6-7 gives, matches its Email-Staff frame at 600 and 375, and has a plain-text part with the same facts and links. A shopper's address never receives one |
| A6-10 | C26, C27, C28, S19 and S20 do not send with their setting turned on by hand. A request to WooCommerce's verification address sends nothing |
| A6-11 | With the mail service failing and with it throwing: an order is placed, paid, noted, shipped, refunded and cancelled, a review is held, the ERP queue and the comparison run, and each finishes; each failure is recorded masked |
| A6-12 | Rendered in Chromium and WebKit at 600, 375 and 320, light and dark, pictures served and blocked, without web fonts: the header matches Email-Header and nothing scrolls sideways, for one customer and one staff email in each language and for every email built in this slice |
| A6-13 | Real Gmail, on a phone (Android or iPhone app), light and dark, pictures shown and blocked: the header of Order confirmed, the note, the code and one staff email looks as Email-Header draws it, with no gap, no clipped card and no overlap; screenshots are kept. The same pass records, for the code email in English and Arabic, whether Copy code was offered, with the wording used; a miss is recorded, not failed |
| A6-14 | Go-live check on the mail provider's settings, outside the code: the provider adds no Unsubscribe header or footer to code and order emails (the test relay adds one today); Stay in touch keeps its own |

**Settled on 23 December 2026.** Each point below takes its recommended answer. O-1's last part waits for the Gmail test.

| # | Point | Answer |
|---|---|---|
| O-1 | Board Email-Address, closed on 19 December, says the code is never in the subject or the preview, and gives the subject "Confirm your email for Mizzey" and the line "Enter this code to confirm your email address." The request of 23 December puts the code in the preview and changes the subject and the line | Take the new subject and the line above the code. Keep the code out of the preview (it shows on a locked screen) unless the Gmail test shows that only the wordings with it bring Copy code; then accept it as the owner's ruling and mark the board frame as departed from |
| O-2 | No board gives a subject for Order confirmed, Payment failed and the two cash order emails, or a preview for the last three | Use the table's proposals, written in the brief's pattern. Payment failed and the cash emails keep no preview, as the Known limits already record |
| O-3 | No decision fixes the language of staff emails; today they follow the site language or are English | S6-7: the staff account's language, else the store's default |
| O-4 | The customer's cancelled order email has no frame. A cancelled cash order is already told through C11, a refunded order through C8, a failed payment through C3 | Keep it off. If a cancelled, unpaid, non-cash order should tell the shopper, draw it first |
| O-5 | ADM-75 (P1-E) is low and out-of-stock alerts as a capability, behind PRE-09 and not built (004). WooCommerce still sends its own low and out-of-stock notices from the store's stock | Draw WooCommerce's notices in Email-Staff as they fire today, with no change to when they fire. This is presentation only and is not offered as ADM-75 |
| O-6 | WordPress tells the site address "Password Changed" each time any shopper resets a password, and can tell a product's author of each review | Switch both off: the first is noise at shop scale and the shopper already gets C20; the second repeats S8 |
| O-7 | The ruling says every email; S22 lists rare platform and security-tool notices left in their own wording | Leave them: recovery mode and update results must work when our plugin does not, WP 2FA and WPML write their own, the rest reach one staff member a few times a year. The check keeps them listed, so a new one cannot appear unseen |
| O-8 | Email-Header and Email-Staff are not delivered yet, and Email-Staff must include a general frame for S17, S18 and S21 | Build nothing of S6-1 and 6b before the boards close; if no general frame is drawn, S17, S18 and S21 move to S22 |

## Assumptions

- The final boards govern presentation within the signed rows. All sample names, products, pictures, addresses,
  dates, numbers, prices, offers, deadlines and legal details are specimens, never store content.
- The welcome is for a new account. The home page sign-up email stays separate. The code email already uses
  E1 in 068 and serves registration and email changes.
- WooCommerce's block email editor stays off. Order confirmed also removes itself from the editor's list, so
  turning the flag on later cannot replace the drawn layout. The repository has no settings baseline that records
  the flag, so this assumption is the record.
- Order confirmed does not use WooCommerce's Heading and Additional content settings for that email, nor the
  order details, order meta and customer details hooks. The drawn layout carries those facts itself.
  WooCommerce's own subject, and its setting, stay.
- Order confirmed says "Paid by card" only when PayTabs confirmed the payment, that is, the order uses PayTabs
  and has a transaction reference. A PayTabs order moved to processing by hand says "Waiting for confirmation".
  Any other method shows its name with no claim about paying, and an order with nothing to pay says nothing
  about paying (no Payment box when no method is recorded).
- Amounts follow the site's format: a whole amount drops a zero fraction (EGP 5,640, not EGP 5,640.00).
- The order date pill and addresses join with the Arabic comma in Arabic, through a translatable joiner.
- The progress row follows Emails-Main where C1-Email differs: the current step a 24 px Indigo dot with a white
  check, later steps 20 px hollow rings with a 2 px Indigo 300 outline and no icons, the line through the dots.

### Known limits

- Arabic bold in mail: the theme ships Tajawal at 300, 400, 500 and 900 only. In emails the 500 file is declared
  for weights 500 to 700 so bold never lands on Black. Mail apps without web fonts fall back to Tahoma bold as
  drawn. Latin words inside Arabic text (an address, a code) are set in Inter, as on the receipt.
- Outlook's phone apps and web darken an email themselves and mark it; the style block's `data-ogsc` and `data-ogsb`
  rules swap in the White logo and the light icons on their chips there. Gmail's apps darken it too and mark nothing: the
  Royal logo stays on its own white ground, and Gmail chooses the colours itself, so the dark frames the boards
  draw (Password 4, Stay-In-Touch 4) are matched only in mail apps that honour `prefers-color-scheme`. Gmail on the web
  shows no dark email at all.
- Payment failed and a cash order cancelled before collection have no board preview line, so they carry none.
- Outlook for Windows ignores max-width, max-height and overflow on a picture, so there only its width and height
  attributes hold a blocked picture's size.
- A mail app that drops the style block gets the code at 32 px (40 as drawn, 34 on a phone, with the block), so the
  code itself stays on one line inside 320. Without the block every
  sample email of the picture check stays inside 375, 360 and 320 in Chromium (23 December 2026). Gmail adds 16 px of
  its own on each side of a phone: at 360 and wider everything still fits, on a 320 screen a full refund and Arabic
  amounts with piastres run up to 15 px wide.
- In Gmail on a phone the strong line of the totals ("To pay on delivery") takes two lines, three in Arabic beside a
  five figure amount with piastres; no word is split.
- An Arabic order total of seven figures with piastres (1,234,567.89) widens the email by 28 px at 320, and by 4 px in the
  Gmail app at 360: an amount never splits. In English, and without piastres, it fits.
- Outlook on a computer ignores media queries and gradients: it shows the phone paddings and "Write a review" under the
  name at any width, and no line behind the four progress marks. The line passes behind the marks, so drawing it with
  cells would split the row into twelve cells over several rows. This is reasoned from its known rules, not seen there.
- A program that drops the style block also shows the phone form on a wide screen. One that does not know `calc()`
  stacks the address and payment boxes at any width.
- When a single word is just wider than the name cell at 320, the split can leave one letter on the next line.
- The delivery vans carry an empty alt (decorative), though the board's markup carries a phrase for them.

### Open design gaps

| Gap | Working default |
|---|---|
| Welcome draws a verification button and a lifetime alongside a separate code frame | Follow 068. Send the code first and use the Welcome greeting and gift panel after confirmation. Omit the obsolete button and its expiry |
| Shipped, late tracking, delivered, review invitation and refund have no dedicated frames | Use E1 and the order badge. Mark On its way or Delivered where applicable, use the quiet panel for tracking and retain the existing review links and native refund wording and amounts |
| Order confirmed draws cash on delivery. A paid card, on-hold order and missing tracking destination are undrawn | Reuse the payment block with the actual status. Never say paid before confirmation. Use existing authorised order links and omit unavailable actions |
| Payment failed gives example methods, a hold time and a no-charge assurance | Keep the numbered panel with only supported advice and known facts. Omit unverified promises and unavailable methods |
| Only Order confirmed has a dark frame. Plain text and intermediate widths are undrawn | Apply its contrast and light chips to all messages. Use the fluid E1 column up to 600 and the same reading order in text. Keep existing localised subjects where undrawn |
| The chosen invoice has no phone frame | Keep one zoomable A4 PDF. Direction A, the parcel, is unchosen. The earlier default, full_order, with_discount, refunded_partly and long_content desktop and 360 or 390 phone views are marked Replaced |
| Only the default receipt is drawn in Arabic. Fees, refunds and longer orders lack chosen frames | Mirror the chosen card. Use its totals rows for fees and show refunds and Net paid after payment. Repeat the short continuation head as needed |
| The last-page e-receipt block is conditional and the seller inputs are examples | Leave the block out at launch under INT-17. Use the configured legal foot and page count. Refer any request for tax authority data to the owner |
