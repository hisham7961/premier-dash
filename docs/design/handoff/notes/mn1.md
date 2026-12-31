# mn1: what people write about the connected companies, in the app

**Stands (part 1 of 4, begun):** `ImprovementScreen` (what it is worth over every word said of it, the next step gripping in on lime, the road with its days), `LeakScreen` (the difference over what was expected, who follows it), `BeginImprovementScreen` (the record in the making, three parts written each in its own sheet, begun when none is missing).

- **For every page of the centre:** `EnterprisePage(hasSides: true)` with `Sides.led([lead pair, …rest])` gives two columns from 780; the section of the frame says `isFrame: true`.
- `enterprise/stretches.dart` (`Stretches`): lengths on one line, whole, hatched or an outline, with marks across it; `isTime: true` where the line is time (left to right in both languages). Made for the worth, the missing money, and meant for the plans (what a plan promises against what the company can bear) and the price rules.
- Settled, as on the web (`dn3`): said is hatched violet, read by the platform teal, confirmed violet whole, a loss coral across nought; a suspected gap hatched coral, an explained one aqua. The lime only where this reader can take the step; the same words on a plain piece otherwise. Every sheet of an improvement names it under its title.
- In a lead only the last line stands in `AboveGrip`, drawings and pairs over it have the whole width; text with a colour of its own on the lead is built in a `Builder` inside the `Tile`, or it takes the ink of the page.
- The words of the web that the app lacked were brought with `node tools/v6/phone_words.mjs enterprise/assure` (then `dart format -l 100`; `PATH=$PATH:/opt/flutter/bin`). `enterprise/keep` and `enterprise/commerce` need the same before their pages.

**To look at it:** the invented world has no leak, no price rule and no tried plan. `docs/design/handoff/looks/give.sh` writes answers by hand (it wants `looks/rec.mjs` and `kp.mjs` in `tmp/shots/dn3/states/`) and prints what `SHOT_GIVE` takes: `SHOT_GIVE="$(bash …/give.sh | tail -1)" phone.sh mn1 8545`. Then improvements 2 waits for approval, 5 to be verified, 6 verified with a ground that moved, 7 a loss, 8 dropped; leaks 9 open, 8 followed, 7 not late yet, 6 settled; the price rules; plans 4 tried, 5 failed, 2 a draft.

**Stands (part 2 of 5):** `PriceRulesScreen` (the rules in force, a lane for each store; the one that waits on lime; least prices and shares a price may differ by are two pieces, each with the act that says one more) and `HangsOnScreen` (the shortest time without a thing over `keep/hours_without.dart`; what is asked about, or the first thing nothing holds for, on lime; the things by how much they matter, what is known of one under its row).

- What a page of the centre is for goes into `center/purposes.dart` by the id of the page and leaves the page itself.
- `figureText` of a row that holds an Arabic span of `span()` is wrapped by `isolated(...)`, or "90" and its word change places. A `WordLink` or `WordLink.folds` in a stretched column stands in an `Align` at the start.
- The way to the approvals: `approvalsLink` of `builder/builder_parts.dart`, on lime only where it is not null.
- States by hand: `/price-rules` empty is `{"data":[],"meta":{"may_propose":true,…}}`; for `/continuity/things` take the answer of the server and set the `state` of three to `proposed`.

**Stands (part 3 of 6):** `keep/PlansScreen` (how soon work goes on in each plan against what can be borne, `back_in_time.dart`; the plan that wants somebody next on lime, `plans_lead.dart`; what has no plan yet in a piece of its own) and `keep/PlanScreen` (`first_hours.dart` and the first three steps large, what it wants next gripping in, who is called; what a new version changes, trials, the rest: `plan_parts.dart`; the sheets: `plan_acts.dart`).

- `ringsOfTime` and `TimeRings` of `back_in_time.dart` are the scale by hour, day, week and month for whatever else is drawn on a time that is no calendar.
- What `BackInTime` and `FirstHours` draw for one plan is left out of its row only where it stands in the drawing: a plan without an agreed time says so in its row.
- `StepsOf` and `OtherVersions` of `keep_parts.dart` are used by the procedure alone now; whoever takes `ProcedureScreen` may take `VersionsBefore` and `whoAndWhen` of `plan_parts.dart` and drop them.
- States by hand beside `give.sh`: change `k-failed.json` (a version `waiting` or `draft` over the one in force, `is_due`, `may_decide`, `is_over`) and name the file in `SHOT_GIVE`.
- **Expect in a proof:** "Back within … Loses at most …" is the drawing and one line of the row; "Nobody has tried it yet" stands once under the list or as the state; "A draft rules nothing" leads where no version is in force; the acts of a plan that are seldom (new version, hand over, end) stand behind "Actions" of "About the plan"; what a trial says opens under its row.

**Not looked at:** an answer that fails, a reader without acts, English at 360.
**Not proven:** `both.sh mn1 enterprise '^(ImprovementScreen|LeakScreen)$'` walked one page in both releases and compared none ("0 compared"): it says nothing of what is lost. The leaks have no record here, so only an answer by hand shows them.
**Expect in a proof:** "Least price" and "Another price on purpose" as acts are called "Propose a least price" and "Say why a price differs" (the names of their sheets); why, who and the end of a price rule and all that is known of a thing lie under their rows; "Holds" is the usual state and has no word; the eight fields of the one sheet of "Write it down" are in three sheets (what was seen, what is behind it, what it may be worth); the stage of an improvement is the road; "Not said yet" stands once for all words that were not said; "Nothing was written down of it" only as the step that waits.
