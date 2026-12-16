# Trading analytics: the buying side

**V3 §16.** Status: purchasing costs and supplier spend are built and tested. Four items of §16's
list remain, named in §5 below with what each needs.

## 1. What §16 asks for, and what was already there

§16 is the one section of M3 that says *enhance*, not *create*: Premier was built for a trading
company, and most of its list has answered since V2.1. The audit, metric by metric:

| §16 asks for | Before this work |
| --- | --- |
| sales revenue | `revenue`, `gross_sales`, `revenue_incl_tax` |
| quantities | `qty_ordered`, `invoiced_qty` |
| delivered quantities | `qty_delivered`, `qty_undelivered`, `delivery_rate` |
| returns | `returned_qty`, `returned_value`, `return_rate` |
| gross profit | `gross_profit`, `cost_of_sales`, `revenue_with_cost`, `margin_percent` |
| product profitability | the profit metrics cut by the `product` dimension |
| brand performance | the `brand` dimension, over `product_brands` |
| customer performance | `customer_count`, `revenue_per_customer`, the `customer` dimension |
| warehouse stock | `stock_quantity` cut by `warehouse` |
| inventory value | `inventory_value` |
| **inventory turnover** | — |
| **stock coverage** | — |
| **expiration analysis** | — |
| **supplier performance** | — |
| **purchasing costs** | — |
| Demand Forecasting, ABC Analysis, Smart Reorder | M5, by §51 |

The last five were not oversights of analysis; they were a gap in the engine. `purchase_orders` and
`purchase_order_items` have synced since V2 and the Suppliers screen reads them directly — but
`FactSource` had no purchase source, so **no metric could be written over them at all**. A business
whose whole model is buy-and-sell could ask every question about selling and none about acquiring.

## 2. Two fact sources, kept apart from the selling side

- **`purchase_lines`** — `purchase_order_items` joined to its order. Confirmed orders only
  (`purchase`, `done`), neither side removed, measured on the order date.
- **`purchase_orders`** — the orders themselves, for the figures that count documents and suppliers.

A request for quotation is not a purchasing cost: nobody has agreed to spend anything, and counting
one would put money against a period in which no commitment was made.
`an_unconfirmed_request_for_quotation_is_not_a_purchasing_cost` pins it, and confirming the
quotation in that test moves exactly its own value.

The separation from the sales sources is the point of `FactSource` and is enforced:
`no_metric_mixes_a_purchase_source_with_a_sales_source` walks every ratio and difference in the
registry and fails if one spans the two. Cost of sales is what left the shelf; purchasing cost is
what was ordered onto it. They are different questions over different periods, and netting them
would answer neither.

## 3. The twelve figures

| Metric | Source | Permission |
| --- | --- | --- |
| `purchase_cost` | purchase lines, net of tax | `purchases.view` |
| `purchase_cost_incl_tax` | purchase lines, with Odoo's recorded tax | `purchases.view` |
| `purchase_line_count` | purchase lines | `purchases.view` |
| `purchase_qty_ordered` | purchase lines, in each line's own unit | `purchases.view` |
| `purchase_qty_received` | purchase lines | `purchases.view` |
| `purchase_qty_outstanding` | ordered − received, subtracted at every level | `purchases.view` |
| `purchase_receipt_rate` | received ÷ ordered, recomputed not averaged | `purchases.view` |
| `average_purchase_price` | cost ÷ quantity | **`purchases.view_supplier_pricing`** |
| `purchase_order_count` | orders | `purchases.view` |
| `purchase_total` | orders, net of tax | `purchases.view` |
| `supplier_count` | orders, distinct commercial partners | `purchases.view` |
| `average_purchase_order_value` | value ÷ count | `purchases.view` |

Three properties worth stating:

- **The unit price agreed with a supplier has its own permission.**
  `purchases.view_supplier_pricing` has been in the permission catalogue since V2.1 and nothing in
  the analytics engine had ever used it. `average_purchase_price` is the figure it exists for: a
  salesperson with `purchases.view` sees what was spent and not what each unit was agreed at.
- **The receipt rate is recomputed, never averaged.** 25 received of 36 ordered is 69.44%. The mean
  of the three lines' own rates — 100%, 50%, 0% — is 50%, which is what a per-line average would
  print and is not the answer to the question asked.
- **`purchase_total` and `purchase_cost` reconcile.** One reads the order header, the other adds
  its lines, through two sources and two queries. A test asserts they agree.

## 4. The supplier dimension, and a mislabel it uncovered

`supplier` is keyed on Odoo's **commercial partner**, exactly as `customer` is. A supplier billed
through its own warehouse branch is one supplier; keyed on the contact it would appear twice,
splitting its spend and ranking below smaller suppliers on both halves.

Keying was not enough. A dimension keyed on the parent and *labelled* from the row takes whichever
contact the grouping happened to see first, so the first run of this work produced a correctly
merged row called **"Gulf Medical Warehouse"** holding the parent's entire spend. The label now
comes from the parent's own partner row, through a second join.

**The same defect was already shipped**, one dimension over: `customer` on the `payments` source
keys on the commercial parent and labelled from the contact. `CollectionsDefinitionTest` had
asserted the grouping — one row, 100.000 — and never the name, so a company paying through its
Salmiya branch had its whole collections filed under the branch. Both arms are fixed, and that test
now pins the name as well as the figure.

## 5. Expiry, read off the stock that is on hand

`ExpiringStockDetector` has raised one alert per lot since V2, judged against whatever
`expiry_warning_days` the owner set for that product, brand or company. What the product could not
do was *total* it: how much stock sits in each expiry band, by product or brand or warehouse, as a
figure to look at rather than a stream of alerts.

That is a **dimension**, `expiry_window`, and not a fact source. The stock is already per lot:
`inventory_balances.inventory_lot_id` carries it, so the quantity actually held in internal
locations is a quant figure and the expiry date is one join away. Read the other way round —
summing `inventory_lots.product_qty` — the answer would be the quantity the lot was *received* in,
which is neither what is left nor narrowed to the owner's own locations.

Being a dimension is the point: every inventory figure becomes expiry-aware at once. The value of
stock about to expire is `inventory_value` grouped by the bands, carrying the valuation honesty
that figure already has — a band whose quants Odoo never valued reports no figure rather than
nought, and there is no second valuation metric repeating the rule.

| Band | Condition |
|---|---|
| `expired` | expiry date before today |
| `within_30` / `within_90` / `within_180` | expiry date within that many days |
| `later` | more than 180 days away |
| `no_expiry` | the lot exists and carries no expiry date |
| `not_tracked` | the product is not tracked by lot at all |

Three decisions in that table:

- **The bands are a presentation, stated openly and labelled in both languages**, not a threshold
  hidden inside a figure. The owner's `expiry_warning_days` rules decide what they are *alerted*
  about, which is a different question and stays with the detector. A report that silently used
  those rules would change shape per product and could not be totalled.
- **No date is not a date in the past.** Stock whose lot carries no expiry date is never counted as
  expired. Making it so fails seven tests.
- **`no_expiry` and `not_tracked` are kept apart.** A lot with a blank date and a product Odoo does
  not track by lot are different answers to "when does this go off", and filing both under one
  label would say the platform knows less than it does.

Today's date comes from the database, through `BusinessTime::todaySql()`, which puts the business
timezone in the expression and leaves `now()` in it. Built from PHP instead, the expression would
be frozen in the registry's static cache at whatever day the worker process last restarted.
It is deliberately not `localDate('now()')`: that form is written for the mirror's naive
`timestamp` columns and moves an already-zoned instant three hours the wrong way — at 22:44 UTC the
two forms answer different days.

One metric joins it, `expired_quantity`: stock still on hand whose lot expired before today. It is
the one expiry figure that needs no policy to state — how much is *about to* expire depends on how
far ahead you choose to look, how much *has* expired does not. Its unit-of-measure companions are
filtered with the figure, so a warehouse holding one expired box among five hundred loose rolls
names boxes and not rolls. `higherIsBetter` is false: stock going bad is not an achievement.

`removal_date` is in the mirror and the bands do not read it. Odoo's removal date is a separate
policy — when an item should leave the shelf under FEFO, which is often earlier than expiry and
frequently blank. Answering against it is a second question, not a correction to this one.

## 6. Turnover and coverage, against the stock there is

§16's last two named figures. Both span a period and a snapshot — what went out over the month
against what is on the shelf now — and neither needed new SQL: the engine already merges rows from
several sources by their dimension keys before it recomputes the derived figures, so a ratio whose
numerator is on `sales_lines` and whose denominator is on `inventory` works as written.

| Figure | Arithmetic |
|---|---|
| `inventory_turnover` | `cost_of_sales` ÷ `inventory_value` |
| `stock_cover_days` | `inventory_value` × days in the period ÷ `cost_of_sales` |

**The denominator is closing stock, not average stock, and the label says so.** The accounting
ratio divides by average inventory over the period. This mirror holds one current snapshot of
stock and no history of it — `inventory_balances` is overwritten by each sync and nothing records
what the shelf held last month — so average inventory is not a figure the platform has. Calling the
result "inventory turnover" without qualification would be stating the accounting ratio and
computing something else. It is labelled *Stock turns (against closing stock)*, and its description
says which periods it flatters: one that ended run down reads high, one that ended overstocked
reads low.

**Coverage needs the period's own length**, and is the only figure in the registry that does. A
balance divided by a period's consumption is a fraction of a period; multiplying by the period's
days makes it a number of days. That is `MetricDefinition::SCALE_DAYS`, a named ratio scale the
engine resolves from `MetricContext::$range` — written as a scale rather than as SQL because both
components are already computed and converted, and a second expression reading the range would be a
second definition of it. An architecture assertion keeps it to figures that actually measure a
period, and there is exactly one.

**Coverage is measured in money, deliberately.** The quantity form — stock on hand ÷ units sold per
day — mixes a quantity from the quant with a quantity from the order line, and those are in
whatever units Odoo wrote on each. The engine's unit-of-measure honesty guards sums, not ratios, so
a quantity ratio across two sources would silently divide boxes by dozens. Both money components
are already converted to the reporting currency, so the ratio is sound.

**Both inherit their components' honesty, which is the reason to build them this way.** Stock whose
value Odoo never exposed makes `inventory_value` unavailable, and the ratio reports the same reason
rather than dividing by zero. A period whose lines carry some costs and not others makes
`cost_of_sales` an estimate, and the ratio is badged an estimate too. A period in which nothing was
sold answers `no_cost_basis` and the derived figures say so — "the stock turned over 0.00 times"
would be a claim about trading that did not happen.

**A wrinkle, observed and left alone.** `cost_of_sales` answers an empty period with
`no_cost_basis`, but a *product* in that period that happens to have no sales row at all is filled
with nought by the engine's own missing-metric rule, before any state resolver runs. So a grouped
report can show rows of 0.000 under a total reading "no cost basis". That asymmetry predates these
figures and belongs to `cost_of_sales`, `gross_profit` and `margin_percent` alike; fixing it means
deciding whether an absent group and an uncosted group are the same answer, which would change
shipped margin behaviour across the product and is not §16's to settle here.

**Permissions.** These are the first figures built from two different permissions — stock valuation
for the denominator, profit for the numerator. `MetricRegistry::permitted()` now applies the rule
`readableBy()` always has, checking a derived figure's components as well as itself, because its
own contract is that the interface never offers a switch that answers 403. A reader holding
valuation but not profit is not offered turnover, and asking for it anyway is refused by naming
`cost_of_sales`.

## 7. What is not built, and what each needs

- **Inventory turnover and stock coverage** — **built**; see §6 above. Against closing stock
  rather than average stock, because the mirror holds no stock history.
- **Average inventory over a period** — would need the platform to record what the shelf held, as
  a periodic snapshot written by the sync rather than read from Odoo, which holds no history of it
  either. That is a data-retention decision for the owner, not a reporting gap.
- **Stock movement analysis** — `inventory_movements` mirrors `stock.move` in full (dates, states,
  source and destination location usage, returns, units) and no analytics reads it. It is the
  natural source for goods in and goods out as flows, which would also give turnover a physical
  basis beside the valuation one.
- **Expiration analysis** — **built**, as the `expiry_window` dimension and the
  `expired_quantity` figure; see §5 above.
- **On-time receipts** — **built**, in a `receipts` fact source over `shipments`, together with
  on-time deliveries for §19. A purchase order could not answer it: `purchase_orders.date_planned`
  is what was promised and the order carries no date for what arrived. The pair of dates is on the
  receipt itself. See [TRANSFER_PERFORMANCE.md](TRANSFER_PERFORMANCE.md).
- **ABC analysis, demand forecasting, smart reorder** — M5 by §51, not §16's to deliver here.

## 8. Which profiles see it

The `purchasing` metric group is enabled for **trading, retail, wholesale, e-commerce** and
**projects** — every activity that buys something to sell or to build with. `services`, `saas` and
`software` do not get it: §18 asks those for operating expenses and project costs out of the
accounting records, which is a different question from purchase-order spend, and
`BusinessProfile::metricIds()` narrows rather than hides — a figure left off a profile is still
answerable by id.
