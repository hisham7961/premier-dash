#!/usr/bin/env bash
# lane.sh NAME 'WHAT IT IS' LANES KEY…   writes the workflow of one lane (pieces one after another) into the scratchpad as w-NAME.js, called design-lane-NAME
# The scratchpad is the folder of the session that leads here; machine.sh writes its name into /tmp/premier-v4/scratchpad.
out=$(cat /tmp/premier-v4/scratchpad)/w-$1.js; name=$1; what=$2; lanes=$3; shift 3
python3 /tmp/premier-v4/tools/wave.py "$out" "$lanes" "$@" || exit 1
N=$name W=$what python3 - "$out" <<'P'
import os, sys
p = sys.argv[1]; s = open(p).read()
a, b = "name: 'design-wave'", "description: 'Pieces of the redesign of Premier Dash, several beside each other: each built"
assert s.count(a) == 1 and s.count(b) == 1
s = s.replace(a, f"name: 'design-lane-{os.environ['N']}'").replace(b, f"description: '{os.environ['W']} of Premier Dash, one piece after another: each built")
open(p, 'w').write(s)
P
node --input-type=module --check < <(sed 's/^export const meta/const meta/; s/^return /await /' "$out") 2>&1 | grep -v "Illegal return" | head -3
