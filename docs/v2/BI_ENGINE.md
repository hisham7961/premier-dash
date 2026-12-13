# Business Intelligence Engine

One engine answers every analytical question in Premier. The dashboard, the Statistics
Center, the Reports Center, the Data Explorer, exports and the AI tools all ask it the
same way and get the same numbers back. There is no second place where revenue is
defined.

Code lives in `backend/app/Domain/Intelligence/`. The metric and dimension reference is
generated from that code into [METRIC_REGISTRY.md](METRIC_REGISTRY.md) — edit the
registry, not the markdown; CI fails if they disagree.

## The pieces

| File | What it holds |
| --- | --- |
| `MetricRegistry` | Every metric Premier can compute, with its definition. |
| `MetricDefinition` | One metric: identity, labels, source, maths, behaviour, permission. |
| `DimensionRegistry` | Every way a metric can be cut, per record set. |
| `DimensionDefinition` | One dimension, including the SQL it needs per record set. |
| `FactSource` | The six record sets and the rules that decide which rows count. |
| `Aggregation` | Additive, semi-additive, non-additive, ratio. |
| `Grain` | Hour to year, with a suggestion for a given period. |
| `AnalyticsQuery` | A validated question. Rejects anything it cannot answer honestly. |
| `QueryEngine` | Runs the question. Converts, folds, ranks, pages. |
| `ComparisonEngine` | Runs it twice and lines the two periods up. |
| `Delta` | The arithmetic of a change, including when a change cannot be stated. |
| `HistoricalCoverage` | How far back each record set actually reaches, and how fresh it is. |
| `ResultRow`, `QueryResult` | What comes back. |

## Record sets

A metric reads from exactly one record set, and the record set decides which rows are
business reality rather than drafts:

| Record set | Rows that count | Date basis |
| --- | --- | --- |
| `sales_lines` | Confirmed and completed order lines, excluding section and note rows | Order date |
| `sales_orders` | Confirmed and completed orders | Order date |
| `invoice_lines` | Posted customer invoice and credit-note lines | Invoice date |
| `invoices` | Posted customer invoices and credit notes | Invoice date |
| `payments` | Settled incoming customer payments, excluding internal transfers | Payment date |
| `inventory` | Internal stock locations | Snapshot date |

The filters are written once, in `FactSource::query()`, so a question asked through the
Reports Center cannot quietly count draft orders that the dashboard excludes.

## Aggregation behaviour

Every metric declares how it may be combined, and the engine obeys it:

* **Additive** — safe to sum across any dimension and any period. Revenue, tax, quantity.
* **Semi-additive** — a balance. Summing it across dates would count the same stock or
  the same outstanding invoice many times, so a time grain is refused outright.
* **Non-additive** — a distinct count. Group totals do not add up to the real total, so
  the total is recounted over the whole filtered set rather than summed from the rows.
* **Ratio** — a margin, a rate, an average. Never averaged from the rows; always
  recomputed from its own numerator and denominator at whatever level it is shown.

`QueryEngine::complete()` recomputes every ratio after folding, and refuses one with a
zero denominator instead of printing a zero.

## Money

Money is grouped by currency, by date and by owning company before it is converted,
because Odoo records exchange rates against each company's own functional currency.
`MoneyAggregator::fold()` converts each group at the rate in force on its own date and
adds the results with `BigDecimal`. A missing rate makes the figure **unavailable** with
the reason stated — never a total that silently omits part of the business.

## Cost and profit

Gross profit uses the cost Odoo recorded on the line at the time of sale. Lines carrying
no cost are excluded rather than treated as costless, and the metric comes back marked
`estimated` naming how many lines of how many carry a cost. Margin divides by
`revenue_with_cost`, the revenue of those same lines, so the percentage describes the
lines it was actually computed from.

## Tax presentation

A metric declares whether the global tax switch applies to it. The switch resolves a
metric to its net, gross or tax-only sibling (`MetricRegistry::underTax()`), so the
column that comes back is a real recorded figure with its own label, never the same
number relabelled. Statutory metrics that the switch has no business touching simply
declare that they do not respond to it. Tax amounts come from what Odoo recorded; no
rate is assumed anywhere in this engine.

## Honest answers

Every value is a `Metric` envelope with a state: `ok`, `estimated` or `unavailable`.
Unavailable carries a machine-readable reason and a bilingual explanation —
`missing_exchange_rate`, `no_cost_basis`, `insufficient_history`,
`dimension_not_available`, `result_too_large`, `no_company_in_scope`, `not_permitted`
and the rest. Nothing the engine cannot compute is reported as zero.

The same honesty applies to dimensions. A dimension the imported data cannot support is
published in the catalogue marked unavailable with the reason, and a query asking for it
is refused with the record sets that do support it named.

## Validation

`AnalyticsQuery::fromArray()` is the only way into the engine. It checks that every
metric exists, is permitted and keeps its permission consistent across a tax family;
that every dimension exists, is available and is supported by every requested metric's
record set; that the grain is possible for the record set and not asked of a balance;
that filters name known dimensions; that the result will not exceed its limits. There is
no path from a request, a saved report or an AI tool to arbitrary SQL — a question is a
set of registry identifiers, and the SQL is assembled from the registry.

Limits: 12 metrics, 3 dimensions, 1,500 time buckets, 20,000 groups, 500 rows a page,
200 values a filter.

## Sorting and paging

Ranking happens across the whole filtered set, not the page: `groupCount()` establishes
the real size, rows are ordered with unavailable values last and ties broken
deterministically by label then key, and only then is the page cut. Paging a ranking
cannot repeat or skip a row, and the tests prove it.

## Comparison

`ComparisonEngine` runs the same question over two periods and aligns rows by identity,
keeping groups that exist in only one of them and saying which (`present_in`). It reports
the absolute and percentage change, the direction, and each group's share of the total
movement. A partial period compares against a comparable elapsed window — `this_quarter`
compares against the same number of days of the previous quarter, not the whole of it —
and `meta.comparable_length` says whether the two windows are the same length. A change
from zero is reported as new activity rather than an infinite percentage, and a change
from a negative baseline withholds the percentage instead of printing a misleading one.

## Asking

```
GET  /api/v1/analytics/metrics      the catalogue the reader is permitted to see
GET  /api/v1/analytics/dimensions   dimensions, grains, tax presentations, periods
GET  /api/v1/analytics/query        run a question
POST /api/v1/analytics/query        run a longer question
GET  /api/v1/analytics/coverage     how far back the data reaches, and how fresh
```

Every response carries `meta`: the companies in scope, the period, the reporting
currency and its decimals, the tax presentation, the grain, the dimensions, a bilingual
description of each record set, and the full definition of every metric returned. A
figure never travels without the conditions it was computed under.

## Tests

* `tests/Feature/Intelligence/QueryEngineTest.php` — a hand-calculated month of trade,
  with the arithmetic written out in the class docblock, covering aggregation behaviour,
  cost coverage, distinct counts, ranking, paging, the tax switch and refusals.
* `tests/Feature/Intelligence/MultiCurrencyQueryTest.php` — conversion before addition,
  each company's own base currency, and what happens when a rate is missing.
* `tests/Feature/Intelligence/AnalyticsApiTest.php` — the HTTP contract, including that
  every metric declares all its contract fields and an Arabic label.
