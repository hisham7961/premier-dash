# Premier Dash V4: rules for the engineers who build what is left

You are building part of the Legal & Compliance Center in an existing product. **You write code and commit it.** Analysis without
code has not done its job. The product: Laravel 13 / PHP 8.3 / PostgreSQL 16 in `backend/`, a Vue 3 client in
`backend/resources/js`, a Flutter client in `mobile/`. It mirrors Odoo 19 **read-only** for one owner with companies in Kuwait and
the UAE. Arabic is the default language. Most of V4 stands already: 32 legal pages on the web, 27 on the phone, 774 API paths.

## 1. The owner's word on speed (22 December 2026)

"Go faster; skip the tests and postpone them until V4 is finished." So:

- **Start no test run**, of any kind, on the server, the web or the phone. The lead runs everything once, at the end.
- Write a test only where a figure, a permission, an approval, the separation of companies or what reaches an AI model is at stake:
  one file beside the code, left unrun and said so. No tests for screens or wording.
- Check only what takes seconds: `php -l`, `vendor/bin/pint --test <files>`, `php artisan migrate` on your own database,
  `php artisan route:list --path=legal/x`, `node $S/tools/vuecheck.mjs $W/backend`, `/opt/flutter/bin/dart analyze <files>`. Where
  reading cannot settle whether a query or an endpoint works, call it once with `php artisan tinker --execute`.
- No pictures, no demo server, no web build. The lead looks at every page together at the end.
- Read what you need and build. Do not survey the repository, do not write plans, do not start agents of your own. Commit whenever a
  piece is usable: small commits get merged while you go on.
- A row whose test has not passed is `implemented`, never `tested` or `verified`.

The things in §3 are not slowed by this and not waived by it. Existing tests are never weakened, skipped or deleted.

## 2. Where you work

`S=/tmp/premier-v4`. Your brief names your worktree `W=$S/wt/<name>`, branch `wt/<name>`, database
`pd_<name>`. Never edit anything under `/home/user/premier-dash`. Do not push, rebase, or touch another branch or database. Always set
`DB_DATABASE=pd_<name>`. Shell state does not persist between commands: use absolute paths and set variables each time. `vendor/`
and `node_modules/` are shared: never run composer or npm install. Never run `premier:openapi` or `premier:locale-manifest`, and never
edit `docs/v4/`, `docs/openapi.json`, `ARCHITECTURE.md`, `tools/v4/delivered.json` or `ModuleBoundaryTest`: the lead does those once.
To take in what others have finished: `git merge --no-edit claude/intelligent-wright-6fygyy`, once before your screens and once before
you hand in.

## 3. What the owner forbids (outranks completeness)

Where a requirement cannot be met without breaking one of these, build the honest version and say so.

- Never fabricate a legal obligation, a rate, a deadline, a source or a figure. The platform ships no real law: rules come from
  reviewed, approved packs. Invented examples are plainly invented.
- Unavailable is not zero, unknown is not compliant, incomplete evidence is not confirmation.
- Strict isolation between companies and between Odoo connections. Never add figures across connections, except in the one approved consolidation (§36), which is asked for, permitted and approved on its own. Never invent a policy, a rate, an ownership or a match for it.
- Odoo is read-only. Nothing is sent, filed, paid or signed by this platform.
- No raw sensitive evidence in rule traces, ordinary answers, logs, exports or anything given to an AI model.
- The repository is **public**: no real names, hostnames, prices, quantities or credentials.
- A password question, a permission or an approval is never bypassed for convenience.

## 4. How the code is written here

Read the neighbouring file first and match it. Each line below is held by a test the lead will run at the end.

**Modules.** `app/Domain/Legal` may import only `Access`, `Approvals`, `Money`; `Ai` may import `Legal`. Joining modules belongs in a
controller, a job or `app/Providers`. pint turns `@see \App\Domain\X` into an import: name other modules in backticks. No
`App\Domain\Money` in `Http/Controllers/Api/V1/Legal`.

**Whose records.** Every legal table has `legal_entity_id` and its model the scope trait of its neighbours; a table without one needs a
place in `EveryTableIsIsolatedTest` (`SHARED`, `ONE_PERSONS`, `THROUGH`, `HELD_BY_ITS_READERS`) with its reason. A table with
`jurisdiction_id`/`authority_id` also joins `JurisdictionRetention` and its test; one with a restricting key to a mirrored table joins
`ConnectionRetention::LEGAL_RECORDS`. A route's number gets a row in `LegalEntityIsolationTest::strangersRecords()` (or
`LOOKED_UP_BY_HAND`), a number a list is narrowed by a place in `NARROWED_BY`/`HOW_MUCH`, a word in the path a case in `words()`.
Look the record up **before** validating what was sent: 404 comes before 422. A child record answers only under its own parent's
address (`RecordsStandUnderTheirAddress`). Never `exists:`/`unique:` rules on private legal tables, never `DB::table('legal_…')`
without naming the entity or company in the statement. Several entities at once cost `reports.view_combined` and are read through
`App\Http\Support\NamedEntities`. An entity's figures out of its books only for a reader who holds every company behind it
(`EntityBooks::whyNotReadable`); a linked company is named only to whoever was given it (`CompanyContext::nameableCompanyIds()`).
`LegalEntityContext::givenWhole()` for papers and letters. Mirror joins use the Odoo id **and** `odoo_connection_id`. A raw condition
keeps its "or" in brackets.

**Unattended work** runs inside `LegalEntityContext::runOnly($entityId, …)` (or `runUpkeepOf()` for keeping papers,
`CompanyContext::runOver([...])` for books), never `runUnscoped`; a job has `failed()`, `$tries`, `$backoff`, a `$timeout` below
`retry_after`; a command only chooses and queues. Use `MonitoringRuns::once()/wasCutOff()` to claim a slot. A new notification type
needs its schedule, time zone, permission and both descriptions (`NotificationTypes`), and goes through `NotificationDispatcher`.

**Figures.** `Analytics\Support\Metric` (OK, ESTIMATED, RANGE, UNAVAILABLE) with a reason from `Unavailable`; reuse a reason, because a
new one goes in six places (constant and `describe()`, `en.js`, `ar.js`, `i18n.test.mjs`, both tables of `strings.dart`). Money is `Brick`
or `Money`, never floats: multiply first, divide once, half up; `Money::TOO_LARGE`. Several companies' amounts are added with
`MoneySum::add($amount, $currency, $date, $companyId)` and become a figure through `Metric::summed()`. A figure read elsewhere is read
from the engine that owns it, never worked out a second time.

**Law.** `RulesInForce::governingOn($jurisdictionId, $date, $kinds, $about)` returns `governing` and `ambiguous`; conclude nothing from an
ambiguous one. `EntityJurisdictions::idsOn()`, `EntityVerdict::of()`, `DeadlineResolver::dateFrom()` for every date a rule counts,
`EntityClock::today($entity)` for the entity's own day. Computed (`derived_key`) and sensitive inputs are masked in every stored trace.

**Approvals.** One gate, `ApprovalGate` (request, `approve($digest)`, `consume`), bound to the exact payload; add an `ApprovalOperation`,
never a second workflow. An approval is about a company **or** an entity. A route that grants one carries
`guardrail:approval.grant,<operation>` and `reauth`. A route that comes to a file carries `guardrail:export.produce,<what>` as its LAST
middleware, with its case in `GuardedExport` and `GuardedDoorsTest` and its word in `lang/*/guardrails.php`. A route with a serious
permission (`legal.approve_*`, `legal.manage_settings`, `legal.manage_advisors`) needs `reauth`.

**The trail.** Every request that changes a legal record writes one audit entry through `AuditLogger::log($action, $subject, $changes,
$context, $actor, $companyId)` that names the entity and repeats no sentence a person typed (`logChange(…, unsaid: […])`); each action has
its name under `admin.audit.actions` in both dictionaries. A task opened in a request goes through `TaskTrail::opened()`. The gate writes
its own. A relation to somebody who did something is `->withTrashed()`.

**Refusals** have one shape: `App\Http\Support\Refusal::because($problems, $catalogue)` with sentences in both languages
(`message`, `message_ar`, `details`). An exception's own message only through `Redactor`.

**Files** arrive through the one document pipeline (`Attachments`, `AcceptedTypes`; no controller names `UploadedFile`) and leave through
`LegalDocumentDelivery` or the export pipeline (`ReportRunner`, `ReportExport`).

**Routes** go in the one `legal/` group of `routes/api.php`, each with a description in `GenerateOpenApi.php` and
`['201' => 'Envelope']` for one that answers 201. **Migrations** are additive, named with your prefix, with the check constraints their
neighbours carry; every column searched with a leading wildcard gets one trigram index. Audit, tasks, inbox, calendar, notices, risks,
documents, exports: one of each exists. Read `App\Domain\Legal\RecordPage` for the address of every record and add yours there.

**Text.** Every string in English and Arabic. Arabic is written, not translated word for word, with Western digits. Never a section
number, a class name or a rule about this project in a sentence somebody reads. No typographic arrows, no middle dots as separators, no
capitals for emphasis. Comments say why, briefly.

## 5. Screens

One frame carries every legal page. Read `backend/resources/js/components/legal/README.md` and
`mobile/lib/ui/screens/legal/README.md`, then `.claude/skills/premier-ui-excellence/SKILL.md`.

- Web: a page is a child of `/legal` in `router.js` with its entry in `lib/legalModules.js`, built from `LegalPage`, `LeadFigure`,
  `FigureStrip`, `PageSection`, `FigureValue`, `ExplainNotes`, `DatedRecords`, `NothingYet`, `ResourceState`; data through
  `useLegalScope.js` (`useEntityResource`, `useCompanyResource`, `useRecordId`); forms through `ActForm`/`PlainForm`/`useForm.js` with
  `lib/refusals.js::reasonOf(error, …)`; approvals through `ApprovalDialog.vue`; counted nouns with `tn()`; `isolateFigures()` round a
  sentence with figures. The frame brings the entity a link names into view: no page moves the companies itself.
- Phone: `LegalPage(module, title, auth, filters, …)`, `legal_modules.dart`, `legal_records.dart` for every record's address,
  `act_sheet.dart`, `form_asks.dart`, `searched_list.dart`, `compliance_pieces.dart` (`RowTile`, `FirstFew`, `StateChip`), `figures.dart`,
  `UprightIcon` where icons are data. No key twice in `strings.dart`. Take your page off `_stillToCome` in `legal_frame_test.dart`.
- Both clients carry the same capabilities, words and states. What stays at a desk is listed in `legalWebOnly` with its reason.
- One figure or one question leads the page, supporting facts are a table and never a grid of equal cards, a reason is said once, and
  loading, empty, error, forbidden, offline and unavailable are real states.

## 6. Your requirements and what you hand in

`cd $W && python3 tools/v4/rows.py <sections> --open` prints your rows with their acceptance and what exists;
`--prohibitions` what your sections forbid. Row numbers follow the owner's numbering (the Arabic appendix of
`docs/specifications/MASTER_V4.md`). **Several rows are met by work that landed since they were written**: look first, and record such a
row with the file and, where there is one, the existing test that proves it. Order the rest yourself: what other rows stand on, then
what the owner sees. Something that needs an outside service or a person is built up to that boundary, says so on the screen, and is
recorded `externally blocked`.

When you finish, leave:

1. Commits on your branch, each message ending with
the two lines in `$S/attribution.txt`.
2. `$S/rows/<name>.json` with an entry for **every** row you were given (format at the top of `tools/v4/record.py`), passing
   `python3 tools/v4/record.py --check`.
3. `$S/reports/<name>.md`, at most 50 lines: what was built, what was not and why, which test files wait unrun, shared files the lead
   must know of, defects seen outside your sections.

Your final message is at most 10 lines: the last commit, what stays open, what the lead must know first.
