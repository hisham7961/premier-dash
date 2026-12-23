# center: finding things, opening amounts, and a budget for legal costs

All eight gaps are closed (S1.5, S1.10, S31.1, S31.11, S31.12, S31.15, S31.16, S31.17). **No test was run and nobody has looked at a rendered screen.** Last commit `be6b74fb`; `wt/int` holds it already. Checked on the merged tree: migrations on `pd_center`, `vuecheck.mjs`, `dart analyze` over the phone's screens, models, data, state and words, the search, the amounts and the budget called once with `tinker`, 43 web pages that stand on what I changed opened by a script while loading, refused, switched off, offline and failing. `php -l` and `pint` were clean before the last merge, and I changed no PHP after it.

## What was built
- **One search (S31.1).** It finds every kind of record that has a name and a page, 44 kinds for an owner, a few of each, on the web and the phone. Each kind is asked through its own scope and permission. A kind whose page is closed to the reader is neither asked nor named; one that is open but keeps its words back is said not to have been searched. What is called by the words stands before what only holds them.
- **Pages by name (S31.11).** In the same box, before the records, in Arabic and English whichever is being read, and only pages the reader may open.
- **What an amount is made of (S1.5).** Under each company's amount on the tower (recorded and estimated tax, penalties imposed and possible, legal costs) open its latest twelve parts, each with its duties, tax lines, rule versions and papers. The other parts are counted.
- **A budget for legal and compliance costs (S1.10, S31.15).** Set for a company and a year on the page of legal costs, on both clients, and measured by the budget engine there was. Spent comes from the books only. Expected comes from the register and is never added to it.
- **Reports (S31.12).** Duties, filings, cases, rules and licences lead to the report about them, for the company being read.
- **The menu (S31.16, S31.17).** The one entry has the owner's name in both languages. It is there for whoever may open any page of the center and leads to the first that is theirs, so whoever keeps only the tax settings gets to them.

## Decided where the brief left it open
- Somebody with only `admin.view` and `admin.manage_settings` is not offered the entry: the tax page asks for `finance.view`, `finance.view_tax` and `tax.view_registrations` and would refuse them.
- "No accounts were given, so what was spent is not known" now stands for every kind of expense an owner sorts by hand, not a nought for the others.
- A link to a report brings the company being read into view first, on this tab only.

## For the owner
The budget says nothing of what was spent until accounts of the books are given to the new kind of expense, "Legal and compliance costs", in the web application (Account categories, `/admin/accounts`); the phone says so. Setting a budget takes `targets.manage`.

## Not built
Nothing of the brief is open. Not searched, because they have no name or no page of their own: officer runs, single guardrail decisions, account recoveries, compliance controls, advice reviews and requests. What was invented for practice is left out on purpose. A form, layout or taxonomy that is found opens the page of filings on the phone, because setting them up stays on the web. Not checked: a running app, a real phone, a web build, the menu with the longer name by eye.

## Tests that demanded something else
- `navigation_test.dart`: the entry is called "Legal & Compliance Center" ("قسم رئيسي واحد ومستقل في القائمة الرئيسية للنظام باسم: Legal & Compliance Center").
- `LegalSearchTest` ("بحث موحد داخل المركز القانوني"): the kinds of the center's own box, first the six there were; `legal_related_party` among those not searched; an adviser is not even mentioned. `SearchIndexCoverageTest` reads six more files. `LegalEntityIsolationTest` offers the new addresses an amount.

## Written or changed and never run
- Server: `Feature/Legal/{SearchOfEveryRecord,LegalSearch,LegalEntityIsolation,WhatAnAmountIsMadeOf}Test`, `Feature/Budgeting/LegalCostBudgetTest`, `Architecture/SearchIndexCoverageTest`.
- Web: `lib/{pagesByName,legalModules}.test.mjs`, `components/legal/reportLink.test.mjs`, `pages/legal/compliancePages.test.mjs`. Phone: `{search,legal_frame,navigation,budgets}_test.dart`.

## Shared files touched
`routes/api.php`, `GenerateOpenApi.php`, `LegalServiceProvider.php`, `lang/{en,ar}/{legal,legal_rules,legal_tower}.php`, `Budgeting/{BudgetProgress,BudgetSubject}.php`, `Business/{ExpenseCategory,ExpenseClassification,GlobalSearch}.php`, `BudgetVariance.php`, `BudgetDetector.php`, `BudgetView.php`, `StatusLabels.php`, `Legal/{ControlTower,RecordPage}.php`, `CapabilityRegister.php`, `LegalCostLedger.php`, `Happening.php`, `PenaltyExposure.php`, `RuleOutcome.php`, `Tower/{PenaltiesInScope,TaxInScope}.php`, `{OutwardRecords,RecordNames}.php`; web `api/endpoints.js`, `i18n/{en,ar,index}.js`, `{SearchBox,SideNav,TopBar}.vue`, `LegalNav.vue`, `LegalNavSheet.vue`, `legalModules.js`, `useLegalScope.js`, `BudgetsPage.vue`, `AccountCategoriesPage.vue`; phone `strings.dart`, `repositories.dart`, `app_state.dart`, `{shell,search,budgets}_screen.dart`, `legal/{legal_modules,legal_links,legal_records}.dart`; `docs/v3/{BUDGETS,EXPENSE_CENTER}.md`.

## Seen outside my piece (read or asked by script, not run)
- `ReleaseBeforeTest` should fail: `ProofIsOpenToWhoeverNamesIt` (`76d11aa4`) stands before the addresses of the center and is on none of its lists. `companyChips.test.mjs` should fail: `ReconciliationPage.vue` line 357 hides the choice of companies itself (`092d0a70`), though no page under `/admin` shows it.
- `LegalCostController::show` says "no verified company link" also where verified companies keep books in different currencies. Revenue kinds without accounts still read as a measured nought. The insight about budgets leads to `/targets`, not `/budgets`. Both clients set goals for three sales figures and the budget for legal costs; the other budgets the server takes have no form.
