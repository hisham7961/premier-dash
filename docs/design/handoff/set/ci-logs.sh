#!/usr/bin/env bash
# ci-logs.sh RUN FOLDER — fetches the log of every job of that run that has ended and was not fetched yet.
set -euo pipefail
mkdir -p "$2"; cd "$2"
gh api "repos/hisham7961/premier-dash/actions/runs/$1/jobs?per_page=30" --jq '.jobs[] | select(.status=="completed" and .conclusion!="skipped") | [.id,.name] | @tsv' | while IFS=$'\t' read -r id name; do
  f=$(echo "$name" | sed -E 's/[^A-Za-z0-9]+/-/g; s/-$//').log
  [ -s "$f" ] || gh api "repos/hisham7961/premier-dash/actions/jobs/$id/logs" > "$f"
done
