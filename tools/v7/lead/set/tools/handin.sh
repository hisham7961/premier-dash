#!/usr/bin/env bash
# handin.sh NAME...: take in what is new of everybody, then record the rows and gaps of the named pieces and copy their papers.
S=/tmp/premier-v4; cd $S/wt/int || exit 1
[ -n "$(git status --short)" ] && { echo "not clean:"; git status --short | head; exit 1; }
all="fixdoors fixtax own when ops mend proof papers q3 taxes versions fixrec fixgroup fixadv lawphone pages w1 fixfiles fixrules"
have=""; for n in $all; do git rev-parse -q --verify wt/$n >/dev/null && [ "$(git rev-list --count HEAD..wt/$n)" -gt 0 ] && have="$have $n"; done
echo "new with:$have"
[ -n "$have" ] && bash $S/tools/takein.sh $have 2>&1 | tail -14
if [ -n "$(git diff --name-only --diff-filter=U)" ]; then echo "== open:"; git diff --name-only --diff-filter=U; exit 1; fi
for n in "$@"; do
  for k in json gaps.json; do f=$S/rows/$n.$k; [ -f $f ] || { echo "no $n.$k"; continue; }
    t=record; [ $k = gaps.json ] && t=gaps; python3 tools/v4/$t.py --check $f 2>&1 | tail -2
    [ $k = json ] && python3 tools/v4/record.py $f 2>&1 | tail -1 | cut -c60-160 || python3 tools/v4/gaps.py --record $f | tail -1; done
  for k in reports left; do case $n in fix*) [ $k = left ] && continue;; esac; [ -f $S/$k/$n.md ] && cp $S/$k/$n.md docs/v4/handoff/$k/$n.md; done
done
[ -n "$*" ] && python3 tools/v4/gaps.py --rows $S/rows/_gaps.json && python3 tools/v4/record.py $S/rows/_gaps.json | tail -1 | cut -c60-160
sed -n 40,51p docs/v4/REQUIREMENT_COMPLETION_MATRIX.md; ls -t $S/rows | head -8 | tr '\n' ' '
