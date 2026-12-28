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
| The business of the center | `php tools/v7/world/Make.php large` over the world of the demonstration: 5 companies of their own in 4 currencies, 2 years, **1,049,865 orders**, 723,480 charges, 212,737 events of cases, 203,859 parcels, 48,738 refunds, 989,111 records of the fabric in all — 5.8 GB. The first company has every other source besides, so no page is without anything to read, and the eleven registers of the center hold rows |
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
| Address | Aim | First reader p50 | p95 | The next, p95 | Questions | One of them asked | Rows the database read | KB |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `views/commerce.products` | 2,000 | 78,648 | 91,802 | 69 | 79 | 12 × | 69,467,153 | 409 |
| `views/commerce.audit` | 2,000 | 67,896 | 81,888 | 74 | 127 | 24 × | 56,305,692 | 46 |
| `views/commerce.catalogue` | 2,000 | 39,359 | 43,329 | 65 | 59 | 12 × | 36,889,463 | 17 |
| `views/marketing.customers` | 2,000 | 28,589 | 36,252 | 70 | 122 | 30 × | 28,024,275 | 56 |
| `views/marketing.overview` | 2,000 | 29,696 | 33,223 | 64 | 156 | 30 × | 28,054,761 | 278 |
| `views/commerce.prices` | 2,000 | 26,180 | 28,864 | 65 | 87 | 12 × | 24,953,363 | 113 |
| `views/commerce.channels` | 2,000 | 15,402 | 17,452 | 64 | 87 | 18 × | 14,117,184 | 87 |
| `views/commerce.orders` | 2,000 | 9,636 | 11,102 | 80 | 82 | 12 × | 1,032,210 | 108 |
| `views/commerce.returns` | 2,000 | 9,607 | 10,689 | 71 | 99 | 24 × | 1,087,952 | 182 |
| `views/commerce.selling` | 2,000 | 7,640 | 9,366 | 92 | 92 | 18 × | 652,021 | 123 |
| `views/supply.overview` | 2,000 | 3,699 | 3,792 | 59 | 142 | 42 × | 17,588,398 | 39 |
| `views/supply.lots` | 2,000 | 3,589 | 3,626 | 152 | 93 | 18 × | 17,557,608 | 55 |
| `views/excellence.ahead` | 2,000 | 773 | 1,743 | 762 | 135 | 54 × | 5,239,623 | 21 |
| `views/excellence.today` | 2,000 | 783 | 1,684 | 1,443 | 192 | 54 × | 5,241,609 | 35 |
| `views/figures/{figure}` | 1,000 | 1,292 | 1,541 | 1,348 | 184 | 72 × | 1,128,788 | 9 |
| `views/excellence.improvements` | 2,000 | 255 | 1,298 | 958 | 166 | 24 × | 13,095 | 25 |
<!-- end -->

**Forty-two addresses ask the database more than 90 times** for one answer. The worst are
`improvements/choices` (377), `views/treasury.ahead` (345), `views/treasury.plan` (340), `views/tower.today` (231) and
`views/tower.report` (231). One statement of `views/figures/{figure}` is asked 72 times over, which is a question asked
once for every row it names, and `improvements/choices` asks one 224 times over.

### What was mended here, and what is left for the owner to weigh

**Five views answered nothing at all** over this business: `treasury.plan`, `treasury.outlook`, `treasury.committed`,
`treasury.due` and `excellence.plans` all answered 500. `Commitments` handed the tax liabilities themselves where the
cost that repeats asks for the numbers of the entries they are, so the database was given an object where a string
belongs. Mended in `161aac7da`, with a test that was red before it (`OnePaymentCountsOnceTest::a_tax_the_books_hold_as_an_entry_leaves_the_plan_standing`).
Measured again afterwards, on the same quiet machine: `treasury.plan` 887 ms first and 874 ms next, `treasury.outlook`
863 and 902, `treasury.committed` 638 and 650, `treasury.due` and `excellence.plans` answer. They are inside the aim of
a view that asks every register (2,000 ms) and `plan` and `outlook` are over the aim of the next reader (700 ms),
because they keep nothing: each of them still asks the database more than 330 times.

## 2. What the way does to a database in use

- **Every migration only adds.** No table and no column of an older release is renamed or removed, and nothing is seeded again. There are 65, and 124 tables more than before.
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

**In containers**, on machines of GitHub's, on 28 December 2026 ([run 52196322078](https://github.com/hisham7961/premier-dash/actions/runs/52196322078), over `e956c31f8`): `tools/upgrade/containers.sh` goes the way of [../UPGRADE.md](../UPGRADE.md) with Docker, step by step, with the backup, a restore into an empty machine and each of the three ways back.

| From | Records written down before | Migrations | Afterwards |
|---|---|---|---|
| V6, `fe8ed395` | 1,380 in 541 tables | 65 | every record from before as it was after the upgrade, after each way back and after going forward again; the older release opened and knew the owner each time; no error written down |
| V5, `d52fdb57` | 1,239 in 478 tables | 107 | the same |

It is started by hand, as the job `upgrade` of `ci.yml`, and once more over the last state of the release.

**Could not be tried here:** your own data and your server, people working meanwhile, and a provider that answers. Rehearse it with a copy of your own:

```bash
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh            # from V6
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh d52fdb57   # from V5
```
