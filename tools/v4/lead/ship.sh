#!/bin/bash
# Commit what was regenerated, look over the added lines, and push by fast-forward.
# The owner's real names are never written here: put them, one pattern a line, in $S/private-words.txt.
# Usage: ship.sh "message"      (runs in wt/int; stops when a line looks like a secret or a real name)
set -euo pipefail
S=/tmp/premier-v4
cd "$S/wt/int"
if [ -n "$(git status --short)" ]; then
  git add -A
  git commit -q -m "$1" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01Wr2B4gtgoMb6SqdATv4FrV"
fi
git fetch -q origin claude/intelligent-wright-6fygyy
base=$(git rev-parse origin/claude/intelligent-wright-6fygyy)
found=$(git diff "$base"..HEAD | grep '^+' | grep -v '^+++' | grep -niE \
 "$(paste -sd"|" "$S/private-words.txt" 2>/dev/null || echo no-private-words)|"'\.odoo\.com|BEGIN (RSA|OPENSSH|PRIVATE)|sk-[A-Za-z0-9]{20}|ghp_[A-Za-z0-9]{20}|AKIA[0-9A-Z]{16}|xox[bp]-|claude-(opus|sonnet|haiku|fable)-[0-9]' \
 | grep -viE 'example\.odoo\.com|demo\.odoo\.com|your-?(company|instance)|noreply@anthropic' || true)
if [ -n "$found" ]; then echo "LOOK AT THESE FIRST"; echo "$found" | cut -c1-220 | head -40; [ "${2:-}" = "--seen" ] || exit 3; fi
git -C /home/user/premier-dash merge -q --ff-only wt/int
git -C /home/user/premier-dash push -u origin claude/intelligent-wright-6fygyy 2>&1 | tail -1
git -C /home/user/premier-dash log --oneline -1
