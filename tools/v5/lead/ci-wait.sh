#!/usr/bin/env bash
# Waits until a run on GitHub has ended and prints how each job ended. Usage: ci-wait.sh RUN
set -u
R=repos/hisham7961/premier-dash/actions/runs/$1
for i in $(seq 1 170); do
  s=$(gh api "$R" --jq .status 2>/dev/null || echo unknown)
  [ "$s" = completed ] && break
  sleep 40
done
gh api "$R/jobs?per_page=100" --jq '.jobs[] | [.name,.conclusion,.started_at[11:19],.completed_at[11:19],(.id|tostring)] | @tsv'
