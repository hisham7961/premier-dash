# For whoever leads from here

Written anew on 1 January 2027, 01:15 UTC. `README.md` says what the redesign is, `SECOND.md` which machine does what and how several push into one branch, `LEFT.md` what is left piece by piece, `FOR_THE_REPORT.md` what the owner is to be told at the end. What was written here on 30 and 31 December is in the history of this file; what judges said then and nobody ticked off lies in `notes/of-30-december.md`.

## Where everything rests

- `python3 set/howfar.py` counts it. On 1 January at 01:05 UTC: all 428 pages of the web are thought anew and 415 judged by somebody who did not build them; of the 455 screens of the app 425 are thought anew and 371 judged. Not begun are 30: ten of the strategy, eight of the settings, twelve of the closing of the books.
- **The week's allowance of the account is given anew on 4 January at 07:00 UTC.** At 95 % of it everybody stops at a hand-in, with everything joined and pushed; the rest is left to the owner. This section is brought up to date then.
- No patch lies open any more: whatever a tree holds that is not joined is in its branch on the machine alone, so nothing is stopped in the middle of a page.

## The order from here

1. The pieces to their end, each judged by others: app `ml3` (fourteen parts nobody has built, then its judges), `ms2 ms3 mc0 mc1`, the last judges of `ml1 ml2 ml4 mn0 mn1 mn2 ms1 mw2`; web `dp0`, then `rh0`; `dn3`, then `rn0`; what is left of the app (`rp0`) last.
2. `rp0`, what the judges named for every page, last of all: the web, then the app (`LEFT.md`, `rp0`).
3. The proof of everything, and every line of it read.
4. The closing, the report, the owner's review. Only then the owner's next task.

## How it is led

- `set/lane.sh NAME 'WHAT IT IS' web|phone KEY…` writes the workflow of a lane from `set/waves.py` and `set/design-wave.js`: pieces one after another, each built in short parts, judged by others, mended, judged again. The workers are `web-designer` and `mobile-designer`, never more than twelve over all machines and three on one.
- A lane is taken up again where it stood by `Workflow` with its script and its run (`scriptPath`, `resumeFromRunId`). It is stopped only at a hand-in.
- `set/listen.sh RUN…` wakes whoever leads only for what wants the lead: a judge names something for every page, a test newly fails on GitHub, a worker broke, a lane comes to the end of its piece. What a judge names for every page is mended in the kit once, or goes into `LEFT.md`.
- `set/whole.py`, which `listen.sh` starts, asks for the tests of the web and of the app over every new head.
- What costs is context that is read again at every step: few calls, several commands in one, little printed. A worker past 240k hands over (`set/ctx.py`), no command answers later than after four minutes (`set/again.sh`).
- How much of the allowance is spent says `list_events` of one's own session, kinds `["rate_limit_event"]`, limit 100, the last of them: `five_hour.utilization`, `seven_day.utilization`, for the whole account. Twelve workers take about 4.4 % of the week an hour.
- Before a shared part is changed, the tests of every page that uses it are named (`grep -rlE 'Part' mobile/test`) and run **before** the joining. A change of `Choice` that looked harmless on 1 January moved a line of picks on a page nobody had thought of.
- Reports to the owner are short and in Arabic. Nothing goes into `main`, nothing is deployed and no pull request is opened without the owner's word. No calculation, definition, right, company boundary, address or answer of the server changes, and no test is weakened, skipped or taken out. The repository is public: invented data only.

## Reading a proof

- `set/away.sh PARTS` or `set/proof.sh KEY 'PARTS'` ask GitHub, `set/told.sh RUN` fetches, `set/left.py PART` and `set/still.mjs CENTER '^(PAGES)$' --phone` name what is open. `left.py` reads the reasons of the hour the proof was asked for, `still.mjs` those of the tree, often over an older walk: whoever reads a proof needs both.
- `away.sh` and `told.sh` never let a record that was only looked at take the place of one that was pressed through (`set/lay.py`, `Asked for:` in `whole.md`). One part of a proof by itself is read before an explanation is believed.
- What a page of the app lost is asked once for both languages: an English line is settled by the same thing in Arabic.
- The world of GitHub was made on 28 December and each machine's own on another day: records of the two are never held against each other.
- **A reason can hide a loss.** On BriefingsScreen two reasons of a builder covered that a critical message no longer said whether anybody had answered. So reasons are read by somebody who did not write them, against the release before. On 1 January the judge of `ml4` read all its 120 older ones and found two more: the count over every list with a lead, and the day a harm was reported under the name of another day. In `mw0` a hand that had not built it found six more, in `mw2` two. So every piece is read that way once, by somebody who did not build it: done `ml4`, `mw0`, `mw2`, `mb0`; asked on 1 January, 02:48: `mw1`, `ma0` of the fourth machine, `ml0`, `ml2` of the second, `ms0` whole of the third; of the web the connected companies by the last judge of `rn0`, home, finance, trade and settings by that of `rh0`, the law, the strategy and the workforce by three hands of their own here (`set/w-read-web.js`, started with `args: {centers: ['legal']}` and so on when a place is free; the trees of `rl0`, `rs0`, `rw0`). **`set/hides.mjs CENTER ['^(PAGES)$'] [--phone] [--words]` prints what the reasons of a page hide that no longer stands on it in any words** (of 3515 lines behind reasons in the law of the app, 219): whoever closes a piece reads that list beside the release before, and after the proof of everything it is read over every centre (strongest first: `-` and `/`; those of every centre of the web and of the law, the strategy and the workforce of the app, as far as they were fetched here, were read on 1 January, 02:40, and nothing is lost in them; the `~` lines are still to be read).
- «رفض» is both what the system says of the ground around a sheet and the app's word for turning something down: no reason excuses it for all pages.

## Settled, and written nowhere else

- In Arabic amounts and points rise with the reading, from the right; only days and hours run from left to right. Three scales of the board had it wrong and were mended by the judge of `ms0`; every other place of the app that sets a mark from the left (19) and every painter that asks for no side (5) were read on 1 January, 02:20: they are days, hours, steps or plans, and right.
- An amount that was worked out at the rate of a day is shown with the places of its currency; one that somebody wrote down keeps its own (`amountSaid(isWorkedOut: true)` in the app, `amountOf(…, { isWorkedOut: true })` in `lib/strategy/know.js`).
- A page of a centre that is given a purpose on the web gets the same key in `mobile/lib/ui/screens/center/purposes.dart`; `purposes_test` holds both together.
- A new `usePanel('x')` or `useQuestion` with metrics wants its line in `lib/figureRights.js`.
- What all rows of a list have in common is said once under or over it and kept in the rows for a screen reader. The line under a name has the weight of text in every register of the law (`legal/NameCell`).
- A verdict: teal accepted, amber sent back, coral refused, grey not decided, a ring waits, lime the reader's own.
- What holds is full, what nobody approved is hatched; what comes in is violet, what goes out coral; a plan is a line across a column.
- `holds` of a window takes a condition and never a bare word. A window names the thing it approves, ends or takes back. A name that ends in a stop closes its sentence once (`interpolate`, `Strings.call`).
- Both dictionaries write the two strokes after the alif (قراراً).
- Time runs from left to right in both languages, everything else with the reading.
- In the app, days in a picker end at `Formats.toBusiness(DateTime.now())`.
- `SHOT_TAP` of `mobile/test/live_pages.dart` knows `wait:8` between two presses.
- The invented world (`tools/screens/demo`, `tools/v7/world`, `tools/screens/proof/world.sh`, `backend/database`) is not changed: the release before is kept under its mark in `ci.yml`.
- Rows are held apart by their own room, and the one line of a list stands under its head: no line between one row and the next, in the web and in the app.
- A figure on a lead is the same count as before. An act may stand at one more place than before and never at one less; such places are listed in `FOR_THE_REPORT.md`.
- A page of the app may read an address that the web's page of the same thing already read before, by the same rights, and stands whole without it. Nothing else is asked that was not asked before.
- A day within sixty days of today is written without its year, and so is one of the same year within three hundred (`Formats.goesWithoutYear`, `formatDay`). Since the turn of the year the clock of the tests says 2027: a test that names a day works its words out.

**What no walk sees (1 January, 03:45).** On the fourth machine a hand that read the code of both releases side by side, state by state, found true losses on fourteen pages of `mw1` and `ma0` that neither the walk nor `hides.mjs` can find: an empty list, one row alone, one day alone, an act refused, never tested, a figure not known. `set/sayable.py phone` and `set/sayable.py web`, run in the root of a tree (with the key of a piece, as `set/sayable.py phone ml0 --beside`, or with names of pages), read both sources and print for each page every sentence it could say in the release before, in any state, and cannot say any more, with the line it stood on (770 lines on 180 pages of the app and 490 on 160 of the web on that day, half a minute each; `--beside` sets the lines round each sentence in both sources under it, `--reworded` lists what is said in other words). Every piece is closed only when somebody who did not build it has read its pages in that list and the two sources beside each other; what is lost goes back with a test of that state.

**Another company chosen (1 January, 03:00).** Two pages of messages in the app kept the messages of the company before under the name of the one chosen: the list hung on a GlobalKey that outlived the choice, and the reason over the question that was gone said "the walk stays with one company". Both are mended with tests; the second machine goes through every such key of the app. So: a question about a company, an office or a house that is asked no more after a press is never explained away (`set/other-company.py FILE…` prints them out of what `hides.mjs` wrote). Over the web `set/another.mjs --port=N --pages=FILE` chooses another company on every page that lets one choose, and with `--shown` other companies and other days over every page, and compares what stands there with the same page opened anew. On 1 January over all addresses: 219 choices of a company, an entity or an office on 217 pages, and 302 choices of other companies and other days on 152 pages; none kept what belonged to the one before.

## For the closing

1. **The proof of everything.** First a new value for the app's `TAKEN_DOWN` in `ci.yml` (`python3 set/taken-down.py` says it; `SecurityOfTheCenterTest` guards the file), so that the release before is walked once more by the finished walk; then `set/away.sh "everything phone/everything"`, every line judged, `node docs/design/coverage.mjs` with nothing open. One proof more as a guest. The reasons with `"what": "."` (`dashboard.dc0 enterprise.dn3 legal.ml0 settings.rh0 strategy.ds0 ds1 ds2`) are read by somebody else against the words of the web, and so are those of `workforce.dw0 dw2 dp0`.
2. Once more over the last head: the whole pipeline, `look/rights`, `look/speed`, `look/access look/room`, `look/films`, `device`, all 71 reports by address, both checks of the dictionaries (`set/unsaid.mjs`, `set/unsaid-phone.py`, and `set/blind.mjs` over what they name: what the invented world never showed; asked on 1 January at 01:10 UTC, when one meaning was given back and everything else was said in other words), what the app asks for (`set/calls.py`) and sends (`set/writes.mjs`), the nearly empty house (`set/empty.mjs`) with its log of faults, `set/raised.mjs`, `set/calm.mjs`, `set/sweep.mjs` at 1440 and 390, `set/look/refs.py`, `set/unnamed.py`, `set/leak.mjs`.
3. **The tests.** `python3 set/checks.py` lists what every test of the release before checks otherwise now; somebody who built none of it (`qa`) reads that list, and once more those changed after `08b07c30f` (31 December, 22:31 UTC). `python3 tools/release/tests_gone.py` says that no name is gone.
4. Marks of old clothes that name parts of the kit (the rose, the dial, the course, a table's rows, a way of cases) are settled once in `tools/screens/tour/clothes.mjs` or in those parts. `ResultCard`, `ReviewNote` and `OfficeApprovalRow` of the app are opened by no page: taken out, or excused in the register with the reason.
5. With the last change of the invented world: a project whose plan waits for approval and has an older version.
6. The owner's pages of before and after: `set/owner/README.txt` (61 pages of the web, 24 screens of the app, films). The user's guide: `look/guide`, every caption held against its new picture, and its line about the look being worked on taken out.
7. The report in Arabic out of `FOR_THE_REPORT.md`, with the mends of the server that wait for the owner's decision (`server-mends/` and the list there).
8. Then the owner's review. The owner's next task begins only after it.
