# The redesign: where it stands, for whoever goes on

> **للمالك باختصار:** يُعاد تصميم كل صفحة وشاشة من جديد بالشكل الذي اخترته: «أسود وطباشير ولون» مع «المجرى الحي». العمل مقسّم إلى أجزاء، لكل جزء من يبنيه ومن يحكم عليه غيره، ولا تُعد المهمة منتهية قبل أن يثبت السجل أن كل سطح أُعيد التفكير فيه وصُوّر واختُبر وحُكم عليه. لا يُدمج شيء في main قبل مراجعتك وموافقتك.

Read `../OWNER_DIRECTIVE.md` (the owner's words, the last ones at its end), then `../SYSTEM.md` (binding) and `../COVERAGE.md` (when a surface is done, and how it is proven). What is done is counted by nobody by hand: `node docs/design/coverage.mjs` writes the register from the source and from `../coverage/done`.

## Where it stood when the first account stopped (29 December 2026, 06:20 UTC)

The builders were stopped in the middle by the limit of the account. All they had, open work too, is joined in this branch ("Open work of KEY, kept as it stood"). Nothing is lost, and nothing is in `main` or deployed. V7 is finished and merged.

**The look** is settled: "black, chalk and colour" joined with "the living current" (`foundation/FUSION.md`, `../SYSTEM.md`). Where an older brief says "the Control Room alone", SYSTEM.md holds.

| Piece | Pages | Stands |
|---|---|---|
| foundation (frame, drawings, registers, forms, office, phone kit) | | finished and mended |
| `dl1` taxes and filings | 29 | finished, judged; ten pages its judge changed much want a second look |
| `df0` finance, group, treasury | 22 | built; judging had begun |
| `ds1` brands, rivals, presence | 28 | built, last mending open (Latin commas in Arabic lines, the counting rule on accountability); not judged |
| `dw1` academy, studio, skills, rooms | 24 | built, dialogs being gone through; not judged |
| `dn1` nine enterprise areas | 13, 102 views | built, last proof to be read; not judged |
| `dc0` dashboard tools, closing, audit | 20 | built, no lines in `done/` yet, reasons to be written; not judged |
| `dl3` companies, papers, contracts | 23 | in large part built, no lines in `done/` yet; not judged |
| `dl2` rules and what keeps them | 32 | begun: sources, rules, places |
| `ma0` phone, everyday screens | 32 | in large part built, the group's screens and the lines in `done/` open |
| `dl0` `ds0` `dw0` `dt0` `de0` `dg0` | | built in the first round and given the new look by the foundation; to be judged against it |
| `dl4` `ds2` `dw2` `dn2` `dn3` `dp0`, `mb0` `mc0` `ml0`-`ml4` `ms0`-`ms2` `mw0`-`mw2` `mn0` `mn1` | | not begun |

**The look in pictures** lies in `pictures/`: open them before building or judging a page.

**What to do next, in this order**
1. Mend what the whole pipeline names (run 52463605703 over `0f31c98df`; the open work was joined unproven, so most of it is unfinished work), then run it again: `gh api -X POST repos/hisham7961/premier-dash/actions/workflows/ci.yml/dispatches -f ref=claude/optimistic-ramanujan-uwm3kg -f 'inputs[only]=everything'`.
   - Web, a fault a reader meets: `pages/DashboardPage.vue` calls `unavailableText` without bringing it in from `lib/metric.js` (`names.test.mjs`).
   - Web: `pages/PaymentsPage.vue` asks the engine and also builds from `filters.query`; look whether the question to the engine carries the tax presentation, `analyticsQuery` (`stores/filters.test.mjs`).
   - Web, `dl2` begun: four tests of `pages/legal/sourcePages.test.mjs`; own numbers in `LawSeal`, `RuleLines`, `WatchLanes`; `LawGrid` as a table of its own; `LawSeal` as a drawing of its own.
   - Web, small: the example in the comment of `components/records/JournalSides.vue` states a number of decimals (`moneyPrecision.test.mjs`).
   - Phone: `company_chip_test` (the scope control opens on the period), `data_quality_test` (two: from a dashboard panel to its screen), `strategy_office_test` (a dashboard draws that panel).
   - Server: `TextRecognitionTest::a_program_is_given_no_key_of_ours…` failed on GitHub for the second time in the same group (part 2 of 8) and passes alone. It is not chance: seek what stands beside it there. Never skip or weaken it, it guards our keys.
   - Parts 1 and 5 of the server's tests were still running when this was written: read them.
2. Finish the pieces marked open, then have each judged by somebody else (`JUDGE.md`), then begin the others (`START.md`, `pieces/KEY.md`). At most eight at once.
3. "After the pieces" below. The owner looks and approves before anything goes into `main`; deploying needs the owner's own word.

**Known and open.** Not yet settled: the "frame: round every page" findings of the tour; SideNav's contrast is measured while its mark still moves; `EachCompany` is an old table on phones; `/admin/integrations` is weak on the phone; four centres stand in one column on tablets; the look of the office was shown to the owner before and after, and they have not objected; nothing was tried on a real device. `foundation/asks/` holds what the foundation asked for.

The machine's paths in these papers (`/tmp/premier-v4`, the invented world, the pictures) do not exist elsewhere: `docs/v7/RESUME_HERE.md` says how the folder is laid out, and `tools/screens/README.md` how the invented world is made.

**The branch.** `claude/premier-design-system`, kept on GitHub as `claude/optimistic-ramanujan-uwm3kg`. It holds everything of V7 and goes into `main` only on the owner's own word, after a review.

**The pieces.** `WAVE.md` is what every builder and judge reads first, `COMMON.md` the rules of the house, `pieces/KEY.md` the pages of one piece with what they are asked and what to watch. A piece is built in a tree of its own, judged by somebody else with the pictures in hand, mended, and judged again.

| Pieces | What | Base |
|---|---|---|
| `dl0` `ds0` `dw0` `dt0` `de0` `dg0` | the front rooms of the law, the strategy and the workforce; settings; the entrance, the assistant and the notices; sales, customers, stock, supply and forecasts | the design branch |
| `dl1`–`dl4`, `ds1`–`ds2`, `dw1`–`dw2` | the rest of the law, the strategy and the workforce | the piece `…0` of the centre, joined |
| `dn1`–`dn3` | the connected companies | the design branch |
| `df0`, `dc0`, `dp0` | finance and treasury; the dashboard and the closing; the shared parts, papers and letters | the design branch |
| `ma0`, `mb0`, `mc0` | the app: the dashboard, finance and treasury; trade, the assistant and the way in; settings and the closing | the design branch, `ma0` first |
| `ml0`–`ml4`, `ms0`–`ms2`, `mw0`–`mw2`, `mn0`–`mn1` | the app: the law, the strategy, the workforce, the connected companies | the design branch with `ma0` |

`../coverage/done/CENTER.KEY.json` says which pages of a piece have their line, and `judged` in it that another has passed them.

**The machine.** `set/` holds the scripts as they lie in `/tmp/premier-v4/tools`; how that folder is laid out is in `docs/v7/RESUME_HERE.md`. `mkdesign.sh KEY [BASE]` makes a tree with the invented world, `join.sh KEY…` takes what a piece has committed into the design branch, `dship.sh` pushes, `away.sh "PAGES"` has pages proven on GitHub's machines and brings pictures and findings back, `loud.sh` lets three heavy things run at once and tells a builder once what lies in `/tmp/premier-v4/tmp/machine/notes/KEY.txt`. `design-pieces.js` is the workflow that builds, judges and mends: `{at_once, pieces: [{key, center, base, title, phone, say}]}`.

**After the pieces.** The proof of everything (`away.sh "everything phone/everything"`), every line judged, `node docs/design/coverage.mjs` with nothing open; the pictures of before and after for the owner; the pictures of the user's guide taken anew; the report in Arabic; then the owner's review.
