#!/usr/bin/env bash
# away.sh "PAGES" — proves pages on GitHub's machines over what the design branch is there now, and brings back what came out.
#   away.sh "sales phone/sales"    dispatches, waits, fetches. WINDOWS=first presses through the first window alone, without a picture
#   away.sh --run RUNID            only waits for a run that goes on already, and fetches
# Into /tmp/premier-v4/tmp/design/away/ : before[-phone]/{says,held,pictures}, after-design[-phone]/CENTER/{says,held,pictures}, found/PART/ (whole.md, faults.md, clothes.md, sheets)
# at.txt says which commit was opened and when. A piece holds its own pages against the release before with
#   PROOF_HOME=/tmp/premier-v4/tmp/design/away node tools/screens/prove.mjs CENTER --compare --only=PATTERN    in its own tree
set -uo pipefail
R=repos/hisham7961/premier-dash; REF=claude/optimistic-ramanujan-uwm3kg; A=/tmp/premier-v4/tmp/design/away; mkdir -p $A
if [ "$1" = --run ]; then run=$2; else
  since=$(date -u +%Y-%m-%dT%H:%M:%SZ)
  gh api -X POST $R/actions/workflows/ci.yml/dispatches -f ref=$REF -f 'inputs[only]=proof' -f "inputs[pages]=$1" -f "inputs[windows]=${WINDOWS:-all}" || exit 2
  for i in $(seq 20); do sleep 6; run=$(gh api "$R/actions/runs?branch=$REF&event=workflow_dispatch&per_page=5" --jq "[.workflow_runs[]|select(.created_at>=\"$since\")][0].id // empty"); [ -n "$run" ] && break; done
fi
echo "run $run"
until [ "$(gh api $R/actions/runs/$run --jq .status 2>/dev/null)" = completed ]; do sleep 30; done
gh api "$R/actions/runs/$run/jobs?per_page=100" --jq '.jobs[]|select(.name|startswith("Proof"))|[.conclusion,.name,((.completed_at|fromdate)-(.started_at|fromdate)|tostring)+" s"]|@tsv'
opened=$(gh api $R/actions/runs/$run --jq '[.head_sha[0:9],.created_at]|join(" opened from ")')
names=$(for page in 1 2; do gh api "$R/actions/runs/$run/artifacts?per_page=100&page=$page" --jq '.artifacts[]|[.id,.name,.size_in_bytes]|@tsv'; done)
[ -n "$names" ] || { echo "nothing was handed over"; exit 3; }
while IFS=$'\t' read -r id name size; do
  case $name in words-*) A=/tmp/premier-v4/tmp/design/words;; *) A=/tmp/premier-v4/tmp/design/away;; esac; mkdir -p $A   # the first window alone lies apart
  key=${name#*-}; z=$A/tmp-$name.zip; d=$A/tmp-$name
  gh api "$R/actions/artifacts/$id/zip" > "$z" || { echo "NOT FETCHED $name"; continue; }
  rm -rf "$d"; mkdir -p "$d"; python3 -I - "$z" "$d" <<'P'
import sys, zipfile, os
z, d = sys.argv[1:]
with zipfile.ZipFile(z) as f:
    for i in f.infolist():
        p = os.path.realpath(os.path.join(d, i.filename))
        if not p.startswith(os.path.realpath(d) + os.sep): raise SystemExit('a name that leads out: ' + i.filename)
    f.extractall(d)
P
  rm -f "$z"
  case $key in phone-*) f=-phone;; *) f=;; esac
  for k in says held pictures; do
    for b in before before-phone; do [ -d "$d/$b/$k" ] && python3 -I /tmp/premier-v4/tools/lay.py "$d/$b/$k" $A/$b/$k; done
    for c in "$d"/after/*/; do [ -d "$c$k" ] && { t=$A/after-design$f/$(basename "$c")/$k; python3 -I /tmp/premier-v4/tools/lay.py "$c$k" $t "$d/found/whole.md"; }; done
  done
  mkdir -p $A/found/$key; [ -d "$d/found" ] && cp -a "$d/found/." $A/found/$key/
  rm -rf "$d"; echo "$name $((size/1048576)) MB"
  case $name in told-*|words-*) echo "$key $opened" >> $A/at.txt;; esac
done <<<"$names"
# The last word of a part is the one that counts.
A=/tmp/premier-v4/tmp/design/away
[ -f $A/at.txt ] && tac $A/at.txt | awk '!seen[$1]++' | sort > $A/at.new && mv $A/at.new $A/at.txt
[ -f $A/proof.json ] || echo '{"world": "pd_dcover", "tokens": "/tmp/premier-v4/tmp/design/tokens.json", "playwright": "/opt/node22/lib/node_modules/playwright"}' > $A/proof.json
for w in /tmp/premier-v4/wt/[dmqr][a-z][0-9]; do k=$(basename $w); for f in '' -phone; do ln -sfn after-design$f $A/after-$k$f; done; done
du -sh $A
