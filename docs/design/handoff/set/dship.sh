#!/bin/bash
# Push the design branch, after the same guards the V7 branch gets.
# Usage: dship.sh            (runs in wt/design; pushes to the branch GitHub keeps it under)
# Where another machine has pushed meanwhile, its work is taken in first (sync.sh) and all of this is asked again, some times over.
set -euo pipefail
S=/tmp/premier-v4
cd "$S/wt/design"
[ -n "${HELD:-}" ] || { exec 9> $S/tmp/design.lock; flock -w 540 9 || { echo "Others are joining since nine minutes; try again."; exit 75; }; export HELD=1; }
if [ -f "$(git rev-parse --git-dir)/MERGE_HEAD" ] || [ -n "$(git diff --name-only --diff-filter=U)" ]; then echo "A joining is not finished"; exit 4; fi
if git grep -nE '^[^@/*{}]*[^@/*{};[:space:]][^@/*{}]*[[:space:]]@(media|container|supports)[ (]' -- 'backend/resources/**.vue' 'backend/resources/**.css'; then echo "A rule of style with @media or @container behind its name cannot be built: the @… comes first, the rule stands in it"; exit 4; fi
if git grep -nE '^(<<<<<<<|>>>>>>>) |^={7}$' -- . ':!*.lock'; then echo "These lines are what git leaves at a conflict"; exit 4; fi
git ls-files '*.json' | python3 -c "
import json, sys
for f in sys.stdin.read().split('\n'):
    if f and 'node_modules' not in f:
        try: json.load(open(f, encoding='utf-8'))
        except Exception: raise SystemExit('Not JSON any more: ' + f)" || exit 4
if [ -n "$(git status --porcelain)" ]; then echo "The tree is not clean:"; git status --short | head -5; exit 4; fi
base=$(git merge-base HEAD origin/main 2>/dev/null || git rev-list --max-parents=0 HEAD | tail -1)
# Nothing leaves here unlooked. Never "| grep -q" in these lines: under pipefail it cuts the search off as soon as it has found something, the line ends with 141 and lets through what it found
# (so it was until 2 January 2027, wherever a word stood in two files; what had been sent until then was looked through again that day, and nothing was in it).
pat="$(grep -v '^[[:space:]]*$' "$S/private-words.txt" 2>/dev/null | paste -sd'|')" || true
[ -n "$pat" ] || { echo "$S/private-words.txt is not written: the words that must never be in this public repository, one to a line (README.md, the first hour)"; exit 4; }
[ -x "$S/tools/gitleaks" ] || [ -n "${NO_SCANNER:-}" ] || { echo "$S/tools/gitleaks is not there: nothing looks for secrets. machine.sh fetches it (run it again); NO_SCANNER=1 sends without it"; exit 4; }
found=$(git grep -lIiE -- "$pat" HEAD -- . ':!*.lock' 2>/dev/null) || true
if [ -n "$found" ]; then echo "A REAL NAME IS IN THE TREE:"; head -5 <<< "$found"; exit 4; fi
# What was sent on before was looked through then, and GitHub looks through all of it.
sent=$(git rev-parse -q --verify refs/remotes/origin/claude/optimistic-ramanujan-uwm3kg || echo "$base")
said=$(git log -p --no-color --format='+%s%n+%b' "$sent..HEAD" -- . ':!*.lock' | grep -a '^+' | grep -aiE -- "$pat") || true
if [ -n "$said" ]; then echo "A REAL NAME IS IN WHAT IS TO BE SENT, in a commit or its words:"; head -5 <<< "$said" | cut -c1-160; exit 4; fi
if [ -x "$S/tools/gitleaks" ] && ! "$S/tools/gitleaks" git --redact --no-banner --config .gitleaks.toml --log-opts="$sent..HEAD" . > "$S/tmp/gitleaks-design.out" 2>&1; then
    echo "THE SCANNER OF SECRETS STOPPED THIS"; tail -5 "$S/tmp/gitleaks-design.out"; exit 4
fi
if ! git push -q origin claude/premier-design-system:claude/optimistic-ramanujan-uwm3kg 2> "$S/tmp/push.txt"; then
    [ "${TRIED:=0}" -lt 6 ] || { cat "$S/tmp/push.txt"; echo "Not sent: asked six times"; exit 4; }
    if grep -qiE 'rejected|fetch first|non-fast-forward|stale info' "$S/tmp/push.txt"; then bash "$S/tools/sync.sh" || exit $?; else tail -2 "$S/tmp/push.txt"; sleep $((3 + TRIED * 5)); fi
    export TRIED=$((TRIED + 1)); exec bash "$S/tools/dship.sh"
fi
git log --oneline -1
