#!/usr/bin/env bash
# one.sh TREE 'PAGES' OUT [LIKE] : the pages of the app walked once in one tree, beside whatever else walks here, with one worker.
S=/tmp/premier-v4; T=$S/wt/$1; OUT=$3; db=pd_one_$1; mkdir -p "$OUT/says"; export PATH=/opt/flutter/bin:$PATH; W=/tmp/premier-v4/wt/qa0
cd $W; only=$(node -e '
const [, pattern] = process.argv, wanted = new RegExp(pattern), ways = new Set(), all = JSON.parse(require("fs").readFileSync("docs/design/handoff/set/ways-phone.json", "utf8"));
for (const [name, some] of Object.entries(all)) if (wanted.test(name)) for (const one of some) ways.add(one);
console.log(`^(?:${[...ways].map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, "\\$&").replace(/(\/|entity=)\d+/g, "$1\\d+")).join("|")})$`);' "$2")
psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db" -c "create database $db template pd_dcover owner premier" || exit 2
port=$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')
TOUR_TREE=$T DB_DATABASE=$db SHOT_TOKENS=$S/tmp/design/tokens.json SHOT_DIR=$OUT nice -n 5 node $W/tools/screens/tour-phone.mjs --serve=$port --says --go-on --workers=1 "--only=$only" ${4:+--like=$4} --corners=ar-light-phone --as=owner --now=$(node -p 'require("/tmp/premier-v4/tmp/design/pairs/proof.json").now') > "$OUT/walk.log" 2>&1
tail -3 "$OUT/walk.log" | cut -c1-300; psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db"; echo ONE HAS ENDED
