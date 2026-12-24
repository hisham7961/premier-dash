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

| What | Key holds | Lives |
|---|---|---|
| Dashboard, sales, finance (`Analytics\KpiService`) | version, metric registry version, view, companies, days, currency, tax basis, rights | 60 s |
| Insights (`Intelligence\Insights\InsightCache`) | the same with its shape | 60 s |
| Data quality (`Quality\QualityCache`) | version, shape, companies, accounts, checks, rights, legal fingerprint | 600 s |
| Availability of reports | version, companies | short |
| What a register lacks (`App\Providers\Legal\WhatRecordsLack`) | fingerprint of the records and the last entry of the trail | until it changes |
| Whether an account carries a tax (`accounting_accounts.carries_tax`, `Business\AccountsThatCarryTax`) | the account; nothing means nobody has looked, and its lines are closed | given with the page that brings a tax, taken back by the pass after a reading |
| Rates by day (table `currency_rate_days`) | account, company, currency, day | until rates change |

- The **version** is asked with `KpiCacheVersion::of($connectionIds)`. It is one number for the installation: every reading of any account raises it, so nothing that carries it lives much longer than a minute. `bump()` is for whoever changes what figures rest on.
- Within one request: `Support\ReadOnce::of($what, $read)`, and under the legal scope `LegalEntityContext::once($what, $read)`, whose key holds the reader and the companies in view. Neither remembers in a request that writes.
- Lines of the ledger by kind: `LedgerDisclosure::countedByKind()` once, then `openOf()` and `withheldOf()` from its answer, and `first()` for the page. Never `kindOf()` over the whole ledger for each of the three.
- The legal centre keeps nothing else: tower, morning summary, calendar and inbox are worked out anew each time.
- Only plain arrays can be kept (`cache.serializable_classes` is false). What a key has to hold: `sec` §7.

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
- **The version.** An observation of V5 never raises `KpiCacheVersion`: no page would be kept any more. V5 has its own version for each company (profile version and a number of its evidence).

## 6. Limits that stand
- The control tower, the calendar and the inbox are over their budget at the size of §1 with nothing kept; tax and readiness are worked out live for each entity.
- One version for all accounts: a reading of one empties the answers of the other.
- The quality sweep reads whole tables; adding up before the join, a two-step distinct count, an index on `uom_id` and more `work_mem` were tried and bring nothing. Only keeping its findings helps.
- A package of evidence prints through the browser for longer than a request should last: it belongs in the queue.
