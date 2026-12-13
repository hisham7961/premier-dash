# Project status

Last updated: **2026-12-13**. Branch `claude/affectionate-cray-1vk336`, draft PR
[hisham7961/premier-dash#1](https://github.com/hisham7961/premier-dash/pull/1).

This file says what is built, what is verified, and what is not. "Verified" means a command
was run in this repository and its output was read. Anything that was not run says so.

---

## 1. At a glance

| Phase | State | Verified by |
|---|---|---|
| 0 — Repository, documentation, infrastructure, CI | **Mostly done** | Files exist; the containers have not been deployed |
| 1 — Schema, authentication, RBAC, companies | **Done** | 121 backend tests pass |
| 2 — Odoo JSON-2 integration and sync engine | **Done, against the mock** | `ReadOnlyGuaranteeTest`; **never run against live Odoo** |
| 3 — KPI engine and currency | **Done** | `FinancialAccuracyTest`, `MoneyTest`, `CurrencyConverterTest` |
| 3b — REST API v1 and OpenAPI | **Done** | 103 routes; `OpenApiDocumentTest` checks the document matches them |
| 4 — Vue 3 dashboard and admin panel | **Done** | `npm run build` succeeds; screens rendered and screenshotted against captured payloads |
| 5 — Flutter mobile app | **Code complete** | `flutter analyze` clean, 20 tests pass; **no binary built for either platform** |
| 6–8 — Wider tests, security review, release | **Partial** | The critical tests exist; the rest is listed in §5 |

---

## 2. What has actually been run

```
backend    php artisan test        121 passed (230 assertions)
backend    npm run build           succeeds; app bundle 163 kB, 60 kB gzipped
mobile     flutter analyze         No issues found
mobile     flutter test            20 passed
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
| `tests/Feature/OpenApiDocumentTest.php` | The committed document matches the live route table |
| `mobile/test/widget_test.dart` | The Dart decimal arithmetic, the metric envelope, the freshness flags |
| `mobile/test/compile_test.dart` | Every Flutter screen compiles, not only the libraries the unit tests import |

---

## 3. What is explicitly **not** verified

- **Live Odoo.** No call has ever been made to `premier-care.odoo.com`. The integration runs
  against `MockOdooProvider` and fixtures in Odoo record shape. This is by instruction: the
  live connection waits for a newly generated API key on a dedicated read-only user and the
  owner's say-so.
- **iOS.** Nothing has been compiled for iOS. This container has no macOS and no Xcode.
- **Android.** Nothing has been compiled for Android. This container has no Android SDK.
- **The containers.** `infrastructure/Dockerfile` and both compose files are written and
  reviewed but have never been built or run.
- **The backup scripts.** `scripts/backup.sh` and `scripts/restore.sh` have not been run
  against a real database.
- **Store submission.** Nothing has been uploaded, signed or submitted anywhere.
- **Production.** Nothing has been deployed. There is no server.

---

## 4. The one thing the owner has to do before using the app locally

The owner account exists with `must_change_password` set and a password nobody knows:

```bash
cd backend
php artisan premier:reset-password --email=hisham.7961@gmail.com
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
4. **Deploy to a staging host** and run through DEPLOYMENT.md §4 once before doing it for real.
5. **Test a backup restore.** An untested backup is a hope.

### Known gaps in the code

| Gap | Where | Note |
|---|---|---|
| No push notification transport | `mobile/` | `POST /auth/devices` exists and `registerDevice` calls it, but no messaging SDK is wired in — that needs the owner's Firebase project and APNs key |
| No API version check from the mobile app | `mobile/lib/core/api_client.dart` | A backend change that alters a response shape would fail silently in an older build. Worth adding before the first release that changes one |
| Export downloads are held in memory on the phone | `mobile/` | Fine for a 2 MB spreadsheet, wrong for a 200 MB one. The web dashboard streams properly |
| No end-to-end browser test | `backend/` | The screens were verified by rendering them against captured API payloads and reading the result, not by an automated suite |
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
