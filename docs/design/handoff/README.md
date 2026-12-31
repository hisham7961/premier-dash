# The redesign: where it stands, for whoever goes on

> **للمالك باختصار:** يُعاد تصميم كل صفحة وشاشة من جديد بالشكل الذي اخترته: «أسود وطباشير ولون» مع «المجرى الحي». العمل مقسّم إلى أجزاء، لكل جزء من يبنيه ومن يحكم عليه غيره، ولا تُعد المهمة منتهية قبل أن يثبت السجل أن كل سطح أُعيد التفكير فيه وصُوّر واختُبر وحُكم عليه. لا يُدمج شيء في main قبل مراجعتك وموافقتك.

Read `../OWNER_DIRECTIVE.md` (the owner's words, the last ones at its end), then `../SYSTEM.md` (binding) and `../COVERAGE.md` (when a surface is done, and how it is proven). What is done is counted by nobody by hand: `node docs/design/coverage.mjs` writes the register from the source and from `../coverage/done`.

## Where it stands (31 December 2026, 08:00 UTC)

**`LEAD.md` is the newest word: read it right after this page.** It says what was open when the work stopped, where its patches lie (`open/`), which proofs nobody has read, what is left of every piece and what the closing asks for.

The whole pipeline ran green over `cb296e5b` (run 52623336772, all fifteen jobs) and, as a milestone, over `ef80424a` (run
52657638921: two small things it named are put right and proven since). Nothing is in `main` and nothing is deployed.
Every new head has all tests of the web and of the app run over it on GitHub (`set/whole.py`), and no name of a test of the
release before is gone (`python3 tools/release/tests_gone.py`).

What has looked at the whole since: every sentence of both dictionaries is still said somewhere or its place is taken by another
(`set/unsaid.mjs`, `set/unsaid-phone.py`); every page is opened as each of twenty readers in both releases (`look/rights`); 270
addresses are opened in a house where little is written yet, before and now (`set/empty.mjs`), and in the full one for faults of
the page itself (`set/raised.mjs`): what each of them named is put right. All four are asked again at the end.

What was settled since for every page at once, and is told in `../SYSTEM.md` ("Head", the openings of a register, "All there is on
a page") and `BRIEF.md`:
- the company, the kept views, the state of the data, what the page is for and its acts have their places in the command bar, so
  at most one row stands between the bar and the first figure; the way back, what is told of a record and what can be done on it
  stand on one line;
- a register with nothing to draw has its count and its filters on one low black piece (`opening="band"`), and the corner of a
  record's head is as tall as what it says;
- where nothing is written yet, one sentence and the first act have the window, over an outline of what will stand there;
- a page lays out its first window first, and asks first for the figure its lead waits for (`layout/Later`, `useResource` with
  `immediate`, `after` of `usePanel`, `useQuestion`, `useRiver`);
- a window that ends, removes or settles something says on what (`about`).
- a page fills from its head down and nothing that can be read moves away: what stands under something that is coming waits for it
  (`composables/useFillsDown.js`), and what will stand in the command bar has its place there from the first moment (`InBar coming`);
- the code of a page is fetched beside the question who reads it, and from the press on a link.

| Piece | Pages | Stands |
|---|---|---|
| foundation (frame, drawings, registers, forms, office, phone kit) | | finished; what the judges name for all pages is mended in it as it comes |
| `dc0` `de0` `df0` `dg0` `dl0` `dl1` `dl2` `dl3` `dl4` `dn1` `dn2` `ds0` `ds1` `ds2` `dt0` `dw0` `dw1` `ma0` `mw1` | the first round | finished, judged by others, closed; what is left of each stands in `LEFT.md` |
| `dp0` what all pages share, papers and letters | | built, judged and mended twice; its last judge had begun |
| `dw2` costs, quality and memory of the workforce | 26 | built whole; its first judging had begun |
| `dn3` what people write about the connected companies | 29 | four parts of six are built, the fifth lies in `open/dn3.patch` |
| `ms0` the front rooms of the strategy, in the app | 28 | twenty-four have passed, four go back; `open/ms0.patch` |
| `ml2` rules, sources and what would happen if, in the app | 29 | twenty have passed, nine go back; `open/ml2.patch` |
| `ml3` borders and industries, in the app | 30 | two parts of four are built, the third lies in `open/ml3.patch` |
| `mb0` `mc0` `ml0` `ml1` `ml4` `ms1` `ms2` `mw0` `mw2` `mn0` `mn1` | | not begun; `pieces/KEY.md`; `set/waves.py` holds how each is cut |
| `rl0` what is left of the law | | workspace, risks and officer are built; the second part had begun |
| `rh0` `rs0` `rw0` `rn0` `rp0` what is left of each other centre once its pieces are closed | | not begun; `LEFT.md` holds the list of each, `pieces/_rest.md` how it is worked; `rs0` can begin, `rh0` once `dp0` is closed |

`FOR_THE_REPORT.md` holds what is to go into the last report to the owner, `server-mends/` two mends of the server that wait for the owner's word, `set/owner/` the pages of before and after, `set/look/` small scripts for a look at one page. `notes/KEY.md` is what each of them wrote down as they worked: what stands, what is left, what was settled, and how they look
at a page quickly. Whoever takes a piece up reads it first, and keeps it current. `node set/mine.mjs KEY` (from the root of a
tree) lists the lines of the register that are a piece's and still want words, a look or a judge.

**The machine does not come along**, and one command makes a new one ready: `SCRATCH=<scratchpad> bash docs/design/handoff/set/machine.sh KEY…` (three quarters of an hour, by itself; `SECOND.md` says more). Every account works on a machine of its own: `/tmp/premier-v4` with its trees, the
invented world and the pictures is made anew each time, and the pictures of earlier proofs are fetched from the artifacts of
the runs on GitHub. `docs/v7/RESUME_HERE.md` says how the folder is laid out, `tools/screens/README.md` how the world is made
(some forty minutes; `tools/screens/proof/world.sh` wants no Docker if PostgreSQL answers at 127.0.0.1), and `set/` holds the
scripts as they lie in `/tmp/premier-v4/tools`. The world's database is copied to `pd_dcover`, which every tree's `pd_KEY` is
made from; `tmp/design/pairs/proof.json` and `tmp/design/away/proof.json` name it with the tokens of its people and the hour
it is there.

**What to do next, in this order**
1. Take up what is open in the table above, each in a tree of its own (`set/fresh.sh KEY`), from `notes/KEY.md`; have every piece judged by somebody who did not build it (`JUDGE.md`); then begin the others (`START.md`, `pieces/KEY.md`), the web of a centre before its phone. At most twelve at once over all machines (`SECOND.md`). `set/wave.py` writes the workflow for the pieces and lanes it is given; `set/design-wave.js` is what it writes from: build, judge, mend, judge again, finish, each in a short part with a context of its own.
2. Run the whole pipeline again after a wave and mend what it names:
   `gh api -X POST repos/hisham7961/premier-dash/actions/workflows/ci.yml/dispatches -f ref=claude/optimistic-ramanujan-uwm3kg -f 'inputs[only]=everything'`
3. "After the pieces" below. The owner looks and approves before anything goes into `main`; deploying needs the owner's own word.

**Known and open.** What is left for the last round stands in `LEFT.md`. `EachCompany` on a phone and the two columns on tablets are written into the pieces they belong to (`ml0`, `ms0`, `mw0`, `mn0`), `/admin/integrations` on the phone into `dt0`. The app is walked through on Android's emulator and on Apple's simulator (`only=proof`, `pages=device`); a telephone in the hand is the owner's last step. The blocks that stand half empty are told to each piece by name (`set/rooms.mjs`). `foundation/asks/` holds what the foundation asked for.

**What looks at the whole.** Each is asked on GitHub with `-f 'inputs[only]=proof' -f 'inputs[pages]=…'` and brings its pictures and tables back with `set/told.sh RUN`:

| `pages=` | What it does | Script |
|---|---|---|
| `CENTER:^(a\|b)$`, `phone/CENTER:^(…)$` | the proof of these pages: what they say and do before and after, faults, what is left of the old clothes | `set/proof.sh KEY 'SPECS'`, `tools/screens/prove.mjs` |
| `everything phone/everything` | the proof of all, in parts of half an hour | `set/away.sh` |
| `look/speed` | bytes, first and largest paint, before and after, on a desk and on a slow telephone | `tools/screens/speed.mjs` |
| `look/access` | axe over every page, in two corners | `tools/screens/access.mjs` |
| `look/films` | the same way walked before and after, filmed | `tools/screens/film.mjs`, `mobile/test/film.dart` |
| `look/room` | how much of each block holds nothing, how far down the first figure stands | `tools/screens/room.mjs` |
| `look/guide` | the pictures of the user's guide | `tools/screens/guide.mjs`, `guide.json` |
| `device` | the app driven on Android's emulator and Apple's simulator, with its frame times | `tools/screens/device`, `mobile/test/device.dart` |

The machine's paths in these papers (`/tmp/premier-v4`, the invented world, the pictures) do not exist elsewhere: `docs/v7/RESUME_HERE.md` says how the folder is laid out, and `tools/screens/README.md` how the invented world is made.

**The branch.** `claude/premier-design-system`, kept on GitHub as `claude/optimistic-ramanujan-uwm3kg`. It holds everything of V7 and goes into `main` only on the owner's own word, after a review.

**The pieces.** `BRIEF.md` is the one page every builder and judge reads first (`WAVE.md`, `COMMON.md`, `START.md` and `JUDGE.md` tell the same at length), `pieces/KEY.md` holds the pages of one piece with what they are asked and what to watch. A piece is built in a tree of its own, judged by somebody else with the pictures in hand, mended, and judged again.

| Pieces | What | Base |
|---|---|---|
| `dl0` `ds0` `dw0` `dt0` `de0` `dg0` | the front rooms of the law, the strategy and the workforce; settings; the entrance, the assistant and the notices; sales, customers, stock, supply and forecasts | the design branch |
| `dl1`–`dl4`, `ds1`–`ds2`, `dw1`–`dw2` | the rest of the law, the strategy and the workforce | the piece `…0` of the centre, joined |
| `dn1`–`dn3` | the connected companies | the design branch |
| `df0`, `dc0`, `dp0` | finance and treasury; the dashboard and the closing; the shared parts, papers and letters | the design branch |
| `ma0`, `mb0`, `mc0` | the app: the dashboard, finance and treasury; trade, the assistant and the way in; settings and the closing | the design branch, `ma0` first |
| `ml0`–`ml4`, `ms0`–`ms2`, `mw0`–`mw2`, `mn0`–`mn1` | the app: the law, the strategy, the workforce, the connected companies | the design branch with `ma0` |

`../coverage/done/CENTER.KEY.json` says which pages of a piece have their line, and `judged` in it that another has passed them.

**The machine.** `set/` holds the scripts as they lie in `/tmp/premier-v4/tools`, and `set/README.md` says which one is for what; how that folder is laid out is in `docs/v7/RESUME_HERE.md`. A page is looked at without a build: `dev.sh KEY PORT` serves a tree from its source and `snap.mjs` takes its pictures in seconds, `phone.sh` keeps the app of a tree up and draws any screen in four seconds, `before.sh` keeps the release before on port 8400 beside them. Where there is no Docker, `PATH=…/set/shims:$PATH DATABASE=here` lets `world.sh` speak to the PostgreSQL of the machine.

**After the pieces.** The proof of everything (`away.sh "everything phone/everything"`), every line judged, `node docs/design/coverage.mjs` with nothing open; the pictures of before and after for the owner; the pictures of the user's guide taken anew; the report in Arabic; then the owner's review.
