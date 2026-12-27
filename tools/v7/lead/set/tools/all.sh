#!/usr/bin/env bash
# Every quick check of the joined tree, one after the other. Prints what is wrong and little else.
S=/tmp/premier-v4; cd $S/wt/int || exit 1
echo "== $(git log -1 --format='%h %s' | cut -c1-90)"
bash $S/tools/regen.sh > $S/bg/all-regen.log 2>&1 || echo "regen failed: see bg/all-regen.log"
git status --short | sed 's/^/written: /' | head -12
(cd backend && npm run build > $S/bg/all-build.log 2>&1 || { echo "BUILD FAILED"; tail -25 $S/bg/all-build.log; })
(cd backend && DB_DATABASE=pd_int php $S/tools/addresses.php $PWD 2>&1 | tail -4)
(cd backend && node $S/tools/pagerows.mjs $PWD 2>&1 | tail -3)
(cd backend && node --test resources/js/pages/legal/parityDocument.test.mjs 2>&1 | grep -E "^not ok|^# (pass|fail)|✖" | head)
php $S/left/w0-undefined.php backend 2>&1 | grep -v "ClamAvScanner\|_ENV\|files$"
bash $S/tools/quick.sh 2>&1 | grep -v "FileScanner::about" | head -60
bash $S/tools/guards.sh > $S/bg/guards.log 2>&1; cut -c1-1500 $S/bg/guards.log | tail -80
echo "== end $(date -u +%H:%M)"
