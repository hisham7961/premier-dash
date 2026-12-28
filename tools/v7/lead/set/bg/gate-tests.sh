#!/bin/bash
# the joined gate: server tests of the workforce and of the guards in four parts, then the web
cd /tmp/premier-v4/wt/gate/backend || exit 1
psql -U postgres -h 127.0.0.1 -qAt -c "select pg_terminate_backend(pid) from pg_stat_activity where datname='pd_gate'" > /dev/null 2>&1
T_LIMIT=3300 bash /tmp/premier-v4/tools/split.sh gate 4 tests/Architecture tests/Feature/Workforce > /tmp/premier-v4/bg/gate-tests.out 2>&1
echo "server done $(date -u +%H:%M)" >> /tmp/premier-v4/bg/gate-tests.out
