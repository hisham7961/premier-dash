# Database and performance audit

Executive Review Board · dba role · 2026-12-13 · branch `claude/affectionate-cray-1vk336`
at `4550a35`.

PostgreSQL 16.15 · Redis 7 · PHP 8.3.6 (**no `bcmath`, no `gmp`**) · Laravel 13.46.

---

## The dataset these numbers are from

Every figure below was measured against the **generated demo dataset**, on this container, not
against production volume:

| Table | Rows |
|---|---|
| `sales_orders` | 1,300 |
| `invoices` | 1,112 |
| `accounting_entry_lines` | 8,667 |
| `accounting_entries` | 1,525 |
| `payments` | 746 |
| `purchase_orders` | 310 |
| `inventory_movements` | 440 |
| `inventory_balances` | 244 |
| `partners` | 124 |
| `products` | 90 |

That is roughly 26 months of two companies' trading at a small-business scale. It is a
reasonable shape and a small volume. **A dataset ten times larger would change the numbers and
could change the conclusions**, particularly for the ledger-walking queries. Every target
below is met with a wide margin, and the margin is the only reason to be comfortable.

---

## 1. Against the brief's targets

The brief sets three: cached dashboard p95 < 500 ms, lists p95 < 700 ms, search p95 < 500 ms.

| Target | Measured | Margin |
|---|---|---|
| Cached dashboard p95 < 500 ms | **3.7 ms** | 135× |
| Lists p95 < 700 ms | **56.2 ms** (worst: customers) | 12× |
| Search p95 < 500 ms, within a list | **21.0 ms** (worst: customers) | 24× |
| Search p95 < 500 ms, global | **27.7 ms** (worst: `oil`) | 18× |

**All three met.** On the demo dataset.

The last row is the `GET /search` endpoint added as `GAP-04`, measured separately because it
is a different shape of work: six `ILIKE` scans and six `COUNT`s in one request rather than
one filtered list. Four terms, 25 runs each, warm, through the same in-process kernel:

| Term | What it exercises | p50 | p95 |
|---|---|---|---|
| `al` | a common prefix that hits every group | 20.3 | 27.0 |
| `SO/2026` | a document reference | 19.8 | 27.2 |
| `oil` | a product substring | 19.3 | **27.7** |
| `zzqq` | a term that matches nothing at all | 19.3 | 26.0 |

The flat profile across all four — including the one that matches nothing — is the thing to
read here. The cost is the six sequential scans, not the result set, which means it will grow
with the size of the mirror and not with what the reader typed. On this dataset (1,112
invoices, 1,300 orders, 8,667 ledger lines) that is 27 ms. At ten times the data it is not
270 ms by arithmetic, but it is not 27 ms either, and `DB-13` below is the trigram index that
answers it when the real volumes are known.

---

## 2. The measurements

Driven in-process through `Illuminate\Contracts\Http\Kernel`, authenticated as the owner, 25
runs warm. "Cold" means the cache was flushed before *every* request, so each cold number is a
full rebuild — not a first-request figure that benefits from a partly warm cache. Rate
limiters were disabled inside the benchmark only, with a comment to that effect; the limiters
have their own tests.

All times in milliseconds.

| Endpoint | cold p50 | cold p95 | warm p50 | warm p95 |
|---|---|---|---|---|
| dashboard | 289.7 | 312.5 | **3.3** | **3.7** |
| sales | 140.0 | 173.0 | 2.4 | 2.8 |
| finance | 236.6 | 257.4 | 2.4 | 3.1 |
| inventory | 31.6 | 39.7 | 2.3 | 2.6 |
| orders list | 8.4 | 9.3 | 8.0 | 9.5 |
| invoices list | 12.1 | 13.6 | 11.8 | 13.1 |
| invoices, page 20 | 12.3 | 13.0 | 12.2 | 12.8 |
| products list | 5.9 | 9.0 | 5.6 | 7.0 |
| customers list | 46.4 | 50.2 | 41.4 | **56.2** |
| purchase orders | 5.7 | 8.2 | 5.5 | 7.0 |
| suppliers list | 20.2 | 27.9 | 20.8 | 28.0 |
| stock balances | 12.0 | 12.3 | 10.9 | 15.5 |
| stock lots | 10.0 | 11.7 | 7.5 | 11.4 |
| notifications | 6.1 | 12.9 | 5.4 | 6.5 |
| search: invoices | 11.7 | 12.2 | 13.3 | 17.3 |
| search: products | 9.7 | 9.8 | 7.1 | 8.3 |
| search: customers | 21.5 | 24.3 | 14.1 | **21.0** |

### Three things these numbers say

**Paging does not degrade.** `invoices list` at 12.1 ms and `invoices, page 20` at 12.3 ms.
A paged list whose twentieth page costs twenty times the first is the commonest database defect
in a product like this, and it is not present — because the lists page on an indexed key, not
by counting past rows.

**The lists are not cached and do not need to be.** Cold and warm are the same for every list
(8.4/8.0, 12.1/11.8, 5.9/5.6). They read the mirror directly. That is the right call: a list
is a window onto records that change, and a cache would only add staleness.

**The analytics cache earns its place.** dashboard 289.7 → 3.3, finance 236.6 → 2.4. An 88×
improvement, and the cold path is what an operator sees after a sync invalidates the cache, not
what a reader usually sees.

### Why the cold dashboard costs 290 ms

Query counts, cache flushed, measured separately:

| Endpoint | Queries | SQL time | Slowest query |
|---|---|---|---|
| dashboard | 57 | **92.16 ms** | 13.95 ms |
| customers list | 7 | 9.24 ms | — |
| suppliers list | 9 | 7.79 ms | — |
| invoices list | **3** | 2.54 ms | — |
| orders list | **3** | 3.74 ms | — |

92 ms of SQL inside a 290 ms request. **The other ~200 ms is PHP** — decimal aggregation, in a
PHP without `bcmath` or `gmp`, so `brick/math` falls back to its pure-PHP calculator.

That is a deliberate trade and the right one: the brief forbids floating-point arithmetic for
money, and exact decimal arithmetic costs what it costs.

**The deployment image already fixes most of it.** `infrastructure/Dockerfile` runs
`docker-php-ext-install pdo_pgsql bcmath intl opcache pcntl zip`, so a deployed instance gets
`bcmath` and OPcache, neither of which this container has. The 290 ms cold dashboard measured
here should be meaningfully faster in production — which is a pleasant direction for a
measurement to be wrong in, and still a reason not to quote these numbers as production
figures.

57 queries for the dashboard is high in absolute terms but is **not** an N+1: it is one query
per metric per company per period, with no query inside a loop over rows. The lists at 3
queries each are the proof that the N+1 pattern is absent where it would matter.

---

## 3. The customer identity query

The slowest endpoint, and the one with the most history.

### DB-01, DB-04, DB-09 (all P0, all fixed · `b5e36b9`)

The first draft resolved each customer's order count, invoice total and last-order date with
three **correlated subqueries, evaluated per row**. Three defects, all caught before the
surface was committed:

- **DB-01** — the correlated subqueries themselves. Already the slowest endpoint on the demo
  dataset; on a real ledger it would have been the first thing to fall over.
- **DB-04** — the outer query was company-scoped and the aggregates were not, so a partner
  trading with both companies carried the *combined* count into a single-company view. The
  right rows with the wrong numbers attached, in a product whose premise is that the two
  companies are reported separately.
- **DB-09** — `last_order_at` was read from the wrong side of a left join, so a customer with
  no orders reported the first order date of the whole table instead of null. "Last ordered" is
  how an owner spots a customer who has gone quiet; every silent customer looked recently
  active.

The plan now, from `EXPLAIN (ANALYZE, BUFFERS)`:

```
GroupAggregate
  -> Merge Join
     ...
Buffers: shared hit=73
Execution Time: 0.75 ms
```

A GroupAggregate over a Merge Join, 0.75 ms actual, 73 shared buffer **hits and no reads** —
entirely in cache — and the new `invoices.removed_at IS NULL` predicate from ODO-05 present in
the plan rather than filtered in PHP.

The endpoint still costs 46 ms, because the identity query is one of seven and the money
ranking happens in PHP over decimals. It is 12× inside the brief's target.

### Why identity needs a query at all

Odoo models a customer as a `res.partner` tree: a company, its branches, its contacts. An
invoice can be raised against a branch and paid by the parent. Reporting per partner row
reports fragments of a customer. `PartnerIdentity::onDocument()` folds the tree to its
commercial entity, which is why the aggregates need an expression rather than a column.

`a_profile_counts_a_payment_made_by_a_branch_contact` and
`a_search_matches_a_branch_contact_and_returns_its_parent` are the tests that pin it.

---

## 4. Schema

21 migrations. 57 tables.

### Money columns

Stored as `numeric`, never `float` or `double precision`. The architecture test
`tests/Architecture/LayeringTest.php` enforces the matching rule in code — no `float` type hint
or cast under `Domain/Money` or `Domain/Analytics` — with comments stripped via
`token_get_all` so a comment mentioning "float" is not a false positive.

### Timestamps

`timestamptz`, stored UTC, rendered in `Asia/Kuwait`. One `BusinessTime` resolves the boundary
(FIN-03/FIN-04).

### Company scoping

Every mirrored table carries `company_id`, and `App\Models\Scopes\CompanyScope` applies a
predicate that **fails closed** — `whereRaw('1 = 0')` when there is no resolved context, rather
than no predicate at all. The difference between those two lines is the difference between
showing nothing and showing everything.

### Soft removal (ODO-05)

`2026_12_13_220000_mark_records_removed_from_odoo.php` adds a nullable `removed_at timestamptz`
with an index to 16 tables, and `records_removed` / `records_restored` to `sync_jobs`.
`App\Models\Scopes\PresentInOdooScope` hides marked rows from every read, with
`withRemoved()` and `onlyRemoved()` escapes for the admin panel.

### Indexes

Added where a plan asked for one, with the migration named after the question it answers:

| Migration | For |
|---|---|
| `index_the_customer_identity` | the identity aggregate (DB-01) |
| `index_purchase_orders_by_supplier` | the supplier directory |
| `fix_sync_checkpoint_key` | checkpoint uniqueness (ODO-02) |
| `fix_currency_rate_upsert_key` | rate idempotence (ODO-08) |
| `mark_records_removed_from_odoo` | the `removed_at` predicate (ODO-05) |

### DB-11, DB-12 (P3, accepted — see the tracker)

- **DB-11** — four indexes exist that no current query plan uses. Harmless; they cost write
  time on a mirror that is written by sync passes, so the cost is real but small.
- **DB-12** — `removed_at` is indexed per table and never composite with `company_id`, so the
  two predicates that always appear together are served by two index scans. Below the
  threshold where it would show up in these measurements.

Both are listed because a P3 that is written down is a P3 that can be reconsidered when the
data grows; neither is worth a migration today.

### DB-13 (P3, accepted — see the tracker) — global search is six sequential scans

`GET /search` runs `ILIKE '%term%'` against six tables. A leading wildcard cannot use a
B-tree index, so each group is a sequential scan of that table, and the endpoint's cost is
the size of the mirror rather than the size of the answer — which is exactly what the flat
timings in §1 show.

At the demo volumes this is 27 ms at p95 and nothing needs doing. The answer when it stops
being 27 ms is `pg_trgm`: a GIN trigram index on each searched column turns the leading
wildcard back into an index scan. It is one migration and no application change, which is
why it is open rather than done — a trigram index sized for data nobody has measured is a
guess, and `DB-11` above is already a list of four indexes built on exactly that kind of
guess.

---

## 5. Caching

| Layer | Store | Notes |
|---|---|---|
| Analytics views | Redis | Keyed by company set, range, currency and tax basis; versioned by `KpiCacheVersion` so a sync invalidates without a flush |
| Rate series | per-instance | Read once per series, not once per date (ANA-01) |
| Sessions | Redis | |
| Queue | Redis, via Horizon | |

Redis, measured on this container over 50 operations after a warm-up: **put p50 0.06 ms, get
p50 0.05 ms.** The first call of a process costs more — 3.57 ms put, 0.44 ms get — because it
pays for the connection; that cost falls on the first request a worker serves, not on each
one.

### ANA-01 (P1, fixed · `3758af9`) — a cached view was rebuilt by every concurrent reader

Two readers arriving at an expired key both built the value. Fixed with a build lock, and the
tests pin the failure modes a lock introduces rather than only the happy path:

- `a_cached_view_is_served_without_building_again`
- `a_build_releases_its_lock_so_the_next_expiry_can_be_served`
- `a_reader_that_gave_up_waiting_serves_the_value_the_builder_left`
- `a_reader_is_answered_even_when_the_builder_never_finishes`

That last one is the test that distinguishes a cache lock from a deadlock.

---

## 6. Backup and restore

Measured, not described. Full detail in `DEVOPS_AUDIT.md`:

| | |
|---|---|
| Backup | 1,026,684 bytes, **0.96 s** |
| Restore into a scratch database | **1.3 s** |
| Verified | 57 tables, every manifest count matching |

The manifest counts rows **exactly**, one table at a time via `query_to_xml`, rather than
reading `pg_stat_user_tables.n_live_tup` — which is a planner estimate and reads zero for a
table nobody has analysed. The first version used the estimate and reported two false
mismatches (`users` and `user_company_access`, "manifest 0, restored 2"). A verification step
that cries wolf is a verification step nobody runs.

---

## 7. What has not been measured

| | Why |
|---|---|
| Production data volume | No production data exists — **answered 2026-12-15, see below** |
| Concurrent load | Single-request measurement only; no load test was run |
| The deployed stack | `infrastructure/docker-compose.prod.yml` has never been built |
| Replication, failover, connection pooling | No deployment |
| Query plans against production statistics | Plans are from demo-dataset statistics — **partly answered, see below** |
| Whether the rate limiters hold under load | They have unit tests, not load tests |

The honest summary: **this product is fast on a small dataset, and the margins are wide enough
that it will probably be fast on a larger one. "Probably" is doing real work in that sentence,
and only a staging deployment with real volume replaces it.**

---

## 8. What happened to "probably" (added 2026-12-15)

`docs/v2/PERFORMANCE.md` measures the same product against a generated mirror at production
volume — 1,209 MB, three million rows, five years, two companies — under §50 of the V2 brief.
It is the answer to the sentence above, and the answer is **partly**.

The cached dashboard holds: 4–9 ms at p95 against the 500 ms target, where this document
measured 3.7 ms on the demo dataset. Lists, searches and most reports hold too. But twelve of
forty-three cases miss their target and three more are refused outright, and the cause of
eleven of the twelve is something this document could not have seen at demo volume: money is
converted one (group, currency, day, company) cell at a time in PHP, and the cell count is set
by the grouping. A fifty-row ranking of customers over one year is 22,688 conversions.

Two of this document's own findings are also updated there: **DB-13**'s global search, accepted
at P3 here with an 18× margin, now measures a margin of about 1.3×. And these figures were
taken on a container **with** `bcmath`, where this document's were taken without it — the
decimal fold is about 27% faster with it, so the two sets are not drawn from the same
arithmetic and should not be compared line by line.

Nothing in this document is withdrawn. It measured what it said it measured.
