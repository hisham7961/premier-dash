# Performance checks

How the API's response times were measured, and how to measure them again. The numbers these
scripts produced are in [`docs/v2/PERFORMANCE.md`](../../docs/v2/PERFORMANCE.md) for V2,
[`docs/v3/PERFORMANCE_RESULTS.md`](../../docs/v3/PERFORMANCE_RESULTS.md) for V3 and
[`docs/v4/PERFORMANCE_RESULTS.md`](../../docs/v4/PERFORMANCE_RESULTS.md) for V4, and for the strategic center in
section 1 of [`docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md`](../../docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md);
this file is only about the method.

One command makes everything the V4 page shows, from an empty database to its tables, and drops the
databases it made:

```bash
bash tools/bench/all.sh                                   # small: a quarter of an hour, twice that on a busy machine
BEFORE=d61d8c7 PUBLISH=1 bash tools/bench/all.sh large    # the size V3 was measured at: some hours
```

`BEFORE` asks the release at that commit the same questions on the same data, and `PUBLISH=1` writes
the tables into the document. Most of the hours go into loading. `KEEP=1` leaves the database of a run
where it is, and `LOADED=premier_bench_all` measures it again without loading. Its other switches stand at
the top of the script.

The scripts are separate on purpose. One builds a dataset big enough for the question to mean
anything, one copies it into a second Odoo connection, one puts a legal centre's records over both, and
the others measure. Pointing those at a database the first three did not build — a restored copy of the
business's own, never the one people work on — is a supported and better measurement, because the shape
of real trading is not something a generator knows.

```bash
createdb premier_bench
cd backend && DB_DATABASE=premier_bench php artisan migrate --force && cd ..

php tools/bench/dataset.php --database=premier_bench                          # --scale=1 for the published size
php tools/bench/second-connection.php --database=premier_bench
php tools/bench/legal-records.php --database=premier_bench --world=pd_demo    # --groups=4 --depth=20 --package=25

php tools/bench/every-address.php --database=premier_bench
php tools/bench/api.php --database=premier_bench --part=legal --json=legal.json
php tools/bench/api.php --database=premier_bench --part=business --json=business.json
php tools/bench/beside-evaluation.php --database=premier_bench --json=beside.json
```

Without a size each works on a small dataset and is over in about a minute. That shows that the script
works and catches a page that asks once for every line it draws; it says nothing about the size a
business has. Set `CACHE_STORE=array` where the Redis of the installation holds something of value, and
always for `--cold`, which empties the store it is given.

A dashboard keeps its answer for some minutes, so its figure is that of a kept one. `--cold` asks with
nothing kept, which is what the first reader after those minutes waits for. `all.sh` does that for the
pages that keep something, and the results have a table for it.

Every page is asked with the 512 MB one request of the release has (`infrastructure/php/php.ini`), so a page
that would fail for want of memory ends the run instead of being measured as a slow one.

What the checks of data quality found is kept in the database and not in the cache, so the first request of the
data quality page works it out and the next ones read it. To time the first again, empty `quality_findings_kept`.

A statement that has run for two minutes is ended, and the page that asked it is named as failed with that
reason, so that one page without an end does not hold up the hours of the others. `PATIENCE=300` in the
environment gives it five.

A restored copy has the people of the business, their telephones and its keys in it. While one of the
scripts that ask the platform runs, no mail and no notice is sent, no request reaches another machine and
no job waits where the workers of the installation would take it: `quiet.php`, and `beside-evaluation.php`
for the workers it starts.

V3 §48 asks for the benchmark to be run "with multiple Odoo connections and companies" against
"synthetic datasets containing overlapping Odoo IDs between connections". That is what
`second-connection.php` is for, and why it is a separate step: the first script builds one
account's worth of trading, the second makes a second account that happens to use the same Odoo
IDs for different records.

## `dataset.php` — the fixture

Fills the mirror tables directly with bulk `INSERT … SELECT FROM generate_series`. At `--scale=1` three
million rows in about a minute and a half, deterministically: the same options produce the same database,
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

V2 left out purchase orders, stock moves, shipments, subscriptions and dashboards. §48 names
most of those as surfaces to test, so the V3 pass fills them: purchase orders and their lines,
inbound receipts whose lead time is a property of the supplier, a stock move per order line,
subscription plans and a promoted share of the order book, reorder thresholds, and a dashboard
built from the executive template.

What it still leaves out: supplier invoices, payable ledger lines, sales targets, budgets and the
AI corpus. Those surfaces are therefore not measured, and the result documents say so rather than
quoting a fast number for a query that read an empty table.

One caution, stated here because it is the easiest thing in this directory to misread. The
subscription observations the fixture writes are **synthetic history** — month-end snapshots
invented so the cohort and churn queries have something to group. Odoo keeps no such history and
it cannot be backfilled; see
[`docs/v3/SUBSCRIPTION_INTELLIGENCE.md`](../../docs/v3/SUBSCRIPTION_INTELLIGENCE.md). They exist
to measure the shape of a query, never to demonstrate that history is obtainable.

### Options

| Option | Default | |
|---|---|---|
| `--database` | `premier_bench` | Must contain `bench` or `perf`, or `--force` |
| `--fresh` | off | Accepted and not needed: a load wants a new database, because an audit trail cannot be emptied |
| `--scale` | 0.05 | How much of the volumes below. 1 is what V2 and V3 published at; a volume given by name stands as it was given |
| `--orders` | 60000 | Per company |
| `--invoices` | 75000 | Per company |
| `--payments` | 90000 | Per company |
| `--partners` | 6000 | Split between the companies |
| `--products` | 8000 | Split between the companies |
| `--balances` | 20000 | Per company |
| `--purchases` | 20000 | Purchase orders per company |
| `--subscriptions` | 8 | Percent of the order book promoted to a subscription |
| `--months` | 17 | Month-ends of synthetic subscription observations, plus the current one |
| `--from` `--to` | 2021-01-01, yesterday | The trading span |

`--to` defaults to yesterday rather than to a fixed date because three V3 surfaces — cash flow,
upcoming renewals and the stockout scan — look **forward** from today. A dataset that stops a
year in the past makes all three measure how fast the product reports an empty future. Volumes do
not depend on it, only the spread of dates, so two runs on different days stay comparable.

It fills a whole database, so the database name has to say what it is. That check is the only thing
standing between the script and someone's real mirror.

## `api.php` — the measurement

Each case is a real request through `Illuminate\Contracts\Http\Kernel`, in-process, with a
Sanctum bearer token. Route resolution, authentication, the permission middleware, the form
request, the query, the serialisation and the JSON encoding are all inside the figure. Calling a
controller method directly would leave most of that out.

Between runs the scoped container bindings are forgotten, the auth guards are reset and the route
lets go of its controller, because behind a web server every request begins without any of them.
Otherwise the second request reuses the first one's resolved company context and whatever its
services remembered, and reads faster than it ever would there.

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
claims cannot be read as a clean pass: **2** when a case was withheld as empty, **1** when a case
failed outright with a non-200. A failure outranks an empty case, because a 404 answered in four
milliseconds measured nothing at all while looking like the fastest row in the table — which is
exactly the state the two counterparty-profile cases were in for a cycle.

### Every case states its scope

`ResolveCompanyContext` treated a read naming companies as a choice and stored it, so the harness
used to measure its own residue: the four `scope:` cases rewrote `user_preferences` mid-run, and
every silent case after them was answered at whatever they had left behind — a different scope
depending on the order the cases ran in, and a different one again on the next pass. The table in
`docs/v3/PERFORMANCE_RESULTS.md` is headed as four companies over two connections; most of its
rows were measured at something narrower than that, and nothing in the output said so.

So every case that does not name a scope of its own is given `companies=all`, which is both the
scope the table is published at and the one scope `ScopeSelection::remember()` never stores — a
case asking for it neither inherits a selection nor leaves one. The four cases that deliberately
measure a narrower scope keep it, and the stored selection is cleared before the run and again
before every case. Each row then carries `scope_asked` and `scope_resolved` into the JSON, so a
published figure says what it was measured over.

`scope-selfcheck.sh` is what holds that: the same cases twice, the second time `--reverse`, with
the scope each case was answered at compared between the two. It fails on the harness as it was.

```bash
bash tools/bench/scope-selfcheck.sh storage/bench
```

### Options

| Option | Default | |
|---|---|---|
| `--database` | `premier_bench` | |
| `--part` | `all` | `business` asks what V2 and V3 asked, `legal` the legal centre |
| `--runs` | 3 | Timed runs per case, and the fewest it takes. The published passes used 15 |
| `--cold` | off | Flush the whole cache before **every** run |
| `--user` | the first owner who can sign in | Whose permissions the requests carry |
| `--filter` | — | Substrings of case names, comma-separated; a case matching any is kept |
| `--reverse` | off | Run the kept cases back to front |
| `--later` | off | A file that a worker writes is timed to the answer that says so (202), and nobody writes it. Without it such a case is a failure |
| `--json` | — | Write the results as JSON as well |

The period under test is read from the data rather than assumed, so a dataset whose trading
stopped last year is still measured over months that have something in them. The all-history case
is clamped to five years, because `AnalyticsRequest` refuses a longer range with a 422 and a
benchmark case that measures a validation failure measures nothing.

### Reading `p50`, `p95` and `work`

`p95` is the nearest-rank 95th percentile, which at any `--runs` below 20 is simply the slowest
run observed. Read it as the worst case seen, not as a tail estimate: at 15 runs it is one sample,
and a run that collides with other work on the machine lands in it. **Compare `p50` between two
passes** — it is the figure that moves when the code moves. **Compare `p95` against a target** —
a target the slowest run clears is a target the endpoint clears. A pass with more `--runs` has
more chances to catch an outlier, so two passes with different run counts are comparable on `p50`
and not on `p95`.

`work` is how long the processors were busy with a request: this script, a program it starts and the process
of the database that answers it, together. Of the counted requests it is the least, because what else runs on
the machine makes a processor slower and never faster. A request that waits behind somebody else's work takes
longer and works no longer. **So compare `work` between two releases on a machine that others use**, where
the times say as much about them. It does not say how long the disk was waited for, a query that the database
divides among several processes is counted in part, and there is none where the database runs on another
machine. The browser that prints a PDF is counted in part as well: of the 6 to 7 seconds that 104 pages of a
package of evidence took it, 1.4 stand in the figure.

---

## The legal centre

`legal-records.php` puts a legal centre's records over the mirror. It takes the invented world
`tools/screens/demo/legal.php` writes, which is right in every detail and small, and repeats what belongs
to a company: `--groups` times as companies of their own, the first group over the first Odoo account and
the second over the second, `--depth` times inside each, and `--package` times deeper in the one company
whose package of evidence is timed. How to fill a world stands at the top of that script; `all.sh` does it.

`legal-cases.php` holds the cases and a budget for each, which `api.php --part=legal` asks like any other:
the control tower, the registers, the calendar, products and their markets, search, what is found of law,
rules and papers on a question, the tax pages and the audit of the books of each account, the files and a
large package of evidence. A case that makes a file is timed to the answer, and what it wrote is taken
back.

`every-address.php` asks every address of the centre once, with a record found for each number in it, and
names those that break, that ask the database more often than `--over`, or that answer with more than
`--kb`. What it names as not asked had no record to be asked about. With `--of=platform` it asks the
business pages and the administration too: what a join of two branches leaves behind breaks one page
altogether, and `php -l` says nothing about it.

`beside-evaluation.php` asks the business pages alone, beside `premier:evaluate-obligations` over every
company with as many workers as production has, and alone again. A page is called slowed only where that
is more than its two passes alone differ by.

`publish.py` turns what these left into the tables of the document. What the figures mean is written
around them by a person.

---

## The strategic center

One command takes every figure of section 1 again. It makes a copy of the database and of the world, brings both to
this release, fills the first, asks, and drops both:

```bash
tools/bench/center.sh premier_bench_all pd_demo storage/bench/center              # an hour to two on four processors
RUNS=1 WHAT=center tools/bench/center.sh premier_bench_all pd_demo /tmp/center    # the pages of the center alone
```

`premier_bench_all` is what `KEEP=1 bash tools/bench/all.sh large` leaves behind, and `pd_demo` a world with the center
in it, as the top of [`tools/screens/demo/legal.php`](../screens/demo/legal.php) says. The tables are in `speed.md` in the folder named.

`strategy-records.php` writes the records. As with the legal centre it takes what the invented world has, which is
right in every detail and small, and repeats it. What a competitor sells and what was seen of it is in no world in
such numbers, so that it makes itself. `center.sh` asks for a busy group after its first year:

| Asked for | What it stands for | What it comes to |
|---|---|---|
| `--companies=8` | A group that uses the center in eight companies, over both Odoo accounts | 8 |
| `--breadth=4` | What a company has several of: each with 88 competitors, 36 markets, 380 opportunities, 16 papers, 16 plans | 704, 288, 3,040, 128 and 128; 640 objectives, 1,280 initiatives, 288 decisions |
| `--months=12` | What is written every day, for as long as nothing is let go of: watches, findings, incidents, briefs, the steps of the officer | 8,928 incidents, 22,944 findings, 28,512 remedies, 7,392 briefs, 1,728 forecasts, 18,976 steps |
| `--items=12` | What is followed of one competitor, each on a page of its own | 8,608 things on 9,376 pages |
| `--looks=26` | A look every fortnight for a year. Every look leaves a version of the page, what was seen on it, a price and its evidence; one in three finds another price | 220,448 versions, 660,768 observations, 231,360 prices, 74,112 changes, 435,072 pieces of evidence |

That is 3.2 million records and 2.4 GB, beside the six years of trading and the legal centre that are there already.
Unlike a real installation nobody has set incidents aside and nothing was let go of, so its lists are longer.

`strategy-pages.json` names what each page of the center asks for when it opens. `asked-by-pages.mjs` writes it, by
opening every page of `screens.json` in a browser over a demo world and listening. Run it again when a page was added.

`strategy-pages.php` asks it, as the browser does: `first` is the slowest answer of the page with nothing kept, which is
what the first reader after a change waits for, `next` the same for the one after, `together` all of them one after
another. `stmts` and `again` are its statements and how often one of them was asked, `MB` the memory of the largest. What
the shell asks beside every page has a row of its own. A list has 700 ms, one record 1,000 ms, and what asks every
register at once 2,000 ms, as in the legal centre. `--show=<part of an address>` prints the statements an answer spent its time on.

`beside-research.php` asks the center and the two halves of the business and legal pages alone, beside the lane
`research`, and alone again, and writes the tables. `research-walk.php` is a worker of the lane that never rests: it reads the
pages of the competitors one after another with the code of the lane, through its tunnel and over TLS, from a server on
this machine that answers for every name with a shop whose prices change. Between two pages of a real site the lane waits three seconds; here it does not, so
a page that keeps its time beside this keeps it beside the real one.

---

## The workforce center

One command takes every figure of part 1 of [`docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md`](../../docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md) again. It makes a
copy of the database and of the world, brings both to this release, fills the first, asks, and drops both:

```bash
tools/bench/workforce.sh premier_bench_all pd_world_v6 storage/bench/workforce       # with nothing else on the machine
WHAT=queue tools/bench/workforce.sh premier_bench_all pd_world_v6 /tmp/workforce     # one part by itself
INTO=docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md tools/bench/workforce.sh premier_bench_all pd_world_v6 storage/bench/workforce
```

`premier_bench_all` is the same as above and `pd_world_v6` a world with both centers in it. What stands in the folder is not done again, so after a cut the same command
goes on with the part it was in. The top of the script names every part and every switch.

| Script | What it does |
|---|---|
| `workforce-records.php` | Lays down a grown workforce: offices of several sizes and a year of their work |
| `workforce-pages.php` | Asks what each page of the center asks, with its time and its statements, or with `--grows=yes` whether an address asks more in a larger office |
| `asked-more.php` | Lays three countings side by side, question by question: the release before, this one with the center off, this one with it on and nobody at work. A count does not depend on the machine |
| `beside-workforce.php` | Asks the business, the law and both centers alone, beside the lane at full, and alone again. `--what=queue` measures the lane: pieces a minute, how long work waits and takes, by one worker and by all; an office with three orders beside one with 300; how long until an event reaches somebody who looks; how long until nothing works after a stop |
| `workforce-lane.php` | What the one above needs of the platform: it employs, gives work, keeps the lane fed and reads the clock of the database. As a server it gives the prepared answers |
| `workforce-tables.py` | The tables of a folder, and their place in the document |
| [`../office/measure.mjs`](../office/measure.mjs) | The office in a browser with 10 to 300 employees: what is loaded, when the first picture stands, what is drawn; nothing while hidden or at rest; a lost graphics card; the light plan and the list |

The lane works out of a Redis of its own on another port, which is ended with it, and only in a database whose name says `bench`. **No model is asked.** The skills of the first half ask none; for the second a server on
this machine answers after some seconds with what was prepared, and the table says so.

---

## The other scripts here

`api.php` answers "how long does this request take". These answer the questions that follow.

| Script | What it does |
|---|---|
| `second-connection.php` | Copies the whole mirror into a second Odoo connection, keeping every `odoo_id` exactly as it was, so the two accounts collide on source identity throughout — §48's "overlapping Odoo IDs between connections", and the only fixture in which a record merged on `odoo_id` alone would produce a visibly wrong figure. Local keys are offset; foreign keys inside the copy set move with them; the rate calendar is rebuilt at the end. |
| `residual-forms.php` | Times the correlated and pre-aggregated forms of the receivables-residual query against each other, checks they return the same number to the last decimal, and prints both plans. |
| `currency-months.php` | Counts the currency-months `MissingCurrencyRates` has to cover — which is what the per-month `exists()` loop it replaced cost in queries — and reports what the current form costs. |
| `against.sh` | Two releases, each on tables of its own making: the release before is asked on the database as it left it, a copy is brought to this release by its own migrations and asked the same, and `publish.py --against=` writes the tables of `docs/pre-v5-review/PERFORMANCE_RESULTS.md`. `BEFORE=<commit> bash tools/bench/against.sh <database>` |
| `before-after.sh` | The three passes published in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`: the PHP conversion fold with the ceiling lifted, the PHP fold as shipped, and the SQL fold — run back to back on one machine state, because figures taken on different machines are not comparable. Writes three JSON files. |
| `before-after-table.py` | Turns those three files into the markdown tables in that document. |
| `statements.php` | One case, with every statement it runs timed; `EXPLAIN ANALYZE` on a chosen statement; which statements repeat; and a statement run with and without PostgreSQL JIT. This is where a published root cause comes from. |
| `scope-selfcheck.sh` | Runs a handful of cases forwards and then backwards and compares the company scope each was answered at. Not the times — those move with the machine — but the scope, because a case whose scope depends on what ran before it is not a measurement. |
| `fold-answers.php` | Captures the three widest money answers as JSON so the SQL fold and the PHP fold can be compared at production volume with `diff`. An identical diff is the evidence that moving conversion into SQL moved no figure. |

```bash
bash tools/bench/before-after.sh storage/bench 5
python3 tools/bench/before-after-table.py storage/bench
```

Forcing the PHP fold means deleting the rate calendar's state row, which is what
`RateCalendar::isFresh()` reads. That is not a contrivance for the benchmark: it is the state of a
database that has been migrated and has not yet synced.

---

## A grown workforce, and what its pages ask

`workforce-records.php` lays five offices into a copy of the database, with 10, 30, 60 and 300 employees in the companies and 40 in the
office of the group, and a year of their work. Every row goes in the way the platform keeps it; a table of the center that stays empty is named with the reason. Only a database whose name says `bench` is written into.

| Scale | What it comes to | Takes |
|---|---|---|
| `--scale=full` | 440 employees, 53,470 pieces of work, 1,088,857 checks, 628,461 events, 266,135 steps of runs, 51,087 results, 17,600 papers of knowledge: 2.59 million records, 1.6 GB | 4 minutes |
| `--scale=small` | 52 employees in the same five offices, 72,389 records | 11 seconds |

`workforce-pages.json` names what each page asks for when it opens; `CENTER=workforce asked-by-pages.mjs` writes it. `workforce-pages.php` asks
it, with the switches and in the table of `strategy-pages.php` (both stand on `pages-asked.php`), and beside the pages the office as it opens, what changed since a number, the general search, the recall
of an employee with its rights, the files, the costs and the queue. `rows` is what the database read for it, `KB` the size of the answer.

```bash
php tools/bench/workforce-pages.php --database=premier_bench_v6                    # the largest office, as the owner
php tools/bench/workforce-pages.php --database=premier_bench_v6 --reader=one       # as somebody who holds one company
php tools/bench/workforce-pages.php --database=premier_bench_v6 --grows=2,1        # how often each address asks in an office of 60 and in one of 300
php tools/bench/workforce-pages.php --database=premier_bench_v6 --show=/tower      # what is asked again there, and what takes long
```

How often an address asks does not depend on the machine: `--grows` ends with 1 where one asks more often in the largest office than in the one before it. Below
some thirty employees an office has nothing yet of some kind of record, and an address asks less for that reason alone. The tests
`WhatTheCenterAsksOfTheDatabaseTest` and `WhatATrialAsksOfTheDatabaseTest` hold the same over invented records.
