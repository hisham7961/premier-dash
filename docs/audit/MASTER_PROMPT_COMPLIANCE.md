# Master Prompt compliance matrix

Produced by the Executive Review Board, 2026-12-13, against branch
`claude/affectionate-cray-1vk336` at commit `bd1d226`.

**Second pass.** The first pass of this matrix was written against `e21a307` and found four
required surfaces missing. All four have since been built, and this file has been re-run
against the current tree rather than edited in place: every count below was re-counted and
every grep re-run.

---

## A limitation to state before anything else

**The original Master Development Prompt is not stored in this repository, and the verbatim
text is no longer in the reviewing session's context** — the conversation that carried it was
compacted into a summary partway through the build. What follows is checked against a
*reconstruction* of that prompt: a detailed section-by-section summary that survived
compaction, covering the product definition, the Odoo environment, the technology choices, the
security constraints quoted verbatim, and the "do not" list.

What this means in practice:

- A requirement listed below is one the reconstruction records. It is very unlikely that a
  requirement was invented, because the reconstruction is a summary of the original rather
  than a recollection of it.
- A requirement the original contained and the summary dropped would be **invisible to this
  audit**. The matrix cannot be proven complete.
- Nothing below is inferred from what the code happens to do. Where a requirement's wording is
  uncertain, it is marked as such rather than restated with false confidence.

**Owner action that would close this**: paste the original prompt into
`docs/audit/MASTER_PROMPT.md` in the repository. The matrix can then be re-run against the
real text. Until then this matrix is evidence-based about the *code* and reconstructed about
the *requirement*.

---

## How to read the status column

| Status | Means |
|---|---|
| **Verified** | Implemented, and a command was run in this repository whose output proves it |
| **Implemented** | The code exists and was read, but nothing executed proves it end to end |
| **Partial** | Some of the requirement is met; the gap is named |
| **Missing** | Required, and absent from the code |
| **Blocked** | Cannot be done here; needs a credential, a device, or an authorisation only the owner can give |
| **N/A** | Deliberately not applicable, with the reason given |

---

## 1. Product definition and scope

| # | Requirement | Status | Evidence |
|---|---|---|---|
| 1.1 | Private executive platform for the owner's companies, not a SaaS | **Verified** | No registration endpoint in `backend/routes/api.php`; no billing, plan, tenant or subscription table in `backend/database/migrations/`; `grep -rniE "subscription|billing|tenant" backend/app backend/database/migrations mobile/lib backend/resources/js` returns nothing (the only "pricing" match is the `purchases.view_supplier_pricing` permission) |
| 1.2 | Executive web dashboard | **Verified** | 19 Vue pages under `backend/resources/js/pages/`; rendered and photographed |
| 1.3 | Admin panel inside the same Laravel app | **Verified** | 8 pages under `pages/admin/`, 9 controllers under `Http/Controllers/Api/V1/Admin/` |
| 1.4 | Native-feeling Flutter app for iOS and Android | **Partial** | 18 screen files / 20 photographed screens, 10,327 lines; `flutter analyze` clean, `flutter test` 114 pass + 1 skipped, `dart format` clean, Android debug build attempted; **no iOS binary — this is a Linux container** |
| 1.5 | Central REST API | **Verified** | 110 routes, 83 of them under `api/v1`; `docs/openapi.json` describes 68 paths / 83 operations and `OpenApiDocumentTest` asserts it matches the live route table |
| 1.6 | Odoo integration and sync engine | **Implemented, mock only** | 25 mappers, full sync runner; **never run against live Odoo** — see §5 |
| 1.7 | Reporting and financial analytics engine | **Verified** | KPI engine, 17 documented KPIs, and PDF/XLSX/CSV exports on **both** clients: `mobile/lib/ui/screens/exports_screen.dart` runs a report, lists the history, streams the file to disk and hands it to the native share sheet (`GAP-03`) |
| 1.8 | Push notifications | **Partial** | Engine, rules, dispatch and FCM transport exist and are tested; **no real message has ever been sent**, and the Flutter app has no messaging SDK |

## 2. Modules required by the prompt

| # | Module | Status | Evidence |
|---|---|---|---|
| 2.1 | Sales: orders, order detail | **Verified** | `OrderController`, `OrdersPage.vue`, `OrderDetailPage.vue`, mobile list and detail |
| 2.2 | Sales: **customers** | **Verified** (was missing) | Built as `GAP-01`. `GET /customers` and `/customers/{id}` behind `permission:sales.view_customers`; `CustomerDirectory.php`, `CustomersPage.vue`, `CustomerDetailPage.vue`, `customers_screen.dart`. Keyed on the Odoo *commercial* partner id, so a branch contact folds into its parent. 9 tests |
| 2.3 | Finance: invoices, invoice detail | **Verified** | `InvoiceController`, `InvoicesPage.vue`, `InvoiceDetailPage.vue` |
| 2.4 | Finance: **payments list** | **Partial** | `Payment` is mirrored and feeds the collections KPI; no payments list or detail surface on either client |
| 2.5 | Finance: P&L, receivables, payables, bank and cash | **Implemented** | `FinancePage.vue` + `Domain/Analytics/Kpi/` — arithmetic under independent audit (`FINANCIAL_AUDIT.md`) |
| 2.6 | **Purchasing and suppliers** | **Verified** (was missing) | Built as `GAP-02`. `GET /purchase-orders`, `/purchase-orders/{id}`, `/suppliers`, `/suppliers/{id}` behind `permission:purchases.view`, with unit cost behind the separate `purchases.view_supplier_pricing`; `PurchaseOrdersPage.vue`, `SuppliersPage.vue` and their detail pages, `purchase_orders_screen.dart`, `suppliers_screen.dart` |
| 2.7 | Products, product detail, brands | **Verified** | `ProductController`, `ProductsPage.vue`, `ProductDetailPage.vue`, `admin/BrandsPage.vue` |
| 2.8 | Inventory: stock, balances, lots, thresholds | **Verified** | `InventoryController` with `/balances` and `/lots`; `StockPage.vue`, `admin/ThresholdsPage.vue` |
| 2.9 | Inventory: **warehouse dimension** | **Partial** | `Warehouse` and `InventoryLocation` mirrored; no warehouse filter or warehouse view on either client |
| 2.10 | **Delivery / shipment visibility** | **Partial** | `Shipment` mirrored via `PickingMapper.php`; not surfaced on the order detail or anywhere else |
| 2.11 | Targets | **Verified** | `TargetController`, `TargetsPage.vue`, target card on both dashboards |
| 2.12 | Notifications and rules | **Verified** | 46 tests; `notifications:evaluate` runs end to end against the demo dataset |
| 2.13 | Reports and exports (PDF/XLSX/CSV) | **Verified** (was web-only) | `ExportController` + `Domain/Reporting/`, and the phone surface built as `GAP-03`. A cell whose text begins `=`, `+`, `-` or `@` is written as text, not as a formula (`SEC-10`) |
| 2.14 | **Global search** | **Verified** (was missing) | Built as `GAP-04`. `GET /search` answers across six groups in one request; a group the reader may not open is not searched and is named under `skipped`; no result carries money; the term is escaped before `LIKE`. `SearchBox.vue` in the web top bar, `search_screen.dart` behind a magnifier on the four main tabs. 13 backend tests, 11 mobile tests |
| 2.15 | Settings, users, roles, companies, audit log, Odoo admin, sync monitor | **Verified** | 8 admin pages, 9 admin controllers, all route-gated by permission |

## 3. Financial correctness

| # | Requirement | Status | Evidence |
|---|---|---|---|
| 3.1 | No floating-point arithmetic on money | **Verified** | `Domain/Money/Money.php` over `brick/math`; an architecture test forbids `float` hints and casts under `Domain/Money` and `Domain/Analytics` |
| 3.2 | KWD three decimals, per-currency precision | **Verified** | `Currency` carries `decimals`; `MoneyTest` asserts 3-place KWD |
| 3.3 | Never convert a missing rate at parity | **Verified** | `CurrencyConverter` throws `MissingExchangeRateException`; `CurrencyConverterTest` asserts it |
| 3.4 | Never mix currencies without conversion | **Verified** | `Money::plus()` refuses a different currency; asserted in `MoneyTest` |
| 3.5 | No double counting of orders, invoices, payments | **Under independent audit** | See `docs/audit/FINANCIAL_AUDIT.md` |
| 3.6 | Unavailable figures refuse rather than show zero | **Verified** | Metric envelope `{state, value: null, reason}`; asserted in `FinancialAccuracyTest` and in the mobile `Metric` tests |
| 3.7 | Timestamps stored UTC, business timezone Asia/Kuwait | **Implemented** | `config('premier.business_timezone')`; bucket-boundary timezone under audit |

## 4. Security

| # | Requirement | Status | Evidence |
|---|---|---|---|
| 4.1 | Odoo API key encrypted at rest, never exposed | **Implemented** | `OdooConnection` encrypted cast; `AppSetting::get()` never caches a secret |
| 4.2 | Read-only Odoo enforced in application code | **Verified** | Four layers; `ReadOnlyGuaranteeTest` |
| 4.3 | Read-only enforced in the Odoo user's own rights | **Blocked** | Requires the owner to create the integration user. Required rights are listed in `ODOO_INTEGRATION_AUDIT.md` |
| 4.4 | No generic Odoo RPC proxy exposed to a client | **Verified** | No route reaches `OdooClient`; an architecture test forbids `Http` touching `Domain\Odoo` |
| 4.5 | 2FA, token revocation, session expiry, device management | **Verified** | `HardeningTest`, `AuthorizationTest`; routes exist for all four |
| 4.6 | Login rate limiting, CSRF, CORS, secure headers | **Verified** | `SecurityHeaders` middleware + `throttle:login`; asserted in `HardeningTest` |
| 4.7 | Company-scoped authorization, fails closed | **Verified** | `CompanyScope` global scope on 20 models; `AuthorizationTest` asserts a caller with no companies sees nothing |
| 4.8 | Audit logging, append-only | **Verified** | `AuditLog` refuses `update` and `delete`; asserted in `HardeningTest` |
| 4.9 | Secret redaction from logs | **Under independent audit** | See `docs/audit/SECURITY_AUDIT.md` |
| 4.10 | No production credentials or real secrets in git | **Verified** | History scanned at each push; `git log --all --name-only` shows only `backend/.env.example` and `infrastructure/.env.prod.example`, both templates; no real `.env` was ever committed |
| 4.11 | SSRF restriction on outbound Odoo connections | **Under independent audit** | See `docs/audit/SECURITY_AUDIT.md` |
| 4.12 | Development owner password retired | **Blocked** | `php artisan premier:reset-password` exists; only the owner can run it on their own deployment |
| 4.13 | API key expiry reminders at 30/14/7/1 days | **Implemented** | `OdooKeyReminders.php`, scheduled in `routes/console.php` |

## 5. Odoo environment

| # | Requirement | Status | Evidence |
|---|---|---|---|
| 5.1 | Official Odoo 19 JSON-2 API, not XML-RPC or legacy JSON-RPC | **Implemented** | `Domain/Odoo/` builds `POST /json/2/{model}/{method}` with bearer auth — verified by the Odoo specialist, see that audit |
| 5.2 | Do not attempt live authentication until authorised | **Verified** | No live call has been made; the active provider is the mock and `sync_runs` is empty. The host claim in an earlier draft of this row was wrong: it was also the default `base_url` and the default SSRF allowlist in `config/odoo.php`, and a value in `infrastructure/.env.prod.example`. Both defaults were removed and `NoLiveOdooHostTest` now fails if either returns; it remains in git history and in documents written before that change |
| 5.3 | Company ids discovered, never hardcoded | **Verified** | `CompanyMapper` reads `res.company`; `grep -rn "company_id.*=> *[12]\b" backend/app` finds no literal |
| 5.4 | Build fully against fixtures while credentials are absent | **Verified** | Mock provider + 25 fixture sets; the entire suite runs without network |

## 6. Delivery and process

| # | Requirement | Status | Evidence |
|---|---|---|---|
| 6.1 | Commit in logical stages to the working branch | **Verified** | 61 commits on `claude/affectionate-cray-1vk336`, every one of them pushed |
| 6.2 | Do not merge to the production branch without authorisation | **Verified** | PR #1 is a draft; `main` is untouched |
| 6.3 | Do not claim unexecuted tests as passing | **Verified** | `PROJECT_STATUS.md` separates "run" from "written"; every count in it is from an executed command |
| 6.4 | Do not claim iOS compilation without macOS | **Verified** | Stated as unbuilt in `PROJECT_STATUS.md` and `RELEASE.md` |

---

## What this matrix changed

The first pass found **four** required surfaces the build had not produced — customers,
suppliers and purchasing, mobile exports, and global search — and two more that were thin.
The data for all of them was already mirrored and the permissions for two already existed and
were granted, which is why the gap was invisible from inside the product: the owner's account
showed the permission, and nothing told them there was no screen behind it.

All four are now built, tested and photographed, and are tracked as `GAP-01` … `GAP-04` in
`docs/audit/REMEDIATION_TRACKER.md`.

### What is still thin, and deliberately

Two items remain **Partial** by choice rather than by oversight, and both are the owner's call
rather than a defect:

| | What exists | What does not | Why it was not built |
|---|---|---|---|
| **Payments list** (2.4) | `Payment` is mirrored, reconciled and feeds the collections KPI, which is audited for double counting | No payments list or payment detail screen | Every payment is already reachable through the invoice it settles, which is how the owner asks the question ("has this invoice been paid"). A standalone ledger of payments is a bookkeeping surface, and the brief is explicit that this is not an accounting system |
| **Warehouse dimension** (2.9) | `Warehouse` and `InventoryLocation` are mirrored; stock balances carry their location | No warehouse filter and no per-warehouse view | The demo dataset has one warehouse per company, so a filter built against it would be a filter nobody could test. It is a half-day's work once the real Odoo says how many warehouses there are, and guessing now risks building the wrong shape |

Both are listed as enhancements, not findings. Neither blocks the board decision; both are
named here so that "Partial" is not read as "forgotten".

### The honest residue

Three rows in this matrix are **Blocked** and one whole column of the Odoo section is
**mock-only**. Those are not things this audit can clear by working harder, and they are the
whole of why the board decision is not "go for production". They are in
`FINAL_BOARD_DECISION.md` as `OWN-01` … `OWN-08`.
