# mb0 — the entrance of the app and its frame

## What stands
- `LoginScreen` and `LockScreen` stand on `Door` (`mobile/lib/ui/screens/door.dart`): the letter of the house written by its current (`HouseCurrent`), and a pane that rises from the foot. In a window from 780 on the pane stands at the end, 460 wide.
- `ShellScreen`: the sheet behind the last place of the bar is a map (`openWays`): the places of the bar, the four centers as blocks of their colour with their own light (`CenterPattern`), then every page in two columns. The field at its foot finds pages inside the centers too and carries the words on to `SearchScreen(term:)`.
- The switch of companies: the one shown now leads on black, and each has its mark in its own colour (`WhoseMark`), in the head and in the rail as well.

- The other pages of the way in: `TwoFactorScreen`, `ForcePasswordScreen`, `SetupScreen`, `UnreachedScreen`, `UpdateScreen`, `WayBackScreen`, `StopRecoveryScreen` stand on `Door`, and the letter tells the state: `Door(reach:)` is how far its current has come (0.33 where the letter begins, 0.83 where it ends, in either language), `isCut` that two sides do not fit.
- `SecondFactorScreen` is a page of somebody who is in: `TwoGates` (`access_gates.dart`) leads, what is still in hand grips into it, the devices follow.

## What whoever takes the other pages has to follow
- Every page before one is in (second factor, way back, setup, password that must be changed, not reached, update) stands on `Door(asks:, says:, foot:)`. Nothing in it may contain a `LayoutBuilder` (`Segments` has one): it measures its own height.
- A page that was gone into has `DoorBack` as its `head`; one of several steps says `steps: (at, of)` and begins at its top.
- `CodeField` is six cells over one field: digits in Arabic letters and spaces are taken, `onFull` tells of the sixth. The number that is told by voice stays a plain field, since it is sent as it was typed.
- What is wrong is said at its field. What concerns all of it is said by `DoorSays`; an ended session or no connection is not coloured as wrong.
- `openSheet(below:)` holds a field at the foot of a sheet, over the keys.
- All rows of the map stay `ListTile` and stay built: the tour and `menu:KEY` read them.

## How to look at it
`drawn.sh KEY OUT 'start:signedOut,start:locked,start:starting,tab:4'`; `tab:4` opens the map, `TYPE=tax` types into it, `tab:1` with `TAP=` the name of the company opens the switch.

Every step of the way back, of stopping it and of the second factor with invented answers: `/tmp/premier-v4/tmp/shots/mb0/zz_shots.dart` copied to `mobile/test/`, then `phone.sh KEY tests test/zz_shots.dart` (not to be committed).

## Trade: what stands, and how the next three were thought
- `OrdersScreen` stands (`list_screens.dart`): the days on black, what waits to be invoiced on lime (`_OrdersAndWaiting`), the rows. `OrdersScreen(lens: OrderLens.…)` opens it on a part of itself; `toInvoice` is of any day, sends no `range` and offers no days in the head.
- A lead of a `PagedList` may be a pair: the lower piece takes `Cuts(topStart: grip.topStart, bottomEnd: outer)` and so holds the rows as well.
- The release before is `954a9be3a` (`wt/before`). There the web read `/orders` (also narrowed by `invoice_status` and `state`) and `/customers` with `sort` (`revenue`, `balance`, `last_order`, `name`, `orders`) and `view`; `/sales` read its own answer alone, so the sales page of the app may not ask for what waits to be invoiced.

`SalesScreen`, `CustomersScreen` and `CustomerDetailScreen` stand.
- Sales: `_Quotations` (lime) grips into the days, `_Orders` (violet) is the count with its dots and the average, the tax and the units are `FoldRow`. `RankingPanel` has two picks in sight and the order with the length of the list in one sheet behind the pick in its head. `TradingCalendar` is a month under its weekdays up to seven weeks and lies along its weeks above that.
- Customers: `_byBalance` changes the bodies, the `sort` and the figure of the rows at once. The segments are the other side of the page, reached at the foot of the black piece, and the way back of the phone returns to the list first. `SegmentBars.hueOf` is the one table of hues for a segment, `mayBeLost` those that open first.
- A customer: `_Overdue` copies the number (nothing calls or writes, by the word of the lead), `_Ordered` is the `LifeLine`, `_Papers` holds the four kinds of papers and asks for the products only when they are first looked at.
- `tokens-first.json` does not lie on this machine, so the first day of a house was not looked at for these three; a period without trade was (`RANGE=yesterday`).

## Stock and supply: what stands, and the plan for the two that do not
`InventoryScreen` stands: past its day on lime (`expired`), with days left below (`expiring`), the figures that only explain folded with their meaning. `StockScreen.expired(…)` opens the stock on its batches, narrowed to those that are over. Not looked at: the page with no stock at all, and refused. In `EntryRow`, at large letters, `under` stands at the end while the figure above it stands at the start (seen here at 360 with 1.5).

`StockScreen` and `ProductsScreen` stand.
- Stock: the three views are `Segments` on the black piece (`_head`), over `_Shelves` (items or balances in each warehouse, one answer of one row each, only up to eight warehouses; above that the pick `stock.allWarehouses` stands in the line) or over `DueDays` of the batches read so far (`_whenItEnds`). A shelf pressed narrows the rows. `_pastDay` is the lime: one answer of `/inventory/lots?expired_only=1&per_page=1`. `hueOfPlace(id, order)` is the one table of hues for a warehouse, on its shelf and in the bar of a row.
- `PagedList(leadWaits: true)`: the lead stands while the rows come, where there are none and where they failed; it is taken away only where the reader is refused.
- A quantity has places after the point only where it has a fraction (`ItemPlaces.quantity`), so `4,427.00` of before is `4,427` now. No double may be read in `ui/widgets/inventory` but in `places.dart` (`stock_by_item_test.dart` holds that): lengths come from `shareOf`.
- Moved on purpose: worth, reserved, on hand and free by name are under the row; the view is no sheet any more; what is counted is behind its name at the foot of the shelves; "value not shown" is said once over the balances; the company of an item is a word on its quiet line and no chip.
- Products: `_PriceAndCost` draws the first 25 rows, only those in the currency of the first; the order is asked with `sort` (`price`, `cost`, `name`). Without `meta.cost_visible` the columns are plain and cost is neither named nor offered as an order.
- Looked at with answers by hand (`SHOT_GIVE`): no stock, no batches, products without the cost. Not looked at in pictures: both waiting, refused and without a connection; more than eight warehouses; prices in two currencies.

`PurchaseOrdersScreen`, `PurchaseOrderDetailScreen`, `SuppliersScreen`, `SupplierDetailScreen` and `DeliveriesScreen` stand.
- `PagedList(leadStands: true)` keeps the lead over a register that holds nothing: what has not come is of any day, the rows are of the period.
- Purchases: `PurchaseLens` is the period or what has not (or only partly) arrived, of any day and with no `range`. `_StillToCome` reads two lists of up to 120 beside the register; `daysPast(iso)` counts the days since a day. The beads are `DueDays`.
- An order: `_Tanks`, one for each line. `/orders/N` is its neighbour and was not changed.
- Suppliers: `_BothSides` from one middle, only with `finance.view_payables`; one supplier: `_TwoPillars` (coral is owed, amber is still to come).
- Deliveries: `_KindBands`; seven answers of one row each are asked beside the register, fewer where a reader may open fewer kinds.
- Not looked at in pictures: these five refused, waiting and without a connection; a supplier for a reader who may not see what is owed; an order without its prices.

The web beside it: `dev.sh` before `xserve.sh`, or its pages have no manifest.

## Forecasts: what stands
`BudgetsScreen`, `OutlookScreen` and `ReorderScreen` stand.
- Budgets: the plan that is over, or close to it, leads by its period (not by its year as on the web: a year with one month planned is held against that month alone); the year grips into it, coral or teal by `forecast_favourable`. Rows are `_PlanRow`, a bar with a mark where the plan ends. "Monthly" is said by the name of the month, "Actual, year to date" is left out where it is the figure of the end of the year.
- Outlook: four picks in `ScopeLine`, each `showChoiceSheet`. `ForecastChart(waitsForFinger: true)` under a figure that is already the first to come. What holds of the line is one `Caution` with all its sentences.
- Reorder: bands are `Choice` on the black piece, `_First` is lime only where this reader has a step. The invented world has no suggestions: `SHOT_GIVE=/analytics/reorder=/tmp/premier-v4/tmp/shots/mb0/reorder.json` where `phone.sh KEY PORT` starts it.
- Not looked at in pictures: these three empty, refused, waiting and offline; the reorder list for one product alone or for a reader who decides nothing; a budget still under way.

## What if and the notices: what stands
- `WhatIfScreen` (`what_if_levers.dart`): moving a lever asks nothing; "Run the scenario" under the thumb does (`PageBody(doings:)`), as often as it is pressed, and brings the answer into sight. The name of a lever takes it in or out, for the server works out the range of one that is held at nought. An answer goes as soon as a lever, the days or the company change. The pictures' client answers no `POST`: to see an answer let `/what-if` through in `isQuestion` of `mobile/test/live_app.dart` for as long as you look, never committed.
- `BusinessQuestions` stands after the levers; what each question works with is read on its own page.
- `NotificationsScreen`: the rows of a page are sorted by when they came and stand under their day (`NoticeWords(isUnderDay: true)`); the points over the days are of the rows read so far. `WaitingAlerts` was not drawn anew nor seen: the invented world has none.
- Not looked at in pictures: both waiting, refused and offline; a reader who may not see the profit; notices all read; one that waits for an answer.

## The assistant: what stands
- `AssistantScreen`: four questions (`examplesOf`, words of the web) run by `StreamedQuestions` into the one lime act; the conversation of last grips in (aqua), or why nothing can be asked (amber). A question opens `ConversationScreen(draft:)`: it stands in the box and is not sent.
- `AnswerTurn` (also in `ask_sheet.dart` and the workspace of the law): question as heading, first figure of the first `figures` block on the colour of `matterOf(sources)`, second one beside the grip, whole reports last, sources in one `FoldRow`. `models/answer_figure.dart` reads figures as `lib/answerFigure.js` does.
- The box is one line while nobody writes; the caution under it stays, a test holds it.
- An answer in pictures: `SHOT_GIVE="/ai/status=D/status.json,/ai/conversations=D/list.json,/ai/conversations/5=D/c5.json,/ai/conversations/6=D/c6.json,/ai/capabilities=D/caps.json"` with D `/tmp/premier-v4/tmp/shots/mb0/assist` (made from `tools/screens/fixtures`). The voice, the sheet of files: `flutter test --update-goldens --name 'assistant' test/screen_shots.dart`, pictures in `mobile/test/shots`.
- Not looked at in pictures: under way ("Reading the figures…"), refused, failed and offline; the workspace of the law with the new turn.
- To expect as gone in a proof: the marks of the rows, the chips of the sources (now rows in the fold "Read from"), the full placeholder while a conversation is read ("Ask on…").

## Judged (31 December, late): the frame, the way in, the assistant and the notices
- Mended then: the seam in the stem of the letter (`kit/draw/current.dart`), both sides of `UpdateScreen` on one height, the devices of `SecondFactorScreen` (act at the end, `formats.momentInList`), the files of a conversation (`openSheet`, acts on the row), unread as a point before the hour, `ProseText` keeps the full stop of a Latin sentence in an Arabic page.
- Left without a judge: the general parts of `widgets/`.
- What the walk of the release before counted as asked by the assistant and the notices was asked by the places of the bar behind them (`known/assistant.mb0.json`).

## Judged (31 December, night): the sheet over a page, and what stands in an answer
- `AnswerOffer`, `LegalBasis`, `InRecovery` and the sign of the headquarters have their judge. `_AskSheet` was laid anew by the judge and **wants another judge**: as high as its questions until one is asked, then four fifths; `_toAnswer` goes to the head of the question, or to the answer where the question fills the sheet; a refusal stands over the box.
- To look at it: `phone.sh mb0 draw tab:0 … TAP='tip:ask.open|What should worry me?|wait:10'` (`TAP='ask.open|…'` with large letters and on a tablet), with `/ai/capabilities` and `/ai/conversations/ask` (from `tools/screens/fixtures/ai-ask-ar.json`) in `SHOT_GIVE`, and `/ask` let through in `isQuestion` of `live_app.dart` for as long as you look. `InRecovery`: `start:signedOut` with `auth.lastError = 'inRecovery'` set in `live_pages.dart`, never committed.
- Not looked at: an offer while it is being made or refused, the sheet over a customer or an order, `InRecovery` at the second step.

## Judged (31 December, evening): sales, customers, stock, supply, forecasts
- Brought back: the button of a scenario and a lever at nought; "Ordered, not yet received" within the period of the purchases (`_awaitsReceipt`). The stock says what over its rows did not come and asks again (`_readHeadAgain`), keeps the place of the batch past its day, and waits for no warehouse where there is none. The sources of an answer stand open, of more than four the first three.
- Goes back: `ReorderScreen`, whose bands stand in three rows of choices before the first product.
- Without a judge: `customers.title`, `stock.allWarehouses` (more than eight warehouses), `stock.sortBy@logistics_screens`, `TradingCalendar`, `CustomerProductsPanel`, `ItemPlaces`, `StockItemRow` (open), and what is `shared`.
- The proofs of these pages have no reasons yet but for what the bar asked behind them. They are to be read again after the run of this evening: the button, the chip and the shelves have changed since.

## Judged (31 December, last): the orders, the sheets of the lists, the parts of stock, customers and forecasts
- Passed: `OrdersScreen`, `customers.title`, `stock.allWarehouses`, `stock.sortBy`, `list.view`, `TradingCalendar`, `CustomerProductsPanel`, `ItemPlaces`, `StockItemRow`, `ForecastChart`.
- Settled for every `PagedList`: an empty register gives no count beside its sentence. The orders of an empty period keep what waits to be invoiced (`leadStands`).
- Stock above eight warehouses leads with the items of all or of the one picked, and keeps the batch past its day. Where the rows failed the head says nothing of its own; asking again reads the warehouses too. `hueOfPlace` is grey where the order of the warehouses is not known.
- `StockScreen` asks `/inventory/by-item` once per shelf (up to eight, one row each) and `/inventory/lots` once: the web's stock page read both in the release before by the same rights, the rows stand without them. The three changed tests count each of these questions and let none more through.
- `WhatIfScreen`: button, nine places, lever at nought, asking again and nothing asked by moving are held by `what_if_test.dart` and were seen with an answer (390, 360 with 1.5, tablet).
- An answer with one source and with five were seen: one stands open, of five the first three and "2 more".
- To see a state: in `live_app.dart` answer a path with `_instead[...]` before anything else, for as long as you look, never committed. `hold` holds everything back and is too much for one list.
- The words of the release before that nothing names now: the eight of a supplier are "Ordered", "Billed", "Paid" under "In the period", "Ordered to date" with its number of orders, "Ordered, still to come", "Bills", and "What was ordered is a commitment, not money spent." (seen). `whatIf.changePercent` is the per cent at each lever, `whatIf.breakEvenTitle` the head "cash and break-even", `purchases.receiptStatus` the word of the receipt on the order and in its row. Not looked for: `products.trend`, `segments.selectHint`, `explorer.nothingYet(Body)`, `exports.starting`, `auth.lead`.
- Not looked at with states in pictures: customers, purchases, suppliers, deliveries, forecasts, assistant. At 360 with 1.5 and on a tablet: not products, purchases, suppliers, deliveries, budgets, reorder.
- `ReorderScreen` still goes back: the six bands stand in two rows in Arabic and three in English.

## Judged (31 December, closing): the notices, budgets, stock value, products, one order
- Passed, with every state seen (failed, refused, waiting, offline, empty), 360 with 1.5 and a tablet. Mended: alerts that wait grip into the count (`WaitingAlerts(grip:)`), a notice that needs an answer has its own ground, a plus over a day of the drawing that had more; what is missing of an order is coral, since the page has no act for it; the fold of the stock's figures.
- For every page: `MoreAside` cuts what scrolls sideways at its edge (chips stood whole again outside their piece); a step of a `TimeLine` that opens has its mark.
- `filters_reload_test`: the orders of the days are told apart from what waits to be invoiced; both are held, neither lets more through.
- Reasons are written for these five; what is left of the proofs is `gone page` in single windows, for the walk to open again.
- To see a state of one address: answer it in `live_app.dart` before `hold`, by a pattern of its path, never committed. An order opens with `menu:nav.purchases TAP=P0100144`.

## What is left
- The lines of the parts of the kit that are counted under `shared` (`CompanyChip` and others) are not written here.
- The lock is drawn only as refused: the pictures have no reader of fingers that waits.

Proofs. RUN 52972171945 (`OrdersScreen`) has 14 lines left without a reason, all of what stands round the page (`still.mjs sales '^OrdersScreen$' --phone`): the button of the companies shown on a tablet, which is at the foot of the bar there now, the sheet of company and period behind it, and what is asked after a press in it. They are not settled: look whether each of those presses still does what it did. RUN 52967061111 (`LockScreen`, `LoginScreen`) is worked through; `ShellScreen` came back with no words, for the walk does not take the frame down under its name. RUN 52970117544 (the pages before the app is open) was still under way, but its words will say "gone" for every one of them: `prove.mjs` walks for `guest` only where no page is named. They were taken down here instead, all nine in twenty seconds, and are whole:

    DB_DATABASE=pd_mb0 SHOT_TOKENS=…/tokens.json SHOT_DIR=OUT node tools/screens/tour-phone.mjs --serve=8531 --says --pictures --go-on --workers=1 --as=guest --corners=ar-light-phone,ar-dark-phone

(then `OUT/says` into `tmp/design/away/after-design-phone/entrance/says`, and `still.mjs entrance … --phone`). `WayBackScreen` and `StopRecoveryScreen` were not in the walk of the release before, so nothing is held against them.

RUN 52976881062: `SalesScreen`, `CustomersScreen`, `CustomerDetailScreen`, not read yet. What was moved on them on purpose: the views of the customers behind a press at the foot of the black piece; the length of a ranking inside the sheet of its order; the tax behind one row; the four kinds of papers of a customer behind their names; the initials of the rows; the basis of the products of a customer, which is heard only.

The map of the app offers somebody from outside their notices and their settings and nothing else (`legal_outsider_test.dart` reads everything that can be pressed in it); a bar with one place is not repeated in it.

## Mended (31 December, after the judges)
- `ReorderScreen`: the dots stand beside the figure, the six bands are one line (`ScopeLine` of `Choice(hue:)`, the key of the dots; the one that is on stands first), and the first product with its decision is whole in the first window at 390. From 780 on the bands wrap. Wants its judge.
- The letter of `Door` stands down to 118 points of room in both languages; `HouseCurrent(words:)` is where the words over it end, and in English its way out goes out before them. Every step of the way back was drawn with answers by hand: early, a new password, the known one, the key, the codes, not copied. `InRecovery` was seen at both steps of signing in. Not drawn: the page after a recovery was stopped.
- States: a page that asks by itself and fails takes `StateBlock.ofFailure(thrown, onRetry:)`; `WhatIfScreen` and `ConcentrationScreen` printed the name of the exception. Waiting, failed and offline were seen for customers, purchases, suppliers, deliveries, budgets, outlook, reorder, what if and the assistant; refused for customers, outlook, reorder, what if and the assistant.
- The line over the suppliers says what it holds ("Only those ordered from") and not the name of the page again.
- To see states, answers to `POST` of the way back and typing in between: `git apply /tmp/premier-v4/tmp/shots/mb0/states.patch`, then `phone.sh mb0 draw … STATE=/customers=loading,/suppliers=error GIVEN=/end=FILE ERROR=inRecovery TAP='…|type:1:words'`; taken back with `git checkout mobile/test/live_app.dart mobile/test/live_pages.dart` before a commit. A name that can be selected counts as a field in `type:N`.

## Mended (31 December, last of the day): the conversation, the sheet over a record, rows at large letters
- `_AskSheet` seen over a customer and the home page: empty, asked, waiting, failed, 360 with 1.5, tablet. A question of more than 90 letters (the server writes it out for one press) is text and no heading, so the answer stands in the first window. The full conversation stays a sign: the word takes the room of the name at 390. Keys: `ask.open`, `ask.full`, `assistant.files`, `assistant.delete`, `assistant.attach`, `assistant.speak`.
- `AnswerOffer` seen being made, failed, refused, given to an AI employee; one the reader may not make is no longer called "Can be made for you". `LegalBasis` seen open in a conversation (tablet, and at 390 folded).
- `ConversationScreen(about:)` begins with `StreamedQuestions` of what the server offers about it, and these are sent at once; waits as `_ConversationComing`; what was refused or closed stands in a `NoteBox`.
- Kit: `_FigureLines` of `EntryRow` begins under the name where the figure stands under it; `RegisterLine` puts what is to be known at the beginning where no count stands in its line; `Basis` folded reads "Estimate: Actual".
- Of the words said before and nowhere now none is missing: `products.trend` (`performance.dart`), `segments.selectHint` (customers), `explorer.nothingYet` and its body, `exports.starting` (exports, reports) and `auth.lead` (login) are all called by the pages again.
- To see a conversation: `GIVEN=/conversations/6=…/assist/c7.json` with an offer of each kind and a basis; `capsX-ar.json`, `capsX-en.json` add offered questions for a company, an employee and a legal entity. `/tmp/premier-v4/tmp/shots/mb0/d.sh NAME PAGES CORNERS …` draws, `s.sh OUT NAME…` lays on one sheet, both after `states.patch`.
- Left: at 1.5 a name of about 1.6 times its room goes to three lines beside its figure (`_beside` in `rows.dart` counts `room * 2` and not the lines); the moments of the workforce (`momentOf`) carry the year in lists; notices, orders, stock and the pages of one supplier and one order were not opened this time.

## Mended (31 December, after that): what did not come beside a lead
- `Later(failed: (context, missed) => …)`: where a further answer of a piece failed or has no connection, the piece keeps its place and holds `Missed`, one line with "Try again"; who may not have it gets `refused` and is told nothing. Used by the orders (days, what waits to be invoiced), deliveries, purchases, money received, what is overdue, the worth of the stock by category and the course of the profit (`later_test.dart`). `Later` without `failed` still says nothing: the home page (three), the groups of the consolidation, the officer of the strategy, the decision of the board, the plan.
- `PagedList` lays its lead and its sheet as two whole pieces where no row stands (failed, empty): the cut corner had nothing in it.
- A ranking is taken out in `openSheet`; `openBareSheet` is left where a sheet has a head of its own or changes its height (`filter_sheet`, `reauth_sheet`, `ask_sheet`) and in pages of other pieces (users, brands, quality of the data, the law).
- `AnswerOffer` says "Under way…" while it is being made, and not the act once more (`strategy_officer_test`).
- Every `Rank.signal` of the pages of this piece has its act or its way on (read in the code). `LedPair` is not taken by any page outside the workforce any more.
- Seen: failed, refused, waiting, offline of `InventoryScreen`, one supplier and one order (waiting, failed, refused), the orders with each of their two further answers gone, the stock without its warehouses and without its rows, the notices waiting and failed, at 360 with 1.5 and on a tablet; the sales on a tablet. Beside the release before: orders, deliveries, products, suppliers, stock value, notices. Not beside it: sales, budgets, reorder.
- `states.patch` can match the question too: `STATE='~invoice_status:to=offline'` (a `=` of the address is written `:`), `~late:1=error`.
- `ScopePick` and its way back are 48 high (`enterprise_blocks_test` measures it since two picks stand whole). `Choice` beside it is still a chip of the system, seen about 8 lower.

## Closing (31 December, 19:00 to 20:00): the lines against the release before, one page after another
- The lead's word of 19:06 came while this was under way: no reasons over proofs that began before 19:12. What had been written then for the pages of sales, customers, supply and stock was gone through once more: every reason that spoke of what the walk had done was taken back (28), and those stay that say what was moved on the page and were held against the page, its picture or its code. **None of these pages is whole by that**: `both.sh`, or a proof begun since, says what is lost, and those reasons are held against it as well.
- Brought back: a movement that is not done says whether it is ready or only confirmed (`DeliveriesScreen`; a late one says its days beside the name and no date in the line); a balance without a worth says so where this reader may see worths (`StockScreen`, by location).
- **A drawing that is heard as a button has to be pressed as one**: `Semantics(button: true, excludeSemantics: true)` swallows the press of what lies in it, so it wants its own `onTap`. The shelves of the stock, the kinds of the deliveries and both sides of a supplier had none: whoever has the screen read out could not press them, and no walk ever did. Mended, held by `logistics_test`. Twenty places of other pieces have the same: `legal/` risk_grid, expansion_board, border_gate, onboarding_steps_screen, expansion_places; `workforce/` governance_parts, org_tree (four); `strategy/` war_room_screens, site_drawn, briefings_lead (two), tower_standing, telling_part, brief_head, charts, assets_drawn.
- `ScopeLine` makes a `Choice` as high as the pick beside it (48).
- `both.sh mb0 supply '^(…)$'` was asked for and waited behind another walk of the machine; whoever goes on asks it for supply, stock and sales first.
- Not begun: `OutlookScreen`, `ReorderScreen`, `WhatIfScreen`, `SecondFactorScreen`. How a page goes quickly: lay the things of both walks beside each other (`away/before-phone/says`, `away/after-design-phone/CENTER/says`, file `owner.PAGE.ar.phone.json`: `things`, and `presses` with their `path`), then the lines of `still.mjs`.

## Closing (31 December, 19:25 on): held against the release before with `both.sh`
- Whole by the walk of here (Arabic, owner, phone; every open line gone or with an exact reason): `ReorderScreen`, `WhatIfScreen`, `DeliveriesScreen`, `PurchaseOrdersScreen`, `PurchaseOrderDetailScreen`, `SuppliersScreen`, `SupplierDetailScreen`, `StockScreen`, `InventoryScreen`, `ProductsScreen`. `BudgetsScreen` was asked for by a name the walk does not know (`screens/BudgetsScreen`).
- `OutlookScreen` had 100 open lines, all behind the choice of the way: it stood fourth in the line of picks, out of the window at 390. It stands on the sky piece beside how far it missed now, and in the line only where nothing could be carried forward. `SecondFactorScreen` showed all 132 devices; six and "Show all" now (`ShortList`). Both were walked before the change: walk them again.
- `ConcentrationScreen` (centre of `ma0`) has one line left: 18 "above the rank of", behind the choice of the balance owed.
- `quantityOf` (`planning_decisions.dart`) is the one way a quantity of the reorder list is written, on the page, in a decision, a request and its sheet.
- Seen: reorder with a request that waits, for a reader who decides nothing, for one product, with "Decide not to"; what if without its levers. `tmp/shots/mb0/reorder-{waits,reads,one,can}.json` with `GIVEN=/analytics/reorder=FILE`; the second factor by `menu:app.settings TAP='secondFactor.settingsTitle'`, what if by `menu:nav.whatIf`.
- `FigureFade` and `PanelReveal` were used by no page and no test, and are gone. `MetricTile` and `MetricGrid` stand on no page either, but tests hold them.
- `tmp/shots/mb0/chain.sh` walks what is left one centre after another (sales, customers, assistant); `st.sh CENTER PAGES` prints every open line. Stop the app (`phone.sh mb0 stop`) while a walk runs: the compiler is killed for lack of memory.

## Closing (31 December, 19:50 to 20:40): what was left
- Held against the release before by the walk of here (Arabic, owner, phone) and with an exact reason for each line: `SalesScreen`, `OrdersScreen`, `CustomersScreen`, `CustomerDetailScreen`, `AssistantScreen`, `ConversationScreen`, `NotificationsScreen`, `OutlookScreen`, `screens/BudgetsScreen`, `SecondFactorScreen`. The pages before one is in are not in that walk (`guest`). The walk was the one of before 20:02: the proof of all pages says it again.
- Given back: why a reached figure of a budget is not known (`_whyUnknown`, in the lead and in each row); the press that closes a long list again (`ShortList`).
- Mended: a register closed to its reader from the first shows no field and no pick (one closed by what was picked keeps them); the sheet of files says itself that a question carries as many as it may, and leaves before a file is shared, so that nothing is said behind it; a scenario that could not be run says why in text beside "Try again" (its button was called by the error); `Later(missedSays:)` where all of a piece is missing and not a rest (payments, invoices).
- Kit: `NameAndFigure` counts the lines of the name; one that would take three beside its figure has the figure under it.
- Seen: every step of the way back at 360 with 1.5 and on a tablet, the page after a recovery was stopped, the sheet over an invoice and a supplier and refused, a conversation without a connection, an answer with offers in the workspace of the law, its basis open on a phone, the course of the profit and the leads of payments and invoices without their answer, concentration refused and failed, a scenario failed and offline.
- To draw: the way back takes `type:1` for the password and the code (the name one signs in with is field 0); a press by its tip is `tip:`; pages of the menu are `menu:nav.x`, not `/x`; `assist/caps1.json` lets a question carry one file.

## Closing (31 December, 20:25 on): the pages before one is in
- Held against the release before with the walk of 20:02, as a guest, in Arabic on a phone: all nine are whole (`LoginScreen`, `TwoFactorScreen`, `ForcePasswordScreen`, `LockScreen`, `SetupScreen`, `UnreachedScreen`, `UpdateScreen`, `WayBackScreen`, `StopRecoveryScreen`), and each save is still sent. `both.sh` walks as the owner alone; `bash /tmp/premier-v4/tmp/shots/mb0/guest.sh '^(PAGES)$'` does the same for the guest, one minute for both releases.
- `CodeField` is heard by its own name, as one line of digits; before, the name was a group beside a nameless field of several lines. `NamedField(saysItsName: true)` is for a child that is heard by that name itself.
- Six digits pasted at once are sent at once: what stood in the field was read at the first change and not when it opened, so a whole code was taken for one that was there already. A whole code pasted over one that was refused is sent as well. Held by `code_field_test.dart`.
- Seen: signing in, the second step and the password that must be changed, filled, refused and being sent, a refusal about the account over the recovery code, at 360 with 1.5 and on a tablet.

## Judged (31 December, 20:38 to the end): the whole piece once more
- Every page that had gone back once passed, among them `ReorderScreen` and `_AskSheet` by a judge who did not build them; `PaymentCard`, `SegmentCard`, `InRecovery`, `AnswerOffer`, `LegalBasis`, `StreamedQuestions`, `Streams` and `ConcentrationScreen` as well. Seen at 390 in both languages and grounds; the assistant, the notices, reorder, the way in, stock and outlook also at 360 with 1.5 or on a tablet.
- Mended: reorder in large letters puts its caution after what is decided (`lead` and `next` are one piece where they cannot grip); a question of the assistant stands on the edge of its answer; the notices are counted as alerts (`notifications.counted`).
- For whoever has the kit (`rp0`): `Basis` folded reads "Estimate: Actual", which contradicts itself; the days of `OutlookScreen`'s unusual periods carry the year in every row.
- Without a judge, left to `rp0`: the general parts of `widgets/` and the kit, `TitleOfWhom`, `InSight`, `PaperSlip`, `PaperMarks`, `Missed`, `SecretField`.
- The reasons in `known/` were read against the pages; no proof begun since 20:02 had come back. RUN 53033008004 and RUN 53034729420 say whether they still hold: `told.sh`, then `still.mjs … --phone --words` and `writes.mjs`.
- To see: `tmp/shots/mb0/mini.sh OUT WIDTH NAME…` lays small pictures in one row; the second factor opens with `HEIGHT=2400 menu:app.settings TAP=secondFactor.settingsTitle`, segments with `menu:nav.customers TAP=Segments`, concentration is `menu:nav.abc`.
- RUN 53033008004 came for sales, customers, stock, supply and the settings (forecasts and assistant still out). Open there: `CustomerDetailScreen` 122 (the walk opened another customer: look whether the rest is only that), `StockScreen` 52, `SalesScreen` 17 (behind the gross profit as the ranking, and "All rows" when it is taken out), one each on `CustomersScreen`, `SupplierDetailScreen`. Those three pages look right and were taken out of the judged ones until their lines are gone.
- The search of a list opened in a sheet with no press to send it; it has one now (`_FindSheet` in `kit/page/register.dart`), so the questions of `screens/ProductsScreen`, `PurchaseOrdersScreen` and `SuppliersScreen` with `search=` are to be walked again.

## Judged (31 December, 21:10 to 22:00): what was left open of RUN 53033008004
- Every line of `SalesScreen`, `CustomersScreen`, `CustomerDetailScreen`, `StockScreen`, `SupplierDetailScreen`, `OutlookScreen`, `WhatIfScreen` was held against the page and its picture; each has an exact reason now, and the three pages that were taken out of the judged ones stand there again. `CustomerDetailScreen` was walked over two customers: Pearl Bay Hospital, the one of before, was opened by hand and has everything.
- Open until they are walked again: the search sent by a press of `StockScreen`, `PurchaseOrdersScreen`, `SuppliersScreen`, `screens/ProductsScreen` (the sheet has its button since f6b054259).
- Mended: a quantity whose unit nobody knows says "Quantity" before its number; where the chosen way needs a longer history the choice of another stands under the sentence, it was out of the window at 390.
- For the whole app: `Formats.goesWithoutYear`. On 1 January every row of December had its year again and broke in two; within sixty days of today no day in a row says it, and a day of this year more than 300 days away does (`day_in_list_test`).
- The part phone-entrance-d291ca8f of that run compared 0 pages: the pages before one is in were not walked at GitHub, only here with `guest.sh`.
- `AttachmentSheet` was not opened this time (`caps1.json` did not reach the page with `GIVEN=/ai/capabilities=`); its earlier judgement stands. `states.patch` knows `send:` now, which sends what was typed.

## Judged (31 December, 21:30 to the end): the sheet of files, and the reasons
- `AttachmentSheet` was opened (start the app with `SHOT_GIVE=…/ai/capabilities=…/assist/caps1.json,/ai/conversations/6=…/assist/c6.json`, then `menu:nav.assistant TAP='What does the supplier list|wait:3|key:assistant.files'`; a key wants `key:` before it). One question takes one file: the words are those of one now, and say how to take another.
- `TitleOfWhom`: the line of the company was 22 points high to the finger; a press on the name of the page over it opens the same choice. It, `Missed`, `InSight` and `PaperSlip` have their judge. Left to `rp0`: the general parts of `widgets/`, `PaperMarks` (the invented world has no copy with something hidden), `SecretField` (a step behind Begin in connecting a system, which writes), `TimeLine` (no words either).
- RUN 53033008004 was read to its end: nothing is open but the search sent by a press of `StockScreen`, `screens/ProductsScreen`, `PurchaseOrdersScreen` and `SuppliersScreen`, which was tried by hand (Stock: ten items for "Vitalis"). The pages before one is in were walked here with `guest.sh`: nine pages, all whole. The reasons in `known/*.mb0.json` were read through (those of stock, supply, forecasts and the way in without the ends of their long patterns) and none is taken back; held against a picture this time were those of the stock, its search and its shelves, the second factor and what stands in the first window of the lists. A customer, a supplier and a purchase order were not opened again.
- RUN 53043632553 is the proof of the whole piece at its end, all thirty pages in every window; RUN 53041653220 (`StockScreen`, `CustomerDetailScreen`, `OutlookScreen`) was still under way.
- Seen on the way, of another piece: `ProviderScreen` of the connected systems says "W.L.L.." where the name of a company ends its sentence, and its rights stand at the far edge.

## Judged (31 December, 22:00 UTC): the general parts of `widgets/` and the kit, forty-nine lines
- All have a judge. Each judgement says what was drawn, what a test holds and what was only read in the code; the words of `OwnPage` no longer promise that what was typed survives a page that closed (it does not).
- Mended for every page: the sheet that explains a figure is called by it and can be closed; `StateLine(act:)` puts its act under the words at large letters (1.2 and up), and `StaleNotice` and `OldNote` ask again with `Again`; a long account of `StatementView` stands over its figure where a word would break; `ChoiceMenu` and `ExplainNotes` have the arrow of the kit; a step of a `TimeLine` without a day has no empty line; the ranking says that a row can be tapped only where one opens.
- A small mark that explains takes a touch 24 points around its middle, as far as the line it stands in reaches (`_Reach` in `metric_hint.dart`; it has to be the outermost of the mark, or its own semantics refuse the touch).
- To draw parts alone: `/tmp/premier-v4/tmp/shots/mb0/zz_parts.dart.txt` copied to `mobile/test/zz_parts.dart`, then `phone.sh mb0 tests test/zz_parts.dart` (never committed).
- Proof 53033008004 is worked through: nothing of the seven centres is without a reason but three pages of others that lie beside them (SettingsScreen, FinanceScreen, WorkspaceScreen of the strategy).
- Not looked at: the four pages with a `TrendChart` of their own, the open list of `ChoiceMenu`, a closed centre that is turned off, more than three sheets in `PaperMarks`.

## Mended (31 December, 22:15 on): what the proof in every window named
- **On a tablet the rail was drawn and not heard**: the pages stand in a navigator of their own, and what opens in one silences whatever was painted before it, as far as the next part that stands for itself. So no place of the app, neither the assistant nor the switch of companies could be reached by whoever has the screen read out, and an opened record silenced the list beside it. `_Window` in `kit/panes.dart` is such a part now; `navigation_test` and `frame_test` hold it, and both fail without it. That is what most `gone act` lines of RUN 53043632553 in `owner-ar-tablet` say: they got no reason, the next proof has to close them.
- Windows other than the first are only pressed through where something is missing, so what lies behind a pick is named there though it is in place at 390. `OutlookScreen` on a tablet (some 160 lines, the choices of its picks) and `CustomerDetailScreen` in large letters (43, orders and products behind their names) wait for the next proof; whether the sheets of the picks are taken down on a tablet now is not known.
- `OwnPage(called:)`: a page that closes while it is open keeps its name; a record is named by its kind and not by whose it is.
- The rows of the unusual periods go without the year of a day (`_inRow`); a month keeps it.
- Reasons: the settings (theme, language and the row about the app, each pressed or read by hand), reorder in English, stock in large letters. The reason of the cold store named any rename and covered one line only, 23 held back; it names that line now, and the row of the item was opened.
- Looked at and right as they are: the switch of companies and the map in Arabic at 390, at 360 with 1.5 and on a tablet; `ProviderScreen` (one stop, rights under their label); `workforce_behind_test`.
- The pages before one is in are still counted by no proof: `tour-phone.mjs` goes as `guest` only where no page is named. `guest.sh` says it here; the tool belongs to the lead.
- `tmp/shots/mb0/win.sh mb0 CENTER '^(PAGE)$'` is `both.sh` for another window (`CORNERS=ar-light-tablet`); it was begun and stopped, so its folder `tmp/here-win` holds nothing yet.

## Mended (31 December, 22:45 on): the pages before one is in, the sheet of files, the parts nobody had seen
- Looked at once more: the nine pages before one is in (390 in Arabic and light, in English and dark, 360 with 1.5; the two of the way back on a tablet as well), `AttachmentSheet` (both languages, 1.5, a tablet, one file ticked and the others shut), `TitleOfWhom`, `InSight`, `PaperSlip`, `PaperMarks` with one, five and twelve sheets, `Missed`, and both parts called `SecretField`. `guest.sh` walked the nine in both releases after the change: 9 pages, all whole, no save lost.
- `serverLine` (`door.dart`) is the one way the address of the server stands under these pages; in large letters it has a line of its own.
- `WordsField(isSecret: true)` (`legal/act_sheet.dart`) is a key asked for in a form: covered, from left to right, learnt by no keyboard, its name placed as in the fields beside it. The `SecretField` of the connected systems is that. A name longer than the edge of its box stands over it in every form of that file.
- The sheet of files: a file that cannot be ticked has only a trace of a box, the bin of each row is quiet (red is in the question that follows), and from 1.2 on the two acts stand under the file.
- To open the sheet: `SHOT_GIVE="/ai/capabilities=$A/caps1.json,/ai/status=$A/status.json,/ai/conversations=$A/list.json,/ai/conversations/6=$A/c6.json"` with `A=/tmp/premier-v4/tmp/shots/mb0/assist` where the app is started; without the status and the list the assistant is off and nothing leads to it. At 1.5 `HEIGHT=1500`.
- Not seen: a file refused while it is being sent; the pages of the assistant beside it say it, not the sheet.
- For the lead: a proof counts the pages before one is in only when `prove.mjs` walks as `guest` for `phone/entrance`; `tour-phone.mjs` adds the guest only where no page is named.

## Judged (31 December, 22:56 on): the piece once more, each page opened again
- Opened: the pages of trade, supply and the outlook, a customer and a supplier from their rows, the assistant with a conversation and its files, the notices, the second factor, all nine pages before one is in; 390 in both languages and grounds, most of them at 360 with 1.5 and on a tablet too.
- Mended: `ScreenTitle` lays a name out in its own direction (a full stop stood at the front of "NordMed Trading Co." in Arabic); `DueDays(leads: false)` calls a day that has passed the last due until a finger names another; `HouseCurrent(words:)` is a `Size` now, how far the words reach across and down; `Show them` on orders, purchases and deliveries is as wide as its words where nothing grips.
- RUN 53043632553 was read: no fault and no old clothes on any page. Open in it is only the frame on a tablet (the rail and the switch of companies were not heard, mended after it began in cb7e6d510) and pages not opened a second time there. RUN 53049939528 began after that and says whether it holds.
- For the lead: `Show them` under the open quotations counts drafts and those sent (two, 16,861.984), and the list it leads to asks for drafts alone (one, 11,396.502), here and on the web (`/orders?state=draft`). What is asked was not changed.

## Judged (31 December, 23:15 to the end): what had gone back, and sheets on a tablet
- Opened again: stock value, one order, budgets, stopping a recovery, connecting an account at three of its steps, two providers, the frame, a customer, a supplier, the form of a risk (`WordsField`, `PressField`), `TitleOfWhom`; 390 in both languages, most at 360 with 1.5 and on a tablet.
- **For every page**: a sheet lies over the whole window of a tablet (`useRootNavigator` in `kit/sheet.dart`). It lay over its own pane alone, beside a rail that stayed bright and could be pressed. What a sheet opens still stands beside the list (`Panes.along`). A press that closes a sheet takes the context of the sheet, never that of the page. Held by `frame_test`. The walk took such a sheet for another page (`told: elsewhere`), so the choices behind a pick were never taken down on a tablet: `OutlookScreen` (156 lines), `CustomersScreen` (its views); no reasons were written for these, the next proof in every window has to close them.
- Mended: the day of an order says "ordered"; the estimate of a budget is named by what was spent and no longer "Estimate: Actual"; the days of a provider and of a server that waits stand at the end of their row; the press under the open quotations says that it opens the drafts, and so does the note of that view of the orders.
- Reasons: the company on the rail of a tablet, a customer in large letters, a page that opens beside its list. `calls.py`: none gone.
- `unsaid-phone.py`: corrected here, for it was written above that five words are called again and they are not. `auth.lead` was a slogan and stands nowhere; `segments.selectHint` is said by rows that open; `exports.starting` by the message once it began; `products.trend` and `explorer.nothingYet` belong to pages of other pieces and are to be looked for there.
- To see connecting: `GIVEN="$(cat /tmp/premier-v4/tmp/shots/mb0/conn.give)"` with `/enterprise/integrations/accounts/3/connect` (5, 7) and `/enterprise/integrations/catalogue/shape_shop`. Stopping a recovery: `start:signedOut ERROR=inRecovery TAP=auth.stopRecovery`. Both after `states.patch`.

## Said in every state
- `mobile/test/told_in_every_state_test.dart` holds what a page has to say where a list is empty, a figure is unknown or closed to the reader, an order is locked or settled. Its `open()` takes answers by path and the rights of the reader.
- A figure that may be unknown gives its reason beside it: `whyUnknown(strings, metric)` in `record_news.dart`, as the `about` of its row. `Figure` alone says only that it is not available.
- Nothing owed has no word in a list; what nobody can tell has one, or the two would read alike.
- Read line by line (1 January): every page of these centres in `sayable.py phone mb0 --beside` and `--unread`. What a figure is defined as is told where it was: a scope of definitions stands on home, sales, finance, stock, one item and reorder, in both languages (`MetricDefinitionBody`), and on no other page of either release; the tool names the others because they take in `metrics.dart`. The same holds for the account, the colour and the legal entity of a company.
- A figure with `marked: false` has its mark somewhere else on the same closed piece, or it keeps its own: the rows of the budgets and what was before a scenario do.
- A line under a figure of LeadTile names the hatching where a part of its drawing is an estimate and the figure is not. Where the figure is one, its own mark and its reasons say it.
- A closed row says what sets it apart from its neighbours: the kind an account was given, the company at the head of a group. What is only its proof opens.
- Subscriptions: what cannot be told yet of those who began is said also where the movement can be measured.

## ma0 read beside the release before (1 January, second reading)
- Read, code beside code and state by state: home; finance with invoices, payments, one of each, and account kinds; cash flow with planned cash; every page of the consolidation (groups, a group, its reports, lines, parts, matches, entries, papers, versions, structure, policies, chart, contacts, drafts); dashboards; the explorer; insights and decisions; statistics and its panel; subscriptions; concentration; exports; reports; targets; definitions; search.
- Read from code, not from pictures: only home was drawn and looked at again. The other pages were opened by tests, not by eye.
- What these states say is held by `told_every_day_test`, `told_in_every_state_test`, `consolidation_test` and `subscriptions_test`.
- A total or an owner's part that could not be worked out tells why once, over the others (`whyMissing` in `group_pieces.dart`).
- What no rate could convert is told apart for the book and for the renewals. They leave out different contracts.
- A dashboard keeps the card of a course with one day alone. Only a course of two days or more is drawn into the figure it belongs to.
- RUN 53095521896 (first window): nothing failed on the pages it was asked for; four lines had no reason, each is no loss and has one now, which the next proof will read. Subscriptions, targets, a structure and one record were not in it: their tests hold them.
- Open: on home at 360 with 1.5 the names "Payables" and "Receivables" still break in the pillars (`kit/draw/fields.dart`); the rows under them name both whole.

**Where this piece and `ma0` rest, 2 January.** Everything is joined, nothing lies in a tree. Small and open: on the home page at 360 with text at 1.5 "Payables" and "Receivables" break inside the pillars (`kit/draw/fields.dart`), the rows under them say both whole; `courseOf` in `known.dart` draws small courses without hatching for estimated months. Two small things have no test of their own: the company in the closed row of a document standing alone, and the question on leaving a target after a change of its currency alone. What came back on 1 January was proven in the first window, not on a tablet.
