#!/bin/bash
# takein.sh BRANCH… — in the integration worktree, merge each branch in turn; stop at the first that needs a hand.
S=/tmp/premier-v4; cd $S/wt/int || exit 1
[ -e "$(git rev-parse --git-path MERGE_HEAD)" ] && { echo "a merge is still open: finish it first"; exit 1; }
[ -n "$(git status --porcelain)" ] && { echo "the tree is not clean: commit first, or what is open goes into the merge"; exit 1; }
for b in "$@"; do
  n=$(git rev-list --count HEAD..wt/$b); [ "$n" = 0 ] && { echo "$b: nothing new"; continue; }
  git merge --no-commit --no-ff wt/$b > $S/merge-$b.txt 2>&1
  # Ours has the checks every test goes through; the branches took only the kept schema.
  grep -q '^<<<<<<<' backend/tests/TestCase.php && [ "$(sed -n '/^=======/,/^>>>>>>>/p' backend/tests/TestCase.php | sed '1d;$d' | tr -d ' \n')" = 'useKeepsTheSchema;' ] && git checkout -q --ours backend/tests/TestCase.php && git add backend/tests/TestCase.php
  python3 $S/tools/mergephp.py > $S/merge-$b-php.txt 2>&1
  python3 $S/tools/mergejs.py >> $S/merge-$b-php.txt 2>&1
  # Two pieces that each wrote the first act of the center on the trail: one object, not two of one name.
  grep -lq '^<<<<<<<' backend/resources/js/i18n/en.js backend/resources/js/i18n/ar.js || python3 $S/tools/oneblock.py backend/resources/js/i18n/en.js backend/resources/js/i18n/ar.js enterprise >> $S/merge-$b-php.txt 2>&1
  # The table of pages is written out of the registry: a piece that adds a page always meets another one there.
  grep -q '^<<<<<<<' backend/resources/js/testing/pages.json && php tools/navigation/table.php > /dev/null && git add backend/resources/js/testing/pages.json
  # What the phone still lacks is written out of the two lists of pages.
  grep -q '^<<<<<<<' mobile/test/strategy_still_to_come.dart && python3 tools/v5/phone_waits.py > /dev/null && git add mobile/test/strategy_still_to_come.dart
  # Every piece adds its words and its pages to the same two lines of the phone: both are written out of the files there are.
  if grep -q '^<<<<<<<' mobile/lib/l10n/enterprise/words.dart mobile/lib/ui/screens/enterprise/enterprise_modules.dart; then
    python3 tools/v7/lead/phone_lists.py && (cd mobile && /opt/flutter/bin/dart format lib/l10n/enterprise/words.dart lib/ui/screens/enterprise/enterprise_modules.dart > /dev/null 2>&1) && git add mobile/lib/l10n/enterprise/words.dart mobile/lib/ui/screens/enterprise/enterprise_modules.dart
  fi
  # The words of the parts of a page: every piece adds its pages at the same place.
  for l in ar en; do grep -q '^<<<<<<<' backend/lang/$l/pages.php && php $S/tools/pagesunion.php backend/lang/$l/pages.php > /dev/null && php -l backend/lang/$l/pages.php > /dev/null && git add backend/lang/$l/pages.php; done
  left=$(git diff --name-only --diff-filter=U | while read f; do grep -l '^<<<<<<<' "$f"; done)
  if [ -n "$left" ]; then echo "$b ($n commits): by hand"; cat $S/merge-$b-php.txt; echo "$left"; exit 0; fi
  out=$(bash $S/tools/lintchanged.sh; cd $S/wt/int/backend; for f in resources/js/i18n/en.js resources/js/i18n/ar.js resources/js/router.js resources/js/lib/legalModules.js; do node --check $f 2>&1 | head -4; done; node $S/tools/dupkeys.mjs resources/js/i18n/en.js resources/js/i18n/ar.js); [ -n "$out" ] && { echo "$b ($n commits): joins, and does not lint"; echo "$out"; exit 0; }
  git add -A && git commit -q -m "Merge branch 'wt/$b' into wt/int" -m "$(cat $S/attribution.txt)" && echo "$b ($n commits): $(git log --oneline -1)"
done
