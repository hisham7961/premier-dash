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

## 5. What is not built, and what each needs

- **Inventory turnover** — cost of sales ÷ average inventory value. Both figures exist; the
  arithmetic spans a period source and a snapshot source, which the engine deliberately does not
  mix in one query, so this needs a derived metric that reads the two results rather than a new
  SQL expression. Next.
- **Stock coverage** — days of stock, which is stock on hand ÷ average daily sales quantity. Same
  shape as turnover, and the same unit-of-measure honesty applies: it is a figure per product or
  per compatible unit, never a single number over a mixed catalogue.
- **Expiration analysis** — `inventory_lots` carries `expiration_date`, `removal_date` and
  `product_qty`, so this is a source and a set of ageing bands, not a data gap.
- **On-time receipts** — **built**, in a `receipts` fact source over `shipments`, together with
  on-time deliveries for §19. A purchase order could not answer it: `purchase_orders.date_planned`
  is what was promised and the order carries no date for what arrived. The pair of dates is on the
  receipt itself. See [TRANSFER_PERFORMANCE.md](TRANSFER_PERFORMANCE.md).
- **ABC analysis, demand forecasting, smart reorder** — M5 by §51, not §16's to deliver here.

## 6. Which profiles see it

The `purchasing` metric group is enabled for **trading, retail, wholesale, e-commerce** and
**projects** — every activity that buys something to sell or to build with. `services`, `saas` and
`software` do not get it: §18 asks those for operating expenses and project costs out of the
accounting records, which is a different question from purchase-order spend, and
`BusinessProfile::metricIds()` narrows rather than hides — a figure left off a profile is still
answerable by id.
