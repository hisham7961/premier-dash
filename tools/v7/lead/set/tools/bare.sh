#!/usr/bin/env bash
# bare.sh — runs each test class that does not say it needs the database against a database without a table, each by itself.
# One that fails there passes in the whole run only where another class ran before it.
cd /tmp/premier-v4/wt/int/backend || exit 1
export DB_DATABASE=pd_bare
anew() { psql -h 127.0.0.1 -U postgres -qc "drop database if exists pd_bare with (force)" -c "create database pd_bare owner premier"; }
anew
for f in $(grep -rLE "RefreshDatabase|DatabaseMigrations|DatabaseTransactions" tests/Architecture tests/Unit tests/Feature --include=*Test.php); do
  out=$(timeout 300 vendor/bin/phpunit --no-progress --colors=never "$f" 2>&1); code=$?
  [ $code -eq 0 ] || echo "$code $f $(echo "$out" | grep -m1 -E 'Undefined table|does not exist|^[0-9]+\) ' | cut -c1-160)"
  [ "$(psql -h 127.0.0.1 -U postgres -d pd_bare -Atc "select count(*) from pg_tables where schemaname='public'")" = 0 ] || anew
done
psql -h 127.0.0.1 -U postgres -qc "drop database if exists pd_bare with (force)"
echo "== end"
