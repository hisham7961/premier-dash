#!/bin/bash
# Every check that takes seconds, over wt/int (or the worktree named). Prints only what is new.
S=/tmp/premier-v4; W=${1:-$S/wt/int}; D=${2:-pd_int}
cd $W/backend
echo "vue:    $(node $S/tools/vuecheck.mjs $PWD | tail -1)"
echo "uses:   $(php $S/tools/usescheck.php $PWD | tail -5)"
php $S/tools/ctorcheck.php $PWD/app | grep -v "new Odoo  \|new API  \|problem(s)" | sed 's/^/ctor:   /'
DB_DATABASE=$D php -d memory_limit=2G $S/tools/callcheck.php $PWD app database routes tests | grep -v "Detector::truncated()\|User::onlyTrashed()\|DataQualityCoverageTest" | sed 's/^/calls:  /'
php $S/tmp/scan.php $PWD | tail -6 | sed 's/^/refuse: /'
vendor/bin/pint --test 2>&1 | tail -6 | cut -c1-900 | sed 's/^/pint:   /'
DB_DATABASE=$D php $S/tools/addresses.php $PWD | sed 's/^/undeclared: /'
npm run build 2>&1 | grep -A6 'PARSE_ERROR\|MISSING_EXPORT\|error during build\|UNRESOLVED\|Could not resolve' | head -20 | sed 's/^/build:  /'
bash $S/tools/fresh.sh $PWD | sed 's/^/fresh:  /'
node $S/tools/dupkeys.mjs $PWD/resources/js/i18n/en.js $PWD/resources/js/i18n/ar.js 2>/dev/null | head -5 | sed 's/^/twice:  /'
cd $W/mobile; echo "dart:   $(python3 $S/tools/dartdup.py | tail -1)"
/opt/flutter/bin/flutter pub get --offline >/dev/null 2>&1
/opt/flutter/bin/dart analyze lib test 2>&1 | grep -v "root\|superuser\|📎\|^  /$\|^$" | head -30 | sed 's/^/dart:   /'
cd $W/backend; DB_DATABASE=$D php artisan premier:openapi --check 2>&1 | grep -v '^$' | tail -1 | sed 's/^/api:    /'
