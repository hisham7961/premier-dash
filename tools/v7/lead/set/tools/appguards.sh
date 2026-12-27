#!/bin/bash
# appguards.sh [NAME…] — asks the architecture guards that start the application and touch no data, and prints what one names.
# Like guards.sh a look at the code and no test run. GUARD_DIR for another tree, DB_DATABASE for its database, AT_ONCE for how many together.
S=/tmp/premier-v4; W=${GUARD_DIR:-$S/wt/int}/backend; cd $W || exit 1
export QUIET=1 DB_DATABASE=${DB_DATABASE:-pd_int}
if [ $# -gt 0 ]; then list=$(for n in "$@"; do echo tests/Architecture/$n.php; done); else list=$(grep -l 'Tests\\TestCase' tests/Architecture/*Test.php | xargs grep -L 'RefreshDatabase\|DatabaseTransactions\|DatabaseMigrations'); fi
printf '%s\n' $list | xargs -P ${AT_ONCE:-2} -I{} nice -n 12 bash -c 'f={}; c="Tests\\Architecture\\$(basename $f .php)"; out=$(timeout 240 php -d memory_limit=1G '$S'/tools/guard.php '$W' "$c" 2>&1 | cut -c1-1500 | head -70); [ -n "$out" ] && printf "### %s\n%s\n" "$(basename $f .php)" "$out"; true'
echo "asked: $(echo "$list" | wc -w)"
