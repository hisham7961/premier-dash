# mw0: the workforce in the app, part 1

Stands: WorkforcePage (head, office, row of pages), TowerScreen with all offices, CountScreen, DayScreen, MineScreen, OrderScreen.
Left: GiveWorkScreen is as it was. Not drawn: the tower when nothing waits for the reader, and a second attempt at a piece of work, for the example has neither.

Settled for the pages that follow:

- A row of the centre is `FacedRow` (`parts/faced_row.dart`): face, name, what differs. `usualOf` finds what more than half of the rows say; `UsualLine` says it once.
- `OrderRow`, `RequestRow` and `ScheduleRow` are built on it. In a card that sets no sides of its own they want `RowSides(18, …)` around them; in a `RowPanel` they do not.
- What else can be done with a row stands behind `ActsMark` at its end.
- `hasSides: true` on `WorkforcePage` with `Sides` and `Aside` gives two columns on a tablet. A gripping pair is only for one column.
- A calendar or a sheet is opened with the context of the page, not of the ink tile, or it comes up dark.
- The drawings of the operations are in `ops/ops_drawings.dart`, the beads of the steps in `work/order_way.dart`.

To look: `drawn.sh mw0 OUT.jpg '/workforce/tower,/workforce/tower/work.in_review,/workforce/day,/workforce/my-work,/workforce/work/74' ar-light-390`.
