#!/usr/bin/env bash
# lintchanged.sh — syntax of every PHP file this merge touches, then pint on them.
cd "$(git rev-parse --show-toplevel)"
git diff --name-only HEAD -- '*.php' | while read -r f; do [ -f "$f" ] && php -l "$f" 2>&1 | grep -v "^No syntax"; done
grep -rln "^<<<<<<< \|^>>>>>>> " backend/app backend/routes backend/tests backend/database backend/lang backend/config backend/resources/js mobile/lib mobile/test docs tools 2>/dev/null
vue=$(git diff --name-only HEAD -- 'backend/resources/js/*.vue' | sed 's#^backend/##' | while read -r f; do [ -f "backend/$f" ] && echo "$f"; done)
[ -n "$vue" ] && node /tmp/premier-v4/tools/vuecheck.mjs "$PWD/backend" $vue
cd backend && ./vendor/bin/pint --dirty --quiet; true
