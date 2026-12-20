# Performance at production volume

§50 of the V2 brief · 2026-12-15 · branch `claude/affectionate-cray-1vk336`.

PostgreSQL 16.15 · Redis 7.0.15 · PHP 8.3.6 with `bcmath` and `opcache` · Laravel 13.46.

This document answers §50: *"Measure actual results. Document dataset size, environment, cache
state, and test methodology. Do not fabricate performance scores."* It replaces nothing in
`docs/audit/DATABASE_PERFORMANCE_AUDIT.md`, which measured the same product against the demo
dataset in cycle 1 and said so plainly; that document's closing sentence — *"this product is
fast on a small dataset, and the margins are wide enough that it will probably be fast on a
larger one"* — is the question this one settles. The answer is: partly.

Twelve of forty-three measured cases miss their target, three more cannot be answered at all at
this volume, and the cause of eleven of the twelve is one thing, named in §4 below.

> **Superseded in part.** Everything measured here predates the V2.1 conversion work. The three
> unanswerable cases now answer; of the cases over target, eleven are between 2% and 42% faster
> and two are slower; and the root cause §4 names is no longer the dominant one. (The count of
> misses is thirteen there rather than twelve here: the container was replaced mid-cycle onto a
> slower host, which is why that document measures its own before column rather than citing this
> one.) The current figures, measured case by
> case on one machine state, are in **`docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`**. This document is
> kept because its method, its ruled-out levers and its statement-level breakdowns are still the
> reasoning behind that one; where the two disagree, the later measurement wins.

---

## 1. The dataset

A generated mirror at production volume, built by `tools/bench/dataset.php`, in a database
called `premier_bench`. **1,209 MB on disk. All 76 tables analysed.** Row counts from
`pg_class.reltuples` after `vacuum analyze`:

| Table | Rows |
|---|---|
| `accounting_entry_lines` | 790,848 |
| `invoice_items` | 750,000 |
| `sales_order_items` | 600,000 |
| `invoice_taxes` | 300,000 |
| `payments` | 180,000 |
| `invoices` | 150,000 |
| `sales_orders` | 120,000 |
| `accounting_reconciliations` | 57,924 |
| `inventory_balances` | 40,000 |
| `currency_rates` | 26,100 |
| `products` | 8,000 |
| `partners` | 6,000 |

Plus the small reference tables: 60 categories, 40 brands, 28 sync checkpoints, 20 locations,
12 accounts, 5 currencies, 4 journals, 2 companies, 1 connection.

Five years of trading, **2021-01-01 to 2025-12-29**, across two companies. 20% of documents are
in a foreign currency by design, because the currency fold is the thing most likely to be the
cost and a mirror where everything is in one currency would hide it.

**What the fixture guarantees.** Every posted customer document carries five balancing ledger
lines, so an accounting entry adds to zero. Reconciliations pair invoices with receipts, and a
settlement pass recomputes `amount_residual_signed` and `payment_state` from what was actually
applied, so residual-as-of queries have real work to do. Exchange rates exist for every day of
the span.

**What it is not.** It is not the owner's data. It has the right *volume* and a plausible
*shape*; it does not have real seasonality, real customer concentration, or the real
distribution of document sizes. `OWN-04` is still the only thing that reconciles a figure
against the owner's own reports. A plan read against generated statistics is a real plan read
against statistics that are not the owner's.

---

## 2. Environment and method

Measured on this container: 4 cores, 15 GB RAM, everything on one machine — application,
PostgreSQL and Redis. That is not a deployment topology and the numbers would move on one.

PostgreSQL at its defaults as the container ships them: `shared_buffers` 128 MB, `work_mem`
4 MB, `effective_cache_size` 4 GB, `max_parallel_workers_per_gather` 2, `random_page_cost` 4.

`php8.3-bcmath` was installed into this container so that it matches the deployment image —
`infrastructure/Dockerfile:44` builds `bcmath` and `.github/workflows/ci.yml` installs it.
`brick/math` therefore selects `BcMathCalculator`, confirmed through
`Brick\Math\Internal\CalculatorRegistry`. This matters: the decimal fold is about 27% faster
with it than without, and the cycle-1 audit was taken on a container that did not have it, so
the two sets of figures are not drawn from the same arithmetic.

**The harness** is `tools/bench/api.php`. It drives real HTTP requests in-process through
`Illuminate\Contracts\Http\Kernel` with a Sanctum bearer token — the whole middleware stack,
authorization, serialization and all — and between runs calls `forgetScopedInstances()` and
`Auth::forgetGuards()` so that no request is served warm state belonging to the one before it.
Rate limiters are replaced with `Limit::none()` **inside the script only**, so that twenty-five
consecutive runs do not measure the throttle.

Each case declares what a correct answer looks like: how many figures must come back available,
or how many rows. **A case that cannot clear that bar prints `EMPTY` and is withheld rather
than timed**, because the time taken to produce nothing is not a performance figure. Three
cases are withheld on that rule and they are the subject of §5.

**Cache state: warm.** Twenty-five runs per case, the first discarded. Where a response is
cached the figure is a cached figure, and §6 says which surfaces those are — fewer than the
brief's wording assumes.

---

## 3. Against §50's targets

**43 cases measured, 12 over target, 3 withheld.** Twenty-five runs each, warm cache, milliseconds.
`n` is the number of SQL statements the request issued.

### Dashboards — target 500 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| dashboard (this month) | 4.1 | 5.3 | 5.5 | 4 | |
| dashboard (one year) | 4.0 | 5.8 | 6.2 | 4 | |
| dashboard (all history) | 3.7 | 6.1 | 7.5 | 4 | |
| sales (one year) | 3.3 | 4.0 | 5.1 | 4 | |
| finance (one year) | 4.0 | 6.3 | 12.9 | 4 | |
| inventory | 4.6 | 5.7 | 6.0 | 4 | |

**Met, by a factor of roughly 80.** These are served from cache; §6 is about what that does and
does not cover, and the uncached figures are below.

### Analytical queries — target 1,000 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| revenue by month | 793.5 | 924.7 | 997.0 | 10 | |
| revenue by customer | 1,315.0 | **1,495.3** | 1,641.2 | 10 | over |
| revenue by product | — | — | — | — | **refused** |
| margin by brand | 1,369.6 | **1,557.2** | 1,684.9 | 10 | over |
| product × month | 1,477.9 | **1,989.9** | 2,126.4 | 8 | over |
| year on year, by month | 873.6 | **1,028.1** | 1,071.3 | 12 | over |
| all five years, by month | 1,829.6 | **2,241.8** | 2,352.6 | 10 | over |

One of six met. The one that passes is the one with the fewest fold cells.

### Reports — target 1,500 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| sales over time | 845.0 | 973.8 | 1,078.7 | 10 | |
| sales by customer | 2,197.0 | **2,680.7** | 2,805.6 | 10 | over |
| sales by customer, page 20 | 2,054.5 | **2,838.4** | 3,430.9 | 10 | over |
| sales by product | — | — | — | — | **refused** |
| invoices | 53.5 | 62.2 | 63.4 | 6 | |
| receivables ageing | 749.6 | 1,002.8 | 1,021.6 | 7 | |
| financial summary | 9.1 | 10.7 | 13.6 | 4 | |
| tax summary | 365.6 | 395.9 | 403.5 | 9 | |
| tax by rate | 351.8 | 453.1 | 486.1 | 9 | |
| inventory balances | 63.3 | 98.8 | 100.8 | 6 | |

Six of eight met. Paging deeper costs nothing — page 20 is the same price as page 1, which is
what §9's "sorting must occur across the entire filtered dataset" implies and confirms.

### Search — target 500 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| customer search, "marina" | 147.0 | 192.8 | 195.9 | 10 | |
| customer search, "crescent hosp" | 50.6 | 59.7 | 59.9 | 10 | |
| customer search, no match | 22.4 | 33.8 | 35.4 | 4 | |
| global search, "marina" | 327.1 | 363.6 | 370.6 | 15 | |
| global search, "SKU-000" | 269.7 | 305.9 | 324.9 | 15 | |

**Met.** Global search is the one to watch — see §9.

### Lists — target 700 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| orders | 67.6 | 78.3 | 84.1 | 5 | |
| orders, page 100 | 76.1 | 84.2 | 84.3 | 5 | |
| invoices | 87.8 | 99.8 | 102.0 | 5 | |
| invoices, overdue | 99.9 | 122.1 | 123.5 | 5 | |
| payments | 118.5 | 128.0 | 130.0 | 6 | |
| products | 11.7 | 14.4 | 14.6 | 6 | |
| stock balances | 104.6 | 107.0 | 107.4 | 5 | |

**Met.** Page 100 costs what page 1 costs.

### The customer list — target 500 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| customers, page 1 | 1,161.8 | **1,347.6** | 1,354.7 | 10 | over |
| customers, page 40 | 1,114.3 | **1,325.1** | 1,365.7 | 10 | over |
| customers, by balance | 2,393.0 | **3,159.4** | 3,189.5 | 10 | over |

All three over, and this one is 85% PHP: of 996.8 ms in a profiled run, 149.9 ms was SQL and
847.0 ms was the fold. §9 requires sorting across the whole filtered dataset rather than the
current page, so all ~5,700 customer identities are converted and folded before the top 25 are
cut. The requirement is right; the implementation pays for it one cell at a time.

### Statistics Centre — target 1,000 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| catalogue | 570.0 | 675.2 | 712.6 | 11 | |
| panel: revenue over time | 780.9 | 877.2 | 881.8 | 10 | |
| panel: customer ranking | 1,824.4 | **2,057.3** | 2,117.5 | 10 | over |
| panel: product ranking | — | — | — | — | **refused** |
| panel: outstanding position | 73.6 | 92.0 | 99.7 | 5 | |
| panel: collection trend | 135.8 | 153.0 | 157.4 | 9 | |

### Insights and forecasting — target 1,000 ms

| Case | p50 | p95 | max | n | |
|---|---|---|---|---|---|
| insights | 3,788.2 | **4,340.7** | 4,387.5 | 24 | over |
| forecast (revenue) | 477.3 | 602.1 | 614.4 | 6 | |

Insights was 6,427.7 ms at p95 over 40 statements before the fixes in §7.3; it is the one
over-target case that is **not** the currency fold. Its remaining cost is two aggregations over
`accounting_entry_lines` for the receivables residual-as-of position, at 971 ms and 822 ms in a
profiled run — 1.8 seconds of the 3.3 seconds of SQL the request issues.

### The uncached dashboard

Measured separately with the cache flushed before every run, because it is the honest answer to
"what does this cost when the cache is cold", and §50's target is explicitly the cached figure:

| Case | p50 | p95 | max | n |
|---|---|---|---|---|
| dashboard (this month) | 1,209.2 | 1,539.9 | 1,591.8 | 39 |
| dashboard (one year) | 1,954.5 | 2,546.8 | 2,672.9 | 39 |
| dashboard (all history) | 2,638.9 | 3,311.7 | 3,450.3 | 37 |

**The first person to open the dashboard after a sync waits one and a half to three and a half
seconds.** That is not a §50 miss — the target names the cached load — but it is the figure the
owner will actually feel each morning, and it is recorded here rather than left out because the
cached number looks better.

### Where one slow request's time goes

`analytics/query?metrics[]=revenue&dimensions[]=customer`, one year, 50 rows, profiled statement
by statement in a single run (so faster than the p50 above, which is the point of comparison for
the proportions, not the total):

| Stage | ms |
|---|---|
| Grouped aggregation, 50 rows out of 37,813 scanned | 256.7 |
| The same period again without the grouping, for the totals row | 227.7 |
| Currency existence probes (2) | 5.4 |
| Authorization and scope (4 statements) | 2.4 |
| **SQL total** | **492.2** |
| **PHP — the decimal fold** | **463.5 (48%)** |
| **Request total** | **955.7** |


---

## 4. Why eleven of the twelve misses are one defect

Money in the fact tables is stored in the currency the document was written in. A figure
reported in one currency therefore has to be converted, and the conversion is per **cell** —
per (group, currency, day, company) combination — because the rate is a daily rate and the
company is part of the scope. Each cell is one exact-decimal conversion performed in PHP by
`CurrencyConverter`, and the count of cells is set by the *grouping*, not by the number of rows
the caller asked for.

A ranking of fifty customers over one year is not fifty conversions. It is one per customer,
per currency that customer traded in, per day they traded, per company — measured on this
dataset, **22,688 cells to return 50 rows**.

| Question | Fold cells | Outcome |
|---|---|---|
| revenue by product, one year | **113,440** | refused — `result_too_large` |
| revenue by customer, one year | 22,688 | over target |
| margin by brand, one year | 18,150 | over target |
| revenue by month, all five years | 7,296 | over target (also scan-bound: 600 k rows) |

§3's last table breaks one such request down statement by statement: **nearly half of a slow
analytical request is arithmetic performed one cell at a time in PHP** — 463.5 ms of 955.7 ms,
against 492.2 ms of SQL.

**The remedy, and what became of it. Superseded — this was done.** The fix is to push conversion
into SQL by joining the rate table and converting in the aggregate, which is exactly §8's
"Currency Conversion Engine". This section used to say it had been deliberately not attempted,
and gave the reason: §59 forbids duplicate financial calculation engines, and a SQL conversion
path is a second implementation of `CurrencyConverter`'s semantics — its 31-day rate tolerance,
its "how many units buy one unit of base" direction — both easy to get subtly wrong and then
wrong *silently*, in money.

It was attempted in the V2.1 cycle, with the equivalence test written first, and it shipped:
`App\Domain\Intelligence\SqlMoneyFold` joins the day-by-day calendar built by
`App\Domain\Money\RateCalendar` and converts with the `premier_convert_money` SQL function,
falling back to the PHP fold whenever the calendar does not describe the rate table. The two
paths are compared figure by figure in `backend/tests/Feature/Intelligence/SqlFoldEquivalenceTest.php`
and `backend/tests/Feature/Money/SqlConversionEquivalenceTest.php`, and at benchmark volume their
answers are byte-identical. The three refused functions below now answer.

**Read `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md` for the current figures.** Everything in this
document predates that change. Every case was re-measured there on one machine state: of the
thirteen that missed their targets, eleven are faster (by 2% to 42%) and two are slower, and
**none of them crossed into its target** — the per-cell conversion named here was the reason they
could not answer, and is no longer the reason they are slow. That is now four separate
aggregations over the same fact rows, measured statement by statement in that document's §5.

**What was ruled out.** `work_mem` is not the lever it looks like. At 4 MB the plan is a
parallel Sort + GroupAggregate with a 4.2 MB external merge per worker; at 64 MB it becomes a
single-batch HashAggregate and **loses parallelism, running slower**: 209.9 ms at 4 MB, 376.2 ms
at 16 MB, 337.7 ms at 64 MB of execution time on the same statement. No change was made. The
date filter is already sargable (`f.order_date >= ? and f.order_date < ?`, not an expression), so
the index on `(company_id, order_date)` is used; the row estimate is honest (47,114 estimated
against 37,813 actual).

---

## 5. Three answers the product refuses at this volume

`query: revenue by product`, `report: sales by product` and `panel: product ranking` return no
rows. They are not slow — they are **refused**, with `result_too_large`, because folding a
product-dimensioned year needs 113,440 cells against a `MAX_FOLD_ROWS` ceiling of 100,000.

The refusal is the honest behaviour and the ceiling is doing its job: it exists so that a
request cannot quietly consume the machine, and §19's rule that a report with unsupported data
must state its limitation rather than fake one is being obeyed. But §9 makes product rankings
mandatory, and *"ranked by revenue, units, orders, profit, margin, customer count, growth,
decline, returns, slow-moving"* is not satisfied by a refusal.

**This is a functional gap at production volume, not merely a slow path.** It is the same root
cause as §4 and the same fix closed it. Raising `MAX_FOLD_ROWS` would have traded an honest
refusal for an unbounded request, which is worse, so it was not raised — it is still 100,000 and
still enforced, and the fast path simply does not reach it.

**Closed in V2.1.** All three answer at this volume:
`query: revenue by product` 2,118.9 ms, `report: sales by product` 3,256.3 ms,
`panel: product ranking` 2,916.1 ms — over their targets, with complete and correct results, and
the reasons are published case by case in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md` §4 and §6.

---

## 6. What is actually cached, and what is not

§50's first target is the **cached** dashboard, and the dashboard meets it with room to spare.
But the brief's phrasing invites an assumption worth correcting: most analytical surfaces in
this product are not cached at all.

| Surface | Cached | Warm p95 | Statements per request |
|---|---|---|---|
| Dashboard, sales, finance, inventory | yes | 4–9 ms | 4 |
| Statistics Centre panels | **no** | 175–2,065 ms | 7–10 |
| Analytics queries | **no** | 925–2,082 ms | 8–12 |
| Reports | **no** | 70–2,280 ms | 6–10 |
| Insights | **no** | 4,341 ms | 24 |

Measured directly, the same panel requested four times in one process: `company_trend` runs
816–1,069 ms every time, `customer_ranking` 1,653–2,012 ms every time, 10 statements each. No
request is cheaper than the first.

That is a defensible design — a figure served from cache is a figure that may be stale, and this
product is careful about freshness — but it means the 500 ms target is met by the four surfaces
that have a cache, and the Statistics Centre is paying full price on every view. **If a cache is
the intended answer for the panels, it is not built.**

---

## 7. What the measurement found and what was fixed

Five defects were found by measuring and fixed in this pass. Each is stated with what it
measured before and after, and one of them includes a correction to a figure reported earlier in
this work.

### 7.1 The engine asked the database how many groups there would be

`QueryEngine` ran a `groupCount()` aggregation before each read, to decide whether the result
would exceed its ceilings. Aggregating three million rows to count the result and then
aggregating them again to produce it cost about a second per request. The ceilings are now
enforced on the reads themselves with `LIMIT ceiling + 1`, which answers the same question from
the rows that come back. The dead method was removed rather than left behind.

### 7.2 The currency probe read every row to find out which currencies existed

`MoneyAggregator::needsConversion()` ran `select distinct … limit 5`. A `DISTINCT` has to see
every row before it knows which codes it has, and the engine asks twice per request. Rewritten
as an existence test — `upper(btrim(coalesce(col, ''))) <> ?` — so that casing, padding and a
null code stay folded together exactly as the old PHP loop folded them.

**Measured: 114.7 ms + 102.9 ms per request → 2.4 ms + 3.2 ms.**

### 7.3 The engine computed its totals row by asking the same question twice

This was the large one, and it was found only because an earlier claim did not reproduce.

A totals row is the same question asked without the grouping. `QueryEngine::run()` computed it
by calling `runSource()` a second time with no dimensions and no grain — so for a query that had
no grouping *to begin with*, the two calls issued a byte-identical statement and the engine paid
twice for one answer. On this dataset that was 210 ms, and the insights screen paid it for every
ungrouped figure its six detectors asked for.

Two callers made it worse by asking for a totals row they never read: `Reading::ranking()` and
the `AnomalousPeriod` detector, the latter by simply not passing the flag — `withTotals` defaults
to **true**, so a caller that forgets pays for a full extra aggregation. Both now say what they
want. A third, `ProductStanding`, passed `'with_totals' => true`, a key that is read nowhere;
the behaviour was right by accident, through the default, and the key is now spelled as the
contract spells it.

**Measured on `/api/v1/insights`, one year:**

| | Statements | Distinct | SQL | Repeated work |
|---|---|---|---|---|
| Before | 40 | 20 | 4,151.5 ms | 33% |
| Reusing the computed row | 28 | 20 | 3,468.5 ms | 13% |
| Plus the two callers | **24** | 20 | **3,327.7 ms** | **0%** |

`tests/Feature/Intelligence/QueryTotalsTest.php` pins both halves: that the statement count stops
doubling, and — the half that matters — that a totals row is still the whole period when the
answer is grouped, paged or cut to a time axis. A totals row that quietly became "the biggest
group" or "this page" would be a wrong figure on every screen that shows one. Reverting the
reuse fails exactly one of the seven and the others still pass, which is the shape it should be.

### 7.4 Correction: the insight memo saves two statements, not thirty-two

Earlier in this work I reported that a request-scoped memo on `Reading` took the insights
endpoint from 44 statements to 12, and that 41% of its SQL time was the same question asked
again. **That figure does not reproduce and should not be used.** Measured properly, by turning
the memo's lookups off and running the same request: **26 statements without it, 24 with it**,
and the SQL totals inside run-to-run noise of each other.

The duplication was real but it was almost all *inside* one call — the rows/totals pair of
§7.3 — which a memo across callers cannot see. The memo is kept because it is correct, tested,
and guarantees that a detector added later cannot make the screen pay twice for a figure already on
the page; it is not kept because of a large measured saving, and the docblock now says so.

The same memo on `MoneyAggregator` does earn its place: the uncached dashboard goes from 48
statements to 39.

### 7.5 An oversized export answered "something went wrong on our side"

Asking for every invoice of five years — 135,000 rows against a ceiling of 100,000 — threw a
`RuntimeException` and rendered as HTTP 500. The reader's request is the thing that needs
changing and the sentence saying so is the whole value of the answer, so it is now
`UnprocessableEntityHttpException`: **HTTP 422, "The report has 135000 rows, above the 100000 row
limit. Narrow the date range."** Verified at full volume — both the CSV and the XLSX case now
answer 422.

**Still open, deliberately.** The ceiling is checked *after* the file has been written. The
refusal costs the full generation time and the full disk write before deleting the file:
**38,953 ms for the CSV, 49,092 ms for the XLSX**. Counting the rows before writing them is the
right fix and it is not in this pass.

---

## 8. Exports

Measured at full volume with `audit2/bench-export.php`, six reports over two spans. **That harness was never committed**, so these figures cannot be reproduced from this repository as it stands — they are reported as measured, and the §10 verdict they feed is stated on that basis:

| Export | Format | Span | ms | Rows |
|---|---|---|---|---|
| invoices | csv | one year | 4,461 | 26,866 |
| invoices | xlsx | one year | 6,424 | 26,866 |
| sales by customer | csv | one year | 20,204 | 5,400 |
| sales by customer | xlsx | one year | 22,705 | 5,400 |
| sales over time | pdf | one year | 1,371 | 12 |
| financial summary | pdf | one year | 3,244 | 26 |
| invoices | csv | all history | 38,953 | **refused, 422** |
| invoices | xlsx | all history | 49,092 | **refused, 422** |
| sales by customer | csv | all history | 2,436 | 0 |
| sales by customer | xlsx | all history | 2,062 | 0 |
| sales over time | pdf | all history | 2,597 | 20 |
| financial summary | pdf | all history | 3,704 | 26 |

**§50's "non-blocking long report execution" is not satisfied.** Exports are generated
synchronously inside the HTTP request: `ExportController::store` calls `$runner->run(...)`, and
`app/Jobs/` contains no export job — only `RunOdooSyncCycle`, `RunPostSyncPasses`,
`SendPushNotification` and `SyncOdooStep`. A reader asking for a year of invoices as a
spreadsheet holds a request open for 22 seconds. This is measured, not inferred.

Downloads are fine: `ExportController::download` streams, so §22's "use streaming or disk-based
downloads, do not buffer large files entirely in memory" holds on the way out.

The two "all history, 0 rows" rows for sales-by-customer are the §5 refusal reaching the export
path, and they show it degrading correctly — an empty file rather than a wrong one.

---

## 9. The three index findings this measurement was supposed to settle

Cycle 1 accepted `DB-11`, `DB-12` and `DB-13` at P3 with the reopening condition written down:
*"once the mirror holds the owner's real volumes: re-run the benchmark, read the plans, and then
decide all three together."* This mirror holds production **volume** but not the owner's data, so
the condition is half met. What the plans now say:

**DB-13 — global search is six `ILIKE '%term%'` sequential scans.** On the demo dataset this was
27.7 ms at p95 against a 500 ms target, a margin of 18×. At production volume it is **375–393 ms
at p95 — a margin of about 1.3×.** It still passes. It is one dataset growth away from not
passing, and this is the measured answer the finding was waiting for: `pg_trgm` on the searched
columns is now a justified index rather than a guessed one. It is not added in this pass, because
adding it is a migration and this pass is a measurement; it should be the first thing done when
the next index change is made.

**DB-11 and DB-12** are unchanged by this measurement: the plans read here are generated-data
plans, and whether four specific indexes are unused and whether `(company_id, removed_at)`
deserves to be composite are both questions about the owner's access patterns, not about volume
alone. They stay accepted.

---

## 10. What §50 asks for, and what is answered

| §50 requirement | Status | Evidence |
|---|---|---|
| Cached dashboard p95 < 500 ms | **met** | §3, 4–9 ms |
| Common analytical query p95 < 1 s | **partly** | 1 of 6 cases met; §4 |
| Paginated report p95 < 1.5 s | **partly** | 6 of 8 cases met; §3 |
| Customer search p95 < 500 ms | **met** | §3, 28–182 ms |
| Responsive metric switching | **measured as the query** | a metric switch re-issues one analytics query; §4 applies |
| No full-page reload for report changes | **yes, not timed** | the SPA re-fetches; not a latency measurement |
| Non-blocking long report execution | **not satisfied** | §8 — synchronous, 1.4–22.7 s |
| Reliable asynchronous AI processing | **not measured here** | no model is configured; `docs/v2/AI_*` |
| Bounded AI execution | **not measured here** | limits exist in the tool registry; untested under load |
| No uncontrolled memory growth | **met, single-request** | §11.1 |
| No unbounded exports | **met** | 100,000-row ceiling, refused with 422; §7.5 |
| No interruption of Odoo sync | **not measured** | §11 |

---

## 11. What is not measured, and must not be read as measured

### 11.1 Memory, which is measured

§50 asks for "no uncontrolled memory growth". Peak process memory across the four heaviest
requests, each repeated four times in one process with the scoped container emptied between:

| Request | Peak | Growth over four runs |
|---|---|---|
| revenue by customer | 64 MB | none |
| all five years by month | 64 MB | none |
| customers by balance | 132 MB | 4 MB once, then flat |
| insights | 132 MB | none |

The one rise is allocator high-water on the first customer-list request, not a leak: it does not
recur and nothing grows across repeats. The customer list is the heaviest request in the product
because, as §3 says, it folds every identity before cutting the page. 132 MB is comfortable, and
it is the figure to watch if that fold ever grows.


| Not measured | Why |
|---|---|
| The owner's real data | `OWN-03`, `OWN-04`. This is a generated mirror at real volume. |
| Any deployment topology | One container holds the application, PostgreSQL and Redis. |
| Concurrency | Every figure is one request at a time. Nothing here says what happens when four people open the Statistics Centre at once. |
| Sync running under query load | §50 asks that analysis not interrupt Odoo sync. Sync was idle throughout. |
| The AI path | No provider is configured and §28 keeps it disabled by default. Mock-provider latency is not AI latency. |
| Mobile | Flutter renders the same payloads; no build exists for a device, and network latency is absent here. |
| Cold start | The first run of each case is discarded. A cold PHP worker is not timed. |
| Anything above 1,209 MB | The largest ledger query reads 790,848 rows. The shape of the curve beyond that is unknown. |

---

## 12. What to do next, in order

Items 1, 2 and 3 were done in the V2.1 cycle; they are kept here, struck through in words rather
than deleted, because a list that quietly loses its finished entries reads as though the work was
never planned. The current list is in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md` §8.

1. ~~**Convert currency in SQL** (§4, §5).~~ **Done.** The equivalence test was written first, as
   this item asked. It restored the three product-dimensioned functions and made eleven cases
   between 2% and 42% faster; it did not bring any of them inside its target, because the
   remaining cost is elsewhere — see §4 above and the V2.1 document's §5.
2. ~~**Count the rows of an export before writing the file** (§7.5).~~ **Done** in `6b20c8a`:
   `App\Domain\Reporting\BoundedRows` refuses at the row that crosses the ceiling, so a refusal
   no longer follows 49 seconds of writing. It also publishes progress and honours a cancellation.
3. ~~**Move export generation to a queued job** (§8).~~ **Done** in `6b20c8a`:
   `App\Jobs\RunReportExport`, with the export row carrying `queued_at`, `progress_rows`,
   `cancel_requested_at` and `attempts`. Web and handset both watch and can stop a running export;
   see `docs/v2/REPORTS.md` §7.
4. **Decide whether the Statistics Centre panels should be cached** (§6). Still open, and now the
   stronger case of the two: on the V2.1 re-measurement three of the five panels are over target
   (revenue over time 1,125.5 ms, customer ranking 1,693.4 ms, product ranking 2,916.1 ms) and two
   are comfortable (collection trend 210.5 ms, outstanding position 107.8 ms). If a cache is the answer, build it; if it is not, say so in the
   architecture notes, so the next reader does not assume one exists. The gap register has this as
   `no-result-cache-outside-the-four-kpi-views`.
5. **Add `pg_trgm` to the searched columns** when the next index migration is written (§9). Still
   open — `no-trigram-index-for-global-search` in the register. Search meets its target at this
   volume (466.4 ms and 493.3 ms against 500 ms), with no headroom left.
