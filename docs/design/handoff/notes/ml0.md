# ml0: the front rooms of the law, its risks and its cases (the app)

**Stands:** ControlTowerScreen (`/legal`): ConfirmedFindings on coral, `_Standing` on black gripping into it, NeedsYou on lime, then the rest; `AS=reader` has no words under a flag. Everything of it is built of the kit (`tower_parts.dart`, `tower_pieces.dart`).
`each_company.dart`: over every company, `TAP='شركة خط الأرز القابضة ش.م.ك.م|legal.frame.everyCompany'` on any page with several companies. The first of `figures` is the one read over all of them: it stands at the end of each row, its name once at the head, its dots (up to 40) or bar in the hue of its tone. What presses of the others has a word and a shape.

**Settled for the pages after this one**
- A page in two columns says `LegalPage(hasSides: true)` and lays its regions in `Sides([... , Aside(...)])` inside its one section: what leads and waits first, the rest as `Aside`. Without the flag the page stays 760 wide at 1024.
- `gripped(context, above:, below:, deep:)`, `LeadsOn`, `SmallWords` in `area_pieces.dart`.
- `ConfirmedFindings(today:, asked:)`: with the day of the answer the first one leads with how long ago it was. `AcrossCompanies` and `DutiesByStanding` in `tower_parts.dart` serve StatusScreen too.
- Where another piece is black, `EachCompany(rank: Rank.usual)`: CasesScreen has two black pieces over every company until that is said there.

**Stands:** StatusScreen (`/legal/status`, `?entity=1` for the company with a breach): confirmed breaches on coral with the share gripping in, or the share with the nearest day gripping in; each standing a press on the black piece; the rows in one register whose shared reasons are said once over them. Over every company `EachCompany(grip:)`. MissingLines and UncoveredPlaces (`duty_pieces.dart`) stand inside a FoldRow.
**Stands:** CalendarScreen (`/legal/calendar`): four weeks on black, the chosen day named over them and open beneath, what passed on coral as one figure that opens a panel, the months folded; the filters are the round button of the black piece (`TAP='tip:Filters'`).

**Not begun:** DutyScreen, LegalPage (the frame itself: its choices take two rows and a sentence over every lead).
- DutyScreen, meant: how far its day is, large on black, the date under it and `LifeLine` from `period_start` over the evidence to `due_on`; its standing with the reason gripping in, on coral where it was breached or is late, on lime with "Record evidence" where that is what is asked of the reader (then `next` goes, or the act stands twice); evidence, MissingPieces, then one RowPanel of folds that say what lies in them: does it apply, the work and who holds it, somebody's judgement, history. RecordPage has no two columns yet: it wants `hasSides` as LegalPage has it.

Look at it: `drawn.sh ml0 OUT.jpg '/legal' ar-light-390,en-dark-390 HEIGHT=2400`. Not seen: the first day (`pd_first`), a tower with nothing confirmed wrong, the folds of the shares and the amounts opened.

**Proof 52963962109** (31 December): ControlTowerScreen, and StatusScreen as it was before it was thought anew; not read yet.
**Proof 52967100323** (31 December): StatusScreen, CalendarScreen as they stand now; not read yet. 52963962109 was still queued.
Meant, for the reasons: “Checked” beside a date is gone, since it is the usual state; “Any status” stands in the line of the filters once something is narrowed; “Due” before the day of a duty is gone, the end of the row is its day; the counts of nought are gone from the piece that leads.
