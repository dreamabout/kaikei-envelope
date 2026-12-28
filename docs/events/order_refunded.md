# `order.refunded`

Emitted when a credit note is issued. The receiver books the credit-note
voucher and reconciles the refunded payments.

Schemas:
[v2](../../schemas/v2/order_refunded.payload.schema.json) ·
[v1](../../schemas/v1/order_refunded.payload.schema.json)

## `data` fields

| Field | Type | Required | Notes |
|---|---|---|---|
| `order_id` | string | yes | Producer order identifier. |
| `reason` | string | yes | `customer_request | chargeback | merchant_initiated | other`. |
| `items` | array | yes | Non-empty; refunded lines carry **negative** `gross_amount`/`vat_amount`. Optional per-item `unit_cost` (positive DKK cost of one unit, `^\d+\.\d{2}$`) + `quantity` reverse the cost-of-goods booking — the receiver restocks inventory at `unit_cost × quantity`. Omit → no cost reversal. Added in schema **v1.2.0**. |
| `refund_payments` | array | yes | Non-empty, unless `unpaid` is true (then empty); each `{gateway, original_transaction_id, refund_transaction_id, amount}`, plus an optional `refunded_at` (v2, see [Booking dates](#booking-dates)). `gateway` uses the same accounting slugs as `order.shipped`'s `payments[]`; a refund back onto a gift card is `gift_card`, the name the receiver posts to the gift-card liability on. |
| `currency` | string | no | ISO 4217. |
| `fx_rate` (v2) / `fx_rate_to_dkk` (v1) | string | no | Positive decimal rate to DKK. |
| `prepayment_event_id` | string | no | ULID linking back to a prior `payment.prepaid`. |
| `credit_note_number` | string | no | Producer-assigned credit-note number. |
| `unpaid` | bool | no | v2 only. The order was never paid — see [Unpaid orders](#unpaid-orders). Added in **1.17.0**. |

## Cross-field invariants

- Each `refund_payments[].amount` must be **positive**.
- `sum(refund_payments[].amount) == -sum(items[].gross_amount)` — the
  refunded money must equal the negated refunded line totals. Skipped when
  `unpaid` is true.
- `unpaid = true` together with `prepayment_event_id` is rejected
  (`invariant_violated` on `data.unpaid`): a prepaid order has been paid.
- `items[].type` ∈ `physical | gift_card | digital | shipping | fee |
  giftwrapping | discount`; `shipping`/`fee`/`giftwrapping`/`discount` are
  no-cost-of-goods charge/adjustment lines and must not include a
  `unit_cost` (`invariant_violated` on `data.items[<i>].unit_cost`).
  `discount` is a reduction line (negative amounts) — commonly used on credit notes.
- v2 also accepts `customer_credit` — see [Customer credit](#customer-credit).
  A `customer_credit` line with a zero or positive `gross_amount`, a non-zero
  `vat_amount` or `vat_rate`, or with `sku`, `quantity` or `unit_cost` is rejected
  (`invariant_violated` on that field).

## Customer credit

A `customer_credit` line pays back a balance the shop owes the customer: an
overpayment, or an order made smaller after it was paid. It is not a sale, so it
carries no VAT and no goods:

- `gross_amount` negative, `vat_amount` `"0.00"`, `vat_rate` `"0.00"`;
- no `sku`, `quantity` or `unit_cost`.

A refund may carry `customer_credit` lines alone or alongside goods lines. The sum
invariant is unchanged — the credit counts like any other line:

```json
"items": [
    { "type": "customer_credit", "gross_amount": "-0.80", "vat_amount": "0.00", "vat_rate": "0.00" },
    { "type": "physical", "gross_amount": "-4.00", "vat_amount": "-0.80", "vat_rate": "0.25" }
],
"refund_payments": [
    { "gateway": "paypal", "original_transaction_id": "pp_orig", "refund_transaction_id": "pp_refund", "amount": "4.80" }
]
```

- v2 only. v1 is unchanged and rejects the type (`invalid_data`).
- Added in **1.20.0**. The receiver must run 1.20 before the producer sends it.

## Booking dates

A refund has two dates. The credit note — revenue, VAT, receivable and cost of
goods — is booked on the event's own date, the date the credit note was issued.
Each refund leg's money — receivable against the gateway account, and any
rounding remainder — is booked on the day the money actually went back, which
can be days or months later. The producer sends `order.refunded` only once the
confirmed refunds cover the credit note, so the two dates differ whenever the
provider confirms on a later day.

Each leg in `refund_payments[]` therefore carries an optional `refunded_at`:

| Field | Type | Required | Notes |
|---|---|---|---|
| `refunded_at` | string | no | When the provider confirmed this leg's money went back. ISO 8601 date-time in UTC with an upper-case `T` and `Z`, e.g. `2026-12-27T19:00:00Z` or `2026-12-27T19:00:00.123Z`; the receiver takes the Danish calendar day of it. A value without a time zone, with an offset other than `Z`, in lower case, with a leap second (`:60`) or that is not a valid date-time is rejected (`invalid_data` on `data.refund_payments[<i>].refunded_at`). |

```json
"refund_payments": [
    { "gateway": "costplus", "original_transaction_id": "cp_orig", "refund_transaction_id": "cp_refund", "amount": "100.00", "refunded_at": "2026-12-27T19:00:00Z" }
]
```

- A leg without `refunded_at` is still valid. The receiver books its money on a
  date of its own choosing; kaikei uses the day it received the webhook, in
  Danish time.
- If the credit note's date falls in a period the ledger has locked by the time
  the event is booked, the receiver may move the credit note's lines to the
  latest leg's date. That is the receiver's rule, not the contract's; the
  contract only carries the dates.
- v2 only. v1 is unchanged.
- Added in **1.22.0**. The field is optional and additive, so the receiver may
  run 1.22 after the producer starts sending it; it needs 1.22 only to rely on
  the value being a valid date-time.

## Unpaid orders

A credit note on an order that was never paid — an invoice on credit that is
cancelled — closes the receivable and moves no money. It is sent with
`"unpaid": true` and `"refund_payments": []`:

- With `unpaid: true`, `refund_payments` **must** be empty (`invalid_data`), and the
  sum invariant does not apply.
- Without it, or with `unpaid: false`, the rules are unchanged: at least one refund
  payment, and the sum invariant holds. An empty `refund_payments` is still an error,
  so a producer that lost its legs stays distinguishable from an unpaid order.
- v2 only. v1 is unchanged.
- The receiver must run 1.17 before the producer sends it.

## Example (v2 envelope)

```json
{
    "event_id": "01ARZ3NDEKTSV4RRFFQ69G5FAV",
    "event_type": "order.refunded",
    "schema_version": 2,
    "occurred_at": "2026-06-14T11:00:00Z",
    "data": {
        "order_id": "ORD-300",
        "reason": "customer_request",
        "items": [
            { "type": "physical", "gross_amount": "-100.00", "vat_amount": "-20.00", "vat_rate": "0.25", "unit_cost": "40.00", "quantity": 1 }
        ],
        "refund_payments": [
            { "gateway": "stripe", "original_transaction_id": "pi_orig", "refund_transaction_id": "re_new", "amount": "100.00" }
        ],
        "credit_note_number": "CN-2026-0001"
    }
}
```

### Delivery postal code

`customer.postal_code` is the **delivery** postal code, taken from the same address as
`customer.country_code`. This is not a formality: place of supply for B2C goods follows the
destination, and a billing postal code paired with a delivery country produces a wrong answer in
exactly the cases the field exists to catch — a mainland-billed order shipped to Las Palmas.

**Why it is needed at all.** A country code cannot distinguish Las Palmas from Madrid, Büsingen
from Berlin, or Jungholz from Vienna, and each of those pairs has a different VAT answer. The
Canary Islands, Ceuta, Melilla, Büsingen, Heligoland, Livigno, Campione, Åland, Mount Athos and
the French overseas departments are **outside the EU VAT area entirely**; Jungholz and Mittelberg
are inside it at 19% rather than 20%; Madeira and the Azores at 22% and 16% rather than 23%.
Without a postal code every one of those is indistinguishable from an ordinary mainland order.

**It is conditional, not blanket.** Required only when all three hold:

1. the event is a VAT-bearing supply — `order.shipped`, `order.refunded`, `payment.prepaid`;
2. `country_code` is a member state containing territories — `AT`, `DE`, `EL`/`GR`, `ES`, `FI`,
   `FR`, `IT`, `PT`;
3. at least one non-gift-card line has a `vat_rate` above zero.

Optional everywhere else. Every country in that list has universal postal coverage, so the
requirement can always be met — no order is ever rejected for lacking something it could not have
had. A blanket requirement would reject addresses that legitimately have no postal code (Ireland's
Eircode is frequently not collected) and stop an accounting pipeline on a good order.

For B2B orders the existing `customer.address.postal_code` satisfies the rule; the same digits are
never asked for twice.

**Enforcement is off by default.** `new PayloadValidator(requireDeliveryPostalCode: true)` turns it
on. The intended rollout is to leave it off while the receiver measures how many orders arrive
without the field, and to enable it only once that count reaches zero — so live traffic is never
rejected to discover whether the producer was ready.
