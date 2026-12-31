# mw0: the workforce in the app, part 1

Stands: WorkforcePage (head, office, row of pages), TowerScreen with all offices, CountScreen, DayScreen, MineScreen, OrderScreen, GiveWorkScreen.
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
