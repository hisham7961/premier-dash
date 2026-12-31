#!/usr/bin/env bash
# again.sh CMD… — whatever may take longer than four minutes goes through here (`proof.sh`, `loud.sh` and `near-phone.py` do it of themselves).
# A worker's context is kept for five minutes. Whoever waits longer than that for one command pays for all of it anew, at twelve times the price of
# reading it again; a tenth of everything the workers cost went there. So this answers after four minutes, done or not: what is not done goes on,
# and `again.sh NUMBER` waits for it four minutes more. The end of the command is the end of this; 76 says that it goes on.
S=/tmp/premier-v4; A=$S/tmp/machine/again; mkdir -p "$A"
# --asked PID: whether PID is the command a worker gave, and no script that wants the whole answer of what it calls.
if [ "${1:-}" = --asked ]; then
  [ -z "${INSIDE_AGAIN:-}" ] || exit 1
  mapfile -d '' -n 2 by < "/proc/$2/cmdline" 2>/dev/null || exit 1
  [ "${by[1]:-}" = -c ] || [ "$(basename "${by[0]:-}")" = timeout ]; exit
fi
if [[ ${1:-} =~ ^[0-9]+$ ]] && [ -f "$A/$1.log" ]; then n=$1
else
  n=$(date +%s)$((RANDOM % 900 + 100)); : > "$A/$n.log"; printf '%s\n' "$*" > "$A/$n.what"
  INSIDE_AGAIN=1 setsid bash -c 'log=$1; shift; "$@" > "$log.log" 2>&1; echo $? > "$log.now"; mv "$log.now" "$log.end"' _ "$A/$n" "$@" < /dev/null > /dev/null 2>&1 &
  find "$A" -type f -mmin +600 -delete 2>/dev/null
fi
for _ in $(seq 1 "${MOST:-470}"); do [ -f "$A/$n.end" ] && break; sleep 0.5; done
ended=$(cat "$A/$n.end" 2>/dev/null); told=$(cat "$A/$n.told" 2>/dev/null || echo 0); long=$(stat -c %s "$A/$n.log")
tail -c "+$((told + 1))" "$A/$n.log" | head -c "$((long - told))"; echo "$long" > "$A/$n.told"
[ -n "$ended" ] && exit "$ended"
echo "STILL AT IT: whether anything failed, or all tests passed, is not known yet ([E], error, Some tests: none of it says so yet). It goes on by itself. \`bash $S/tools/again.sh $n\` waits for it four minutes more; do not ask for the same a second time."
exit 76
