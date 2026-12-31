#!/usr/bin/env bash
# both.sh KEY CENTER '^(PAGES)$' : is anything of these pages of the app lost? Both releases are walked beside each other on this machine, each thing pressed, each form empty and filled in;
# then it says what no reason of wt/KEY explains (still.mjs) and which saves no press sends any more (writes.mjs). One to five minutes a page and release, as busy as the machine is; nothing waits for GitHub.
# The release before is walked once for each page and kept (tmp/here/before-phone); the app of wt/KEY as it stands now, each time. In Arabic, as the owner, on a phone: the other
# windows and readers are looked at by the proof of all pages at the end. These answers and those of GitHub have days of two worlds and are never laid together.
# In the background, and one at a time on a machine: 2 walk at once (WORKERS), or one where the builders' apps have left less than 6 GB. It ends with 1 where a page gave no answer.
set -uo pipefail
S=/tmp/premier-v4; H=$S/tmp/here; key=$1; center=$2; pages=$3; T=$S/wt/$key
[ -d "$T/mobile" ] || { echo "there is no tree $T"; exit 2; }
grep -q _typingEnds "$T/mobile/test/live_says.dart" || { echo "$T still has the walk of before 31 December, 19:45: fresh.sh $key first"; exit 2; }
exec 8> $H.lock; flock -n 8 || { echo "Another walk is under way here; this one waits for it."; flock 8; }
mkdir -p $H/before-phone/says "$H/$key/after-design-phone/$center/says"; ln -sfn $H/before-phone "$H/$key/before-phone"
export PATH=/opt/flutter/bin:$PATH
# The ways to the pages: a page is opened by its address, or by the press on another page that the walk of the whole app has found. The numbers of records are those of another world: any of the kind will do.
ways() { node -e '
const { existsSync, readdirSync, readFileSync } = require("fs"), { join } = require("path"), [, pattern, lacking] = process.argv, wanted = new RegExp(pattern), ways = new Set();
const all = JSON.parse(readFileSync("docs/design/handoff/set/ways-phone.json", "utf8"));
const has = new Set(lacking && existsSync(lacking) ? readdirSync(lacking).filter((f) => f.endsWith(".json")).map((f) => JSON.parse(readFileSync(join(lacking, f), "utf8"))).filter((r) => !r.look).map((r) => r.name) : []);
for (const [name, some] of Object.entries(all)) if (wanted.test(name) && !has.has(name)) for (const one of some) ways.add(one);
if (ways.size) console.log(`^(?:${[...ways].map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, "\\$&").replace(/(\/|entity=)\d+/g, "$1\\d+")).join("|")})$`);' "$pages" "${1:-}"; }
walk() { # OUT TREE ONLY [LIKE]
  local db=pd_here_$(basename "$2" | tr -c 'a-z0-9\n' _) port
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db" -c "create database $db template pd_dcover owner premier" 2>/dev/null || { echo "the invented world cannot be copied now: pd_dcover is in use"; return 2; }
  port=$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')
  TOUR_TREE=$2 DB_DATABASE=$db SHOT_TOKENS=$S/tmp/design/tokens.json SHOT_DIR=$1 nice -n 5 node $T/tools/screens/tour-phone.mjs --serve=$port --says --go-on --workers=${WORKERS:-$(awk '/^MemAvailable/ {print ($2 > 6000000 ? 2 : 1)}' /proc/meminfo)} "--only=$3" ${4:+"--like=$4"} \
    --corners=ar-light-phone --as=owner --now=$(node -p 'require("/tmp/premier-v4/tmp/design/pairs/proof.json").now') > "$1/walk.log" 2>&1
  grep -E "looks at|faults|Error|gave up" "$1/walk.log" | tail -3 | cut -c1-200
  psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists $db"
}
cd "$T"
only=$(ways $H/before-phone/says)
# What is opened from another page is reached by walking that one anew, though it is kept.
[ -z "$only" ] || node -e 'const { readdirSync, readFileSync, rmSync } = require("fs"), { join } = require("path"), [, d, pattern] = process.argv; for (const f of readdirSync(d)) { if (!f.endsWith(".json")) continue; const { stop, name, address } = JSON.parse(readFileSync(join(d, f), "utf8")); if ([stop, name, address].some((one) => new RegExp(pattern).test(one ?? ""))) rmSync(join(d, f)); }' $H/before-phone/says "$only"
[ -z "$only" ] || { echo "the release before, which is kept:"; walk $H/before-phone $S/wt/before "$only"; }
only=$(ways); [ -n "$only" ] || { echo "set/ways-phone.json knows no page of that name in the release before"; exit 1; }
node -e 'const { readdirSync, readFileSync, rmSync } = require("fs"), { join } = require("path"), [, d, pattern] = process.argv; for (const f of readdirSync(d)) if (f.endsWith(".json") && new RegExp(pattern).test(JSON.parse(readFileSync(join(d, f), "utf8")).name ?? "")) rmSync(join(d, f));' "$H/$key/after-design-phone/$center/says" "$pages"
echo "the app of $key:"; walk "$H/$key/after-design-phone/$center" "$T" "$only" $H/before-phone
cd "$T" && AWAY=$H/$key TREE=$T node $S/tools/still.mjs "$center" "$pages" --phone; AWAY=$H/$key node $S/tools/writes.mjs "$center" "$pages" --phone
# A page that gave no answer has lost nothing and kept nothing: that is said, and not "0 pages, 0 whole".
node -e '
const { existsSync, readdirSync, readFileSync } = require("fs"), { join } = require("path"), [, pattern, ...folders] = process.argv, wanted = new RegExp(pattern);
const told = folders.map((folder) => new Set(existsSync(folder) ? readdirSync(folder).filter((f) => f.endsWith(".json")).map((f) => /"name":"([^"]+)"/.exec(readFileSync(join(folder, f), "utf8").slice(0, 2000))?.[1]) : []));
const names = Object.keys(JSON.parse(readFileSync("docs/design/handoff/set/ways-phone.json", "utf8"))).filter((name) => wanted.test(name));
const silent = [["the release before", told[0]], ["the app of today", told[1]]].map(([who, has]) => [who, names.filter((name) => !has.has(name))]).filter(([, some]) => some.length > 0);
for (const [who, some] of silent) console.log(`NO ANSWER from ${who}: ${some.join(" ")}. Nothing is known of these; the end of walk.log says why.`);
process.exit(silent.length > 0 ? 1 : 0);' "$pages" $H/before-phone/says "$H/$key/after-design-phone/$center/says"; silent=$?
echo "BOTH.SH HAS ENDED ($silent)"; exit $silent
