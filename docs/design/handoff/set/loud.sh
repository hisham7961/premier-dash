#!/usr/bin/env bash
# loud.sh CMD… — whatever keeps a processor busy or asks the database (tests, builds, pictures, analysis) goes through here.
# While somebody holds the machine quiet it does not begin: it says so and ends with 75. Go on reading and writing, and
# come again later. At most three of them go at once, and no further one where the memory is spent.
bash /tmp/premier-v4/tools/again.sh --asked $PPID && exec bash /tmp/premier-v4/tools/again.sh bash "$0" "$@"   # it answers within four minutes, done or not
S=/tmp/premier-v4/tmp/machine; mkdir -p $S/loud
# Whoever builds a piece of the redesign is told here what the lead has to say, once: BRIEF.md names the file as part of the task.
key=$(printf '%s %s' "$PWD" "$*" | grep -oE '(wt|scratchpad)/[dmqr][a-z][0-9]' | head -1 | cut -d/ -f2)
[ -n "$key" ] && for note in $S/notes/design.txt $S/notes/$key.txt; do
  [ -f "$note" ] || continue
  told=$S/told/$key.$(md5sum < "$note" | cut -c1-8); mkdir -p $S/told
  [ -e "$told" ] || { : > "$told"; echo "FROM THE LEAD, out of the file your brief names ($note; said here once):"; cat "$note"; echo; }
done
# Tests that run in an app that is up want no compiler of their own, and so no room for one.
case "$*" in *near-phone.py*|*"phone.sh "*" tests "*) [ -n "$key" ] && kill -0 "$(cat /tmp/premier-v4/tmp/phone/$key/pid 2>/dev/null)" 2>/dev/null && ROOM=${ROOM:-700};; esac
# Looking for errors in the app takes some seconds and does not stand behind tests that take minutes: two of it go beside the three.
case "$*" in "flutter analyze"*|"dart analyze"*) of=grep; most=2;; *) of='grep -v'; most=${LOUD:-3};; esac
# While the allowance of the account is nearly spent whoever comes here waits, instead of thinking on: `echo TIME > tmp/machine/HOLD`.
for i in $(seq 1 110); do [ -f $S/HOLD ] || break; [ $i = 1 ] && echo "The allowance of the account is nearly spent and begins anew at $(cat $S/HOLD) UTC: this waits until then, and what you asked for runs after it."; sleep 5; done
for i in $(seq 1 50); do
  if [ -f $S/QUIET ]; then echo "THE MACHINE IS HELD QUIET ($(cat $S/QUIET)). Nothing was run. Go on reading and writing; try again in some minutes."; exit 75; fi
  for f in $S/loud/*; do [ -e "$f" ] && ! kill -0 "$(basename "$f")" 2>/dev/null && rm -f "$f"; done
  # A compiler of the app takes a gigabyte and a half: where less than two are free, whatever is running comes to its end first.
  free=$(awk '/^MemAvailable/{print int($2/1024)}' /proc/meminfo)
  if [ "$(cat $S/loud/* 2>/dev/null | $of -E '(flutter|dart) analyze' | wc -l)" -lt "$most" ] && { [ "$free" -gt "${ROOM:-3000}" ] || [ -z "$(ls $S/loud 2>/dev/null)" ]; }; then echo "$(date -u +%H:%M) $(basename "$PWD") $*" | cut -c1-120 > $S/loud/$$; trap 'rm -f '$S/loud/$$ EXIT
    # Tests of the server begin on a copy that has every table: two seconds instead of forty.
    case "$*" in *"artisan test "*|*"bin/phpunit "*) case "${DB_DATABASE:-}" in pd_*) [ -f artisan ] && bash /tmp/premier-v4/tools/ready.sh "$DB_DATABASE" >/dev/null 2>&1 && set -- "$@" --bootstrap /tmp/premier-v4/tools/ready.php;; esac;; esac
    "$@"; exit $?; fi
  sleep 10
done
echo "other heavy things have been running for eight minutes ($free MB are free): $(cat $S/loud/* | tr '\n' ';') Nothing was run; try again."; exit 75
