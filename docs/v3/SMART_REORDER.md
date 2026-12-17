# Smart reorder

> V3 §34. This document grows with the engine; §1 says what is built and what is not, and every
> row of that table is a claim a test holds or a gap named out loud.

---

## 1. What §34 asks for, and where each part is

| §34 asks for | Where it is | State |
|---|---|---|
| A documented inventory position definition | `InventoryPosition`, `PositionReader` | Done — §2 |
| Reservations and open demand not subtracted twice | `InventoryPosition::position()` | Done — §2 |
| Compatible unit conversions | `UnitBasis::toReference()` in both readings | Done — §2 |
| On hand, available, reserved | `inventory_balances` | Done — §2 |
| Incoming purchase quantities and expected dates | `purchase_order_items`, `date_planned` | Done — §2 |
| Outstanding demand | `sales_order_items`, undelivered on confirmed orders | Done — §2 |
| Forecast demand | `ForecastEngine` — [`DEMAND_FORECASTING.md`](DEMAND_FORECASTING.md) | Built, not yet read here |
| ABC class | `AbcEngine` — [`ABC_ANALYSIS.md`](ABC_ANALYSIS.md) | Built, not yet read here |
| Product expiration | `inventory_lots.expiration_date` | Mirrored, not yet read here |
| Supplier lead time, and its variability | `LeadTime`, `LeadTimeReader` | Done — §3 |
| Safety stock, service level, coverage days, review frequency | Local configuration | **Not built — §5** |
| Minimum order quantity, order multiples, supplier constraints, purchase budget | Local configuration | **Not built — §5** |
| Reorder point, forecast shortage, recommended quantity, depletion date, risk, explanation | — | **Not built — §5** |
| Supplier-grouped reports; local approval, rejection, notes, export | — | **Not built — §5** |
| Never create purchase orders inside Odoo | Nothing here writes to Odoo; the mirror is read-only by construction | Holds |

Per company and product. **Not per warehouse**, and that is a limit of the mirror rather than a
decision: `inventory_balances` carries a warehouse, but `sales_orders`, `purchase_orders` and
`shipments` do not, so a per-warehouse position could divide the stock and not the promises
against it. Splitting the demand across warehouses by any rule this engine could invent would
produce a confident per-warehouse shortage that no record supports.

---

## 2. The inventory position

One line, and §34 names the mistake it is guarding against in the same breath it asks for the
definition — *"Avoid subtracting reservations and open demand twice."*

```
position  =  on hand  −  outstanding demand  +  incoming
```

- **On hand** — every unit in an internal location, reserved or not. A quant in a customer or
  supplier location records goods that have left or have not yet arrived, and both are counted
  elsewhere in this same line.
- **Outstanding demand** — every unit promised to a customer on a confirmed order (state Sale or
  Done, as `SalesOrder::ELIGIBLE_STATES` has it) and not yet delivered. A quotation is not a
  promise.
- **Incoming** — every unit ordered from a supplier on a confirmed order and not yet received,
  with the nearest date anything is still expected on. A purchase request is not an arrival.

### Why Odoo's available quantity is shown and never used

Odoo's `available_quantity` is `quantity − reserved_quantity`, and a reservation exists *because
of* an open sales order: it is where a commitment is being held, not a second commitment.
Computing `available − outstanding demand` subtracts the reserved part of the promise twice, and
the position comes out short by exactly the quantity the warehouse has been most careful about.

On the test's own fixture — 100 on hand, 40 reserved against a 40-unit order, nothing else
outstanding — the position is **85** with 25 on the way, and the double-subtracted answer is
**45**: a shortfall that reads as a reason to buy 40 more of something the business already has.

The figure is reported all the same, named `odoo_available`, because a reader comparing this
screen with Odoo's will see Odoo's number and is owed the reconciliation rather than left to
guess which of the two is wrong.

### When the reservation says something the demand does not

A reservation can also be held by a manufacturing order, an internal transfer or a scrap, none of
which this mirror holds. Where `reserved` runs past `outstanding demand`, the excess is stock
spoken for by something the position cannot see, so the position is optimistic by that much. It
is reported as `reserved_beyond_demand` and **not netted**: netting it would subtract every
ordinary sales reservation along with it, which is the double subtraction above wearing a
different hat.

### Three details that each cost a figure if got wrong

- **`max(0, ordered − delivered)` line by line, not on the total.** An over-delivered line leaves
  a negative outstanding, and summed as it stands that lifts the position of a product which is
  genuinely short. What went out beyond the order is already off the shelf and in the on-hand
  figure; it is not owed back. The same on the purchase side, where a wholesaler shipping a full
  carton against a part-carton order is ordinary.
- **The conversion factor is coalesced to 1.** `UnitBasis::toReference()` is null when the join
  found no unit row, null multiplies the quantity away, and the line would leave the sum without
  appearing anywhere as missing — a promise to a customer silently worth nothing, on the most
  ordinary row in Odoo. An unset unit means the product's own.
- **Three queries, not one join.** On hand is one row per product per location per lot, the
  promise is one per order line, the arrival another: joined, each would multiply by the others
  and every sum would be wrong by whatever the row counts happen to be. The hardest kind of wrong
  to see, because every figure stays plausible.

Quantities written in units that do not convert — a promise in kilograms against a shelf counted
in pieces — refuse the position outright, in both languages. Boxes against pieces convert.

---

## 3. Supplier lead time

Odoo keeps a supplier's quoted lead time on `product.supplierinfo.delay`, which this mirror does
not hold — and which is in any case what the supplier says rather than what the supplier does.
What the mirror holds is every purchase order and every receipt against it, which is the same
question answered by the evidence.

The measurement is the days from a purchase order's own date to the day the **last** of its
receipts completed, in whole days, in business time. The last and not the first, because a reorder
asks for a quantity and needs all of it: a supplier who ships a tenth in two days and the rest in
twelve waited twelve, and reading the first receipt would put the reorder point at a sixth of
where it belongs. Whole days because `date_done` is when somebody in the warehouse pressed the
button, and a lead time to the hour is precision this question does not have.

An order with no completed receipt contributes nothing. Reading an unfinished wait as finished
today would measure the calendar rather than the supplier.

### Which supplier, and which orders

**The supplier this product was most recently bought from**, named as that and not as "the
preferred supplier": a preference is a field on `product.supplierinfo` that this mirror cannot
see, and calling a recency a preference would put a claim on the screen no record supports.

Then, in order:

| Source | When | Label |
|---|---|---|
| `measured_for_this_product` | three or more completed orders of this product from that supplier | *"Measured over N completed purchase orders for this product"* |
| `measured_across_this_supplier` | fewer, and the supplier's wider history has more | *"…for this supplier's orders, this product among them"* |
| `configured` | nothing measured and the owner entered a figure | *"This lead time was entered, not measured."* |
| refused | neither | the reason, naming what would answer it |

The supplier-wide fallback is a real answer rather than a worse one — a wholesaler who takes nine
days takes nine days — and it is labelled so a reader is not told a figure is about this product
when it is not. A measured wait always beats an entered one: the owner's figure is a stand-in for
evidence, not an override of it.

### Variability, and the warning §34 asks for

Mean, median, shortest and longest from the first observation. **A spread only from the third.**
A standard deviation from two observations is one subtraction wearing a statistic's name, and a
safety stock built on it would carry the confidence of one built on twenty; below three the answer
says so in both languages, and `hasSpread()` is false, so nothing downstream can quietly use a
spread that was never measured.

The deviation is the **population** form. These are not a sample of some larger population of
orders: they are every order the mirror holds, and the spread wanted is the spread of what
happened. Bessel's correction would widen it on the assumption that more orders exist to be
drawn, which is a claim about the business rather than about the data. It is computed with
`BigDecimal::sqrt()` rather than PHP's, so no float is involved — the float form worked and would
have needed an entry on `FinancialEngineTest`'s list of floats that are not money, and the rule is
better served by one fewer exception than by a well-worded one.

Where the longest wait is at least double the shortest, the answer says so with both figures,
because a mean of nine across three, three and twenty days is arithmetically correct and would
send a reader away believing the supplier is reliable.

### Two things left out

- **A receipt dated before its order** is excluded and counted, not clamped to nought. A negative
  wait is evidence that one of the two dates is not what this engine reads it as, and clamping
  would fold it into the average as a very fast supplier — the direction that lowers a reorder
  point.
- **Outgoing shipments**, even on a purchase order. Returning goods to a supplier creates an
  outgoing picking against the same order, usually dated long after the receipt: read as a receipt
  it would make the wait as long as the time the warehouse took to notice the problem.

The join carries the connection as well as the company, because `odoo_id` is unique per connection
and not across them: two Odoo accounts can each hold a purchase order 4001, and joining on the
number alone would pair one account's order with another's receipt and measure a wait that never
happened.

---

## 4. Verification

| Claim | Where |
|---|---|
| Reserved stock is counted once: 85, not 45 | `tests/Feature/Intelligence/InventoryPositionTest.php` |
| The definition travels with the figure in both languages | Same file |
| A part-delivered order owes only what is left | Same file |
| An over-delivered line, and an over-received one, lend nothing | Same file |
| A received purchase line stops being incoming and has no date | Same file |
| Only a confirmed order is a promise or an arrival | Same file |
| The nearest date still owing anything, not the nearest date | Same file |
| Excess reservation is reported and not netted | Same file |
| Units that do not convert refuse; boxes convert to pieces | Same file |
| Another company's stock, promises and arrivals stay out | Same file |
| Stock outside an internal location is not on the shelf | Same file |
| A line whose unit Odoo never set keeps its quantity | Same file |
| The wait is measured to the day the last receipt completed | `tests/Feature/Intelligence/LeadTimeTest.php` |
| One order, and two, give a figure and no spread; the third gives one | Same file |
| Three orders give mean 8, median 9, population deviation 2.16 | Same file |
| A wait that doubles says the average is a poor single answer | Same file |
| The supplier's other orders answer for a product bought once, and say so | Same file |
| The product's own orders are preferred once there are enough | Same file |
| The supplier is the one last bought from | Same file |
| An order still waiting, and a product never bought, are refused | Same file |
| An entered lead time is used only where nothing was measured | Same file |
| A receipt dated before its order is left out and counted | Same file |
| Goods returned to the supplier are not the wait for them to arrive | Same file |
| Another company's purchase history, and another connection's order of the same number | Same file |

Eleven mutations were applied and all eleven caught: the position built on Odoo's available
quantity; `greatest()` dropped from each of the two readings; unconfirmed sales orders and
unconfirmed purchases counted; all three company clauses removed; the internal-location filter
widened; the null factor left to multiply lines away; mixed unit categories allowed; the excess
reservation netted off; and the next-incoming date taken from every line rather than from the
lines still owing something. One survived the first pass — over-receipt — and the test for it
was added.

Twelve more were applied to the lead time and all twelve were caught: the first receipt read
instead of the last; negative waits clamped rather than dropped; the supplier taken as the first
bought from; one order treated as enough for the product; the connection dropped from the receipt
join; the company dropped from the wait; an unfinished receipt counted; a spread published from
two observations; the sample deviation used in place of the population one; an entered lead time
preferred over a measured one; outgoing shipments counted; and the doubling warning removed. Two
survived the first pass — the two-observation boundary and the outgoing shipment — and both were
fixtures that had no such row in them.

---

## 5. What is not built

- **Everything downstream of the lead time** — reorder point, projected depletion, recommended
  quantity, risk, the explanation §34 asks to be shown with each figure. The two inputs are now
  here: the position of §2 and the lead time of §3, with the forecast's own measured error
  available as the demand uncertainty a safety stock needs.
- **The local configuration** §34 lists: service level, safety stock method, coverage bounds,
  review frequency, minimum order quantity, order multiples, supplier constraints, purchase
  budget. `inventory_thresholds` holds a V2 low-stock quantity per company, product, brand or
  warehouse, and is the shape this should extend rather than a second table beside it.
- **Supplier-grouped reports, approval, rejection, notes and export.** The status has to be local
  and explicit: §34 forbids marking a recommendation as ordered without evidence, which means a
  recommendation's state is this platform's own and is never inferred from a purchase order
  appearing in Odoo.
