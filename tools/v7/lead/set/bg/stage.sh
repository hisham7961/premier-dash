#!/bin/bash
# stage.sh WF : ends as soon as a stage of a piece has ended (built, read or mended) that was not told before, and says which.
S=/tmp/premier-v4; W=$1; touch $S/tmp/stages7
for i in $(seq 1 345); do
  for w in $W; do
    now=$(bash $S/bg/who.sh $w | tail -1 | sed 's/.*| ended: *//')
    new=""
    while read -r one; do [ -n "$one" ] && ! grep -qxF "$w $one" $S/tmp/stages7 && { echo "$w $one" >> $S/tmp/stages7; new="$new; $one"; }; done < <(echo "$now" | tr ',' '\n' | sed 's/^ *//; s/ *$//')
    [ -n "$new" ] && { echo "$w ended$new"; bash $S/bg/who.sh $w | tail -1; exit 0; }
  done
  sleep 20
done
echo "nothing ended"
