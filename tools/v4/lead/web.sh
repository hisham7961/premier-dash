#!/bin/bash
# web.sh NAME [BACKEND_DIR] — the whole web suite; full log in S/bg/web-NAME.log, the failures and the count in S/bg/web-NAME.
S=/tmp/premier-v4; cd ${2:-$S/wt/int/backend}
rm -f $S/bg/web-$1; npm test > $S/bg/web-$1.log 2>&1
{ grep -A22 "^ *not ok" $S/bg/web-$1.log | grep -v "duration_ms\|type:\|^--" | head -200; grep "^# \(tests\|pass\|fail\)" $S/bg/web-$1.log | tr '\n' ' '; date -u +%T; } > $S/bg/web-$1.part; mv $S/bg/web-$1.part $S/bg/web-$1
