#!/usr/bin/env bash
# tour2.sh OUT old|new : /statistics as the last step of the proof walks it, with the tour of the head or with mine
S=/tmp/claude-0/s/381345764997/scratchpad; out=$S/why/$1; rm -rf "$out"; mkdir -p "$out"
tree=/tmp/premier-v4/wt/lead; [ "$2" = old ] && { rm -rf $S/why/oldtree; mkdir -p $S/why/oldtree; cp -r $tree/tools $S/why/oldtree/; mkdir -p $S/why/oldtree/docs; cp -r $tree/docs/design $S/why/oldtree/docs/; ln -sfn $tree/backend $S/why/oldtree/backend; git -C $tree show HEAD:tools/screens/tour/opening.mjs > $S/why/oldtree/tools/screens/tour/opening.mjs; tree=$S/why/oldtree; }
cd $tree && DB_DATABASE=pd_lead SHOT_BASE=http://127.0.0.1:8590 SHOT_TOKENS=/tmp/premier-v4/tmp/design/tokens.json SHOT_DIR=$out nice -n 5 node tools/screens/tour.mjs --says --press --judged --only='^/statistics$' --corners=en-light-desktop --as=owner --workers=1 --now=2026-12-30T06:00:00Z > $out/log 2>&1
