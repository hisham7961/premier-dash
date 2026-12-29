#!/usr/bin/env bash
# ready.sh DB — in the backend of a tree: makes DB anew with every table of that tree, as a copy (two seconds instead of forty).
# The first of a tree with other migrations makes the copy the others are taken from. Then: phpunit --bootstrap /tmp/premier-v4/tools/ready.php
set -euo pipefail
db=$1; S=/tmp/premier-v4/tmp; [ -f artisan ] || { echo "ready.sh: not in a backend"; exit 2; }
case $db in pd_*) ;; *) echo "ready.sh: only a database of the tests (pd_…)"; exit 2;; esac
val() { grep "^$1=" .env | head -1 | cut -d= -f2- | tr -d '"'; }
export PGHOST=127.0.0.1 PGUSER=$(val DB_USERNAME) PGPASSWORD=$(val DB_PASSWORD)
used=$(grep -rhoE "^use App\\\\[A-Za-z0-9_\\\\]+" database/migrations | sort -u | sed 's/^use App/app/; s/\\/\//g; s/$/.php/' | while read -r f; do [ -f "$f" ] && echo "$f"; done)
h=$( (find database/migrations -type f | sort | xargs md5sum; echo "$used" | xargs md5sum) | md5sum | cut -c1-12)
t=pd_tpl_$h
exec 9> $S/tpl.lock; flock 9
[ "$(psql -d postgres -Atc "select count(*) from pg_stat_activity where datname='$db'")" = 0 ] || { echo "ready.sh: $db is in use, it stays as it is" >&2; exit 3; }
if ! psql -d postgres -Atc "select 1 from pg_database where datname='$t'" | grep -q 1; then
    psql -d postgres -qc "drop database if exists ${t}_x with (force)" -c "create database ${t}_x"
    APP_ENV=testing CACHE_STORE=array QUEUE_CONNECTION=sync SESSION_DRIVER=array MAIL_MAILER=array ODOO_PROVIDER=mock FCM_ENABLED=false PREMIER_DEMO_MODE=true DB_CONNECTION=pgsql DB_DATABASE=${t}_x php artisan migrate --force > $S/tpl-$h.log 2>&1 || { tail -5 $S/tpl-$h.log; exit 1; }
    psql -d postgres -qc "alter database ${t}_x rename to $t"
    # The eight latest stay.
    psql -d postgres -Atc "select datname from pg_database where datname ~ '^pd_tpl_[0-9a-f]{12}$' order by oid desc offset 8" | while read -r old; do psql -d postgres -qc "drop database if exists $old"; done
fi
psql -d postgres -qc "drop database if exists $db with (force)" -c "create database $db template $t"
