# The strategic center on a server: bringing it in, running it, and looking after it

For whoever runs the server. It begins at a running installation of the release with the legal center (`fb44e9e6`, called V4 here) and adds what this release (V5)
brings. The general steps, with every command for Docker and for a host, are in [../UPGRADE.md](../UPGRADE.md); the ways back and what was rehearsed are in
[PERFORMANCE_MIGRATION_AND_ROLLBACK.md](PERFORMANCE_MIGRATION_AND_ROLLBACK.md). With Docker, `compose` below stands for
`docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod`, and `php artisan …` is run as `compose exec php php artisan …`.

## 1. Bringing it in

1. A backup, and the drill that proves it: `scripts/backup.sh`, then `scripts/restore.sh <file>`. Its last line has to say "Restore verified".
2. `premier:upgrade --dry-run` says what would be done and changes nothing.
3. `premier:upgrade` does it. V4 asks for nothing more than before: no setting has to be added, and no service has to be started.
4. Look at the workers: `php artisan horizon:supervisors` names `supervisor-strategy` and `supervisor-research` beside the ones you know.

**Nothing happens by itself afterwards.** The center is off, no permission of it is given to anybody but the owner, no page of the web is read, and nothing is paid.
What the older release shows stays where it was.

## 2. Turning it on

| Step | Where | Who |
|---|---|---|
| The center for the installation, then each company by itself | Strategic Intelligence Center, Settings and permissions (`/strategy/settings`) | `strategy.administer`; the owner holds it |
| The other permissions of the center (`strategy.…`) | Administration, Users | An administrator. None is in a role that ships |
| Ways to the web, sites, public lists, the browser | Sources and research (`/strategy/sources`) | `strategy.manage_research` |
| Money for paid sources, by company | Research budget and use (`/strategy/budget`) | Asked for by one who manages research, approved by another, or by an owner |

Paid research is off by itself, also with the center on: it needs a provider with a key, a price and an approved budget.

Turning a company or the center off stops what works by itself and closes the pages. Every record stays and is there again when it is turned on.

## 3. The switches, from the widest to the narrowest

| What stops | How | What goes on |
|---|---|---|
| Every request to a public page and to a search of the web, whoever asks | `RESEARCH_ENABLED=false`, then start `php`, `worker` and `scheduler` again | Everything over the company's own records |
| All reading of public pages | Sources and research, "Stop all reading". At once, without a restart | The same |
| Research of one company, or of all | Research budget and use, the pause | The same, and other companies |
| One site | Sources and research, the site: pause or exclude | All other sites |
| Hosts nobody may ever open, set on the server | `RESEARCH_NEVER_HOSTS` | All others |
| The browser | `compose --profile browser stop renderer gate`, or `RESEARCH_RENDERER_URL` taken out | Pages that need none |
| Paid searches and models | End the budget, or turn the way to the web off | What is free |
| The strategy adviser of one company | Strategic Intelligence Center, Strategy adviser: pause it, or stop it. Both hold at once, also for what waits in its lane. Without an approved mandate it does nothing by itself, and one that was stopped needs a new one | The other unattended work |
| The unattended work of one company, or of all | Settings and permissions: turn it off | Its records stay as they are |

## 4. The lanes

| Lane | What runs in it | Workers | Longest piece of work | Memory |
|---|---|---|---|---|
| `strategy` | Guardians, briefs, scores, plans, the strategy adviser, sittings of the board, and what follows from a change | 2 | 960 seconds | 512 MB each |
| `research` | Public pages, one site at a time and slowly | 2 | 960 seconds | 512 MB each |

They are separate, so that a slow site keeps no brief waiting, and neither takes a worker from the readings of Odoo, exports or notices. Both are part of
the ordinary `worker` container, whose memory has to have room for them: 4 workers more than V4. Fewer are set in `backend/config/horizon.php`.

- Every ten minutes the clock runs `premier:strategy-turns`. It asks each part of the center for each company what is due on that company's own clock, and queues it.
- A piece of work stops by itself after ten minutes and goes on with the next turn from where it was. One that was killed is taken up again half an hour later.
- Every turn is a row of `work_turns`: what, for which company, when, and what came of it.
- At 02:55 `premier:research-upkeep` lets go of what may not be kept for ever (section 7).

## 5. The browser for pages a script writes

It is optional, and in the profile `browser` of the compose file. Without it such a page is told as one that needs a browser, and all others are read.

```bash
compose --profile browser up -d          # renderer and gate, two containers that publish no port
# In .env.prod: RESEARCH_RENDERER_URL=http://renderer:3100
compose up -d                            # the workers hear of it
```

Then press "Look again" on the page about sources, or read one page by hand: `php artisan premier:research-look https://… --browser`.
It takes up to 1 GB of memory and one processor. The kernel of the host has to allow user namespaces without privileges, which the cell round each page is built of; where it does
not, the page about sources says that the browser runs without one. Its only way out is the container `gate`, which opens nothing but public addresses on port 443, never this
application and never `RESEARCH_NEVER_HOSTS`. How it is kept apart: [RESEARCH_BROWSER_AND_SOURCE_POLICY.md](RESEARCH_BROWSER_AND_SOURCE_POLICY.md) §4.

After an upgrade build it again with the other images: `compose --profile browser build renderer`. It carries the version of the release.

## 6. The settings

None has to be set. They stand in `backend/.env.example` and `infrastructure/.env.prod.example`, and a name written there with nothing behind it does not stand for the number below. After a
change: `compose up -d`, or on a host `php artisan config:cache` and a restart of `php8.3-fpm` and `premier-horizon`.

| Setting | As delivered | What it does |
|---|---|---|
| `RESEARCH_ENABLED` | `true` | `false` keeps every request in |
| `RESEARCH_CONTACT` | empty | An address where a site finds out who reads it and can object. It goes out with each request, so give one you want to be found under |
| `RESEARCH_MEASURED_FROM` | empty | From where pages are read, in a few words. It stands beside every time that was measured |
| `RESEARCH_NEVER_HOSTS` | empty | Hosts that are never opened, with everything under their names. Commas between them |
| `RESEARCH_EGRESS_PROXY` | empty | A proxy for research alone, `http://host:port`. `HTTPS_PROXY` is not used. The rest goes out by `OUTGOING_PROXY` |
| `RESEARCH_EGRESS_AUTHORITY` | empty | Where that proxy opens what passes: the file with the authority it signs with, as the container sees it, for example under `/run/premier/` |
| `RESEARCH_EGRESS_BY_NAME` | `false` | `true` asks that proxy for the name and not for the judged address. Only for one that refuses addresses inside by itself |
| `RESEARCH_RENDERER_URL` | empty | The browser, section 5 |
| `RESEARCH_RENDER_SECONDS` | 20 | How long a page may take in it |
| `RESEARCH_TIMEOUT_SECONDS` | 20 | How long a page may take without it |
| `RESEARCH_MAX_BYTES` | 4,194,304 | The largest page |
| `RESEARCH_MAX_DOCUMENT_BYTES` | 8,388,608 | The largest paper, where one is looked for |
| `RESEARCH_SECONDS_BETWEEN` | 3 | Between two requests to one site. Its robots file or a person can ask for longer |
| `RESEARCH_PAGES_A_DAY` | 300 | From one site in a day |
| `RESEARCH_KEEP_DAYS` | 180 | How long the words of a page are kept after it was last seen so |

Every other ceiling of the center, with the line of the program that holds it and what happens when it is reached, is in [../LIMITS.md](../LIMITS.md). Budgets are set on
the page and not here: [RESEARCH_BUDGET_AND_AI_EVALUATION.md](RESEARCH_BUDGET_AND_AI_EVALUATION.md).

## 7. What is kept, and what leaves

| What | How long | What stays when it leaves |
|---|---|---|
| The words of a public page and the addresses on it | 180 days after it was last seen so (`RESEARCH_KEEP_DAYS`, or the days set for its site); none where the site forbids it | Title, day, the mark of the text, every fact with its short excerpt. Read again, the page has its words again, and nobody is told of a change that was none |
| The list of visits | 90 days | The pages and what stood on them |
| Looks at the single pages of an own site | 400 days | What was found, and the scores |
| Files of reports, a brief as a file among them | 48 hours (`EXPORT_RETENTION_HOURS`), unless held | The entry in the history. The brief itself stays, and a file of it can be made again |
| Notices somebody has read | 90 days, unread ones four times as long | What they were about |
| **Facts read from public pages, evidence, versions of the profile, of plans, papers and decisions, approvals, briefs, scores, findings and what came of them, mandates and the work of the strategy adviser** | For good | Nothing removes them: no command of the night, and no switch. A correction is a new record beside the old one |
| Answers of the assistant and of the board | For good, unless the owner sets a time for conversations under the settings of the assistant. Whoever asked can delete their own at any time | A sitting of the board and its record stay with the decision |
| Files somebody brings into the center, as evidence or as figures of a channel | For good. They lie with the other stored files, and the database lets go of none that evidence was read from | Nothing leaves |

They grow. What to watch in a backup: `research_page_versions`, `research_observations`, `strategy_evidence` and `audit_logs`.

```sql
select relname, pg_size_pretty(pg_total_relation_size(relid)) from pg_catalog.pg_statio_user_tables order by pg_total_relation_size(relid) desc limit 15;
```

## 8. Backup, restore and the key

`scripts/backup.sh` takes the whole database, so every table of the center is in it, and the stored files beside it. The drill compares the count of every table there is.
After a restore over the live database run `premier:after-restore --write`, as [../RUNBOOK.md](../RUNBOOK.md) §4 says: it throws away what waits in the lanes `strategy` and `research` as well.
What was under way in the center when the backup was taken needs nothing: each turn, run and sitting is taken up again by itself within half an hour.
What was spent since the backup is not in it, so look at the bill of each provider before you let paid research go on.

The center keeps one kind of secret of its own, the key of a search service. It is encrypted with `APP_KEY`, and `premier:reencrypt` brings it under a new one with everything else (RUNBOOK §8).
Everything else in the center is not encrypted by the platform and rests on the encryption of the disk, like the rest of the business.

## 9. When something stands still

Look in this order. The first that is not as it should be is the reason.

| Look at | What it says | What to do |
|---|---|---|
| `php artisan premier:heartbeat --check` | Whether the clock runs. Without it nothing is ever due | Start `scheduler` |
| `php artisan horizon:status` and `horizon:supervisors` | Whether the workers run, and the two lanes with them | Start `worker`; after a change of settings `horizon:terminate` |
| Settings and permissions | Whether the center is on, and the company | Turn it on |
| `php artisan premier:strategy-turns` | "0 turns queued" means nothing is due now: turns are for a day or a week on the clock of the company | Nothing. Wait for the day |
| The query below | What came of the last turns of each company | `refused` has its reason in `why`. `failed` is tried again after ten minutes, and its error is under Administration, Errors (`/admin/errors`) |
| Research budget and use | Whether research is paused, by whom, or a budget is used up | Let it go on, or approve the next version |
| Sources and research | Whether reading is stopped, whether a site refuses, rests after errors or wants more time, and whether the browser answers | What it names. A site that refuses is not asked in another way |
| `php artisan premier:research-look https://…` | The answer for one page, by all the rules, with the reason | What it says |
| `compose logs --tail 50 gate renderer` | What the gate refused, and whether the browser starts | Section 5 |
| `php artisan queue:failed` | Work that failed for good | `queue:retry <id>`; most of the center's work comes again by itself |

```sql
select legal_entity_id, what, slot, state, why, taken_at, ended_at from work_turns where taken_at > now() - interval '2 days' order by taken_at desc limit 40;
```

| It looks like a fault, and is none | Why |
|---|---|
| "Only known places were searched" | No search service and no model is allowed. The free ways know only the lists and sites that were entered |
| A page "needs a browser" | The browser is not running, section 5 |
| A figure is missing beside a reason | It is not known. The center shows no estimate in its place without saying so |
| A lane has work waiting for minutes | Two workers read slowly on purpose. It is looked at after 15 minutes, which is when Horizon says so |

## 10. Going back

In short: `premier:before-older-release --write` with the workers stopped, then the old images. The three ways, what each loses, and how to come forward again:
[PERFORMANCE_MIGRATION_AND_ROLLBACK.md](PERFORMANCE_MIGRATION_AND_ROLLBACK.md) §3.
