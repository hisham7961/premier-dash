#!/usr/bin/env bash
# tour7.sh OUT PORT args… : a round over the pages of the center in the tree wt/gate, over pd_look7
o=$1; p=$2; shift 2; W=/tmp/claude-0/s/917611822860/scratchpad/world; cd ${T:-/tmp/premier-v4/wt/gate}
DB_DATABASE=${DB:-pd_look7} SHOT_TOKENS=$W/tokens-pd_look7.json SHOT_DIR=$W/$o PLAYWRIGHT_PATH=/opt/node22/lib/node_modules/playwright timeout 1500 node tools/screens/tour.mjs --serve=$p --pictures --workers=2 "$@" > $W/$o.log 2>&1
echo "exit $?" >> $W/$o.log; tail -5 $W/$o.log
