# The machines beside the first (31 December 2026)

The owner asked on 31 December, at 11:00 UTC, for the redesign to go much faster, and that no function is lost by it and no button that stops working («اجعلها اسرع بكثير / الاهم ما نفقد ميزات او نفقد ازرار لا تعمل»), then for a session of its own for it («افتح جلسه جديده لهذا»), and at 13:26 for more than one, so that it is finished sooner («افتح اكثر من محادثه بحيث نسرع انجاز Premier Dash وانهائها»). What a worker waits for is the four processors of the machine: half of the time goes into heavy commands that stand in line for them. So the workers are spread over four machines: two on each until 31 December, 19:00 UTC, when the owner raised their number from eight to twelve («اوك» to the question of the first); three on each since. The session that leads the whole is called *the first* here.

## Who does what

| Machine | Its lanes, one worker each |
|---|---|
| first | app: `ml2`, then `ml3`, to their end; what is left of the web in two lanes (`rw0`, `dn3 rn0`; `rs0`, `dp0 rh0`); `rp0` last of all; the tests (`qa0`), the whole pipeline (`set/whole.py`), the closing and the report |
| second | app: `law-app` (`ml0`, closed at 20:10), then `presence-app` (`ms2`) in its place; `market-app` (`ms1`), then `sources-app` (`mn2`, the second half of `mn0`); `taxes-app` (`ml1`) |
| third | app: `areas-app` (`ms0 mn0`), `written-app` (`ml4`), then `group-app` (`ms3`, the second half of `ms2`), `companies-app` (`mn1`) |
| fourth | app: `home-app` (`mb0 mc0`), `offices-app` (`mw0`), then `books-app` (`mc1`, the second half of `mc0`), `costs-app` (`mw2`) |

- **Twelve workers at once, over all machines together, three on each.** That is the owner's number since 31 December, 19:00 UTC; it was eight before. The first hands out the places: a lane begins when the first says so, and never before.
- **A piece goes over to another machine only between two parts**, never in the middle of one: `ms0` from the first, `mb0` and `mw0` from the second. Whoever has it stops its lane (`TaskStop`) as soon as a hand-in has come, sees that `wt/KEY` is clean and joined, writes what was handed in so far with `python3 /tmp/premier-v4/tools/over.py RUNFOLDER KEY`, pushes `over/KEY.json` (commit in `wt/design`, `dship.sh`) and tells the other machine and the first. There `sync.sh` takes it in, `lane.sh` finds it by itself (`wave.py`), and the piece goes on with the parts nobody has begun, what is left, what was settled and the proofs nobody has read. A piece that is being judged goes to its end where it is.
- **What the app has lost is asked at GitHub first** (since 31 December, 20:30): `proof.sh KEY 'phone/CENTER:^(…)$'` presses through the pages in the first window alone, without a picture, and answers within about a quarter of an hour while everybody goes on building; `told.sh RUN`, then `left.py PART`, or `AWAY=/tmp/premier-v4/tmp/design/away still.mjs CENTER '^(…)$' --phone` while reasons are written. `both.sh` on the machine is for a page or two that somebody wants to try at once. Once a piece is done it asks for every window, state and reader: `WINDOWS=all proof.sh KEY '…'`.
- A machine whose pieces are closed says so to the first, which has more for it or lets it end. The closing, Nexora and everything else are the first's.

## The machine is made by one command

```bash
SCRATCH=<the scratchpad of this session> setsid nohup bash docs/design/handoff/set/machine.sh KEY KEY > /tmp/machine.log 2>&1 &
```

with the keys of your lanes. It runs by itself for about three quarters of an hour, most of it for the invented world, which is made on every machine anew (the pipeline hands it to nobody: a guard of the repository holds that nothing leaves it but pictures and what was read); after five minutes the trees stand and can be read and written in. It writes what it does to `/tmp/premier-v4/tmp/machine/up.log`; its last word is `READY` or `NOT READY` with the part that failed (each part has a log of its own in `tmp/machine/up/`, and it is safe to run it again). Two files it cannot make: `/tmp/premier-v4/attribution.txt` (the lines a commit of your session ends with) and `/tmp/premier-v4/private-words.txt` (words that must never be in this public repository, one to a line: the name in the domain of the owner's e-mail address is one).

Meanwhile whoever leads there reads this page, `BRIEF.md`, `WAVE.md`, the end of `../OWNER_DIRECTIVE.md` and `pieces/KEY.md` of its pieces; `README.md`, `LEAD.md`, `../SYSTEM.md`, `../PHONE.md` and the notes when a question leads to them. The workers read what they need by themselves.

## The lanes

```bash
bash /tmp/premier-v4/tools/lane.sh law-app 'The front rooms of the law, then its taxes and filings, in the app' phone ml0 ml1        # second
bash /tmp/premier-v4/tools/lane.sh market-app 'What we know and the rivals, then markets, presence and the group, in the app' phone ms1 ms2
bash /tmp/premier-v4/tools/lane.sh areas-app 'The strategy, then the areas of the connected companies, in the app' phone ms0 mn0      # third
bash /tmp/premier-v4/tools/lane.sh written-app 'Products and borders, then what is written about the connected companies, in the app' phone ml4 mn1
bash /tmp/premier-v4/tools/lane.sh home-app 'Trade, the assistant and the way in, then the settings and the closing of the books, in the app' phone mb0 mc0      # fourth
bash /tmp/premier-v4/tools/lane.sh offices-app 'The office of the AI employees, then their costs, quality and memory, in the app' phone mw0 mw2
```

Each writes a script `w-NAME.js` into the scratchpad, which `Workflow` runs: a piece is built in short parts by one designer after another, judged by others who did not build it, mended, judged again. `set/await-lead.py WF…` in the background wakes whoever leads only for what wants the lead (a worker that broke, what a judge names for every page) and tells the hand-ins with it; `set/await-any.sh WF…` ends at every hand-in, `set/said.py RUNFOLDER` reads it, `set/peek.py` says who is at what, `set/mem.py` and `set/cpu.py` what the machine does. A standing app takes one to two gigabytes: let it begin anew (`phone.sh KEY PORT`) once it has grown past 1.8.

## The allowance of the account

All machines draw from one, and it is given anew every five hours (17:40 UTC, 22:40, 03:40). How much is spent says `list_events` of your own session, kinds `["rate_limit_event"]`, limit 100: the last one, `five_hour` and `seven_day`. The week (anew on 4 January, 07:00 UTC) is what is short: a lead writes to another only what the other has to act on, and wakes for hand-ins, not for looks. What costs is the context that is read again at every step, the lead's as well: few calls, several commands in one, little printed, no file read whole that is not needed, nobody woken for nothing. A worker reads for one page, builds it, and then reads for the next; it hands over where `ctx.py` says so (`BRIEF.md`). When the first says that it is nearly spent, `echo 17:40 > /tmp/premier-v4/tmp/machine/HOLD` (the time it names) lets heavy commands wait until then, and nobody is cut off in the middle of a page. A lane whose worker hands in while it waits is stopped at that hand-in (`TaskStop`) and goes on after the time named.

**A lane that runs since before 15:10 UTC of 31 December** builds only four parts more than it began with and has two judges more; what is over then is left to those who mend. `python3 /tmp/premier-v4/tools/longer.py w-NAME.js` on the script it runs from gives it as many as the piece needs and changes no word a worker was told: stop the lane at a hand-in, run it, go on with `Workflow({scriptPath, resumeFromRunId})`; what is done is not done again. `lane.sh` writes the new form by itself.

## Several machines, one branch

- All push to `claude/optimistic-ramanujan-uwm3kg`, by `set/proof.sh` and `set/dship.sh` and by nothing else. Before a piece is joined these take in what the others have pushed (`set/sync.sh`); where two have changed the same line, the piece steps back and its builder puts it right in the tree of the piece. Nobody pushes with force, and nobody pushes elsewhere.
- `wt/design` is clean whenever nobody is joining: whoever leads commits and pushes at once what he changes there.
- **Every machine writes** the code of its pieces, their `notes/KEY.md`, their lines in `../coverage/`, rows of their own in `../COMPONENTS.md` and `../PHONE.md`, and the table at the end of this page. **It leaves to the first**: `README.md`, `LEAD.md`, `LEFT.md`, `FOR_THE_REPORT.md`, `BRIEF.md`, `set/` (a mend of a tool is told to the first and pushed at once by whoever made it), `whole.py`, runs of the whole pipeline.
- A shared part of the app (`mobile/lib/ui/kit`, `EachCompany`, `LegalPage`, the desk of a centre) is looked up in `../PHONE.md` before one is written: three machines build with the same kit. Whoever changes one runs the tests of every page that uses it and looks at three of them.
- What a judge names for every page (`everywhere`) goes to the first by message; it goes into the shared part once and not four times.
- The first tells the others when a test of their pieces fails on GitHub over the joined head, and whoever leads the lane passes it on (`/tmp/premier-v4/tmp/machine/notes/KEY.txt` is told once to whoever works in `wt/KEY`).
- GitHub's machines are shared as well, some eight at once: four or five pages of the web or up to ten screens of the app to a specification, and no proof is asked twice for the same state.

## What holds on all

No calculation, definition, right, company boundary, address or answer of the server changes, and no PHP; every function and every meaning a page has today stays, and every button does what it did: what the release before let somebody do is held by the proof (`held`), by the tests and by the judge, page by page. No test is weakened, skipped or taken out. The repository is public: invented data only. The recipe of the invented world stays as it is. Nothing goes into `main`, nothing is deployed, no pull request is opened. Each piece is judged by somebody who did not build it.

## Told by the others

| When (UTC) | Machine | What |
|---|---|---|
| 31 December, 23:55 | second | **`ml0`, the front rooms of the law, is closed.** Built, judged, mended and judged again; the proof over all windows and readers (53044874864) went through without a fault, 24 pages stand whole beside the release before and each line that moved has its reason in `known/legal.ml0.json`. One save, the next stage of a case, is not reached by the walk any more and is held by `legal_cases_test`. Left: thin lines between rows on nine of its pages, which `clothes.md` names. |
| 1 January, 00:45 | the fourth | **`mb0` is closed**: trade, the assistant and the way in, 30 screens of the app and some 60 shared parts, each judged by somebody who did not build it. 1,162 calls of the server before, none gone. Every page whole in every window over runs 53043632553, 53051752446, 53057616694 and 53061309234. The nine pages before one is in are compared by no proof at GitHub: a walk as guest on this machine (nothing lost) and the tests hold them. |
| 1 January, 02:45 | third | **`ms0`, the front rooms of the strategy, its board and its plans, is closed.** 27 pages, built, judged, mended and judged again; 132 of 132 compared stand whole beside the release before over every window (53063157211, 53069655165, 53074117587), no fault, and every kind of save is sent. What moved has its reason in `known/strategy.ms0.json`. Losses found on the way and put back, several of them from under a reason: following up a brief of one point, the day a brief is about, that nobody has answered a critical message, two sentences of an opportunity, the word of an analysis that has ended, the link to the officer in his third office. Left: the last four reasons (the ground behind a sheet, the press that names group and page, a kept view) were written by the lead and read by nobody else; the third office of the officer has no name where its company is not chosen, for the server sends none; FoundMonths and strategy/presence/LookFirst are counted here and belong to `ms2`. |
| 1 January, 02:31 | the fourth | **`mw2` is closed**: costs, quality, memory, projects and schedules of the AI employees, 24 screens of the app, each judged by somebody who did not build it. Every page whole in every window in run 53067112528, and the ten changed after it in 53069805393 and 53072697549 (first window). The judges read all 130 reasons against the release before: two covered a real loss (the Chief of Staff on a project whose plan has parts, the hour of the longest wait) and one meaning was missing (no role is held twice); all are back and held by tests. |
| 1 January, 02:46 | the fourth | **`mw0` is closed**: the office of the AI employees, 30 screens of the app, each judged by somebody who did not build it, and its reasons read once more by another hand: six real losses came back with tests (the requests by name on the tower, who does the work of an order, whose result it is, how many work on a floor, the version of a request decided elsewhere, a meeting called off), and my work says again which kinds are empty. Runs 53062154917 (every window), 53075680612 and 53076302913. One line is left open on purpose: the page that adds a paper (`/workforce/academy/materials/add`, of `mw1`) was not opened by the walk; whoever reads `mw1` holds it. |
| 1 January, 03:12 | the fourth | **The reasons of `mw1` and `ma0` are read against the release before** (280, by a hand that built neither). `workforce.mw1`: real losses on eleven pages, back with tests but for one note on the exercises; six reasons corrected. `dashboard.ma0`: on subscriptions, insights and statistics, back with tests; one corrected. `finance.ma0` and `treasury.ma0`: nothing lost. Nearly all lay in states the walk never sees: an empty list, a single day, one section, somebody never tested. The page that adds a paper is opened by three tests now. Proofs 53079487196 and 53080445777 are on their way. |
