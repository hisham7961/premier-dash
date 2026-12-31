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

**Left of the first part:** TreatiesScreen, TreatyScreen, as they were. The pages of the web for them were looked at: withholding leads with one scale of billed, withheld and to withhold; treaties with the two countries as blocks joined by a band. A treaty opens on `/legal/cross-border/treaties/1` in the app.
