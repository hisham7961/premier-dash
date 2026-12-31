#!/usr/bin/env bash
# dev.sh KEY PORT        serves the tree wt/KEY as its source stands, without a build: change a file, take the picture, it is there.
#                        Pictures of it: node tools/snap.mjs --port=PORT …   (snap.mjs knows it, nothing else to say)
# dev.sh KEY PORT stop   ends it. End it before you hand in.
# What is proven (`prove.mjs`, `proof.sh`) is always the build: run `npm run build` before a local prove.mjs. XDB=NAME for another database.
S=/tmp/premier-v4; own=$S/tmp/vite/$1; cd $S/wt/$1/backend || exit 1; mkdir -p "$own"
for p in page vite; do [ -f "$own/$p.pid" ] && kill -- -"$(cat "$own/$p.pid")" 2>/dev/null; rm -f "$own/$p.pid"; done; rm -f "$own/hot"
[ "${3:-}" = stop ] && exit 0
export PD_DEV=$own at=$(readlink -f node_modules)/.premier; mkdir -p "$at"; cmp -s $S/tools/dev.vite.mjs "$at/vite.dev.mjs" || cp $S/tools/dev.vite.mjs "$at/vite.dev.mjs"
NODE_OPTIONS=--max-old-space-size=700 setsid nohup npx vite --config "$at/vite.dev.mjs" --host 127.0.0.1 --port $(( $2 + 1000 )) --strictPort > "$own/vite.log" 2>&1 < /dev/null &
echo $! > "$own/vite.pid"
for i in $(seq 40); do [ -s "$own/hot" ] && break; sleep 0.25; done
[ -s "$own/hot" ] || { echo "vite did not begin: $own/vite.log"; tail -5 "$own/vite.log"; exit 1; }
# The addresses of the server are read once and kept in tmp/routes: a third of what each answer costs. Another state of the server's code makes another file, and where that code is being changed nothing is kept.
code=$(git -C $S/wt/$1 status --porcelain backend/routes backend/app backend/config backend/bootstrap/app.php); routes=$S/tmp/routes/$1.$(git -C $S/wt/$1 rev-parse HEAD:backend/routes HEAD:backend/app HEAD:backend/config | sha1sum | cut -c1-12).php
if [ -z "$code" ]; then mkdir -p $S/tmp/routes; [ -s "$routes" ] || { rm -f $S/tmp/routes/$1.*.php; APP_ROUTES_CACHE=$routes php artisan route:cache > /dev/null 2>&1; }; [ -s "$routes" ] && export APP_ROUTES_CACHE=$routes; fi
# What the server keeps for itself in files it keeps for whatever database it had: another house (XDB) begins with nothing kept.
db=${XDB:-pd_$1}; kept=$S/tmp/routes/$1.house; [ "$(cat "$kept" 2>/dev/null || echo pd_$1)" = "$db" ] || rm -rf storage/framework/cache/data/*; mkdir -p $S/tmp/routes; echo "$db" > "$kept"
export TOUR_HOT=$own/hot DB_DATABASE=${XDB:-pd_$1} CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync APP_URL=http://127.0.0.1:$2 PHP_CLI_SERVER_WORKERS=3
setsid nohup php -d opcache.enable_cli=1 -d opcache.max_accelerated_files=30000 -S 127.0.0.1:$2 -t public $S/wt/$1/tools/screens/tour/serve.php > "$own/page.log" 2>&1 < /dev/null &
echo $! > "$own/page.pid"
for i in $(seq 20); do curl -s -o /dev/null -m 5 http://127.0.0.1:$2/ && { curl -s -o /dev/null http://127.0.0.1:$(( $2 + 1000 ))/resources/js/app.js; echo "wt/$1 as its source stands on http://127.0.0.1:$2"; exit 0; }; sleep 0.5; done
echo "it does not answer: $own/page.log"; exit 1
