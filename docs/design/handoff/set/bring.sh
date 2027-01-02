#!/usr/bin/env bash
# bring.sh RUN [PATTERN] [FOLDER]   what a run of GitHub left, by the names of its pieces: the looks (look-…), the telephones (device-…), the pictures of a page. Without a PATTERN it only lists them
#                                   with their size. Each piece is unpacked into FOLDER/NAME (FOLDER is otherwise tmp/design/brought/RUN). GitHub keeps them for five days.
set -uo pipefail
R=repos/hisham7961/premier-dash; run=${1:?which run}; pat=${2:-}; to=${3:-/tmp/premier-v4/tmp/design/brought/$run}
all=$(for page in 1 2 3; do gh api "$R/actions/runs/$run/artifacts?per_page=100&page=$page" --jq '.artifacts[]|select(.expired|not)|[.id,.name,.size_in_bytes]|@tsv'; done)
[ -n "$all" ] || { echo "nothing of $run is kept any more, or it left nothing yet"; exit 1; }
if [ -z "$pat" ]; then awk -F'\t' '{printf "%-44s %8.1f MB\n",$2,$3/1048576}' <<< "$all" | sort; exit 0; fi
mkdir -p "$to"; grep -P "^\d+\t[^\t]*($pat)" <<< "$all" | while IFS=$'\t' read -r id name size; do
  gh api "$R/actions/artifacts/$id/zip" > "$to/$name.zip" && mkdir -p "$to/$name" && unzip -qo "$to/$name.zip" -d "$to/$name" && echo "$to/$name ($(find "$to/$name" -type f | wc -l) files)" || echo "NOT BROUGHT $name"; rm -f "$to/$name.zip"
done
