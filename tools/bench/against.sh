#!/usr/bin/env bash
#
# Two releases asked the same questions about the same records, each on tables of its own making.
#
#   BEFORE=fb44e9e6 bash tools/bench/against.sh premier_bench_all
#
#   the name                             a database that holds the records as the release before keeps them, such
#                                        as one its own `KEEP=1 bash tools/bench/all.sh large` left. The release
#                                        before is asked about it, nothing in it is changed, and it stays
#   BEFORE=fb44e9e6                      the commit of the release before
#   RUNS=9                               how many requests a case
#   OUT=storage/bench-against            where what was measured is left
#   DOCUMENT=docs/…/RESULTS.md           write the tables between the marks of this document
#   KEEP=1                               leave the copy
#   PART=before|now                      only one of the two, where the other was measured already
#
# `all.sh` asks the release before about tables this release has migrated. That says what became slower and is
# enough where nothing in a table changed. Here this release brings a copy to its own tables with its own
# migrations first, as an upgrade does, so what it works out beforehand is counted to it and what it no longer
# reads is not. Everything `all.sh` says about the machine, the account of the database and what is sent holds
# here too: every record is invented, nothing is sent and no Odoo is asked.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
LOADED="${1:?Name the database that holds the records.}"
BEFORE="${BEFORE:?Name the commit of the release before, as in BEFORE=fb44e9e6.}"
OUT="${OUT:-$ROOT/storage/bench-against}"
RUNS="${RUNS:-9}"
COPY="${LOADED}_now"
WORK="$(mktemp -d)"
FAILED=0

export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}" PGPASSWORD="${PGPASSWORD:-}"
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD"

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"
nothing_leaves "$WORK"

# shellcheck disable=SC2329 # called by the trap
tidy() {
    rm -rf "$WORK"
    [ "${KEEP:-}" = 1 ] || psql -d postgres -qc "drop database if exists \"$COPY\" with (force)" >/dev/null 2>&1 || true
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

# The same questions to both. A case that failed or answered with less than there is is named, and the others
# are still asked.
KEPT='dashboard (,=sales (year),=finance (year),=inventory,=report: financial summary,=insights,=data quality'
FILES='=legal: registers as a file (csv),=legal: registers as a file (xlsx),=legal: package of evidence'
questions() {
    local release="$1" code="$2" database="$3" mark="$4"
    shift 4
    step "$release: the legal centre" "$@" "$code/tools/bench/api.php" --database="$database" --part=legal --runs="$RUNS" --json="$OUT/${mark}legal.json" || FAILED=1
    step "$release: the business pages" "$@" "$code/tools/bench/api.php" --database="$database" --part=business --runs="$RUNS" --json="$OUT/${mark}business.json" || FAILED=1
    step "$release: with nothing kept, the legal centre" "$@" "$code/tools/bench/api.php" --database="$database" --part=legal --cold --filter="legal: control tower,legal: morning summary" --json="$OUT/${mark}kept-legal.json" || FAILED=1
    step "$release: with nothing kept, the business pages" "$@" "$code/tools/bench/api.php" --database="$database" --part=business --cold --filter="$KEPT" --json="$OUT/${mark}kept.json" || FAILED=1
}

mkdir -p "$OUT"

if [ "${PART:-before}" = before ]; then
    mkdir "$WORK/before"
    older_release "$BEFORE" "$WORK/before"
    # Asked and timed by the same script.
    cp "$ROOT"/tools/bench/{api,quiet,legal-cases}.php "$WORK/before/tools/bench/"
    works_on "$WORK/before" "$LOADED"
    rm -f "$OUT"/before-*.json
    # Without a limit of memory: one page of it over the limit would leave the others not measured.
    questions "The release at $BEFORE" "$WORK/before" "$LOADED" before- php
fi

if [ "${PART:-now}" = now ]; then
    psql -d postgres -qc "drop database if exists \"$COPY\" with (force)" -c "create database \"$COPY\" template \"$LOADED\""
    works_on "$ROOT" "$COPY"
    rm -f "$OUT"/{legal,business,kept,kept-legal,later}.json
    step 'A copy brought to the tables of this release' env DB_DATABASE="$COPY" php "$ROOT/backend/artisan" migrate --force
    psql -d "$COPY" -qc 'vacuum analyze'
    # With the memory one request of the release has, so that a page that would fail for its reader fails here.
    questions 'This release' "$ROOT" "$COPY" '' php -d memory_limit=512M
    step 'This release: until a reader is told that a file is being written' php -d memory_limit=512M "$ROOT/tools/bench/api.php" --database="$COPY" --part=legal --runs="$RUNS" --later --filter="$FILES" --json="$OUT/later.json" || FAILED=1
fi

python3 "$ROOT/tools/bench/publish.py" "$OUT" --against="$BEFORE" ${DOCUMENT:+--document="$DOCUMENT"}

exit "$FAILED"
