#!/bin/bash
# newcommit.sh NAME… : ends as soon as one of these branches has a commit wt/int does not have beyond the ones listed in $S/tmp/seen7, and says which.
S=/tmp/premier-v4; touch $S/tmp/seen7
for i in $(seq 1 240); do
  for n in "$@"; do
    h=$(git -C /home/user/premier-dash rev-parse --short wt/$n 2>/dev/null) || continue
    c=$(git -C /home/user/premier-dash rev-list --count wt/int..wt/$n 2>/dev/null)
    if [ "${c:-0}" -gt 0 ] && ! grep -q "^$n $h$" $S/tmp/seen7; then
      echo "$n $h" >> $S/tmp/seen7; echo "$n: $c commits not joined, the last: $(git -C /home/user/premier-dash log --oneline -1 wt/$n | cut -c1-140)"; exit 0
    fi
  done
  sleep 30
done
echo "nothing in two hours"
