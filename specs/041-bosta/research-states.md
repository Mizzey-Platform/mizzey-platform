# Bosta delivery states and webhook payload (research)

Date: 2026-12-20. Scope: outside facts only.

Primary source (S1): https://docs.bosta.co/docs/how-to/get-delivery-status-via-webhook ("Get Shipment Status via Webhook"). It was read through a summarising fetch, so names are paraphrased or near-verbatim, not a byte-exact copy. Re-check against the live page before hard-coding labels.
Local source (S2): `app/wp/wp-content/plugins/bosta-woocommerce/includes/class-bosta-webhook-handler.php`.

Not found: any official statement of which states are terminal. The "Terminal" column below is an inference and is marked as such. The GET /deliveries/business/{trackingNumber} response shape was not read (the API reference at https://docs.bosta.co/api is a live runner, not fetchable as text). It is unconfirmed that the `state` there uses the same codes. The Bosta plugin treats the same code set as the webhook `state`.

## State codes

| Code | Bosta name | Meaning | Terminal | Source |
|---|---|---|---|---|
| 10 | Pickup requested | Order created, pickup from business requested | no | S1 |
| 11 | Waiting for route | Cash Collection orders only | no | S1 |
| 20 | Route Assigned | Courier route assigned | no | S1 |
| 21 | Picked up from business | Send and Exchange orders | no | S1 |
| 22 | Picking up from consignee | CRP and Exchange orders | no | S1 |
| 23 | Picked up from consignee | CRP and Exchange orders | no | S1 |
| 24 | Received at warehouse | Parcel at a Bosta warehouse | no | S1 |
| 25 | Fulfilled | Fulfillment orders only | no (unconfirmed) | S1 |
| 30 | In transit between Hubs | Moving between hubs | no | S1 |
| 40 | Picking up | Cash Collection orders only | no | S1 |
| 41 | Picked up | Direction depends on order type (out for delivery on a Send) | no | S1 |
| 45 | Delivered | Delivered to the customer (Send, Fulfillment Send, Cash Collection). `cod` is sent only here | yes (success) | S1; S2 line 279-280 treats 45 as delivered |
| 46 | Returned to business | Returned to the business (Exchange, CRP, RTO) | yes, inferred | S1; S2 line 315 groups 46 with 45 as "finished successfully" |
| 47 | Exception | A delivery attempt failed; `exceptionReason` and `exceptionCode` are set | no (a retry follows) | S1 |
| 48 | Terminated | Delivery ended without success | yes, inferred | S1; S2 line 320 lists 48 as "finished unsuccessfully" |
| 49 | Canceled | Order cancelled | yes, inferred | S1 (S2 does not list 49) |
| 60 | Returned to stock | Fulfillment orders only | yes, inferred | S1 |
| 100 | Lost | Parcel lost | yes, inferred | S1; S2 line 320 |
| 101 | Damaged | Parcel damaged | yes, inferred | S1; S2 line 320 |
| 102 | Investigation | Under investigation | no | S1 |
| 103 | Awaiting your action | Business must act | no | S1 |
| 104 | Archived | Archived | yes, inferred | S1; S2 line 320 |
| 105 | On hold | On hold | no | S1 |

Grouping for the platform (inferred, not official):
- Delivered: 45.
- Returned to the business: 46 (Bosta's own plugin maps it with 45 to "completed", which is odd for a Send order; check the order type).
- Failed or ended without delivery: 48, 49, 100, 101 (and 104 archived).
- Exception or failed attempt, still live: 47 (use `exceptionReason`, `numberOfAttempts`).
- In progress: 10, 11, 20, 21, 22, 23, 24, 25, 30, 40, 41, 102, 103, 105.

## Order types (the `type` field)

SEND, EXCHANGE, CUSTOMER_RETURN_PICKUP, RTO, SIGN_AND_RETURN, FXF_SEND (S1). Creation codes: Deliver 10, Cash Collection 15, CRP 25, Exchange 30 (https://docs.bosta.co/docs/how-to/create-your-first-delivery).

## Webhook payload shape (S1)

| Field | Type | Notes |
|---|---|---|
| `_id` | string | Bosta order id |
| `trackingNumber` | number (per S1; plugin treats as string, TEST123) | tracking number |
| `state` | number | state code above |
| `type` | string | order type above |
| `cod` | number | only on Delivered |
| `timeStamp` | number | capital S; milliseconds (S2 `format_timestamp_to_date` handles ms); S2 line 256 reads `timeStamp` |
| `isConfirmedDelivery` | boolean | proof of delivery flag |
| `deliveryPromiseDate` | date string | DD-MM-YYYY |
| `exceptionReason` | string | only on state 47 |
| `exceptionCode` | number | only on state 47 |
| `businessReference` | string | the reference sent at creation (our order id) |
| `numberOfAttempts` | number | delivery attempts made |

Local plugin also reads `description` (S2 line 255) as a status text. This field was not in the S1 summary: unconfirmed in official docs.

## Exception codes (`exceptionCode`, S1)

Forward (to customer): 1 Customer not at address; 2 Customer changed address; 3 Customer postponed; 4 Customer wants to open shipment; 5 Address or phone unclear or wrong; 6 Sender requested cancellation; 7 Customer not answering; 8 Customer refuses shipment; 12 Address outside coverage; 13 Address unclear; 14 Wrong phone number; 100 Bad weather; 101 Suspicious consignee.

Return (to business): 20 Business changed address; 21 Business requested postponement; 22 Address or phone unclear or wrong; 23 Business not answering; 24 Business refused shipment; 25 Business not at address; 26 Order damaged; 27 Empty order; 28 Order incomplete; 29 Order does not belong to business; 30 Order opened when it should not have been; 100 Bad weather; 101 Suspicious consignee.

## Unconfirmed

- Which states Bosta calls terminal (all "terminal" marks are inferred).
- Whether GET /deliveries/business/{trackingNumber} returns the same numeric `state` plus a state `value` text (API reference not readable here).
- Exact official label text (S1 was read paraphrased).
- Webhook auth or signature header (not in what was read).
- Whether 25 and 60 occur outside Fulfillment orders.
