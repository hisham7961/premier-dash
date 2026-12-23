1. `wt/int` holds my branch up to its last commit `be6b74fb` (`ca252cea`); there is nothing more to join. `fc55a54d` belongs to it: without it `release_before_test.dart` is red.
2. Nothing has to be generated for me: `docs/openapi.json` and `i18n/locale-keys.json` hold my two addresses and my words. The one migration, `2027_04_04_090000`, only adds indexes for the search.
3. A kind of record that gets a page from here on belongs in the search: an entry in `app/Domain/Legal/Workspace/Search/`, a name under `search.groups` in both languages of both clients, and a record in `SearchOfEveryRecordTest`, which fails without one. `papers` did so for contract drafts and templates (`cc23167e`).
4. Run the 14 test files named in `reports/center.md`. Beside them, because I changed what they rest on: `Feature/Budgeting/*`, `ExpenseCategoryAdminTest`, `ExpenseCategoryLabelTest`, `Unit/Business/ExpenseClassificationTest`, `RuleOutcomeTest`.
5. `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md` line 14 still calls the menu entry "Legal & Compliance"; it is "Legal & Compliance Center" now. The remark [S31.17] in the matrix goes with my rows.
6. Red over others' work until somebody mends it: `ReleaseBeforeTest` and `companyChips.test.mjs`, both at the end of my report.
7. Nobody has looked at the search with its pages, the parts of an amount, the budget, or the menu with its longer name.
8. Three merges made with `git merge --no-edit` (`66db40b1`, `9075b25b`, `be6b74fb`) do not end with the two lines of `attribution.txt`; my other commits do. All are joined, so I left them.
