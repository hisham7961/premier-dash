#!/usr/bin/env bash
# Every figure of part 1 of docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md, taken again.
#
#   tools/bench/workforce.sh <a database for measuring> <a world with the center> [folder]
#   tools/bench/workforce.sh premier_bench_all pd_world_v6 storage/bench/workforce
#
# The first is what `dataset.php` and `legal-records.php` filled, the second what `tools/screens/demo/legal.php` built. Both
# stay as they are: a copy of each is made, brought to this release and dropped at the end, whatever happens. That
# takes as much disk as the two together and 4 GB for the records of both centers.
#
#   WHAT=…     some of these, in this order; without it all of them
#                asked      the business, legal and strategic questions: as many statements with the center off as the release
#                           BEFORE (d52fdb57) asks, and at most MORE (15) more with it on
#                           and nobody at work than with it off, over the same records
#                pages      every page of the center, over the grown workforce of workforce-records.php
#                business   the business questions alone, beside employees at work, and alone again
#                legal, center, workforce     the same for the legal ones, the strategic center and the pages of this one.
#                           `legal` is not taken unless it is named
#                queue      how the lane gets on, by one worker and by all
#                picture    the office in a browser, by how many work in it (tools/office/measure.mjs); it needs no database
#   RUNS=2     requests for each question in each of the three passes; what api.php asks is asked three times at the least
#   SCALE=small  COMPANIES=2 BREADTH=1 MONTHS=1     fewer records of both centers, to try it through
#   SECONDS_EACH=120   how long each part of `queue` lasts
#   ONLY=cash    of business, legal, center and workforce only the questions with this in their name
#   INTO=docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md puts the tables between its marks as well
#
# What is done stands in the folder and is not done again: after a cut the same command goes on with the part it was in. To
# take a part anew, name another folder. The machine should do nothing else: its load stands above each table.
# The database is reached the way libpq is told to: PGHOST, PGUSER, PGPASSWORD. PostgreSQL, redis-server and the
# browser of Playwright have to be there. No provider is asked and nothing leaves the machine.
set -euo pipefail

from=${1:?which database for measuring}
world=${2:?which world with the center}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
into=${3:-$here/backend/storage/bench/workforce}
of=${WORKFORCE_COPY:-bench_workforce}
what=,${WHAT:-asked,pages,business,center,workforce,queue,picture},
before=${BEFORE:-d52fdb57}
export PGHOST=${PGHOST:-127.0.0.1} PGUSER=${PGUSER:-premier}
export DB_USERNAME=$PGUSER DB_HOST=$PGHOST DB_PASSWORD=${PGPASSWORD:-}

[[ $of == *bench* ]] || { echo "WORKFORCE_COPY has to say that it is for measuring: it is dropped at the end." >&2; exit 1; }
[[ $of != "$from" && $of != "$world" ]] || { echo "The copy cannot be the database it is a copy of." >&2; exit 1; }
mkdir -p "$into"
into=$(cd "$into" && pwd)
work=$(mktemp -d)
failed=0

tidy() {
    rm -rf "${work:?}"
    psql -q -d postgres -c "drop database if exists ${of} with (force)" -c "drop database if exists ${of}_world with (force)" 2>/dev/null || true
}
trap tidy EXIT
trap 'exit 130' INT TERM HUP

# shellcheck source=tools/upgrade/older-release.sh
source "$here/tools/upgrade/older-release.sh"
nothing_leaves "$work"

wants() { [[ $what == *",$1,"* ]]; }
# Only what is missing in the folder is made.
is_done() { [ -s "$into/$1" ]; }
# Its own answer is kept: a part that found something wrong is told at the end, and the others are still taken.
step() {
    local name=$1 began answer=0 log
    shift
    began=$(date +%s)
    log="$into/$(tr -c 'a-z0-9\n' '-' <<< "${name,,}" | cut -c1-50).log"
    "$@" > "$log" 2>&1 || answer=$?
    printf '%-58s %5d s%s\n' "$name" "$(($(date +%s) - began))" "$([ "$answer" = 0 ] || echo "   answered $answer")"
    [ "$answer" = 0 ] || { tail -15 "$log" | cut -c1-300; failed=1; }
    return "$answer"
}

# api.php and strategy-pages.php of this release, over the code in $1, told as $2-….json. A count does not depend on how busy
# the machine is, so the three are asked side by side; whoever did not answer has no file, and that is told at the end.
questions() {
    local code=$1 as=$2 part one jobs=()
    for part in business legal; do
        is_done "$as-$part.json" || { step "$as: $part" php "$code/tools/bench/api.php" --database="$of" --part=$part --later --runs=1 --json="$into/$as-$part.json" & jobs+=($!); }
    done
    is_done "$as-center.json" || { step "$as: center" php "$code/tools/bench/strategy-pages.php" --database="$of" --runs=1 --json="$into/$as-center.json" & jobs+=($!); }
    for one in "${jobs[@]}"; do wait "$one" || true; done
}
# Nothing is put in a queue by these two acts; the port says that it is not the Redis of this machine.
lane() { env DB_DATABASE="$of" QUEUE_CONNECTION=redis REDIS_PORT=6398 php "$here/tools/bench/workforce-lane.php" "$@"; }
asked_of() { is_done "$1-business.json" && is_done "$1-legal.json" && is_done "$1-center.json"; }

needs_copy=0
wants asked && ! { asked_of before && asked_of off && asked_of rest && asked_of on; } && needs_copy=1
wants pages && ! is_done pages.json && needs_copy=1
for one in business legal center workforce queue; do wants $one && ! is_done "$one.md" && needs_copy=1; done

if [ $needs_copy = 1 ]; then
    tidy
    mkdir -p "$work"
    step 'A copy of both databases' psql -q -d postgres -c "create database ${of} template ${from}" -c "create database ${of}_world template ${world}"
    for one in "$of" "${of}_world"; do
        works_on "$here" "$one"
        step "$one brought to this release" env DB_DATABASE="$one" php "$here/backend/artisan" migrate --force
    done
    step 'The records of the strategic center' php "$here/tools/bench/strategy-records.php" --database="$of" --world="${of}_world" --companies="${COMPANIES:-8}" --breadth="${BREADTH:-4}" --months="${MONTHS:-12}" --items=12 --looks=26 \
        --username="$PGUSER" ${PGPASSWORD:+--password="$PGPASSWORD"}
    psql -q -d postgres -c "drop database ${of}_world with (force)"
    psql -q -d "$of" -c 'vacuum analyze'

    # The release before works on the tables of this one: every migration only adds, and that is one of the ways back.
    if wants asked && ! asked_of before; then
        mkdir "$work/before"
        older_release "$before" "$work/before"
        cp "$here"/tools/bench/{api,quiet,legal-cases}.php "$here"/tools/bench/*pages* "$work/before/tools/bench/"
        works_on "$work/before" "$of"
        questions "$work/before" before
    fi
    ! wants asked || questions "$here" off

    if [ -f "$here/tools/bench/workforce-records.php" ]; then
        step 'The records of the workforce' php "$here/tools/bench/workforce-records.php" --database="$of" --scale="${SCALE:-full}"
        psql -q -d "$of" -c 'vacuum analyze'
    else
        echo 'tools/bench/workforce-records.php is not there: the workforce is the four offices of the lane alone.'
    fi

    # Over the same records with the center turned off and on again, and nobody at work: nothing takes from the queue meanwhile.
    if wants asked && ! { asked_of rest && asked_of on; }; then
        step 'The four offices of the lane' lane --do=staff
        step 'The center turned off' lane --do=turn --count=0
        questions "$here" rest
        step 'The center turned on' lane --do=turn --count=1
        questions "$here" on
    fi

    if wants pages && ! is_done pages.json; then
        step 'The pages of the center' php "$here/tools/bench/workforce-pages.php" --database="$of" --json="$into/pages.json" || true
        step 'What a page asks in a larger office' php "$here/tools/bench/workforce-pages.php" --database="$of" --grows=yes --json="$into/grows.json" || true
    fi

    for one in business legal center workforce queue; do
        if wants $one && ! is_done "$one.md"; then
            step "$one, beside employees at work" php "$here/tools/bench/beside-workforce.php" --database="$of" --folder="$into" --what=$one --runs="${RUNS:-2}" --seconds="${SECONDS_EACH:-120}" ${ONLY:+--filter="$ONLY" --page="$ONLY"} || true
        fi
    done
fi

if wants picture && ! is_done picture.json; then
    step 'The picture of an office' env -u HTTP_PROXY -u HTTPS_PROXY node "$here/tools/office/measure.mjs" --json "$into/picture.json" || true
fi

if wants asked; then
    php "$here/tools/bench/asked-more.php" "$into" --more="${MORE:-15}" || failed=1
fi

python3 "$here/tools/bench/workforce-tables.py" "$into" ${INTO:+--into="$INTO"}
exit $failed
