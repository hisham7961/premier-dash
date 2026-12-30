#!/usr/bin/env bash
# walk.sh PORT CENTRE CORNER [OUT] [QUERY]   the first window of every page of a centre (its first word in the address, `.` for the pages that stand by themselves),
#                                    twelve to a sheet: OUT/CENTRE.CORNER.N.jpg, to be looked over by eye. CORNER is ar-dark-1440, en-light-390 …
#                                    QUERY is written behind every address that has none (entity=1: a company of the law that has something recorded).
S=/tmp/premier-v4; port=$1; centre=$2; corner=$3; out=${4:-$S/tmp/shots/walk}; ask=$5; mkdir -p "$out/one"
if [ "$centre" = . ]; then grep -vE '^/(legal|workforce|strategy|enterprise|admin)(/|$)' $S/tmp/design/addresses.txt; else grep -E "^/$centre(/|$)" $S/tmp/design/addresses.txt; fi > "$out/$centre.txt"
mapfile -t all < "$out/$centre.txt"; per=12; case $corner in *-390) per=18;; esac; cols=3; wide=640; case $corner in *-390) cols=9; wide=220;; esac
for ((i=0; i<${#all[@]}; i+=per)); do
  jobs=(); files=(); for p in "${all[@]:i:per}"; do n=$(echo "${p#/}" | tr '/?=&:' '-----'); n=${n:-home}; case $p in *\?*) ;; *) [ -n "$ask" ] && p="$p?$ask";; esac; jobs+=("$n|$p|$corner"); files+=("$out/one/$n.$corner.jpg"); done
  nice -n 10 node $S/tools/snap.mjs --port=$port --type=jpg --out="$out/one" "${jobs[@]}" >/dev/null 2>&1
  python3 $S/tools/windows.py "$out/$centre.$corner.$((i/per+1)).jpg" $cols $wide "${files[@]}"
done; echo "$centre $corner ${#all[@]} pages"
