# The phone's kit

`mobile/lib/ui/kit/` is what every screen of the app is built of. One import: `../kit/kit.dart`. It has no colour, size or corner of its own: they come from `design/tokens.json` through `context.shades`, `context.type`, `Space`, `Corner` and `Time`. Two whole pages show how it is meant: `ui/screens/dashboard_screen.dart` (a figure that leads, what needs the reader, two columns in a window) and `ui/screens/finance_page.dart` (sections with their names in sight, a waterfall, a statement, a balance ahead). `test/kit_pages.dart` has a record, a form in steps, a statement and a register with invented data.

## A page

| Part | What for | Example |
|---|---|---|
| `PageFrame` | a whole page: head, cautions, pieces, acts under the thumb | `PageFrame(title: 'Bill 114', pieces: [...], doings: [...])` |
| `PageBody` | the same under a head of its own, inside `AsyncView` or not | `PageBody(cautions: ..., pieces: [...])` |
| `Section` | a piece with a name; from three on their names stay in sight and lead there | `Section('Cash', cashTile)` |
| `Sides`, `Aside` | two columns from 780 wide, one after the other on a phone | `Sides([lead, Aside(waiting), rows])` |
| `Bento`, `Span` | small pieces beside each other, equally high | `Bento([Span(Wide.pair, child: a), Span(Wide.pair, child: b)])` |
| `LongSheet` | hundreds of rows, built as they are read | `LongSheet(count: n, row: (context, at) => ..., onEnd: more)`; `PagedList` asks for its pages itself and stands in one sheet too |
| `openPage`, `growPage` | goes on; from 720 wide the page opens beside its list | `growPage(tile, OrdersScreen(...))` |
| `RegisterLine` | the one line a register opens with: what is shown of how many, the picks that narrow it, and what must be known before the rows | `RegisterLine(shown: 40, total: 1179, counts: '1,179 invoices', picks: [FindPick(...)])` |
| `FindPick` | searching a register from that line: the term in sight, the field in a sheet with the keyboard up | `FindPick(term: q, says: 'Name or number', onFind: find)` |
| `MoreRows` | the last row: the next page in the shape of the rows it will be, what went wrong, the press that asks again | `MoreRows(isReading: true)` |
| `ToTop` | back to the first row, under the thumb, once the reader is well inside a long register | `ToTop(isShown: deep, onPressed: up)` |

## What leads

| Part | What for | Example |
|---|---|---|
| `LeadTile` | the figure of the page over its days; the finger puts a day in its place | `LeadTile(name: 'Net profit', metric: net, moved: Moved(series), plots: plotsOf(strings, points))` |
| `LeadWords` | where the answer is words and no figure. The tile is named for what it holds and the sentence stands under that name, never as the heading | `LeadWords('Three papers end this month', name: 'Papers ending', act: ...)` |
| `Matters`, `Matter`, `Answer` | what waits, one at a time, answered with the finger or the button | `Matters([Matter(key: 1, what: '...', yes: Answer('Approve', Signs.check, give))], title: ..., emptySays: ...)` |
| `SubjectHead` | a person, a company, a document: name, state, figure, and under the figure what it is | `SubjectHead('Dana Trading', kind: 'Customer', figure: Figure(free), reading: 'Free to use, KWD')` |

## Rows and figures

| Part | What for | Example |
|---|---|---|
| `Tile` | a ground; `Rank.lead`, `.signal` (one on a page), `.usual`, `.quiet`; inside another tile it draws no second box | `Tile(title: 'Cash', onOpen: (tile) => ..., child: ...)` |
| `RowSheet`, `EntryRow` | names and figures; the figure goes under a name it would break. No hairline runs between two rows — the room round a row and the one width its figures share hold it apart (`SYSTEM.md`, 28 December); the sheet's one line is over its `foot` | `RowSheet(title: 'Position', children: [EntryRow(name: 'Cash', figure: Figure(cash))])` |
| `RowSheet`, `EntryRow` | names and figures; the figure goes under a name it would break. A panel: one hairline under the head, no rule between the rows | `RowSheet(title: 'Position', children: [EntryRow(name: 'Cash', figure: Figure(cash))])` |
| `NameAndFigure` | that rule on its own, for a line that is not a row: the figure beside a name that would read there in two lines, under it otherwise | `NameAndFigure(least: column, way: Directionality.of(context), children: [name, figure])` |
| `MatterRow`, `Swipe` | a row that is answered where it stands | `MatterRow(what: 'Rent', due: 'Today', acts: [...])` |
| `Statement`, `StatementLine` | heads, lines, sums, a total; two periods beside each other where there is room; a line breaks the way a row does | `Statement(currency: 'KWD', about: 'As of 15 May', lines: [StatementLine('Revenue', figures: [m])])` — a panel keeps a head of a day and a currency without a title |
| `Pairs` | the facts of a record | `Pairs([('Number', '114'), ('Due', '3 March')])` |
| `Figure`, `Digits`, `Delta`, `Moved` | a metric with its state, bare digits, a movement, a movement with what it was before | `Figure(metric, size: FigureSize.head)` |
| `Basis` | what the estimates of a tile rest on, folded; a sentence true of several is said once | `Basis([('Gross profit', metric)])` |
| `NewsMark`, `EstimateMark` | a state in shape and word; the usual one stays plain | `NewsMark('Overdue', news: News.critical)` |
| `TimeLine`, `Happening` | what happened and what is still to come | `TimeLine([Happening('3 March', 'Paid')])` |
| `MetricHint`, `explains` | the way to what a figure means: the mark, and the whole row as its touch | `EntryRow(mark: MetricHint(metricKey: k), onTap: explains(context, k))` |

## Drawings

Each has a sentence for whoever hears the page, a readout under the finger and a table behind one press. Solid happened, hatched did not (plan, estimate, not known). Time runs left to right in both languages; bars grow the way the page is read.

`Columns` amounts of days or months · `Balance` the columns of the days with the running balance stepped over them · `Falls` from a sum to what is left · `Bars` names on one scale · `Bullet` one bar against its goal, and with `from` one step hanging where the last one ended · `Parts` parts of a whole · `Reach` from the least to the most · `Gauge` a score with its scale · `Dots` pieces of work · `Spark` beside a figure.

**No screen draws a flow** — a river of money, bands as thick as what they carry (`SYSTEM.md`, 28 December). `FlowDown` and `Band` stand in `kit/draw/flow.dart`, used by nothing and taken by nothing new.
`Columns` amounts of days or months · ~~`River` a balance, with what came in and went out~~ (the
direction of 28 December rules out the drawing of a flow: the columns of the days with the running
total stepped over them, or a waterfall that says by how much — see `docs/design/SYSTEM.md`) · `Falls` from a sum to what is left · `Bars` names on one scale · `Bullet` one bar against its goal, and with `from` one step hanging where the last one ended · `Parts` parts of a whole · `Reach` from the least to the most · `Gauge` a score with its scale · `Dots` pieces of work · `FlowDown` how many go on to the next step · `Spark` beside a figure.

`Bars([Bar('Receivables', amount, about: '28 invoices')], measure: Measure(currency: 'KWD', decimals: 3))`

## Acts, choices, fields

| Part | What for | Example |
|---|---|---|
| `Act`, `WordLink`, `RoundAct` | a button; `ActKind.signal` for the one act of the page | `Act('Send', kind: ActKind.signal, onPressed: send)` |
| `Doing`, `ThumbBar` | what can be done with a page, under the thumb; the third and the next behind "more" | `doings: [Doing('Approve', Signs.check, approve)]` |
| `Segments`, `Choice`, `Choices`, `ChoiceRow` | one of few; on and off; one of several with a line on each; in a sheet | `Segments(choices: [(1, 'Month')], chosen: 1, onChoose: ...)` |
| `ScopeLine`, `ScopePick` | whom and what a page is shown for | `ScopePick(label: 'Company', value: 'All', onTap: ...)` |
| `StepForm`, `FormStep` | a form with one question at a time, and all answers before it is sent | `StepForm(title: ..., steps: [FormStep('How much?', builder: ...)], sends: 'Send', onSend: send)` |
| `FindField`, `NamedField` | search, on the page and in a sheet; a field under its name | `FindField(says: 'Name or number', onSubmitted: find)` |
| `openSheet`, `AboveKeys`, `toast` | a sheet over the page, and over the keyboard; what was done, with the way back | `toast(context, 'Dismissed', onUndo: undo)` |

A name out of the books keeps its own direction and stands where the reader begins: `Text(name, textDirection: directionOf(name), textAlign: readersEdge(context))`. A button, a choice or a search field takes `Ground.raised(context)`: the ground of a tile on the page, the next one up on a tile, a well on a sheet in the dark.

## States

`Shape`, `LeadShape` while it comes · `Blank` nothing there · `Again` it did not come · `StateLine([Caution(title: 'Demo data', body: '...')])` what holds the figures back, in one line that opens; a grave one stands open.

## From the shared parts of before

They still stand, as covers over the kit, so that a page nobody has rebuilt yet belongs to the same family. A page that is rebuilt uses the new name.

| Before | Now |
|---|---|
| `SectionCard`, `Card`, `Panel`, `RowsCard` | `Tile`, `RowSheet` |
| `RowTile`, `PanelRow`, `ListTile` | `EntryRow`, `MatterRow` |
| `FactRow` one under another | `Pairs` |
| `MetricGrid`, `MetricTile` | `LeadTile` for one of them, then `RowSheet`, `Bars` or `Bento` by what they answer together |
| `LeadFigure`, `FigureStrip` | `LeadTile`, `LeadWords`; `RowSheet` |
| `StatementView` | `Statement` |
| `MoneyText`, `MetricText`, `MetricFigure` | `Figure`, `Digits` |
| `ChangeBadge` | `Moved`, `Delta` |
| `ExplainNotes`, the notes under a grid | `Basis`, `explains` |
| `StatusChip`, `StateChip`, `ToneMark` | `NewsMark` |
| `ProgressBar` | `Bullet`, `Gauge`, `Dots` |
| `TrendChart`, `ForecastChart`, `AnalysisSeries` | `Columns(plotsOf(...))`, `Balance(daysOf(...))` |
| `TrendChart`, `ForecastChart`, `AnalysisSeries` | `Columns(plotsOf(...))`; the `River` the screens still draw is to be carried to `Columns` with a running total |
| `BarList` | `Bars` |
| `RecordHead`, `PageHead` | `SubjectHead` |
| `ActBar`, `PageAct` | `Doing` in `PageFrame.doings` |
| `FormSheet` | `StepForm` from three questions on; else `openSheet` with `NamedField` |
| `NoteBox`, `Notice`, `StaleNotice`, `FreshnessBanners` | `StateLine`; `PageBody(cautions: FreshnessBanners.cautionsOf(...))` |
| `StateBlock`, `NothingYet`, `Skeleton`, `PanelSkeleton` | `Blank`, `Again`, `Shape` |
| `CenterTabs`, `ChoiceChip` | `Segments`, `Choices` |
| the count over a list, a search field standing on the page, a row of view chips, a sentence about the view | `RegisterLine` with `FindPick` and the views in a sheet |
| `StatusChip` on every row of a register | `EntryRow(state:)`, and nothing at all for the usual state |
| `SearchField`, a dropdown for whom or what | `FindField`, `ScopePick` |
| `LinkLine`, `LinkText`, `TextButton` | `EntryRow(goesOn: true)`, `WordLink` |
| `openBareSheet` (a sheet that has its own head and foot), `SnackBar`, `sayDone` | `openSheet`, `toast` |
| `SegmentedButton`, `DropdownButtonFormField` | `Segments`; `ScopePick` or `ChoiceRow` in a sheet |

## What keeps it so

`dart run test/left.dart` counts literal colours, sizes, weights and corners, and what still stands on the parts of before; `left_test.dart` lets each number only fall, so lower it with the page you rebuild. `node design/phone/measures.mjs --check` finds a literal measure. After a merge that brings screens: `signs.mjs`, `frame.mjs`, `covers.mjs`, `measures.mjs`, `edges.mjs`, `sheets.mjs` in `design/phone/`, then `dart format -l 100`.

To see a part or a page: `test/kit_pictures.dart` draws the kit, `test/live_pages.dart` the app itself against a local server, in either language, light or dark, at any width and size of text.
