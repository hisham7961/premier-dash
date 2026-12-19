#!/usr/bin/env bash
#
# The benchmark harness measures what it says it measures, whatever order the cases run in.
#
# `ResolveCompanyContext` stores a company selection whenever a request names one, so until this
# was fixed the harness measured its own residue: the four `scope:` cases rewrote
# `user_preferences` mid-run and every silent case after them was answered at whatever they had
# left behind. Two passes over the same case list in opposite orders therefore measured two
# different things, and nothing in the output said so — the table was headed as four companies
# over two connections while most of its rows were narrower than that.
#
# This runs the same handful of cases twice, the second time back to front — so the `scope:` cases
# run before the silent ones rather than after them — and compares the scope each case was
# answered at. `--filter` keeps the declared order whatever order its own list is written in,
# which is why the harness takes a `--reverse` of its own. It does not compare times: a
# benchmark's timings move with the machine and are not the property under test here. What must
# hold is that a case's scope does not depend on what ran before it.
#
# Usage:  bash tools/bench/scope-selfcheck.sh [output-directory]
#
# Needs the benchmark dataset:  php tools/bench/dataset.php --database=premier_bench
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OUT="${1:-${ROOT}/storage/bench}"
DB="${PREMIER_BENCH_DATABASE:-premier_bench}"

mkdir -p "$OUT"
cd "$ROOT" || exit 1

# Few runs and few cases: the question is which scope each case was answered at, and one run
# answers that as well as fifty. The list deliberately mixes a narrow `scope:` case with silent
# cases on either side of it, because the silent ones are what used to inherit the narrow scope.
CASES='dashboard (month),scope: one company,sales (year),scope: every company,finance (year)'

echo "===== pass A: the case list in its declared order ====="
php tools/bench/api.php --database="$DB" --runs=3 --filter="$CASES" --json="$OUT/scope-a.json"
A=$?

echo
echo "===== pass B: the same cases, back to front ====="
php tools/bench/api.php --database="$DB" --runs=3 --filter="$CASES" --reverse --json="$OUT/scope-b.json"
B=$?

echo
if [ "$A" -eq 1 ] || [ "$B" -eq 1 ]; then
    echo "A case failed outright. Fix that before reading the comparison below."
fi

python3 - "$OUT/scope-a.json" "$OUT/scope-b.json" <<'PY'
import json
import sys

a = json.load(open(sys.argv[1]))['results']
b = json.load(open(sys.argv[2]))['results']

shared = sorted(set(a) & set(b))
if not shared:
    print('No case was measured in both passes — nothing to compare.')
    raise SystemExit(1)

bad = []
for case in shared:
    for field in ('scope_asked', 'scope_resolved'):
        if a[case].get(field) != b[case].get(field):
            bad.append(f'{case}: {field} {a[case].get(field)!r} in A, {b[case].get(field)!r} in B')

for case in shared:
    print(f'  {case:<30} asked={a[case].get("scope_asked")!r} resolved={a[case].get("scope_resolved")!r}')

if bad:
    print(f'\n{len(bad)} case(s) measured a different scope depending on what ran before them:')
    for line in bad:
        print(f'  {line}')
    raise SystemExit(1)

print(f'\n{len(shared)} cases, same scope in both orders.')
PY
