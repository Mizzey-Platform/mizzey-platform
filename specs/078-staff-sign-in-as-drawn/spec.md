# Feature Specification: staff sign-in as drawn

**Feature Branch**: `078-staff-sign-in-as-drawn`

**Created**: 2026-12-12

**Status**: Draft

**Work type**: requirement

**Input**: The owner's request to dress the WordPress sign-in and password recovery screens and the WP 2FA free
code step to the final Stage 3 board `C1-Staff-Sign-In.dc.html`. Concept C, the keycard, was chosen on 2 December.
The board keeps A and B for the record. The work stops at the entrance to the back office.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| ADM-131 | P1 | S1 | Two-factor authentication for admin accounts |
| AUTH-15 | P1 | S1 | Secure session handling, protection against automated account creation, and rate limiting on login attempts |
| NFR-05 | P1 | S1 | Security: HTTPS, secure password storage, RBAC, admin protection, input validation, rate limiting, secret management, dependency updates |

The rows stay with #275 (008, staff two-factor), #305 (009, sign-in protection) and #269 (admin protection)
respectively. This is the Stage 3 presentation of those controls, including the checks in 070 that apply here.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| AUTH-03, AUTH-04, AUTH-16 | P1 | Shopper sign-in and recovery stay with #305 (068). Staff use WordPress's own single-use, time-limited reset link |
| ADM-159 | P1 | The back office stays in English. The choice of language covers the entrance only |

## Open contract items

None raised by these rows. The board supplies the look and words. It changes no session, password, lockout or
two-factor policy. The design questions below have working defaults pending review.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | For an enrolled administrator and shop manager in turn, the right password alone gives no session. A valid authenticator code completes sign-in. Staff due to enrol cannot use privileged screens or requests before enrolment | ADM-131 | provisional |
| AC-2 | A wrong code or a spent backup code leaves the member signed out. An unused backup code completes the challenge once | ADM-131 | provisional |
| AC-3 | An unknown email and a wrong password get the same notice and a cleared password. Neither the card nor the error identifies an account | NFR-05 | provisional |
| AC-4 | At the configured failure limit even the right password is refused for the locked pair. After expiry the password and code work again. A network lock applies across identities | AUTH-15, NFR-05 | provisional |
| AC-5 | A recovery request gives the same confirmation for staff, shopper and unknown addresses. Only eligible staff receive a staff link. The recovery limits still apply | NFR-05, AUTH-15 | provisional |
| AC-6 | A valid link lets staff save matching passwords once. Used, invalid and expired links cannot change the password. A reset leaves staff signed out and the next sign-in still requires two factors | NFR-05, ADM-131 | provisional |
| AC-7 | A shopper gains no staff access through the staff screen. A staff account gains no session through a shopper shortcut and still needs the staff challenge after a correct password on My Account | ADM-131, NFR-05 | provisional |
| AC-8 | With either setting of Keep me signed in, signing out or reaching session expiry ends access. Returning to a protected page requires fresh authentication | AUTH-15, ADM-131 | provisional |

Provisional until tested in both languages on staging and accepted by the client under MS-UAT-2026-027.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Starting a shift (Priority: High)

1. **Given** the staff sign-in address, **When** I open it, **Then** I see the supplied logo, the other language,
   the keycard over its reader and the white panel marked "Staff entrance" and "Staff door". On desktop the panel
   opens with "For the Mizzey team. Sign in to start your shift." On the phone the card comes first and the panel
   goes straight from the title to Work email.
2. **Given** Work email and Password, **When** I type, **Then** the card takes initials from what I type
   (`nour.hassan` gives NH). Show reveals the password and Hide masks it again. "Keep me signed in on this device"
   starts off. Below it are Sign in and "Trouble signing in?".
3. **Given** wrong details, **Then** the notice replaces the introduction with "Those details do not match.
   Customers sign in from My Account." (My Account is a link; reworded by spec 070 FR-001.) I keep the email and
   retype the password. During a lockout the form rests and
   the notice and reader give the same wait. Recovery remains available subject to its own limits.

### User Story 2 - Entering the code (Priority: High)

1. **Given** a correct staff password, **Then** "Enter your code" asks for the six digits from my authenticator
   app. I can type or paste them across the six drawn boxes and choose Confirm, "Use a backup code" or
   "Sign in as someone else". The last choice leaves the challenge and returns to a clean staff form.
2. **Given** a refused code, **Then** I see a notice and can try again while the challenge allows it.
   **When** sign-in succeeds, **Then** my name prints on the card, the card passes through the slot, the reader
   lights up with "Welcome in" and I continue to the permitted back-office page.

### User Story 3 - Getting a new password (Priority: High)

1. **Given** "Trouble signing in?", **Then** "Reset your password" asks for Work email with "Send the link" and
   "Go to sign in". **When** I submit an address, **Then** "Check your email" says "If that address belongs to a
   staff account, a link is on its way." The card still says "Your name".
2. **Given** a usable link, **Then** "Set a new password" has New password, its strength line, Type it again,
   Show on each field and Save password. **When** the entries differ, **Then** I can correct them on that form.
   **When** saved, **Then** Staff door says "Password changed. Sign in with the new one."

### User Story 4 - Leaving and coming back (Priority: High)

1. **Given** I sign out, **Then** the empty form says "You are signed out. See you next shift."
2. **Given** my session expires, **Then** the form says "Your session ended after a quiet while. Sign in to carry
   on where you were." It keeps my email where already available, clears the password and resumes only after
   both checks and only at an allowed destination.

### Edge Cases

- A shopper opening the staff address sees the same public form as anyone else. Wrong details always get the
  same error. A shopper's right email and password get that same error too, with no session: the notice links to My
  Account, where shoppers sign in (spec 070 FR-001, so the door cannot be used to test stolen passwords).
- A staff member using the shopper password form continues through the protected challenge of 008. Google,
  shopper sign-in links and the email verification code of 068 cannot stand in for either factor. Someone with
  both roles follows the staff rule. Never switch screens on the strength of a typed address.
- A stale challenge returns to staff sign-in. An unusable reset link offers a fresh request. Neither reveals a
  name, replays a secret or grants a session.

## Native coverage

| Need | What covers it | Gap |
|---|---|---|
| Sign-in, remember me, recovery and return | WordPress forms and reset keys on the existing CoreX sign-in path | The client source has no staff layout on `login_enqueue_scripts` or `login_headerurl`. The board needs its own styles and wording |
| Challenge, backup codes and enrolment | WP 2FA free and `Security/TwoFactor.php` (008) | Present the existing controls in the code panel |
| Refusals, limits and sessions | CoreX, `Security/SignInMessages.php`, `Security/RecoveryLimiter.php`, 009 and 070 | The notice and reader must reflect the same server answer |
| Separate shopper forms | `Accounts/PasswordResetForm.php`, `SignInLink.php` and `GoogleSignIn.php` | The one-field reset and shopper confirmation belong to WooCommerce. Staff need two fields and a neutral WordPress confirmation |
| CoreX's sign-in branding (its login stylesheet and script, its body classes, its "Sign in to your workspace" line and SSO block) | Set aside on the staff door only: the door dequeues CoreX's login assets after it enqueues them, drops its body classes and its line; CoreX itself is not edited | None; other CoreX screens keep its branding |

## Requirements

### Functional Requirements

- **FR-001**: Use only supported WordPress and WP 2FA hooks and stylesheets for the presentation. Keep the
  original forms, actions, hidden values, checks and redirects. Edit no core, CoreX or third-party plugin file.
  If an update changes a hook or the expected markup, the plain protected screen MUST remain usable. Never
  grant access because a challenge cannot be displayed.
- **FR-002**: Follow Concept C's deep Indigo background and pool of light. On desktop place the panel at the
  start and the reader at the end, within 1272 px even at 1920. Stack them as drawn on the phone. Use the logo
  as supplied, with no orange smile or arc. Omit the shop header, menu, cart, footer and platform branding.
- **FR-003**: Follow the staff member's chosen language through sign-in, recovery, challenge and all notices.
  Offer العربية in English and English in Arabic. Mirror Arabic right to left, keeping email, codes and times
  left to right. Never look up a language from a submitted address.
- **FR-004**: Administrators and shop managers MUST complete the protection of 008 on both routes. Keep enrolment,
  authenticator and backup code checks, attempt limits and logging. Six boxes present one labelled code field.
  Never send a shopper email code for this step.
- **FR-005**: Preserve 009 and 070 limits, lockouts, session lifetimes, recovery checks and any applicable
  challenge. Read the server decision on every submission. Remember me changes persistence only. Neither a
  reload, a change of language nor a different form resets a limit.
- **FR-006**: Errors MUST never say whether an account exists, which credential failed or which role an address
  holds. Use the same public response and destination for equivalent refusals. Link notices to their fields
  and announce them in reading order. Keep staff responses out of the page cache.
- **FR-007**: All forms MUST work without script, including recovery, password confirmation and both code methods.
  Use full server submissions, ordinary links and native controls. Keep passwords masked without Show support.
  A still card and a server-rendered notice suffice without motion or a live timer.
- **FR-008**: Show focus rings for keyboard use only, with none left after a tap. In reduced motion show each
  end state immediately. No animation may decide the result or hold up a redirect.
- **FR-009**: Follow the motion frames where the protected response permits it. Arrival slides in from the top
  end over 500 ms. Typing prints initials locally. After success the named card straightens and drops (0 to
  250 ms), swipes and lights the reader (250 to 500 ms), then shows "Welcome in" (500 to 900 ms).

### Key Entities

- **Staff session**: WordPress owns its creation, persistence and expiry. The keycard is a picture only.
- **Challenge and reset key**: WP 2FA and WordPress respectively own validity, expiry and use.

## Success Criteria

- **SC-001**: Each drawn state passes K-1 and K-2, with no clipped notice, field or action.
- **SC-002**: Both staff roles complete sign-in and recovery with script off and again with the plain forms.
- **SC-003**: No failed, expired or cancelled challenge gives access. Both wrong-door journeys pass AC-7.

## Delivery stage

Contractual stage: S1. Engineering timing: Stage 3, December 2026, on 008 and 009 alongside 068 and 070.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Compare each listed English state at 1440 and 390, also the default at 1920. Measure differences and fix them or record the owner's acceptance |
| K-2 | Compare the Arabic default at 1440 and 390. Exercise every other state mirrored in Arabic. Check both languages at 360, 768, 1024 and 1920 for wrapping and digit order |
| K-3 | Use tokens for colour, type, space, size and radius. Check every label, error and notice in both languages |
| K-4 | No serious or critical axe-core finding. Complete the forms by keyboard, test taps in WebKit and check the reduced-motion end states |
| K-5 | Repeat with script off and with the presentation hooks and styles absent. Repeat the plain and styled journeys on each WordPress or WP 2FA update |
| K-6 | Automate the applicable acceptance cases for both roles, customer-only and mixed roles. Run 008, 009, 068, 070 and the full suite. Check staff and shopper routes in both directions |
| K-7 | Check real browser requests on isolated staging in both languages with synthetic accounts. Record scripted results separately from manual review and client acceptance |

### The slices, in order

| # | Slice | Boards (frames) | PBIs |
|---|---|---|---|
| 1 | Staff door, language, wrong entrance, notices and session return | C1-Staff-Sign-In, Concept C, default (EN 1440, 390, 1920 and AR 1440, 390), wrong details, too many attempts, signed out, session expired (EN 1440 and 390), Arrival, Typing | #275, #305, #269 |
| 2 | The challenge, backup code and welcome | Concept C, two-step code (EN 1440 and 390), Signed in 1, Signed in 2, Signed in 3, Reduced motion | #275, #305 |
| 3 | Requesting a link and changing the password | Concept C, forgotten password, link sent, set a new password, password changed (EN 1440 and 390) | #305, #269 |

Slices 2 and 3 need 1. The existing protected forms remain available throughout.

### Slice 1 note

- The staff colours and sizes live in their own scoped tokens (tokens-staff.css, loaded on the door only), so the storefront budgets carry none of them; Arabic sizes that differ from the storefront's Arabic body use scoped staff tokens, never a hard number.
- His rulings for slice 1: the Arabic keycard is drawn mirrored, as in the slice 1 Arabic frames; session expired keeps the email when it is available (from the browser's own expired, validly signed cookie only, so a made-up cookie never reveals an account email); the pool of light follows the board's Arabic frames (73 percent, not mirrored).
- The door is dressed only on the sign-in form: not on a reset key (slice 3 dresses check-email and the reset screens), the interim sign-in, or once a sign-in has happened (the two-step screens print in the same request).

### Slice 2 note

- WP 2FA's challenge keeps its own form, nonce, fields and limits; the staff door dresses it (six boxes over the real field, the drawn head, Use a backup code, Sign in as someone else) and works the plain way with no script or without our styles.
- A code is checked in place with one request; a wrong code is answered with WP 2FA's fresh form, the typed digits kept and the drawn line between the code and Confirm. The welcome names the member only from the signed-in page WP 2FA redirects to, so no name shows before both steps pass; with no name it goes straight on.
- Departure from the board: the backup placeholder reads "xxxx xxxx xxxx xxxx" (spaces, in the muted text colour), not the drawn dashes. WP 2FA's backup codes are 16 digits and its check refuses a dash; spaces and dashes typed by the member are stripped, and Arabic-Indic or Persian digits become Western digits, before the code is sent. The field has no length limit, so a pasted code with separators is never cut. The expired and already-used frames have no separate answer in WP 2FA, which only says the code is invalid.
- The card keeps the typed email's initials (initials only, never the name) on every later challenge request, a refusal, the backup page and the way back: they come from the account's email for the id WP 2FA sends, and only while WP 2FA's own login nonce for that id still holds. The initials rule is the door's: the first letters of up to two parts of the email's local part.
- The dress is applied before CoreX serves the custom sign-in address (wp_loaded priority 0, CoreX at 1), follows the provider WP 2FA itself resolves for the member, and waits for WP 2FA's own body class or script, so any other screen in that request stays plain. If WP 2FA changes its classes or methods, the second step fails closed to WP 2FA's own undressed screen.
- Links answer in place: Use a backup code and the way back are fetched and swapped in, with a page load only when the script is off. The welcome plays only when the final address is the form's own redirect_to, ends at the card's resting place, and with reduced motion does not move.
- Fix (21 December): a password-only sign-in at the door now plays the same welcome (one shared staff-welcome.js; the target is the form's redirect_to, or the admin address when it is empty) instead of leaving at once, and Sign in, Confirm and the backup code's Confirm follow the C1-Components "Honest feedback" rule while the server answers, because the board draws no waiting state for the staff door: the button is not pressable within 100 ms with its width and look kept (aria-disabled, since WordPress's button is an input; it keeps working with no script); after 400 ms the label gives way to the i-dot loader and the word "Checking" in the button's text colour, held at least 500 ms; an answer under 400 ms shows no loader; a refusal gives the button back and the notice explains.
- Fix (21 December, after the measured review): the welcome moves only the card and the reader, by transform, with the drop and rise each a tenth of the card's width (the board's 20 on a 200 card), and the reader lights once the swiping card has cleared its dot. Ruling: the swipe keeps the drawn relation that reads on screen, the card's edge just past the reader's edge at each end, so it runs half the width difference plus 10 on a 200 card (82 at desktop, 50.5 on a phone), not the strip's 30%. (Run replaced by the last fix below: the card's edge meets the reader's edge and goes no further.)
- Fix (21 December, owner's report: the card slid in front of the reader): the card is swiped THROUGH the slot, as the board's motion note says. During the welcome (not in reduced motion) the reader's face from the slot's top edge down sits in front of the card, so the part inside the reader is hidden; the card's bottom goes 70 into the reader at the swipe (token staff-card-depth, the board's -70 on its 112 reader), shared half by the card's drop and half by the reader group's rise. (Depth replaced by the last fix below: 55 at desktop and 40 on a phone, so the name is never cut.) This replaces the tenth-of-the-width drop above, which hung the 440 desktop card 24 px below the reader. The reader's front and the slot copy fade back out as the card returns (500 to 900 ms), so the card ends in front of the reader exactly as at rest and as Signed in 3 draws it, and the name is never left cut (ruling of 21 December, replacing the earlier rest in the slot). At the far ends of the swipe the card passes the slot's ends, as the board draws.
- Fix (21 December, UI review of the slot): the reader's front fades in over the drop (0 to 250 ms), so nothing cuts at the start. Last UI round: the front paints the slot itself, so slot and front fade as one layer and the slot never greys (its row holds within 6 of its colour at every 1/60 s frame), and the front's top edge is hard across the whole width, so the card's body is cut cleanly at the slot's top line where it passes the slot's ends. Limit: mid-swipe the card's shadow on the reader's top band is cut at that line outside the slot's ends too (a step of 30 levels in Chromium at 1440 and 55 to 58 in the other cases at 375 ms; 6 or less at 0 and 900 ms, when the front is off); the earlier 16 px soft edge removed that seam but left the card's body hanging below the line, and the clean cut was preferred. The swipe runs half the difference between the reader's real width (container units on the aside; the token width where a browser has none) and the card's, (reader width - card width) / 2, so the card's edge meets the reader's edge and never passes it or leaves a narrow screen (60 at 1440, 38 at 390 and 375, 19 at 320). Ruling: the depth keeps the avatar and the name line at least 4 above the slot's top edge (token staff-card-clear): it is min(70, card inner margin + slot top - 4), so 55 at desktop and 40 on a phone; 70 does not fit at 1440 either (the avatar sits 33 above the card's bottom), so the drop and the rise are 3.5 each at desktop and 3 each on a phone.
- Limits: when WP 2FA's REST login is turned on (enable_rest), the in-place script is not loaded and the dressed form posts the plain way. WP 2FA keeps one pending login nonce per member, so a second tab's challenge makes the first tab's stale (WP 2FA's own rule; the stale answer is shown as a redirect with no session). Open design gap 6, staff arriving from the shopper password form, is not done in this slice: the shopper form keeps its own answer, and the two-step panel is reached from the staff door.

### Slice 3 note

- The screen decides, never the account: forgotten password and link sent are dressed for anyone who opens them at the sign-in address, because they cannot tell staff from shoppers without revealing it. Set a new password is dressed only once WordPress has accepted the link and the account is staff; a shopper's link opened there keeps WordPress's own screen. Since specs/070 (FR-001) wp-login's letter goes to staff only, so a shopper resets on My Account, which is unchanged.
- One answer whatever the address: an address with no account goes to the same Check your email as a staff or shopper address, with no letter sent, through WordPress's own redirect (the posted redirect_to, else wp-login.php?checkemail=confirm), so the Location is byte for byte the one a known address gets. A refusal both would get (an empty field is the only one left) reads the same for both: WordPress's unknown-account codes are dropped when another refusal stands.
- His ruling on the per-account limit (S1): a request over RecoveryLimiter's limit gets the same Check your email as any other, with no letter sent, so no limit tells an account exists. RecoveryLimiter's counting is unchanged.
- His ruling on the password rule (B3): the store's password policy (PasswordRules: at least 10 characters, rated Good or better) applies on the wp-login set screen too, for any account that opens it (staff, since specs/070 FR-001 sends shoppers no letter from there; it now reads pass1 when password_1 is absent). There is no weak-password override: WordPress's "Confirm use of weak password" is removed from the dressed set screen, and Save stays disabled while the field is empty, not yet scored (zxcvbn still loading) or below Good; the meter scores again when zxcvbn arrives. The guidance line states that rule, read from PasswordRules.
- WordPress's password script (user-profile.js) is not loaded on the set screen: it fills a generated password in plain text and hides Type it again, which the board does not draw. The strength meter is WordPress's own; the four drawn levels follow the sign-up meter's mapping, and the bar keeps the board's indigo.
- Arabic address (U1): WPML cannot route /ar/<slug>/ to CoreX's custom sign-in address (it is a theme 404), and ?lang=ar is not read on wp-login. The door's language link stays on the sign-in slug with WordPress's own ?wp_lang=ar (WordPress keeps it in its wp_lang cookie, so a spent or invalid link and the reset cookie's redirect stay Arabic), and the door prints the <html> lang it speaks (dir="rtl" lang="ar"), because WPML's lang attribute reads wp_lang only on a wp-login.php address.
- Limits: the letter is still sent before the answer (WordPress's own order), so a known address can answer more slowly than an unknown one; moving the send after the answer as SignInLink does is not done. A refusal that only fires for a real account from another plugin (none on the door today) would still differ.
- A saved password goes to the sign-in form with "Password changed. Sign in with the new one." and no session. Open design gap 4: the link sentence gives the effective lifetime (WordPress's default 24 hours), not the drawn 30 minutes. Open design gaps 3 and 5: a mismatch is said under Type it again, in place and from the server; the guidance line is advice only.
- Forms answer in place (the request, the mismatch, Send a new link), with a page load when the script is off. Undrawn states follow the door's alert: an empty field, the recovery limit, a password the rules refuse, and a lost connection.
- Found on real requests (21 December): a letter WordPress cannot send (wp_mail fails) gets the same Check your email as a sent one, never WordPress's mail error, which only an account can earn; the failure is written to the WooCommerce log under the source mizzey-staff-reset, to be checked once the store's mail is set up. A staff reset on wp-login ends every earlier session of the account (WordPress keeps them). A shopper's reset in My Account keeps WooCommerce's behaviour; ending a shopper's sessions on reset is a separate launch-security item, not this slice.
- The challenge is dressed when WP 2FA's own wp-2fa-login body class is there (only its challenge carries it); WP 2FA's login script is no signal, since WP 2FA registers it only with its REST setting on.

## Assumptions

- The board's names, addresses, times and strength result are examples. Staff sign-in introduces no new settings,
  optional safeguards, future features or changes to the back office.
- The existing sign-in language applies on arrival, with English as the default. The switch carries the choice
  through the staff journey. The shopper screens keep the layout and copy of 068.

### Open design gaps

1. **When the name appears.** The code frame prints it after the password. The concept and motion notes wait for
   success. Pending the owner's ruling, keep the wrong-details card with typed initials and "Staff member" through
   the challenge. Print a name only after both factors pass. If the native redirect is immediate, go straight on.
2. **Missing widths and translations.** Use the Arabic default for direction and spacing, and translate each
   English state. Keep the desktop pair while both fit, then use the phone stack. Allow vertical scrolling.
3. **Code and recovery errors.** Reuse the wrong-details notice above the relevant fields. Offer another try
   for a rejected code, a new link for a spent or expired one and a correction under Type it again for a mismatch.
   Use the code panel with one full-width field for backup codes and a link back to the authenticator.
4. **Wait and expiry.** Use the actual remaining lock time in both places. If unavailable, use "Try again later"
   in both and allow a fresh server check. Show the drawn 30 minutes only if it matches the effective reset
   lifetime, otherwise use the actual duration or omit the duration sentence.
5. **Password guidance.** Keep the drawn strength line under New password. Show the actual strength and current
   guidance. The example of 12 characters with a number creates no new rule. Without a live result show the hint.
6. **Wrong entrance.** Neither handoff is drawn. A shopper is not handed over: the wrong details notice links to My
   Account for every refused password (spec 070 FR-001). Use the same two-step panel for staff arriving from the
   shopper password form. Add no role picker.
