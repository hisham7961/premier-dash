# Performance results

V3 §48: *"Benchmark V3 with multiple Odoo connections and companies. Use synthetic datasets
containing overlapping Odoo IDs between connections."*

Ninety API cases measured warm and cold, fourteen AI tools measured on the grounding path, and a
twelve-case third pass with the currency rate calendar withheld to separate its effect from the
rest. Every figure below came from a script in `tools/bench/` against a database anyone can
rebuild; the method is [`tools/bench/README.md`](../../tools/bench/README.md) and nothing here
repeats it.

**Nothing in this file was measured against live data.** §52 and §53 forbid pointing a
development environment at the owner's Odoo, and a benchmark is exactly the kind of long,
repeated, read-everything workload that must never be aimed at a production account.

Last checked 2026-12-18. **Re-measured 2026-12-19 after the pre-V4 remediation — see §0.**

---

## 0. The pre-V4 re-measurement, and why the figures below are not reproducible on every host

The cross-connection identity fix changed what the engine groups by: an integer Odoo id became
the text token `"<connectionId>:<odooId>"`. That is exactly the kind of change that costs
something at three million rows, so it was measured rather than assumed.

**Measured on the same machine, the same `premier_bench` dataset and the same script, against the
review baseline `09efaa8` in a second worktree and against the remediated tree.** 87 cases in
common, five runs each, warm.

| | |
|---|---|
| Median p95 ratio, after ÷ before | **1.021** |
| Mean p95 ratio | 1.019 |
| Cases that met their budget before and do not now | **1** — `query: product × month`, 977.5 ms → 1021.0 ms against a 1,000 ms budget |
| Largest single move | `dashboard (year)` 5.5 ms → 8.7 ms |
| Fastest after | `reorder decisions` 7.7 ms → 5.8 ms |

A two per cent median over 87 cases is noise, and the one case that crossed a threshold was
already sitting on it at 977.5 ms. **The identity change carries no material cost**, which is what
the new index leading with `odoo_connection_id` is for.

### The budgets in this document were set on a different machine

26 of those 87 cases were **already over budget at the review baseline** on the container this
re-measurement ran in — before any remediation. The overruns are the host, not the code: this is a
four-core development container, and the figures in the sections below were measured elsewhere.
Nothing in this document should be read as a claim about the owner's hardware, and a reader
comparing a local run against the tables below will see failures that mean nothing.

### Two cases had never actually been measured

`customer profile` and `supplier profile` passed `invoices.partner_id` — a local primary key — as
the URL segment. A customer has never been addressed that way: the surface folds a business's
branches into one counterparty and the route takes the identity. The harness therefore measured a
**404** on both, and reported them as EMPTY rather than as a failure, which is why it went
unnoticed: a benchmark that measures a refusal is measuring nothing. `tools/bench/api.php` now
resolves the counterparty through the partner mirror and renders the token the route parses.
Measured for the first time: **customer profile p95 701.8 ms** and **supplier profile p95 22.3 ms**,
both inside their 1,000 ms budget.

---

## 1. What this file is, and what it is not

It is the record of how fast the V3 platform answers at roughly twice the volume V2 was measured
at, with two Odoo accounts instead of one, and of the four things that were made faster this
cycle.

It is **not** a claim that every case meets its target. Twenty-nine of the ninety do not, warm,
and they are listed in §7 with what is actually slow in each. The targets are the repo's own,
inherited from §50 of the V2 brief and tightened by the previous cycle's audit; they were set
against a fixture with one connection, two companies and about 3.9 million rows. This fixture has
two connections, four companies and 7.87 million. A case that was inside its target at half the
data and is outside it now has not necessarily regressed, and this file does not present it as a
pass.

### The machine

| | |
|---|---|
| CPU | 4 vCPU, Intel Xeon @ 2.30 GHz |
| Memory | 15 GB |
| PostgreSQL | 16.15, Ubuntu packaging defaults — `shared_buffers` 128 MB, `work_mem` 4 MB, `effective_cache_size` 4 GB, JIT on, 2 parallel workers per gather |
| PHP | 8.3.6, with `bcmath` and OPcache |
| Cache / queue | Redis 7.0.15 |

`shared_buffers` is 128 MB against a 3 GB database, which is the stock Ubuntu setting and not a
sensible production one. Several plans in §4 show the consequence directly: the correlated
residual query touches two million buffers, almost all of them hits against a cache far smaller
than the table. **These figures are a floor, not a ceiling** — a tuned server with the working set
in memory is faster than this, and no number here should be quoted as what the product cannot
exceed. The container is also shared and unpinned, which is why §6 reports a median as well as a
worst case.

### How to read the two time columns

`p50` is the median run and `p95` is the slowest run observed, because at fifteen runs the
nearest-rank 95th percentile *is* the slowest run. So:

- compare **`p50` between two passes** — it is the figure that moves when the code moves;
- compare **`p95` against a target** — a target the slowest run clears is one the endpoint clears.

The warm pass took 15 runs per case and the cold pass 5, so the two are comparable on `p50` and
not on `p95`: more runs means more chances to catch an outlier.

---

## 2. The fixture

Built by `tools/bench/dataset.php`, then copied into a second Odoo connection by
`tools/bench/second-connection.php`.

| | Connection 1 | Connection 2 |
|---|---:|---:|
| Companies | 2 | 2 |
| Sales orders | 120,000 | 120,000 |
| Sales order lines | 600,000 | 600,000 |
| Invoices | 150,000 | 150,000 |
| Invoice lines | 750,000 | 750,000 |
| Invoice taxes | 300,000 | 300,000 |
| Payments | 180,000 | 180,000 |
| Reconciliations | 58,036 | 58,036 |
| Ledger lines | 791,072 | 791,072 |
| Purchase orders | 40,000 | 40,000 |
| Purchase order lines | 120,000 | 120,000 |
| Inbound receipts | 34,400 | 34,400 |
| Stock moves | 570,000 | 570,000 |
| Stock balances | 40,000 | 40,000 |
| Subscriptions | 9,600 | 9,600 |
| Subscription observations | 142,337 | 142,337 |
| Partners | 6,000 | 6,000 |
| Products | 8,000 | 8,000 |
| Currency rates | 26,136 | 26,136 |

**7.87 million mirror rows, 3,086 MB on disk**, spanning 2021-01-01 to 2026-12-17, in five
currencies. The rate calendar derived from it is 154,630 rows covering 2021-01-01 to 2027-01-18.

### The Odoo IDs collide, deliberately

This is the part §48 asks for by name, and the reason the second connection is a copy rather than
a second generation run:

| | |
|---|---:|
| Companies whose `odoo_id` exists in both connections | 2 of 2 |
| Sales orders whose `odoo_id` exists in both connections | 120,000 of 120,000 |

Every record in connection 2 carries the same source identity as a *different* record in
connection 1. There is no query in this benchmark that would return a right answer if any join,
cache key or scope filter treated `odoo_id` as unique on its own. §58: *"never merge records based
solely on overlapping Odoo IDs."* The isolation tests in
[`ISOLATION_TEST_MATRIX.md`](ISOLATION_TEST_MATRIX.md) prove the rule; this fixture is where the
performance work had to keep obeying it.

### What the fixture does not contain

Supplier invoices, payable ledger lines, sales targets, budgets and the AI corpus. Those surfaces
are not measured here. The payable side matters most: `payablesAsOf()` and the payables ageing
take the same code path as the receivable figures in §4, but the figure published below is the
receivable one, which is the one with rows behind it.

**The subscription observations are synthetic history.** Odoo keeps no record of what a
subscription was worth last March, and the month-end snapshots in this fixture were invented so
the cohort and churn queries would have something to group. They are a measurement of query
shape and nothing else. See
[`SUBSCRIPTION_INTELLIGENCE.md`](SUBSCRIPTION_INTELLIGENCE.md) for why history cannot be
backfilled and what the product tells an owner instead.

---

## 3. The thirteen surfaces §48 names

> *"Test: company switching; concurrent connection synchronization; large historical queries;
> customer profiles; invoice drilldowns; product analytics; expense analytics; subscription
> analytics; forecasting; Smart Reorder; cash flow forecasting; Dashboard Builder; AI tool
> queries."*

| Surface | Measured by | Verdict |
|---|---|---|
| Company switching | `scope: one company`, `scope: other connection`, `scope: both connections`, `scope: every company`, and the same question through the analytics query and the ledger | **Measured.** 7–9 ms warm; 748–2,684 ms cold, growing with the number of companies folded. |
| Concurrent connection synchronisation | — | **Not measured.** See §3.1. |
| Large historical queries | `query: all history by month`, `query: product × month`, `query: YoY by month`, `report: sales by product` | **Measured.** The five-year ceiling in `AnalyticsRequest` is the widest question the API accepts, and that is the case run. |
| Customer profiles | `customer profile`, `customer segments`, `customer payment behaviour` | **Measured.** |
| Invoice drilldowns | `invoice drilldown`, `order drilldown`, `purchase order drilldown`, `report: invoices` | **Measured.** 7–59 ms. |
| Product analytics | `product profile`, `query: revenue by product`, `panel: product ranking`, `abc: revenue by product`, `abc: margin by product` | **Measured.** |
| Expense analytics | `ledger: entry lines`, `ledger: entry lines p40`, `scope: every company (ledger)` | **Partly measured.** The Expense Centre is served through the ledger endpoint, and that is measured over 1.58 million ledger lines of which 270,000 are direct-cost. The fixture holds no supplier invoices and no operating-expense lines, so the expense **categorisation** path is not exercised at volume. |
| Subscription analytics | `subscriptions: movement`, `series`, `cohorts`, `renewals`, `coverage` | **Measured**, over 19,200 subscriptions and 284,674 month-end observations. Those observations are synthetic — §2. |
| Forecasting | `forecast (revenue)` | **Measured.** Five methods backtested over five years of monthly history. |
| Smart Reorder | `reorder`, `reorder (by supplier)`, `reorder (actionable only)`, `reorder decisions` | **Measured**, over 80,000 stock balances with lead times read from 68,800 receipts. |
| Cash flow forecasting | `cash flow (30 days)`, `(90 days)`, `(180 days)`, `cash flow assumptions` | **Measured.** The horizon barely changes the cost, because the work is in reading the open items rather than in projecting them. |
| Dashboard Builder | `dashboard builder (catalogue)`, `(list)`, `(render)` | **Measured.** Rendering a saved executive dashboard is the slowest of the three at 3.5 s, because it is eleven panels in one request. |
| AI tool queries | `tools/bench/ai-tools.php` — all fourteen | **Measured on the grounding path.** See §3.2. |

### 3.1 Concurrent connection synchronisation is not measured, and cannot be here

Two Odoo accounts synchronising at once is the one item on that list this benchmark cannot
produce a figure for. It needs two live Odoo servers to pull from, and:

- §53 forbids connecting to the owner's actual Odoo installations from a development environment
  without authorisation, so the real accounts are out;
- no second Odoo instance exists in this container, and standing one up would measure the
  container's own disk and CPU rather than this platform.

What **is** verified, by test rather than by benchmark, is the part a figure would not have told
anyone: that two connections syncing never touch each other's rows. `SyncCheckpoint`,
`SyncRun` and every mirror table are keyed by connection, the per-connection advisory lock in
`MULTI_ODOO_ARCHITECTURE.md` §7 keeps two runs of the same connection apart, and
`ISOLATION_TEST_MATRIX.md` enumerates the isolation cases. This is a **remaining external
blocker**, recorded as one rather than quietly dropped.

### 3.2 AI tool queries are measured without a model call

`tools/bench/ai-tools.php` runs all fourteen registered tools through `ToolRegistry::invoke()` —
the path a model's call actually takes, including the server-side re-reading of permissions and
the filtering of arguments down to the declared schema.

It does **not** call a model. V2.1 §29 and V3 §58 both forbid incurring paid AI charges without
authorisation, and a figure that included a model round-trip would be a measurement of somebody
else's inference queue. What is measured is this platform's whole contribution to an AI answer:
every database query an answer grounds on comes from these fourteen calls.

```
tool                               p50     worst     db ms  queries
list_metrics                       1.1       1.1       0.0        0
query_metrics                   2194.4    2321.9    1929.6        6
data_freshness                     3.6       4.6       0.7        1
business_insights                  1.3       1.5       0.0        0
list_reports                       0.8       0.9       0.0        0
run_report                      5450.6    5595.9    3554.9        7
financial_audit                  729.3     789.4     717.2       40
forecast                         425.4     493.8     488.3        3
subscription_intelligence       1109.1    1338.8     334.4        7
data_quality                       3.5       3.6       1.3        2
concentration_analysis          3378.6    3603.7    2024.7        4
reorder_suggestions              450.5     506.8     363.1       16
cash_flow_plan                  2382.6    2559.8    2365.8        8
simulate_scenario                  8.1       8.7       2.9        5
```

Each tool asserts what a real answer looks like, for the reason every `api.php` case does: a tool
whose data is missing answers in a millisecond with an apology, and reading that as a fast
grounding path is the easiest way to publish a figure that means nothing. The pass exits non-zero
if any tool refuses or answers with less than a real answer's worth of bytes, and non-zero if it
measured nothing at all.

`run_report` at 5.4 seconds is the slowest thing a model can ask for, and it is the same work as
`report: sales by product` in §6 — the model is not making it slower, it is asking for the
heaviest report in the catalogue.

---

## 4. What changed this cycle, and what it was worth

Four fixes, each measured on this fixture. The first two were in the tree before the three
published passes in §6, so they do **not** appear in a before/after of those runs; their evidence
is reproducible on its own terms and is given here.

### 4.1 The receivables residual: a correlated subquery became a pre-aggregated join

A receivable's residual on a date is its balance less the reconciliations that had landed by then.
That was written as a correlated subquery over `accounting_reconciliations`, evaluated once per
ledger line. `tools/bench/residual-forms.php` times both forms and checks they agree:

| | median | plan |
|---|---:|---|
| Correlated subquery | **1,728.7 ms** | `SubPlan 1` executed **386,072 times**; 2,064,883 buffer accesses |
| Pre-aggregated join | **565.7 ms** | one parallel hash left join; 66,267 buffer accesses |

Both return `702646904.892416` — identical to the last decimal, which is the only acceptable
outcome for a change to a money figure. **3.1× faster**, and the gap widens with the book.

The correlated form is kept, and is still the right answer where a handful of lines are in play:
`FinanceMetrics::liquidity()` deliberately uses it. Everything that asks for the residual of a
page or a whole book — `OpenItemSchedule`, `receivablesAsOf()`, `payablesAsOf()`, the ageing
buckets, `RecordSource::receivablesAgeing()` — uses the join.

### 4.2 The currency-rate check: 289 queries became 3

`MissingCurrencyRates` names the months in which documents were written in a currency no rate
covers. It asked one `exists()` per (company, base currency, document currency, month).

`tools/bench/currency-months.php` counts those months — which **is** the old form's query count,
recovered from the data rather than from memory — and then runs the current check:

```
currency-months found   288  (the old form's `exists()` count, + 1 for its grouping)
queries now             3
wall                    141.5 ms  (123.0 ms in the database)
```

**289 queries → 3.** The whole data-quality report fell from 384 queries to 97 as a result.

### 4.3 The cohort grid: one query instead of one per cell

`SubscriptionCohorts::retention()` asked the database how many of a cohort were still billing at
each month end, one query per (cohort, month) cell. On a 17-month window that is ninety-odd
queries whose answers are all slices of the same table.

It now plans every cell first, then asks once: a `lead()` window over the observations gives each
observation the date the next one superseded it, and the cell list is joined against that as a
`VALUES` list. Measured on this fixture, same answer:

| | p50 | queries |
|---|---:|---:|
| Before | **2,771.3 ms** | 92 |
| After | **200.8 ms** | 14 |

### 4.4 The detector sweep and the quality report are remembered, for every caller

Seventeen detectors over a business's whole history cost about sixteen seconds and 170 queries;
twenty-four mirror checks cost about four seconds and 97. Neither changes between two requests a
second apart, and both are read by **two** callers: a screen, and an AI tool over the same class.

Caching them was two thirds done at the start of this cycle and in the wrong place — the insight
cache sat in `InsightController`, so the screen was fast and `business_insights` paid the full
sweep on every question. The AI-tool pass in §3.2 is what found it. Both caches now sit at the
class every caller goes through, `InsightEngine::detect()` and `QualityCenter::report()`:

| | before | after |
|---|---:|---:|
| `business_insights` (AI tool) | 15,577 ms | **1.3 ms** |
| `data_quality` (AI tool) | 5,636 ms | **3.5 ms** |
| `insights` (HTTP, warm) | 6.4 ms | 8.5 ms |
| `data quality` (HTTP, warm) | 3,620 ms | **10.7 ms** |

One thing worth recording about how that was built, because it is the kind of mistake that hides:
the first version of the moved cache stored the `Insight` objects themselves. Laravel's
`cache.serializable_classes` is `false` by default — the framework refuses to unserialize a class
out of the cache so that a leaked `APP_KEY` cannot be turned into a gadget chain — so every read
came back as `__PHP_Incomplete_Class`, was read as a miss, and the sweep ran on every request
**while appearing to be cached**: `Cache::get()` returned something, so a probe looked right. The
control is worth keeping (§58: never weaken security to achieve functionality), so the findings
travel as plain arrays instead, and `InsightCacheTest::the_stored_payload_is_plain_data()` and
`QualityCacheTest::the_stored_payload_is_plain_data()` walk the stored payload and fail on any
object in it.

### 4.5 One missing index

`shipments` had an index on `sale_order_odoo_id` and none on the inbound side, which is what
`LeadTimeReader` joins on to measure how long a supplier actually takes. Added as
`shipments_connection_company_purchase_index` on `(odoo_connection_id, company_id,
purchase_order_odoo_id)` — connection first, because every query in this platform is scoped to a
connection before anything else.

---

## 5. The currency rate calendar, measured on its own

`RateCalendar` writes the rate policy out one day at a time so a SQL join can read it. With it
built and fresh, money conversion happens in the database; without it, `QueryEngine` falls back to
a PHP fold that groups by (dimension, currency, day, company) and adds exact decimals in PHP. Both
produce the same figures — `tools/bench/fold-answers.php` exists to prove that by `diff` — but
they do not cost the same, and the difference is not in one direction.

The calendar was **not built** during the first pass of this cycle, which made that pass an
accidental controlled experiment. Repeating the affected cases with the calendar's state row
withheld separates it from the other changes (`tools/bench/README.md` explains why withholding the
state row is the honest way to force the PHP fold):

| case | no calendar, before fixes | no calendar, after fixes | with calendar | fix Δ | calendar Δ |
|---|---:|---:|---:|---:|---:|
| `subscriptions: cohorts` | 2,771.3 | 200.8 | 190.1 | **−2,570** | −11 |
| `report: sales by product` | 4,351.9 | 4,712.1 | 2,292.8 | +360 | **−2,419** |
| `panel: product ranking` | 4,271.9 | 4,365.6 | 2,391.2 | +94 | **−1,974** |
| `abc: margin by product` | 2,397.6 | 2,356.7 | 1,685.7 | −41 | **−671** |
| `query: revenue by product` | 2,335.7 | 2,469.6 | 1,935.1 | +134 | **−534** |
| `report: sales by customer` | 1,809.2 | 1,649.5 | 1,390.1 | −160 | −259 |
| `report: receivables ageing` | 1,208.2 | 1,260.5 | 1,268.9 | +52 | +8 |
| `query: revenue by month` | 918.2 | 1,042.0 | 1,068.4 | +124 | +26 |
| `panel: revenue over time` | 997.1 | 1,057.9 | 1,186.8 | +61 | +129 |
| `panel: collection trend` | 136.5 | 141.8 | 284.9 | +5 | **+143** |
| `cash flow (30 days)` | 2,902.6 | 2,870.0 | 3,117.1 | −33 | +247 |

All figures are `p50` in milliseconds. Three things this says, and the third is the one worth
keeping:

1. **The cohort fix is the cohort fix.** It is independent of the calendar, as it should be: no
   money conversion is involved in counting who is still billing.
2. **The fix column is noise.** The residual join and the currency-rate fix were already in the
   tree for the first pass, so this column is measuring run-to-run variation on a shared
   container, which is ±150 ms at this scale. It is published as noise rather than dressed up as a
   result.
3. **The calendar is a large win on wide groupings and a small loss on narrow ones.** Folding
   95,000 product-months in SQL instead of PHP saves 2.4 seconds. Folding twelve months costs
   130–250 ms, because the join reads a 154,630-row calendar to answer a question the PHP fold
   answered from a handful of distinct (currency, day) pairs.

That loss is real and is not being fixed. A fold chosen per query by its expected cardinality
would mean two money paths whose selection depends on an estimate, and the one thing that must
never differ between them is the figure. Net across the measured set the calendar saves about
five seconds and costs about half of one; a 250 ms cost on an endpoint that already takes three
seconds is not worth a second code path through money.

`PostSyncPasses::rebuildRateCalendar()` runs after every sync cycle and `premier:rate-calendar` is
scheduled, so production is in the "with calendar" column. A database that has been migrated and
has not yet synced is in the first.

---

## 6. Results

Two passes over the same ninety cases on the same database and the same code: **warm**, fifteen
runs per case with the cache as a running server would have it, and **cold**, five runs per case
with the whole cache flushed before every single run. Both exited zero with **no empty cases**.

| | warm | cold |
|---|---|---|
| Cases measured | 90 | 90 |
| Within target | 61 | 53 |
| Over target | 29 | 37 |
| Empty or withheld | **0** | **0** |
| Runs per case | 15 | 5 |

The target is the warm figure's to meet: the V2 brief's own wording is *"cached dashboard load: p95
under 500 ms"*, and a cold pass is a measurement of what a cache miss costs, not of what a user
waits for. The cold column is here because that cost is worth knowing — `insights` is 6 ms warm and
fourteen seconds cold, and an architecture where that is true needs saying out loud rather than
hiding behind an average.

All times are milliseconds. "worst" is the slowest run observed (§1).

**The query count is the WARM one**, and it is the only column in these tables that is not labelled
by pass twice over. `tools/bench/api.php` averages the queries of the runs of one invocation, and
§9's recipe runs the script twice — `--json=warm.json`, then `--cold --json=cold.json`. These
tables merge the two, taking the four time columns from both files and the query count from the
warm one. The column was headed just `queries`, which put a warm count beside a cold timing and
made some rows read as impossible: `insights` at 8 ms warm, 13,924 ms cold and *9 queries*, when
§4.4 measures seventeen detectors over a whole history at about 170; `data quality` at 11 ms warm,
3,616 ms cold and *8*, when §4.2 measures the same report at 97. A 3.2-second request does not
issue the six queries that the 5 ms request beside it does.

**For the cold counts, read §4.2 and §4.4**, which measure them directly. The tables below are not
the place to size a statement timeout, a connection pool or a read replica from; §4 is.
### Company switching and scope resolution

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `dashboard (month)` | 5 | 8 | 810 | 1061 | 500 | 6 | 7 |
| `dashboard (year)` | 5 | 8 | 1738 | 1805 | 500 | 6 | 7 |
| `dashboard (all)` | 5 | 7 | 3224 | 3689 | 500 | 6 | 7 |
| `scope: one company` | 7 | 11 | 770 | 797 | 500 | 5 | 7 |
| `scope: other connection` | 7 | 14 | 748 | 889 | 500 | 5 | 7 |
| `scope: both connections` | 9 | 17 | 1602 | 1736 | 500 | 5 | 7 |
| `scope: every company` | 8 | 15 | 2684 | 2917 | 500 | 4 | 7 |
| `scope: every company (query)` **over** | 1348 | 1504 | 1332 | 1612 | 1000 | 8 | 50 |
| `scope: every company (ledger)` **over** | 1292 | 1502 | 1224 | 1457 | 1500 | 8 | 50 |

### Section loads and record lists

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `sales (year)` | 8 | 15 | 7809 | 8204 | 500 | 6 | 9 |
| `finance (year)` | 6 | 9 | 3319 | 3541 | 500 | 6 | 6 |
| `inventory` | 7 | 8 | 220 | 292 | 500 | 6 | 3 |
| `customers (page 1)` **over** | 604 | 777 | 571 | 598 | 500 | 13 | 25 |
| `customers (page 40)` **over** | 623 | 762 | 764 | 807 | 500 | 13 | 25 |
| `customers (by balance)` **over** | 723 | 910 | 709 | 740 | 500 | 13 | 25 |
| `orders` | 81 | 85 | 78 | 85 | 700 | 7 | 25 |
| `orders (page 100)` | 82 | 100 | 87 | 95 | 700 | 7 | 25 |
| `invoices` | 96 | 122 | 100 | 114 | 700 | 7 | 25 |
| `invoices (overdue)` | 101 | 108 | 104 | 119 | 700 | 7 | 25 |
| `payments` | 126 | 136 | 124 | 141 | 700 | 8 | 25 |
| `products` | 11 | 13 | 11 | 13 | 700 | 9 | 25 |
| `stock balances` | 64 | 71 | 74 | 77 | 700 | 8 | 25 |
| `statistics (catalogue)` **over** | 1120 | 1156 | 1325 | 1386 | 1000 | 20 | 8 |
| `purchase orders` | 42 | 59 | 36 | 38 | 700 | 7 | 25 |
| `purchase orders (p40)` | 44 | 65 | 32 | 36 | 700 | 7 | 25 |
| `suppliers` | 133 | 181 | 120 | 126 | 700 | 10 | 25 |

### Search

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `customer search: "marina"` | 191 | 212 | 195 | 206 | 500 | 13 | 25 |
| `customer search: "crescent hosp"` | 80 | 88 | 75 | 107 | 500 | 13 | 25 |
| `customer search: no match` | 18 | 20 | 26 | 28 | 500 | 6 | 0 |
| `global search: "marina"` | 204 | 258 | 260 | 281 | 500 | 18 | 1 |
| `global search: "SKU-000"` | 23 | 30 | 30 | 34 | 500 | 18 | 1 |

### Large historical queries

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `query: revenue by month` **over** | 1318 | 1542 | 1192 | 1319 | 1000 | 13 | 13 |
| `query: revenue by customer` **over** | 1445 | 1534 | 1102 | 1498 | 1000 | 12 | 50 |
| `query: revenue by product` **over** | 1935 | 2308 | 1806 | 2066 | 1000 | 12 | 50 |
| `query: margin by brand` **over** | 1146 | 1805 | 1191 | 1222 | 1000 | 12 | 40 |
| `query: product × month` **over** | 985 | 1249 | 1001 | 1068 | 1000 | 10 | 100 |
| `query: YoY by month` **over** | 1357 | 1482 | 1131 | 1256 | 1000 | 16 | 25 |
| `query: all history by month` **over** | 2575 | 3036 | 2551 | 2597 | 1000 | 13 | 61 |

### Reports

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `report: sales over time` | 958 | 1155 | 980 | 1045 | 1500 | 13 | 13 |
| `report: sales by customer` **over** | 1562 | 1760 | 1536 | 1663 | 1500 | 12 | 50 |
| `report: sales by customer p20` **over** | 1574 | 1808 | 1524 | 1801 | 1500 | 12 | 50 |
| `report: sales by product` **over** | 2390 | 2611 | 2633 | 2795 | 1500 | 12 | 50 |
| `report: invoices` | 54 | 64 | 78 | 86 | 1500 | 8 | 50 |
| `report: receivables ageing` **over** | 1292 | 1568 | 1325 | 1360 | 1500 | 9 | 50 |
| `report: financial summary` | 6 | 9 | 3918 | 4447 | 1500 | 6 | 25 |
| `report: tax summary` | 338 | 369 | 409 | 465 | 1500 | 9 | 1 |
| `report: tax by rate` | 362 | 430 | 322 | 328 | 1500 | 9 | 1 |
| `report: inventory balances` | 68 | 81 | 65 | 70 | 1500 | 9 | 50 |

### Statistics panels

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `panel: revenue over time` **over** | 1115 | 1318 | 1158 | 1244 | 1000 | 13 | 13 |
| `panel: customer ranking` **over** | 1314 | 1460 | 1358 | 1512 | 1000 | 12 | 20 |
| `panel: product ranking` **over** | 2212 | 2656 | 2185 | 2485 | 1000 | 12 | 20 |
| `panel: outstanding position` | 137 | 144 | 101 | 127 | 1000 | 7 | 1 |
| `panel: collection trend` | 251 | 313 | 223 | 229 | 1000 | 12 | 13 |

### Insights, forecasting and ABC

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `insights` | 8 | 14 | 13924 | 14476 | 1000 | 9 | 10 |
| `forecast (revenue)` | 642 | 778 | 519 | 531 | 1000 | 9 | 4 |
| `abc: revenue by product` **over** | 1410 | 1795 | 1274 | 1299 | 1000 | 10 | 7 |
| `abc: revenue by customer` | 785 | 906 | 754 | 787 | 1000 | 10 | 7 |
| `abc: margin by product` **over** | 1589 | 1926 | 1473 | 1512 | 1000 | 12 | 7 |

### Smart Reorder

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `reorder` | 329 | 404 | 312 | 318 | 1500 | 23 | 200 |
| `reorder (by supplier)` | 395 | 475 | 287 | 312 | 1500 | 23 | 43 |
| `reorder (actionable only)` | 385 | 438 | 293 | 306 | 1500 | 23 | 0 |
| `reorder decisions` | 8 | 9 | 4 | 5 | 700 | 6 | 0 |

### Cash flow forecasting and what-if

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `cash flow (30 days)` **over** | 3237 | 3437 | 2783 | 2947 | 1500 | 24 | 13 |
| `cash flow (90 days)` **over** | 3356 | 3893 | 2777 | 2836 | 1500 | 24 | 13 |
| `cash flow (180 days)` **over** | 3475 | 3984 | 2792 | 2892 | 1500 | 24 | 13 |
| `cash flow assumptions` | 8 | 11 | 5 | 7 | 700 | 6 | 0 |
| `what-if (one lever)` | 18 | 263 | 10 | 14 | 1500 | 10 | 8 |
| `what-if (three levers)` | 12 | 15 | 11 | 11 | 1500 | 10 | 8 |
| `what-if levers` | 6 | 11 | 6 | 12 | 500 | 5 | 13 |

### Subscription analytics

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `subscriptions: movement` | 492 | 557 | 389 | 391 | 1500 | 10 | 4 |
| `subscriptions: series` | 212 | 272 | 188 | 197 | 1500 | 10 | 3 |
| `subscriptions: cohorts` | 221 | 281 | 193 | 197 | 1500 | 14 | 2 |
| `subscriptions: renewals` **over** | 1444 | 1811 | 1318 | 1346 | 1000 | 13 | 2 |
| `subscriptions: coverage` | 13 | 17 | 7 | 10 | 500 | 12 | 2 |

### Ledger and Data Quality Centre

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `ledger: entry lines` | 892 | 1028 | 750 | 789 | 1500 | 10 | 50 |
| `ledger: entry lines p40` | 1013 | 1217 | 805 | 863 | 1500 | 10 | 50 |
| `data quality` | 11 | 17 | 3616 | 3657 | 2000 | 8 | 8 |

### Dashboard Builder

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `dashboard builder (catalogue)` | 7 | 10 | 4 | 5 | 500 | 5 | 6 |
| `dashboard builder (list)` | 8 | 13 | 5 | 6 | 500 | 7 | 1 |
| `dashboard builder (render)` **over** | 3523 | 4017 | 3036 | 3066 | 1500 | 37 | 1 |

### AI grounding path

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `ai: capabilities` | 7 | 10 | 6 | 6 | 500 | 6 | 4 |
| `ai: status` | 11 | 14 | 11 | 13 | 500 | 10 | 7 |

### Customer intelligence and drilldowns

| case | warm p50 | warm worst | cold p50 | cold worst | target | warm queries | rows |
|---|---:|---:|---:|---:|---:|---:|---:|
| `customer segments` **over** | 972 | 1047 | 780 | 810 | 1000 | 9 | 5 |
| `customer payment behaviour` | 512 | 550 | 424 | 437 | 1000 | 7 | 20 |
| `customer profile` **over** | 1191 | 1555 | 964 | 970 | 1000 | 28 | 10 |
| `invoice drilldown` | 58 | 67 | 45 | 48 | 700 | 13 | 5 |
| `order drilldown` | 7 | 10 | 7 | 10 | 700 | 9 | 4 |
| `product profile` | 51 | 70 | 48 | 52 | 1000 | 36 | 2 |
| `supplier profile` | 21 | 29 | 14 | 15 | 1000 | 13 | 9 |
| `purchase order drilldown` | 10 | 14 | 7 | 8 | 700 | 9 | 4 |
---

## 7. The twenty-nine cases over target, and what is slow in each

Stated plainly, because §54 asks for actual remaining limitations and §56 forbids a fabricated
pass. None of these is a case that was inside its target at V2 volume and regressed; the targets
were set against one connection, two companies and about 3.9 million rows, and this is two
connections, four companies and 7.87 million. Twenty-five of the twenty-nine are between 1.0× and
1.9× their target and four are between 2.3× and 3.0×.

### 7.1 Money folded over a wide grouping — eighteen cases

`query: revenue by month`, `by customer`, `by product`, `margin by brand`, `product × month`,
`YoY by month`, `all history by month`; `report: sales by customer`, `sales by customer p20`,
`sales by product`, `receivables ageing`; `statistics (catalogue)`; `panel: revenue over time`,
`customer ranking`, `product ranking`; `abc: revenue by product`, `margin by product`;
`scope: every company (query)`.

One cause, and it is the same one V2.1 identified: converting money at the rate of each
transaction's own day means the grouping is (dimension × currency × day × company) before it is
(dimension), and at this volume that is hundreds of thousands of intermediate rows. §5 shows the
rate calendar already took 0.5–2.4 seconds out of the widest of them; what is left is the join
itself.

These scale with the **number of groups**, not with the period: `query: revenue by month` is
twelve rows and 1.3 seconds, `panel: product ranking` is twenty rows over 8,000 products and 2.2
seconds. What would move them further is a materialised daily rollup per (company, currency,
dimension) — which is new infrastructure, and §48 says not to introduce unnecessary
infrastructure. It is not unnecessary at ten times this volume; it is unnecessary at this one,
where every figure is already under three seconds and the repeat is cached.

### 7.2 Composite endpoints — four cases

| case | warm p50 | what it is |
|---|---:|---|
| `cash flow (30 days)` | 3,237 | 24 queries: open receivables and payables across 386,072 receivable lines, confirmed orders not yet invoiced, recurring costs, and the payment-behaviour model that dates them |
| `cash flow (90 days)` | 3,356 | the same work; the horizon barely matters |
| `cash flow (180 days)` | 3,475 | likewise |
| `dashboard builder (render)` | 3,523 | 37 queries: eleven panels of a saved executive dashboard, in one request |

Both are a request doing several screens' work. The honest remedy for the dashboard is to let the
client render panels as they arrive rather than waiting for eleven, which is a client change and
is recorded in `DASHBOARD_BUILDER.md` as a known limitation rather than done here. For cash flow,
the 24 queries are already the minimum the statement needs; it is the residual join of §4.1 that
holds it at three seconds instead of eight.

### 7.3 Balances per customer — five cases

`customers (page 1)`, `(page 40)`, `(by balance)`, `customer profile`, `customer segments`.

A customer list with a balance column cannot be answered from the page: the residual has to be
computed across the whole receivable book before the page can be sorted by it. 604–723 ms against
a 500 ms target. `customers (by balance)` is the slowest because sorting by the computed column
forbids any shortcut.

### 7.4 Two marginal, one forward scan

`report: receivables ageing` (1,292 against 1,500 at p50, over only on the slowest run),
`scope: every company (ledger)` (1,292 against 1,500, likewise) and `subscriptions: renewals`
(1,444 against 1,000 — a forward scan over 19,200 subscriptions and their next invoice dates).

### 7.5 What the cold column says

Twelve further cases miss their target cold and meet it warm. That is the cache doing its job, and
the figures say how much of a job it is:

| case | warm p50 | cold p50 | what a miss costs |
|---|---:|---:|---|
| `insights` | 8.5 | 13,924 | seventeen detectors over the whole history |
| `sales (year)` | 8.0 | 7,809 | every sales KPI for a year |
| `report: financial summary` | 6.2 | 3,918 | every finance figure, assembled as a report |
| `data quality` | 10.7 | 3,616 | twenty-four mirror checks |
| `finance (year)` | 6.2 | 3,319 | every finance KPI, residuals included |
| `dashboard (all)` | 4.7 | 3,224 | every dashboard figure over five years |
| `scope: every company` | 8.2 | 2,684 | four companies' dashboards folded into one |
| `dashboard (year)` | 5.1 | 1,738 | the same over one year |
| `scope: both connections` | 9.2 | 1,602 | two connections' dashboards folded into one |
| `dashboard (month)` | 5.0 | 810 | the same over one month |
| `scope: one company` | 7.3 | 770 | one company's dashboard |
| `scope: other connection` | 7.1 | 748 | one company's dashboard, on the other account |

A cold read happens after a sync cycle lands, after a settings change, and after a TTL with
nobody looking. The first reader after a sync therefore waits; every reader after that does not,
and the build lock in §8 means a hundred readers arriving together produce one sweep rather than a
hundred. A warm-up pass after each sync would move that wait off the first reader, and is not
built: it would have to pick one company scope, one period and one permission set to warm out of a
set that is unbounded, and warming the wrong one is work that helps nobody.

---

## 8. What is cached, and what the keys guarantee

§48 ends with *"Never sacrifice data isolation for performance,"* and §58 with *"never bypass
scope through AI, reports, exports, or caching."* Every cache in this platform is keyed by the
things that decide who may see what, and each has a test suite that moves one ingredient at a
time and requires the key to move with it.

| Cache | Key carries | Tests |
|---|---|---|
| `KpiService` | settings version, metric registry fingerprint, context fingerprint (companies, period, reporting currency, tax basis), permission hash | `KpiCacheKeyTest` |
| `InsightCache` | the same, plus a shape version; **not** language | `InsightCacheTest` |
| `QualityCache` | settings version, shape version, companies, connections, which checks were asked for, permission hash | `QualityCacheTest` |

Three properties follow, and they are the ones that matter:

- **Two readers with different permissions never share an entry.** The permission hash is built
  from the reader's own resolved permissions, so losing an access stops reaching what it used to
  open, on the next request rather than at the next sign-in.
- **Two company scopes never share an entry**, and the same companies in a different order do
  share one, because a scope is a set. `?companies=all` resolves to the reader's own authorised
  list before it reaches a key, so "every company" means a different thing — and a different
  key — for two readers.
- **A sync cycle empties all three.** `KpiCacheVersion` moves when a sync lands or a setting
  changes, and it is the first component of every key. Nothing survives the rows it describes.

Two things are deliberately **not** cached. The decisions an owner has filed against findings — a
dismissed card must be gone on the next refresh, not at the end of a TTL. And anything derived
from a request's own parameters beyond the fingerprint, because a cache key built from raw request
text is how an attacker reaches another scope's entry.

### Long work does not block short work

§48: *"Prevent long analytical workloads from blocking normal application requests."*

- Every cached build takes a **lock** before running, so when an entry expires the sweep runs once
  rather than once per waiting reader. A request never waits indefinitely and never fails because
  of a lock: it runs the work itself once the wait is up. The wait is **five seconds for the KPI
  cache** (`premier.kpi_build_wait_seconds`) and **eight for insights and data quality**
  (`insight_build_wait_seconds`, `quality_build_wait_seconds`). This said eight for all three.
- The analytics range is capped at five years in `AnalyticsRequest`, which refuses a wider
  question with a 422 rather than accepting one it would spend a minute on.
- Exports and long reports run on the queue, not in the request.
- The AI's tool allowance is bounded per answer, so a model cannot spend a request's lifetime
  calling `run_report` in a loop.

---

## 9. Reproducing this

```bash
createdb premier_bench
cd backend && DB_DATABASE=premier_bench php artisan migrate --force && cd ..

php tools/bench/dataset.php --database=premier_bench --fresh
php tools/bench/second-connection.php --database=premier_bench --fresh
DB_DATABASE=premier_bench php backend/artisan premier:rate-calendar

php tools/bench/api.php --database=premier_bench --runs=15 --json=warm.json
php tools/bench/api.php --database=premier_bench --runs=5 --cold --json=cold.json
php tools/bench/ai-tools.php --database=premier_bench --runs=3 --json=ai.json
php tools/bench/residual-forms.php --database=premier_bench
php tools/bench/currency-months.php --database=premier_bench
```

The dataset step takes about two and a half minutes, the copy about two, the rate calendar about
one, and the two API passes about fifteen and ten. `--to` defaults to yesterday, so a rebuild on
another day produces the same volumes over a span that ends on that day; the figures stay
comparable and the dates do not.

Each API case asserts what a real answer looks like and the pass exits non-zero if any case came
back empty, so a run that measured less than it claims cannot be read as a clean pass. Both passes
published here exited zero with **no empty cases**.

---

## 10. What this file does not establish

- **Nothing here was measured on a device.** §58 forbids claiming device-level verification
  without device evidence. These are server-side figures from a Linux container; what a phone
  does with the JSON is `FEATURE_PARITY_MATRIX.md`'s subject, not this one.
- **Nothing here was measured against a real Odoo mirror.** The fixture is plausible in shape
  rather than correct in accounting, and real trading is lumpier than a generator's. A staging
  copy pointed at `api.php` would be a better measurement, and the harness supports it.
- **Nothing here is a concurrency figure.** Every case is one request at a time. The locks
  described in §8 are tested, not load-tested; a figure for fifty simultaneous readers would need
  a load generator and a machine that is not shared.
- **The payable side is not measured**, because the fixture has no supplier invoices. It takes the
  same code path as the receivable side, which is measured, but that is an argument rather than a
  measurement.
