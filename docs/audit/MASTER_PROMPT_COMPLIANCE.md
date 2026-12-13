# Master Prompt compliance matrix

Produced by the Executive Review Board, 2026-12-13, against branch
`claude/affectionate-cray-1vk336` at commit `e21a307`.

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
| 1.4 | Native-feeling Flutter app for iOS and Android | **Partial** | 13 screens, `flutter analyze` clean, 26 tests pass, Android debug build attempted; **no iOS binary — Linux container** |
| 1.5 | Central REST API | **Verified** | 103 routes; `OpenApiDocumentTest` asserts the committed document matches the live route table |
| 1.6 | Odoo integration and sync engine | **Implemented, mock only** | 25 mappers, full sync runner; **never run against live Odoo** — see §5 |
| 1.7 | Reporting and financial analytics engine | **Partial** | KPI engine and exports exist on the web; **exports absent from the mobile app** — tracked as task #16 |
| 1.8 | Push notifications | **Partial** | Engine, rules, dispatch and FCM transport exist and are tested; **no real message has ever been sent**, and the Flutter app has no messaging SDK |

## 2. Modules required by the prompt

| # | Module | Status | Evidence |
|---|---|---|---|
| 2.1 | Sales: orders, order detail | **Verified** | `OrderController`, `OrdersPage.vue`, `OrderDetailPage.vue`, mobile list and detail |
| 2.2 | Sales: **customers** | **MISSING** | `Partner` is mirrored (`PartnerMapper.php`); permission `sales.view_customers` is defined (`Permissions.php:27`) and granted to the owner role; **no route, no controller, no page, no screen consumes it.** `grep -rn "SALES_VIEW_CUSTOMERS" backend/app/Http backend/routes` → no matches |
| 2.3 | Finance: invoices, invoice detail | **Verified** | `InvoiceController`, `InvoicesPage.vue`, `InvoiceDetailPage.vue` |
| 2.4 | Finance: **payments list** | **Partial** | `Payment` is mirrored and feeds the collections KPI; no payments list or detail surface on either client |
| 2.5 | Finance: P&L, receivables, payables, bank and cash | **Implemented** | `FinancePage.vue` + `Domain/Analytics/Kpi/` — arithmetic under independent audit (`FINANCIAL_AUDIT.md`) |
| 2.6 | **Purchasing and suppliers** | **MISSING** | `PurchaseOrder`, `PurchaseOrderItem` mirrored (`PurchaseOrderMapper.php`); permissions `purchases.view` and `purchases.view_supplier_pricing` defined (`Permissions.php:57,59`) and granted; **no route, controller, page or screen.** Same grep → no matches |
| 2.7 | Products, product detail, brands | **Verified** | `ProductController`, `ProductsPage.vue`, `ProductDetailPage.vue`, `admin/BrandsPage.vue` |
| 2.8 | Inventory: stock, balances, lots, thresholds | **Verified** | `InventoryController` with `/balances` and `/lots`; `StockPage.vue`, `admin/ThresholdsPage.vue` |
| 2.9 | Inventory: **warehouse dimension** | **Partial** | `Warehouse` and `InventoryLocation` mirrored; no warehouse filter or warehouse view on either client |
| 2.10 | **Delivery / shipment visibility** | **Partial** | `Shipment` mirrored via `PickingMapper.php`; not surfaced on the order detail or anywhere else |
| 2.11 | Targets | **Verified** | `TargetController`, `TargetsPage.vue`, target card on both dashboards |
| 2.12 | Notifications and rules | **Verified** | 46 tests; `notifications:evaluate` runs end to end against the demo dataset |
| 2.13 | Reports and exports (PDF/XLSX/CSV) | **Partial** | `ExportController` + `Domain/Reporting/`; **web only** |
| 2.14 | **Global search** | **MISSING** | No search endpoint; no search surface on either client |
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
| 5.2 | Do not attempt live authentication until authorised | **Verified** | No live call has been made; the active provider is the mock. `premier-care.odoo.com` appears only in documentation and a test fixture URL |
| 5.3 | Company ids discovered, never hardcoded | **Verified** | `CompanyMapper` reads `res.company`; `grep -rn "company_id.*=> *[12]\b" backend/app` finds no literal |
| 5.4 | Build fully against fixtures while credentials are absent | **Verified** | Mock provider + 25 fixture sets; the entire suite runs without network |

## 6. Delivery and process

| # | Requirement | Status | Evidence |
|---|---|---|---|
| 6.1 | Commit in logical stages to the working branch | **Verified** | 11 commits on `claude/affectionate-cray-1vk336` |
| 6.2 | Do not merge to the production branch without authorisation | **Verified** | PR #1 is a draft; `main` is untouched |
| 6.3 | Do not claim unexecuted tests as passing | **Verified** | `PROJECT_STATUS.md` separates "run" from "written"; every count in it is from an executed command |
| 6.4 | Do not claim iOS compilation without macOS | **Verified** | Stated as unbuilt in `PROJECT_STATUS.md` and `RELEASE.md` |

---

## What this matrix changes

Three required read surfaces — **customers, suppliers and purchasing, and global search** —
are missing, and two more (payments list, warehouse dimension) are thin. The data for all of
them is already mirrored and the permissions for two of them already exist and are granted,
which is why the gap was invisible: the owner's account shows the permission, and nothing
tells them there is no screen behind it.

These are independently actionable. They need no credential, no device and no authorisation.
They are tracked as remediation items `GAP-01` … `GAP-05` in
`docs/audit/REMEDIATION_TRACKER.md`.
