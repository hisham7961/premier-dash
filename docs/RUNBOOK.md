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

From `main` to the release with the legal centre and back, for both kinds of installation and with what
each command answered when it was tried, is
[v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md). Where the two differ, that one was tried.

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

# The release's commit, named two ways so neither has to be remembered.
#
# The tag is for a human reading this file at 2am: §2 and §4 both say
# `git checkout <previous-tag>`, and until this review nothing in the repository created one
# — `git tag | wc -l` answered 0 — so the first command of the rollback could not be run as
# written. Annotated rather than lightweight so it carries who tagged it and when.
git tag -a "v$(grep '^APP_VERSION=' .env.prod | cut -d= -f2-)" \
         -m "$(grep '^APP_VERSION=' .env.prod | cut -d= -f2-)"
git push origin "v$(grep '^APP_VERSION=' .env.prod | cut -d= -f2-)"

# GIT_SHA is for the images. Exported into the build, it becomes
# org.opencontainers.image.revision on both of them, so an image can say which commit it is
# even on a host with no checkout and no shell history. Without it the build still succeeds
# and the label is empty, which is the state every image before this release is in.
export GIT_SHA="$(git rev-parse HEAD)"
```

Then build and start as DEPLOYMENT.md §4 describes, in the same shell, so `GIT_SHA` reaches
`docker compose build`.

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

# 0. Still with the newer code: stop what writes, and set aside what the older one has no word for.
#    premier:upgrade brings it back when this release returns. As written it is for the release before this one;
#    for one without the workforce center put --to=v5 behind it, for one without the strategic center --to=v4.
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod stop nginx worker scheduler
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod run --rm --no-deps php \
  php artisan premier:before-older-release --write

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
| `GET /up` returns 200 | php-fpm is serving **and** this server can reach Postgres and Redis. It does not test Odoo, the model gateway or Horizon — all three are allowed to be down while the dashboard is up and honest about them, so none of them turns `/up` red. Before this review it proved only that PHP had parsed: it answered 200 with the database unreachable. |
| `docker compose … ps` shows every container `healthy` | the three application roles now report on themselves. `worker` runs `horizon:status`, which goes red on a paused or wedged Horizon — the failure `restart: unless-stopped` cannot see, because it acts on exit. `scheduler`'s check proves its dependencies are reachable and *not* that the per-minute loop is still turning. |
| The dashboard loads and figures appear | the queue is running and the mirror is readable |
| The browser's network tab shows `/build/` assets with the old hashes | the front end came back too, which is the thing the named volume used to prevent |
| Admin → Sync shows a run completing | the worker survived the restart |

### If the previous image is not on the host

It was pruned, or the host was rebuilt. Rebuild it from the commit it was built from — and if
you still have the image, it will tell you which commit that was:

```bash
# From the artefact, offline. Both images carry it; they are built together from one commit.
docker image inspect premier-dashboard:<previous-version> \
  -f '{{ index .Config.Labels "org.opencontainers.image.revision" }}'

# Otherwise from the tag §1 pushed for that release.
git checkout "v<previous-version>"     # or the revision above
export GIT_SHA="$(git rev-parse HEAD)"
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod build php nginx
```

An image built before this release carries an empty revision label. For those the tag §1
pushes is the only mapping, and for releases older than this one there is none at all — read
the deployment log or the `APP_VERSION` history and accept that it is an inference.

A rebuild from the same commit is the same release but not the same bytes — the base images
and the package registries have moved on. It is a fair recovery and a poor substitute for
having kept the image. Keep at least the last two versions of both images on the host, and
prune by name and version rather than with `docker image prune -a`.

---

## 3. What a rollback does not undo

**Migrations.** The `migrate` service runs `php artisan premier:upgrade` once per `up`, and
php, worker and scheduler each wait on it with `service_completed_successfully`. (It used to
run inside the `php` container's entrypoint, where the other two roles had no way to wait for
it; this sentence described that arrangement and is corrected here because a reader deciding
whether a rollback is survivable needs to know which container to look in.) Going back to an older image does not run anything in reverse: the schema stays where
the newer release left it. An additive migration — a new table, a new nullable column — is
harmless to an older codebase, which simply does not read it. A migration that dropped or
renamed something the older code still reads is not survivable this way, and the only correct
answer is §4.

Check before you decide:

```bash
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod \
  exec php php artisan migrate:status | tail -20
```

To take the schema back as well, do it **before** the first command of §2, while the newer code is still
the one that runs: `php artisan migrate:rollback --batch=<n> --force`, with the batch that
`migrate:status` shows for the release you are leaving. The older code does not have those migrations. It
answers 0, says "Migration not found" for each, and takes nothing back.

**Data written by the newer release.** Exports, notifications, sync windows and anything the
owner did while the newer release was up stay as they are. That is usually what you want.

**The model gateway.** `litellm` and `litellm-db` are behind the `ai` profile and are not
touched by the command in §2, which is deliberate: the gateway is pinned by digest and has its
own lifecycle. The dashboard is required to work with the gateway stopped, so a rollback never
has to wait for it.

---

## 4. When a rollback is really a restore

If the release you are leaving ran a destructive migration, stop. Restore the backup you took
in §1 instead, and accept the loss of everything written since it.

The scripts and the last command are those of the release you are leaving, because an older one may not
have them, so the code changes at the end:

```bash
cd /var/www/premier

# Only the database has to be up for the restore; leave the application down so nothing
# writes to the database while it is being replaced.
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }
compose stop nginx php worker scheduler
compose up -d --no-build postgres redis

# Only where an older release is to run afterwards: what waits in Redis is put away now, because that
# release may have no command for it. Where this one goes on, it is done after the restore, below.
compose run --rm --no-deps php php artisan premier:after-restore --write

# First into the scratch copy, which is what restore.sh does with no target. Read the last
# line: it verifies against the manifest, names the tables that differ, says that stored files are
# missing, or says that not everything was compared. The scratch copy is dropped again when it
# finishes.
BACKUP_IDENTITY=premier-backup.key \
  scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age

# Then, deliberately, over the live one, which also puts back the stored files that are missing.
# One that is on the disk is left as it is. Both the target *and* the variable are required —
# restore.sh only recognises "restore over live" when the second argument is the live
# database's own name, which is DB_DATABASE from .env.prod.
PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it BACKUP_IDENTITY=premier-backup.key \
  scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age "$(grep '^DB_DATABASE=' .env.prod | cut -d= -f2-)"

# Redis was deliberately left running through all of that, and it is now holding state about a
# database that no longer exists. Not FLUSHALL: that would also discard Horizon's own metrics and
# supervisor records, which is how you lose the ability to see whether the worker came back.
#
# First what there is, then the same with --write, which puts it away. The workers have to be
# stopped, as they are here. Everybody signs in again afterwards. A backup from before the last upgrade
# has to be brought up to this release first; the command says so and changes nothing until then.
compose run --rm --no-deps migrate php artisan premier:upgrade
compose run --rm --no-deps php php artisan premier:after-restore
compose run --rm --no-deps php php artisan premier:after-restore --write

compose up -d --no-build
```

Is an older release to run instead, leave those three out. End the telephones' sign-ins by hand, which
came back with the backup, and then take the older code:

```bash
compose exec postgres psql -U "$(grep '^DB_USERNAME=' .env.prod | cut -d= -f2-)" \
  -d "$(grep '^DB_DATABASE=' .env.prod | cut -d= -f2-)" -c 'delete from personal_access_tokens'

git checkout <previous-tag>
sed -i 's/^APP_VERSION=.*/APP_VERSION=<previous-version>/' .env.prod
compose up -d --no-build
```

What a restore leaves behind, and what `premier:after-restore --write` does with each:

| What | Why it cannot stay | What is done |
|---|---|---|
| Jobs waiting in the lanes `sync`, `sync-2`, `sync-3`, `sync-4`, `notifications`, `exports`, `legal`, `reading`, `strategy`, `research`, `workforce` and `default` | They name records by numbers of the old database. On the sync lanes `tries: 1` means they fail instead of being retried; elsewhere the number may now be another record | Every lane is emptied, with what was put off and what was in a worker's hands |
| Held places: the slots of an Odoo account (up to 30 minutes), jobs that are queued once at a time, scheduled work that runs one at a time | A job that is gone goes on keeping its place, and until it lapses the next one is dropped without a word | They are let go, by name |
| Sessions, telephones' sign-ins and their registration for notices | Somebody signed out after the backup was taken would be signed in again, and a new account may be given the number of one that is gone | All are ended |
| Readings of Odoo, comparisons, reports, files being read, turns of the legal officer and reviews by the executives that were under way when the backup was taken | The database says that they are running, and nothing runs them | They are closed as stopped or failed, and can be asked for again. `premier:read-scans` asks for all the files at once |
| Runs and tests of AI employees that were under way, and permissions lent to one for a time | Nobody is at the first, and whether the second was taken back since is not in the backup | The next worker goes on with the run behind its last finished step. The test ends as not run, the loan ends |
| Every cached answer | It was worked out from the other database | Forgotten |
| Stored files the database names and the disk does not have | — | Counted and never named: `scripts/restore.sh` brings them back from a backup that has them |

What it leaves alone: failed jobs from before the backup are kept and counted; a pass over a company
that did not finish is taken up again by itself after half an hour, and one over its books the next
morning; a scheduled report whose day has passed is made and sent once more. What people decided
after the backup was taken, approvals among it, is not in the database any more and has to be
decided again. So is a stop: where the workforce center is on, look at `/workforce/emergency` before the workers
start, and stop again what was stopped, paused or let go since.

**A release from before this command** has two of its own that do part of it, `cache:clear` and one
`queue:clear` for each lane it has. On its own `queue:clear` empties `default` and nothing else:

```bash
compose run --rm php php artisan cache:clear
for lane in sync sync-2 sync-3 sync-4 notifications exports legal default; do
  compose run --rm php php artisan queue:clear redis --queue="$lane" --force
done
```

They let go of no held place: those are kept beside the queues and not in the cache, and lapse by
themselves within half an hour. Do not reach for `cache:clear` with its option for locks. It empties
the whole of that database, with the queues, the sessions and Horizon's records in it.

`restore.sh` checks the identity and the checksum before it drops anything, so a wrong key
cannot destroy the database you were protecting and then fail to refill it. DEPLOYMENT.md §6
lists its exit codes — 0 verified, 2 usage or a refused over-live restore, 4 checksum mismatch,
5 rows or files differ, 6 wrong key, 7 restored and not everything compared — and what each one
means; read them there rather than guessing from the output.

**The scratch restore has three outcomes, not two.** Exit 7 means the archive loaded and that the
rows or the stored files were never checked, because the manifest or the archive of files was not
beside it. Do not promote a backup over the live database on a 7: fetch all five files from the
backup destination and run the scratch restore again first. For a backup older than the files in it,
the database is as far as it goes; the papers that are on the disk today stay there.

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

---

## 6. When one legal entity has lost records and the others have not

A backup is the whole database, so the restore in §4 takes every company back with it. When what
was lost belongs to one legal entity, restore the backup beside the database in use and put back
that entity's rows alone. Everything everybody else has done since stays as it is.

**The scope is one legal entity, by its number.** Its own records are read out of the copy, those
that are missing are added, and nothing that is there is changed or removed. The number is in the
address of any page about the entity, after `entity=`.

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }
live="$(grep '^DB_DATABASE=' .env.prod | cut -d= -f2-)"

# The scratch copy, kept this time, and the stored files unpacked beside it. Read the last line, as
# in §4: go on only when it was verified. They are every paper of every company, so the directory is
# one only you can open, and it goes at the end.
umask 077 && mkdir restored-files
PREMIER_KEEP_RESTORE_CHECK=1 PREMIER_RESTORE_FILES_TO=restored-files BACKUP_IDENTITY=premier-backup.key \
  scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age

# If the backup is from an earlier version, bring the copy up to this one. The next command says so
# when it is needed, and names the tables that differ.
compose run --rm -e DB_DATABASE="${live}_restore_check" php php artisan migrate --force

# The application runs as a user of its own, and has to be able to read what was unpacked.
compose run --rm --no-deps --user root --entrypoint chown \
  -v "$PWD/restored-files:/restored" php -R www-data /restored

# What would happen. It does the work and undoes it, so this is the real answer and nothing changes.
compose run --rm -v "$PWD/restored-files:/restored:ro" php \
  php artisan premier:restore-legal-entity 7 --from="${live}_restore_check" --files=/restored/private

# Then for real, naming the owner who answers for it.
compose run --rm -v "$PWD/restored-files:/restored:ro" php \
  php artisan premier:restore-legal-entity 7 --from="${live}_restore_check" --files=/restored/private \
  --by=<owner-sign-in> --write

# The copy is a complete readable database of every company, and the directory every paper. Remove both.
compose exec postgres dropdb -U "$(grep '^DB_USERNAME=' .env.prod | cut -d= -f2-)" "${live}_restore_check"
sudo rm -rf restored-files
```

What to expect of it:

- **Who may open the entity is not taken from the copy**, and neither is the match between the
  entity and its companies. After a restore of a whole entity only the owner reaches it, until its
  companies are matched again and people are given access again.
- **What could still be used comes back closed.** An old copy is no authority to do anything today. A
  request nobody had answered comes back withdrawn, an agreement nobody had used comes back with its
  time over, and a link to a data room or a release that still stood comes back taken back. So do a
  permission on the books of the company, the leave to read it beside another one, what had been accepted
  as missing from a period that is still open, and somebody's judgement of a duty in the place of the one
  worked out; a data room that had been let out comes back ended. The engagement of an adviser comes back
  ended, and what was still asked under it is taken back within the hour. **Nobody works by itself out of
  an old copy either:** the leave of the legal officer comes back taken back, a task that came round again
  comes back switched off, the strategic center comes back off, its adviser stopped until a mandate is
  approved anew, and its budgets ended. Who signed what stays readable, a closed year keeps its
  signatures, and what is still wanted is asked for again.
- **Files** come back only from the folder given with `--files=`, laid out as the private disk is
  (`legal-documents/<entity>/…`), which is how `restore.sh` unpacks them. A file that is not the one
  recorded when it arrived is taken away again, and the document says that its file is missing. A
  backup from before the files were part of it has none, and then the records come back alone.
- **It stops, and changes nothing,** when a number now belongs to another entity's row, when a
  record names something that has gone and may not go, and when something recorded since stands in
  its place. It says which table, and never what a row holds.
- **What somebody removed on purpose comes back too.** Read the numbers of the first run before the
  second.

The restore is written to the audit log with the owner's name, the database it came from and how
many rows of each table came back.

---

## 7. When the audit log says that something in it was changed

Every night the platform reads its whole audit log and checks each entry against the mark made when
it was written. When something does not add up, the owner is told, the audit page says so, and the
security log has the numbers.

**Do nothing to the table first.** Whatever is there is the evidence. Take a backup of the database
as it is, and then ask again:

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }

scripts/backup.sh infrastructure/backups

# The newest seal the security log knows of. That log is a file and not a table, so it also shows an
# audit log that was cut short together with its seals.
compose run --rm php sh -c "grep -ho 'last_seal\":\"[^\"]*' storage/logs/security-*.log | tail -1"

# What stands after the quotation mark, a number and a mark with = between them, goes here.
compose run --rm php php artisan premier:check-audit-trail --last-seal='<that-seal>'
```

It answers 0 when the log is whole and 1 when it is not, and names the first entries to look at:

| What it says | What it means |
|---|---|
| Changed since they were written | The entry is there and does not say what it said |
| Sealed and no longer there | The entry was removed after its batch was sealed |
| Not written by this application | A row was put in the table by something else |
| Seals that do not add up | The seals themselves were touched |
| Marked with a key no longer held | Nothing was found, and nothing can be said about these: see below |

To see what an entry said before, restore the last backup from before the alert beside the database
in use (§6 keeps one) and compare the entry with that number in the two. Then find out who had the
database open. **Do not correct the log.** The check will go on reporting it, which is right: it
happened.

**When the key was replaced or lost.** Entries are read with the key they were marked with. To
replace `AUDIT_SEAL_KEY`, move the old one to `AUDIT_PREVIOUS_SEAL_KEYS` first. If the old one is
gone, the entries it marked stay readable and can no longer be checked, and the platform says that
instead of calling them good.

---

## 8. When the key that everything is encrypted with has to be replaced

`APP_KEY` encrypts what nobody should read in a copy of the database or of the disk: the Odoo API key,
the keys of the other services, each account's second factor, the names and contact details in
compliance records, notices, contracts and reports about products, what a rule read when an
obligation was worked out, and every stored file: the papers that arrived, the files attached to a
question to the assistant, and every report, return, package and export the platform made. Nothing
else in the database is encrypted by the platform. That includes the words read out of those papers,
because they are searched. What keeps them from somebody who takes the disk is the encryption of the
disk, which the server or its provider has to turn on.

**Who holds the key.** It is one line of `.env.prod`, which only the account that runs the containers
can read. The owner keeps one copy of it off the server, in a password manager or a sealed envelope,
and **never beside the backups**: a backup or the key alone is of no use to whoever finds it. If the
key is lost and there is no copy, the API keys have to be entered again and every account has to set
up its second factor again, and every stored file and the personal details are gone.

**When to replace it.** At once, when somebody who should not have `.env.prod` may have seen it, or
when somebody who had it leaves. Otherwise when the owner decides.

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }

scripts/backup.sh infrastructure/backups

# The new key.
docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"

# In .env.prod, move what stands after APP_KEY= to APP_PREVIOUS_KEYS=, and put the new key in its place.
$EDITOR .env.prod
compose up -d --no-build

# From here on everything new is encrypted with the new key and everything old still opens.
# Files from before stored files were encrypted are encrypted first, should any be left.
compose run --rm php php artisan premier:seal-files
# What is under which key, and then everything under the new one. It can be stopped and started again.
compose run --rm php php artisan premier:reencrypt --check
compose run --rm php php artisan premier:reencrypt
```

Whether a file is encrypted is read from the file and not from its row, and files that no row names are
looked at as well. It answers 0 when everything is under the new key, and 1 with their number when
something could not be opened or could not be written again. Whatever that was is left as it was. Keep the old key where it is until the
reason is known. A file is written beside the old one before it takes its place, so the disk needs
room for the largest one once more.

When it answers 0, move the old key from `APP_PREVIOUS_KEYS` to `AUDIT_PREVIOUS_SEAL_KEYS`, and run
`compose up -d --no-build` once more. In that place it opens nothing. It is only what older marks are
checked with: the marks of the audit log, and the ones that tie an approval to the words it was given
for. Delete it altogether and both read as something that can no longer be confirmed.

What to expect of it:

- **What was decided about an obligation is never changed**, so what a rule read at the time stays
  under the old key. The command says how many. Once the old key has gone from `APP_PREVIOUS_KEYS`
  those decisions stand, with their reasons, and can no longer be worked out again to compare. Where
  the key was replaced as a routine and nobody else ever had it, it can stay where it is.
- **The assistant's connection has to be tested again** from its page, because the last test is
  remembered under the old key.
- **Nobody is signed out.**

**If the key got out**, replacing it is half of the work. Whoever has the old key and an older copy
of the database still reads what was in that copy. So replace that as well: the Odoo API key
(SECURITY.md §4), the key of every other service from its own page, and each account's second factor.

### Files from before every stored file was encrypted

Until this release only the papers that arrived were encrypted on the disk. What the platform made and
what was attached to a question to the assistant lay there as it is. Everything new is encrypted. What
is older is still read as it lies, and one command encrypts it. It is run once after the upgrade, when
a backup has been taken, and nobody has to stop working:

```bash
compose run --rm php php artisan premier:seal-files --check
compose run --rm php php artisan premier:seal-files
```

Each file is compared with the one that was recorded, written encrypted beside itself, read back, and
only then put in its place. So it can be stopped at any moment and started again, it does nothing twice,
and the disk needs room for the largest file once more. Files that no record names are encrypted too:
a stopped worker left them, or a database from before them was put back. It answers 0 when every
stored file is encrypted, and 1 when one was left: a file that is not the one on record, which nobody
is given either, or one there was no room for.

The backups from before keep the files as they were. They are encrypted for the key that is not on this
server, and they go as newer ones take their place.

While a file is being made, printed or read it lies in the temporary directory of its container, which
is memory and not a disk. On a host without containers that is `/tmp`: mount it in memory as well,
with `tmpfs /tmp tmpfs size=1g,mode=1777 0 0` in `/etc/fstab`.

---

## 9. When somebody has lost their phone and their recovery codes

An account with two-factor authentication opens with a code from the phone or with a recovery code, and
with nothing else, whoever it belongs to. What to do depends on whose it is.

**A colleague.** Nothing is done on the server. The owner, or somebody who was given the right to
recover accounts, makes sure who is asking and opens a recovery under Administration, on the web or on
the phone. SECURITY.md §5 says what it takes. Where the person is to choose a new password, the page
shows six digits beside the link, once. Send the link one way and say the digits another: call the
person on the number already on record, or tell them face to face. Without them the link opens nothing.
Where neither a push nor a mail reached the person, the page says so, and somebody calls them there as
well: it may not have been them who asked.

**An adviser from outside.** The same. Before they sign anything again, a colleague says on the page of
the adviser that the account is in the adviser's own hands, and how they know. That is not whoever opened
the recovery.

**The owner.** The same, by two other people: nobody recovers their own account, and the owner's takes
a second person, who agrees within 24 hours. Each of the two needs the right to recover accounts and
two-factor authentication of their own. They also have to be two people: neither made the other's
account nor gave the other the password they sign in with. **Arrange that while nothing is wrong.** The
page of the recoveries warns the owner as long as no two others could do it together, and
Administration, Users says who made an account and from whom its password is.

**The owner, where nobody could.** The platform has no way for this, and no hidden one either.
`premier:reset-password` sets a password and leaves the second factor as it is. What is left is what
whoever keeps the server can do to everything on it: change the database by hand. Nothing there checks
who is asking, nobody is told, and the audit log has no entry for it. So it is done with the owner in
the room, and the two of them write down when it was done, by whom and why.

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }

scripts/backup.sh infrastructure/backups

# The owner types a new password. It ends every session of the account, and the audit log keeps that.
compose run --rm php php artisan premier:reset-password --email='<the name the owner signs in with>'

# The number of the account.
compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" \
  -c "SELECT id, name, two_factor_confirmed_at FROM users WHERE is_owner"'

# With the owner at the sign-in page. It has to answer UPDATE 1.
compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" \
  -c "UPDATE users SET two_factor_secret = NULL, two_factor_recovery_codes = NULL, two_factor_confirmed_at = NULL WHERE is_owner AND id = <the number>"'
```

From that moment **the password alone opens the account**. The owner signs in at once, sets up
two-factor authentication in the settings before anything else, and puts the new recovery codes
somewhere other than the phone. Then they give two people the right to recover accounts, so that this
is not needed again.

---

## 10. When uploaded files are to be scanned

As delivered, no uploaded file is looked at for malware, and every page that shows one says so. The
scanner is ClamAV, in a container of its own that the Compose file has and does not start by itself.

**What it needs.** Memory first of all: ClamAV's own documentation asks for 3 GB at least and calls 4 GB
better, on top of what the platform uses. It keeps everything it knows in memory. The day's new
definitions take the place of the old ones there instead of being loaded beside them, which would need
nearly twice as much, so a file that arrives in that minute waits. Disk: keep 1 GB free. The image is
76 MB to download, and the definitions were 113 MB in December 2026. And a way out to the internet, once a
day, to ClamAV's own servers. Nothing of a file goes there, and no other container can hand it one except
the platform's own.

**Who decides.** A file it finds something in is decided about by whoever may "decide about files set
aside". No role has that as delivered, so it is the owner until somebody else is given it under
Administration.

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod --profile scan "$@"; }

# 1. The scanner alone. At its first start it fetches what it has to know, which takes some minutes.
#    Go on when this says "healthy". Until then it answers nobody, and with step 2 done every file would wait.
compose up -d clamav
compose ps clamav

# 2. In .env.prod: CLAMAV_ADDRESS=clamav:3310
$EDITOR .env.prod
compose up -d --no-build

# 3. The files from before. Nobody can open one of them until it has been looked at. That happens by itself
#    every five minutes. By hand it goes faster: again and again until it says "0 still waiting".
compose run --rm php php artisan premier:scan-files
```

From now on `--profile scan` belongs in every command that starts or updates the platform, as above. Without
it the scanner is left out of what the command does.

Then try it. Every scanner calls one harmless file malware on purpose, so that this can be tried:
`eicar.com.txt` from https://www.eicar.org/download-anti-malware-testfile/. Attach it to a question to the
assistant. It is set aside at once, whoever decides about files gets a notice, and Administration, Files set
aside, has it, beside the scanner's version and how new its definitions are. Destroy it there.

**What is different then.**

- A file nobody has looked at opens for nobody, reads as "waiting", and answers no question. That holds for
  every file from before as well. The dates and passages already on record stay on the page of an older paper. Its whole text does not
  open, no copy with passages taken out is made of it, and the assistant is not given it.
- One it finds something in is never opened, read or downloaded again. A person keeps it shut or destroys it,
  with a reason and their password. There is no third way: where the finding was a mistake, the paper is sent
  again after the definitions have been brought up to date. A destroyed file can still be in backups from
  before, encrypted, until newer ones take their place.
- A file that is read once and not kept as a file, such as a list that is imported or the schema of a form,
  is looked at before it is read and refused where the scanner does not answer.

**When it does not answer**, nothing counts as clean. New files wait, and at the second round without an
answer whoever decides about files is told. `compose ps clamav` and `compose logs --tail=50 clamav` say why,
and the memory of the server is the first thing to look at. When it answers again it goes through what waited
by itself.

**Switching it off.** Empty `CLAMAV_ADDRESS` in `.env.prod`, then:

```bash
compose up -d --no-build
compose rm --stop --force clamav
```

What waited opens again and says that it was not scanned. What was set aside stays set aside.

On a host without containers: `clamav-daemon` and `clamav-freshclam` from the distribution, with
`TCPSocket 3310` and `TCPAddr 127.0.0.1` in `clamd.conf`, and `CLAMAV_ADDRESS=127.0.0.1:3310`. It asks
nobody who they are, and files travel to it as they are. So its port is never opened to a network, and the
platform sends nothing to a scanner with a public address: every file waits then, and the log says why.

**What was tried.** The platform against ClamAV 1.5.5, started by hand on one machine with a definition of its
own making: clean, found, silent and answering again. Not tried: the container, the full definitions and the
memory they take.

---

## 11. When scans are read and when they are not

The words on a photograph or a scanned page are read on the server itself, in Arabic and in English, by two
programs the image brings: Tesseract, and poppler, which draws the pages of a PDF. Nothing of a page leaves
the server. It is on as delivered. On a host without containers the programs have to be installed first
(DEPLOYMENT.md §3), and where they are missing every such file says that nobody has read it.

**What it takes.** The programs are about 48 MB of the image. A page took between 1.5 and 8 seconds of one
processor when it was tried, and up to 1 GB of memory while it is read; an ordinary page takes half of that.
One file is read at a time, in the background, so that nobody waits in front of a screen: until then the file
says that it is being read. `TEXT_RECOGNITION_MAX_PAGES`, `TEXT_RECOGNITION_PAGE_SECONDS` and
`TEXT_RECOGNITION_SECONDS` say how far it goes: 50 pages of a file, a minute for a page and ten for a file.

**What it reads well and what it does not.** Tried on 23 December 2026 with a few invented pages, so the
numbers show what kind of thing to expect and not how often:

| Page | Words read right | Figures |
|---|---|---|
| English, straight, 300 dots to the inch | 99 in 100 | 18 of 20 given and right, none given wrong |
| Arabic with the digits 0 to 9, the same | 97 in 100 | 15 of 17 given and right, one given wrong |
| Both languages side by side | 98 in 100 | 19 of 20 given and right, one given wrong |
| Photographs with a telephone, of the same three | 82 to 92 in 100 | 11 to 14 of 17 to 20 given and right, up to four given wrong |
| Arabic with the digits ٠ to ٩, six pages | 50 to 84 in 100 | None given, right or wrong. What the program knows of Arabic holds two of these ten signs |
| Both kinds of digits on one page, two pages | 87 and 88 in 100 | The 10 written 0 to 9 given and right, none of the 10 written ٠ to ٩ given |

- **A figure it is not sure of is never given.** `[?]` stands in its place, and the page of the file says how
  many there are and where.
- **A figure written ٠ to ٩ is never given either.** The program takes such a figure for others or for
  letters, however sure it is. On the six pages `[?]` stood 64 times for 114 figures, so many were missing
  without a mark. The page of the file says this too. Such a page needs a person.
- **A figure that is given can still be wrong.** Most often a decimal point was lost: `120.500` became `120500`.
  So whatever is taken from such a paper is a proposal, never surer than its page was, until somebody has
  compared it with the paper.
- **The text of a law is never read from a picture.** One wrong digit would be a rule nobody passed. The
  source says so and asks for a text. Where only some pages of its file are pictures, the words of the
  others are kept and the text names the pages that are missing from it.
- **HEIC**, in which some telephones keep photographs, is kept and not read. Saved as JPEG or PDF it is.
- **Tesseract from 5.4 on leaves lines of Arabic out unless it is told not to.** It takes many dots beside few
  letters for dirt. The image brings 5.5, which read 12 of the 15 lines of a letter and lost its subject with
  no mark; told `-c textord_noise_normratio=6`, as the application tells it, it read all 15. Whoever runs
  the program by hand has to say it too.
- **A page with next to nothing on it** can lose a line altogether, and nothing marks the place. Of a page
  with two words in English and two in Arabic, the Arabic was read in one drawing and left out in another
  that differed by single dots. In five lines and more of each, in the same faces, none was left out.
- Handwriting was not tried, nor a third language.

**The scans from before.** What was filed while nothing read it stays unread until somebody asks:

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }

# Whether the programs are there, and how many files wait. It changes nothing.
compose run --rm php php artisan premier:read-scans --check

# The fifty newest. Again when they are done. What people file in the meantime waits behind them.
compose run --rm php php artisan premier:read-scans
```

It names what is left. With the malware scanner on, it leaves out what that has not cleared yet.

**Switching it off.** `TEXT_RECOGNITION=false` in `.env.prod` and `compose up -d --no-build`. New scans are kept
and say that nobody has read them. What was read stays, with how sure it was.

**When a file stays at "being read".** The worker has a lane of its own for this, `reading`.
`compose exec worker php artisan horizon:supervisors` lists it, and `compose logs --tail=50 worker` says what
went wrong. A reading that a restart cut off is taken up again, or says that it was cut off, after about 35
minutes. `premier:read-scans` takes up what was cut off.

---

## 12. When a source of the connectivity center does not read

What reads has a lane of its own, `connect`, beside the lanes of Odoo: neither waits for the other. Every minute
`premier:connect-due` puts what is due into it. A worker takes one slice of a reading, up to 45 seconds, and puts
the rest back to the end of the line.

**Look at the center first.** Each account says there how it does, why, and the one next step. Only a reading that
came to its end makes an account healthy, so "healthy" is never just "it answered".

| What it says | What to do |
|---|---|
| The right has ended | Whoever may connect accounts gives it again. The reading then goes on by itself where it was |
| Halted | Somebody stopped it, or the center is off for the company. It goes on by itself when that is over. One that a person halted by hand waits for a person |
| Late, or the last reading incomplete | Nothing at first. It is tried again by itself, and missing days are read again by themselves, three times for each |
| Never read | Something that was chosen did not come yet. If it stays so it turns late by itself |
| More is missing than is believed | The list of the source was much shorter than what stands here. Look at the source; if it really is gone, compare the days again and confirm it |
| Several accounts late at the same minute | The lane. `php artisan horizon:supervisors` lists `connect`, `php artisan premier:connect-due` says how much it puts into the line |

**Stopping everything at once.** Whoever administers the center stops one provider or all reading for every
company. It holds before the next question to a provider, and a page that is on its way is not taken in. What was
read stays, and nothing is lost: it goes on from its last page.

**After a restore from a backup** the place of each reading is the one it had then. It reads from there again, and
what came in before is not counted twice. A stop that was made after the backup is gone and has to be made again.

**An empty queue loses nothing.** The readings stand in the database. After about five minutes those whose place in
the queue is gone are put there again.
