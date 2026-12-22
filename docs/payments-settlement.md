# Settlement: paid is not received

**Register**: PAY-19, "Settlement timing documented: paid status is distinct from funds received". See
`specs/028-payments`.

## What the store's statuses mean

| Store shows | Means | Does not mean |
|---|---|---|
| Confirmed (or Preparing and later) after a card or wallet payment | PayTabs approved the payment and told the store so, by a signed notice the store verified | That the money is in the client's bank account |
| Payment Failed | PayTabs reported the payment declined or failed | Anything was charged |
| Pending Payment | No verified payment yet | The customer did not pay: a payment may still be confirming |
| Refunded, or a refund line on the order | The refund was made through PayTabs (or recorded from PayTabs's dashboard) | That the customer's bank has returned it yet |

The order screen's **Payment record** lists each verified event with PayTabs's reference, amount, currency and time.
Any item PayTabs reported that the store did not apply (another amount, a second payment, a payment for a cancelled
order) is shown there in red for staff to resolve.

## When the money arrives

PayTabs collects card and wallet payments and pays them out to the merchant's bank account in settlements. The timing,
the fees and any holding period for Mizzey are set by the client's merchant agreement with PayTabs. This note is
updated with those terms once the client has them.

A refund made on the order is asked of PayTabs at once. When PayTabs refuses it or does not confirm it, the order says
so and shows no refund as made.

## How staff reconcile

1. PayTabs's dashboard lists each settlement and the transactions in it.
2. Each transaction's reference matches the reference in the order's Payment record.
3. Cash on delivery follows its own path: collected is not remitted (SHIP-16, the COD Collected, Awaiting Remittance
   status).
