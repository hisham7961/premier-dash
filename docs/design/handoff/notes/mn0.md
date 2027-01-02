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

**Stands (part 6 of 6, two of its three pages):** `QuestionsScreen`, `ConflictScreen` (`enterprise/trust/`).

- `changes.dart`: `AgainstUsual.of` reads found and usual out of the server's sentence as the web does (`trust.js`), `ToldBy.all` gathers by source and lane, `ChangesLead`, `ChangeInHand`, `SourceChanges`. `placesIn` of `trust_words.dart` says with how many decimals an amount is written.
- The changes wait for the contradictions (`_known`), so that the lime does not jump. "Waits" or "Settled" is one pick at the head of "By source" and holds for both lists.
- **For the lead:** `trust/drifts` is asked with `size=50`, `state=settled` and `page`, as the web asks it now. The release before asked it bare: 25 of 35 were seen, and nothing said that there were more.
- **For the owner:** none of this is a new place for an answer: a change was answered in its row before, and a contradiction still only on its page.
- **To look at it:** `/enterprise/questions?entity=1` (35), `?entity=5` (3). Contradictions by hand: `Q=/tmp/premier-v4/tmp/shots/mn0/q; SHOT_GIVE="/trust/conflicts=$Q/c-list.json,/trust/conflicts/5=$Q/c5.json,/trust/conflicts/6=$Q/c6.json,/trust/conflicts/7=$Q/c7.json"` where the app is started (5 to decide, 6 for a reader who may not, 7 decided); `q/mk.php` writes them, run in `backend`.
- **Expect in a proof:** "Nobody has looked yet" (the usual state) and the sentence of every change ("728.49 USD, where 456.16 USD are usual") are the figure and "Usual" of its row; "I have looked" of a row is the row with its check mark; the figures that rest on a change stand once under its source; the sentence of the page is in the sheet of all pages; "Answer" is the three answers themselves; "Source", "Number" and "On" are the heads of the two sides.
- Not looked at: a failed answer, the first day of a house, more than 50 changes, a change that is no figure in a picture (the test has it), a contradiction on a tablet in English.

**Stands (the last page):** `AuthorityScreen` (`enterprise/trust/`).

- `believed.dart`: `Believed` (one kind of data; `firstOf` chooses as the web does), `BeadStrings` (a string a kind, a bead a source: whole approved, a ring by the usual rule, small where it only could count; the finger chooses), `BelievedLead`, `SourcesOf` (one string with its names, on lime and in the opened rows). `BeforeAfter` of `trust_words.dart` draws now and then on one scale.
- The chosen kind is not among the rows; what was decided before for it stands in a panel of its own under the lime piece. Kinds no source tells of are one row.
- A change that waits puts the way to the approvals first (`approvalsLink`), as the web does.
- **For the lead:** the release before could not show what a change does once a source was chosen: it sent the name with the value, and the sheet said "This could not be done". Now the values go, as the web sends them (`origins: ["source:1"]`); `enterprise_trust_test` reads the body.
- **To look at it:** `/enterprise/authority?entity=1`. Approved kinds, a change that waits, expectations and what a change does by hand: `A=/tmp/premier-v4/tmp/shots/mn0/a; SHOT_GIVE="/trust/authorities=$A/mixed.json,/trust/targets=$A/targets.json,/authorities/preview=$A/preview.json"` (`mk.mjs` there writes them, `none.json` where no source tells anything, `reader.json` for who may not ask), and the line for `POST` in `test/live_app.dart` named above.
- **Expect in a proof:** the sentence of the page is in the sheet of all pages; "Usual, not approved" of every card is the ring in the key and the line in the lime piece; "Change who is believed" of every card lies in its opened row; the note of the expectations stands only where there are some.
- Not looked at: a failed answer, `pd_first`, a tablet in Arabic.

**Proof 53052515076** (words, the nine pages of parts 1 to 4) was read in part: no fault, one old line between rows in `AreaScreen`. `EnterpriseSettingsScreen` has its reasons. Open: `QuestionScreen` (twelve fields of the levers; they should lie in the fold "more", to be pressed), `AreaScreen` (the save `POST views/commerce.leaks/file` no press sent, "All that belongs to it"), `WeightsScreen` ("Refuse"), `AlertScreen`.

**Left for ViewPage:** `treasury.outlook`, `tower.*`, `technology.*` were not looked at one by one after the change.

**To look at it:** `node tmp/shots/mn0/views.mjs` (in `/tmp/premier-v4`) prints every view with its kinds of blocks and keys. `/enterprise/AREA?view=KEY` opens one; KEY is the whole name (`supply.lots`).

**Not looked at:** a view that failed, the first day of a house (`pd_first`), a reader who may do nothing, several companies side by side, a register on its second page.

**Expect in a proof:** the name of the first table is said once; its first row is the lime piece; figures that are not known lie in the fold "Not available"; the chip "Open" of the areas and "On" of the companies are gone (the usual state has no word), the companies that are off are one line of names; "Also in this area" of the settings is one panel with "Set elsewhere".

**Judged 1 January 2027, and mended on the views:** what a view answers (`about`) left the lead and stands in the line of the sources, in sight where nothing else would stand there and behind its press otherwise; where the server calls its figures only "At a glance" the lead has the name of its figure; several sentences lead no longer, the register does and the first sentence waits (`excellence.today`, `excellence.holdups`); `commerce.channels` leads with what each channel leaves; a page with nothing but ways on leads with what it does not know (`_spoken`); a sum or an estimate that waits stands under its name and not beside the grip (it overflowed in `treasury.refunds`); a row nobody is named in is called by the next words. **Expect in a proof:** "At a glance" is gone from these leads, `about` is pressed open.

**Mended 1 January 2027, after the judge:**

- `SourcesTold` (`views/sources.dart`) takes the place of `SourceRow`: what lacks something first with its word, its last day at the end; what the sound ones share is one line over them; the same source told twice in the same words is one row (the line over it still counts nine, as the server does). **Expect in a proof:** "Complete" and "Covers …" of every row are that one line; "Covers 1 Nov 2026 – 23 Dec 2026" of a row is its day at the end, and "Covers 15 Dec – 31 Dec" has no year any more.
- `view_file.dart`: PDF, Excel and CSV are one press (`Segments`); a planned file asks when, says it back in one sentence and folds "Name and format". `view_filters.dart`: "Currency and tax" is a fold, and no currency is the choice "Its own" (nothing is sent then, as before). Pressed by hand on `commerce.leaks`: the sheet of the file opens; its sending is held by `enterprise_views_test`.
- A hint may have `by`, a column of the register that answers row by row (`Opening.by`, `_ByRow`): counts on one scale, money one strip a currency, divided by what it is for, no sum written. `treasury.committed` leads with what is late, `tower.risks` with the critical ones by area; the first paper and the gravest matter wait, as on the web (`matters.js`). **Expect in a proof:** the counts 12 and 6 are gone; the first row of `by_kind` is back in its table.
- `WhatMoves` says the company once over its rows where all are of one.
- Looked at by hand: the twelve fields of the levers lie in the fold "More to change" of their company (pressed in English at 390: in the banks, may not be used, expected, comes in these days, costs, suppliers, debts, other costs, and behind a second fold new money, from and to the companies, least that has to stay). "Add another" was not pressed.

**Mended 1 January 2027, the second time** (the pages of the tower and the trust, and the shared parts of the views):

- `AlertScreen`: a matter of one company, looked at under another, says whose it is and how to see it again (`_whose`); before, it said there that the matter no longer wants a hand, which was not so. A test holds it.
- The word of an estimate: `EstimateSaid` (`views/figures.dart`) lies over figures whose word has been said, and each keeps the hatched mark, with the word for whoever hears the page. It lies over `OtherFigures` where the lead is an estimate, and over the rows of a register where all that is known in the figure column is one (`areEstimates`); the word then stands at the head of the column. No view of the 102 has estimates alone, so nothing is said for a whole page.
- What is said of a lead stands right under its figure where other figures or a course follow (`_isSaidAtOnce`).
- `QuestionsScreen`: two lanes and the key beside the grip; the first change to look at begins at some 610 of 844 points, its act stands at about 940.
- `AuthorityScreen`: what an expectation is made of is said also where nothing is agreed yet: the release before said it there. Looked at on a tablet in Arabic: two columns, nothing cut.
- Reasons for `AlertScreen`, `WeightsScreen`, `AuthorityScreen`, `MatchesScreen`, `MatchScreen`, `ThingScreen`, `QuestionsScreen` and the row button of the registers are written from what both walks took down. "Refuse" of the weights was the system's name for the ground behind the sheet of the areas. **Left without a reason:** the press of the areas with its longer name ("Areas" is "Areas, Enterprise Control Tower"; the same on every page of the centre, one for `shared`), figures of `MatchesScreen` that stand under another row's name, the lines of `QuestionScreen` (78, of a walk that did not open the folds), "The name" of `ThingScreen`.
- Not looked at: a failed answer and `pd_first` of these pages, a closed question, a thing that was joined, `RequestScreen` at 1024, the sheet of `view_filters.ChoiceCell`.
- **The hand-over of 1 January, 01:13, is joined in the design branch and not sent, and no proof was asked.** The scanner of secrets stops at commit `da0908ad8` (answers of the server beside the screens, `treasury.leaks.json` and `excellence.improvements.json`, taken out again in `994b638d2`): it reads history. What it names are five names of columns and records of the invented world ("enterprise_assure.columns.up_to_30", "improvement-10"), no key. The lead decides how it is let through. Proof 53065196824 ran over `a0c25b73d`, before any of these mends.

**Mended 1 January 2027, the third time** (what was left of the list, and the tablet):

- On a tablet every page of the piece has the whole width now (`hasSides`): `ConflictScreen`, `RequestScreen`, `AlertScreen`, `MatchScreen`, `ThingScreen` with `Gripping(beneath:)`, so that what follows stands under the shorter column; `QuestionsScreen`, `MatchesScreen`, `WeightsScreen` with their lists under both.
- `ConflictScreen`: the failed answer, a reader who may not decide, a decided one and the refusal because the record changed were pressed by hand. Refused, the sheet goes, the page is read again and what was typed stands in the sheet when it is opened once more (`asked_acts.dart`).
- `QuestionScreen`: six levers before an answer (`_inSight` in `levers.dart`), the others in "More to change"; the reason why no answer came lies in the piece the page scrolls to (before, it stood above it and out of sight). "Add another" opens its sheet; the answers of three questions were looked at whole, with `WhatMoves` and `ToldBlocks`.
- `CenterList(called:)` names a list in its failed answer where the page gives it no title; `QuestionsScreen` uses it. The expectations of `AuthorityScreen` say what they are made of in the head, clear of the line.
- `EnterprisePage`: a company whose work is stopped, seen (`state: stopped` in `/enterprise/center`).
- **To look at a failed answer:** a file called `x.500.json` in `SHOT_GIVE` answers with that number once `live_app.dart` takes the number out of the name; that change and a `type:WORDS` among the presses were made for the look and taken back. The files lie in `/tmp/premier-v4/tmp/shots/mn0/q` (`give-failed.txt`, `center-paused.json`).
- **Left:** the first day of a house (`pd_first`), a closed question, a thing that was joined, more than 50 changes; the kept one on a tablet and its sheets; on a tablet `QuestionsScreen` leaves the place under its lime piece empty, and so does `CenterSwitch` under the count of the companies (shared by the centres). In Arabic the request 447 shows `enterprise_keep.minutes` (PHP).

**Closed 1 January 2027, 02:00** (proof 53070074046 was still queued; whoever comes next reads it with `told.sh`, then `still.mjs … --phone --words`):

- `ThingScreen`: one that went into another says so on lime and opens the other one; no nought of records and no "nobody decided" beside it. `AlertScreen`: "Put off until 8 Jan 2027" beside the state, and in the rows only where those who saw it differ. `MatchScreen`: an answered question says its answer once. Two tests hold the first two.
- The line of the areas ("Areas" is "Areas Enterprise Control Tower") has one reason for the fifteen pages, in `known/shared.phone.json`.
- **Seen by hand now:** an answered match, a joined thing, 120 changes over three pages, the sheet "I have looked", a matter somebody has and one put off, the page sheet and the filters of a view, both sheets of a file, a kept scenario on a tablet and in English at 390, its sheets, the centre off (`pd_first`) and on with nothing (`pd_second`: authority, questions, matches, commerce, weights, what-if).
- **Watch in the proof:** `MatchesScreen`, `POST matches/several` with one ticked: an older walk did not press it here (`enterprise_links_test` does). `AreaScreen`, `POST views/commerce.leaks/file`.
- The Arabic line of days on a matter that is overdue (`DaysAround`, kit): the name stands at the reading side, and so under "Today" and not under its bead.

**Mended 1 January 2027, after the first part of proof 53070074046** (`faults.md` and `clothes.md` empty):

- `RecordSection` (`enterprise/record_of.dart`) holds the record of a page that reads one company: the matter, the request, the contradiction, the match and the thing. Under a company that does not have it, it says "This belongs to …" with the button "See it under that company"; before, it said "This is not here". `RecordOf` in the frame keeps whose it is for as long as the page is open. Another record page of the centre takes it in place of `AsyncSection`. Two tests hold it (`enterprise_links_test`, `enterprise_tower_test`).
- `ViewPage`: the lead begins level with the column beside it; the note of an old answer took eight points where there was none.
- `MatchesScreen`: the box of a question has the key `choose-NUMBER` (`TAP='key:choose-7004|key:choose-7006|Yes, they are one'`). The sheet for two at once was opened by hand, its sending is held by `enterprise_links_test`: the walk does not press "Yes, they are one" a second time once it has pressed it on the lime piece, so `POST matches/several` stays named.
- Of that part everything has its reason but that save. The second part (the pages of the tower, the areas, the questions) was still running.

**Closed 1 January 2027, 03:00** (proof 53070074046 read for `QuestionScreen`, `QuestionsScreen`, `AlertScreen`, `EnterpriseSettingsScreen`, `WeightsScreen`, `MatchScreen`: no fault, every line has its reason):

- `onceSaid` (`views/once_said.dart`, its own test): a reason of the server that says one sentence for every day is said once with all of its days ("on 9, 15–28 December 2026"). It is in `whyLine` and `whyMissing`, so in every view and in the questions; each reason is a paragraph of its own. Before, one box of a question opened two windows of the same sentence.
- `QuestionScreen`: a box of the levers says its unit once to whoever hears the page; a closed account stands level with its figure.
- On a tablet `QuestionsScreen` has the other contradictions under the one to decide, and the register of the changes under both; `EnterpriseSettingsScreen` has what is set elsewhere under the switch, beside the companies (`CenterSwitch(only:)`; the settings of the strategy still leave that place empty).
- `RowPanel` with words and no name over its rows (kit): the words stand as far from the edge as a name does.
- **Left:** `AreaScreen` of that proof is not read (some 7,700 lines over ten areas: the walk opens the views of an area by another way; `still.mjs enterprise '^AreaScreen$' --phone --words`), nor what it says of `ViewPage` (done since, see below). Of its saves `writes.mjs` names `POST views/…/file` of three views and `POST matches/several`; `enterprise_views_test` and `enterprise_links_test` hold both addresses.

**Judged again and closed 1 January 2027, 06:30** (proofs 53070074046, 53074705648 and 53076899636 read, no fault in them):

- `whyEstimated` (`views/opening.dart`): what an estimate or a range rests on stands at the foot of the lead, and of the piece beneath where no figure leads. Since the opening of a view was made, the figures that lead and those beside them said it nowhere. **Expect in a proof:** one more press "Estimate" on some thirty views.
- `RegisterLook`: where the rows open, a column whose cells are paragraphs (more than 140 letters on average) lies in the row (`data.figures`). `DaysAround(isAlone:)` puts the name of a single day under its own bead. A sum and its currency stay together in the reasons of a match; later words of a joined line begin small.
- `AreaScreen` has its reasons: nearly all of its lines were the other eight areas, which the old walk went into from every area. What no page after has was held against the answers of the views: further pages of a register, days that moved on, and the estimates above.
- `ViewPage`, `KeptScenarioScreen`, `RequestScreen` and `ConflictScreen` have no address in the walk; no proof has words of them, they were looked at by hand.
- `POST views/commerce.leaks/file` and `POST matches/several` were sent by hand in both releases, see the last part.
- **For the lead:** the sentence `demand_is_assumed` (PHP, Arabic) has a space before its percent sign and reads "% 6". `enterprise_keep.minutes` still has no Arabic words.

**Mended 1 January 2027, 03:50 UTC (the second judge's points and the lead's words of 03:20 and 03:22):**

- **Both saves were sent by hand in both releases**, over two copies of `pd_mn0`, in copies of the two apps outside the trees (the drawing app answers no `POST`). `matches/several`: the same address, the same body, 200 in both, "Your answer is kept" and two questions fewer. `views/commerce.leaks/file`: the same body in both; the release before is refused (422, "Name at least one company"), for it names the companies in the body alone; this one names them in the address as well. For company 1 a policy of the invented house then holds the file (409) and the sheet says so in both languages; for company 5 the file is made (201) and handed on to be shared.
- `view_filters.dart`: "All" stands under an empty field alone; under a chosen state it said the opposite. `enterprise_views_test` holds it.
- **The reasons of `AreaScreen`**, over the proofs 53070074046, 53074705648 and 53076899636: of the 253 lines the reason "another area" hid without a trace, 236 have reasons of their own now (prices by page, the month day by day, the parts of the road), each held against the page; the one for "any button" is five that name theirs. 17 lines without a reason are as before, of another day's world. Proof 53081049110 was still queued: read `still.mjs` and `hides.mjs` over it, and narrow `"what": "."` further there. It holds some 2,200 lines that have their trace on another area.
- **Code of both releases beside each other:** only begun. The file sheet of `ViewPage` was read in both; of `MatchesScreen`, the filters, `WeightsScreen` and `QuestionsScreen` the old file and parts of the new one. No page is read through. For all pages the keys of their words were compared (none is lost that is not said another way). Their states by condition are still to be read.
- **On the owner's list (PHP, not touched):** `AboutWhatIsWritten.php:34` asks for `enterprise_keep.minutes` in Arabic and for `enterprise_keep.lasts.minutes` in English. The Arabic words exist under `lasts`; it is the key that is wrong, not the words. `demand_is_assumed` has its space before the percent sign in both languages.

**Mended 1 January 2027, 03:46 UTC (`RequestScreen` and `KeptScenarioScreen`, the code of both releases read through beside each other):**

- `RequestScreen`: a budget or a connector named large had lost the way to its record, which the release before had on the name. "Open the record" stands under the name now, where the server gives an address and the reader may open it. Several answers under one label ("What is new", five times for a connector) are one answer. `enterprise_tower_test` holds both. Looked at: 427 (`?entity=5`) and 435 (`?entity=1`) under `/enterprise/tower/requests/`, Arabic and English, 360 at 1.5, 1024.
- `KeptScenarioScreen`: nothing is lost. Of a closed one the server sends no blocks, no decisions and nothing that came, and the page says why it is closed, as before. The three forms of what came (waits, cannot, soon) stand under "What it is for".
- Not touched, on the owner's list (PHP): the two sentences named above. `:demand %` is the one place in `lang/ar` with a space before its percent sign.

**Mended 1 January 2027, after 04:00 UTC (`ViewPage`, `MatchesScreen`, `KeptScenarioScreen`: the code of both releases read beside each other):**

- `ViewPage`: where a register or a comparison leads, the figures beside it lost what is said of them (`marketing.overview`, `marketing.funnel`), and those nobody knows lost their names and the reason; `OtherFigures` says both. A register whose one row was told above lost what is said of it, and the reason of a figure missing in that row: both stand on that piece (`Opening.saysOf`). The first step is one this reader may open (`openingOf(mayOpen:)`). In a comparison what is missing is in sight with why and whose, and what estimates rest on opens (`whyMissing(isOfEstimates: false)`). Three tests hold these (`enterprise_views_test`, `enterprise_blocks_test`).
- `MatchesScreen`: a row says what both sides hold for a reason where their names do not say it (amount, day, number). `enterprise_links_test` holds it.
- `KeptScenarioScreen`: read, nothing is lost.
- `sayable.py phone mn0`: what it names on `QuestionsScreen` ("I have looked") and `WeightsScreen` ("at least") is false, the words stand in `trust/changes.dart` and by their whole key in `weights_screen.dart`. Its other lines were only looked at from the end of the list, not gone through.
- Proof 53081049110 has ended; it began before this change. See `told.sh 53081049110`, then `still.mjs enterprise … --phone --words`.
- Of proof 53081049110 `still.mjs` still names two lines of `MatchesScreen` (`POST matches/several`, sent by hand in both releases, see above) and the lines of `AreaScreen`, whose last ones are choices of the page sheet (comparison, currency, tax); those are not read, nor `hides.mjs` over it. The kept proof is asked: 53085890405 (`AreaScreen`, `ViewPage`, `RequestScreen`, `MatchesScreen`).

**1 January 2027, after 04:30 UTC (the two points on the server's words, and the words of proof 53081049110 read to the end):**

- `KeptScenarioScreen`: the sentence of the assumed demand reads "6 %" in Arabic, its figure on the left and the sign on the right as in every other share of the page (`ProseText` sets it apart; looked at enlarged, scenario 20). What the server puts in is a gap, in both languages. Nothing to mend in the app.
- `RequestScreen`, 447: the key is printed twice (back within, loses at most). It is the server's (`AboutWhatIsWritten.php:34` asks for `enterprise_keep.minutes`, the words lie under `enterprise_keep.lasts.minutes`), on the owner's list; not touched. The app shows what was sent and does not guess a time for a plan somebody is to approve. What `FOR_THE_REPORT.md` says of its cause is not right: the dictionary has the words, one line asks for the wrong key.
- `NameText` of the kit: on an Arabic page Arabic words that go on into a long Latin name begin at the right edge ("قرار ينتظر جوابك: Do we begin …" began with "Do we"). `kit_test` holds it.
- Proof 53081049110: every gone line of `AreaScreen` and `MatchesScreen` has a reason by its own words, each held against the page (the filters opened to their last choice, the list of areas in the view `tower.areas`). `hides.mjs` over `AreaScreen` was read: nothing of it is lost; the way to another budget stands on `marketing.budget`. 13 lines "less" remain: the same thing said fewer times, for the areas are walked once and not nine times.
- **Left:** read proof 53085890405.

**1 January 2027, after 04:30 UTC, `ViewPage`** (every view of the tower, of technology and `treasury.outlook` looked at one by one, which was still left; `bash /tmp/premier-v4/tmp/shots/mn0/z/d.sh NAME CORNERS VIEW…` lays views on a sheet; those of the tower lie at `/enterprise?view=…`, not at `/enterprise/tower`):

- `technology.recurring`: a page no source tells anything yet opens on its unknown figures with the first step on lime, as `technology.staying` does; it was the state and nine rows of "Not available". With a choice made, or with no figures to name, the state says it as before.
- `technology.clouds`: where the sum that is asked for is not known and the others are noughts, it leads as "Not known" with why and its days; before, "Credits and refunds 0.000" stood over the days of another figure.
- More than two meanings of unknown figures lie in "What each figure means" (`ground_phone.dart`).
- Colours (`hueOfTile`): "Not known" is graphite, "Budgets over a limit" coral; both were teal.
- Of sentences joined in a row the earlier ones give up their full stop ("than usual., Next step").
- Two tests hold the first two. **Expect in a proof:** "Nothing is connected for this yet" on `technology.recurring` is "Not known" with "Connect a service"; the sentence of each figure there is in the fold.
- `RequestScreen` was looked at once more (447, 442, 427 in both languages): nothing to mend in the app.
- Proof 53085890405 was still running; it was asked before this and before `NameText`.

**Judged again 1 January 2027, 05:00 UTC:**

- `marketing.overview` was the one view of 102 that led with the count of a register though its figures are known ("By account 2"). It leads with what is left after advertising now, the end of the steps, over what was ordered and what was spent on one scale (`Hint.lead` may name a block of steps; `Opening.isEnd`). **Expect in a proof:** "What was spent" is no heading there any more, the piece is called "Left after advertising"; "Spent on advertising" stands in that piece.
- `QuestionInHand` says how sure it is ("Likely") over its reasons; the release before had it as a badge on the first row too.
- `MatchesScreen`: where the list did not come, "Look again now" stands under the failure (`stays`).
- `RegisterLine(act:)` draws its act only where there are cautions (`kit/page/register.dart`, `StateLine` with none is empty): a `CenterList(act:)` without `notes` loses it. Not mended here; `accounts_screen`, `cases_screen` and `advice_screens` are to be looked at, when their list fails and when it holds nothing.
- Proof 53085890405 is read to its end: no gone line is without its reason. The reason `"."` of `AreaScreen` hides two lines without a trace there, both told by the server and on their own view. Of the older answers of `QuestionScreen` only what the walk asked in the areas beside it remains.
- Kept scenarios are reached by `menu:nav.whatIf` with `TAP='name of it'`, the questions by their own words.

**1 January 2027, after 05:15 UTC (the code of both releases beside each other, state by state; `sayable.py --beside` and `--unread` read whole):**

- Read through in both releases: `AlertScreen`, `RequestScreen`, `WeightsScreen`, `EnterpriseSettingsScreen` with its switch, `ConflictScreen`, `AuthorityScreen`, `MatchScreen`, `MatchesScreen`, `ThingScreen`, `QuestionsScreen`, `AreaScreen`, `QuestionScreen`, `KeptScenarioScreen`, the frame `EnterprisePage`. Of `ViewPage` only the page itself: its parts (`opening_of`, `opening`, `figures`, `table`, `course`, `view_block`) were not read again after the judge before.
- **Lost, and back with a test of that state each:** a weight with places after its point was rounded (`WeightsScreen`); the rule by which an open question was found (`MatchScreen`, `QuestionInHand`, so the first question of `ThingScreen` too; `ruleOf` leaves it out where the evidence says the same); two amounts of the same digits in two currencies were drawn as one (`Compared`); what both sides hold for a reason where only their records say it (`MatchesScreen`); what to do about a change, for a reader who may not answer it, and the figures of every change where those of one kind of data differ (`QuestionsScreen`); the contradiction in hand and the choice of what was settled, where the changes did not come (same page); what a closed area is about, and the areas and companies of the tower where its pages did not come (`AreaScreen`); keeping an answer that has no three cases (`QuestionScreen`).
- Mended beside it: an answered request says what it was asked for; where the contradictions did not come, the page says only of the changes that there are none.
- Clean: `AlertScreen`, `EnterpriseSettingsScreen`, `ConflictScreen`, `AuthorityScreen`, `KeptScenarioScreen`, the frame. What `sayable.py` still names of these pages is said in other words or by a key put together.
- None of these had a reason over it: the walk never came to those states.
- **Left:** the parts of `ViewPage`, state by state. Proof 53091301315 was still running and began before this. `hides.mjs` wants `--words` for these pages; its 42 lines without a trace were looked through by name: areas and prices the walk reached out of another area, and choices of sheets; none was opened on a page again.

**Judged 1 January 2027, after 05:30 UTC (the two things left open: the parts of `ViewPage`, and the reasons of `AreaScreen`):**

- **`ViewPage`, every part read whole in both releases beside each other, state by state:** `opening_of`, `opening`, `figures`, `table`, `course`, `view_block`, `sources`, `view_filters`, `view_file`, `view_page`, `dashboard_part` (ten files; `view_question` and `view_scope` are the same in both).
- **Six things lost there, and back, each with a test that fails without it (`enterprise_views_test`):** which one does better, where its question leads (`commerce.channels`); how the row that waits stands where only its tone says it, and what of that row nobody knows; the name of the figure in a register of one row; from when sources tell where no two tell of the same days, and how well where no two agree; "This page needs further access", where a page closed as a whole also did not know something. Under a first step stood "Nothing can be done from here" when the other steps were not this reader's: gone. None of these had a reason over it. A row that waits is named as its register names it where its first cell is a stroke (`namedBy`).
- Drawn with two answers changed by hand for it (`commerce.channels` told which does better, `treasury.position` with one company and two cells nobody knows): the server at hand tells neither. A page closed as a whole was seen in its test only, not drawn.
- Clean: `figures`, `course`, `view_block`, `view_filters`, `view_file`, `dashboard_part`.
- **`AreaScreen`: the reason `"."` is gone** (it hid 6,473 lines). What it hid was held by the matcher of the proofs against the area's own address, then 1,017 names one by one: 872 were found by comparing (the same words, inside a longer line, or told by the server for that view), 145 had no such match and were read by hand, some against pictures and some in the code alone. No loss found. What each area is about was on no page the walk reached; it was drawn: all eight stand under `tower.areas`. 43 narrow reasons stand in its place, one for each area and kind of thing, with the words they are for, and some for the filters of the connected systems (the walk pressed "No filter" and came back with nothing; the sheet was opened in both releases, its fields are all there). `still.mjs enterprise '^AreaScreen$' --phone --words`: 10 of 10 whole.
- Not seen by a walk, looked at by hand or in the code: `marketing.budget` in a month that has spending (its days are drawn by `CoursePart`, which a test holds), further pages of `supply.buying`.
- The 399 lines `hides.mjs` named without a trace are in those counts: the days of the budget, the prices by page, the parts of the road. Their reasons were narrow already.
- **Expect in a proof:** one more name over registers of one row, "Checked" or "Complete" beside a source that stands alone.

**Where it stands (2 January 2027, 02:45 UTC).** Built, judged, read in both releases to its end, joined. Not closed: 53096152591 (all 15 pages, every window) came back without a fault and not clean. What it names of EnterpriseSettingsScreen, AlertScreen, QuestionScreen, MatchScreen and QuestionsScreen was looked at by hand on 1 January and is no loss (reasons in `known/`). Open:
- `AreaScreen`, 160 lines, none of them weighed yet. Most of those looked at come from one press, an alert of marketing ("needs attention") that opens another view than before: parcels, couriers, days of delivery are said to be gone behind it. Then products told fewer times over their tables, "Filters 0 filters set" in English, and for a reader of marketing alone the piece of the connected systems that need attention. Its 43 narrow reasons were written against the first window alone; English, tablet and the other readers were not behind them.
- `POST matches/several` (MatchesScreen) is sent by no press of this walk. Earlier notes say it was sent by hand in both releases; the walk does not come to it.
