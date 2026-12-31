# The parts, and which for what

`SYSTEM.md` says when a composition is right and `CHARTS.md` which drawing answers which question. Here is what each part takes. Everything named here stands live in the gallery (`node design/gallery/shoot.mjs`).

## Pieces and compositions (`components/layout/`)

| Part | One thing it is for | What it takes |
|---|---|---|
| `Piece` | the outline itself: one path, so that a corner can be cut out or a neighbour let in and the light still runs along the whole edge | `hue`, `cuts` and `grips` `{ ts, te, be, bs: [wide, high] }`; slot `cut` |
| `Tile` | one matter, with its name, its way on and its states | `title period wide tall rank hue tint icon to loading grips`; slots `acts` |
| `TileGrid` | twelve columns for tiles of different rank; between 720 and 1100 two, where a lone half is joined by the next one or takes its row | |
| `Gripping` | two pieces that grip into each other and what stands round them | `form` `step` `bay` `plain`, `wide`, `reach`, `rows`, `even` (what stands under the lead is equally wide), `fills` (the pair is all there is on the page: it takes the window, up to 620, with its drawing in the middle), `stacked` (in a `step` the pieces under the one beside lie one over the other); slots `lead` and `beside` with `{ grips }`, the rest by default |
| `LeadArea` | the first window of a page about one figure: the figure, four beside it, the drawing, and what waits rising into its foot | `label period metric facts finding form rows reach across even beside-first` (what is confirmed wrong is read before the share). A fact writes its currency where the figure that leads does not say it; slots `change acts beside others foot` |
| `NeedsYou` | what waits, on the one lime of the window; the first can be decided there. Between 720 and 1100 what comes after the first stands beside it | `title items nothing grips`; `hue` of the matter where the step is somebody else's (a `Tile` takes `v-bind="onSignal(may)"` of `lib/signal.js`); slots `first acts` |
| `RoundWay` | the round button of a cut corner | `to label`, or `icon` and a press; `on` within a block |
| `Strip` | three to six figures over a register, a record or a form | `items` |
| `DotCount` | how many wait: one dot is one thing, and a dot is as large everywhere; in a wide place more stand beside each other. With `of` they stand among so many, and the others are rings. `lines` is how many rows it may take before a dot stands for several and says so | `count of lines hue` |
| `PageComing` | a page before its figures: the shape of its first pieces while they come, and what is wrong with the way on once they do not. In the slot `coming` of `ResourceState`; `form="whole"` for a page that begins with one list over its width | `state told form wide reach rows`, `@retry` |
| `StateBlock`, `legal/NothingYet` | what stands instead of an answer. All a page has: it takes the window by itself, with its first sentence as the lead, the act of its slot (or of the head of the page) and the outline of what will come. `leads` where it opens a page with other pieces under it, `stays` where another piece leads | `state title body over shape depth page leads stays`; `composables/useFirstWindow` measures, `lib/firstShape` knows the outline of an address, `ui/FirstShape` draws it |
| `LeadArea nothing`, `list.isFirst` | a lead whose answer is a word with nothing drawn or beside it; and of `useLegalList`, `useStrategyList` and `useWorkforceList`, that nothing was ever written: `LegalRegister` and `CenterRegister` then have no head, no filter and no report, and the page leaves its own lead of nought out | slot `begin` |
| `ui/Untold` | what the figures of one part do not say: the reason once and under it the names it holds for. A drawing leaves out what has no figure and it is named here; a block of colour whose figure is withheld is a plain piece; that nothing waits is never said where the figure it hangs on is withheld | `groups` from `untoldOf(items, { t, locale, least })` in `lib/untold.js` |
| `legal/FoldedPart` | the same matter once more in words, behind its name | |
| `marks/DotLine` | so many things on one line of a list, a dot for each and all rows on one measure; what a row has more than the one it follows is lit. `count added most lit`; its figure stands beside it | |
| `marks/Stretch` | one bar in a box its parent gives it: `full` holds, `open` is an estimate or waits, `inked` the same in the ink of the block it stands on, `unknown`, `empty`, and `rest` is what a full one is measured against. For a page's own drawing that needs hatching; a whole chart is one of `CHARTS.md` | `look hue round` |
| `marks/WayAround` | a way that leaves a road, runs beside it and comes back, as broad as what went along it (`from`, `broad` of a box 96 wide); it turns with the reading, and the words stand beside it | |
| `marks/Facing` | two amounts that ought to be one, from the middle outward on one scale: what the shorter one lacks is hatched, a side nobody told is an outline. `one other hue gap`; `--facing` is its height. The amounts stand beside it | |
| `marks/Reflection` | what is missing over a line of days and what is over under it, each as tall as its amount: two that answer each other stand as a figure and its reflection. `items` `[{ id, days, value, waits }]`, `v-model:near`, `@choose` | |
| `marks/AgainstUsual` | what was told on a day against what is usual, a lane for each thing over the same days: quiet up to the usual, amber over it, hatched where it is missing, a ring for a change that is no figure. `groups` `[{ key, name, lanes: [{ key, name, items: [{ id, day, found, usual }] }] }]`, `until`, `day-name`, `v-model:near`, `@choose` | |
| `marks/Threads` | things on one side, what they rest on on the other, and a thread for each that belong together: `firm`, `usual`, or `open` where it could and does not. A thing is pressed and read beside it (`v-model`); on a hand what counts stands under each name. `rows` `[{ key, name, says, ends: [{ key, look }] }]`, `ends`, `label` | |
| `marks/Streams` | whose each of several things is: a stream into its owner, several into one; parted into strands where it is shared, as wide as the shares; running out where it belongs to nobody; broken while it waits. `owners` `[{ key, look: whole, parted or lost, name, says, among: [{ name, weight }], costs: [{ key, name, waits }] }]`, `label`, `chosen`, `can-give`, `@press` | |
| `marks/Skyline` | how far a plan of several items is: each a house as wide as its weight, one floor for each step up to the one it needs; full where the step is shown, hatched where it only follows from the days, an outline where nobody told it. See its own comment for the props | |
| `marks/AgreedWay` | the way a process runs as it was agreed: its steps, what is work and what is waiting between them, and the agreed times as brackets over the stretch they hold for; runs down the page where it is narrow. See its own comment for the props | |
| `marks/Gates` | gates open as far as was allowed, on one measure for a currency; `asked` is hatched, null leaves the least slit. `gates` `[{ key, name, says, open, asked }]`, `label`, `v-model` | |
| `marks/Fan` | what one thing reaches: a thread to each of its ends, each by its name. `ends` `[{ key, name, isCode }]`, `hue`, `look="waits"` where nothing passes yet (broken threads, open sockets). What they come from stands before it on the page: the connectors of one's own, a version and a writing | |
| `marks/KnownRing` | how far something is known: a petal for each question, set by the part it asks after, full once it is settled, with a bead where something found waits for a word; the count stands in the middle, and a petal opens its question. `petals` `[{ key, part, partName, name, stands, state, waits, isNow }]`, `done of label`, `@open` | |
| `marks/OpenThreads` | what could still be said, beside the place it is said in: `n` broken threads out of one point that end open at the other edge. It names nothing: the page does, next to it. `n`, `hue` |
| `marks/DayThreads` | A few days of one matter as beads at their places, each with a thread to the column of words that tells it. `days` `[{ day, at, middle, isSeen }]` in percent; the columns stand on the page |
| `marks/Strokes` | the lines of one paper, a stroke each, by what became of them, with the names and figures of the parts under them. `parts` `[{ key, name, n, figure, hue, look }]` (`full`, `open`, `empty`; `figure` null for what is left over and not counted), `beside` for counts that are no lines of it, `each-says` for a paper with several lines to a stroke; it takes the height its piece leaves | |
| `marks/Passing` | what passes through one gate: a thread for each thing, whole, late, with gaps, cut or never come. `kinds` `[{ key, hue, count, look }]`; its words stand beside it on the page | |
| `Story`, `StoryPart` | one paper read from top to foot, its parts hung on a thread | `title note count hue open` |
| `Wall` | many answers of one weight, no two rows alike | `count`; slot `{ index, wide, tall }` |
| `enterprise/opening/*` | the first window of a view of the connected companies, set out from the blocks the server gives: `lib/enterprise/composition.js` says which, `matters.js` what a single view needs besides | `opening` of `composed(blocks, view)` |
| `ListAndReading`, `enterprise/SplitView` | a list, and the chosen one in full beside it; under 1080 the chosen one leads, what waits stands under it and the names follow. `told` names the rows a lead above has told already: the list opens on the first of the others | |
| `Workbench`, `FormAndEffect` | what is built, and what it comes to | |
| `Register`, `RecordHead`, `Sheet`, `SheetPart` | many rows (`opening="line"`: name and count in one line, where another piece of the page leads; `opening="beside"`: the count at the start, a drawing next to it and the exception next to both, for a drawing that needs no more than its own height); the head of one record, with `#course` for one drawing under its figure and `#beside` for sentences beside it (in the legal centre by `legal/RecordLead`); a paper and its parts | |

A tile `hue` makes the whole piece a block of that matter; `tint` only gives its sign the hue. What stands on a block writes with `--on` and never with a hue of its own.

## The frame

| Part | One thing it is for |
|---|---|
| `SideNav`, `lib/menu.js` | the rail; and what the menu holds, which the rail, the map and the search read alike |
| `TopBar` | name, search, scope, state, person; under it the pages of the center |
| `frame/PageMap` | every center first, at any width, then the pages of the chosen one, and the search over them (Ctrl K). A sign at the foot says that more pages lie below |
| `frame/CenterLight` | the light of a center: its pattern in its two hues, behind what is read |
| `lib/centerOf.js` | which center a page is of, and which hue a place has on the map |
| `useSlidingMark` | a mark that slides to the chosen one |

## Drawings that belong to a matter

| Part | One thing it is for |
|---|---|
| `DayLine` | things that end on a day, along the days: what is past to one side of today, what comes to the other. The days that are gone are whole. What has no room for its name on the line is named under it. `items today height names chosen` (the one read elsewhere: a ring, and the others keep their light), `v-model:near`, `@choose` |
| `marks/Abacus` | which of so many hold for several questions at once: a thing a column, a question a row, its count at the end of the row. The rows are no parts of a whole |
| `legal/tower/Waits` | what is late, or soon, as a block of its matter: a sentence and its dots for each |
| `current/River` with `useRiver` | from the countries to what is left. The composable gives nothing where the parts do not come to the whole, and the page leaves the place out |
| `current/Falls` with `useFalls` | the same by account, seen from the side; where it gives nothing the page draws `Split` |
| `legal/calendar/MonthsAhead` | the days ahead as squares, the fuller the brighter, with what each strength means under them; on a phone one whole month, and the names of its neighbours lead to them |
| `WeekShares` | what each day of the week carries of a period |
| `planning/DueRows` | Payments that are expected and on no bill, each on its day with a hatched bar, and what a statement counts of it |
| `consolidation/ReportLead`, `ReportPeriods` | The result of a group over its falls; its reports as bars on a line of time |
| `consolidation/MatchReading` | Two documents face to face on one scale, their difference hatched, with the decision under them |
| `consolidation/PaperLead` | The state of a paper, its way to approval and the act of this reader |
| `consolidation/HeldCompanies` | The companies of a group as bands: what it owns is solid, what others own is hatched |
| `accounts/KindLead` | A part nobody can explain, as the hatched end of the whole |

A row that is pointed at and its place in a drawing share one `near`: the page holds it, both take it by `v-model:near`. The keyboard lights it as the pointer does: `v-on="toward(() => { near = row.key; })"` on the row, `away(…)` round the list (`lib/pointed.js`). A box for a figure that is hard to read says under it what it comes to (`reads(value)` of `FormFields`: 1,440 minutes are a day).

---

## The shared parts as they were counted

Counted on 27 December 2026 at `eabc9b7b5`, over 1,621 Vue files and 1,041 Dart files (without the dictionaries). "Reach" is how many of the 428 web pages have the part somewhere beneath them; "files" is how many files bring it in. Every page and what it holds is in `coverage/web.md`.

## Web: what one mend reaches

| Part | Reach (pages) | Files | What it is |
|---|--:|--:|---|
| UiButton | 428 | 682 | the only button; 161 bare `<button>` in 107 files stand beside it |
| StateBlock | 426 | 162 | loading, empty, error, forbidden, offline |
| UiField, UiInput, UiSelect | 421 to 423 | 245, 110, 207 | the fields; 69 bare inputs in 57 files |
| UiModal | 421 | 35 | the only dialog surface (two others: the filter sheet, the office page) |
| PageBody, PageHeader | 422, 419 | 74, 64 | width, padding, title, scope pill, period pill |
| ScopePill, DateRangePill, CompanyChip | 420 | 2, 3, 20 | whose figures, which days |
| SegmentedTabs | 421 | 83 | |
| AlertBanner | 396 | 107 | |
| UiIcon | 380 | 37 | 99 drawn icons of its own, one stroke width |
| ResourceState | 373 | 348 | waits, fails, shows |
| StatusChip | 355 | 387 | |
| PageSection | 340 | 410 | a heading and a white box |
| DataTable, TablePager | 255, 142 | 309, 139 | 34 bare `<table>` in 28 files stand beside it |
| MoneyText, EstimateMark, FigureValue | 219, 220, 139 | 91, 14, 68 | |
| RowList, FactList | 155, 154 | 241, 183 | |
| SortField | 3 | 3 | the order of a list that has no head of columns: by what, and which end first |
| RecordFacts | 9 | 9 | the facts of a record, each a label over its value: a column in the margin, a grid under a part. A slot for each key |
| WeekShares | 1 | 1 | what each day of the week carries of a period, from what `CalendarHeatmap` worked out (`@week`) |
| planning/PlanPeriods | 1 | 1 | the periods of a plan, each against what was planned for it |

A fact of `LeadArea` may carry a `change`, drawn under it as `ChangeBadge` draws it. `Bars` with `plain` goes below nought without a colour: for days from a date, where less than nought is no bad news.

| Composable | What it answers |
|---|---|
| `useAges` | how old an amount that is owed is, as the columns of a drawing, the oldest late one, and the share older than ninety days |
| `useHighest` | which column of a drawing is chosen before anybody points at one: the highest of its days |
| `useCounted` | how many rows of another register wait, counted by that register's own filter; nothing is asked where the reader may not open it |
| `lib/periodSaid` | the days an answer is about, in words |

Added for the law and compliance centre, in `components/legal/` and `composables/`, and used by its registers and records (`pages/legal.md` says when):

| Part | What it is |
|---|---|
| LegalRegister | `layout/Register` over what `useLegalList` gives: count, exception, lenses, bar, rows, pager, report |
| DayLead | the next day with the weight of a figure, and what is due on it |
| DueDay | a day and how far off it is, for the end of a row or the head of a record |
| NameCell | the naming cell: a name that opens the row, one quiet line under it |
| NoneIn | the companies that have nothing of what a table counts, named together under it |
| useUsualState, useQuietColumns, usePageLine | the state most rows share, a column every row agrees on, a page's own line: said once |
| layout/LeadArea | its `facts` take `to`, `tone` (`danger`, `warning`) and `isWord` for a name in place of a figure; `beside-first` where what stands beside the figure is read before it |
| layout/RowLine | `words` where the end of the row is words and no figure: they may take a second line, and on a phone they stand under the name |
| DataTable | a column with `figure: true` stands beside the name on a phone |
| DataTable | a column with `under: true` holds remarks: each stands on a row of its own under its row, over the whole width, and on a phone as a line of it |
| PageHeader | `subtitle` stands behind one mark in the row of the pages (`frame/PageAbout`); a page of one record keeps it as a line, and `subtitle-stays` keeps it elsewhere. What a page of a centre says there under a key of the dictionary, the app says under the same key: a page that takes a sentence, or another one, gets it in `mobile/lib/ui/screens/center/purposes.dart` as well (`mobile/test/purposes_test.dart` holds the two together) |
| FadedEnds | `along` fades the ends of a row that runs sideways |
| AnalysisView | `under` is the title over it; what the title names is not named again |
| legal/FilterBar | `clear` lets go of everything the bar is narrowed to |

So **twelve files decide how nine pages in ten look**: `SideNav`, `TopBar`, `CenterNav`, `PageHeader`, `PageBody`, `UiButton`, `UiField` with its inputs, `StateBlock`, `StatusChip`, `PageSection`, `DataTable`, `app.css`. The page frames of the five centers (`LegalPage` 137, `StrategyPage` 73, `WorkforcePage` 70, `EnterprisePage` 66, `GroupPage` 14) are thin and all stand on `PageHeader` and `PageBody`.

1,197 of the 1,621 files are components, and 722 of those are brought in by one file only: they are parts of a page, not a library.

## Web: one thing under several names

| Thing | Names in use (files) | Keep |
|---|---|---|
| A bounded surface | PageSection 410, CenterRegion 148, WorkforceRegion 106, UiCard 74, BoxedRegion 7, ViewBlock 6, FactSection 6, SideCard 5, OptionalSection 9, and 377 white boxes written by hand in 338 files | PageSection, with a level: page, group, quiet, critical |
| A state in a word | StatusChip 387, StateMark 76, SeverityChip 16, StandingChip 10, OutcomeChip 5, ToneMark 3, StandingMark 2, ListedMark 3 | StatusChip with an icon and a tone |
| Nothing here | NothingYet 252, StateBlock `empty`, NothingHere 18, NothingFound 4, WhyMissing 11, LeftOut 7, ClosedPart 8 | one with three depths: a line, a panel, a page |
| The leading figure | LeadFigure 82, StandingLead 30, HeroPanel 1, ViewFigure 31, ScoreLead 1, seven `...Standing` of one use each | `layout/LeadArea` |
| Supporting figures | FigureStrip 40, MetricGrid 5 with MetricTile 6, ProjectFigures 7, ResultFigures 2, EffectFigures 2, StatisticsPanelCard 1 | FigureStrip |
| A dialog | LegalDialog 243, ActDialog 54, UiModal 35, EvidenceDialog 12, ApprovalDialog 8, DayDialog 4 and 14 of one use | one act dialog; all rest on UiModal already |
| A table | DataTable 309, CompareTable 22, FigureTable 11, StatementTable 4, LedgerTable 2 and 18 more | DataTable, Compare, Statement |
| A list of rows | RowList 241, SaidLines 85, EvidenceList 18, OpeningRows 17, FindingRows 9, RecordRows 7 and 120 more | RowList with slots |
| Tabs | SegmentedTabs 83, ModuleTabs 22 and 18 `...Tabs` that wrap one of the two; the enterprise views draw a third kind | one bar that rolls up what does not fit |
| Notes on a figure | ExplainNotes 48, ListNotes 78, MetricNotes 7, GapsNote 7, ConfidenceNote 15, CoverageNote 3, FreshNote 6, RowNotes 4 | one note, folded behind its figure |
| Same name, two files | LedgerTable, StageBar, StepForm, ConditionTree, EvidenceList, FactValue, WaysOut and 17 more | |

## Web: the parts of the AI workforce

| Part | One thing it is for |
|---|---|
| `workforce/WorkforceRegion` | A panel with its states; what stands in it has no ground of its own |
| `workforce/shared/LineRows`, `OneLine` | Rows of people, work, requests and times, with the face down the edge |
| `workforce/shared/LeadTile` | How a record opens: face, state as the largest word, acts; on the signal where it waits for its reader. No page carries it |
| `workforce/shared/ResultCard`, `ReviewNote` | A result in one piece with what a review said of it, the verdict by its sign and word. No page carries them |
| `workforce/shared/FleetNow` | The faces of everybody at work, by state |
| `workforce/shared/HowGood` | Quality on a gauge against its goal, or as dots |
| `workforce/shared/WayTo` | An act that is a way to another page |

## Web: values outside the tokens

| Kind | Count | Worst |
|---|--:|---|
| Colours in the style of a component | 5 in 3 files | `admin/SyncPage`, `enterprise/connect/AccountPage`, `access/QrPicture`. This is clean, and must stay so |
| Colours in JavaScript | 259 in 22 files | the 3D office (its own light and cloth), `chartPalette.js`, `companyChips.js`: all deliberate |
| `font-size` written out | 3,215 in 1,232 files, **56 different sizes** | `admin/BenchmarksPage` 23, `AssistantPage` 16, `ProductDetailPage` 15, `admin/DataQualityPage` 14 |
| The type classes `t-*` | 272 uses | the scale exists and is not used: 14px 858 times, 13px 703, 13.5px 615, 12.5px 272, 14.5px 103, all doing one job |
| `border-radius` written out | 92 in 63 files | against 544 by token, of which `--radius-lg` 348: nearly everything has 16px |
| `gap` | 134 different values | there are no spacing tokens in `app.css`, though `DESIGN_SYSTEM.md` lists a scale |
| `padding` | 199 different values | 14px 16px, 12px 16px, 12px 14px, 10px 12px, 10px 14px, 16px 18px |
| Widths | 200 different values | 46rem 174 times |
| Breakpoints | 53 different | 640 (91), 900 (42), 641, 720, 1100, 760, 480, 1000, 899, 560, 520 ... |
| Own styles | 21,051 lines in 1,424 files | `AssistantPage` 342, `AnswerTurn` 292, `DataTable` 251, `RankingPanel` 222, `CalendarHeatmap` 205 |

## Charts

Web, before `CHARTS.md`: ECharts 6 in six files, everything else by hand. **352 of the 428 pages have no chart, no bar and no progress at all; 38 have a real chart.**

| Form | File | Pages | Touch |
|---|---|--:|---|
| Line over time | TrendChart | 15 | tooltip |
| Line and bars of a question | AnalysisChart | 6 | tooltip |
| Forecast with a range | ForecastChart | 7 | tooltip |
| Course against a plan | CourseChart | 12 | tooltip; no hidden table |
| Waterfall | WaterfallChart | 13 | tooltip |
| Scatter | ScatterPlot | 13 | tooltip, opens a point; no hidden table |
| Calendar heat | CalendarHeatmap | 1 | |
| Sparkline, ranking bars, bars, steps, stages, score | drawn by hand | 17, 1, 2, 14, 5, 10 | none or a link |

No chart zooms, brushes, compares two periods, or leads from a point to the records behind it (only the scatter opens one). None of these exists: stacked area, treemap, Sankey, funnel, radar, geographic map, network, gauge, Gantt. Whether one is wanted is decided by a question somebody asks and not by this list.

Phone: `fl_chart` for three line charts (trend, forecast, analysis), five hand-painted ones (course, strategy, cost, what if, concentration), a trading calendar and ranking bars. 16 of 452 screens have a chart; four charts answer a finger. The trend line has no values on its axis.

## Motion

Web: 13 `transition` and 8 `animation` in 1,621 files, five `<Transition>`, `.reveal` in two files. The tokens (120, 180, 240, 320 ms) and `lib/motion.js` are sound and nearly unused: a page appears, a tab swaps, a row opens, all without any movement. The 3D office is the exception, with a system of its own in `office/motion`. `prefers-reduced-motion` is honoured for everything by one rule in `app.css`, for charts by `chartMotion()`, and in the office in ten files.

Phone: one `AnimationController` for charts, two `Hero`, 62 plain page routes, **no haptics, no swipe on a row**, ten pull-to-refresh, 32 bottom sheets. Reduced motion is asked in seven places of six files. A motion system has to put it in one place.

## Phone: the shared parts

1,148 public widgets, 20 and more names given twice. The most used: ProseText 522, AsyncSection 284, RowTile 257, RowsCard 237, SectionCard 200, StateChip 190, Panel 151, LinkLine 141, FigureRow 140, PanelRow 139, ActBar 133, FormSheet 132, FactRow 119, SectionedPage 117.

- Rows: RowTile, PanelRow, FigureRow, FactRow, RecordRow, ActRow, LinkLine are seven answers to "a line in a card".
- Surfaces: SectionCard 200, Panel 151, RowsCard 237, NoteBox 111 and 75 `BoxDecoration` by hand in 51 files.
- State: StateChip 190, StatusChip 107, StateMark 42, StandingChip 24, SeverityChip 17 and 16 more.
- Empty: StateBlock 106 and NothingYet 53.
- Colours are clean (191 in nine files: the theme, the office, the company chips). Type is not: 273 sizes by hand, 22 different, 11 and 11.5 px 127 times. Heights between things: 21 different. Corners: 17 different.
- The theme says it mirrors the web and differs: ground `#0B1220` against `#0B1120`, text `#0F172A` against `#111827`, muted `#475569` against `#5C6A7E`, no `Inter` or `IBM Plex Sans Arabic` at all, and buttons that are chosen take the lavender Material grows from the seed, which is in no token.
