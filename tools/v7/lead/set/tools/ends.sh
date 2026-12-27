#!/usr/bin/env bash
# ends.sh COPY — the gates gates.sh leaves out, over a copy made by snap.sh: M0 with the chain of migrations from
# nothing, the chain taken back to the release before and run again, and the part of M9 for the server and the web.
# The part of M9 for the phone and M10 are the jobs of the workflow. Each leaves its output in $S/bg/gate-NAME.log and
# one line in $S/bg/ends.
set -uo pipefail
S=/tmp/premier-v4
COPY=${1:?ends.sh COPY}
ROOT=$S/wt/$COPY
SHA=$(git -C "$ROOT" rev-parse --short=8 HEAD)
DAY=$(date +%F)
cd "$ROOT/backend" || exit 1
: > "$S/bg/ends"

gate() { local files=() name; for name in "$@"; do files+=("$(find tests -name "${name}Test.php")"); done; vendor/bin/phpunit --no-progress --colors=never "${files[@]}"; }
says() { echo "| $1 | \`$SHA\` | $DAY | $2" >> "$S/bg/ends"; tail -1 "$S/bg/ends"; }

export DB_DATABASE=pd_chain
psql -h 127.0.0.1 -U postgres -qc "drop database if exists pd_chain with (force)" -c "create database pd_chain owner premier" || exit 1
{
  php artisan migrate:fresh --force; echo "fresh: exit $?"
  before=$(git -C "$ROOT" ls-tree --name-only d61d8c7 backend/database/migrations/ | grep -c '\.php$')
  all=$(find database/migrations -name '*.php' | wc -l)
  echo "back over $((all - before)) of $all"
  php artisan migrate:rollback --force --step=$((all - before)); echo "back: exit $?"
  psql -h 127.0.0.1 -U postgres -d pd_chain -Atc "select 'left: '||count(*) from migrations"
  php artisan migrate --force; echo "again: exit $?"
  psql -h 127.0.0.1 -U postgres -d pd_chain -Atc "select 'run: '||count(*) from migrations"
} > "$S/bg/gate-chain.log" 2>&1
says "M10, migrations back and forth" "$(grep -E '^(fresh|back|left|again|run)' "$S/bg/gate-chain.log" | paste -sd';')"
psql -h 127.0.0.1 -U postgres -qc "drop database if exists pd_chain with (force)"

export DB_DATABASE=pd_$COPY
{ php artisan migrate:fresh --force && gate ReuseInventory ReleaseBefore ReleaseBeforeAnswers; } > "$S/bg/gate-M0.log" 2>&1
says M0 "exit $?; $(grep -E '^OK|^Tests:' "$S/bg/gate-M0.log" | tail -1)"

{ gate RecordPages LegalSearch GuardrailGate GuardrailPolicy CapabilitySwitch; } > "$S/bg/gate-M9.log" 2>&1
says "M9, server" "exit $?; $(grep -E '^OK|^Tests:' "$S/bg/gate-M9.log" | tail -1)"
npm test > "$S/bg/gate-M9-web.log" 2>&1
says "M9, web" "exit $?; $(grep -E '^. (tests|pass|fail|skipped) ' "$S/bg/gate-M9-web.log" | cut -c3- | paste -sd,)"
npm run build > "$S/bg/gate-M9-build.log" 2>&1
says "M9, build" "exit $?"
