# The redesign: where it stands, for whoever goes on

> **للمالك باختصار:** أُعيد تصميم كل صفحات الويب (428) وكل شاشات التطبيق (455) بالشكل الذي اخترته: «أسود وطباشير ولون» مع «المجرى الحي»، وحكم عليها من لم يبنها. بقيت قراءة ثانية لبعضها بجانب النسخة السابقة حتى لا يضيع معنى أو زر، ثم الختام والتقرير ومراجعتك. لا يُدمج شيء في main ولا يُنشر قبل موافقتك.

Written anew on 2 January 2027, when the work went over to new machines. Nothing here needs a conversation or a machine of before: what is known is in this repository, and what is not in it is made anew by one command.

**Read in this order**

1. This page.
2. `LEAD.md`, the newest word: what is left, in which order, how it is led and how a proof is read.
3. `../OWNER_DIRECTIVE.md`, the owner's words; the last ones, at its end, bind.
4. `../SYSTEM.md` (the look, binding) and `../COVERAGE.md` (when a surface is done, and how it is proven).
5. When a question leads there: `LEFT.md` (what is left, piece by piece), `READING.md` (how a page is read state by state), `BRIEF.md` (the one page every builder and judge reads first), `SECOND.md` (several machines, one branch), `FOR_THE_REPORT.md` (what the owner is told at the end), `notes/KEY.md` (what each piece wrote down as it worked), `set/README.md` (which script is for what).

## Where it stands (2 January 2027)

- All 428 pages of the web and all 455 screens of the app are thought anew. All but one were judged by somebody who did not build them: `/what-if` was sent back twice by its judge and is still to be mended. `python3 /tmp/premier-v4/tools/howfar.py` counts it.
- Everything is joined on the one branch. No other branch, no patch and no machine holds anything that is not here. Nothing is in `main`, nothing is deployed, and no pull request is open.
- **The proof of everything** (every page and screen in both releases, in every window, language and reader) was made on 1 January, and the later proofs of pages are laid over it. What no reason explains yet stands in `unexplained/`, one file for each centre of the web and of the app. That is the work list of the next days; `unexplained/README.md` says how such a list is read.
- **The whole pipeline**: `LEAD.md`, "Where everything rests", says over which commit it passed last.

## The first hour on a new machine

**First, whether this session may write:** `gh api repos/hisham7961/premier-dash --jq .permissions.push` says `true`. If it does not, nothing else is begun, and the owner is told that the GitHub account behind this session needs the right to write to this repository, and the Claude app its place on it.

The machines of before do not come along. Whoever goes on makes one of their own with one command:

```bash
cd /home/user/premier-dash && git fetch origin claude/optimistic-ramanujan-uwm3kg && git checkout -B claude/optimistic-ramanujan-uwm3kg FETCH_HEAD
```

```bash
SCRATCH=<the scratchpad of this session> setsid nohup bash docs/design/handoff/set/machine.sh qa0 rl0 mn0 > /tmp/machine.log 2>&1 &
```

- `qa0` is the tree of whoever leads, the other names are the pieces that are taken up first. It runs by itself for about three quarters of an hour; after five minutes the trees can be read and written in. Its last word in `/tmp/premier-v4/tmp/machine/up.log` is `READY`, or `NOT READY` with the part that failed; after `NOT READY` it is run again and leaves alone what stands. It wants GitHub, the packages of Ubuntu, PHP, Node and Dart, and `storage.googleapis.com` for Flutter.
- Two files it cannot make: `/tmp/premier-v4/attribution.txt` (the lines a commit of this session ends with) and `/tmp/premier-v4/private-words.txt` (words that must never be in this public repository, one to a line: the owner's first message names them; where it does not, the owner is asked). Without the second nothing is sent: `dship.sh` refuses.
- A container that rested keeps its files and none of its programs: `bash /tmp/premier-v4/tools/wake.sh`, and never `machine.sh` once it has said `READY`.
- **As soon as the trees stand, and in any case before 6 January, 07:00 UTC, fetch what the proofs said**, with the one command in `unexplained/README.md` (1.3 GB without pictures; some ten minutes with the lists). Without it no list can be written anew and no reason tried: GitHub throws the proof of everything away on that day, and a new one takes six hours.
- The first thing that is joined goes out early and is small (one line in `LEAD.md`, "Where everything rests": who leads since when), so that a right that is missing shows at once and not after a day's work. If GitHub refuses it although the line above said `true`, this session stands on another branch: the owner opens it anew on `claude/optimistic-ramanujan-uwm3kg` (or a session opens it, `outcome_branch` in `SECOND.md`). Right after it one short run is asked for (`-f 'inputs[only]=frontend'`), which shows whether this session may start runs.
- Meanwhile read on. Pictures are not fetched for everything (33 GB): a page is looked at on this machine in both releases, or `set/away.sh 'legal:^legal\.officer$'` asks for it alone and brings them.

**What to do then** stands in `LEAD.md`, "The order from here".

## What does not change

No calculation, definition, right, company boundary, address or answer of the server changes, and no PHP but the templates of papers and letters; every function and every meaning a page has stays, and every button does what it did. No test is weakened, skipped or taken out. The repository is public: invented data only, no names of people or of the owner's companies, no keys. Each piece is judged by somebody who did not build it. Nothing goes into `main`, nothing is deployed and no pull request is opened without the owner's own word. Reports to the owner are in Arabic and short, and routine technical matters are not asked about.

## How it is laid out

**The branch.** `claude/premier-design-system` on the machine, kept on GitHub as `claude/optimistic-ramanujan-uwm3kg`. It holds everything of V7 and goes into `main` only on the owner's own word, after a review. All push to it by `set/proof.sh` and `set/dship.sh`; nobody pushes with force.

**The machine.** `/tmp/premier-v4`: `wt/design` (where everything is joined, always clean), `wt/before` (the release before, `BEFORE` in `ci.yml`), `wt/KEY` (one tree and one database for each piece), `tools/` (what lies in `set/`), `tmp/design/` (what proofs brought). The invented world is made anew on each (`tools/screens/proof/world.sh`). A page is looked at without a build: `dev.sh KEY PORT` serves a tree from its source and `snap.mjs` takes its pictures in seconds, `phone.sh` keeps the app of a tree up and draws any screen in four seconds, `before.sh` keeps the release before on port 8400 beside them.

**The pieces.** `pieces/KEY.md` holds the pages of one piece with what they are asked and what to watch, `../coverage/done/CENTRE.KEY.json` what was written about each, `../coverage/known/CENTRE.KEY.json` the reasons for what moved. `node set/mine.mjs KEY`, in the root of a tree, lists the lines of the register that still want words, a look or a judge.

| Pieces | What |
|---|---|
| `dl0` `ds0` `dw0` `dt0` `de0` `dg0` | web: the front rooms of the law, the strategy and the workforce; settings; the entrance, the assistant and the notices; sales, customers, stock, supply and forecasts |
| `dl1`–`dl4`, `ds1`–`ds2`, `dw1`–`dw2` | web: the rest of the law, the strategy and the workforce |
| `dn1`–`dn3`, `df0`, `dc0`, `dp0` | web: the connected companies; finance and treasury; the dashboard and the closing; the shared parts, papers and letters |
| `rl0` `rl1` `rs0` `rw0` `rn0` `rh0` | web, the last round over each centre: the law in two halves, the strategy, the workforce, the connected companies, home with finance, trade and settings |
| `ma0` `mb0` `mc0` `mc1` | app: the dashboard, finance and treasury; trade, the assistant and the way in; settings; the closing of the books |
| `ml0`–`ml4`, `ms0`–`ms3`, `mw0`–`mw2`, `mn0`–`mn2` | app: the law, the strategy, the workforce, the connected companies |
| `rp0` | app, the last round over the shared parts |

**What looks at the whole.** Each is asked on GitHub with `gh api -X POST repos/hisham7961/premier-dash/actions/workflows/ci.yml/dispatches -f ref=claude/optimistic-ramanujan-uwm3kg -f 'inputs[only]=proof' -f 'inputs[pages]=…'` What a proof says comes back with `set/told.sh RUN`, its pictures with `set/away.sh --run RUN` (only for a proof of few pages); what a look or the telephones left, with `set/bring.sh RUN` (the names of all pieces) and `set/bring.sh RUN 'look-access'` (these pieces). GitHub keeps all of it for five days. The whole pipeline is `-f 'inputs[only]=everything'`.

| `pages=` | What it does | Script |
|---|---|---|
| `CENTRE:^(a\|b)$`, `phone/CENTRE:^(…)$` | the proof of these pages: what they say and do before and after, faults, what is left of the old clothes. The name of a page is written whole (`workforce:^workforce\.(day\|ask)$`), or the run ends before it begins | `set/proof.sh KEY 'SPECS'`, `tools/screens/prove.mjs` |
| `everything phone/everything` | the proof of all, in parts of half an hour, six hours together; `set/unexplained.sh RUN` fetches what it said and makes the lists of it; never `set/away.sh`, which would bring 25 GB of pictures | `ci.yml` |
| `look/speed` | bytes, first and largest paint, before and after, on a desk and on a slow telephone | `tools/screens/speed.mjs` |
| `look/access` | axe over every page, in two corners | `tools/screens/access.mjs` |
| `look/rights` | every page as each of some twenty-six readers, in both releases | `tools/screens/rights.mjs` |
| `look/films` | the same way walked before and after, filmed | `tools/screens/film.mjs`, `mobile/test/film.dart` |
| `look/room` | how much of each block holds nothing, how far down the first figure stands | `tools/screens/room.mjs` |
| `look/guide` | the pictures of the user's guide | `tools/screens/guide.mjs`, `guide.json` |
| `device` | the app driven on Android's emulator and Apple's simulator, with its frame times | `tools/screens/device`, `mobile/test/device.dart` |
