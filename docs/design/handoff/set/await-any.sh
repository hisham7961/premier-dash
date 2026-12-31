#!/usr/bin/env bash
# await-any.sh WF…   like await.sh for several running workflows at once (their run ids, wf_…): comes back when one of their agents has handed in or broke,
#                    says which run and which number; what was heard before is kept in tmp/heard.tsv, so nothing between two calls is missed.
W=/root/.claude/projects/-home-user-premier-dash/707c21eb-95f2-5815-97a8-cfbd7515a67f/subagents/workflows; K=/tmp/premier-v4/tmp/heard.tsv; touch $K
count() { grep -cE '"type":"(result|error|failed)"' "$W/$1/journal.jsonl" 2>/dev/null || true; }
known() { awk -v r="$1" '$1==r{n=$2} END{print n+0}' $K; }
while :; do for r in "$@"; do n=$(count "$r"); k=$(known "$r"); if [ "${n:-0}" -gt "$k" ]; then echo "$r: $((n-k)) new after $k"; echo "$r $n" >> $K; LONG=${LONG:-600} python3 /tmp/premier-v4/tools/heard.py "$W/$r" --since "$k"; exit 0; fi; done; sleep 20; done
