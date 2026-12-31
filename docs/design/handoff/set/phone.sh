#!/usr/bin/env bash
# phone.sh KEY PORT                         the app of the tree wt/KEY stays up beside its server on PORT (dev.sh or xserve.sh KEY PORT comes first); 50 s, once
# phone.sh KEY draw 'PAGES' [CORNERS] [NAME=VALUE …]    what the app is now, drawn: 4 s and a second or two a picture. It takes in what was changed since.
#      PAGES    'tab:0,menu:nav.invoices,/legal/closing/2'       CORNERS  ar-dark-390 unless said (ar-light-390,en-dark-390,ar-light-360-1.5,ar-dark-1024)
#      also     TAP='key:save|nav.finance' DRAG=700 TYPE=words AS=viewer HEIGHT=2400 SCALE=1.5 NAME=before-      (mobile/test/live_pages.dart says what each is)
# phone.sh KEY stop                          ends it. End it before you hand in: it holds two gigabytes.
# The pictures lie in /tmp/premier-v4/tmp/phone/KEY/pictures. SHOT_TOKENS names other tokens, FORGET=yes begins again from nothing (new assets, a new package).
S=/tmp/premier-v4; own=$S/tmp/phone/$1; ask=$own/ask.json; export PATH=$PATH:/opt/flutter/bin; mkdir -p "$own/pictures"
stop() { [ -s "$own/pid" ] && kill "$(cat "$own/pid")" 2>/dev/null; [ -s "$own/group" ] && { sleep 0.5; kill -- -"$(cat "$own/group")" 2>/dev/null; }; rm -f "$own/pid" "$own/group"; }
case ${2:-} in
  stop) stop; exit 0;;
  draw)
    [ -s "$own/pid" ] && kill -0 "$(cat "$own/pid")" 2>/dev/null || { echo "it is not up: phone.sh $1 PORT"; exit 1; }
    exec 8> "$own/lock"; flock -w 180 8 || { echo "somebody else has been drawing for three minutes; ask again"; exit 75; }
    key=$1; pages=$3; shift 3; corners=ar-dark-390; [[ ${1:-} == *=* || -z ${1:-} ]] || { corners=$1; shift; }
    python3 - "$ask" "$own/pictures" "$pages" "$corners" "$@" <<'P'
import json, sys
ask, where, pages, corners, *more = sys.argv[1:]
say = {'SHOT_DIR': where, 'SHOT_PAGES': pages, 'SHOT_CORNERS': corners}
for one in more:
    name, value = one.split('=', 1); say['SHOT_' + name.upper()] = value
json.dump(say, open(ask, 'w'), ensure_ascii=False)
P
    rm -f "$ask.done" "$ask.said"; from=$(wc -c < "$own/log"); kill -USR2 "$(cat "$own/pid")"
    for i in $(seq 900); do
      [ -f "$ask.done" ] && { cat "$ask.done"; echo; exit 0; }
      if [ $(( i % 10 )) = 0 ]; then
        now=$(tail -c +$(( from + 1 )) "$own/log")
        # A fault in a file: it is told once the tool has come to its end with it, or it would not hear the next question.
        if grep -qE "Error: |Hot restart failed|Some tests failed|Lost connection|Application finished" <<< "$now" && { grep -qE "Restarted application in|Hot restart failed|Lost connection|Application finished" <<< "$now" || [ $i -gt 300 ]; }; then
          grep -vE '^(Syncing|Performing|Restarted|DREW|$)' <<< "$now" | head -40 | cut -c1-240; cat "$ask.said" 2>/dev/null; exit 1
        fi
        [ $(( i % 60 )) = 0 ] && [ -z "$now" ] && kill -USR2 "$(cat "$own/pid")"
      fi
      sleep 0.1
    done; echo "nothing came in ninety seconds: $own/log"; tail -5 "$own/log" | cut -c1-240; exit 1;;
  [0-9]*)
    stop; rm -f "$ask.done"; cd $S/wt/$1/mobile || exit 1; echo '{"SHOT_PAGES":"start:signedOut","SHOT_DIR":"'$own'/pictures"}' > "$ask"
    export SHOT_ASK=$ask SHOT_BASE=http://127.0.0.1:$2 SHOT_TOKENS=${SHOT_TOKENS:-$S/tmp/design/tokens.json}
    [ -n "${FORGET:-}" ] && rm -rf build/*.dill build/flutter_assets
    # While an app comes up it has two compilers, three gigabytes in all: one after another.
    exec 7> $S/tmp/machine/start.lock; flock -w 400 7 || { echo "other apps have been coming up for six minutes; ask again"; exit 75; }
    setsid nohup flutter run --no-pub --show-test-device -d flutter-tester --pid-file "$own/pid" -t test/live_pages.dart > "$own/log" 2>&1 < /dev/null 7>&- &
    echo $! > "$own/group"
    for i in $(seq 600); do [ -f "$ask.done" ] && { echo "the app of wt/$1 is up over 127.0.0.1:$2"; exit 0; }; kill -0 "$(cat "$own/group")" 2>/dev/null || break; sleep 0.5; done
    echo "it did not come up:"; tail -20 "$own/log" | cut -c1-240; exit 1;;
  *) sed -n 2,9p "$0"; exit 2;;
esac
