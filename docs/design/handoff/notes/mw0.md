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

DepartmentScreen shows the new rows but was not thought anew.

Thought out and not built:
- EmployeeScreen: the segments of its parts at the very top, so that they stand still; each part has a black piece of its own. `now`: portrait 112, name large, title, state and since, what it does, three figures (`open_orders`; `load.in_review`, `load.late` of `performance`), up to four measures as discs with `theMeasure` first; the three it works with (manager, reviewer, who answers for it) grip into it on orchid as faces. Under it work and results without its own face in every row, its place as `Pairs`, those it manages and reviews as portraits (`_portrait` of `TeamNow`). `terms`: the level as four steps, what may run at once, the money, the trial; then duties folded, skills with "ready" said once, a version on its way, what it cost. `learned`: all measures as lines with discs, then tests and memory. `history`: under the number of its days. `talk` stays (`TalkWith`). The acts at the foot and `advised` stay as they are.
- OrganisationScreen: who leads which department as faces beside each other, the departments nobody leads (8 of 10 in the example, all with `may: change`) on lime with the act for each, one under another where one stands under another; the closed ones folded; opening and adding quiet at the foot.
- DepartmentScreen is its record: the name, its lead and manager as faces on black (nobody: lime with the act), its employees by what they are at (`TeamNow` with the figures of that department), its colleagues.
