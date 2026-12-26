# Security baseline: the controls in place

The handover list US-27-03 asks for: "The security controls are listed in the handover documentation". It names
each control, where it acts, its setting and the test that proves it. Run `wp mizzey security check` to see the state
of every control on a site. Register rows: NFR-05, ADM-131, AUTH-15. Specifications: `specs/007-security-baseline`,
`specs/008-admin-two-factor`, `specs/009-sign-in-protection`, `specs/070-launch-security`. Standard: D-21.

This list grows as each part of the baseline lands. It does not claim the whole of NFR-05.

## Site controls (`mizzey-site/src/Security/`)

| Control | What a visitor or attacker sees | Where it acts | Setting | Test |
|---|---|---|---|---|
| No generator mark | No WordPress, WooCommerce, CoreX or WPML version or product mark in pages or feeds | `Disclosure` | none | t39 |
| XML-RPC refused | Every request to `xmlrpc.php`, `?rsd` included, answers 403; no pingback header or discovery link | `XmlRpc`, `Disclosure` | none | t39 |
| No account discovery | Visitors cannot read the users API, resolve `?author=` numbers or read a users sitemap; editors keep the author list the block editor needs | `AccountDiscovery` | none | t39 |
| Application passwords for administrators, and for the stock feed's own account | Customers and shop managers cannot create or use one; the stock feed account's password opens the stock feed route and nothing more; WooCommerce API keys are unaffected | `ApplicationPasswords` | none | t40 |
| One sign-in failure message | A wrong password and an unknown account read the same, on both sign-in pages and in both languages; CoreX's lockout keeps its own message, translated by Mizzey | `SignInMessages` | none | t40, t46 |
| Password-recovery limit | After 3 requests for one account, or 10 from one address (an IPv6 address by its /64), in 15 minutes, further requests are refused and no email is sent | `RecoveryLimiter` | filter `mizzey_recovery_limits`: `account`, `address`, `window` (seconds) | t40 |
| Comments only on products | Posts and pages take no comments; product reviews are as each product sets them; trackbacks and pingbacks are off | `CommentSurface` | none | t41 |
| Two-factor sign-in for staff | Administrators and shop managers sign in with a password and an authenticator code (or a single-use backup code); a password alone gives no session. Customers are not asked. The authenticator entry carries the site's title (an addition, FR-008) | WP 2FA 4.2.1 (free); baseline applied by `wp mizzey security two-factor-baseline` | WP 2FA's own settings, the owner's | t42, t43 |
| Nothing privileged before enrolment | A staff member still to set up two-factor reaches only the set-up screen: other administration pages, actions, the REST API and background requests are refused | `TwoFactor` | none | t44 |
| Recovery | Backup codes; another administrator resets a lost factor; the sole-administrator procedure needs server access | WP 2FA; `docs/two-factor-recovery.md` | none | t45 |
| Sign-in limit | After 5 wrong passwords for one login name (or email) from one address within 5 minutes, sign-in for that pair is refused for 15 minutes, even with the right password, with a translated message. Other names and other addresses are unaffected | CoreX login protection; baseline applied by `wp mizzey security sign-in-baseline` | CoreX's own screen, the owner's: threshold, window, lockout | t46, t49 |
| Network sign-in lock | After 50 failed password sign-ins from one network (an IPv4 address, or an IPv6 /64) in 15 minutes, any name, password sign-in from that network is refused for one full window (15 minutes), with the same words as CoreX's lockout and a way on to the password reset; the sign-in link stays open. A refusal also counts towards CoreX's own sign-in limit (a decided limit of spec 070) | `SignInNetwork` | CoreX, Site and security, Limits and bot check: `sign_in_network` | t185 |
| Reserved account names | No account may be made with a staff-like name (admin, support and the like), whichever form makes it | `ReservedUsernames` | filter `mizzey_reserved_usernames` | t185 |
| Store-wide email caps | Sign-in links and email change codes share 300 an hour for the whole store; sign-up codes have 200 an hour of their own. Past a cap the request answers "Please try again in a few minutes." (429 with a wait of 300 seconds on the REST route) and nothing is sent; staff are warned at 80% and when a cap refuses | `EmailCap` (with `EmailCode`, `SignInLink`, `Monitoring`) | CoreX, Site and security, Limits and bot check: `email_sends`, `email_sends_signup` | t185 |
| Admin constants | The security check expects `DISALLOW_FILE_EDIT` and `DISALLOW_FILE_MODS` on staging and production, and names the environment it judged; only local and development sites are exempt | `BaselineReport` | `wp-config.php` | t185 |
| Limit summary and burst alert | Each day at 8:00 the named roles receive what each limit refused, sign-in lockouts, failed Turnstile checks and any limit reached more than 20 times within an hour, as counts only; nothing is sent when there is nothing to report, and a summary that reached nobody is tried again three times, 30 minutes apart. A lockout by network address is a lock that was set, counted once. The link to the Limits screen goes only to those who can open it. Password recovery, email codes and sign-up keep counters of their own and are not in it yet. 100 refusals in 10 minutes on one limit are told at once, once an hour for each limit at most. `wp mizzey security summary` prints the last 24 hours | `SecuritySummary`, `RefusalBurst`, `SecurityAlerts` | CoreX, Site and security, Limits and bot check: Alerts | t190 |
| Check against scripted account creation | Every place an account can be created (account page, checkout, the order-received offer, WordPress registration if opened) needs a token the page issued for it, used once, between 3 seconds and 2 hours after the page was shown, with a hidden field left empty. Otherwise no account is created and a translated message asks the person to reload | `SignupCheck`, `SignupRoutes` | none | t47, t49 |
| Sessions | WordPress's own: see "Sessions" below | WordPress | filter `auth_cookie_expiration` | t48 |
| The home page's sign-up form | A sign-up needs a token the page issued for this form, used once, between 3 seconds and 2 hours after the page was shown, with a hidden field left empty; at most 20 sign-ups from one network address (an IPv6 address by its /64) and 3 for one email in 10 minutes; at most 200 welcome emails an hour, the rest sent later. The answer never says whether an address was already on the list; a record that could not be written is answered as a failure and logged without the address. Its REST route is declared a public submission, so CoreX maintenance closes it. The leave page loads no Tag Manager or data layer and sends no referrer, so its token reaches no analytics | `SignupService`, `SignupRoutes`, `Welcome`, `LeavePage` (with `SignupCheck`) | filters `mizzey_signup_limits` (`address`, `email`, `window` in seconds) and `mizzey_signup_welcome_ceiling` | t119 |
| Request limits | From one network address: 240 cart changes, 240 wishlist changes, 30 checkout submissions or 600 Store API calls in a minute, 60 order lookups in 15 minutes and 30 reviews in an hour. Beside them, one browser session has 60 cart changes a minute, asked first, one order number 10 lookups in 15 minutes and one account 5 reviews in an hour. The next is refused with status 429 and `Retry-After`, or without script with the page's own notice; the in-place calls listed in specs/070 (the checkout's steps, on the checkout page the delivery method, and on the checkout and cart pages a code applied or removed) get the same refusal and `Retry-After` as a 200 whose body says it, so the browser logs no failed request (specs/074 FR-022, specs/072 FR-012), while Place order and every other call keep their status; a checkout link goes to the cart, which says why; one refused call inside a Store API batch answers 429 in the batch. The limits by address start only when the visitor's real address is set up (V-01 of specs/070); `mizzey security check` reports the table they count in. Signed-in staff, machine callbacks, scheduled work and WP-CLI are never counted | `RequestLimits`, `RequestCounts`, `Limiter` | CoreX, Site and security, Limits and bot check | t188, `test_launch_security_s4` |
| Page limit against scraping | A visitor who is not signed in and opens more than 1,200 product, category or search pages (or Store API product calls) in a minute from one network address gets the store's drawn notice page with status 429 for a full minute, the only limit that holds past its window; it is never cached. Pages fetched ahead of a tap are refused past half the number, with no hold, and a listing's count of its filters is not counted. It too waits for V-01. Pages the server's page cache answers are not counted | `CatalogueLimit` | CoreX, Site and security, Limits and bot check | t188, `test_launch_security_s4` |
| Longest inputs | Names take 100 characters (a full name typed in one field 201, the name shown on reviews 250), address lines 200, a review 5,000 and a note 500, counted in characters, a line break as one; a longer one is refused with a message and never cut | `InputLengths` | none | t188, `test_launch_security_s4` |
| Request checks | Every write route checks a nonce or, where a cached page cannot carry one, that the request came from the store's own pages: the list is below | each route | none | t188, `test_launch_security_s4`, t56 |
| The assistant connection | Off, its address answers 404 like one that does not exist. On, it answers only a key of its own, sent as a bearer token over HTTPS; the key signs in no other route, and the database holds only its SHA-256. The account, its permission, its role and its finished second step are checked at every call. A change of the account's role or password, a removed second step and a deleted account end its keys and its permission, which only the owner gives again. Every call of a task is recorded before it runs, for a year; an account's repeated refusals for a limit or a permission are recorded once in the limit's window or the hour. 60 calls a minute and 2,000 a day by account; 60 calls with no valid key in 10 minutes by address, which waits for V-01 (specs/070) like the other limits by address. WooCommerce's own assistant connection stays off, and the security check reports it when it is on | `Assistant\Endpoint`, `Assistant\Runner` | `wp mizzey assistant`, `MIZZEY_ASSISTANT_OFF`, CoreX, Site and security, Limits and bot check | t200, `test_assistant_door` |

**Known boundary:** an administrator's application password reaches the REST API without a second factor, as WordPress
designs it; D-21 keeps application passwords for administrators. Revoke one that is no longer needed.

## The check against scripted account creation, and its limits

Each account-creating page carries a token signed by the site for that page, with the time it was issued and a
random value. The token is accepted once, between 3 seconds and 2 hours after issue, and only with the hidden field
empty. Its use is recorded in the database for the token's whole life, so it cannot be replayed. No outside service,
script or cookie is involved, and nothing changes on screen.

This stops form bots and requests a script sends straight to the store. It does not prove a person is present: a
script that loads the page, waits and submits as a browser would passes, once per page load. Slowing that needs a
per-address limit (after the server's trusted-proxy setting) or a challenge service such as Cloudflare Turnstile, an
outside service the owner would have to approve. Staff creating customers, and server commands, are not checked.
Token-bearing pages (account, checkout, order received) must not be served from a page cache.

## Sessions

WordPress's own behaviour, unchanged and verified by t48:

| | |
|---|---|
| Cookies | The authentication and logged-in cookies are HTTP-only; over HTTPS the authentication cookie is also Secure |
| Lifetime | Sign-in lasts 2 days, or 14 with "remember me" (filter `auth_cookie_expiration`). Without "remember me" the browser forgets the cookies when it closes; with it they expire 12 hours after the sign-in does. An account created by WooCommerce signs in with "remember me" |
| Server side | Each sign-in is a session the server keeps with the same expiry; a cookie whose session has expired or been ended no longer works |
| Signing out | Ends that session only; the person's other devices stay signed in |
| Changing the password | Every earlier cookie stops working, on every device; the person who changed it gets new cookies and stays signed in |
| Not provided | No idle timeout, and no explicit SameSite attribute on the cookies (browsers treat them as Lax) |

WooCommerce's cart cookie identifies a cart, not a sign-in. Secure cookies need the site to detect HTTPS correctly
behind the proxy and an HTTPS home address; that is checked on staging.

## Provided elsewhere

| Control | Owner | State |
|---|---|---|
| Sign-in lockout | CoreX login protection, configured under AUTH-15 (#305) | Built: see the site controls above; on a site once its baseline command has run |
| Spam protection on registration | AUTH-15 (#305) | In place: the check against scripted account creation above |
| Two-factor sign-in for administrators | ADM-131 (#275) | In place: see the site controls above |
| Security headers, refused files, edge rate limits | Server and edge, each change on the owner's approval | Partly: see the hosting configuration |

## Every write route, its request check and its permission

Read from the code for specs/070 FR-011. "Same-site check" refuses a request the browser says came from another site
(`Sec-Fetch-Site` or `Origin`); a program that sends neither header passes, so it stands alone only where the request
changes nothing but the sender's own guest state, or where the route has another check beside it. Product, category and
content pages are cached for visitors, so a nonce printed in them goes stale: the wishlist asks for a fresh one instead.
A page drawn for a signed-in customer is never cached, so the review form on it carries its own nonce. WordPress
treats a REST request with cookies and no REST nonce as a signed-out one.

| Route | Request check | Who may |
|---|---|---|
| REST wishlist: add, remove, move to cart, save from cart | `X-Mizzey-Nonce`; a stale one answers 403 with a fresh one and the script tries once more | Anyone, on their own list |
| REST cart: remove all, undo | `X-Mizzey-Nonce` (`woocommerce-cart`) | Anyone, on their own cart |
| Store API: cart and checkout | WooCommerce's `Nonce` or `Cart-Token` | Anyone, on their own cart |
| REST account addresses: add, change, delete, default | WordPress's REST nonce | Signed in, own addresses |
| REST review photos | WordPress's REST nonce | Signed in, own review while it is pending |
| REST sign-up | Signed form token used once, hidden field, limits | Anyone |
| REST language, recently viewed, sign-in link request | Same-site check | Anyone, on their own state; the link request also has its limits |
| REST assistant | Its own bearer key, never a cookie; an Origin that is not the store's or a listed app's is refused | An allowed administrator or shop manager with a finished second step |
| REST stock | Sign-in with a machine key | The stock feed's capability |
| REST site title and logo | WordPress's REST nonce | The route's capability check |
| `?add-to-cart=`, buy now | None, as WooCommerce builds it: it only adds to the sender's cart, and it is limited | Anyone |
| Cart form without script | `woocommerce-cart` | Anyone, on their own cart |
| Checkout steps, retry, pay | A nonce and the same-site check; paying also needs the order's key | Anyone, on their own order |
| Order received: confirm the email | `wc_verify_email` | Who knows the order's email |
| Address, profile, email change, complete profile | A nonce and the same-site check | Signed in, own account |
| Notification choices, personal data request | A nonce | Signed in, own account |
| Track order | A nonce and the same-site check | Who knows the number and the email |
| Sign-in link and code steps | A nonce | Who holds the link or code |
| Sign in, register, reset | WooCommerce's, WordPress's and the two-factor plugin's own | Anyone |
| Review form | A nonce and the same-site check; a refused post goes back to the product page, which says to reload | Signed in and eligible to review |
| Leave the mailing list | The secret link sent by email | Who holds the link |
| Language switch by address | A nonce when signed in | Anyone, own choice |
| Payment and courier callbacks | The sender's signature or key, never a nonce | The service |
| Popular now, search synonyms, ERP settings, payment notice (`admin-post`) | A nonce | `manage_woocommerce` |
| Limits, search settings, store words (`admin-post`) | A nonce | The screen's own capability |
| Preview of a screen before it is saved (`admin-post`) | A nonce for that screen | The screen's own capability |
| Export of the sign-up list (`admin-post`) | None needed: it is always refused | Nobody |
| Customer data export, test email, banner order (`admin-post`) | A nonce | `export_others_personal_data`, `manage_options`, `edit_post` |
| Order status buttons, refunds, shipment and cash records | WooCommerce's or the box's nonce | `edit_shop_orders`; refunds also the refund capability |
| Product, banner, category, SEO and customer screens | The screen's nonce | The capability to edit that record |

## When something is locked out

- A visitor refused by a request limit waits for its window to pass (one minute for most, 15 for order lookups, an
  hour for reviews); the page limit against scraping holds a full minute from the refusal. The numbers are on
  CoreX, Site and security, Limits and bot check.
- A visitor refused by the recovery limit waits for the window to pass (15 minutes by default).
- Anyone locked out by the sign-in limit waits for the lockout to pass (15 minutes by default), or signs in from
  another address.
- A network refused by the network sign-in lock waits for its window to end (15 minutes). `wp corex security reset-login`
  does not clear it: it ends by itself. Meanwhile the sign-in link and the password reset still work.
- An administrator who cannot wait, with server access: `wp corex security reset-login`. It is emergency recovery,
  not a per-account unlock: it turns the sign-in limit off, sets default-address hiding off, resets CoreX's sign-in
  address to `corex-login` and releases every lockout. Afterwards run `wp mizzey security sign-in-baseline` again
  and `wp mizzey security check` to confirm the limit is back on.
