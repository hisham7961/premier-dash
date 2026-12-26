#!/bin/bash
# c.sh "message" — commits everything that is open in the integration tree, with the lines a commit ends with.
S=/tmp/premier-v4; cd $S/wt/int || exit 1
[ -e "$(git rev-parse --git-path MERGE_HEAD)" ] && { echo "a merge is open: joined.sh"; exit 1; }
git add -A && git commit -q -m "$1" -m "$(cat $S/attribution.txt)"; git log --oneline -1 | cut -c1-140
