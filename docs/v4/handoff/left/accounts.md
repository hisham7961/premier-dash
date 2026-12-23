1. Join `wt/accounts` at `b33eac17`. The shared branch lacks `cdb9193a` (one place for the age of figures) and the four commits after `84a15fe5`: a company's name as a token in `DataQualityTool`, a notice that opens its page on the phone, one spelling of the platform's name, one test. `git merge-tree` finds no conflict in my files with any other branch.
2. An upgrade needs the migrations `2027_04_07_090000` and `2027_04_07_091000`; both only add to the tables, and the second also takes back a health that demonstration data had given. `docs/UPGRADE.md` section 5 says what they do to an account that is being read.
3. Restart the workers once with the upgrade, because the old code kept the list of hosts. After that a change of hosts needs no restart.
4. Nothing to regenerate for me: `docs/openapi.json` and `locale-keys.json` of `f28e6fc6` hold my descriptions and keys. No address, no permission and no setting was added.
5. Run first: `AccountCarriedOverTest`, `AuthorizedHostTest`, `FirstReadingOfASecondAccountTest`, `AccountHealthTest`, then the other files named in `reports/accounts.md`. What I wrote in them has never run, so expect some of it to need correcting.
6. Three existing tests demand something else now, each with the owner's sentence in the report: one in `HostApprovalTest`, two in `MultiConnectionScheduleTest`.
7. Record `rows/accounts.json` (R31.14 back to `implemented`) and `rows/accounts.gaps.json` (13 closed).
8. Nobody has looked at the phone's two new pages (synchronisation and comparison of one account) nor at the banners of the main pages with two accounts.
9. Open outside my piece: a figure over two accounts counts as measured as soon as one was read (`FinanceMetrics::neverSynced`), and the phone's findings open only pages about accounts.
