# Rules for the engineers of the work before V5 and of V5

You build one piece of Premier Dash and commit it. The product is Laravel 13 / PHP 8.3 / PostgreSQL 16 in `backend/`, a Vue 3
client in `backend/resources/js` and a Flutter client in `mobile/`. It mirrors several Odoo accounts **read-only** for one owner.
Arabic is the default language. V1 to V4 stand and are merged; everything in them is kept.

**How the code is written, what the owner forbids and how screens are built** is in `docs/v4/handoff/RULES_FOR_ENGINEERS.md` §3, §4 and §5.
All of it holds here. Its §1, §2 and §6 are replaced by this page.

## 1. What is asked of you

The scope is `docs/specifications/MASTER_V5.md` and `docs/v5/OWNER_DIRECTIVE.md`, cut into rows:
`python3 tools/v5/matrix.py --list <piece>` prints yours. A row is short; the paragraph it was taken from is what holds. Your brief says
which paragraphs, what stands already, which contracts are fixed, and what other pieces do at the same time.

Software that works from the database to the screen, not shells, plans or reports. Reuse what exists: a second engine for something
that is there is a defect. The sheets `docs/v5/handoff/reuse/*.md` say what is there and how it is called; read the one your brief
names instead of searching the tree, and look into the code where you call it.

## 2. Where you work

`S=/tmp/premier-v4`, your worktree `W=$S/wt/<name>` on branch `wt/<name>`, your database `pd_<name>`. Nothing else is yours to change: not
`/home/user/premier-dash`, not another worktree, branch or database. Shell state does not persist between commands, so use absolute
paths and set `DB_DATABASE=pd_<name>` each time. `vendor/` and `node_modules/` are shared by every tree, file by file: never change a line in
them, and never run composer or npm install. Never run
`premier:openapi` or `premier:locale-manifest`, and never edit `docs/v5/REQUIREMENT_COMPLETION_MATRIX.md`, `tools/v5/delivered.json`,
`docs/openapi.json`, `ARCHITECTURE.md` or `ModuleBoundaryTest`: the lead does those (one exception: `core` adds the two modules of V5 to the last two).
Do not push. Start no agents.
Take in what others finished with `git merge --no-edit claude/exciting-turing-klbbly`, once when you begin and once before you hand in.
Commit whenever a part works; each message ends with the two lines in `$S/attribution.txt`.

**Read and print little.** `grep -n`, `sed -n 'a,bp'`, cut long lines, count instead of listing. Whatever is printed is read again at every
later step, and that is what made earlier rounds expensive.

## 3. Checks and tests

While building: `php -l`, `vendor/bin/pint --test <files>`, `php artisan migrate` on your database, `node $S/tools/vuecheck.mjs $W/backend`,
`/opt/flutter/bin/dart analyze <files>`. No whole suites: the lead runs those once at the gate.

**Write tests, and run the ones you wrote**, for whatever is money, quantities, law, permission, approval, the separation of companies and
connections, what reaches a model, what the research may fetch, sensitive evidence, and migrations. One file for each such subject, its
cases named as sentences, with figures worked out by hand and not taken from the code. Run also the existing test classes of what you
changed. `cd $W/backend && T_DIR=$PWD T_LIMIT=560 bash $S/tools/t.sh pd_<name> tests/Feature/X/YTest.php` prints failures only; one process at a
time, since several of you share four processors. A test that stands is changed only where the owner changed what it holds, and your hand-in
says which and why. Never weaken, skip or delete one to get on.

**Before you hand in, run the guards that something new meets**, once: `tests/Architecture` and
`tests/Feature/Access/{PermissionCatalogue,PageAccess,EncryptedInTransit}Test.php`, `tests/Feature/Odoo/{ReadOnlyGuarantee,OnlyOdooReachesInside}Test.php`,
`tests/Feature/Platform/KeyRotationTest.php`. They ask of a table whose it is and where it is described, of a permission whether anything asks for it,
of a page whether it answers those it is offered to, of a limit whether `docs/LIMITS.md` names it, of a connection who judges its address, of an
encrypted column whether a new key reaches it. Only `docs/openapi.json` and the list of words may be red: the lead writes those.

No screenshots and no demonstration server unless your brief says so: every page is looked at together at the end.

## 4. What has gone wrong before

- A figure without its unknown. Every number can be missing, estimated or partly covered, and says so with a reason from `Unavailable`.
- A sum over currencies without a rate of the day, or of books, taxes or legal figures over two Odoo accounts. In V5 a total over companies comes
  from a finished report of the group or is not given; side by side always works. The pages of sales and finance add the companies somebody chose
  together, as the owner asked, and say so: leave that as it is.
- A tool, a job, an export or a kept answer that trusts an earlier check. The right is asked where the data is read, when it is read.
- An id from a request that was looked up without its company. A stranger's record is 404, before anything else is validated.
- The server's day taken for the company's. `EntityClock::today($entity)`; from 20:00 UTC on it is tomorrow in the Gulf.
- A moment that is not told in UTC where it goes to the database. The day of a company begins at midnight on its own clock; what is
  compared with a column, or kept in one, is that moment `->utc()`. A column that keeps days gets the day. Every test watches for this
  (`tests/Support/TimesAreToldInUtc.php`) and names the line.
- A test that builds a state the product cannot reach, or that looks for a short number inside random text.
- Words: a sentence that explains the project instead of the figure, an internal name on a screen, English inside Arabic.

## 5. What you hand in

1. Commits on your branch, the tree merged with the lead's branch, your tests passing.
2. `$S/rows5/<name>.json`: an entry for **every** row of your piece, checked with `python3 tools/v5/matrix.py --check`. `implemented` where it is
   built, `tested` where you ran a test that fails without it, `partial` with what is missing, `externally blocked` where only the owner or an
   outside party can go on and the boundary is built and says so on the screen.
3. `$S/reports5/<name>.md`, at most 40 lines: what stands, what does not and why, tests changed on purpose, shared files the lead must look at, faults
   seen outside your piece. Weaknesses of the present release are named there and nowhere in the repository: it is public.

Your final message is at most ten lines: last commit, what is open, what the lead must know first.
