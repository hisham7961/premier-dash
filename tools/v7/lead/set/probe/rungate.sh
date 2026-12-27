#!/bin/bash
# run.sh LINES [explain] : the probe over wt/int with a database of its own, removed afterwards
cd ${PROBE_AT:-/tmp/premier-v4/wt/gate}/backend || exit 1
python3 /tmp/claude-0/s/917611822860/scratchpad/probe/make.py "$@" && php -l tests/Feature/Zz/ProbeTest.php | grep -v "^No syn"
DB_DATABASE=${PROBE_DB:-pd_gate} timeout 560 php vendor/bin/phpunit --no-progress --colors=never tests/Feature/Zz/ProbeTest.php > /tmp/premier-v4/tmp/prof.out 2>&1
rm -f tests/Feature/Zz/ProbeTest.php; rmdir tests/Feature/Zz
sed -n '5,$p' /tmp/premier-v4/tmp/prof.out | cut -c1-210
