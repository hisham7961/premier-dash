# Runbook — rolling a deployment back

> **Nothing in this document has been executed against a real host.** The compose file it
> describes is rendered and built in CI (the `deployment` job in `.github/workflows/ci.yml`)
> and has never been started on a server from this repository. Rehearse the rollback on a
> staging machine before you need it on the owner's, and rehearse it in the same quarter you
> rehearse the restore.

DEPLOYMENT.md §5 covers updating and rolling back the **host install**. This file covers the
**Docker Compose** deployment, which is the recommended one and until now had no written
rollback at all — and covers the part that has to be true *before* a deployment for a
rollback to be possible afterwards.

---

## 1. The one thing that has to be right before you deploy

A rollback returns to an image. If that image is gone, there is nothing to return to.

Each release is tagged with its own `APP_VERSION`, which is the tag of both images
(`premier-dashboard:<version>` and `premier-dashboard-web:<version>`). **Never reuse a
version number.** Rebuilding over a tag that is already deployed replaces the bytes the tag
points at: the tag still resolves, the rollback still appears to work, and what comes back up
is the release you were trying to leave. The compose file has no `:latest` default for exactly
this reason — `docker compose config` refuses to render without `APP_VERSION`, rather than
quietly tagging two different releases the same.

Before every deployment:

```bash
cd /var/www/premier
grep '^APP_VERSION=' .env.prod          # write this down; it is the rollback target
docker image ls premier-dashboard       # the current version must still be listed
BACKUP_PUBLIC_KEY=age1... scripts/backup.sh
```

The backup matters because a rollback across a destructive migration is not a rollback; it is
a restore. See §4.

---

## 2. Rolling back

Two things move together and both have to go back: the **code** (the repository checkout,
which is where the compose file and the nginx configuration come from) and the **images**
(which carry the application, the vendor tree and the compiled dashboard). Since the compiled
dashboard travels in the image rather than in a named volume, rolling the images back rolls
the front end back with them — which is the behaviour a rollback has to have and did not have
while the assets lived in a volume.

```bash
cd /var/www/premier

# 1. The code, including infrastructure/docker-compose.prod.yml and the nginx configuration.
git fetch origin
git checkout <previous-tag>

# 2. The version, so compose resolves both images to the release you are returning to.
sed -i 's/^APP_VERSION=.*/APP_VERSION=<previous-version>/' .env.prod

# 3. Up, without a build. --no-build is the point: the images for this version already exist
#    on the host and rebuilding them from a checkout is a different artefact.
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod up -d --no-build

docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod ps
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod logs -f php
```

Compose recreates the containers whose image reference changed and leaves Postgres and Redis
alone. The worker is stopped with SIGTERM and a 60-second grace period, so Horizon finishes
the job in hand rather than abandoning a half-written sync window.

Then check, in this order:

| Check | What it tells you |
|---|---|
| `GET /up` returns 200 | php-fpm is serving |
| The dashboard loads and figures appear | the queue is running and the mirror is readable |
| The browser's network tab shows `/build/` assets with the old hashes | the front end came back too, which is the thing the named volume used to prevent |
| Admin → Sync shows a run completing | the worker survived the restart |

### If the previous image is not on the host

It was pruned, or the host was rebuilt. Rebuild it from the tag it was built from:

```bash
git checkout <previous-tag>
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod build php nginx
```

A rebuild from the same commit is the same release but not the same bytes — the base images
and the package registries have moved on. It is a fair recovery and a poor substitute for
having kept the image. Keep at least the last two versions of both images on the host, and
prune by name and version rather than with `docker image prune -a`.

---

## 3. What a rollback does not undo

**Migrations.** The entrypoint runs `php artisan migrate --force` in the `php` role on every
start. Going back to an older image does not run anything in reverse: the schema stays where
the newer release left it. An additive migration — a new table, a new nullable column — is
harmless to an older codebase, which simply does not read it. A migration that dropped or
renamed something the older code still reads is not survivable this way, and the only correct
answer is §4.

Check before you decide:

```bash
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod \
  exec php php artisan migrate:status | tail -20
```

**Data written by the newer release.** Exports, notifications, sync windows and anything the
owner did while the newer release was up stay as they are. That is usually what you want.

**The model gateway.** `litellm` and `litellm-db` are behind the `ai` profile and are not
touched by the command in §2, which is deliberate: the gateway is pinned by digest and has its
own lifecycle. The dashboard is required to work with the gateway stopped, so a rollback never
has to wait for it.

---

## 4. When a rollback is really a restore

If the release you are leaving ran a destructive migration, stop. Restore the backup you took
in §1 instead, and accept the loss of everything written since it:

```bash
cd /var/www/premier
git checkout <previous-tag>
sed -i 's/^APP_VERSION=.*/APP_VERSION=<previous-version>/' .env.prod

# Only the database has to be up for the restore; leave the application down so nothing
# writes to the database while it is being replaced.
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }
compose stop php worker scheduler
compose up -d --no-build postgres redis

# First into the scratch copy, which is what restore.sh does with no target. Read the last
# line: it verifies against the manifest, names the tables that differ, or says that nothing
# was compared. The scratch copy is dropped again when it finishes.
BACKUP_IDENTITY=premier-backup.key \
  scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age

# Then, deliberately, over the live one. Both the target *and* the variable are required —
# restore.sh only recognises "restore over live" when the second argument is the live
# database's own name, which is DB_DATABASE from .env.prod.
PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it BACKUP_IDENTITY=premier-backup.key \
  scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age "$(grep '^DB_DATABASE=' .env.prod | cut -d= -f2-)"

compose up -d --no-build
```

`restore.sh` checks the identity and the checksum before it drops anything, so a wrong key
cannot destroy the database you were protecting and then fail to refill it. DEPLOYMENT.md §6
lists its exit codes — 0 verified, 2 usage or a refused over-live restore, 4 checksum mismatch,
5 row counts differ, 6 wrong key, 7 restored but nothing compared — and what each one means;
read them there rather than guessing from the output.

**The scratch restore has three outcomes, not two.** Exit 7 means the archive loaded and the row
counts were never checked, because the manifest was not beside it. Do not promote a backup over
the live database on a 7: fetch the `.manifest` and `.sha256` from the backup destination and run
the scratch restore again first.

---

## 5. Two failure modes that look like a bad release

Before rolling anything back, rule these out. Both are faster to fix than a rollback and
neither is the release's fault.

| Symptom | Not a rollback |
|---|---|
| Every endpoint answers 500 immediately after the deployment | A stale config cache. `docker compose … exec php php artisan config:clear && … config:cache`, then restart php. |
| The dashboard loads but the JavaScript is from the previous release | Before this cycle, the assets lived in a named volume that Docker filled only while it was empty, so this was the normal state of every deployment after the first. If it happens now, check that `nginx` has no volume mounted over `/var/www/html/public` and that both images carry the same `APP_VERSION`. |

For anything else — the sync failing, a missing exchange rate, a 401 with the right password —
DEPLOYMENT.md §8 is the list.
