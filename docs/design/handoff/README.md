# The redesign: where it stands, for whoever goes on

> **للمالك باختصار:** يُعاد تصميم كل صفحة وشاشة من جديد بالشكل الذي اخترته: «أسود وطباشير ولون» مع «المجرى الحي». العمل مقسّم إلى أجزاء، لكل جزء من يبنيه ومن يحكم عليه غيره، ولا تُعد المهمة منتهية قبل أن يثبت السجل أن كل سطح أُعيد التفكير فيه وصُوّر واختُبر وحُكم عليه. لا يُدمج شيء في main قبل مراجعتك وموافقتك.

Read `../OWNER_DIRECTIVE.md` (the owner's words, the last ones at its end), then `../SYSTEM.md` (binding) and `../COVERAGE.md` (when a surface is done, and how it is proven). What is done is counted by nobody by hand: `node docs/design/coverage.mjs` writes the register from the source and from `../coverage/done`.

## Where it stands (29 December 2026, 13:20 UTC)

The whole pipeline is green over `2206aa11` (run 52517531750: web, phone, Android bundle, the image of the deployment, the
secrets, the advisories and all eight parts of the server's tests). Nothing is in `main` and nothing is deployed.

What was mended for it, over what the earlier account left: the reader's fault on the main dashboard; the question to the
engine of the payments page; the four tests of the sources page and the drawings of the law (`LawSeal` is now the shared
`components/marks/Seal.vue`); the example in the comment of the journal's sides; three tests of the phone (the scope control,
the way from a panel of the dashboard to its screen); the recognition of scanned papers, which gave nothing back while the
process that asked held more memory than a program may have (`BoundedProgram` bounds the child alone now, through `prlimit`,
and the image carries `util-linux-misc` for it); and a test that looked for a short figure which the name of a made-up person
spelled by chance in a long run.

Settled with the owner's last word (28 December, 21:43): the drawing of a flow, a statement ruled like a ledger and a heading
that says the finding serve a page where it has a question for them, so none of them keeps a line of the register open; they
are still counted for whoever judges (`docs/design/COVERAGE.md`, `coverage/borrowed.md`).

| Piece | Pages | Stands |
|---|---|---|
| foundation (frame, drawings, registers, forms, office, phone kit) | | finished and mended |
| `dl1` taxes and filings | 29 | finished, judged; ten pages its judge changed much want a second look |
| `dl2` rules, controls, what would happen if | 32 | taken up again on 29 December; `notes/dl2.md` says how far |
| `dl3` companies, papers, contracts | 23 | taken up again; `notes/dl3.md` |
| `dc0` dashboard tools, closing, audit | 20 | all twenty looked at and mended on 29 December; `notes/dc0.md` |
| `ds1` brands, rivals, presence | 28 | last mending taken up again; `notes/ds1.md` |
| `dw1` academy, studio, skills, rooms | 24 | the dialogs taken up again; `notes/dw1.md` |
| `dn1` nine enterprise areas | 13, 102 views | the last proof read and mended; `notes/dn1.md` |
| `df0` finance, group, treasury | 22 | built; its judging was begun anew on 29 December by somebody else |
| `ma0` phone, everyday screens | 32 | taken up again; `notes/ma0.md` |
| `dl0` `ds0` `dw0` `dt0` `de0` `dg0` | | built in the first round and given the new look by the foundation; to be judged against it |
| `dl4` `ds2` `dw2` `dn2` `dn3` `dp0`, `mb0` `mc0` `ml0`-`ml4` `ms0`-`ms2` `mw0`-`mw2` `mn0` `mn1` | | not begun |

`notes/KEY.md` is what each of them wrote down as they worked: what stands, what is left, what was settled, and how they look
at a page quickly. Whoever takes a piece up reads it first, and keeps it current.

**The machine does not come along.** Every account works on a machine of its own: `/tmp/premier-v4` with its trees, the
invented world and the pictures is made anew each time, and the pictures of earlier proofs are fetched from the artifacts of
the runs on GitHub. `docs/v7/RESUME_HERE.md` says how the folder is laid out, `tools/screens/README.md` how the world is made
(some forty minutes; `tools/screens/proof/world.sh` wants no Docker if PostgreSQL answers at 127.0.0.1), and `set/` holds the
scripts as they lie in `/tmp/premier-v4/tools`. The world's database is copied to `pd_dcover`, which every tree's `pd_KEY` is
made from; `tmp/design/pairs/proof.json` and `tmp/design/away/proof.json` name it with the tokens of its people and the hour
it is there.

**Begin with this.** The branch has gone a hundred commits past the head the pipeline last ran green over (`2206aa11`): the
pieces of 29 December are joined on top of it and were proven page by page, not as a whole. So the first thing whoever comes
next does is run the whole pipeline over the head as it stands and mend what it names.

**What to do next, in this order**
1. Take up the pieces of the table above that are open, each in a tree of its own (`set/mkdesign.sh KEY`), from `notes/KEY.md`; then have each judged by somebody who did not build it (`JUDGE.md`), and begin the others (`START.md`, `pieces/KEY.md`). At most eight at once. Whoever leads keeps the register and the pictures, and runs the whole pipeline again after a joining:
   `gh api -X POST repos/hisham7961/premier-dash/actions/workflows/ci.yml/dispatches -f ref=claude/optimistic-ramanujan-uwm3kg -f 'inputs[only]=everything'`
2. "After the pieces" below. The owner looks and approves before anything goes into `main`; deploying needs the owner's own word.

**Known and open.** Not yet settled: the "frame: round every page" findings of the tour; SideNav's contrast is measured while its mark still moves; `EachCompany` is an old table on phones; `/admin/integrations` is weak on the phone; four centres stand in one column on tablets; the look of the office was shown to the owner before and after, and they have not objected; nothing was tried on a real device. `foundation/asks/` holds what the foundation asked for.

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

**The machine.** `set/` holds the scripts as they lie in `/tmp/premier-v4/tools`; how that folder is laid out is in `docs/v7/RESUME_HERE.md`. `mkdesign.sh KEY [BASE]` makes a tree with the invented world, `join.sh KEY…` takes what a piece has committed into the design branch, `dship.sh` pushes, `away.sh "PAGES"` has pages proven on GitHub's machines and brings pictures and findings back, `loud.sh` lets three heavy things run at once and tells a builder once what lies in `/tmp/premier-v4/tmp/machine/notes/KEY.txt`. `design-pieces.js` is the workflow that builds, judges and mends: `{at_once, pieces: [{key, center, base, title, phone, say}]}`; `design-piece.js` does one piece in short parts, which costs less than one long one. A page is looked at without a build: `dev.sh KEY PORT` serves a tree from its source and `snap.mjs` takes its pictures in seconds (`--sheet` lays them on one), `phone.sh` keeps the app of a tree up and draws any screen in four seconds, `before.sh` keeps the release before on port 8400 beside them. `line.mjs` shows what a line of the register needs and writes the words into it, `told.sh RUN` fetches what a proof said without its pictures, `left.py` says it once for all windows. Where there is no Docker, `PATH=…/set/shims:$PATH DATABASE=here` lets `world.sh` speak to the PostgreSQL of the machine.

**After the pieces.** The proof of everything (`away.sh "everything phone/everything"`), every line judged, `node docs/design/coverage.mjs` with nothing open; the pictures of before and after for the owner; the pictures of the user's guide taken anew; the report in Arabic; then the owner's review.
