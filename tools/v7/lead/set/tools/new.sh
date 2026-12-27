#!/bin/bash
# new.sh — what every engineer has committed that is not joined yet, how much is uncommitted, and who has handed in.
S=/tmp/premier-v4; cd $S/wt/int
for n in $(git for-each-ref --format='%(refname:short)' refs/heads/wt | sed 's|wt/||' | grep -v '^int$'); do
  c=$(git rev-list --count HEAD..wt/$n); d=$(git -C $S/wt/$n status --short 2>/dev/null | wc -l)
  [ $c -gt 0 ] || [ $d -gt 0 ] || continue
  printf '%-9s %s new, %s open, last %s\n' $n $c $d "$(git log -1 --format=%ar wt/$n)"
  git log --oneline --no-merges HEAD..wt/$n | cut -c9-150 | sed 's/^/            /'
done
echo "handed in within the hour: $(find $S/reports -name '*.md' -mmin -60 -printf '%f ')"; date -u +%T; uptime | sed 's/.*load/load/'
