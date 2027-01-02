# ms0: the front rooms of the strategy, its board and its plans (the app)

**Stands:** TowerScreen (`office/tower_screen.dart`, `office/tower_standing.dart`). The piles of what presses lead, a pile chosen shows its matters, the first of what waits grips in on lime with the number of all; several companies stand as lanes over their answers. Two columns on 834 and 1024.

**Stands as well:** the frame of every page of the strategy (`strategy_page.dart`: `TitleOfWhom` in `center/`, `ViewBar(row:)`) and OfficerScreen (`cso/officer_screen.dart`, `cso/officer_lead.dart`, `cso/officer_day.dart`, `cso/officer_mandate.dart`).

**Settled for the front rooms**
- The company stands under the name of the page in the head and is chosen there. The row of the pages says the group and carries the signs (narrowing, kept views, search). A page has a line of its own only for what it is narrowed to by now.
- Work of the adviser takes its hue from `hueOfWork` (`officer_lead.dart`): asks lime, done teal, in part or failed coral, being done sky, came to nothing an outline. `DaysOfWork` runs from left to right in both languages.
- A paper that waits names what would change against the one in force, and folds all its words over the button (`MandateWaiting`).
- No sentence about the page stands before its first figure.
- A page of the centre lays its pieces in `Sides`: what leads and what waits first, everything else in `Aside`. The page has the whole width already.
- What waits grips in with `Foremost(one, desk:, grip:, much: '128+')`; those after it are `WaitingRow`. `WaitingCard` is for a page where the waiting itself leads, or where nothing waits.
- States of a matter take their hue and word from `hueOfStanding` and `standingSaid`: act coral, watch amber, as it is sky, in order teal, not known an outline.
- A row under the name of its state gives `TowerTile(asks:)` and carries no chip.

**Stands as well:** WorkspaceScreen (`cso/workspace_screen.dart`) and OfficeScreen (`office/meeting_screen.dart`, `office/meeting_answers.dart`).

- A question is written on the page that is about asking and goes to `ConversationScreen(first:)`; the page of the conversation itself is behind the round button beside Ask.
- What the reader left last grips into the lead as "Where you stopped" (teal), with what comes in its shape until it is known.
- How grave a point is: critical coral, high amber, medium sky, low teal; an outline is one that stands only in the brief, or a source nothing was heard from. The word stands in the line under its name.
- A point of a brief is a `FoldRow` with a light; open, it holds `PointActs(first:)`: the way to its page, what it rests on, following it up. `pointsOf` still draws it the old way for BriefScreen and BriefingScreen: take `_Fact` out of `meeting_answers.dart` for them.
- Asking on is a block of aqua only while it can be asked.
- A choice of one out of few rows that already are there is a sheet of rows, and the press does it (`_Finished`).
- `PageShape` is a list of its own and breaks inside a page: `LeadShape` in a column.

**Stands as well:** BriefingScreen, BriefingsScreen, BriefScreen (`office/brief_head.dart`, `brief_body.dart`, `brief_points.dart`, `briefings_lead.dart`, `telling_part.dart`, `write_brief.dart`), WarRoomScreen and SessionScreen (`board/session_lead.dart`, `board/session_parts.dart`).

- A point of a brief is `BriefPoint` with `PointLight`, `PointLights` and `hueOfGravity` (`office/brief_points.dart`), in a brief and in a meeting alike. `pointsOf` is gone.
- What is critical and with nobody, what is not settled and what is not known are `Matters`, one at a time, with all of them in a sheet.
- The parts of a long record are `FoldRow`s in panels, folded, each with its number or its lights; a link to a part opens that part. No tabs over one record.
- To have something written is a sheet of its kinds, and the press on one does it.
- `RecordSection(shape: const LeadShape())` for a record that opens with a lead.
- `share` of `Gripping` is the part of the width the lead keeps: 0.57 where its foot carries a button with words, 0.4 where it carries one round button.
- The options of a question have the hues of `huesOfOptions`, leaving things as they are an outline; a stage of a question that of `hueOfStage` (`board/session_lead.dart`). Options stand on one line of nought to a hundred from left to right in both languages.
- `asSaid` is for a sentence of the server as the name of a row; what somebody wrote as a name stays `isolated`.

**Stands as well:** DecisionsScreen (`board/decisions_screens.dart`, `board/decisions_lead.dart`) and RequestScreen (same file).

- A matter of the inbox is a `FoldRow`: its way in and its acts stand under it. `_kept` holds the first page of a list as it stands with nothing narrowed, and what leads is made of that; a press on a gravity (`WhatWaits`) narrows the list and leaves the lead.
- What is past its day is the deck on lime, else the gravest that is the reader's own; what is nobody's or another's is never on lime.
- A request is read on black and answered on lime under it (`_asked`, `_answer`): approve and refuse of the same size, taking back quiet. `hueOfRequest` for its states.
- `RequestLine` of the law (`legal/approval_sheet.dart`) sets what somebody typed at the reader's edge.

**Stands as well:** DecisionScreen (`board/decision_screen.dart`, `decision_lead.dart`, `decision_content.dart`), AccountabilityScreen (`board/outcomes.dart`), ObjectivesScreen (`plans/goals_part.dart`), PlansScreen (`plans/plans_screen.dart`, `plans/plans_drawn.dart`).

- A question leads with what was chosen; `?tab=` opens the fold that holds what the tab held. What nobody wrote is one line under what stands there, never a row of its own.
- An outcome is `OutcomeLane`: a ring where it was expected, a ball where it came.
- A key result is `GoalRow`: `wayOfGoal` for its bar and the mark of today, `hueOfGoal` for its state, `goalsInOrder` for what is late first. Without a figure its bar is set in by hand, because the row gives it the whole width.
- Plans lie on one time by `PlanSpan`, left to right in both languages; `hueOfPlan` for their states, `ResultsRun` for the key results as one bar.

**Stands as well:** PlanScreen (`plans/plan_screen.dart`, `plan_lead.dart`, `plan_acts.dart`, `plan_frame.dart`, `plan_beside.dart`, `plan_versions.dart`, `work_part.dart`).

- All key results stand as columns (`ResultsStanding`), the one farthest behind read under them; `KeyOfWay(isAcross: true)` names their mark.
- `?tab=` brings its part up directly under the lead, open; without it the parts keep their order. `ShownPlan` holds a plan with the version that is shown: its acts, what a yes changes, the other versions.
- A piece of work is a `FoldRow` with `WorkSpan`: whole up to today, hatched beyond it and where it never began, its milestones as beads. `hueOfWork(one, hues)` of `work_part.dart` is for work of a plan (done teal, under way sky, held up amber, late coral); the one of `officer_lead.dart` is for the adviser's.
- A yes and a no are `ActBar(isEven: true)`: a refusal of the server stands under them. A bare `act.form!(context)` loses it.
- `StepMatrix(row:)` lists each entry as its page says it; the risks are not said a second time.

**Stands as well:** HealthScreen (`plans/health_screen.dart`), InitiativesScreen (`plans/initiatives_screen.dart`), StrategySettingsScreen (`settings_screen.dart`, `center_switch.dart`) and OnboardingScreen (`know/onboarding_screen.dart`).

- A score out of weighed parts is `Rose` (`parts/charts.dart`, where all that is painted for the strategy stands): a finger holds a petal and it is read under the rose, a part nobody knows is hatched to its whole length. `hueOfPart(place, hues)` gives the petal and its row the same hue. `ScoreCard` is the old form and still stands on seven pages of other pieces.
- What is read under a drawing stands in the foot of the lead, beside what grips in: `EdgeInsetsDirectional.only(end: grip?.bottomEnd?.width ?? 0)` with `share: 0.57`. No empty foot is left so.
- All work at once is a field of `WorkSpan(high:, isQuiet:)` lanes; its rows then take `WorkRows(hasSpans: false, onOpen:)`. `noteStep(...)` is the act that says how far a piece of work is.
- `CenterSwitch` is shared with the settings of the connected companies: the word On or Off leads, `Switch.adaptive` in each row asks first and stands where it stood until the answer is there.
- A question of the onboarding is found by `_idOf`, never by `indexOf`: `rowsOf` makes new maps each time.

**Stands as well:** AnalysesScreen, AnalysisScreen (`plans/analysis_drawn.dart` holds the drawings of the four methods with figures) and the BudgetScreen of the strategy (`spend/budget_screen.dart`, `budget_use.dart`, `budgets_part.dart`, `pauses_part.dart`, `every_company.dart`).

- `KindShape` is the shape of a method of analysis, whole where one is in use; `MarkField` (both in `parts/charts.dart`) draws names between two axes, a ring where the place is not certain.
- What waits on lime is answered one after another: one suggestion, both answers with the same width, "1 of 5" and the next. It stands only for who may answer; everybody else finds it in the lists.
- `RoomLeft` is money that is left of a month as a room that empties. `SaidFigure` of `spend/spend_words.dart` writes "51 of 6,000" the way of the language; `figureText` of a row turns it round in Arabic.
- `_unfoldAll(tester)` of `strategy_plans_test.dart` opens every `FoldRow`, also those within others.
- `pd_ms0` holds the SWOT and the PESTLE alone. The other five methods were looked at with rows written into it, which are gone again.

**Stands as well:** PipelineScreen (`chances/pipeline_screen.dart`, `chances/chance_way.dart`, `ChanceRow` and `ChanceRows` of `chances/chance_desk.dart`).

- Its stages stand on one thread that runs down (`ChancesOnTheWay`), what was only found as a field of dots; a press on one narrows the list, the lead stays. From 600 wide the names stand at their stages; on a phone they are a press away, or the lime leaves the first window. `hueOfWay` for a stage: waiting amber, refused coral, put off an outline, the rest teal.
- `firstOnTheWay` picks what grips in on lime as the web's `firstOf` does. `?view=list` and `?view=board` are the one page now, `?view=lessons` puts the lessons first, `?stage=` presses the station.
- A row has its place in the order at its end and how much is known under it. Why most have none is said once under the rows; the last search with its questions and the lessons are folds.

**Stands as well:** PapersScreen (`chances/papers_screens.dart`, `papers_lead.dart`), PaperScreen (`paper_lead.dart`, `paper_parts.dart`) and OpportunityScreen (`chances/opportunity_screen.dart`, `chance_lead.dart`).

- Papers lie on one run of days up to today (`PapersInTime`), each drawn as `StudyMark` in `hueOfPaper`. `firstPaper` picks the one on lime; it is lime only for `strategy.approve`.
- A paper leads with its verdict, or with what it lacks. The way that is pressed brings up its cash, its figures from worst to best and what lies behind them; worst and best that are equal are not said twice. While it waits for this reader its act is "Answer it", which leads to the opportunity, where it is answered.
- An opportunity has no tabs: `?tab=picture|basis|money|work|history` opens its part directly under what leads. The first act on lime is the stage ahead, else a sign where only a sign is missing, else who and when; the rest is behind "Actions".
- `ChancePriority` reads the heaviest part nobody knows before a finger is on it.
- `FootBeside(grip, child:)` (`paper_lead.dart`) is the foot of a lead beside what grips in, never lower than the corner taken out: two lines over it no longer lie behind the piece below.
- `lightsOf`, `quietly` and `inOneLine` of `paper_lead.dart` are for folds: a row of lights, lines in small letters, facts in one line.
- Every window of an opportunity names it over its note (`_about`).
- Looked at: 390 in both languages, light and dark, 360 with large letters and 1024 in Arabic, `?entity=2`, and an opportunity as `onlooker`. Not looked at in a picture: a paper that lacks something, an older version (`?version=`), an opportunity with a twin or joined to another, the papers as `onlooker`.

**The server answers 500** to `POST analyses/{id}/look` of a forces analysis, and to any `bcg` analysis, as soon as the company has sales: `Planning/AnalysisLook.php` and `Planning/AnalysisDrawn.php` read a `ResultRow` as an array.

**Judged by somebody else, before beside after:** the first ten (StrategyPage, TowerScreen, OfficerScreen, WorkspaceScreen, OfficeScreen, BriefingScreen, BriefingsScreen, BriefScreen, WarRoomScreen, SessionScreen) with their parts and sheets.

- The war room leads with how many questions were heard, a piece for each in `hueOfStage`; a stage opens on its questions, and the way to all questions is the foot of that piece.
- The tower says each question of the centre once over its matters. `StandingPiles` measures the names of its piles, so that no word breaks and the piles stand on one line under large letters.
- The reasons for what moved on these ten are in `known/strategy.ms0.json`.
- 52767387546 (WorkspaceScreen, OfficeScreen) broke off before it drew anything; both go through a new proof.

**The shared parts of the strategy**, looked at on the finds, the competitors, the comparisons, the markets, the expansion, the use of capital, the research and several companies:

- `ProjectFigures` (`parts/project.dart`) is the one part for what a plan comes to. `plans/calculation.dart` and `group/project_figures.dart` are gone. The three cases stand on one scale, nothing is swiped.
- `CompareCards` says the names of all of them over the cards (`Segments`); a card has the whole line, and several stand beside each other as soon as each has 300. "1 of 3" and its two arrows are gone.
- `ScoreCard` draws the `Rose` of `parts/charts.dart` from three weighed parts on. `ConfidenceNote` carries `SureSteps`: three steps, those that are not there as outlines.
- `EvidenceList`: a `FoldRow` for each piece; the light is `hueOfGround` (books teal, said or seen in public sky, estimate amber, disagreeing coral), a short quotation is the name of its row, that it is old is seen before anything is opened. One piece alone is open.
- `LawCard(isInItsRow: true)` under a row that says the state. `hueOfLaw` stands in `parts/standing_of.dart`.
- `parts/lights.dart` holds `PointLight`, `lightsOf`, `quietly`, `LargeSentence` and `SureSteps`; the former places still hand them on.
- Named and not polished, for no page needs them once `ms1` and `ms2` are built on the kit: `RecordHead` and `FactsCard` (`know/know_parts.dart`), `StatementTile`, `ListNote`, `PartsBelow`, `StageBar` beyond its hues, `RowTile` in the lists of the centre.
- Not opened in a picture: the sheet of the rest of the filters (`filters.title@listing`), the sheets of `asksFirst`, `askingAct`, `actAsking`, `askWhy`, `_RecordSheet`, `watch_forms`; `GapsNote`, `RegionNotes` with both lines, `Coverage` as a bar, the row of an entry paper on ExpansionScreen.
- `ClosedCenter` is the black piece with the reason as its large sentence; seen for several companies without a choice, not for a centre that is turned off or shut.
- The register still holds the lines of the two parts that are gone (`strategy/group/ProjectFigures`, `Calculation`) until it is read anew.

**The parts that stand in ms1, ms2 and mn1 as well**

- `SideTile` and `WaitingCard` (`enterprise/ties/money_parts.dart`): `hueOfRecord` is the matter of a record of money. A record of which nothing more is known is a row; with reasons or acts it opens in place, and one that asks for an answer stands open. Only the first `WaitingCard` of a page is lime (`isForemost`).
- `RowsCard` and `CenterList` let their rows run to the edge: an `EntryRow` or a `FoldRow` in them takes a padding of `Space.four` at both sides.
- `StateLine(act:)` gives the act the width of its words. A row of acts in it broke the page Where money does not agree: no case of its list was drawn.
- `hueOfGravity` stands in `parts/said.dart`; `SeverityChip` is its light and its word.
- `ScatterField` has no numbers: a finger holds one and its row comes up. No view of `pd_ms0` holds such a block; it was drawn from invented figures.
- `CompareCards` is as high as the card in view, on a phone and with several beside each other.
- `FormSheet` and `AskSheet` take `usual:`, the names of what is set as most are: it stands folded with what each is set to. `asksFirst`, `askingAct` and `actAsking` take `about:` and `mayWait:`. No page but the lists of what is watched uses them yet. `askAct` cannot name its record under the title.
- Named and not polished: `RecordHead` of `know/know_parts.dart`; `PartsBelow` (a column and no more, and the brands of ms1 use it); `WhileUnderWay` (draws nothing).
- Not opened in a picture: `ClosedCenter` for a centre that is off.
- `pd_ms0` holds three requests on `/enterprise/cases/tolerances?entity=1`, two to be answered by the owner, one of his own.

**The last shared parts of the strategy** (31 December)

- A list with more questions than its line holds has their sign beside the search; it opens all of them in one sheet. `askedInSight` (`parts/narrowing.dart`) lays the answers of a short question (up to eight) as `Choice` pills, a longer one stays a field that says what it is set to. Used by `CenterList` and `NarrowedAnswer`.
- The `hint` of a filter names what the list shows unasked ("The newest first"); without one it is "Show everything" (`unnarrowed`).
- `asksFirst` and `actAsking`: an act whose title does not name the thing gives `about:`; what may wait goes into `mayWait:`. The naming of a competitor and the change of a followed thing do so now.
- `RecordHead` stays with FactScreen and AssetScreen until ms1 builds them; `PartsBelow` stays, a column; `WhileUnderWay` draws nothing.
- For ms1: the grouping of the digital assets (`by`) wants a hint of its own ("Not grouped"), now it says "Show everything". For ms2: the five weights of the order of capital could stand folded (`usual:` with `waitsUnder:`), a word for the fold is wanted.
- Look: `/strategy/assets` `TAP='tip:filters.title'`, `/strategy/competitors` `TAP='strategy.rivals.directory.name'`, `/strategy/portfolio/capital?entities=1%2C2` `TAP='strategy.group.capital.order'`.

**The proof over the shared parts:** 52969567705 (FindScreen, the comparison of the rivals, CapitalOptionScreen, EntryScreen, MarketScreen, OpportunityScreen, PaperScreen, PlanScreen, AnalysisScreen, IncidentScreen, HealthScreen, SessionScreen, the tower of several companies, ResearchScreen). For the pages in both it stands in the place of 52958530268, 52839894303 and 52824424309. "The one before" and "The next one" over compared cards are gone on purpose: the names over the cards take one there.

**52969567705 has come** (no faults). HealthScreen and CompareScreen have their reasons; still without: AnalysisScreen, CapitalOptionScreen, EntryScreen, FindScreen, IncidentScreen, MarketScreen, OpportunityScreen, PlanScreen, ResearchScreen, SessionScreen (one line) and the tower. Ask `still.mjs strategy '^(…all of them…)$' --phone` for all at once: it then says the words of the frame for none of them.

**52982356354** holds the cases, tolerances and WayScreen, IncidentsScreen, WatchlistsScreen, ExpansionScreen, PlansScreen, PortfolioScreen, AssetsScreen, RivalsScreen, WatchedScreen, FindScreen, DocumentsScreen: not read.

**Proofs not worked through yet:** 52958530268 (PipelineScreen, OpportunityScreen, PaperScreen, PapersScreen) and 52873988417, both unread. 52839894303 (HealthScreen, InitiativesScreen, StrategySettingsScreen, OnboardingScreen), 52824424309 (PlanScreen), 52806520546 (DecisionScreen, AccountabilityScreen, ObjectivesScreen, PlansScreen): their acts and fields that are gone were held against the sources, and those of PlanScreen, PlansScreen, HealthScreen and StrategySettingsScreen have their reasons; the figures, words, links and requests have none yet. 52794309837 (DecisionsScreen): its short list was read, no reason is written.

- PlansScreen asks for the first page of its plans once: what leads and the list wait for the same answer (`_plans`). PapersScreen takes both from one answer (`_Papers`).

**Judged as well, before beside after:** DecisionsScreen, DecisionScreen, RequestScreen, AccountabilityScreen, PlansScreen, PlanScreen, ObjectivesScreen, HealthScreen, InitiativesScreen, OnboardingScreen, StrategySettingsScreen, AnalysesScreen, AnalysisScreen, BudgetScreen, at 390, 360 with large letters and 1024, for a company with nothing (`?entity=2`) and for `onlooker`.

- The lists of the three proofs above were held against the sources: nothing was found gone for good, what is named lies in a fold, under another name or in the frame. The reasons are not written yet. `strategy.plans.health.howNote` is said by `strategy.parts.score.note` in the fold "How it is counted".
- A sheet that answers a request, keeps or leaves out a finding or ends an analysis names it over its note (`body`).
- `atStart` (`models/papers.dart`) gives a capital to words written for the middle of a line that begin one.

**Not looked at in a picture yet:** the drawings of the four methods with figures (`MarkField`, no such analysis in `pd_ms0`), a lesson (`LessonRows`), the notes of an outcome (`OutcomeFacts`), HealthScreen withheld.

**Judged on 31 December, the last pages:** PipelineScreen, OpportunityScreen, PapersScreen, PaperScreen, `MarkField`, `LessonRows`, `OutcomeFacts` and the parts of the papers. The last three were drawn with `SHOT_GIVE=/analyses/4=…/tools/screens/fixtures/strategy/analyses-4.json,/decisions/4=…/decisions-4.json,/accountability=…/accountability.json`, given where `phone.sh ms0 PORT` starts it.

- `byItsNumber` (`kit/said.dart`) keeps a number on the line of its word, set apart or not.
- 52958530268: PipelineScreen, OpportunityScreen, PaperScreen and PapersScreen have their reasons; `still.mjs` names one button ("رفض") on PapersScreen after the kept views, not looked into.
- Still without a judge: the shared parts and sheets `mine.mjs ms0` names; `Door` wants words.

**Slow machine:** a file written while the app is first being built is not taken in: `touch` it and draw again. where `phone.sh` says that it did not come up, wait until `ask.json.done` stands before asking again; a second start while the first is still ending takes its `pid` away.

**Still as before:** The sheet "Make something of it" (`followUpAct`) opens on one choice of two behind a field, which would be two rows.

**To look at it:** `/strategy/plans/1?entity=1` (in force, one waits), `…&version=7` (to be answered), `…&version=6` and `/strategy/plans/4?entity=1` (drafts held up), `/strategy/plans/2?entity=1` (ended), `/strategy/decisions`, `/strategy/decisions?view=decisions`, `?view=requests`, `/strategy/decisions/requests/331?entity=1` (waits), `/323` (refused), `/strategy`, `/strategy?entities=1%2C2`, `/strategy/officer`, `/strategy/workspace`, `/strategy/office`, `/strategy/briefing`, `/strategy/briefing?show=settings`, `/strategy/briefings`, `/strategy/briefings/72?entity=1` (weekly), `/strategy/briefings/79?entity=1` (one event), `/strategy/war-room`, `/strategy/war-room/3?entity=1`, `/strategy/health`, `/strategy/initiatives`, `/strategy/onboarding`, `/strategy/settings`, `/strategy/papers`, `/strategy/papers/4`, `/strategy/pipeline/88` (just found), `/95` (waits), `/94` (under way), `/58` (turned down).

**The shared parts, judged on 31 December:** every line `mine.mjs ms0` names has its words, and its judge but for two: `ProjectLevers` and `Swing` (`parts/charts.dart`), which the judge drew anew and somebody else judges.

- `ProjectLevers`: a stretch for each thing on one scale, coral under the plan and teal over it; its four steps open under it. Look: `/strategy/papers/4` `TAP=strategy.parts.project.sensitivity`.
- `EvidenceList` says once over a side how all of it is known; `AddressLine` stands at the edge the reader begins at.
- `ScatterField` follows the finger and names the one it holds. No page of `pd_ms0` holds such a block; the parts no page shows were drawn from a test of their own that wrote a picture (`layer.toImage` in the app that is up).
- `AsyncSection` is as high as what it says, so every sheet that waits for its choices (`ReadySheet`, some fifty) stands at the foot of the window.
- `askAct(record:)`, `askingAct(about:)` and `actAsking(about:)` name the thing under the title. Given for the incidents, the money that does not agree, entry papers, gaps, findings, mentions, advice, the pages of a competitor and its matches. The other callers of `askAct` give none yet.
- `openSheet` sets a title of more than sixty letters smaller. `RecordHead` of `know/know_parts.dart` is gone, nobody used it.
- For ms2: the values on the cards of PortfolioScreen (`_FactOfOne`) begin in the middle of the line and say the same day in nearly every row; the capital they ask for opens with a card of caution, and the register repeats "Not said".

**Mended on 31 December, after the judge** (joined with e511b9d29)

- One reason for the row of the pages, in `known/strategy.ms0.json`, for every page of the strategy in the app (`"page": ".+"`: a pattern is held to the whole name, so `.` fits none): each page by both names and its own screen, and only as a link; what stands under the press on the group has one of its own. The sheet asks `center.navigation(user)`, as the row did. The names as plain words and buttons are explained for the pages of ms0 alone, group by group; ms1 and ms2 (`FindsScreen`, `WatchedScreen`, `CoverageScreen`, `PortfolioScreen`) write that one for their group in their own file.
- `record:` / `about:` is given wherever an act ends, removes, takes back or turns down something its title does not name: the cases of money with their amount, the ties, terms, rules of price, cost and supply, plans, procedures, versions, restrictions and movements of the treasury, stops, leaks, alerts, projects, meetings, preferences, orders, drafts, requests taken back, remedies, links of a plan, answers to a rival, a question that is dropped, a study. Seen on case 12 in both languages; the others by their tests (547 passed), no owner of `pd_ms0` has those acts in reach.
- The countries behind the filter sign are the same list as before (opened, and its source held against the old one).

**The proofs of the pages, read on 31 December** (52969567705, and 52982356354 for the pages of ms0): AnalysisScreen, AnalysesScreen, AccountabilityScreen, CapitalOptionScreen, EntryScreen, FindScreen, IncidentScreen, MarketScreen, PlanScreen, PlansScreen, ResearchScreen and the tower have their reasons; HealthScreen, PipelineScreen, OpportunityScreen, PaperScreen and PapersScreen are named by nothing any more. This holds in place of what stands above about those pages.

- Left, and no reason may cover it: `gone page` for AnalysisScreen, EntryScreen, FindScreen and PlanScreen in the large and the tablet window (three of them in English too). The tour wrote there only that it was led to the page (`says/owner.menu-NAME…json`), not the page. AnalysisScreen and PlanScreen were drawn at 1024 and with letters at 1.5: they open whole. It is for whoever keeps the tour.
- SessionScreen, large letters: "What changes the outcome most" counted once in place of twice in the folds; twice on the phone. Not explained.
- MarketScreen and FindScreen: the tour took another record than before, for the lists begin with another row. The pages of the former records were looked at for the market of the Emirates only.
- 52982356354 has more without a reason, of other pieces: AssetsScreen, CoverageScreen, FindsScreen, WatchedScreen (ms1), PortfolioScreen, ExpansionScreen (ms2), IncidentsScreen (8), RivalsScreen (2).
- A register of `CenterList` reads its next page as the reader nears its end; the button Load more is there only in lists without a line.
- A filter that is not set was heard twice ("Kind: Kind"); `ScopePick` says its name once.
- `python3 at.py`-like looks: `says/*.json` under `tmp/design/away` holds each page before and after with `things` and `presses`; compare there before a reason is written.

**The last of what the judge sent back** (31 December, evening)

- Looked at and left as they stand: `Door` (six on the digital assets, both languages), `CenterSwitch`, WorkspaceScreen (its form has its words), `ProjectLevers` and `Swing` (390 in both grounds, 360 with large letters, 1024), AssetsScreen (its grouping says "Kind" unasked), `ClosedCenter` for a company the center is off for (`/strategy/plans?entity=3`).
- The words of `CenterSwitch` and `filters.title@listing` tell of what stands now.
- `askedInSight`: a question whose answers are long names (over 110 letters together) is a field that opens, few as they are; the offers on ExpansionScreen filled the whole sheet of filters. Look: `/strategy/expansion?entity=1` `TAP=filters.title`.
- PaperScreen on a tablet: what lies behind the figures (`PaperBehind`) stands beside them, where half the window was empty; `_Paper` holds which way is in view, for both pieces. On a phone nothing moved but the order: after the figures as before.
- Want a judge: `PaperWays`, `PaperBehind`, `ProjectLevers`, `Swing`.
- "يخص بائعا" wants its tanwin in `backend/lang/ar/strategy_know.php` (two places); it is PHP and was left.
- An amount in a sentence may leave its currency to the next line (the budget in a row of PlansScreen at 390 in Arabic): the space inside the amount is an ordinary one. It would be settled in the kit, for every page.

**The piece closed** (31 December, night)

- Read and explained: 52839894303, 52987603760 (PlansScreen, ResearchScreen), 52995768633, 52991404513 (but for ReputationScreen, of ms2), 52997768126, 52997251032 (AnalysesScreen, PaperScreen; the 81 lines of ResearchScreen belong to ms1, who built that page anew, and nobody read them, nor those of ExpansionScreen). For the other pages of ms0 `still.mjs` names `gone page` alone. "رفض" is the name the system gives in Arabic to the ground behind an open sheet.
- `gone page` (AnalysisScreen, EntryScreen, FindScreen, PlanScreen) is the tour's: `_tell` in `live_says.dart` writes a page without an address only as `led` where its mark was set already, though `tellTheRest` had just found it unset. The windows it falls on change from run to run (EntryScreen and FindScreen: large and tablet in one, tablet and English in the next). Both were drawn by hand at 1024, FindScreen with letters at 1.5, EntryScreen in English: they open whole.
- SessionScreen, large letters: every option with a calculation has its own fold (`board/session_parts.dart`); on a page longer than one look the tour opens the folds a few at a time and notes a like line once.
- `clothes.md`, "a line between one row and the next": the list of years in Flutter's own calendar (`showDatePicker` in `kit/sheet.dart`) has a `Divider` over and under it. It falls on every page with a day to pick, and only where the tour opened the years.
- PlansScreen: the 150 figures of "Draft from a question" are all in the list, laid beside the 150 of before.
- ReputationScreen, IncidentScreen, EntryScreen and ExpansionScreen are still of the old layout: ms2 and whoever has the guardians.

**The pages of other pieces in the proofs, read** (31 December, 17 h)

- `still.mjs` names nothing any more for AssetsScreen, CoverageScreen, RivalsScreen, PortfolioScreen, IncidentsScreen, ReputationScreen, MarketScreen, CapitalOptionScreen and `strategy/markets/ExpansionScreen`, and only `gone page` (the tour's) for FactScreen. Their reasons are in `known/strategy.ms0.json`. Whoever builds the last six anew (ms2) takes the reasons of the old layout out again: the cards behind each other, the picks over the list.
- Put back: a paper on going into a market (`EntryRow`, `markets/entry_parts.dart`) had lost the word that its net cash and its lowest cash are estimates (`marked: false`). It stands beside the name of the figure; a test holds it. No line of the proof named it, for the word was only in what the row was read as. Where `marked: false` is written, look for the place that says it instead.
- WatchedScreen was built anew (c33168c67) after its last proof, which opened another record as well: it is asked for again. FindsScreen, ResearchScreen and CoverageScreen as they are now run in 52996545664, of ms1.
- Left alone, as the lead said at 15:34: TolerancesScreen (mn1; its five lines are the button of all pages and what the tour asked by it), the layout of the pages of ms2.
- FactScreen has a lead of its own (looked at: statements 1 and 2).

**What may pass, the finds, and the proofs of ms1** (31 December, 17 h)

- TolerancesScreen is thought anew: eight gates on one measure (`ties/gates.dart`: open is approved, hatched is asked for, a slit is the smallest coin; the finger names each), what waits for a second person gripping in on lime (`WaitingCard(grip:)`), a kind is pressed for another amount, what one person decides alone has a piece of its own (`OneOrTwo`). `pd_ms0` has no approved amount and no request; an answer by hand is drawn with `SHOT_GIVE=/cases/tolerances=FILE.json` at `phone.sh ms0 8538`. A fifth part of a corner is `ar-light-360-1.5`, for large letters.
- What only the phone says of the ways of the money stands in `l10n/enterprise/ties_phone.dart`; `ties.dart` is written by `phone_words.mjs` again.
- `still.mjs` names nothing, or `gone page` alone (the tour's), for FindsScreen, FindScreen, ExclusionsScreen, SourcesScreen, WatchlistsScreen, WatchlistScreen, AssetScreen, AssetsScreen, ReadPageScreen and SiteScreen of the sources. The find of Ovantra (21), the other name (`/strategy/assets?asset=7`), the exclusions, the site 1 and the page 25 were opened by hand for it.
- Fetched and not worked through: ResearchScreen (85), ResearchRunScreen (108), CoverageScreen (62), KnowledgeScreen (42), VersionScreen of the profile (22), FactScreen (14). `faults.md` of both runs is empty. `clothes.md` names one line in ResearchScreen, the list of years of Flutter's calendar.

**Judged again** (31 December, night)

- `mine.mjs ms0` names nothing. ResearchScreen, ResearchRunScreen, CoverageScreen, KnowledgeScreen, VersionScreen of the profile and FactScreen have their reasons (research 9 and statement 25, by `/strategy/brands/2`, were opened by hand); `still.mjs` names `gone page` alone.
- For ms2, still of the old layout: IncidentScreen, IncidentsScreen, ExpansionScreen, EntryScreen, MarketScreen, CapitalOptionScreen, PortfolioScreen, ReputationScreen. No reason written for them holds for the pages built anew.
- `foot of a lead with one line only` under a grip: `minHeight: Space.seven`, or a drawing over it runs into the edge.

**The last proofs read** (31 December, late)

- OnboardingScreen had lost something no earlier note named: a settled question that has findings nobody confirmed said so (89 beside What does it sell). It says it again under its name, and the fold Settled says how many there are in all; a test holds it.
- WatchedScreen: the tour opens the page that is closed to us now, where it opened the serum before. The serum is `/strategy/watched/4` in `pd_ms0` and tells everything it told; its reasons rest on that look.
- `strategy/fetch/SourcesScreen`, HealthScreen and `strategy/markets/ExpansionScreen` have their reasons; `still.mjs` names `gone page` alone (the tour's) for the whole centre once OnboardingScreen is proven again.
- AnalysesScreen and PlansScreen ask for their first page once: `FirstPage` (`plans/first_page.dart`) holds it while it is on its way, for what leads and the list under it.
- `told.sh` writes over what lies there: fetch several runs in the order they were opened, or an old answer stands in place of the new one.
- Seen again by hand: the steps of a search as beads (`/strategy/research/runs/9`), the count and every row of the coverage, the two matters the sources disagree on (`/strategy/knowledge`).
- TolerancesScreen: 53004306363 is read, nothing is left without a reason (`known/enterprise.ms0.json`), `faults.md` and `clothes.md` are empty.

**The end of the piece** (31 December, after 17:40)

- TolerancesScreen and OnboardingScreen keep their words clear of what grips in with `AboveGrip`; no screen of the strategy or of the money sets that height by a number of its own any more. The same line by hand (`minHeight: grip == null ? 0 : Space.seven`) stands in nine files of the law, for `ml2`.
- `QuoteText` (`legal/paper_pieces.dart`): its line stands at the edge the quote begins at. In Arabic an English quote had it on the far side.
- The sheet that lays the uses of capital in an order: the five weights lie under "What it is weighed by", with what each is set to (`usual`, `waitsUnder` of `FormSheet`). A fold whose questions are not for later is named by `waitsUnder`; "What can be added later" stays for those that are.
- `followUpAct`: a task or a question for a decision stand side by side in sight.
- `ProjectLevers`: "Nothing is left at" once over the column, where it holds for all; whoever hears a row hears it there. It wants the judge once more; `Swing`, `PaperWays`, `PaperBehind` have theirs.
- The known costs under the law of a country (`standing_of.dart`): seen for the first time (`/strategy/plans/1?entity=1` `TAP='القانون في|strategy.parts.law.costs' HEIGHT=3600`); six amounts ran into each other and stand apart now.
- PaperScreen on a tablet was seen to the ends of both columns.
- A page of the center that was renamed for whoever hears it ("Digital assets" with its sentence) has one shared reason; `still.mjs` names `gone page` alone, and OnboardingScreen as it was before it was mended.
- `gone page` was the tour's and is mended: 53011765061 proves the eight pages anew. If it still names one there, it is a loss.
- An amount in a sentence may leave its currency to the next line: the place is `_fence` in `ui/widgets/figure_text.dart`. A space that does not break changes the words every proof compares, so it wants one round over the whole app and is not done in a piece.



**The first day of a house** (31 December, after 18:00)

- `first-day.sh ms0 8538` made `pd_first` and `pd_second` on this machine. Look: `XDB=pd_second xserve.sh ms0 8538`, then `SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens-first.json phone.sh ms0 8538`. All 20 pages of ms0 with an address of their own were seen so, once, in Arabic; no note before this one tells of it.
- `NothingYet` (`strategy/parts/nothing_yet.dart`): a register that never held anything is one black piece, with its sentence, the act that begins it on lime (`begins`, shut while its form asks) and three rows in outline. The list with its picks stays away. WarRoomScreen, PlansScreen, PapersScreen and PipelineScreen have it; a list narrowed to nothing keeps its line. BriefingsScreen no longer says twice that no brief was written.
- "Ask a question" stands on the first day of WarRoomScreen as well as on DecisionsScreen: the same form, the same right, the same body.
- The tower says "Nothing that is known calls for action" where a pile is not known.
- Left on the first day: AnalysesScreen (the drawing leads, then an empty list), RivalsScreen (no lead; five lines of what we do not know of ourselves).
- `byItsNumber` did nothing where a number was set apart twice, by the desk and by the line (PapersScreen, English, 390): it holds now. A `RowPanel` without rows has no rule under its head.
- Nobody has built IncidentScreen, IncidentsScreen, EntryScreen, MarketScreen, CapitalOptionScreen and PortfolioScreen anew: they are of ms2, as the lead wrote at 17:23. `still.mjs` names nothing for them but `gone page` of EntryScreen, from an old proof.
- The server writes "1 things keep customers out." on the tower (`backend/lang/en/strategy_presence.php`): PHP, left.
- **Where to go on:** the lead's word of 18:16. `still.mjs` called pages whole too early, so "names nothing" above does not hold any more; the open lines are listed there, OfficeScreen, DecisionsScreen and PlanScreen first. "Retire" of an approved lesson was pressed (AccountabilityScreen, `TAP='Ask for the numbers|Retire'`): row, button, form with its note. The four parts of DecisionScreen were not looked at.
- 53015759693 holds ten pages, PaperScreen and PlanScreen of before with it.

**The open lines of 18:16, first half** (31 December, night)

- The proofs of 30 December for the office, the briefs, the workspace and the adviser were not on this machine: `told.sh 52751638655 52756711580 52778373017 52781535638 52784941540 52817357671` brings them. They write over newer answers, so keep a copy of `after-design-phone/strategy` and lay it back over them.
- OfficeScreen, DecisionsScreen, DecisionScreen, WorkspaceScreen, BudgetScreen, ObjectivesScreen: each was laid beside the release before and nothing is lost; `still.mjs` names nothing for them, but for the chip of the companies of WorkspaceScreen (the shared reason).
- OfficerScreen: left are the picker of days (shared reason) and nothing else that was read; the list of its days by page (`officer_day.dart`) rests on the source and wants one look.
- StrategySettingsScreen was opened (the switch of a company asks its question, with sentence and reason); its nine lines have no reason yet.
- AccountabilityScreen: seven lines about Retire. An earlier note says it was pressed; whoever writes the reason opens it first (`TAP='Ask for the numbers|Retire'`).
- `phone.sh draw` does not send: an act that writes ends in "could not be done", which says nothing of the act.

**The open lines of 18:16, second half** (31 December, night)

- PlanScreen, BriefingScreen, BriefingsScreen, BriefScreen, PipelineScreen, WarRoomScreen, StrategySettingsScreen, AccountabilityScreen, HealthScreen, PapersScreen: laid beside the release before, or opened at the place each line names; nothing is lost and `still.mjs` names nothing, but for `gone page` of PlanScreen with large letters (the tour's, from an old proof). SessionScreen has only the list of the companies left (the shared reason).
- "Retire" of an approved lesson was opened: the sheet names the lesson now, says what follows and asks for the note.
- Changed on the way: the row of a rhythm that is told has the sign that it opens (`HowToldPart`); the list of the briefs says days without the year (`momentInRow` of `parts/told.dart`); points and messages of a brief count with the words of their number (`…pointsFew`, `…leftOutFew`, `…waysFew`).
- The state of PlansScreen ("الحالة: الحالة") is mended in `ScopePick` and goes with the next proof; it has no reason.
- Not begun: OnboardingScreen (9), TowerScreen (6), AnalysisScreen (4). For the tower open "غير معروف بعد" after seven days and look for the rivals with their last reading.
- `TAP='tip:WORDS'` of `phone.sh` presses a round button by what it is called. After `phone.sh KEY PORT` wait for its last line: a draw before that ends the app.
- **After it the lead wrote (19:05) that the list of 18:16 is void:** the walk of the app pressed too little. The reasons written above were held against the page by hand, but "names nothing" is no proof that a page is whole; the new comparison (`both.sh ms0 strategy '^(PAGES)$'`) says that. Write no more reasons over proofs begun before 19:05. KEPT at the hand-in: BriefingScreen, BriefingsScreen, BriefScreen, AccountabilityScreen.

**The last four pages, and the tablet** (31 December, after 19:05)

- `both.sh` walked AccountabilityScreen, AnalysesScreen, AnalysisScreen, BriefingScreen, BriefingsScreen, OnboardingScreen and TowerScreen of both releases. Nothing is lost; every line has its reason but three of BriefingScreen: "less figure 2026-12-30 عن" and the task given out of a brief, which the walk did not send. That request is held by `strategy_office_test` (`POST briefs/9/tasks`), the one that takes a lesson out of use by `strategy_board_test`. BriefScreen was not walked (no way to it was found): the proof of all pages says it.
- `both.sh` hands `AWAY` to `still.mjs`, which does not read it (its folder is written into its line 6) and so compares the old proofs. Asked with a copy that reads `process.env.AWAY`. For whoever keeps the tools.
- AnalysesScreen: what the method under the finger answers is said at once; where none is in use the page says how the first one is begun.
- On a tablet the lists of PlansScreen, PipelineScreen, DecisionsScreen, WarRoomScreen, BriefingsScreen, PapersScreen and AnalysesScreen stand beside what leads (`hasSides: true`, `Sides([lead, Aside(list)])`); on a phone nothing moved. StrategySettingsScreen and ObjectivesScreen still keep to the narrow column in the middle.
- A list asks for its next page as the reader nears its end; "Load more" stands there only where a page did not come.
- Open: "Worked out …" on the tower runs over four lines in Arabic beside the grip, with the year said three times.

**The rest of the pages walked** (31 December, 19:30 to 20:10)

- `both.sh` walked the pages of the hand-in before beside the release before. `still.mjs` with `AWAY` (a copy that reads it) names what is open: HealthScreen, ObjectivesScreen, WorkspaceScreen, InitiativesScreen nothing. OfficeScreen 18, BudgetScreen 4, PaperScreen 2, OfficerScreen 1, StrategySettingsScreen 1, DecisionScreen 12, SessionScreen 45, OpportunityScreen 42, PlanScreen 95: no loss was found where one was looked at, but not all were.
- PlanScreen: the walk opened it by a press, went on to the search and pressed 13 things of it, so its 95 lines say nothing. The saves it did not send are held by tests now: end, withdraw, hand in, look now (`strategy_plans_test`), with approve, words and set aside from before. "Note a count" (`plans/ID/readings`) is held by none and was not pressed.
- OpportunityScreen: "Note a figure" and its reviews are in the fold What was agreed and what came of it (opened by hand); the walk does not press what comes inside a fold by an answer of its own. Both saves have their test.
- OfficeScreen: the six questions are signs; the walk opens the first alone. `TAP='tip:السؤال التالي|…'` goes from one to the next (HEIGHT=2000, or the page scrolls).
- The pages of a group stood in a row; they stand in the sheet the pill opens. "asks gone … by a press" of another page of the group is that.
- RequestScreen: an answered request is led by its answer on its hue (`/strategy/decisions/requests/315`, `321`, `324`; `331` waits). A code of the machine ("strategy_decision:2:1") is not said any more.
- `RequestLine` (all centres): words written in the other language run the way they read.
- CenterSwitch, both centres: on a tablet the companies stand beside the lead. `Formats.rangeInList`: two days without the year that runs; never join two `dayInList`, in Arabic the days change places.
- BriefScreen was walked at last (its number changes with the world: two briefs, `/strategy/briefings/71?entity=2` and `73?entity=1`): nothing is lost; what it asks less for is the pages of the group. In `proof.sh` InitiativesScreen is called without its folder, HealthScreen with it.
- 53029318206 proves all sixteen as they stand now, RequestScreen with them.

**The walks after 19:45, and the tablet once more** (31 December, 20:00 to 20:40)

- `both.sh` walked SessionScreen, OpportunityScreen, OfficerScreen, PipelineScreen, WarRoomScreen, DecisionsScreen and PapersScreen with the walk that presses everything: nothing is lost, no save is gone, every line has its reason. `AWAY` is read by `still.mjs` now.
- Put back: what each voice of a session is given (foot of Voices), that leaving things as they are is always an option (over the options of a question), what the work of a decision is and by what its outcome is measured.
- Options on one scale lie on lines of one length only where every row has a figure: `EntryRow` with a sign and a figure sets what is `beneath` in from both sides, without a figure it has the whole width. So an option without points says "Not known" in that place.
- `hasSides: true` stands on every page of this piece that lays its parts in `Sides`: at 1024 a record is as wide as the list it was opened from.
- Lines of `clothes.md` of the app, "a line between one row and the next", stand in 30 of 40 proofs of the app: it is the rule under the head of a `RowPanel`, of the kit.
- BriefingScreen, BriefingsScreen, AccountabilityScreen, AnalysesScreen, AnalysisScreen, PlansScreen and OnboardingScreen were walked as well (20:14): nothing lost, reasons written. The "line between rows" of `clothes.md`: in the mandate of the adviser it was ruled paper and is gone; two lines are the calendar of the system; the four of the tower were not found.
- `ScopePick` says a value that begins with its own name once ("As of: today").
- Still open for the next hand: the walk of PlanScreen, DecisionScreen, OfficeScreen, BudgetScreen (`/tmp/claude-0/both-c.log`, begun before the last changes) and the lines of 53029318206.

**The four pages that were left, and the way to press** (31 December, 20:25 to 20:45)

- OfficeScreen, BudgetScreen, BriefScreen and DecisionScreen were laid beside the release before; no save is lost, every line has its reason. The words of a decision that 53029318206 names as gone (always an option, what the work is) were put back after it began.
- BudgetScreen had lost that something failed this month, over the fold "Copies, tries and failures": it says "Failures: 2" again where there are any, a test holds it. `Measure.brief` (kit) writes no more places at a mark than its measure has: 0.0150, not 0.015000.
- DecisionScreen: who turned it down and why stands before what can be done about it.
- `TAP` takes the words alone (no `text:`), a name of a country is set apart by isolates: press the line under it. `'/strategy/plans/1?entity=1' TAP='معروف جزئياً|التكاليف المعروفة|المرتبط بها' HEIGHT=4200` opens the law, its known costs and what is linked; `/strategy` with `TAP='7|غير'` the tower over seven days with what is not known.
- PlanScreen: of its 120 lines in 53029318206 those of the phone that were looked for stand on the page behind the folds of the law and of what is linked; the rest wait for the walk that goes through forms in steps.
- English of the server, PHP: "1 things keep customers out." (`strategy_presence.php`, critical) has no word for one.

**The judge, once more** (31 December, 20:40 to 21:05)

- Pressed by hand to its form or its answer: PlanScreen end, hand in (`/strategy/plans/4?entity=1`), put into words, look now; BriefScreen and OfficeScreen follow up and take it on (`TAP='حرج|تابع'`); DecisionScreen open again (`/strategy/decisions/2`, `3`). Each save is held by a test, the count of a goal (`plans/ID/readings`) since now.
- PipelineScreen: the search words of a link narrow the list, the next rows come by themselves, and the order is a pick with its three answers; "Highest priority" is what holds until another is asked for, where "Show all" stood.
- The seven lines without a judge have one.
- The proof of all pages by the walk that goes through forms in steps is asked with this hand-over; nothing older counts for what is lost.

**The first day of DecisionsScreen** (31 December, after 21:10)

- Where no question was ever asked (those that are over and those closed to the reader counted), a list that holds nothing is `NothingYet` with "Ask a question" on lime, without its picks. Where the inbox and the requests hold nothing either, the three tabs stay away as well and every address of the page opens on the same piece; the way to the war room stands under it. Pulled down or come back to, it asks again and gives way to the lists.
- The list with its picks stays where it is only empty now: every question is over, something was put off, a part could not be asked, a link narrowed it. Nothing more is asked of the server while the list in view holds something.
- Look: `XDB=pd_second xserve.sh ms0 8538`, `SHOT_TOKENS=…/tokens-first.json phone.sh ms0 8538`, `/strategy/decisions?view=waits|decisions|requests`. Tests: "before the first question" in `strategy_board_test.dart`.

**The judge of the first day** (31 December, from 21:15)

- DecisionsScreen has passed again, its first day with it (three addresses, both languages, large letters, the tablet, the sheet of the question).
- Its rows say a day without the year where it is the one that runs (`BoardWords.dayInRow`). The clock of the house is three hours ahead: from 21:00 UTC of 31 December that year is 2027, and days of 2026 show theirs.
- `figure_text.dart`: a question in Latin letters inside an Arabic sentence keeps its mark and what follows its colon, by the rule the web had already.
- 53037378733 (all pages) had not begun at 21:22: still to be read, `told.sh`, `still.mjs` and `writes.mjs` with `--words`. A line that says a day lost its year is that rule.

**The lines of 53048904995** (31 December, from 23:15)

- Every line of that proof has its reason in `known/strategy.ms0.json` or went back on the page. Put back: a brief of one point can be followed up as a whole, with the question in the reader's own words (BriefScreen, behind the round button); the sentences of the papers, the tasks and the work of a question also where there are none yet (OpportunityScreen, DecisionScreen); an analysis that has ended says so on its plan (PlanScreen); a message of a brief says in its row which day it is about (BriefingsScreen).
- `still.mjs … --words` names five lines on BriefScreen, OpportunityScreen and DecisionScreen until the proof of the changed pages is fetched: those were put back after 53048904995 began.
- A view is kept under the page it stands on (`module.page` in `saved_views.dart`): the walk presses the sheet once in the whole app and lays that press beside every page. In a long list of choices it writes the last rows down as words; each can be pressed (`TAP='tip:نطاق العرض|الدولة|هولندا الكاريبية'`).
- `TAP='tip:إجراءات'` presses what has a sign alone. A brief of one point: `/strategy/briefings/69?entity=1`.
- The five lines were seen on their pages (23:55): `/strategy/briefings/69` with `TAP='tip:إجراءات|تابع|ما الخطوة؟|سؤال يحتاج إلى قرار'` (the field), `/strategy/pipeline/1` (both sentences stand without a press), `/strategy/decisions/1` with `TAP='لم يُكلَّف أحد بعمل.'` (what the work is).
- `CashDip`, `FormerAnswers` and `WayThreads` (parts of the pages of ms2) have their words and wait for a judge.
- 53056862429 (BriefScreen, BriefingsScreen, OpportunityScreen, DecisionScreen, PlanScreen) is read: five of five whole, no save gone, nothing in `faults.md` or `clothes.md`. Nothing of this piece is open but the judge of the three parts above.
- `both.sh` over few pages calls a form lost that an older local walk pressed on another page (`"told": "elsewhere"` in `says`): the follow-up of a brief and the work of a question are whole in the proof of GitHub.
- `still.mjs … --words` names the calendar of PlansScreen ("Until" of a draft) since 53056862429: that proof only passed through the page and told the calendar on SessionScreen and BriefScreen. 53048904995 pressed it on the page itself, and it was opened by hand again (`/strategy/plans`, `TAP='إعداد مسودة من سؤال|حتى'`): days, months, the year and the typed day are there. It gets no reason.
- PlansScreen was gone through once more by hand for the 19 lines of 53048904995 (1 January): all 17 figures it named stand in the list of "The figure" and 16 were chosen by a press, the search takes its words and has its cross, "What it should do" has its three answers, the calendar of "Until" opens. Nothing on the page changed. `TAP` finds a name inside a longer one ("مجمل ربح الأصناف" presses "هامش مجمل ربح الأصناف"): such a row is looked at in the list itself (`HEIGHT=23000`).

**The judge after the reasons of 53048904995** (1 January, from 00:20)

- Sixteen pages and `WayThreads`, `CashDip`, `FormerAnswers` were laid beside the release before (390 in both languages and grounds, 360 with large letters, 1024) and every reason written since 31 December, 21:05 was held against its page. One covered a loss: a critical message under "What was sent to me" no longer said in its row whether nobody had answered yet. It says so again under its name (`_sentRow`), a test holds it, and the two reasons tell what stands now.
- BriefingScreen: the list under the lime is called "What waits after it", as on the tower.
- `FormerAnswers` has no record in `pd_ms0`: `former_answers` of a market entry was filled by hand to look at it and emptied again.

**The closing of 1 January (proof 53063157211, every window)**
- All 48 lines are settled. One was a real loss: on OfficerScreen the third office of the officer had no link, because `who-works-on` answers an office of a company outside the chosen ones without its name (`name: ''`). `BehindIt` (`workforce/parts/behind_it.dart`, shared by all centres) takes the name from the offices the reader knows, else says "An office", and the link stands.
- DecisionScreen in large letters and on the tablet was not walked by that proof: what lies fetched there is of 31 December, 20:40, before the sentence under The options came back. It stands in all three (drawn at 390, 360 with 1.5, 834); the last proof has both windows.
- A reason for words names both languages; the days, figures and names of the English walk have the reason of their Arabic twin.
- The part `LookFirst` of the decision center is called `strategy/board/LookFirst` in the register since the reputation has one of that name; its words went with it. `FoundMonths` and `strategy/presence/LookFirst` are parts of ReputationScreen: their words are of `ms2`, though `mine.mjs ms0` names them.
- Proof 53069655165 (every window, 1 January) is read: OfficerScreen and DecisionScreen are whole in all sixteen, every save is sent, no fault and nothing of the old clothes. Nothing of the piece is open.

**The judge after the closing** (1 January, from 01:50)

- The 13 pages that had gone back were laid beside the release before (390 in both languages and grounds, 360 with large letters, 1024, four of them as `onlooker`), and the 23 reasons written since 00:33 were held against their pages one by one. None covers a loss; three said something untrue of the page and say now what stands (a day without its year, the fold of the brief that tells when it was written, Show fewer of the onboarding).
- BudgetScreen: what was spent opened in a column half as wide as the piece. The fold stands over the foot now and opens over the whole width; beside the lime stands what the money is a part of. `ModelAdvice`: kinds of work nothing can be said of stand in one row under the reason they share, and where several profiles carry one name each is called by what it is for (`workforce.cost.purposes`).
- The scales of the board (`OptionScale`, `_Beside` of the criteria, `OutcomeLane`) ran from left to right in Arabic too. They are amounts and no days: they rise with the reading now, on SessionScreen, DecisionScreen and AccountabilityScreen; a test holds the lane in both languages.
- The server says ":count things keep customers out." also of one (`backend/lang/en/strategy_presence.php`, seen on the tower in English): PHP is not touched here.

**Where it stands (2 January 2027, 02:45 UTC).** Closed on 1 January, before pages were read state by state (`READING.md`). On every other piece of the app that reading found losses no walk had seen, so it is owed here too and **has not begun**:
- Two losses are known and not mended: a row of AnalysesScreen no longer says who began the analysis and when (`strategy.plans.studies.begun`, `made_by`, `made_at`); a row of WarRoomScreen no longer says why the board was called (`because_name`).
- `hides.mjs strategy --phone` prints some 338 lines marked `~` for these pages: each is to be held against its page.
- Reasons only their writer has read: the ground behind a sheet called Refuse (AnalysesScreen, WarRoomScreen, ObjectivesScreen); the press that names group and page (AccountabilityScreen, BriefScreen, BriefingsScreen); the kept view of OnboardingScreen. Two reasons about CoverageScreen in `known/strategy.ms0.json` were found untrue.
- The pages: `^(strategy/board/DecisionsScreen|BriefScreen|InitiativesScreen|strategy/cso/OfficerScreen|strategy/board/DecisionScreen|AnalysesScreen|strategy/cso/WorkspaceScreen|strategy/board/RequestScreen|AnalysisScreen|strategy/office/TowerScreen|AccountabilityScreen|strategy/know/OnboardingScreen|BriefingsScreen|StrategySettingsScreen|strategy/spend/BudgetScreen|BriefingScreen|strategy/plans/PlansScreen|strategy/chances/PapersScreen|strategy/office/OfficeScreen|strategy/plans/PlanScreen|strategy/chances/PaperScreen|WarRoomScreen|ObjectivesScreen|PipelineScreen|SessionScreen|strategy/plans/HealthScreen|OpportunityScreen)$`
