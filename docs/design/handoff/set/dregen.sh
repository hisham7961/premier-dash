#!/bin/bash
# What is written by a command, in the design's tree, side by side.
cd /tmp/premier-v4/wt/design/backend || exit 1
export DB_DATABASE=pd_design PATH=/opt/flutter/bin:$PATH
php artisan migrate --force 2>&1 | grep -v "^$\|Nothing to migrate" | tail -4
(php artisan premier:openapi 2>&1 | grep -v '^$' | tail -1) &
(php artisan premier:locale-manifest 2>&1 | tail -1) &
(for w in metrics dimensions; do o=--$w; [ $w = metrics ] && o=; php artisan premier:metrics-fixture $o | python3 -m json.tool > /tmp/premier-v4/tmp/$w.json && cp /tmp/premier-v4/tmp/$w.json ../tools/screens/fixtures/analytics-$w.json; done) &
(cd ../mobile && dart format . 2>&1 | tail -1) &
wait
cd .. && php tools/navigation/table.php | tail -1; git status --short | grep "^.M\|^UU\|^AA" | head
