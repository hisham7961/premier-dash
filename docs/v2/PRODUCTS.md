# Product intelligence

How Premier Dashboard answers the question *"how is this product doing?"* — one API answer,
two clients, and no arithmetic on either of them.

Section 17 of the V2 brief is short, and one clause in it is a prohibition:

> *Improve existing pages rather than duplicating modules; rankings, drilldowns, heatmaps,
> export of exact displayed view. **Never present current cost as verified historical cost.***

Section 8 adds the rule that decides the shape of this module:

> *Do not implement separate financial calculations per screen.*

---

## 1. What the page is for

Before this pass the product detail page was a catalogue card: code, brand, barcode, unit,
list price, standard cost, quantity on hand. All true, none of it an answer to how the
product is selling. The page now opens on the trade and keeps the catalogue at the foot,
where a reference belongs.

Reading down, it answers six questions in order:

1. **What did it bring in?** Revenue for the period, against the previous period.
2. **In what volume, how often, to how many?** Delivered quantity, orders, distinct
   customers — each with its own change.
3. **What did it earn?** Gross profit, gross margin, average selling price, discounts given,
   and in one sentence what was returned.
4. **What shape was the period?** Revenue over time at a grain chosen for the window.
5. **Who buys it?** The five largest buyers of the period, with the units each took, out of
   the full count.
6. **Where is the stock?** Available and on hand per warehouse, with a total.

---

## 2. One engine, one filter

`App\Domain\Intelligence\Catalogue\ProductStanding` assembles the whole answer. It makes four
calls into the Business Intelligence engine, every one of them an `AnalyticsQuery` carrying
the single filter `product = this one`:

| Call | Through | Metrics | Dimensions | Grain |
|---|---|---|---|---|
| The headline figures and their change | `ComparisonEngine::run(…, PREVIOUS)` | the eleven below | — | — |
| The trend | `QueryEngine::run` | `revenue`, `qty_delivered` | — | suggested |
| The buyers | `QueryEngine::run` | `revenue`, `qty_delivered` | `customer` | — |
| The stock | `QueryEngine::run` | `stock_quantity`, `available_quantity` | `warehouse` | — |

The eleven headline metrics are `revenue`, `qty_delivered`, `order_count`, `customer_count`,
`average_selling_price`, `gross_profit`, `margin_percent`, `discount_amount`, `returned_qty`,
`returned_value`, `return_rate` — registry identifiers, not a list this module invented.

**The class contains no SQL, sums no column, and defines no margin.** Type the same metric,
the same filter and the same period into the Data Explorer and the figure is the same figure,
because it is produced by the same code path. That is section 8's rule, kept by construction
rather than by discipline.

### 2.1 What the clients do with it

Nothing but print it. The web page (`ProductDetailPage.vue`) and the phone screen
(`productPerformance` in `mobile/lib/ui/widgets/performance.dart`) both read:

- the figures out of `period`, as `Metric` values with their own currency and decimals;
- the changes out of `change`, as a `Delta` with its own `direction`;
- the **labels** out of `definitions`, which carries each metric's English and Arabic label,
  value type, unit and `higher_is_better`.

Neither client holds a second catalogue of metric names, and neither decides whether a rise
is good news — the registry says so, and that is why a 40% rise in discounts given is drawn
in red with an upward arrow on both clients.

---

## 3. Cost, and the clause about it

`gross_profit` is computed over `sales_order_items.purchase_price`, the cost Odoo's margin
module **carries on the order line**. Odoo writes it when the line is created, but it is
editable and recomputed when the line changes, so nothing here establishes it as the cost as
at the time of the order — see `docs/v2/PROFIT.md` §6. The metric counts only the lines that
carry one:

```sql
SUM(...) FILTER (WHERE f.purchase_price IS NOT NULL)
```

and publishes two companion figures beside the result: `lines_with_cost` and
`lines_without_cost`. Both clients turn those into a sentence under the profit figure —
*"Cost is recorded on every order line in this period."*, or *"Profit and margin cover the
18 of 24 order lines that carry a cost recorded at the time of sale."*

The product's **standard cost** — the one in the catalogue card at the foot of the page — is
today's figure from Odoo's product master. It is labelled as such in both languages:

> *Cost here is the standard cost in Odoo today, not the cost recorded on past sales.*

Section 17's prohibition is met by never reaching for that figure in the profit calculation
at all, rather than by reaching for it and warning afterwards.

---

## 4. The trend, and the bucket a period cuts in half

`Grain::suggest()` picks the aggregation from the window: hours for a day or two, days up to
two months, weeks up to six, months up to a bit over two years, then quarters, then years.
A year-long window therefore draws thirteen monthly points — and the first and last of those
months are usually **not covered in full**. December 15th to December 14th gives half a
December at each end.

Plotted naively, that is a slump at the start and a cliff at the end, in a product that is
selling exactly as it was. `ProductStanding::partialBuckets()` names the offending indices:

```php
$covered = $context->range->end->endOfDay();
if ($last > 0 && Grain::bucketEnd($grain, $tail)->greaterThan($covered)) {
    $partial[] = $last;
}
```

`DateRange::$end` is a *date* standing for the close of that day, which is why the comparison
is against `endOfDay()` and not midnight — without it every daily bucket looks short by
twenty-four hours less a microsecond. `ProductStandingTest` pins both halves: a whole calendar
month leaves `partial_buckets` empty, and a window from mid-May to mid-June of the next year
reports `[0, 12]`.

Both clients act on it:

- the **last** bucket is drawn as a dashed continuation of the line, in a lighter fill;
- the months are named in words below the chart — *"The period does not cover December 2025
  and December 2026 in full."* / *"المدة لا تغطي ديسمبر 2025 وديسمبر 2026 بالكامل."*

Naming them in words matters more than the dash: an exported PDF is printed in grey.

---

## 5. Buyers

The ranking is the same `QueryEngine` call as everything else, grouped on `customer` and
limited to five. Three things are carried with it:

- **`total`** — how many distinct buyers there were in all, printed as *"21 customers in
  all"*, so "top five" is never read as "it has five".
- **Customer identity** is `COALESCE(commercial_partner_odoo_id, partner_odoo_id)`, the same
  identity the customer directory and the receivables ageing use. A hospital's three delivery
  contacts are one buyer here.
- **Permission.** Without `sales.view_customers` the block answers `available: false` and the
  clients leave it out. The rest of the page still renders.

Names come out of Odoo in whichever language they were typed. Both clients lay each name out
in its own direction inside a first-strong isolate, so *"Medora Trading Co."* keeps its full
stop at the end in an Arabic list, and *"مريم السالم"* sits beside its rank in an English one.

---

## 6. Stock is a reading, not a total

The warehouse block is deliberately **not** scoped to the period: `stock_quantity` and
`available_quantity` are snapshots, and section 8 forbids summing a snapshot across dates.
The answer says so in both languages, and both clients print it under the table:

> *A reading taken now, not a total over the selected period.*
> *قراءة في هذه اللحظة، وليست مجموعًا على المدة المختارة.*

The table carries available and on-hand per warehouse and a total row. Where the warehouse
block is shown, the catalogue card at the foot drops its own *On hand* line rather than
printing the same number twice with less context.

---

## 7. Availability and refusal

| Situation | Answer | What the reader sees |
|---|---|---|
| No `sales.view` | `state: unavailable`, `reason: not_permitted` | A stated refusal with the reason, not a page of dashes |
| Reader may see some metrics only | the readable subset | A shorter page; no gaps, no zeros |
| No `sales.view_customers` | `customers.available: false` | The buyers block is absent |
| Reader may not see stock | `warehouses.available: false` | The warehouse block is absent |
| A metric has no comparable previous period | `comparable_length: false` | *"Not comparable with the previous period"* |
| A product sold in more than one unit of measure | `units: [...]` on the quantity | The units are named; no combined piece count is invented |

That last row is section 9's clause about units of measure. Odoo records a unit per order
line; where a product moved in more than one, both clients name them rather than presenting
an addition that means nothing.

---

## 8. What was tested, and how

**Backend** — `backend/tests/Feature/Intelligence/ProductStandingTest.php`, 12 tests,
108 assertions, named for what they pin:

- *the page reports the period this product sold in*
- *profit counts only the lines whose cost Odoo recorded, and says how many did not*
- *the period is set beside the one before it*
- *the trend runs oldest first so a line reads left to right*
- *a whole month leaves no bucket half drawn*
- *a period that starts and ends mid-month says which buckets it cuts*
- *the customers who bought it are ranked and counted*
- *the filter is a filter, and the other product is nowhere on the page*
- *stock is reported as a reading taken now rather than a total of the period*
- *every figure on the page arrives with its own label and type*
- *a reader without cost sees the page without the profit on it*
- *a reader who may not see sales gets the catalogue entry and no figures*

**Mobile** — `mobile/test/performance_test.dart`, 12 tests. Five parse the recorded answer;
seven drive the real screen against it and assert what is on the glass: that it opens on
revenue rather than the SKU, that the comparison prints the year its dates belong to, that
the short months are named, that the profit sentence states its coverage, that the buyers
carry their units, that a forbidden reader is told so, and that Arabic says the same things
in its own words.

**Web** — `npm test` covers the formatting and URL-state changes this page needed:
`formatBucket` at each grain, the `?range=` reader, and a contrast audit of the semantic
palette against both themes.

**Looked at** — the web page was rendered with Playwright in English, Arabic, dark and narrow,
and the full scrollable DOM inspected, not a cropped screenshot. The phone screen was
photographed by `mobile/test/screen_shots.dart` in four language/theme combinations on a
surface tall enough to hold the whole page. Four defects were found that way and fixed: change
badges rendering neutral grey because the client read the wrong direction field; a comparison
line reading *"15 Dec – 14 Dec"* for dates a year apart; a trend axis labelling thirteen
months as *"1 Dec"*; and a row of qualifying figures sitting at three different heights
because the server's labels wrap to different lengths.

All figures in those pictures come from `tools/screens/fixtures/product.json`, a recorded
answer from the real controller over generated data. No figure in this document, in those
pictures or in those tests came from a live Odoo instance — see OWN-01 to OWN-04.

---

## 9. Where it lives

| Concern | File |
|---|---|
| Assembly | `backend/app/Domain/Intelligence/Catalogue/ProductStanding.php` |
| Endpoint | `backend/app/Http/Controllers/Api/V1/ProductController.php` → `GET /api/v1/products/{id}` |
| Contract | `docs/openapi.json`, `api.v1.products.show` |
| Web page | `backend/resources/js/pages/ProductDetailPage.vue` |
| Phone screen | `mobile/lib/ui/widgets/performance.dart`, shown by `RecordDetailScreen.product` |
| Metric definitions | `docs/v2/METRIC_REGISTRY.md` |
| The engine underneath | `docs/v2/BI_ENGINE.md` |
