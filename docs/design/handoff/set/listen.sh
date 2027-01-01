#!/usr/bin/env bash
# listen.sh [--not=KEY,… --most=MIN] wf_…   begins whole.py again where it has ended, then waits as await-lead.py does: for the lead, in the background, again each time it ends.
S=/tmp/premier-v4; cd $S || exit 1
if ! pgrep -f tools/whole.py > /dev/null; then rm -f tmp/machine/whole.out; setsid nohup python3 tools/whole.py > tmp/machine/whole.out 2>&1 < /dev/null & sleep 1; fi
# Each time it begins, what ended runs of tests left behind is cleared away: the disk was full of it on 1 January.
(setsid nohup bash tools/clean-tmp.sh > tmp/machine/clean.log 2>&1 < /dev/null &)
exec python3 tools/await-lead.py --also=$S/tmp/machine/whole.out "$@"
