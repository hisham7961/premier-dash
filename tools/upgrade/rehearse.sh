#!/usr/bin/env bash
#
# The way from an older release to this one, back, and forward again, on a scratch database.
#
#   bash tools/upgrade/rehearse.sh             from main before this release, d61d8c7
#   bash tools/upgrade/rehearse.sh COMMIT
#   FROM=DATABASE bash tools/upgrade/rehearse.sh [COMMIT]
#
# The older release is set up beside this one and filled with a year of its own demonstration, and with
# invented records in the tables that leaves empty. Then `premier:upgrade` of this checkout runs, the
# tables it brought are filled as well, the older release is asked everything it can be asked without
# naming a record, and the schema is taken back and brought forward again. After every step each record
# from before has to be there as it was. The first step that is not as it should be ends it with 1, and
# its last lines are shown.
#
# FROM starts at a copy of a database that is at the older release already, instead of a demonstration:
# your own, restored from a backup under another name. Only the copy is written to. It then needs the
# APP_KEY that database was written with, in backend/.env.
#
# It takes some minutes and needs git, psql and pg_dump. PGHOST, PGPORT, PGUSER and PGPASSWORD name an
# account that may create databases: `postgres` at 127.0.0.1 where nothing is said. The one database it
# makes is called premier_rehearsal and is gone afterwards. KEEP=1 leaves it, and the folder with the logs.
#
# It says nothing about containers, workers, Redis, the backup itself or the pages.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OLD="${1:-d61d8c7}"
DB=premier_rehearsal
WORK="$(mktemp -d)"
WAS="$WORK/backend"

export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}" PGPASSWORD="${PGPASSWORD:-}"
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD" DB_DATABASE="$DB"
# Nothing waits in a queue or a cache that something else uses, and nothing is sent to anybody.
export APP_ENV=local QUEUE_CONNECTION=sync CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array

if [ -z "${FROM:-}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"

if [ "$(psql -d postgres -Atc "select count(*) from pg_stat_activity where datname = '$DB'")" != 0 ]; then
    echo "Something is connected to $DB. One rehearsal at a time." >&2
    rm -rf "$WORK"
    exit 1
fi

# shellcheck disable=SC2329 # called by the trap
tidy() {
    [ "${KEEP:-}" = 1 ] && { echo "Left: the database $DB and $WORK"; return; }
    psql -d postgres -qc "drop database if exists $DB with (force)" >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap tidy EXIT

ask() { psql -d "$DB" -Atc "$1"; }
step() { printf '\n%s\n' "$1"; }

# Runs one command, says how long it took, and ends the rehearsal where it does not answer 0.
must() {
    local log="$WORK/$1.log" began answer=0
    shift
    began="$(date +%s%N)"
    "$@" >"$log" 2>&1 || answer=$?
    printf '   answered %d after %s seconds\n' "$answer" "$(awk "BEGIN { printf \"%.1f\", ($(date +%s%N) - $began) / 1e9 }")"
    [ "$answer" = 0 ] || { tail -25 "$log"; exit 1; }
}

old() { (cd "$WAS" && php artisan "$@"); }
new() { (cd "$ROOT/backend" && php artisan "$@"); }
rows() { php "$ROOT/tools/upgrade/rows.php" "$DB" "$WORK/rows.json"; }
schema() { pg_dump --schema-only --no-owner --no-privileges "$DB" | grep -vE '^(--|\\|SET|SELECT pg_catalog|$)'; }

step "The release at $OLD, set up and filled"
older_release "$OLD" "$WORK"
psql -d postgres -qc 'set client_min_messages to warning' -c "drop database if exists $DB with (force)"

if [ -n "${FROM:-}" ]; then
    psql -d postgres -qc "create database $DB template \"$FROM\""
    echo "   a copy of $FROM"
else
    psql -d postgres -qc "create database $DB"
    must old-migrate old migrate --force
    must old-seed old db:seed --force
    must old-demo old premier:generate-demo
    must old-sync old odoo:sync --mode=initial
fi

php "$ROOT/tools/upgrade/fill.php" "$DB"
rows
php "$ROOT/tools/upgrade/addresses.php" "$WAS" "$DB" "$WORK/addresses.json"
schema >"$WORK/schema-before.sql"

step 'premier:upgrade --dry-run, which may change nothing'
must dry new premier:upgrade --dry-run
rows

step 'premier:upgrade'
must upgrade new premier:upgrade
echo "   $(ask 'select count(*) from migrations where batch = (select max(batch) from migrations)') migrations"
rows
BATCH="$(ask 'select max(batch) from migrations')"

step 'premier:upgrade again, which finds nothing to do'
must again new premier:upgrade
[ "$(ask 'select max(batch) from migrations')" = "$BATCH" ] || { echo '   it ran migrations a second time'; exit 1; }

step 'Records in the tables that are new'
php "$ROOT/tools/upgrade/fill.php" "$DB"

step "The release at $OLD on the new schema"
php "$ROOT/tools/upgrade/addresses.php" "$WAS" "$DB" "$WORK/addresses.json"

step 'Back'
must back new migrate:rollback --batch="$BATCH" --force
rows
schema >"$WORK/schema-after.sql"
echo '   what is not as it was in the schema:'
diff "$WORK/schema-before.sql" "$WORK/schema-after.sql" | grep '^[<>]' | cut -c1-240 | sed 's/^/     /' || echo '     nothing'

step 'Forward again'
must forward new premier:upgrade
rows

printf '\nRehearsed from %s to %s and back.\n' "$OLD" "$(git -C "$ROOT" rev-parse --short HEAD)"
