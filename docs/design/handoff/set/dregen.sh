#!/bin/bash
# What is written by a command, in the design's tree, side by side. With SINCE=<commit> only what the files changed since then can have
# touched: the machine is shared. The pipeline checks all of it in any case.
cd /tmp/premier-v4/wt/design/backend || exit 1
export DB_DATABASE=pd_design PATH=/opt/flutter/bin:$PATH
changed=$([ -n "${SINCE:-}" ] && git diff --name-only "$SINCE" HEAD || git ls-files --full-name ..)
has() { grep -qE "$1" <<< "$changed"; }
has '^backend/database/' && php artisan migrate --force 2>&1 | grep -v "^$\|Nothing to migrate" | tail -4
has '^backend/(app|routes|config|database)/' && (php artisan premier:openapi 2>&1 | grep -v '^$' | tail -1) &
has '^backend/(resources/js|lang|app)/' && (php artisan premier:locale-manifest 2>&1 | tail -1) &
has '^backend/(app/(Domain|Support)|config)/' && (for w in metrics dimensions; do o=--$w; [ $w = metrics ] && o=; php artisan premier:metrics-fixture $o | python3 -m json.tool > /tmp/premier-v4/tmp/$w.json && cp /tmp/premier-v4/tmp/$w.json ../tools/screens/fixtures/analytics-$w.json; done) &
dart=$(grep -E '^mobile/.*\.dart$' <<< "$changed" | while read -r f; do [ -f "../$f" ] && echo "../$f"; done)
[ -n "$dart" ] && (xargs dart format <<< "$dart" 2>&1 | tail -1) &
wait
cd .. && php tools/navigation/table.php | tail -1; git status --short | grep "^.M\|^UU\|^AA" | head
