#!/bin/bash
# ciwatch.sh SHA FOLDER : waits for the pipeline over this commit, fetches its logs, prints what is red
R=repos/hisham7961/premier-dash
run=${RUN:-}; [ -n "$run" ] || for i in $(seq 20); do run=$(gh api "$R/actions/runs?head_sha=$1&per_page=20" --jq '[.workflow_runs[]|select(.name|test("CI";"i"))][0].id // empty' 2>/dev/null); [ -n "$run" ] && break; sleep 15; done
echo "run $run"
until [ "$(gh api $R/actions/runs/$run --jq .status 2>/dev/null)" = completed ]; do sleep 60; done
gh api "$R/actions/runs/$run/jobs?per_page=50" --jq '.jobs[]|select(.conclusion!="success")|[.name,.conclusion]|@tsv'
bash /tmp/premier-v4/tools/ci-logs.sh $run $2 >/dev/null; cd $2
for f in Backend*.log Dashboard*.log Mobile-F*.log; do echo "== $f"; cut -c30- "$f" | sed 's/\x1b\[[0-9;]*m//g' | grep -E "^[0-9]+\) |^Tests:|^OK|^not ok|^# fail|^##\[error\]|\(failed\)" | cut -c1-260 | head -30; done
