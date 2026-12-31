# ml1: taxes and filings (the app)

**Stands:** TaxStandingScreen (`/legal/tax-registrations/standing?entity=1` with four questions, one of them waiting for approval; without `entity` a company nothing was asked about): `tax_standing_board.dart` holds the board (`StandingBoard`, `BoardField`), what is read under it (`AnswerHead`, `AnswerSaid`, `AnswerWords`) and `RulesAsked`. The first question somebody can take further is open from the start; a field pressed is read under the board (`TAP='Tax residence'`).
- Meant: the count of questions is the key of the board; “Needs a person” is said once, by the headline; the rules came out of their fold; the way to people and premises stands with the question of the taxable presence, the way to what is withheld with the treaties.
- Not seen: a question with a conclusion, an approved one to be recorded, suppliers under a treaty, a reader.

**Stands:** TaxRegistrationsScreen (`/legal/tax-registrations?entity=1` with one, without `entity` none; every company by `TAP='شركة خط الأرز القابضة ش.م.ك.م|legal.frame.everyCompany'`): `RegistrationPlate` for what is in force, what does not agree with Odoo on lime.
- Meant: the counts of places and of differences are gone, the plates and the lime piece show them; “In force” has no word.
- Not seen: a checked plate (it is whole, on sky), the folds of what is not in force and of what the settings said before, a reader. No test opens this page nor the standing by itself: both want one in the shape of `legal_screen.dart`.

**Settled for the pages after these:** on this centre's black a hatched ground is what a rule indicates or nobody checked, a whole one what a person confirmed, an outline what has no answer (`Settled`). The headline of a piece that grips stands under the grip and whole, only its name beside it (`BesideGrip`); a `Tile(title:)` of the lower piece runs under the grip. `PagedList` gives its rows no side room: wrap an `EntryRow` in `Space.four`.

**Stands:** OtherTaxesScreen (`/legal/other-taxes?entity=1`; a row opens with `TAP='Payroll tax'`): the lead draws the tax as the part taken out of what it is charged on (`_TakenOf`); what waits grips in on lime (`_Waits`), else the rate on sky (`_RatesOfLead`).
- Meant: the filing period is said by the frame alone; what the estimate rests on moved into "How these figures are worked out"; a tax that waits and has no rate is not listed again.
- Not seen in the running app, only in tests: credits (`CreditsHeld`), several countries of one tax, suppliers left out. `RatesInForce` changed for TaxPositionScreen as well: the rate stands first and large.

**Stands:** TaxWithholdingScreen (`/legal/other-taxes/withholding?entity=1`; the sheet by `TAP='Ask about the treaty'`): the lead draws the suppliers as `Bodies`, only where every document of the period is on the first page and two to eight of them have a tax; the first supplier nobody has asked about waits on lime with the same act the row keeps; the documents are one `RegisterTile`.
- Meant: the supplier names the row and not the number; amount, rate, day in full, treaty and reason open under it; the state stands only where it is not the usual one; the choice of documents is the round press at the head.
- Not seen in the running app, only in tests: a document not settled, an amount left out, documents withheld from a reader. A treaty already concluded (its rate and article) and a company whose own books are read were not seen at all.
- `whyMissing` and `basesOf` (tax_pieces.dart) part what is missing, which stays on the lead, from what an estimate rests on, which goes into the fold at the foot.

**Stands:** TreatiesScreen (`/legal/cross-border/treaties`; the choice of the country by `TAP='الكويت'`): `TreatyWays` (`treaty_pieces.dart`) draws the country with its ways to the others; the version that waits (`waitingVersion`) grips in and leads to its treaty, on lime only for whoever has the next step (`isMyStep`). The act itself is not on this page, since what it rests on stands with the treaty.
- Meant: the list of pairs is the drawing; the country it is seen from is the `pick` of the frame; a treaty in force says it with its rates in the register and has no word there.

**Stands:** TreatyScreen (`/legal/cross-border/treaties/1`; a version opens with `TAP='Example 2020'`): `RatesOverVersions` draws a band for each payment under the same terms, at most three versions, days from left to right in both languages.
- Meant: withdrawing lies in the fold of the version in force; the steps of the version that waits stand on lime and not again in its fold; relief and note are folded in the form of a version.
- Not seen in the running app, only in tests: no treaty at all, a version that was checked and one whose approval waits, a withdrawn one. Not seen at all: a treaty without a version, several countries with a treaty, more than twelve nobody looked at, a page without a country.

**Stands:** ThresholdsScreen (`/legal/thresholds?entity=3` as the invented world has it, nothing compared): `limit_pieces.dart` holds `WayToLimit`, the way gone towards a limit, large on the lead and small in every other row. A limit that was passed, one near and one with sales nobody can place are answers by hand: `node tmp/shots/ml1/give.mjs`, then start the app with `SHOT_GIVE="/entities/1/thresholds=…/limits.json,/entities/1/thresholds/forecast=…/limits-forecast.json"` and draw `/legal/thresholds?entity=1`.
- Meant: lime only for whoever has `tax.manage_registrations`, and not where the company is registered already; “Under the limit” has no word, its share says it; the rule pack stands in "How these figures are worked out"; the way to the registrations stands in the second piece.
- Not seen in the running app, only in tests: limits left out, no limit at all, a figure withheld, books in another currency, a projection that failed.

**Stands:** SupplyKindsScreen (its address is `/legal/cross-border/classifications?entity=1`; the sheet by `TAP='تصنيف'`): the lead comes from the first answer of the list itself (`FindList(lead:)`), so the question that asked for one row alone is gone. `AS=reader` sees no act and no lime.
- An act in one more place: the first product without a kind is classified on the lime piece with the same sheet as in the rows; its own row says "Not classified" for as long.
- Not seen: nothing sold at all, more than 240 products (then a hundred dots), the search with no match.

**Stands:** FilingsScreen (`/legal/filings?entity=1` with five, `entity=2` one without a day, without `entity` a company with none; the sheet by `TAP='فتح إقرار'`; `AS=reader` sees no lime): `filing_stairs.dart` holds `FilingStairs`, the five steps on black, and `FilingMarks`, the same in a row; which step is where says `stepsOf` in `models/filings.dart`, by the status of the register or by the word of the page of a filing (`standingOf`), as the web has it.
- Meant: what all rows agree on is said once over them (`_Agreed`), so a row is named by its period; the choice of the stage is the round press at the head; the day under a settled filing has the word "Due" and not how far it is.
- A large Arabic day in a `FittedBox` measures some points too narrow and drops its year: it takes no-break spaces, `softWrap: false` and `overflow: TextOverflow.visible`.
- Not seen in the running app, only in tests: books that are not chosen, books closed to the reader, a stage with nothing in it. The sheet that opens a filing (`openFilingSheet` in `filing_acts.dart`) stands as it was and was only looked at.

**Stands:** FilingScreen (`/legal/filings/5` a draft, `/4` one whose approval fell, `/3` handed in, `/2` accepted, `/1` rejected and replaced; `?view=authority`, `documents` or `signing` opens that part; `AS=reader` sees no lime): `filing_lead.dart` holds the lead (the word, the five steps with who took each) and what grips into it (the day, or the number of the authority, with the next act). The act left the foot of the screen for the lime piece.
- Meant: the choice of four parts is gone. What it needs and what it says stand one after the other; documents, signing, the authority (with sending and versions) and the facts fold in `_Kept`, which comes before what the filing says where an address names a part or an answer has to be read. A part of the form that holds settled words alone is one line that opens (`_isPlain`). What the filing has already is one line under what it still needs.
- `FilingStairs(grip:, atRest:)`: what is read under the steps keeps clear of the corner; the steps themselves run the whole width.
- Sending is asked about only once the part of the authority is opened, as it was when that part was chosen.
- Not seen in the running app, only in tests: a decision that waits for this reader, one sent back, an answer nobody could take for a decision, one the legal officer opened, a register that is off. The sheets that make a document and hand one in stand as they were.

**Stands:** FilingAdjustmentsScreen (`/legal/filings/adjustments?entity=1` with nothing in the running quarter and two places without a rule; `TAP='The year 2026'` in English one donation without a rule; `entity=4` a planned company without books): `either_way.dart` holds the drawing (`EitherWay`), `places_of_profit.dart` the places. One with a rule nobody answered and one that is settled are answers by hand: `node /tmp/premier-v4/tmp/shots/ml1/adj.mjs`, then `SHOT_GIVE="/entities/2/tax-adjustments=…/adj-open.json,/entities/3/tax-adjustments=…/adj-done.json"` where the app starts.
- An act at one more place: what the lime piece names is recorded there with the same sheet as in its row (an unanswered rule, or the figure the rule of a place asks for). Where nobody but an approved rule helps, the piece is amber and has no act. Unlike the web the first one this reader can answer goes before one that waits for somebody else.
- Not seen in the running app, only in tests: what the law at home makes of a profit taxed abroad, a reader.

**Stands:** FilingReportsScreen (`/legal/filings/reports?entity=1` with Odoo's books, `entity=6` a company with its own, `entity=4` a planned one without; the sheet by `TAP='تركيب تقرير'`): the drafts of returns lie as sheets in one folder (`FiledPaper` of the kit), hatched along their edge because making one files nothing; the statements grip in, or the working papers where there are none.
- Meant: whose books these are stands in the corner of the lead; the sentence about the report centre and its formats stands once, at the foot of the last list; a report that cannot be run says why under its name.
- Not seen: a role to which none of them is open, a report that cannot be run (only in the test), a reader.

**Owed first (the lead, 20:36):** one test each that opens TaxStandingScreen and TaxRegistrationsScreen with an answer and presses what the release before could press there; not begun. The state of a limit stands beside its share again (ThresholdsScreen). The order in `legal_tax_position_test.dart` was turned round to the page by f93023dba, though the lead had asked for the page to give way: to be decided by the lead.

**Next:** every page of this part stands. The proofs named in the last hand-in are to be read.
- What the web says of these pages: `docs/design/pages/legal.md`, lines 188 to 192. The proof of the pages before (53030648697) still ran at the end of this hand and was not read.
