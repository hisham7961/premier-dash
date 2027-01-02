#!/usr/bin/env bash
# machine.sh [KEY…] — an empty cloud machine is made able to go on with the redesign: packages, the server's and the app's tools, the folder /tmp/premier-v4 with its scripts,
# the design branch in wt/design, the invented world, the release before on port 8400 (web and app), and a tree for each KEY. About three quarters of an hour, all by itself,
# most of it the world: everything else stands after five minutes, and the trees can be read and written in meanwhile:
#   SCRATCH=<the scratchpad of this session> setsid nohup bash docs/design/handoff/set/machine.sh mw0 mb0 > /tmp/machine.log 2>&1 &
# After NOT READY it is run again, and what stands is left alone. Once it has said READY it refuses (wake.sh is for a machine that rested): it would lay these scripts over mended ones and make the
# databases anew under whoever works on them; AGAIN=1 does it all the same. It writes /tmp/premier-v4/tmp/machine/up.log as it goes, each part its own log in tmp/machine/up/, and READY or NOT READY at the end.
# Two things only whoever leads there can give, and it asks for them at the end where they are missing: attribution.txt (the lines a commit of that session ends with) and
# private-words.txt (words that must never be in this public repository, one to a line).
# The world is made on every machine anew. The pipeline keeps one for itself and hands it to nobody: a guard of the repository holds that nothing leaves it but pictures and what was read.
set -uo pipefail
REPO=$(cd "$(dirname "$0")/../../../.." && pwd); S=/tmp/premier-v4; R=repos/hisham7961/premier-dash; REF=claude/optimistic-ramanujan-uwm3kg; P="psql -U postgres -h 127.0.0.1 -qAt"
[ "$REPO" = /home/user/premier-dash ] || [ -e /home/user/premier-dash ] || { mkdir -p /home/user && ln -s "$REPO" /home/user/premier-dash; }
export PATH=/opt/flutter/bin:$PATH DEBIAN_FRONTEND=noninteractive
mkdir -p $S/{wt,tmp,rows,left,reports,world} $S/tmp/design/{pieces,notes,pairs,away,letters} $S/tmp/machine/{loud,tests/read,notes,told,up} $S/tmp/{wave,word,checks,shots,phone,routes,turns,vite,left}
L=$S/tmp/machine/up; say() { printf '%s  %s\n' "$(date -u +%T)" "$*" | tee -a $S/tmp/machine/up.log; }
part() { local n=$1; shift; ( "$@" > $L/$n.log 2>&1; e=$?; echo $e > $L/$n.end; [ $e = 0 ] && say "$n: done" || say "$n: ENDED WITH $e, see $L/$n.log" ) & }
stood() { local n; while :; do for n in "$@"; do [ -f $L/$n.end ] || { sleep 2; continue 2; }; done; break; done; for n in "$@"; do [ "$(cat $L/$n.end)" = 0 ] || return 1; done; }
if [ -z "${AGAIN:-}" ] && [[ "$(tail -1 $S/tmp/machine/up.log 2> /dev/null)" =~ ^[0-9:]+\ \ READY$ ]]; then echo "This machine has said READY: bash $S/tools/wake.sh starts its programs again. AGAIN=1 makes all of it anew, the databases with it."; exit 1; fi
rm -f $L/*.end; cd "$REPO"
KEYS=("$@")

tools() {
  [ -f $S/tools/mkwt.sh ] || cp -r tools/v7/lead/set/tools tools/v7/lead/set/bg $S/
  cp -r docs/design/handoff/set/. $S/tools/; chmod +x $S/tools/*.sh; cp docs/design/handoff/set/guards*.txt $S/tmp/
  [ -z "${SCRATCH:-}" ] || echo "$SCRATCH" > $S/scratchpad
  git config gc.auto 0; git config maintenance.auto false
  # The scanner of secrets, the one the pipeline uses.
  bash $S/tools/gitleaks.sh
}
swap() { bash $S/tools/swap.sh; bash $S/tools/swap.sh 6 swap2; true; }
past() {
  [ "$(git rev-parse --is-shallow-repository)" = false ] || git fetch -q --unshallow origin
  git fetch -q origin "+refs/heads/$REF:refs/remotes/origin/$REF"
  local before; before=$(grep -m1 -oE 'BEFORE: [0-9a-f]{40}' .github/workflows/ci.yml | cut -d' ' -f2); git cat-file -e "$before^{commit}" 2>/dev/null || git fetch -q origin "$before"
  git rev-parse -q --verify claude/premier-design-system > /dev/null || git branch claude/premier-design-system "refs/remotes/origin/$REF"
  [ -e $S/wt/design ] || git worktree add -q $S/wt/design claude/premier-design-system
  [ -e $S/wt/before ] || git worktree add -q --detach $S/wt/before "$before"
  for f in BRIEF COMMON JUDGE LEFT READING START WAVE; do ln -sfn ../../wt/design/docs/design/handoff/$f.md $S/tmp/design/$f.md; done
  cp $S/wt/design/docs/design/handoff/set/lead/addresses-all.txt $S/tmp/design/addresses.txt
  cp $S/wt/design/docs/design/handoff/pieces/*.md $S/tmp/design/pieces/; cp $S/wt/design/docs/design/handoff/notes/*.md $S/tmp/design/notes/
}
packages() {
  bash tools/v4/lead/setup.sh || return 1
  # Nothing in this database outlives the machine, so it need not wait for the disk.
  $P -c "alter system set fsync = off" -c "alter system set full_page_writes = off" -c "alter system set synchronous_commit = off" -c "select pg_reload_conf()"
}
# From nothing, as its recipe says, in a tree of its own.
world() {
  stood packages past || return 1
  if [ -s $S/world/now ] && $P -d pd_world -c 'select 1 from users limit 1' > /dev/null 2>&1; then echo "the world stands"; else
    [ -e $S/wt/mkworld ] || BRANCH=claude/premier-design-system bash $S/tools/mkwt.sh mkworld > /dev/null || return 1
    rm -rf $S/world/*; $P -c 'drop database if exists pd_world with (force)'
    (cd $S/wt/mkworld && DATABASE=here PATH=$S/tools/shims:$PATH bash tools/screens/proof/world.sh $S/world) || return 1
  fi
  [ -s $S/world/now ] || return 1
  # Every tree is given this file, so every server closes and opens with the key of the world.
  sed -i "s|^APP_KEY=.*|$(cat $S/world/key)|" "$REPO/backend/.env"; for k in "${KEYS[@]}"; do [ -f $S/wt/$k/backend/.env ] && sed -i "s|^APP_KEY=.*|$(cat $S/world/key)|" $S/wt/$k/backend/.env; done; true
}
before() {
  stood packages past || return 1
  bash $S/tools/finish-tree.sh design && bash $S/tools/finish-tree.sh before || return 1
  ln -sfn /opt/node-tools/node_modules $S/wt/design/node_modules
  (cd $S/wt/design/mobile && flutter pub get --offline > /dev/null 2>&1); (cd $S/wt/before/mobile && flutter pub get > /dev/null 2>&1)
  # The release before has packages of its own.
  cd $S/wt/before/backend && [ -f public/build/manifest.json ] && return 0
  [ -L node_modules ] && rm node_modules; npm ci --no-audit --no-fund --silent && npm run build > /dev/null
}

# The trees of the pieces, without the world: whoever builds can read and write in them already.
trees() {
  stood packages past before || return 1
  for k in "${KEYS[@]}"; do [ -e $S/wt/$k ] || { BRANCH=claude/premier-design-system bash $S/tools/mkwt.sh $k > /dev/null && ln -sfn /opt/node-tools/node_modules $S/wt/$k/node_modules && (cd $S/wt/$k/mobile && flutter pub get --offline > /dev/null 2>&1) && say "wt/$k: stands, without its world yet"; } || return 1; done
}

say "begun, on $(nproc) processors with $(free -g | awk '/Mem/{print $2}') GB"
part tools tools; stood tools; part swap swap; part past past; part packages packages; part before before; part trees trees; part world world
stood world before trees || { say "NOT READY: $(grep -L '^0$' $L/*.end | xargs -n1 basename | tr '\n' ' ')"; exit 1; }
(cd $S && bash tools/after-world.sh) > $L/after-world.log 2>&1 && say "the databases of the trees and of the proofs stand" || { say "NOT READY: $L/after-world.log"; exit 1; }
part last bash $S/tools/before.sh
# What of a tree waits for the world: its database and the files beside it.
for k in "$@"; do $P -d pd_$k -c 'select 1 from users limit 1' 2>/dev/null | grep -q 1 && continue; $P -c "drop database if exists pd_$k with (force)" -c "create database pd_$k template pd_dcover owner premier" && mkdir -p $S/wt/$k/backend/storage/app && tar -xzf $S/world/files.tgz -C $S/wt/$k/backend/storage/app && say "wt/$k: has its world" || say "wt/$k: HAS NO WORLD"; done
stood last; tail -3 $L/last.log
# near.mjs runs the tests that take in what was changed: which these are it knows from one run of all of them (some minutes, and what fails there fails on the branch as well).
(cd $S/wt/design/backend && node --test --test-concurrency=4 --import $S/tools/near-read.mjs "resources/js/**/*.test.mjs") > $L/near.log 2>&1; say "near.mjs knows $(ls $S/tmp/machine/tests/read | wc -l) tests of the web, $(grep -E '^(# |ℹ )fail ' $L/near.log | tail -1 | tr -dc 0-9) failed ($L/near.log)"
python3 -c 'import PIL' 2> /dev/null || apt-get install -y -qq python3-pil > /dev/null 2>&1 || say "STILL WANTED: python3-pil, for the sheets of pictures"
[ -d /opt/node22/lib/node_modules/playwright ] || say "STILL WANTED: playwright in /opt/node22/lib/node_modules, every picture of the web needs it"
[ -s $S/attribution.txt ] || say "STILL WANTED: $S/attribution.txt, the lines a commit of this session ends with"
[ -s $S/private-words.txt ] || say "STILL WANTED: $S/private-words.txt, the words that must never be in the public repository, one to a line"
[ -x $S/tools/gitleaks ] || say "STILL WANTED: $S/tools/gitleaks, the scanner of secrets: dship.sh sends nothing without it ($L/tools.log says why it did not come)"
[ -s $S/scratchpad ] || say "STILL WANTED: $S/scratchpad, the name of the folder the lanes are written into"
say READY
