# The parts of the strategic center

Pages of the center are built out of these and of the parts of the application named at the end. All of them
read the answers of the server as they come: `Said` is `{ key, text, text_ar }`, a figure is what
`Domain\Strategy\Figures\Figure` gives, a score what `ScoreDesk` gives, evidence what `EvidenceAnswer` gives.
What is null is shown as not known. Texts of a page are handed over translated.

## Asking

| What | How |
|---|---|
| One answer | `useStrategyResource((ask) => ask('/brands', { page: 2 }), { also, ready, of })`: about the company in view, asked again when the view changes |
| A list | `useStrategyList((ask, params) => ask('/brands', params), ['status', 'q'], { also, under, of })` gives `rows, meta, filters, isNarrowed, set({ status }), clear()`; the filters stand in the address |
| An act | `useStrategyApi().post('/brands', body)` and its kin, under `DecisionBar`, or `LegalDialog` with `useAct` |

## The page

| Part | Takes | When |
|---|---|---|
| `StrategyPage` | `title, subtitle, whose, within`; slot `actions` | Around every page: heading, trail, the view |
| `CenterRegion` | `title, subtitle, resource, is-empty, empty, withheld, stale, framed, plain, quiet, rows`; slots `default="{ answer }"`, `actions`, `empty` | Around everything that is asked for. It says waiting, empty, failed, offline, refused and off, so a page writes none of these. `framed`: a table that runs to its edges; `plain`: tiles beside each other |
| `CenterRegister` | `label, list` (of `useStrategyList`), `notes, exception` (`label, held, lens`), `lenses, on, lacks, withheld`, `opening` (`line` for a head of one line), `drawn, hue`; slots `acts, bar, default`, `drawing` for what leads the list, `second` for the piece under the signal | A list of the centre with its count, those that want somebody, its narrowings and its pages |

## Saying

| Part | Takes | When |
|---|---|---|
| `SaidLines` | `said` (list), `title`, `tone` (`danger` for what blocks) | Any sentences of the server |
| `GapsNote` | `gaps` | What is not known yet, under an answer |
| `StandingChip` | `standing` | Whether a statement is recorded, stated, seen, estimated or unknown, in a word |
| `UsualLine` | what `useUsual` gave | What most statements over it share: how known, as of when, how sure. A row that differs says so itself |
| `SeverityChip` | `severity` | Critical, high, medium, low, and nothing else |
| `ConfidenceNote` | `confidence` | How sure, with the reasons folded |
| `FreshNote` | `as-of, stale` | As of when, and whether that is too old |
| `CoverageNote` | `percent, plain` | How much of what counts is known; `plain` beside a figure |

## Figures and records

| Part | Takes | When |
|---|---|---|
| `CenterFigure` | `label, figure, lead, source, as-of, stale` | One figure with its days. `lead` for the one a page is about |
| `TowerCard` | `card, asks, line` | One matter that leads elsewhere: its count, title, state, a sentence and `asks`, the question it answers. `line` for what is watched or stands as it is: a dot in the hue of its state and its count at the end |
| `ScoreCard` | `title, score, name-of(key), confidence, as-of, stale` | A score with its parts, and the reason when there is none |
| `ScoreRose` | `title, score, name-of(key), confidence, notes, none, grips`; slots `part="{ part }"`, `acts`, default | A score that leads its page: a petal for each part, hatched where nobody knows it |
| `BesideLanes` | `parties` of `{ key, name, isOurs }`, `measures` of `{ key, label, note, values: { [party]: { at, words, why } } }` | Ours beside theirs by the same measures: a lane each on one scale, ours heavy. What is the same for all, or known of nobody, is one line |
| `RowsByKind` | `kinds` of `{ key, name, means, hue, open, rows }`; the slots of `RowList` | Rows that fall into a few kinds, each said once at the head of its own |
| `SaidRecord` | `kind, hue, said, quoted, line, open`; slots default, `acts`, `beside`, `under` | One record that is a sentence: large, with one quiet line of where it comes from, and beside it what it rests on |
| `StatementList` | `rows` of `{ key, title, says, note }`, `evidence-at(row, fact)` (the address that answers); slot `acts` | What is known about something, line by line; two sayings that disagree stand side by side |
| `FactValue` | `fact` | One value of a statement in a cell of one's own |
| `EvidenceList` | `evidence, most`; slot `acts="{ one }"` | What an answer rests on, for and against, inside a page |
| `EvidenceDialog` | `path, what`; emits `close` | The same in a sheet, asked for when it is opened: the evidence itself, or a record with `evidence` in it. `StatementList` opens it by itself |
| `LawCard` | `standing, title` | What the legal center says. Never a sentence of our own about law |
| `LawLink` | `link, may, keep(link)`; emits `done` | A question for the compliance center, and the address where it was taken up there. It decides nothing |
| `ModelWords` | `words, by` | Something put into words by a model, with who wrote it, from what and when. It is kept nowhere |
| `ProjectFigures` | `figures, name` | What the feasibility engine made of a project: its cases side by side, what they rest on, what each lever would change. Its form is `lib/strategy/project.js` |
| `CompareTable` | `things` (with `chosen`, and `says` for one sentence in place of its lines), `lines` (with `keep`), `caption`; slots `cell-<line>` | Two or more things beside one another. What is the same for all is said under it, what nobody knows is named in a sentence; on a phone a block for each line |
| `CasesRange` | `cases` of `{ key, name, worst, base, best }`, `currency, label, goals, write` | The cases of several things on one scale, in one currency |
| `plans/GoalWay` | a key result | Its way from the start to the target: solid as far as it came, hatched as far as it is expected |
| `StageBar` | `steps, at, stopped` | The step something is at |

## Pieces that lead a page

They were made for one page and serve any that has the same question.

| Part | Shows |
|---|---|
| `look/SeenLanes`, `look/StandColumns` | When each followed thing was last seen, a lane each; and all of them gathered by how they stand |
| `look/MovedField` | What moved, as the step it took from before to now |
| `look/UseScales` | What was used of what is allowed, what is expected yet, and the limit |
| `know/RecordHead`, `know/RecordSides`, `know/OpenedRecord` | A record that is open: what it is, what waits, what it rests on beside it; and one that is not there |
| `know/DecideChosen` | What waits for a word in a list, ticked and answered in one press |
| `know/VersionLine`, `know/RowCounts` | The versions of something in their order; what the rows of a brought table would be |
| `markets/GapShelves`, `markets/GapNames` | What is missing by kind; the names under the kind they are |
| `spend/MonthRoom` | The money of a month as one room with its days under it |
| `board/CameOf`, `board/HeldTrue` | What came beside what was expected; how often what was foretold held |
| `marks/NearField`, `marks/ValueCourse`, `marks/StandMark`, `marks/VisitMark` | Told in `docs/design/CHARTS.md` |

## Charts

| Part | Takes | When |
|---|---|---|
| `ChartFigure` | `title, says, days, unit, method`; the chart as slot | Around every chart: what it shows, its days and unit, how to read it |
| `ScatterPlot` | `points, across, up, groups` (three at most), `label, height` | Two measures of the same things. It brings its own list |
| `StepMatrix` | `entries, across, up, across-steps, up-steps` | Likelihood against effect and the like. It brings its own list |

`TrendChart`, `ForecastChart`, `charts/Bars` and `WaterfallChart` of `components/` serve for time, an expectation,
a ranking and a change taken apart.

## Said once

`useTellApart(columns, rows, { keep, of })` gives the `columns` that tell the rows of a table apart, the `notes` for those that
do not, and `isQuiet(row, key)` for a cell that says the usual thing and is only read aloud. `useUsual` does it for statements.

## Acting

`DecisionBar` takes `acts, act(key, body), approval, desk` and emits `done`. An act has `key, label` and where
needed `main`, `danger`, `reason` (asks for one), `body` (asks once more), `fields`, `held` (why it cannot be
done now) and `approval` (it opens a request and does nothing itself). While a request waits the bar shows it.

## From the rest of the application

`AskingTalk` with `useAsking(subject)` wherever something can be asked about: turns, offered questions, the box and
the microphone; what stands before the first question is its slot `start`. `DataTable` for every list, with `TablePager`, `SearchField` and `FilterBar`; `FirstFew` and `FoldedPart` for
what is long; `PlainForm` and `LegalDialog` for writing; `OpenableLink` for whatever leads to another record.
A column of `DataTable` with `pick` stands in the corner of its card on a phone, one with `nothing` leaves its line out of a
card where the row has nothing to say, and `framed` draws the frame where nothing around the table does. `FoldedPart` with
`says` is a card of its own that tells its first line while it is folded.
Cards of unequal height in one row stand in a grid; the parts keep their contents at the top.
