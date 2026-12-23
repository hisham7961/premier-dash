# mend: defects that were seen and that nobody owns
Each engineer wrote at the end of a report what they saw outside their own sections. Read all of `docs/v4/handoff/reports/*.md` and `docs/v4/handoff/left/*.md` (the newest also in `$S/reports` and `$S/left`), collect every defect named as open there, look whether it is still in the code, and mend it. Known so far:
1. Done by u1 (`HistoricalCoverage::freshness()` per Odoo account). Look for the same mistake elsewhere: a freshness, a checkpoint, a coverage or a count read without `odoo_connection_id`.
2. **Refusals without Arabic** (about 48): `UserAdmin` 13, `OdooConnection` 10, `Sync` 5, `RoleAdmin` 4 and nine more controllers. `tools/v4/lead/refusals_scan.py` may find them. One shape: `App\Http\Support\Refusal`. Leave a test that finds a new one (architecture test, no list by hand).
3. The Arabic reason of a missing figure is lost in `Analytics/Kpi/TargetMetrics.php` and `Intelligence/QueryEngine.php`.
4. `Tax/LossReliefInForce.php` reads the exact place only, so a country's relief is missed for its cities; `Rules/LawOfAPlace.php` reads both. Settle on the way whether an emirate finds the rate stated for its country (`LawOfAPlace::reaching`), with a test.
5. Section numbers and permission keys in words people read: `Ai/Agents/ExecutiveRoles.php`, `Ai/Benchmark/BenchmarkCategory.php` (engineer t1 has the corpus open: leave that file to t1 and tell nobody), `Intelligence/Insights/Detectors/InventoryShortage.php`, `Derived/ThresholdPosition.php`. "1 more papers" in `Providers/Legal/AdvisorPacks.php`.
6. `DeliverScheduledReports::notify()` writes its notice itself, with a type the catalogue does not hold, so nobody can turn it off.
7. The control tower says that cases are not recorded (`cases_open`, R4.19) although the register of cases exists.
8. A page opened by a link to an entity outside the selected companies shows another entity and does not say so (`entityToShow`), if it still does.
9. Done by u1.
10. `LegalCodeNeverReachesOdooTest::the_centre_has_added_no_dataset_to_the_mirror` allows no mirrored table younger than the centre and three were asked for by R11.7 and R11.19: name the three with their reason, demand that an account can do without each and that no code of the centre reads them. The guard gets sharper, never weaker. The same file names `GenerateCapabilityDoc.php`.
11. On the phone two classes `ActSheet`, two `AskSheet`, two functions `placeName` do the same work: one of each.
12. Done by u1.
13. `MonitoringRunController::restatements()` takes `jurisdiction_id` and ignores it. `Tower/CoverageByKind::companyKinds` says no rule can read the kind of company, and rules of kind `entity_form` name forms now. `FinancialEngineTest::ENGINE` still lets three folders of `Domain/Legal` add money in SQL, which nothing there needs any more: take them out.
Rows: none of your own; name in the report the rows a defect belonged to. Leave out what d1 to d4, j2, j3, u1, n2, t1, k2, pages or v1 are building (their briefs are in `$S/briefs`).
