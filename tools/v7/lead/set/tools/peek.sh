#!/bin/bash
# peek.sh FILE "TEXT THAT ENDS A LINE" 'PHP EXPRESSION' TEST_NAME : print an expression after a line of a test, once, and leave the file as it was.
cd /tmp/premier-v4/wt/int/backend || exit 1
cp "$1" /tmp/premier-v4/tmp/peek.orig
python3 - "$1" "$2" "$3" <<'PY'
import sys
p,after,ex=sys.argv[1:4]; t=open(p,encoding='utf-8').read()
i=t.find(after); assert i>=0,'text not found'
j=t.index('\n',i)
t=t[:j+1]+"        fwrite(STDERR, \"\\nPEEK \".(is_string($x = ("+ex+")) ? $x : json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)).\"\\n\");\n"+t[j+1:]
open(p,'w',encoding='utf-8').write(t)
PY
DB_DATABASE=${PDB:-pd_int} timeout 280 php vendor/bin/phpunit --no-progress --colors=never --filter "$4" "$1" 2>&1 | grep -A${5:-0} "^PEEK" | cut -c1-${6:-1500}
cp /tmp/premier-v4/tmp/peek.orig "$1"
