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

<!-- Written by the piece that measures it. -->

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
