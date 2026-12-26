# The workforce center: speed, the way to it, and the way back

What this release (V6) asks of the machine, how an installation of V5 (`d52fdb57`) or V4 (`fb44e9e6`) comes to it, and how it goes back.
Every command for Docker and for a host stands in [../UPGRADE.md](../UPGRADE.md); running the center day by day is in [OPERATORS_GUIDE.md](OPERATORS_GUIDE.md).

| Part | |
|---|---|
| 1 | Speed |
| 2 | From the release before to this one |
| 3 | The ways back |
| 4 | A backup, and what a restore leaves |
| 5 | Time and locks |
| 6 | What was rehearsed, and what could not be |
| 7 | How to rehearse it yourself, with your own data |

## 1. Speed

This part is measured by itself on one machine and written here once that is done; until then it says nothing.

## 2. From the release before to this one

- **Every migration only adds**, to a table there is or a new one. No table and no column of an older release is renamed or removed, and nothing is seeded again.
- **What stood there reads the same afterwards** in every column it had, but for what an upgrade works out again anyway: where a duty of the law stands.
- **Older tables that got something**: `tasks`, `approvals`, `ai_spend` and `ai_budgets`. What was in them says nothing in the new columns.
- **What an upgrade writes by itself**: the eighteen permissions of the center, given to nobody, and entries in the audit trail.
- **The center arrives empty and off**, for the installation and for every office. No employee is made, no command of the clock begins work, no model is asked and nothing is paid.
  The menu names the center to nobody but the owner, until somebody is given `workforce.view`. Whoever has that while it is off reads that it is off.
- It can be run again at any time. A run that was cut off goes on from the first migration that is missing.

With Docker nothing is started that was not there: the lane `workforce` is one more supervisor in the container `worker`, with 3 processes of up to 512 MB. On a host restart `premier-horizon`.

## 3. The ways back

First, for all three, with the code of this release: stop `nginx`, `worker` and `scheduler`.

| | A. The older release on this schema | B. The schema as well | C. The backup |
|---|---|---|---|
| When | Something does not work, and the records are to stay | The center is given up | The database itself is in doubt |
| Do | `premier:before-older-release --write` (`--to=v4` for V4), then the old images | `migrate:rollback --batch=<n> --force`, then the old images | `premier:after-restore --write`, `scripts/restore.sh` over the live database, then the old images |
| Lost | Nothing | Every record of the center, with its requests, notices, budgets, tasks and permissions | Everything since the backup |
| Not touched | Everything | Every record of the older release | |
| Coming forward again | `premier:upgrade`: nothing to migrate, and everything is there with its office, its companies and its state | `premier:upgrade`: the center is empty and off | `premier:upgrade` |

**Turning it off is less than going back.** Where only the center is in question, turn it off on its page of settings (`/workforce/settings`). Every record stays, nothing works by itself, and
nothing has to be migrated.

### What A sets aside

An older release shows whatever stands in the lists the releases share. So what it has no word for is taken out of them first, whole and with its number, into `set_aside_for_an_older_release`:

| What | How it comes back |
|---|---|
| Work on the task board, requests for approval with everything said about them, decisions of the guardrail about them | With the same number. What names it finds it again |
| Notices, their sending, and the rules for them | The same. None is sent a second time |
| Conversations with the assistant in an office, their files, reports and results as files. The files lie where they are | The same |
| The permissions of the center, and who has them | Given again only to an account that still is what it was: one that was closed, got another role or lost a company meanwhile gets nothing back, and `premier:upgrade` says how many |
| Jobs of the center in any queue | Queued again |

- A duty, an action or a plan that an AI employee has goes to the person who answers for it. It stays there afterwards.
- The records of the center itself lie in tables no older release reads. They are not moved.
- The money that was spent stays in `ai_spend`, because it counts against the limits of the installation, and the older release goes on counting.
- **The audit trail stays whole**, and so do the errors of the platform. Both are never rewritten, so whoever may open the trail reads there what was done in the center.
- What an older release records meanwhile stays. The older release brings itself up when it starts, and brings none of this back.
- `premier:before-older-release` without `--write` says how much there is and changes nothing. With the workers running it refuses.

### What B removes

[../UPGRADE.md](../UPGRADE.md) §6 has it migration by migration. A piece of older work an employee had goes to the person who answers for it. Whoever wants the records later restores the backup.

## 4. A backup, and what a restore leaves

`scripts/backup.sh` takes the whole database and every stored file. A result, a paper brought to an office and a file of a conversation lie with the other stored files, so nothing of the center needs a step of
its own. The drill (`scripts/restore.sh` without a target) compares the count of every table and every file. Each record of the center names its office, and an office its companies, so the scope comes back with it.

After a restore over the live database `premier:after-restore --write` does this for the center, beside what [../RUNBOOK.md](../RUNBOOK.md) §4 names:

| What | What is done |
|---|---|
| A run that was under way | Its lease ends, and the next worker goes on behind its last finished step |
| A test of an employee that was under way | It ends as one that was not run. Ask for it again |
| A right lent to an employee for a time | It ends. The backup does not know whether it was taken back since |
| Jobs in the lane `workforce`, held places, kept answers | Thrown away. What is due is queued again within a minute |
| A schedule whose time went by | Nothing by this command. The next look makes it up where it still makes sense, and writes it down as missed where not |
| A meeting nobody ended, a review that waits, a notice | Nothing. They end or are told by themselves |
| A place of practice | Nothing. It leaves no record behind, whenever it is cut off |

**What only a person knows:** a stop, a pause, an employee who was let go or a right that was taken away after the backup was taken is not in it. The command says how many stops there are.
Look at `/workforce/emergency` before you start the workers, and stop there what was stopped.

## 5. Time and locks

On 26 December 2026, on a database of V5 with 1,000,136 tasks, 288,600 requests for approval, 2,000,000 lines of spending and 1.6 million lines of the ledger (4.6 GB), on one development machine:

| What | Time |
|---|---|
| The 40 migrations | 19.2 seconds |
| Of these the longest: `2027_07_03_092000`, on the lines of spending | 12 seconds |
| `2027_07_01_093000`, on the tasks | 2 seconds |
| `2027_07_03_090000`, on the requests | 1 second |
| Each of the other 37 | under 0.7 seconds |
| Working out again where 2,572 duties of the law stand, at the end of an upgrade | 49 seconds |
| `premier:before-older-release --write` | 1.5 seconds, with nothing of the center in use |
| `migrate:rollback` over all 40 | 4.8 seconds |

Each migration is one transaction, and holds its table until it ends: nobody reads or writes `ai_spend`, `tasks` or `approvals` for as long as the line above says. No other older table is locked for reading.
The platform is stopped meanwhile in any case, by the order of [../UPGRADE.md](../UPGRADE.md) §2.

## 6. What was rehearsed, and what could not be

On 26 December 2026, on PostgreSQL 16, with invented records, by [`tools/upgrade/rehearse.sh`](../../tools/upgrade/rehearse.sh). The older release was set up from its own commit and wrote the first
records. "The same" means each record compared by a checksum over every column it had, and the number of records of every table.

| Rehearsal | From V5 (`d52fdb57`) | From V4 (`fb44e9e6`) |
|---|---|---|
| The starting point | 68,696 records in 474 of 476 tables, and the answers of 224 addresses | 68,392 records in 336 of 340 tables, 201 addresses |
| `premier:upgrade --dry-run` | Nothing changed | Nothing changed |
| `premier:upgrade`, twice | 40 migrations in 4.2 seconds, every record the same. The second run found nothing to do | 114 migrations in 10 seconds, the same |
| This release's own records, one for every table, for each new column of an older table and for each new word | 536 of 538 tables | 533 of 538 tables |
| A, then the older release, its own `premier:upgrade` and every address | 224 of 224 answer as before, and none says a word of the center but the trail and the errors | 201 of 201, the same |
| Forward out of A | Every record the same | The same |
| B with all those records in place, then the older release | Every record of the older release the same, the schema the older one but for the wording of one rule. 224 of 224 answer as before | The same, two wordings, 201 of 201 |
| Forward out of B | Every record the same | The same |

The tables without a record need what cannot be invented: a registration bound to one approved act by its content, a proposal that quotes a stored text word for word, and, for V4, three that hang on another empty one.

| With the center in use | What came of it |
|---|---|
| Four offices (three of companies, one of a group), 66 employees, 66 orders, plans, meetings, results, holds, loans and 25 schedules: 96,648 records in 541 tables | The starting point |
| A | 66 tasks, 67 requests, 198 notices and 750 records that belong to them or to the permissions set aside. V5 answers all of its 224 addresses, and shows nothing of the center |
| Forward out of A | Everything is there as it was, and nothing waits |
| B, and forward again | No error, nothing left that names the center, all addresses of V5 answer, and the center comes back empty and off |
| A backup and the drill | Restore verified: 542 tables and 56 stored files. 97,081 records, each the same; 4,291 of them in 62 tables of the center |

Tests hold the core of it in every build: `EachStepThereAndBackTest`, `ThereAndBackTest`, `WhatTheOlderReleaseIsNotShownTest`, `BackToTheReleaseBeforeTest`, `OffAndOnAgainTest`, `AfterRestoreTest` and `WhatIsNeverRemovedTest`.

**Could not be tried here:** your own data and your server, people working meanwhile, and the containers, which the pipeline runs with [`tools/upgrade/containers.sh`](../../tools/upgrade/containers.sh).

## 7. How to rehearse it yourself, with your own data

On a machine beside the one people work with, or on that one outside working hours. It makes a copy, works on the copy alone, sends nothing and asks no Odoo.

```bash
PREMIER_KEEP_RESTORE_CHECK=1 scripts/restore.sh <your backup>      # leaves <database>_restore_check
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh       # from V4: the same with fb44e9e6 behind it
```

It needs the `APP_KEY` of that database in `backend/.env`, room for one more copy, and a database account that may create one. It ends with "Rehearsed from … and back", or with the first step that was
not as it should be. Afterwards drop the copy: it is every figure of every company.
