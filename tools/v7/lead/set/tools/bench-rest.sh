#!/usr/bin/env bash
# bench-rest.sh PART... : the later steps of tools/bench/all.sh, one by one, over the database KEEP=1 left.
# PART is before, kept-before, beside or publish. A task here may run for two hours, and the whole large run takes longer.
set -euo pipefail
ROOT=/tmp/premier-v4/wt/inttest DB=premier_bench_all OUT=/tmp/premier-v4/bg/bench-large RUNS="${RUNS:-15}" BEFORE=d61d8c7
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-postgres}" PGPASSWORD="${PGPASSWORD:-}"
export DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD"
source "$ROOT/tools/upgrade/older-release.sh"
nothing_leaves "$WORK"
KEPT="$(sed -n "s/^KEPT='\(.*\)'$/\1/p" "$ROOT/tools/bench/all.sh")"
[ -n "$KEPT" ]
older() {
    [ -d "$WORK/before" ] && return
    mkdir "$WORK/before"
    older_release "$BEFORE" "$WORK/before"
    cp "$ROOT"/tools/bench/{api,quiet}.php "$WORK/before/tools/bench/"
}
for part in "$@"; do
    began=$(date +%s) answer=0
    case "$part" in
        before) older; php "$WORK/before/tools/bench/api.php" --database="$DB" --part=business --runs="$RUNS" --json="$OUT/before.json" || answer=$? ;;
        kept-before) older; php "$WORK/before/tools/bench/api.php" --database="$DB" --part=business --cold --filter="$KEPT" --json="$OUT/kept-before.json" || answer=$? ;;
        beside) php "$ROOT/tools/bench/beside-evaluation.php" --database="$DB" --runs="$RUNS" --json="$OUT/beside.json" || answer=$? ;;
        publish) python3 "$ROOT/tools/bench/publish.py" "$OUT" --document="$ROOT/docs/v4/PERFORMANCE_RESULTS.md" || answer=$? ;;
    esac
    echo "== $part answered $answer after $(($(date +%s) - began)) s"
done
