#!/usr/bin/env bash
# fresh.sh KEY — the first word of whoever takes up a piece: makes its tree wt/KEY where there is none, and takes in what the other
# pieces have joined into the design branch meanwhile. It does nothing to a tree with open work in it, and says so.
set -uo pipefail
S=/tmp/premier-v4; W=$S/wt/$1; export PATH=$PATH:/opt/flutter/bin
WAIT=60 bash $S/tools/sync.sh
if [ ! -e "$W" ]; then exec 8> $S/tmp/trees.lock; flock 8; bash $S/tools/mkdesign.sh "$1" 8>&- || exit 1; exit 0; fi
cd "$W" || exit 1
if [ -n "$(git status --porcelain)" ]; then echo "There is open work in wt/$1 from whoever was here before you. Look at it, finish or commit it:"; git status --short | head -20; exit 0; fi
behind=$(git log --oneline HEAD..claude/premier-design-system | wc -l)
if [ "$behind" = 0 ]; then echo "wt/$1 has all that was joined: $(git log -1 --format='%h %s' | cut -c1-90)"; exit 0; fi
if git merge --ff-only -q claude/premier-design-system 2>/dev/null; then echo "wt/$1 went forward by $behind commits: $(git log -1 --format='%h %s' | cut -c1-90)"; else echo "wt/$1 has commits of its own and lacks $behind of others; proof.sh takes them in when you hand over."; fi
