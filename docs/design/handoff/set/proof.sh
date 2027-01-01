#!/usr/bin/env bash
# proof.sh — a piece hands over what it has committed and has its pages proven on GitHub's machines: every window, state and reader,
# held against the release before. Nothing of it runs here, so go on with the next page meanwhile.
#   proof.sh KEY 'PAGES'      takes the design branch into wt/KEY, joins wt/KEY into the design branch, pushes, dispatches; prints RUN
#                             PAGES as 'legal:^legal\.(risk|risks)$', 'phone/legal:^Risk', 'sales customers', several with a space between
#                             Where all of them are of the app, each is pressed through in the first window alone: what is lost is known within a quarter of an hour (told.sh RUN, then still.mjs, writes.mjs, left.py with --words). With WINDOWS=all before
#                             it every window, state and reader is opened, as for pages of the web: once for a piece, when it is done.
#   proof.sh --wait RUN       waits up to nine minutes for it and fetches what came; ends with 75 while it goes on (a run takes 15 to 30)
#   proof.sh --join KEY       hands over without a proof
#   proof.sh --kept KEY       asks now for the pages of KEY that were kept: fewer than eight screens of the app (four pages of the web) wait for the next hand-over (kept.py)
# Its last line is PROOF.SH HAS ENDED (n), whatever became of it: 0 handed over, 3 or 4 something to put right, 75 try again later. Whoever lets it run beside other work looks for that line.
# What comes lies in /tmp/premier-v4/tmp/design/away: pictures in after-design[-phone]/CENTER/pictures and before[-phone]/pictures, and
# whole.md, faults.md, clothes.md and the sheets in found/PART. After writing reasons into known/ look again without opening anything:
#   PROOF_HOME=/tmp/premier-v4/tmp/design/away node tools/screens/prove.mjs CENTER --compare --only='^(…)$'      (in your own tree)
bash /tmp/premier-v4/tools/again.sh --asked $PPID && exec bash /tmp/premier-v4/tools/again.sh bash "$0" "$@"   # it answers within four minutes, done or not
set -uo pipefail
S=/tmp/premier-v4; T=$S/tools; R=repos/hisham7961/premier-dash
if [ "${1:-}" = --wait ]; then
  # What the lead has said about this run meanwhile comes first.
  [ -f "$S/tmp/word/$2" ] && { cat "$S/tmp/word/$2"; exit 0; }
  for i in $(seq 17); do
    [ "$(gh api $R/actions/runs/$2 --jq .status 2>/dev/null)" = completed ] && exec bash $T/away.sh --run "$2"
    sleep 30
  done
  gh api "$R/actions/runs/$2/jobs?per_page=100" --jq '.jobs[]|select(.name|startswith("Proof"))|[.status,.conclusion,.name]|@tsv'; echo "It goes on. Ask again later."; exit 75
fi
ask() {
  since=$(date -u +%Y-%m-%dT%H:%M:%SZ); REF=claude/optimistic-ramanujan-uwm3kg
  local windows=${WINDOWS:-first} word; for word in $pages; do [[ $word == phone/* ]] || windows=${WINDOWS:-all}; done
  gh api -X POST $R/actions/workflows/ci.yml/dispatches -f ref=$REF -f 'inputs[only]=proof' -f "inputs[pages]=$pages" -f "inputs[windows]=$windows" || exit 2
  # A run is called by what was asked, so nobody waits for another's.
  for i in $(seq 20); do sleep 5; run=$(PAGES="proof $pages" gh api "$R/actions/runs?branch=$REF&event=workflow_dispatch&per_page=30" --jq "[.workflow_runs[]|select(.created_at>=\"$since\" and .display_title[0:90]==env.PAGES[0:90])][0].id // empty"); [ -n "$run" ] && break; done
  mkdir -p $S/tmp/design; echo "$(date -u +%H:%M) $key $run $pages" >> $S/tmp/design/proofs.txt
  echo "RUN ${run:-not found: look with gh api $R/actions/runs}  $pages  (windows: $windows)"
}
if [ "${1:-}" = --kept ]; then
  key=$2; pages=$(python3 $T/kept.py "$key" --now); [ -n "$pages" ] || { echo "Nothing of $key is kept: every page that was handed over has its proof."; exit 0; }
  ask; exit 0
fi
only=; [ "${1:-}" = --join ] && { only=yes; shift; }
key=$1; pages=${*:2}; W=$S/wt/$key   # said as one word or as several
[ -d "$W" ] && { [ -n "$only" ] || [ -n "$pages" ]; } || { sed -n 2,13p "$0"; exit 2; }
[ -z "$(git -C "$W" status --porcelain)" ] || { echo "Commit first; this is open in wt/$key:"; git -C "$W" status --short | head; exit 4; }
take_in() {
  if [ "$(git log --oneline HEAD..claude/premier-design-system | wc -l)" != 0 ]; then
    git merge --no-ff --no-commit claude/premier-design-system > $S/tmp/take-$key.txt 2>&1
    for f in $(git diff --name-only --diff-filter=U); do case $f in
      design/literals.json) git checkout --theirs -q -- "$f"; git add "$f"; counted=yes;;
      docs/design/coverage/*.md|docs/design/coverage/register.json|backend/resources/js/i18n/locale-keys.json) git checkout --theirs -q -- "$f" && git add "$f";;
      backend/resources/js/i18n/*) node $T/i18njoin.mjs "$f" > /dev/null 2>&1; if grep -q '^<<<<<<<\|^>>>>>>>' "$f" || ! node --check "$f" 2>/dev/null; then echo "BY HAND $f"; else git add "$f"; fi;;
      *) echo "BY HAND $f";; esac; done
    if [ -n "$(git diff --name-only --diff-filter=U)" ]; then echo "Others have changed the same lines. Put them right in wt/$key so that both hold, 'git add' them, 'git commit' the merge, and run this again."; return 3; fi
    [ -z "${counted:-}" ] || { node -e "import('$W/design/rewrite.mjs').then((m) => require('fs').writeFileSync('$W/design/literals.json', JSON.stringify({ open: 0, said: m.count().said }, null, 2) + '\n'))"; git add design/literals.json; }
    (cd backend && DB_DATABASE=pd_$key php artisan premier:locale-manifest > /dev/null 2>&1); git add -A backend/resources/js/i18n
    { printf 'Merge what the other pieces joined into wt/%s\n\n' "$key"; cat $S/attribution.txt; } | git commit -q -F - && echo "taken in: what others joined"
  fi
}
trap 'echo "PROOF.SH HAS ENDED ($?)"' EXIT
# What another machine has pushed comes into the design branch of this one first; where that must wait, it is taken in at the joining.
WAIT=90 bash $T/sync.sh; [ $? != 3 ] || exit 3
cd "$W"
# What others have joined is taken in and looked at before anybody is held up; only the joining itself goes one at a time.
take_in || exit 3
# A merge that keeps one side whole takes back everybody's work, and nothing else would say so.
python3 docs/design/handoff/set/setback.py claude/premier-design-system..HEAD || { echo "Not joined: this merge let others' work go. How it is put right stands at the head of docs/design/handoff/set/setback.py; run this again then."; exit 3; }
# What the pipeline asks of every joining and one machine answers in seconds: evidence, names of tests, words of codes.
side=$(mktemp -d); trap 'ended=$?; rm -rf "$side"; echo "PROOF.SH HAS ENDED ($ended)"' EXIT
(python3 tools/v4/record.py --all 2>&1 | grep -v 'nothing wrong' > "$side/1") &
(python3 tools/v5/matrix.py --all 2>&1 | grep -v 'nothing wrong' > "$side/2") &
(python3 tools/release/tests_gone.py | tail -n +2 | grep -v 'None is gone' > "$side/3") &
(cd backend && DB_DATABASE=pd_$key timeout 120 vendor/bin/phpunit --no-progress --colors=never tests/Architecture/WordsOfCodesTest.php 2>&1 | grep -E '=> .(web|mobile|phone|handset)|^[0-9]+\)|these would be printed|no client prints' > "$side/4") &
# The guards of the whole web, as far as they name a file this piece has written since it joined the last time. What it joined before was asked then.
mine=$(git diff --name-only claude/premier-design-system...HEAD | grep -E 'backend/resources/js/.*\.(vue|js|css)$' | sort -u | sed 's#.*/##' | sort -u)
now=$(git rev-parse HEAD:backend/resources HEAD:design HEAD:backend/lang | tr '\n' ' ')
if [ -n "$mine" ] && [ "$now" != "$(cat $S/tmp/guards-$key.ok 2>/dev/null)" ]; then
  (cd backend && node --test $(cat $S/tmp/guards.txt) 2>&1; node $T/names.mjs $mine 2>&1) | grep -E '^not ok|^    ([-+ ]|[a-z]+\/)' | grep -vE 'actual - expected|^    [-+ ] *[]{}[]' > $S/tmp/guards-$key.txt
  g=$(grep -E '^not ok' $S/tmp/guards-$key.txt >/dev/null && awk -v names="$(echo "$mine" | tr '\n' ' ')" 'BEGIN{n=split(names,a," ")} /^not ok/{t=$0;next} {for(i=1;i<=n;i++) {b=a[i]; sub(/\.vue$/,"",b); if(index($0,"/" a[i])||index($0,"\047" a[i])||(b!=a[i]&&$1=="+"&&index($0,"\047" b "\047"))){ if(t!=""){print t;t=""} print; break }}}' $S/tmp/guards-$key.txt | cut -c1-220 | awk '!seen[$0]++')
  [ -n "$g" ] || echo "$now" > $S/tmp/guards-$key.ok
  [ -z "$g" ] || wrong="
$g
(all of it: $S/tmp/guards-$key.txt. Sizes: \`node design/rewrite.mjs PATH\` turns numbers into tokens in the files you name and never in others; look at the picture afterwards, for a mark laid by half its size must stay there. What is measured on a drawing gets a line with its reason in EXCEPTIONS of design/rewrite.mjs, naming your folder; then put the new count into \"said\" of design/literals.json.)"
fi
# The guards of the app, where this piece has written in it since then (a minute).
theirs=$(git diff --name-only claude/premier-design-system...HEAD | grep -E '^mobile/.*\.dart$' | sort -u)
now=$(git ls-tree HEAD $theirs | md5sum | cut -c1-32); theirs=$(echo "$theirs" | sed 's#.*/##' | sort -u)
# Asked again when a file of its own has changed; the rest is asked on GitHub at every push.
if [ -n "$theirs" ] && [ "$now" != "$(cat $S/tmp/guards-phone-$key.ok 2>/dev/null)" ]; then
  # With them the nearest tests of what it changed, asked the way GitHub asks them: while it was being built they ran in the app that is up, where letters are as wide
  # as on a phone; here each is as wide as it is high, and what just fitted there may run over.
  near=$(python3 $T/near-phone.py --list 2>/dev/null | awk '/^   test\//{print $1}')
  (cd mobile && PATH=/opt/flutter/bin:$PATH timeout 560 flutter test --no-pub -r failures-only $(printf '%s\n' $(cat $S/tmp/guards-phone.txt) $near | sort -u) > $S/tmp/guards-phone-$key.txt 2>&1); ended=$?
  q=$(awk -v names="$(echo "$near" | tr '\n' ' ')" 'BEGIN{n=split(names,a," ")} /\[E\]/{on=0; for(i=1;i<=n;i++) if(index($0,a[i])){on=14; sub(/.*\/mobile\//,""); print; break}; next} on>0 && NF && !/package:|dart:|═|╞|╚|main\.<fn>|The test description|When the exception|^ *#[0-9]/{print; on--}' $S/tmp/guards-phone-$key.txt | cut -c1-240)
  [ -z "$q" ] || wrong="${wrong:-}
$q
(all of it: $S/tmp/guards-phone-$key.txt)"
  [ $ended -lt 100 ] || echo "The app's tests did not come to their end here in nine minutes: GitHub asks them over the joined head, and what fails there is told to you."
  p=$(awk -v names="$(echo "$theirs" | tr '\n' ' ')" 'BEGIN{n=split(names,a," ")} /\[E\]/{t=$0;next} /main\.<fn>|package:/{next} {for(i=1;i<=n;i++) if(index($0,a[i])){ if(t!=""){sub(/.*\/mobile\//,"",t); print t;t=""} print; break }}' $S/tmp/guards-phone-$key.txt | cut -c1-240 | awk '!seen[$0]++')
  [ $ended = 0 ] && echo "$now" > $S/tmp/guards-phone-$key.ok
  [ -z "$p" ] || wrong="${wrong:-}
$p
(all of it: $S/tmp/guards-phone-$key.txt)"
fi
wait; wrong=$(cat "$side"/[1-4])${wrong:-}
[ -z "$wrong" ] || { echo "Not joined yet. Put this right in wt/$key, commit, and run this again:"; echo "$wrong" | head -90; echo "(tools/v4/delivered.json and tools/v5 name evidence; tools/release/tests_renamed.json tells of new names; families() in backend/tests/Architecture/WordsOfCodesTest.php lists where codes come from)"; exit 4; }
exec 9> $S/tmp/design.lock; flock -w 540 9 || { echo "Others are joining since nine minutes; try again."; exit 75; }
HELD=1 bash $T/sync.sh 9>&-; [ $? != 3 ] || exit 3
take_in || exit 3
cd $S/wt/design
[ -z "$(git status --porcelain)" ] || { echo "The lead has something open in wt/design; try again in some minutes."; exit 75; }
HELD=1 bash $T/join.sh $key || { git merge --abort 2>/dev/null; echo "The joining did not end; tell the lead in your hand-in."; exit 3; }
HELD=1 bash $T/dship.sh 9>&- || { ended=$?; [ $ended = 3 ] && exit 3; exit 4; }
exec 9>&-
[ -n "$only" ] && exit 0
node $T/asked.mjs "$pages" || { echo "It is joined and pushed, and nothing is being proven: put these names right and run this again (a page of the web is called CENTER.name, a page of the app by its class, with its folder where two have the same class)."; exit 5; }
pages=$(python3 $T/kept.py "$key" "$pages"); [ -n "$pages" ] || exit 0
ask
