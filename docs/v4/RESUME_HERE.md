# Resume here

State of 23 December 2026. Read this file, then `handoff/RULES_FOR_ENGINEERS.md`, then begin. The scope is `docs/specifications/MASTER_V4.md` and `OWNER_DECISIONS.md`;
every requirement with its state and evidence is in `REQUIREMENT_COMPLETION_MATRIX.md` (its first page counts them, `python3 tools/v4/rows.py 6 7 9 --open` lists the open ones of the sections you name).

## Where it stands

- Branch `claude/intelligent-wright-6fygyy`, pushed, holds everything that was joined. `main` (`d61d8c7`) is far behind and untouched; its last CI run failed on formatting alone (`routes/api.php` and one Dart file), which this branch has right.
- 935 requirements: the 878 of the specification and 57 from the owner's five decisions (§36 to §40).
- Checked at every joining, in seconds and not by tests (`tools/v4/lead/quick.sh`): every migration in order on an empty database, every PHP and Vue file compiles, both dictionaries agree, pint, `dart analyze`, the web build and the static guards (`all.sh`).
- **One full round has been run, and it was not clean.** It was the workflow `ci.yml` on `c9218c5f` (23 December, run 51328684963): of 12,632 tests of the server 143 failed, of 1,676 of the web 67, of 2,765 of the phone 60; the release bundle, pint and the generated documents were right; the scan for secrets, the check of the deployment and the check of the packages each found something. All of it has been corrected and every test that failed then passes now, run class by class on this tree. Nearly all were tests that asked for what the pages said before; what was a fault of the product is corrected in the product. **The round over the last tree is still to come** and is what counts.
- The isolation gate has passed over the present tree (23 December: 267 server tests and 5 of the browser's suite, none failed; `docs/V4_ISOLATION_MATRIX.md`). It is run once more with the last round. Every finished requirement names its tests, and `python3 tools/v4/record.py --all`, a step of the pipeline, asks of each whether they are still there.
- The owner's report is drafted: `handoff/owner-report-draft.md`, with an open place for every figure of the last round. The figures go into `handoff/owner-report.json`, and `python3 tools/v4/lead/report.py` writes `FINAL_OWNER_REPORT_AR.md` once none is missing (`--missing` lists them). Its sentences are read against the tree of that day before it is written.
- A piece that is being built and was not joined yet lives only on the machine of the session that builds it (`$S/wt/NAME`). The table below says which pieces are in.

## What the owner has said, and still holds

1. "Speed the delivery up, skip the tests, postpone them until V4 is finished" (22 December). No test run until everything is built; then one full round. A row whose test has not passed is `implemented`, never `tested`.
2. Finish V4, do not begin V5, do not stop between milestones to ask what is next, ask only for a decision that truly blocks (irreversible, credentials, cost, business policy). One final report, in Arabic.
3. Merging into `main` is authorized for a verified checkpoint, so it waits for the full test round. No force-push. **No deployment** without the owner's word.
4. Odoo is read-only, always. The repository stays public: no real names, hosts, prices, quantities or credentials in it.
5. "Never fabricate legal obligations, regulations, deadlines, or financial figures." "Never represent unavailable information as zero or incomplete evidence as confirmed compliance."
6. Companies and Odoo connections stay strictly apart; figures are added up across connections only in the approved consolidation (§36), and no accounting policy is invented for it.
7. No bypass of password confirmation, MFA, approvals, the host allowlist or the SSRF protection. No raw sensitive evidence in traces, answers, logs, exports or anything an AI model reads.
8. Tests are never weakened, skipped or deleted to get on, and never reported as passed when they were not run.
9. Several engineers at once, each in a worktree of its own, who write code and not reports; the lead merges, keeps the contracts and the documents. Five to eight at most, as the owner wrote, and three or four once only small pieces are left: on 23 December sixteen worked at once and the owner found the use of tokens very high.
10. Never divide a quantity to make it fit, never call a connection healthy before an authenticated read has worked.

## The pieces

Each piece has a brief in `handoff/briefs/`, and what its engineer left behind in `handoff/left/` and `handoff/reports/`. A piece is worth one engineer. A piece that is not joined and whose engineer is gone is begun again from its brief.

| Piece | Rows | State |
|---|---|---|
| `d1` consolidation across Odoo accounts, server and web | §36 | **joined** |
| `d1p` the same on the phone | §36 | **joined** |
| `d2` account recovery | §37 | **joined** |
| `d3` tax permissions company by company | §38 | **joined** |
| `d4` liabilities kept, closing delegated | §39, §40 | **joined** |
| `j2` advisers and rooms of papers on the web | R28.28 | **joined** |
| `j3` the same on the phone, the notice, tests of the adviser's doors | R28.1 to R28.28, R22.19 | **joined** |
| `u1` figures for rules out of the books, research that writes drafts, books in two accounts | R9.8, R9.11, R9.12, R6.19, R2.8, R31.15 | **joined** |
| `n2` discovery of duties, country coverage | R9.20, .22, .24, .27, R7.12, R6.15, R6.17 | **joined** |
| `t1` evaluation cases and four guards | R27.24, R30.15, R33.25, R31.23, R7.16 to R7.18, R6.6, R2.7 | **joined** |
| `v1` the assistant's legal workspace on the phone, four places on both clients | R27.4, .5, .11, .13, .16, .19 to .23, .26, R30.3, R30.16, R35.13 | **joined** |
| `k2` two older decisions on the one gate, products that read the engines | R2.17, R31.8, R31.18, R33.16 | **joined** |
| `proof` who may open what, what is reused | R2.19, R2.23, R31.1, R33.2, .4, .5, .6, .12, .17, .22, .24, .26, .29, R22.19 | **joined** |
| `ops` operations, limits, deployment | R33.30, R33.32, R34.14 | **joined** |
| `acts` what people do with a company, on the phone | R35.21 | **joined** |
| `add` entering a company, taking records in from a file and redacting, on the phone | R35.21 | **joined** |
| `pages` long pages, order, words and buttons that do nothing, on screens that stand | `briefs/pages.md` | being built |
| `q3` every page opened by a machine, each part by its real address | R33.27, R33.8, R35.19 | being built |
| `w0` nothing of the release before was lost, no page on written-in data | R34.10, R33.28, R34.13 | **joined**; the run of all suites at one commit is the lead's |
| `mend` defects named in reports that nobody owns | none of its own | **joined** |
| `fixrec` accounts, second factor, recovery: what the review named | §37 | **joined** |
| `fixgroup` the consolidation: what the review named | §36 | **joined** |
| `fixadv` advisers and rooms: what the review named | R25 to R28 | **joined** |
| `fixfiles` files that come in, lie here and leave: what the second half of the review named | R22, R24 to R26, R31 | **joined** |
| `fixdoors` who may open what came last: what the review named | R31, R32 | **joined** |
| `fixtax` what is owed on a tax, and who signs a close or a return: what the review named | R12.11, R38.4, R39, R40 | **joined** |
| `fixrules` the figures behind a rule: what the review named | R7, R9, R10 | being built |
| `w1` the documents (its points 4 and 5 are with `w0`) | R34.4 to .6, .8 | **joined** |

### The gaps found by reading

On 23 December eight readers held the owner's text against the code and found 133 things it lacks. They are in `handoff/gaps.json`; `python3 tools/v4/gaps.py` counts them by piece,
`--list PIECE` prints a piece, `handoff/briefs/GAPS.md` says how these pieces work and who has which area. A row such a gap contradicts is `partial` with the gap's number until its piece is joined
(after recording a hand-in: `gaps.py --rows FILE`, then `record.py FILE`, puts back what another piece still owes).

| Piece | Gaps | State |
|---|---|---|
| `p1` quantities from invoices wherever they are shown | 15 | **joined**, all closed |
| `accounts` several Odoo accounts side by side | 13 | **joined**, all closed |
| `versions` Odoo releases and protocols | 7 | **joined**, all closed |
| `own` companies outside Odoo | 4 | **joined**, all closed |
| `taxes` the arithmetic of taxes | 7 | **joined**, all closed |
| `ask` what a rule may ask | 6 | **joined**, all closed |
| `when` the day a duty falls | 6 | **joined**, all closed |
| `law` sources, research, what may put a rule in force | 6 | **joined**, five closed; the sixth (S6.11) waits for the owner's model, budget and hosts |
| `lawphone` writing the law on the phone | 3 | **joined**, all closed |
| `run` settings, guardrails and tax settings on both clients | 7 | **joined**, all closed |
| `product` products, harm and recalls | 6 | **joined**, all closed |
| `company` the life of a company | 7 | **joined**, all closed |
| `risk` risks and cases | 5 | **joined**, all closed |
| `sim` simulator and expansion | 5 | **joined**, all closed |
| `papers` contracts, letters, registers | 9 | **joined**, all closed |
| `work` notices, tasks, closing | 7 | **joined**, all closed |
| `file` what goes to an authority | 4 | **joined**, all closed |
| `engines` recognition, scanning, sealing | 3 | **joined**, all closed |
| `center` search and navigation | 8 | **joined**, all closed |
| `wide` all companies at once | 5 | **joined**, all closed |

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

The five open ones were taken on 22 December: `OWNER_DECISIONS.md`, rows §36 to §40, briefs `handoff/briefs/d1.md` to `d4.md`. They are built and not asked again.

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

The one review of the new code went part by part and has ended on 23 December. What it confirmed was corrected by `fixrec`, `fixgroup`, `fixadv`, `fixfiles`, `fixdoors` and `fixtax`, whose reports say what holds then; `fixrules` is the last. There is no further round of it.

`handoff/AT_THE_END.md` has the order and what to know before; `handoff/FOR_THE_OWNER.md` has what the final report must tell the owner.

What is left to begin: `pages` alone, once `q3` has handed in, with the open points of the web and the phone in `handoff/LOOSE_ENDS.md` and what `q3` found. Never more than three or four at a time.

1. Build the pieces above. 2. Run everything once, without `TEST_SCHEMA_KEPT` in `backend/.env`: the server in eight parts (`php tests/shard.php 1/8 | xargs vendor/bin/phpunit`, or the workflow `ci.yml` by `workflow_dispatch`), `npm test`, `flutter test`, `scripts/isolation-gate.sh`.
First the lists of tests that were written and never run: the end of each file in `handoff/reports/` and `handoff/left/`. 3. Correct what fails. 4. One round of pictures of every page: Arabic and English, light and dark, desktop and phone. 5. Promote the rows, finish the documents.
6. Merge into `main` without force. 7. The final report in Arabic. Deployment is the owner's to order; it needs `php artisan migrate`, the extensions `btree_gist` and `pg_trgm`, `AUDIT_SEAL_KEY` kept with `APP_KEY`, a worker for the queue `legal`, and `premier:evaluate-obligations` once.
