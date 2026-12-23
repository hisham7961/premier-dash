# Premier Dashboard

A private executive management platform for monitoring the owner's companies through one
dashboard, powered by a **strictly read-only** integration with Odoo 19 Enterprise.

| Surface | Stack |
|---|---|
| Executive web dashboard + admin panel | Laravel 13 · Vue 3 · Vite · Tailwind 4 · ECharts |
| iOS & Android app | Flutter 3.50 · http · fl_chart |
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

[PROJECT_STATUS.md](PROJECT_STATUS.md) is the honest account: what is built, what has been
run, and what has not. In short — the backend, the dashboard and the mobile app are code
complete and their tests pass; the live Odoo connection has never been attempted, no push
notification has ever been sent through a real transport, no mobile binary has been built,
and nothing has been deployed.

## Tests

```bash
cd backend && php artisan test     # 194 tests
cd mobile  && flutter test         # 26 tests
```

Screens are checked by rendering them against captured API payloads and looking at the
result — `tools/screens/README.md`.

The tests are weighted towards the things that would be worst to get wrong: decimal money,
company isolation, authorisation, the read-only guarantee over Odoo, and what the alert
engine refuses to notice.
