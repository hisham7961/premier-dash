# The second container, and what it had to be told

The review resumed in a fresh container after the first account reached its weekly limit. None
of the first container's state survived: no `vendor/`, no `node_modules/`, no Flutter, no
Postgres role, no databases, no `.env`. This file records what restoring it took and what the
restoration itself found, so a third session does not rediscover any of it.

## Restoration

| Step | Detail |
|---|---|
| Clone | `main` is a one-file repository; the tree lives only on `claude/affectionate-cray-1vk336`. `git clone --depth 1` then `git fetch --depth=200 origin claude/affectionate-cray-1vk336`. |
| PHP | 8.3.6 present. `composer install` needs ~25 min here: `codeload.github.com` is refused by the network policy, so Composer falls back to a git clone per package (117 packages, 6 GB of VCS cache). |
| **`ext-bcmath`** | **Absent, and must be installed** — `apt-get install php8.3-bcmath`. See the finding below. |
| `pdftotext` | Absent, and the report assertions read rendered PDFs back with it — `apt-get install poppler-utils`. |
| Node | 22.23.5 present; `npm install` from `backend/` takes about a minute. |
| Postgres | `service postgresql start`. Role `premier` does not exist: create it, and set `pg_hba.conf` to `trust` on `127.0.0.1/32` because `.env.example` carries an empty `DB_PASSWORD`. Databases `premier_v1`–`premier_v24` plus `premier_dashboard_test` are created by hand; `RefreshDatabase` migrates them. |
| Redis | `service redis-server start` (its `ulimit` line fails and does not matter). |
| Flutter | Absent. 3.50.3 — the version CI pins — from `storage.googleapis.com/flutter_infra_release`, extracted to `/opt/flutter`, then `git config --global --add safe.directory /opt/flutter` and `flutter config --no-analytics`. |
| `.env` | `cp .env.example .env`, set `DB_USERNAME=premier`, then `php artisan key:generate`. |

## The baseline, re-measured here

Every figure below was produced in this container at `ee661d5` and matches
`REVIEW_SCOPE.md` exactly. The baseline is therefore reproducible, and a later divergence is a
real divergence rather than a different machine.

| Command | Result here | Baseline |
|---|---|---|
| `php artisan test` | 3,381 passed, 1 skipped, 0 failed | same |
| `npm test` | 330 passed, 0 failed | same |
| `npm run build` | green | same |
| `flutter test` | 999 passed, 1 skipped, 0 failed | same |
| `flutter analyze --no-pub` | no issues found | same |
| `dart format --set-exit-if-changed lib test` | 146 files, 0 changed | same |
| `vendor/bin/pint --test` | passed | same |
| `premier:openapi --check` | up to date | same |
| `premier:metrics-doc --check` | matches the registries | same |
| `premier:ai-corpus --check` | matches — 302 cases, `8dd019d11b647d48` | same |

The corpus has moved since: Phase D added one case and the artefact is now 303 at
`427babef7d698111`. The row above is the baseline measurement and is left as measured.
| GitHub CI at `ee661d5` | 7 of 7 green (`gh api .../check-runs`) | 7 of 7 at `09efaa8` |

## What restoring it found

**`composer.json` does not declare `ext-bcmath`, and the application calls it directly.**

The first `php artisan test` here reported **46 failures**, every one of them
`Call to undefined function bcadd()` / `bccomp()`, across ten test files. 3,335 passed; 3,335 +
46 = 3,381, so the suite is otherwise identical. Installing `php8.3-bcmath` and re-running those
ten files gives 170 passed, 1,625 assertions.

That is an environment fault, not a test fault — but it is only an environment fault because
`composer.json` never says the extension is needed:

    backend/composer.json         "require" names php, bacon/bacon-qr-code, brick/math,
                                  inertiajs/inertia-laravel, laravel/framework, laravel/horizon,
                                  laravel/sanctum, laravel/tinker, openspout/openspout,
                                  pragmarx/google2fa — and no `ext-` entry at all.

    .github/workflows/ci.yml:74   "bcmath is here although the application does not require it:
                                  brick/math uses it when present and falls back to pure PHP
                                  when it is absent"

The second sentence is true of `brick/math`. It is not true of the application, which calls the
extension's functions itself at five lines of one file:

    app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php:265  bccomp(
    app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php:271  bccomp($share, …)
    app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php:348  bccomp($source …)
    app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php:354  bcmul(bcdiv(…))
    app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php:359  bccomp($value, '0', 8)

`infrastructure/Dockerfile:44` does install `bcmath`, so the shipped image is not affected and
this is not a release blocker. What is affected is any host built another way, and any developer
environment: `composer install` succeeds, the application boots, and the Data Quality Center's
Odoo reconciliation check fatals the first time an owner opens it — a fatal in a reporting
surface, from a dependency nothing declares.

Entered in the register as a Phase C chair finding, not a discovery finding: no reviewer in the
discovery round named it, and it was found by running the suite on a machine that happened not
to have the extension.
