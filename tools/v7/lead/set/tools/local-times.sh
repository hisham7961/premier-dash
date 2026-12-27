#!/bin/bash
# local-times.sh OUT DIRS… : run folders of the suite in the spare tree, out of everybody's way, and list every
# moment that was handed to the database by another clock than UTC. Goes on after a red folder.
out=$1; shift
cd /tmp/premier-v4/wt/gate/backend || exit 1
: > "$out"
for one in "$@"; do
  DB_DATABASE=pd_gate TEST_SCHEMA_KEPT=1 nice -n 15 timeout 5400 php vendor/bin/phpunit --no-progress --colors=never "$one" > /tmp/premier-v4/bg/times-one.log 2>&1
  echo "== $one: $(tail -3 /tmp/premier-v4/bg/times-one.log | tr '\n' ' ')" >> "$out"
  grep -oE "[a-zA-Z/_.]+\.php:[0-9]+ gives [^']+" /tmp/premier-v4/bg/times-one.log | sed -E 's/ "[0-9: +-]+"$//' | sort | uniq -c | sort -rn >> "$out"
  grep -E "^[0-9]+\) " /tmp/premier-v4/bg/times-one.log > /tmp/premier-v4/bg/times-failed-$(echo "$one" | tr '/' '_').txt
done
echo "ENDED" >> "$out"
