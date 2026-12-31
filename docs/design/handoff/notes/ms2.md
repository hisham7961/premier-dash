# ms2: markets and presence (the app)

**Stands:** MarketsScreen (`markets/markets_screens.dart`, drawn in `markets/markets_drawn.dart`).

**Settled for the markets**
- What is known of a market is a run of `Beads(size: 14)` (`parts/charts.dart`): a full sky dot for a thing written down, an amber ring for a gap. Past 18 marks one dot stands for several in every lane, and the key says so.
- `aboutMarket` says of a market what is not usual (no "country"), its region and what the profile leaves out; `knownOf` says how much is known in words. Follow and Set aside are `followMarket` and `setMarketAside`, the same wherever they stand.
- `MarketListsPage` (the frame of the markets, the comparison, the gaps and the partners) has two columns from 780 and says a failure of the choices once for the page. Its pages lead with `CenterList(leads:)`, `leading(...)` and `Sides.led`. ExpansionScreen, GapsScreen and PartnersScreen still draw in it as before.

**Next, one page at a time:** MarketScreen with MarketRecordPage, then ExpansionScreen, EntryScreen, GapsScreen, GapScreen.
- MarketScreen: the web leads with the numbers (one read in full with its source, the others pressed into its place) where there are three or more or one with years to draw, else with what has to hold; the next step beside it by state, the law under it. Everything the page of before says is in `MarketScreen` as it stands: source, address, day, definition and offer of each number, both of two sources that disagree, the years, the words by topic, the offers with the stock, the papers, the parts, the facts.
- `/strategy/markets/3` is Oman (most is known), `/1` has one number, `/4` is only suggested, `/22` was set aside.

**How to look:** `xserve.sh ms2 PORT`, `phone.sh ms2 PORT`. The first day: `XDB=pd_second` with `SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens-first.json` at the start of `phone.sh` (in `pd_first` the page does not open). Words: `lib/l10n/strategy/markets.dart` is kept by hand; the keys of the web are taken from `resources/js/i18n/strategy/markets.{en,ar}.js`, those of the phone alone begin with `phone.`.

**For the reasons of MarketsScreen** (no walk was read yet): the headings "No region on record" and "Segments and online markets" gave way to the standing of the market, and the region stands under its name; "Country" is said only on the suggestion that leads; "Entries: n, Gaps: n" became "n entries, n gaps", and a nought of gaps is not said; the sentence under the name of the page is in the sheet of all pages (`purposes.dart`).
