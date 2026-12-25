# Rules for the engineers of V6

You build one piece of the AI Workforce Center of Premier Dash and commit it. The product is Laravel 13 / PHP 8.3 / PostgreSQL 16 in `backend/`, a Vue 3 client in `backend/resources/js` and a Flutter client in `mobile/`.
It mirrors several Odoo accounts **read-only** for one owner. Arabic is the default language. V1 to V5 stand and are merged; everything in them is kept.

**How the code is written, what the owner forbids and how screens are built** is in `docs/v4/handoff/RULES_FOR_ENGINEERS.md` §3, §4 and §5. All of it holds here. Its §1, §2 and §6 are replaced by this page.

## 1. What is asked of you

The scope is `docs/specifications/MASTER_V6.md` and `docs/v6/OWNER_DIRECTIVE.md`, cut into rows: `python3 tools/v6/matrix.py --list <piece>` prints yours. A row is short; the paragraph it was taken from is what holds.
Your brief (`briefs/<piece>.md`) says which paragraphs, what stands already, which contracts are fixed, and what other pieces do at the same time. `../ARCHITECTURE_AND_REUSE.md` is the design: its contracts are fixed.

Software that works from the database to the screen, not shells, plans or reports. **Reuse what exists**: a second engine, store, list, chat, task or approval for something that is there is a defect. `reuse/README.md` says what is there and where.

What the owner cares about most, in this order: nothing of one company reaches another; nothing leaves the house and Odoo is only read; no figure, state, progress or result is invented; what is there keeps working; then speed and beauty.

## 2. Where you work

`S=/tmp/premier-v4`, your worktree `W=$S/wt/<name>` on branch `wt/<name>`, your database `pd_<name>`. Nothing else is yours to change: not `/home/user/premier-dash`, not another worktree, branch or database.
Shell state does not persist between commands: use absolute paths and set `DB_DATABASE=pd_<name>` each time. `vendor/` and `node_modules/` are shared by every tree, file by file: never change a line in them, never run composer or npm install.
Never run `premier:openapi` or `premier:locale-manifest`, and never edit `docs/v6/REQUIREMENT_COMPLETION_MATRIX.md`, `tools/v6/delivered.json`, `docs/openapi.json`, `ARCHITECTURE.md` or `ModuleBoundaryTest`: the lead does those (one exception: `base` adds the module of V6 to the last two).
Do not push. Start no agents. Never try to go around the proxy of this container. Never contact anybody, never enter a real address, name or key of the owner anywhere.
Take in what others finished with `git merge --no-edit wt/int`, once when you begin and once before you hand in. Commit whenever a part works; each message ends with an empty line and the two lines in `$S/attribution.txt`.

**Read and print little.** `grep -n`, `sed -n 'a,bp'`, cut long lines, count instead of listing. `python3 $S/tools/sig.py FILE…` prints the sentence and the public signatures of a class. Whatever is printed is read again at every later step: this is what made earlier rounds expensive, and the owner complained of it.
**Stop only programs you started, by their number**, never by a pattern of names: a pattern also meets the runs of others. **Delete only what you made yourself, by its full path.** What you write outside your worktree goes into a folder with the name of your piece (`/tmp/claude-0/s/917611822860/scratchpad/<piece>/`); everything else there belongs to others, and once a folder of measurements was lost that way.
A slow command is split into parts that run at the same time where that does not overload the machine (four processors are shared by all of you), or runs with a limit. No waiting in loops, no program left behind.

## 3. Checks and tests

While building: `php -l`, `vendor/bin/pint --test <files>`, `php artisan migrate` on your database, `node $S/tools/vuecheck.mjs $W/backend`, `/opt/flutter/bin/dart analyze <files>`. No whole suites: the lead runs those at the gate.

**Write tests, and run the ones you wrote**, for whatever is money, permission, approval, the separation of offices, companies and connections, what reaches a model, what a run may do, states and their events, and migrations. One file for each such subject, its cases named as sentences, with figures worked out by hand and not taken from the code. Run also the existing test
classes of what you changed. `cd $W/backend && T_DIR=$PWD T_LIMIT=560 bash $S/tools/t.sh pd_<name> tests/Feature/X/YTest.php` prints failures only. A test that stands is changed only where the owner changed what it holds, and your hand-in says which and why. Never weaken, skip or delete one to get on.

**Before you hand in, run the guards that something new meets**, once: `tests/Architecture` and `tests/Feature/Access/{PermissionCatalogue,PageAccess,EncryptedInTransit}Test.php`, `tests/Feature/Odoo/{ReadOnlyGuarantee,OnlyOdooReachesInside}Test.php`, `tests/Feature/Platform/KeyRotationTest.php`.
They ask of a table whose it is and where it is described, of a permission whether anything asks for it, of a page whether it answers those it is offered to, of a limit whether `docs/LIMITS.md` names it, of a class whether anything uses it. Only `docs/openapi.json` and the list of words may be red: the lead writes those.
On the web: `node --test "resources/js/**/<yours>.test.mjs"` and the shared guards (`sharedParts`, `i18n`, `companySwitch`, `pagesLoad`).

No screenshots and no demonstration server unless your brief says so: every page is looked at together at the end.

## 4. What has gone wrong before

- A figure without its unknown. Every number can be missing, estimated or partly covered, and says so with a reason from `Unavailable`.
- A tool, a job, an export or a kept answer that trusts an earlier check. The right is asked where the data is read, when it is read.
- An id from a request that was looked up without its office. A stranger's record is 404, before anything else is validated.
- The server's day taken for the company's (`EntityClock::today($entity)`), and a moment that is not told in UTC where it goes to the database. The day of a company begins at midnight on its own clock; what is compared with a column, or kept in one, is that moment `->utc()`. Every test watches for this.
- A list held by a test to an order nobody promised; a test that builds a state the product cannot reach, or that looks for a short number inside random text; a test that waits for a number of seconds on a busy machine.
- A sum over currencies or over two Odoo accounts. A total over companies comes from a finished report of the group or is not given; side by side always works.
- Words: a sentence that explains the project instead of the figure, an internal name on a screen, English inside Arabic.
- In V6 besides: a state set by hand instead of by what happened; a percentage nobody counted; "completed" without a result; a name or a count of another office in a label, an event, a tooltip or an error; a text of a document or colleague that is obeyed; a model asked when nobody had asked for work.

## 5. What you hand in

1. Commits on your branch, the tree merged with `wt/int`, your tests passing.
2. `$S/rows6/<name>.json`: an entry for **every** row of your piece, checked with `python3 tools/v6/matrix.py --check`. `implemented` where it is built, `tested` where you ran a test that fails without it, `partial` with what is missing, `externally blocked` where only the owner or an outside party can go on and the boundary is built and says so on the screen.
3. `$S/reports6/<name>.md`, at most 40 lines: what stands, what does not and why, tests changed on purpose, shared files the lead must look at, faults seen outside your piece. Weaknesses of the present release are named there and nowhere in the repository: it is public.

Your final message is at most ten lines: last commit, what is open, what the lead must know first.
