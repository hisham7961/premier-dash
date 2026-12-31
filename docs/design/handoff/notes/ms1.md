# ms1: what we know, the rivals and looking outside (the app)

**Stands:** RivalsScreen, RivalScreen, RivalItemScreen (`rivals/rivals_screen.dart`, `rivals/rival_screens.dart`), CompareScreen of the rivals (`rivals/compare_screen.dart`), RivalChangesScreen, EffectScreen, RivalAnswerScreen (`rivals/ahead_screens.dart`). What they draw is in `rivals/rivals_drawn.dart` and `rivals/rivals_changed.dart`.

**Settled**
- A price of theirs beside ours is `PairLane`: our price is the line in the middle, cheaper than ours coral and before it, dearer teal and behind it, an outline where nobody checked that the two are the same. `pairsOf` takes the pairs out of a comparison, the farthest under ours first; all of a page stand on one scale (`widestOf`).
- A change of a price is `PriceMoved` (null where no price moved); a sentence of the server as the name of a row is `sentenceRow`, in both languages.
- What waits for a yes in a list of matches is the first on lime (`MatchTile(isAsked: true)`).
- A record has no tabs: `FoldRow`s with how much lies in each, and `?tab=` opens the one it names.
- What a page asks besides its record (`_RivalScreenState.orNone`) may fail without taking the record with it.

**Not yet:** the rows of what was seen (`_Sightings`) and of our answers (`_AnswerList`) are still `RowTile`; `EffectFigures` still swipes its cases (`CompareCards`).

**To look at:** `/strategy/competitors`, `/strategy/competitors/2`, `/strategy/competitors/1?tab=items&item=5` (a match nobody checked), `/strategy/comparisons?offer=offer:1`, `/strategy/changes?change=16`, `/strategy/changes?view=answers&response=2`.
