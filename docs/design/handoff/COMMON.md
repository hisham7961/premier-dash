# For everybody who works on the new design

Read once: `docs/design/SYSTEM.md` (binding), `docs/design/AUDIT.md`, `docs/design/COMPONENTS.md`, `docs/design/LIBRARIES.md` (sections on what is recommended), the direction chosen (`docs/design/directions/b`, and for registers and statements `a`, for flows and headlines `c`; look at them: `node shoot.mjs b OUT`), `design/tokens.json`. The prototypes show the look; their code is not copied blindly into the product.

Never changed: calculations, definitions, permissions, isolation of companies, Odoo, addresses and answers of the server, translations' meaning, any function or anything a page says. PHP is touched only for serving fonts or the shell view. No library beyond those named to you. Nothing from another server at run time.

Arabic first and right to left; English beside it; dark and light; keyboard; reduced motion; text 4.5:1. Look at what you made in the browser or by Flutter's renderer and be severe; a green test says nothing about beauty.

The product's tests stay green and none is weakened. A test that holds an old look (a colour, a class, a size) is changed to hold the new rule, never deleted without a new one in its place. No fault is named in commit messages or documents: say what holds now. The repository is public: invented data only, no keys, no private information, no model names.

The machine has 4 processors for six people. One heavy command at a time, under two minutes or in the background, nothing left running; web tests: only the files your change touches while you work, the whole suite once at the end in three parts one after another. Print little. No agents of your own. Commit often on your own branch with messages ending in the lines of /tmp/premier-v4/attribution.txt. Push nothing. Every now and then `git merge --no-edit claude/premier-design-system` takes in what others joined.

Two engineers still change V7 (branches wt/crew: workforce studio pages, and wt/upgrade: no interface). Rewriting by script must be repeatable (keep the script in `design/`), because their files are taken in later.

**The owner's binding order of 28 December 2026:** a deep redesign of every surface, not new clothes on the old layout: order of the content, what leads, the way through, how data are shown and handled, down to the last dialog and state, web, iOS and Android. `docs/design/COVERAGE.md` (branch claude/premier-design-system) says when a surface is finished. So shared parts must make other layouts possible and easy: the covers that keep old pages standing are a bridge, and each has a new part beside it that the redesigned page uses directly.

**The foundation stands** (28 December, on `claude/premier-design-system`): tokens, fonts served by ourselves, icons, the figure cell, the frame (dock, command bar, one row of pages, the map), surfaces, sheets, states, tabs, dialogs, tables, filter bar, the chart kit (`components/charts`, `docs/design/CHARTS.md`) and the motion kit (`lib/motion.js`). `docs/design/PROGRESS.md` holds the measures and, in "The name to use", the new part for every old one. Run `npm install` after merging. A page that is redesigned uses the new parts directly; the old names stay only so that pages not yet redesigned still stand.

**The pilot centre is done** (finance, treasury, dashboard; `docs/design/pages/finance.md` says how each page was rethought, `docs/design/PROGRESS.md` what was measured). Read that file before you start: it is the pattern for every centre. What it settled: a page leads with one instrument and the finding in words, not with a band of equal tiles; bands of figures become one statement or one drawing whose lines keep every figure; walls of prose become one line with the rest a press away; what changes the meaning of the figures moves into the scope row of the frame; what waits for somebody is ranked by weight and stands on the signal. Build from the shared parts alone; what is missing you add there and write into PROGRESS.md.

## Two rules the lead settled on 28 December, binding on everyone

1. **A minus sign is not bad news.** `ui/FigureText` colours nothing by itself any more. A figure takes a colour only where
   the page says what the colour means: `tone="out"` for money that left, `tone="in"` for money that came, `tone="danger"`
   for a figure that is itself bad news (now `--critical`). On every page you redesign, look at each money figure that can
   go negative and decide: direction, bad news, or neither. Most are neither.
2. **The mark of a state is a mark, not a badge.** `StateBlock` sets no disc and no tint behind its icon.

`@lucide/vue` is now installed in the node_modules that every tree shares, so the drawings' tests run everywhere
(`node --test "resources/js/components/**/*.test.mjs"`: 277 pass). If a test says it cannot find a package, say so rather
than working round it.

## 28 December: the Control Room alone (binding, above everything written before it)

The owner settled the direction a second time, in their own words: **ب. غرفة القيادة اعتمده وحده**. Three things this
work had borrowed from the other two directions are out, wherever they stand, and a surface that still carries one is not
finished:

1. **No ruled paper of a ledger inside a sheet.** A register, statement, record or legal paper is a **panel**: space and
   alignment hold the rows apart, one hairline under the head that stays while the rows run under it, figures aligned at
   the point, the naming column keeping the start, no box inside a box.
2. **No drawing of a flow** — no river of money, no bands as thick as what they carry. In their place the columns of the
   days with the running total stepped over them, or a waterfall that says by how much.
3. **No heading that states the finding.** A panel is named for what it holds, in two or three words; the figure under the
   name leads; the sentence that explains it stands under the figure as a reading in `text-3`. No heading is a sentence,
   and no heading carries a figure in it.

`docs/design/SYSTEM.md` holds it: a 28 December row in the decision table, ground 3 rewritten as **Panel**, the headline
rule rewritten, and a section at the end naming the three. Nothing else changed: the grounds, the colours, the type, the
frame, the movement and the six states were always the Control Room's own.
