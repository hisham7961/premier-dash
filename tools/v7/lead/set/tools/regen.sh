#!/bin/bash
# Regenerate what only the lead regenerates, in wt/int. The parts do not depend on each other and run side by side.
S=/tmp/premier-v4; cd $S/wt/int/backend || exit 1
O=$(mktemp -d "$S/tmp/regen.XXXX"); trap 'rm -rf "$O"' EXIT
export DB_DATABASE=pd_int
openapi() { local out code; out=$(php artisan premier:openapi 2>&1); code=$?; if [ $code = 0 ]; then echo "$out" | grep -v '^$' | tail -1; else echo "openapi: exit $code"; echo "$out" | head -40; fi; }
words()   { php artisan premier:locale-manifest 2>&1 | tail -1; }
metrics() { for w in metrics dimensions; do o=--$w; [ $w = metrics ] && o=; php artisan premier:metrics-fixture $o | python3 -m json.tool > $O/$w.json && cp $O/$w.json ../tools/screens/fixtures/analytics-$w.json || echo "$w fixture: not written"; done; }
doc()     { php artisan premier:metrics-doc 2>&1 | tail -1; php artisan premier:connectors-doc 2>&1 | tail -1; }
corpus()  { php artisan premier:ai-corpus --check 2>&1 | tail -1; }
phone()   { cd ../mobile && /opt/flutter/bin/dart format . 2>&1 | tail -1; }
python3 ../tools/v5/phone_waits.py
for n in openapi words metrics doc corpus phone; do $n > $O/$n.txt 2>&1 & done
wait
cat $O/{openapi,words,metrics,doc,corpus,phone}.txt
cd .. && git status --short | head
