# Fifth wave: corrections by the engineers who know the place

**The rules are in `COMMON3.md`.** Start from `claude/intelligent-wright-6fygyy` (pushed, `21b9488`). No test is run by anybody now: the owner has postponed
them to the end of V4. Write or adjust the tests that hold what you change, and check with what takes seconds: `php -l`, pint, `vuecheck`, `npm run build`,
`dart analyze`, `migrate`, and the running application. Commit in small complete steps. Say what is left in `reports/<name>-2.md` (ten lines at most),
hand in rows only where a row of the matrix changes.

## x1 (worktree `wt/x1`, migration prefix `2027_02_20_`)
1. **Books in two Odoo accounts are never added up.** The owner has forbidden an automatic consolidation of accounting figures across connections and has not
   yet decided how it should ever be done. `EntityBooks::connectionsOf()` says so, `Tower\GroupMoney` keeps to it between entities, and inside one entity nothing
   does: `TaxPosition`, `DigitalServices`, `WithholdingSchedule`, `ImpactFigure` (all through `EntityBooks::whyNothingCanBeAdded()`), and by ways of their own
   `Derived\DerivedFigures` and `ThresholdPosition`, `OtherTaxPosition`, `Risk\PenaltyExposure`, `ScenarioCash`, `LegalSimulation`, `RelocationScenario`,
   `CorporateTaxComputation`, `ProfitTaxStated`, `TaxProvisions`, `HistoricalAudit`, `LegalCostLedger`: go through `grep -rn "verifiedCompanies("`. Where the verified companies of an entity
   lie in more than one account, a figure that would add them up is unavailable, with one reason in one place (`EntityBooks`), said in both languages, naming how
   many accounts there are and what a person can do (choose one set of books where that figure can be asked for one set). What can be answered for one set of books goes on being
   answered. Counts, dates, lists of documents and everything else that adds no money stay as they are. A rule that reads such a figure gets `unknown`, never a nought.
   Both clients show the reason where the figure would stand. A test for each reader that adds.
2. **`HistoricalCoverage::freshness()`** groups the reading times over every Odoo account, so one account vouches for another. Per account; the oldest of those
   that are asked about decides. Look at who reads it.
3. **A task that came out of the audit can be finished with a document on neither client**, only through `PATCH /api/v1/legal/tasks/{id}`. Give both clients the choice
   where a task is finished: a paper from the archive the reader may open, or a new one, through the choosers that exist.
4. **`odoo:verify-readonly`** fails on a database without the subscription models, and calls a user who may read nothing "read-only". Correct both.
5. **Over XML-RPC and JSON-RPC a model that does not exist is a failure for the other datasets.** Give every optional dataset what you gave your three, without
   changing how a dataset that exists is read, retried or counted.

## a1 (new worktree `wt/a1`, migration prefix `2027_02_23_`)
1. **An authority's form and a taxonomy**: `lang/{en,ar}/legal_modules.php` and `docs/LEGAL_CAPABILITIES.md` say that a second person approves them; the code lets the person who wrote
   one adopt it (`second_person` false for `legal.filing_form.adopt`, `legal.taxonomy.adopt`). The other law-like records need a second person. Bring the code to what the
   words promise, the owner included, unless a requirement in `MASTER_V4.md` says otherwise; then change the words. Both clients say who may.
2. **`TaxonomyLibrary::map`** allows no money concept for an amount a person types, so a form with one filled in cannot be written as XBRL or iXBRL. Allow it, with the unit and the
   decimals the amount has, and refuse where they are not stated.
3. **R33.22**: nothing records that a form or a taxonomy is invented, so a place backed only by an invented one could be taken for verified. Record it (as packs do), show it on both clients
   wherever the form or taxonomy is named, let `PlaceSupport` earn nothing from it, and write the test the row asks for.
4. **`submitted`** needs the authority's acknowledgement only where a connection sends. Where a person records a hand-in, ask for what they have: a reference or a receipt, or the plain
   statement that they have neither, which stays visible wherever that filing is shown.
5. Your document `reports/FILING_VALIDATION_MATRIX.md` then says what is so; hand it in again.

## i1 (new worktree `wt/i1`, migration prefix `2027_02_24_`)
1. **A return refused because its documents were not read back far enough** carries the code `no_rate_rule_in_force`: `app/Providers/Legal/RuleWorkings.php:59` passes no reason. Pass it on.
2. **Rules are named by their key inside sentences** ("القاعدة tax.basic_nutrition، الإصدار …", `vat.standard`). A person reads the title in their language, in the quotation marks of that language, with the version
   where it matters; the key stays in the data. One small helper in `App\Domain\Legal\Rules`; `TaxWorking::named()` and `ModuleApplicability::titles()` already do it their own way: one of them all.
   The places: `RulesInForce::whyAmbiguous()` (give the `ambiguous` entries, line 483, `title` and `title_ar`; `PlaceTaxRules`, `AskedRules`, `RatesInForce::contested*`, `TaxStanding`, `CrossBorder\Withholding`,
   `EstablishmentExposure`, `TaxLateness` read them), `RatesForEntity` (158–163, 206–213, 232–239), `RateDecision` (470, 558–582, 756, 803), `RateTerms::whyNotApplied()`, `LossReliefInForce` (43, 64, 111–117),
   `OtherTaxPosition`, the alternatives page, the guardrail's decision page ("vat.return 2026.01.9").
3. **Names of a rule's inputs printed raw** in the same sentences (`to, kind`): `SuppositionName::called()` / `RuleWords::input()` with the rule's declared inputs; also `ModuleApplicability::missingIn()`.
4. **Codes of countries inside sentences** on `/legal/tax` and `/legal/tax-registrations` ("مسجَّل ضريبياً في KW"): the name of the country.
5. **`/legal/tax-position/workings/<id that is not there>`** says that the server failed. It should say that the record is not there, as `/legal/onboarding/<id>` does, on both clients. Look for other pages of one record that do the same.
6. The **trade scenario** lists an approved relief and does not take it off: take it off, or say beside the figure that it is not.
7. The tests that hold the key today follow: `RateDecisionTest`, `TaxPositionTest`, `TaxReliefTest`, `OtherTaxPositionTest`, `RuleHistoryAcrossPackVersionsTest`, `RateChoiceTest`.
8. Then your phone pages, which were never opened: `tools/screens/live_shots.dart` against a demonstration server (`README` there), Arabic and English, light and dark, text at 1.5. Correct what you see.
9. Your document `reports/TAX_CALCULATION_AND_RECONCILIATION.md` then says what is so; hand it in again (x1 changes what an entity with books in two accounts gets: part 45 of it).

## e1 (worktree `wt/e1`, take the branch in first, migration prefix `2027_02_25_`)
1. **Who can be given work** is answered by seven routes that end in `people`, each with its own code. One answer on the server, asked for a company and a kind of work, and one chooser on each client.
2. On the phone the choosing of a row is written in `choosing.dart`, `common_asks.dart` and `form_asks.dart`: one of them.
3. `driftingFigures()` finds figures written without tabular digits or isolation on both clients: correct what it finds in the legal pages.
4. Look at what you never saw: the exit steps, the risks of a place, the day of a comparison, the rule a risk breaks, on both clients, in both languages, light and dark, a desktop and a phone width.
5. **`/legal/entities/1/lifecycle`** says "عرض 1 أقدم": counted words for every "show n more/older" of both clients.
6. **Long pages**: official sources (10,800 px on a desktop), the calendar (9,200), the settings (7,100), and `/legal/approvals`, a column of cards all alike with two links each. Make them short enough to be read: a bounded list with what decides
   in each row, groups that open, pages of rows. o1 works on the approvals page: ask before you touch that one (SendMessage does not reach it: leave a line in your report instead, I pass it on).
