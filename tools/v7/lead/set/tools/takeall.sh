#!/bin/bash
# takeall.sh NAME: takein.sh, and what is written by a command is taken from one side (it is written anew afterwards); prints what is left by hand
cd /tmp/premier-v4/wt/int || exit 1
bash /tmp/premier-v4/tools/takein.sh $1 2>&1 | tail -3 | cut -c1-200
for f in $(git diff --name-only --diff-filter=U); do
  case $f in
    *locale-keys.json|docs/openapi.json|testing/pages.json|*analytics-metrics.json|*analytics-metrics*.json|docs/METRIC_REGISTRY.md) git checkout --theirs $f 2>/dev/null; git add $f; echo "taken: $f";;
    *) n=$(grep -c '<<<<<<<' $f); if [ "$n" = 0 ]; then git add $f; echo "joined: $f"; else echo "BY HAND $n: $f"; fi;;
  esac
done
if [ -f $(git rev-parse --git-dir)/MERGE_HEAD ] && [ -z "$(git diff --name-only --diff-filter=U)" ]; then bash /tmp/premier-v4/tools/joined.sh $1 2>&1 | tail -1 | cut -c1-160; fi
git log --oneline -1 | cut -c1-120
