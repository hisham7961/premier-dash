#!/usr/bin/env bash
# each.sh [JOBS.json] [OUT]   every order of the list by itself (take.php beside it says what an order is), then the pages and the size of each paper
H=$(cd "$(dirname "$0")" && pwd); J=${1:-$H/jobs.json}; export OUT=${2:-$(cat /tmp/premier-v4/scratchpad)/papers}; mkdir -p "$OUT"
python3 -c "
import json
for j in json.load(open('$J')): print(json.dumps([j]))" | while read -r l; do printf '%s' "$l" | CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync php "$H/take.php" 2>&1 | cut -c1-1300; done
for f in "$OUT"/*.pdf; do echo "$(basename "$f") $(pdfinfo "$f" | grep -E 'Pages|Page size' | tr -s ' ' | tr '\n' ' ')"; done
