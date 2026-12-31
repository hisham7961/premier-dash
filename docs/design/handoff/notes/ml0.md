# ml0: the front rooms of the law, its risks and its cases (the app)

**Stands:** ControlTowerScreen (`/legal`): ConfirmedFindings on coral, `_Standing` on black gripping into it, NeedsYou on lime, then the rest; `AS=reader` has no words under a flag. Everything of it is built of the kit (`tower_parts.dart`, `tower_pieces.dart`).
`each_company.dart`: over every company, `TAP='شركة خط الأرز القابضة ش.م.ك.م|legal.frame.everyCompany'` on any page with several companies. The first of `figures` is the one read over all of them: it stands at the end of each row, its name once at the head, its dots (up to 40) or bar in the hue of its tone. What presses of the others has a word and a shape.

**Settled for the pages after this one**
- A page in two columns says `LegalPage(hasSides: true)` and lays its regions in `Sides([... , Aside(...)])` inside its one section: what leads and waits first, the rest as `Aside`. Without the flag the page stays 760 wide at 1024.
- `gripped(context, above:, below:, deep:)`, `LeadsOn`, `SmallWords` in `area_pieces.dart`.
- `ConfirmedFindings(today:, asked:)`: with the day of the answer the first one leads with how long ago it was. `AcrossCompanies` and `DutiesByStanding` in `tower_parts.dart` serve StatusScreen too.
- Where another piece is black, `EachCompany(rank: Rank.usual)`: CasesScreen has two black pieces over every company until that is said there.

**Stands:** StatusScreen (`/legal/status`, `?entity=1` for the company with a breach): confirmed breaches on coral with the share gripping in, or the share with the nearest day gripping in; each standing a press on the black piece; the rows in one register whose shared reasons are said once over them. Over every company `EachCompany(grip:)`. MissingLines and UncoveredPlaces (`duty_pieces.dart`) stand inside a FoldRow.
**Stands:** CalendarScreen (`/legal/calendar`): four weeks on black, the chosen day named over them and open beneath, what passed on coral as one figure that opens a panel, the months folded; the filters are the round button of the black piece (`TAP='tip:Filters'`).

**Stands:** LegalPage (every page of the law in the frame): the company is under the name (`whose_company.dart`, `TitleOfWhom` in `screens/center`), the period or the country beside the row of pages, long words on a line under it; a company that is only planned and a register turned off over the lead; whose books are read at the foot. `RegisterAtRest` and `WhatItNeeds` are one FoldRow each.
**Stands:** DutyScreen (`/legal/status/12?entity=1` broken and asked of the owner, 10 at risk with no evidence, 18 three pieces of evidence waiting, 1 an override to approve, 2 something missing, 11 met, 15 exempt): `duty_lead.dart` leads, `LifeLine(late:)` is coral from the day it should have been over.
- A page of one record in two columns says `RecordPage(hasSides: true)`; `RecordName(beneath:)` holds what belongs to the name.
- A sheet opened from a record says of which one: `about: itself` (`duty_part.dart`).
- The tests of a page with folds open them all as they open the page (`_unfold` in `legal_duty_test.dart`); no expectation changed.
- `uncoveredIn(places)`: a place in which every subject has a rule is not named among those without one.
- In a test a press on something that is now a round button is still `LegalScreen.tap(label)`: it looks for the words of a Tooltip too.

Look at it: `drawn.sh ml0 OUT.jpg '/legal' ar-light-390,en-dark-390 HEIGHT=2400`. Not seen: the first day (`pd_first`), a company that is only planned with its note over the lead, a tower with nothing confirmed wrong, the folds of the shares and the amounts opened.

**Proof 52963962109** (31 December): fetched. StatusScreen in it is the older one. **ControlTowerScreen has 166 lines without a reason yet.** To look at before a reason is written: “No total” (`legal.tower.notAdded`) is gone from the rows of the amounts; the place of a company with nothing measured (Kuwait, Delaware) is no longer in its row; the ways to a closing period and to a case behind “Show all 12” of audit readiness. The rest looks meant (Approved rules: In force is the usual state; a finding begins with its number; one press for the group and the page).
**Proof 52967100323** (31 December): StatusScreen, CalendarScreen: read, reasons in `known/legal.ml0.json`. Two lines of CalendarScreen are left open: “رجوع” twice before and once now on the tablet, and a “2” read twice before under Dates. Found by it and mended after it: what a date rests on (our own date, recorded and not checked) was not drawn on the chosen day; an opened month says how far off a day is once at the head of the day.
Meant, for the reasons: “Checked” beside a date is gone, since it is the usual state; “Any status” stands in the line of the filters once something is narrowed; “Due” before the day of a duty is gone, the end of the row is its day; the counts of nought are gone from the piece that leads.
Also meant: the company and the period are no longer in a row of their own; the group and the page are named once; the sentence about the books is at the foot; “Kuwait” is gone from the subjects without a rule where each of its subjects has one.
Kept in `pd_ml0`: two decisions about the tax ledger of company 1 that ml0 made up to see `RegisterAtRest` (the database does not let a decision be deleted); the register itself is on again.
For whoever has the server: the Arabic for evidence that stands says that it proves the duty was met, also on evidence that shows it was not (duty 12).
**Proof 52972015023** (31 December): DutyScreen, and StatusScreen and TaxPositionScreen under the changed frame; not read yet.
**Proof 52976332630** (31 December): CalendarScreen as it was mended; not read yet.

## Inbox, everybody's work, approvals, outside (phone)

- `work_rows.dart` holds what they share: `WorkTurn` (one matter at a time on the signal), `WorkRow`, `DuePosts`, `WaitedBand`, `StagesOnWay`.
- `LegalPage(pick:)` puts a choice of the whole page beside the row of pages.
- Not seen: the inbox and everybody's work at 1024 after the last change and in large letters, a first day, a reader; the sheet of filters of everybody's work; attempts made from outside.
- The proofs 52972015023, 52976332630 and 52963962109 are unread.

**Stands:** WorkspaceScreen (`/legal/workspace`): the questions in black, their threads running into the box on lime (`question_streams.dart`, `question_box.dart`; the threads are `Streams` of the kit); the assistant switched off, which is what the server of the tree says, has dotted threads and what can be read without it gripping in; an open conversation has the answers on the page, then the questions, then the box.
- To see it switched on, start the app with answers by hand: `SHOT_GIVE="/ai/status=FILE,/memory=FILE,/ai/conversations/7=FILE" phone.sh ml0 8533`; the files lie in `/tmp/premier-v4/tmp/shots/ml0/w/` (`status.json`, `memory.json`, `c7.json`).
- The web shows a figure under four of the questions. The app does not: its page of the release before read neither the duties nor the risks here, and `_phone.md` allows no new reading.
- Not seen: an answer while it is being waited for, an earlier conversation that could not be fetched, the tablet with something asked before, a reader.

**Stands:** ExecutiveReviewsScreen (`/legal/workspace/reviews?entity=1` with two, `?entity=3` with none) and ExecutiveReviewScreen (`/legal/workspace/reviews/1?entity=1`): the conclusion in large words on black over beads or bars of what is open, asking for the next one on lime, the reasons on amber. `review_pieces.dart` (standing, reasons, `BeadKey`, `FoundBead`) and `review_steps.dart` (the steps).
- `LeadsOn.more` (`area_pieces.dart`) is the press that lets more stand in its place, without the arrow; `newsOfSignal` (`compliance_pieces.dart`) turns the signal of any record of the centre into `News`.
- The server answers one reason with its code (`executives.because.sales_taxed_abroad`); `reasonOf` has the words of the server's own finding for it.
- Meant, for the reasons: “What the review concludes” stands over the conclusion only in the register, a review is headed by its day; “Step 1:” is the number before the name; “Finished” is gone where a review ended as it should, its day says it; “Done” of a step stands inside the step; the tone of a finding is a bead, named in the key and to whoever hears it.
- Not seen: a review that failed or is under way in a picture (its test holds), a reader.
- The sheet that asks for a review is the shared `AskSheet` (`FormSheet`): its fields still wear the look of before, for every page of the law.

**Stands:** LegalHistoryScreen (`/legal/workspace/history?entity=1` with 228 records, 2 and 4 with few): how long ago the last thing happened on black over a dot for each record, each kind a press that lights its dots; the days as one thread (`history_days.dart`). Filters: `TAP='tip:Filters'`.
- Meant, for the reasons: “State:” and “By:” are in the quiet line without their labels; “The day it was recorded here” is said once at the foot for what always stands under that day; lines that read alike are one with “Show all n”; the kinds have their count on the black piece.
**Stands:** OfficerScreen of the law (`/legal/officer?entity=1` with leave and 27 suggestions, `?entity=3` without leave): `OfficerHours` in `officer_pieces.dart`, the suggestions in `officer_suggestions.dart` (`WorkTurn` on lime, then four folds), the runs as rows.
- Meant: the last run is the first row of the runs and no longer a part of the leave; “Finished” has no word on a run; what a decided suggestion came to stands in its line with who and when; “Let it work” is on lime while nobody has let it.
- Not seen: the officer working weekly, stopped, or for a reader who may not decide; a suggestion followed from a link; a history with lines kept back from the reader.
**Stands:** OfficerRunScreen (`/legal/officer/runs/1?entity=1`, three things left undone): how it ended on black over `RunCourse` (`officer_run_course.dart`: a bead for each thing a step left, a ring for each it could not do), what it could not do on amber, the numbered steps, the facts. Its test is `legal_officer_run_test.dart`. A run at work and one that failed: answers by hand, `SHOT_GIVE="/officer/runs/1=FILE"`, files `run-now.json` and `run-failed.json` in `/tmp/premier-v4/tmp/shots/ml0/`.
- Meant, for the reasons: “How it ended” is not written over the ending; “Set off” is the line under the name of the run; “3 things could not be done.” is the head of the amber piece with its figure; “step: what: 4” is the reason, its step beneath and its count at the end; “Done” of a step stands inside the step; the kind and the state all records of a step share are said once; records it read that have one name are one line with their count.
- `StepNumber` (`review_pieces.dart`) numbers the steps of a review and of a run.
**Proof 52987128968** (31 December): InboxScreen, EverybodysWorkScreen, ApprovalsScreen, OutsideScreen, legal/WorkspaceScreen, ExecutiveReviewsScreen, ExecutiveReviewScreen, LegalHistoryScreen, legal/OfficerScreen; not read yet. 52972015023, 52976332630 and 52963962109 are not read either.

**Stands:** RisksScreen (`/legal/risks?entity=1` with 19 open, `AS=reader` without amounts, every company by `TAP='شركة خط الأرز لتجارة المستلزمات الطبية ذ.م.م|legal.frame.everyCompany'`): `WhatTheyMayCost` over `RiskGrid` on black, `ConfirmedRisks` gripping into it, `RiskRows` under their severity, `BehindTheCost` and `RiskForecast` after them (`risk_lead.dart`, `risk_grid.dart`, `risk_rows.dart`).
- `penaltyOf`, `basisWords`, `deadlineWords`, `riskTitle` in `risk_words.dart` say one risk in words; RiskScreen can use them. `RiskMarks` and `LegalDeadline` are used by the risk alone now (and one row of an expansion).
- Lime is for whoever may work on a risk (`legal.manage_obligations`), coral for whoever may only read.
- Meant, for the reasons: “Always shown” stands on the lime piece; a count of nought (late, proposed) is gone; “Possible”, “Open” and “nobody is dealing with it yet” of a row are one sentence under the list; severity is the heading of its rows; “Found” is the round button of the black piece until something is chosen; “Open risks by severity and likelihood” is what the grid is called for whoever hears it; “How these figures are worked out” is two quiet sentences at the foot and the first line after the register.
- Not seen: a first day, a company with nothing recorded, the grid pressed in a picture (its test holds), the register narrowed, a grave breach at another company alone.
**RiskScreen, CasesScreen, CaseScreen are not thought anew**; only looked at.
- RiskScreen, meant: the penalty on black over `LifeLine` from the day it was found to the legal day (coral once `is_overdue`, the server's word), its name in `RecordName` with the company beneath; what `_next` offers, else the first task that is live, grips into it on lime; then the work, what shows it, the cases, the rule, the closing, each one panel; the facts, what was worked out and the history are folds. `duty_lead.dart` is the nearest pattern. Its rows of evidence say “Seen in our own records” and “None, no file here” on each: once under the list. “Legal deadline” on the black piece of before is unreadable in light (`LegalDeadline` inside `FigureRow`).
- Risks 1 (fine decided, three cases, two tasks), 2 (worked out, can be confirmed), 7 (proposed by the assistant), 3 (a range) are worth a look. The test opens it by pressing its row in `legal_risks_test.dart`.
- CasesScreen, meant: the next day of any case large with how far it is, over the line of days of the others, as the web; what is late in coral; the rows with stage and who. CaseScreen: the next day, over the stations violation, objection, appeal; what was decided before what it is about. CaseScreen 1 is decided with two that followed it.
**KEPT** (31 December): RisksScreen, OfficerRunScreen, joined and not proven yet (`proof.sh --kept ml0` asks at once). 52987128968, 52972015023, 52976332630 and 52963962109 are still to be read.
