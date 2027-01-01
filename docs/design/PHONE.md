# The phone's kit

`mobile/lib/ui/kit/` is what every screen of the app is built of. One import: `../kit/kit.dart`. It has no colour, size or corner of its own: they come from `design/tokens.json` through `context.shades`, `context.type`, `Space`, `Corner` and `Time`. Two whole pages show how it is meant: `ui/screens/dashboard_screen.dart` (a figure that leads, what needs the reader, two columns in a window) and `ui/screens/finance_page.dart` (sections with their names in sight, a waterfall, a statement, a balance ahead). `test/kit_pages.dart` has a record, a form in steps, a statement and a register with invented data.

## The look

Black ground with charcoal pieces, or cool chalk with white ones and **one** piece that stays black. Over it whole blocks of colour, and a colour is a matter: `context.hues` holds them (`lime` now, chosen, needs you; `violet` sold and earned; `azure` money in hand; `coral` owed and late; `orchid` people; `teal` and `aqua` in order and what runs; `amber` goods; `sky` what is outside; `mute` the measure).

| Part | What for | Example |
|---|---|---|
| `CenterLight` | the two hues a page falls back on, by its center | `CenterLight(HouseCenter.finance, child: page)` |
| `InHue` | the matter of what is drawn beneath it | `InHue((hues) => hues.azure, child: Columns(...))` |
| `Tile` | a ground: `Rank.lead` (black in both themes, one in a window), `.signal` (lime, one on a page), `.usual`, `.quiet`; inside another tile it draws no second box; `padding:` of a line where all it holds is one fold or one sentence | `Tile(title: 'Cash', child: ...)` |
| `Tile(block:)` | a whole block of colour. Its child is built in a `Builder`, so that `context.type`, `context.shades` and `context.hues` are the ink written on it | `Tile(block: (hues) => hues.coral, child: Builder(builder: ...))` |
| `Tile(onOpen:)` | cuts the corner and sets the round button into it | `Tile(onOpen: (tile) => growPage(tile, page))` |
| `Gripping`, `AboveGrip`, `BesideGrip` | two pieces that hold each other: the foot of the upper one (a lower one that asks for itself: `AsyncSection(called:, grip:)`; `AboveGrip(grip, child: words)` as its last child keeps the words out of the corner and the drawing over them whole) beside the head of the lower (`BesideGrip`). Only where `Gripping.isFor(context)`; otherwise under one another. At such a foot `AboveGrip` holds one short line; a `FoldRow` stands over it, for it would open in half the width. | `Gripping(above: lead, below: waiting)` |
| `Block` | one figure on a block with a small drawing and a foot | `Block(name: 'Net profit', series: net, block: (hues) => hues.violet, drawing: ShareDots(...))` |
| `HueMark`, `SignMark`, `Initial` | the hue beside a name; an icon on a ground of its own; the first letter of a name in a long list | `EntryRow(lead: Initial(customer.name), name: customer.name)` |
| `Later` | a drawing that is asked for after the page is there; `refused` stands where it cannot be had, and keeps no room | `Later(load: ..., beside: answer, builder: ..., refused: ...)` |
| `HeadBar`, `HeadRoom`, `ScreenTitle` | the head of a page: 66 high, and as high as its letters need where they are larger. `CenterLight` lays `HeadRoom`, since a scaffold fixes the height of a head before it builds it | `Scaffold(appBar: HeadBar(title: ScreenTitle(name)))` |
| `hueOfLine` | the one table of hues for the lines of money, so that a line has one colour in the river, the steps and the strip | `hueOfLine('cost_of_sales')?.call(context.hues)` |

The bar of places floats: the page goes out under it, so nothing of it is seen behind the bar or beside it.

A window has one lime block, one to three others, and the rest quiet. A page has at least one pair that grips. Two pieces under one another are not built alike.

## A page

| Part | What for | Example |
|---|---|---|
| `PageFrame` | a whole page: head, cautions, pieces, acts under the thumb | `PageFrame(title: 'Bill 114', pieces: [...], doings: [...])` |
| `PageBody` | the same under a head of its own, inside `AsyncView` or not. What is to be known stands directly under the piece that leads, and before any other | `PageBody(cautions: ..., pieces: [...])` |
| `Section` | a piece with a name; from three on their names stay in sight and lead there | `Section('Cash', cashTile)` |
| `Sides`, `Aside` | two columns from 780 wide, one after the other on a phone; where they stand deeper in a page, `PageBody(hasSides: true)` | `Sides([lead, Aside(waiting), rows])`; `Sides.led([lead, …rest])` where all but the first stand beside |
| `Bento`, `Span` | small pieces beside each other, equally high | `Bento([Span(Wide.pair, child: a), Span(Wide.pair, child: b)])` |
| `PagedList(lead:, find:, note:, order:)` | a list of records that opens on what the server says of all of them; the first rows grip into it, and what orders and narrows them stands in the one line between | `PagedList(lead: ..., find: ..., order: ...)` |
| `PagedList(leadWaits: true)` | the lead tells of itself and of no row: it stands while the rows come, where there are none and where they could not be read, built with no rows for as long. A choice of what the rows are may then stand on it | `StockScreen` |
| `SheetGrip`, `SliverGripping`, `RowsGround` | that hold on its own, where the rows are built as they are read | `final grip = SheetGrip(width)` |
| `MoreAside` | a line that is drawn sideways goes out at the edge behind which there is more | `MoreAside(child: SingleChildScrollView(...))` |
| `openPage`, `growPage` | goes on; from 720 wide the page opens beside its list | `growPage(tile, OrdersScreen(...))` |
| `RegisterLine` | the one line a register opens with: what is shown of how many, the picks that narrow it, and what must be known before the rows | `RegisterLine(shown: 40, total: 1179, counts: '1,179 invoices', picks: [FindPick(...)])` |
| `FindPick` | searching a register from that line: the term in sight, the field in a sheet with the keyboard up | `FindPick(term: q, says: 'Name or number', onFind: find)` |
| `MoreRows` | the last row: the next page in the shape of the rows it will be, what went wrong, the press that asks again | `MoreRows(isReading: true)` |
| `ToTop` | back to the first row, under the thumb, once the reader is well inside a long register | `ToTop(isShown: deep, onPressed: up)` |
| `openWays(groups:, finds:)`, `WaysList` | the map: small blocks for the places of the bar, a block of its colour for each center, pages in as many columns as their names have room for; the field that finds one stands at the foot under the thumb | `openWays<void>(context, title: strings('nav.map'), groups: (sheet) => …)` |
| `CenterPattern(center)` | the light that is a center's own, behind the words of a block of its colour | `Positioned.fill(child: CenterPattern(HouseCenter.legal))` |
| `WhoseMark(name, colour:)` | a company, by its letter on its own colour; without a colour several together | `WhoseMark(short, colour: companyAccent(company))` |
| `CenterNav(purpose:)`, `AreaSwitch(about:)`, `WaysList(about:)` | what a page of a centre is for: one sentence, the one the web keeps behind its mark. It stands under the name of the page in the sheet of all pages, and is heard with the button that opens it; whoever has one page alone reads it under the row. A page does not begin with it. Which sentence belongs to which page stands in `ui/screens/center/purposes.dart` | `purpose: purposeOf(strings, page, under: page)` |

## What leads

| Part | What for | Example |
|---|---|---|
| `LeadTile` | the figure of the page over its days; the finger puts a day in its place | `LeadTile(name: 'Net profit', metric: net, moved: Moved(series), plots: plotsOf(strings, points))` |
| `LeadWords` | where the answer is words and no figure. The tile is named for what it holds and the sentence stands under that name, never as the heading | `LeadWords('Three papers end this month', name: 'Papers ending', act: ...)` |
| `Matters`, `Matter`, `Answer` | what waits, one at a time, answered with the finger or the button; `whose:` is the name it is about, in its own direction under the sentence and never in it | `Matters([Matter(key: 1, what: '...', yes: Answer('Approve', Signs.check, give))], title: ..., emptySays: ...)` |
| `SubjectHead` | a person, a company, a document: name, state, figure, and under the figure what it is | `SubjectHead('Dana Trading', kind: 'Customer', figure: Figure(free), reading: 'Free to use, KWD')` |
| `LeadFigure(grip:)`, `ConfirmedFindings(grip:)`, `WaitingCard` | the leads of the centres, with what is wrong or waits gripping into them | `Gripping(above: lead, below: wrong)` |

## Rows and figures

| Part | What for | Example |
|---|---|---|
| `RowPanel`, `EntryRow` | names and figures; the figure goes under a name it would break. A panel: one hairline under the head, which ends before the button where one stands in the corner; no rule between the rows, nor before the foot, and none at all where there is no row. The sign that a row opens stands on the line of its figure. The `FoldRow`s of one tile keep their figures in one place (`FiguresTogether`): where one name leaves its figure no room, all of them have it under the name | `RowPanel(title: 'Position', children: [EntryRow(name: 'Cash', figure: Figure(cash))])` |
| `NameText` | a name that keeps the way of its own script; what is set apart in it (`isolated`) does not turn the words around it | `NameText('Method: ${isolated(name)}')` |
| `byItsNumber(words)` | words that end in their number (version 3, waiting 12): the number goes into the next line with its word and never alone, also where it was set apart | `Text(byItsNumber('Version ${isolated('3')}'))` |
| `NameAndFigure` | that rule on its own, for a line that is not a row: the figure beside a name that would read there in two lines, under it otherwise | `NameAndFigure(least: column, way: Directionality.of(context), children: [name, figure])` |
| `MatterRow`, `Swipe` | a row that is answered where it stands | `MatterRow(what: 'Rent', due: 'Today', acts: [...])` |
| `Statement`, `StatementLine` | heads, lines, sums, a total; two periods beside each other where there is room; a line breaks the way a row does | `Statement(currency: 'KWD', about: 'As of 15 May', lines: [StatementLine('Revenue', figures: [m])])` — a panel keeps a head of a day and a currency without a title |
| `Pairs` | the facts of a record; a number and a period take the whole line rather than break | `Pairs([('Number', '114'), ('Due', '3 March')])` |
| `Figure`, `Digits`, `Delta`, `Moved` | a metric with its state, bare digits, a movement, a movement with what it was before | `Figure(metric, size: FigureSize.head)`; an answer of words in the same size: `FigureSize.lead.words(context)`, whose Arabic lines keep apart |
| `Basis` | what the estimates of a tile rest on, folded; a sentence true of several is said once | `Basis([('Gross profit', metric)])` |
| `NewsMark`, `EstimateMark` | a state in shape and word; the usual one stays plain | `NewsMark('Overdue', news: News.critical)` |
| `TimeLine`, `Happening` | what happened and what is still to come | `TimeLine([Happening('3 March', 'Paid')])` |
| `MetricHint`, `explains` | the way to what a figure means: the mark, and the whole row as its touch | `EntryRow(mark: MetricHint(metricKey: k), onTap: explains(context, k))` |

## Drawings

Each has a sentence for whoever hears the page, a readout under the finger and a table behind one press. Before a finger is on it a drawing reads its last known place; where that is nought, its highest, named as that. Solid happened, hatched did not (plan, estimate, not known). Time runs left to right in both languages; bars grow the way the page is read.

`Columns` amounts of days or months · `Balance` the columns of the days with the running balance stepped over them · `Bars` names on one scale · `Bullet` one bar against its goal, and with `from` one step hanging where the last one ended, with `gapTo` what is missing up to the amount beside it, as a thinner band in amber · `Parts` parts of a whole · `Reach` from the least to the most · `Reaches` what was said of one period after another: its bounds, what was expected, where it came in · `Gauge` a score with its scale · `Dots` pieces of work · `Spark` beside a figure · `CameAndWent` what came in over the line and what went out under it for each month of a year, hatched where nobody has said anything.

`River` what was invoiced by where it came from, what was taken out of it, and the part that is left as water: it stands up on a phone, enters violet, loses amber and coral, and ends in lime; what nobody can explain is a dotted thread and has a name · `Falls` from a sum to what is left · `Pillars` amounts with a sign on one line, those that are owed hanging under it · `Capsules` how much of a goal is there, the part past the goal hatched where it is not yet · `Streams` threads in the hues of several rows, each row drawing its own part, that run down into one place under them · `ShareDots` a share of a hundred · `CountDots` one dot for each of what is counted, up to 240, and a ring where its state is not known (`unsure`) · `WasNow` two amounts, before and now · `Course` the days in small columns inside a block · `DaysAround` what runs out, each on a line of its own from today to its day, how far it is said in words · `WeekShares` the days of a week by their part, lying where seven names have no room beside each other · `Bodies` a few of one kind as round bodies whose areas are as their amounts · `Strata` layers of a whole, each as thick as its amount and named inside itself · `HouseCurrent` the letter of the house written by its current, while nobody has come in yet (`Door` of `ui/screens/door.dart` stands on it: what is asked rises from the foot of a phone, or stands beside the letter).

`Bars([Bar('Receivables', amount, about: '28 invoices')], measure: Measure(currency: 'KWD', decimals: 3))`

## Acts, choices, fields

| Part | What for | Example |
|---|---|---|
| `Act`, `WordLink`, `RoundAct` | a button; `ActKind.main` for the one act of the page. Words that lead on carry the arrow: `WordLink.on`, `Act(after:)`; words that open something in its place say whether it is open: `WordLink.folds` | `Act('Send', kind: ActKind.main, onPressed: send)` |
| `Doing`, `ThumbBar` | what can be done with a page, under the thumb; the third and the next behind "more" | `doings: [Doing('Approve', Signs.check, approve)]` |
| `Segments`, `Choice`, `Choices`, `ChoiceRow` | one of few, and with `isWide` over the whole line, each by the length of its name; on and off; one of several with a line on each; in a sheet | `Segments(choices: [(1, 'Month')], chosen: 1, onChoose: ...)` |
| `ScopeLine`, `ScopePick` | whom and what a page is shown for | `ScopePick(label: 'Company', value: 'All', onTap: ...)` |
| `NamedPicks`, `NamedPick` | all choices of one piece in sight, each with its name over what is chosen: two beside each other, four where there is room | `NamedPicks([NamedPick(label: 'Ranked by', value: 'Revenue', onTap: ...)])` |
| `StepForm`, `FormStep` | a form with one question at a time, and all answers before it is sent | `StepForm(title: ..., steps: [FormStep('How much?', builder: ...)], sends: 'Send', onSend: send)` |
| `FindField`, `NamedField` | search, on the page and in a sheet; a field under its name | `FindField(says: 'Name or number', onSubmitted: find)`; what asks the server while it is being written takes `onChanged:` with `afterPause: true`; a list on the page is held against `plainWords(typed)`, which finds عُمان as it is typed |
| `SheetFrame` | the clothes of a sheet for one that is opened by itself: `isHeld` where it is left by its buttons alone | `SheetFrame(title: title, isHeld: true, acts: acts, child: fields)` |
| `pickDay` | every question about a day; `act` says what the day will do | `pickDay(context, opensOn: day, first: from, last: until, title: 'Period containing', act: 'Take the period of this day')` |
| `openSheet`, `AboveKeys`, `toast` | a sheet over the page, and over the keyboard; what was done, with the way back | `toast(context, 'Dismissed', onUndo: undo)` |

A name out of the books keeps its own direction and stands where the reader begins: `Text(name, textDirection: directionOf(name), textAlign: readersEdge(context))`. A button, a choice or a search field takes `Ground.raised(context)`: the ground of a tile on the page, the next one up on a tile, a well on a sheet in the dark.

## States

`Shape`, `LeadShape` and `PageShape` while it comes: a page waits in its own outline, the leading piece dark, with a drawing in it only where one comes · `Blank` nothing there · `Again` it did not come · `StateLine([Caution(title: 'Demo data', body: '...')])` what holds the figures back, in one line that opens; a grave one stands open.

## From the shared parts of before

They still stand, as covers over the kit, so that a page nobody has rebuilt yet belongs to the same family. A page that is rebuilt uses the new name.

| Before | Now |
|---|---|
| `SectionCard`, `Card`, `Panel`, `RowsCard` | `Tile`, `RowPanel` |
| `RowTile`, `PanelRow`, `ListTile` | `EntryRow`, `MatterRow` |
| `FactRow` one under another | `Pairs` |
| `MetricGrid`, `MetricTile` | `LeadTile` for one of them, then `RowPanel`, `Bars` or `Bento` by what they answer together |
| `FigureStrip`, and `LeadFigure` without a grip | `RowPanel`; `LeadTile`, `LeadWords` |
| `StatementView` | `Statement` |
| `MoneyText`, `MetricText`, `MetricFigure` | `Figure`, `Digits` |
| `ChangeBadge` | `Moved`, `Delta` |
| `ExplainNotes`, the notes under a grid | `Basis`, `explains` |
| `StatusChip`, `StateChip`, `ToneMark` | `NewsMark`; on a row of a register `EntryRow(state:)`, and nothing at all for the usual state |
| `ProgressBar` | `Bullet`, `Gauge`, `Dots` |
| `TrendChart`, `ForecastChart`, `AnalysisSeries` | `Columns(plotsOf(...))`, `Balance(daysOf(...))` |
| `BarList` | `Bars` |
| `RecordHead`, `PageHead` | `SubjectHead` |
| `ActBar`, `PageAct` | `Doing` in `PageFrame.doings` |
| `FormSheet` | `StepForm` from three questions on; else `openSheet` with `NamedField` |
| `NoteBox`, `Notice`, `StaleNotice`, `FreshnessBanners` | `StateLine`; `PageBody(cautions: FreshnessBanners.cautionsOf(...))` |
| `StateBlock`, `NothingYet`, `Skeleton`, `PanelSkeleton` | `Blank`, `Again`, `Shape` |
| `CenterTabs`, `ChoiceChip` | `Segments`, `Choices` |
| the count over a list, a search field standing on the page, a row of view chips, a sentence about the view | `RegisterLine` with `FindPick` and the views in a sheet |
| `SearchField`, a dropdown for whom or what | `FindField`, `ScopePick` |
| `LinkLine`, `LinkText`, `TextButton` | `EntryRow(goesOn: true)`, `WordLink` |
| `showDatePicker` | `pickDay` |
| `openBareSheet` (a sheet that has its own head and foot), `SnackBar`, `sayDone` | `openSheet`, `toast` |
| `SegmentedButton`, `DropdownButtonFormField` | `Segments`; `ScopePick` or `ChoiceRow` in a sheet |

## What the daily screens settled (home, finance, treasury), for every other screen

These five shapes were settled on the screens the owner opens every day. A screen of another centre follows them and does not invent a sixth.

**The black piece.** `LeadTile`, or `Tile(rank: Rank.lead)` where the answer is not a figure over days. In this order and nothing else: one quiet line of whose and which days; the name of what it holds in two or three words; a mark only where the state is news; the figure; its drawing, as wide as the piece and readable with the thumb; the one or two acts that belong to it. No sentence stands in it that is not the answer: where the figures come from, what they leave out and how they are counted is `PageBody(cautions:)`, which sets one line that opens directly under the piece (`definitions_screen.dart`, `cash_flow_screen.dart`). A page of a group shows the same shape in `GroupLead`.

**A ranking leads with its first row.** Where the whole of its figure cannot be added up, the first row stands on black by its name and is not said again beneath. The pick beside it names the figure the rows are ordered by; a course is "latest first". Bars stand only under the figure of the order.

**What waits is answered in the first window.** Where a matter on lime grips into the black piece, the drawing over it is 104 high and not 132, so that the button of the answer stands over the bar of places on 844 (`dashboard_screen.dart`). A drawing that shows something else than the figure over it waits for the finger with its own name in the line of the readout (`Columns(waitsForFinger: true, atRest:)`), since a day of nought under the profit of a month reads as a second answer.

**Several lists on one page** are pressed on the black piece, all of them in sight and wrapped into lines, each with its count (`matches_screen.dart`): never in one line that runs out at the edge when what waits may lie in the last of them.

**The line of the scope.** Whom and what a page is shown for is one line over the black piece: `ScopeLine` with at most three `ScopePick`, each saying what is chosen in words ("90 days · expected · base"). It is the only thing that may stand before the piece that leads. Company and days of the whole app stay the two capsules of the head (`FilterButton`), never repeated on the page.

**The sheet of choices.** A sheet takes the ground and the clock of its page, also from the black piece. Over fourteen choices it has a search (`showChoiceSheet`). A pick opens `openSheet` with `Choices` or `ChoiceRow`: every choice a row for the hand with one line of what it means, the chosen one marked, and it closes on the choice. Where several choices belong together (horizon, basis and scenario of the cash plan; days and companies in `filter_sheet.dart`) they are groups with a name in one sheet and one press that applies them. One or two questions are asked on a sheet (`openSheet` with `NamedField`); from three on, or where an answer decides the next question, it is `StepForm` on a page of its own (`targets_screen.dart`). A day is picked on the system's own picker.

**A register.** `PagedList(lead:, picks:, cautions:, order:)`: first a black piece made of what the server says of all rows (what is still owed over its ages in `InvoicesScreen`, what was collected over its days in `PaymentsScreen`), and the first rows gripping into its foot under a head that says once how they are ordered and how many of how many are shown, with the picks that narrow them and the line of what must be known (`RegisterLine`) in that head, where the rows begin. `PagedList` sets it so by itself; only what forbids to rely on the rows, and a register without a black piece, has that line at the top of the page. The black piece leaves the first row in sight on 390 by 844. A row is two lines: the name with the figure at the end, under it what differs; the usual state has no word. A register whose rows are matters (pairs to verify, proposals to approve) puts the first one on lime with why it is asked and its answers on it, all of it in the first window, and the next ones as rows that open under themselves (`matches_screen.dart`, `account_kinds_screen.dart`).

**A record.** One page: the black piece with the counterparty, what is news and the amount; then its lines; then the money as a `Statement` with the currency said once; then the facts as `Pairs`; then what other centres know of it. A part that has nothing takes one line (`Tile(padding:)` with `Blank(room: Room.row)`) and not a named, empty piece. What is done to the record stands on its black piece. A paper with versions leads with the one in force and lists the others as rows (`versions_screen.dart`).

**A statement of several columns** on a narrow page is `Against`: what all columns come to stands still at the reader's end, one of the others beside it, changed by its name or a stroke of the thumb; a name stands over its figures where it would have less than a third of the line, and a wide window shows all columns. A drawing of parts on a block of colour (`Parts`) writes the first part whole and each after it fainter, since a block has one ink.

**Large letters.** A sentence that is set large already (the sentence of a matter in `Matters`, the headline on a block of colour) grows by a quarter at most (`MediaQuery.withClampedTextScaling(maxScaleFactor: 1.25)`), so that what it is about stays in the window; running text grows in full. A name beside its bar goes over the bar once the letters are a third larger (`Falls`).

**A value that is a name of the code is not printed** (`operating_expenses`, `month`, `None`): the sentence of the server says it in words, and a figure nobody can read is left to the export (`insights_screen.dart`).

**What all rows agree on is said once**, under the rows it is true of (`group_screen.dart`: one version, one day and one approver for the three governing papers).

## What keeps it so

`dart run test/left.dart` counts literal colours, sizes, weights and corners, and what still stands on the parts of before; `left_test.dart` lets each number only fall, so lower it with the page you rebuild. `node design/phone/measures.mjs --check` finds a literal measure. After a merge that brings screens: `signs.mjs`, `frame.mjs`, `covers.mjs`, `measures.mjs`, `edges.mjs`, `sheets.mjs` in `design/phone/`, then `dart format -l 100`.

The opening pages of `insights_screen.dart`, `assistant_screen.dart`, `search_screen.dart`, `legal/control_tower_screen.dart` and `strategy/office/tower_screen.dart` show how a page of a centre begins: one piece leads with a count or an act, what is first or wrong grips into it, and the rest is shorter.

To see a part or a page: `test/kit_pictures.dart` draws the kit, `test/live_pages.dart` the app itself against a local server, in either language, light or dark, at any width and size of text.

**A list of a centre is one piece.** `CenterList` holds its name, what narrows it, its count and its rows on one ground, also while it comes, where it is empty and where it failed. A page that draws its rows itself (`leads`, `together`, `head`) lays that line into a piece of its own.
