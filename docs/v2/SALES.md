# Sales Intelligence

What this screen is for, what it asks the server, and what it refuses to work out for itself.

Section 16 of the V2 brief asks for sales intelligence as *rankings, drilldowns and heatmaps
on the existing pages rather than new modules*. Section 9 fixes what a ranking has to be able
to do: any of the headline figures, over any of the business dimensions, ordered highest,
lowest, alphabetically or by how far the figure moved, in pages of five to a hundred, and
*"across the entire filtered dataset, not merely the current pagination page"*.

This is the authority for the sales page on both clients. The figures themselves are defined
once in [`METRIC_REGISTRY.md`](METRIC_REGISTRY.md) and computed once by the engine described
in [`BI_ENGINE.md`](BI_ENGINE.md); nothing here repeats either.

---

## What the page was, and what it is

It was seven equal tiles, a trend, and five fixed lists of the top five by revenue — by
company, salesperson, brand, product and customer. The tiles said nothing about which figure
mattered. The lists could not be re-sorted, lengthened, ranked by anything but revenue, or
opened.

It is now four things, in the order a reader asks the questions:

| | Answers |
|---|---|
| **The lede** | How much, in the tax presentation the reader chose, with the movement against the period before and five qualifying figures on one line: orders, average order value, units sold, tax, open quotations. |
| **The trend** | Which way it is going, day by day, with the currency and the tax basis named under the chart. |
| **The ranking panel** | What is driving it — any figure, any breakdown, any order, five to a hundred rows, drilled into without leaving the page. |
| **The calendar** | When it trades — every day of the period as one square, and what each weekday carries. |

The five fixed lists are gone. The panel answers everything they did and a great deal they
could not.

---

## The ranking panel

### One question, assembled by the server

The panel never sends a query. It sends identifiers — which figures, which breakdown, which
order, how many rows — to `POST /api/v1/analytics/query`, and the server assembles the
question from its own registries, checks every identifier against what this reader may see,
ranks the whole filtered set and returns the page.

```
{ "range": "last_30_days", "metrics": ["revenue"], "dimensions": ["customer"],
  "sort": "revenue", "direction": "desc", "limit": 10, "totals": true,
  "compare": "previous_period" }
```

Both clients send exactly this shape. A ranking on a phone is the ranking in a browser,
because it is the same answer.

### What may be ranked, and by what

Offered on the sales page, and filtered against the server's own catalogues before anything
reaches the picker — a breakdown the mirror cannot supply, or a figure this reader may not
see, is never offered:

* **Grouped by** — customer, product, brand, category, salesperson, sales team, country,
  city, company, warehouse, currency.
* **Ranked by** — revenue, delivered quantity, orders, distinct customers, average order
  value, gross profit, margin, average selling price, discounts, returned value, return rate.

### The seven orders

| Order | Sort sent | Direction |
|---|---|---|
| Highest first | `revenue` | `desc` |
| Lowest first | `revenue` | `asc` |
| Largest rise | `change:revenue` | `desc` |
| Steepest fall | `change:revenue` | `asc` |
| Fastest growth | `change_percent:revenue` | `desc` |
| Steepest decline | `change_percent:revenue` | `asc` |
| A to Z | `label` | `asc` |

`change:` and `change_percent:` are two different questions and neither stands in for the
other. A customer who fell from 2,000,000 to 1,800,000 is the largest fall in money and a
small fall in proportion; a customer who fell from 1,000 to 100 is the reverse. Both orders
exist because the owner asks both questions.

A ranking by movement is refused without a period to compare against, by name:

> Ranking by 'change:revenue' needs a period to compare against.

### The comparison is always asked for

Whatever the order, the panel sends `compare: previous_period`. A ranking that cannot say
which way each row moved answers half the question.

That has a consequence the engine has to honour, and does:

> **A ranked comparison pairs both periods over the whole filtered set before it takes a
> page.**

Rank the top ten customers of this month and the top ten of last month separately, and a
customer who was eleventh last month appears as *new*, and one who was eleventh this month
appears as *lost*. Both are false. `ComparisonEngine::run` therefore runs each side over the
whole set (`AnalyticsQuery::overWholeSet()`), aligns the rows, ranks the pairs, and only then
slices the page. It costs nothing: `QueryEngine::run` never pushed `limit` into SQL in the
first place — it always fetched every group and paged in PHP.

`ComparisonRankingTest` pins eleven cases, including *a customer outside the earlier period's
own page is not reported as new* and *the page is the top of the whole ranking and not of a
page*.

### A row with nothing to compare against

A customer who bought nothing in the period before has no percentage: dividing by zero is not
a very large rise, it is no answer. The engine says so by name — `new_activity` — and both
clients print the word **New** rather than leaving the cell blank. Any other reason prints a
muted dash carrying the server's own sentence.

### Drilling

A row leads wherever there is more to see.

* **Customers and products have pages of their own**, built for sections 17 and 18. Those
  rows open them.
* **A brand, a category, a city, a salesperson, a company, a warehouse has none.** Those rows
  open *here*: the panel ranks what is inside the row, keeps it as a chip, and the chips are
  the way back.

| From | Into |
|---|---|
| company | customer |
| brand, category, warehouse | product |
| customer, product | *(their own page)* |
| salesperson, country, city | customer |
| sales team | salesperson |

The trail is sent as ordinary filters — `{"brand": [1]}` — so a drilled ranking is the same
validated question as an undrilled one, checked the same way.

The hint under the list says which of the two a row will do. It used to promise a drilldown
on a breakdown whose rows navigated to a record page instead, which was simply untrue.

### What the panel states about itself

Three lines under the rows, because a ranking without its conditions is an assertion without
a scope:

```
Showing 10 of 63 by Revenue, Highest first. The whole period is ranked before the page is taken.
Figures in KWD, against the 30 days before this period.
Select a row to go one level deeper, into Product.
```

`63` is `total_groups` — the whole filtered set, not the page. The currency line appears only
for a money figure.

---

## The calendar

### The question it answers

A trend line says the shape of a year. It cannot say that Tuesdays carry a fifth of the week,
or that the last three days of a month carry a third of it, because at a monthly grain those
days are inside a point.

The calendar asks its own question at a daily grain — same engine, same filters, no ranking —
and draws one square per day, weeks across, weekdays down.

### The scale

Five steps, cut at **quantiles of the days that traded**, not at fifths of the largest. One
exceptional day would otherwise push every ordinary one into the palest step and the calendar
would read as a business that trades once a year.

A day with **no trade** is drawn as an empty outline, never as a filled square. Any fill has
to read as quieter than the quietest step in both themes, and a grey that manages that on
white is lighter than a dark indigo on black — which would say a day of no trade was busier
than a day of some.

The web's four heat steps are their own tokens, `--heat-1` to `--heat-4`, in each theme,
because the dark brand ramp is not monotonic in lightness: `--brand-500` is brighter than
`--brand-600`, so a scale built on it would have a step that went backwards.

### Time runs left to right

In both languages, as it does on every axis in this application. A calendar is read as a
calendar; it is not mirrored with the interface. The grid, its month labels, its legend and
the weekday chart are all laid out left to right in Arabic as in English.

### What it says in words

The drawing is never the only way to read it:

* **Busiest day** — the date and the amount.
* **Quietest trading day** — the date and the amount, and only where more than one day traded.
* **Days with no trade** — a count.
* **Share by weekday** — seven columns with the percentage written above each.

### The weekday share, and when it is withheld

Below **28 days** the weekday share is not drawn at all. Each column would rest on one or two
days, and the drawing would dress noise up as a pattern.

Only the share is printed, never a total. The shares are proportions worked out in the client
from the daily answer; the engine remains the authority on every amount, and a figure a
browser or a phone arrived at by summing floats is not put in front of the owner as money.

### Where it refuses

Past **400 days** the calendar is not drawn. The panel says so and names the number of days,
rather than squeezing four years into a strip.

---

## Both clients

| | Web | Flutter |
|---|---|---|
| Ranking panel | `resources/js/components/RankingPanel.vue` | `lib/ui/widgets/ranking.dart` |
| Calendar | `resources/js/components/CalendarHeatmap.vue` | `lib/ui/widgets/calendar.dart` |
| Page | `resources/js/pages/SalesPage.vue` | `SalesScreen` in `lib/ui/screens/analytics_screens.dart` |

The choice of breakdown, figure, order and page size is remembered per reader — `localStorage`
on the web, `SharedPreferences` on the phone — under `premier.sales.ranking`.

On a narrow screen the row becomes two lines: the name takes the whole width and the figure
and the movement sit beneath it, with the share as a rule under the row. Four columns on a
phone left the name about a third of the row, and a Latin name in a right-to-left layout is
then clipped at its front — *"…ra Trading Co."* — which is the half a reader needs.

---

## What was tested

**Backend** — `ComparisonRankingTest` (11 tests, 32 assertions):

* a customer outside the earlier period's own page is not reported as new
* a customer below the cut is not carried in as one who stopped buying
* the count of groups covers both periods
* the page is the top of the whole ranking and not of a page
* a ranking by movement is ordered by the movement itself
* the steepest fall is the bottom of the same ranking
* a ranking by percentage is not the same ranking as by amount
* a movement cannot be ranked on without a period to compare against
* the engine that knows one period refuses to rank by movement
* a movement of a metric that was not asked for is refused
* a movement of something that is not a metric is refused

**Mobile** — `ranking_test.dart` (20 tests):

* a paired figure is read under the comparison engine's own names, not only the headline ones
* a paired figure says why there is no percentage rather than reporting one of zero
* the panel asks for the comparison with every ranking, whatever the order
* it sends identifiers and a window, never a query
* it prints the server's figures, digit for digit
* a row with nothing to compare against is marked New, not left blank
* it says the page is of the whole ranking, not of what fitted
* it names the currency and what the comparison is against
* a ranking by movement asks for the movement, not for the amount
* the steepest fall is the same ranking read from the other end
* drilling narrows the question and keeps the row as a chip
* a breakdown with a page of its own says so instead of promising a drilldown
* the reader's choice survives the next visit
* Arabic names the same choices in Arabic
* the calendar asks one daily question and ranks nothing
* it names the busiest and the quietest trading day from the server's figures
* it counts the days that held no trade rather than hiding them
* it says what one square is and what it is denominated in
* a weekday share needs four turns of the week before it is drawn
* it refuses a period longer than a calendar can be read, and says why

**Rendered and looked at** — the web page at 1440 and at 390 wide, in English and Arabic,
light and dark; the drill driven in a real browser (grouped by brand, row *MDR* tapped, trail
and narrowed question read back out of the DOM); the phone screen photographed in both
languages and both themes.

---

## What section 16 still leaves open

**Export of the exact displayed view.** Section 16 asks that a view be exportable as it is
shown. The Export Engine currently takes a declared report identifier from the Reports
Catalogue, not an ad-hoc analytics question, so a ranking the reader has assembled in this
panel — a particular breakdown, figure, order, drill trail and page size — cannot yet be sent
to CSV, XLSX or PDF as it stands. The nearest declared reports (`sales_by_customer`,
`sales_by_product`, `sales_by_brand`) cover the common cases and are exportable today.

This is recorded as open in [`MASTER_V2_REQUIREMENTS.md`](MASTER_V2_REQUIREMENTS.md) rather
than quietly counted as done.
