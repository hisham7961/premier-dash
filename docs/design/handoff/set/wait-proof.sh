# wait-proof.sh RUN...: ends as soon as one of the runs is completed
while :; do for r in "$@"; do s=$(gh api repos/hisham7961/premier-dash/actions/runs/$r --jq '"\(.status) \(.conclusion)"' 2>/dev/null); case "$s" in completed*) echo "$r $s"; exit 0;; esac; done; sleep 60; done
