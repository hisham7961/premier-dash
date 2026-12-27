#!/bin/bash
# run-bg.sh DB LOG PATHS… : the tests named, in the tree's own backend, with the raw end of them in LOG
DB=$1; LOG=$2; shift 2
T_DIR=$PWD T_LIMIT=3000 TEST_SCHEMA_KEPT=1 bash /tmp/premier-v4/tools/t.sh $DB "$@" > $LOG 2>&1
tail -40 $LOG | cut -c1-600
