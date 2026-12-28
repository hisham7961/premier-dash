# The connectivity center: speed, the way to it, and the way back

What this release (V7) asks of the machine, how an installation of V6 (`fe8ed395`) or V5 (`d52fdb57`) comes to it, and how it goes back.
Every command for Docker and for a host stands in [../UPGRADE.md](../UPGRADE.md), and what to do when something is not as it should be in [RUNBOOKS.md](RUNBOOKS.md).

| Part | |
|---|---|
| 1 | Speed |
| 2 | What the way does to a database in use |
| 3 | The ways back, and what each loses |
| 4 | What was rehearsed, and what could not be |

## 1. Speed

How it was taken is in [`tools/bench/README.md`](../../tools/bench/README.md); what is new for this release are
[`tools/bench/center7-pages.php`](../../tools/bench/center7-pages.php), which asks every address of the center, and
[`tools/bench/center7-works.php`](../../tools/bench/center7-works.php), which runs its long works and takes things away
in the middle of one. Everything V5 and V6 used is used again, so a row here reads beside a row of
[`../v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md`](../v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md).

| | |
|---|---|
| Measured on | 28 December 2026, over commit `161aac7da` of `claude/v7-enterprise-connectivity` |
| The machine | One of 4 processors and 16 GB, PostgreSQL 16 (`shared_buffers` 128 MB, `work_mem` 4 MB, `effective_cache_size` 4 GB, `jit` off on the server), PHP 8.3, Redis for what is kept and for the line. **Nothing else ran while a figure was taken**: the load of the machine stands above or beside each table, and anything of ours that builds, tests or draws was stopped first |
| The business of the center | `php tools/v7/world/Make.php large` over the world of the demonstration: 5 companies of their own in 4 currencies, 2 years, **1,049,865 orders**, 723,480 charges, 212,737 events of cases, 203,859 parcels, 48,738 refunds, 989,111 records of the fabric when the pages were measured and 2,356,858 when the long works were, the rows the drills wrote among them — 5.8 GB. The first company has every other source besides, so no page is without anything to read, and the eleven registers of the center hold rows |
| The business of V1 to V6 | What `dataset.php --scale=1` lays down, the size V4 to V6 were measured at: **300,000 invoices**, 240,000 orders, 3,935,208 rows in all over two Odoo accounts with overlapping native ids, and a legal centre over both — 3.3 GB |
| p50 and p95 | The nearest-rank middle and 95th of the runs of one address. Below 20 runs the 95th is the slowest run of the set, as `api.php` has said since V2: p50 is the figure to compare between two passes, p95 the one to hold against an aim |
| The first reader and the next | "first" is asked with nothing kept (everything of the cache let go before each run), "next" is the same question again at once. A page of the center keeps its answer, so the second figure is what all but the first reader of those minutes waits for |

### What the center costs to open

Every GET address of the center is taken from the router itself, so none is forgotten when one is added, and every one of
the **102 views the server tells** is asked by its own name. 170 addresses answered; what there is no record of yet (an
improvement, a paper, an alert of a company that has none) is named at the foot of
[`backend/storage/bench/center7-pages.txt`](../../backend/storage/bench/center7-pages.txt) and not counted.

<!-- measured: the center, 28 December 2026, 7 runs an address, load 0.22 at the start and 0.98 at the end -->
| | Addresses | First reader, p95: middle of them | First reader, p95: the worst | The next reader, p95: middle | The next: worst |
|---|---:|---:|---:|---:|---:|
| What asks every register at once (a view) | 100 | 192 ms | 91,802 ms | 63 ms | 1,443 ms |
| One record | 14 | 60 ms | 1,541 ms | 61 ms | 1,348 ms |
| A list | 56 | 66 ms | 582 ms | 53 ms | 639 ms |
<!-- end -->

**The next reader is inside the aim everywhere but three addresses**, and well inside it: the middle view answers a kept
answer in 63 ms against 700. **The first reader is not.** Sixteen addresses are over their aim, and the ten worst are
all of commerce, marketing and supply over a million orders:

<!-- measured: over the aim, 28 December 2026, 7 runs an address -->
| Address, or the view it tells | Aim | First reader p50 | p95 | The next, p95 | Questions | One of them asked | Rows the database read | KB |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `commerce.products` | 2,000 | 78,648 | 91,802 | 69 | 79 | 12 × | 69,467,153 | 409 |
| `commerce.audit` | 2,000 | 67,896 | 81,888 | 74 | 127 | 24 × | 56,305,692 | 46 |
| `commerce.catalogue` | 2,000 | 39,359 | 43,329 | 65 | 59 | 12 × | 36,889,463 | 17 |
| `marketing.customers` | 2,000 | 28,589 | 36,252 | 70 | 122 | 30 × | 28,024,275 | 56 |
| `marketing.overview` | 2,000 | 29,696 | 33,223 | 64 | 156 | 30 × | 28,054,761 | 278 |
| `commerce.prices` | 2,000 | 26,180 | 28,864 | 65 | 87 | 12 × | 24,953,363 | 113 |
| `commerce.channels` | 2,000 | 15,402 | 17,452 | 64 | 87 | 18 × | 14,117,184 | 87 |
| `commerce.orders` | 2,000 | 9,636 | 11,102 | 80 | 82 | 12 × | 1,032,210 | 108 |
| `commerce.returns` | 2,000 | 9,607 | 10,689 | 71 | 99 | 24 × | 1,087,952 | 182 |
| `commerce.selling` | 2,000 | 7,640 | 9,366 | 92 | 92 | 18 × | 652,021 | 123 |
| `supply.overview` | 2,000 | 3,699 | 3,792 | 59 | 142 | 42 × | 17,588,398 | 39 |
| `supply.lots` | 2,000 | 3,589 | 3,626 | 152 | 93 | 18 × | 17,557,608 | 55 |
| `excellence.ahead` | 2,000 | 773 | 1,743 | 762 | 135 | 54 × | 5,239,623 | 21 |
| `excellence.today` | 2,000 | 783 | 1,684 | 1,443 | 192 | 54 × | 5,241,609 | 35 |
| `/api/v1/enterprise/views/figures/{figure}` | 1,000 | 1,292 | 1,541 | 1,348 | 184 | 72 × | 1,128,788 | 9 |
| `excellence.improvements` | 2,000 | 255 | 1,298 | 958 | 166 | 24 × | 13,095 | 25 |
<!-- end -->

One request may take 120 seconds in all ([../LIMITS.md](../LIMITS.md)). On a machine a third slower than this one, or over many more orders than a
million, the heaviest of these pages would be cut off for whoever asks first, and nothing would be kept for the next. The phone waits 25 seconds for
any answer (`mobile/lib/core/api_client.dart`), so over a million orders whoever asks first there for one of the six heaviest pages is told that it
took too long, and asks again. Whether they are worked out ahead of time, at night, is a question to the owner
([OWNER_DECISIONS.md](OWNER_DECISIONS.md), 15).

**Two of the ten ask less since that table was taken.** Where no company is told of by two sources, `marketing.overview` and `marketing.customers`
no longer look for one sale that stands twice, and the orders of a customer are put together by a number in place of a long mark. Over 300,000
invented orders, beside other work on the same machine, the overview went from 4.5 to 5.5 seconds for whoever asks first to 0.7 to 0.8, and the
customers, with the first of the two changes, from 2.3 to 2.7 to 1.7 to 2.0. Over the million of the table neither was measured again, so its figures stand.

**Forty-two addresses ask the database more than 90 times** for one answer. The worst are
`/api/v1/enterprise/companies/{entity}/improvements/choices` (377), `treasury.ahead` (345), `treasury.plan` (340), `tower.today` (231) and
`tower.report` (231). One statement of `/api/v1/enterprise/views/figures/{figure}` is asked 72 times over, which is a question asked
once for every row it names, and `/api/v1/enterprise/companies/{entity}/improvements/choices` asks one 224 times over.

### What was mended here, and what is left for the owner to weigh

**Seven views answered nothing at all** over this business: `treasury.plan`, `treasury.outlook`, `treasury.committed`,
`treasury.due`, `excellence.plans`, `tower.health` and `tower.targets` all answered 500. `Commitments` handed the tax liabilities themselves where the
cost that repeats asks for the numbers of the entries they are, so the database was given an object where a string
belongs. Mended in `161aac7da`, with a test that was red before it (`OnePaymentCountsOnceTest::a_tax_the_books_hold_as_an_entry_leaves_the_plan_standing`).
Measured again afterwards, on the same quiet machine: `treasury.plan` 887 ms first and 874 ms next, `treasury.outlook`
863 and 902, `treasury.committed` 638 and 650, `treasury.due` and `excellence.plans` answer. They are inside the aim of
a view that asks every register (2,000 ms) and `plan` and `outlook` are over the aim of the next reader (700 ms),
because they keep nothing: each of them still asks the database more than 330 times.
`tower.targets` and `tower.health` were asked again on the same day beside other work (load 7): both answer, the first in 2.1 seconds with 412 questions and
the second in 2.5 with 890, and whoever asks next waits 0.3 and 0.1. They are over the aim for whoever asks first, and are not among the sixteen of the table.

Measured again after the mend over the same business, three runs an address, load 0.24 rising to 1.35: of the sixteen
addresses of the treasury, three are over the aim of the next reader and six ask the database more than ninety times.
`treasury.ahead` is the worst of them at 836 ms first and 1,094 ms at the 95th, with 344 questions.

### What the long works cost

Taken with [`tools/bench/center7-works.php`](../../tools/bench/center7-works.php), which binds a provider of its own
that gives invented rows — no host of any provider is reached — and then drives the platform's own reading, its own
files and its own commands. The rows go into the orders of the shop of the busiest company, a stream that stands with
its manifest. Each figure below is one run on the quiet machine, with the load of the moment beside it.

<!-- measured: the long works, 28 December 2026, one run each, load 1.0 to 2.6 -->
| The work | Rows | Seconds | Rows a second | Slices | Questions | Memory | What it left |
|---|---:|---:|---:|---:|---:|---:|---|
| A reading of a provider | 100,000 | 40.7 | 2,455 | 3 | 2,159 | 89 MB | 99,800 fresh rows, 0 changed, whole |
| The same day read again at once | 100,000 | 36.4 | 2,749 | 3 | 1,659 | 85 MB | **nothing written, nothing changed**, whole |
| A file of 200,000 lines (10.1 MB of CSV), looked through, read as proposed and taken in | 200,000 | 74.0 | 2,703 | — | 3,676 | 140 MB | 200,000 read, 200,000 fresh, none refused, taken |
<!-- end -->

The four commands of the clock answer in under two seconds each, because each of them only puts the work of the night
into the line: `premier:things-match` 0.5 s and `premier:ties-work` 0.6 s (7 companies each), `premier:hub-due` 0.8 s,
`premier:hub-clear` 0.9 s, `premier:connect-due` 1.7 s (3 streams late). What the line then holds is the work itself.

The heaviest of that work is the tying of what belongs together. A month of one company with 100,000 invented orders, their payments,
280 payouts and the movements of the bank was gone over twice beside other work on the same machine (load 10, one run each): its ties took
26 seconds the first time and 56 when all of them stood already, its cases 61 and 92. `ManyAtOnceTest` holds each of the two rounds,
ties and cases together, under two minutes in every build.

### What survives when something is taken away

Every drill below took the thing away **in the middle of a reading** of 20,000 rows that stood nowhere before it, so
that what was written can be counted. After each one, the rows of that reading were counted against their keys: where
the two are equal and no row has a revision above one, nothing was taken in twice, and where the count is the whole
20,000 nothing was lost.

<!-- measured: the breaks, 28 December 2026, one run each, load 1.0 to 1.2 -->
| Taken away | How | Seconds (15.0 with nothing taken away) | Thrown | What the reading ended as | Rows written | Rows against keys |
|---|---|---:|---:|---|---:|---|
| The provider | it answers `provider_down` at a third of the way | 3.1 | 0 | **`partial`, and it says `provider_down`** | 5,000 of 20,000 | equal, no revision above one |
| The clock | a day forward in the middle | 15.0 | 0 | `whole` | 20,000 | equal, no revision above one |
| Redis | the service stopped for 6 seconds | 19.8 | 0 | `whole` | 20,000 | equal, no revision above one |
| The database | the service stopped for 8 seconds | 24.5 | 0 | `whole` | 20,000 | equal, no revision above one |
| The worker | `SIGKILL` after 15,000 of 60,000 rows | 12 + 36 | 0 | `whole`, taken up by another worker | 15,000 then 45,000 | 61,111 rows against 61,111 keys, no revision above one |
<!-- end -->

Three things are worth saying beside the table.

- **Nothing was thrown even when the database went away.** The reading asks again on a connection that was lost and
  carries on by itself; the 9.5 seconds it costs are the 8 the service was away plus what reconnecting takes.
- **A worker killed in the middle leaves the reading standing, leased to nobody that answers.** It was taken up by
  another worker 240 seconds later — the lease of `premier.connect.lease_seconds` — from the page the first had
  reached, and the two together wrote each row exactly once. Nobody has to do anything for that to happen.
- **A provider that stops answering ends the reading as `partial` and says so.** What was read stands; the stream is
  due again and the next reading begins at the mark, so the rest arrives without anybody asking.

### The first script of the web, and the page that leads on

**The first script of the web is 961 KB packed** (3,403,796 bytes unpacked, 960,632 packed). Where those bytes come
from was read from the map of the build: of the 3,334,896 bytes the map accounts for, **i18n is 72.0%** — `en.js`
703,675, `ar.js` 666,364 and the words of strategy, workforce and the center 1,028,192 between them. By language,
English is 1,237,223 bytes of it, Arabic 1,160,001, and what is not words 934,948. A build with the two dictionaries
emptied, to see what the rest weighs: **423,667 unpacked, 113,340 packed**. So **847 KB of the 938 KB a first page
waits for are dictionaries**, and in a session only one of the two languages is read.

Nothing was taken out here. Both dictionaries are fetched by name at the top of
[`backend/resources/js/i18n/index.js`](../../backend/resources/js/i18n/index.js), which says in as many words that a
locale is not fetched when it is needed, and a word that one dictionary is missing falls back to English, so neither
can simply go. Making the words of the second language arrive by themselves is a change to the first paint of every
page, and those files are being rewritten on the branch of the redesign. What it would be worth is above: the aim is
**a first script under 150 KB packed** once a page fetches one language.

**The page that leads on, with five thousand findings open**, holds its limits when nothing else runs on the machine:
`ThePagesThatLeadOnTest::test_with_five_thousand_open_findings_the_first_page_answers_in_time` answered **OK (1 test,
26 assertions) in 24.711 seconds** at a load of 0.16, against its own limits of under 2 seconds worked out and under 1
second kept for each of today, the alerts and the risks. The 4.06 seconds that were seen before were taken while five
other engineers were working the same four processors. Over the business of a million orders, and without those five
thousand extra findings, the three pages measure 363/472, 307/315 and 306/347 ms as first p50 and p95.

### The pages of V1 to V6, before this release and after it

The same 91 cases of `tools/bench/api.php` over the same 300,000 invoices, asked of the release before the center
(`f657d9837`, which is V6 finished) on `pd_bench7` and of this one on a copy of it brought to this release's tables by
its own migrations, three runs a case, the center off. The legal centre has no records in this database, so that part
of the harness answered EMPTY and **the 12 cases of the legal centre are not measured here**.

The two whole passes could not be given a quiet machine: the first ran at a load of 2.2 to 3.9 and the second at 8,
because six other engineers were working. Over every case that makes the second pass 1.2 to 1.5 times the first, which
is the load and not the release. **So the five slowest of them were taken again, both releases one after the other on a
quiet machine** (load 1.4 both times, three runs, the middle of them):

<!-- measured: five pages of V1 to V6, both releases, 28 December 2026, load 1.4 both ways, 3 runs -->
| Case | Before (f657d9837) p50 | This release p50 | × | p95 before | p95 now | Questions before | now |
|---|---:|---:|---:|---:|---:|---:|---:|
| `panel: product ranking` | 7,167 | 6,291 | **0.88** | 7,172 | 6,357 | 18 | 15 |
| `abc: revenue by product` | 3,637 | 3,531 | **0.97** | 4,002 | 4,281 | 13 | 12 |
| `report: sales by product` | 6,708 | 6,789 | 1.01 | 7,272 | 6,910 | 20 | 17 |
| `customers (by balance)` | 2,799 | 2,890 | 1.03 | 2,844 | 3,133 | 18 | 16 |
| `query: revenue by product` | 4,961 | 5,810 | 1.17 | 5,240 | 6,076 | 18 | 15 |
<!-- end -->

**Nothing of V1 to V6 became more than a fifth slower because of the center.** Two of the five are quicker than before,
three are between 1 and 17 percent slower, and every one of the five asks the database fewer questions than it did.
These five were over their aim before the center as well, by three to six times: they are the known slow pages of the
business of 300,000 invoices, and V7 neither made them nor mended them.

### The matching of a company that was never matched

Not a page, and found while measuring: `premier:things-match` put the night's work into the line, and one of its pieces
ran **eighteen minutes at a full processor without ending**. Reproduced over this business, company 15 and the kind
`customer`, in a transaction that was rolled back: 249,453 keys the sources tell, 135,477 pairs the rules are certain
of, and then `create temporary table things_to_ask` ran over thirteen minutes before it was cancelled.

What the database believed: `things_alike` is made and filled inside that transaction and **was never analysed**
(`reltuples -1, relpages 0`), and hanging the keys on their things writes to every row of `things_told`, after which
what was counted of it before no longer holds (809,124 estimated against the 249,453 that stand). The questions join
`things_told` four times. With those counts the plan put the whole join of the pairs against two sequential scans of
`things_told` **inside a loop over every key**: `explain` says cost 158,005. With both counts told, the same question
plans at cost 4,252 and the loop is gone.

Mended with two statements that change no answer: `analyze things_alike` where the rules have filled it
([`Rules.php`](../../backend/app/Domain/Fabric/Identity/Rules.php)) and `analyze things_told` where the keys have been
hung ([`Matcher.php`](../../backend/app/Domain/Fabric/Identity/Matcher.php)).

<!-- measured: the matching of company 15 after the mend, 28 December 2026 -->
| The kind | Keys told | Seconds | Of them in the database | Questions put to a person |
|---|---:|---:|---:|---:|
| `customer` | 249,453 | **182.9** (never ended before) | 175.0 over 205 statements | 0 |
| `order` | 236,047 | 47.1 | — | 0 |
| `product` | 116 | 23.4 | 23.3 over 48 statements | 0 |
| `campaign` | 14 | 1.5 | — | 7 |
| `project`, `place`, `supplier` | 12 together | 0.4 | — | 3 |
<!-- end -->

The whole night of that company is **about four and a quarter minutes**, where before it did not end. What a weak rule
may propose is still unbounded, which is the other half of the same danger; that bound decides what a person is asked,
so it is the owner's to say and nothing of it was changed here.

### What was not measured, and why

- **An hour of messages at the doors.** The business invented for this has no message waiting at a door
  (`connect_deliveries` is empty) and `premier:hub-due` answers "messages of 0 companies, events of 0" in 0.8 s. What a
  message costs to take in is therefore not measured here; the tests of the hub stand for what it does, not for what it
  costs.
- **The night's line worked off to the end.** The five commands put the night's work into the line in under two seconds
  each. A worker was set on the lanes `strategy` and `hub` and worked off 7 of the 19 pieces of work of one night in
  three minutes before it was stopped, so **matching the things of the sources and tying what follows are not measured
  to the end** over a million orders. What they cost belongs in the next piece that measures.
- **The disk taken away in the middle of a file.** It was done — where files are kept was made unwritable for four
  seconds between the look and the reading as proposed — and the file was taken in all the same, in 68 seconds against
  74, because by then the lines stand in the database and nothing more is written to the disk. So the drill holds
  nothing against the platform, and it proves less than the others do.
- **The 12 cases of the legal centre, before and after.** `pd_bench7` holds no company with a legal centre, so that
  half of `against.sh` answered EMPTY both ways. What the center did to those pages is therefore not measured.
- **The whole 91 cases of V1 to V6 on a quiet machine.** Only the five slowest were taken that way, because six other
  engineers needed the machine. The other 86 were measured, but under loads of 2 to 8 and so only their questions, not
  their milliseconds, say anything.
- **The matching of companies 16 to 19**, which the night does as well. Company 15 was measured kind by kind after the
  mend; the other four stand to be measured.
- **The compiler of queries of PostgreSQL (`jit`) with the slowest pages**, on and off. It is off on this machine, as it was for V4, V5 and V6. The tables of
  those releases, and the ones here, therefore hold for an installation that has it off. `config/database.php` sends
  `jit=off` with every connection unless `DB_JIT` says otherwise, so an installation does not inherit the server's
  setting by accident.

## 2. What the way does to a database in use

- **Every migration only adds.** No table and no column of an older release is renamed or removed, and nothing is seeded again. There are 66, and 124 tables more than before.
- **What stood there reads the same afterwards**, in every column it had, but for what an upgrade works out again anyway: where a duty of the law stands today.
- **Older tables that got something**: `budgets`, `strategy_guard_runs`, `strategy_guardians`, `strategy_inbox_marks`, `strategy_incidents` and `what_if_scenarios`. What was in them says nothing in the new columns.
- **What an upgrade writes by itself**: the 26 permissions of the center, given to nobody, and entries in the audit trail.
- **The center arrives empty and off**, for the installation and for every company. No account is connected, no command of the clock begins work, no provider is asked and no model.
  The menu names the center to nobody but the owner until somebody is given `enterprise.view`. Whoever has that while it is off reads that it is off.
- It can be run again at any time. A run that was cut off goes on from the first migration that is missing.

With Docker nothing is started that was not there: the lane `connect` is one more supervisor in the container `worker`. On a host restart `premier-horizon`.

**One setting of the database is new.** A backup, and putting one company back, hold a lock on every table and every index. The usual `max_locks_per_transaction` of 64 has room for 6,400 of them, and the
centers bring them close to that. The file for Docker sets 256. On a host set it yourself and start the database again. `premier:upgrade --dry-run` says when it is too few.

### How long, and who waits

Taken on 27 December 2026 with [`tools/upgrade/holds.php`](../../tools/upgrade/holds.php), on one development machine of 4 processors that did other work beside it. The database: 1,000,050 looks of guardians, 200,039 matters,
300,024 budgets, 50,011 scenarios, 500,080 tasks and 300,400 requests for approval, 3.4 GB.

| What | Time |
|---|---|
| The first 63 migrations | 8.5 seconds, and 19.9 on the way forward again after going back |
| Of these the longest: `2027_08_27_090000`, over the matters and the looks of the guardians | 3.4 seconds |
| Each of the others | under 0.6 seconds |
| `premier:before-older-release --write` | 10.6 seconds, with nothing of the center in use |
| `premier:upgrade` that brings it back | 10.1 seconds |
| `migrate:rollback` over those 63 | 4.2 to 100 seconds. The long one ran beside three other pieces of work |

Each migration is one transaction and holds what it touches until it ends:

| Older table | Nobody reads it for at most | Nobody writes to it for at most |
|---|---|---|
| `what_if_scenarios` | 0.4 seconds | 0.4 seconds |
| `budgets` | 0.3 seconds | 0.3 seconds |
| `strategy_incidents`, `strategy_guardians`, `strategy_guard_runs` | 0.3 seconds | 0.3 seconds |
| `legal_entities`, `users`, `approvals` | not at all | 1 second |
| `legal_risks`, `companies`, `legal_documents`, `legal_document_extractions` | not at all | 0.7 seconds |
| `strategy_brands`, `report_exports`, `strategy_decisions` | not at all | 0.1 seconds |

The two that came later each add one empty column, to `strategy_inbox_marks` and to `strategy_incidents`, in under 10 milliseconds. No other older table is held. The platform is stopped meanwhile in any case, by the order of [../UPGRADE.md](../UPGRADE.md) §2.

## 3. The ways back, and what each loses

First, for all three, with the code of this release: stop `nginx`, `worker` and `scheduler`.

| | A. The older release on this schema | B. The schema as well | C. The backup |
|---|---|---|---|
| When | Something of this release is in the way, and the older one shall go on with everything it has | The older release shall find its own schema, and what was done in the center is not needed | The database itself is damaged |
| Do | `premier:before-older-release --write` (`--to=v5` for V5), then the old images | `migrate:rollback --batch=<n> --force`, then the old images | `premier:after-restore --write`, `scripts/restore.sh` over the live database, then the old images |
| Lost | Nothing | Every record of the center, with its requests, notices, budgets, tasks and permissions | Everything since the backup |
| Not touched | Everything | Every record of the older release | |
| Coming forward again | `premier:upgrade`: nothing to migrate, and everything is there with its company, its source and its state | `premier:upgrade`: the center is empty and off | `premier:upgrade` |

**Turning it off is less than going back.** Where only the center is in question, turn it off on its page (`/enterprise`), or stop one company, one account or one kind of provider. Every record stays, nothing
is asked of a provider, and nothing has to be migrated.

### What A sets aside

An older release shows whatever stands in the lists the releases share. So what it has no word for is taken out of them first, whole and with its number, into `set_aside_by_v7`:

| What | How it comes back |
|---|---|
| Work on the task board, requests for approval with everything said about them, notices with their sending, files of reports | With the same number. What names it finds it again. No notice is sent a second time |
| Budgets, plans of budgets, goals of sales, saved questions and planned files in a figure that came with this release | The same |
| Scenarios of the business | The same |
| The guardians of the connected areas, their looks and what only they saw, with its ways out and its history | The same, and they look on from where they were |
| The permissions of the center, and who has them | Given again only to an account that still is what it was: one that was closed, got another role or lost a company meanwhile gets nothing back, and `premier:upgrade` says how many |
| Jobs of the center in any queue | Queued again |

- **A matter an older guardian saw as well stays**, and says what that one said. What a person decided about it meanwhile holds afterwards.
- **A matter from before that only a new guardian goes on with stays too**, as its own guardian last said it, and over where that one saw it no more.
- The records of the center itself lie in tables no older release reads. They are not moved.
- No provider is asked while an older release runs. A provider keeps what happened for a while and is asked for it afterwards; a message that knocks meanwhile finds no door, and what it told is read by the next reading.
- **A key that ends meanwhile ends.** Nobody is reminded of it by the older release.
- **The audit trail stays whole**, and so do the errors of the platform. Whoever may open the trail reads there what was done in the center.
- `premier:before-older-release` without `--write` says how much there is and changes nothing. With the workers running it refuses.

**What the older release shows with a bare name.** A plan of the strategic center that was handed in is never changed, also not here. A goal in it, or the measure of a decision, that asks for a figure of this release shows the
name of the figure and no value. On a page somebody laid out for themselves, a part with such a figure says that it is of a kind no longer offered, and the rest of the page stands. Both are right again after coming forward.

### What B removes

[../UPGRADE.md](../UPGRADE.md) §6 has it migration by migration. A matter an older guardian saw as well stays, in its words, and one that was closed as "not worth it" is closed as known, because the older release has no such answer.
Files a person brought in and reports that were made lie with the stored files and are named by nothing afterwards. Whoever wants the records later restores the backup.

### A backup, and what a restore leaves

`scripts/backup.sh` takes the whole database and every stored file, so nothing of the center needs a step of its own. The keys of the providers are in it, sealed with `APP_KEY`: without that key they are entered again, one by one.

`scripts/restore.sh` lets the database look at its own tables before anybody asks: a dump does not carry what it had learned about them, and in a trial with 100,000 orders and none of that known, looking for what does not agree stood for more than twelve minutes where it otherwise takes about one.

After a restore over the live database `premier:after-restore --write` puts away what belongs to the database that was replaced: work that waited, sign-ins, held places. A reading that was under way goes on by itself behind
its last whole page. **What only a person knows:** a stop, an account that was ended or a right that was taken away after the backup was taken is not in it. The command says whether the center is on and how many stops stand.
Look at the page of the accounts (`/enterprise/integrations`) before you start the workers.

## 4. What was rehearsed, and what could not be

On 27 December 2026, on PostgreSQL 16, with invented records, by [`tools/upgrade/rehearse.sh`](../../tools/upgrade/rehearse.sh). The older release was set up from its own commit and wrote the first
records. "The same" means each record compared by a checksum over every column it had, and the number of records of every table.

| Rehearsal | From V6 (`fe8ed395`) | From V5 (`d52fdb57`) |
|---|---|---|
| The starting point | 69,245 records in 536 of 538 tables, and the answers of 242 addresses | 69,104 records in 474 of 476 tables, 224 addresses |
| `premier:upgrade --dry-run` | Nothing changed | Nothing changed |
| `premier:upgrade`, twice | 65 migrations in 4.6 seconds, every record the same. The second run found nothing to do | 107 migrations in 5.5 seconds, the same |
| This release's own records, one for every table, for each new column of an older table and for each new word | 659 of 661 tables | 659 of 661 tables |
| A, then the older release, its own `premier:upgrade` and every address | 242 of 242 answer as before, and none says a word of the center but the trail and the errors | 224 of 224, the same |
| Forward out of A | Every record the same | The same, but for one piece of work an AI employee had: the person who answers for it has it since |
| B with all those records in place, then the older release | Every record of the older release the same, and so is the schema. 242 of 242 answer as before | The same, but for the wording of one rule. 224 of 224 |
| Forward out of B | Every record the same | The same |

The tables without a record need what cannot be invented: a registration bound to one approved act by its content, and a proposal that quotes a stored text word for word.

**With the center in use**, from a backup of V6 that `scripts/restore.sh` had put into an empty database, each of its 542 tables the same:

| | What came of it |
|---|---|
| The starting point | V6 with a year of its demonstration, four offices, matters of its guardians and 97,159 records in 541 tables |
| V6 beside the upgraded schema, before anybody uses the center | 839 addresses, records named in them and all, asked as the owner and as two who hold less: 2,517 answers. 2,511 are the same word by word. The other six are the trail and the lists of when the duties were worked out, which an upgrade does once more |
| The invented business goes through it: its accounts and their readings, ties, cases, figures and guardians, and an owner who decides | 186,521 records |
| A | 9 tasks, 1 request, 6 notices, 31 matters and what hangs on them, 26 permissions and 32 rights are set aside |
| V6 on that, against V6 on a copy where the schema was taken back | 2,516 of 2,517 answers are the same word by word. The other is the trail, which holds a line for each of the two ways |
| Forward out of A | Every record the same |
| B, and forward again | No record of V6 is gone. Those that say something else were changed by the use itself: a store's number on nine orders, and when something was last read or seen |

This is where a fault was found and mended: a matter of an older guardian that only a new one still saw went with the center on way B, and waited unseen on way A.

Tests hold the core of it in every build: `EachStepThereAndBackTest`, `ThereAndBackTest`, `WhatTheOlderReleaseIsNotShownTest`, `AMatterBothReleasesSeeTest`, `AfterRestoreTest` and `WhatIsNeverRemovedTest`.

**By another clock.** Tests that name a day, a month or a zone, or go on for minutes and hours, were begun a few minutes before midnight in Kuwait, with the clock of the server and that of the database moved alike: on an ordinary day,
on the last day of a month and of a year, on 29 February 2028 and on the day before it, and five minutes before Europe moves its clocks. None failed.

**In containers**, on machines of GitHub's, on 28 December 2026 ([run 52353187180](https://github.com/hisham7961/premier-dash/actions/runs/52353187180), over `fe5459e58`; no migration came after it): `tools/upgrade/containers.sh` goes the way of [../UPGRADE.md](../UPGRADE.md) with Docker, step by step, with the backup, a restore into an empty machine and each of the three ways back.

| From | Records written down before | Migrations | Afterwards |
|---|---|---|---|
| V6, `fe8ed395` | 1,380 in 541 tables | 66 | every record from before as it was after the upgrade, after each way back and after going forward again; the older release opened and knew the owner each time; no error written down |
| V5, `d52fdb57` | 1,240 in 478 tables | 108 | the same |

It is started by hand, as the job `upgrade` of `ci.yml`. The rehearsal above it on this machine was before the last migration, which widens one table by a column; the containers went the whole way with it.

**Could not be tried here:** your own data and your server, people working meanwhile, and a provider that answers. Rehearse it with a copy of your own:

```bash
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh            # from V6
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh d52fdb57   # from V5
```
