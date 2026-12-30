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

**Still as before:** `DecisionContent`, `OptionsJudged` and `moneyOfOptions` belong to DecisionScreen as well: whoever takes that page can lead it with `OptionsOnScale` and `JudgedBy`. The sheet "Make something of it" (`followUpAct`) opens on one choice of two behind a field, which would be two rows.

**To look at it:** `/strategy`, `/strategy?entities=1%2C2`, `/strategy/officer`, `/strategy/workspace`, `/strategy/office`, `/strategy/briefing`, `/strategy/briefing?show=settings`, `/strategy/briefings`, `/strategy/briefings/72?entity=1` (weekly), `/strategy/briefings/79?entity=1` (one event), `/strategy/war-room`, `/strategy/war-room/3?entity=1`.
