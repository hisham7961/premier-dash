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
| `Delta` | The arithmetic of a change: its unit, its direction, whether it is welcome, and when it cannot be stated at all. |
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
| `payments` | Settled incoming customer payments, excluding internal transfers — the same five conditions as `Payment::scopeCollections`, including `partner_type = 'customer'` | Payment date |
| `inventory` | Locations of internal usage, parents included — the same condition as `InventoryBalance::scopePhysical` | Snapshot date |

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

## Units of measure

A quantity is only a quantity once you know what it counts. Odoo records the unit on the
document **line**, not only on the product — `sale.order.line.product_uom_id`, renamed from
`product_uom` in 18.0 — so the same product can be sold in Units on one line and in Dozens on
the next, and a catalogue selling powders by the kilogram alongside dressings by the piece has
no combined piece count at all.

V2 mirrored one unit per *product*, as the label `products.uom_name`, and the quantity metrics
decided whether they were adding comparable things by counting distinct values of that label.
That is not the same question. Both lines of a product carry its single label, the distinct
count comes back as one, and twelve pieces plus one dozen is reported as thirteen of something.

V2.1 mirrors `uom.uom` into `units_of_measure` — the category, both halves of Odoo's ratio
(`factor` and `factor_inv`), the unit type, and a `reference_name` derived once per sync by
`PostSyncPasses::nameUnitReferences()` — and carries `uom_id` on `sales_order_items`,
`invoice_items`, `inventory_movements`, `purchase_order_items` and `products`. Inventory is the
deliberate exception: Odoo holds a quant in the product's own unit, so the three stock metrics
read the product's.

`App\Domain\Analytics\Support\UnitBasis` then decides, once, for both the engine's ten
quantity metrics and the home dashboard's own `units_sold` KPI, so the two surfaces cannot
answer the same question differently:

| What the group holds | The answer |
| --- | --- |
| No unit the mirror knows at all | The sum, exactly as before, with `meta.units_unknown` and no claim about what it counts |
| One unit | The sum, in that unit, named in `meta.units` |
| Several units of **one** category | Converted and summed in the category's reference unit; `meta.converted_from` names the originals and `meta.converted_to` the result |
| More than one category | **Unavailable**, reason `units_do_not_convert`, detail naming the units it refused to mix |
| Some lines placed, some not | The raw sum, **estimated**, saying how many lines carry no unit it can convert |

Two details matter:

* The conversion is never this application's arithmetic. It multiplies by `factor_inv`, Odoo's
  own ratio, copied unchanged — and multiplies rather than dividing by `factor` because a
  `factor` truncated to twelve decimal places turns one dozen into 12.000000000048 pieces.
* A unit with no category is unconvertible whatever ratio it carries, because the ratio is a
  ratio *of* the category's reference unit.

`Tests\Feature\Intelligence\QueryEngineTest` holds the five cases against a ledger small
enough to add up by hand, and `Tests\Feature\Sync\UnitOfMeasureSyncTest` holds the Odoo side:
both field names, the missing-unit paths, the reference-name pass, and the sync order that must
put `uom.uom` before anything pointing at it.

The join is not free. Measured on the 750,000-line benchmark, two interleaved passes of fifteen
runs each: `query: revenue by product` p50 1,679 → 1,937 ms, `report: sales by product`
2,277 → 2,438 ms, `panel: product ranking` 2,176 → 2,229 ms, `report: inventory balances`
61 → 62 ms. All three heavy cases were already over target and none crosses a threshold because
of this; `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md` §11 records it with the rejected optimisation.

## Cost and profit

Gross profit uses the cost carried on the sales line itself — Odoo's `purchase_price`,
written when the line is created. Whether it is still the cost as at the sale is a property
of the Odoo instance and not of this application: the field is editable and Odoo recomputes
it when the line changes, and a mirrored row cannot tell a line that was never touched from
one that was. `docs/v2/PROFIT.md` §6 says what that leaves open and whose check closes it.
Lines carrying no cost are excluded rather than treated as costless, and the metric comes
back marked `estimated` naming how many lines of how many carry a cost. Margin divides by
`revenue_with_cost`, the revenue of those same lines, so the percentage describes the
lines it was actually computed from.

## Tax presentation

A metric declares whether the global tax switch applies to it. The switch resolves a
metric to its net, gross or tax-only sibling (`MetricRegistry::underTax()`), so the
column that comes back is a real recorded figure with its own label, never the same
number relabelled. Statutory metrics that the switch has no business touching simply
declare that they do not respond to it. Tax amounts come from what Odoo recorded; no
rate is assumed anywhere in this engine. How tax is read, stored, presented and reported in
full is in `docs/v2/TAX.md`.

## Honest answers

Every value is a `Metric` envelope with a state: `ok`, `estimated` or `unavailable`.
Unavailable carries a machine-readable reason and a bilingual explanation —
`missing_exchange_rate`, `no_cost_basis`, `insufficient_history`,
`dimension_not_available`, `result_too_large`, `no_company_in_scope`, `not_permitted`
and the rest. Nothing the engine cannot compute is reported as zero.

The same honesty applies to dimensions. A dimension the imported data cannot support is
published in the catalogue marked unavailable with the reason, and a query asking for it
is refused with the record sets that do support it named.

### The coverage horizon

"Nothing the engine cannot compute is reported as zero" had one hole in it, and it was in the
place hardest to see: filling the time axis. A query with a grain gets a row per bucket in the
window whether or not any record landed in that bucket, and for a money or count metric the
synthesised row used to carry `Metric::ok(0)` — a figure with every mark of a measurement.

Inside the imported history that is correct and must stay correct: a week the business did not
trade is a measurement, and refusing it would be the same fabrication pointing the other way.
Outside it, it is invented. A window opening before the backfill reached drew a flat line along
the bottom of the chart, and the Outlook screen fitted a projection on it — reading a year
nobody had read as a year of no trade, and the return to normal trading as growth.

`HistoricalCoverage::importedFrom()` answers how far back the mirror can speak for, and
`QueryEngine::fillTimeAxis()` asks it once per query:

- The evidence is the backfill checkpoint alone. A step reporting `backfill_complete` has walked
  as far back as Odoo goes and constrains nothing. A step still walking records where it has got
  to in `backfill_oldest_date`, and that is the limit.
- **An absent checkpoint is not evidence of a limit.** Rows in the mirror prove a synchronisation
  whether or not a checkpoint survived to describe it, and a mirror nobody has read is reported
  through `freshness.state`, which every response already carries. Inventing a horizon from an
  absence would be the same error as inventing a zero.
- The strictest limit wins. A figure joining invoices to their lines is only as deep as the
  shallower step; a figure spanning two companies only as deep as the company whose backfill has
  got least far. The bucket is one row and is complete only if everything feeding it was read.
- Only **synthesised** buckets are affected. A bucket that returned rows keeps them however
  shallow a checkpoint claims to be — a row from the database is a measurement.

A bucket containing unread time comes back `unavailable` with reason `before_coverage`, which
both clients name in both languages. Downstream this is what finally makes
`meta.buckets_not_measured` fire for an ordinary revenue series; `FORECASTING.md` records why it
never did before. `Tests\Feature\Intelligence\CoverageHorizonTest` holds the rule and, as
importantly, holds the zero that must survive it.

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
the absolute and percentage change, the direction, and — for an additive measure only —
each group's share of the total movement. That last restriction is the registry's own
`Aggregation::totalsBySum()`, asked at the point the share is computed: the parts of an
average do not add to the average of the whole, so there is no whole for a part to be a share
of, and the field comes back null rather than carrying a number. It did carry one. On three
customers whose average order value moved while the company's barely did, one of them was
reported as **300% of the movement** — three averages divided by each other — because the
restriction was written in the method's docblock and nowhere in its code. A partial period
compares against a comparable elapsed window — `this_quarter`
compares against the same number of days of the previous quarter, not the whole of it —
and `meta.comparable_length` says whether the two windows are the same length. A change
from zero is reported as new activity rather than an infinite percentage, and a change
from a negative baseline withholds the percentage instead of printing a misleading one.
Two currencies do not subtract: where the two sides carry different codes the change is
withheld with `missing_exchange_rate`, as `Money` itself would.

### Two change channels, and only ever one of them filled

A margin that goes from 40% to 50% has risen **ten points**. It has also, arithmetically,
risen by twenty-five per cent — of itself. Both sentences are true of the same pair and only
the first is what anyone means, so a delta carries both channels and fills exactly one:

| Field | Filled when | Withheld as |
|---|---|---|
| `percent` | the metric's `value_type` is anything but `percent` | `measured_in_points` |
| `points` | the metric's `value_type` **is** `percent` | `measured_in_points` |

The choice is made once, in `Delta::between()`, from the `MetricDefinition` the caller hands
it — not by any client. A client renders whichever channel arrived and appends the matching
unit, and cannot get the choice wrong because it is not making the choice. This replaced a
client-side rule that had already drifted: the dashboard published a margin's movement as
`+25%` behind a bare per-cent sign while the insight engine described the identical movement
as *"10.0 points"* in prose on the same screen.

"Once" became literally true in V2.1. Until then the dashboard and finance headlines were
produced by a second primitive, `GrowthCalculator`, which had no points channel at all and
threw where `Delta` withholds the change between two currencies — so this paragraph described
the BI engine's own path and not the screen most readers open first. `GrowthCalculator` now
calls `Delta::between()` and only renames its fields to the four keys that payload has always
published, handing it the registry's definition for the four headline figures the registry
holds. `KpiGrowthPrimitiveTest` compares the two field by field and fails if they diverge
again.

`points` repeats what `absolute` holds for those metrics, deliberately. `absolute` is the
change in the metric's own unit, shown beside the figure; `percent`/`points` is the badge
channel. Collapsing them would put the choice back in the client.

Because subtraction needs no non-zero denominator, the points channel survives the three
cases that defeat a percentage: a margin that was 0% and is now 40% has risen forty points,
and calling that "no activity" would withhold a real measurement.

### Whether the movement is welcome

`direction` says which way the figure went. It does not say whether that is good news:
discounts rising and returns rising are both `up`, and both are bad. Seven metrics are
declared `higherIsBetter: false` in the registry, and the delta carries the verdict as
`favourable` so that neither client keeps its own list. The handset's list had two entries
against the registry's seven, so a ranking by discounts given, cost of sales, discount rate,
returned quantity or outstanding balance coloured a rise as a gain — on the phone only, while
a browser showed the same movement in red.

## Projection

`ForecastEngine` extends one metric's measured history forward with deterministic arithmetic
— five methods, the one used chosen by rolling-origin backtesting on that very series — and
`AnomalyDetector` reports the buckets the surrounding history does not explain. Both read the
history through this engine, so a projection of revenue starts from the revenue the dashboard
shows; neither computes a figure of its own, and no model is involved anywhere in the path.

Every answer carries the method, how wrong it has been, what the other methods scored, and a
sentence saying what a projection is not. The full account, including why the band is drawn
from past errors rather than presented as a probability, is in `docs/v2/FORECASTING.md`.

## Asking

```
GET  /api/v1/analytics/metrics      the catalogue the reader is permitted to see
GET  /api/v1/analytics/dimensions   dimensions, grains, tax presentations, periods
GET  /api/v1/analytics/query        run a question
GET  /api/v1/analytics/forecast     extend one figure forward, and flag what stands out
POST /api/v1/analytics/query        run a longer question
GET  /api/v1/analytics/coverage     how far back the data reaches, and how fresh
```

Every response carries `meta`: the companies in scope, the period, the reporting
currency and its decimals, the tax presentation, the grain, the dimensions, a bilingual
description of each record set, and the full definition of every metric returned. A
figure never travels without the conditions it was computed under.

## The Statistics Centre and the Data Explorer

Two workspaces sit on the engine, and neither of them computes anything.

**The Statistics Centre** (`StatisticsRegistry`) declares 26 panels across eight sections —
company, sales, product, assortment, customer, financial, inventory, geography. A panel is a
`StatisticsPanel`: an id, a section, a bilingual name and description, the metrics it shows,
the dimension it groups by, a grain (or `auto`, resolved from the span of the period by
`Grain::suggest`), a shape to draw it in, a sort and a row limit. `StatisticsPanel::definition()`
turns that declaration into an `AnalysisDefinition`, which resolves into exactly the same
`AnalyticsQuery` any other caller would build. **Adding a panel is a registry entry, not a
screen.**

`StatisticsRegistry::permitted()` drops a panel whose metrics this reader may not see, or whose
dimension the imported data cannot support, so the workspace never offers a card that can only
answer "not permitted".

**The Data Explorer** is the same machinery with the choices handed to the reader. What it
saves is an `AnalysisDefinition`: a validated, versioned, structured document — metrics,
dimensions, grain, tax presentation, sort, direction, limit, filters, period, currency,
companies, comparison, shape. **Never SQL, and never anything executable.** It is stored in
`saved_analyses` with its `definition_version`, and a definition written by a newer version of
the app is refused rather than guessed at.

Every run resolves the stored definition against the *caller's* own `MetricContext` —
`AnalysisDefinition::resolve()` can only narrow the company scope it is given, never widen it —
so a question shared with a colleague carries the question and not its author's access.

```
GET      /api/v1/statistics                  sections, permitted panels, coverage, choices
GET|POST /api/v1/statistics/panels/{panel}   one panel, with the reader's own overrides
GET|POST /api/v1/statistics/explore          an ad-hoc definition
GET      /api/v1/saved-analyses              the reader's own and those shared with them
POST     /api/v1/saved-analyses              save a definition
GET|POST /api/v1/saved-analyses/{id}/run     run it against the reader's own permissions
```

Both clients render every one of these with a single component — `AnalysisView.vue` on the
web, `AnalysisBlock` in Flutter — because every answer arrives in the same envelope.

## Tests

* `tests/Feature/Intelligence/QueryEngineTest.php` — a hand-calculated month of trade,
  with the arithmetic written out in the class docblock, covering aggregation behaviour,
  cost coverage, distinct counts, ranking, paging, the tax switch and refusals.
* `tests/Feature/Intelligence/MultiCurrencyQueryTest.php` — conversion before addition,
  each company's own base currency, and what happens when a rate is missing.
* `tests/Feature/Intelligence/AnalyticsApiTest.php` — the HTTP contract, including that
  every metric declares all its contract fields and an Arabic label.
* `tests/Feature/Intelligence/StatisticsApiTest.php` — the Centre, the Explorer and saved
  analyses: that a panel answers with the figures it declares, that an unpermitted panel is
  absent rather than refused, that a definition is validated before it runs, and that a
  shared analysis is re-authorised for whoever runs it.
* `mobile/test/statistics_test.dart` — the same answers read by the phone: the envelope, the
  recounted figures, the Arabic estimate reason, the tax presentation the engine reads, and
  the windows the filter sheet offers resolved to the same days the server resolves them to.
