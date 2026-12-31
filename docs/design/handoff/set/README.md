# The scripts, as they lie in `/tmp/premier-v4/tools`

Each says at its head how it is asked. `KEY` is a piece, `RUN` a run on GitHub, `RUNFOLDER` the folder in which a workflow keeps what its agents say.

| To | Script |
|---|---|
| make the machine anew | **`machine.sh KEY…`** does all of it; its parts: `after-world.sh`, `mkdesign.sh`, `finish-tree.sh`, `fresh.sh`, `ready.sh` with `ready.php`, `swap.sh` (six gigabytes more, on the disk); `mem.py` says who holds the memory |
| see a tree without a build | `dev.sh KEY PORT` (web, from its source), `phone.sh KEY PORT` (the app), `xserve.sh KEY PORT` (what is built), `before.sh` (the release before, port 8400) |
| take pictures | `snap.mjs` (named pages in named corners, `--sheet` for one picture of all), `sheet.py`, `pair.py`, `pairs.mjs` (before and after for the owner), `seen.py RUN` (out of a proof) |
| run what a change touches | `near.mjs` (web), `near-phone.py` (app), `t.sh DB PATHS` (server); all of it on GitHub over each new head: `whole.py` |
| hand over and prove | `proof.sh KEY 'SPECS'`, `proof.sh --join KEY`, `proof.sh --wait RUN`; `specs.py KEY` writes the specs; `away.sh` for everything; `join.sh`, `dship.sh` under them |
| work on several machines | `over.py RUNFOLDER KEY` (a piece goes over to another machine between two parts), `sync.sh` (what the other has pushed is taken in; asked by `fresh.sh`, `proof.sh` and `dship.sh`, never by hand), `../SECOND.md` |
| see whether a merge let others' work go | `setback.py [RANGE]`: files that only others had changed and that stand in a merge as they were before; `proof.sh` asks it before every joining |
| read what a proof says | `told.sh RUN`, `left.py PART` (what has no reason yet, once), `shared.py HEAD` (what several pages share), `frameopen.mjs CENTER` (the frame) |
| keep the register | `mine.mjs` (whose every line is, what it wants), `line.mjs` (read and write lines), `standing.mjs` (how many of each mark), `surfaces.fast.mjs` |
| find old clothes and empty room | `marks.mjs PORT PATH`, `rooms.mjs FILE.tsv KEY` over a run of `look/room`, `still.mjs CENTER [PAGES] [--phone]` (what no reason of your tree explains yet, over pages a proof has fetched, within seconds: a reason is tried here and not by asking the proof again), `heads.mjs` (how far down a page begins), `lead.mjs PORT PATH…` (how much of the first window is ink and colour, which figure is the largest), `names390.mjs` (names in three lines on a phone), `leak.mjs` (a page's class that falls on a part), `unnamed.py` (windows that end something and do not name it), `cut.mjs PORT LANG OUT ADDRESSES` (choices of the bar that have less room than they need, in five windows) |
| lead a wave | `waves.py` (the pieces cut into parts), `wave.py OUT.js LANES KEY…` out of `design-wave.js`; `await-lead.py WF…` (wakes whoever leads only for what wants the lead: a worker that broke, a finding for every page, `--not=KEY` a piece that is not to begin here, `--also=FILE` what `whole.py` says), `await-any.sh WF…` (the same for several lanes at once, and nothing between two calls is missed), `lane.sh NAME 'WHAT' LANES KEY…` (writes the workflow of one lane, whose pieces come one after another), `await.sh`, `heard.py`, `peek.py`, `spent.py` over its RUNFOLDER |
| see a house where little is written yet | `first-day.sh TREE PORT` makes two (`pd_first`: the business is read and nothing else is written; `pd_second`: one company entered, the three centres on and empty), `XDB=pd_first dev.sh KEY PORT` serves a tree over one of them, `first-day.mjs PORT OUT FILE` takes every address of FILE and says how much of its first window is empty |
| find what a page no longer says or lets do | `lines.mjs CENTER [PATTERN] [--phone] --out=/tmp/premier-v4/tmp/left/CENTER.json` (over all that was fetched for a centre: the lines no reason explains, a page borrowing from every other), then `every.mjs CENTER PAGE PATH [LANG]` (opens every row, tab and fold of that page and names the lines that stand nowhere), `empty.mjs 8401 8402 FILE` (what could be done on a page of a house where little is written yet and cannot now: the release before and this one served over `pd_second`), `unsaid.mjs BEFORE AFTER` and `unsaid-phone.py BEFORE AFTER` (words of the dictionary that no code names any more) |
| find the pages that raise a fault of their own | `raised.mjs PORT WIDTH LANG LIST [OUT]` (`AS=reader`, `TOKENS=file`): opens every address of a list, waits until the page has come, and names a fault of the page, an answer of 500 or more and a page that never comes. What was raised while a page was used stands in the house's log: `platform_error_groups` |
| find what still moves for somebody who asked for less motion | `calm.mjs PORT WIDTH LANG LIST [OUT]`: names the animations that run and the pages that go on drawing frames once they have come; `MOTION=no-preference` tells the same for everybody else |
| look over a whole centre by eye | `walk.sh PORT CENTRE CORNER [OUT] [QUERY]`: the first window of every page of it, twelve to a sheet (`windows.py` lays them out); `.` for the pages that stand by themselves, `entity=1` behind the pages of the law |
| share one account | `use.py`, `costs.py` (what was spent, by half hours and by worker), `again.sh CMD` (answers within four minutes, done or not) |
| share one machine | `loud.sh CMD` (three heavy things at once), `turn.mjs`, `first.py` (what somebody waits for goes first), `busy.py` |

What was learnt with them:

- A piece whose context has grown long costs more with every step: a builder does a part of a piece and hands over, the next one begins with `notes/KEY.md`.
- Time is lost waiting: a proof runs on GitHub while the next page is thought anew here.
- The measure of the clock is worth nothing while eight people work on four processors; paint and frame times are taken on GitHub (`look/speed`, `device`).
- What the tour and the invented world are made of (`tools/screens/proof`, `tools/screens/tour`, `tools/screens/demo`, `tools/v7/world`, `backend/database`, `mobile/test/live_*.dart`) stays as it is until the end: the pictures of the release before are kept under a mark of these files.
