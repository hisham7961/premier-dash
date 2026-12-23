# Project status

> The state of the first release, kept as it was. For the present one see
> [docs/v4/FINAL_OWNER_REPORT_AR.md](docs/v4/FINAL_OWNER_REPORT_AR.md) and
> [docs/v4/REQUIREMENT_COMPLETION_MATRIX.md](docs/v4/REQUIREMENT_COMPLETION_MATRIX.md).

Last updated: **2026-12-13**. Branch `claude/affectionate-cray-1vk336`, draft PR
[hisham7961/premier-dash#1](https://github.com/hisham7961/premier-dash/pull/1).

This file says what is built, what is verified, and what is not. "Verified" means a command
was run in this repository and its output was read. Anything that was not run says so.

---

## 1. At a glance

| Phase | State | Verified by |
|---|---|---|
| 0 — Repository, documentation, infrastructure, CI | **Mostly done** | Files exist; the containers have not been deployed |
| 1 — Schema, authentication, RBAC, companies | **Done** | 375 backend tests pass |
| 2 — Odoo JSON-2 integration and sync engine | **Done, against the mock** | `ReadOnlyGuaranteeTest`; **never run against live Odoo** |
| 3 — KPI engine and currency | **Done** | `FinancialAccuracyTest`, `MoneyTest`, `CurrencyConverterTest` |
| 3b — REST API v1 and OpenAPI | **Done** | 110 routes, 83 under `api/v1`; `OpenApiDocumentTest` checks the committed document matches them |
| 4 — Vue 3 dashboard and admin panel | **Done** | `npm run build` succeeds; screens rendered and screenshotted against captured payloads, under the production CSP, with no console errors |
| 5 — Flutter mobile app | **Code complete** | 20 screens; `flutter analyze` clean, 114 tests pass; **no binary built for either platform** |
| 7 — Notification engine and push | **Done** | 12 alert types, 9 detectors, rules with currency-aware thresholds, quiet hours, dedupe; push transport written but **never sent a real message** |
| 6–8 — Wider tests, security review, release | **Audited** | Two full review cycles: 70 findings, 47 fixed, nothing open at P0 or P1. See `docs/audit/`. The release itself is still the owner's |

---

## 2. What has actually been run

```
backend    php artisan test        375 passed (13,458 assertions)
backend    vendor/bin/pint --test  passes
backend    npm test                11 passed
backend    npm run build           succeeds; app bundle 197 kB, 70 kB gzipped
mobile     flutter analyze         No issues found
mobile     flutter test            114 passed, 1 skipped
mobile     dart format             49 files, 0 changed
backend    notifications:evaluate  runs end to end against the demo dataset
repo       gitleaks (git + dir)    no leaks found, 55 commits
repo       composer audit          no advisories
repo       npm audit               0 vulnerabilities
CI         GitHub Actions          all three jobs green
```

Test files, and what each is for:

| File | Guards |
|---|---|
| `tests/Unit/Money/MoneyTest.php` | Decimal arithmetic; refusal to accept a float; refusal to add two currencies |
| `tests/Unit/Money/CurrencyConverterTest.php` | Conversion by document date; a missing rate raises rather than guesses |
| `tests/Feature/Analytics/FinancialAccuracyTest.php` | KPI formulas; no double counting across orders, invoices and payments |
| `tests/Feature/Access/CompanyIsolationTest.php` | A company's data never reaches an account that may not see it |
| `tests/Feature/Access/AuthorizationTest.php` | Permissions, sensitive fields, forced password change |
| `tests/Feature/Odoo/ReadOnlyGuaranteeTest.php` | All four read-only layers, the SSRF guard, the redactor |
| `tests/Feature/Reporting/ExportTest.php` | Exports respect permissions; download tokens are per-person and expire |
| `tests/Feature/Notifications/NotificationEngineTest.php` | Who may hear an alert; thresholds, quiet hours, caps, dedupe, the backlog rule |
| `tests/Feature/Notifications/DetectorTest.php` | What each detector notices and what it refuses to notice |
| `tests/Feature/Notifications/PushDeliveryTest.php` | A push record never claims more than happened; dead tokens are revoked |
| `tests/Feature/Sync/SyncEngineTest.php` | Where the checkpoint lands, how far back the next window reaches, what a failure leaves behind |
| `tests/Feature/Access/ApiContractTest.php` | An old build is refused rather than served something it would misread |
| `tests/Feature/Access/HardeningTest.php` | Security headers, sign-in rate limiting, the audit trail's immutability |
| `tests/Feature/OpenApiDocumentTest.php` | The committed document matches the live route table |
| `mobile/test/contract_test.dart` | The client sends its contract, and reads a refusal as "update", not "signed out" |
| `mobile/test/widget_test.dart` | The Dart decimal arithmetic, the metric envelope, the freshness flags |
| `mobile/test/compile_test.dart` | Every Flutter screen compiles, not only the libraries the unit tests import |

### What the first review found

Four things, all fixed and all covered by a test. This section is the *first* review, kept
because it is where these four defects are explained. The two full audit cycles that followed
it — 70 findings, 47 fixed — are in `docs/audit/`, and `docs/audit/REMEDIATION_TRACKER.md` is
the single place where every finding's status lives.

1. **The sync checkpoint could lose records.** It advanced to the moment a run *finished*.
   A record written into a page the run had already walked past was not in that run's
   output, and the next window — reaching back only the 10-minute overlap from the end —
   did not cover it either. A 30-minute initial sync silently lost 20 minutes of writes.
   The cursor now anchors on the moment the run *began*, so the next window always covers
   everything the previous run could have raced with.
2. **The security headers existed only in nginx.** SECURITY.md described middleware that was
   not there, so a local `artisan serve` or any other proxy served the dashboard with no CSP
   at all. `app/Http/Middleware/SecurityHeaders.php` now sets them in the application, where
   they hold wherever it is served from.
3. **"Append-only" was a comment, not a rule.** No endpoint edited the audit log, but nothing
   stopped code from doing it. The model now refuses `update` and `delete` outright.
4. **A test depended on the frontend build.** The header test asked for `/`, which renders
   `@vite`, so it passed locally — where `npm run build` had run — and failed in CI, where the
   backend job builds no assets. It now calls `withoutVite()`: the headers are its subject,
   not the asset pipeline. The whole suite was re-run with `public/build` moved away, which
   is the state CI runs in, and all 140 passed — the suite's size at that time.

---

## 3. What is explicitly **not** verified

- **Live Odoo.** No call has ever been made to `your-company.odoo.example`. The integration runs
  against `MockOdooProvider` and fixtures in Odoo record shape. This is by instruction: the
  live connection waits for a newly generated API key on a dedicated read-only user and the
  owner's say-so.
- **iOS.** Nothing has been compiled for iOS. This container has no macOS and no Xcode.
- **Android.** An unsigned release bundle now builds and is checked on every push:
  `app-release.aab`, 60,506,401 bytes, asserted to carry no signature block. It has never run
  on a device, and it cannot run on an emulator here - no `/dev/kvm`, no CPU with `vmx` or
  `svm`. Signing is the owner's step and the upload key must never be committed.
- **The containers.** Both images now build in CI and are inspected afterwards: the runtime
  image is checked to contain `public/index.php`, `public/build/manifest.json`,
  `vendor/autoload.php` and both privacy policies, and to contain no `.env`, no `node_modules`,
  no tests and no `LITELLM_*` variable. They have never been run against a real host, and
  `docs/RUNBOOK.md` says so on its first line.
- **The backup scripts.** Run, against the real development database: a 1,026,684-byte
  encrypted archive taken in 0.96 s and restored into a scratch database in 1.3 s, verified
  table by table against its manifest — 57 tables, every count matching. A tampered archive,
  a wrong key, a short count and an attempt to overwrite the live database were each refused
  with their own exit code. What has *not* been exercised is the compose path (`docker
  compose exec postgres`), since this container runs Postgres natively, nor a restore of a
  production-sized database.
- **Store submission.** Nothing has been uploaded, signed or submitted anywhere.
- **Production.** Nothing has been deployed. There is no server.

---

## 4. The one thing the owner has to do before using the app locally

The owner account exists with `must_change_password` set and a password nobody knows:

```bash
cd backend
php artisan premier:reset-password --email=<the owner account address>
```

The prompt is hidden, so the password does not reach the shell history.

---

## 5. Outstanding

### Before going live

1. **Create the Odoo integration user** and verify it read-only. SECURITY.md §4. Until this
   exists, the fourth layer of the read-only guarantee does not.
2. **Install the API key** and run the connection test.
3. **Compare figures against Odoo's own reports.** The formulas are documented in
   `docs/KPI_DEFINITIONS.md` so they can be checked rather than trusted.
4. **Retire the development owner password** on the deployed instance (§4 above). This is the
   single item standing between the product and a staging environment.
5. **Deploy to a staging host** and run through DEPLOYMENT.md §4 once before doing it for real.

The sixth item here used to be "make the repository private". The owner withdrew it on
2026-12-13 and authorised publishing the code, architecture, documentation and audit
reports. Credentials and real business records still never enter git.

The backup restore that used to be item 5 here has been done: taken, encrypted, restored into
a scratch database and verified table by table, plus four failure paths. DEPLOYMENT.md §6.

### Known gaps in the code

| Gap | Where | Note |
|---|---|---|
| No messaging SDK in the app | `mobile/` | The backend transport, the endpoint and `registerDevice` all exist. What is missing is the Firebase SDK in the Flutter app, which needs the owner's Firebase project and APNs key. See `docs/NOTIFICATIONS.md` §5 |
| FCM has never sent a real message | `backend/app/Domain/Notifications/Push/FcmPushTransport.php` | Written to Google's published HTTP v1 specification; no Firebase project exists to confirm it against. The default driver sends nothing and records `no_transport` rather than a false `sent` |
| Global search is six sequential scans | `backend/app/Domain/Business/GlobalSearch.php` | `ILIKE '%term%'` cannot use a B-tree index, so the endpoint's cost is the size of the mirror rather than the size of the answer. 27 ms at p95 on this data; `pg_trgm` is the answer when the real volumes are known. `DB-13` |
| No end-to-end browser test | `tools/screens/` | The screens are verified by rendering them against captured API payloads and reading the result — `tools/screens/shoot.mjs`, which anyone can re-run and which fails on a console error. It is not an assertion suite and does not run in CI |
| CI runs tests but builds no artefact | `.github/workflows/` | Deliberate: there is nothing to publish until there is a server |

### Not planned

Subscriptions, pricing plans, tenant billing, public registration, a marketplace, an ERP
replacement, or anything else a SaaS product would need. This is one owner's dashboard.

---

## 6. Where things are

```
backend/            Laravel 13 · PHP 8.3 · PostgreSQL 16 · Redis · Horizon · Sanctum
  app/Domain/       Odoo, Sync, Business, Money, Analytics, Access, Reporting,
                    Notifications, Settings — a modular monolith, not microservices
  resources/js/     The Vue 3 dashboard: components, pages, stores, i18n, lib
mobile/             Flutter 3.50, iOS and Android from one codebase
infrastructure/     Dockerfile, compose files, nginx, php-fpm, env template
scripts/            Encrypted backup and restore
docs/               KPI definitions, design system, Odoo integration, release, OpenAPI
```

Reading order for someone new: `ARCHITECTURE.md`, then `docs/KPI_DEFINITIONS.md`, then
`SECURITY.md`.
