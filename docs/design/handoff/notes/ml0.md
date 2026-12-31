# ml0: the front rooms of the law, its risks and its cases (the app)

**Stands:** ControlTowerScreen (`/legal`): ConfirmedFindings on coral, `_Standing` on black gripping into it, NeedsYou on lime, then the rest; `AS=reader` has no words under a flag. Everything of it is built of the kit (`tower_parts.dart`, `tower_pieces.dart`).
`each_company.dart`: over every company, `TAP='شركة خط الأرز القابضة ش.م.ك.م|legal.frame.everyCompany'` on any page with several companies. The first of `figures` is the one read over all of them: it stands at the end of each row, its name once at the head, its dots (up to 40) or bar in the hue of its tone. What presses of the others has a word and a shape.

**Settled for the pages after this one**
- A page in two columns says `LegalPage(hasSides: true)` and lays its regions in `Sides([... , Aside(...)])` inside its one section: what leads and waits first, the rest as `Aside`. Without the flag the page stays 760 wide at 1024.
- `gripped(context, above:, below:, deep:)`, `LeadsOn`, `SmallWords` in `area_pieces.dart`.
- `ConfirmedFindings(today:, asked:)`: with the day of the answer the first one leads with how long ago it was. `AcrossCompanies` and `DutiesByStanding` in `tower_parts.dart` serve StatusScreen too.
- Where another piece is black, `EachCompany(rank: Rank.usual)`: CasesScreen has two black pieces over every company until that is said there.

**Not begun:** StatusScreen, DutyScreen, CalendarScreen. StatusScreen over every company only took the new `EachCompany`.
- StatusScreen, meant: ConfirmedFindings with `today: _data['today']` over a black piece with the share and `DutiesByStanding`, whose key presses open the list by status (the `FigureStrip` goes); the duties as rows with what differs, the shared reason once; `_Earlier`, MissingPieces, UncoveredSubjects each one line that opens; `_Everyone` as `EachCompany` (its rows come from another address, `entities`, with `id` and not `legal_entity_id`). On a tablet the list beside the lead.
- DutyScreen, meant: its day large with `LifeLine` or `ReadingLane`, its standing gripping in with the next act on lime, evidence first under it.
- CalendarScreen, meant: a strip of weeks with the weight of its days, the chosen day open under it, what passed on coral as one line that opens; the filters belong in the row of the pages.

Look at it: `drawn.sh ml0 OUT.jpg '/legal' ar-light-390,en-dark-390 HEIGHT=2400`. Not seen: the first day (`pd_first`), a tower with nothing confirmed wrong, the folds of the shares and the amounts opened.

**Proof 52963962109** (31 December): ControlTowerScreen, and StatusScreen for its companies one by one; not read yet.
