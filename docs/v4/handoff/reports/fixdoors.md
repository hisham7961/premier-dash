# fixdoors: work follows what it is about, and own books open like the books of a company on Odoo

Branch `wt/fixdoors`, last commit `0aa43ed5`, with `wt/proof` up to `16e1a6fd` and the shared branch at `2f361f24` taken in.

## What was built
- **One question about a piece of work**: may this person open what it is about (`Legal/Work/WorkIsAbout`, `OpenChecks`). Everybody's work, the inbox, the task list, the search, the calendar, the control tower, the page of a duty, names of records and notices of given work ask it.
- Work about a letter somebody does not reach is not listed for them. A review in an area that asks for more than the centre, what a check of the books found and what an adviser was asked stand with kind, day and holder, and say that their words are withheld.
- **The same question about whoever is given the work**: at the first giving, when it is handed on, and in the list of people offered. `GET /legal/tasks/people` takes `task`, `letter` and `area`; web and phone send them.
- **Own books of an entity without a company on Odoo**: income by month opens with `finance.view`. Expenses, the net, single entries, the checks of the books and typing or taking in entries ask for what `profit_and_loss` and `general_ledger` ask for. The answers say which permission is missing, and both clients show it.
- `docs/UPGRADE.md` says whom this reaches; `docs/v4/ISOLATION_AND_PERMISSIONS.md` has a paragraph for each half.

## Tests
- New: `Legal/WorkFollowsWhatItIsAboutTest` (4), and one test in `Legal/TypedEntriesTest`. Both passed.
- Passed after the last merge: OwnBooks, FiguresOutOfOwnEntries, ReportsOfAnEntityWithoutACompany, IntercompanyLedgers, TaxAndStatementsOfOwnBooks, ClosingOwnBooks, GivenWorkNotices, LegalInbox, LegalControllersAreThin, ModuleBoundary.
- Passed before it: TaskBoard, WhoCanBeGivenWork, LegalCalendar, AdviserReviews, SearchOfEveryRecord, ControlTower, CorrespondenceWork, ModuleIsolation, LegalEntityScopeOptOut, TypedEntries, and of LegalEntityIsolation the one test about numbers in a question.
- Web: seven test files and all 802 components. Phone: letters, books, company life, duties, compliance.

## Not built or not checked
- No page was opened in a browser or on a handset, in either language.
- The notices of a compliance review, a finding or an adviser's question have no test of their own; neither do the control tower and the page of a duty for such work.
- The rest of LegalEntityIsolationTest was not run, nor any whole suite.
- Work given out earlier is not taken from anybody; it stays with its holder, without its words where they may not open it.

## Shared files touched
`routes/api.php` (a comment), `i18n/en.js`, `i18n/ar.js`, `strings.dart`, `ProblemWords.php`, `Models/Task.php`, `AuditServiceProvider`, `Legal/LegalEntityIsolationTest`, `Support/RecordsALegalEntity`.

## Outside this piece, failing at the start point as well
- `Legal/BooksAuditApiTest::a_file_is_refused_once_what_it_relied_on_is_taken_away`
- `Legal/Modules/ModulePagesTest`: `every_closed_list_a_page_offers_comes_with_its_words` and `a_registration_is_called_by_its_name_and_past_its_date_reads_as_lapsed`
- `mobile/test/legal_inbox_test.dart`: two tests that count icons
