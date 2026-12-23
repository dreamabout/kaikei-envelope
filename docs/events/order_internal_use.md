# `order.internal_use`

Goods taken out of stock for the shop's own use rather than sold, added in
package **1.21.0**. v2 only; a v1 envelope carrying it is answered with
`unknown_event_type`.

An internal order moves goods out of the warehouse at price 0: a gift to an
influencer, a prize in a campaign, a sample, or a loan for a photo shoot or
the showroom. Such an order is not a sale, so `order.shipped` is the wrong
event for it: it would book revenue and VAT that never happened. Without an
event of its own the goods stayed on stock in the accounts until the next
stock count wrote them off as shrinkage. `order.internal_use` books them at
cost, from stock to the account the purpose selects.

Schema: [v2](../../schemas/v2/order_internal_use.payload.schema.json)

## `data` fields

| Field | Type | Required | Notes |
|---|---|---|---|
| `shop_id` | string | yes | The producer's shop the order belongs to. |
| `order_id` | string | yes | The internal order. A reversal names the same order. |
| `purpose` | string | yes | `influencer`, `kampagne`, `proever`, `vedligeholdelse`, `foto` or `showroom`. Selects the debit account on the receiver. |
| `reversal` | boolean | yes | `false`: the goods left stock. `true`: the same goods came back via a credit note. |
| `lines` | array | yes | At least one line. |

Each line:

| Field | Type | Required | Notes |
|---|---|---|---|
| `sku` | string | yes | |
| `quantity` | integer | yes | `>= 1`. |
| `unit_cost` | string | yes | Cost per unit in DKK excl. VAT, 2 decimals, never negative (schema). Must be `> 0` (invariant). |

There is no invoice number, no currency and no VAT: nothing is invoiced, and
the cost is always the stock value in DKK.

## Purposes

| `purpose` | Meaning |
|---|---|
| `influencer` | Given to an influencer. |
| `kampagne` | Used in a campaign or a competition. |
| `proever` | A sample. |
| `vedligeholdelse` | Cleaning supplies, maintenance and the like, used by the shop itself. |
| `foto` | A photo-shoot loan that did not come back. |
| `showroom` | A showroom loan that did not come back. |

`foto` and `showroom` start as loans: the goods are still owned, so the
producer sends nothing when they leave. It sends the event only once the loan
is declared as not coming back.

## Cross-field invariants

- Every `lines[].unit_cost > 0`. A zero cost yields `invariant_violated` on
  `data.lines.N.unit_cost`: a line booked at 0 would leave the goods on stock
  in the accounts unnoticed, so it is rejected rather than booked.

A missing or unknown `purpose`, or a line without `unit_cost`, is rejected by
the schema (`invalid_data`).

## Example (v2 envelope)

```json
{
    "event_id": "01JH0000000000000000000001",
    "event_type": "order.internal_use",
    "schema_version": 2,
    "occurred_at": "2026-12-22T10:00:00Z",
    "data": {
        "shop_id": "1",
        "order_id": "O-200",
        "purpose": "influencer",
        "reversal": false,
        "lines": [
            { "sku": "LAMP-01", "quantity": 1, "unit_cost": "412.50" },
            { "sku": "VASE-07", "quantity": 2, "unit_cost": "89.00" }
        ]
    }
}
```

## Producer notes

- One event when the goods leave (or when a loan is declared lost), and one
  `reversal` event per credit note that brings goods back. Derive `event_id`
  from the order and the credit note, so a redelivery is the same event.
- A reversal carries the same `purpose` and the same `unit_cost` as the
  original, so the two cancel out on the receiver.
- The receiver books it on its own journal, apart from sales, so sales checks
  do not read it as revenue.
