#!/usr/bin/env bash
# told.sh RUN… [PART…]   fetches what proofs of these runs said (whole.md, faults.md, clothes.md, what each page said), without their pictures:
#                a few megabytes a run; with PARTs (legal-00f41e49) those alone. It lies where away.sh puts it. `away.sh --run RUN` brings the pictures as well (some 30 MB a page).
#                What came of the first window alone (proof.sh over pages of the app) lies in tmp/design/words instead: still.mjs, writes.mjs and left.py read it with --words.
# AT=FOLDER told.sh RUN…  lays them into a folder of their own, where nothing of another run lies: AWAY=FOLDER still.mjs … reads it there.
# told.sh --before RUN…  lays down only what these runs took down of the release before, whatever was fetched since.
set -uo pipefail
R=repos/hisham7961/premier-dash; T=${AT:-/tmp/premier-v4/tmp/design/away}; W=${AT:-/tmp/premier-v4/tmp/design/words}
only=; [ "${1:-}" = --before ] && { only=yes; shift; }
parts=$(printf '%s\n' "$@" | grep -vE '^[0-9]+$' | paste -sd'|'); runs=$(printf '%s\n' "$@" | grep -E '^[0-9]+$')
for run in $runs; do
  opened=$(gh api $R/actions/runs/$run --jq '[.head_sha[0:9],.created_at]|join(" opened from ")')
  for at in 1 2 3 4; do gh api "$R/actions/runs/$run/artifacts?per_page=100&page=$at" --jq '.artifacts[]|select(.name|test("^(told|words)-"))|select(.expired|not)|[.id,.name]|@tsv' ; done | while IFS=$'\t' read -r id name; do
    [[ -z $parts || $name =~ ($parts)$ ]] || continue
    case $name in words-*) A=$W;; *) A=$T;; esac; mkdir -p $A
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
      for b in before before-phone; do [ -d "$d/$b/$k" ] && python3 -I /tmp/premier-v4/tools/lay.py "$d/$b/$k" $A/$b/$k; done
      [ -z "$only" ] || continue
      for c in "$d"/after/*/; do [ -d "$c$k" ] && { t=$A/after-design$f/$(basename "$c")/$k; python3 -I /tmp/premier-v4/tools/lay.py "$c$k" $t "$d/found/whole.md"; }; done
    done
    [ -z "$only" ] || { rm -rf "$d"; echo "$run $key: of the release before alone"; continue; }
    mkdir -p $A/found/$key; [ -d "$d/found" ] && cp -a "$d/found/." $A/found/$key/; rm -rf "$d"
    echo "$key $opened" >> $A/at.txt; echo "$run $key $(ls $A/found/$key | tr '\n' ' ')"
  done
done
for A in $T $W; do [ -f $A/at.txt ] && tac $A/at.txt | awk '!seen[$1]++' | sort > $A/at.new && mv $A/at.new $A/at.txt; done; true
