# ms2: markets and presence (the app)

**Stands:** MarketsScreen (`markets/markets_screens.dart`, drawn in `markets/markets_drawn.dart`).

**Settled for the markets**
- What is known of a market is a run of `Beads(size: 14)` (`parts/charts.dart`): a full sky dot for a thing written down, an amber ring for a gap. Past 18 marks one dot stands for several in every lane, and the key says so.
- `aboutMarket` says of a market what is not usual (no "country"), its region and what the profile leaves out; `knownOf` says how much is known in words. Follow and Set aside are `followMarket` and `setMarketAside`, the same wherever they stand.
- `MarketListsPage` (the frame of the markets, the comparison, the gaps and the partners) has two columns from 780 and says a failure of the choices once for the page. Its pages lead with `CenterList(leads:)`, `leading(...)` and `Sides.led`. ExpansionScreen, GapsScreen and PartnersScreen still draw in it as before.

**Stands as well:** MarketScreen with its frame MarketRecordPage (`markets/markets_screens.dart`, drawn in `markets/market_drawn.dart`).

**Settled for one market**
- Three numbers or more lead (`numbersLead`), the one two sources disagree on first, then the size of the market (`firstMeasure`); with fewer, what has to hold leads and the numbers grip into it. `MarketNext` is the step: follow, know better, or take up again; lime only where this reader has a step and the market was not set aside.
- The years of the first number are asked for with the record (`years` in the answer of `load`), so that nothing moves; where that answer fails its own place asks again.
- What lies in the foot of a lead beside the grip goes through `AboveGrip(grip, child: …)` (`foot:` of `ToHold` and `NumbersRead`); a sentence outside it is cut.

**Stands as well:** ExpansionScreen (`markets/expansion_screens.dart`, drawn in `markets/expansion_drawn.dart`).

**Settled for the comparison and the papers**
- `PartFields` (`parts/charts.dart`): what a score counts, unrolled; a part keeps its place and its hue (`hueOfPart`) in every row and in the rose of `ScoreCard`. `CashDip`: the money of a plan from nought to its lowest, a stroke at what is left.
- `EntryRows` (`entry_parts.dart`) holds papers under each other in one piece, on one scale for each currency (`reachOf`), and says once in its foot what all of them lack; the page of a market has it too (`isWithin`).
- `FrontOne` is lime where the reader may write a number down (`mayJudge`) and leads to the market; the act itself stays there.
- `knownOf` says of a suggestion that no gap was found as well (asked by the lead); the test holds it for Qatar again.

**Next, one page at a time:** EntryScreen, GapsScreen, GapScreen. `/strategy/markets/3` is Oman (most is known), `/1` has one number, `/4` is only suggested, `/22` was set aside. Years are seen with `SHOT_GIVE=markets/3/series=tools/screens/fixtures/strategy/markets-one-series.json` (whole path).

**For the reasons of MarketScreen** (no walk was read yet): "Number to show" gave way to pressing a number; "There is no number to show yet" is not said where no years came; "Write something down" stands on the piece of the next step, or under the numbers while a market waits for its answer; the facts of an offer and "Look into the warehouse" open under its row; "Why it is on the list" and the facts of the market are in "About this market"; "Markets within it" is a fold; what is open for several offers stands once under them.

**How to look:** `xserve.sh ms2 PORT`, `phone.sh ms2 PORT`. The first day: `XDB=pd_second` with `SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens-first.json` at the start of `phone.sh` (in `pd_first` the page does not open). Words: `lib/l10n/strategy/markets.dart` is kept by hand; the keys of the web are taken from `resources/js/i18n/strategy/markets.{en,ar}.js`, those of the phone alone begin with `phone.`.

**For the reasons of MarketsScreen** (no walk was read yet): the headings "No region on record" and "Segments and online markets" gave way to the standing of the market, and the region stands under its name; "Country" is said only on the suggestion that leads; "Entries: n, Gaps: n" became "n entries, n gaps", and a nought of gaps is not said; the sentence under the name of the page is in the sheet of all pages (`purposes.dart`).

**For the reasons of ExpansionScreen**: `both.sh` was walked on 31 December and nothing was lost; three reasons are in `known/strategy.ms2.json`. The sentence under the name of the page is in the sheet of all pages; "Too little known" and "Known: 0%" of a market nothing is known of gave way to the line "Nothing that counts is known yet of:", which opens; "All markets" stands at the foot; the note on the order is behind "How the order is made"; the cards of the numbers became rows by measure, and "Not known" of a cell became "Not known: …" under its measure.

**Thought for EntryScreen**, nothing built: the black piece holds the lowest cash as the figure, what is left in the end and the months until it is back under it, over `ProjectCash` (the test wants a `Balance` in the first `Finger`, 2 to 5 lines); what is in the way grips into it with the acts of the state (lime for `mayPrepare`: make ready, else what has to be settled first), "to weigh" as the piece after it; then the law, what it comes to (`ProjectFigures`), the lines of the plan with their months drawn, what it asks for with "give" on the row, tasks, what would stop us, versions folded. An earlier version (`?version=1`) in the same shape without acts. `/strategy/expansion/1` has a law not known in full, `/2` ten open points, `/3` was set aside.
