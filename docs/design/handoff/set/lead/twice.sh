#!/usr/bin/env bash
# twice.sh FILE… : files of tests of the app in wt/qa0, by the clock of today and by that of 1 January 2027
cd /tmp/premier-v4/wt/qa0/mobile; export PATH=/opt/flutter/bin:$PATH
C=/tmp/premier-v4/tools/lead/clock.so
echo "== today"; flutter test --no-pub -r compact "$@" 2>&1 | tr '\r' '\n' | grep -v '^\s*$' | tail -3 | cut -c1-260
echo "== 2027"; NOW=$(date -u -d "${CLOCK_AT:-2027-01-01 09:00}" +%s) TZ=UTC LD_PRELOAD=$C flutter test --no-pub -r compact "$@" 2>&1 | tr '\r' '\n' | grep -v '^\s*$' | tail -3 | cut -c1-260
