# DevOps and production readiness audit

Executive Review Board · devops role · 2026-12-13 · branch
`claude/affectionate-cray-1vk336` at `831c8e7`.

---

## The sentence this report turns on

**Nothing in `infrastructure/` has ever been built or run.**

`infrastructure/Dockerfile` and both compose files were written and reviewed. No image has been
built from them, no container has been started, and `PROJECT_STATUS.md` has said so since
Phase 0. That is honest and it is also the single biggest gap between this product and a
deployment.

Everything below distinguishes **verified** (a command was run here and its output is quoted)
from **written** (the file exists and was read). The backup scripts moved from the second
category to the first in this cycle. The containers have not.

---

## 1. Continuous integration — verified

`.github/workflows/ci.yml`. Three jobs, all required:

| Job | Steps |
|---|---|
| Backend — PHP 8.3 | `composer install` → `pint --test` → `php artisan test` → `premier:openapi --check` |
| Dashboard — Vue 3 | `npm ci` → `npm test` → `npm run build` |
| Mobile — Flutter | `flutter pub get` → `dart format --set-exit-if-changed` → `flutter analyze` → `flutter test` |

**CI is green on `c25885e`** — Backend, Dashboard and Mobile all `completed success`, read
from `gh api repos/hisham7961/premier-dash/commits/c25885e.../check-runs`.

The two runs before it were red, and the reason is DEV-01.

### DEV-01 (P1, fixed · `c25885e`) — the PDF writer looked for Chromium where only this machine keeps it

`config/premier.php` defaulted `exports.chromium_binary` to `/opt/pw-browsers/chromium` — this
container's path, which no server has. CI had been failing on
`ExportTest > every report can be produced in every format` since the PDF writer landed:

```
sh: 1: exec: /opt/pw-browsers/chromium: not found
```

Two things were wrong. A development machine's path was baked into a config default, and a
missing browser produced a 500 with a shell error in it rather than a diagnosis.

**Fixed:** `ReportWriter::browser()` discovers the binary — the configured path first (and it
must be executable), then `/opt/pw-browsers/chromium`, `/usr/bin/chromium`,
`/usr/bin/chromium-browser`, then `command -v` over four names. When there is none, the export
endpoint returns **503 `pdf_unavailable`** naming the formats that do work. The config default
is now `env('CHROMIUM_BINARY')` with no fallback, so no machine's path is assumed.

A red CI run that everyone knows about stops being information. This is the commit that made
the green run mean something again.

---

## 2. Backup and restore — verified, in this cycle

### DEV-02 (P1, fixed · `4550a35`)

`scripts/backup.sh` and `scripts/restore.sh` existed, were documented in `DEPLOYMENT.md`, and
had **never been run**. They reached Postgres only through `docker compose exec postgres`,
which is not how Postgres runs on any machine this project has touched. The restore script's
idea of verification was to print a suggestion that the operator count some rows by hand.

The brief asks for a *tested* restore with fictional data. That is now what exists.

### What the scripts do now

| Script | |
|---|---|
| `scripts/_db.sh` | Resolves the connection from `.env.prod`, falling back to `backend/.env`. Reaches Postgres **directly** when `psql` and `pg_dump` are installed, through `docker compose exec` when they are not — so the same commands work on the compose deployment and on a Postgres host. |
| `scripts/backup.sh` | `pg_dump \| gzip -9 \| age -r <public key>`. The plaintext never touches the disk, not even as a temporary file. Writes the archive, a `.sha256`, and a `.manifest` holding database, source, time, Postgres version, cipher, size and an **exact row count for every table**. Refuses to run without `BACKUP_PUBLIC_KEY`, and refuses to keep an archive under 10 KiB. Retention via `PREMIER_BACKUP_KEEP`, default 14. |
| `scripts/restore.sh` | Verifies the checksum, confirms the identity decrypts the archive **before dropping anything**, restores into `<database>_restore_check` by default, then compares every table against the manifest. |

The asymmetric choice is the right one and predates this review: the server holds only the
**public** key, so the machine making the backups cannot read the backups it has made. Only the
offline private key can.

### Verified, not described

```
$ BACKUP_PUBLIC_KEY=age1… scripts/backup.sh /…/bk
Backing up premier_dashboard on 127.0.0.1:5432 → …/premier-20261213-201622Z.sql.gz.age
done: 1026684 bytes, 57 tables recorded
                                                              real 0m0.958s

$ file …/premier-20261213-201622Z.sql.gz.age
age encrypted file, X25519 recipient
$ grep -ac 'CREATE TABLE' …/premier-20261213-201622Z.sql.gz.age
0

$ BACKUP_IDENTITY=…/premier-backup.key scripts/restore.sh …/premier-20261213-201622Z.sql.gz.age
Verifying checksum…
Checking the key…
Restoring into premier_dashboard_restore_check on 127.0.0.1:5432…
Restored. Comparing against the manifest…
Restore verified: 57 tables, every table in the manifest present and populated as expected.
                                                              real 0m1.275s
```

**And the four failure paths, each exercised:**

| Case | Result |
|---|---|
| One byte flipped in the archive | `Checksum mismatch. This file is not the backup that was taken.` — **exit 4**, nothing touched |
| A different age identity | `That key does not decrypt this archive… Nothing has been changed.` — **exit 6**, nothing touched |
| Manifest expecting one more invoice than came back | `DIFFERS invoices: backup held 1113 rows, restore has 1112` — **exit 5**, the table named |
| Target is the live database | `Refusing to restore over the live database` — **exit 2** |

Exit codes rather than output, so a cron job can act on the answer.

### Two things that were wrong in the first version, and why they mattered

**The manifest used `pg_stat_user_tables.n_live_tup`.** That is a planner estimate and reads
zero for a table nobody has analysed, so the first restore check reported two false mismatches
(`users` and `user_company_access`: "manifest 0, restored 2"). A verification step that cries
wolf is a verification step nobody runs. It now counts exactly, one table at a time, via
`query_to_xml`.

**The wrong key failed with `gzip: stdin: not in gzip format`.** It failed, which is the
important part, but it failed after the target database had been dropped — so a mistyped key
would destroy the database you were protecting and then fail to refill it. The key check now
runs **first**, against a decrypted kilobyte, before anything is dropped.

### What is still not verified

- The compose path (`docker compose exec postgres`), because this container runs Postgres
  natively.
- A restore of a production-sized database. 1 MB in 1.3 s says nothing about 10 GB.
- Off-machine copying. The script says in its own output that it cannot do this: *"A backup on
  the server it backs up is not a backup."*

---

## 3. The containers — written, never built

`infrastructure/Dockerfile`: three stages (composer vendor tree, node assets, `php:8.3-fpm-alpine`
runtime), one image serving four roles — php-fpm, the Horizon worker, the scheduler, and the
public assets nginx serves from a shared volume.

Worth noting for the performance report: the runtime stage installs **`bcmath`**, `intl`,
`opcache`, `pcntl`, `zip` and `redis`. This container has none of those, which means the
production figures should be better than the ones measured in
`DATABASE_PERFORMANCE_AUDIT.md`, not worse.

`infrastructure/docker-compose.prod.yml`: nginx, php, worker, scheduler, postgres, redis, with
named volumes for postgres data, redis data, app storage, logs and public assets.

**None of it has been built.** A Dockerfile that has never been built is a plausible Dockerfile.

### ARC-06 (P2, fixed · `240bef2`) — nginx cancelled its own security headers for `/build/`

```nginx
location /build/ {
    expires 1y;
    add_header Cache-Control "public, immutable";
    try_files $uri =404;
}
```

In nginx, `add_header` in a nested block **discards every inherited `add_header` from the
parent**. The security headers set at server level therefore do not reach anything under
`/build/` — every JavaScript and CSS file the dashboard loads. `X-Content-Type-Options:
nosniff` is the one that matters there.

The application's own responses are unaffected, because those come from PHP via
`SecurityHeaders` middleware, which is why the test suite passes. Fix: repeat the headers
inside the block, or set them with `always` at server level and add nothing in the child.

This is a real defect in a file nobody has executed — which is exactly the category this
section exists to flag.

---

## 4. Operations — written

`DEPLOYMENT.md`, nine sections. Three are worth calling out.

**§7 Monitoring** is specific rather than aspirational:

| Check | Where |
|---|---|
| Is it up | `GET /up` — a plain 200, no authentication, no data |
| Is the sync healthy | Admin → Sync, or `GET /api/v1/admin/sync/status` |
| Is the data fresh | Every analytics response carries `meta.freshness` |
| Is the API key about to expire | 30, 14, 7 and 1 days, in-app and by notification |
| Queue depth | `php artisan horizon:status` |

And the operational detail that only comes from having thought about it: *"Set
`LOG_LEVEL=warning` in production. At `debug` the sync writes a line per record and will fill a
disk in a week."*

**§5 Updating** ends with the right sentence: *"A rollback across a destructive migration is
not a rollback; it is a restore. Which is why §6 matters more than this section."*

**§9 What is deliberately absent** — no load balancer, read replica, Kubernetes, autoscaling,
CDN, APM agent or feature-flag service, with the reasoning stated: *"This is a private
dashboard for one business. Every one of those would be infrastructure to maintain in exchange
for a problem this system does not have."*

That section is this audit's answer to the brief's *"do not create unnecessary
infrastructure"*. Naming what is absent, and why, is what distinguishes a deliberate omission
from an oversight.

### Operator commands — written, not all exercised

`CreateOwner` · `ResetPassword` · `GenerateDemoDataset` · `GenerateOpenApi` ·
`NotificationsEvaluate` · `OdooDiscover` · `OdooInstallKey` · `OdooKeyReminders` · `OdooSync`
(with `--mode`, `--step`, `--pages`, `--reset-mirror`) · `OdooSyncStatus` ·
`OdooTestConnection` · `OdooVerifyReadonly` · `PruneExports` · `SeedBrands`.

The three that exist for the first live connection — `odoo:install-key`,
`odoo:test-connection`, `odoo:verify-readonly` — have been exercised only against the mock
provider. `odoo:verify-readonly` against the real server is the step
`ODOO_INTEGRATION_AUDIT.md` §7 says must not be skipped.

---

## 5. Secrets in the deployment

| | |
|---|---|
| `infrastructure/.env.prod.example` and `backend/.env.example` are committed; `.env` and `.env.*` are gitignored with those two explicitly re-included | verified — `git ls-files` filtered for env returns only the two examples and `mobile/lib/core/env.dart` |
| Odoo API key: `Crypt::encryptString`, hidden from serialisation, redacted from logs | verified by test |
| Backup private key: never on the server | by design — the server holds only the public half |
| `.gitleaks.toml` committed; scan clean across 55 commits and the tree | verified |
| Backups, `*.sql.gz.age`, `*.sha256` and `premier-backup.key` gitignored | added in `4550a35`, so an operator running the script inside the checkout cannot commit the company's financials |

---

## 6. What a deployment would still need, in order

1. ~~**OWN-06** — make the repository private.~~ Withdrawn by the owner on 2026-12-13;
   the repository stays public by instruction. Credentials and business records still
   never enter git.
2. A server, and the first `docker compose up`. **This is where the first real problems will
   appear**, because nothing in `infrastructure/` has been executed.
3. TLS, a domain, and the nginx header fix (ARC-06).
4. **OWN-05** — `php artisan premier:reset-password` for the development owner account, on the
   deployed instance, before anyone else has the URL.
5. `BACKUP_PUBLIC_KEY` generated on a machine that is not the server, the private half stored
   offline, and the nightly cron installed.
6. One restore drill on the real server, reading the last line of `restore.sh`.
7. Then, and only then, **OWN-01** → **OWN-04**: the Odoo connection.

Step 2 is the one nobody can estimate from here.
