# wide: all the companies somebody may open, in one list

All five gaps are closed (S31.4, S22.15, S31.9, S1.9, S31.13). **No test was run and nobody has looked at a rendered page.** Last commit `7934a53b`, the merge with the shared branch as it stood at `f28e6fc6`.

## What was built
- **All companies in one list (S31.4, S22.15).** 13 lists answer over several companies: papers, letters, filings, risks, cases, agreements, registers, what is asked there, tax registrations, tax ledger, engagements, rooms, duties. They go through `ListAcross.php` and `NamedEntities.php`, which asks for `reports.view_combined` a second time. Each line names its company and opens under it, each company keeps its own counts, nothing is added up. 13 pages of the web and 14 screens of the phone offer it; every other page of one company tells whoever may read several, in the chooser, that it reads one at a time. Papers and letters are searched by their words over all of them.
- **Registers (S31.9)** and what is asked there follow country and activity; a register is narrowed by its states and up to three of its closed lists that describe no person. On the web this stands in the address.
- **Legal form (S1.9)** for the list of companies, the overview of duties and every list over several companies.
- **The phone's list of companies (S31.13):** place, number, books and standing; found by name, number, country and form.

## Decided where the brief left it open
- A number nobody has and a stranger's number refuse the whole question in the same words (422). The list is not shown without it.
- The legal form chooses which companies a list is of, so a page of one company does not offer it.
- What names no country or activity is left out by such a choice, and the page says so.
- Without `reports.view_combined` the list of companies holds those of the books chosen at the top, on both clients.
- The tax ledger over all companies is read as it stands today, also where a later day was chosen, and says so.

## Not built
Nothing of the brief is open. On purpose one company at a time, and said on the page: exposure, risk grid, forecast, comparison with the books, payments, whether an area applies, what falls due, what nobody recorded.

## An existing test I changed because the owner's words contradict it
`legalView.test.mjs` excused the phone from the list of companies ("the handset opens one company at a time") and held that it had none. The owner's sentence is "Country & Jurisdiction Filter" (R35.8, gap S31.13). The excuse and its test (`a page excused from the handset has no list there to narrow`) are gone, the phone's list is held like the others, and the legal form is compared too.

## Written or changed and never run
`backend/tests/Feature/Legal/LegalEntityIsolationTest.php` (two new tests; it now reads validation in private methods too), `backend/resources/js/lib/legalView.test.mjs`. No test holds the legal form or the choices of a register on the server.

## Checked on the merged tree, and not checked
Checked: migrations on `pd_wide`, `php -l` and `pint` on my 28 PHP files, `vuecheck`, `dart analyze lib test`, words in both languages, rows and gaps files; 814 legal addresses are all in `docs/openapi.json`. By hand over three invented companies, rolled back: all 13 lists as a reader of two, without the permission, and beside a stranger's number; both searches by a word; the legal form. Not checked: any test, a web build, a running app, a real phone, dark or Arabic pages by eye.

## Shared files touched
`routes/api.php`, `GenerateOpenApi.php`, `CapabilityRegister.php`, 16 controllers of the center, `api/endpoints.js`, `i18n/{en,ar}.js`, `stores/filters.js`, `DateFilterSheet.vue`, `LegalPage.vue`, `useLegalScope.js`, `useLegalList.js`; on the phone `strings.dart`, `repositories.dart` and seven repositories beside it, `choice_menu.dart`, `legal_scope.dart`, `legal_page.dart`, `legal_view.dart`, `of_entity.dart`, `paper_pieces.dart`, `entities_screen.dart`.

## Seen outside my piece (measured, not run)
`legal_shared_parts_test.dart` should fail: `_Change` in `change_screen.dart` has 531 lines and `_Source` in `source_screen.dart` 555, of 520 allowed.
