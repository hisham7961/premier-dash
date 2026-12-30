#!/usr/bin/env bash
# The invented world behind an address that a telephone on this machine reaches: its database, somebody who can sign in, and the server.
#
#   tools/screens/device/server.sh WORLD HOME [PORT]
#
# WORLD is the folder that `tools/screens/proof/world.sh` wrote, HOME takes the database, what the server says and `who.json`: the name
# and the word to sign in with, made up here and good for this machine alone. The programs of PostgreSQL 16 and Redis are to be on the
# path. The tree was made ready by `tools/screens/proof/tree.sh`.
set -euo pipefail
world=$(cd "$1" && pwd); mkdir -p "$2"; home=$(cd "$2" && pwd); port=${3:-8400}
root=$(cd "$(dirname "$0")/../../.." && pwd)

initdb -D "$home/pg" -U postgres -A trust --encoding=UTF8 --locale=C > "$home/initdb.log"
pg_ctl -D "$home/pg" -l "$home/pg.log" -w -o "-c listen_addresses=127.0.0.1 -c unix_socket_directories= -c fsync=off -c full_page_writes=off -c synchronous_commit=off -c shared_buffers=512MB -c max_locks_per_transaction=1024" start > /dev/null
redis-server --daemonize yes --save '' --logfile "$home/redis.log" > /dev/null
ask() { psql -qAtX -h 127.0.0.1 -U postgres "$@"; }
ask -c "create role premier login superuser password 'premier'" -c 'create database pd_world owner premier'
pg_restore -h 127.0.0.1 -U postgres -j 4 -d pd_world "$world/world.dump"

# The owner of that world has a token and no word anybody knows. Here they get one.
word=$(php -r 'echo bin2hex(random_bytes(9));')
kept=$(php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT, ["cost" => 12]);' "$word")
token=$(node -p 'require(process.argv[1]).owner.split("|")[0]' "$world/tokens.json")
name=$(ask -d pd_world -v kept="$kept" -v token="$token" <<< "update users set password = :'kept', must_change_password = false where id = (select tokenable_id from personal_access_tokens where id = :'token') returning email;" | head -1)
# And what the walk will open by its number: every world counts its own.
number() { ask -d pd_world -c "select id from $1 where company_id = (select min(id) from companies) ${2:-} order by id desc limit 1"; }
printf '{"name":"%s","word":"%s","order":%d,"invoice":%d}\n' "$name" "$word" "$(number sales_orders)" "$(number invoices "and move_type = 'out_invoice' and state = 'posted'")" > "$home/who.json"
ask -d pd_world -c analyze

cd "$root/backend"
export DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=pd_world DB_USERNAME=premier DB_PASSWORD=premier REDIS_PASSWORD='' CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync
now=$(cat "$world/now")
export APP_URL="http://127.0.0.1:$port" PHP_CLI_SERVER_WORKERS=6 TOUR_NOW="$now"
nohup php -d opcache.enable_cli=1 -d opcache.max_accelerated_files=30000 -S "127.0.0.1:$((port + 7))" -t public ../tools/screens/tour/serve.php > "$home/server.log" 2>&1 < /dev/null &
echo $! > "$home/server.pid"
nohup node "$root/tools/screens/device/front.mjs" "$port" "$((port + 7))" > "$home/front.log" 2>&1 < /dev/null &
for _ in $(seq 60); do curl -sf -o /dev/null -m 60 "http://127.0.0.1:$port/up" && break; sleep 1; done
# What the telephone will do first. Beside it the app is being built, and the machine has four processors at most for both.
said=$(curl -s -m 240 --retry 3 --retry-all-errors -H 'Accept: application/json' -H 'Content-Type: application/json' -d "{\"email\":\"$name\",\"password\":\"$word\",\"device_name\":\"Android phone\"}" "http://127.0.0.1:$port/api/v1/auth/login")
case $said in *'"token"'*) echo "The world stands on http://127.0.0.1:$port, and its owner can sign in." ;; *) echo "Nobody can sign in: ${said:0:300}"; tail -20 "$home/server.log"; exit 1 ;; esac
