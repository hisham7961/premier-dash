#!/usr/bin/env bash
# gates.sh COPY [MILESTONE…] — the gate of each milestone, as docs/IMPLEMENTATION_TRACKER.md 10.2 has it, over a copy made
# by snap.sh, one after the other. Each leaves its whole output in $S/bg/gate-NAME.log and one line of the table of
# 10.3 in $S/bg/gates. Without names it runs M1 to M8 and the five decisions: M0, M9 and M10 have commands of their own.
set -uo pipefail
S=/tmp/premier-v4
COPY=${1:?gates.sh COPY [MILESTONE…]}
shift
ROOT=$S/wt/$COPY
TABLE=$ROOT/docs/IMPLEMENTATION_TRACKER.md
SHA=$(git -C "$ROOT" rev-parse --short=8 HEAD)
[ $# -gt 0 ] || set -- M1 M2 M3 M4 M5 M6 M7 M8 Decisions
cd "$ROOT/backend" || exit 1
export DB_DATABASE=pd_$COPY
: > "$S/bg/gates.part"

for gate in "$@"; do
  names=$(grep -m1 "^| $gate | \`gate " "$TABLE" | sed -E 's/^\| [^|]+ \| `gate ([A-Za-z ]+).*/\1/')
  [ -n "$names" ] || { echo "no gate is called $gate" >&2; exit 1; }
  files=()

  for name in $names; do
    file=$(find tests -name "${name}Test.php")
    [ -n "$file" ] || { echo "$gate: no test is called ${name}Test" >&2; exit 1; }
    files+=("$file")
  done

  log=$S/bg/gate-$gate.log
  timeout 3000 vendor/bin/phpunit --no-progress --colors=never "${files[@]}" > "$log" 2>&1
  python3 - "$gate" "$SHA" "$log" "$?" "${#files[@]}" >> "$S/bg/gates.part" <<'PY'
import datetime, re, sys

gate, sha, log, code, files = sys.argv[1:]
said = open(log, encoding='utf-8', errors='replace').read()
clean = re.search(r'^OK \((\d+) tests?, ([\d,]+) assertions?\)', said, re.M)
counts = dict(re.findall(r'(Tests|Assertions|Errors|Failures|Skipped|Incomplete): (\d+)', said.rsplit('Tests:', 1)[-1] and 'Tests:' + said.rsplit('Tests:', 1)[-1]))
tests = int(clean[1]) if clean else int(counts.get('Tests', 0))
failed = 0 if clean else int(counts.get('Errors', 0)) + int(counts.get('Failures', 0))
skipped = 0 if clean else int(counts.get('Skipped', 0)) + int(counts.get('Incomplete', 0))
# A run that ended in another way than with a count is not a green one, whatever it printed.
failed = failed or ('did not end' if code != '0' or tests == 0 else 0)
passed = tests - skipped - (failed if isinstance(failed, int) else 0)
print(f'| {gate} | `{sha}` | {datetime.date.today()} | {passed} | {failed} | {skipped} | {files} classes of the server, exit {code} |')
PY
  tail -1 "$S/bg/gates.part"
done
mv "$S/bg/gates.part" "$S/bg/gates"
