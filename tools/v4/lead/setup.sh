#!/usr/bin/env bash
# setup.sh — make an empty cloud machine able to build, run and test this repository. Safe to run again.
# The machine brings PHP 8.3, Composer, Node 22, PostgreSQL 16 and Redis; everything else is done here.
# Usage: bash tools/v4/lead/setup.sh        (REPO and S may be set to other folders)
set -euo pipefail
REPO=${REPO:-$(cd "$(dirname "$0")/../../.." && pwd)}
S=${S:-/tmp/premier-v4}
FLUTTER=3.50.3
EMPTY=${EMPTY:-pd_int}
say() { echo "== $*"; }

say "packages"
php -r 'exit(function_exists("bcadd") ? 0 : 1);' && command -v pdftotext >/dev/null || { apt-get update -qq || true; apt-get install -y -qq php8.3-bcmath poppler-utils >/dev/null; }

say "PostgreSQL and Redis"
service redis-server start >/dev/null 2>&1 || true
service postgresql start >/dev/null 2>&1 || true
pg() { su postgres -c "psql -qAt -c \"$1\""; }
for _ in $(seq 20); do pg "select 1" >/dev/null 2>&1 && break; sleep 1; done
[ "$(pg "select 1 from pg_roles where rolname = 'premier'")" = 1 ] || pg "create role premier login superuser"
restart=no
hba=$(pg "show hba_file")
grep -qE '^host +all +all +127.0.0.1/32 +trust' "$hba" || { sed -i -E 's|^host +all +all +127\.0\.0\.1/32.*|host all all 127.0.0.1/32 trust|' "$hba"; restart=yes; }
# The suites lock more tables in one transaction than the default allows, and the compiler of queries costs them time.
[ "$(pg "show max_locks_per_transaction")" = 1024 ] || { pg "alter system set max_locks_per_transaction = 1024"; restart=yes; }
[ "$(pg "show jit")" = off ] || { pg "alter system set jit = off"; restart=yes; }
[ $restart = no ] || service postgresql restart >/dev/null
for _ in $(seq 20); do pg "select 1" >/dev/null 2>&1 && break; sleep 1; done
for db in premier_dashboard premier_dashboard_test $EMPTY; do
  [ "$(pg "select 1 from pg_database where datname = '$db'")" = 1 ] || pg "create database $db owner premier"
done

say "server"
cd "$REPO/backend"
# `composer.json` prefers the libraries with their whole history: nine gigabytes that nothing here reads.
composer install --prefer-dist --no-interaction --no-progress --quiet
if [ ! -f .env ]; then
  cp .env.example .env
  sed -i -E 's/^DB_HOST=.*/DB_HOST=127.0.0.1/; s/^DB_USERNAME=.*/DB_USERNAME=premier/; s/^DB_PASSWORD=.*/DB_PASSWORD=/; s/^REDIS_HOST=.*/REDIS_HOST=127.0.0.1/; s/^REDIS_PASSWORD=.*/REDIS_PASSWORD=/' .env
  php artisan key:generate --force --quiet
fi
[ -d node_modules ] || npm ci --no-audit --no-fund --silent
npm run build --silent >/dev/null 2>&1

say "phone"
if [ ! -x /opt/flutter/bin/flutter ]; then
  curl -sSfL "https://storage.googleapis.com/flutter_infra_release/releases/stable/linux/flutter_linux_$FLUTTER-stable.tar.xz" | tar -xJ -C /opt
  git config --global --add safe.directory /opt/flutter
  /opt/flutter/bin/flutter config --no-analytics >/dev/null 2>&1 || true
fi
cd "$REPO/mobile" && /opt/flutter/bin/flutter pub get >/dev/null 2>&1

say "the lead's folder"
mkdir -p "$S"/{wt,tmp,rows,left,reports}
[ -d "$S/tools" ] || cp -r "$REPO/tools/v4/lead" "$S/tools"

say "every migration on an empty database"
cd "$REPO/backend"
DB_DATABASE=$EMPTY php artisan migrate --force --no-interaction 2>&1 | grep -cE 'DONE$' || say "nothing to migrate"
say "ready"
