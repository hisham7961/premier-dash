#!/usr/bin/env bash
# told.sh RUN…   fetches what proofs of these runs said (whole.md, faults.md, clothes.md, what each page said), without their pictures:
#                a few megabytes a run. It lies where away.sh puts it. `away.sh --run RUN` brings the pictures as well (some 30 MB a page).
set -uo pipefail
R=repos/hisham7961/premier-dash; A=/tmp/premier-v4/tmp/design/away; mkdir -p $A
for run in "$@"; do
  opened=$(gh api $R/actions/runs/$run --jq '[.head_sha[0:9],.created_at]|join(" opened from ")')
  gh api "$R/actions/runs/$run/artifacts?per_page=100" --jq '.artifacts[]|select(.name|startswith("told-"))|select(.expired|not)|[.id,.name]|@tsv' | while IFS=$'\t' read -r id name; do
    key=${name#*-}; z=$A/tmp-$name.zip; d=$A/tmp-$name; gh api "$R/actions/artifacts/$id/zip" > "$z" || { echo "NOT FETCHED $name"; continue; }
    rm -rf "$d"; mkdir -p "$d"; python3 -I -c "
import sys, zipfile, os
z, d = sys.argv[1:]
with zipfile.ZipFile(z) as f:
    for i in f.infolist():
        p = os.path.realpath(os.path.join(d, i.filename))
        if not p.startswith(os.path.realpath(d) + os.sep): raise SystemExit('a name that leads out: ' + i.filename)
    f.extractall(d)" "$z" "$d"; rm -f "$z"
    case $key in phone-*) f=-phone;; *) f=;; esac
    for k in says held; do
      for b in before before-phone; do [ -d "$d/$b/$k" ] && { mkdir -p $A/$b/$k; cp -a "$d/$b/$k/." $A/$b/$k/; }; done
      for c in "$d"/after/*/; do [ -d "$c$k" ] && { t=$A/after-design$f/$(basename "$c")/$k; mkdir -p $t; cp -a "$c$k/." $t/; }; done
    done
    mkdir -p $A/found/$key; [ -d "$d/found" ] && cp -a "$d/found/." $A/found/$key/; rm -rf "$d"
    echo "$key $opened" >> $A/at.txt; echo "$run $key $(ls $A/found/$key | tr '\n' ' ')"
  done
done
[ -f $A/at.txt ] && tac $A/at.txt | awk '!seen[$1]++' | sort > $A/at.new && mv $A/at.new $A/at.txt
