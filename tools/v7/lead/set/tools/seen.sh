#!/usr/bin/env bash
# What a failing page test saw, around a word: seen.sh FILE "TEST NAME PATTERN" "WORD" [LINES AFTER] [LINES BEFORE]
cd /tmp/premier-v4/wt/int/backend/resources/js && node --test --test-name-pattern "$2" "$1" 2>&1 | awk '/^  actual:/ {on=1} /^  operator:/ {on=0} on' | sed 's/^    //' | grep -n -A "${4:-12}" -B "${5:-1}" -- "$3" | cut -c1-220 | head -${6:-60}
