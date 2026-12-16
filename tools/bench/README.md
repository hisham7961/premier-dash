# Performance checks

How the API's response times were measured, and how to measure them again. The numbers these
scripts produced are in [`docs/v2/PERFORMANCE.md`](../../docs/v2/PERFORMANCE.md); this file is
only about the method.

Two scripts, and they are separate on purpose. One builds a dataset big enough for the question
to mean anything. The other measures. Pointing the second at a database the first did not build
— a real mirror, a staging copy — is a supported and better measurement, because the shape of
real trading is not something a generator knows.

```bash
createdb premier_bench
cd backend && DB_DATABASE=premier_bench php artisan migrate --force && cd ..

php tools/bench/dataset.php --database=premier_bench --fresh
php tools/bench/api.php --database=premier_bench
php tools/bench/api.php --database=premier_bench --cold
```

## `dataset.php` — the fixture

Fills the mirror tables directly with bulk `INSERT … SELECT FROM generate_series`. Three million
rows in about a minute and a half, deterministically: the same options produce the same database,
so a measurement can be repeated and compared.

It is **not** `premier:generate-demo`, and does not replace it.
`App\Domain\Odoo\Fixtures\DemoDatasetGenerator` writes records in Odoo's own shape, which then
pass through the real sync mappers; the figures it produces tie out, and the KPI tests assert
against hand-computed values from it. That is the authoritative fixture. It also generates about
fifty orders a month, so reaching production volume through it would mean two centuries of
history and several million JSON records through PHP mappers — minutes a run and gigabytes on
disk, to measure something the mappers are not part of.

So this one is a performance fixture and nothing else. Nothing in the test suite asserts against
it. The figures are plausible in shape rather than correct in accounting: they exist so the
aggregates have the right number of rows to add up, the right spread of dates, the right mix of
currencies and the right proportion of settled to open.

Within that, it is internally consistent, because a fixture that contradicts itself sends you
chasing application bugs that are not there:

- Every journal entry balances to zero.
- Each invoice's residual equals what the reconciliations actually applied to its receivable
  line, so the ageing figures and the invoice list agree.
- A document's company-currency amounts are its own amounts at the pair's rate.
- Inventory is valued at the product's own cost, so the authoritative valuation and the
  quantity-times-cost estimate beside it agree.
- Exchange rates cover every day of the span **and** every day since, because a stock valuation
  is an as-at-now question and a rate table that stops at the last invoice makes it withhold
  itself.

What it deliberately leaves out: purchase orders, supplier invoices, payable ledger lines, stock
moves, shipments, sales targets, notifications and saved analyses. Those surfaces are therefore
not measured, and `docs/v2/PERFORMANCE.md` says so rather than quoting a fast number for a query
that read an empty table.

### Options

| Option | Default | |
|---|---|---|
| `--database` | `premier_bench` | Must contain `bench` or `perf`, or `--force` |
| `--fresh` | off | Truncate first |
| `--orders` | 60000 | Per company |
| `--invoices` | 75000 | Per company |
| `--payments` | 90000 | Per company |
| `--partners` | 6000 | Split between the companies |
| `--products` | 8000 | Split between the companies |
| `--balances` | 20000 | Per company |
| `--from` `--to` | 2021-01-01, 2025-12-30 | The trading span |

It truncates tables, so the database name has to say what it is. That check is the only thing
standing between the script and someone's real mirror.

## `api.php` — the measurement

Each case is a real request through `Illuminate\Contracts\Http\Kernel`, in-process, with a
Sanctum bearer token. Route resolution, authentication, the permission middleware, the form
request, the query, the serialisation and the JSON encoding are all inside the figure. Calling a
controller method directly would leave most of that out.

Between runs the scoped container bindings are forgotten and the auth guards are reset, which is
what a worker does between requests. Without it the second request reuses the first one's
resolved company context and reads faster than it ever would behind a web server.

Rate limiters are replaced with unlimited ones **inside the script only**. The limiters have
their own tests; a benchmark that sent twenty-five analytics requests in four seconds would
otherwise be measuring 429s.

### Why every case asserts something

A metric whose data is missing answers in about a millisecond, and so does a list with no rows.
Both are honest answers from the product and both are worthless as a performance figure. Every
case therefore declares what a real answer looks like — a count of figures that must come back in
state `ok`, or a number of rows — and a case whose answer does not clear that bar is reported as
`EMPTY` rather than as a time.

This is not defensive dressing. The first run of this harness reported a dashboard answering in
four milliseconds; the dataset had no ledger, so every finance figure was withholding itself and
the four milliseconds were the cost of saying so. A fast number against an empty table is the
easiest performance score in the world to fabricate by accident.

The script exits non-zero when any case came back empty, so a run that measured less than it
claims cannot be read as a clean pass.

### Options

| Option | Default | |
|---|---|---|
| `--database` | `premier_bench` | |
| `--runs` | 25 | Timed runs per case, minimum 3 |
| `--cold` | off | Flush the whole cache before **every** run |
| `--user` | 1 | Whose permissions the requests carry |
| `--filter` | — | Substring of the case name |
| `--json` | — | Write the results as JSON as well |

The period under test is read from the data rather than assumed, so a dataset whose trading
stopped last year is still measured over months that have something in them.

---

## The other scripts here

`api.php` answers "how long does this request take". These answer the questions that follow.

| Script | What it does |
|---|---|
| `before-after.sh` | The three passes published in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`: the PHP conversion fold with the ceiling lifted, the PHP fold as shipped, and the SQL fold — run back to back on one machine state, because figures taken on different machines are not comparable. Writes three JSON files. |
| `before-after-table.py` | Turns those three files into the markdown tables in that document. |
| `statements.php` | One case, with every statement it runs timed; `EXPLAIN ANALYZE` on a chosen statement; which statements repeat; and a statement run with and without PostgreSQL JIT. This is where a published root cause comes from. |
| `fold-answers.php` | Captures the three widest money answers as JSON so the SQL fold and the PHP fold can be compared at production volume with `diff`. An identical diff is the evidence that moving conversion into SQL moved no figure. |

```bash
bash tools/bench/before-after.sh storage/bench 5
python3 tools/bench/before-after-table.py storage/bench
```

Forcing the PHP fold means deleting the rate calendar's state row, which is what
`RateCalendar::isFresh()` reads. That is not a contrivance for the benchmark: it is the state of a
database that has been migrated and has not yet synced.
