#!/usr/bin/env bash
# join.sh KEY [KEY…] — takes what the pieces of the redesign have committed into the design branch (wt/design), one after another.
# Words said on both sides are joined line by line, what a command writes is written anew. Whatever else two have changed in the
# same place it leaves open and says so (exit 3): put it right by hand, `git add` it, and run it again with --on.
set -uo pipefail
S=/tmp/premier-v4; cd $S/wt/design || exit 1
# One joins at a time; proof.sh holds the lock already when it comes here.
[ -n "${HELD:-}" ] || { exec 9> $S/tmp/design.lock; flock -w 540 9 || { echo 'others are joining'; exit 75; }; }
GENERATED='^(docs/design/coverage/(web|phone|parts|borrowed|unreached)\.md|docs/design/coverage/register\.json|backend/resources/js/i18n/locale-keys\.json)$'
finish() {
  local open; open=$(git diff --name-only --diff-filter=U)
  for f in $open; do
    if [[ $f =~ $GENERATED ]]; then git checkout --ours -q -- "$f"; git add "$f"
    elif [[ $f == backend/resources/js/i18n/* ]]; then node $S/tools/i18njoin.mjs "$f" > $S/tmp/joined.txt 2>&1; if grep -q '^<<<<<<<\|^>>>>>>>\|^=======$' "$f" || ! node --check "$f" 2>/dev/null; then echo "BY HAND $f"; else cat $S/tmp/joined.txt; git add "$f"; fi
    else echo "BY HAND $f"; fi
  done
  open=$(git diff --name-only --diff-filter=U); [ -z "$open" ]
}
if [ "$1" = --on ]; then shift; else
  [ -z "$(git status --porcelain)" ] || { echo "the tree is not clean"; git status --short | head; exit 4; }
fi
export SINCE=${SINCE:-$(git rev-parse HEAD)}
n=open; for k in "$@"; do
  if [ ! -f "$(git rev-parse --git-dir)/MERGE_HEAD" ]; then
    n=$(git log --oneline --no-merges HEAD..wt/$k | wc -l); [ "$n" = 0 ] && { echo "$k: nothing new"; continue; }
    git merge --no-ff --no-commit wt/$k > $S/tmp/merge-$k.txt 2>&1
  fi
  finish || { echo "$k: open; put it right, git add, then: join.sh --on $*"; exit 3; }
  title=$(git log -1 --format=%s wt/$k)
  { printf 'Design: %s joined\n\n%s\n\n' "${NAME:-the pieces of $k}" "Its last word: $title"; cat $S/attribution.txt; } | git commit -q -F - && echo "$k: joined, $n commits, $(git log -1 --format=%h)"
done
bash $S/tools/dregen.sh | tail -3
node docs/design/coverage.mjs | tail -2
if [ -n "$(git status --porcelain)" ]; then git add -A; { printf 'Design: the register and the list of words after the joining\n\n'; cat $S/attribution.txt; } | git commit -q -F -; fi
git status --short | head -3; git log --oneline -1
