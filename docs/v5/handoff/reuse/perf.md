# `perf`: how speed is measured, what is kept, and rules for a page and for a guardian

## 1. The world and the figures
- The size measured at: 300,000 invoices with 1.5 million lines, 1.2 million order lines, 1.6 million ledger lines, two Odoo accounts, 4 trading companies, 28 legal companies, 21,500 register entries, 3,400 pending approvals. The published figures and their budgets are in `docs/v4/PERFORMANCE_RESULTS.md`. `tools/bench/publish.py` writes them there, nobody by hand.
- What costs most when nothing is kept: insights (about half a minute), the data quality sweep (a quarter), the control tower (several seconds), a year of sales, cash flow. A page of V5 that calls one of these pays all of it.
- Budgets: 500 ms for a list or a figure page, 1,000 to 2,000 ms for a page that joins several engines, 10 s for a file.

## 2. How to measure
- `tools/bench/README.md` is the guide. `php tools/bench/api.php --database=<world> [--filter=<part of a name>] [--runs=N] [--cold]`; `dataset.php` makes the world, `legal-cases.php` holds the cases of the legal centre, `all.sh` does a whole pass, `KEEP=1` leaves its database.
- `--cold` for every page that keeps its answers. Compare **work** (processor time of PHP and of the database), not the time waited, when others use the machine.
- Give PHP what production gives it: 512 MB and 120 s (`infrastructure/php/php.ini`). The bench has no limit of its own, and a page that dies in production would stand there with a time.
- After loading: `vacuum analyze`.
- Before and after are compared field by field, not by time alone. `Freshness` ages with the world: `stale_models` differing between days is no difference.

## 3. What is kept between requests

| What | Door | Holds until |
|---|---|---|
| Dashboard, sales, finance, insights | `Analytics\KpiService`, `Intelligence\Insights\InsightCache` | the account of one of the companies changed, or 60 s |
| Places of a year (products, customers) | `Intelligence\Abc\KeptRanking::remember($what, $context, $reader, $read)` | a record, a rate or a setting changed, at most 15 min |
| Tax and readiness of a company | `Legal\Tower\KeptParts::tax/readiness($scope)`, the one door to both | anything `RestsOn` names changed, at most 10 min |
| Statement of cash | `Intelligence\CashFlow\CashFlowEngine::statement()`, the one door; `inputs`, `buckets` and `worked_out_at` on it. One with a scenario laid in is never kept | anything `Providers\Legal\WhatCashRestsOn` names changed, at most 10 min |
| A finished answer of a page over the books and the law (tax beside the books, products to see to first) | `Support\KeptAnswer::of($what, $rests, $workOut)` with `Legal\Tower\RestsOn::behind($companies, $reader, $besides, $entities)` for `$rests`. Whoever calls it is listed in `KeptCashFlowTest`, which fails for a table nobody named | the same, at most 10 min |
| Findings of the heavy checks | `Quality\KeptFindings`, worked out by the job `WorkOutQualityFindings` | the next reading that changed something |
| What a register lacks | `App\Providers\Legal\WhatRecordsLack` | a record or the trail moved |
| Whether an account of the chart carries a tax | `accounting_accounts.carries_tax`, `Business\AccountsThatCarryTax` | given with the page that brings a tax, taken back by the pass after a reading. Nothing there means nobody has looked, and the lines are closed |
| Rates by day | table `currency_rate_days` | a rate changed |

- **One number for each Odoo account.** `KpiCacheVersion::of($connectionIds)` or `::ofCompanies($ids)` in a key; `::changedAt([$account, …])` says when the last record of it really changed. A reading that brought nothing moves neither, and one account leaves the answers of the other alone. What is written by hand moves the number of the installation (`Providers\Intelligence\FiguresRestOn`).
- Every one of them says **when it was worked out**, and its page shows it.
- Within one request: `Support\ReadOnce::of($what, $read)`, and under the legal scope `LegalEntityContext::once($what, $read)`, whose key holds the reader and the companies in view. Neither remembers in a request that writes.
- Lines of the ledger by kind: `LedgerDisclosure::countedByKind()` once, then `openOf()` and `withheldOf()` from its answer, and `first()` for the page. Never `kindOf()` over the whole ledger for each of the three.
- Only plain arrays can be kept (`cache.serializable_classes` is false). What a key has to hold: `sec` §7.
- **A long file** is written by a worker: over `EXPORT_INLINE_ROWS` lines the answer is 202 and the file appears among the exports. A new kind of file is made by a class that carries `Reporting\MadeLater` (`makes`, `isStillTheirs`, `finish`); the web takes it with `ExportsMenu`, the phone with `WaitedFile`.

## 4. Rules for a new page
1. A key names companies, account, rights or reader, currency, tax basis, day in the entity's zone, version of the data, of the rules and of the shape. Where one cannot be named, nothing is kept.
2. Money of many rows is added in the database: `Analytics\Kpi\MoneyAggregator::sumByKey(…)` for a figure by key, `sum(…)` for one. Never read lines and convert them in PHP.
3. The day of a rate is the business day: `BusinessTime::localDate($column)`, never `column::date`, where the column holds a UTC time.
4. No statement in a loop over companies, records or approvals. What is asked for each row goes through `LegalEntityContext::once`.
5. Work out what is shown: a stretch of days with both ends, names for the page only. In a list of thousands compare the text `YYYY-MM-DD`, not date objects.
6. A kept answer says when it was worked out. It is made anew in a queued job after a reading that changed something, not while a person waits.
7. Checks over whole tables (quality, reconciliation) never run in a page: their findings are kept.
8. A page over 200 MB on this world is a fault.
9. Every new page gets a case in `tools/bench/api.php` with a budget, before it is called done.

## 5. What V5 has to avoid
- **A tower beside the tower.** Never call `Legal\ControlTower::figures()` from a page of V5: read a kept summary, made in a turn, with rights, version and day.
- **Guardians that ask through a page's engine.** Take only companies whose account was read since the last run (`sync_jobs`), share one reading among all guardians of a run, use the lane `strategy`, never one job for each reader. Do not run the quality sweep a second time: read its findings.
- **Watchlists worked out when opened.** Work them out when an observation arrives, for the lists that hold its subject: index (subject type, subject id, list).
- **Histories without end.** Write a row when the value changed, and `last_seen_at` on the last one; unique (source, subject, what, observed on), index (subject, what, observed on desc); large texts and pictures outside the table; a stated age after which days become weeks. "Latest" is read from a current row, not by sorting the history.
- **The version.** An observation of V5 never raises the number of an Odoo account: nothing of it is a record of Odoo. V5 has its own number for each company (profile version and a number of its evidence).

## 6. Limits that stand
- A page that asks an engine for a year (sales of a year, insights, cash flow, products to see to first) pays for it when nothing is kept. Times and budgets: `docs/pre-v5-review/PERFORMANCE_RESULTS.md`. Sums kept for each day would help; they are not built.
- The first reader after a change waits for what is kept. Whoever needs a figure early in the morning works it out in a turn before.
- The heavy checks read whole tables. They run after a reading, never in a page.
