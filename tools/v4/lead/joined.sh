#!/bin/bash
# joined.sh BRANCH — in the integration worktree, after a merge was finished by hand: lint and commit it.
S=/tmp/premier-v4; cd $S/wt/int || exit 1
left=$(git diff --name-only --diff-filter=U | while read f; do grep -l '^<<<<<<<' "$f"; done)
[ -n "$left" ] && { echo "still open: $left"; exit 1; }
out=$(bash $S/tools/lintchanged.sh; cd backend; for f in resources/js/i18n/en.js resources/js/i18n/ar.js resources/js/router.js resources/js/lib/legalModules.js; do node --check $f 2>&1 | head -4; done; node $S/tools/dupkeys.mjs resources/js/i18n/en.js resources/js/i18n/ar.js)
[ -n "$out" ] && { echo "does not lint"; echo "$out"; exit 1; }
cd $S/wt/int && git add -A && git commit -q -m "Merge branch 'wt/$1' into wt/int" -m "Co-Authored-By: Claude Opus 5.6 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01Wr2B4gtgoMb6SqdATv4FrV" && git log --oneline -1
