#!/usr/bin/env bash
# loud.sh CMD… — whatever keeps a processor busy or asks the database (tests, builds, pictures, analysis) goes through here.
# While somebody holds the machine quiet it does not begin: it says so and ends with 75. Go on reading and writing, and
# come again later. At most three of them go at once.
S=/tmp/premier-v4/tmp/machine; mkdir -p $S/loud
for i in $(seq 1 50); do
  if [ -f $S/QUIET ]; then echo "THE MACHINE IS HELD QUIET ($(cat $S/QUIET)). Nothing was run. Go on reading and writing; try again in some minutes."; exit 75; fi
  for f in $S/loud/*; do [ -e "$f" ] && ! kill -0 "$(basename "$f")" 2>/dev/null && rm -f "$f"; done
  if [ "$(ls -A $S/loud | wc -l)" -lt "${LOUD:-3}" ]; then echo "$(date -u +%H:%M) $(basename "$PWD") $*" | cut -c1-120 > $S/loud/$$; trap 'rm -f '$S/loud/$$ EXIT; "$@"; exit $?; fi
  sleep 10
done
echo "three heavy things have been running for eight minutes: $(cat $S/loud/* | tr '\n' ';') Nothing was run; try again."; exit 75
