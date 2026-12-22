#!/bin/bash
# Regenerate what only the lead regenerates, in wt/int.
S=/tmp/premier-v4; cd $S/wt/int/backend
out=$(DB_DATABASE=pd_int php artisan premier:openapi 2>&1); code=$?; [ $code = 0 ] && echo "$out" | grep -v '^$' | tail -1 || { echo "openapi: exit $code"; echo "$out" | head -40; }
DB_DATABASE=pd_int php artisan premier:locale-manifest 2>&1 | tail -1
DB_DATABASE=pd_int php artisan premier:metrics-fixture | python3 -m json.tool > $S/tmp/metrics.json && cp $S/tmp/metrics.json ../tools/screens/fixtures/analytics-metrics.json
DB_DATABASE=pd_int php artisan premier:metrics-doc 2>&1 | tail -1
DB_DATABASE=pd_int php artisan premier:ai-corpus --check 2>&1 | tail -1
(cd ../mobile && /opt/flutter/bin/dart format . 2>&1 | tail -1)
cd .. && git status --short | head
