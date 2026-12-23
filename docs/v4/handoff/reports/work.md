# work: notices, work given to people, and closing

All seven gaps are closed (S11.3, S11.9, S22.1, S22.2, S22.9, S22.13, S31.10) on the server, the web and the phone. **No test was run and nobody has looked at a rendered screen.** Last commit `fb706f29`, the fifth merge of the shared branch. Checked on that tree: migrations on `pd_work`, `php -l`, `pint` on my files, `vuecheck.mjs`, `dart analyze lib test`, both hand-in files, and the repository's guards by their reading helpers. The acts below were also asked of the server through their addresses, over filled data that was rolled back. That is no substitute for the tests.

## What was built
- **A last day reaches people (S22.1, S22.2).** A date of a register is told to whoever was let into the entity, also where it is on no Odoo company. When nobody answers it climbs to those who can act. Every unanswered notice is looked at, however many there are.
- **After the day (S22.13).** What is still open is asked about the morning after, weekly for a month, then every thirty days until it is closed, first of whoever has it. Whoever is given a duty or a task, or is asked to step in, is told within the hour.
- **Work is given on (S22.9, S31.10).** The page of every record says who has the work about it, and whoever gives work out hands it to somebody else there. A review asked for shows by whom, by when and whether it was done. "Everybody's work" is the second page of the inbox.
- **The bank beside the books (S11.3).** A closing shows what the bank states beside what the books say, month by month, with the difference. An open finding of the audit's bank check holds the step and the approval until it is explained or two approvers accept it. The package carries the table.
- **What a closing asks for (S11.9).** A colleague asked by name has it on their list and in the calendar, is told, and answers it themselves. An adviser's question names its period or is tied to it, and holds the approval until it is answered.

## Decided where the brief left it open
- Closing: a step ticked before the bank spoke against it stays ticked and is shown as contradicted. Books without statements in Odoo say so and hold nothing. An explanation in the audit's register releases no closing, because whoever answers one has prepared it. Own books have no bank check, and closings signed earlier keep their picture without the table.
- Notices: what ran out over a year ago and was never asked about is not raised now. Taking a notice on answers that question and not the next. "Given" looks back seven days, and climbs only for a request to step in and for work without a day.
- Work: an adviser's own review is handed to nobody. Finished work is the latest 500, and the page says when it was cut. A second review is refused while one is open. Work of somebody whose account is closed is marked.
- Asking: whoever reviews or approved a period is asked for nothing in it. Whoever answers has prepared it and is told so first. The business takes back only its own tie, and the end of an engagement releases the closing.

## Not built
Nothing of the brief is open. Not checked: a running app, a real phone, a web build, dark or Arabic pages by eye, `premier:openapi`. Everybody's work and handing on have tests on the server and none for their pages.

## Tests that demanded what the owner's words contradict
- `DueAlertsTest`: `a_renewed_permit_and_a_link_nobody_verified_raise_nothing` held the silence of S22.1 ("دعم تنبيهات داخل النظام ... والمتابعة حتى إغلاق الالتزام"). Now `a_renewed_permit_raises_nothing` and `the_dates_of_an_entity_without_a_confirmed_company_reach_whoever_was_let_into_it`.
- `BooksAuditEngineTest` (the seven checks of a close) and `FinancialStatementsTest` (no statement was compared) held a closing without the bank's record ("Bank Reconciliation"). Both demand it now, under longer names.

## Written or changed and never run (21)
Server, `Feature/Legal`: `Closing{BankStatement,InformationAsked,Package}Test`, `GivenWorkNoticesTest`, `LegalEntityIsolationTest` (one line), `LegalInboxTest`, `LegalNoticesTest`, `RecordedTaxTest`, `Modules/{DueAlerts,Requirements}Test`. Elsewhere: `Architecture/{ActsOnTheTrailAreNamed,RecordPages}Test`, `Access/RouteGroupPermissionTest`, `Intelligence/Audit/BooksAuditEngineTest`, `Notifications/NoticeEscalationTest`, `Reporting/FinancialStatementsTest`. Web: `closingPages.test.mjs`, `notificationsPage.test.mjs`. Phone: `legal_closing.dart`, `legal_closing_test.dart`, `notices_test.dart`.

## Shared files touched
Server: `Task`, `TaskScope`, `TaskBoard`, `RecordPage`, `LegalObligation`, `ObligationDesk`, `ProblemWords`, `CapabilityRegister`, `CalendarView`, `EntityBooks`, `AdviceRequests`, `AdviceView`, `AdviserPortalController`, the controllers of every kind of work, `Notification{Dispatcher,Types,ServiceProvider,Controller}`, `Candidate`, `CentreNotices`, `DatedNotices`, `BooksAudit`, `LiquidityJournals`, `GenerateOpenApi`, `routes/{api,console}.php`, `lang/*/{monitoring,legal_advisers,legal_tower}.php`, `LIMITS.md`, `NOTIFICATIONS.md`. Clients: `router.js`, `endpoints.js`, `i18n/{en,ar}.js`, `useNamedEntity.js`, `NoticeRow.vue`, `strings.dart`, `of_entity.dart`, `legal_{links,records}.dart`, `notice_pieces.dart`, the pages of every kind of work. Demo: `sections/{a1,j1}.php`.

## Defects
- Mine, found by asking the addresses and mended: tying an adviser's question to a closing always answered 404 (`ef972de8`), and two of my tests read the wrong place (`6e24d870`, `65b3f6c4`).
- Outside my piece: `EveryTableIsIsolatedTest` should fail, because `UpgradeInstallation.php` counts `legal_obligations` around the scope since `2b52d576` and is not on its list.
- Outside my piece: over the stand-in rows of `LegalEntityIsolationTest` five addresses answer 500 (an executive review, tax registrations, presences, a kept tax working, a filing). The rows are thinner than what the engines write, so this shows no defect of the product, but the walk that compares what a stranger is told compares two equal errors there.
