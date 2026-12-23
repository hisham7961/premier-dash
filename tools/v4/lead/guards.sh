#!/bin/bash
# guards.sh [NAME…] — asks every architecture guard that needs no database, one after another, and prints only what one names.
# It is a look at the code and no test run: nothing is recorded as passed by it.
S=/tmp/premier-v4; W=${GUARD_DIR:-$S/wt/int}/backend; cd $W || exit 1
export QUIET=1
if [ $# -gt 0 ]; then list=$(for n in "$@"; do echo tests/Architecture/$n.php; done); else list=$(grep -L 'Tests\\TestCase' tests/Architecture/*Test.php); fi
printf '%s\n' $list | xargs -P 3 -I{} bash -c 'f={}; c="Tests\\Architecture\\$(basename $f .php)"; out=$(timeout 90 php -d memory_limit=1G '$S'/tools/guard.php '$W' "$c" 2>&1 | cut -c1-900 | head -60); [ -n "$out" ] && printf "### %s\n%s\n" "$(basename $f .php)" "$out"; true'
echo "asked: $(echo "$list" | wc -w)"
