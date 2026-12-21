# Feature Specification: the emails and the invoice as drawn

**Feature Branch**: `077-emails-invoice-as-drawn`

**Created**: 2026-12-12

**Status**: In build, slices 1, 2 and 3 built with their review fixes; slice 4 in build on its own branch; slice 5 built, with its review fixes (uncommitted, 21 December 2026)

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

- Long bilingual names and options wrap. Keep each item together and move the break earlier if needed.
  The twelve-item example sets no fixed row limit.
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
  "Write a review" stays on one line as drawn and may wrap at its space under 375, so the product name keeps its room. The delivery vans are decorative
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

Slices 2 and 3 need 1. Slice 4 can proceed independently. Both languages are checked in each slice.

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
- Gmail's apps darken an email themselves; the style block's `data-ogsc` and `data-ogsb` rules swap in the White logo
  and the light icons on their chips there, but Gmail chooses the other colours itself, so the dark frames the boards
  draw (Password 4, Stay-In-Touch 4) are matched only in mail apps that honour `prefers-color-scheme`. Gmail on the web
  shows no dark email at all.
- Payment failed and a cash order cancelled before collection have no board preview line, so they carry none.
- Outlook for Windows ignores max-width, max-height and overflow on a picture, so there only its width and height
  attributes hold a blocked picture's size.
- A mail app that drops the style block gets the code at 32 px (40 as drawn, 34 on a phone, with the block), so the
  code itself stays on one line inside 320. Without the block the code email still misses 320 by 6 to 10 px (the
  Arabic WhatsApp help pill, for one, keeps it 326 px wide: its 40 px card padding is the block's to narrow), and
  Delivered and Order confirmed stay wider than 320 and 375, as on main. With the block they fit.
- A seven-figure amount (EGP 1,000,000 and up) widens an order email at 320 by up to 18 px: an amount never splits.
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
