#!/usr/bin/env bash
# machine.sh [KEY…] — an empty cloud machine is made able to go on with the redesign: packages, the server's and the app's tools, the folder /tmp/premier-v4 with its scripts,
# the design branch in wt/design, the invented world, the release before on port 8400 (web and app), and a tree for each KEY. About a quarter of an hour, all by itself:
#   SCRATCH=<the scratchpad of this session> setsid nohup bash docs/design/handoff/set/machine.sh mw0 mb0 > /tmp/machine.log 2>&1 &
# Safe to run again: what stands is left alone. It writes /tmp/premier-v4/tmp/machine/up.log as it goes, each part its own log in tmp/machine/up/, and READY or NOT READY at the end.
# Two things only whoever leads there can give, and it asks for them at the end where they are missing: attribution.txt (the lines a commit of that session ends with) and
# private-words.txt (words that must never be in this public repository, one to a line).
# The world is taken from the pipeline, which keeps it (`only=proof pages=world` hands it out for seven days); until it comes it is being made here as well, and what is there first is used.
set -uo pipefail
REPO=$(cd "$(dirname "$0")/../../../.." && pwd); S=/tmp/premier-v4; R=repos/hisham7961/premier-dash; REF=claude/optimistic-ramanujan-uwm3kg; P="psql -U postgres -h 127.0.0.1 -qAt"
[ "$REPO" = /home/user/premier-dash ] || [ -e /home/user/premier-dash ] || { mkdir -p /home/user && ln -s "$REPO" /home/user/premier-dash; }
export PATH=/opt/flutter/bin:$PATH DEBIAN_FRONTEND=noninteractive
mkdir -p $S/{wt,tmp,rows,left,reports,world} $S/tmp/design/{pieces,notes,pairs,away,letters} $S/tmp/machine/{loud,tests/read,notes,told,up} $S/tmp/{wave,word,checks,shots,phone,routes,turns,vite}
L=$S/tmp/machine/up; say() { printf '%s  %s\n' "$(date -u +%T)" "$*" | tee -a $S/tmp/machine/up.log; }
part() { local n=$1; shift; ( "$@" > $L/$n.log 2>&1; e=$?; echo $e > $L/$n.end; [ $e = 0 ] && say "$n: done" || say "$n: ENDED WITH $e, see $L/$n.log" ) & }
stood() { while :; do for n in "$@"; do [ -f $L/$n.end ] || { sleep 2; continue 2; }; done; break; done; for n in "$@"; do [ "$(cat $L/$n.end)" = 0 ] || return 1; done; }
rm -f $L/*.end; cd "$REPO"

tools() {
  [ -f $S/tools/mkwt.sh ] || cp -r tools/v7/lead/set/tools tools/v7/lead/set/bg $S/
  cp -r docs/design/handoff/set/. $S/tools/; chmod +x $S/tools/*.sh; cp docs/design/handoff/set/guards*.txt $S/tmp/
  [ -z "${SCRATCH:-}" ] || echo "$SCRATCH" > $S/scratchpad
  git config gc.auto 0; git config maintenance.auto false
  # The scanner of secrets, the one the pipeline uses.
  [ -x $S/tools/gitleaks ] && return 0
  local d; d=$(mktemp -d) && cd "$d" && curl -fsSL -o g.tgz https://github.com/gitleaks/gitleaks/releases/download/v8.30.0/gitleaks_8.30.0_linux_x64.tar.gz \
    && curl -fsSL -o sums.txt https://github.com/gitleaks/gitleaks/releases/download/v8.30.0/gitleaks_8.30.0_checksums.txt && grep linux_x64.tar.gz sums.txt | sed 's/  .*/  g.tgz/' | sha256sum -c && tar -xzf g.tgz gitleaks && install -m 755 gitleaks $S/tools/gitleaks
}
swap() { bash $S/tools/swap.sh; bash $S/tools/swap.sh 6 swap2; true; }
past() {
  [ "$(git rev-parse --is-shallow-repository)" = false ] || git fetch -q --unshallow origin
  git fetch -q origin "+refs/heads/$REF:refs/remotes/origin/$REF"
  local before; before=$(grep -m1 -oE 'BEFORE: [0-9a-f]{40}' .github/workflows/ci.yml | cut -d' ' -f2); git cat-file -e "$before^{commit}" 2>/dev/null || git fetch -q origin "$before"
  git rev-parse -q --verify claude/premier-design-system > /dev/null || git branch claude/premier-design-system "refs/remotes/origin/$REF"
  [ -e $S/wt/design ] || git worktree add -q $S/wt/design claude/premier-design-system
  [ -e $S/wt/before ] || git worktree add -q --detach $S/wt/before "$before"
  for f in BRIEF COMMON JUDGE LEFT START WAVE; do ln -sfn ../../wt/design/docs/design/handoff/$f.md $S/tmp/design/$f.md; done
  cp $S/wt/design/docs/design/handoff/pieces/*.md $S/tmp/design/pieces/; cp $S/wt/design/docs/design/handoff/notes/*.md $S/tmp/design/notes/
}
packages() {
  bash tools/v4/lead/setup.sh || return 1
  # Nothing in this database outlives the machine, so it need not wait for the disk.
  $P -c "alter system set fsync = off" -c "alter system set full_page_writes = off" -c "alter system set synchronous_commit = off" -c "select pg_reload_conf()"
}
# The newest world that the pipeline handed out.
take() {
  local id; id=$(gh api "$R/actions/artifacts?name=world&per_page=20" --jq "[.artifacts[]|select(.expired|not)|select(.workflow_run.head_branch==\"$REF\")]|sort_by(.created_at)|last|.id // empty" 2>/dev/null)
  [ -n "$id" ] && gh api "$R/actions/artifacts/$id/zip" > $S/tmp/world.zip && rm -rf $S/tmp/world.new && mkdir -p $S/tmp/world.new && python3 -I - $S/tmp/world.zip $S/tmp/world.new <<'P' || return 1
import os, sys, zipfile
z, d = sys.argv[1:]
with zipfile.ZipFile(z) as f:
    for i in f.infolist():
        if not os.path.realpath(os.path.join(d, i.filename)).startswith(os.path.realpath(d) + os.sep): raise SystemExit('a name that leads out: ' + i.filename)
    f.extractall(d)
P
  [ -s $S/tmp/world.new/now ] && [ -s $S/tmp/world.new/world.dump ] && [ -s $S/tmp/world.new/key ] && [ -s $S/tmp/world.new/tokens.json ]
}
world() {
  stood packages past || return 1
  if [ -s $S/world/now ] && $P -d pd_world -c 'select 1 from users limit 1' > /dev/null 2>&1; then echo "the world stands"; return 0; fi
  local making=
  if ! take; then
    echo "the pipeline has none to hand out: asked for one, and it is being made here meanwhile"
    gh api -X POST $R/actions/workflows/ci.yml/dispatches -f ref=$REF -f 'inputs[only]=proof' -f 'inputs[pages]=world'
    BRANCH=claude/premier-design-system bash $S/tools/mkwt.sh mkworld > /dev/null && $P -c 'drop database if exists pd_world with (force)'
    (cd $S/wt/mkworld && rm -rf $S/world/* && DATABASE=here PATH=$S/tools/shims:$PATH exec setsid bash tools/screens/proof/world.sh $S/world > $L/world-made.log 2>&1) & making=$!
    while kill -0 $making 2>/dev/null; do sleep 45; if take; then pkill -s "$(ps -o sid= -p $making | tr -d ' ')" 2>/dev/null; sleep 2; making=; break; fi; done
  fi
  if [ -s $S/tmp/world.new/now ] && [ -z "$making" ]; then
    rm -rf $S/world/*; cp $S/tmp/world.new/* $S/world/
    $P -c 'drop database if exists pd_world with (force)' -c 'create database pd_world owner premier'
    pg_restore -U postgres -h 127.0.0.1 -j 4 -d pd_world $S/world/world.dump
  fi
  [ -s $S/world/now ] || return 1
  # Every tree is given this file, so every server closes and opens with the key of the world.
  sed -i "s|^APP_KEY=.*|$(cat $S/world/key)|" "$REPO/backend/.env"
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

say "begun, on $(nproc) processors with $(free -g | awk '/Mem/{print $2}') GB"
part tools tools; stood tools; part swap swap; part past past; part packages packages; part world world; part before before
stood world before || { say "NOT READY: $(grep -L '^0$' $L/*.end | xargs -n1 basename | tr '\n' ' ')"; exit 1; }
(cd $S && bash tools/after-world.sh) > $L/after-world.log 2>&1 && say "the databases of the trees and of the proofs stand" || { say "NOT READY: $L/after-world.log"; exit 1; }
part last bash $S/tools/before.sh
for k in "$@"; do bash $S/tools/mkdesign.sh $k >> $L/trees.log 2>&1 && say "wt/$k: $(tail -1 $L/trees.log | cut -c1-140)" || say "wt/$k: NOT MADE, see $L/trees.log"; done
stood last; tail -3 $L/last.log
[ -s $S/attribution.txt ] || say "STILL WANTED: $S/attribution.txt, the lines a commit of this session ends with"
[ -s $S/private-words.txt ] || say "STILL WANTED: $S/private-words.txt, the words that must never be in the public repository, one to a line"
[ -s $S/scratchpad ] || say "STILL WANTED: $S/scratchpad, the name of the folder the lanes are written into"
say READY
