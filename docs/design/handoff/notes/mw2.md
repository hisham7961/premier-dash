# mw2: costs, quality, memory, projects and schedules in the app

**CostScreen** stands (31 December). Every other page of the piece has its old layout; BudgetsScreen and LoadScreen only took the new parts below.

- `cost/cost_drawings.dart`: `PartsBar` and `PartsKey` (charged full, estimated hatched, held an outline, in coral), `LimitBar` (a bar with today on it, `isOnBlock` on a colour), `NearestLimit` (the block that grips), `monthGone`, `hueOfLimit`. BudgetsScreen: the bar of a budget in force is `LimitLines`; `limitSaid` writes an amount in the digits of its limit.
- `LimitLines(isNamed: true)` leaves out whose limit it is, right under the name of a budget alone. BudgetsScreen uses it so.
- `SpentParts` is the band with its key, also in `CostOf` and in the tower. `WaitingOrder` is an `EntryRow`: in a `RowsCard` it wants `RowSides(18, child: …)` around it.
- The words of the web's costs are taken over anew (`phone_words.mjs cost`): `lines.usual`, `lines.hatched`, `lines.details`, `load.freePlace`, `load.lateBegun`, `budgets.ofOffice` are there for the pages that follow.
- Meant for the comparison, no reason is written yet: "Held 0.0000" (a part of which there is nothing), the rows Calls, Tokens, Runs, Time at work (one line at the foot of the lead), "Take it as a file" (at the foot of Where it went), "No task waits for money" (at the foot of the limits), the field Month (a pick).
- Not seen in a picture: WaitingForMoney, a group that divides (`_Division`), an estimated outlook, an office where nobody is paid, a month before. The tests open the last three.
- One test changed: "Not given to anybody" is found in the line under the name of the task.
- To look: `drawn.sh mw2 OUT.jpg '/workforce/costs?office=1' ar-light-390 HEIGHT=3300`. After `flutter` is not found: `export PATH=$PATH:/opt/flutter/bin` before `loud.sh`.

What the web settled for the next ones: `costs.budgets` opens on the budget that waits for a yes, on lime, then those in force on one black piece; `costs.lines` on the calls of the month with the one without a bill on lime; `costs.load` on the open tasks by stage in discs, late on coral, then what comes next; `projects` on their way as a line of stations each; a project on where it stands, then who does what.
