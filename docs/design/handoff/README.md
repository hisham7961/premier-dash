# The redesign: where it stands, for whoever goes on

> **للمالك باختصار:** يُعاد تصميم كل صفحة وشاشة من جديد بهوية «غرفة القيادة» وحدها. العمل مقسّم إلى أجزاء، لكل جزء من يبنيه ومن يحكم عليه غيره، ولا تُعد المهمة منتهية قبل أن يثبت السجل أن كل سطح أُعيد التفكير فيه وصُوّر واختُبر وحُكم عليه. لا يُدمج شيء في main قبل مراجعتك وموافقتك.

Read `../OWNER_DIRECTIVE.md` (the owner's words, the last ones at its end), then `../SYSTEM.md` (the Control Room alone, binding) and `../COVERAGE.md` (when a surface is done, and how it is proven). What is done is counted by nobody by hand: `node docs/design/coverage.mjs` writes the register from the source and from `../coverage/done`.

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
