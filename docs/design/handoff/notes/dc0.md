# dc0: the main dashboard, its tools, and the closing of the books

Tree `/tmp/premier-v4/wt/dc0`, branch `wt/dc0`, served on 8503. Kept current as the work goes.

## Where it stands (29 December)

All twenty pages were built anew before this turn; none had its line. Each was looked at here in pictures taken from this tree
(Arabic and English, light and dark, 1440 and 390), judged, and mended where it was weak.

| Page | Judged | What was mended in this turn |
|---|---|---|
| `dashboard` | holds on wide; mended for a phone | the lime matter is read whole (two lines), what else waits follows it on a phone, the companies stand beside each other (Twin, lying), the thirty days as a table for a reader, "Ask about this" can be pressed, the drawings' parts carry no name of their own |
| `insights` | holds | on a phone the orbit is a picture and every check is read by name behind one fold, so the first matter stands in the first window; a finding's codes are words or stay with its link |
| `statistics` | holds | the leading answer stands as columns (a period is a sum); a figure nobody has is a quiet word |
| `explorer` | holds, nothing changed | the question is a sentence of pressed words, the answer under it |
| `targets` | holds | the one act stands at the head of its list; a pace ahead is teal, not lime; the list in the dialog is joined by a comma |
| `reports` | holds | a finder by name in the library; under a finger the names are pressed, not the volumes |
| `abc` | holds, nothing changed | |
| `dashboards` | holds | a pattern chosen on the page is not asked again; "what needs you" says how many wait and which first, lime only while something does |
| `definitions`, `exports`, `decisions`, `subscriptions` | hold, nothing changed | subscriptions and decisions have nothing to show in the invented world but their states |
| `legal.closing` | holds | a longer period's name is read whole on a phone |
| `legal.closing.period`, `.people` | hold, nothing changed | |
| `legal.audit`, `.year` | hold | the skyline of checks is a picture under a finger; the rows are pressed |
| `legal.audit.check` | holds | the band in the lead says what it is of |
| `legal.audit.finding`, `.comparison` | hold, nothing changed | |

## The second turn (29 December, evening)

- `dashboard`: the matter that waits is drawn beside what it is measured by, with how many others wait; it says that nothing does only
  when every check has answered, and has its own words while they run, when they fail and when they may not be seen.
- `explorer`: four questions ready to press before anything is chosen; how it is counted is asked once something is.
- `decisions`: seen with seven decisions in it. What a decision is about is a name, else its companies, never the code it is filed under; today is
  the day of the house.
- `dashboards`: the count and the press of a pattern stand at the two ends of its foot.
- `legal.closing`: approved periods are links with who approved them said once. `legal.closing.period`: what is still open is named in the lead.
  Who did the steps is said once where one person did them.
- `legal.audit`: the checks stand in groups by how grave it is, each row pressed whole. The skyline says the highest of each colour.
- `legal.audit.year`: the skyline has the whole width where nothing is urgent.
- `statistics`, `targets`, `reports`, `exports`, `definitions`, `abc`, `subscriptions`, `legal.audit.finding`, `legal.audit.comparison`,
  `legal.closing.people`: looked at again, nothing or little changed.

## Shared parts changed

- `components/marks/Twin.vue`: `lying` (bars lie on demand; one line where the place is wide); the key's signs keep their names.
- `components/marks/Units.vue`: the inner drawings carry no name of their own.
- `components/marks/Orbit.vue`: `each` (the name of a fold): in a narrow place the bodies are a picture and every matter is read by name.
- `components/AnalysisView.vue`: an unknown figure among `figures` is a quiet word.
- `components/DashboardWidget.vue` with the new `components/insights/WaitingInShort.vue`.

- `components/figureText.js`: `isolateFigures` keeps a Latin name of several words, or one that ends in an abbreviation, whole in an Arabic sentence,
  and takes apart two figures that were fenced as one ("30 من 31").
- `components/marks/Orbit.vue`, `components/legal/audit/ChecksSkyline.vue`: where they are pictures their bodies are neither links nor buttons.
- `lib/legalAudit.js` `recordName`: a month or a day beside an account is read as one.

## Settled, and binding others

- A drawing whose bodies are too near for a finger is a picture in a narrow place; the same matters stand by name under it (Orbit, ChecksSkyline, the shelf of reports).
- Lime is not worn for what is merely good (a target ahead of its pace is teal).

- Every sentence the server sends goes through `isolateFigures`.
- A piece says that nothing waits only when everybody asked has answered.
- What all rows of a group share is said once over it.

## Handed over

- RUN 52518350554: six pages as they stood before the mends (`found/dashboard-58ebb161`).
- RUN 52528249477: the twelve dashboard pages after the mends.
- RUN 52625026097: `closing-8f06914b`, `closing-ef57b977`, `dashboard-8febd5b5` are read and have their reasons. The job of `dashboards|explorer|reports|targets`
  was stopped after half an hour with three openings done, so it said nothing of them.
- RUN 52638985527: all twenty after the second turn, in five specifications.

## After the judging

- `reports`: a drawn answer keeps the inset of its card; a table alone runs to the edges. A cell of a register is read as words (`wordsOf` in `ReportsPage.vue`):
  shares with two places, days in the reader's language, codes by name (`reports.check.*` for the checks of the data). A remark longer than 90 letters is a `NoteLine`.
- `components/AnalysisView.vue`: a gap says its reason in short, and the whole sentence stands once under the table. This holds for the explorer, the statistics and the widgets too.
- `components/charts/Course.vue`: the ground under a line ends where the line does, dashed part included.
- `components/current/river.js`: the last bend begins earlier where the river is short, so the profit never falls as a cliff.
- `components/layout/ListAndReading.vue`: `--both-row` sets how high a row of the list is (64px where nobody says).
- `components/DashboardWidget.vue`: a chart without a name of its own says by what it is grouped.
- `components/layout/Gripping.vue`: the corner a `step` gives away is cut from the box of what stands beside, so everything of the lead under it is pressed
  (`PDF` on `exports`). While something is open in that piece nothing is cut.
- `components/ScopePill.vue`: `exports` and `dashboards` say and change whose figures they are of, as the release before did.
- `abc`: the bars of the ranking wear the hue of their class, and the button of the drawing opens class, share and cumulative share as a table.
- `legal.audit.year`: "The last run" stands under the coral block with how many checks could be made; where nothing waits the subtitle says it.
- `ChecksSkyline.vue` grows with its piece (190 at least, 150 on a phone).
- `figureText.js`: a number that belongs to a Latin name after "of" stays in it (`Box of 24`).
- A date beside a matter says what it is: `decisions.filed`, `legal.closing.filedOn`.

## After the last look

- What a page is for stands behind one mark at the end of the row of its pages: `PageHeader` hands `subtitle` to `frame/PageAbout`, which puts itself into `#bar-purpose`
  of the shell, where `purpose` goes too. A record keeps its line. `usePageLine` gives `now` (what holds on this page now, a line) and `usual` (behind the mark).
- `reports`: a remark stands under its row (`under` of `DataTable`), a sentence that holds for several lines of a statement once at its foot with a number
  (`StatementTable`), and the reports that cannot be answered are named apart (`lib/reportShelf.js`).
- `AnalysisView` is given the title over it as `under` and says only the currency where the title names the figure.
- `statistics` on a phone: one round button opens the tax, all history, the assistant and the Explorer.
- `ScopePill`: `/admin/thresholds` has its pill, since its list is limited to the companies chosen. The others in `HAS_NONE` ask the server nothing of the choice.
- The heat of shares ends in "Lowest" and "Highest" (`HeatScale` `is-share`).
- The files (`exports`, `explorer`, the package of a closing) were made and opened in both languages. Their look is a matter of `dp0`: the head is the old navy, a sheet
  holds its figures as text and an Arabic one does not run from the right, the report names no currency although its rows hold money.
- The paper behind the tax (`ClosingFigures.taxWorkingPaper`) is no file: the server answers with its lines and the page of the period draws them.

### What the proofs found last

- A bar of filters that is as wide as what is in it could fold and unfold without end, and the page stood still with it. The width it
  has once it is folded counts as too narrow now (`lib/foldAtWidth.js`). It was met on a report grouped by its currency.
- The list beside a report was as tall as the window although it begins under the bar, so that every short report scrolled. It ends in
  the window it begins in.
- A page of one record in the legal center gives what it is for as `purpose`, and it stands behind the mark in the bar. As a `subtitle`
  it was in the page and never seen.
- What contributed nothing has no place in the order of the concentration: a dash, and no number beside its bar.
- A reason in `coverage/known` is held against the bare words of a line: neither its kind before it nor the part it stands in after it.
- A cell of a report whose name the books have in one language stands in both (`cellWords` in `lib/reportShape.js`): the name of a tax was
  an empty cell in Arabic, wherever it led to its document.
- On a phone the shelf of the reports is a picture, and its volumes are no buttons.

## The last judging (30 December)

- `statistics`: with or without tax is a pill of the bar (`BarField`), the parts and the rest are one row, and the great drawing ends in the first window
  with the ten highest periods under it. The Explorer is the page beside it.
- `legal.audit` of a company with books of its own: its days stand in the row of the parts (`#audit-days`), the entries read are the figure of the blue piece.
- `legal.audit.finding`: where nothing is set beside each other the facts run under both pieces (`#finding-facts`), so the lead is as low as what it says.
- `subscriptions` was seen alive with answers put in its way in the browser (movement, renewals, cohorts); in Arabic it speaks of the recurring revenue.
- Not judged yet: the files of the reports, of the Explorer and the package of a closing, which wait for `dp0`; and the parts of an audit that is running or asked for.
