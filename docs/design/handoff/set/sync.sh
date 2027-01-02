#!/usr/bin/env bash
# sync.sh — several machines work on the design branch at once: what another one has pushed meanwhile is taken into wt/design here. fresh.sh and proof.sh ask for it
# before they take the design branch into a piece, proof.sh once more while nobody else may join, dship.sh when GitHub says that another was quicker. By hand it is never needed.
# HELD=1 says that whoever calls holds the lock of the joining already; WAIT=60 how many seconds it may wait for it.
# Ends with 0: wt/design has all of it. 3: both have changed the same place, and what was joined here and not yet sent stands outside the design branch again (it is safe in the
# tree of its piece, where the next proof.sh takes the other's work in). 75: GitHub does not answer, somebody joins, or something lies open in wt/design: go on and ask later.
set -uo pipefail
S=/tmp/premier-v4; REF=claude/optimistic-ramanujan-uwm3kg; O=refs/remotes/origin/$REF; cd $S/wt/design || exit 1
for i in 1 2 3; do git fetch -q origin "+refs/heads/$REF:$O" 2>/dev/null && { got=1; break; }; sleep $((i*4)); done
[ -n "${got:-}" ] || { echo "GitHub does not answer: what another machine joined is not taken in yet."; exit 75; }
[ "$(git rev-list --count HEAD..$O)" = 0 ] && exit 0
[ -n "${HELD:-}" ] || { exec 9> $S/tmp/design.lock; flock -w "${WAIT:-540}" 9 || { echo "Others are joining here; what another machine joined is taken in later."; exit 75; }; }
n=$(git rev-list --count --no-merges HEAD..$O); [ "$(git rev-list --count HEAD..$O)" = 0 ] && exit 0
[ -z "$(git status --porcelain)" ] || { echo "Something lies open in wt/design; what another machine joined is taken in later."; exit 75; }
# A tool that was mended on another machine is in use here with the commits it came in: a new file under the old name, so that whoever runs the old one now runs it to its end.
was=$(git rev-parse HEAD)
tools() { git diff --name-only --diff-filter=AM "$was" HEAD -- docs/design/handoff/set | while read -r f; do t=$S/tools/${f#docs/design/handoff/set/}; mkdir -p "$(dirname "$t")"; cp "$f" "$t.new" && { [ "${t##*.}" != sh ] || chmod +x "$t.new"; } && mv -f "$t.new" "$t"; done; }
if git merge --ff-only -q $O 2>/dev/null; then tools; echo "wt/design has what another machine joined: $n commits, $(git log -1 --format='%h %s' | cut -c1-80)"; exit 0; fi
if HELD=1 bash $S/tools/join.sh origin; then tools; exit 0; fi
git merge --abort 2>/dev/null
# What stands only here is the joining of a piece whose commits its own tree still has. Anything else is the lead's, and nothing is taken away from him.
for c in $(git rev-list --no-merges $O..$was); do
  case $(git log -1 --format=%s $c) in 'Design: the register and the list of words after the joining') continue;; esac
  git branch --contains $c --format='%(refname:short)' | grep '^wt/' > /dev/null || { echo "$(git log -1 --format='%h %s' $c) stands only in wt/design, and another machine has changed the same place: the lead joins it by hand (join.sh origin, then join.sh --on origin)."; exit 3; }
done
git reset -q --hard $O
echo "Another machine joined at the same moment and has changed the same place. What was joined here is outside the design branch again; ask proof.sh once more: it takes the other's work into your tree, where you put right what both have changed."
exit 3
