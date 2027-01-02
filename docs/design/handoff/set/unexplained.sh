#!/usr/bin/env bash
# unexplained.sh RUN…    what no reason explains yet, over whole proofs, in one file for every centre: docs/design/handoff/unexplained/{web,app}-CENTRE.txt of the tree it is run in (its root).
#                        The first RUN is a proof of everything, the others are later proofs of pages, the older first: of every page the newest word stands. What they said is fetched side by side,
#                        each centre into a folder of its own (1.3 GB in tmp/design/all, five minutes), then still.mjs holds it against the reasons of this tree: all of
#                        them within five minutes. In the background, then: it waits for nothing and prints little.
#                        Of one page it writes at most 120 lines (N=500 for more); the number behind its name counts all of them.
# unexplained.sh --lists [web-CENTRE|app-CENTRE …]   the lists alone over what was fetched before, when reasons were written or taken out since, or a page was mended and its newer proof brought by away.sh or told.sh:
#                        of each page what was fetched last stands, wherever it was brought (walked.mjs). A proof of the app in the first window alone (`words-…`) is not taken: it says too little.
# A list is never written over by one that knows fewer pages, as when a piece could not be fetched: it says so, and FEWER=1 writes it all the same. What could not be fetched is named; the same command once more brings it.
set -uo pipefail
S=/tmp/premier-v4; T=$S/tools; D=$S/tmp/design/all; L=$S/tmp/machine/unexplained; OUT=docs/design/handoff/unexplained
[ -d docs/design/handoff ] || { echo "run it in the root of a tree"; exit 1; }
REST='assistant closing customers dashboard entrance finance forecasts sales settings stock supply treasury'; BIG='legal strategy workforce enterprise'
mkdir -p $D $L $OUT; rm -f $L/*.failed
if [ "${1:-}" = --lists ]; then shift; WANT="$*"; else
  [ $# -gt 0 ] || { echo "which runs?"; exit 1; }
  fetch() { local to=$1 of=$2; shift 2; AT=$D/$to bash $T/told.sh "$@" "$of" > $L/$to.log 2>&1; echo "$to: $(grep -c 'whole.md' $L/$to.log) parts"; grep 'NOT FETCHED' $L/$to.log | sed "s/^/$to: /"; }
  for c in $BIG; do fetch web-$c "told-$c-[0-9a-f]+" "$@" & fetch app-$c "told-phone-$c-[0-9a-f]+" "$@" & done
  fetch web-rest "told-(${REST// /|})-[0-9a-f]+" "$@" & fetch app-rest "told-phone-(${REST// /|})-[0-9a-f]+" "$@" & wait; WANT=
fi
list() {
  local side=$1 centre=$2 n=$3 like=. phone=
  case $side-$centre.$n in
    web-legal.1) like='^legal\.[a-c]';; web-legal.2) like='^(legal$|legal\.[d-o])';; web-legal.3) like='^legal\.[p-z]';;
    web-enterprise.1) like='^(enterprise|enterprise\.(alert|request|weights|integrations|data|marketing|technology|excellence|treasury|supply))$';; web-enterprise.2) like='^enterprise\.commerce$';;
    web-enterprise.3) like='^enterprise\.(?!(alert|request|weights|integrations|data|marketing|technology|excellence|treasury|supply|commerce)$)';;
  esac
  [ $side = app ] && phone=--phone
  N=${N:-120} node $T/still.mjs $centre "$like" $phone > $L/$side-$centre.$n.txt 2> $L/$side-$centre.$n.err || touch $L/$side-$centre.failed
}
export -f list; export L T TREE=$PWD
pages() { cat "$@" 2> /dev/null | grep -hoE '^[a-z]+: [0-9]+ pages' | awk '{n += $2} END {print n + 0}'; }
for side in app web; do for c in $REST $BIG; do
  [ -z "$WANT" ] || [[ " $WANT " == *" $side-$c "* ]] || continue
  case $side-$c in web-legal|web-enterprise) for n in 1 2 3; do echo "$side $c $n"; done;; *) echo "$side $c 1";; esac
done; done > $L/jobs.txt
xargs -P 4 -L 1 bash -c 'list "$1" "$2" "$3"' _ < $L/jobs.txt
cut -d' ' -f1,2 $L/jobs.txt | sort -u | while read -r side c; do
  # A list that could not be written leaves the one of before: an empty file says that nothing is open.
  if [ -e $L/$side-$c.failed ]; then echo "NOT WRITTEN, the file is as it was: $side-$c ($(cat $L/$side-$c.[123].err | grep . | head -1 | cut -c1-160))"; rm -f $L/$side-$c.[123].txt; continue; fi
  now=$(pages $L/$side-$c.[123].txt); was=$(pages $OUT/$side-$c.txt)
  if [ "$now" -lt "$was" ] && [ -z "${FEWER:-}" ]; then echo "NOT WRITTEN, the file is as it was: $side-$c ($now pages were fetched, the list speaks of $was; FEWER=1 writes it all the same)"; touch $L/$side-$c.failed; rm -f $L/$side-$c.[123].txt; continue; fi
  cat $(ls $L/$side-$c.[123].txt | sort) > $OUT/$side-$c.txt; rm -f $L/$side-$c.[123].txt; printf '%-22s %6s lines  %s\n' "$side-$c" "$(grep -c '^  ' $OUT/$side-$c.txt)" "$(grep -hE '^[a-z]+: [0-9]+ pages' $OUT/$side-$c.txt | paste -sd';' | cut -c1-150)"; done
python3 $T/counts.py
! ls $L/*.failed > /dev/null 2>&1
