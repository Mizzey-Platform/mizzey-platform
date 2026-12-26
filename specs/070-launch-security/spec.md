# Feature Specification: launch security

**Feature Branch**: `070-launch-security`

**Created**: 2026-12-03

**Status**: Approved for build

Build authorised 22 December 2026 under the owner's word of 20 December to take the recommended option.

**Work type**: requirement

**Input**: The owner, 3 December 2026: "make sure that we are secured, add the rate limiting and validations". The
threats he named: people probing every small gap, reaching endpoints, the server or the admin dashboard, placing
orders and cancelling them, and scraping the catalogue. Same day: the challenge service is Cloudflare Turnstile, which
settles D-21 item 7. This spec maps each threat to a control, keeps what is built, and builds the gaps before go-live.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| NFR-05 | P1 | S1 | Security: HTTPS, secure password storage, RBAC, admin protection, input validation, rate limiting, secret management, dependency updates |
| AUTH-15 | P1 | S1 | Secure session handling, protection against automated account creation, and rate limiting on login attempts |
| ADM-131 | P1 | S1 | Two-factor authentication for admin accounts |
| NFR-08 | P1 | S1 | Backups: database and media backup, retention, and a documented restore procedure |
| NFR-10 | P1-L | S1 | Observability: application logs, error monitoring, integration logs, admin audit logs |

Standard: D-21 section 3 (the security baseline, approved by the owner on 29 October 2026), which serves NFR-05 with
NFR-08, NFR-10 and NFR-12. PBIs: #305 (AUTH), and the NFR-05 hardening of #422.

## Context rows (no obligation here)

| ID | Scope | Why it matters here |
|---|---|---|
| AUTH-03, AUTH-16 | P1 | Sign-in and the reset link: their limits are built (009, RecoveryLimiter); this spec adds the challenge and alerts |
| AUTH-06 | P1 | Welcome discount: the farming limit below protects it |
| PAY-09 | P1, if selected (OD-05) | Cash on delivery: the order limits below matter most for it; the switch stays the client's |
| CHK-01 to CHK-12 | P1 | Checkout: the request limits and the invisible challenge sit on it |
| ACCT-07 | P1 | Guest order tracking: 069 FR-008 owns the lookup limit; this spec builds it once, shared |
| REV-01, REV-02 | P1 | Review form: eligibility (DQ-06) is built; this spec adds the challenge and a send limit |
| WISH-01 | P1 | Wishlist add and remove: the request check below |

## Open contract items

- None in `docs/scope/open-items.json` is about security. OD-05 (cash on delivery) and DQ-06 (review eligibility) are
  cited above and not resolved here.
- The order limits (FR-007 to FR-010) are business rules with recommended numbers, `client_confirmed: false`. Each
  number is a setting the store can change without a developer. FR-007 was narrowed to cash on delivery on 22 December
  2026, also `client_confirmed: false`.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-1 | Sign-in attempts are rate limited and an account is locked after repeated failures | AUTH-15, NFR-05 | provisional |
| AC-2 | Automated account creation is resisted | AUTH-15 | provisional |
| AC-3 | Staff accounts use two-factor sign-in | ADM-131 | provisional |
| AC-4 | Public inputs are validated on the server and public write routes are rate limited | NFR-05 | provisional |
| AC-5 | The admin area is protected | NFR-05 | provisional |
| AC-6 | Backups with retention and a restore procedure exist for production | NFR-08 | provisional |
| AC-7 | Lockouts and failures are logged and alerted | NFR-10 | provisional |

AC-1 to AC-3 are built (009, t42 to t49, t119) and kept; FR-001 to FR-003 strengthen them. AC-4, AC-5 and
AC-7 are built by the slices below; AC-6 and part of AC-5 by the server list.

Provisional: verified by automated tests; acceptance follows manual testing on staging and the client's approval.
Turnstile, the order limits and the scraping limits are how this build meets NFR-05's "rate limiting" and AUTH-15's
"automated account creation"; the register names no product.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - A script cannot open accounts or guess passwords (Priority: High)

A script tries thousands of sign-ins from many addresses, or opens accounts in bulk to farm the welcome discount.

**Independent Test**: run the abuse scenarios of slice 2 against the rig; each is refused at its limit with the same
message a person sees, and the store keeps working for a normal visitor.

**Acceptance Scenarios**:

1. **Given** the Turnstile token is missing or invalid, **When** sign-in, create account, lost password or the
   review form is sent, **Then** it is refused with "Please try again" and nothing is created or sent.
2. **Given** 50 failed sign-ins across many accounts from one network address in 15 minutes, **When** the next
   sign-in comes from it, **Then** it is refused for 15 minutes whatever the account.
3. **Given** a welcome discount was already given to a phone number or a delivery address, **When** a new account
   with the same phone or address places its first order, **Then** the discount is not applied and the order is not
   refused.

### User Story 2 - Fake and place-then-cancel orders are held back (Priority: High)

Someone places many cash on delivery orders with no intent to receive them, or places and cancels to tie up stock.

**Independent Test**: place orders past each limit on the rig; the next is refused with a calm message, stock is
released on cancel, and the limits read from settings.

**Acceptance Scenarios**:

1. **Given** a phone number has 3 open cash on delivery orders, **When** a fourth is placed in cash with that
   phone, **Then** checkout refuses it with FR-007's sentence, and the same order paid by card goes through.
2. **Given** a phone number has 2 orders that failed delivery or were refused at the door in 60 days, **When** it
   places an order, **Then** cash on delivery is not offered; card payment still is.
3. **Given** a customer cancelled more than 3 orders in 24 hours, **When** they place another, **Then** it is refused
   for 24 hours, whatever the payment method.

### User Story 3 - Scraping and request floods slow down (Priority: Medium)

A tool walks every product page, the Store API or search, or hammers add to cart.

**Independent Test**: send requests past each limit from one address; the next gets HTTP 429 with a Retry-After
header; a normal browsing session never reaches it.

### Edge Cases

- Many shoppers behind one mobile network address (carrier NAT): the network limits are set for hundreds
  of shoppers behind one address, and the limits per session, account, order number and phone do the narrow work. A
  session past its own cart limit uses up nothing of its address's.
- A page past the catalogue limit that is reloaded, reached by Back or refreshed quietly: the refusal is shown once as a
  page, or the good page already on screen stays. Nothing reloads itself.
- Turnstile down or unreachable: sign-in and checkout fail open for Turnstile only (the limits still apply), and the
  failure is logged and alerted. A store that cannot take orders is a worse outcome than one challenge missed. A form
  sent with no token is refused only while the store's server can reach Cloudflare (a flag kept 60 seconds for each
  pair of keys, from that pair's last siteverify answer or a probe); when it cannot, the form goes through with the
  alert. A wrong secret for one pair opens only that pair's forms, with the alert. An answer that the request itself
  was bad (`bad-request`) refuses the form and never marks Cloudflare as unreachable. A form waits at most ten
  seconds for the check's own script, as for Cloudflare's, then goes and the server decides.
- Decided limit (fix round A, slice 2): a shopper whose own network blocks Cloudflare while the store's server
  reaches it is refused on the challenged forms ("Please try again."). The store cannot tell that shopper from a
  script that drops the token; the forms that matter most (signed-in checkout, Google sign-in) are not challenged.
  The same happens to everyone if Cloudflare's widget is down while its check still answers: every challenged form
  refuses, and staff turn the check off by clearing the keys. The first minute of an outage can still refuse, until
  the 60-second flag runs out.
- Decided limit (fix round A, slice 2): with keys set, the challenged forms need JavaScript. With script off the slot
  says "Turn on JavaScript in your browser to continue." and a post without a token is refused as above.
- Decided limit (fix round D, slice 2): the forms keep the height they have without the check until Cloudflare asks the
  shopper something. Its widget then arrives above the button and moves what is below it down, once; it stays until the
  form is sent.
- Decided limit (fix round D, slice 2): a check that fails shows no widget, so nothing tells the shopper before the
  form answers. The button stays busy, the form is sent after ten seconds at most, and the server refuses it with
  "Please try again." (seen up to 11.4 seconds after the press, the answer included). A widget left unsolved ends the
  same way. After a refusal the widget goes, and comes back when a field takes the focus again.
- wp-login.php is the staff door and has no challenge, so it must not tell a right password from a wrong one: every
  refused password there, a shopper's right one included, gets the same answer ("Those details do not match. Customers
  sign in from My Account.", My Account a link), the same status, events and count towards the lock, and no session.
  One difference stays: WordPress may store a right password again under a newer hash, once per account, which takes
  a little longer. Its lost password sends a letter to staff accounts only, with the same
  screen for every address.
- A staff member: sign-in limits apply to staff too; the order limits do not apply to orders staff create in admin.
- Machine callbacks (Bosta, the payment gateway, the ERP): never challenged, never limited by the visitor limits;
  they keep their own signature checks.

## Native coverage

| Need | Native or built | Gap |
|---|---|---|
| Sign-in lockout per account and address | CoreX LoginProtection (5 in 5 min, 15 min lock), t46, t49 | Spread-out guessing across accounts (FR-002) |
| Reset throttle | RecoveryLimiter, 3 per account or 10 per address in 15 min | none |
| Sign-up token and honeypot | SignupCheck (t47), home sign-up limits (t119) | Challenge (FR-001) |
| Email code limits | 068 slice 1 | Store-wide send cap (FR-004) |
| Staff two-factor | WP 2FA (t42 to t45) | none |
| Order limits, cash on delivery eligibility | none in WooCommerce | FR-007 to FR-010 |
| Request rate limits | Search suggestions (600 a minute), and the nine limits of slice 4 | FR-005, FR-006 |
| Wishlist request check | Every wishlist write checks a nonce (slice 4) | FR-011 |
| A request limiter | CoreX ThrottleMiddleware, not used: it counts in transients (an object cache can drop them), its read and raise are not atomic, it sends no Retry-After, and it guards only CoreX controllers, not the Store API, AJAX or WooCommerce forms | The one limit service (slice 1) |

## Requirements

### Functional Requirements

**Who is asking**

- **FR-000**: Every per-address limit reads the visitor's real address. Behind Cloudflare and Caddy, the address PHP
  sees must be the visitor's (Caddy trusts only Cloudflare's ranges and passes the visitor address on), never the
  proxy's, and never a header the visitor can write. A staging check proves two visitors from two addresses get
  separate counts (slice 1). If the server does not give this yet, it goes on the server list (V-01) and the network
  limits stay off until it does.

**Challenge**

- **FR-001**: Turnstile (managed mode) on sign-in, create account, lost password, the review form and guest order
  tracking; invisible mode on guest checkout only. The token is checked on the server against Cloudflare's siteverify
  with the secret, once per token, with the action name and the host checked. The sign-in link request (the sign-in
  card's second form, `POST mizzey/v1/sign-in-link`) carries the sign-in token and is checked at its route. Not
  challenged, each with what covers it: signed-in checkout (the account passed the sign-in challenge; FR-005 checkout
  submissions, FR-007 and FR-009); pay for order (needs the order's own key from the order email or account, and
  the order was placed through the challenged or signed-in checkout; FR-005 Store API); Google sign-in (Google's own
  sign-in checks; FR-002 network sign-in limit); machine callbacks (their own signature checks, see Edge Cases). The
  site key and secret are settings stored outside the code; the build and
  tests use Cloudflare's published test keys.

**Sign-in and accounts**

- **FR-001a**: No page, redirect or letter of the store's tells a visitor or a customer the staff sign-in page's own
  address (22 December 2026): their sign-in address is My Account, a redirect to the sign-in page goes to My Account,
  one that only mentions `wp-login.php` stays as asked, and a customer's reset, set-password and request-confirmation
  letters lead to My Account, which confirms an export or erasure request by WordPress's own key
  (`Security/PrivateDoor.php`, t176). WordPress's usual address keeps working by specs/009 FR-001 and FR-002, so who
  types it still finds the staff page: the lockout, the second step and FR-002 protect it, not its address. CoreX's
  "block the default address" is the owner's switch. A password-protected page would print the address: none is
  published.
- **FR-002**: A network-wide sign-in limit on top of the per-account lockout: 50 failed sign-ins from one network
  address (an IPv6 /64 counts as one) in 15 minutes locks that address out of sign-in for 15 minutes.
- **FR-003**: No account may be created or renamed to a reserved username (admin, administrator, root, mizzey,
  support, and the store's staff names list); `mizzey security check` reports any existing account with one.
- **FR-004**: A store-wide cap on email codes and sign-in links: 300 an hour. Past it, new requests are refused with
  "Please try again in a few minutes" and the owner role is alerted (FR-014). Protects the mail sender's reputation.
  22 December 2026: the cap is split and counted by network so one host cannot close it for the store. Sign-up codes,
  asked by visitors with no account, have their own store limit `email_sends_signup` (200 an hour); sign-in links and
  email change codes keep `email_sends` (300 an hour). Both are on the Limits screen, answer a flat Retry-After of 300
  seconds, keep each refusal in the refusal record, and alert operations staff at 80% (once a window) as well as on
  refusal; a cap that could not be checked is reported as such, never as reached. The per-network count on email codes
  takes an IPv6 /64 as one network. A refused request is never called sent: the link form, the sign-up code step and
  the email change card say "Please try again in a few minutes".

**Request limits (HTTP 429 with Retry-After)**

- **FR-005**: Per network address, per minute: add to cart and cart changes 240; checkout submissions 30; the
  Store API as a whole 600; wishlist writes 240; order tracking lookups 60 in 15 minutes; review submissions 30 in an
  hour. Beside them: cart changes 60 a minute for one session, asked first; lookups 10 in 15 minutes for one order
  number, whatever the address (069 FR-008); reviews 5 in an hour for one account. Each ends with its window. A refused
  form or link shows the notice of the page it belongs to, a checkout link the cart's; none is a bare page.
- **FR-006**: Scraping: anonymous product and category pages, the Store API product routes and search, 1,200 a
  minute per network address, then 429 for one full minute, the only limit with a hold. A page fetched ahead of a tap is
  refused past half the number and starts no hold; a listing's count of its filters is not counted as a page. Known
  search engines verified by Cloudflare are left to the edge rules (V-03). The REST routes that list users, orders or customers stay closed to visitors (already the case, re-checked).
  **Limit of this rule:** a page the server's page cache answers never reaches PHP, so it is not counted here; the edge
  rule V-02 covers those. Search suggestions keep their own limit and are not counted again. A Store API product call
  also counts towards the 600 of FR-005, which it reaches first. In a batch each sub-request counts, not the envelope.

**Orders**

- **FR-007** (changed 22 December 2026, `client_confirmed: false`): At most 3 open cash on delivery orders
  (placed in the last 90 days, not yet delivered, cancelled or failed) per phone number, and per email. An open cash
  order counts whether or not it has a paid date, because WooCommerce can stamp a cash order paid when its gateway was
  not loaded; the open statuses already leave out delivered and completed orders. Past it, only a cash on delivery
  placement, or switching an order to cash, is refused. A card order is never counted and never refused by it, so a
  regular customer whose deliveries are marked late can always pay by card.
- **FR-008**: Cash on delivery is not offered to a phone number with 2 failed or refused deliveries in 60 days; staff
  can clear that for one customer from the order screen.
- FR-007 and FR-008 are one question, "may this phone or email pay cash now", asked by the Payment step and again at
  Place order, where the phone and the email are locked for a cash placement only. The shopper reads one of these, in
  the page's drawn places; when cash is the only method on, the end is "Please contact us." instead:
  - signed in, and the open orders are the account's own: "You already have cash on delivery orders on the way. Please
    pay by card, or contact us."
  - everybody else, whatever the reason: "Cash on delivery is not available for this order. Please pay by card."
- **FR-009**: More than 3 cancellations by the customer in 24 hours blocks new orders, by any payment method, from that
  phone, email and account for 24 hours. A cancellation counts only when the order really is cancelled afterwards. The
  message names no day, because the window is a setting. Built, but it has no customer door today: WooCommerce's cancel
  link is printed nowhere in the store and takes only pending or failed orders.
- **FR-010**: Stock held by an unpaid card order is released after the payment page has closed. The page lives 20
  minutes (PayTabs' `paypage_ttl`, sent with each payment) and WooCommerce's hold stock setting is 30, never under 25.
  `wp mizzey security order-baseline` writes 30 once, only over an unset value or WooCommerce's own 60, and
  warns when a kept value is empty (unpaid orders then hold their stock with no end) or under 25. A cash on delivery
  order cancelled by the customer returns its stock at once; it waits for the same customer door as FR-009.

**Inputs**

- **FR-011**: Every write route checks its capability and a nonce, or the same-site check where the page is cached and cannot
  carry one (a public write that changes only the sender's own state): wishlist add, remove and move to cart included;
  every route's input is validated and sanitised on the server, with lengths capped (names 100, address lines 200,
  review text 5,000, notes 500; a display name 250 and a full name in one field 201, so two allowed names
  always fit; a line break counts once). The list of write routes is in `docs/security-baseline.md`.
- **FR-012**: The admin area: the sign-in path stays CoreX's, two-factor for staff stays, `DISALLOW_FILE_EDIT` and
  `DISALLOW_FILE_MODS` are set in production and reported by `mizzey security check`. The check judges staging and
  production alike; only a developer's `local` or `development` site is exempt, and the row's detail names the
  environment it judged.
- **FR-013**: Review spam: the review form carries the same honeypot and timing token as sign-up (SignupCheck), on top
  of eligibility and Turnstile.

**Alerts**

- **FR-014**: A daily summary to the roles Mizzey names (no developer role after handover): lockouts by address and
  account, refusals by each limit, Turnstile failures, and for each limit the most it refused within one hour. A burst
  (100 refusals in 10 minutes on one limit) sends at once. A day with lockouts only is reported. The fixed numbers and the
  meaning of each figure are in the decided limits of slice 6, under Assumptions.

### Key Entities

- **Limit**: name, key (address, account, phone, email, order number or the whole store), number, window, the message shown; stored in one settings
  group, filterable for tests.
- **Refusal record**: limit name, key hashed, the minute, and how many requests were refused in it (one row a minute for
  each limit and key, so a flood costs one small write a minute); kept 30 days for the summary and swept daily; no raw
  address or phone. Only a refused attempt is kept: a refused check, or a record that could not take its lock, is not.
  The moment a limit locks a key is kept too, once a lock, under the limit's name with `_locked` added
  (`sign_in_network_locked`): it is not a refusal, is never summed as one and never feeds the burst alert.
- **Counters**: WindowCounter rows in the options table, swept daily and at most once an hour while writing. The busy
  limits of FR-005 and FR-006 (all but order lookups and reviews) have a small table of their own,
  `{prefix}mizzey_request_counts`: limit, hashed key, window start and count, the first three its primary key,
  with a key on the window start for the sweep. A table that is missing is made again, one that cannot be made is not
  tried on every request, and `mizzey security check` reports it. Each request raises it with one atomic `INSERT ... ON DUPLICATE KEY UPDATE` and no named lock, so shoppers of one network
  never wait for each other. Only the catalogue limit starts a hold of one full window with the request past its
  number; every other ends with its window. A failed count lets the request through. Finished rows go with the refusal record's sweep. No raw address is kept.

## Optional safeguards (not owed)

| Id | Safeguard | Why | Custom code? |
|---|---|---|---|
| S-1 | A per-order quantity cap of 10 for each product | The owner said yes to it on 1 December, "later, on his word" | Yes, small; built only when he says |
| S-2 | Staff see a "watch" tag on an order whose phone has refusals | Helps the team call before shipping | Yes |

## Future items (not built)

| Item | Where it sits |
|---|---|
| Phone verification by SMS at checkout | INT-07, P2 |
| A paid fraud score service | Not contracted |

## Success Criteria

- **SC-001**: Every gap in the threat map has a control and an abuse test that fails before the slice and passes
  after.
- **SC-002**: A person shopping normally, on one network address with others, never sees a limit message.
- **SC-003**: No limit stores a raw address, phone or email; no secret is in the repository.

## Delivery stage

Contractual stage: S1 (NFR-05, AUTH-15, ADM-131). Built during Stage 3 and finished before go-live; the server list is
applied when the production server is set up, each item with the owner's OK.

## Slices

### The checks every slice passes

| # | Check |
|---|---|
| K-1 | Each limit has an abuse test: past the number it refuses, under it it serves, and the window resets |
| K-2 | The messages are translatable, in English and Arabic, and reveal nothing about accounts or stock |
| K-3 | Machine callbacks (Bosta, payment, ERP) pass untouched: their scenario tests pass unchanged |
| K-4 | The tests of 009, 017, 068 and the full suite pass |
| K-5 | Checked on staging through the requests a browser makes, with two different visitor addresses |

### The slices, in order

| # | Slice | Gaps closed | PBIs |
|---|---|---|---|
| 1 | One limit service (key, number, window, settings, 429), the real-address check, the refusal record | FR-000 | #422 |
| 2 | Turnstile on the six forms, test keys, fail open with alert | FR-001, FR-013 | #305 |
| 3 | Sign-in network limit, reserved usernames, email code cap, admin constants in the check | FR-002, FR-003, FR-004, FR-012 | #305 |
| 4 | Request and scraping limits, wishlist nonces, input caps | FR-005, FR-006, FR-011 | #422 |
| 5 | Order limits, cash on delivery eligibility, cancel loop, stock hold | FR-007 to FR-010 | #422 |
| 6 | The daily summary and burst alert | FR-014 | #422 |

Slice 1 comes first; the others need it and may then go in any order. The guest tracking limit of 069 FR-008 is built
once, on the shared service: slice 4 moved 069's lookup limit onto it, so a lookup is counted once.

## Server and Cloudflare list (each item needs the owner's OK before it is applied)

| # | Item | Where |
|---|---|---|
| V-01 | Caddy trusts only Cloudflare's address ranges and passes the visitor address; origin answers only Cloudflare (origin lock). The PHP half: CoreX trusted proxy mode on, with trusted proxy ranges covering the Docker network Caddy runs in and Cloudflare's ranges. Until both halves are set, PHP sees a private address and the limits by address stay off (the Limits screen says so), order lookups among them, so V-01 is done before go-live. Cloudflare's ranges (cloudflare.com/ips) are compared with the site's list in each security check | Server, CoreX setting |
| V-02 | Cloudflare rate rules on sign-in, checkout and the Store API, above the site's own numbers | Cloudflare, free tier |
| V-03 | Precursor from Monitor to Arm at launch, with exceptions for the callback paths | Cloudflare |
| V-04 | Headers: HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy (`strict-origin-when-cross-origin`), Permissions-Policy; CSP report-only, then enforced | Server |
| V-05 | No PHP runs under uploads; dot files, backups and readme files refused | Server |
| V-06 | Version disclosure off; no server banner | Server |
| V-07 | A weekly dependency and plugin vulnerability check | Server |
| V-08 | Production database and media backups with retention and a tested restore (NFR-08) | Server |
| V-09 | No challenge, bot rule or access wall on the assistant connection (specs/065): `/wp-json/mizzey/v1/assistant`, the routes that give its keys, `/.well-known/oauth-protected-resource` and `/.well-known/oauth-authorization-server`. Its callers are the apps' own servers, which cannot answer a challenge | Cloudflare, server |

## Assumptions

- Hosting: the database server supports named locks (`GET_LOCK`), which MySQL and MariaDB do; the limit service
  fails closed (refuses for three seconds) when a lock cannot be taken.
- A Store API batch request carries each refused sub-request's 429 and Retry-After only inside the batch body; the
  batch answer itself is not 429 and has no Retry-After header.
- These in-place calls carry a refusal, a limit's included, as a 200 whose body says it, with the same Retry-After and
  `Cache-Control: no-store`; the limit counts and refuses exactly as before (specs/074 FR-022):
  - the checkout's steps, asked with `Accept: application/json`;
  - a delivery method chosen, or a code applied or removed, on the checkout page (`X-Mizzey-Checkout`);
  - a code applied or removed on the cart page (`X-Mizzey-Cart`), which also says so in `mizzey_refused`
    (specs/072 FR-012).
  Place order and every call not listed here keep their status.
- A shopper never sees a bare error page: the limit service has no page answer in slice 1. Slice 4 answers a
  refused page with the theme's drawn not-found page and its own words (status 429), and a refused form or
  link with the notice its page already draws.
- Working defaults (owner decisions, `client_confirmed: false`): every number above. They are recommendations sized
  for a new store; each is a setting.
- Done on 3 December 2026 with the owner's OK: the Turnstile widget, Precursor in Monitor, leaked credentials
  detection on; Bot Fight Mode off (it challenges callbacks); AI crawlers allowed (his choice).

- Known limits of slice 4 (recorded 22 December 2026):
  - Someone who passes the bot check can use up one order number's 10 lookups and keep its buyer out of order tracking
    for 15 minutes; the buyer still has the order in My Account and in the order's emails.
  - A page view the store's own script reports for its view count is counted by no limit, and each one runs the page's
    query. To be given a number of its own if the refusal record or the server's load shows it is used.
- Known limits of the order rules (slice 5):
  - Someone who types another person's phone can use up its 3 cash orders, or see that cash is not offered to it. The
    sentence gives no reason, card payment stays open to the phone's owner, and staff can cancel the false orders.
  - An order counts until its status says delivered. Bosta's status map must be filled before go-live, or delivered
    orders left at Shipped keep counting for their phone and email.
  - Other payment methods inside PayTabs may keep a payment open longer than the page (about 3 hours). A payment that
    arrives after the stock was released is flagged on the order for staff, as before.
- Decided limits of slice 3 (recorded 22 December 2026, no code):
  - Network lock collateral: a shared public address (an office, a mobile carrier's NAT) can be locked out of password
    sign-in for 15 minutes by 50 failures from anyone behind it, and staff have no other door. To be eased later with
    the slice 2 challenge in place of the refusal.
  - A weak account oracle through the cap: requests for an address with no account are not counted, on purpose (so a
    stranger cannot spend the cap with made-up addresses), which lets someone learn about one address for roughly every
    299 sends. Accepted: the cost is high and the cap alerts staff.
  - The staff names list is the `mizzey_reserved_usernames` filter at launch: a developer filter, with no screen.
  - The network lock feeds CoreX's account lock: a password sign-in the network lock refuses still fires
    `wp_login_failed`, and CoreX counts it against the login name, so a shopper who keeps trying the right password
    during the network lock can end with a further 15 minute account lock. CoreX offers no filter or condition to skip a
    failure it did not cause, and CoreX is not patched from this repository; the CoreX lockout ends by itself, and the
    sign-in link and password reset stay open. To be raised upstream as a CoreX request.

- Decided limits of slice 6 (recorded 22 December 2026, `client_confirmed: false`):
  - The day runs from 08:00 to 08:00 in the site's time zone, and its summary is sent at 08:00. An empty day sends
    nothing. A summary that reached nobody is tried again after 30 minutes, three times at most. A run more than a day
    late sends the last day only, and its text says which day it covers and which time is in no summary.
  - A lockout by address is a lock the network limit of FR-002 set, counted once a lock, whether or not the network came
    back. The sign-ins refused while it lasts are refusals. A lockout by account is CoreX's own; CoreX gives the 100
    latest at most, so when it gives a full list the figure reads "or more".
  - Administrator is the default role, until the owner names others on the Limits screen. If nobody holds a named role,
    the email goes to the site's administration address.
  - The link to the Limits screen goes only to people who can open it (`manage_options`); the others get the same figures
    without it. A notification goes only to people who can see CoreX's notifications; the others are told by email.
  - Fixed numbers, in the code and not on the Limits screen: a burst is 100 refusals in 10 minutes on one limit, told once
    an hour for each limit at most; the Limits screen (not the email) marks a limit above 20 refusals within an hour; the summary goes at 08:00; a try
    again comes after 30 minutes, three times at most.
  - Not in the summary yet: the older counters that keep no refusal record (password recovery, email codes and sign-up).
    Their refusals are still made; only the figures are missing.

### Open items

1. **Order limits (FR-007 to FR-009)**: these are store rules, not engineering; recommended as written, FR-007 as
   changed on 22 December 2026. Each number is a setting, so it can change at any time.
2. **AI crawlers**: allowed. Blocking them is a business choice that affects how AI shopping assistants show the
   store; not changed here.
3. **Repository visibility before the security audit**: the platform repository is public; whether to make it
   private before the audit is the owner's call (asked 3 December).
