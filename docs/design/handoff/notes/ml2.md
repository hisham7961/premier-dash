# ml2: rules, what keeps them, what-if (the app)

**Stands:** RulesScreen (`rules_screen.dart`): the sheet of places and subjects leads, what is being prepared grips into it on lime.
JurisdictionsScreen: the seals of the places with law, under them the list by country. JurisdictionScreen: one large seal; its subjects open on their rules (`_Law`, `RuleInForce`); what fetches for itself (`PlaceWalks`, `DraftsFromTexts`, `SourcesLookedFor`, `PublishedRates`) is one line each in one panel, `PartOfPlace` in `place_parts.dart`, open where something waits.
RuleVersionScreen: the clause (`Clause`, `WayMarks` in `kit/draw/law.dart`), the next step on lime or the day in force on sky gripping into it; the cases and the trying of the rule are one panel (`_Proof`); what it looks at, the way (`StepsTaken`) and its versions are `PartOfPlace` lines. Versions to look at: 1 in force, 38 with conditions, 101 replaced, 131 a case fails, 132 to be checked, 134 by a model, 135 invented; `AS=reader` is somebody whose step it is not. `legal/rule-versions/ID` is the address of its answer.

WriteRuleScreen: six steps under the clause they build (`RuleSoFar` in `rule_so_far.dart`); `/legal/rules/versions/132` with `TAP='legal.source.correct'`, a new rule from `/legal/rules/packs/64?version=38`.
SourcesScreen: read in time over the lanes (`laneOf`, `ReadingLane`), the changed text on lime (`ChangeInFull`), rules that disagree as pairs, the rest one line each. SourceScreen: its state over its lane, on lime the change or the first decision nobody settled (`_decisions`, `_open`), then its texts (`SourceTexts`); a page nobody entered is `FoundSource`. TextScreen: whose text, then the words on one sheet. Look at sources 1, 113 (a change), 116 (late), 119 (never read), 133 observed, 134 set aside, 135 taken up. The texts of a rule are `RuleTexts`.

**Settled for all pages of the centre in the app**
- A page of no company and no period has its one choice (country, day) in the row of the pages: `LegalPage` does it by itself (`_isOneChoice`), `AreaSwitch(scope:)` draws it; the name of the page is not said a second time there.
- `kit/draw/law.dart`: `HeldFields` (a place and its subjects as a line of fields, `Held`), `LawSeal` (the same as a ring, for a place).
- A form with questions that may stay open gives them to `FormSheet(mayWait: {...})`: they stand under one line and open by themselves when one of them is wrong.
- A class of the centre holds at most 520 lines and draws nothing itself: a drawing belongs to `kit/draw` and takes days and figures, not answers of the server.
- `Gripping`: the lower piece sets its name in `BesideGrip(grip, child: Headline(...))` and has no `Tile(title:)`; words at the foot of the upper one keep to 0.46 of its width. Words under the name of an `EntryRow` are `about`; `under` stands under the figure.


**Left on RulesScreen:** the adviser from outside still reads the old list of `_OnRecord`; look at the first day (`pd_first`), viewer and tablet.
Pictures: `phone.sh ml2 draw '/legal/rules,/legal/jurisdictions,/legal/sources,/legal/rules/versions/1,/legal/jurisdictions/1,/legal/sources/1'`.

A row whose words may be none gives `about: words.ifAny` and not an empty text, or its name stands too high. A panel without a title of its own inside `PartOfPlace` is `RowsCard(title: null)`.

**The changed text, activities and monitoring**
- ChangeScreen (`change_screen.dart`, `change_steps.dart`, `changed_text.dart`): change 1 waits, change 2 is accepted; without the right to decide there is no lime.
- IndustriesScreen, IndustryCoverageScreen, MonitoringScreen: company 1 has records, the company they open on has none; both are worth a look.
- SubjectScreen and an earlier look are one part, `LookInFull` in `look_pieces.dart`: `/legal/monitoring?entity=1&subject=missing_invoices` has looks before the last, `subject=tax_thresholds` one that could not see everything.
- DiscoveryScreen: `AnswerBand` (`kit/draw/law.dart`) leads and stands in every row; `_CutBy` cuts the same answers by place, company or activity; a place with several companies opens on them, narrowing the page to a place is the pick in the head. `openDuties` opens the duties of a company there.
- PresenceScreen: `Stays` (same file) on the lead, the country whose answer waits on lime (amber where the reader cannot ask), its records in a panel. `/legal/cross-border/presence?entity=1` has two, the company it opens on none. `AnswerRow(isBare: true)` is the answer on a tile of its own; CrossingScreen, AgreementScreen and TaxStandingScreen still use it as a row.
- Not seen for both: a tablet for PresenceScreen, the first day, several countries at once.

**Controls, technology and what lies under them** (written by whoever did ComplianceScreen)
- ComplianceScreen stands: `DuesDrawn` over `DueDays` (`kit/draw/dates.dart`) leads, `duesUnder` in `compliance_dates.dart` lets what passed grip into it. Over every company `EachCompany(drawn:, without:)` leads; `RequirementsCard` is a dot a requirement. Look at `/legal/controls?entity=1`, `/legal/technology?entity=3` (no dates), and every company by `TAP='<name of the company>|legal.frame.everyCompany'`.
- ComplianceAreaScreen is begun and not thought to its end: its lead ("Applies here" over the days) and its fold by country stand, the panels under it do not (`compliance_panels.dart`, `compliance_checks.dart`, `compliance_workflows.dart`, `compliance_reports.dart`, `compliance_budget.dart`, `compliance_register.dart`). Meant for them: a tool (internal_controls, compliance_workflows, sanctions_screening) draws the first piece itself, as `OPENS` on the web; a register shows what wants something, and what holds is one line of names that opens; the registers without entries are one line. Areas to look at: privacy (17 to 24), licences_permits (1, 2), employment_labour (4 to 6), contracts (many incomplete).
- ComplianceEntryScreen, ComplianceRequirementScreen, ComplianceRunScreen, GovernanceScreen were only looked at. Meant: the entry leads with its standing over its time from issue to end, the date on amber or coral gripping into it; the requirement with its state over `ReadingLane` from the last look to the next, the look on lime only where it is wanted; the run (id 1 of company 1) with `WayMarks` and the step that waits on lime; governance with its decisions in time over the lane of what is registered, what waits on lime, as on the web. Addresses: `/legal/controls/licences_permits/records/1?entity=1`, `/legal/technology/e_commerce/requirements/39?entity=1`, `/legal/governance?entity=1`.
- `newsOf` in `compliance_pieces.dart` is the state of a record as `News`; `farOff` says how far a day is.

**Guardrails** (the whole centre of them stands; `/legal/guardrails?entity=1` has three that wait, the company it opens on none of its own)
- `kit/draw/gate.dart`: `AtGate` (passes, marked, waits, ends), `Gate` large, `GateLane` for lines under each other on one post, `GateMark` before a name. `atGateOf` in `guardrail_gate.dart` puts the server's codes on it; a policy that does not hold is `isPlan`, hatched. The usual outcome of a list has its mark and no word (`says:` for whoever hears it).
- `AtTheGate` is the black head of WhyScreen, GuardrailDecisionScreen (19 waits), GuardrailPolicyScreen (2 in force, 4 waits for approval) and of the form that writes one. A line of one operation opens on why at once, one of several opens in place.
- `ActSheet` and `FormSheet` take `about`: what the act is done to, by name, under the title. Sheets of the centre that end, refuse or confirm something give it there. `Happening` with no day and `saysSo` is its words alone.
- Tests of these pages read lines that stand directly under each other; a row's words under its name are one line with breaks in it.

**The simulator and the run of a workflow** (all four stand, handed over on 31 December)
- SimulatorScreen: `Roads` (`kit/draw/roads.dart`) leads; `_toldOf` says of each scenario its question, whom, where and whose it is, on lime and on teal as well. A name somebody typed goes through `written`, never `named` alone: a per cent in an Arabic name drifts otherwise.
- ScenarioScreen (`/legal/simulator/1`): a folded part says what lies in it, `liesIn` (names) and `countsOf` (counts) in `scenario_words.dart`.
- ScenarioCompareScreen: `TAP='legal.scenario.compare|Six people in Dubai|Sell to the Emirates|key:pick-done'` on `/legal/simulator`.
- ComplianceRunScreen: `/legal/controls/compliance_workflows?entity=1` with `TAP='الآن:'` (English `Now:`).
- Not seen: large letters (`SCALE=1.5` changed nothing in the drawing), the first day, the tablet of the last three, `WhatDiffers`, `NoRuleSays` and `Findings` drawn. `WhereDecided` and `RunsAbout` have no words yet.
- `legal_compliance_test.dart`, "one requirement says who asks": the page of a requirement no longer says "A document changes no status. An assessment does."; it goes back on ComplianceRequirementScreen.
- The seven proofs of the pages before were not read by whoever built these four.

**Judged on 30 December** (the first fifteen screens): all pass, their words are in `done/legal.ml2.json`. RulesScreen still wants the words of its maker for the page and for `RulesInForce`; the parts HeldFields, AnswerBand, ChangeInFull, PartOfPlace and the tabs of LookScreen want theirs too. The proofs 52812239178, 52805825577, 52781415258 name what has no reason yet: `still.mjs legal '^(…)$' --phone`; only the list was read: the hand-over of ChangeScreen and the counts of DiscoveryScreen still stand in the code, everything else in it still has to be held against the page, and the reasons are not written.
- `ReadingLane` and `Stays` run from left to right in both languages; a date inside such a row takes the direction of the page (`textDirection: way`).
- `AskSheet(mayWait: {...})` folds what may stay open, as `FormSheet` does.

**Judged on 30 December** (the second fourteen): ComplianceScreen, GuardrailsScreen, GuardrailPolicyScreen, GuardrailDecisionScreen, WhyScreen and AnswerSheet pass with their drawings and parts. Every line of the proof 52837070990 has its reason. Back, for the old page still stands in the new colours: ComplianceAreaScreen under its lead, ComplianceEntryScreen, ComplianceRequirementScreen, ComplianceRunScreen, GovernanceScreen, SimulatorScreen, ScenarioScreen, ScenarioCompareScreen; what is meant for each stands above.
- ComplianceAreaScreen: the sentence on what the area is for stands before the answer and belongs behind the mark at the head; in contracts six rows say the same three sentences, which are said once over them; internal controls has two black pieces, and "Not known" leads where the control that failed should.
- `Pairs`: a short fact that would stand alone in its row takes the whole line. While a decision waits, who and since when stand on the lime alone.

**Judged on 31 December** (ComplianceRunScreen, ScenarioCompareScreen, both beside the release before and the web): neither was built anew, both go back; `RunsAbout` and `WhereDecided` go with the run.
- ComplianceRunScreen: `phone.sh ml2 draw '/legal/controls/compliance_workflows?entity=1' ar-light-390 TAP='بدأ في'` (English: `Started on`) opens run 1, one step of three done. Meant: the black piece holds the workflow, what it is for (it opens that record) and `WayMarks` with "1 of 3"; the step whose turn it is grips into it on lime with its day, who does it, "mark it done" and the document; to whoever may not write it stands without lime. Under it one line a step, what was done opening on who, when, the note and the paper. To stop the run is the last act, behind "more". A day turns amber only for the step whose turn it is.
- ScenarioCompareScreen: opened from the simulator with two chosen. The button of `PickSheet` reads like its title, so a press by its words never reaches it: give it a `Key` for the drawing. Scenarios 1 and 2 of the list have amounts on both sides. Meant, as on `/legal/simulator/compare/1,2` of the web: the names once at the head and each with a sign or a place of its own, never again under every line; only the lines that differ on the black piece, amounts on one scale (hatched, for they are supposed) and counts as dots; what is the same in all once on sky; why a figure is missing folded under them; up to five scenarios by `Against`.

**ComplianceAreaScreen, 31 December, and what is left of the four**
- The area opens with the part of `_opens` it has (controls, screening, invoices, cases, every way to work), and whether it applies follows on a plain tile; else that leads. What the area is for lies in "How to read this page". A register (`RegisterCard`) lists what wants somebody, says once what is true of all of them (a sentence, who looks after them), and holds what stands as it should in one line of names (`liesIn`) that opens; registers without entries are one such line.
- Left there: the parts in `compliance_panels.dart` (all but the order), `compliance_checks.dart` (its black piece says "not available" where the control that failed should lead), `compliance_workflows.dart`, `compliance_reports.dart`, `compliance_budget.dart`; every company at once. Seen in Arabic, light, 390 only (contracts, privacy, internal_controls).
- Said of no page yet: `ItsDraft._begin`, `RunsAbout`, `WhereDecided`, `RunRow`.
- The eight proofs of the pages before were not read.

**The record, the requirement, the governance and their form** (stand since 31 December; ComplianceAreaScreen does not, see above)
- A record carries its name on its black piece (`RecordName`), its answer is `LeadWord` (grows by a quarter at most), and nothing stands between the bar and it. The nearest day grips into it: `_Stands.clockOf` puts the clock of a country first where it runs out before the entry's own days. Look at `/legal/controls/licences_permits/records/1?entity=1` (ends soon), `contracts/records/12` (waits for a second person), `contracts/records/13` (its day passed), `/legal/technology/privacy/records/24` (a clock).
- `LifeLine(awaited:)` draws a day that has not come as an amber ring; `happened` stays a full bead.
- `QuestionSheet` folds, where something is required (a filter never does), from five questions on what is neither required nor completes the entry and was empty as it opened; a question that may stay open and is mostly answered says `isAsked`. The sheets of a record name it (`about`).
- Lime only for whoever may write; the piece that waits in the governance is sky to a reader.
- Two buttons of the governance say "Write down a decision": beside the decisions for any kind, in "who may sign" for its own kinds. The tests press the first by `writeOne`.
- Not seen: an entry that ended, a requirement whose look is due, the first day, a company that is planned.
- Proof 52957451546 (31 December): the entry, the requirement, the record, the governance and the run; not read yet, nor the eight before it.

**ComplianceAreaScreen stands since 31 December (evening)**
- `area_pieces.dart`: `gripped`, `PartLead` (black piece of a part), `LeadCount` ("1 of 2"), `SmallWords`, `CalmLine` (what asks nothing, one line of names). Screening has its own file, `compliance_screening.dart`. `WayMarks` knows `failed` (coral) and `high:`.
- A fault, a likeness, a step or a passed case grips into the black piece; the same matter is not repeated in the list under it (`waits:`, `leads:`).
- Seen: controls, screening, workflows, costs, cases, invoices, KYC, reports in Arabic light at 390; controls, screening, cases, privacy in English dark; controls and invoices at 820 dark and at 360; a reader on the controls; the filter of the contracts.
- Not thought anew: the same page over every company (`RegistersOfEvery`), the budget (`compliance_budget.dart`), the search in the law (`_Knowledge`), the market rows (`_Markets`), the list of cost entries, the package of evidence. `SCALE=1.5` was asked for and not checked for its effect. The first day was not seen.
- Port 8536 belongs to another tree: for the web beside it take a free one (8671 served).
- Handed over on 31 December: 52961272048 (ComplianceAreaScreen). Not read, nor the proofs listed above (from 52957451546 back).

**The last part, 31 December (night)**
- RulesScreen for an adviser from outside: the same sheet, open on the place of whoever engaged them; `_governing` on sky says how many rules hold there and which two claim one day; each subject opens on its rules. The adviser of the invented world is not given the law: to look, add a row to `adviser_assignments` of `pd_ml2` (engagement 27, `subject_kind` register, `register_key` law, until after today), draw `/legal/rules?entity=1` with `AS=adviser`, and take the row out again.
- DiscoveryScreen before the first duty says "Not known" and why, never a nought (`_nothingKnown`); its test is `mobile/test/legal_discovery_test.dart`. PresenceScreen with several countries names the country over what is on record there. The empty simulator stands on the black piece; that was not drawn after the change.
- The first day in the app: `SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens-first.json phone.sh ml2 PORT` over `XDB=pd_second` or `pd_first` (given with `draw` the tokens are not taken, and the app waits for ever). `SHOT_GIVE=/end/of/address=FILE.json` at the same start answers one address out of a file: so three countries were seen. A `draw` while the app is still coming up ends it.
- Without words, because the old part still stands: ContractRow, CostParts, ListedMark, ProductsToSeeTo, WorkOn. ItsDraft._begin, Course and strategy/guard/ChangeRow were not looked at.
- ComplianceAreaScreen: RegistersOfEvery, `compliance_budget.dart`, `_Knowledge`, `_Markets` are the old rows still; its line stays open until they are thought anew.
- Reasons: DiscoveryScreen has its first six (Arabic lines above all; the English ones are not covered). `still.mjs legal '^(…)$' --phone` over all 29 named about 360 lines on 17 pages; the lines of the others were read as a list and held against no page.
- Governance on the first day: in "who may sign" a sentence stands over the name of the piece.
- Handed over: 52968193846 (RulesScreen, DiscoveryScreen, legal/PresenceScreen, SimulatorScreen). Not read, nor the ten proofs before it, but for the list `still.mjs` prints.

**The area to its end, 31 December (late)**
- ComplianceAreaScreen stands whole, its line has its words. Over every company: `compliance_every.dart` (`AreaOfEvery.read` asks for the companies, what is asked and the registers at once and hands them to `RegisterCard(first:, leads:)` and `RequirementsOfEvery(first:, isListAlone:)`); a company is one row (`EachCompany(isTold:, below:)`), passed days grip in on coral and are left out of their register. Look: `TAP='شركة خط الأرز لتجارة|legal.frame.everyCompany'` on `/legal/controls/licences_permits?entity=1`.
- The search in the law is `compliance_knowledge.dart`. `TYPE` writes after the presses, so its answer is drawn by giving `_looked` and `_written` a word in the code and taking it out again. The budget: `SHOT_GIVE=/legal/entities/3/cost-budget=FILE.json` at the start of phone.sh with the shape in `test/legal_area_money_and_every_test.dart` (the state of a figure is `ok`).
- What the law asks and what a contract asks are never added, in dots neither. A filter with nothing chosen is a mark beside the name of its register (`RowsCard(beside:)`).
- ContractRow and ItsDraft stand (`/legal/documents/contracts`, records 42 with a draft, 43 without). `AskSheet(about:)` names what it is about.
- Untouched: CostParts, ListedMark, ProductsToSeeTo, WorkOn, Course, strategy/guard/ChangeRow. `cost_of_change.dart`, `listed_mark.dart`, `products_first.dart`, `work_pieces.dart` are the old rows.
- Not begun: the builder of reports and the package of evidence inside the area, the eleven proofs listed above, a tool read over every company (one line that asks for a company), PresenceScreen on a tablet, the form of a policy that says "What it does" twice (from the judge of the shared parts), `AboveGrip` in write_rule_screen.dart.

**The parts that several pages share, 31 December (last)**
- ProductsToSeeTo, CostParts, WorkOn, ListedMark, strategy/guard/ChangeRow and Course are thought anew; the six that the lists above name as the old rows are so no more. All pages of ml2 and their parts have their words.
- ProductsToSeeTo: `/legal/products` and `/legal/industries?entity=1`. A list of one product has no second piece. The bars of both lists are on one scale.
- What the invented world has nothing of was seen with `SHOT_GIVE` at the start of phone.sh: `/legal/changes/1/impact` (the cost; press `legal.change.cost`), `/compliance-requirements/39` (`work`: WorkOn), `/compliance-records/12` and `/compliance-modules/banking_kyc` (`listed`: ListedMark), `/monitoring/runs` (looks before the last: Course). One company's answer copied out of the server and filled in is enough.
- Under a figure two amounts are compared by a line each with a bar under it, on one scale; one that is not known has its reason and no bar. In a sheet nothing grips: a tile has no ground there.
- `Course`: a point is nought, a gap is not known; `isDated` names its ends. A look that failed and found nothing is a gap.
- IncidentScreen is of `ms2` and otherwise the old page; only its figures that moved are new.
- Not seen: ListedMark in the file of a company, CostParts inside PackScreen (the old page still, of none of the lists here), WaysCompared's result, WorkOn on a request to an adviser.
- `legal_outsider_test.dart` ("the app opens on what they are engaged for") fails in the app that is up at its list of what more there is; nothing of ml2 touches it. Ask it by itself.
- 21 files of the centre still measure the foot of an upper piece by hand (`grep -rn "0\.46" mobile/lib/ui/screens/legal`); AboveGrip is meant for them.
- Handed over: 52980258492 (legal/ProductsScreen, IndustriesScreen, ChangeScreen, MonitoringScreen, ComplianceEntryScreen, ComplianceRequirementScreen, ComplianceAreaScreen, GuardrailPolicyScreen, IncidentScreen). Not read, nor any of the runs before it.

**Judged on 31 December (last)**: the nine that had gone back twice, RulesScreen and 22 parts pass. PageHead has no judge: it stands only on GuardiansScreen (one guardian) and the versions of KnowledgeScreen, both still the old page of the strategy, and goes with them.
- Mended: the assessed-on day and the date of an entry were nowhere where no line is drawn (`_termOf` in `compliance_record_screen.dart`: what is drawn above is left out below, nothing else); a requirement says again that nobody assessed it where it is not known whether the rule applies; `LeadWord` gives Arabic a line of 1.35; the second word of a joined line begins small.
- Reasons of these pages are written against 52957451546 and 52943200880; what `still.mjs` still names on ComplianceEntryScreen by its English words, on ScenarioScreen behind "طلب الموافقة" and on SimulatorScreen behind the companies was read as a list and held against no page. "asks more: POST /analytics/query" (1 before, 6 now) on the entry and the requirement of company 2 has no reason and was not found out.
- A run, a decision that waits, a party on a list and work on a requirement are seen by giving `/compliance-records/12`, `/compliance-requirements/39` out of a file. A changed text is `/legal/sources/changes/1`, press "كم يكلّف".
- Left: ScenarioScreen's "what the sales do to the profit" says "today" and "in this scenario" under each of ten lines; said once over them it would be half as long.

**Judged on 31 December (the states)**: first day, failed answers, a reader without rights, an entry that ended or ran out, a requirement whose look is due, the tablet and large letters of ComplianceRunScreen and ScenarioCompareScreen stand.
- On the first day IndustriesScreen and MonitoringScreen say "Not known" and not a nought before anything was read; SourcesScreen, RulesScreen and the workflows open with a black piece that holds the first act.
- `AsyncSection(called:)` names a part of a page: it comes in its shape, and fails as one low piece under that name (`StateBlock(isLine:)`). `title` stays for a part that is left out while it is empty. `Blank(room: Room.row)` says its body under its title, and large letters put the act beneath.
- An entry that ran out (`standing` expired) leads with the day it did, its line is coral and carries no today.
- Large letters are a corner, `ar-light-360-1.5`; `SCALE` is only how many points of the picture one of the page is.
- To see a state: a small go-between in front of the server that answers chosen addresses with 500, 403 or a file, and `phone.sh ml2 PORT` over its port. Comparing: `TAP='legal.scenario.compare|Six people in Dubai from March|Ten per cent more sales next year|key:pick-done'` (names stand in English in both languages). The run: `TAP='عرض الخطوات'`.
- Left: RulesScreen fails as a whole where only what is in hand does not come (both are asked at once). PackScreen (`/legal/rules/packs/64`) is still the old page and in no list of ml2. PageHead goes with GuardiansScreen and KnowledgeScreen of the strategy. ApprovalChip wants the words of its maker.

**Judged on 31 December (beside the release before and the web, and the states nobody had drawn)**
- 23 of the screens were laid beside 8400 (not WriteRuleScreen, TextScreen, DiscoveryScreen, WhyScreen, ScenarioCompareScreen), fifteen of them and ScenarioCompareScreen beside the web at 390, Arabic and light: none is the old page in new colours. PresenceScreen stands on a tablet in two columns; ScenarioCompareScreen stands to a reader (two of three shared scenarios, English dark as well); on the first day the simulator holds its first act, an address of a scenario that is not there says so, and the workflows say what one is. OutsideScreen stands with two empty stages.
- `SectionedPage`: where no part of a page has anything and the phone reaches nobody, the first part says it for all and its one press asks for all again (`test/async_view_test.dart`). A section that only asks whose the parts are says `isFrame: true` (`legal_page.dart` does); the frames of other centres have not been given it, so their pages still say it once a part.
- A section whose first piece is black says `panel: true`, so that it comes dark: the record, the requirement, the run, the governance, the simulator, the activities, the coverage and an area do now.
- `DueDays` reads two names at one place over three lines; the day of the second was cut off.
- Handed over: 52994719423 (the pages above with a changed shape or text, not read).
- To draw coming and offline: `mobile/test/live_app.dart` has `hold`; for as long as one looks, let it take the state from a file by the address (`RegExp(…).hasMatch(request.url.path)`), and take the change back before anything is committed.
- `legal_governance_test.dart` fails in four places since the decision was built anew (DecisionScreen, `ml3`): known there.
- Proof 52985112802 is fetched. `still.mjs` names, not held against a page: ComplianceEntryScreen 77, ScenarioScreen 56 (nearly all in the fold of the rules under a kept run, behind "طلب الموافقة"), ComplianceRequirementScreen 52, ComplianceAreaScreen 50, DiscoveryScreen 46 (the counts of a cut read under a day beside them), EntitiesScreen 26, GovernanceScreen 22 (the fields of a delegation: they stand in the form, seen), ProductsScreen 19, IndustriesScreen 17, SimulatorScreen 15, GuardrailPolicyScreen 2, RulesScreen 2. The rest waits for 52990142119.
- DateDue was not seen drawn: it is on seven pages and wants the words of its maker, as ApprovalChip does.
