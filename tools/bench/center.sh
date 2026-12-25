#!/usr/bin/env bash
# Every figure of section 1 of docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md, taken again.
#
#   tools/bench/center.sh <a database for measuring> <a world with the center> [folder]
#   tools/bench/center.sh premier_bench_all pd_demo storage/bench/center
#
# The first is what `dataset.php` and `legal-records.php` filled, the second what `tools/screens/demo/legal.php` built. Both
# stay as they are: a copy of each is made, brought to this release and dropped at the end, whatever happens. That
# takes as much disk as the two together and 4 GB for the records of the center.
#
# RUNS (3) requests for each question in each of the three passes, WHAT (center,business,legal) which of them.
# INTO=docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md puts the tables into the document as well.
# The database is reached the way libpq is told to: PGHOST, PGUSER, PGPASSWORD.
set -euo pipefail

from=${1:?which database for measuring}
world=${2:?which world with the center}
here=$(cd "$(dirname "$0")/../.." && pwd)
into=${3:-$here/backend/storage/bench/center}
of=${CENTER_COPY:-bench_center}
export PGHOST=${PGHOST:-127.0.0.1} PGUSER=${PGUSER:-premier}
export DB_USERNAME=$PGUSER DB_HOST=$PGHOST DB_PASSWORD=${PGPASSWORD:-}

drop() { psql -q -d postgres -c "drop database if exists ${of} with (force)" -c "drop database if exists ${of}_world with (force)"; }
trap drop EXIT
drop
psql -q -d postgres -c "create database ${of} template ${from}" -c "create database ${of}_world template ${world}"

for one in "$of" "${of}_world"; do
    (cd "$here/backend" && DB_DATABASE=$one php artisan migrate --force > /dev/null)
done

mkdir -p "$into"
php "$here/tools/bench/strategy-records.php" --database="$of" --world="${of}_world" --companies=8 --breadth=4 --months=12 --items=12 --looks=26 \
    --username="$PGUSER" ${PGPASSWORD:+--password="$PGPASSWORD"} > "$into/records.txt"
tail -1 "$into/records.txt"
php "$here/tools/bench/beside-research.php" --database="$of" --folder="$into" --what="${WHAT:-center,business,legal}" --runs="${RUNS:-3}" ${INTO:+--into="$INTO"}
