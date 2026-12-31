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
- `EntryRow` of `entry_parts.dart` brings no room at its sides any more; a `CenterList` gives it `Space.four`. Its seven quiet lines are of before and go with ExpansionScreen: the money at its lowest and in the end as one drawing, the market left out on the page of the market.

**Next, one page at a time:** ExpansionScreen, EntryScreen, GapsScreen, GapScreen. `/strategy/markets/3` is Oman (most is known), `/1` has one number, `/4` is only suggested, `/22` was set aside. Years are seen with `SHOT_GIVE=markets/3/series=tools/screens/fixtures/strategy/markets-one-series.json` (whole path).

**For the reasons of MarketScreen** (no walk was read yet): "Number to show" gave way to pressing a number; "There is no number to show yet" is not said where no years came; "Write something down" stands on the piece of the next step, or under the numbers while a market waits for its answer; the facts of an offer and "Look into the warehouse" open under its row; "Why it is on the list" and the facts of the market are in "About this market"; "Markets within it" is a fold; what is open for several offers stands once under them.

**How to look:** `xserve.sh ms2 PORT`, `phone.sh ms2 PORT`. The first day: `XDB=pd_second` with `SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens-first.json` at the start of `phone.sh` (in `pd_first` the page does not open). Words: `lib/l10n/strategy/markets.dart` is kept by hand; the keys of the web are taken from `resources/js/i18n/strategy/markets.{en,ar}.js`, those of the phone alone begin with `phone.`.

**For the reasons of MarketsScreen** (no walk was read yet): the headings "No region on record" and "Segments and online markets" gave way to the standing of the market, and the region stands under its name; "Country" is said only on the suggestion that leads; "Entries: n, Gaps: n" became "n entries, n gaps", and a nought of gaps is not said; the sentence under the name of the page is in the sheet of all pages (`purposes.dart`).
