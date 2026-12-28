#!/bin/bash
# Every check that takes seconds, over wt/int (or the worktree named), side by side. Prints only what is new.
# Usage: quick.sh [WORKTREE] [DATABASE]       QUICK_TIMES=1 also says how long each took.
S=/tmp/premier-v4; W=${1:-$S/wt/int}; D=${2:-pd_int}; O=$(mktemp -d "$S/tmp/quick.XXXX")
trap 'rm -rf "$O"; psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists ${D}_g with (force)" 2>/dev/null' EXIT
export DB_DATABASE=$D
# The guards run in two processes, each on a database of its own.
psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists ${D}_g with (force)" -c "create database ${D}_g template $D owner premier" 2>/dev/null
part() { local n=$1 at=$SECONDS; shift; { "$@"; [ -z "$QUICK_TIMES" ] || echo "($n: $((SECONDS - at)) s)"; } > "$O/$n" 2>&1; }
vue()   { cd $W/backend; echo "vue:    $(node $S/tools/vuecheck.mjs $PWD | tail -1)"; node $S/tools/parity.mjs $PWD | head -20 | sed "s/^/words:  /"; node $S/tools/dupkeys.mjs $PWD/resources/js/i18n/en.js $PWD/resources/js/i18n/ar.js 2>/dev/null | head -5 | sed 's/^/twice:  /'; }
uses()  { cd $W/backend; php -d memory_limit=1G $S/tools/nearcheck.php $W/backend | grep -v 'every near name' | sed 's/^/near:   /'; echo "uses:   $(php $S/tools/usescheck.php $PWD | tail -5)"; php -d memory_limit=1G $S/tools/dupkeys.php $PWD app config lang routes database | grep -v 'no key stands twice' | sed 's/^/twice:  /'; php $S/tools/ctorcheck.php $PWD/app | grep -v "new Odoo  \|new API  \|new PDF  \|problem(s)" | sed 's/^/ctor:   /'; }
calls() { cd $W/backend; php -d memory_limit=2G $S/tools/callcheck.php $PWD "$@" | grep -v "Detector::truncated()\|User::onlyTrashed()\|User::withTrashed()\|RateChoiceTest::\|DataQualityCoverageTest\|files, " | sed 's/^/calls:  /'; }
callsapp()   { calls app; }
callsrest()  { calls database routes; }
callstests() { calls tests; }
pint()  { cd $W/backend; vendor/bin/pint --test --parallel 2>&1 | tail -6 | cut -c1-900 | sed 's/^/pint:   /'; }
api()   { cd $W/backend; php $S/tools/addresses.php $PWD | sed 's/^/undeclared: /'; php artisan premier:openapi --check 2>&1 | grep -v '^$' | tail -1 | sed 's/^/api:    /'; grep -q 'UNDOCUMENTED' $W/docs/openapi.json && echo "api:    $(grep -c UNDOCUMENTED $W/docs/openapi.json) addresses HAVE NO DESCRIPTION"; true; }
build() { cd $W/backend; npm run build 2>&1 | grep -A6 'PARSE_ERROR\|MISSING_EXPORT\|error during build\|UNRESOLVED\|Could not resolve' | head -20 | sed 's/^/build:  /'; }
fresh() { bash $S/tools/fresh.sh $W/backend | sed 's/^/fresh:  /'; }
dart()  { cd $W/mobile; echo "dart:   $(python3 $S/tools/dartdup.py | tail -1)"; [ -f .dart_tool/package_config.json ] || /opt/flutter/bin/flutter pub get --offline >/dev/null 2>&1
          /opt/flutter/bin/dart analyze lib test 2>&1 | grep -v "root\|superuser\|📎\|^  /$\|^$" | head -30 | sed 's/^/dart:   /'; }
rows()  { cd $W; { python3 tools/v4/record.py --all; python3 tools/v5/matrix.py --all; python3 tools/v6/matrix.py --all; [ ! -f tools/v7/matrix.py ] || python3 tools/v7/matrix.py | grep -v '^454 rows'; } 2>&1 | grep -v 'nothing wrong' | cut -c1-220 | head -12 | sed 's/^/rows:   /'; }
# What two pieces break in each other without a conflict: a name without a value, a relation, a module, an address.
guard() { cd $W/backend; TEST_SCHEMA_KEPT=1 timeout 500 php vendor/bin/phpunit --no-progress --colors=never "$@" 2>&1 | grep -E '^[0-9]+\) |^OK|^Tests:|^app/|answers [0-9]+|^\+    [0-9]+ =>' | cut -c1-260 | head -30 | sed 's/^/guards: /'; }
guards()  { guard tests/Architecture/{EveryNameHasAValue,EagerLoadColumn,ModuleBoundary,WorkforceBoundary,EnterpriseBoundary,OpenApiResponseContract,ReleaseBefore}Test.php; }
guards2() { export DB_DATABASE=${D}_g; guard tests/Architecture/{DesignDocuments,DocumentsOfV7,EveryTableIsIsolated,SecurityTestMatrix,SchemaColumnUse,PageRegistry,EveryStateHasWords,DeadClass,WireBoundary,LimitsTable,QueueName}Test.php; guard --filter 'reads_nothing|only_filter|in_this_data_set' tests/Feature/Legal/LegalEntityIsolationTest.php; }
# As many beside each other as there are processors: others work on the same machine. The long ones begin.
for n in guards callsapp build guards2 callstests rows uses vue dart pint fresh callsrest api; do
  while [ "$(jobs -rp | wc -l)" -ge "${QUICK_JOBS:-4}" ]; do wait -n; done
  part $n $n &
done
wait
cat "$O"/{vue,uses,callsapp,callsrest,callstests,pint,api,build,fresh,dart,rows,guards,guards2}
