# Whether what was promised actually happened

V3 §19 asks for delivery performance; §16 asks for supplier performance. They are the same
question asked of the two directions of one table, and until this change the platform could not
answer either.

## 1. What the product could already say, and what it could not

The deliveries screen (`DeliveryController`) has shipped since V2. It lists transfers, filters
them by kind, state, company and partner, and marks the ones that are **late**, by its own
definition stated in the code: still open, and due before today. `days_late` on that screen counts
from the promised day to today, and is deliberately `null` for anything completed, because the
question that screen answers is *what is still outstanding*.

That leaves the other question unanswered. Once a transfer is done, nothing in the product said
whether it met the day it was promised for. A supplier who delivers every order three weeks late
looked, after the fact, exactly like one who never misses, because both show zero outstanding
receipts. The two dates needed to tell them apart were in the mirror the whole time:

| Column | What it is |
|---|---|
| `shipments.scheduled_date` | The day the transfer was committed for |
| `shipments.date_done` | The day it happened |
| `shipments.picking_type_code` | `outgoing`, `incoming` or `internal` |
| `shipments.state` | Odoo's picking state |

`PickingMapper` has written all four since V2. No new synchronisation, no new Odoo call, no new
permission: this is a reading of records the platform already holds.

## 2. Two sources, not one with a direction column

`FactSource::DELIVERIES` and `FactSource::RECEIPTS` both read `shipments as f`, each filtered to
its own `picking_type_code`. The split is not tidiness. It is two separate decisions:

- **A mixed rate answers neither question.** "87% on time" over customer deliveries and supplier
  receipts together is a number about nothing. It cannot be acted on, because the two halves have
  different owners and different remedies.
- **Permissions are enforced by what a source contains, not by what a metric filters.** The rows a
  grouping is built from are the source's. Were there one source with a direction column, a user
  holding only `sales.view` could ask for `deliveries_on_time` grouped by counterparty and read
  the business's supplier list out of the result, every row showing nought deliveries. With two
  sources, the deliveries source has no supplier dimension to offer and holds no incoming row.
  `TransferPerformanceQueryTest::neither_side_of_the_trade_offers_the_other_side_counterparty`
  pins the first half of that; the permission test pins the second.

Both sources are measured on **`scheduled_date`** — the day the promise was for, not the day the
work happened. A delivery promised in June and shipped in July belongs to June's promises, because
June is the period whose performance it bears on. Measuring on `date_done` instead would make a
period's figures improve as its worst transfers slipped out of it.

## 3. What counts as a promise

Three conditions in the source, each a decision rather than a default:

- **`picking_type_code` must be recorded.** The column is nullable in the mirror, and `= 'outgoing'`
  drops nulls with it. A transfer whose direction Odoo did not give us is neither a delivery nor a
  receipt, and guessing which would be the invention §58 forbids.
- **Cancelled transfers are excluded.** A cancelled transfer is a promise withdrawn — by agreement,
  more often than not — and not a promise broken. It leaves the denominator rather than counting
  against it.
- **Drafts are included.** A transfer still in draft past the day it was promised for is exactly
  the case these figures exist to surface. Excluding it would flatter every rate by hiding the
  worst rows.

A transfer with no `scheduled_date` is excluded too: it was never promised for a day, so there is
nothing for it to be early or late against.

## 4. On time means the same day, in the business timezone

The comparison is between **calendar days in `premier.business_timezone`**, not between instants:

```sql
(f.date_done AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuwait')::date
  <= (f.scheduled_date AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuwait')::date
```

Odoo writes a time of day on `scheduled_date` that is usually a default — midnight, or whenever the
order happened to be confirmed. Comparing instants would call a delivery promised for the 3rd and
shipped at 16:00 on the 3rd late by an afternoon, and would mark nearly every transfer in a real
database late. The day is the promise; the hour is not. `DeliveryController::present()` reached
the same conclusion for its own `days_late`, and says so in the same words.

The test pins the case where the two readings disagree. `WH/OUT/0006` was promised at 21:30 UTC on
22 June and went out at 00:30 UTC on 23 June. In UTC those are two days and it is late. In Kuwait
both are 23 June and it met its day. Replacing the expression with a timestamp comparison fails
three tests.

**Lateness only, never earliness.** `delivery_days_late` sums `GREATEST(done − promised, 0)`: an
early transfer contributes nought, not a negative number. A week gained on one delivery does not
undo a week lost on another, and signed arithmetic would report a fleet of late shipments as nearly
punctual. Removing the `GREATEST` fails four tests.

## 5. The fourteen figures

Seven questions, asked of each direction. The deliveries family is read under `sales.view`, the
receipts family under `purchases.view`.

| Deliveries | Receipts | What it is |
|---|---|---|
| `deliveries_due` | `receipts_due` | How many were promised for a day in the period |
| `deliveries_completed` | `receipts_completed` | How many of those have actually happened, whenever they happened |
| `deliveries_on_time` | `receipts_on_time` | How many met the day they were promised for |
| `delivery_days_late` | `receipt_days_late` | Days late added up across those that happened |
| `delivery_on_time_rate` | `receipt_on_time_rate` | On time ÷ completed, as a percentage |
| `delivery_completion_rate` | `receipt_completion_rate` | Completed ÷ due, as a percentage |
| `average_delivery_delay` | `average_receipt_delay` | Days late ÷ completed |

**Why two rates and not one.** An on-time rate on its own is two different failures wearing one
number. Over *completed* transfers it says nothing about the ones still sitting undelivered past
their day; over *everything due* it collapses the moment half a period is still in flight, so the
current month always reads as a punctuality crisis. Splitting them makes each unambiguous:
`*_on_time_rate` judges what happened against its promise, `*_completion_rate` says how much
happened at all. Group either by `transfer_status` to see what the remainder is waiting on.

**Nothing completed reports no figure.** A ratio with a zero denominator is `unavailable` with
`Unavailable::NO_ACTIVITY`, not nought. Nought days late would read as everything on time, which is
the "missing data as zero" §58 forbids, and it is the easiest way for a reporting engine to lie.

**A rate is recomputed at every level, never averaged across rows.** Grouped by supplier the two
rows read 50.00% and 0.00%; the totals row reads 33.33%, which is one receipt on time out of three
that arrived, not the 25% their average would give.

## 6. Dimensions

| Dimension | Deliveries | Receipts |
|---|---|---|
| `company` | yes | yes |
| `customer` | yes | — |
| `supplier` | — | yes |
| `transfer_status` | yes | yes |

`customer` and `supplier` are keyed on Odoo's **commercial partner** and labelled from that
partner's own row, the way the purchase sources and the payments arm of `customer` already are. A
customer taking delivery at three of its own sites is one customer with three addresses, not three
customers each a third as well-served; grouped on the contact, a supplier shipping through its
warehouse branch would appear twice with half its record each. The test fixture contains such a
branch on both sides, and labelling from the contact instead fails it.

`transfer_status` is a new dimension and deliberately not an arm of `delivery_status`. The latter
is a field on the *sales order* — Odoo's summary of how much of that order has gone out. The new
one is the state of a single transfer. One column headed with two different Odoo fields depending
on which source answered the question is the mislabel this registry keeps finding; they stay
apart. Its values carry bilingual labels taken from Odoo's own vocabulary, less `cancel`, which
neither source carries.

## 7. What a transfer is not

`FactSource::currencyColumn()` names both sources explicitly and throws: *"records no amounts, so
it has no currency column."* A picking records goods moving, not an amount. Every figure here is a
count, a share or a number of days. The arm exists so that putting a money metric on one of these
sources fails saying what is actually wrong — the amount would have to come from the order — rather
than falling through to an "unknown fact source" message that is not true.

Neither source supports the hourly grain. `scheduled_date` carries a time of day that Odoo mostly
defaulted, and §4's honesty rule says a figure must not be offered at a precision the record does
not hold.

## 8. What is not built

- **On-time at line level.** `stock.move` is not mirrored, so a partially fulfilled transfer is
  on time or late as a whole, not per line. §16's "supplier performance" is answered at the
  transfer, which is the level a supplier is judged at anyway.
- **Promise slippage.** Odoo rewrites `scheduled_date` when a date is renegotiated, and the mirror
  keeps the current value only. The figures therefore measure against the promise as it now
  stands, not against the first one made. Answering "how often is the date moved" needs a history
  the mirror does not keep, and inferring it from `odoo_write_date` would be a guess.
- **Lead time** — order date to receipt date. `shipments.purchase_order_odoo_id` is in the mirror,
  so the join exists; it is a figure about the supplier's speed rather than its reliability, and
  it belongs with the purchasing family rather than here.

## 9. Which profiles see it

The `logistics` metric group is enabled for **trading, retail, wholesale, e-commerce** and
**projects** — the activities that move physical goods. `services`, `saas` and `software` do not
get it: nothing is delivered from a warehouse. As everywhere in `BusinessProfile`, a figure left
off a profile is narrowed out of what is offered, not hidden: it stays answerable by id.
