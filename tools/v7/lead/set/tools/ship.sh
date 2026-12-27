#!/bin/bash
# Commit what was regenerated, look over the added lines, and push by fast-forward.
# The owner's real names are never written here: put them, one pattern a line, in $S/private-words.txt.
# The lines a commit ends with stand in $S/attribution.txt: every session has its own.
# Usage: ship.sh "message"      (runs in wt/int; stops when a line looks like a secret or a real name)
set -euo pipefail
BRANCH=${BRANCH:-$(git -C /home/user/premier-dash branch --show-current)}
S=/tmp/premier-v4
cd "$S/wt/int"
# A joining that stopped at a conflict is finished by hand first (joined.sh). Nothing half joined goes out.
if [ -f "$(git rev-parse --git-dir)/MERGE_HEAD" ] || git diff --name-only --diff-filter=U | grep -q .; then echo "A joining is not finished:"; git status --short | grep -E '^(UU|AA|DU|UD)' ; exit 4; fi
if git grep -nE '^(<<<<<<<|>>>>>>>) ' -- . ; then echo "These lines are what git leaves at a conflict"; exit 4; fi
if [ -n "$(git status --short)" ]; then
  git add -A
  git commit -q -m "$1" -m "$(cat "$S/attribution.txt")"
fi
git fetch -q origin $BRANCH
base=$(git rev-parse origin/$BRANCH)
# The pipeline stops at a file of the phone that is not laid out as its tool lays it out, a written one included.
phone=$(git diff --name-only --diff-filter=d "$base"..HEAD -- 'mobile/*.dart')
if [ -n "$phone" ] && ! /opt/flutter/bin/dart format --output=none --set-exit-if-changed $phone; then echo "Run dart format in mobile first"; exit 5; fi
found=$(git diff "$base"..HEAD | grep '^+' | grep -v '^+++' | grep -niE \
 "$(paste -sd"|" "$S/private-words.txt" 2>/dev/null || echo no-private-words)|"'\.odoo\.com|BEGIN (RSA|OPENSSH|PRIVATE)|sk-[A-Za-z0-9]{20}|ghp_[A-Za-z0-9]{20}|AKIA[0-9A-Z]{16}|xox[bp]-|claude-(opus|sonnet|haiku|fable)-[0-9]' \
 | grep -viE '(second-account|example)\.odoo\.com|demo\.odoo\.com|your-?(company|instance)|noreply@anthropic' || true)
if [ -n "$found" ]; then echo "LOOK AT THESE FIRST"; echo "$found" | cut -c1-220 | head -40; [ "${2:-}" = "--seen" ] || exit 3; fi
# What the scanner of secrets on GitHub would stop at. It knows more words than this and lets these four pass.
keys=$(python3 "$S/tools/keys_like.py" "$base" | grep -v " found$\|_360 \|ite_conversion\.\|acct_1Invented0Account" || true)
if [ -n "$keys" ]; then echo "THESE LOOK LIKE A KEY TO THE SCANNER (.gitleaks.toml)"; echo "$keys" | cut -c1-180; [ "${2:-}" = "--seen" ] || exit 4; fi
# The scanner itself, the very version the pipeline runs, over what is new (go install github.com/zricethezav/gitleaks/v8@v8.30.0).
if [ -x "$S/tools/gitleaks" ] && ! "$S/tools/gitleaks" git --redact -v --no-banner --config .gitleaks.toml --log-opts="$base..HEAD" . > "$S/tmp/gitleaks.out" 2>&1; then echo "THE SCANNER OF SECRETS STOPS HERE"; tail -20 "$S/tmp/gitleaks.out" | cut -c1-180; exit 4; fi
git -C /home/user/premier-dash merge -q --ff-only wt/int
git -C /home/user/premier-dash push -u origin $BRANCH 2>&1 | tail -1
git -C /home/user/premier-dash log --oneline -1
