#!/bin/bash
# server-by-another-clock.sh 'YYYY-MM-DD HH:MM:SS' TESTS… : tests of the server as if it were then, in UTC, for the
# application and for its database alike. `… stop` ends the database.
#
# The pipeline's `inputs[clock]` moves the application alone. A test it names that holds here fails there only because
# the database still goes by the real day; one that does not hold here either rests on a day that will pass.
set -euo pipefail
HERE=$(cd "$(dirname "$0")/../../.." && pwd); D=${CLOCK_DIR:-/tmp/premier-v4/tmp/clock}; PORT=${CLOCK_PORT:-5433}
PG=$(ls -d /usr/lib/postgresql/*/bin | sort -V | tail -1)
as() { if [ "$(id -u)" = 0 ]; then su postgres -c "$1"; else bash -c "$1"; fi; }
as "$PG/pg_ctl -D $D/pg -m fast stop" >/dev/null 2>&1 || true
[ "$1" = stop ] && exit 0
AHEAD=$(( $(date -u -d "$1" +%s) - $(date +%s) )); shift
if [ ! -f "$D/pg/PG_VERSION" ]; then
  mkdir -p "$D/pg"; gcc -shared -fPIC -O2 -o "$D/ahead.so" "$HERE/tools/v5/lead/ahead.c" -ldl; chmod 755 "$D" "$D/ahead.so"
  if [ "$(id -u)" = 0 ]; then chown postgres:postgres "$D/pg"; fi
  chmod 700 "$D/pg"; as "$PG/initdb -D $D/pg -E UTF8 --locale=C.UTF-8 -A trust -U premier" >/dev/null
fi
as "env LD_PRELOAD=$D/ahead.so CLOCK_AHEAD=$AHEAD $PG/pg_ctl -D $D/pg -l $D/pg/log -w start \
  -o '-p $PORT -c listen_addresses=127.0.0.1 -c unix_socket_directories= -c fsync=off -c max_locks_per_transaction=512'" >/dev/null
psql -U premier -h 127.0.0.1 -p "$PORT" -d postgres -qAt -c 'select now()'
psql -U premier -h 127.0.0.1 -p "$PORT" -d postgres -qAt -c 'create database pd_clock' 2>/dev/null || true
for e in pg_trgm btree_gist; do psql -U premier -h 127.0.0.1 -p "$PORT" -d pd_clock -qAt -c "create extension if not exists $e" 2>/dev/null; done
cd "$HERE/backend"
LD_PRELOAD=$D/ahead.so CLOCK_AHEAD=$AHEAD DB_HOST=127.0.0.1 DB_PORT=$PORT DB_USERNAME=premier DB_PASSWORD=x DB_DATABASE=pd_clock \
  TEST_SCHEMA_KEPT=1 php vendor/bin/phpunit --no-progress --colors=never "$@"
