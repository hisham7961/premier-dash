#!/usr/bin/env bash
#
# Whether everybody can still do in this release what they could in the one before.
#
#   bash tools/release/walk.sh                 from main before this release, d52fdb57 (V5)
#   bash tools/release/walk.sh COMMIT
#   FROM=DATABASE bash tools/release/walk.sh [COMMIT]
#
# The release before is set up beside this one with a year of its own demonstration and an invented
# record in every table that leaves empty. People with every kind of right are made in it, and it is
# asked every address it has as each of them (`ask.php`). Then `premier:upgrade` of this checkout brings
# the installation here, and this release is asked the same by the same people. What it does not give any
# more is named with whom it was taken from (`compare.py`), and ends this with 1.
#
# What was changed on purpose stands in `on_purpose.json` with the reason and is named apart. The rest is
# put back, or decided and written there.
#
# FROM starts at a copy of a database that is at the release before already, instead of a demonstration.
# Only the copy is written to. It then needs the APP_KEY that database was written with, in backend/.env.
#
# It takes about a quarter of an hour, five minutes from a copy, and needs git, psql and python3. PGHOST,
# PGPORT, PGUSER and PGPASSWORD name an account that may create databases: `postgres` at 127.0.0.1 where
# nothing is said. The one database it makes is called premier_rehearsal_walk and is gone afterwards.
# KEEP=1 leaves it, and the folder with both sets of answers. VALUES=1 names every figure and word the
# owner is told otherwise as well.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
HERE="$ROOT/tools/release"
OLD="${1:-d52fdb57}"
DB=premier_rehearsal_walk
WORK="$(mktemp -d)"

export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}" PGPASSWORD="${PGPASSWORD:-}"
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD" DB_DATABASE="$DB"
# Nothing waits in a queue or a cache that something else uses, and nothing is sent to anybody.
export APP_ENV=local QUEUE_CONNECTION=sync CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array ODOO_PROVIDER=mock REDIS_PREFIX=premier_walk_

if [ -z "${FROM:-}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"

# shellcheck disable=SC2329 # called by the trap
tidy() {
    [ "${KEEP:-}" = 1 ] && { echo "Left: the database $DB and $WORK"; return; }
    psql -d postgres -qc "drop database if exists $DB with (force)" >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap tidy EXIT

step() { printf '\n%s\n' "$1"; }

# Runs one command and ends the walk where it does not answer 0.
must() {
    local log="$WORK/$1.log"
    shift
    "$@" >"$log" 2>&1 || { tail -25 "$log"; exit 1; }
}

old() { (cd "$WORK/backend" && php artisan "$@"); }
new() { (cd "$ROOT/backend" && php artisan "$@"); }
walk() { php -d memory_limit=1G "$HERE/ask.php" --backend="$1" --database="$DB" --offers="$WORK/offers.json" --out="$WORK/$2.json" "${@:3}"; }

step "The release at $OLD, set up and filled"
older_release "$OLD" "$WORK"
psql -d postgres -qc 'set client_min_messages to warning' -c "drop database if exists $DB with (force)"

if [ -n "${FROM:-}" ]; then
    psql -d postgres -qc "create database $DB template \"$FROM\""
else
    psql -d postgres -qc "create database $DB"
    must migrate old migrate --force
    must seed old db:seed --force
    must demo old premier:generate-demo
    must sync old odoo:sync --mode=initial
fi

php "$ROOT/tools/upgrade/fill.php" "$DB"
php "$HERE/offers.php" "$WORK/backend" >"$WORK/offers.json"

step 'Asked by everybody'
walk "$WORK/backend" before --readers

step 'premier:upgrade'
must upgrade new premier:upgrade
tail -1 "$WORK/upgrade.log"

step 'This release, asked the same by the same people'
walk "$ROOT/backend" now --same="$WORK/before.json"

python3 "$HERE/compare.py" "$WORK/before.json" "$WORK/now.json" ${VALUES:+--values}
