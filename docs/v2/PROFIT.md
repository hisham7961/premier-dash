# Profit, and why there are two of it

**Authoritative for what gross profit and gross margin mean in this product.** `docs/KPI_DEFINITIONS.md`
describes the dashboard's cards; `docs/v2/METRIC_REGISTRY.md` is generated from the registry and
describes the BI engine's metrics. Where either appears to disagree with this file about profit,
this file is the one that was checked.

Written 2026-12-15, from the code at `f1e6644`, with `tests/Feature/Analytics/ProfitBasisTest.php`
behind every numeric claim in it.

---

## 1. The short version

There are two figures. They are not two implementations of one number, and they were never
meant to be merged.

| | **Gross profit (books)** | **Gross profit (orders)** |
|---|---|---|
| Arabic | إجمالي الربح (حسب الدفاتر) | إجمالي الربح (حسب أوامر البيع) |
| Code | `FinanceMetrics::grossProfit()` | `MetricRegistry`'s `gross_profit` |
| Reads | posted journal entries | confirmed sales order lines |
| Revenue | credits to income-classified accounts | `price_subtotal`, net of line discount |
| Cost | debits to `expense_direct_cost` | `purchase_price × product_uom_qty` |
| Quantity | what actually moved and was billed | what was **ordered** on a confirmed order |
| Attributed to | the accounting date | the order date |
| Currency read | the company's own (`company_currency_code`) | the document's (`currency_code`) |
| Groupable by | nothing below the company | product, brand, category, customer, salesperson, warehouse |
| Shown on | Dashboard, Finance, Targets | Sales, Products, Statistics Centre, Explorer, Reports, exports, AI |
| An accountant can reconcile it | **yes** | no |

The first is what the books say. The second is what was **ordered**, and it is the only one that
can answer "which brand earns least" — a question the ledger cannot be asked here at all.

Both labels said `Gross profit` until 2026-12-15. The second then said *(items sold)* for a few
hours, which was still wrong: it is measured on `product_uom_qty`, the quantity ordered.
`qty_delivered` and `qty_invoiced` are separate columns, carried by the sync and published as
separate metrics, and neither enters this one.

---

## 2. Why not merge them

§8 and §59 forbid "duplicate financial calculation engines", and five reviewers read that as an
instruction to merge these two. Doing so would delete a required capability. The reasons, each
checked:

**The BI engine cannot read the ledger.** `FactSource` declares seven sources — sales lines,
sales orders, invoice lines, invoices, payments, tax lines, inventory — and none of them is
`accounting_entry_lines`. There is no grouped query that can reach a journal entry.

*(An earlier draft of this argument said the ledger has no product column. That was wrong, and
it is worth recording as wrong: `accounting_entry_lines` carries both `product_odoo_id` and
`partner_odoo_id`. It carries no brand or category, and in the fixtures the product is null on
every line including the cost-of-goods ones — which says nothing either way about a real Odoo
instance. The argument rests on the fact source, not on the column.)*

**The ledger cannot be grouped the way the product screens need.** Brand and category exist on
the product mirror, not on a journal line, and §9's rankings are by brand and category as well
as by product.

**No numeric reconciliation is possible from the data this application holds.** A cost-of-goods
journal entry does not keep a link back to the order it came from. Even the period boundaries
cannot be aligned: the books put the trade on the posting date and the sales engine on the order
date, and those are routinely different months. Anyone who wants the two to agree to the fils
needs Odoo itself, not this mirror.

So the honest answer to "can they be reconciled" is **no**, and §55 says to write that down
rather than invent one.

---

## 3. When they agree, and every reason they differ

`ProfitBasisTest` is one trade — 100 units sold at 120.000, costing 45.000 each — entered the way
Odoo enters it: as an order with a costed line, and as a journal with income credited and cost of
goods debited. Both engines say **7,500.000**. Every other test in that file adds one ordinary
business event and shows which figure moves.

| Event | The books | The orders |
|---|---|---|
| Nothing unusual | 7,500.000 | 7,500.000 |
| **An order confirmed and not yet shipped** | unchanged — nothing has been posted | **rises by the whole order's margin** |
| A line with no recorded cost (a service, or a product Odoo has no cost for) | unchanged | unchanged — the line is excluded and **counted**, and the count is published |
| The cost entry posted a month after the shipment | overstated by that cost | unchanged |
| The period's only cost entry slips out of it | **refuses** — `no_cost_basis` | unchanged |
| Damaged stock written off to cost of goods | falls by the write-off | unchanged — nothing was sold |
| No cost anywhere | **refuses** | **refuses** |

The first of those is the ordinary case and the largest of the gaps. A business that confirms
orders in one month and ships them in the next will see the two figures differ by roughly a
month's trading, permanently, with neither engine wrong. That is what the labels are for.

Two properties hold on both sides and are the reason neither can stand in for the other's missing
data: **neither ever treats an absent cost as zero**, because a costless profit reads as a 100%
margin; and the sales engine **says how many lines it left out**, so a figure drawn from part of
the period says so.

The five metric ids both engines declare — `order_count`, `average_order_value`, `cost_of_sales`,
`gross_profit`, `collections` — all agree on that clean trade. That is the finding that settles
what §59 is about here: the arithmetic is not in conflict. What separates the two figures is which
events each can see.

---

## 4. How a reader tells them apart

Until 2026-12-15 they did not. Both engines published `Gross profit` and `إجمالي الربح` — byte
for byte the same label, in both languages — while the dashboard showed one and the Sales screen
showed the other.

Each label now names its basis, everywhere it is rendered: the two registries
(`KpiDefinitions`, `MetricRegistry`), both web locale files, and the Flutter strings. The BI
engine's surfaces take `label`/`label_ar` from the server, so the Statistics Centre, the Explorer,
the Reports Centre, the exports and the AI tools all follow the registry; the dashboard's own
cards are client-side strings and were changed in each client.

`ProfitBasisTest::the_two_figures_do_not_publish_under_one_label` fails if either label loses its
basis, in either language.

---

## 5. The three-tier cost basis that was documented and never built

`docs/KPI_DEFINITIONS.md` promised, for two cycles, that the cost behind gross profit would be
resolved through three tiers — posted COGS, then stock valuation layers, then the product's
current standard cost — with "the method actually used returned with the value", flagged
`verified` or `estimated`, the third rendering with an **Estimated** badge and a tooltip.

Only the first tier was ever built, and the promise has been deleted rather than implemented.
Why, tier by tier:

* **Tier 1, posted COGS — built.** It is what `FinanceMetrics::costOfSales()` reads, and it is a
  recorded fact rather than an estimate.
* **Tier 2, stock valuation layers — not built.** `stock.valuation.layer` is named in
  `config/odoo.php`'s optional-model list, which the capability probe reads, but nothing maps it,
  nothing syncs it and no table holds it. Building it is a sync change, not a calculation change,
  and nobody has needed it.
* **Tier 3, current standard cost — deliberately not built.** `product_company_costs` holds one
  row per product per company and the sync `upsert`s `standard_price` over it on every run
  (`SyncRunner.php:462`). There is no history in it at all. Presenting today's cost as the cost of
  goods that left the warehouse months ago is the one substitution §16 names outright: *"Never
  present current cost as verified historical cost."* `FinanceMetrics.php:137` says so in the code
  and refuses.

A document that promises a badge which will never render is the same defect as two figures sharing
a label. Deleting a promise you have decided not to keep is a legitimate answer; leaving it is not.

---

## 6. What is still not established

**Whether the sales line's cost is historical.** The BI engine's cost is Odoo's
`sale.order.line.purchase_price`, from the `sale_margin` module, copied verbatim by the sync. The
description used to call it "the cost Odoo recorded on the line at the time of sale". Nothing in
this repository establishes that: Odoo writes the field when the line is created, but it is
editable and Odoo recomputes it when the line changes, and a mirrored row cannot tell a line that
was never touched from one that was. In the demo generator the field is literally the product's
*current* standard price scaled by the exchange rate.

The description has been softened to what can be supported — the cost carried on the line — and
says that how historical it is depends on the Odoo instance. **Confirming it is an owner action**:
open a sales order from several months ago in Odoo, compare its line cost against what that
product cost at the time, and tell us. Until then no screen in this product claims the figure is a
verified historical cost, and the margin it feeds is badged with its line coverage.

**Whether `product_odoo_id` is populated on real cost-of-goods entries.** If it is, a future
fact source over the ledger becomes possible and some of §2's argument weakens. The fixtures
leave it null; a real instance may not.

---

## 7. The same defect, found twice more

Looking for the profit label turned up two other figures living the same way. Both are fixed
here, because a convention that holds for profit and not for revenue teaches nothing.

### Revenue

The BI engine's `revenue` — the most-used metric in the product, behind every chart, ranking,
export column and AI answer that mentions money — is `SUM(price_subtotal)` over **confirmed
order lines**. It was labelled `Revenue` / الإيراد, while `invoiced_total`, which reads posted
invoices, was labelled `Invoiced total`. The order figure wore the accounting word and the
accounting figure did not.

`docs/KPI_DEFINITIONS.md` has said since the first cycle that confirmed order value is *"an
operational measure, not revenue"* and that the two must never be added. The registry's own
**description** said the same — "the value of confirmed order lines" — and the label contradicted
it. That is worth noticing on its own: the description was right for two cycles and nobody read
it, because a reader of a column header never sees a description.

Six labels now name the basis: `revenue`, `revenue_incl_tax`, `sales_tax`, `gross_sales`,
`revenue_with_cost` and `revenue_per_customer`. On the Customers page, where an order figure sat
directly beside an invoiced one, the clients' own labels changed too — "Ordered value",
"Ordered this period", "Ordered, all time" — and the RFM monetary dimension with them, which
reads the same orders.

### Cash collected

Two engines, two sources, and labels that differed by wording rather than by basis. The ledger
engine sums debits to bank and cash accounts, from outside the group, on the accounting date.
The BI engine sums the payments register. They part company whenever a payment is recorded but
not yet posted to a bank, or cash arrives by a journal entry with no payment record. The ledger
side now says *(books)*, matching the profit convention, on the card and in both clients.

### And one that is genuinely a duplicate

`average_order_value` is computed by both engines from the same confirmed orders on the same
dates — the ledger engine over order headers, the BI engine over their lines. There is no
divergence of basis to name, which makes it the one place where §8's charge of a *duplicated*
calculation is arguably right rather than a misreading. The answer to a duplicate is not a
longer label but a test that the two agree, and
`ProfitBasisTest::on_one_clean_trade_every_shared_id_gives_the_same_answer` is it.

`order_count` is declared by both engines too, and the same label over it is honest: one counts
orders in state sale or done, the other counts distinct order ids on their lines, and those are
the same orders.

`tests/Unit/Intelligence/MetricBasisLabelTest.php` holds all of this as a property, not a list,
so a metric added next year is held to it: every money or per-cent figure read from order lines
must name its basis, in English **and** in Arabic, and no money figure may be published by both
engines under one label unless its agreement is pinned by a test.

---

## 8. What this does not fix

Net profit, operating expenses and the rest of the income statement are the books' alone — there
is no second engine for them and no label to disambiguate. The tax switch does not reach either
gross profit: both are net of tax, by different mechanisms (the books read income-classified
accounts, so output tax never enters; the sales engine reads `price_subtotal`). Applying the
switch to a statutory profit figure is what §11 forbids, so that is intended, but it is not
currently stated on either card.
