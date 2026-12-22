# Resume here

State of 22 December 2026, 23:30 UTC. The owner stopped the work to go on with it from another account. Read this file, then `handoff/RULES_FOR_ENGINEERS.md`, then begin.
The scope is `docs/specifications/MASTER_V4.md`; every requirement with its state and evidence is in `REQUIREMENT_COMPLETION_MATRIX.md`.

## Where it stands

- Branch `claude/intelligent-wright-6fygyy`, pushed, holds everything: also what was unfinished when the work stopped. No other branch, worktree or file is needed. `main` (`d61d8c7`) is far behind and untouched.
- Of 878 requirements 774 are built (303 verified, 261 tested, 210 written and never tested), 10 wait for an outside service, **94 are open** (18 not begun, 76 in part). `python3 tools/v4/rows.py 6 7 9 --open` lists the open rows of the sections you name.
- What was checked at the end, in seconds and not by tests: every migration in order on an empty database, every PHP and Vue file compiles, pint, `dart analyze`, the web build, and 127 pages opened in Arabic against the demonstration world: one failed, the page of a duty, and was corrected. **No test suite has been run on this tree**, neither server, web nor phone, and the isolation gate has not either.

## What the owner has said, and still holds

1. "Speed the delivery up, skip the tests, postpone them until V4 is finished" (22 December). No test run until everything is built; then one full round. A row whose test has not passed is `implemented`, never `tested`.
2. Finish V4, do not begin V5, do not stop between milestones to ask what is next, ask only for a decision that truly blocks (irreversible, credentials, cost, business policy). One final report, in Arabic.
3. Merging into `main` is authorized for a verified checkpoint, so it waits for the full test round. No force-push. **No deployment** without the owner's word.
4. Odoo is read-only, always. The repository stays public: no real names, hosts, prices, quantities or credentials in it.
5. "Never fabricate legal obligations, regulations, deadlines, or financial figures." "Never represent unavailable information as zero or incomplete evidence as confirmed compliance."
6. Companies and Odoo connections stay strictly apart; figures are added up across connections only in the approved consolidation (§36), and no accounting policy is invented for it.
7. No bypass of password confirmation, MFA, approvals, the host allowlist or the SSRF protection. No raw sensitive evidence in traces, answers, logs, exports or anything an AI model reads.
8. Tests are never weakened, skipped or deleted to get on, and never reported as passed when they were not run.
9. Several engineers at once, each in a worktree of its own, who write code and not reports; the lead merges, keeps the contracts and the documents.
10. Never divide a quantity to make it fit, never call a connection healthy before an authenticated read has worked.

## What is open, piece by piece

Each piece has a brief in `handoff/briefs/`, and what its last engineer left behind in `handoff/left/`. A piece is worth one engineer.

| Piece | Rows | Where it stands | Read |
|---|---|---|---|
| Advisers and rooms of papers, web pages | R28.28 | server finished, no page yet | `briefs/j2.md`, `left/j1-screens.md` |
| The same on the phone, and the notice of an adviser's request | R28.28, R28.15 | not begun | `briefs/j3.md`, `left/j1-screens.md` |
| Tests of every door an adviser uses; demonstration records | R28.1 to R28.27, R22.19 | the code is in, which is why these 27 rows are `partial`; `AdviserDoorsBoundaryTest` and `tools/screens/demo/sections/j1.php` are written and never tried | `left/j1.md` |
| The assistant's legal workspace | R27.4, .5, .11, .13, .16, .19 to .23, .26, R30.3, R30.16, R35.13 | on the web `/legal/workspace`, its reviews and its history stand and open; the page of one review was never opened with a real review; nothing on the phone | `left/m1.md`, `briefs/v1.md` |
| Evaluation cases and four guards | R27.24, R30.15, R33.25, R31.23, R7.16 to R7.18, R6.6, R2.7 | not begun | `briefs/t1.md` |
| Figures for rules out of the books, research that writes drafts | R9.8, R9.11, R9.12, R6.19 | not begun | `briefs/u1.md` |
| Handing a duty's task on, why a task has no deadline, what rests on a paper | no row of its own | not begun | `briefs/v1.md` points 2 to 5 |
| Discovery of duties | R9.20, .22, .24, .27, R7.12, R6.15, R6.17 | events and renewals are in; the night's pass takes its turn once (`EvaluateLegalObligations::$takesItsTurn`, `Obligations/NotWorkedOut`), written and without its test | `left/n1.md` |
| Approvals | R33.5, R2.17, R31.8, R31.18, R33.16 | the web's list is new (`RequestsInAList`, `RequestList.vue`), the phone still has the old one; two decisions of before V4 are not on the one gate yet | `left/o1.md`, `briefs/k2.md` |
| Books in two Odoo accounts inside one entity | R2.8, R31.15 | one reason in one place (`EntityBooks::whyKeptApart()`), derived figures and the simulator ask it; the other readers named in the brief do not yet | `briefs/wave5.md` part x1, `left/p1.md` |
| Forms and taxonomies | R33.22 | a second person adopts them, an invented one is marked; points 2 and 5 of the brief are open | `briefs/wave5.md` part a1 |
| Rules by their title, inputs by their name | none | half of the places changed (`Rules/RuleName`), the rest listed in the brief | `briefs/wave5.md` part i1 |
| Who can be given work; long pages | none | one answer on the server; points 2 to 6 are open | `briefs/wave5.md` part e1 |
| Proof of access and architecture | R2.19, R2.23, R31.1, R33.4, .6, .17, .24, .26, .29 | places and the boundary tests are settled; the matrix of attacks, the inventory of reuse and the walk of each permission are open | `left/q2.md` |
| Proof of figures | R33.2, R33.12 | the invented world and its tests are written, never run | `left/q1.md` |
| Every page opened by a machine; each part by its real address | R33.27, R33.8, R35.19 | not begun as a tool of the repository; `tools/v4/lead/tour.mjs` does most of it | `briefs/q3.md` |
| Operations and measurements | R33.30, R33.32, R34.14 | scripts in `tools/bench/`; `every-address.php` and `legal-records.php` were still being written when the work stopped | `left/r1.md` |
| One center | R35.21 | the document and its tests are in; the phone's missing pages above keep the row open | `left/s1.md` |
| Documents | R34.4 to .6, .8, .10, .13, R33.28 | `DATA_MODEL_AND_MIGRATION.md` is rewritten, its last check against the code was not finished; the others are open | `briefs/w1.md` |

Documents the owner names that do not exist yet: `COUNTRY_RULE_COVERAGE.md`, `AI_CLCO_AND_APPROVALS.md`, `SECURITY_TEST_MATRIX.md`, `DEPLOYMENT_AND_ROLLBACK.md`, `FINAL_OWNER_REPORT_AR.md`.
To be brought up to date: `TAX_CALCULATION_AND_RECONCILIATION.md`, `FILING_VALIDATION_MATRIX.md`, `ISOLATION_AND_PERMISSIONS.md`, `RULE_ENGINE_AND_SOURCE_VERSIONING.md`, `ARCHITECTURE_AND_REUSE.md`, both `IMPLEMENTATION_TRACKER.md`, `PARALLEL_EXECUTION.md`.

## Seen on the pages and not corrected yet

- `/legal/jurisdictions/<id>`: the texts behind a subject repeat one title twenty times (say each once, then how many more); a rule whose "what it says" is empty ("Rent a desk in the zone"); "2 In force" inside a line takes a small letter in English; with sixty rules the page is 7,300 px long and 18,300 on a phone.
- `/legal/sources?tab=changes`: 10,900 px and 29,000 on a phone: show the newest and open the older ones.
- `/legal/rules/packs/<id>`: the red "Withdraw it" is the strongest thing on the page; it should be a quiet button in the danger colour. `/legal/rules/packs/<id>/write` without a version says that something went wrong: lead back to the pack.
- The links back "the company" and "the subject" begin with a small letter in English. The name of the open page is cut in the strip of the center's menu at phone width.
- `/legal/entities/<id>/from-file/...` on a phone: a card of its own for each column with one word in it: plain rows.
- `/admin/data-quality` names checks and datasets by their code.
- Arabic: one spelling of the tanwin throughout ("اً"; about 700 words are written "ًا"). By a script, when nobody has files open.
- Only the pages named here were looked at in English and at phone width; the others were last seen in Arabic.

## The owner's decisions

The five open ones were taken on 22 December: `OWNER_DECISIONS.md`, rows §36 to §40 (57 rows, so 935 in all), briefs `handoff/briefs/d1.md` to `d4.md`. They are to be built and not to be asked again.

## How to work here

A new session starts on an empty machine, often on `main` and with a branch name of its own. First bring this work in, then set the machine up (two or three minutes, most of it the download of Flutter; it is safe to run again):

```bash
git fetch origin claude/intelligent-wright-6fygyy && git switch -C THE_BRANCH_OF_THE_SESSION FETCH_HEAD
bash tools/v4/lead/setup.sh
```

`THE_BRANCH_OF_THE_SESSION` is the name the new session was told to push to, never `main`. The scripts of the lead lie in `/tmp/premier-v4/tools` afterwards. They expect `S=/tmp/premier-v4` and this checkout at `/home/user/premier-dash`,
and take the branch it stands on. Then `mkwt.sh int` makes `$S/wt/int`, the tree where work is joined, and `$S/attribution.txt` takes the lines a commit of that session ends with.

- `mkwt.sh NAME`: a worktree and an empty database for one engineer. Two engineers never share a database.
- `takein.sh NAME...`, `hunks.py FILE`, `joined.sh NAME`: join finished branches, see a conflict, finish one by hand.
- `quick.sh`: every check that takes seconds. `regen.sh`: OpenAPI, the list of words, metrics, the corpus; only the lead runs it. `ship.sh "message"`: look for secrets, commit, push. Put the owner's real names, one pattern a line, in `$S/private-words.txt` first.
- `demobase.sh BACKEND`, `demo.sh DB BACKEND TOKENS`, `php artisan serve`, `tour.mjs`: the demonstration world, and every page opened with what a machine can fault.
- `python3 tools/v4/record.py --check FILE` and without `--check`: record finished rows in the matrix.
- Local Postgres needs `max_locks_per_transaction = 1024` for the suites, and `jit = off` makes them faster: `setup.sh` sets both.
- Migrations are numbered by date and run in that order: one that names another's table must come after it (`fresh.sh` finds a mistake in five seconds).

## The end of V4

1. Build the pieces above. 2. Run everything once, without `TEST_SCHEMA_KEPT` in `backend/.env`: the server in eight parts (`php tests/shard.php 1/8 | xargs vendor/bin/phpunit`, or the workflow `ci.yml` by `workflow_dispatch`), `npm test`, `flutter test`, `scripts/isolation-gate.sh`.
First the lists of tests that were written and never run: the end of each file in `handoff/reports/` and `handoff/left/`. 3. Correct what fails. 4. One round of pictures of every page: Arabic and English, light and dark, desktop and phone. 5. Promote the rows, finish the documents.
6. Merge into `main` without force. 7. The final report in Arabic. Deployment is the owner's to order; it needs `php artisan migrate`, the extensions `btree_gist` and `pg_trgm`, `AUDIT_SEAL_KEY` kept with `APP_KEY`, a worker for the queue `legal`, and `premier:evaluate-obligations` once.
