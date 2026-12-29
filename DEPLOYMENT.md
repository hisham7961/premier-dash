# Deployment

A private dashboard for one owner and a handful of people. It does not need a cluster. One
small VPS — 2 vCPU, 4 GB, 40 GB — runs the whole thing comfortably, including the sync.

Two ways to run it: **Docker Compose**, which is the recommended one, or **directly on the
host**, which is what to reach for if the owner's provider does not offer Docker.

> **Nothing in this document has been executed end to end.** The container definitions,
> nginx configuration and scripts are written and reviewed but have not been deployed to a
> real host from this repository. Treat the first run as a rehearsal on a staging machine.

---

## 1. What the server needs

| Thing | Version | Why |
|---|---|---|
| PHP | 8.3+ | The application. `bcmath` is **required**, not optional: the Data Quality Center's Odoo reconciliation check calls `bccomp`, `bcmul` and `bcdiv` itself, and a host without the extension boots and then fatals the first time that page is opened. `composer.json` declares `ext-bcmath`, so `composer install` refuses a host that lacks it. |
| PostgreSQL | 16+ | The mirror of Odoo's data |
| Redis | 7+ | Cache, queue and sessions |
| Node | 22+ | Building the dashboard's assets — build-time only, not needed at runtime |
| nginx | 1.25.1+ | TLS and static files. `premier.conf` uses `http2 on;`, which 1.24 rejects as an unknown directive and will not start on. The shipped image is `nginx:1.27-alpine`. |
| Chromium | any current | **Required for PDF export, and for nothing else.** `ReportWriter` prints a report by asking a headless browser for a PDF. With no browser on the machine the five export surfaces answer 503 `pdf_unavailable` and offer CSV and XLSX instead — truthfully, permanently, and with nothing to tell the owner what to install. The Docker image installs it (`infrastructure/Dockerfile`, runtime stage); a host install has to. |
| An Arabic-capable font | any | Required *with* Chromium, not after it. The browser draws with the machine's fontconfig fonts, and a server with none renders an Arabic report as a page of empty boxes — which is worse than no PDF, because it looks like a file. |

| Tesseract with Arabic and English, and poppler | 5, and any current | They read the words on photographs and scanned pages, here on the server. The Docker image installs them; a host install has to. |
| The browser of the research | its own two containers | Only where public pages that a script writes are to be read, which is off as delivered. It takes up to 1 GB of memory and one processor: docs/v5/UPGRADE.md §5. It is not the Chromium above, and shares nothing with it. |
| ClamAV | 1.4 or later | Only where uploaded files are to be scanned for malware, which is off as delivered. It takes 3 to 4 GB of memory beside everything else, so the small server above is not enough for it: docs/RUNBOOK.md §10. |

PHP extensions: `pdo_pgsql`, `mbstring`, `intl`, `zip`, `redis`, `opcache`, `pcntl`, `bcmath`.

### Without Chromium

Nothing else degrades. These are the surfaces that lose their PDF option and keep every other
format: the analytics export (`AnalyticsController`), the what-if comparison
(`WhatIfController`), the budget report (`BudgetController`), the reorder list
(`ReorderController`) and the Reports Centre's own export (`ExportController`). A scheduled
report asked for in PDF is refused the same way, every time it runs.

`CHROMIUM_BINARY` in the environment names the executable when it is somewhere other than
`/usr/bin/chromium`, `/usr/bin/chromium-browser`, `/opt/pw-browsers/chromium` or `$PATH`.

### Without Tesseract and poppler

A photograph or a scanned page is kept, and wherever it is shown it says that nobody has read it. Nothing
else changes. `php artisan premier:read-scans --check` says whether the programs and both languages are
there. Once they are, the same command without `--check` has everything read that was kept meanwhile.
docs/RUNBOOK.md §11 says how well they read, what it takes and how to switch it off.

---

## 2. Docker Compose

```bash
git clone https://github.com/hisham7961/premier-dash.git
cd premier-dash

cp infrastructure/.env.prod.example .env.prod
chmod 600 .env.prod
$EDITOR .env.prod                 # fill in every blank; generate APP_KEY on this machine
```

Generate the application key on the server. Copying one from anywhere else means two
installations share an encryption key, and the Odoo API key is encrypted with it:

```bash
docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
```

This is exactly what `php artisan key:generate --show` produces for the configured
`AES-256-CBC` cipher, and it needs nothing from the clone. The command this replaced ran
`artisan` inside `backend/`, which at this point in the procedure has no `vendor/` — the clone
is three commands old and nothing has installed the autoloader yet, so it exited with
`Failed to open stream: backend/vendor/autoload.php`.

Put the certificate where nginx expects it — `infrastructure/nginx/tls/fullchain.pem` and
`privkey.pem` — then:

```bash
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod up -d --build
```

The entrypoint builds the config, route and view caches, and the `migrate` container brings in the
schema, the permissions and the roles before anything else starts. Watch the first boot:

```bash
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod logs -f migrate php worker
```

Create the owner's account. The password is typed at a hidden prompt and never appears in
the shell history or in a file:

```bash
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod exec php \
  php artisan premier:create-owner
```

`scripts/tests/deployment.test.sh` carries this section out on a machine nothing else runs on, with
settings and a certificate it makes up, signs in, takes a backup, brings it back and takes everything
away again. The pipeline runs it with the images of every release.

---

## 3. Directly on the host

```bash
cd /var/www
git clone https://github.com/hisham7961/premier-dash.git premier
cd premier/backend

# Chromium and the fonts it draws Arabic with. Required for PDF export; see §1. Without
# these the install comes up and every PDF it is ever asked for is refused.
sudo apt-get install -y --no-install-recommends \
  chromium fonts-noto-core fonts-noto-ui-core
chromium --version

# What reads photographs and scans, in Arabic and in English; see §1. The first brings English with it.
sudo apt-get install -y --no-install-recommends \
  tesseract-ocr tesseract-ocr-ara poppler-utils
tesseract --list-langs                  # ara, eng and osd have to be among them
prlimit --version                       # bounds their memory; part of util-linux, which Debian and Ubuntu always have

composer install --no-dev --optimize-autoloader
cp .env.example .env && chmod 600 .env && $EDITOR .env
php artisan key:generate
php artisan premier:upgrade        # the schema, the permissions and the roles; docs/UPGRADE.md

npm ci && npm run build

php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan storage:link

chown -R www-data:www-data storage bootstrap/cache
```

**`.env.example` is the development template, and five of its values are wrong for a server.**
`$EDITOR .env` above is the only step that fixes them, so it is not optional. Change at least
these, and read the full **hardening checklist in SECURITY.md §11** before the first real
password is set:

| Setting | In the template | On a server | Why it matters |
|---|---|---|---|
| `APP_ENV` | `local` | `production` | `bootstrap/app.php` gates its debug payload on `! app()->isProduction()`, which is open while this says `local`. |
| `APP_DEBUG` | `true` | `false` | Debug pages on a financial dashboard print the stack, the query and the configuration to anyone who triggers an error. |
| `SESSION_SECURE_COOKIE` | `false` | `true` | With `APP_ENV=production` the cookie is never sent over plain HTTP, whatever this says. Until then it is sent as this says, so set both. |
| `LOG_LEVEL` | `debug` | `warning` | See §8: debug logging on a live mirror writes query-level detail about real records. |
| `PREMIER_DEMO_MODE` | `true` | `false` | §4 step 7. The only one of the five an operator cannot miss, because it badges every screen. |

`infrastructure/.env.prod.example`, which §2 starts from, already carries all five production
values. A host install does not, which is the only reason this table is here.

Point nginx's `root` at `/var/www/premier/backend/public` and reuse
`infrastructure/nginx/premier.conf`, changing `fastcgi_pass` to the local socket.

Two processes have to be supervised. Under systemd:

```ini
# /etc/systemd/system/premier-horizon.service
[Unit]
Description=Premier Dashboard queue worker
After=network.target postgresql.service redis.service

[Service]
User=www-data
Restart=always
# Horizon finishes the job in hand before it exits. A sync killed halfway leaves a
# half-written window that the next run has to notice and redo.
KillSignal=SIGTERM
TimeoutStopSec=60
WorkingDirectory=/var/www/premier/backend
ExecStart=/usr/bin/php artisan horizon

[Install]
WantedBy=multi-user.target
```

And the scheduler, which is what actually triggers the syncs, the notification checks and the
API key expiry reminders:

```cron
* * * * * cd /var/www/premier/backend && php artisan schedule:run >> /dev/null 2>&1
```

---

## 4. First run

1. **Sign in** as the owner. The account is created with `must_change_password`, so the only
   thing reachable is the password screen until a new password is set.
2. **Turn on 2FA** immediately, under My account. As soon as there are colleagues, give two of them the
   right to recover accounts, and have each turn on 2FA for themselves. Nobody recovers their own
   account, so without them a lost phone locks the owner out (docs/RUNBOOK.md §9).
3. **Install the Odoo API key**, Admin → Odoo connection. Read SECURITY.md §4 first: the key
   must belong to a dedicated read-only integration user, not to the owner's administrator
   account.
4. **Run the connection test.** It reports, per model, whether it is readable and whether it
   is *writable*. A model reported writable means the Odoo user has more rights than it
   should; fix that in Odoo before syncing.
5. **Switch the provider** from the mock to live, on the same screen. Until this is done the
   platform is in demo mode and every response says so.
6. **Run the first sync** and watch it in Admin → Sync. The first run reads everything and
   takes a while; later runs read only what changed.
7. **Turn demo mode off** — `PREMIER_DEMO_MODE=false` — and re-cache the config.

---

## 5. Updating

[docs/UPGRADE.md](docs/UPGRADE.md) has the whole order for both kinds of installation: the backup
before it, what `premier:upgrade` asks before it changes anything, and the ways back. On the host,
once the backup is taken and verified:

```bash
cd /var/www/premier/backend
php artisan down --render="errors::503"
systemctl stop premier-horizon          # before the code changes, or the old workers load the new classes
git fetch origin
git checkout <tag-or-branch>
composer install --no-dev --optimize-autoloader
php artisan config:clear && php artisan route:clear && php artisan view:clear
php artisan premier:upgrade --dry-run   # what would be done; it stops here where something is missing
php artisan premier:upgrade
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
systemctl restart php8.3-fpm premier-horizon
php artisan up
```

With Docker, `up -d --build` does the same: the `migrate` container runs `premier:upgrade`, and
nothing else starts until it has finished. From a release before the legal centre, stop the old
`nginx`, `worker` and `scheduler` first; docs/UPGRADE.md §2 says why.

**Restart php-fpm on every deployment.** `opcache.validate_timestamps` is off, so PHP does
not notice new files until it is restarted — that is the trade for not stat-ing every file on
every request.

### Rolling back

```bash
cd /var/www/premier/backend
php artisan down --render="errors::503"
systemctl stop premier-horizon

# Only if the release added migrations and its records are not wanted, and before the code changes.
# Read the batch number first:
php artisan migrate:status              # the batch column; the release's migrations share one
php artisan migrate:rollback --batch=<n> --force
php artisan config:clear && php artisan route:clear && php artisan view:clear

git checkout <previous-tag>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
systemctl restart php8.3-fpm && systemctl start premier-horizon
php artisan up
```

**The schema before the code.** The previous release does not have the migrations of the one you are
leaving. With its code in place the rollback answers 0, says "Migration not found" for each of them and
takes nothing back. **All three caches, not the first alone.** A list of routes kept from the newer
release names controllers the older one does not have. Both were tried.
[docs/v4/DEPLOYMENT_AND_ROLLBACK.md](docs/v4/DEPLOYMENT_AND_ROLLBACK.md) §7 has the three ways back.

**`--batch`, not `--step`.** The framework's own option text is the distinction: `--step` is
*"the number of migrations to be reverted"* and `--batch` is *"the batch of migrations
(identified by their batch number) to be reverted"*. A deployment is a batch — `migrate --force`
stamps every migration it ran with one batch number — so a release that added three migrations
is reverted by its batch, and `--step=1` would revert one of the three and leave the schema
half-way between two releases. `--step=N` is also relative to the head of the table rather than
to the release, so a count that was right the day it was written reaches unrelated migrations
once anything else has run.

A rollback across a destructive migration is not a rollback; it is a restore. Which is why
§6 matters more than this section.

### After a release that changes the Odoo field map

The Odoo 19 compatibility release (`2026_12_16_200000_odoo_19_sync_compatibility`, additive
only) makes every sync step ask Odoo for its field map (`fields_get`) before it reads. After
deploying it:

```bash
cd /var/www/premier/backend
php artisan odoo:discover          # refresh the field map now (read-only; sync also does this)
php artisan odoo:data-source       # report demo / live / mixed (read-only)
php artisan horizon:terminate      # or: systemctl restart premier-horizon — workers load the new code
```

Then retry only the models that failed — from **Administration → Synchronisation → Retry
failed**, or from the shell:

```bash
php artisan odoo:sync --step=accounts --step=fiscal_positions --step=partners --step=units_of_measure --step=sales_order_lines --step=purchase_order_lines --step=payments --step=stock_moves --mode=initial
```

A retry never deletes anything. Records already imported stay, a checkpoint moves only when its
model succeeds, and the post-sync passes link rows that were mirrored while their partner,
product or unit was missing.

### Demo leftovers after going live

If the connection served the demo dataset before it was switched to the live Odoo, and the
mirror was not cleared, demo rows whose ids the live Odoo never returned are still in the
tables. `php artisan odoo:data-source` counts them per table, and the dashboard labels the data
as not purely live until they are gone. Nothing removes them automatically.

Removing them is a rebuild of the mirror, and it needs the owner's explicit authorisation:

1. Take and verify a backup first — `BACKUP_PUBLIC_KEY=age1… scripts/backup.sh`, then check
   the manifest (§6).
2. Retry the failed models and re-run `php artisan odoo:data-source`; rows the live sync has
   now reached are no longer counted.
3. Only if leftovers remain **and the owner has approved it**:
   `php artisan odoo:sync --mode=initial --reset-mirror` — this deletes this connection's
   mirrored rows locally (never anything in Odoo) and re-reads everything from Odoo. Local
   brand rules, thresholds and targets are kept.
4. To undo, restore the backup from step 1 with `scripts/restore.sh` (§6).

---

### Full historical import and completeness verification

A step that reports *success* has only read the window it was asked for. An incremental run
reads records Odoo changed since the previous run; it never proves that older history was
imported. Until this release, switching the connection from demo data to the live server kept
the demo run's cursors, so every later run read only records edited **after** the demo sync —
and reported success. The switch now clears the cursors (bookkeeping only; no mirrored row is
touched), but a connection switched before this release still carries them. On such a
connection, run one full historical import:

1. Back up first (section 6): `scripts/backup.sh`.
2. In the dashboard: **Admin → Synchronisation → Full historical import** (confirm). Or on the
   server, inside the app container / backend directory:

   ```bash
   php artisan odoo:sync --mode=initial
   ```

   This is read-only towards Odoo and **does not** reset the mirror: every record is upserted
   on its Odoo id, so existing rows are updated in place and nothing is deleted or duplicated.
   Do not add `--reset-mirror`. Do not use `--pages` for an import: a page-limited run is a
   smoke test and is recorded as partial, never as complete.
3. Watch progress on the same page (current data set, pages, read / new / updated / skipped).
   A second run cannot be started while one is active.
4. Verify against Odoo (read-only — counts and ids only):

   ```bash
   php artisan odoo:verify-completeness
   ```

   or **Verify completeness** on the Synchronisation page. Every installed data set should read
   `complete`. `incremental_only` / `incomplete` name the missing Odoo ids; `diverged` means the
   mirror holds rows Odoo did not return (usually demo residue — see the next section);
   `access_restricted` means the integration user cannot read that model.

The Synchronisation page shows *Full historical import complete* only when every installed data
set has a full read recorded from the current provider. The per-step "In mirror" figure is the
number of distinct records held, not the cumulative number of writes.

## 6. Backups

```bash
set -a; . ./.env.prod; set +a
export BACKUP_PUBLIC_KEY=age1...          # the public half; the private half stays offline
scripts/backup.sh
```

The dump is compressed and encrypted in one pass — `pg_dump | gzip -9 | age` — so the
plaintext never touches the disk, not even as a temporary file. The server holds only the
public key, which means the server cannot read the backups it has made. Set up the keypair
once, on a machine that is **not** this server:

```bash
age-keygen -o premier-backup.key          # keep this file offline
grep 'public key' premier-backup.key      # that value goes in BACKUP_PUBLIC_KEY
```

Each run writes five files beside each other:

| File | What it holds |
|---|---|
| `premier-<stamp>.sql.gz.age` | the encrypted dump |
| `premier-<stamp>.sha256` | its checksum, so tampering is detectable |
| `premier-<stamp>.files.tar.gz.age` | the stored files, encrypted the same way: legal papers, receipts and finished exports, which are on the `app-storage` volume and not in the database |
| `premier-<stamp>.files.sha256` | their checksum |
| `premier-<stamp>.manifest` | database, source, time, Postgres version, cipher, size, an exact row count for every table, and how many files there are. It never names a file |

The dump and the row counts are of one moment, so the platform can stay up while it runs. The files
are read after the dump, so everything the dump names was already on the disk.

The script answers 0 when both were taken and 3 when something was not, and says what. Where the
files could not be read, the database is kept, its manifest says that it has no files, and no older
backup is removed to make room for it.

`PREMIER_BACKUP_KEEP` (default 14) says how many archives to keep; older sets are deleted.
Nightly, at 03:00:

```cron
0 3 * * * cd /var/www/premier && BACKUP_PUBLIC_KEY=age1... scripts/backup.sh >> /var/log/premier-backup.log 2>&1
```

### Restoring — and proving the backup works

```bash
BACKUP_IDENTITY=premier-backup.key scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age
```

With no second argument it restores into `<database>_restore_check` — a scratch copy, not the
live database — then compares every table against the manifest, reads the archive of files through,
and says so in one line:

```
Restore verified: 272 tables and 97 stored files, everything in the manifest present as expected.
```

The files are counted and compared with what the restored database names. None of them is written to
a disk by the drill.

**The scratch copy is dropped when the drill finishes**, on an interrupt as well as on a clean
exit. It is a complete readable copy of two companies' financials and there is no reason for it
to outlive the ten seconds it takes to read that line. To keep it — to promote it, or to look at
a row by hand — run with `PREMIER_KEEP_RESTORE_CHECK=1`, and drop it yourself afterwards. A
target named as the second argument is never dropped: that is your database, not the script's.

That is the quarterly drill: run it, read the last line. The exit code is the thing to alert
on, not the output:

| Exit | Meaning |
|---|---|
| 0 | restored, and every table and every stored file in the manifest matched |
| 2 | usage, or a refusal to restore over the live database without `PREMIER_RESTORE_OVER_LIVE`; nothing was touched |
| 4 | checksum mismatch, of the dump or of the files — it is not the backup that was taken; nothing was touched |
| 5 | restored, but row counts differ from the manifest and the differing tables are named, or stored files are missing and the line says how many |
| 6 | the identity does not decrypt this archive; nothing was touched |
| 7 | restored, and **not everything was compared** — no manifest beside the archive, a manifest listing no tables, or stored files that were not taken or not copied with the rest |

**7 is not a pass.** The load succeeded and `ON_ERROR_STOP=1` would have caught a failure, so the
archive is restorable; what is unproven is that everything taken is there. The usual cause is an
archive copied to another machine on its own — sync the whole `infrastructure/backups` directory,
all five files, not just the dump. A backup from before the files were part of it answers 7 as well:
its database is sound, and the files of that day are nowhere in it.

The key is checked *before* the target database is dropped, so a wrong identity cannot
destroy the database you were trying to protect and then fail to refill it. Restoring over
the live database needs `PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it`.

Both scripts reach Postgres directly when `psql` and `pg_dump` are on the machine, and
through `docker compose exec postgres` when they are not, so the same commands work on the
compose deployment and on a Postgres host. Where the machine has these two and the platform runs in
containers all the same, name the containers, in the line for the night as well:
`COMPOSE_FILE=/var/www/premier/infrastructure/docker-compose.prod.yml`. On a host a `pg_dump` newer
than the server is refused with 3 and nothing is taken, because an older server cannot read back what
a newer one writes. The files are reached the same way: in
`backend/storage/app` on a host, and through the application's image, which has the volume, on a
compose deployment. Where the two are not in the same place — the Postgres client is on the machine
and the application is in containers — `PREMIER_STORAGE_DIR` names the directory that holds
`private`. A backup that finds none of the files the database names refuses to call itself one.

The one thing the script cannot do is **copy the file off the machine**. A backup on the
server it backs up is not a backup. Sync `infrastructure/backups` to object storage or pull
it from elsewhere over SSH.

What is in a backup: everything but the keys. Encrypted Odoo API keys, password hashes, 2FA secrets,
a full copy of two companies' financials, and every stored paper. Treat the archive exactly as you
would treat the server — and keep the private key somewhere the server cannot reach, because that
key is all that stands between the archive and a reader.

What is not in it, and has to be kept by the owner away from it: `APP_KEY`, without which the stored
files and the names in the compliance records do not open again, and `AUDIT_SEAL_KEY`, without
which nobody can tell whether the audit trail was changed. Both are lines of `.env.prod`.
[docs/RUNBOOK.md](docs/RUNBOOK.md) §8 says how the first is kept and replaced.

---

## 7. Monitoring

| Check | Where |
|---|---|
| Is it up | `GET /up` — 200 when php-fpm is serving **and** this server can reach Postgres and Redis; 503 with a one-line reason when either is unreachable. No authentication and no data either way. It deliberately does not test Odoo, the model gateway or Horizon: all three are allowed to be down while the dashboard is up and says so, and a `/up` that went red for them would turn a degraded platform into a restarting one. |
| Is each container alive | `docker compose … ps` — php and scheduler run the same dependency probe as `/up`; `worker` runs `horizon:status`, which is red on a paused or wedged Horizon. `migrate` is a one-shot job and has no healthcheck by design. |
| Is the sync healthy | Admin → Sync, or `GET /api/v1/admin/sync/status` |
| Is the data fresh | Every analytics response carries `meta.freshness` |
| Is the API key about to expire | Warnings at 30, 14, 7 and 1 days, in-app and by notification |
| Queue depth | `php artisan horizon:status`, or the Horizon dashboard |
| Errors | `storage/logs`, or stderr under Docker |

Set `LOG_LEVEL=warning` in production. At `debug` the sync writes a line per record and will
fill a disk in a week.

---

## 8. When something is wrong

| Symptom | Likely cause |
|---|---|
| Every endpoint answers 500 after a deployment | A stale config cache. `php artisan config:clear && php artisan config:cache`. |
| The dashboard loads but no figures appear | The queue is not running. Check Horizon. |
| Figures are old and the banner says so | The sync is failing. Admin → Sync lists the errors with their reasons. |
| "No exchange rate" on a converted figure | Odoo has no rate for that currency on that date. The platform refuses to guess one. |
| Sign-in answers 401 with the right password | The account's sessions were revoked, or the password was reset. Use `php artisan premier:reset-password`. |
| A product shows as unmonitored | It has no stock threshold. That is a statement, not a fault — set one in Admin → Thresholds. |

---

## 9. What is deliberately absent

No load balancer, no read replica, no Kubernetes, no autoscaling, no CDN, no APM agent, no
feature flag service. This is a private dashboard for one business. Every one of those would
be infrastructure to maintain in exchange for a problem this system does not have.

The parts of the Legal & Compliance Center can still be turned off, for everybody, for a place or
for one company. That is a setting inside the application (Center settings, Parts of the center),
kept in its own database with a trail of who changed it, and it needs nothing deployed. All of them
are on when the application is installed. Turning one off hides its page, answers its addresses with
403 `not_turned_on` and stops what it does by itself. Nothing recorded in it is removed.

The Strategic Intelligence Center is the other way round: it arrives off, and is turned on for the installation and then
for each company under Strategic Intelligence Center, Settings and permissions. It works in the containers there are, in
two lanes of the worker (`strategy` and `research`) with two processes each. Up to then it reads nothing, asks for nothing
and keeps nothing: [docs/v5/UPGRADE.md](docs/v5/UPGRADE.md) §2 to §4.

So does the AI Workforce Center: off, with no employee, no schedule and no budget. It is turned on under AI Workforce Center, Settings,
for the installation and then office by office, and has one more lane of the worker, `workforce`, with three processes of up to
512 MB. The virtual office is drawn in the reader's browser from files the application serves itself: no service outside is asked for
it, and nothing has to be allowed for it. [docs/v6/OPERATORS_GUIDE.md](docs/v6/OPERATORS_GUIDE.md) has all of it.
