#!/usr/bin/env bash
# xserve.sh KEY PORT — serves the built tree wt/KEY over its own database pd_KEY on PORT (again if it already runs). Stop: xserve.sh KEY PORT stop XDB=NAME serves it over another database.
S=/tmp/premier-v4; cd $S/wt/$1/backend || exit 1
pkill -f -- "-S 127.0.0.1:$2 -t public" 2>/dev/null; sleep 0.5; [ "${3:-}" = stop ] && exit 0
# The addresses of the server are read once and kept in tmp/routes: a third of what each answer costs. Another state of the server's code makes another file, and where that code is being changed nothing is kept.
code=$(git -C $S/wt/$1 status --porcelain backend/routes backend/app backend/config backend/bootstrap/app.php); routes=$S/tmp/routes/$1.$(git -C $S/wt/$1 rev-parse HEAD:backend/routes HEAD:backend/app HEAD:backend/config | sha1sum | cut -c1-12).php
if [ -z "$code" ]; then mkdir -p $S/tmp/routes; [ -s "$routes" ] || { rm -f $S/tmp/routes/$1.*.php; APP_ROUTES_CACHE=$routes php artisan route:cache > /dev/null 2>&1; }; [ -s "$routes" ] && export APP_ROUTES_CACHE=$routes; fi
# What the server keeps for itself in files it keeps for whatever database it had: another house (XDB) begins with nothing kept.
db=${XDB:-pd_$1}; kept=$S/tmp/routes/$1.house; [ "$(cat "$kept" 2>/dev/null || echo pd_$1)" = "$db" ] || rm -rf storage/framework/cache/data/*; mkdir -p $S/tmp/routes; echo "$db" > "$kept"
export DB_DATABASE=${XDB:-pd_$1} CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync APP_URL=http://127.0.0.1:$2 PHP_CLI_SERVER_WORKERS=4
setsid php -d opcache.enable_cli=1 -d opcache.max_accelerated_files=30000 -S 127.0.0.1:$2 -t public ../tools/screens/tour/serve.php > $S/tmp/serve-$1.log 2>&1 < /dev/null &
for i in 1 2 3 4 5 6 7 8 9 10; do sleep 0.5; curl -s -o /dev/null -m 5 http://127.0.0.1:$2/ && { echo "wt/$1 on http://127.0.0.1:$2"; exit 0; }; done; echo "it does not answer: $S/tmp/serve-$1.log"; exit 1
