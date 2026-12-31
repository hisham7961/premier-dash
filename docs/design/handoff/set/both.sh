#!/usr/bin/env bash
# both.sh KEY CENTER '^(PAGES)$' : is anything of these pages of the app lost? Both releases are walked beside each other on this machine, each thing pressed, each form empty and filled in;
# then it says what no reason of wt/KEY explains (still.mjs) and which saves no press sends any more (writes.mjs). Some 40 seconds a page and release, nothing waits for GitHub.
# The release before is walked once for each page and kept (tmp/here/before-phone); the app of wt/KEY as it stands now, each time. In Arabic, as the owner, on a phone: the other
# windows and readers are looked at by the proof of all pages at the end. These answers and those of GitHub have days of two worlds and are never laid together.
# In the background, and one at a time on a machine: 2 walk at once (WORKERS).
set -uo pipefail
S=/tmp/premier-v4; H=$S/tmp/here; key=$1; center=$2; pages=$3; T=$S/wt/$key
[ -d "$T/mobile" ] || { echo "there is no tree $T"; exit 2; }
grep -q _kindOf "$T/mobile/test/live_says.dart" || { echo "$T still has the walk of before 31 December, 19:00: fresh.sh $key first"; exit 2; }
exec 8> $H.lock; flock -n 8 || { echo "Another walk is under way here; this one waits for it."; flock 8; }
mkdir -p $H/before-phone/says "$H/$key/after-design-phone/$center/says"; ln -sfn $H/before-phone "$H/$key/before-phone"
export PATH=/opt/flutter/bin:$PATH
# The ways to the pages: a page is opened by its address, or by the press on another page that the walk of the whole app has found.
ways() { node -e '
const { existsSync, readdirSync, readFileSync } = require("fs"), { join } = require("path"), [, pattern, lacking] = process.argv, wanted = new RegExp(pattern), ways = new Set();
const has = new Set(lacking && existsSync(lacking) ? readdirSync(lacking).filter((f) => f.endsWith(".json")).map((f) => JSON.parse(readFileSync(join(lacking, f), "utf8"))).filter((r) => !r.look).map((r) => r.name) : []);
for (const d of ["/tmp/premier-v4/tmp/design/all/before-phone/says", "/tmp/premier-v4/tmp/design/away/before-phone/says"]) if (existsSync(d)) for (const f of readdirSync(d)) {
    if (!f.endsWith(".json")) continue;
    const r = JSON.parse(readFileSync(join(d, f), "utf8"));
    if (r.name && wanted.test(r.name) && !has.has(r.name)) for (const one of [r.stop, r.from]) if (one) ways.add(one);
}
if (ways.size) console.log(`^(?:${[...ways].map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")).join("|")})$`);' "$pages" "${1:-}"; }
walk() { # OUT TREE ONLY
  local db=pd_here_$(basename "$2" | tr -c 'a-z0-9\n' _) port
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db" -c "create database $db template pd_dcover owner premier" 2>/dev/null || { echo "the invented world cannot be copied now: pd_dcover is in use"; return 2; }
  port=$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')
  TOUR_TREE=$2 DB_DATABASE=$db SHOT_TOKENS=$S/tmp/design/tokens.json SHOT_DIR=$1 nice -n 5 node $T/tools/screens/tour-phone.mjs --serve=$port --says --go-on --workers=${WORKERS:-2} "--only=$3" \
    --corners=ar-light-phone --as=owner --now=$(node -p 'require("/tmp/premier-v4/tmp/design/pairs/proof.json").now') > "$1/walk.log" 2>&1
  grep -E "looks at|faults|Error|gave up" "$1/walk.log" | tail -3 | cut -c1-200
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db"
}
only=$(ways $H/before-phone/says)
[ -z "$only" ] || { echo "the release before, which is kept:"; walk $H/before-phone $S/wt/before "$only"; }
only=$(ways); [ -n "$only" ] || { echo "no page of the release before is called so: told.sh --before RUN lays down where they are"; exit 1; }
node -e 'const { readdirSync, readFileSync, rmSync } = require("fs"), { join } = require("path"), [, d, pattern] = process.argv; for (const f of readdirSync(d)) if (f.endsWith(".json") && new RegExp(pattern).test(JSON.parse(readFileSync(join(d, f), "utf8")).name ?? "")) rmSync(join(d, f));' "$H/$key/after-design-phone/$center/says" "$pages"
echo "the app of $key:"; walk "$H/$key/after-design-phone/$center" "$T" "$only"
cd "$T" && AWAY=$H/$key TREE=$T node $S/tools/still.mjs "$center" "$pages" --phone; AWAY=$H/$key node $S/tools/writes.mjs "$center" "$pages" --phone
echo "BOTH.SH HAS ENDED"
