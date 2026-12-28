#!/usr/bin/env bash
#
# The way from an older release to this one, back, and forward again, on a scratch database.
#
#   bash tools/upgrade/rehearse.sh             from main before this release, fe8ed395 (V6)
#   bash tools/upgrade/rehearse.sh COMMIT      from another one, such as d52fdb57 (V5)
#   FROM=DATABASE bash tools/upgrade/rehearse.sh [COMMIT]
#   FROM=DATABASE BUSINESS=TOKENS bash tools/upgrade/rehearse.sh [COMMIT]
#
# The older release is set up beside this one and filled with a year of its own demonstration, and with
# invented records in the tables that leaves empty. Then `premier:upgrade` of this checkout runs, the
# tables it brought are filled as well, the older release is asked everything it can be asked without
# naming a record, and the schema is taken back and brought forward again. After every step each record
# from before has to be there as it was. The first step that is not as it should be ends it with 1, and
# its last lines are shown.
#
# FROM starts at a copy of a database that is at the older release already, instead of a demonstration:
# your own, restored from a backup under another name. Only a copy of that one is written to. It then needs
# the APP_KEY that database was written with, in backend/.env.
#
# BUSINESS puts this release to use before anything else is tried: the invented business of tools/v7/world in the
# companies of an invented world that tools/screens/demo/legal.php of the older release made in FROM, with its file of
# tokens, and guardians that look at it. The older release is asked every address it has, records in them and all, as the
# owner and as two who hold less, and has to answer word for word the same: before the upgrade and on the schema it
# brought, and after the use with that work set aside and on a copy where the schema was taken back and nothing of it is left.
# What may differ stands in older_again.json, with the reason.
#
# It takes some ten minutes, seven of them for the demonstration of the older release, which FROM spares, and
# with BUSINESS some twenty. It needs git and psql. PGHOST, PGPORT, PGUSER and PGPASSWORD name an
# account that may create databases: `postgres` at 127.0.0.1 where nothing is said. The one database it
# makes is called premier_rehearsal, with BUSINESS pd_rehearsal and a copy of it, and is gone afterwards. REHEARSAL_DB gives it another name with that word
# in it, so that two people can rehearse on one server. KEEP=1 leaves it, and the folder with the logs.
#
# It can be run beside an installation people work with. Nothing is sent to anybody, no Odoo is asked, the
# workers there are not told to start again, and where the platform would work on any other database it
# ends before it has begun.
#
# It says nothing about containers, workers, Redis, the backup itself or the pages.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OLD="${1:-fe8ed395}"
# The invented business goes into no database whose name does not begin with pd_.
DB="${REHEARSAL_DB:-$([ -n "${BUSINESS:-}" ] && echo pd_rehearsal || echo premier_rehearsal)}"
WORK="$(mktemp -d)"
WAS="$WORK/backend"

export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}" PGPASSWORD="${PGPASSWORD:-}"
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD" DB_DATABASE="$DB"
export APP_ENV=local

if [ -z "${FROM:-}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"
nothing_leaves "$WORK"

if [ "$(psql -d postgres -Atc "select count(*) from pg_stat_activity where datname = '$DB'")" != 0 ]; then
    echo "Something is connected to $DB. One rehearsal at a time." >&2
    rm -rf "$WORK"
    exit 1
fi

# shellcheck disable=SC2329 # called by the trap
tidy() {
    [ "${KEEP:-}" = 1 ] && { echo "Left: the database $DB and $WORK"; return; }
    psql -d postgres -qc "drop database if exists $DB with (force)" -c "drop database if exists ${DB}_bare with (force)" >/dev/null 2>&1 || true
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
columns() { ask "select table_name || '.' || column_name from information_schema.columns join pg_tables on tablename = table_name and schemaname = table_schema where table_schema = 'public' order by 1"; }
rows() { php "$ROOT/tools/upgrade/rows.php" "$DB" "$WORK/${1:-rows}.json" "${@:2}"; }
schema() { php "$ROOT/tools/upgrade/schema.php" "$DB" "$WORK/schema.json"; }
# Every address with the records it names, asked of the older release at one moment of the clock: asked DATABASE NAME [AS-WAS-ASKED]
asked() { php -d memory_limit=2G "$ROOT/tools/release/ask.php" --backend="$WAS" --database="$1" --offers="$WORK/offers.json" --as="$READERS" --at="$MOMENT" --out="$WORK/$2.json" ${3:+--same="$WORK/$3.json"}; }
same() {
    python3 "$ROOT/tools/release/compare.py" "$WORK/$1.json" "$WORK/$2.json" --exact "$ROOT/tools/upgrade/older_again.json" >"$WORK/$2.log" && { head -1 "$WORK/$2.log" | sed 's/^/   /'; return; }
    grep -vE '^$' "$WORK/$2.log" | cut -c1-260 | head -60
    exit 1
}

step "The release at $OLD, set up and filled"
older_release "$OLD" "$WORK"
psql -d postgres -qc 'set client_min_messages to warning' -c "drop database if exists $DB with (force)"

if [ -n "${FROM:-}" ]; then
    psql -d postgres -qc "create database $DB template \"$FROM\""
    echo "   a copy of $FROM"
else
    psql -d postgres -qc "create database $DB"
fi

works_on "$WORK" "$DB"
works_on "$ROOT" "$DB"

if [ -z "${FROM:-}" ]; then
    must old-migrate old migrate --force
    must old-seed old db:seed --force
    must old-demo old premier:generate-demo
    must old-sync old odoo:sync --mode=initial
fi

php "$ROOT/tools/upgrade/fill.php" "$DB"
rows
php "$ROOT/tools/upgrade/addresses.php" "$WAS" "$DB" "$WORK/addresses.json"
schema
columns >"$WORK/columns.before"

# What an upgrade works out again anyway is worked out first, so that it is no difference afterwards.
if [ -n "${BUSINESS:-}" ]; then
    must its-own-first old premier:upgrade
    rows
    php "$ROOT/tools/release/offers.php" "$WAS" >"$WORK/offers.json"
    MOMENT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    READERS="$(ask "select string_agg(id::text, ',') from (select id from users where is_active and deleted_at is null and is_owner order by id limit 1) o") $(ask "select string_agg(u.id::text, ',') from (select distinct on (role_id) id from users where is_active and deleted_at is null and not is_owner order by role_id, id limit 2) u")"
    READERS="${READERS/ /,}"
    asked "$DB" before
fi

step 'premier:upgrade --dry-run, which may change nothing'
must dry new premier:upgrade --dry-run
rows

step 'premier:upgrade'
must upgrade new premier:upgrade
echo "   $(ask 'select count(*) from migrations where batch = (select max(batch) from migrations)') migrations"
rows
BATCH="$(ask 'select max(batch) from migrations')"
# What is new is open to nobody but an owner, and off until somebody turns it on.
GIVEN="$(ask "with new as (select id from permissions where key ~ '^($(new_to "$OLD"))[.]')
    select (select count(*) from permission_role where permission_id in (select id from new)) + (select count(*) from permission_user where permission_id in (select id from new))
        + (select count(*) from user_company_permissions where permission_id in (select id from new)) + (select count(*) from user_entity_permissions where permission_id in (select id from new))")"
[ "$GIVEN" = 0 ] || { echo "   $GIVEN rights of the new centers were given to somebody"; exit 1; }
[ "$(ask "select (select count(*) from enterprise_switches where is_on) + (select count(*) from app_settings where key = 'enterprise.center' and value->'v'->>'on' = 'true')")" = 0 ] || { echo '   the connectivity center is on'; exit 1; }
echo '   nobody was given a right of the new centers, and the connectivity center is off'

step 'premier:upgrade again, which finds nothing to do'
must again new premier:upgrade
[ "$(ask 'select max(batch) from migrations')" = "$BATCH" ] || { echo '   it ran migrations a second time'; exit 1; }

if [ -n "${BUSINESS:-}" ]; then
    step "The release at $OLD beside it, before anybody uses the center"
    must aside-unused new premier:before-older-release --write --to="$(older_is "$OLD")"
    asked "$DB" unused before
    same before unused
    must returned-unused new premier:upgrade

    step 'The invented business goes through it, and its guardians look'
    must business env DEMO_TOKENS="$BUSINESS" php "$ROOT/tools/v7/world/Make.php" small
    tail -12 "$WORK/business.log" | grep -aE '^small|rows|guard' || true
    must watched php "$ROOT/tools/upgrade/used.php" "$DB"
    cat "$WORK/watched.log"
    rows used

    step "The release at $OLD beside it, and where the schema was taken back"
    psql -d postgres -qc 'set client_min_messages to warning' -c "drop database if exists ${DB}_bare with (force)" -c "create database ${DB}_bare template \"$DB\""
    must bare env DB_DATABASE="${DB}_bare" php "$ROOT/backend/artisan" migrate:rollback --batch="$BATCH" --force
    must aside-in-use new premier:before-older-release --write --to="$(older_is "$OLD")"
    grep -E '^Set aside|^  ' "$WORK/aside-in-use.log"
    asked "${DB}_bare" bare
    asked "$DB" beside bare
    same bare beside
    must returned-in-use new premier:upgrade
    rows used
fi

step 'Records in the tables that are new, and in the new columns of the others'
cut -d. -f1 "$WORK/columns.before" | sort -u >"$WORK/tables.before"
COLUMNS="$(columns | comm -13 <(sort "$WORK/columns.before") <(sort) | awk -F. 'NR == FNR { was[$1]; next } $1 in was' "$WORK/tables.before" - | paste -sd,)"
php "$ROOT/tools/upgrade/fill.php" "$DB"
echo "   $(tr ',' '\n' <<<"$COLUMNS" | grep -c .) new columns in tables that were there"
export COLUMNS
php "$ROOT/tools/upgrade/fill.php" "$DB" 7 | sed 1d
unset COLUMNS
php "$ROOT/tools/upgrade/words.php" "$DB"
TASKS="$(ask 'select count(*) from tasks')"
rows filled

step "The release at $OLD on the new schema, once the work it cannot open is set aside"
# Each release opens the work of the centers it has.
must aside new premier:before-older-release --write --to="$(older_is "$OLD")"
grep -E '^Set aside|^  ' "$WORK/aside.log"
# With containers the older release brings itself up before it starts, and that may bring nothing of this back.
must its-own-upgrade old premier:upgrade
php "$ROOT/tools/upgrade/addresses.php" "$WAS" "$DB" "$WORK/addresses.json"

step 'premier:upgrade once more, which brings that work back'
must returned new premier:upgrade
[ "$(ask 'select count(*) from tasks')" -ge "$TASKS" ] || { echo '   some of it is missing'; exit 1; }
rows filled

step 'Back'
must back new migrate:rollback --batch="$BATCH" --force
rows rows ${BUSINESS:+--in-use}
schema
php "$ROOT/tools/upgrade/addresses.php" "$WAS" "$DB" "$WORK/addresses.json"

step 'Forward again'
must forward new premier:upgrade
rows rows ${BUSINESS:+--in-use}

printf '\nRehearsed from %s to %s and back.\n' "$OLD" "$(git -C "$ROOT" rev-parse --short HEAD)"
