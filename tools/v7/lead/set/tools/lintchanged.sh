#!/usr/bin/env bash
# lintchanged.sh — syntax of every PHP and Vue file this merge touches, four at a time, then pint on them.
cd "$(git rev-parse --show-toplevel)"
O=$(mktemp -d); trap 'rm -rf "$O"' EXIT
git diff --name-only --diff-filter=d HEAD -- '*.php' | xargs -r -P4 -n25 sh -c 'for f; do php -l "$f" 2>&1 | grep -v "^No syntax"; done' _ > "$O/php" &
grep -rln "^<<<<<<< \|^>>>>>>> " backend/app backend/routes backend/tests backend/database backend/lang backend/config backend/resources/js mobile/lib mobile/test docs tools > "$O/open" 2>/dev/null &
vue=$(git diff --name-only --diff-filter=d HEAD -- 'backend/resources/js/*.vue' | sed 's#^backend/##')
[ -n "$vue" ] && node /tmp/premier-v4/tools/vuecheck.mjs "$PWD/backend" $vue > "$O/vue" &
wait
cat "$O"/* 2>/dev/null
cd backend && ./vendor/bin/pint --dirty --quiet; true
