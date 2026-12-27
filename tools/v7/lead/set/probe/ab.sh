#!/bin/bash
# ab.sh LINES ROUNDS : the taking of a file before (wt/gate) and after (wt/int), one after the other, each ROUNDS times; the least of each counts, for whatever else the machine does only adds to it
L=$1; R=${2:-3}; O=/tmp/premier-v4/tmp/ab.out; : > $O
for r in $(seq 1 $R); do
  for w in gate int; do
    cd /tmp/premier-v4/wt/$w/backend || exit 1
    python3 /tmp/claude-0/s/917611822860/scratchpad/probe/make.py $L
    TEST_SCHEMA_KEPT=1 DB_DATABASE=pd_gate timeout 500 php vendor/bin/phpunit --no-progress --colors=never tests/Feature/Zz/ProbeTest.php > /tmp/premier-v4/tmp/ab.one 2>&1
    rm -f tests/Feature/Zz/ProbeTest.php; rmdir tests/Feature/Zz
    echo "$w $(grep -m1 'took' /tmp/premier-v4/tmp/ab.one) $(grep -c '^OK' /tmp/premier-v4/tmp/ab.one)" >> $O
  done
done
cut -c1-170 $O
python3 - <<'P'
import re
b={}
for l in open('/tmp/premier-v4/tmp/ab.out'):
    m=re.search(r'^(\w+) .*php (\d+) ms, database (\d+) ms',l)
    if m: b.setdefault(m[1],[]).append((int(m[2]),int(m[3])))
for w,v in b.items(): print(w,'least: php',min(x for x,_ in v),'database',min(y for _,y in v),'together',min(x for x,_ in v)+min(y for _,y in v))
P
