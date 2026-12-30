#!/usr/bin/env bash
# drawn.sh KEY OUT.jpg 'PAGES' [CORNERS] [NAME=VALUE …]    draws screens of the app as they are now (phone.sh KEY draw) and lays them side by side on one sheet.
#      drawn.sh ml2 /tmp/premier-v4/tmp/shots/ml2/a.jpg '/legal/rules,/legal/sources' ar-light-390,en-dark-390 HEIGHT=1500
# Under load it waits for the pictures for five minutes. It prints what went wrong, and the way to the sheet.
S=/tmp/premier-v4; key=$1; out=$2; shift 2; P=$S/tmp/phone/$key; [ -s "$P/log" ] || { echo "phone.sh $key PORT comes first"; exit 1; }
from=$(wc -c < "$P/log"); said=$(bash $S/tools/phone.sh "$key" draw "$@" 2>&1)
if grep -q "nothing came" <<< "$said"; then for i in $(seq 200); do [ -f "$P/ask.json.done" ] && break; sleep 1; done; fi
mapfile -t pictures < <(tail -c +$(( from + 1 )) "$P/log" | grep -o 'DREW .*png' | cut -c6-)
grep -v '^{\|nothing came\|DREW ' <<< "$said" | grep -iE "error|exception|overflow|fail|not |no " | cut -c1-240 | head -20
[ ${#pictures[@]} -gt 0 ] || { echo "no picture came: $P/log"; tail -3 "$P/log" | cut -c1-240; exit 1; }
mkdir -p "$(dirname "$out")"; python3 $S/tools/sheet.py "$out" "${pictures[@]}" | tail -1; echo "$out: ${#pictures[@]} pictures"
