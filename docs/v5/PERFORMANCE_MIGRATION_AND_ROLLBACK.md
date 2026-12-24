# The strategic center: speed, the way to it, and the way back

| Part | Answers |
|---|---|
| 1 | How quick the pages are beside a running research, against the figures before |
| 2 | What the way from the release before does to a database in use |
| 3 | The three ways back, and what each one loses |
| 4 | What was rehearsed, and what could not be |
| 5 | How to rehearse it yourself, with your own data |

What to do on the day, step by step, is in [UPGRADE.md](UPGRADE.md) and [../UPGRADE.md](../UPGRADE.md).

## 1. Speed

Not written yet: it follows once the last parts of the center are measured together.

## 2. From the release before to this one

The release before is `fb44e9e6`, the one with the legal center.

- **Every migration only adds**, to a table there is or a new one. No table and no column of the older release is renamed or removed, and nothing is seeded again.
- **What stood there stays as it was.** After the upgrade every record of the older release reads the same in every column it had, but for what is worked out again anyway: where a
  duty stands, the newest determination between two places, an exception whose rule has ended.
- **What an upgrade writes by itself**: the new permissions, given to nobody (those on books kept by hand go to whoever did that work), one task for each adviser from outside
  whose records have to be assigned, and three entries in the audit trail.
- **The center arrives empty and off.** No company is entered in it, nothing about a company is guessed out of its books, and no request leaves for the web.
- **Two companies with the same name, the same brand and the same numbers stay two.** Each record of the center belongs to one company, and the public pages name none.
- It can be run again at any time. A run that was cut off goes on from the first migration that is missing.

## 3. The ways back

First, for all three, with the code of this release: stop `nginx`, `worker` and `scheduler`.

| | A. The older release on this schema | B. The schema as well | C. The backup |
|---|---|---|---|
| When | Something does not work, and the records are to stay | The center is given up | The database itself is in doubt |
| Do | `premier:before-older-release --write`, then the old images | `migrate:rollback --batch=<n> --force`, then the old images | `premier:after-restore --write`, `scripts/restore.sh` over the live database, then the old images |
| Lost | Nothing | Every record of the center and of the research, tasks and budgets that belong to them, and what the other migrations from `2027_05_02_090000` on brought: [../UPGRADE.md](../UPGRADE.md) §6 has it one by one | Everything since the backup |
| Not touched | Everything | Every record of the older release | |
| Coming forward again | `premier:upgrade`: nothing to migrate, and the tasks that were set aside are back with their numbers | `premier:upgrade`: the center is empty and off | `premier:upgrade` |

**Why A has a step of its own.** The older release opens the record behind every piece of work it lists. Work about a plan or a decision of the center has none there, so it is set aside first, whole,
in `tasks_set_aside`. Questions for approval, notices, finished reports, messages of the assistant and dashboards with a part the older release does not know stay where they are: it shows or passes over them.

**Turning it off is less than going back.** Where only the center is in question, turn it off under Settings and permissions. Every record stays, nothing works by itself, and nothing has to be
migrated.

What B leaves behind: the fourteen permissions of the center and the seven on sensitive lines of the ledger, which the older release does not ask for. The schema is the older one otherwise.

After any of the three the older release looks at none of the lanes `strategy` and `research`. What waits in them is done when this release returns, or thrown away by `premier:after-restore --write`.

## 4. What was rehearsed

On 24 December 2026, on PostgreSQL 16.16, on one development machine, with invented records, by [`tools/upgrade/rehearse.sh`](../../tools/upgrade/rehearse.sh). The older release was set up from its own
commit and is the one that wrote the first records. "The same" means: each record compared by a checksum over every column it had, and the number of records of every table.

| Rehearsal | What came of it |
|---|---|
| `fb44e9e6` with every table but one filled: 79,732 records in 341 tables, and the answers of its 201 plain addresses | The starting point |
| `premier:upgrade --dry-run` | Nothing changed |
| `premier:upgrade`, twice | 61 migrations. Every record of the older release the same, apart from the four kinds section 2 names. The second run found nothing to do |
| This release's own tables filled: 472 of 473 tables hold records, and the older tables a record for each word this release writes there: 77 questions for approval, 11 kinds of work, 41 notices, 71 reports, 22 specialists, 20 parts of a dashboard | The starting point of the ways back |
| A: `premier:before-older-release --write`, then the older release on this schema | 11 pieces of work set aside. All 201 plain addresses of the older release answer as they did on its own schema. Its commands of the night end without an error |
| Forward out of A | The 11 are back, with their numbers. Every record the same |
| B: `migrate:rollback --batch=<n>` with all those records in place | Answered 0. Every record of the older release the same, the schema the older one but for the wording of one index that means the same, and all 201 addresses answer as before |
| Forward out of B | Answered 0. Every record the same |
| The whole way again from `fb44e9e6` with trading of six years and its legal center in use: 8,254,491 records | The same in every step, there and back and forward again |
| A backup with 112 of the 113 tables of the center filled, and the drill | Restore verified: 476 tables and 49 stored files |
| C: a backup of the older release over a database of this one, then `premier:upgrade` and `premier:after-restore --write` | None of the center's tables was left after the restore, every table had the count of the manifest, and the upgrade brought it back to this release |
| `premier:reencrypt` with a new key, and the old one taken away | Every sealed column opens under the new key, that of the search services among them |
| The nights of three years over a center in use | Only the words of old pages and the list of visits left. Every fact, piece of evidence and conclusion stayed |

Two tests hold the core of it in every build, over every migration and every table there is: `tests/Feature/Platform/ThereAndBackTest.php` and `tests/Feature/Platform/WhatIsNeverRemovedTest.php`.
The way in containers, with each of the three ways back, is run by the pipeline: [`tools/upgrade/containers.sh`](../../tools/upgrade/containers.sh).

**Could not be tried:** your own data and your server, people working meanwhile, and the browser of the research in its containers. Section 5 is for the first.

## 5. With your own data

On a machine beside the one people work with, or on that one outside working hours. It makes a copy, works on the copy alone, sends nothing and asks no Odoo.

```bash
PREMIER_KEEP_RESTORE_CHECK=1 scripts/restore.sh <your backup>      # leaves <database>_restore_check
FROM=<database>_restore_check bash tools/upgrade/rehearse.sh fb44e9e6
```

It needs the `APP_KEY` of that database in `backend/.env`, room for one more copy, and a database account that may create one. It ends with "Rehearsed from … and back", or with the first step that was
not as it should be. Afterwards drop the copy: it is every figure of every company.
