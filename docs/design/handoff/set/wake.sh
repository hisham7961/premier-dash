#!/usr/bin/env bash
# wake.sh   after the container has rested: its files are where they were and none of its programs runs (`uptime` says so). Brings back the swap, the
#           database and the store beside it, and says what stands. Servers, apps and the release before (`before.sh`) are begun again by whoever wants them.
#           Where the files are gone too, `machine.sh` makes the machine anew. Never that one over a machine that stands: it lays down the tools of the checkout it is run in.
set -uo pipefail
S=/tmp/premier-v4
[ -e $S/wt/design/.git ] || { echo "no tree is left here: machine.sh makes the machine anew (docs/design/handoff/LEAD.md)"; exit 1; }
bash $S/tools/swap.sh > /dev/null; bash $S/tools/swap.sh 6 swap2 > /dev/null
service redis-server start > /dev/null 2>&1; service postgresql start > /dev/null 2>&1
for _ in $(seq 30); do pg_isready -q -h 127.0.0.1 && break; sleep 1; done
pgrep -f tools/first.py > /dev/null || setsid nohup python3 $S/tools/first.py 600000 > $S/tmp/machine/first.log 2>&1 < /dev/null &
echo "swap: $(tail -n +2 /proc/swaps | wc -l) files; database: $(pg_isready -h 127.0.0.1 | sed 's/.* - //'); $(redis-cli ping 2> /dev/null || echo 'redis does not answer')"
echo "worlds: $(PGPASSWORD=premier psql -h 127.0.0.1 -U premier -d postgres -Atc "select string_agg(datname, ' ' order by datname) from pg_database where datname like 'pd%'" 2>&1 | cut -c1-400)"
echo "open in a tree: $(for t in $S/wt/*/; do [ "$t" = $S/wt/before/ ] || { n=$(git -C "$t" status --short 2> /dev/null | wc -l); [ "$n" = 0 ] || printf '%s (%s) ' "$(basename "$t")" "$n"; }; done)"
