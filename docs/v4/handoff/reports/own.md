# own: a company that is not on Odoo is a whole company
All four gaps are closed (S1.2, S1.3, S31.2, S31.5). The assistant's half of S1.2 and S31.5 is `v1`'s. **No test was run and nobody has looked at a rendered screen.** Last commit `5608215f`. Checked on the merged tree: migrations on `pd_own`, `php -l` and `pint` on my 233 PHP files, `vuecheck.mjs`, `dart analyze` on my 41 phone files, words in both languages, and the real routes over an invented company in a transaction that was taken back: most addresses that are read, and typing, reversing, closing, filing, paying, the officer, the regular looks.
## What was built
- **Doors (S1.2, S31.5).** `ReportSubjects.php` says whom a report can be about. A file by hand, from the queue and on a schedule asks it, a worker puts back exactly the entities that were asked about, and a policy on such an entity holds its files. A report of the business stays refused.
- **The figures' door (S1.3).** Own entries are a second source behind `DerivedFigures`: limits, rules on turnover, tax on profit, the company's page. Each figure names its source, its days and the months it is short of. What an entry cannot say has a sentence of its own.
- **One entry (S1.3).** Typed with a paper or the words it rests on, reversed by a second one, never changed (the database holds to it). A month in which nothing was booked can be said to be one. Web and phone.
- **Return, payment, closing, checks (S31.2).** Over own books on both clients, with profit and loss, balance sheet and trial balance. Officer, looks, notices, calendar, tower, search, specialists' review and the audit over the years know them, and pages speak of Odoo only where Odoo was read.
## Decided where the brief left it open
- Own entries are read only where no company on Odoo is verified as the entity's; with one, Odoo alone is read and the answer says so. A record stays with the books it was made over. Turnover is all their income, as an estimate.
- A month is covered by an entry or by somebody's word. Short of a month, a sum is "this much or more", and no tax on profit, profit and loss or balance sheet is drawn.
- Tax on sales, tax withheld and a cash flow statement are not worked out from entries. A return takes them from its papers, typed, and says so. In the tower such a company is named as left out of the tax, with the reason.
- An approved close refuses entries, reversals, files and words dated in it until it is opened again. Months without entries hold it and may be accepted as missing by two approvers; books with no entry at all may not.
- A part in a closing given for one company does not reach own books. The page of people says so.
## Not built
Nothing of the brief is open. These read Odoo alone and say so: the tax reports of the report centre, the simulator's figures before and after, a budget for legal costs. Payments and invoices offered as evidence of a duty come from Odoo; a paper is given instead.
## A test that demanded the opposite
`FilingRegisterTest`: `an_entity_with_no_books_of_its_own_has_nothing_to_file_here` is now `an_entity_that_is_not_on_odoo_files_from_its_own_books`, after "extend for non-Odoo legal companies".
## Written or changed and never run
`tests/Feature/Legal/{ReportsOfAnEntityWithoutACompany,FiguresOutOfOwnEntries,TypedEntries,ClosingOwnBooks,TaxAndStatementsOfOwnBooks}Test.php` (new), `{FilingRegister,LegalEntityIsolation,ThresholdPosition}Test.php` beside them, `tests/Unit/Legal/FilingBuildingTest.php`, `tests/Architecture/{ActsOnTheTrailAreNamed,BooksOfTwoAccountsAreKeptApart,EveryTableIsIsolated}Test.php`, `i18n.test.mjs`, `thresholds.test.mjs`. `tests/Support/ClosesBooks.php` changed for `Closing{BankStatement,Duties,Package}Test`, `RightOfOneCompanyTest` and `PreparesFilings`. No phone test covers the new screens.
## Shared files touched
- Access and reports: `LegalEntityContext`, `CompanyAuthority`, `CompanyScope`, `FoundByGrant`, `RecordSource`, `ReportCatalogue`, `ReportController`, `Statement`, `CalculationArtifacts`, `GuardedRequest`, `Attachments`.
- The centre: the files of closing, filings, the tax ledger, monitoring, the historical audit, the calendar, search, the officer and fines; `Ai/Executives/*`, `LegalTaxDueTool`, `TaxesOwed`, `LegalSimulation`, `Capabilities/*`, `WhatIsThere`, `LegalTaxRegistrationController`, `DistributionScenario`.
- `routes/api.php`, `GenerateOpenApi.php`, `lang/*/{legal,legal_books,legal_modules,monitoring,officer,executives}.php`, `api/endpoints.js`, `stores/filters.js`, `i18n/{en,ar}.js`, `strings.dart`, `legal_scope.dart`, `legal_page.dart`, both READMEs for legal screens, `docs/{UPGRADE,V4_ISOLATION_MATRIX,LEGAL_CAPABILITIES}.md`.
## Seen outside my piece
- Mended (`16b34d17`): since `1be903fa` every file of a return on an authority's form answered 500, because the place where a form was published was read as a day.
- `PastOperations.php`: trying a policy on past days reads files and closes by company only, so for an entity without one it finds none. Closed to me. The live guard works.
- `legal_shared_parts_test` should fail: `ProductFileActs` has 526 lines of 520. `premier:coverage-doc --check` fails: the row on how a profit is divided is missing.
