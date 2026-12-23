# add: entering a company, records from a file, a copy without some words, on the phone (R35.21, my half)

Everything of the brief stands on the phone. **No test was run.** Last commit `42abcab1`, tree clean, shared branch taken in up to `54fd0977`. R35.21 is `partial` because writing the law on the phone (`lawphone`, not begun) is still open; `run`'s settings and policy form are in.
Checked: `dart analyze lib test` finds nothing, `dart format` changes nothing, 728 web files compile (vuecheck), `php -l` and pint on my six PHP files, no key twice or missing in `strings.dart`, `record.py --check`. Not checked: a running app, a real phone, any page by eye.

## What was built (`mobile/lib/ui/screens/legal/`)
- **Entering a company** (`onboarding_screen.dart`, `onboarding_steps_screen.dart`): those begun, beginning one with who it might already be shown first, each part with what it lacks, putting a part off, taking it up again, finishing. It is an entry of the navigation. It writes with the forms of the company's own page.
- **Records, duties, evidence from a file** (`entity_file_screen.dart`, `entity_file_pieces.dart`): each row as the record it would become, what is wrong by line, taken in whole or not at all. **A company's books** from a file: `company_books.dart`.
- **A copy without some words** (`redacted_copy_screen.dart`, `core/redaction.dart`): held or typed, marked wherever they stand, what is left read once more, then the copy.
- The page document names these screens and lost two reasons under "Only on the web".

## Changed on the server and the web, although the brief calls them finished
- **Choosing a column's meaning** was on neither client, and the phone cannot do it alone because the file is filed as it came. The server takes `columns[<letter>]` and answers which columns it asks about; both clients ask. Commits `3691c6c9` and `54747374` (to drop it, revert both). No address, no migration.
- `lib/redaction.js`: a passage with a hyphen could not be taken out on the web (`096fdb0a`).

## On purpose
- What is left of a redacted paper is read on a page of its own, where the web has a tick box.
- The books keep asking for headings as they are named: the web has no choice of columns there either.
- Nobody from outside meets these screens. The books alone open to an adviser who may see money, as the server has it.

## Written and never run
- `mobile/test/`: `legal_{onboarding,entity_file,books,redacted_copy}_test`, `redaction_test` (new); `legal_{company_forms,entities,links,outsider}_test`, `legal_company.dart` (changed).
- `backend/resources/js/pages/legal/entityFilePage.test.mjs` (new), `lib/redaction.test.mjs`, `backend/tests/Feature/Legal/RecordsFromFileTest.php` (changed).

## Shared files touched
- Phone: `strings.dart`, `act_sheet.dart` (`UnderWay`), `choosing.dart`, `approval_sheet.dart`, `company_{forms,links,part_screen,pieces,words}.dart`, `entities_screen.dart`, `add_duty.dart`, `document_{screen,file}.dart`, `legal_{links,modules,records,scope}.dart`, `company_repository.dart`, `papers_repository.dart`. Web: `i18n/{en,ar}.js`. Server: `GenerateOpenApi.php`, `lang/{en,ar}/legal_intake.php`.
- With `acts`: `legal_modules.dart` (mine: `onboarding` in the list and out of `legalWebOnly`) and the page document (acts: section 18, "Not on the phone yet"; mine: sections 5 and 28, four rows, two reasons). Joined without conflict.

## Seen outside my piece (read, not run)
- Web, books from a file: a refusal of the malware scan is said twice under the box. `ScanUploads.php` puts it in `details` and `errors`, and `refusedFields` in `lib/refusals.js` joins both.
- An adviser with `finance.view` is offered the months of the books on both clients, and `AdviserDoors` opens neither `books.months` nor `books.entries.index`: a refusal stands in the middle of the page.
- `legal_shared_parts_test` should fail: `_Change` (`change_screen.dart`, 527 lines) and `_Source` (`source_screen.dart`, 555) are longer than its 520.
- `parityDocument.test.mjs` should fail until the document drops `tax` and `settings` from "Only on the web" and names `/legal/inbox/everybody`. "Writing a policy" is on the phone now too.
- `OnboardingList.vue` says "Started by , last touched on" where nobody is recorded as having begun it.
