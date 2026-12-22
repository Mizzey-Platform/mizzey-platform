# Feature Specification: email code sign-in

**Feature Branch**: `068-email-code-sign-in`

**Created**: 2026-12-03

**Status**: Draft

**Work type**: requirement

**Input**: The owner's plan for the Stage 3 screens, week 1: "sign in and create an account (the Mizzey card) with the
email code (our addition, replaces the link, so it is built once)". The designed sign-in, create-an-account and
confirm-by-code screens of round 8 (C1-Sign-In-Phone, C1-Email, C1-Account-Phone), on the functions already built in
`017-accounts` (#305) and `024-google-sign-in`. The code itself is D-37, a recorded gift.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| AUTH-01 | P1 | S1 | Register with email and password |
| AUTH-03 | P1 | S1 | Login |
| AUTH-04 | P1 | S1 | Forgot / reset password |
| AUTH-05 | P1 | S1 | Email verification |
| AUTH-08 | P1 | S1 | Guest order later linked to an account securely |
| AUTH-14 | P1 | S1 | Account creation requires no more than email, password and consent, no unnecessary mandatory fields |
| AUTH-16 | P1 | S1 | Password reset link is single-use and time-limited |
| ACCT-02 | P1 | S1 | Profile details, editable |

Stories: Functional Specification MS-SPC-2026-032 v1.4, US-06-01, US-06-02 and US-10-05 ("Changing the email requires
verification of the new address"), the criteria that trace to the rows above. PBIs: #305 (AUTH), #308 (ACCT).

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| AUTH-02 | P1-L | Phone at registration and phone sign-in: built in 017; the phone is no longer on the register form, it is asked after the code in "Complete your profile", optional (D-41); phone sign-in unchanged here |
| AUTH-06, AUTH-09 | P1 | Welcome discount and separate marketing consent: built in 017; with this spec they are applied when the account is confirmed, not before |
| AUTH-10, AUTH-13 | P1 | Google sign-in, one account per email: 024, unchanged. Google proves the address, so no code is asked |
| AUTH-11 | P1 | The order confirmation account (password only): unchanged, see open item 2 |
| AUTH-12 | P1-L | The passwordless sign-in link: stays a link ("Email me a sign-in link instead" remains on the board); how links are issued, checked and spent is unchanged, and slice 3 draws its request, sent and "can't be used" screens |
| AUTH-15 | P1 | Sessions, the check against scripted sign-up and the sign-in limit: done (009); the code adds its own limits below |
| INT-07 | P2 | SMS and phone one-time codes: not built. The code here goes by email only |

## Open contract items

- None in `docs/scope/open-items.json` touches these ids.
- **Settled by the owner on 3 December 2026 (was open item 5)**: the email code follows the round 8 board, and D-37
  is amended to match in the next records PR. The code alone confirms an address (registration and email change),
  with no link in that email; the passwordless sign-in stays a link (AUTH-12); the code is never in the subject; it is
  typed into six boxes. The contract holds: AUTH-05 names no mechanism and AUTH-12's link stays.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Registration asks for the first and last name (required), the email, a password and consent; the phone is asked after the code, in "Complete your profile", and stays optional (D-41, owner ruling of 19 December 2026, D-43); marketing consent is separate and unticked | AUTH-01, AUTH-14 | provisional |
| AC-2 | Sign-in with email and password succeeds; a failed sign-in does not reveal whether the email exists | AUTH-03 | provisional |
| AC-3 | The email address of a new account is verified, and the account records whether it is verified | AUTH-05 | provisional |
| AC-4 | Earlier guest orders under an email are linked to the account only once that email is verified | AUTH-08 | provisional |
| AC-5 | Profile details are editable; changing the email requires verification of the new address, and the current address stays in use until then | ACCT-02 | provisional |
| AC-6 | A forgotten password is reset by a single-use, time-limited link; a used or expired link says so plainly, and the request does not reveal whether the address has an account | AUTH-04, AUTH-16 | provisional |

Provisional: verified by automated tests; acceptance follows manual testing on staging and the client's approval. That
the verification is a six-digit code rather than a link is the gift of D-37, not an obligation of AUTH-05 or ACCT-02.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Create an account and confirm it with a code (Priority: High)

A visitor creates an account on the Mizzey card, receives a six-digit code by email, types or pastes it, and is
signed in.

**Independent Test**: register with a new address on staging, read the code from the email, confirm, land signed in
with the welcome discount and any earlier guest orders under that address.

**Acceptance Scenarios**:

1. **Given** the create-an-account tab, **When** the visitor submits email, password and the terms, **Then** the card
   stays and the form gives way to the code step in place, with no page load: "Check your email", the masked address,
   six empty boxes, Confirm, and "Send a new code in" with a 60 second countdown (AC-1, AC-3; D-41).
2. **Given** the code step, **When** the six digits from the email are entered, **Then** the account exists, is
   verified, is signed in, and the confirmed state shows "Your account is ready" with "Member since" (AC-3). A card
   with no name shows "Member since" only; no part of the email is shown as a name (D-41).
3. **Given** the confirmed state, **Then** "Complete your profile" follows and asks only for the phone, which is
   optional, and the shopper goes on to where they were going. An account that has no name yet (a Google account that
   gave none) is asked the first and last name there too, required (D-41, D-43).
4. **Given** the terms and privacy link or the consent box, **When** pressed, **Then** a popup with two tabs opens;
   "I agree" works only after both are read to the end, and ticks the box; the server still requires and records the
   consent (D-41).
5. **Given** guest orders under that address, **When** the code is confirmed, **Then** they are in the account, and
   not before (AC-4).
6. **Given** the visitor came from the checkout, **When** the code is confirmed and the profile step is saved or
   passed, **Then** they return to the checkout with every item (US-05-10); the guest's cart joins any cart the
   account already had (CART-18; D-41).

### User Story 2 - The code step's other states (Priority: High)

1. **Given** a wrong code, **When** Confirm is pressed, **Then** the boxes shake once (not with reduced motion) and the
   notice says how many tries are left. Confirm with an empty or short code turns the boxes red and keeps the digits
   typed; no focus ring shows after typing or after a wrong code, only when Tab brought the focus (D-41).
2. **Given** five wrong codes, **When** the fifth is refused, **Then** the step waits 15 minutes with the time left,
   and no new code can be sent until then.
3. **Given** a code older than 10 minutes, **When** it is entered, **Then** it is refused as expired, and a new code
   can be sent at once.
4. **Given** "Send a new code", **When** a new one is sent, **Then** the earlier code stops working and the countdown
   restarts.
5. **Given** "Use a different email", **When** pressed, **Then** the form returns with what was typed, and the
   earlier code stops working.

### User Story 3 - Sign in (Priority: High)

1. **Given** an account, **When** the customer signs in with email or phone and password, **Then** they are in; a
   wrong password and an unknown account get the same message (AC-2).
2. **Given** the sign-in tab, **Then** Google, the password form, "Forgot your password?" and "Email me a sign-in link
   instead" are offered as drawn, each working as built in 017 and 024. The form has "Keep me signed in", unticked by
   default (D-41).
3. **Given** a signed-out visitor at a page of the account, **Then** "Sign in to see this page" shows, and signing in
   returns them to that page; a return address on another site is ignored.
4. **Given** a field with an error on the sign-in or create-an-account form, **Then** there is no error summary above
   the form; each error shows under its field as Ink text with a red icon and a red field border (D-41).
5. **Given** a button that waits on the store, **When** pressed, **Then** it keeps its width and ignores a second press,
   and the sign-in screens' buttons show their loader and busy word as FR-014 says; the form answers in place, and a
   full page load is only the fallback without script (D-41).
6. **Given** a visitor sent from the checkout to sign in, **When** signed in, **Then** the sign-in page returns them to
   the checkout and the guest's cart joins any cart the account already had; a signed-in shopper sees no choice
   (D-41).

### User Story 5 - Reset a forgotten password (Priority: High)

1. **Given** "Forgot your password?", **When** an email is sent, **Then** "Check your email" shows the address typed,
   whether or not it has an account, and only a real account gets the link (AC-6).
2. **Given** the link, **When** a new password is saved in the one drawn field, **Then** the shopper is not signed in
   and sees "Your password has been changed" with Sign in (AC-6).
3. **Given** a used, wrong or expired link, **Then** the drawn page says so, with Send a new link and Sign in (AC-6).

### User Story 4 - Change the email with a code (Priority: High)

1. **Given** Profile and password, **When** the customer saves a new email, **Then** a code goes to the new address,
   the code step opens in the compact card layout, and "Your email stays n***@... until you confirm the new one" (AC-5).
2. **Given** the right code, **When** confirmed, **Then** the account's email is the new one and the state says
   "Email changed. You now sign in with ..." (AC-5).

### Edge Cases

- A code is valid 10 minutes, works once, and only the newest works.
- Five wrong entries end the code and lock the step for 15 minutes for that address; a lock survives a new tab or a
  new session.
- An address that already has an account: WooCommerce's own "already registered" message at registration (accepted in
  017) and in the email change; no code is sent.
- Two pending registrations for the same address in two browsers: the newest code wins; confirming one creates one
  account, and the other is refused as no longer valid (AUTH-13).
- A registration never confirmed leaves no account; its pending record is removed after 24 hours.
- Arabic: the step is mirrored, but the six boxes, the masked address and the time stay left to right. Digits typed in
  Arabic-Indic or Eastern Arabic-Indic forms are read as the same code.
- A code typed with spaces, or pasted with surrounding text from the email, is read as its six digits.

## Native coverage

| Capability | Evidence | Status |
|---|---|---|
| Registration, sign-in, phone sign-in, consent, welcome discount | WooCommerce's account forms; 017 (`PhoneSignIn`, `MarketingConsent`, `WelcomeDiscount`) | VERIFIED (017) |
| Verified state and guest order linking | WooCommerce 11 `CustomerEmailVerification`: `_wc_email_verified`, `woocommerce_customer_email_verified`, `wc_update_new_customer_past_orders` (B14) | VERIFIED (017, `VerificationOnRegistration`) |
| Verification by a code | None: WooCommerce verifies by a link only | Gap: the code service, a gift (D-37) |
| Registration held until the address is confirmed | None: WooCommerce creates the customer and signs them in at once | Gap: the pending registration |
| Email change confirmed from the new address | None for the storefront: WooCommerce saves a new email at once; WordPress's `new_user_email` confirmation runs only on the admin profile | Gap: owed by US-10-05 (ACCT-02), not built in 022; built here with the code |
| Notice to the old address after an email change | WordPress `wp_update_user` sends the "email changed" notice (`send_email_change_email`) | Native, kept |
| Code autofill on phones | `autocomplete="one-time-code"`, `inputmode="numeric"` | Native to browsers |

## Requirements

### Functional Requirements

- **FR-001**: The create-an-account tab MUST NOT create the customer when submitted. It MUST validate the form as
  WooCommerce does (the form asks for the first and last name, the email, a password and consent; the phone comes
  after the code, FR-012, D-41, D-43), hold a pending registration (the names, the email, the password already hashed,
  consent choice, language, return address),
  send a code and show the code step (AC-1, AC-3). The plain password is never stored,
  not even for the 10 minutes: the customer is created with the stored hash.
- **FR-002**: Confirming the right code MUST create the customer through WooCommerce (so 017's hooks run: consent,
  phone claim, welcome discount), record the email as verified in WooCommerce's own place so its guest order linking
  runs as today, sign the customer in, and move the guest's cart, wishlist and recently viewed list as other sign-in
  routes do (AC-3, AC-4).
- **FR-003**: A code MUST be six digits from a secure random source, stored only as a keyed hash, compared in constant
  time, valid 10 minutes, single use, newest only, and never written to a log, an order note or analytics (D-37).
- **FR-004**: Five wrong entries MUST end the code and lock the address for 15 minutes, with no new code until then. A
  new code MUST wait 60 seconds after the last one, except after expiry. Sending MUST be limited per address and per
  network address (working defaults in Assumptions); a limited request gets the same answer as a sent one.
- **FR-005**: The code email MUST follow C1-Email "Confirm your email, the code", in the customer's language: subject
  "Confirm your email for Mizzey" (Arabic as drawn), never the code in the subject, the code in the body, "It works for
  10 minutes", the standard footer. It goes through the store's normal mail transport.
- **FR-006**: The code step MUST follow au-email-code in every drawn state (default, typing, wrong code, a new code
  sent, checking, code expired, too many tries, confirmed) in English and Arabic. One code field for assistive
  technology (six visual boxes), `autocomplete="one-time-code"`, numeric keyboard, paste fills all six, and it submits
  when six digits are in. Without script, one plain six-digit field and a Confirm button still work.
- **FR-007**: Saving a new email in Profile and password MUST NOT change the account's email. It MUST send a code to
  the new address and open ac-email-code; the right code changes the email and keeps it verified. The same limits as FR-003 and FR-004 apply (AC-5).
- **FR-008**: The sign-in, create-an-account, lost-password, reset-password, sign-in link and sign-in-required screens
  MUST be built to C1-Sign-In-Phone and C1-Sign-In-Desktop in their drawn states, on the functions of 017 and 024. The
  provider row shows Google when its client is configured (the "google" case) and nothing when it is not (the "none"
  case). The checkout entry (au-checkout-entry and the guest strip) is built with the checkout screens, which own the
  checkout templates. Forms and steps answer in place, with a page load only as the fallback without script; every
  button that waits on the store shows the i-dot loader named by its busy word, keeps its width and ignores a second
  press; no form has an error summary, each error sits under its field as Ink text with a red icon and a red border;
  the sign-in form has "Keep me signed in", unticked by default (D-41).
- **FR-011**: Where the drawn screens need more than presentation, the change MUST be the smallest that serves the
  board and MUST NOT weaken 009's or 017's checks: the terms are required by the server at registration (AUTH-14,
  "consent") and recorded, while the screen reads them in a two-tab popup whose "I agree" works only after both are
  read to the end and ticks the box, and pressing the box opens the popup (D-41); a password reset does not sign the shopper in (the board's signed-out success state); the reset form has
  one password field; the lost-password request answers the same for every address, accepts an email only, and shows
  only what was typed, except that a real account's request over 007's recovery limit is refused plainly, as 007's
  final AC-6 requires (a recorded limit, the same one 007 accepts); a signed-out visitor at an account page gets sy-sign-in-required, and another customer's order
  gets its not-permitted variant; a failed sign-in link lands on its drawn page. How sign-in links and reset keys are
  issued, checked and spent does not change.
- **FR-009**: WooCommerce's verification link MUST no longer be sent at registration: the `send` hook of
  `VerificationOnRegistration` retires, while its `verified()` check and Google sign-in's use of it (024) stay. An
  existing unconfirmed account confirms by the code (open item 3).
- **FR-010**: Every customer-facing word MUST be translatable and translated (FIX-04).
- **FR-012**: Create an account MUST ask for the first and last name, both required, and the card beside the form
  prints them as they are typed (C1-Sign-Up-Flow section 5). After the code is confirmed, "Complete your profile" MUST
  ask for the phone (optional, an Egyptian mobile only, with "+20" outside the field) and, only for an account with no
  name yet, the first and last name (required); then it returns the shopper where they were going (D-43). A refused
  phone gets the +20 field's own sentences, the same as at checkout and in the Profile (074 story 1, scenario 5). A card with no name shows "Member since" only, and no part of the email is
  ever shown as a name (D-41).
- **FR-013**: A password MUST have at least 10 characters and a zxcvbn score of 3 or more, with "mizzey" and the
  account's own email, name and phone counted against it; there are no composition rules. A live four-segment meter
  shows red for Weak, amber for Fair, green for Good and Strong; the server's score decides. It applies at
  registration and reset, and equally in edit account and checkout (D-41).
- **FR-014**: The busy buttons of these screens (Sign in, Create account, Email me a link, the code's Confirm, Send
  reset link, Save new password and the link's Sign in) MUST follow C1-Components "Honest feedback", as the staff
  sign-in does (078 FR-009), at the owner's request queued on 21 December 2026: a press makes the button busy at once
  (aria-disabled, its look and width kept, a second press sends nothing); the i-dot loader and the busy word come only
  after 400 ms, so a fast answer shows none, and once shown they stay at least 500 ms before the answer (and the 0.8 s
  Signed in card) takes their place. Where a screen's own board draws its busy button, that board wins over
  C1-Components: Create account as C1-Sign-Up-Flow draws it (the small dots alone, 6 wide and 2 apart, named by the
  busy word for screen readers), and the code's Confirm as C1-Sign-In "au-email-code, checking" draws it (three round
  6 px dots, 4 apart, before "Checking"); the others show the busy word beside the dots, and Save new password says
  "Saving", C1-Components' word for a save. When the loader comes, the busy word is said once through the card's
  polite live region. While busy the button keeps its colour under the pointer, gives no press and shows the default
  cursor. No ring after a tap, a ring for the keyboard, and the focus stays on the button while it is busy (never
  natively disabled when the form answers in place). The Profile email-change code step's Confirm follows the same
  rule. This replaces, for these buttons, FR-008's loader at the press.

### Key Entities

- **Pending registration**: the form's values with the password hashed, the code's hash, its expiry, tries left, the
  time of the last send; removed when confirmed, replaced, or after 24 hours.
- **Email code**: purpose (registration or email change), the address it went to, the hash, expiry, tries left.
- **Code lock**: an address locked until a time after five wrong codes.

## Optional safeguards (not owed)

| Id | Safeguard | Why | Custom code? |
|---|---|---|---|
| S-1 | A code request answers in the same time whether or not it sent, as 017's sign-in link does | No timing hint about which addresses are held | Yes, reuses 017's pattern |
| S-2 | An email change signs the account out on other devices | A taken-over session cannot keep the account after the owner moves it | Yes, one call to WordPress's session manager |

## Future or Option C items (not built)

| Item | Where it sits |
|---|---|
| Sign in with Apple and the admin on/off switch for each provider (the "both" and "apple" cases) | Round 8, Part 5: the last item of the plan, waiting on A-20 |
| SMS or phone codes | INT-07, P2 |
| The checkout entry (au-checkout-entry, the guest strip) | Built with the checkout screens (FR-008) |

## Success Criteria

- **SC-001**: No code works twice, after 10 minutes, after a newer code, or after five wrong entries.
- **SC-002**: No account exists for an address that was never confirmed, and no guest order is linked before its
  email is confirmed.
- **SC-003**: No code appears in an email subject, a log, an order note or an analytics event.

## Delivery stage

Contractual stage: S1, delivered with Stage 3 (D-22). Engineering timing: week 1 of the Stage 3 screens, from 6
December 2026.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | The screen is compared with its board at 390 wide, in English; differences in order, spacing, type, colour and states are measured and listed, and each is fixed or recorded as accepted by the owner |
| K-2 | The same in Arabic, right to left, against the Arabic frame where drawn, otherwise the mirror; the code boxes, masked address and time stay left to right |
| K-3 | Every colour, size, space, radius and font comes from a token |
| K-4 | Every word is translatable and translated |
| K-5 | Accessibility (D-21): no serious or critical axe-core finding; keyboard use with a visible focus; no focus ring or stuck highlight after a tap (tested in WebKit with touch); motion respects reduced motion |
| K-6 | The tests of 017, 024 and 009 pass unchanged, except the t58 checks of the verification link that FR-009 retires, which are rewritten to the code; the full suite passes |
| K-7 | Checked in a real browser on staging through the requests a browser makes, both languages |

### The slices, in order

| # | Slice | Boards | Design | PBIs |
|---|---|---|---|---|
| 1 | Code service: issue, verify, limits, lock, the pending registration, the email change record; no screen | none | n/a | #305, #308 |
| 2 | The code email, English and Arabic, 600 and 375 | C1-Email (Confirm your email, the code) | Drawn | #305 |
| 3 | Sign-in, create-an-account, sign-in link, password reset and sign-in-required screens: the Mizzey card, tabs, every drawn state except the code step and the checkout entry | C1-Sign-In-Phone, C1-Sign-In-Desktop | Drawn | #305 |
| 4 | The code step at registration, every state, then the confirmed moment | C1-Sign-In-Phone (au-email-code) | Drawn | #305 |
| 5 | Email change by code in Profile and password | C1-Account-Phone (ac-email-code) | Drawn | #308 |

Slice 2 needs 1. Slice 4 needs 1, 2 and 3. Slice 5 needs 1, 2 and the code component of 4.

### Slice 1: the code service

- **Rows**: AUTH-05, AUTH-08, ACCT-02. **FRs**: FR-001 (the hold), FR-002, FR-003, FR-004, FR-007 (the record),
  FR-009.
- Test first: issue and verify; wrong, expired, replaced and spent codes; the lock and its 15 minutes; the 60 second
  wait; the send limits; constant-time compare; the hash never equal to the code; guest orders linked only on
  confirm; the email change applied only on confirm; nothing in the debug log.

### Slice 2: the code email

- **FRs**: FR-005, FR-010. The email is a WooCommerce email class so staff can see it in the email settings; its
  preview in the store's email preview.

### Slice 3: the sign-in screens

- **Rows**: AUTH-01, AUTH-03, AUTH-04, AUTH-14, AUTH-16. **FRs**: FR-008, FR-010, FR-011, FR-013, FR-014. The functions behind the
  forms are 017's and 024's; the slice presents them as drawn, and changes behaviour only as FR-011 lists.

### Slice 4: the code step at registration

- **Rows**: AUTH-05, AUTH-08. **FRs**: FR-001, FR-002, FR-006, FR-012 (the profile step after the confirmed moment),
  FR-014 (Create account and the code's Confirm).
  The confirmed moment (the seal, the card into the
  header icon) respects reduced motion.

### Slice 5: email change by code

- **Rows**: ACCT-02. **FRs**: FR-007, FR-006 (the compact layout), FR-014 (the code's Confirm).

## Assumptions

- Working defaults (owner decisions, `client_confirmed: false`), from D-37 and the board: six digits, 10 minutes, five
  wrong entries then 15 minutes, 60 seconds between sends. Proposed: at most 5 codes an hour per address, and 10 code
  requests per network address in 15 minutes (017's figure for the sign-in link).
- The account is created when the code is confirmed, not when the form is sent. The board draws the visitor as signed
  in only at the confirmed state, and "Use a different email" needs nothing to undo. Consent, the phone claim and the
  welcome discount are therefore recorded at confirmation, with the names held from the form; the phone is saved from
  "Complete your profile" after it (D-41, D-43).

### Open items (settled: the owner left the review to the main session on 3 December 2026, "you review and continue", and items 1 to 4 take their recommended defaults; the owner may still change any of them)

1. **Desktop**: settled by the board. C1-Sign-In-Desktop is drawn (Stage 3 export of 3 December 2026), and slice 3
   is built and checked against it.
2. **The order confirmation account (AUTH-11)**: the board draws a password only and "Your account is ready", with no
   code step. Recommended: as drawn and as built; the address stays unconfirmed until the customer confirms it from
   the account (item 3). The order just placed is linked at once; earlier guest orders wait for confirmation (B14).
3. **An unconfirmed account** (from the order confirmation, or made before this spec): the board replaced the
   account's verification notice with au-email-code but draws no notice for it. Recommended: the account page offers
   "Confirm your email", which sends a code and opens the compact code step, as ac-email-code shows it. Needs the
   owner's word that the compact layout serves here.
4. **Signing in to an unconfirmed account**: not restricted, as the earlier boards said ("No restriction on an
   unverified account"); recommended unchanged.
5. **D-37 or the board**: settled by the owner on 3 December 2026, the board (see Open contract items).
