# The workforce center day by day: for whoever runs it

Turning it on, watching it, stopping it, what it may spend, what it keeps, and every switch. Pages are named by their address, commands as they are really called.
With Docker `php artisan …` is run as `docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod exec php php artisan …`.

## 1. Turning it on

| Step | Where | Who |
|---|---|---|
| 1. The center for the installation, then each office by itself | Settings (`/workforce/settings`) | `workforce.administer`; the owner holds it |
| 2. Who may do what | Administration, Users (`/admin/users`) | Whoever may give permissions there. None of the eighteen is in a role that ships |
| 3. Who approves employees, permissions for a time and budgets | What employees may do (`/workforce/governance`) | `workforce.govern` |
| 4. Employees, from a template or written | Studio (`/workforce/studio`) | `workforce.staff` writes, `workforce.appoint` approves. Whoever wrote in it does not approve it |
| 5. A budget, where models or paid sources are to be used | Budgets (`/workforce/costs/budgets`) | `workforce.manage_budgets` asks, somebody else approves, or an owner in one step |
| 6. Work, by a sentence or as a piece of work | Chief of Staff (`/workforce/ask`), Work (`/workforce/work`) | `workforce.assign` |

An office is of one company, or of several named when it is made. Whoever does not hold the books of every company behind it does not learn that it exists.

| Permission | What it opens |
|---|---|
| `workforce.view` | The center, for the offices of the companies the reader holds |
| `workforce.view_group` | Offices of a group of companies |
| `workforce.use_ai` | Writing with an employee, and work that asks a model |
| `workforce.assign`, `workforce.plan`, `workforce.schedule` | Giving work, planning a project, setting what comes again |
| `workforce.review` | Accepting a result or sending it back |
| `workforce.staff`, `workforce.appoint` | Writing an employee, and approving or letting go |
| `workforce.train`, `workforce.knowledge` | The academy, and what an office remembers |
| `workforce.view_costs`, `workforce.manage_budgets` | Seeing what was paid, and limits |
| `workforce.design_office` | Rooms and desks |
| `workforce.view_audit` | The trail of an office |
| `workforce.stop` | Pausing and stopping |
| `workforce.govern` | Rules, approvals and lifting a stop, in the offices its holder reaches. A skill is used in every office: it is reviewed or turned off by whoever governs all of them, or administers the center |
| `workforce.administer` | Turning the center and its offices on and off. It counts for the whole installation, also for somebody who holds one company only: give it to whoever answers for all of them |

A permission of the center gives none of the figures behind it: an employee reads what the person it works for may read and what its approved terms name, whichever is less.

## 2. Stopping, from the widest to the narrowest

| What stops | How | What goes on |
|---|---|---|
| Everything that works by itself in the whole platform | `docker compose … stop worker scheduler` on the server | Pages, over what was read last |
| The center for the installation | `/workforce/settings`, turn off. Its pages close | Everything else |
| Every employee in every office, with the pages open | `/workforce/emergency`, "Stop every office" | Law, strategy, finance |
| One office | The same page, pause or stop. Or off, on the page of settings | Every other office |
| A department, an employee, a task with its parts | The same page | The rest of the office |
| What costs money in an office | The same page, "Pause spending" | Work that costs nothing |
| Research on the web, one provider, one model | The same page, "Research, providers and models". It is the one switch the older pages show as well | What needs none of them |
| A schedule | Schedules (`/workforce/schedules`) | Every other |
| A right that was lent, a rule | `/workforce/governance`: take it back, or end it | What the approved terms allow |

- It holds at once. The step that runs ends, no further call is made, and the page says when everything has come to rest. A call that was sent is billed.
- A pause is lifted by whoever may set one. A stop only by `workforce.govern` or `workforce.administer`, with a reason.
- Nothing is deleted by any of them. Going on again, every right, budget and rule is asked anew, and work is taken up behind its last finished step.
- Where no page opens: `php artisan premier:workforce-stop --by=NAME` says what would rest, and with `--because="…" --write` it stops every office, or one with `--office=NUMBER`. NAME is somebody who may do it on the page. It is lifted on the page.

## 3. Workers, queues and capacity

One lane, `workforce`, with the supervisor `supervisor-workforce`. It carries the runs of all offices, one run for each process.

| To have | Change | Mind |
|---|---|---|
| More work at once | `WORKFORCE_RUNS_AT_ONCE` (3) | Each is a process of up to 512 MB and one more connection to PostgreSQL. Restart `worker` afterwards |
| More at once for one office | `WORKFORCE_RUNS_OF_AN_OFFICE` (2) | Keep it below the first, or one office keeps the others waiting |

- Who comes next is not the order of the queue: critical work first, then what is due, and between offices the one that was served longest ago.
- While much waits to read the books, to send notices or to write files, employees keep one place and no more. The older work comes first.
- A piece of work stops by itself after 15 minutes. A run nobody heard of for three minutes is taken up by another worker.
- `php artisan horizon:supervisors` shows whether the lane runs. `php artisan premier:workforce-turns` calls by hand for what is due, and says how many runs it called for.

Every ceiling, with the line that holds it and what happens when it is reached: [../LIMITS.md](../LIMITS.md).

## 4. What comes by the clock

| Command | When | What it does |
|---|---|---|
| `premier:workforce-turns` | Every minute | Schedules, what was heard, runs whose worker is gone |
| `premier:workforce-orders` | Every five minutes | Work that waits for nothing any more, what is late, alarms |
| `premier:workforce-projects` | Every five minutes | Plans go on with their next part |
| `premier:workforce-governance` | Every minute | Confirms that what was stopped rests, tells of approvals that wait |
| `premier:workforce-desks` | Every minute | Brings the house in line with who works there |
| `premier:workforce-talk` | Every five minutes | Ends meetings that went quiet |
| `premier:workforce-knowledge` | 17 minutes past each hour | Ends what an office remembers on its last day |
| `premier:workforce-staff` | 3 minutes past each hour | Suspends an employee whose last day is over or for whom nobody answers |
| `premier:workforce-quality` | 25 minutes past each hour | Has a share of finished work looked at, keeps the measures of a month |
| `premier:workforce-skills` | 03:52 | Holds each skill to its contract, forgets old uses |

All can be run by hand at any time, and none does a thing twice. While the center is off none of them does anything.
The times of day are those of Kuwait; a schedule of an office goes by the clock of its company. One that was missed because the server stood still is made up while that still makes
sense, 6 hours for one of every day, and is written down as missed with its cause otherwise.

## 5. Models, sources and money

- **Without a budget every employee works with what costs nothing**: the engines of the platform over its own records. A result says where words of a model would have been added.
- Providers, keys, prices and the order of models are set up where they were: `/admin/ai`. The center has no key and no router of its own. `/workforce/models` shows what each model did for this office.
- Public sources and paid searches are those of the strategic center: `/strategy/sources` and `/strategy/budget`. An employee reads nothing there that a person could not.
- A budget is for an office, a department, an employee, a kind of work or a project, by month, by day and by run. It is asked for by one person and approved by another, with the password of whoever approves. Only an owner may do both in one step.
- The limits of the installation, `/admin/ai`, stand over all of them. Money is held before a call and set right by what was charged.
- What was paid, for whom and for which work: `/workforce/costs`. Where something costs three times what it usually does, whoever may stop the office is told.

## 6. Approvals

Everything that waits stands on `/workforce/approvals`: versions of an employee, permissions for a time, budgets, and work a rule holds. Whoever asked, wrote it or is worked for does not answer it.
An employee approves nothing, whoever it works for. What law, strategy and finance ask is shown there and answered on their own pages.
An answer takes the password. What was changed since it was read has to be read again.

## 7. The settings of the server

None has to be set. After a change: `compose up -d`, or on a host `php artisan config:cache` and a restart of `php8.3-fpm` and `premier-horizon`. A name written in the file with nothing behind it does not
stand for the number below.

| Setting | As delivered | What it does |
|---|---|---|
| `WORKFORCE_RUNS_AT_ONCE` | 3 | Runs under way at once, of all offices |
| `WORKFORCE_RUNS_OF_AN_OFFICE` | 2 | Of these for one office |
| `WORKFORCE_OPEN_ORDERS` | 500 | Work not finished yet in one office. More is refused with the number |
| `WORKFORCE_OPEN_PROJECTS` | 60 | The same for projects |
| `WORKFORCE_PROJECT_PATIENCE_DAYS` | 3 | How long a project waits for a part it can go without, while that waits for a person |
| `WORKFORCE_MESSAGES_OF_AN_EMPLOYEE` | 12 | Messages an employee writes about one piece of work |
| `WORKFORCE_MEETING_QUIET_MINUTES` | 120 | A meeting in which nobody did anything for so long is over |
| `WORKFORCE_SCHEDULES_OF_AN_OFFICE` | 100 | Schedules of one office |
| `WORKFORCE_HEARD_A_DAY` | 6 | How often one kind of change becomes work in 24 hours. What is critical is not counted |
| `WORKFORCE_HEARD_KEEP_DAYS` | 90 | How long what an office heard is kept. 0 keeps it for good |
| `WORKFORCE_SKILL_USES_KEEP_DAYS` | 400 | How long it is kept that a skill was used. 0 keeps it for good |

The switches on pages, and how they stand as delivered:

| Switch | As delivered | Where |
|---|---|---|
| The center | Off | `/workforce/settings` |
| Each office | Off | The same |
| Stops, pauses, rules, rights for a time, budgets | None | `/workforce/emergency`, `/workforce/governance`, `/workforce/costs/budgets` |
| Each skill | On, where it keeps its contract | `/workforce/skills` |
| Rules of quality | The same for every office, until one sets its own | `/workforce/quality/rules` |
| Quiet hours of an office | None. Its clock and its weekend are those of its company and country | `/workforce/schedules` |

## 8. What is kept, and who sees it

| What | How long |
|---|---|
| Orders, runs, results, plans, approvals, messages, what was said in a meeting, versions of an employee, lessons, reviews | For good. A correction stands beside what it corrects |
| What an office remembers | Until its last day, which is said when it is kept, or until somebody ends it. What was agreed to be forgotten is forgotten then |
| That a skill was used, and what an office heard | 400 and 90 days |
| Files made as results | As long as every report: [../v5/UPGRADE.md](../v5/UPGRADE.md) §7 |
| The audit trail | For good, and nobody changes it |

- Each record names one office and is found only while that office is open to the reader. In the office of a group nothing of the office of one company is told, and the other way round.
- What leaves for a model is held to the same rules as before: the class of its data decides which provider may have it, and nothing leaves without a budget.
- What everybody may know (`/workforce/public-knowledge`) names no company and no person.
- An adviser from outside sees nothing of the center.

## 9. When something stands still

Look in this order. The first that is not as it should be is the reason. Where there are several offices, `/workforce/tower?view=all` shows them
beside each other and says which of them has something wrong, is off or rests; it holds the offices of whoever looks and no others.

| Look at | What it says | What to do |
|---|---|---|
| `php artisan premier:heartbeat --check` | Whether the clock runs | Start `scheduler` |
| `php artisan horizon:status` and `horizon:supervisors` | Whether the workers run, and `supervisor-workforce` with them | Start `worker`; after a change of settings `horizon:terminate` |
| `/workforce/settings` | Whether the center and the office are on | Turn it on |
| `/workforce/emergency` | What rests, since when and why | Let it go on |
| `/workforce/health` | When the looks were made last, what fails, which skill is left in peace | What it names |
| The piece of work, `/workforce/work` | The reason in words: no budget, a missing answer, an approval, a right that is gone | What it names |
| `php artisan premier:workforce-turns` | "0 runs called for." means that nothing is due | Nothing |
| `/admin/errors` and `php artisan queue:failed` | What broke | A run is taken up again by itself, up to three times |

| It looks like a fault, and is none | Why |
|---|---|
| An employee writes no words, only figures | No budget, or no model that may have the data. The result says so |
| Work waits with free workers | One office has its two places, or older work of the platform comes first |
| A schedule says "missed" | The server stood still for longer than the time still made sense |
| An employee is suspended | Its last day is over, or whoever answered for it has no account any more |

## 10. Backup, restore, and going back

`scripts/backup.sh` takes the center with everything else. After a restore over the live database run `php artisan premier:after-restore --write`, look at `/workforce/emergency`, stop again what was
stopped since the backup, and start the workers last. What was paid since the backup is not in it: compare with the bill of each provider.

Going back to V5 or V4: `php artisan premier:before-older-release --write` with the workers stopped, then the older images. What each way loses, and how everything comes back:
[PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md](PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md) §3 and §4.
