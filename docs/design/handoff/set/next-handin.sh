#!/bin/bash
# next-handin.sh wf_… …   waits until one of these lanes gets its NEXT hand-in and says which: then the lane is stopped, its script lengthened, and it goes on.
B=/root/.claude/projects/-home-user-premier-dash/707c21eb-95f2-5815-97a8-cfbd7515a67f/subagents/workflows
declare -A had; for r in "$@"; do had[$r]=$(grep -c '"type":"result"' "$B/$r/journal.jsonl"); done
for _ in $(seq 1400); do for r in "$@"; do now=$(grep -c '"type":"result"' "$B/$r/journal.jsonl"); [ "$now" -gt "${had[$r]}" ] && { echo "$(date -u +%T) $r has its next hand-in ($now)"; exit 0; }; done; sleep 5; done
echo "nothing in two hours"
