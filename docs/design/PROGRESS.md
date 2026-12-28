# How far the web stands on the new system

Measured on 28 December 2026 on the invented world of `tools/screens`, in Arabic and light unless said, at 1440x900 and 375x812. "Holds" means on every page through a shared part or by a test; "by page" means the shared part does it and the pages named still need their own redesign (see `COVERAGE.md`).

| ID | Proved when | Measure | Stands |
|---|---|---|---|
| WEB-01 | literals outside the tokens are 0, by test | 0 without a reason, 226 with one (hairlines, geometry of drawings); `lib/literals.test.mjs` lets neither rise | holds |
| WEB-02 | first figure above 420px at 1440, above 480px at 375 | 1440: dashboard 205, finance 196, sales 171, cash flow 373, compliance status 327. 375: 242, 233, 208, status 408. First row of a register: orders 228 and 303, customers 320 and 399 | by page: cash flow at 375 (600), towers of the centers, commerce and treasury (500; 564 and 585), marketing (704 and 911) |
| WEB-03 | one navigation column, one row of pages, content 1,120px at 1440 | one column, one row, content 1,328px on 14 of 14 pages | holds |
| WEB-04 | at most 6 boxes in the first screen, none by hand | 1 to 4 at 1440, control tower of strategy 6 | holds; boxes a page writes by hand go with its redesign |
| WEB-05 | decimal points on one line, both languages | tables, rankings, statements, ages of a balance and stock rows, by `figure-column` | holds; a figure outside a table needs `figure-column` |
| WEB-06 | label and value share an edge | sales, customer, stock, tiles and strips, both languages | holds |
| WEB-07 | two lines of explanation at most, nothing lost | the note under the name is one line of 21 to 24px, the rest behind "more" | holds on finance, the dashboard, cash flow, budgets, what if and the report centre, where every stack of sentences is one `ui/NoteLine`; by page: permissions |
| WEB-08 | one company control, whole name, none without effect | one `ScopePill` or company field per page, always in the scope row, name uncut at 1440; at 375 a name wider than the window ends at its mark | holds; a legal company chosen inside a company account is a second question and stays |
| WEB-09 | no font character as an icon, by test | `uiIcon.test.mjs` | holds |
| WEB-10 | five movements, absent under reduced motion | page, tile to page, tabs, rows and panels, figures, all on `lib/motion.js`; none under reduced motion, by test | holds; frames a second were not measured |
| WEB-11 | at most a fifth of the rows coloured | orders 0 of 25, customers 0 of 25, duties 0 of 9, tower of legal affairs 1 of 19 | by page: enterprise tower 11 of 23 |
| WEB-16 | same place and order on all registers | search, filters, further choices, in one bar over the list (`legal/FilterBar`) | by page: employees and risks still lay out their own fields; the date window is the browser's |
| WEB-17 | neighbouring grounds differ | lightness of page, tile and raised: 3.9, 10.2, 17.0 in the dark; 89, 95, 98 in the light | holds |
| WEB-18 | one row of 56px at 375 | 56px on 14 of 14 pages; theme and language in the person's menu | holds |
| WEB-19 | no full-width banner on a healthy day | none on 13 of 14 pages; the state of the data is a mark in the bar | holds; a banner remains for no network, the end of a session and what stopped |
| WEB-20 | six screens at most at 375 (4,872px) | orders 2,254, budgets 1,250, dashboard 2,685, cash flow 3,055, finance 3,297, sales 3,304, enterprise 4,453 (at 390) | by page: legal tower 5,942, strategy tower 5,433, marketing 5,059, explorer 8,416 |
| WEB-21 | no request for a font | 0 on 14 pages, 0 to any other server | holds |
| WEB-22 | every empty state names the next act | one part with three depths and a place for the act | by page: the act has to be given by the page |

## The name to use

Old parts still render, by the new ones, so that a page not yet redesigned stands. A redesigned page uses the right column directly.

| Old | New | How |
|---|---|---|
| HeroPanel, LeadFigure, StandingLead | `layout/LeadArea` | `label, metric, kind, period, finding, facts[], to`; the drawing in the default slot. `label` names what the panel holds and is always the heading; `finding` reads **under** the figure in the quiet ink, never as the heading |
| MetricGrid, MetricTile, FigureStrip | `facts` of `LeadArea`, or `layout/TileGrid` with `layout/Tile` | `rank="lead"` and `rank="signal"` once each on a screen; `wide`, `tall`; `to` makes the whole tile open |
| PageSection, UiCard, BoxedRegion, CenterRegion | `layout/Sheet`, `layout/SheetPart` | one sheet in parts, told apart by the room between them and by their names; notes in the margin, no box inside a box |
| lists of what waits | `layout/NeedsYou` | `items[]`; the first stands on the signal |
| a register (T3) | `layout/Register` | the count and, on the signal, the exception the server itself counted; then the lenses, the bar, the rows, the pager |
| a row of a register that is worked through | `layout/RowLine` | the name and the figure on one line, the mark and the day under them, one word at the end for what is not ordinary; the same part at 375 |
| a register that is worked through | `layout/ListAndReading` with `composables/useOpened` | the list stays, the matter opens beside it and stands in the address; `useListQuery({ aside: ['open'] })` keeps that word out of the filters |
| the head of a record (T5) | `layout/RecordHead` | what it is, what it comes to, where it stands, what to do — in the first screen |
| where a document stands | `ui/Progression` | named steps, each filled, half-filled or open; never a bar, because nobody measured the share of the way |
| the papers behind a record | `layout/Related` | the server's own refusal stands in the list's place, because an empty list says a different thing |
| a record drawn twice | `components/records/<Kind>Record.vue` | one part, at its own address and beside its register (`inList`) |
| a form | `layout/FormAndEffect` | the fields, and beside them what they will do |
| a builder | `layout/Workbench` | tools, the work, what is in hand |
| MoneyText, FigureValue | `ui/FigureText` | in a column inside `td` or `.figure-column` |
| ExplainNotes, MetricNotes, ConfidenceNote | `ui/NoteMark` | what a figure means, behind one mark |
| ListNotes, RowNotes, WhyMissing, subtitles | `ui/NoteLine` | one line, the rest behind "more" |
| NothingYet, NothingHere, NothingFound, ErrorState | `StateBlock` | `depth="line"` in a list, the panel by itself, `page` where it is all there is; the next act in its slot |
| StateMark, ToneMark, StandingMark | `StatusChip` | `tone="neutral"` for the usual state: plain text without a colour |
| ViewContents, ModuleTabs | `frame/PagesRow` | `look="tabs"` within a page |
| rows of filters | `legal/FilterBar` | search, filters, further choices |
| StatementTable, TrendChart and the like | `components/charts` | see `CHARTS.md` |
| a column of a register that repeats itself | `lib/sameForAll` | the column leaves the grid and is one line under the table; a cell that does not print is still read aloud |

Mended in the shared parts while the finance centre was redrawn, so every centre has them: in
`layout/LeadArea` a fact beside the leading figure says the word for what is missing and the lead
alone carries the sentence; in `charts/Statement` the share column keeps its gap from the amount
whichever way the page runs; in `charts/Plot` the figure of the chosen mark follows the direction
the drawing is laid out in, which in a chart of days is not the page's.

Added while the connectivity centre was redrawn, so every register in the product has them:
`lib/sameForAll(columns, rows, { of, said, keep })` takes out the columns every row agrees on and
gives back the lines that say so once, and `isUsual(value, usual)` says whether a cell adds
anything to the line under its table. The naming column and the column the rows are sorted by
never leave; a cell that does not print keeps its value for whoever hears the page. Beside it, two
rules of `TableBlock` that want no new part: a column of words whose cells run past a line becomes
the reading under the name of its row (`ui/NoteLine`), and a reading inside a cell is bounded so
that it cannot widen the table past its sheet.

Mended in the shared parts while the registers and the records were redrawn: `layout/Sheet` and
`layout/SheetPart` answer to their own width and not the window's, so a record reads the same
beside a register as on a page of its own; `layout/ListAndReading` says which row it is showing,
and its reading pane is no longer a scrolling box of its own; `CustomerStanding` can stand bare
inside a sheet instead of carrying two cards.

Settled in `pages/registers.md`: what leads a register, where its narrowings stand, how a row
reads and opens, which registers keep a table, and what a record says in its first screen.

Shared besides: `frame/InBar` (name, scope and state go to their place in the frame), `frame/BarField`, `ui/DropMenu`, `SlidingMark`, `MovingRows`, `OpensUnder`, the class `on-signal`, and `--table-inset`, `--control-ground`, `--ground` for what lies in a container.

After files of another branch come in: `node design/rewrite.mjs`, then the tests.

## Two shared parts settled by the lead, 28 December

- **A minus sign is not bad news.** `ui/FigureText` no longer colours a negative amount by itself. A figure takes a colour
  only where its page says what the colour means: `tone="out"` for money that left, `tone="in"` for money that came,
  `tone="danger"` for a figure that is itself bad news (which is now `--critical`, not `--out`). The sign and the column's
  name carry the rest. Where a page means direction, pass `tone`; the register of cases, where a negative balance means the
  other side is short, passes none.
- **The mark of a state is a mark.** `StateBlock` no longer sets its icon in a tinted disc of 40 or 64 pixels. The icon
  stands at the weight of the words beside it, in `--text-3`, or in the hue of a state that has one.

### Three the lead looked into on 28 December

- **The skip link is there.** A reader who finds 32 tab stops before the first row has not pressed it: `App.vue:69` holds
  `<a class="shell__skip" href="#page">`, the first focusable thing in the shell, named in both languages, and it shows
  itself on focus (`transform: translateY(-200%)` until `:focus`). Not a fault. If it ever reads as one, say what you
  pressed.
- **The tinted disc behind a state's icon is gone** (`StateBlock`), and so is the red on a negative figure that nobody
  asked for (`FigureText`). Both are above, under "Two shared parts settled by the lead".
- **A customer's open balance and its ageing bands can differ by one fils**, each being rounded on its own. That is a
  calculation, which this work may not change: it is written down as decision 13 in `docs/v7/OWNER_DECISIONS.md` and
  waits on the owner.

### The reading under the figure, settled 28 December

`layout/LeadArea` now does it itself: the tile is named by `label`, always, and `finding` reads **under** the figure in
`--text-3` as `.area__reading`. Two engineers had each worked round the old behaviour in their own pages, one calling the
class `.reads` and the other `.reading`; neither is needed any more. A page passes `finding` again and deletes its local
sentence and its local class. Nothing else in the part changed.

### What waits for the reader is named, and its figure leads (28 December)

`layout/NeedsYou` carried the last heading in the product that stated a finding and held a figure, on the two
most-read pages. Now the matter's `kind` is the `<h2>` -- two or three words for what the signal holds -- an optional
`figure` leads under it, and whatever is left to say reads under that in `--text-3`. A matter under the first keeps
its name and its figure too, as a row of the same register, instead of being flattened into a sentence.

On `/finance` the two sentences the amounts were written into said nothing the name and the figure do not, so the
figure is passed and the sentence is gone; `finance.kindsMeans` keeps the one part that was not said twice -- that
some figures are worked out until every expense has a kind. The dashboard's matters come from the server already
written as sentences, so they stand as they are, under their severity.

### Three reds of the branch, mended (28 December)

* A register with nothing in it offered no way to put the first thing in it: `NothingYet` was being given the
  sentence where its acts belong. The part now takes `means` for the sentence and keeps its slot for the acts, and
  `/enterprise/supply/rules` and `/enterprise/commerce/price-rules` offer there what they offer over a full register.
* `/enterprise/settings/holders` had stopped saying that the owners hold every right. It says it once, over the table.
* `/enterprise/marketing/experiments` built `states.all` out of a list that holds "all of them", which is not a state:
  the lens that clears the narrowing is named apart, and the states are read from the top of the dictionary.
* `/reorder` stated its own precision (`:decimals="0"`) on a quantity, so half a kilogram would have printed as one.
