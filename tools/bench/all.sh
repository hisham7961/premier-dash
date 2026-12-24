#!/usr/bin/env bash
#
# Every measurement of docs/v4/PERFORMANCE_RESULTS.md, from an empty database to its tables.
#
#   bash tools/bench/all.sh              small, a few requests a case: a quarter of an hour, twice that on a
#                                        machine others use
#   bash tools/bench/all.sh large        the size V3 was measured at, 15 requests a case: some hours
#
#   BEFORE=d61d8c7                       ask the release at that commit the same questions on the same data
#   WORLD=pd_demo                        take the invented legal records from this database, filled by
#                                        tools/screens/demo/legal.php, instead of making one
#   OUT=storage/bench                    where what was measured is left
#   PUBLISH=1                            write the tables into the document
#   KEEP=1                               leave the databases
#   LOADED=premier_bench_all             measure what this database holds, such as one KEEP=1 left, and leave it
#                                        there. Loading is what takes the hours of the large run
#   RUNS=3                               how many requests a case
#   PATIENCE=120                         after how many seconds a statement is ended and the page that asked it
#                                        named as failed. The release before has pages that find no end at the
#                                        size V3 was measured at
#
# It makes `premier_bench_all` and `pd_bench_world` and drops them at the end. Nothing else on the server is
# touched, no cache is emptied, nothing is sent and no Odoo is asked: every record is invented. The account
# in PGUSER has to be one that may create databases and set `session_replication_role`, `postgres` where
# nothing is said.
#
# Leave the machine alone while it runs. A figure taken beside other work says how busy the machine was.
# It ends with 1 where a case failed or answered with less than there is, and where a page was slowed by the
# evaluation beside it, which on a busy machine is as often the other work. A case over its budget is a
# finding, not a failure, and is named in the tables.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SIZE="${1:-small}"
OUT="${OUT:-$ROOT/storage/bench}"
DB=premier_bench_all
MADE=pd_bench_world
WORK="$(mktemp -d)"
FAILED=0

case "$SIZE" in
    small) SCALE=0.05 RUNS="${RUNS:-3}" LEGAL=(--groups=4 --depth=3 --package=10) ;;
    large) SCALE=1 RUNS="${RUNS:-15}" LEGAL=(--groups=4 --depth=20 --package=25) ;;
    *) echo "The size is small or large, not $SIZE." >&2; exit 1 ;;
esac

export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}" PGPASSWORD="${PGPASSWORD:-}"
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD"

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"
nothing_leaves "$WORK"

# shellcheck disable=SC2329 # called by the trap
tidy() {
    rm -rf "$WORK"
    [ -n "${LOADED:-}" ] || [ "${KEEP:-}" = 1 ] && return
    psql -d postgres -qc "drop database if exists $DB with (force)" -c "drop database if exists $MADE with (force)" >/dev/null 2>&1 || true
}
trap tidy EXIT

# Runs one step and says how long it took. What it printed is shown where it did not answer 0.
step() {
    local what="$1" began answer=0
    shift
    began="$(date +%s)"
    "$@" >"$WORK/step.log" 2>&1 || answer=$?
    printf '%-62s %5d s%s\n' "$what" "$(($(date +%s) - began))" "$([ "$answer" = 0 ] || echo "   answered $answer")"
    [ "$answer" = 0 ] || tail -20 "$WORK/step.log"
    return "$answer"
}

# The same for a measurement: one that failed is named, and the others are still taken.
measure() { step "$@" || FAILED=1; }
# Asks with the memory one request of the release has. A page that wants more ends the run with 1, so a page
# that would fail for its reader is not measured as a slow one. The release before is asked without it: one
# page of it over the limit would leave none of the others measured.
asks() { php -d memory_limit=512M "$@"; }
artisan() { (cd "$ROOT/backend" && DB_DATABASE="$1" php artisan "${@:2}"); }
filled() { (cd "$ROOT/backend" && DB_DATABASE="$1" APP_ENV=local php ../tools/screens/demo/legal.php); }
fresh() {
    psql -d postgres -qc "drop database if exists $1 with (force)" -c "create database $1"
    works_on "$ROOT" "$1"
}

mkdir -p "$OUT"
rm -f "$OUT"/{legal,business,kept,beside,before,kept-before}.json
# These keep their answer for some minutes. What the reader waits for who comes when it has run out is asked
# with nothing kept, three times: what is thrown away is a cache in the memory of the script and no other.
KEPT='dashboard (,=sales (year),=finance (year),=inventory,=report: financial summary,=insights,=data quality'

if [ -n "${LOADED:-}" ]; then
    DB="$LOADED"
    works_on "$ROOT" "$DB"
else
    if [ -z "${WORLD:-}" ]; then
        WORLD="$MADE"
        fresh "$WORLD"
        step 'An invented business: tables' artisan "$WORLD" migrate --force
        step 'An invented business: people and what they may do' artisan "$WORLD" db:seed --force
        step 'An invented business: a year of trade' artisan "$WORLD" premier:generate-demo
        step 'An invented business: read as from Odoo' artisan "$WORLD" odoo:sync --mode=initial
        step 'An invented legal centre over it' filled "$WORLD"
    fi

    fresh "$DB"
    step 'The database to be measured: tables' artisan "$DB" migrate --force
    step "The database to be measured: trade at $SCALE of the published size" php "$ROOT/tools/bench/dataset.php" --database="$DB" --scale="$SCALE"
    step 'The database to be measured: a second Odoo account' php "$ROOT/tools/bench/second-connection.php" --database="$DB"
    step 'The database to be measured: legal records' php "$ROOT/tools/bench/legal-records.php" --database="$DB" --world="$WORLD" "${LEGAL[@]}" --username="$PGUSER" ${PGPASSWORD:+--password="$PGPASSWORD"}
    psql -d "$DB" -qc 'vacuum analyze'
fi

measure 'Every address of the legal centre, once' asks "$ROOT/tools/bench/every-address.php" --database="$DB"
cp "$WORK/step.log" "$OUT/every-address.txt"
measure 'The legal centre' asks "$ROOT/tools/bench/api.php" --database="$DB" --part=legal --runs="$RUNS" --json="$OUT/legal.json"
measure 'The business pages' asks "$ROOT/tools/bench/api.php" --database="$DB" --part=business --runs="$RUNS" --json="$OUT/business.json"
measure 'Those that keep their answer, with nothing kept' asks "$ROOT/tools/bench/api.php" --database="$DB" --part=business --cold --filter="$KEPT" --json="$OUT/kept.json"

if [ -n "${BEFORE:-}" ]; then
    mkdir "$WORK/before"
    older_release "$BEFORE" "$WORK/before"
    # The same questions, asked and timed by the same script.
    cp "$ROOT"/tools/bench/{api,quiet}.php "$WORK/before/tools/bench/"
    # It may name a case of its own as empty, and that says nothing about this release.
    step "The business pages of the release at $BEFORE" php "$WORK/before/tools/bench/api.php" --database="$DB" --part=business --runs="$RUNS" --json="$OUT/before.json" || true
    step 'The same with nothing kept' php "$WORK/before/tools/bench/api.php" --database="$DB" --part=business --cold --filter="$KEPT" --json="$OUT/kept-before.json" || true
fi

measure 'The business pages beside a full evaluation' asks "$ROOT/tools/bench/beside-evaluation.php" --database="$DB" --runs="$RUNS" --json="$OUT/beside.json"

if [ "${PUBLISH:-}" = 1 ]; then
    python3 "$ROOT/tools/bench/publish.py" "$OUT" --document="$ROOT/docs/v4/PERFORMANCE_RESULTS.md"
else
    python3 "$ROOT/tools/bench/publish.py" "$OUT"
fi

exit "$FAILED"
