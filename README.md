# Premier Dashboard

A private executive management platform for the owner's companies: sales, finance, stock and customers
in one dashboard, one Legal & Compliance Center beside them, one Strategic Intelligence Center over
both, one AI Workforce Center whose digital employees work with all three, and one Enterprise Connectivity &
Operational Intelligence Center for the systems beside Odoo and what they mean together. It reads Odoo and those
systems and is **strictly read-only** there.

| Surface | Stack |
|---|---|
| Executive web dashboard + admin panel | Laravel 13 · Vue 3 · Vite · Tailwind 4 · ECharts |
| iOS & Android app | Flutter 3.50 · http · fl_chart |
| Backend & API | Laravel 13 · PHP 8.3 · PostgreSQL 16 · Redis · Horizon · Sanctum |
| Integration | Odoo 14.0 to 20.1 over JSON-2, JSON-RPC or XML-RPC, several accounts side by side (read-only allowlist). Only 19.0 over JSON-2 was ever read on a real server |

This is a private internal business application. It is **not** a SaaS product: there is no
public registration, no subscription billing and no tenancy. Odoo remains the single
authoritative source of business data, and this platform **never writes to it**.

---

## Documentation

| Document | What it covers |
|---|---|
| [docs/v7/FINAL_OWNER_REPORT_AR.md](docs/v7/FINAL_OWNER_REPORT_AR.md) | The state of this release, V7, in Arabic: what is built, tested and open, and what the owner has to do and decide |
| [docs/v7/USER_GUIDE.md](docs/v7/USER_GUIDE.md), [docs/v7/RUNBOOKS.md](docs/v7/RUNBOOKS.md) | The Enterprise Connectivity & Operational Intelligence Center for whoever uses it, with pictures, and what to do when something is not as it should be |
| [docs/v7/CONNECTORS.md](docs/v7/CONNECTORS.md), [docs/v7/OWN_SYSTEMS_CONTRACT.md](docs/v7/OWN_SYSTEMS_CONTRACT.md) | Every system that can be connected, what it tells and does not tell, the rights to choose there, and the shape an own system answers in |
| [docs/v7/ARCHITECTURE_AND_REUSE.md](docs/v7/ARCHITECTURE_AND_REUSE.md), [docs/v7/FIGURES_AND_TRUST.md](docs/v7/FIGURES_AND_TRUST.md), [docs/v7/SECURITY_AND_PRIVACY.md](docs/v7/SECURITY_AND_PRIVACY.md) | Its design, how a figure comes about and how sure it is, and what keeps companies, keys and people apart |
| [docs/v7/REQUIREMENT_COMPLETION_MATRIX.md](docs/v7/REQUIREMENT_COMPLETION_MATRIX.md), [docs/v7/TEST_EVIDENCE.md](docs/v7/TEST_EVIDENCE.md), [docs/v7/INDEPENDENT_REVIEW.md](docs/v7/INDEPENDENT_REVIEW.md) | Every requirement of V7 with its state and evidence, what was run and found, and what the independent review found |
| [docs/v7/RESUME_HERE.md](docs/v7/RESUME_HERE.md) | Where the work stands, for whoever goes on |
| [docs/v6/FINAL_OWNER_REPORT_AR.md](docs/v6/FINAL_OWNER_REPORT_AR.md) | The release before, V6, in Arabic |
| [docs/v6/REQUIREMENT_COMPLETION_MATRIX.md](docs/v6/REQUIREMENT_COMPLETION_MATRIX.md), [docs/v6/TEST_CLUSTERS.md](docs/v6/TEST_CLUSTERS.md) | Every requirement of V6 with its state, evidence and tests |
| [docs/v6/OPERATORS_GUIDE.md](docs/v6/OPERATORS_GUIDE.md) | The AI Workforce Center day by day: turning it on, stopping it, its workers, its clock, models and money |
| [docs/v6/UPGRADE.md](docs/v6/UPGRADE.md), [docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md](docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md) | From the release before to V6, the ways back, and what it asks of the machine |
| [docs/v6/WORKFORCE_ORGANIZATION_AND_STUDIO.md](docs/v6/WORKFORCE_ORGANIZATION_AND_STUDIO.md), [docs/v6/ORCHESTRATION_AND_HUMAN_AI_COLLABORATION.md](docs/v6/ORCHESTRATION_AND_HUMAN_AI_COLLABORATION.md), [docs/v6/MEMORY_ACADEMY_AND_EVALUATION.md](docs/v6/MEMORY_ACADEMY_AND_EVALUATION.md) | Who works in an office and how one is written, how work is planned, shared and handed on, and what is remembered, taught and tested |
| [docs/v6/GOVERNANCE_ISOLATION_AND_APPROVALS.md](docs/v6/GOVERNANCE_ISOLATION_AND_APPROVALS.md), [docs/v6/ARCHITECTURE_AND_REUSE.md](docs/v6/ARCHITECTURE_AND_REUSE.md) | What an AI employee may do and who decides it, and what V6 reuses of the platform and added to it |
| [docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md](docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md), [docs/v6/VIRTUAL_OFFICE_COMPONENT_AND_ASSET_REGISTER.md](docs/v6/VIRTUAL_OFFICE_COMPONENT_AND_ASSET_REGISTER.md) | The virtual office: which record is drawn as what, and where every file of it comes from, with its licence |
| [docs/v5/FINAL_OWNER_REPORT_AR.md](docs/v5/FINAL_OWNER_REPORT_AR.md), [docs/v5/REQUIREMENT_COMPLETION_MATRIX.md](docs/v5/REQUIREMENT_COMPLETION_MATRIX.md) | The release before V6, V5, and every requirement of it with its state, evidence and tests |
| [docs/UPGRADE.md](docs/UPGRADE.md), [docs/v5/UPGRADE.md](docs/v5/UPGRADE.md), [docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md](docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md) | From the release before to this one, turning the strategic center on, and the ways back |
| [docs/v5/NAVIGATION_AND_PARITY.md](docs/v5/NAVIGATION_AND_PARITY.md) | The pages of the Strategic Intelligence Center on both clients |
| [docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md](docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md), [docs/v5/ISOLATION_SECURITY_AND_APPROVALS.md](docs/v5/ISOLATION_SECURITY_AND_APPROVALS.md) | What is read on public pages and how, what leaves the platform, and what holds each threat |
| [docs/v5/ARCHITECTURE_AND_REUSE.md](docs/v5/ARCHITECTURE_AND_REUSE.md) | What V5 reuses of the platform, and what it added |
| [docs/pre-v5-review/READINESS_DECISION.md](docs/pre-v5-review/READINESS_DECISION.md) | The round before V5: what was found, corrected, decided and measured |
| [docs/v4/FINAL_OWNER_REPORT_AR.md](docs/v4/FINAL_OWNER_REPORT_AR.md), [docs/v4/REQUIREMENT_COMPLETION_MATRIX.md](docs/v4/REQUIREMENT_COMPLETION_MATRIX.md) | The release before V5, V4 |
| [ARCHITECTURE.md](ARCHITECTURE.md) | System shape, module boundaries, read-only guarantee, decisions |
| [SECURITY.md](SECURITY.md) | Threat model, Odoo user setup, key rotation, hardening checklist |
| [DEPLOYMENT.md](DEPLOYMENT.md) | VPS deployment, Docker, backups, rollback |
| [docs/RUNBOOK.md](docs/RUNBOOK.md), [docs/LIMITS.md](docs/LIMITS.md) | What to do when something is wrong, and every ceiling of the platform |
| [docs/v4/LEGAL_NAVIGATION_AND_PARITY.md](docs/v4/LEGAL_NAVIGATION_AND_PARITY.md), [docs/LEGAL_CAPABILITIES.md](docs/LEGAL_CAPABILITIES.md) | The pages of the Legal & Compliance Center on both clients, and what it can do |
| [docs/v4/ARCHITECTURE_AND_REUSE.md](docs/v4/ARCHITECTURE_AND_REUSE.md) | What V4 reuses of the platform, and what it added |
| [docs/KPI_DEFINITIONS.md](docs/KPI_DEFINITIONS.md) | Every financial formula, date basis and unavailability rule |
| [docs/DESIGN_SYSTEM.md](docs/DESIGN_SYSTEM.md) | Tokens, components, RTL rules, accessibility |
| [docs/ODOO_INTEGRATION.md](docs/ODOO_INTEGRATION.md) | Clients, releases, model mapping, capability detection, sync |
| [docs/NOTIFICATIONS.md](docs/NOTIFICATIONS.md) | Alert types, rule precedence, thresholds, dedupe keys, push setup |
| [docs/RELEASE.md](docs/RELEASE.md) | Android & iOS build, signing, store listings and privacy worksheets |

---

## Quick start (demo mode — no Odoo credentials needed)

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed          # roles, permissions, owner, demo dataset
npm install && npm run build
php artisan serve
```

The owner account is created with a password nobody knows and `must_change_password` set.
Give it one:

```bash
php artisan premier:reset-password --email=you@example.com
```

The app starts in **demo mode** against two fictional companies in two currencies, with a
permanent "Demo data" badge in the header. Nothing in demo mode touches Odoo.

Mobile:

```bash
cd mobile
flutter pub get
flutter run --dart-define=PREMIER_API_BASE=http://10.0.2.2:8000/api/v1
```

`10.0.2.2` is the Android emulator's name for the host machine. Without the `--dart-define`
the app asks for the server address on first launch and keeps it on the device.

Or with Docker:

```bash
docker compose -f infrastructure/docker-compose.dev.yml up -d
```

---

## Connecting the real Odoo

Development and the whole test suite run without Odoo credentials. Switching to live data is
a deliberate, owner-authorised action:

1. In Odoo, create a **dedicated integration user** with read-only access rights
   (see [SECURITY.md](SECURITY.md) — do **not** use the owner's administrator account).
2. Generate an API key for that user. From Odoo 18 on it ends after at most three months, unless an
   administrator of Odoo allows more; keys of older versions have no end.
3. In **Administration → Odoo connection**, paste the key and run **Test connection**.
4. Read the per-model capability table the test produces. It reports, for every model,
   whether the integration user can read it **and whether it can write it**. A model
   reported writable is a misconfiguration to fix in Odoo, not a result to accept. Only the
   right to keep files (`ir.attachment`) is printed without failing the check: Odoo gives it to
   every user.
5. Switch the provider from the mock to live, then run the first sync.

Until step 3 the platform stays on the mock provider. It never falls back to demo data when
a real sync fails: a failure is reported as a failure.

---

## Status

The [final report](docs/v6/FINAL_OWNER_REPORT_AR.md) is the honest account of V6: what is built, what was run
and with what result, and what nobody has tried. In short: the workforce center arrives off and empty. Its digital
employees publish, buy and contact nothing, write nothing to Odoo, and pay for nothing without an approved budget; what
the office shows comes from records alone. No real model, provider, phone or graphics card was used, no accountant or
lawyer has looked at the answers of the trials, and nothing is deployed until the owner orders it. [PROJECT_STATUS.md](PROJECT_STATUS.md) is the state of the first release and is kept as it was.

## Tests

```bash
cd backend && php artisan test     # needs PostgreSQL 16 and Redis; in eight parts in CI
cd backend && npm test
cd mobile  && flutter test
```

Screens are checked by rendering them against captured API payloads and looking at the
result — `tools/screens/README.md`.

The tests are weighted towards the things that would be worst to get wrong: decimal money,
company isolation, authorisation, the read-only guarantee over Odoo, and what the alert
engine refuses to notice.
