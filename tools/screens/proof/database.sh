#!/usr/bin/env bash
# The PostgreSQL of a proof, made quick: nothing in it outlives the machine it runs on.
#
#   DATABASE=<its container> tools/screens/proof/database.sh
set -euo pipefail
ask() { docker exec "$DATABASE" psql -qAtU postgres -c "$1"; }

for setting in 'fsync = off' 'full_page_writes = off' 'synchronous_commit = off' "shared_buffers = '1GB'" 'max_locks_per_transaction = 1024'; do ask "alter system set $setting"; done
docker restart "$DATABASE" > /dev/null
for _ in $(seq 1 60); do docker exec "$DATABASE" pg_isready -qU postgres && break; sleep 1; done
ask "create role premier login superuser password 'premier'"
