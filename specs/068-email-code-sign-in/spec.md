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
| AUTH-05 | P1 | S1 | Email verification |
| AUTH-08 | P1 | S1 | Guest order later linked to an account securely |
| AUTH-14 | P1 | S1 | Account creation requires no more than email, password and consent, no unnecessary mandatory fields |
| ACCT-02 | P1 | S1 | Profile details, editable |

Stories: Functional Specification MS-SPC-2026-032 v1.4, US-06-01, US-06-02 and US-10-05 ("Changing the email requires
verification of the new address"), the criteria that trace to the rows above. PBIs: #305 (AUTH), #308 (ACCT).

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| AUTH-02 | P1-L | Phone at registration and phone sign-in: built in 017, shown on the register form as drawn, unchanged here |
| AUTH-04, AUTH-16 | P1 | Password reset: stays a single-use, time-limited link (the board says so); its screens are drawn on the same board and built in slice 3 without a code |
| AUTH-06, AUTH-09 | P1 | Welcome discount and separate marketing consent: built in 017; with this spec they are applied when the account is confirmed, not before |
| AUTH-10, AUTH-13 | P1 | Google sign-in, one account per email: 024, unchanged. Google proves the address, so no code is asked |
| AUTH-11 | P1 | The order confirmation account (password only): unchanged, see open item 2 |
| AUTH-12 | P1-L | The passwordless sign-in link: stays a link ("Email me a sign-in link instead" remains on the board), unchanged |
| AUTH-15 | P1 | Sessions, the check against scripted sign-up and the sign-in limit: done (009); the code adds its own limits below |
| INT-07 | P2 | SMS and phone one-time codes: not built. The code here goes by email only |

## Open contract items

- None in `docs/scope/open-items.json` touches these ids.
- **Escalated, for the owner (open item 5)**: D-37 and the round 8 board differ. D-37 (24 November) sends the code
  and the link in the same email, puts the code in the subject and uses one field, and uses the code for the
  passwordless sign-in too. Round 8 (drawn later, C1-Email and C1-Sign-In-Phone) confirms the address "with a 6-digit
  code sent by email, not with a link", keeps the passwordless sign-in a link, keeps the code out of the subject and
  uses six boxes. The Stage 3 and 4 plan says the code "replaces the link". The contract holds either way: AUTH-05
  names no mechanism and AUTH-12's link stays. This spec is written to the board; the owner's answer decides it, and
  D-37 is amended in the next records PR to match.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Registration asks for no more than email, password and consent; name and phone are optional; marketing consent is separate and unticked | AUTH-01, AUTH-14 | provisional |
| AC-2 | Sign-in with email and password succeeds; a failed sign-in does not reveal whether the email exists | AUTH-03 | provisional |
| AC-3 | The email address of a new account is verified, and the account records whether it is verified | AUTH-05 | provisional |
| AC-4 | Earlier guest orders under an email are linked to the account only once that email is verified | AUTH-08 | provisional |
| AC-5 | Profile details are editable; changing the email requires verification of the new address, and the current address stays in use until then | ACCT-02 | provisional |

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
   stays and the form gives way to the code step: "Check your email", the masked address, six empty boxes, Confirm,
   and "Send a new code in" with a 60 second countdown (AC-1, AC-3).
2. **Given** the code step, **When** the six digits from the email are entered, **Then** the account exists, is
   verified, is signed in, and the confirmed state shows "Your account is ready" with "Member since" (AC-3).
3. **Given** guest orders under that address, **When** the code is confirmed, **Then** they are in the account, and
   not before (AC-4).
4. **Given** the visitor came from the checkout, **When** the code is confirmed, **Then** they return to the checkout
   with every item (US-05-10).

### User Story 2 - The code step's other states (Priority: High)

1. **Given** a wrong code, **When** Confirm is pressed, **Then** the boxes shake once (not with reduced motion) and the
   notice says how many tries are left.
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
   instead" are offered as drawn, each working as built in 017 and 024.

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
  WooCommerce does, hold a pending registration (email, the password already hashed, name, phone, consent choice,
  language, return address), send a code and show the code step (AC-1, AC-3).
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
- **FR-008**: The sign-in, create-an-account, lost-password, reset-password, sign-in link, Google entry, checkout entry
  and sign-in-required screens MUST be built to C1-Sign-In-Phone in their drawn states, on the functions of 017 and
  024 unchanged. The provider row shows Google when its client is configured (the "google" case) and nothing when it
  is not (the "none" case).
- **FR-009**: WooCommerce's verification link MUST no longer be sent at registration (`VerificationOnRegistration`
  retires); an existing unconfirmed account confirms by the code (open item 3).
- **FR-010**: Every customer-facing word MUST be translatable and translated (FIX-04).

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
| The desktop arrangement of these screens, if not drawn | Waits for design (open item 1) |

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
| K-6 | The tests of 017, 024 and 009 pass unchanged, and the full suite passes |
| K-7 | Checked in a real browser on staging through the requests a browser makes, both languages |

### The slices, in order

| # | Slice | Boards | Design | PBIs |
|---|---|---|---|---|
| 1 | Code service: issue, verify, limits, lock, the pending registration, the email change record; no screen | none | n/a | #305, #308 |
| 2 | The code email, English and Arabic, 600 and 375 | C1-Email (Confirm your email, the code) | Drawn | #305 |
| 3 | Sign-in and create-an-account screens: the Mizzey card, tabs, every drawn state except the code step | C1-Sign-In-Phone | Drawn (phone) | #305 |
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

- **Rows**: AUTH-01, AUTH-03, AUTH-14. **FRs**: FR-008, FR-010. The functions behind the forms are 017's and 024's;
  this slice only presents them as drawn.

### Slice 4: the code step at registration

- **Rows**: AUTH-05, AUTH-08. **FRs**: FR-001, FR-002, FR-006. The confirmed moment (the seal, the card into the
  header icon) respects reduced motion.

### Slice 5: email change by code

- **Rows**: ACCT-02. **FRs**: FR-007, FR-006 (the compact layout).

## Assumptions

- Working defaults (owner decisions, `client_confirmed: false`), from D-37 and the board: six digits, 10 minutes, five
  wrong entries then 15 minutes, 60 seconds between sends. Proposed: at most 5 codes an hour per address, and 10 code
  requests per network address in 15 minutes (017's figure for the sign-in link).
- The account is created when the code is confirmed, not when the form is sent. The board draws the visitor as signed
  in only at the confirmed state, and "Use a different email" needs nothing to undo. Consent, the phone claim and the
  welcome discount are therefore recorded at confirmation.

### Open items (each has a recommended default; only item 5 holds slices 2 and 4)

1. **Desktop**: C1-Sign-In-Phone is drawn at phone width only. Recommended: the same card column, centred, on wide
   screens. This is a look question: until the owner confirms it or a board is drawn, slice 3 is checked at phone
   widths only.
2. **The order confirmation account (AUTH-11)**: the board draws a password only and "Your account is ready", with no
   code step. Recommended: as drawn and as built; the address stays unconfirmed until the customer confirms it from
   the account (item 3). The order just placed is linked at once; earlier guest orders wait for confirmation (B14).
3. **An unconfirmed account** (from the order confirmation, or made before this spec): the board replaced the
   account's verification notice with au-email-code but draws no notice for it. Recommended: the account page offers
   "Confirm your email", which sends a code and opens the compact code step, as ac-email-code shows it. Needs the
   owner's word that the compact layout serves here.
4. **Signing in to an unconfirmed account**: not restricted, as the earlier boards said ("No restriction on an
   unverified account"); recommended unchanged.
5. **D-37 or the board** (see Open contract items): does the confirmation email carry only the code, as round 8 draws
   it, or the code and a link, as D-37 says? Recommended: the board (code only; the passwordless sign-in stays a link),
   since it is the later ruling and the contract is met either way. Slices 2 and 4 wait for this answer.
