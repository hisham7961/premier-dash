#!/bin/bash
# newwork.sh [BRANCHES=5] [MINUTES=20] — returns once so many engineers have commits that are not joined yet,
# or after so many minutes if anybody has committed anything. A hand-in is told by the engineer's own end.
S=/tmp/premier-v4; want=${1:-5}; min=${2:-20}; from=$(date +%s)
names() { git -C $S/wt/int for-each-ref --format='%(refname:short)' refs/heads/wt | sed 's|^wt/||' | grep -v '^int'; }
while :; do
  new=""; k=0
  for n in $(names); do c=$(git -C $S/wt/int rev-list --count wt/int..wt/$n 2>/dev/null || echo 0); [ "$c" -gt 0 ] && { new="$new $n($c)"; k=$((k+1)); }; done
  past=$(( ($(date +%s) - from) / 60 ))
  if [ $k -ge $want ] || { [ $past -ge $min ] && [ $k -gt 0 ]; }; then echo "new commits:$new"; exit 0; fi
  sleep 30
done
