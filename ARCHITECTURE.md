# Premier Dashboard — Architecture

Private executive management platform over **Odoo 19 Enterprise**, read-only.
Odoo is the single authoritative source of business data. This platform never writes
business records to Odoo.

---

## 1. System shape

```
                      ┌──────────────────────────────┐
                      │  Odoo 19 Enterprise (SaaS)   │
                      │  your-company.odoo.example       │
                      │  JSON-2 External API         │
                      └──────────────┬───────────────┘
                                     │ HTTPS, Bearer API key
                                     │ READ-ONLY allowlist
                 ┌───────────────────▼────────────────────┐
                 │  Integration layer (backend only)      │
                 │  OdooClient → Provider (Mock | Real)   │
                 │  SSRF guard · circuit breaker · retry  │
                 └───────────────────┬────────────────────┘
                                     │ typed DTOs
                 ┌───────────────────▼────────────────────┐
                 │  Sync engine (queued, checkpointed)    │
                 │  Horizon workers · per-model cursors   │
                 └───────────────────┬────────────────────┘
                                     │ idempotent upserts
                 ┌───────────────────▼────────────────────┐
                 │  PostgreSQL — local mirror + local-only│
                 │  data (targets, brands, prefs, audit)  │
                 └───────────────────┬────────────────────┘
                                     │
                 ┌───────────────────▼────────────────────┐
                 │  Analytics / KPI engine (single source │
                 │  of truth for every number shown)      │
                 └──────┬──────────────────────┬──────────┘
                        │                      │
         ┌──────────────▼──────┐      ┌────────▼───────────────┐
         │ Vue 3 dashboard (SPA)│     │ REST API v1 (Sanctum)  │
         │ dashboard + admin   │      │  → Flutter iOS/Android │
         └─────────────────────┘      └────────────────────────┘
```

**Modular monolith.** One Laravel application, hard internal module boundaries.
No microservices, no Kubernetes, no message broker beyond Redis queues.

---

## 2. Module boundaries (`backend/app/Domain/*`)

### The shared kernel

Two namespaces are depended on by almost everything and are excluded from the table below, because
listing them on seventeen rows would say nothing:

- **`Analytics\Support`** — `Money`, `Metric`, `Unavailable`, `DateRange`, `BusinessTime`,
  `UnitBasis`, `Freshness`. The vocabulary a figure is expressed in. Nine of the sixteen other
  domains use it.
- **`Support`** — `Redactor`, `Figures`, `DataVersion`.

They are a kernel by use rather than by name, and `Analytics\Support` is not itself dependency-free:
`Freshness` reads `Sync\MapperRegistry` and `Odoo\Contracts\OdooProvider`, so a module that uses it
transitively touches the sync layer. That is a known edge and the reason `Freshness` is the one file
in the kernel worth arguing about, not an invitation to add more.

### The modules

One row per directory under `backend/app/Domain`, and the **"may depend on" column is what the tree
actually imports** — read with `grep -rhoP '^use App\\Domain\\\K[A-Za-z]+' app/Domain/<module>/`
and held by `ModuleBoundaryTest`.

| Module | Owns | May depend on |
|---|---|---|
| `Access` | Users, roles, permissions, company and legal-entity scope, 2FA, audit, and OPS5's federated sign-in: verifying a provider's ID token, and the links that are the only route from one to an account here | `Platform` |
| `Ai` | The assistant: tools, grounding, privacy minimisation, benchmarks | `Access`, `Analytics`, `Business`, `Intelligence`, `Legal`, `Quality`, `Reporting`, `Research`, `Strategy` |
| `Analytics` | KPI service, aggregations, trends, P&L, ageing | `Access`, `Intelligence`, `Money`, `Odoo`, `Sync` |
| `Approvals` | The shared approval primitive: payload digests, dual control, expiry, single use | `Access` |
| `Budgeting` | Targets and plans the owner enters themselves | `Access`, `Analytics`, `Business`, `Intelligence`, `Money` |
| `Business` | Business profiles, global search, company semantics | `Access`, `Analytics`, `Intelligence`, `Money` |
| `Connect` | V7: how a source outside is reached and read: accounts and their secrets, the manifest of a connector, the one way out, runs, files and messages. It only ever reads | `Access`, `Approvals`, `Fabric` |
| `Consolidation` | Adding the books of a group's companies together across Odoo accounts: who belongs and how, the policy, the group's accounts, verified dealings, the group's own entries, and each report with every part it is made of | `Access`, `Approvals`, `Money`, `Reporting` |
| `Dashboards` | Dashboards the owner composes, and their widgets | `Access`, `Analytics`, `Business`, `Intelligence` |
| `Enterprise` | V7's Enterprise Connectivity & Operational Intelligence Center: what those facts mean for a company, in views the server tells and both clients draw | `Access`, `Analytics`, `Approvals`, `Budgeting`, `Business`, `Connect`, `Consolidation`, `Fabric`, `Intelligence`, `Legal`, `Money`, `Notifications`, `Reporting`, `Research`, `Strategy` |
| `Fabric` | V7: what the sources said, kept as records and as facts, what of it is one thing, what settles what, who is believed, and what happened | `Access`, `Approvals`, `Money` |
| `Intelligence` | The analytics engine: dimensions, metrics, queries, insights, forecasts, reorder, ABC | `Access`, `Analytics`, `Budgeting`, `Business`, `Money`, `Quality`, `Reporting`, `Tax` |
| `Legal` | V4's Legal & Compliance Center: legal entity onboarding, jurisdictions, authorities, dated legal facts, country packs and the rules in them, obligations, M4's tax position, and §18's governance acts — what a body decided here, kept in a separate table from the proof an authority registered it | `Access`, `Approvals`, `Money`, `Research` |
| `Money` | Decimal arithmetic, currency precision, FX conversion, the rate calendar | — |
| `Navigation` | Drilldown targets and the map from a figure to the list behind it | `Access` |
| `Notifications` | Detectors, rule resolution, thresholds, quiet hours, dedupe, push transports | `Access`, `Analytics`, `Budgeting`, `Intelligence`, `Money` |
| `Odoo` | The client for JSON-2, JSON-RPC and XML-RPC, providers, method allowlist, discovery, the names each release uses, capability map, the SSRF guard | `Business` |
| `Platform` | Outside-service connections the owner configures themselves (monitoring, social sign-in), the platform's own error store, served locale bundles, and the state stamp the clients watch | `Access` |
| `Quality` | The Data Quality Center's conditions | `Analytics`, `Business`, `Money`, `Odoo`, `Reconciliation`, `Tax` |
| `Reconciliation` | What Odoo and the mirror each make the money add up to | `Money`, `Odoo`, `Sync` |
| `Reporting` | Report definitions, record sources, PDF/XLSX/CSV exporters, export jobs | `Access`, `Analytics`, `Budgeting`, `Business`, `Intelligence`, `Money`, `Quality`, `Tax` |
| `Research` | V5's public retrieval, for law as for strategy: addresses and rules for hosts, reading, rendering, search, extraction, pages with their versions, public observations, visits, and the limits of all of it as a port. Its rows are shared and name nobody | `Access` |
| `Strategy` | V5's Strategic Intelligence Center: the switch, the profile of a company in versions, evidence, scores, outside parties, and the ports and interfaces its parts meet in | `Access`, `Analytics`, `Approvals`, `Business`, `Intelligence`, `Money`, `Notifications`, `Research` |
| `Support` | Redaction, figure formatting, data versioning | `Money` |
| `Sync` | Jobs, checkpoints, cursors, mappers, error capture | `Business`, `Money`, `Odoo`, `Tax` |
| `Tax` | Tax categories, classification, registration consistency | `Access` |
| `Workforce` | V6's AI Workforce Center: offices of one company or of a group, who works in them, on what, for whom and with which result, and the events of all that. It holds no figure, no rule of law, no strategy and no model of its own | `Access`, `Ai`, `Approvals`, `Business`, `Intelligence`, `Legal`, `Money`, `Notifications`, `Reporting`, `Research`, `Strategy` |

`Access` depends on `Platform` for one thing only: federated sign-in reads Google's and
Apple's `client_id` — and whether the owner has enabled either at all — from the integration
vault, which is `Platform`'s. The alternative is a second place where a provider's credentials
live, and OPS1 built that vault precisely so there would not be one. The dependency is
deliberately one-way: `Platform` knows nothing about authentication, and `FederatedToken` reads
the vault without writing to it.

`Ai` depends on `Legal` so that the legal officer answers from recorded obligations, approved rules
and their citations rather than from a model's memory of the law. Also one-way: `Legal` knows
nothing about a model, and the tools import only `Legal\Workspace`, whose readings decide what may
leave — no sensitive fact value, no stored rule trace — before a tool ever sees it.

`Consolidation` is the one place where figures of several Odoo accounts are added together. It is
asked for on purpose, costs three permissions of its own and the holding of every company in it, and
rests on what one person put up and another approved. Everything else keeps companies and accounts
apart as before. It reads the mirrored ledgers through `Reporting\Statements`, and what the registers
of legal entities know comes to it through two ports answered in `app/Providers/Consolidation`, so it
imports neither `Legal` nor `Odoo`.

`Strategy` works no money out: a figure comes from the engines through `Strategy\Figures`, and nothing in
it reads a mirrored table. It imports neither `Legal` nor `Ai` nor `Odoo`; what they know comes through the
ports in `Strategy\Ports`, answered in `app/Providers/Strategy`, each with an answer of its own while nobody
stands behind it. `Research` knows of neither officer, and no row of it says who asked or why.

`Workforce` stands above all of them: it may use what `WorkforceBoundaryTest` lists, and none of them imports it. Where an older module has
something to tell it, that is an event or an interface of the older one, answered in `app/Providers/Workforce`.
Its pieces meet in `Workforce\Contracts`, each with an empty answer in `Workforce\Missing` while nobody stands
behind it.

`Connect`, `Fabric` and `Enterprise` are V7. A credential, a fact and a conclusion have different guards, so they are three: `Connect` is the
only way to a source outside and can only ask, `Fabric` keeps what was said with where it came from, `Enterprise` reads it through the engines
and never adds money itself. `Workforce` stands above them, the older modules know none of them, and what they may ever use is held by
`EnterpriseBoundaryTest`.

**This table was wrong in both directions until the pre-V4 review.** It had nine rows for a tree
with seventeen directories — silent about `Intelligence` and `Ai`, the two largest — and the
dependency column was aspirational rather than measured: seven of its eight real rows named fewer
modules than the code imports, and the ninth row, `Settings`, described a directory that does not
exist. The paragraph below said the rules were enforced by an architecture test, and the test's
`Domain/Settings` case asserted nothing at all, because its source-walker returns early on a path
that is not a directory.

What it is now is a description, not an aspiration. A row that is narrower than the imports is a
row somebody has to be able to act on, and nobody could act on nine rows that were all wrong at
once. The way to narrow an edge is to remove the import and then the row, in that order, with the
test red in between.

Rules enforced by an architecture test (`backend/tests/Architecture/LayeringTest.php` and
`ModuleBoundaryTest.php`, run as their own PHPUnit suite — `php artisan test tests/Architecture`):

0. Every module in the table exists on disk, and imports nothing the table does not name.
   `ModuleBoundaryTest` is this rule, and it fails both ways: an undeclared import, and a declared
   dependency the module no longer has.
1. `Business`, `Access` and `Models` must **not** reference `Odoo` or `Sync`. (`Settings` was in
   this list and is not a directory.)
2. Only `Odoo` may perform outbound HTTP to the Odoo host. The push transports reach Google
   and Apple with their own credentials, which this rule does not cover.
3. `Http` (controllers/resources) must not touch `Odoo` directly — only `Analytics`/`Business`.
   The two administration screens for the connection itself, and the Odoo request guard, are
   named exceptions in the test.
4. No `float` type-hints or `(float)` casts anywhere under `Domain/Money` or `Domain/Analytics`.

---

## 3. Read-only guarantee (defence in depth)

Four independent layers; **all four must hold**:

1. **Method allowlist** — `OdooClient` refuses any method outside
   `search, search_read, search_count, read, read_group, formatted_read_group, fields_get,
   name_search, web_search_read, web_read_group, search_fetch, has_access, check_access_rights,
   get_views, has_group`. Everything else, `default_get` among it, throws `ForbiddenOdooMethod`
   *before* a socket is opened.
2. **Model allowlist** — only models registered in the capability map are reachable.
3. **HTTP guard** — the Odoo HTTP middleware rejects any request whose JSON body contains a
   mutating method name, as a belt-and-braces check against allowlist bypass.
4. **Odoo-side permissions** — the integration must use a *dedicated* Odoo user whose access
   rights grant read only. Documented in `SECURITY.md`; verified by
   `php artisan odoo:verify-readonly`, which asks Odoo for each kind of record whether that user
   may write, create or delete, and never tries to. API keys are **not** inherently read-only.

There is **no** generic Odoo RPC proxy endpoint. The frontend can never name an Odoo model
or method; it names *our* endpoints only.

---

## 4. Data flow and freshness

Clients never call Odoo. They read the local mirror through the KPI engine, so every
response carries:

```json
"meta": {
  "currency": "KWD",
  "companies": [1,2],
  "data_as_of": "2026-12-13T09:12:44Z",
  "freshness": { "state": "fresh|stale|failing", "age_seconds": 73, "worst_model": "account.move" },
  "demo": false
}
```

`state` is `stale` once the oldest relevant model checkpoint exceeds its interval ×3, and
`failing` when the circuit breaker is open or the last sync errored. The UI **always**
surfaces `stale`/`failing` as an amber/red banner. Stale data is never presented as live.

A shipped phone build can fall behind this backend in a way the web dashboard cannot, so
every request from the app carries `X-Premier-Contract` and every response carries the number
this deployment serves (`premier.api.contract`). A build older than
`premier.api.oldest_supported_client` is refused with 426 before its token is even read; a
build newer than the server is refused with 409. The number is bumped only for a change an
existing client cannot survive. The failure this prevents is not a crash — it is an old build
reading a renamed field, finding nothing, and drawing a dash where a figure belongs.

**Demo mode never silently substitutes for a failed real sync.** `demo` is a deliberate,
persisted application mode; when the real provider fails, the app shows the failure.

---

## 5. Company scoping

Company IDs and names are **discovered** from `res.company`, never hardcoded.
Every mirrored business table carries `company_id` (FK to local `companies`).

- Request scope resolves to a set of company IDs from the header/query, intersected with the
  authenticated user's `user_company_access`. Intersection happens in `CompanyScope`,
  server-side, on every request.
- All Eloquent business models use a global `CompanyScoped` scope bound to that set — a query
  cannot escape it without an explicit, audited `withoutCompanyScope()` call (used only by the
  sync engine).
- Shared master records (`res.partner`, products) are mirrored once with a
  `company_id = null` "shared" row plus per-company activity derived from transactions,
  so a contact shared across companies cannot leak another company's transactions.
- Cache keys include a hash of the resolved company set + role + reporting currency, so one
  user can never be served another scope's cached result.

---

## 6. Money

- Stored as `numeric(20,6)` in PostgreSQL, handled as `Brick\Math\BigDecimal` in PHP.
  **No `float` anywhere in a financial path** (enforced by architecture test).
- Every monetary column is stored three ways: `amount_src` + `currency_src`,
  `amount_company` + `currency_company`, and conversion metadata (`rate`, `rate_date`,
  `rate_source`).
- Conversion to the reporting currency happens in `Money\CurrencyConverter` using
  `currency_rates` mirrored from Odoo. A missing rate raises `MissingExchangeRate` —
  the KPI is reported `unavailable`, never silently converted at 1.0.
- Flows (revenue, expense, payments) convert at the **transaction-date** rate.
  Balances (receivables, payables, cash) convert at the **as-of-date** rate.
  Both policies are stated on every report.

---

## 7. Alerts

The notification engine is a scheduled read over the same mirror the dashboard reads, so an
alert can never disagree with the figure a screen shows. `docs/NOTIFICATIONS.md` is the full
reference; the shape is:

```
schedule ─▶ NotificationEngine ─▶ 9 detectors ─▶ Candidate ─▶ NotificationDispatcher
                   │                                               │
            watermark in app_settings                    recipients → rules → dedupe
                   │                                               │
            skipped while a backfill runs                 notifications row + SendPushNotification
```

- A **detector** reads the mirror and yields `Candidate` objects. It knows nothing about
  users, rules or channels, and it never writes.
- The **dispatcher** decides who hears about a candidate: the permission the type requires,
  then company access, then that user's resolved rule (enabled, minimum amount, quiet hours),
  then a dedupe key. One candidate becomes zero or many notification rows.
- The **watermark** is the moment the previous pass *started*, never the moment it finished,
  for the same reason the sync cursor anchors on the start of a run.
- Detectors are isolated: one throwing is logged and the rest of the pass still runs.
- Push carries a headline and an identifier only. Figures stay behind authentication; the
  app fetches them when the notification is opened.

Two kinds of candidate behave differently on a first run. An **event** (an order was placed, a
payment landed) is suppressed if it predates the first pass, because announcing a year of
history is noise. A **position** (stock is low, a target was reached) is announced, because it
is true now.

---

## 8. Decisions and trade-offs

| Decision | Rationale |
|---|---|
| Modular monolith, not microservices | Two companies, one owner, one deployment. Operational simplicity beats service isolation here. |
| Local mirror rather than live Odoo queries | Odoo Online rate limits and latency make per-request querying unusable for dashboards; also gives offline resilience and sub-second KPIs. |
| PostgreSQL over MySQL | `numeric` semantics, window functions, partial indexes, and `jsonb` for capability maps. |
| A Vue SPA served by Laravel, over Inertia | The REST API had to exist for the mobile app regardless. Inertia would have meant a second way to fetch the same figures, with its own auth path and its own serialisation of a metric envelope. One API, two clients, is less to keep honest. |
| `brick/math` for the money arithmetic | A typed `BigDecimal` API with an ext-gmp/bcmath fast path, rather than bare `bc*` string calls. It is not a reason to leave the extension out: `composer.json` declares `ext-bcmath` because `Quality\Checks\OdooReconciliationDiscrepancies` calls `bccomp`, `bcmul` and `bcdiv` directly, and a host without it fatals inside the Data Quality Center. |
| Mock provider from day one | Development and the whole test suite run with zero Odoo credentials; the real provider is a drop-in swap. |
| JSON-2 first, JSON-RPC or XML-RPC where an Odoo has no JSON-2 | JSON-2 is the external API Odoo supports from version 19 on. An Odoo before that has only the older two, which the source of 19.0 says are to go in Odoo 22. One client asks over all three, so the allowlist and the guards are the same. |
| Read-only verified on the Odoo side too | An API key inherits its user's rights — application-level allowlisting alone is not a guarantee. |

---

## 9. Repository layout

```
backend/          Laravel 13 · API v1 · the Vue 3 dashboard and admin panel
  app/Domain/     the nine modules above
  app/Http/       controllers, middleware, resources, requests
  database/       migrations, factories, seeders (incl. the demo dataset)
  resources/js/   Vue 3 · Vite · Tailwind 4 · ECharts — components, pages, stores, i18n, lib
  tests/          PHPUnit: Unit/Money, Feature/{Access,Analytics,Odoo,Reporting}
mobile/           Flutter 3.50 · http · fl_chart · ChangeNotifier, no state package
infrastructure/   Dockerfile, compose (dev/prod), nginx, php-fpm, env template
docs/             DESIGN_SYSTEM · KPI_DEFINITIONS · ODOO_INTEGRATION · RELEASE · openapi.json
scripts/          encrypted backup and restore
.github/workflows CI: backend, dashboard, mobile
```
