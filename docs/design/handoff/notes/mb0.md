# mb0 — the entrance of the app and its frame

## What stands
- `LoginScreen` and `LockScreen` stand on `Door` (`mobile/lib/ui/screens/door.dart`): the letter of the house written by its current (`HouseCurrent`), and a pane that rises from the foot. In a window from 780 on the pane stands at the end, 460 wide.
- `ShellScreen`: the sheet behind the last place of the bar is a map (`openWays`): the places of the bar, the four centers as blocks of their colour with their own light (`CenterPattern`), then every page in two columns. The field at its foot finds pages inside the centers too and carries the words on to `SearchScreen(term:)`.
- The switch of companies: the one shown now leads on black, and each has its mark in its own colour (`WhoseMark`), in the head and in the rail as well.

## What whoever takes the other pages has to follow
- Every page before one is in (second factor, way back, setup, password that must be changed, not reached, update) stands on `Door(asks:, says:, foot:)`. Nothing in it may contain a `LayoutBuilder` (`Segments` has one): it measures its own height.
- What is wrong is said at its field. What concerns all of it is said by `DoorSays`; an ended session or no connection is not coloured as wrong.
- `openSheet(below:)` holds a field at the foot of a sheet, over the keys.
- All rows of the map stay `ListTile` and stay built: the tour and `menu:KEY` read them.

## How to look at it
`drawn.sh KEY OUT 'start:signedOut,start:locked,start:starting,tab:4'`; `tab:4` opens the map, `TYPE=tax` types into it, `tab:1` with `TAP=` the name of the company opens the switch.

## What is left
- `TwoFactorScreen` stands on `Door` and is not thought anew.
- The lines of the parts of the kit that are counted under `shared` (`CompanyChip` and others) are not written here.
- The lock is drawn only as refused: the pictures have no reader of fingers that waits.

Handed over: RUN 52967061111 (ShellScreen, LockScreen, LoginScreen). Not read yet.
