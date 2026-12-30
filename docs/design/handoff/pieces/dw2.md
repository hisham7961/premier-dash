Read `_workforce.md` beside this file first.

**Costs, quality, memory, projects, schedules and the rules: 26 pages.**
Projects and time: `projects`, `projects.item`, `schedules`, `schedules.item`, `health`.
Costs: `costs`, `costs.budgets`, `costs.lines`, `costs.load`.
Quality: `quality`, `quality.item`, `quality.reviews`, `quality.rules`, `performance`, `performance.item`, `performance.advice`, `models`.
Memory: `memory`, `memoryItem`, `preferences`, `publicKnowledge`.
Rules: `governance`, `emergency`, `trail`, `settings`; and `assistant`, talking to one of them.
With every tab, dialog, question, filter, step, panel, form, table, file and state that `docs/design/coverage/web.md` lists under them.

What they are asked: what will this project need from me and is it on its way; what runs by itself, when next, and did it run; what do they cost, who spends it, will the budget last until the end of the month; whose work do I have to look at twice, and why; what do they remember, where from, and may it be kept; how do I stop all of it at once, and what follows from that; who did what, when and on whose word.
What to watch:
- A cost stands against its budget on one gauge with the end of the month as it is going; a cost nobody knows is said and is never nought.
- A project is its steps on a line of days with where it stands now, who holds which step and what waits for a person; it is no board of cards.
- What a schedule will do is a sentence ("every working day at seven, for these two companies") with its next run as the figure and its last runs as marks.
- Something remembered is a sentence with where it came from, who may use it and until when; forgetting it says what goes with it.
- Stopping everything is one page that can be read in a fright: what stops, what goes on, who can start it again. It asks once.
- No right, no budget, no limit and no step of approval changes.

Half empty at 1440 or 1920 (`look/room` over the whole release, how much of the piece holds nothing): `workforce.schedules.item` "What it does" 70% of 1680×383 sheet; `workforce.costs.load` "Where the open tasks stand" 69% of 1680×643 sheet; `workforce.health` "Schedules and events" 62% of 832×280 sheet; `workforce.memory` "What is remembered" 61% of 1680×817 sheet; `workforce.projects.item` "Versions of the plan" 59% of 824×199 sheet; `workforce.governance` "Permissions lent for a time" 59% of 1680×629 sheet; `workforce.emergency` "What rests now" 58% of 1680×478 sheet; `workforce.governance` "Rules of this office" 58% of 1680×437 sheet; `workforce.performance.item` "شهراً بشهر" 55% of 1320×142 sheet; `workforce.health` "العمل" 54% of 652×240 sheet; `workforce.costs` "ينتظر ميزانية" 51% of 1320×121 sheet; `workforce.memoryItem` "ما يُعرف عنه" 50% of 358×518 sheet. A piece is as large as what it says, or it says more: a drawing of its own rows, or it stands beside another.

What was seen of these pages since (30 December): the window that forgets a preference (`memory/PreferencesPage`, `remove`) does not say which: `about` of the dialog takes its words. A page of many drawings paints its first window first: what stands under it goes into `layout/Later`, and the first question it asks the server is the one its lead waits for.

Built already, so only looked at and judged here: `workforce.settings`, `workforce.trail` and `workforce.quality.rules` (dp0; their words stand in `done/workforce.dp0.json`), and `workforce.projects.item` with `PlanPart` and `workforce.performance.item` with its filter (dw0; `notes/dw0.md`, last headings). Take their parts for the lists beside them: `components/Threads.vue` draws lines between things a page sets out, `work/ResultOpens` is what a result says first, the slot `narrow` of `WorkforcePage` holds what a record is read by on the line of the way back. Still the build of before: the lists `workforce.projects` and `workforce.performance`, and month by month (`MonthsPart`: a chart in a box with its table under it). `workforce.quality.item` is 4,920 px long at 1440: what was read first leads, the rest folds.
Nothing on a page moves while it opens: `PageComing form="lead"` in the place of a lead that is drawn from an answer of its own, `stands` for the head of a register, `Tile :loading="…"` for a piece, `lib/ahead.js` for a drawing with a file of its own; `node /tmp/premier-v4/tools/shift.mjs PORT ar-dark-1440 PATH` says which pieces moved (nothing over 0.05).
