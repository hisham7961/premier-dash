# mn0: the areas of the connected companies, in the app

**Stands (part 1 of 4):** `AreaScreen`, the frame `EnterprisePage`, `EnterpriseSettingsScreen`.

- **The opening of a view** is `enterprise/views/opening_of.dart` (what leads, what waits, what is left; the phone's part of `lib/enterprise/composition.js`, with one line a view in `_hints`) and `views/opening.dart` (`ViewOpening`, `OtherFigures`). It is on every view already. A lead is a figure, a register (its count as dots by tone), a sentence, or what is not known yet with the first step. The row, sentence or lead told on lime leaves its own part (`rest`).
- The lime only where the link opens for this reader (`context.opens`); the same words on a plain piece otherwise.
- At most three figures of the same measure stand on the scale of the lead; two others in the colour of their matter (`huesOf`), the rest in rows; a nought is no block.
- `ViewBlockCard(isHeaded: false)` for a register whose name its lead has said. `CoverageLine` is one line under the lead.
- What a view answers (`about`) is the last words of the lead, and in the line of the sources where nothing leads.
- `ViewBar` with `asks` puts the page before the company, for every page that asks in a sheet of its own.

**Stands (part 2 of 4):** `ViewPage`, all sixteen kinds of blocks.

- A register (`views/table.dart`, `RegisterLook`): name, state in colour only where it wants a hand, the figure at the end and its name once over the column; a figure most rows do not have makes room for the next; what two thirds of the rows agree on is one line over them; more than one further column lies in the row, which opens (`FoldRow`) with its way in it, otherwise the row leads on itself; bars only where the server ranks by the figure.
- A course is drawn on the lead (`Opening.course`) where nothing is counted beside it. Bare noughts are one line. Reasons are one `StateLine` at the foot (`whyLine`), on a lead in full (`whyMissing`).
- `paths` is one road: under each step the ways that were meant, in sight the ones that were not. A timeline is the kit's `TimeLine`.
- A register whose first row is told under it: over the name its state, else its day, else its figure (`_tells`).
- In the kit: `TimeLine` tells an opening entry as one thing, `StateLine` is at least 48 high.

**Stands (part 3 of 4, two of its five pages):** `QuestionScreen` and `KeptScenarioScreen` (`enterprise/whatif/`).

- `cases_drawn.dart` (`CasesOf`, `CasesLead`, `CaseLane`, `LinesOfCases`, `WhatMoves`) is the web's `drawnOf`: which lines share a scale, whole as far as every case goes, hatched between the outer ones, a stroke at the middle, a bead where what came lies. `levers.dart` (`LeverRows`, `foldedOf`, `dayOfAll`) is the web's form; `what_if_parts.dart` has `restOfAnswer` for both pages.
- An estimate is marked once, on the figure that decides; what that rests on is said in "To know".
- `TableBlock` read no table without a count of its pages (`all: null`), so every table of a what-if answer said that the app cannot read it, in the release before as well. It reads them now.
- **To look at it:** `menu:nav.whatIf`, `RANGE=last_month`, then `TAP` with the words of the question. A kept one with what came of it, one that is closed, one with a decision: `SHOT_GIVE="$(cat /tmp/premier-v4/tmp/shots/mn0/w/give2.txt)"` where the app is started. `test/live_app.dart` answers no `POST`, so an answer is seen only with `&& !_given.keys.any(request.url.path.endsWith)` added there for as long as one looks (never committed).
- **For the lead:** with two kept scenarios `views/what-if` answers 500 outside production (lazy loading of `follows`, PHP): the walk then sees no question and no kept one. The database of this tree holds one (20) for that reason.
- **Expect in a proof:** the sentence what a question works out stands in the line under the forms; "Now", "As of" and "Estimated" of every lever: the day is said once on the lead, the reason in the line at the foot of the piece; "Name" for another part is asked in a sheet; "What may come of it" is the answer itself at the head; the two seldom acts of a kept one are round buttons.
- Not looked at: the sheets, a failed answer, a kept one in English at 360.

**Left of part 3:** `AlertScreen`, `RequestScreen`, `WeightsScreen` (`enterprise/tower/`), old layout, sources not read yet but for the first lines of `alert_screen.dart`. The web has them at `docs/design/pages/enterprise.md:263` to 284.

**Left for ViewPage:** `SourceRow` (`trust`) is a row of the old kind; `treasury.outlook`, `tower.*`, `technology.*` were not looked at one by one after the change.

**To look at it:** `node tmp/shots/mn0/views.mjs` (in `/tmp/premier-v4`) prints every view with its kinds of blocks and keys. `/enterprise/AREA?view=KEY` opens one; KEY is the whole name (`supply.lots`).

**Not looked at:** a view that failed, the first day of a house (`pd_first`), a reader who may do nothing, several companies side by side, a register on its second page.

**Expect in a proof:** the name of the first table is said once; its first row is the lime piece; figures that are not known lie in the fold "Not available"; the chip "Open" of the areas and "On" of the companies are gone (the usual state has no word), the companies that are off are one line of names; "Also in this area" of the settings is one panel with "Set elsewhere".
