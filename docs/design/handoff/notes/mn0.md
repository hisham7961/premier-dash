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

**Stands (part 4 of 5):** `AlertScreen`, `RequestScreen`, `WeightsScreen` (`enterprise/tower/`).

- A matter: its words over what it is worth, or the days it has stood; who has it on lime with every act in sight (`ActBar(isEven:)`). Those who saw it say only what the head does not say (`_besides`). A closed one (404) says that it no longer wants a hand.
- A request: what it is about is large, what is asked where the server gives only a number; `decidedOf` puts its lines in order, whom it is for and its version lie last. `TowerRepository.request` hands over the whole answer that `waiting` read before (same address), so that one that has its answer says which, by whom and when.
- The weights: the kinds of company on one drawing, the rest a register. Weights that wait stand before the drawing on lime.
- **To look at it:** `/enterprise/tower/alerts/guard.incident-43?entity=1` (days), `enterprise.case-51?entity=5` (worth, a day gone), `/enterprise/tower/requests/447?entity=1` (to decide; `AS=enterprise_chief` made it himself), `442` (answered), `/enterprise/tower/weights?entity=1`; weights that wait: `SHOT_GIVE="/companies/1/score-models=/tmp/premier-v4/tmp/shots/mn0/t/models.json"` where the app is started.
- **Expect in a proof:** the facts of a matter that stood in rows; "Open" of a request to somebody who may decide is "Read and decide" as before; the sentence over a request stands under its act in other words (`changesWhen`); weights that stood in rows are written in the bands and said in one line.
- **For the lead:** `enterprise_keep.minutes` has no Arabic words where a request says how soon a plan has it back (server, request 447): the key is printed. Not of the app.
- Not looked at: a matter somebody has already or that is put off, a request at 1024.

**Stands (part 5 of 5, three of its six pages):** `MatchesScreen`, `MatchScreen`, `ThingScreen` (`enterprise/links/`).

- `two_sides.dart`: `SidesMark` (two circles, closer the surer), `Compared` (a thread for each value: torn, shared, or told by one side alone), `FaceToFace`. `QuestionInHand` of `match_parts.dart` is one question on lime with yes and no, for the list and for a thing.
- `CenterList(title: '', leads:)` draws the whole register, `row` is empty then; `about.narrow({'kind': ''})` takes a narrowing back.
- **For the owner:** the first question of the list and the open question of a thing are answered where they stand, with the same address, sheet and reason as on the page of the question. What a yes moves is told only on that page, one press away.
- **To look at it:** `/enterprise/matches?entity=1`, `/enterprise/matches/5905?entity=1` (differs), `7004` (the same name), `/enterprise/things/10?entity=1` (seven records), `1918` (two open questions).
- **Expect in a proof:** the sentence of the list stands in the sheet of all pages; "Is X the same as Y" of a row is the two names; "This one" and "The other one" are the two sides of one piece, a heading only where a side has several records; "Choose those that do not belong" is gone while something is ticked; "Take back" stands under its decision and no longer behind a mark.
- Not looked at: a question that has its answer, a side that is not shown, a thing with decisions or joined into another, several ticked questions in a picture (the test ticks and sends them), a failed answer.

**Not begun:** `QuestionsScreen`, `ConflictScreen`, `AuthorityScreen` (`enterprise/trust/`). The web: changes as lanes of one source each over the same days with what is usual dashed, the first contradiction or change on lime; a contradiction as two amounts on one scale with the answers as choices on lime; the kinds of data as threads to the sources that count for them (`enterprise/threads.dart` has `Threads`). The invented business has no contradiction (`trust/conflicts` is empty), 41 or so changes, and no approved source: a conflict wants an answer by hand.

**Left for ViewPage:** `SourceRow` (`trust`) is a row of the old kind; `treasury.outlook`, `tower.*`, `technology.*` were not looked at one by one after the change.

**To look at it:** `node tmp/shots/mn0/views.mjs` (in `/tmp/premier-v4`) prints every view with its kinds of blocks and keys. `/enterprise/AREA?view=KEY` opens one; KEY is the whole name (`supply.lots`).

**Not looked at:** a view that failed, the first day of a house (`pd_first`), a reader who may do nothing, several companies side by side, a register on its second page.

**Expect in a proof:** the name of the first table is said once; its first row is the lime piece; figures that are not known lie in the fold "Not available"; the chip "Open" of the areas and "On" of the companies are gone (the usual state has no word), the companies that are off are one line of names; "Also in this area" of the settings is one panel with "Set elsewhere".
