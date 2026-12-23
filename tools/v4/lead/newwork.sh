#!/bin/bash
# newwork.sh [BRANCHES=3] [MINUTES=20] — returns once so many engineers have commits that are not joined yet,
# once one of them has handed in its rows, or after so many minutes if anybody has committed anything.
S=/tmp/premier-v4; want=${1:-3}; min=${2:-20}; from=$(date +%s); mark=$S/tmp/.newwork; touch $mark
names() { git -C $S/wt/int for-each-ref --format='%(refname:short)' refs/heads/wt | sed 's|^wt/||' | grep -v '^int'; }
while :; do
  new=""; k=0
  for n in $(names); do c=$(git -C $S/wt/int rev-list --count wt/int..wt/$n 2>/dev/null || echo 0); [ "$c" -gt 0 ] && { new="$new $n($c)"; k=$((k+1)); }; done
  in=$(find $S/rows $S/reports -newer $mark -type f \( -name '[a-z]*.json' -o -name '[a-z]*.md' \) -printf '%f ' 2>/dev/null)
  past=$(( ($(date +%s) - from) / 60 ))
  if [ $k -ge $want ] || [ -n "$in" ] || { [ $past -ge $min ] && [ $k -gt 0 ]; }; then echo "new commits:$new"; echo "handed in: ${in:-nothing}"; exit 0; fi
  sleep 30
done
