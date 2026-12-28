#!/usr/bin/env bash
# quiet.sh on "why" | quiet.sh off | quiet.sh CMD…
# Whoever measures the machine, or takes the database away, holds it quiet: nothing heavy begins while it is held, and
# holding begins only when what is heavy has ended. Hold it as short as you can, and let go between two measures.
S=/tmp/premier-v4/tmp/machine; mkdir -p $S; touch $S/lock
case "$1" in
  on)  echo "$(date -u +%H:%M) ${2:-measuring}" > $S/QUIET
       for i in $(seq 1 110); do [ -z "$(ls -A $S/loud 2>/dev/null)" ] && { echo "quiet since $(date -u +%H:%M)"; exit 0; }; sleep 5; done
       echo "still loud after nine minutes: $(cat $S/loud/* 2>/dev/null | tr '\n' ';')"; exit 1;;
  off) rm -f $S/QUIET; echo "let go $(date -u +%H:%M)";;
  *)   "$0" on "$(echo "$*" | cut -c1-60)" || exit 1; "$@"; r=$?; "$0" off; exit $r;;
esac
