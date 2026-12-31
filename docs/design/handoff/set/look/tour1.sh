#!/usr/bin/env bash
# tour1.sh OUT ONLY CORNERS [MORE…] : the app of my tree walked over 8590 as the proof does it, one phone
export PATH=/opt/flutter/bin:$PATH
out=$1; only=$2; corners=$3; shift 3
cd /tmp/premier-v4/wt/lead && rm -rf "$out" && mkdir -p "$out"
DB_DATABASE=pd_lead SHOT_BASE=http://127.0.0.1:8590 SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens.json SHOT_DIR=$out TOUR_TRACE=$out/trace.txt nice -n 5 node tools/screens/tour-phone.mjs --says --workers=1 --only="$only" --corners=$corners --now=2026-12-30T06:00:00Z "$@"
echo "code $?"
