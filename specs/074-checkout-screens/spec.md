# Feature Specification: the checkout and order confirmed screens

**Feature Branch**: `074-checkout-screens`

**Created**: 2026-12-12

**Status**: Draft

**Work type**: requirement

**Input**: The owner's build order for Stage 3 (7 December 2026), after the account and the cart, and his rulings
of 12 December 2026: checkout and the order confirmed page, built to the closed boards C1-Checkout-Desktop,
C1-Checkout-Phone, C1-Order-Confirmed-Desktop, C1-Order-Confirmed-Phone and C1-Motion-Moments (4.10), on the
function layer of `019-checkout`, `050-egyptian-address` and `073-paytabs-payments`.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| CHK-01 | P1 | S1 | Address entry with Egyptian structure: governorate, city, district, street, landmark |
| CHK-02 | P1 | S1 | Saved address selection for returning customers |
| CHK-03 | P1 | S1 | Shipping method selection with cost |
| CHK-04 | P1 | S1 | Payment method selection |
| CHK-05 | P1 | S1 | Order review step before confirmation |
| CHK-06 | P1 | S1 | Order notes field |
| CHK-07 | P1 | S1 | Coupon entry at checkout |
| CHK-08 | P1 | S1 | Clear total breakdown including all charges |
| CHK-09 | P1 | S1 | Terms acceptance |
| CHK-10 | P1 | S1 | Mobile-optimised checkout |
| CHK-11 | P1 | S1 | Validation with clear error messages in both languages |
| CHK-12 | P1 | S1 | Stock re-validated at the point of order placement, by reserving it in your ERP (ERP-04) |
| BR-005 | P1 | S1 | Price snapshot. Every order item stores the price charged at the moment of order, and a later price change never alters a past order |
| ENT-08 | P1 | S1 | Snapshot of prices, discounts and products at the moment of purchase |

Register stage S1 is the first release. The build plan delivers these screens with Stage 3 (D-22). Stories:
Functional Specification MS-SPC-2026-032 v1.4, the checkout stories that trace to the rows above. PBI: #255.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| IA-09 | P1 | Checkout (#242) |
| IA-10 | P1 | Order Confirmation (#242) |
| AUTH-07 | P1 | Guest checkout (017) |
| AUTH-08 | P1 | Guest order later linked to an account securely (017) |
| AUTH-11 | P1 | One-step account creation from the order confirmation (017) |
| AUTH-01 | P1 | Register with email and password: the offer's password rule and meter (068) |
| JRN-08 | P1 | Confirmation, the journey's last step (FR-015) |
| ORD-01 | P1 | Pending Payment, said on the confirmation (FR-015) |
| ORD-02 | P1 | Payment Failed, with Try again while it can still be paid (FR-015) |
| ORD-08 | P1 | Cancelled, said on the confirmation (FR-015) |
| ORD-12 | P1 | Refunded, said on the confirmation (FR-015) |
| SSC-08 | P1 | Footer content, links and columns: the compact footer of the checkout, Order confirmed and Pay for your order (FR-016) |
| NAV-02 | P1 | Language switcher, kept on the same order on Order confirmed and Pay for your order (FR-016); (a gift, beside the row) keeping what the checkout's open step holds (FR-018) |
| CART-09 | P1 | Cart persists for signed-in customers across devices: the joined-cart note (FR-017) |
| BR-008 | P1 | Guest checkout, with a route back (016) |
| SHIP-04 | P1-L | Delivery estimate shown to the customer where available (041) |
| SHIP-05 | P1 | Free-shipping promotion overrides the shipping rate (041) |
| PAY-09 | P1 | Cash on Delivery capability. Built and tested. Enabled at launch only if you select it (OD-05) |
| PAY-15 | P1 | Mobile-wallet payment capability (OD-19) |
| PAY-22 | P3 | Instapay (outside launch) |
| ERP-04 | P1 | The reservation behind 019's stock check, through the adapter |
| NOTF-02 | P1 | Order confirmed: order number and summary (021) |
| NOTF-03 | P1 | Payment failed: retry prompt (021) |
| NOTF-04 | P1 | Shipped: carrier and tracking number (021) |
| Gap | - | No separate row for copying the displayed order number. The owner's instruction is to build 4.10 as part of the number panel, with no separate acceptance claim |

## Open contract items

- **OD-04** (working default, client_confirmed false): two or more units, any mix. As in 072, show the rule staff
  set, in items or amount. The client confirms the launch rule.
- **OD-05**: cash on delivery is kept. The owner decides before launch (073), with the launch switch subject to
  the client's selection. No fee or value ceiling.
- **OD-19**: use the PayTabs test profile for the build. Live keys wait for the written provider switch and merchant
  approval (073). Wallets depend on the merchant account. These are launch inputs.
- **PRE-09**: AC-7 covers the screen's answer to 019's reservation result. Use the mock adapter until the ERP
  specification is approved. The production mechanism and acceptance of the stock path wait for it.
- **Shipping message**: settled by the owner on 12 December 2026. The guest success frame drew a message to the
  mobile number; launch notifications are email only (021), so the sentence says the shopper gets an email when the
  order ships, in English and Arabic. No phone notification is built.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | The shopper can enter an Egyptian address with governorate, city, district, street and landmark, or choose a saved address when signed in | CHK-01, CHK-02 | provisional |
| AC-2 | The shopper can choose a delivery method with its cost and a payment method | CHK-03, CHK-04 | provisional |
| AC-3 | The shopper can enter a code at checkout and see the total with every charge and discount | CHK-07, CHK-08 | provisional |
| AC-4 | Before placing the order the shopper can review it and add a note, and must accept the terms | CHK-05, CHK-06, CHK-09 | provisional |
| AC-5 | The shopper can complete checkout on a phone | CHK-10 | provisional |
| AC-6 | A missing or invalid entry is named with a clear message in the checkout's language, English or Arabic | CHK-11 | provisional |
| AC-7 | At Place order, stock is checked again by reservation and the order cannot proceed to payment if the reservation fails | CHK-12 | provisional |
| AC-8 | The order confirmed page shows the products, discounts and prices as ordered, unchanged by a later edit to the product or its price | BR-005, ENT-08 | provisional |
| AC-9 | If an item, a price, a discount or the delivery changed after the shopper reviewed the order, Place order says so and shows the order as it now is, and nothing is placed until they place it again | CHK-05, CHK-08 | provisional |

Provisional: automated tests check the criteria. Acceptance follows manual testing on staging and the client's approval.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Who is shopping and where to deliver (Priority: High)

1. **Given** a guest, **When** they open Checkout, **Then** the logo, Secure checkout, language and Help sit above
   Address, Shipping, Payment and Review. Address is open, "Continue as guest" selected beside "Sign in", with
   "No account needed. You can create one after your order." The other steps are closed (ck-address default).
2. **Given** the empty form, **Then** Full name comes first. Governorate enables City or area, which enables District
   or neighbourhood. Search includes compounds. Changing city clears district, changing governorate clears both.
   Each waiting field says what to choose first (empty_form, dependent_fields).
3. **Given** Apartment, **Then** Street or compound, Building number, Floor and Apartment number follow Kind of place.
   Villa or house replaces the number group with Villa or house number. Then Nearest landmark (optional), Mobile
   number with fixed +20, the guest's Email address and Continue to shipping.
4. **Given** a signed-in shopper, **Then** Contact shows their name and account email. Saved addresses have radios
   and Edit. Only the default is tagged and preselected. With no default, none is selected, even after a deletion
   (069). "Add a new address" opens the form below its radio (saved_address_selected, new_address).
5. **Given** a bad email, **When** the field is left, **Then** the message appears below it and clears on correction.
   No errors before use or while first typing. On Continue, missing building (villa number on desktop's specimen)
   and a bad mobile give a linked message at each field, including the ten digits after +20, and the first field in
   error takes focus. No error summary box (owner ruling, 7 December 2026, over ck-validation summary_error). The
   mobile is Egyptian only: 10, 11, 12 or 15 and eight more digits after +20 (owner ruling, 14 December 2026).
   Too short or too long reads "Enter the 10 digits after +20.", a wrong start "Enter a mobile number that starts
   with 10, 11, 12 or 15.", a number another account holds "This number is already used by another account.": one
   set of sentences (PhoneWords) wherever the +20 field appears (C1-Components, final round of 19 December 2026).

### User Story 2 - Shipping and the order summary (Priority: High)

1. **Given** no address, **Then** Shipping asks for the governorate and Delivery reads "After the delivery address".
   No guessed charge. With an address, the shopper sees the available rates, each cost and any estimate, as Standard
   selected and Express available are drawn. Free delivery strikes the old fee and explains the rule. With no rate,
   "We can’t deliver to this address yet.", Contact us and a disabled Place order until the address changes.
2. **Given** the summary, **Then** each line shows picture, full name, options, quantity, price, the unit price for
   more than one and any struck old price. "Have a code?" follows the lines. Then Subtotal, Saved on offers, any
   code discount, Delivery and Total. On the phone the disclosure shows the count in units and the total.
3. **Given** a code, **When** Apply answers, **Then** an applied code has a named remove control and changes every
   total together. An expired code keeps the field, Apply and the old total with "This code has expired. Your total
   has not changed." Remove works in place. Other refusals use 072's words.

### User Story 3 - Payment and Review (Priority: High)

1. **Given** Continue to payment, **Then** the shopper chooses one radio card, even with Card alone. Card and Cash
   on delivery can appear without a wallet (A2). An enabled wallet temporarily unavailable is quiet with "Not
   available at the moment." If the only method is down, the outage notice keeps the cart and details and blocks
   Place order.
2. **Given** Continue to review, **Then** Address, Shipping and Payment each show their answer and Change. Review
   points to the items and total, repeated in the phone Review. Order notes (optional) grows as the shopper types.
   Both policies open from their links in the sign-up terms popup (C1-Terms-Popup, the owner's ruling of 20 December
   2026), on the tab of their page; pressing the consent box opens it too, and I agree ticks the box only after both
   tabs are read to the end. A signed-in shopper whose recorded consent matches the current version of both pages
   ticks the box directly (the links still open the popup); a change to either page asks for the popup again.
   Without agreement the checkbox carries its message and Place order is
   refused with the focus on the box (the board's terms_unticked draws the button live; the board governs, 14 Dec). With all steps complete and consent given, the button is live (terms_unticked, ready).
3. **Given** Place order, **Then** the button locks and shows the three marks named "Placing your order" with
   `aria-busy`. A known submit failure keeps the completed rows, Change and the total and allows another try
   (placing, server_error). An accepted cash order goes straight to confirmation.

### User Story 4 - Stock at Place order (Priority: High)

1. **Given** a quantity that cannot be supplied or an item now out of stock, **Then** "Your order hasn’t been
   placed.", Go to your cart and the affected line marked in the summary. Lower the quantity or remove the item in
   the cart. The total waits for the cart change (quantity_unavailable, item_unavailable).
2. **Given** stock cannot be checked, **Then** no line is marked, the cart and total stay, Go to your cart is
   offered and Place order can try again (cannot_validate). In all three cases nothing is charged.

### User Story 5 - Paying on the secure page (Priority: High)

1. **Given** Card, **Then** "Taking you to the secure payment page" shows the saved number. On return, "Confirming
   your payment…" shows the order and total without a pay action (redirecting, verifying_return).
2. **Given** the page cannot open or times out, **Then** the matching notice keeps the details and opens Payment
   with Choose another payment method. Place order retries the same order (provider_unavailable, timeout).
3. **Given** a refusal, **Then** the cross, "The payment did not go through", Try again and Choose another method.
   After cancellation the saved number reads Pending payment, with Pay now and Go to your cart (failed,
   cancelled_by_customer).
4. **Given** no confirmed answer, **Then** "We’re still confirming your payment", the number, Pending payment and
   Check again. No second payment and no claim that nothing was charged (outcome_unknown, A5).

### User Story 6 - The order confirmed page (Priority: High)

1. **Given** an accepted cash order, **Then** the secure header, faint ZZ, tick, "Thank you, your order is
   confirmed", shipping line and order number lead. Then What you ordered with the breakdown, Delivery address,
   Payment and delivery with the cash due and any estimate, Track your order, Continue shopping, the optional
   account offer and the shipping, returns, privacy and terms links and copyright. A paid card order reads
   "Status: Confirmed" and "Paid by card" with the amount paid (ck-order-received default, paid).
2. **Given** a payment still being checked, **Then** "We’ve received your order", Pending payment, the email
   explanation, number, address and payment being confirmed. No success mark, estimate, tracking or pay action
   (payment_pending).
3. **Given** the order number, **When** Copy succeeds, **Then** the icon becomes a tick, "Copied" is shown and
   announced for one second, then the icon returns (4.10).
4. **Given** a guest, **Then** Create an account opens the offer as drawn: the order's email, mobile number and
   address read-only, a password with Show and the live strength meter, and every Create an account password rule
   said under the field. The order is linked
   securely and name, email, phone and address carry over without re-entry. Signed in, "This order is saved in
   your account." and View your orders replace the offer (signed_in).
5. **Given** a guest coming back later, **Then** "Sign in to see this order", the order number, Email
   address, Show order and Sign in instead come before any order details (revisited_later).

### Edge Cases

- Two taps, a lost answer, Back and a payment notice arriving during a status check never place or charge twice.
- Change reopens the chosen step. A later answer that no longer applies is cleared and checked again before Review.
  A late reply for the old address never replaces the new rates.
- Long names, addresses and totals wrap within their cards. Arabic keeps the order number, phone, email, codes,
  quantities and prices left to right.

## Native coverage

| Need | Native or built | Gap and how it is closed |
|---|---|---|
| Checkout, totals and order lines | WooCommerce checkout and order snapshot (019, P-002), rates (041), codes (072) | The four steps and summaries use the same answers in the drawn layout |
| Address and account | 050, 069 (`AddressForm::locations`, `AddressBook`), 017's order-received offer | Present the book and the dependent fields inside Address |
| Placement and payment | 019's `OrderStock`, 073's gate and hosted page | Show each result in the matching frame |
| Order received | WooCommerce order access and saved order, 021's emails | The confirmation boards and 4.10 supply the layout and copy action |

## Requirements

### Functional Requirements

- **FR-001**: Both screens MUST match the closed boards pixel perfect in English and Arabic, phone and desktop,
  in every drawn state. At 1440 the checkout form is 732 wide beside a sticky 516 summary with a 24 gap. At 390
  the 358 column starts with the collapsed summary under the header, with Total and Place order at the foot.
  Completed steps carry ticks and Change, the current step its outlined number, future steps muted numbers (AC-5).
- **FR-002**: Every store step, form and action MUST answer in place with fetch on 071, with normal links and full
  form submissions only without script. The owner's standing rules govern the store's payment step and failed
  requests here (071 FR-006 and FR-010). Only the journey to PayTabs' own page and back crosses sites. Copy acts
  locally. Back restores the step without resubmitting. Private answers stay out of caches (071 FR-008, FR-015).
- **FR-003**: Address MUST use 050's one address and 069's book. The empty and dependent specimens govern:
  Governorate, then City, then searchable District, each limited to its parent. Filled inputs are display only.
  Check the choices and required parts on the server. Link each invalid field to its message, set `aria-invalid`
  and on submission focus the first field in error, whose message a screen reader then hears. No error summary box
  (owner ruling, 7 December 2026) (AC-1, AC-6).
- **FR-004**: Shipping MUST use 041's actual rates, estimates where available and free delivery rule. An address,
  rate or code change MUST refresh the applicable choices and totals together. Hold Place order until they agree
  with the server and the shopper has reviewed any changed charge (AC-2, AC-3). Place order carries a mark of the
  items, charges, discounts, delivery and total Review showed, and the server refuses it before any order is placed,
  any stock held or any payment asked for when the cart no longer gives the same mark: the summary is redrawn with
  "Your order changed.", and the terms box and the note stay (AC-9). A code WooCommerce takes off while it places the
  order is the same answer.
  - Only that answer brings a new mark. After any other refusal (terms, bot check, busy, limited, stock, payment,
    server) the page keeps the mark it sent, so a total that moved meanwhile is said at the next press.
  - WooCommerce 11.1's own `expected_total` does not cover this: it refuses only a higher total, not another item, or a
    discount and a price that moved to the same or a lower total.
  - Exempt: WooCommerce's classic form, which never drew our Review and so has no mark to send, and paying an order that
    exists already, whose items and prices were fixed when it was placed.
  - The delivery address is not in the mark. WooCommerce rewrites address text between the page and the server's check,
    so a shopper who changed nothing would be refused.
  - Limit: what the shopper does themselves after a refusal (a step they are sent back to, a code, a reload, the other
    language) draws the summary again with a new mark. A change from elsewhere that arrives with it is on the summary
    they then see, but no sentence names it.
  - Limit: when the answer that names a dropped item is lost on the way, the next press still says the order changed, but
    not which item.
- **FR-005**: There MUST be one code box, between lines and totals on both widths. Part 4 settles it: "the code in
  the summary, the note in the main column". Review MUST require agreement to the terms and conditions and privacy
  policy and keep the optional note on the order (AC-3, AC-4). The agreement MUST be given through the sign-up terms
  popup (both tabs read to the end, then I agree), except for a signed-in shopper whose recorded consent
  (`mizzey_terms_consent`) matches each page's current version (its id and last change), who ticks the box directly.
  The popup's module and stylesheet MUST load only on the first press of the box or a link. The placed order MUST keep
  the consent given (the time and both versions, `_mizzey_terms_consent`), and a signed-in shopper's account the same
  (the owner's ruling of 20 December 2026).
- **FR-006**: Payment MUST show only enabled choices, without gateway marks. Card uses 073's PayTabs hosted page.
  No card fields here. Cash on delivery requires the staff switch and eligibility under 070. Hide Mobile wallet
  unless PayTabs offers it and staff enable it. Only a temporary outage of an offered method gets the quiet card, drawn in its
  own colours and never faded.
  Recheck before payment. Recovery and the payment failed email MUST suggest only other enabled, usable methods,
  omitting the suggestion when there are none (the owner's standing rules, AC-2).
- **FR-007**: Place order MUST lock on the first submission and use 019's reservation before payment. Fail closed
  on a refusal or an unknown stock answer. Shoppers MUST never see a stock figure, including in errors. 070 owns
  the unpaid stock hold, release on expiry and immediate release on cancellation of a cash order. No separate hold
  from the email specimen (AC-7).
- **FR-008**: Retry MUST use the same saved unpaid order and 073's new attempt. The confirmation page MUST read
  the order's own state. Ignore the browser's payment claim. For a pending payment with a reference use 073's
  single server query to PayTabs, limited per visitor and order, through the same gate as a notice. A pending
  result stays pending. Only a confirmed result permits success. A page visit never sends another email.
- **FR-009**: Order confirmed MUST use the order's own lines, prices, discounts, delivery, total, address and method.
  On confirmation, 021 sends the same number and summary to the order email once. Use 069's tracking and orders routes.
  Check order access on every request, including Show order and Check again. Another customer's order reveals
  nothing (AC-8).
- **FR-010**: The confirmation column MUST be 720 at 1440 with equal detail cards side by side, 358 at 390 with
  cards and account offer stacked, wrapping footer and no tab bar. The faint ZZ rises 16 and fades in over 560 ms.
  At 200 ms the disc appears over 360 ms and the tick draws over 320 ms. Heading, introduction and number rise 8
  over 240 ms starting at 700, 740 and 780 ms. No expanding outline pulse. The celebration (owner, 22 December 2026, in place of the five dots that stayed around the disc): twenty of the logo's i-dots in Persimmon, Indigo and light Indigo burst once from behind the disc as paper confetti from 320 ms, turn, fall and fade, all gone by 2000 ms, never widening the page; off under reduced motion.
- **FR-011**: The number panel MUST include Copy order number on both widths (C1-Motion-Moments 4.10). Copy only
  the displayed order number. Rest at 0 ms, press to 100 ms, tick and announced "Copied" to 1,100 ms, then reset.
  Reduced motion shows the tick at once for the same second.
- **FR-012**: The owner's standing rules apply throughout. Focus rings MUST appear only for keyboard use, never
  after a tap. Every motion MUST have a reduced-motion form, with static marks, immediate state changes, no shake
  and the comparison dots off. No orange smile, arc or curve in artwork or motion anywhere.
- **FR-013**: Every word MUST be translatable and translated, including alerts, accessible names and Optional.
  Use the board's words in both languages. New sentences are drafts for the owner (AC-6).
- **FR-014**: Every storefront write, including the fallback, MUST be rate limited, nonce and permission checked,
  validated, sanitised and capped on the server under 070. Apply its open-order, cancellation and cash eligibility
  limits. Invisible Turnstile on guest checkout only, with 070's outage rule. Signed-in checkout has no challenge.
  Provider notices keep 073's signature checks.
- **FR-015**: The final round (19 December 2026) MUST be built as drawn on C1-Order-Confirmed: an ended order says
  what happened to it by number (cancelled, refunded, or a failed payment with Try again while it can still be
  paid), and lists what was ordered. A cash order still waiting shows the pending frame, with "Status: On hold" when
  on hold. The revisit gate reads Sign in to see this order; a wrong email is said as not matching, and at the
  limit (5 tries a quarter hour, as C1-Order-Confirmed draws it on 19 December 2026; stricter than the 10 recorded at D-42) Show order goes quiet. The opened account offer asks for the password only: the order's
  email, mobile number (+20, then 2-4-4, left to right in Arabic) and address are shown read-only, the password has
  Show and the live strength meter of Create an account (the order's email among its words), the helper "At least
  10 characters." until it is typed. Its ending says the shopper is signed
  in, or that no account was created and the order stands. The offer's password meets every Create an account rule
  on the server (at least 10 characters, not easy to guess, the sign-up limit per connection), and the meter and
  the server both count the order's email, first name, last name, full name and phone among the words to avoid
  (JRN-08, IA-10, ORD-01, ORD-02, ORD-08, ORD-12, AUTH-01, AUTH-08, AUTH-11).
- **FR-016**: Order confirmed and Pay for your order MUST carry the compact footer as drawn (brand and language, Help
  and contact, Returns and delivery, Legal, the legal line). The checkout MUST end with the same footer on every step
  and state, at the foot of the window when the page is short and clear of the phone's fixed bar, with one Cookie
  settings link (the owner's word of 22 December 2026, replacing the ruling of 14 December that the checkout keeps no
  footer). Its Privacy policy and Terms and conditions open the page's terms popup, its other pages open a new tab
  so nothing typed is left behind, and its language link keeps the shopper on the checkout. An in-place form that cannot reach Mizzey says so under its button (C1-Notices) and keeps what was typed. The
  language link on the two order pages keeps the shopper on the same order (SSC-08, NAV-02).
- **FR-017**: Back from Sign in with the account's saved cart joined to this one, the Address step MUST say once, in
  one quiet note, which items the saved cart added, by name and never with a stock figure (C1-Checkout, the cart
  joined, 19 December 2026). The names are said in the current language, only for items still in the cart, and the
  note is spent only when the Address step is the step shown (CART-09).
- **FR-018**: A language link pressed on the checkout MUST keep what the open step holds and the server does not have
  yet (typed fields, a picked address, delivery or payment option, the order note) and show it once on the same step
  in the other language, places by code so each language shows its own names, with no message, no moved focus and no
  request that typing the same would not make. A choice made there before it is shown stays. The copy is kept in this
  tab only and for the same shopper; it is shown for at most 15 minutes, and removed when the next checkout opens or
  the tab closes; a password, card field, nonce, hidden field, one-time code,
  discount code and the terms tick are never kept. A press for a new tab keeps nothing, and where the browser refuses
  storage, or the script that keeps the copy has not come 1.5 seconds after the press, the link works as a plain link.
  NAV-02 asks for the language switcher; keeping typed fields through it is an extra beside it, recorded as a gift.
- **FR-019**: An order's delivery address MUST read as the checkout's done line does, from the parts the order keeps
  and in the language of the page: the building and street, floor and apartment; then the district, city and
  governorate; then the phone. Order confirmed, My Account's order, the order emails and the invoice use the same
  words (`OrderWords`). An order without the parts prints what it has. What the courier and staff read is unchanged.
  The governorate is in the same language as the city beside it, and in Arabic it is spelled in full ("الإسكندرية")
  wherever a shopper reads or chooses it, the courier still being sent its own list's name. A street typed with its building's number in front
  ("12 Road 9" for building 12) says the number once (a street named after a date, "26 July Street", is not one), and a district named as its city is said once.
  A street that is the district itself, in either language, names the area once too: the rule of My Account's address
  card (specs/071 FR-024) is in `OrderWords::address()`, so Order confirmed, the order emails and My Account's order
  page all follow it.
- **FR-020**: The delivery method's name MUST read in the language of the page, on an order placed in the other
  language too: Free, Standard and Express delivery are the store's own words, and any other name is the one staff
  gave it, with its WPML translation. A product's name is printed without its options, and the options once in the
  muted line under it, in the summary, on Order confirmed, on Pay for your order, on My Account's order page and in the
  order emails; the invoice, the packing slip and the order screen keep the name as ordered. A product renamed since
  keeps the name as ordered; an option deleted since prints the ordered name's word for it, or its slug when the
  product is gone or renamed too. In the summary the delivery sentence sits under the Delivery row and above the
  Total's line on every step. It gives the free delivery rule of the zone the order goes to, the Delivery step's own
  figure, and is left out where that zone has no rule or a paid delivery is chosen while a free one is offered.
- **FR-021**: Governorate, City and District MUST open the board's searched list: under the field from 1024, a bottom
  sheet below it, the search inside it, the chosen row ticked. "My area is not listed" ends the districts; chosen,
  the district is typed under its own helper and "Choose from the list" goes back; that list closed without a
  choice leaves the typed district as it was. A phone's Back closes the sheet and keeps the step; a list opened as
  another closes stays open. Only the newest governorate or city is answered; a list that does not come says so in
  its own field, and choosing again or opening that field asks again. My Account's address form uses the same picker.
  Without script they stay native fields with the "My area is not listed" box.
- **FR-022**: A refusal the checkout page receives in place (a step's own check or limit, a code or a delivery method
  refused or limited) MUST be said on the page, in the refused field or as the step's sentence, and MUST write no
  failed request in the browser's console: those answers are 200 with the refusal in the body, the same Retry-After
  and no caching. Place order and a failed nonce (401 or 403) keep their status. Without script a step keeps its 400
  or 429 and the page's own notice. Continue on Address waits, busy, while the places kept through the language link
  are put back, five seconds at most: then the step goes as it stands and the server answers it. Another governorate
  or city chosen by hand ends that wait at once.

### Key Entities

- **Checkout**: contact, chosen or new address, rate, payment choice, cart lines, code, totals, note and consent.
- **Order**: the saved number, language, items and charges as ordered, delivery details, reservation and payment state.

## Optional safeguards (not owed)

- None.

## Future or Option C items (not built)

- InstaPay (PAY-22), including any transfer reference or instructions.

## Success Criteria

- **SC-001**: No checkout or confirmation action loads a new store page with script running.
- **SC-002**: One submission, even when repeated, gives at most one order, one reservation and one charge. The
  reviewed total, order and confirmation agree after a later catalogue change.
- **SC-003**: No unverified payment reads Paid. No shopper sees a stock figure or another shopper's order details.
- **SC-004**: Every screen matches its board within the measured tolerances of K-1 and K-2.

## Delivery stage

Contractual stage: S1, delivered with Stage 3 (D-22). Engineering timing: after 072, alongside 073, December 2026.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Compare each English screen with its board at 360, 390, 768, 1024, 1440 and 1920 wide where drawn. Measure and list differences and fix each or record the owner's acceptance. Check wrapping and reachability at the other widths |
| K-2 | The same in Arabic, right to left, against the Arabic frame where drawn, otherwise the mirror. Numbers, codes, emails, phones and prices stay left to right |
| K-3 | Every colour, size, space, radius and font comes from a token |
| K-4 | Every word is translatable and translated |
| K-5 | Accessibility (D-21): no serious or critical axe-core finding, visible keyboard focus only, no ring or stuck highlight after a tap in WebKit, each motion checked with reduced motion on and off |
| K-6 | Automated tests cover the slice's totals, stock, permissions, limits and payment states, including concurrent submissions where applicable. The tests of 019, 050, 069 to 073 and the full suite pass |
| K-7 | Check real browser requests on staging in both languages, Chromium and WebKit with touch, with fetch and without script. Record scripted checks separately from manual review and acceptance |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | The checkout layout, contact, one address and the book | C1-Checkout-Desktop and C1-Checkout-Phone: ck-address default, empty_form, dependent_fields, validation, saved_address_selected, new_address and ck-validation field_error, summary_error | #255 |
| 2 | Delivery, summary, code and note | Both checkout boards: ck-shipping-method no_address_yet, methods_listed, with_delivery_estimate, free_shipping_applied, no_method_for_zone and ck-coupon-notes collapsed, default, coupon_applied, coupon_invalid, note_entered | #255 |
| 3 | Payment, Review, Place order and recovery | Both checkout boards: ck-payment-method with_cash_on_delivery, card_only, A2, method_unavailable (wallet and card), ck-review-place-order default, terms_unticked, ready, placing, ck-validation server_error, ck-stock-failure quantity_unavailable, item_unavailable, ck-erp-unavailable cannot_validate, ck-payment-handoff default, redirecting, verifying_return, provider_unavailable, timeout and ck-payment-failed failed, cancelled_by_customer, outcome_unknown (A5) | #255 |
| 4 | Order confirmed, revisit, success motion and Copy order number | C1-Order-Confirmed-Desktop and C1-Order-Confirmed-Phone: ck-order-received default (cash_on_delivery, guest), paid, payment_pending, signed_in, revisited_later, Option: brand dots (chosen, D-42; replaced by the confetti of FR-010 on 22 December). C1-Motion-Moments 4.10 frames 1 to 4 and Reduced motion | #255 |
| 5 | Arabic and the widths pass across the journey | ck-address default AR (390, 1440), empty_form EN and AR (360), Checkout steps at Payment AR, empty_form and its 336 summary and ck-review-place-order terms_unticked (1024), ck-order-received default AR (390, 1440) and the matching English frames | #255 |

Each slice ships on its own, keeping the working steps it has yet to replace. Slice 3 uses 073. Slice 4 can be
checked with saved orders. Slice 5 checks the journey together. Both languages ship with every slice.

Final round, 19 December 2026 (branch 074-closed-design): slice 4 adds the ended states, the waiting cash order,
the gate's final words and quiet limit, the offer's endings (FR-015) and the compact footer with the offline line
(FR-016). Slice 1 adds the joined-cart note back from Sign in (FR-017). Slice 4 also adds the offer as drawn on 14 December
(FR-015): the order's email, mobile number and address read-only, the password with Show and the live meter shared
with Create an account. Slice 5 adds the widths pass on the checkout: nothing scrolls sideways at 360, 390, 768, 1024
and 1440 in English and Arabic, one column on the 16 margin below 1024, the form 600 and the 336 summary at 1024 as
drawn (the 12-column grid from 1280, as the cart), 732 and 516 at 1440.

### Pay for your order (C1-Pay-For-Order, round B3 and fix round C1)

The page "Pay now" opens for an unpaid card order, from checkout, from My Account and from the payment failed email,
built to C1-Pay-For-Order and C1-Terms-Popup. Its six frames: the page as it opens, the terms box empty, Pay now
pressed (the busy button: indigo with its shadow and three white marks, no words; the going line under it), the card
refused again (the failed state of checkout), already paid, and no longer payable. Pay now answers in place: the
page asks the store for the secure payment page and goes there, and without script the form posts to WooCommerce's
own pay action, which brings a refusal back to the frame it came from (choose=1 is kept).

- Access: WooCommerce's rule. A guest order opens with its order key; an account's order opens only for its owner.
  The order is shown as ordered (lines, offers, codes, delivery, fees and total as on Order confirmed); nothing here
  changes it.
- Methods: only the enabled online methods. Cash on delivery is never offered for an order paid later, and a post
  that names it is refused.
- Rulings of 21 December 2026 (DECISIONS, recorded with D-45). Rule 4: a cash order being prepared answers "Nothing
  to pay here. You pay in cash when your order arrives."; an order on hold "Your payment is being confirmed" with the
  on-hold sentence of Order confirmed; a refunded order "This order was refunded."; each offers View order. Only a
  cancelled order or one past its time says it can no longer be paid and offers to order again. Rule 7: Pay now
  needs the box ticked unless the order already keeps its consent from Place order; the server decides, and a tick
  here is kept on the order and, when signed in, on the account. Rule 3: a failed picture in the order summary and
  on Pay for your order takes the tile at the picture's size (44 in 56 on the desktop, 30 in 40 and 36 in Review's 48
  on the phone), its glyph scaled so it never fills the tile.
- Limits: the payment page's visitor and per-order limits of checkout; one payment is prepared at a time per order
  (a second press while one is prepared is told to wait); stock is reserved before the gateway is called.
- Departures, recorded: the compact footer carries Cookie settings (spec 043), as every page footer does; checkout and
  this page each follow their own board for the method card and the Payment heading; the "Read the terms" links
  under the box are not on this page (the box opens the popup).
- Board conflict, recorded: the English desktop title keeps the shared title token, 39/48, where the board measures
  differently; the Arabic titles take their own tokens (phone 31/42, desktop frame 34/48).

### Fix round C2 (the card return page and the checkout steps)

- The card return page (failed, cancelled, unknown) uses the pay page's frame parts: a 40 icon on an 80 disc that
  shakes once over 320 ms (none under reduced motion); failed red on its pale red, cancelled and unknown indigo on
  pale indigo (ckd-4, ckd-38, ckd-40); title 25/33 on the desktop failed frame and 23/29 elsewhere; text in ink,
  320 wide (340 for cancelled and unknown); buttons 358 by 52 (342 on the phone). Choose another method and Check
  again are secondary buttons. The unknown frame shows a clock. These shared rules live in the order received
  styles, which the pay page already loads.
- Checkout steps: the method card radio is the pill radio (2 ring, 10 dot); Payment shows the drawn card and cash
  icons, 24, with 12 between radio, icon and words; summary tiles are white with a hairline ring, 56 on the
  desktop and 40 in the phone disclosure; the Review terms box, label and error are the pay page's (one set of
  rules); the legal links sit under the words, 44 high; the Review intro is ink; the phone bar has 14 above. The
  final step number (Review, and the pay page's Payment) is indigo 12/16/700 with an indigo ring, as drawn; the
  current Address and Payment numbers keep 12/12/900 as their boards draw them. A busy step button shows its word
  beside the three marks (ckd-72). Checkout's "Saved on offers" takes the drawn Arabic through its own context;
  the cart keeps its own words.
- Limits, recorded in C2 and closed in C3: the phone Review section now holds the lines, the code button, the sums
  and the total; the Arabic return titles are 23/29.

### Fix round C3 (the phone Review, arrival and the return titles)

- The phone Review section holds the summary under its title, as ckp-2 and ckp-17 draw it: the lines on 48 white
  tiles (36 images, names on two lines at most) above a hairline 16 below them, then the code button, the order
  note, the sums and the total, then the terms box; the Review intro and the summary's own title are not shown
  there. The desktop and the no-script page keep the summary beside the steps.
- A shopper with saved addresses finds the default chosen; with no default, none is chosen (corrected in fix round
  C4).
- Arrival at a page answers the page transition's ready promise, so a phone whose viewport settles under the
  transition (Chromium, after sign-in) shows no script error.
- Every card return title is 23/29 black in English and Arabic, on the phone and the desktop (the desktop failed
  frame keeps 25/33); the pay page's own frames keep their drawn Arabic 25/35. The Arabic for Confirming your
  payment, We're still confirming your payment and You cancelled the payment follows the board.
- Confirmed as drawn: the current Address and Payment numbers 12/12/900, the final step number (Review, and the
  pay page's Payment) 12/16/700. The pay page board defines a disc shake but no frame uses it, so the pay page
  disc does not shake.
- Limits, recorded: the board's gap from the total to the terms box (26 on ckp-2, 22 on ckp-17) is 16 here; the
  phone Review does not show the board's free delivery line; the summary disclosure at the top of the phone page
  stays on the Review step.

### Fix round C4 (busy words, confirming frame, phone Review toggle, terms ring, address choice)

- Only the step buttons (Continue to shipping, payment and review) show their word beside the three marks while they
  wait (ckd-72); Place order, Pay now and Apply show the marks alone (three white marks, no words).
- Confirming your payment, after Check again on the order received page (ckp-11, ckp-63, ckd-35), is drawn without a
  card: the 80 white disc with its elevation holds the three marks, then the title, the sentence 340 wide in ink and
  the order box (342 by 68 on the phone, 358 at most on the desktop, radius 16, values 16/24/700); gaps 24, 16, 16.
  The box's label reads الطلب in Arabic (its own context, order number label). Check again moves the focus to the
  frame's title.
- On the phone Review, the summary toggle opens the summary above the steps, as on the other steps, and closing it
  puts the summary back in the Review card (ckp-2).
- The terms box in error keeps the keyboard ring when reached with Tab, at checkout and on the pay page; a press or
  a tap still shows none.
- Saved address, the owner's ruling (US1.4, spec 069, his rule of 20 October): the default saved address is chosen;
  with no default, none is chosen, even when it is the only saved address.
- Rulings on board conflicts (the owner, main frames over detail frames): the Review
  step number is 12/12/900 like the other steps (the pay page keeps its own 12/16/700); the checkout desktop summary
  tiles are radius 12 with a 44 picture (ckd-2, ckd-3, ckd-26); the phone disclosure tiles stay 40, radius 12,
  picture 30; the pay page tiles stay radius 16 with a 40 picture. Built in this round.
- The step button labels are 16/24 in English and Arabic (the Arabic label had been 17/28). The drawn glow stays on
  every filled button at rest and while busy; the pay page frame buttons are 52 high.
- Only the failed disc on the order received page moves: it shakes once and its cross draws over 450 ms after
  150 ms; after Check again it does not move again, and under reduced motion it does not move at all.
- The status line reads Order #N · Status: and the shopper's own status words (Pending payment), and the Arabic
  sentences of the failed, cancelled, unknown and confirming frames read as the board draws them.
- Two faults already on main, fixed here: at 360 the secure header no longer scrolls sideways, and on the phone the
  Help link keeps its word for screen readers (hidden from sight), so it has an accessible name.
- The order box rules moved to the order received styles to keep the checkout styles under 10,240 bytes.

Limits of this round, recorded rather than built:

- Go to your cart is drawn as a text link, so it carries no glow; the owner may say otherwise.
- The pay page refused disc does not shake or draw; only the order received failed disc was named.
- Arabic sign-in to checkout on a 390 phone: the busy sign-in button's measured width in account.js makes the page
  1 pixel wide for a moment, the phone zooms out, and the page change to checkout loses its transition. The fix
  belongs to the account script (measure the width with its padding and border, or cap it at the form), outside
  this round's files.
- Not done in this round: the phone Review spacings, the older items of the review, and small tidy-ups (token for the
  cross stroke, stale comments).

### Fix round C5 (the 1 pixel width, phone Review spacings, older review items, pay page refused disc)

What this round fixes, each with a test written first:

- A busy button keeps its width without widening the page. WooCommerce gives the sign-in button a 1em side margin, so
  keeping the full width in pixels made the Arabic 390 page 391 wide: the phone zoomed out and the move to checkout
  lost its transition. The five scripts with a busy button (account, saved addresses, order tracking, checkout, pay
  page) keep the width in pixels, or 100% when the button fits its box only without its margins. On an Arabic 390
  phone, sign-in to checkout now completes its transition in 4 runs out of 4, and the page never scrolls sideways.
- Phone Review spacings as drawn (ckp-2): note to the sums 16, total to the terms box 26, terms words to the legal
  links 10, the refused state's words to its message 10 and the message to the links 0, the bar total to Place order
  16. The order note is 106 high with a one-pixel border, and typed text is in ink. The note now sits before the sums
  in the page's order, not only on screen; it still posts with the order (it names its form).
- The order note's character counter is removed. No board and no criterion asks for it (it came in with an earlier
  slice), and the board draws the note without one.
- The phone summary toggle is 48 high: bag icon, the label in indigo, the chevron after the label, and the total at
  the end in 16/24/700. Arabic reads "ملخص الطلب · 4 قطع", with the right word for each count.
- Desktop summary card: an inset hairline and no shadow. The signed-in Contact card shows only on the Address step,
  as ckd-7 draws it. The Arabic method estimate uses 13/20. The Arabic note placeholder and the finish-the-steps
  sentence use the board's words. A Latin address in the Arabic done line is cut at its end.
- The pay page refused disc shakes once and its cross draws itself, like the order received failed disc, and does not
  move under reduced motion (the main session's ruling).
- Tidy-ups: the phone Review no longer re-inserts the summary when nothing changed, the page order replaces the
  CSS order rule, the return page height rule moved to the order received styles, and stale comments are corrected.

Checked and not changed:

- The pay page's Arabic date: the served Arabic page already says "21 ديسمبر 2026". The English month came from a
  page rendered on the command line, not a served one.
- Go to your cart stays a text link, as drawn (the main session's ruling).

Limits of this round, recorded rather than built:

- The cross stroke (2.5) and the return page height still use plain values: the theme has no stroke-width token and
  no full-height token, and adding one means a theme.json change outside this round's files.
- No --t custom property was found in the theme, so there was nothing to rename.
- The Arabic method estimate could not be measured on the live site, because the test methods carry no estimate.
- Two account unit failures were already failing before this round and were not touched: the 1440 sign-in panel
  (96 against 152) and the motion 4.6 tick.

## Assumptions

- The board is the authority for look and content (GOVERNING, 25 November 2026), with the owner's standing rules
  and Part 4 rulings above. Names, addresses, products and order numbers are specimens. Use one consistent test
  order across the screens and emails.
- The checkout board's three-mark loader repeats while busy, at one second with marks 150 ms apart. Its failure
  cross draws over 450 ms after 150 ms and the disc shakes once over 320 ms from 500 ms. Use the shared notice's
  drawn entrance for notices.

### Open design gaps

Working defaults the owner can overrule. Each uses a drawn part. None adds a screen or records client approval.

| Gap | Working default |
|---|---|
| Network lost at Place order or on return | Keep the page and the form; the frame above the steps (the checkout page has no toast region) says the connection was lost and that the next press looks for the order first. Before the next Place order, when the browser is back online, and when the Store API answers that the cart is empty, the page asks the store for the order this session's cart was placed as (only an order made from the kept cart, within 30 minutes) and goes to it when there is one. A fresh submission is sent only when the store answers that none was placed; while it cannot answer, the page stays with the same sentence. Never replay automatically. On the return page a refused Try again or Pay now is said in place; only a request that gets no answer at all posts the form |
| Card-field error or provider decline detail | Card errors stay on PayTabs. Use failed for a verified refusal, with no guessed reason |
| Pending checks, timeout, expiry and eventual result | Check once on return under 073, then Check again reads the order on request, without polling. Use the gateway's timeout. On confirmation show paid, on definitive failure show failed. On expiry follow 070's release and offer retry only if still payable and stock can be reserved. An unknown result stays pending |
| Return after fixing stock in the cart | Use 072's Checkout, refresh the summary, keep valid details and reopen the first incomplete step or Review. Require a fresh Place order |
| Address outside coverage, no suggested alternative | Keep no_method_for_zone, Contact us and Change to choose or correct the address. No guessed replacement |
| Complete place lists, required flags, Office and separate billing | Use 050's one address and validation with 069's localized lists, fixtures in tests. Office uses Building, Floor and Office number in the apartment group. No second billing form |
| Edit, sign-in and password entry | Reuse 069's edit form and 068's sign-in in place, returning to Address with the refreshed book. Use 017's password-only action from the guest offer |
| Revisit errors and return after sign-in | Reuse field_error for malformed email. A mismatch says "That email does not match this order.", a stale form says "That did not work. Please try again.", and at the limit "Too many tries" shows with Show order quiet. Keep the gate until access succeeds, then show the order's current state |
| Copy unavailable, timing and Arabic feedback | Keep the number selectable, use the shared notice on failure and never announce success. Use the shared press and tick within 4.10's interval and “تم النسخ” on success in Arabic |
| Missing Arabic recovery and receipt variants | Mirror the English states with existing translated controls and draft the missing sentences for review, including the villa label and the untranslated Optional tag |
| Other widths, sticky offset and step or total changes | Use the 600 form and 336 summary at 1024 with the secure header, stick below it, stack as on phone when the columns no longer fit. Use 071's transition for steps and 072's retained amount until totals return |
| Shipping line and Continue shopping destination | Use 021's email wording in the drawn line pending owner review, and the existing shop landing page for Continue shopping |

### Open items

1. **Shipping line**: the owner to confirm the replacement for the phone promise above.
2. **Launch settings**: the free delivery rule, cash switch and wallet availability stay open as recorded above.
