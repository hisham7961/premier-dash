#!/bin/bash
# gate-check.sh NAME PATHS… — bring the spare tree to the joined state and run there the tests named, then the whole web suite.
# Logs: S/bg/gate-NAME.txt and S/bg/gate-NAME-web.txt; what it prints is the last lines and what failed.
S=/tmp/premier-v4; N=$1; shift; cd $S/wt/gate && git merge -q --ff-only wt/int || exit 1
psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists pd_gate" -c "create database pd_gate template pd_int owner premier" || exit 1
cd backend; echo "on $(git log --oneline -1)"
T_DIR=$PWD T_LIMIT=5000 TEST_SCHEMA_KEPT=1 bash $S/tools/t.sh pd_gate "$@" > $S/bg/gate-$N.txt 2>&1
tail -3 $S/bg/gate-$N.txt | cut -c1-200; grep -E -A9 "^[0-9]+\) " $S/bg/gate-$N.txt | cut -c1-240 | head -60
node --test "resources/js/**/*.test.mjs" > $S/bg/gate-$N-web.txt 2>&1; grep -E "^# (tests|pass|fail)" $S/bg/gate-$N-web.txt | paste -sd' '; grep -E "^ *not ok" $S/bg/gate-$N-web.txt | head
