#!/bin/bash
# handin.sh : ends as soon as a piece hands in (a report in reports7 that is new or was written again), and says which.
S=/tmp/premier-v4; touch $S/tmp/handed7
for i in $(seq 1 340); do
  for f in $S/reports7/*.md; do
    [ -f "$f" ] || continue
    k="$(basename $f) $(stat -c %Y $f)"
    if ! grep -qxF "$k" $S/tmp/handed7; then
      # Written to its end: nothing changed in it for a minute.
      [ $(( $(date +%s) - $(stat -c %Y $f) )) -lt 60 ] && continue
      echo "$k" >> $S/tmp/handed7; echo "handed in: $(basename $f .md), last commit $(git -C /home/user/premier-dash log --format='%h %s' -1 wt/$(basename $f .md | sed 's/-server$//') 2>/dev/null | cut -c1-120)"; exit 0
    fi
  done
  sleep 20
done
echo "nothing handed in"
