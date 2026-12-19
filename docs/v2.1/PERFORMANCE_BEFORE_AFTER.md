# Performance: before and after

**V2.1 §7–§13.** Every benchmark case re-measured, published whether it improved or not.

Read this with `docs/v2/PERFORMANCE.md`, which describes the measurement harness and the earlier
rounds. Where the two disagree, this document is the later measurement; the corrections it makes
to that file are listed in §9.

---

## 1. What was measured, and on what

| | |
|---|---|
| Harness | `tools/bench/api.php` — each case is a real HTTP request through `Illuminate\Contracts\Http\Kernel` with a Sanctum bearer token, so routing, authentication, the permission middleware, the form request, the query, serialisation and JSON encoding are all inside the figure |
| Database | `premier_bench`, PostgreSQL 16.15, 1,222 MB |
| Volume | 750,000 invoice lines · 600,000 sales order lines · 150,000 invoices · 120,000 sales orders · 790,848 accounting entry lines · 8,000 products · 6,000 partners · 2 companies · five years (2021-01-01 → 2025-12-29) |
| Currencies | Two companies keeping books in two currencies — Premier Care Kuwait in KWD, Premier Care Gulf in AED — with documents in both, so every money figure in the table below is a converted one. 26,100 exchange rate rows |
| Runtime | PHP 8.3.6, OPcache on, bcmath on, Redis cache warm |
| Machine | 4 cores, 15 GB RAM, shared cloud container |
| Runs | p95 of 5 runs per case in the two 5-run passes, 3 runs in the as-shipped pass |
| Periods | month = 2025-12-01 → 2025-12-29 · quarter = 2025-10-01 → 2025-12-29 · year = 2024-12-30 → 2025-12-29 · all = 2021-01-01 → 2025-12-29, read from the data rather than assumed |

**The three passes were run back to back, in one `bash` invocation, on one machine state**
(`tools/bench/before-after.sh`). This matters: the container this work was done in was replaced mid-cycle
onto a slower host, and figures taken on either side of that are not comparable. Nothing in the
table below mixes them.

- **Before, as shipped** — the PHP conversion fold with the fold ceiling the owner actually met.
  Three functions refuse to answer in this state. 3 runs.
- **Before, ceiling lifted** — the same PHP fold with `PREMIER_ANALYTICS_MAX_FOLD_ROWS` raised to
  2,000,000, so the three refused functions produce a time instead of a refusal. This is the
  like-for-like column: same code path, same 5 runs as the after pass.
- **After** — the SQL conversion fold (`App\Domain\Intelligence\SqlMoneyFold`), rate calendar
  built, shipped ceiling in place. 5 runs.

Every case asserts what a real answer looks like — a count of figures in state `ok`, or a number
of rows — and a case that does not clear its own bar is reported as refused rather than as a time.
A metric with no data answers in a millisecond; so does a list with no rows. Neither is a
performance figure. **No case was dropped, no target was relaxed and the dataset was not reduced.**

Figures quoted from this dataset (revenue totals, product names) are from the generated benchmark
dataset in `tools/bench/dataset.php`. They are not the owner's business figures.

---

## 2. Headline

| | Before, as shipped | After |
|---|---:|---:|
| Cases that answered | 43 of 46 | **46 of 46** |
| Refused at this volume | **3** | **0** |
| Met their target | 30 | 29 |
| Over target | 13 | 17 |

**On 43 against 46.** The V2.1 brief describes "43 benchmark cases, 12 over target, 3 refused".
The suite holds **46** cases; 43 of them returned a time in the as-shipped pass and 3 refused,
which is where that count comes from. The miss count is 13 rather than 12 because the container
this cycle ran in was replaced onto a slower host partway through, which is exactly why this
document measures its own before column instead of citing the earlier one.

The three functions V2.1 §7 names as mandatory — revenue by product, the sales by product report,
and the product ranking panel — **answer at full volume, and answer correctly.** That was the one
hard requirement of this workstream and it is met.

The count of cases meeting their target did not improve, and the "over target" count rose from 13
to 17: three refusals became three slow answers, and one case moved across the 1,000 ms line.
Of the thirteen cases that were over target before, **eleven are faster — by 2% to 42% — and none
crossed into its target**; two are slower (`query: YoY by month` by 8%, `query: revenue by
customer` by 10%, both explained in §5).

That is the honest summary: **the ceiling problem is fixed, the volume problem is not.** The three
mandatory functions answer, nine heavy cases are 29% to 64% faster, and the targets they were
measured against are still missed. §5 and §6 say exactly why, with measurements, and §8 says
what would close them.

---

## 3. Every case

`Before, as shipped` is the state the owner met. `Before, ceiling lifted` is the fair comparison.
All figures are p95 in milliseconds. `Change` compares after against as-shipped.

### Cached dashboard and summary screens — target 500 ms

| Case | Before, as shipped | Before, ceiling lifted | After | Target | Met | Change |
|---|---:|---:|---:|---:|:--:|---:|
| `dashboard (month)` | 10.0 | 7.1 | 6.2 | 500 | yes | −4 ms (38% faster) |
| `dashboard (year)` | 7.3 | 5.8 | 6.9 | 500 | yes | −0 ms (5% faster) |
| `dashboard (all)` | 7.3 | 6.9 | 7.3 | 500 | yes | +0 ms (0% slower) |
| `sales (year)` | 7.9 | 6.3 | 12.5 | 500 | yes | +5 ms (58% slower) |
| `finance (year)` | 5.8 | 7.3 | 7.4 | 500 | yes | +2 ms (28% slower) |
| `inventory` | 7.5 | 7.1 | 6.5 | 500 | yes | −1 ms (13% faster) |

### Customer directory and search — target 500 ms

| Case | Before, as shipped | Before, ceiling lifted | After | Target | Met | Change |
|---|---:|---:|---:|---:|:--:|---:|
| `customers (page 1)` | 936.0 | 1,129.6 | 752.4 | 500 | **no** | −184 ms (20% faster) |
| `customers (page 40)` | 1,075.7 | 1,012.0 | 790.9 | 500 | **no** | −285 ms (26% faster) |
| `customers (by balance)` | 3,013.5 | 3,297.8 | 1,737.0 | 500 | **no** | −1,276 ms (42% faster) |
| `customer search: "marina"` | 182.5 | 175.5 | 172.0 | 500 | yes | −10 ms (6% faster) |
| `customer search: "crescent hosp"` | 69.1 | 70.9 | 62.1 | 500 | yes | −7 ms (10% faster) |
| `customer search: no match` | 31.4 | 22.6 | 31.9 | 500 | yes | +0 ms (2% slower) |
| `global search: "marina"` | 498.7 | 496.1 | 493.3 | 500 | yes | −5 ms (1% faster) |
| `global search: "SKU-000"` | 448.4 | 435.8 | 466.4 | 500 | yes | +18 ms (4% slower) |

### General lists — target 700 ms

| Case | Before, as shipped | Before, ceiling lifted | After | Target | Met | Change |
|---|---:|---:|---:|---:|:--:|---:|
| `orders` | 77.0 | 69.5 | 79.8 | 700 | yes | +3 ms (4% slower) |
| `orders (page 100)` | 81.7 | 87.6 | 68.7 | 700 | yes | −13 ms (16% faster) |
| `invoices` | 113.5 | 121.5 | 100.7 | 700 | yes | −13 ms (11% faster) |
| `invoices (overdue)` | 116.7 | 124.0 | 103.1 | 700 | yes | −14 ms (12% faster) |
| `payments` | 123.1 | 133.0 | 139.5 | 700 | yes | +16 ms (13% slower) |
| `products` | 12.1 | 12.0 | 13.8 | 700 | yes | +2 ms (14% slower) |
| `stock balances` | 100.2 | 66.0 | 95.3 | 700 | yes | −5 ms (5% faster) |

### Analytical queries — target 1,000 ms

| Case | Before, as shipped | Before, ceiling lifted | After | Target | Met | Change |
|---|---:|---:|---:|---:|:--:|---:|
| `query: revenue by month` | 852.2 | 927.3 | 1,175.7 | 1,000 | **no** | +324 ms (38% slower) |
| `query: revenue by customer` | 1,418.3 | 1,437.5 | 1,562.7 | 1,000 | **no** | +144 ms (10% slower) |
| `query: revenue by product` | **refused** | 3,749.1 | 2,118.9 | 1,000 | **no** | answers |
| `query: margin by brand` | 1,658.4 | 1,969.6 | 1,075.5 | 1,000 | **no** | −583 ms (35% faster) |
| `query: product × month` | 1,867.6 | 1,836.0 | 1,555.6 | 1,000 | **no** | −312 ms (17% faster) |
| `query: YoY by month` | 1,067.2 | 1,237.4 | 1,148.4 | 1,000 | **no** | +81 ms (8% slower) |
| `query: all history by month` | 2,682.2 | 2,646.9 | 2,254.6 | 1,000 | **no** | −428 ms (16% faster) |
| `forecast (revenue)` | 631.3 | 657.8 | 540.1 | 1,000 | yes | −91 ms (14% faster) |

### Statistics panels and insights — target 1,000 ms

| Case | Before, as shipped | Before, ceiling lifted | After | Target | Met | Change |
|---|---:|---:|---:|---:|:--:|---:|
| `panel: revenue over time` | 1,144.5 | 1,163.2 | 1,125.5 | 1,000 | **no** | −19 ms (2% faster) |
| `panel: customer ranking` | 2,410.1 | 2,376.5 | 1,693.4 | 1,000 | **no** | −717 ms (30% faster) |
| `panel: product ranking` | **refused** | 8,020.7 | 2,916.1 | 1,000 | **no** | answers |
| `panel: collection trend` | 180.3 | 201.8 | 210.5 | 1,000 | yes | +30 ms (17% slower) |
| `panel: outstanding position` | 114.9 | 106.7 | 107.8 | 1,000 | yes | −7 ms (6% faster) |
| `statistics (catalogue)` | 817.9 | 863.2 | 680.3 | 1,000 | yes | −138 ms (17% faster) |
| `insights` | 5,248.5 | 4,896.8 | 4,065.5 | 1,000 | **no** | −1,183 ms (23% faster) |

### Paginated reports — target 1,500 ms

| Case | Before, as shipped | Before, ceiling lifted | After | Target | Met | Change |
|---|---:|---:|---:|---:|:--:|---:|
| `report: sales over time` | 1,099.2 | 1,560.0 | 1,347.5 | 1,500 | yes | +248 ms (23% slower) |
| `report: sales by customer` | 2,702.0 | 2,908.0 | 1,756.0 | 1,500 | **no** | −946 ms (35% faster) |
| `report: sales by customer p20` | 2,878.1 | 3,102.1 | 1,700.7 | 1,500 | **no** | −1,177 ms (41% faster) |
| `report: sales by product` | **refused** | 8,031.2 | 3,256.3 | 1,500 | **no** | answers |
| `report: invoices` | 76.5 | 83.0 | 77.3 | 1,500 | yes | +1 ms (1% slower) |
| `report: receivables ageing` | 1,195.3 | 1,314.0 | 1,198.0 | 1,500 | yes | +3 ms (0% slower) |
| `report: inventory balances` | 93.7 | 70.2 | 112.1 | 1,500 | yes | +18 ms (20% slower) |
| `report: financial summary` | 7.7 | 8.1 | 7.9 | 1,500 | yes | +0 ms (3% slower) |
| `report: tax summary` | 421.0 | 425.0 | 445.3 | 1,500 | yes | +24 ms (6% slower) |
| `report: tax by rate` | 497.1 | 497.2 | 476.8 | 1,500 | yes | −20 ms (4% faster) |

---

## 4. The three functions that could not answer

V2.1 §7 names three functions that must not remain refused. All three now answer at benchmark
volume, and they answer with the same digits the authoritative PHP fold produces.

| Function | Before | After | Rows returned |
|---|---|---:|---|
| `query: revenue by product` | refused — `0/50 rows` | 2,118.9 ms | 50 of 7,920 ranked products |
| `report: sales by product` | refused — `0/50 rows` | 3,256.3 ms | 50 per page |
| `panel: product ranking` | refused — `0/10 rows` | 2,916.1 ms | 20 |

**Why they refused.** The converting fold groups money by (dimension, currency, day, company) so
each amount is converted at its own day's rate. For a high-cardinality dimension that is barely an
aggregation: one year of revenue by product folded 120,000 order lines into about 113,400 cells,
above the 100,000-cell ceiling in `AnalyticsQuery::MAX_FOLD_ROWS`, and the engine refused rather
than return a shortened ranking.

**What was done.** Not the ceiling. The conversion moved into PostgreSQL —
`App\Domain\Intelligence\SqlMoneyFold` joins a day-by-day rate calendar
(`App\Domain\Money\RateCalendar`, table `currency_rate_days`) and converts with the
`premier_convert_money` SQL function, so the same question returns 7,920 rows instead of 113,400
and nothing is hydrated into PHP per cell. The ceiling is still 100,000 and still enforced; the
fast path simply does not reach it. When the calendar does not describe the rate table the engine
falls back to the PHP fold, which remains the authority.

**Evidence that the figures did not change.** Three answers were captured at full volume from both
folds and compared as bytes:

```
revenue by product   — identical JSON   (50 rows of 7,920 groups; total 25,104,866.286 KWD over 114,070 records, AED+KWD)
revenue by customer  — identical JSON   (50 rows of 5,400 groups; same total)
margin by brand      — identical JSON   (40 rows; revenue, gross profit and margin percent)
```

Both captures ran against `premier_bench` with `tools/bench/fold-answers.php`, the PHP one with the
ceiling lifted so it could answer at all, and `diff` on the two files reports no difference. Figure-by-figure comparison of the two folds over purpose-built
fixtures — two companies in different currencies, four currencies, rate changes mid-period, a
credit note, a rounding boundary, a missing rate — is
`backend/tests/Feature/Intelligence/SqlFoldEquivalenceTest.php`, and the conversion arithmetic
itself is compared against `CurrencyConverter` in
`backend/tests/Feature/Money/SqlConversionEquivalenceTest.php`.

**One honest qualification.** A group whose currency code is unusable, or whose day the calendar
has no rate for, is handed back to the PHP fold whole — that is what keeps the two paths from
disagreeing about why a figure is unavailable. For a product query at this volume, one such group
sends the whole question back to the PHP fold, where the ceiling refuses it again. So these three
functions answer in every state the benchmark dataset produces, and they would refuse again on a
dataset that mixes an unconvertible amount into a 100,000-cell product query. That case is open in
`docs/v2.1/VERIFICATION_GAP_REGISTER.md` as `refused-functions-one-cell-from-re-refusal`.

**The calendar now arrives on its own.** `PostSyncPasses::rebuildRateCalendar()` rebuilds it after
every sync, and `routes/console.php` runs `premier:rate-calendar` hourly so a database that has
been migrated and not yet synced reaches the fast path without anyone running a command. Neither
was covered by a test before this cycle; both are now
(`backend/tests/Feature/Sync/RateCalendarAfterSyncTest.php`). Without that, the whole after column
of this document would describe a state the owner never reached.

---

## 5. Where the cases still over target actually spend their time

Four causes account for all seventeen. Each was measured, not inferred.

### A — four aggregations over the same fact rows

Every grouped analytical answer that also wants a totals row runs **four** statements against the
same fact table: money rows, non-money rows, money totals, non-money totals. Money and non-money
are separate because conversion forces money to be grouped by currency and day, which a distinct
count cannot survive being grouped by. Rows and totals are separate because a total added up from
a page is wrong for a distinct count or a margin.

Per-statement, `revenue by product`, one year, warm:

```
 6   939.9 ms   money rows      (converted fold, grouped by product)
 7   367.4 ms   scalar rows     (qty_invoiced, distinct unit count)
 9   286.7 ms   money totals    (same fold, no grouping)
10   219.4 ms   scalar totals
   1,822.8 ms   SQL total across 10 statements — 86% of a 2,129.2 ms request
```

And `revenue by month`, 13 buckets: 202.3 + 256.1 + 277.6 + 213.3 = 949.3 ms of 956.2 ms SQL,
99% of the request. **The four statements are the request.**

### B — ranking across the whole filtered dataset

§9 requires sorting over the entire filtered dataset, never the current page, so the heavy
statement aggregates every group and not the twenty-five rows that come back. `revenue by product`
ranks 7,920 products built from 114,070 invoice records to return 50. `customers (by balance)`
folds every unpaid invoice of 5,400 customers in one 507.2 ms statement to order 25 names. This is
the cost of a correct ranking and it was not traded away.

### C — the residual-as-of correlated subquery, twice

`insights` runs 25 statements. Two of them compute receivables as of a date by subtracting
reconciled amounts with a correlated subquery, once per entry line:

```
SubPlan 1 → Aggregate (actual time=0.003..0.003 rows=1 loops=192924)
            Buffers: shared hit=886345 read=1199
```

192,924 executions, 886,345 buffer hits, ~830–950 ms per statement, and the two statements ask for
two different dates so neither can be reused. The plan's cost estimate (3.2 M) is far above
`jit_above_cost`, so PostgreSQL JIT-compiles it and does not earn the compilation back: medians of
nine executions, 944.2 ms with JIT and 800.1 ms without. Rewriting the subquery as a join against
a grouped reconciliation aggregate would remove the loops and drop the estimate below the JIT
threshold; it was not attempted here because it is the residual arithmetic a previous cycle already
corrected once (FIN-01) and it needs its own equivalence suite first. Open in the register as
`insights-residual-correlated-subquery` and `reconciliations-no-composite-index`.

A global `jit = off` was measured and rejected: on the two heaviest analytics statements it is
worth nothing (`revenue by product` money fold 778.7 → 744.8 ms; `customers (by balance)` open
balance 588.5 → 566.1 ms, medians of nine — both inside this host's noise). It helps only the
statement whose cost estimate is wrong, which is the statement that should be rewritten instead.

### D — the rate calendar join, on small groupings

The SQL fold joins `currency_rate_days` twice per converted statement. On a 13-bucket monthly
grouping that hash costs about 30–40 ms per statement with almost no PHP work saved, because the
PHP fold's fan-out there is only days × 2 currencies × 2 companies:

```
Hash Left Join rf   167.364 → 188.619 ms   (hash over 77,210 calendar rows)
Hash Left Join rt   175.131 → 197.053 ms
```

Measured end to end on `revenue by month`, five profiles each: PHP fold mean 820.7 ms, SQL fold
mean 863.7 ms — the fast path costs about 43 ms on this shape. It pays for itself the moment the
fold has more cells than the answer has rows, which is every case in §4.

---

## 6. Every case still over target

Seventeen cases. For each: what it measures now, why, what was tried, what is left, and whether the
answer is still complete and correct.

| Case | After | Target | Root cause | Optimisation attempted | Remaining limitation | Complete and correct? |
|---|---:|---:|---|---|---|---|
| `query: revenue by product` | 2,118.9 | 1,000 | A + B — 7,920 groups from 114,070 records, four statements | Conversion moved into SQL: **refused → answers**, and 3,749.1 → 2,118.9 against the lifted ceiling (−43%) | Four scans remain; merging rows with totals is designed and not implemented (§8) | Yes — byte-identical to the PHP fold (§4) |
| `report: sales by product` | 3,256.3 | 1,500 | A + B — same engine, plus report assembly and pagination | Same; **refused → answers**, 8,031.2 → 3,256.3 (−59%) | As above | Yes |
| `panel: product ranking` | 2,916.1 | 1,000 | A + B — same engine | Same; **refused → answers**, 8,020.7 → 2,916.1 (−64%) | As above | Yes |
| `report: sales by customer` | 1,756.0 | 1,500 | A + B — 5,400 customers | SQL fold: 2,908.0 → 1,756.0 (−40%) | ~256 ms over; one of the four scans would clear it | Yes |
| `report: sales by customer p20` | 1,700.7 | 1,500 | As above; page 20 costs the same because the ranking is over the whole dataset | 3,102.1 → 1,700.7 (−45%) | ~201 ms over | Yes |
| `query: revenue by customer` | 1,562.7 | 1,000 | A + B | SQL fold: 1,437.5 → 1,562.7 — **no gain**; the PHP fold's fan-out here was already small (D) | Needs A fixed, not D | Yes |
| `panel: customer ranking` | 1,693.4 | 1,000 | A + B | 2,376.5 → 1,693.4 (−29%) | Needs A | Yes |
| `query: margin by brand` | 1,075.5 | 1,000 | A — three metrics, one of them a ratio recomputed from totals | 1,969.6 → 1,075.5 (−45%) | 76 ms over | Yes |
| `query: product × month` | 1,555.6 | 1,000 | A + B — product × month is the widest grouping in the suite | 1,836.0 → 1,555.6 (−15%) | Needs A | Yes |
| `query: all history by month` | 2,254.6 | 1,000 | A over five years of facts | 2,646.9 → 2,254.6 (−15%) | Needs A | Yes |
| `query: YoY by month` | 1,148.4 | 1,000 | A, twice — the comparison period is a second full pass | 1,237.4 → 1,148.4 (−7%) | Needs A; the two periods could share one scan | Yes |
| `query: revenue by month` | 1,175.7 | 1,000 | A + D — sits on the target line | SQL fold cost ~43 ms here (D). **This is the one case that crossed from met to missed** | See the note below | Yes |
| `panel: revenue over time` | 1,125.5 | 1,000 | A — same shape as revenue by month plus a comparison | 1,163.2 → 1,125.5 (−3%) | 126 ms over; needs A | Yes |
| `customers (page 1)` | 752.4 | 500 | B — nine statements, each over the whole filtered set; 242.3 ms SQL and ~249 ms PHP assembling identities and the page | SQL fold on the money columns: 1,129.6 → 752.4 (−33%) | 252 ms over, and about half of it is outside SQL | Yes |
| `customers (page 40)` | 790.9 | 500 | As above — a deep page costs the same as the first | 1,012.0 → 790.9 (−22%) | As above | Yes |
| `customers (by balance)` | 1,737.0 | 500 | B — one 507.2 ms statement folds every unpaid invoice of 5,400 customers so the ranking is over the dataset | 3,297.8 → 1,737.0 (−47%) | 1,237 ms over. Sorting by a figure that is not in any index cannot be paged around without pre-computing the balance | Yes |
| `insights` | 4,065.5 | 1,000 | C — 25 statements, two of them ~900 ms residual-as-of computations | SQL fold on the ten analytics folds: 4,896.8 → 4,065.5 (−17%) | 3,065 ms over. Needs the residual rewrite, which needs its own equivalence suite first | Yes |

### The one target that moved the wrong way

`query: revenue by month` was 852.2 ms in the as-shipped pass (3 runs) and 1,175.7 ms after (5
runs), and 1,000 ms is its target. It is the only case in the suite that was inside its target
before and is outside it now. Three measurements, so the reader can see the spread on this host:

| | PHP fold | SQL fold |
|---|---:|---:|
| Published pass (p95, 3 and 5 runs) | 852.2 | 1,175.7 |
| 15 runs, back to back (p50 / p95) | 876.7 / 1,085.0 | 1,092.3 / 1,395.1 |
| Five request profiles (mean wall) | 820.7 | 863.7 |

So two things are true at once: the SQL path really does cost this shape about 40 ms (cause D), and
this case sits so close to 1,000 ms that **the PHP fold also misses the target at 15 runs**
(p95 1,085.0 ms). Calling it a clean regression would overstate it; calling it unchanged would
understate it. It is a case at the boundary that the rate-calendar join pushed over, on a shared
host whose p95 moves by a couple of hundred milliseconds between passes.

### What is not a cause

- **Not row counts.** Every after figure returns the same rows as its before figure: comparing the
  three JSON result files case by case, no case differs in `rows` or in the number of figures that
  came back `ok`, and the three formerly refused cases return the row counts their assertions
  demand. Statement counts are also unchanged except `forecast (revenue)`, which went from 7 to 6.
- **Not a smaller dataset.** One database, one state, three passes.
- **The later `Outlook` extraction changed nothing measurable.** `AnalyticsController::forecast()`
  was moved whole into `App\Domain\Intelligence\Forecast\Outlook` so the assistant's `forecast`
  tool shares one forecast path with the endpoint (`docs/v2/AI_CORE.md` §6d). A spot re-check
  afterwards —
  `php tools/bench/api.php --database=premier_bench --filter=forecast`, 25 runs, warm — reports
  p50 348.9 ms, p95 365.0 ms, 6 statements, 3 rows: the same statement count and row count as the
  after figure above, well inside the 1,000 ms target. The container was rebuilt onto different
  hardware between that re-check and the table above, so the millisecond figures are **not**
  comparable with it and the improvement it appears to show is not claimed; what the re-check
  establishes is that the extraction added no statement and lost no row.
- **Not the cache.** All three passes are warm-cache. Cold figures are in `docs/v2/PERFORMANCE.md`.

---

## 7. What did get faster

Against the like-for-like column (both passes 5 runs, the before one with the ceiling lifted so
every case produces a time):

| Case | Before, ceiling lifted | After | Faster by |
|---|---:|---:|---:|
| `panel: product ranking` | 8,020.7 | 2,916.1 | 64% |
| `report: sales by product` | 8,031.2 | 3,256.3 | 59% |
| `customers (by balance)` | 3,297.8 | 1,737.0 | 47% |
| `query: margin by brand` | 1,969.6 | 1,075.5 | 45% |
| `report: sales by customer p20` | 3,102.1 | 1,700.7 | 45% |
| `query: revenue by product` | 3,749.1 | 2,118.9 | 43% |
| `report: sales by customer` | 2,908.0 | 1,756.0 | 40% |
| `customers (page 1)` | 1,129.6 | 752.4 | 33% |
| `panel: customer ranking` | 2,376.5 | 1,693.4 | 29% |
| `customers (page 40)` | 1,012.0 | 790.9 | 22% |
| `statistics (catalogue)` | 863.2 | 680.3 | 21% |
| `insights` | 4,896.8 | 4,065.5 | 17% |
| `query: product × month` | 1,836.0 | 1,555.6 | 15% |
| `query: all history by month` | 2,646.9 | 2,254.6 | 15% |
| `forecast (revenue)` | 657.8 | 540.1 | 18% |

Cases whose money is not converted cell by cell — dashboards, lists, invoices, orders, payments,
stock, the tax reports, the financial summary, search — are unchanged within this host's noise, in
both directions. They were already fast and nothing in this work touched them.

---

## 8. Designed, costed, and not implemented

Published here so the next cycle starts from a measurement and not from a guess.

**Merge rows with totals using `GROUPING SETS`.** Cause A is four statements where two would do:
the grouped aggregation and the ungrouped one read the same fact rows with the same filters, and
PostgreSQL can produce both in one pass with `GROUP BY GROUPING SETS ((dim), ())`. For the
converting fold this merges at the outer aggregation over the cell subquery, so the fact scan
happens once instead of twice. Estimated from the per-statement figures in §5: `revenue by product`
2,118.9 → about 1,600 ms, `revenue by month` 1,175.7 → about 690 ms (**would meet its target**),
`revenue by customer` 1,562.7 → about 1,050 ms, `report: sales by customer` 1,756.0 → about
1,250 ms (**would meet its target**). Not implemented because it changes the authoritative
aggregation path in four places — the non-converting combined query, the SQL fold's outer
aggregation, and the scalar query in both folds — and each needs the equivalence suite extended
before it can be trusted. The engine's three invariants (totals computed over the whole filtered
set, ranking over the whole dataset, a true zero distinguished from an unavailable figure) are what
would be at risk, and two of them exist because an earlier cycle got them wrong.

**Rewrite the residual-as-of subquery as a join.** Cause C. Replace the per-line correlated
subquery with a grouped aggregate over `accounting_reconciliations` joined once. Removes 192,924
subplan executions per statement and brings the plan's cost estimate below `jit_above_cost`,
which is worth a further ~145 ms. Needs its own equivalence suite against the current residual
arithmetic first — this is the figure FIN-01 corrected, and it must not be re-derived casually.

**Pre-compute the customer open balance.** Cause B on `customers (by balance)`. Ranking 5,400
customers by a figure that exists in no index costs a 507 ms fold however the page is sliced. A
balance maintained per customer per sync would make that ranking an index scan. This is a derived
column on a synced table, not a warehouse; it needs invalidation on every document that moves a
balance, which is why it is a design and not a patch.

**Narrow the rate-calendar hash.** Cause D. The join builds a hash over all 77,210 calendar rows
when the request only needs the days in its own period. Adding the period as a predicate on
`rate_date` would cut the hash to a few thousand rows and recover perhaps 20–30 ms a statement.
Small, and only worth doing with care: if the bound were ever off by a day the rate would appear
missing, the group would defer to the PHP fold, and the only visible symptom would be the fast
path quietly not being used.

---

## 9. Corrections to `docs/v2/PERFORMANCE.md`

That document was written before this work and is now wrong in two places. Both are corrected
there in this commit; recorded here because the register flagged the first.

1. **§4 said the SQL conversion fix was deliberately not attempted.** It was attempted and it
   shipped — `SqlMoneyFold`, the rate calendar, and the three restored functions above. The
   register has this as `performance-doc-mismarks-the-sql-fix-as-not-attempted`, verdict
   UNDERSTATED.
2. **§12 listed "convert currency in SQL" and "move export generation to a queued job" as the next
   things to do.** Both are done: conversion in this cycle, bounded asynchronous export execution
   in `6b20c8a` (`App\Jobs\RunReportExport`, `App\Domain\Reporting\BoundedRows`, documented in
   `docs/v2/REPORTS.md` §7).

---

## 10. Reproducing this

```bash
# services, in a fresh container
(pg_isready -q || service postgresql start); (redis-cli ping || redis-server --daemonize yes)

# the dataset, once — about 20 minutes and 1.2 GB
php tools/bench/dataset.php --database=premier_bench

# the three passes, back to back on one machine state
bash tools/bench/before-after.sh
```

`tools/bench/before-after.sh` is the script the figures above come from. It deletes
`currency_rate_calendar_state` to force the PHP fold, runs the suite with the ceiling lifted and
again with the shipped ceiling, rebuilds the calendar with `php artisan premier:rate-calendar`, and
runs the suite once more. The three JSON files it writes are the source of every number in this
document; `tools/bench/before-after-table.py` turns them into the tables in §3 and §7.

A single case, with every statement it runs timed — this is where the figures in §5 come from:

```bash
php tools/bench/statements.php 'revenue by product'
```

```bash
php tools/bench/statements.php 'insights' 17
```

```bash
php tools/bench/statements.php 'insights' jit17
```

And the evidence that the two folds agree at this volume:

```bash
php tools/bench/fold-answers.php /tmp/sql.json
```

```bash
PGPASSWORD=premier_dev psql -h 127.0.0.1 -U premier -d premier_bench -c 'delete from currency_rate_calendar_state'
```

```bash
PREMIER_ANALYTICS_MAX_FOLD_ROWS=2000000 php tools/bench/fold-answers.php /tmp/php.json && diff /tmp/sql.json /tmp/php.json && echo identical
```


## 11. What the unit-of-measure correction cost, measured afterwards

§6 required the engine to read Odoo's units of measure and convert only compatible ones. Doing
that correctly means joining `units_of_measure` to every quantity-bearing line and computing
seven companion aggregates per group — the decision cannot be made from the product's default
unit, which is what the engine used to read. `docs/v2/BI_ENGINE.md` records why. The work landed
after the measurement above, so it is measured here rather than folded silently into it.

### How this was measured

The same harness, the same database, the same host, in one session, with no code change between
the passes other than `MetricRegistry.php` itself. Two passes of fifteen runs each, interleaved
`before → after → before → after`, so host drift shows up as disagreement between a variant's
own two passes rather than as a result. Both `sales_order_items` and `invoice_items` were
`VACUUM FULL`-ed first: the backfill that gave 1.35 million lines their unit had doubled both
tables on disk, and measuring against that bloat would have overstated both sides.

These absolute figures are **not** comparable with §3's: that table was taken on an earlier host
(§1 records the container replacement), and the three cases here all read more rows per request
than the dashboard cases do. Only the before-and-after pair within this section is comparable.

| Case | Before p50 | After p50 | Before p95 | After p95 | p50 change | Target |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| `query: revenue by product` | 1,678.9 | 1,937.1 | 1,758.9 | 2,088.9 | +15.4% | 1,000 |
| `report: sales by product` | 2,277.2 | 2,438.4 | 2,414.1 | 2,559.2 | +7.1% | 1,500 |
| `panel: product ranking` | 2,175.9 | 2,228.6 | 2,315.6 | 2,323.1 | +2.4% | 1,000 |
| `report: inventory balances` | 61.2 | 62.2 | 73.6 | 71.1 | +1.8% | 1,500 |

Read honestly: the three heavy cases were **already over target before this change** and remain
over it. None crosses a threshold because of the join, and the only case comfortably inside its
target — inventory balances, which reads the product's unit rather than the line's — is unmoved.
The fourth column is the one that matters for §13's acceptance: every case still returns
complete, correct results at benchmark volume, and `query: revenue by product` is one of the
three functions §7 required to stop refusing. It still answers.

The cost is concentrated in `query: revenue by product` because it is the only benchmark case
that asks for a quantity metric alongside revenue (`metrics[]=revenue&metrics[]=qty_invoiced`),
so it pays for the join twice over: once in the grouped statement and once in the totals.

### An optimisation that was tried and rejected on the measurement

Three of the seven companions are `DISTINCT` aggregates, and PostgreSQL sorts each group once per
distinct aggregate. The obvious saving was to derive the unit count from the names already being
collected and to replace the category count with `min()`/`max()` of the category id, leaving one
sort instead of three. It was implemented and measured: across two passes of twenty-one runs on
`report: sales by product`, the cheaper-looking form was **8% slower** — p50 2,486 ms against
2,308 ms, consistently in both passes.

It was reverted. The exact counts are back, the comment in `UnitBasis::columns()` records the
measurement so the idea is not tried again, and no claim of an optimisation appears anywhere it
was not earned. The reason PostgreSQL prefers three sorts to one sort plus two aggregates over a
wider projection was not chased further; it is noted as unexplained rather than guessed at.

### Reproducing it

```bash
php tools/bench/api.php --runs=15 --filter='revenue by product' --json=/tmp/after.json
```

```bash
git show e1d5620:backend/app/Domain/Intelligence/MetricRegistry.php > /tmp/before-registry.php
```
