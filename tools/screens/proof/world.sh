#!/usr/bin/env bash
# The invented world, made from nothing and laid into a folder, so that a proof can be made on a machine that has nothing yet.
#
#   DATABASE=<the container of PostgreSQL 16> tools/screens/proof/world.sh FOLDER
#
# PostgreSQL answers at 127.0.0.1 as well (`database.sh`), and `tree.sh` gave this tree its packages. Written are
#   world.dump   the database, by the tools of its own version
#   files.tgz    what the application keeps beside it: papers, exports
#   tokens.json  the people of the world, with what each signs in by
#   key          what its closed words are closed with; made for this world alone
#   now          the morning after it was made: the time it is in every proof over it
#
# It takes some twenty-five minutes. The recipe is that of the heads of `demo/legal.php` and `tools/v7/world/Make.php`.
# With LAW=<a folder> the first two thirds are kept there, and taken from there where they are already.
set -euo pipefail
mkdir -p "$1"
out=$(cd "$1" && pwd)
here=$(cd "$(dirname "$0")/../../.." && pwd)
export DB_HOST=127.0.0.1 DB_PORT=5432 DB_USERNAME=premier DB_PASSWORD=premier DB_DATABASE=pd_world
export CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync
step() { printf '%4d s  %s\n' "$SECONDS" "$1"; }

cd "$here/backend"
law=${LAW:-$out}
mkdir -p "$law"
if [ -f "$law/law.dump" ]; then
    step 'the companies with their law, their strategy and their offices, as they were made earlier today'
    cp "$law/law.key" "$out/key"
    sed -i '/^APP_KEY=/d' .env
    cat "$out/key" >> .env
    psql -qU postgres -h 127.0.0.1 -c 'create database pd_world owner premier'
    docker exec -i "$DATABASE" pg_restore -U postgres -d pd_world < "$law/law.dump"
    mkdir -p storage/app
    tar -xzf "$law/law.tgz" -C storage/app
else
    php artisan key:generate --force --quiet
    grep '^APP_KEY=' .env > "$out/key"
    psql -qU postgres -h 127.0.0.1 -c 'create database pd_world owner premier'
    step 'the tables'
    php artisan migrate --force --quiet
    php artisan db:seed --force --quiet
    step 'the business of the companies, read as an ERP is read'
    php artisan premier:generate-demo > /dev/null
    php artisan odoo:sync --mode=initial > /dev/null
    step 'the law, the strategy and the offices'
    php ../tools/screens/demo/legal.php > "$law/law.json"
    # Whoever tries again on the same day goes on from here.
    docker exec "$DATABASE" pg_dump -U postgres -Fc pd_world > "$law/law.part"
    tar -czf "$law/law.tgz" -C storage/app --exclude=./demo .
    cp "$out/key" "$law/law.key"
    mv "$law/law.part" "$law/law.dump"
fi
step 'the connected companies: who they are, what they are connected to and what was read'
DEMO_PART=e_0_,e_1_,e_2_,e_3_ DEMO_TOKENS="$law/law.json" php ../tools/v7/world/Make.php small > "$out/tokens-connected.json"
# A register is written on days before the center was turned on, so it comes over a center that stands.
step 'and what was written about them over the months'
DEMO_TOKENS="$out/tokens-connected.json" php ../tools/v7/world/Make.php small > "$out/tokens.json"
rm "$out/tokens-connected.json"
[ "$law" != "$out" ] || rm "$law"/law.*
step 'laid down'
docker exec "$DATABASE" pg_dump -U postgres -Fc pd_world > "$out/world.dump"
tar -czf "$out/files.tgz" -C storage/app --exclude=./demo .
morning=$(date -u +%Y-%m-%dT06:00:00Z)
[[ $(date -u +%Y-%m-%dT%H:%M:%SZ) < $morning ]] || morning=$(date -u -d tomorrow +%Y-%m-%dT06:00:00Z)
echo "$morning" > "$out/now"
step "it is $morning there"
ls -l "$out"
