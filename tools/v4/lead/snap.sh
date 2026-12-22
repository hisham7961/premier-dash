#!/bin/bash
# snap.sh [inttest|inttest2]: put wt/int as it stands, uncommitted edits included, into a test copy, so
# that a long run is not disturbed by what I edit meanwhile. Refuses while a test run uses that copy.
S=/tmp/premier-v4; I=$S/wt/int; N=${1:-inttest}; T=$S/wt/$N
if pgrep -f "$T/backend" >/dev/null 2>&1 || ls -l /proc/[0-9]*/cwd 2>/dev/null | grep -q "$T/backend$"; then echo "$N is in use"; exit 1; fi
git -C $T checkout -q -- . 2>/dev/null; git -C $T clean -fdq -e node_modules -e vendor -e .env -e storage -e bootstrap/cache
git -C $T checkout -q --detach wt/int || exit 1
git -C $I diff --binary HEAD > $S/snap-$N.patch
[ -s $S/snap-$N.patch ] && { git -C $T apply --whitespace=nowarn $S/snap-$N.patch || exit 1; }
git -C $I ls-files --others --exclude-standard | while read -r f; do mkdir -p "$T/$(dirname "$f")"; cp -p "$I/$f" "$T/$f"; done
echo "$N = $(git -C $T log --oneline -1) + $(git -C $T status --short | wc -l) changed"
