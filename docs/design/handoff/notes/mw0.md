# mw0: the workforce in the app, part 1

Stands: WorkforcePage (head, office, row of pages), TowerScreen with all offices, CountScreen, DayScreen, MineScreen, OrderScreen, GiveWorkScreen, ResultScreen.
Not drawn: the tower when nothing waits for the reader, and a second attempt at a piece of work, for the example has neither.

Settled for the pages that follow:

- A row of the centre is `FacedRow` (`parts/faced_row.dart`): face, name, what differs. `usualOf` finds what more than half of the rows say; `UsualLine` says it once.
- `OrderRow`, `RequestRow` and `ScheduleRow` are built on it. In a card that sets no sides of its own they want `RowSides(18, …)` around them; in a `RowPanel` they do not.
- What else can be done with a row stands behind `ActsMark` at its end.
- `hasSides: true` on `WorkforcePage` with `Sides` and `Aside` gives two columns on a tablet. A gripping pair is only for one column.
- A calendar or a sheet is opened with the context of the page, not of the ink tile, or it comes up dark.
- A page that is there to be sent has one lime button over the whole line, and over it one line of what follows: `SaysItsActs(says:, isMain: true)`. Until it is decided who does it, the same button leads to that.
- Giving work is one page. Its parts are in `work/give_parts.dart`: `SentenceField` (words written straight on the black piece), `WhomPiece` (faces), `DuePick` (the next seven days and the calendar), `chooseWhom` (everybody in a sheet). They may serve MessageScreen and CallMeetingScreen, where somebody is chosen or a day is set.
- Words are written with the keyboard's own dictation; the voice of the assistant is not asked, for that would send something new. What work will cost is told by no answer before it is given.
- The drawings of the operations are in `ops/ops_drawings.dart`, the beads of the steps in `work/order_way.dart`.

To look: `drawn.sh mw0 OUT.jpg '/workforce/tower,/workforce/tower/work.in_review,/workforce/day,/workforce/my-work,/workforce/work/74' ar-light-390`. Giving work: `/workforce/work?to=d12` (somebody), `?to=d14` (not at work), `?task=9` (work of another centre), `?to=d5` with `TAP='workforce.work.give.kind|What would happen'` (a kind that needs something).

The tower over all offices: `mine/tower` leaves out what is queued, waits for other work or is under way. Those stand as a last group of their own in the quiet hue, so that the discs of an office are as many as the number beside them.

`a press on somebody goes to their floor and to them` of `workforce_office_test.dart` passes the strict way (`flutter test --no-pub` through loud.sh, 31 December) and fails only in the app that is up (`phone.sh mw0 tests`), whose window is wider. The test and the code stay as they are.

A word is taken out of `l10n` only after a look for its key in the whole app: `give.step` and `give.back` serve setting a schedule and calling a meeting too.

**ResultScreen.** `work/result_says.dart` reads the answer the way the web's `lib/workforce/resultSays.js` does (which figure leads, what is not known, which column is drawn, what each skill gave); `work/result_parts.dart` draws it. `ResultInWhole` stays as it was for the page of a review and of a project; whoever builds those may take `ResultOpens`, `ResultPart` and `ResultFolds` in its place. Lime only while the result is in review and its review opens for this reader; taking the file is quiet at the foot. To look: results 45 (final), 52 (waits, with the words of a model), 12 (refused, bars, tables: `TAP='Sales by category|Classes'`), 34 (four parts), 51 (nothing found), 99999 (not there). `WorkQuality` under it has its old shape and no line yet; it stands on OrderScreen too.

**ResultsScreen, WorkScreen, EmployeesScreen** stand (31 December).

- `CenterList(leads:)` (`strategy/parts/listing.dart`) draws a register that one piece leads: the page gets the rows, `meta`, the filters, `line(above:, isCounted:)` to lay where its rows begin, and `narrow` for a drawing that narrows the list.
- `LedPair(isBeside: true)` (`academy/led_list.dart`) on a page with `hasSides: true`: grips on a phone, stands beside each other on a tablet.
- `ResultRow` says its state only where it is not `usualState`; `isOfItsDay` leaves the hour alone. `DayHead` and `ResultDays` are in `work/result_days.dart`.
- `WorkLines` (`work/work_words.dart`) are pieces of work in one ground with what most of them share said once. It reads rows of `tasks`; for rows of `orders` (`WorkOfSomebody`) it wants a way that goes through `lineOf` and leaves out who has it.
- `OrderRow` leaves out a reason whose key is its stage. `FacedRow` without acts of its own is heard as one button.
- EmployeeRow and ColleagueRow are `FacedRow`; "AI employee" and "Colleague" stay written on them (a test holds that everywhere). In a `RowsCard` they want `RowSides(18, …)`.
- EmployeesScreen reads `/now` and `/performance` as the web does, each only where it is open. `theMeasure` and the teams are in `people/team_now.dart`.
- Lime on the work page only where somebody asks the reader something; what is given to them stands with its rows further down.
- `drawn.sh … TAP='التالي'` presses a column of the board, `DRAG=950` shows the rows of the employees.

**EmployeeScreen** stands (31 December): the parts first, each opening on a black piece of its own (`people/employee_lead.dart`: `StandingLead`, `LevelLead`, `HeldLead`, `WhoseHead`; `people/employee_terms.dart`: `SkillsPiece`, `TermsPanel`).

- `Portraits(rows, open:)` and `Portrait` (`people/team_now.dart`) are people as faces beside each other, for DepartmentScreen and OrganisationScreen as well. `WorksWith` shows how one person with two parts is named once. `HeldLines(measures)` draws measures with discs.
- `open_orders` counts what somebody has to review too; what is in its hands is `in_hand`, and `to_review` stands beside it (`handsOf`).
- `FacedRow(sign: null)` and `OrderRow(isOwn: true)` begin with the name; `ResultRow(isTheirs: true)` leaves out who made it. `EventLine(isOfItsDay: true)` says the hour alone.
- `askAct` and `askedIn` take `mayWait`, as `FormSheet` does.
- `MoveSheet` and the sheet of handing over (`hand_over.dart`) stand as they were and have no words in the register yet. The suspension was looked at, retiring somebody with work in hand was not.
- After a machine was started anew: `service postgresql start; service redis-server start`, or every answer is a 500.
- To look: employees 5 (leads a department, all measures), 9 and 10 (review others), 14 (suspended, with a reason), 1 (a draft, an officer), `?part=terms|talk|learned|history`; its acts with `TAP='إجراءات|تعليق عمله'`.

**OrganisationScreen and DepartmentScreen** stand (31 December), both in `people/organisation_screen.dart`.

- OrganisationScreen reads `organisation` beside `departments`, as the web does. `people/org_tree.dart`: `Teams` (who is under whom), `WhoWorksForWhom` (one team at a time), `PlacesToFill`, `FormerOf`. Where the reader may not read it the departments stand alone.
- `people/departments.dart`: `DepartmentActs` (`change`, `fill`), `DepartmentLead`, `LeadWanted`, `EmptyPlace` (a place nobody has, in the outline of its face), `DepartmentRow`, `FacesOf`. PersonScreen may take `DepartmentRow` for what somebody leads.
- A press that opens a sheet from a piece of ink or lime goes through a State `with Acts` and gives the context of that State, so that the sheet has the clothes of the page and a failure is said on the piece.
- `ifMay(ask)` (`team_now.dart`) is null only where the reader may not read; `ifOpen(ask)` is null for whatever went wrong.
- `EmployeeRow` and `ColleagueRow` take `isOfDepartment`. `Portrait` takes `press`, `size`, `lines`.
- A sign before a number (`+4`) wants a left-to-right mark before it in Arabic.
- To look: departments 2 (led), 1 (nobody leads), 10 (under another), 5 (another under it), 24 (nobody works there) and 25 (closed), of which 24 and 25 were added by hand to `pd_mw0`; `AS=workforce_colleague` for a reader who may do nothing (it says REFUSED for an address of the frame and draws all the same); `TAP='سلطان'` goes into a team.
- Not seen in a picture: the office without any department (a test holds its words), and more than eight in one department.
- The page of an employee asks for what was measured only by a number it can read in the answer, and stands whole without it: six tests of `workforce_talk_test.dart` hold that.

**PeopleScreen and PersonScreen** stand (31 December).

- PeopleScreen is a wall of faces under the word they said (`_Wall` in `people_screen.dart`). Whoever may take somebody in finds the place after the last on lime; a colleague finds their own word on lime (`standAct`, the same act as on their own page: same address, right and questions). With both, taking in is an outline.
- Who left is a `FoldedPart` (`legal/paper_pieces.dart`), which asks only once it is opened. `Folded` of `compliance_pieces.dart` keeps its state and asks at once.
- `people/person_parts.dart`: `PersonLead`, `AroundThem` (everybody once, under all they are to this person; up to three as lines, more as `Portraits`), `MaySayYes`.
- `WhoFace(hue: context.hues.orchid)` paints the letters of a person where the piece is about them.
- `hand_over.dart`: the sheet of a person says how much goes over with each answer. Not looked at: what stayed after it (`leftOver`) and the handing over an advice fills in (`handTitle@hand_over~2`), nor `MoveSheet`; they have no words in the register.
- To look: `/workforce/people` (also `AS=workforce_colleague`), `/workforce/people/34` (leads many), 35, 36 (nothing in hand), 37 (`AS=workforce_colleague`: oneself), 3 (no part here). In `pd_mw0` three of them have said how they stand by hand (`workforce_people`, `standing_at`); with that null for all it is said once over the wall. Somebody who left: `until_on` in the past.

**CallMeetingScreen and MeetingScreen** stand (31 December).

- `MeetingTable` (`talk/meeting_table.dart`) is the table with who sits round it: `top` lies on it, `places` stand from the first moment, `leaves` lets a press take somebody away. MeetingsScreen may take it for the one that is on.
- Calling is one page. `FacesToChoose` (`work/give_parts.dart`) and `chooseSeveral` (`legal/choosing.dart`) choose people anywhere. The questions of the employees stand under the table on a tablet. An hour that nobody named is 10:00, or the next one today, and stands over the button.
- One piece grips into the table of a meeting (`holds` in `meeting_screen.dart`): a decision of this reader on lime, then the short telling, the open questions, the agenda. What it says is not told again below. `OnTheTableEdge` is its ground.
- Two tests of `workforce_talk_test.dart` changed: the order of the minutes (what is decided comes first) and the way through calling (one page). What is sent is held as before.
- Not seen in a picture: a decision that waits on lime (no meeting of the example has one; the tests press it), and the acts of a meeting (move, end, call off, invite) over the new page.
- For the comparison: the hint under the aim ("An AI employee without a question of its own works on this") is said at the question itself; the two steps, "Back" and "Question 1 of 2" are gone with them; the note about who took part stands only where that part does. No reason is written yet.
- To look: meetings 1 (ended), 2 (called off), 3 (asked for), 4 (planned), 5 (on; `AS=workforce_chief` has its acts); calling with `'/workforce/meetings' TAP='الدعوة إلى اجتماع|نورة|لاحقاً|سبت'`.

**MeetingsScreen, MessagesScreen and MessageScreen** stand (31 December).

- `talk/meeting_rows.dart`: `TableOfSeats` (a table whose people are not named by the answer: seats look out from under it), `Seats`, `SeatsInWords`, `MeetingDays` (rows under `DayEdge`). Round is a colleague, square an AI employee; whole while on or held, a ring while planned.
- `CenterList(leads:)`: `about.line(isCounted: false)` leaves the count out now; it was taken and not heeded before. ResultsScreen asks for it too, where all of its results are drawn already.
- `talk/message_parts.dart`: `MessageRow` is a `FacedRow` (`isSent`: the face of the receiver), `MessageDays`, `MessageWhole(leads:)`, `BecameWork`. `MessagesAbout` is one tile and serves six pages.
- Lime in the inbox is the newest unread request, review or escalation. The opened message leads its page, not the first of its talk; "Answer" still answers the last.
- In the sheet of writing the words come directly after the receiver.
- Two offices: the app goes on with the office of the reader's last visit; give `?office=1`. The owner has no messages of his own: `AS=workforce_chief` has four unread, message 5 became work, 2 is an answer.
- To look: `/workforce/meetings` (also `?part=past`, `?q=`, `AS=workforce_colleague`), `/workforce/messages?office=1&box=sent`. Not seen in a picture: an inbox in which nothing asks something, a message whose work gave an answer already.
- For the comparison, no reason is written yet: the count over the meetings where all are drawn; the headings that repeated the chosen tab; the full date of a row under its day; "Planned" and "Ended" in rows where all are so.

**MyAssistantScreen and OfficeApprovalsScreen** stand (31 December).

- `talk/assistant_parts.dart` holds the parts of the assistant. `speakWith` and `EarlierTalks` (`talk/talk_with.dart`) open the talk from any page; `TalkWith` is only for the page of an employee now, has its old shape and no words in the register, and `EarlierTalks` neither.
- The page of the assistant no longer reads `employees/N/talk`: what it needs of it stands in the answer of `assistant` already.
- A skill is a full bead only when every permission it needs is ticked; one of several gives it a teal edge.
- To look: `/workforce/assistant?office=1` with `AS=workforce_chief` (has one) and as the owner (none). In review: set `state` of `workforce_deployments` 4 in `pd_mw0`, and back to `active`. Not seen in a picture: nothing waits, nothing to allow, resting, earlier talks, a permission taken away that cancels work (a test holds it).
- `gov/waiting_for_me.dart`: `WaitingByCenter`, `FirstToDecide`, `AfterIt`. Deciding leads to the page of the request; nothing is decided on the list.
- The list of the other requests leaves out what waits for the reader. `_others` reads on while a page holds nothing else: with 62 waiting the page used to say that nothing else was asked, though 200 were. It gives no count, for the server counts both together.
- To look: `/workforce/approvals?office=1`, `TAP='مركز الاستراتيجية'`, `TAP='عرض الكل|قبول اقتراح صاغه المساعد'`, `AS=workforce_colleague` (nothing waits).
- For the comparison, no reason is written yet: "AI employee" beside title and department of the assistant (its greeting says it), "It needs this for" (heard, and drawn as beads), "Waits for a decision" in rows under "Waits for you".

**OfficeApprovalScreen** stands (31 December).

- `gov/approval_parts.dart`: `AskedLines` sorts what was asked (what leads, what is asked in full); `AskedLead`, `WhoseWord` (lime: this reader can answer; amber: it waits for them and something is in the way; teal: approved; plain: the rest), `AskedInFull`, `WhoDecides`, `WhatHappened`, `MovedSince`. `NamedBeads` and `LevelStairs` serve `gov/evidence.dart` too.
- The acts stay at the foot; what a yes brings about is said on the lime piece.
- Mended: `askedValue` knew no `day` and no `days`, so the last day of a lent permission was said to be "nothing". It is said as on the web now; a test holds it.
- That the work or the lesson changed since it was asked for stands with what is in the way, no longer among what it rests on.
- `LessonTold(isDrawnAbove: true)` leaves out the figures; `lessonSays` gives their lines.
- To look: `/workforce/approvals/N?office=1`: 400 work, 391 a version not tested, 395 a budget, 396 a lent permission, 399 a lesson (asked by the reader), 390 approved, 403 turned down, 278 of the law; `TAP='من يحق له البت'`, `TAP='رفض'`.
- Not seen in a picture: a request that changed while it was read, a version that changes one in force, the plan and the result of a project, taking a request back.
- For the comparison, no reason is written yet: "Colleague" under each of those who may decide (heard at the face), "It waits for you." (it is the head of the lime piece), facts that are the pair now, the limits as pairs, "Here you see that it waits" where it is decided already.
- `CostOf` stands on five pages in its old shape and has no words; `LessonFigures`, `LessonThread` and `BetterWay` belong with the lesson.

**EmergencyScreen and GovernanceScreen** stand (31 December).

- `gov/emergency_parts.dart`: `WhatToStop` (the grounds of a stop, one inside the other; what rests lies in its ground in amber), `RestsNow`, `HoldRow`, `TurnRow`. A schedule has no ground of its own and lies in the office. The last line on a black piece that something grips into keeps to its side: `padding end = grip.bottomEnd.width`.
- `Foreseen` (`parts/put_to_rest.dart`) leads the window of every pause and stop, on any page.
- One test changed: the department that rests is counted before and after the choice opens, for it stands on the page twice now.
- `gov/governance_parts.dart`: `LevelsToStandOn`, `RuleRow`, `TimeLeft`, `Because` (somebody's words in their own direction). An act a rule narrows says so in its bead, with "in part" where the rule is not for everybody.
- To look: `/workforce/emergency?office=1`, `TAP='إيقاف المكتب'`, `TAP='What rested before'`, `AS=workforce_colleague`; `/workforce/governance?office=1`, `TAP='Prepares'`. Not seen in a picture: emergency with nothing at rest, with an office stopped, a switch that is off; governance on a tablet, as another reader, its two sheets, and its steps with large letters after the names were made to shrink.

**TrailScreen, OfficeSettingsScreen and QuestionsScreen** stand (31 December).

- `gov/trail_days.dart`: `TrailScore` (a line of dots for everybody over the days; a name or a day pressed keeps its acts), `TrailDays` (day, person, act, each said once). Up to six acts are told on black without the drawing. The trail of the database is only added to: nothing in it can be changed to see a state; the few acts were seen by raising `_few` for one picture.
- `shell/office_doors.dart`: `DoorMark` and `OfficeDoors`. An act goes with what it brings about (`OfficeAct`), since "stop" and "turn off" are one word in Arabic. The center that is off was seen with `SHOT_GIVE=/workforce/center/offices=FILE.json`.
- `QuestionsScreen`: the note of a form stands over the button of its last step, before that the name of the next step; `AskHead(names:, onStep:)` makes the pieces of the line lead back. `grows` is built inside the black piece and takes its ink from there.
- To look: `/workforce/trail?office=1` (`TAP='طارق السحابي'`, `TAP='30'`), `/workforce/settings`, `/workforce/lessons/1?office=1` with `TAP='إجراءات|تعديل|متابعة'`.
- Two tests of `workforce_settings_test.dart` press what stands in sight now ("Let it go on", the row of a company without an office) and no longer the mark behind which it lay. What is sent is held as before.
- For the comparison, no reason is written yet: "Colleague" beside each name of the trail (heard at the face), the full date in every row (the head of the day has it), the same act over several things in a row said once; "On" under every office where all of them are (drawn and heard), "Not opened" in each row (the head of the list), "Actions" as the title of the sheet (the name of the office).

**OfficeScreen** stands (31 December). The house, the floors, the plan and the signs are as they were; what tells of them was thought anew.

- `office/office_people.dart`: `AtWorkNow` (the count over the sky), `NeedsSomebody` (lime where a `may` of one of them is this reader's, graphite where not), `HowAllStand` (a line of faces for each state; leads the management view on ink), `StandsSo` and `alike` (those beside each other who say the same, taken together).
- Whoever is chosen, a room or a state takes the place of the lime piece and grips into the foot of the picture (`grip` of `ChosenCard`). Over all houses nothing of one house is said.
- The class `_Sheet` of the plan is called `_Floor`: it was never an opened page.
- "Changed between by hand and by itself" is "switched between manual and automatic arrangement", in both dictionaries, with its reason under `renamed`.
- One test changed: the count is found as its figure, its words and the one sentence that is heard.
- To look: `/workforce/office?office=1` with `TAP='wait:10|…|wait:8'`, since the picture comes after the page: `الطابق الأرضي`, `ليان`, `كل المقرات`, `من في كل غرفة|المالية`, `tip:workforce.office.tools.plan`, `tip:workforce.office.tools.full`, `مفتاح العلامات`; `AS=workforce_colleague`. Nobody in it: `SHOT_GIVE=/offices/1/now=FILE.json` with `figures` empty.
- Not seen in a picture: a meeting that is on, an answer grown old, a house being built, a round through the work, pictures that are missing (tests hold all but the look).

**Judged on the evening of 31 December** (tower, day, my work, department, organisation, lists behind a number, one piece of work, giving work):

- The tower has the numbers of the projects to decide and of the proposed schedules under the rows of what needs somebody: no other piece says them.
- `ScheduleRow(usual:)` with `usualTimeOf` leaves out what most of the schedules say of their last time.
- `CostOf` tells the limits under the name of whose they are; one nothing was used of is a line. Five pages have it.
- `sinceSaid`, `dueTold` and the rows of requests write a day without the year (`momentInList`, `dayInList`).
- A department of eight and fewer has the way to search and filters at the foot of its team (`key:seek`): whoever left it is listed only when narrowed by state.
- OrderScreen goes back: work it waits for and its parts are the same rows told twice. `still.mjs` has open lines yet for GiveWorkScreen, OrderScreen and EmployeeScreen; the lines of CountScreen are of a walk that found the list still coming.

**Judged on the night of 31 December** (people, meetings, messages, the assistant, approvals, stops, rules, the trail, the settings, forms in steps, the office):

- `AreaSwitch` (`kit/places.dart`) sets the names of the pages smaller where a word would break; the seats of a meeting grow with the letters.
- `askAct` and `askedIn` take `waitsUnder`: the name of the line in which what narrows waits. The sheets of a rule and of a loan have it.
- What stands behind `excludeSemantics: true` with `button: true` says its `onTap` too, or nobody can press it by ear.
- Reasons for these pages are written; `still.mjs` has open lines only for OfficeScreen (its proof 53014978783 was still waiting), and for `gone page` of CallMeetingScreen and of the page of adding a paper, which are proven again.
- A choice of a year in the calendar has two hairlines of the system; `clothes.md` counts them on every page that asks for a day (PeopleScreen, TrailScreen).
- Not seen by the judge: laying something before a meeting (`meeting.parts.write`), what stayed after handing over (`leftOver`), a version that changes one in force, an emergency with an office stopped.


**Judged late on 31 December** (organisation, department, and the parts in them; the walk of `both.sh` of 19:03 to 19:26 is what is meant by "the walk"):

- Closed: OrganisationScreen, DepartmentScreen. OrderScreen tells a piece that is awaited and a part at once only once (`AroundIt.groupsOf`), the open question only where it is answered, and what is not there yet as a line each.
- ResultScreen says of which day a value from before is, and every day of what is not known. The web's `resultSays.js` was not looked at for the same.
- `/tmp/premier-v4/tmp/shots/mw0-both.txt` has the open lines of CountScreen, EmployeeScreen, EmployeesScreen, GiveWorkScreen, OrderScreen, ResultScreen, ResultsScreen, WorkScreen. Most are the chips of the other pages (the reason written for OrganisationScreen fits) and the one button of the filters, whose choices are a pill each. To be looked at, not supposed: "عرض المزيد" on the three lists, "الترتيب حسب" on WorkScreen, the titles of the acts of an employee ("متابعة عمل طارق؟"), the steps of a remark on OrderScreen.
- `ResultCard`, `ReviewNote` and `OfficeApprovalRow` (`parts/work.dart`) are opened by no page, a test alone draws them.

**Judged in the night of 31 December** (office, tower, day, my work; the department asked about once more):

- `both.sh` of 20:10 with the mended walk: these five pages are whole with the reasons of `known/workforce.mw0.json`, and no save is lost. The app of the release before did not come up on this machine, so there was no look at pictures of before beside after.
- MineScreen: a result that did not pass its checks says so (`_isUsual`); it was left out for every review.
- `ChosenCard(isInHead:)`: only the name of a person stands in the head that grips; a state or a room has the whole line under it. The people of a state or a room stand under the word for how they stand (`_byState`); `StandsSo` and `alike` are in `office_pieces.dart`. The card of a room was not seen in a picture after this.
- Shared: `InSight` (`kit/segments.dart`) draws any line of choices to the chosen one; `FootButton` (`legal/compliance_pieces.dart`) begins at the edge of the text above it. Seen in the office alone, not on the other pages that have it.
- `EachMinute` and `ops/TimeLine` have no judge: neither was watched at work.
- The office says "0 of 25 are at work now" and under it "Working 1": the server counts whoever said themselves that they are busy as working, and not as at work.
- `PagedRows` asks for the next page by itself within 400 points of the end and keeps "Load more" at the foot while there is more; read in the source, not tried on the three lists.
- `a press on somebody goes to their floor and to them` fails in the app that is up and passes with `flutter test`.

**Mended in the last hours of 31 December** (what the judges sent back):

- EmployeesScreen: where `now` or `performance` fails its place says so and asks again; only a 403 leaves it out. Three tests hold this and that the last row of the third page is reached by scrolling (`PagedRows` keeps "Load more" at the foot only of a list that has neither a line nor a frame).
- EmployeeScreen: no panel for work where nothing is in its hands; the lead says so also beside what waits for its review.
- `momentInRow` and `dayInRow` (`parts/moments.dart`) leave out the year that runs: schedules, meetings, messages, the trail (`EventLine`), what waits for me. `momentOf` and `dayOf` stay for a record.
- `standings.working` is "Busy", "مشغولون", in the web's dictionary too: the server counts a colleague who said so there, and not among those at work.
- NewEmployeeScreen: whoever one can be like stands with the department, all of them at once.
- LimitLines on BudgetsScreen is right as it is: it stands under the name of its budget. FormSheet joins the names in its fold in small letters already.
- `both.sh` of 20:19: its lines with the reasons of now are in `/tmp/premier-v4/tmp/shots/mw0-both3.txt`. CountScreen gave no answer. The walk opened the acts of another employee than in the release before, so a title with a name proves nothing.
- The folder for pictures of one's own is `/tmp/premier-v4/tmp/shots/mw0`: the scratchpad is shared, and another piece's `a.jpg` lies there.
- The key to the signs was not seen in a picture: `TAP='مفتاح العلامات'` does not reach it, the card lies under the fold of a list that builds as it scrolls.

**Mended in the night of 31 December** (looked at one by one; what is not named here was not reached):

- OrderScreen: a reason that only repeats the stage is left out of a row (`_saysTheStage` in `parts/work.dart`); what happened in the same minute stands under its time once (`EventLine`). Where a result waits, `_Came` opens its review and the result beside it, and the black piece has no second button. `order_acts.dart` and `give_remark.dart` are those of the release before but for a name: what the walk calls gone there (hand to another, change the aim, wait for other work, the questions of a remark) is on the page.
- Looked at and left as they are: GiveWorkScreen (kinds of work, the sheet of everybody), CountScreen, OrganisationScreen, DepartmentScreen (`/workforce/organisation?department=2`), ResultScreen, and WorkforcePage refused (`/workforce/office?office=3`, `AS=workforce_colleague`: what is closed, why, and the way to one's own offices).
- `_TableRows` of a result says a column as unknown once only where one reason holds for all its rows.
- `meeting.parts.write`: `'/workforce/meetings/5?office=1' AS=workforce_chief TAP='عرض شيء على الاجتماع|مهمة'`. What it is stands in sight (`kindAsk` in `talk_words.dart`, for other forms as well), what becomes of it at the button.
- `MoveSheet`: who goes on with the work stands under what is in the way; what changes and the reason follow. `'/workforce/employees/12?office=1' TAP='إجراءات|إحالته إلى التقاعد|wait:3|من يستلم عمله|خالد'`.
- `leftOver` and `handTitle@hand_over~2` were seen with rows given by hand in the code for one picture: `pd_mw0` has no advice and nothing that stays behind. `WhichWork` is built of `ChoiceRow`.

**The last round of 31 December** (what was still named; what is not named here was not reached):

- TalkWith (`TalkWith(12, one: employee, …)`): the black piece says who it is and what they say of themselves and stands at once; the questions grip into it on lime; what is in their hands, what came of it and what it cost follow, on a tablet under the shorter column. Giving work stands under the thumb of the page and no longer a second time in the part; why it does not go is still said there. A reader without `ai.use` gets no lime. The name is the one of the talk's own answer once it is there.
- EarlierTalks: a row for each talk with its day, five and then the rest. Seen with three talks (`POST /ai/conversations/ask`, about `workforce_employee` 12, sent to the server of this tree). `'/workforce/employees/12?office=1' TAP='محادثة|wait:2'`.
- VersionChanges stands right under the request and before all that is asked; its cost is said once where the budget is what changes. Seen: `/workforce/approvals/457?office=1` in `pd_mw0`, version 78 of employee 12 (level 2 to 3, a budget where there was none, one permission added, two taken away). It was written, tested and sent for approval through the server; a trial cannot be made by hand, its table only takes what is added. One stray trial of version 78 with the curriculum version `0` lies there and counts for nothing.
- `UsualLine` goes on in small letters after its colon. The line under the results of an employee keeps to the edge of the panel, and so does "Earlier" under the history.
- `Semantics(button:, excludeSemantics: true)` has its `onTap` in the law, the strategy and the plan of the office too. Left as they are, for they are no buttons and their label says all: `kit/draw/strata.dart`, `cost/calls_of_month.dart`, the scatter in `strategy/parts/charts.dart`.
- Looked at and left as they are: TowerScreen, EmergencyScreen and GovernanceScreen (first window, Arabic, dark or light, and the last two at 360 with text at 1.5), OfficeSettingsScreen as `workforce_colleague` (reads, no act), the coming days of the schedules.
- `EachMinute` was not watched: the picture after 75 s stands as before, but no log proves that the page asked again.

**The four that were left, 1 January 2027** (looked at in both languages, light and dark, with large letters and on a tablet):

- DayScreen: of a day that is over what failed or was finished grips into the lead, else what is open now; that the day after it is not kept is a line at the foot (it was a whole blue piece). The arrows run from left to right in both languages, as the days under them do. `DueWay` measures its words: with large letters its two ends stand under today, before that they lay on each other. `'/workforce/day?office=1&on=2026-12-28'` has four finished, `on=2026-12-20` none.
- The year in the rows of my work and of the tower (`sinceSaid`) goes by the rule of everybody, `Formats.goesWithoutYear`: near the turn of the year a day says none.
- MineScreen: seen as the owner and as `workforce_colleague` (work given to them, with Accept). Nothing else changed.
- CallMeetingScreen: an hour of today after eleven at night was one that had begun; 23:59 is offered then.
- QuestionsScreen: a step begins at its first line, also with large letters (`_goTo`). The forms of a paper (with what is needed first missing), a curriculum and a lesson were seen: `/workforce/academy/materials?office=1` `TAP='Add a paper|Go on'`, `/workforce/academy/exercises?office=1` `TAP='جمع منهج'`, `/workforce/lessons/1?office=1` `TAP='Actions|Change|Go on|Go on'`. Not seen in a picture: a refusal of the server and a record changed meanwhile (the tests hold both), and the form of an exercise.

**The small parts, last hours of 31 December** (each looked at in the app; their words in the register are still to be written, `mine.mjs mw0 --words`):

- `WarnLine` has its sign beside the first line of its words (before, only its colour said that it warns). `StateMark` is drawn by `SaidMark`: one way to draw a state.
- `EventLine`: whoever did several things in one minute is named at the first of them, and the level all of them speak of as well.
- `RunSteps` (`work/order_parts.dart`): the state and the moment most of the steps share stand once under them (`UsualLine`).
- `GiveRemark`: the four answers are equally large, a sign over its word, two to a line where a word would break; what they send and ask is as it was.
- `WorkQuality` takes the checks and the review as `quality/review_parts.dart` draws them now (dots for the checks, how a review was done behind one press); nothing of it is drawn twice here.
- `HeldLines`: what is drawn begins at one edge in every line. `FacesToChoose` grows with the letters and answers the finger.
- Looked at and left as they are: StandingLead, WhoseHead, WhoFace, WhoLine, Portraits, DuePick with its calendar, `whoLegend`, LessonFigures, LessonThread, BetterWay, WorkOfSomebody, CostOf, RefLines, DayHead, SkillsField, LevelField, StepFields, the key to the signs in its code (each sign once), BudgetsScreen, `FootButton` on the page of the strategy's office. 
- `EachMinute` is held by "an open page … is read again each minute, for as long as it is open" in `workforce_ops_test.dart` (tower, day, health).
- `calls.py wt/before .`: no call to the server is gone.
- To look: `/workforce/lessons/2?office=1`, `/3`; `/workforce/work/7?office=1` with `DRAG=900`; `/workforce/work?office=1&to=d14` with `TAP='الجميع بالأسماء'` or `TAP='tip:workforce.phone.work.give.otherDay'`; `/workforce/studio/versions/76?office=1&step=skills` and `&step=level`.

**The last five parts, night of 31 December** (each looked at in the app; their words in the register and the reasons are still to be written by whoever closes the piece):

- BehindIt: rows of `FacedRow` (new there: `goesOn`) in a `RowPanel`. Who it is and the office stand at one edge; "AI employee" is said by the head and by the face for whoever hears it, no longer in each row (a reason for the walk: `worksOn`, on the pages of the law, the strategy and the assistant). The same employee by name and title in several offices is one row that leads to each office. Of a list of tasks the title leads, then who has it, with the ways to them, to the work and to its result. `/legal/officer` has it from the server; work and tasks were seen with answers by hand (`SHOT_GIVE=/who-works-on=…,/work-behind=…`, files in `tmp/shots/mw0/`).
- CameOut: a sentence the server says twice stands once; the first is in full ink. Under one another (`isOfSeveral`, TalkWith) each result says its first sentence and folds the rest behind "Show all", as the web's `brief` does. `/workforce/employees/3?office=1` `TAP='محادثة|wait:2' DRAG=800`. Of a meeting it was not seen with a result: `pd_mw0` has none.
- WaysOut: where several things are missing and one way does not serve them all, it says under it what it is for (`onlyTheWay`). `/workforce/skills/group_portfolio?office=1`.
- OpenDepartment: what can be opened stands in sight in the sheet, and is chosen where only one is left; what it does is said beside the button. `/workforce/studio/versions/76?office=1&step=where` `TAP='القسم ليس في القائمة؟|wait:1'`.
- PressedMark: has the ink of its ground, is heard, and stands still for less movement. "Load more" of CountScreen and of the towers beside each other keeps its button, which turns (`Act(isUnderWay:)`), so nothing moves. PressedMark stands now on AccountRolesScreen alone. None of this was seen in a picture; tests hold the mark, none holds the two buttons.
- OfficeScreen without its pictures: "Try again" is `Again` and goes under its words with large letters; not seen in a picture. `workforce_office_test.dart` ran ten times on 31 December and passed each time; the press that once failed on GitHub was not found.
- Proof 53049463478 holds the whole piece with SkillScreen and ScheduleScreen, asked after the walk was mended (22:28); it stands in place of 53046381596, 53041163167, 53037989910 and 53034840082. Of OfficeScreen it lacks the line above.

**The closing round, first hour of 1 January 2027 in Kuwait** (a new month and a new year show states nobody had seen):

- CostScreen: in a month in which nothing was spent yet, the words that lead lay under the piece that grips into them. They keep to their side now (`AboveGrip`). `/workforce/costs?office=1`; the month before with `&month=2026-12`.
- `limitWhole` (`cost/cost_words.dart`): an amount and its currency go into the next line together where they stand large (BudgetsScreen, `LimitBar` of the nearest limit).
- MeetingScreen: before a meeting was opened nobody is said to be "invited, did not join"; it stood under each of them, or once, for a meeting that is still to come. Once it was opened it is said as before. The line is gone from the page of a planned, asked for and called off meeting on purpose.
- Shared: `NameText` gives Arabic letters in large type a line of 1.35, for the tails of a name lay on the line under it. Seen on PersonScreen, in both languages, and on the budgets.
- Every line of the register that is ours has its words. `ReviewNote`, `ResultCard` and `OfficeApprovalRow` say that no page opens them.
- To look: `MoveSheet` with its changes: `/workforce/employees/12?office=1` `TAP='إجراءات|تغيير مكانه|wait:2|القسم|العمليات|wait:1|قراءة ما يتغير|wait:3'`. `AddedByOffice`: `/workforce/academy/employees/17?office=1`. `MomentField`: `/workforce/meetings/4?office=1` `AS=workforce_chief` `TAP='إجراءات|تغيير الموعد|wait:1'`.
- WorkScreen: the board brings eight of each kind that waits for the reader, and a ninth review had no way to it. Under "Waits for you too" stands "See all N" then, to `/workforce/my-work`; a test holds it. Up to eight all of them are rows there, so "Review the result" as the act of the first alone loses nothing.
- Proof 53049463478 is fetched (`told.sh`), read it with `still.mjs workforce '^(…)$' --phone --words`: its `faults.md` and `clothes.md` are empty, and of 13 kinds of saves on the pages of work, employees and people none is gone (`writes.mjs`). Open lines without a reason: EmployeeScreen 93, WorkScreen 64, ResultScreen 54, OrderScreen 42, CountScreen 34, ResultsScreen 33, OfficeApprovalsScreen 28, OfficeScreen 21, TowerScreen 18, GiveWorkScreen 15, TrailScreen 14, ScheduleScreen 13, MeetingsScreen 11, the others eight and fewer. Not worked through: to be read page by page, with a fresh context.

**Judged again, last hour of 31 December** (proof 53049463478, read with `still.mjs … --phone --words`; it began before what is named here):

- Whole with the reasons of `known/workforce.mw0.json` now: CallMeetingScreen, GiveWorkScreen, CountScreen, OrganisationScreen, DepartmentScreen, EmployeesScreen, ResultsScreen.
- Open lines without a reason, so without a judge: EmployeeScreen 93, WorkScreen 64, ResultScreen 54, OrderScreen 42. All four stand well in the pictures. `HandOver` has its field for what is open still ("open", folded), though the walk did not write into it. Not read either, on pages closed before: OfficeApprovalsScreen 28, OfficeScreen 21, TowerScreen 18, TrailScreen 14, MeetingsScreen 11 and those with fewer.
- `still.mjs` cuts a line at 200 letters: what a save sent before and sends now is read in a copy of it with a longer cut.
- ResultScreen: in `NameAndFigure` a figure that goes under its name begins some way in, where what it was before is longer ("Revenue per customer (orders)", `/workforce/results/9?office=1`, English, 390). To be mended in the kit.
- HeldLines gives what is measured a line of its own with large letters; `amountsWhole` keeps an amount and its currency together in the sentence that leads a piece of work; ResultsOfSomebody is a RowPanel as the work beside it is.
- Not seen, so not judged: `leftOver`, `handTitle@hand_over~2`, WhichWork (no such rows in `pd_mw0`), FormerOf open, `_Sheet`, MarkedLine and VersionChanges of the studio. ReviewNote, ResultCard, OfficeApprovalRow are opened by no page.

**Judged to the end, first hours of 1 January 2027** (`mine.mjs mw0` names nothing any more):

- WorkScreen, OrderScreen, ResultScreen and EmployeeScreen stand, and every line of the walks 53049463478 and 53054247390 about the pages of this piece has its reason or is back on its page (`still.mjs workforce '^(…)$' --phone --words`). What is left of QuestionsScreen is one `gone page`: the walk did not open `/workforce/academy/materials/add` a second time. It gets no reason.
- `Digits` (kit): of less than one the places after the point are as large as the figure (0.03); a folded amount is as wide as its longer line. `EntryRow`: a figure under its name leaves the column of figures and begins with the name. Tests in `kit_test.dart`.
- `CostOf`: the total leads; one part alone is named, several are on the band.
- `WhichWork`: its rows stand apart. `MarkedLine`: the mark is on the middle of its first line in large letters too.
- To look, with answers by hand (`SHOT_GIVE` where the app is started): `/quality/advice/k1=FILE` and `/workforce/employees/11?office=1&act=hand_over&advice=k1` for the hand-over of an advice; `/versions/77/compare=FILE` and `/workforce/studio/versions/77?office=1` `TAP='ما الذي يتغير|wait:3'` for rights that are added or taken. A right there has `name` and `name_ar`, an advice speaks with `en` and `ar`.
- `GET deployments/12/versions` answers 500 in `pd_mw0` alone: the stray trial of version 78 written by hand. No fault of the app.
- `ReviewNote`, `ResultCard` and `OfficeApprovalRow` are opened by no page and stay with their example in the test.

**The 124 open lines of 53062154917, read on 1 January 2027**

- CountScreen had lost nothing: the requests that wait for the reader stand there by name, each with its page (two tests hold it). The walk opens the first number of the tower it meets, which is the open work now. What was lost stood on the tower: of each number that waits for the reader three were named, and one of all was left. They are back on the lime piece as rows under the first.
- Back as well: title and department of who does a piece of work and who made a result; the count of a floor for whoever hears the page, and among the houses; the number of the version of a request that is decided elsewhere; that nobody invited joined a meeting that was called off, once. Of a meeting still to come it is not said, as settled before.
- A request decided elsewhere no longer carries the sentence "you see it here so that you know it waits" once it was decided: it would be untrue; the button to the other centre stands.
- Left: QuestionsScreen, `gone page` of `/workforce/academy/materials/add` (a walk that did not open it again), and on the tower what the next proof has to show as back.

**Said in every state, read on 1 January 2027**

- All pages of the AI employees were read beside the release before, state by state. What was lost is held by `mobile/test/workforce_told_in_every_state_test.dart`, one test for each.
- The pattern of what gets lost: the first record of a list, drawn large, said less than its row (stage, priority, day, reason); a state was said only where the server gives a reason; a page with nothing on it dropped its acts and what holds without any record; one part that failed took known facts with it; the usual reason was left out of rows on pages whose heading does not say it.
- So: `usualReason` belongs over every list of `ReviewRow`, and `reasonOfReview` into a piece that leads with one review.
- `a press on somebody goes to their floor and to them` waits now until the floor is drawn, as long as the other waits of that file; what it expects is the same.

**Read field by field against the release before, later on 1 January 2027**

- Back: on the tower, how a piece of work or a schedule stands beside a reason of its own, and that only the first of many are read out; on a result, that a value of before is an estimate; on a colleague, how much open work is theirs in all. One test each (`workforce_told_in_every_state_test.dart`, `workforce_people_test.dart`).
- `talk_with.dart` was never the whole of MyAssistantScreen: with `alone` it told the talk and nothing of work, so what somebody does and what holds it up belongs to the page of the employee, where it stands.
- The same reading of the other pieces of the staff (mw1, mw2) and of the accounts and the data quality (mc0). Back: in the register of papers, from when a paper in use holds beside until when; in the lists of lessons, writing one where nothing fits the state they are narrowed to; among the schedules, that one begins a project and no single piece of work; on the advice, that nothing was carried out and that no role is held twice, where the first asking failed and the second found nothing; on the data quality, the figures each finding of one cause spoils by itself (only those all of them shared were said, and the lead counted those of the first alone), and whose account a finding is in where more than one was gone through. One test for each state.
- Read and whole as they are: the learner, a trial, the exercises, the remarks, a paper, the versions of the house, a new employee, the skills; the costs, how the work runs, the projects and one of them; the Odoo accounts, the recoveries, the settings. What the lists of words name there stands in other words or in a shared part the page never used.
- ErrorsScreen: with no open fault, but one that somebody took on or one that came back, it says 0 open and no longer that nothing has broken.
- BudgetsScreen: an earlier budget says what it allowed for a day and for one run as well. LoadScreen: that the other late tasks have begun is said only where all that wait to begin were told, as on the web.
- Read in both releases and whole, line by line: the lists of mw0, mw1, mw2 and mc0, and with them QualityScreen, QualityRulesScreen, PerformanceOfScreen, MemoryScreen, MemoryItemScreen, ScheduleScreen, SetScheduleScreen, AskScreen, AccountSyncScreen, ComparisonScreen, FilesSetAsideScreen, PersonPermissionsScreen, RecoveryScreen, UserFormScreen, SetPasswordScreen, AlertRulesScreen.
- Studio, VersionScreen: whoever only reads a version, the approver too, is told what a full and an empty dot mean, and which steps are the usual ones for anybody new. TemplatesScreen: of several closed templates each says its department and version beside the day it was closed.
- ReviewScreen, LessonScreen, StepScreen, AddPaperScreen, SkillScreen, TemplateScreen, PreviewScreen and CompareScreen were read in both releases as well and are whole. In two places less stands at first sight, by design: a writer sees the first line of each step and not three, and the closed list of templates offers no new one (a test holds that).
- AskScreen, and the plan on ProjectScreen and PlanVersionScreen: what was asked for and will not happen stood under the fold of what was understood; it stands in view now, once. MemoryScreen: what is known, and what an employee would be told, says "As of" before its day, beside the day it holds until.
- KnownPart, PreviewPart and WaitsToBeKept of MemoryScreen, and PlanShown, PlanWaits and the ways to ask of AskScreen were read in both releases as well. Nothing of the four lists is left unread; the fields of definitions.dart are another hand's.
