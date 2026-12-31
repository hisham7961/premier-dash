# mw2: costs, quality, memory, projects and schedules in the app

**CostScreen** stands (31 December). So do **BudgetsScreen, CostLinesScreen and LoadScreen** (31 December, evening). ProjectsScreen, ProjectScreen and every other page of the piece have their old layout.

- `cost/cost_drawings.dart`: `PartsBar` and `PartsKey` (charged full, estimated hatched, held an outline, in coral), `LimitBar` (a bar with today on it, `isOnBlock` on a colour), `NearestLimit` (the block that grips), `monthGone`, `hueOfLimit`. BudgetsScreen: the bar of a budget in force is `LimitLines`; `limitSaid` writes an amount in the digits of its limit.
- `LimitLines(isNamed: true)` leaves out whose limit it is, right under the name of a budget alone. BudgetsScreen uses it so.
- `SpentParts` is the band with its key, also in `CostOf` and in the tower. `WaitingOrder` is an `EntryRow`: in a `RowsCard` it wants `RowSides(18, child: …)` around it.
- The words of the web's costs are taken over anew (`phone_words.mjs cost`): `lines.usual`, `lines.hatched`, `lines.details`, `load.freePlace`, `load.lateBegun`, `budgets.ofOffice` are there for the pages that follow.
- Meant for the comparison, no reason is written yet: "Held 0.0000" (a part of which there is nothing), the rows Calls, Tokens, Runs, Time at work (one line at the foot of the lead), "Take it as a file" (at the foot of Where it went), "No task waits for money" (at the foot of the limits), the field Month (a pick).
- Not seen in a picture: WaitingForMoney, a group that divides (`_Division`), an estimated outlook, an office where nobody is paid, a month before. The tests open the last three.
- One test changed: "Not given to anybody" is found in the line under the name of the task.
- To look: `drawn.sh mw2 OUT.jpg '/workforce/costs?office=1' ar-light-390 HEIGHT=3300`. After `flutter` is not found: `export PATH=$PATH:/opt/flutter/bin` before `loud.sh`.

What the web settled for the next ones: `costs.budgets` opens on the budget that waits for a yes, on lime, then those in force on one black piece; `costs.lines` on the calls of the month with the one without a bill on lime; `costs.load` on the open tasks by stage in discs, late on coral, then what comes next; `projects` on their way as a line of stations each; a project on where it stands, then who does what.

**The three pages beside the costs** (31 December, evening)
- BudgetsScreen: what waits for a yes on lime (`_Waiting`), its amount hatched on the month of the whole office (`PlannedBar`); those in force on black (`_InForce`), nearest its end first, each opening to its terms and acts. Asking for one stands at the foot of the black piece; the page has no `FootBar` any more. The form folds what may wait (`mayWait`).
- CostLinesScreen: `cost/calls_of_month.dart` draws each call on its day; a press narrows the rows to that day. A row opens to tokens, receipt, expected, the bill and "Open the work" (it led there at once before).
- LoadScreen: stages as discs in the lead; late on coral takes the late tasks out of Next; `_RoomOfEach` are faces by how many tasks more they take, a press tells the rest.
- `EstimatedKey` (cost_drawings) is the one line on hatching.
- Meant for the comparison, no reason is written yet: state "In force" on each budget (said by the heading), "Charged" on each call (the usual one), provider and model on each call (once at the foot), "Wait for a budget 0" and "Overdue 0" (only where there is any), "Active" on each employee, Running and Wait and the skills of an employee (after a press on the face), "Show all calls" stands as before.
- Not seen in a picture: a budget waiting for a reader who may not approve, two that wait, an office with no budget, a month with nothing, several pages of calls, tasks that wait for money on LoadScreen, the window of approval (a tap of `drawn.sh` on Approve opened nothing; the tests open it), the window of the bill.
- The compiler of the app is killed when `flutter analyze` runs beside it: `phone.sh mw2 stop` first. Corners take the size of text: `en-light-360-1.5`.
- To look: `/workforce/costs/budgets?office=1`, `/workforce/costs/lines?office=1`, `/workforce/costs/load?office=1`.
