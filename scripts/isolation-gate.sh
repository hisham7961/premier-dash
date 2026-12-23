#!/usr/bin/env bash
#
# Run the tests that docs/V4_ISOLATION_MATRIX.md rests on, and nothing else.
#
# The matrix names them, so there is no second list to keep. A name that ran no test fails the gate
# as surely as a test that failed. Set DB_DATABASE to a database that may be emptied, as for any
# other run of the tests.

set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
matrix="$root/docs/V4_ISOLATION_MATRIX.md"
report="$(mktemp)"
trap 'rm -f "$report"' EXIT

cd "$root/backend"

server="$(grep -oE '[A-Za-z]+Test::[a-z_0-9]+' "$matrix" | sort -u)"
files="$(cut -d: -f1 <<<"$server" | sort -u | while read -r class; do find tests -name "$class.php"; done)"
names="$(awk -F '::' '{print $NF}' <<<"$server" | sort -u | paste -sd '|')"

# shellcheck disable=SC2086
php artisan test $files --filter "::($names)\\b" --log-junit "$report"

missing=0
while IFS= read -r test; do
  if ! grep -qE "name=\"${test##*::}[ \"]" "$report"; then
    echo "did not run: $test" >&2
    missing=1
  fi
done <<<"$server"

browser="$(grep -oE '[A-Za-z]+\.test\.mjs' "$matrix" | sort -u | while read -r file; do find resources/js -name "$file"; done)"
# shellcheck disable=SC2086
node --test $browser

[ "$missing" -eq 0 ] || exit 1
echo "$(wc -l <<<"$server") named server tests ran and passed, and $(wc -w <<<"$browser") files of the browser's."
