#!/usr/bin/env bash
#
# The before-and-after measurement published in docs/v2.1/PERFORMANCE_BEFORE_AFTER.md.
#
# Three passes over the same benchmark database, back to back, in one invocation, because the
# figures are only comparable if nothing about the machine changed between them:
#
#   1. BEFORE, ceiling lifted  — the PHP conversion fold with MAX_FOLD_ROWS raised, so the cases
#                                the shipped ceiling refuses still produce a time. This is the
#                                like-for-like column.
#   2. BEFORE, as shipped      — the PHP fold with the shipped ceiling. This is the state the
#                                owner met, refusals and all.
#   3. AFTER                   — the SQL conversion fold, rate calendar built, shipped ceiling.
#
# The PHP fold is forced by deleting the calendar's state row, which is what RateCalendar::isFresh
# reads. That is not a contrivance: it is the state of a database that has never synced.
#
# Usage:  bash tools/bench/before-after.sh [output-directory] [runs]
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OUT="${1:-${ROOT}/storage/bench}"
RUNS="${2:-5}"
DB="${PREMIER_BENCH_DATABASE:-premier_bench}"
PGUSER_="${PREMIER_BENCH_USER:-premier}"
PGHOST_="${PREMIER_BENCH_HOST:-127.0.0.1}"

mkdir -p "$OUT"
cd "$ROOT"

stale() {
    PGPASSWORD="${PGPASSWORD:-premier_dev}" psql -h "$PGHOST_" -U "$PGUSER_" -d "$DB" \
        -qtAc "delete from currency_rate_calendar_state" >/dev/null
}

fresh() {
    (cd backend && DB_DATABASE="$DB" php artisan premier:rate-calendar >/dev/null)
}

echo "===== BEFORE: PHP fold, fold ceiling lifted so refused cases yield a time ====="
stale
PREMIER_ANALYTICS_MAX_FOLD_ROWS=2000000 \
    php tools/bench/api.php --part=business --database="$DB" --runs="$RUNS" --json="$OUT/before-lifted.json"

echo
echo "===== BEFORE: PHP fold, shipped ceiling — the refusals as the owner met them ====="
stale
php tools/bench/api.php --part=business --database="$DB" --runs=3 --json="$OUT/before-shipped.json"

echo
echo "===== AFTER: SQL fold, shipped ceiling ====="
fresh
php tools/bench/api.php --part=business --database="$DB" --runs="$RUNS" --json="$OUT/after.json"

echo
echo "Wrote $OUT/{before-lifted,before-shipped,after}.json"
echo "Tables:  python3 tools/bench/before-after-table.py $OUT"
