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

`SalesScreen` (`analytics_screens.dart`), not begun. It leads as the home page does, and then says the same amount twice more with and without tax.
1. Black: the value over its days. Gripping into it on lime: the open quotations out of `totals.open_quotations` (value, `meta.records` as `CountDots`), with "Show them" to `OrdersScreen(lens: OrderLens.quotations)`, only where `opensPage('orders')`.
2. One violet block in place of two empty ones: the orders as `CountDots`, the average beside them.
3. Without tax, tax, with tax become one `FoldRow` that says the tax and opens the sum; the units, which cannot be added up, the second.
4. `RankingPanel` begins with two rows of picks before its first name; two picks in one line and the rest in a sheet would do.

`CustomersScreen`, not begun. In the invented world everybody owes, so a count of who owes says nothing.
1. `Bodies` stay; over them `Segments` "Bought / Owe" changes the size and the hue of the bodies (orchid, coral), the `sort` of the register (`balance`) and the figure its rows lead with, only with `finance.view_receivables`.
2. A row has two lines: name with the figure of the order, under it the place, the orders and the other figure; the third line goes.
3. The segments are a page of the old look: black lead with the scored, `Bars` in it, those that may be lost gripping into it, the members of the first one that needs somebody open under it.

`CustomerDetailScreen`, not begun.
1. Black: the open balance over its five ages (`aging`, not `Ages`, which starts on white). On lime the oldest late age with what can be done. Without the right to see balances what was ordered since the beginning leads.
2. Violet: ordered since the beginning, `LifeLine` from the first order to today with a bead for each of `recent_orders`; the period's three figures as rows.
3. Where they stand: three rows of five dots instead of nine lines (`SegmentCard`). How they pay: days before and after the due date on one line (`PaymentCard`).
4. Orders, invoices, payments, products are one piece with `Segments`; a row says what is still open. Facts as `Pairs`.
5. Calling and writing are not possible in the app as it is: there is no `url_launcher` in `pubspec.yaml`. Copying the number is.

## What is left
- `OrdersScreen` with nothing in it says so twice ("0 orders" and the sentence), as every `PagedList` does; its refused and waiting states were not looked at in pictures.
- The lines of the parts of the kit that are counted under `shared` (`CompanyChip` and others) are not written here.
- The lock is drawn only as refused: the pictures have no reader of fingers that waits.

Handed over: RUN 52967061111 (ShellScreen, LockScreen, LoginScreen), still under way when this was written; RUN 52970117544 (the eight pages from the second factor to stopping a recovery). Neither is read yet. In the first, the pages of `Door` start at their top now where the letters are large, and only while somebody writes are they held at the foot.

RUN 52972171945: `OrdersScreen`, not read yet. The two before it are not read either.
