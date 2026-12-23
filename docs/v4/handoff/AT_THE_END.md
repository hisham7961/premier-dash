# What is run at the end of V4, and in which order

Nothing below was run while V4 was built, by the owner's word of 22 December: build first, then one full round. A row of the matrix whose test has not passed is `implemented`, never `tested`.

## Before the first test
- `backend/.env` without `TEST_SCHEMA_KEPT`. `docs/openapi.json` written anew before the phone's tests (they hold the client against it). `DataRoomCopiesTest` and `StampedPdfTest` need the browser and `pdftotext`; both are here.
- Many tests were written and never run, and some contain faults of their own: a rule key without a dot; a query of `LegalObligation` inside the scope of an entity (`withoutLegalEntityScope()`); a list of the keys of an answer that has grown; the order of keys
  out of `jsonb` (compare with `assertEquals`); a rule put in force on a text without `verification_state` `human_verified` and a comparison that names the official place (the database refuses it). A fault of the test is corrected so that it still asks the same; none is weakened.

## The order
1. The classes named by the pieces, piece by piece (each file of `reports/` and `left/` ends with its list). The ones to begin with, because others rest on them:
   - accounts: `AccountCarriedOverTest`, `AuthorizedHostTest`, `FirstReadingOfASecondAccountTest`, `AccountHealthTest` (one case of `HostApprovalTest` and two of `MultiConnectionScheduleTest` ask for something else now)
   - law: `ComparedTextsTest`, `PlaceSwitchedOffTest`, `SourcesLookedForTest`, `SourceReadOnRequestTest`
   - p1: the 23 files of its report (`CommercialQuantityTest::a_line_an_older_odoo_said_nothing_about_is_counted` wants an estimate now)
   - tax permissions, closing, liabilities: `Access/{CompanyAuthority,TaxDoors,TaxGrantsByCompany,TaxPermissionMapping}Test`, `Legal/{TaxSetUpWaits,FilingPreparers,ClosingDuties,TaxLiabilityStays,EarlierRegistrations,ClosingSignOff,ClosingPackage}Test`
   - doors: `LegalEntityIsolationTest`, `ModuleIsolationTest`, `ApprovalContractTest`, every class `docs/V4_ISOLATION_MATRIX.md` names through `scripts/isolation-gate.sh`, and every class of `docs/v4/SECURITY_TEST_MATRIX.md`
   - the lead's own: `EntityRestoreTest`, `BankOpeningTest`, `FinancialReconciliationTest`, `GivenWorkNoticesTest`, `EscalationTest`, `WordsOfCodesTest`
2. The whole of the server in eight parts, `npm test`, `flutter test`, `scripts/isolation-gate.sh` with `DB_DATABASE` set to a database that may be emptied, then the same through `ci.yml` by `workflow_dispatch`.
3. The chain of migrations down to V3 and up again, once (R2.20, R18.23).
4. Timings (`tools/bench/legal-cases.php` and its neighbours): business pages beside a full legal evaluation is R33.16; write the result into the row.
5. Every page once, Arabic and English, light and dark, desktop and phone, with the tour (`reports/q3.md`); as an adviser with `tools/v4/lead/press.mjs` and `adviser-pages.json`.
6. What fails is corrected and what it touches is run again. No second full round, except the last state in CI.

## Things to know when joining or testing
- Whoever adds an address about tax puts it into `TaxDoorsTest::AT_THE_DOOR`. `NothingKeptOutlivesAccessTest` holds the lists of addresses and of tables with links, and fails for a new one until somebody says how it closes. `OneAssistantTest` names every class that writes to a model.
- A page test that opens the products or industries page answers `/legal/product-priorities`.
- Whoever changes a case of the evaluation corpus runs `premier:ai-corpus`; a run takes 400 cases at most.
- A demonstration database made before `2027_04_06_090000` shows every invoiced quantity as an estimate until it is seeded afresh. The demonstration world keeps one rule in force on an uncompared text on purpose (`tools/screens/demo/sections/h1.php`).
- The choice of a column's meaning is `3691c6c9` together with `54747374`: both or neither.
- R27.4, R30.3 and R27.23 differ from the letter of the text on purpose, and their evidence says how.

## Upgrade, as the documents have to say it (`docs/UPGRADE.md`, `docs/v4/DEPLOYMENT_AND_ROLLBACK.md`)
`php artisan migrate`; the extensions `btree_gist` and `pg_trgm`; `AUDIT_SEAL_KEY` kept with `APP_KEY`; a worker for the queue `legal`; the larger fastcgi buffers of `infrastructure/nginx/premier.conf` (advice travels in a header); one restart of the workers;
`premier:evaluate-obligations` once; the invoice lines read again (`docs/UPGRADE.md` §5); the permissions of tax given out ("Who may do what with tax").

## Papers that wait for the tests
`docs/v4/handoff/left/file-matrix.patch` corrects `docs/v4/FILING_VALIDATION_MATRIX.md` once the filing tests have passed (`git apply`).
