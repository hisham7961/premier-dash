# Premier Dashboard

A private executive management platform for monitoring the owner's companies through one
dashboard, powered by a **strictly read-only** integration with Odoo 19 Enterprise.

| Surface | Stack |
|---|---|
| Executive web dashboard + admin panel | Laravel 13 · Inertia · Vue 3 · TypeScript · Tailwind · ECharts |
| iOS & Android app | Flutter 3.50 · Riverpod · Dio · GoRouter · fl_chart |
| Backend & API | Laravel 13 · PHP 8.3 · PostgreSQL 16 · Redis · Horizon · Sanctum |
| Integration | Odoo 19 **JSON-2** External API (read-only allowlist) |

This is a private internal business application. It is **not** a SaaS product: there is no
public registration, no subscription billing and no tenancy. Odoo remains the single
authoritative source of business data, and this platform **never writes to it**.

---

## Documentation

| Document | What it covers |
|---|---|
| [PROJECT_STATUS.md](PROJECT_STATUS.md) | Live build status, what is verified, what is outstanding |
| [ARCHITECTURE.md](ARCHITECTURE.md) | System shape, module boundaries, read-only guarantee, decisions |
| [SECURITY.md](SECURITY.md) | Threat model, Odoo user setup, key rotation, hardening checklist |
| [DEPLOYMENT.md](DEPLOYMENT.md) | VPS deployment, Docker, backups, rollback |
| [docs/KPI_DEFINITIONS.md](docs/KPI_DEFINITIONS.md) | Every financial formula, date basis and unavailability rule |
| [docs/DESIGN_SYSTEM.md](docs/DESIGN_SYSTEM.md) | Tokens, components, RTL rules, accessibility |
| [docs/ODOO_INTEGRATION.md](docs/ODOO_INTEGRATION.md) | JSON-2 client, model mapping, capability detection, sync |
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

The app starts in **demo mode** against two fictional companies in two currencies, with a
permanent "Demo data" badge in the header. Nothing in demo mode touches Odoo.

Mobile:

```bash
cd mobile
flutter pub get
dart run build_runner build --delete-conflicting-outputs
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
```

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
2. Generate an API key for that user. Odoo 19 keys last at most three months.
3. In **Administration → Odoo connection**, paste the key and run **Test connection**.
4. Run **Verify read-only** — this attempts a deliberate write and requires it to fail.
5. Run **Discover companies**, then **Initial sync**.

Until step 3 the platform stays on the mock provider. It never falls back to demo data when
a real sync fails: a failure is reported as a failure.
