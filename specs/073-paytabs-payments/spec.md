# Feature Specification: card payments through PayTabs, Paymob removed

**Feature Branch**: `073-paytabs-payments`

**Created**: 2026-12-12

**Status**: Draft

**Work type**: requirement

**Input**: The owner's ruling of 8 December 2026: PayTabs is the gateway, every Paymob piece is removed, and the
checkout runs on PayTabs. His order of 12 December 2026: wire the checkout to the PayTabs test profile now, before
Mizzey's merchant account is live. Built on the payment layer of `028-payments` (the gate, the payment record, the
refund ledger), which stays; only the provider changes. D-10 lets a sandbox stand in for the approved account.

## Register trace [checked]

| ID | Scope | Stage | Register wording (short, verbatim) |
|---|---|---|---|
| PAY-01 | P1 | S1 | Payment abstraction layer: provider changeable without rebuilding checkout |
| PAY-02 | P1 | S1 | No card data stored on Mizzey servers |
| PAY-03 | P1 | S1 | Secure hosted and tokenised payment flow |
| PAY-04 | P1 | S1 | Webhook handling with signature verification |
| PAY-05 | P1 | S1 | Duplicate protection: a repeated callback or double-click on Place Order never creates a duplicate charge or order |
| PAY-06 | P1 | S1 | Transaction reference, status, amount, currency and timestamps stored against the order |
| PAY-07 | P1 | S1 | Full refund from the order screen |
| PAY-08 | P1 | S1 | Partial refund |
| PAY-14 | P1 | S1 | Card payments with embedded 3-D Secure authentication |
| PAY-16 | P1 | S1 | Cryptographic verification of every payment callback |
| PAY-17 | P1-L | S1 | Refunds initiated from the order screen through the payment provider where the selected integration supports it; otherwise made through the provider's own process and recorded on the order |
| PAY-19 | P1 | S1 | Settlement timing documented: paid status is distinct from funds received |
| INT-01 | P1 | S1 | Payment gateway |

PBI: #255 (checkout and order placement). Stage: the checkout is Stage 3; going live on the merchant account is Stage 4.

## Open contract items

- **PAY-13 and INT-01 name Paymob.** The register's no-fee provider switch needs a written line from Mizzey naming
  PayTabs. Building on the test profile does not wait for it (D-10); switching on live keys does.
- **PAY-15 (wallets)** and Meeza: not proven on the test profile; shown only if PayTabs enables them on the merchant
  account. InstaPay stays PAY-22, outside launch scope.
- **PAY-09 (cash on delivery)**: kept as it is; the owner decides before launch (8 December).

## Approach: our own gateway on PayTabs' hosted page

The official plugin was the first choice ("their plugin if suitable"). It was read from source on 29 November and
does not fit this store's order storage and checks, recorded privately. Mizzey's gate already does the hard parts
(lock, duplicate refusal, record, ledger), so the provider is a thin gateway on PayTabs' Hosted Payment Page API. Card data never touches Mizzey (PAY-02, PAY-03):
the shopper pays on PayTabs' page.

## Behaviour

- **FR-001 Gateway.** A WooCommerce payment method `mizzey_paytabs`, registered with the block checkout, labelled
  "Card" in both languages through the store's words. Available only when its keys are present and the currency is EGP.
- **FR-002 Keys.** Profile id, server key and endpoint come from constants in `wp-config.php`
  (`MIZZEY_PAYTABS_PROFILE_ID`, `MIZZEY_PAYTABS_SERVER_KEY`, `MIZZEY_PAYTABS_ENDPOINT`, default
  `https://secure-egypt.paytabs.com`). Never stored in the database, never printed, never logged. A missing key hides the
  method and shows staff one admin notice.
- **FR-003 Payment page.** Place Order creates the order (status pending), then `POST /payment/request` with
  `tran_type` sale, `tran_class` ecom, `cart_id` = order number plus attempt number, amount and currency from the order,
  billing details, `callback` = the server notice address, `return` = the order's confirmation address. The answer's
  `tran_ref` and `redirect_url` are stored on the order; the shopper is sent to `redirect_url`. A failed request leaves
  the order pending and shows the shopper one plain error in place.
- **FR-004 Retry.** A shopper who comes back unpaid and tries again gets a new attempt number, so PayTabs' "Duplicate
  Request" (409, code 4) never blocks a retry. One order is charged once: the gate refuses a second successful payment
  for a paid order and refunds it (028 behaviour).
- **FR-005 Server notice.** `POST /wc-api/mizzey_paytabs` passes through the gate. The provider accepts it only when the
  `signature` header equals HMAC-SHA256 of the raw body with the server key (`hash_equals`). It maps
  `payment_result.response_status`: A to success, H and P to pending, D, E, X, V to failed. The gate's binding check
  refuses a notice whose `cart_id`, amount or currency do not match the order.
- **FR-006 Return is never trusted.** The browser's return carries nothing the store relies on. The confirmation page
  reads the order's own state. While the order is pending and has a `tran_ref`, the page asks PayTabs once
  (`POST /payment/query`, limited per order and per visitor) and feeds the answer through the same gate, so a store with
  no public notice address (the local preview) still completes.
- **FR-007 Refunds.** Full and partial refunds from the order screen call `/payment/request` with `tran_type` refund,
  the order's own `tran_ref` and `cart_id`. Success is `response_status` A, never the HTTP code (a refused refund returns
  200 with E). The ledger refuses more than the paid balance before PayTabs is asked. A refund is tied to its own order:
  the provider refuses a reference from another order.
- **FR-008 Record.** Reference, status, amount, currency and times are stored against the order through `PaymentRecord`
  (PAY-06). Paid means PayTabs authorised it, not that money settled (PAY-19).
- **FR-009 Paymob removed.** `src/Payments/Paymob/`, its tests, its words, its admin styles and every reference in the
  release pack and staging templates are removed; the gate's provider list holds PayTabs only.
- **FR-010 Staging.** `secure-egypt.paytabs.com` is added to staging's allowed hosts and the notice address is let
  through Cloudflare Access; both are server changes made with the owner's OK.

## Contractual acceptance criteria [checked]

| # | Criterion | Traces | Status |
|---|---|---|---|
| AC-01 | A test-card payment on the test profile ends with the order paid and the reference, amount and status stored | PAY-03, PAY-06, PAY-14 | provisional |
| AC-02 | A refused card leaves the order pending payment and the shopper can retry from the same order | PAY-05 | provisional |
| AC-03 | A notice with a wrong signature, an edited amount or another order's cart id changes nothing and is recorded | PAY-04, PAY-16 | provisional |
| AC-04 | The same notice twice, or a notice racing the confirmation page's query, marks the order paid once | PAY-05 | provisional |
| AC-05 | Full and partial refunds from the order screen reach PayTabs; a refund above the balance is refused before the call | PAY-07, PAY-08, PAY-17 | provisional |
| AC-06 | With no public notice address the confirmation page still shows the true state after payment | PAY-01 | provisional |
| AC-07 | No Paymob code, plugin or setting remains; the gate works with PayTabs alone | PAY-01 | provisional |
| AC-08 | No key appears in the database, a log, a page or an error | PAY-02 | provisional |

## Slices

### The checks every slice passes

PHP lint, `python -m unittest discover -s tools/tests -t .`, `python tools/repo_checks.py`, the slice's integration
scenario, and the payments scenario `t68-payments.php` kept green.

### The slices, in order

| # | Slice | Criteria |
|---|---|---|
| 1 | Paymob out: adapter, tests, words, styles, release and staging references (FR-009) | AC-07 |
| 2 | The PayTabs provider: signature, status map, binding, query, refund call (FR-005, FR-007, FR-008), tested against recorded PayTabs answers | AC-03, AC-04, AC-05, AC-08 |
| 3 | The gateway: block registration, keys, payment page, retry, the confirmation page's query (FR-001 to FR-004, FR-006) | AC-01, AC-02, AC-06 |
| 4 | Sandbox run on the local preview with the test cards, then staging with the owner's OK (FR-010) | AC-01 to AC-06 |

## Not in this spec

Wallets, Meeza, InstaPay, saved cards, instalments, the live merchant profile (a settings change once Mizzey's account is
approved).
