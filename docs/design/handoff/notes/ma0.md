# ma0: the app, what the owner opens every day (dashboard, finance, treasury on the phone)

Kept by whoever works in `/tmp/premier-v4/wt/ma0`. Newest state first.

## Third round (29 December, late evening)

What holds now:

- A register with a leading piece has nothing before that piece: its pick, the field to find in and the one line of cautions stand in the head of the rows they narrow (`list_screens.dart` `PagedList`, for every register that has a `lead`).
- What waits is answered in the first window at 844: home, findings, decisions, pairs. Whose a finding is stands under its sentence (`Matter.whose`, `Insight.whose`).
- Five lists of one page are wrapped pills on the black piece, never a line that runs out at the edge (`matches_screen.dart`; the rule is in `PHONE.md`).
- A drawing over days whose last day is not the answer waits for the finger (`Columns.atRest`).
- Decisions and subscriptions lead with words where there is nothing, and with one act where there is one to take.
- Two columns on 834 and 1194: home and finance, seen in both.
- Lines are written for the sheets and parts of the kit that these pages use.
- RUN 52625026097, the parts for Dashboard, Reports, Targets, Dashboards, Exports, Subscriptions, Record, Definitions, Findings, Search are read; what was meant is in `known/dashboard.ma0.json`. Its one mark of old clothes was two rules in the sheet that asks about a page (`screens/ask_sheet.dart`); room parts them now.

Left:

- RUN 52625026097: `phone-dashboard-6989f46b` and `phone-finance-b9ece70b` had not come when this was written. The other six parts are read, their reasons are in `known/`.
- RUN 52639520200 (the ten pages of this round: home, findings, decisions, subscriptions; finance, invoices, pairs, account kinds; payments, cash flow) is handed over and not read.
- `prove.mjs --compare` walks through the release before again where its says are missing: on a loaded machine it does not end. Reading `whole.md` against the patterns of `known/` told the same.
- Without a line: `LongSheet`, `ReauthSheet`, `Gauge`, `Dots`, `FlowDown`, `Spark`, `Reach` (not met on a page of these three centres), and the parts of sign-in and accounts, which still stand in their old look and belong to whoever builds those pages.
- Looked at and not touched: Statistics, Explorer (half empty before a question), Definitions, Concentration, Targets, Dashboards (seen only without one of the owner's own), Reports, Exports, Search, CashFlow, AccountKinds, Groups, Group, Entries, GroupReport(s). Not looked at: Panel, FinancePage by itself, RecordDetail, GroupPart, GroupLine, Paper, Versions.
- Weak: every payment says "Received"; a supplier's bill says "customer"; the sheets of a regular sending and of a kind of account hold more than two questions; the report of a group has its line on what is missing before the figure; the sheet that asks about a page is not yet on the kit (it belongs to the assistant).

## How far it is (29 December, afternoon)

- All 32 screens were rebuilt by the builder before (commits `906eff1a` … `41a720b7`). No line in `coverage/done` was written and no proof was run. This round: see each as Flutter draws it, mend, write the lines, prove.
- The phone's proof runs on this machine: `prove.mjs CENTER --phone --only='^(A|B)$' --quick` through `loud.sh`, 2 to 4 minutes for five to ten screens. Names for `--only` are those of `coverage/phone.md` (`DashboardScreen`, `consolidation/PaperScreen`, `screens/DecisionsScreen`); the pictures are called by the address (`owner.finance-consolidation-1…`, `owner.insights…`).
- Locally the release before was taken down over another copy of the world, so `whole.md` here names figures "changed" that are the world's and not the design's (a report worked out anew, `2026-12-28` against `2026-12-29`). The proof of GitHub (`proof.sh`) holds both over one world: trust that one for "changed".
- `GroupPartScreen`, `GroupLineScreen`, `PanelScreen`, `FinancePage`: the tour reaches them by no address and no press ("not reached" in `phone.md`).

## Seen and held (Arabic, light and dark, the phone)

Home, finance, account kinds, invoices, insights, decisions (empty), explorer, statistics, definitions, concentration, subscriptions, targets, the groups, a group, its report, its reports, matches, entries, a paper of each kind, versions.

## Mended in this round

- `kit/draw/bars.dart` `Parts`: on a block of colour the first part is written whole and each after it fainter (they were all the one ink, so nobody saw where one ended).
- `kit/page/against.dart`: the two columns of a walked statement stand at the reader's end, the one that stands still at the edge (in Arabic it stood in the middle of the line).
- Entries of the group lead with how many still want a decision.
- A group: what the three governing papers agree on is said once under them.
- Definitions: the two sentences left the lead and are one line under the search.
- Statistics: a lone "how counted" under the drawing takes a line.

## Left

## Second round (29 December, evening)

Committed in wt/ma0, on top of 14b3f247: 244aca4d (kit: `Parts` on a block, `Against` columns at the end), a6b68b86 (entries lead, record without lines, definitions, statistics), f613498d (kit: `Falls` in large letters, the sentence of `Matters` grows by a quarter), 11f39782 (pairs, entries and groups lead without a sentence; a finding says three figures and no name of the code; coral headline of the cash plan; planned cash), 68808979 (done lines of the three centres, `docs/design/pages/phone-daily.md`, `docs/design/PHONE.md`), fed13053 (86 kit part lines).

Seen besides the tour: `test/live_pages.dart` over `xserve.sh ma0 8508` draws any address, a tab (`tab:0`) or a row of the menu (`menu:nav.invoices`) in any corner (`SHOT_CORNERS=en-light-390,ar-light-360-1.5,ar-dark-1024`). That is how the line and the part of a report (`/finance/consolidation/1/reports/3/lines/31`, `…/parts/97`) and the search were seen, which the tour does not reach.

Handed over: RUN 52525304108 (phone/finance, twelve screens), RUN 52525490027 (phone/dashboard twelve, phone/treasury two).

Tests: `flutter test` over 18 files of the touched screens and `test/left_test.dart`: "+558: All tests passed!". `flutter analyze` over the kit and the touched screens: "No issues found!". `node design/phone/measures.mjs --check`: "0 files would turn." `guards.sh ma0 200`: nothing named.

## Left

- Lines not written in `done/dashboard.ma0.json`: the sheets of the kit (`LongSheet`, `RowsGround`, `RowPanel`, `phonesheet:sheet`, `SheetFoot.Act`), `ReauthSheet` with its form, the parts of sign-in (`access_pieces.dart`), of the accounts (`account_pieces.dart`), of the centres' frame (`CenterFrame`, `KeptViews`, `center_nav._choose`), `WaitingRequest`, and the drawings not met on these screens (`Bodies`, `BrandWater`, `WasNow`, `DaysAround`, `WeekShares`, `FlowDown`, `Gauge`, `Dots`), `Skinned`, `Once`, `MoreAside`, `Moved`, `Basis`, `Unfold`, `Panes`, `SignMark`, `AreaSwitch`.
- `known/` reasons for what `whole.md` of the proof names as gone and was meant.
- Weak: a supplier's bill says "customer" for its counterparty; the registers of invoices and payments put their pick over the black piece; the sheets that ask a regular sending and a kind of account hold more than two questions on one sheet; decisions, subscriptions and the owner's dashboards were seen only empty.

## What the proof brought (29 December, night)

RUN 52525304108 (phone/finance) and RUN 52525490027 (phone/dashboard, phone/treasury): every job green. `faults.md` empty in all five parts. `clothes.md`: no old clothes; "a line between one row and the next" on StatisticsScreen, DashboardScreen, ReportsScreen, mended in 97f50162 (`widgets/metric_hint.dart`, `widgets/report_tables.dart`), not proven again. `whole.md`: finance 9 of 78 windows whole, dashboard 9 of 48, treasury 4 of 11. Reasons written only for my own three changes (81f15503); the rest is not read item by item. Three families seen in it: (1) a screen reached by its name is only "led to" in the large, tablet and English windows after, so `page: /Name` is named gone there and echoed in the other windows; (2) what stood behind a chip in sight and now stands behind a choice in a sheet (cash plan: horizon, basis, scenario; concentration: measure and grouping) is named gone with every figure behind it; (3) what a row now opens under itself (findings, accounts without a kind) is not seen in the windows where nothing is pressed. One I hold to be the page's: on the pairs page two of the five lists (without a pair, contacts to settle) lie beyond the edge of the row at 390 points.

Last commit of wt/ma0: 81f15503, joined.

## Judged (30 December)

Changed while judging: the shape of waiting (`PageShape`), sheets keep the ground and the clock of their page, a search over long choices and over the figures of the explorer, the shelves of the reports, the definitions by matter, the supplier on a bill, the ink of money in and out on the black piece of a payment, the year under a course of months. The words of the judge stand in `done/dashboard.ma0.json`, signed judge-ma0.

Finance, invoices, account kinds, cash plan, payments and all pages of the group (`judge-ma0`, second judge). Changed while judging: a payment that came in has no word (one that went out has); the cash plan draws its course once, and its columns only where assumptions end elsewhere; the cash block of finance reads the first week under nought between today's balance and the lowest; books that agree say it once for all; the list of versions comes with the first one that is neither in force nor being prepared; an entry, a posting with an invoice and a slow payer show that they open; the code of an account stays before its name on the black piece. The parts phone-finance-b9ece70b, phone-finance-eced411d and phone-treasury-aadf09d0 are read, their reasons are in `known/`. Not seen by this judge: the pages of the group without rights, an empty register of invoices, a wrong or offline answer.


## Finished (30 December)

- A panel leads with the whole of its first figure, or with its first row by name where the whole cannot be added up (`AnalysisLead.of`); the pick names the figure of the order (`StatisticsPanelInfo.orderedBy`), a course is "latest first". What the server is asked is what it was.
- Subscriptions were seen filled: `docs/design/handoff/set/subscriptions.sql` invents eighteen of them for a demo database, some due, two late, two lost. The seed of the demo itself has none.
- `SheetFrame` and `pickDay` are the two new pieces of the kit; `LongSheet`, `LongPiece` and the public `FigureColumn` are gone, for nothing used them. `RowPanel` and `RowsGround` are the grounds of rows; their old names ended like those of a sheet that opens, and the walk took the registers that wear them for other pages and compared nothing of them.
- A drawing begins at its last known place; where that is nought it names its highest instead and chooses none.
- A refusal the server gives no words for is said in words of the app, never by its number.
- A day in a row of the invoices and payments leaves out the year that runs (`Formats.dayInList`).

Left: `/dashboard` and `/dashboards/{id}/render` choose the period before by different rules, so the same revenue of 487,329.958 stands at -10.73% on home and at +14.43% on a dashboard of one's own; that is the server's to settle. `LeadWords` and `AmountRow` are parts that the register has no line for.


## Judged again (30 December, `judge-ma0`)

- Mended while judging: a row says the way of counting only where it differs from the line over the rows; a panel counts the rows it shows; what all rows come to stands under "All together"; an entry of the group is called by whom it was with; a finding writes its amounts with currency and separators and prints no code; account pick, account health, keys, codes and passwords stand on the kit; leaving a form in steps asks in the sheet of the kit (`askSure`).
- Two lines went with that, `legal.letter.write.leave@steps` and `AccountChoice.build`: the register counts only the dialogs and tabs of the framework, not `askSure` nor `NamedPick`. Both are drawn and tested all the same (`kit_page_test`, `form_kept_test`).
- Not seen and only read: the foot of a sheet over a real keyboard, the run of a filling drawing, and "Copied" after the press.
- Without a judgement: `Gauge`, `Dots`, `Spark`, `FlowDown`, `Reach`, `MatterRow` (no page uses them) and `MarketRow` (old clothes, on pages of the legal centre).
