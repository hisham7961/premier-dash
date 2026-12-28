#!/usr/bin/env bash
#
# The way from the release before to this one in containers, and each way back: what sections 1, 2, 4
# and 7 of docs/v4/DEPLOYMENT_AND_ROLLBACK.md say for Docker, the same commands in the same order, and part 3 of
# docs/v7/PERFORMANCE_AND_MIGRATION.md.
#
#   bash tools/upgrade/containers.sh             from main before this release, fe8ed395 (V6)
#   bash tools/upgrade/containers.sh COMMIT      from another one, such as d52fdb57 (V5), the release before that
#
# It is for a machine nothing else runs on. The older release is built and started from a checkout of
# its own, its owner signs in, and its tables are filled with invented records. After every step that
# says so each of those records has to be there as it was (rows.php), and after every start the release
# that runs has to answer from outside, and to know the owner by the sign-in from before. The first
# step that is not as it should be ends it with 1 and shows what that step said.
#
# It needs Docker, git with the older commit, age, curl, jq and openssl. Where something else holds the ports 80
# or 443 it says what, and opens the platform on two others. It takes about a quarter of an hour, most of it for
# the images, and takes everything away again. rehearse.sh beside it does the same without containers, over more
# records and every address.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OLD="$(git -C "$ROOT" rev-parse "${1:-fe8ed395}^{commit}")"
NEW="$(git -C "$ROOT" rev-parse HEAD)"
WORK="$(mktemp -d)"
KEPT="$WORK/backups"
HOST=dashboard.example.com
DB=premier_rehearsal
WAS=1.0.0
IS=2.0.0

export COMPOSE_PROJECT_NAME=premier-rehearsal

mkdir -p "$WORK/state"
git clone -q --no-checkout "$ROOT" "$WORK/premier"
cd "$WORK/premier"
git checkout -q --detach "$OLD"

DELIVERED=(-f infrastructure/docker-compose.prod.yml)
TLS=443
compose() { docker compose "${DELIVERED[@]}" --env-file .env.prod "$@"; }

HELD="$({ sudo -n ss -Hltnp || ss -Hltnp; } 2>/dev/null | awk '$4 ~ /:(80|443)$/')"
if [ -n "$HELD" ]; then
    printf 'Somebody else holds a port of the web on this machine:\n%s\n' "$HELD"
    TLS=18443
    printf 'services:\n  nginx:\n    ports: !override\n      - "127.0.0.1:18080:80"\n      - "127.0.0.1:%s:443"\n' "$TLS" >"$WORK/ports.yml"
    DELIVERED+=(-f "$WORK/ports.yml")
fi

# shellcheck disable=SC2329 # called by the trap
tidy() {
    [ $? = 0 ] || { compose ps -a; compose logs --no-color --tail 30; } 2>/dev/null || true
    compose down --volumes --remove-orphans >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap tidy EXIT

# shellcheck source=tools/upgrade/older-release.sh
source "$ROOT/tools/upgrade/older-release.sh"

step() { printf '\n%s\n' "$1"; }

# Runs one command, says how long it took, and ends everything where it does not answer 0.
must() {
    local log="$WORK/$1.log" began=$SECONDS answer=0
    shift
    "$@" >"$log" 2>&1 || answer=$?
    printf '   answered %d after %d seconds\n' "$answer" "$((SECONDS - began))"
    [ "$answer" = 0 ] || { tail -40 "$log"; exit 1; }
}

says() {
    grep -qE "$2" "$WORK/$1.log" && return
    echo "   it does not say: $2"
    tail -40 "$WORK/$1.log"
    exit 1
}

# A script of this folder, beside the database and with the drivers the image has.
beside() {
    docker run --rm --user 0 --network "${COMPOSE_PROJECT_NAME}_default" --entrypoint php \
        -v "$ROOT/tools/upgrade:/upgrade:ro" -v "$WORK/state:/state" \
        -v "$ROOT/backend/app/Domain/Platform/EncryptedAtRest.php:/backend/app/Domain/Platform/EncryptedAtRest.php:ro" \
        -e BACKEND=/var/www/html -e APP_KEY="$(sed -n 's/^APP_KEY=//p' .env.prod)" \
        -e PGHOST=postgres -e PGPORT=5432 -e PGUSER=premier -e PGPASSWORD="$SECRET" \
        "premier-dashboard:$WAS" "/upgrade/$1.php" "$DB" "${@:2}"
}

rows() { beside rows /state/rows.json; }
ask() { compose exec -T postgres psql -U premier -d "$DB" -Atc "$1"; }
# What stands in the centers nobody turned on: how many offices, runs, switches and accounts. A table the release does not have holds none.
held() {
    local one
    for one in workforce_offices workforce_runs enterprise_switches connect_accounts; do
        printf '%s %s, ' "$one" "$([ "$(ask "select to_regclass('$one') is not null")" = t ] && ask "select count(*) from $one" || echo 0)"
    done
}
outside() { curl -sk --max-time 30 --connect-to "$HOST:443:127.0.0.1:$TLS" -H 'Accept: application/json' "$@"; }

# Every container named, or what an installation runs, says that it is well, and the owner is known.
well() {
    local one tries answered
    [ $# -gt 0 ] || set -- postgres redis php worker scheduler nginx

    for one in "$@"; do
        for ((tries = 0; tries < 60; tries++)); do
            [ "$(docker inspect -f '{{.State.Health.Status}}' "$(compose ps -q "$one")" 2>/dev/null)" != healthy ] || break
            sleep 5
        done

        [ "$tries" -lt 60 ] || { echo "   $one does not say that it is well"; exit 1; }
    done

    answered="$(outside -o /dev/null -w '%{http_code}' "https://$HOST/up")"
    answered="$answered $(outside -o /dev/null -w '%{http_code}' "https://$HOST/")"
    answered="$answered $(outside -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $TOKEN" "https://$HOST/api/v1/auth/me")"
    [ "$answered" = '200 200 200' ] || { echo "   /up, the page and the owner's own account answered $answered"; exit 1; }
    echo "   $(docker inspect -f '{{.Config.Image}}' "$(compose ps -q php)") is well, opens, and knows the owner"
}

# A release that has just been started takes a moment before it answers.
sign_in() {
    local tries
    for ((tries = 0; tries < 60; tries++)); do
        TOKEN="$(outside -H 'Content-Type: application/json' "https://$HOST/api/v1/auth/login" \
            --data "{\"email\":\"owner@rehearsal.invalid\",\"password\":\"$WORD\",\"device_name\":\"rehearsal\"}" \
            | jq -r '[.. | .token? // empty][0] // empty' 2>/dev/null)" || TOKEN=
        [ -z "$TOKEN" ] || return 0
        sleep 5
    done
}

code() {
    git checkout -q --detach "$1"
    sed -i "s/^APP_VERSION=.*/APP_VERSION=$2/" .env.prod
}

step "The release at ${OLD:0:8}, built and started"
SECRET="$(openssl rand -hex 24)"
sed -E -e "s#^APP_KEY=\$#APP_KEY=base64:$(openssl rand -base64 32)#" -e "s#^APP_VERSION=.*#APP_VERSION=$WAS#" \
    -e "s#^DB_DATABASE=.*#DB_DATABASE=$DB#" -e "s#^(DB_PASSWORD|REDIS_PASSWORD|LITELLM_[A-Z_]+)=\$#\1=$SECRET#" \
    infrastructure/.env.prod.example >.env.prod
mkdir -p infrastructure/nginx/tls
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=$HOST" \
    -keyout infrastructure/nginx/tls/privkey.pem -out infrastructure/nginx/tls/fullchain.pem 2>/dev/null
GIT_SHA="$OLD" must old-up compose up -d --build
must old-seed compose exec -T php php artisan db:seed --force
WORD="Rehearsal-7-$(openssl rand -hex 12)"
printf '%s\n%s\n' "$WORD" "$WORD" >"$WORK/word"
must old-owner compose exec -T php php artisan premier:create-owner --email=owner@rehearsal.invalid --name=Owner <"$WORK/word"
sign_in
well

# ---------------------------------------------------------------- 1. before the day

step '1.1 and 1.2: the new release beside the old one, and the settings'
git worktree add -q --detach ../premier-next "$NEW"
printf 'AUDIT_SEAL_KEY=%s\n' "$(openssl rand -hex 32)" >>.env.prod

step '1.3: a backup, and proof that it can be restored'
export PREMIER_ENV_FILE="$PWD/.env.prod" COMPOSE_FILE="$PWD/infrastructure/docker-compose.prod.yml"
age-keygen -o "$WORK/premier-backup.key" 2>/dev/null
BACKUP_PUBLIC_KEY="$(grep 'public key' "$WORK/premier-backup.key" | awk '{print $NF}')"
export BACKUP_PUBLIC_KEY BACKUP_IDENTITY="$WORK/premier-backup.key"
must first-backup bash ../premier-next/scripts/backup.sh "$KEPT/first"
must first-drill bash ../premier-next/scripts/restore.sh "$KEPT"/first/premier-*.sql.gz.age
says first-drill 'Restore verified: '

step '1.4: the images, and what would be done, while the old release runs'
GIT_SHA="$(git -C ../premier-next rev-parse HEAD)"
export GIT_SHA
next() { APP_VERSION=$IS docker compose -f ../premier-next/infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }
must next-build next build
must dry next run --rm -T --no-deps migrate php artisan premier:upgrade --dry-run
well

# ---------------------------------------------------------------- 2. the day

step '2, the first step: the door is closed, and nobody writes'
must stop compose stop nginx scheduler worker
beside fill
rows
HELD="$(held)"

step '2, the second: the backup to go back to'
must backup bash ../premier-next/scripts/backup.sh "$KEPT/day"

step '2, the third and fourth: the code, and the upgrade'
code "$NEW" "$IS"
unset COMPOSE_FILE
must upgrade compose run --rm -T --no-deps migrate php artisan premier:upgrade
BATCH="$(ask 'select max(batch) from migrations')"
echo "   $(ask "select count(*) from migrations where batch = $BATCH") migrations"
rows

# ---------------------------------------------------------------- 7, B. the schema as well

step '7, B: the schema goes back, and the old release starts on it'
must rollback compose run --rm -T --no-deps php php artisan migrate:rollback --batch="$BATCH" --force
rows
code "$OLD" "$WAS"
must old-back compose up -d --no-build php nginx
well postgres redis php nginx

step '2 again: forward over what went back'
must stop-again compose stop nginx php
code "$NEW" "$IS"
must upgrade-again compose run --rm -T --no-deps migrate php artisan premier:upgrade
rows

step '2, the fifth: the new release starts'
MET="$(ask 'select coalesce(max(id), 0) from platform_error_events')"
must up compose up -d --no-build
well

# ---------------------------------------------------------------- 4. what to look at afterwards

step '4: what to look at afterwards'
must health compose exec -T php php artisan premier:health
must horizon compose exec -T worker php artisan horizon:status
must lanes compose exec -T worker php artisan horizon:supervisors
says lanes 'legal.*running'
says lanes 'reading.*running'
says lanes 'strategy.*running'
says lanes 'research.*running'
says lanes 'workforce.*running'
says lanes 'connect.*running'
must clock compose exec -T scheduler php artisan premier:heartbeat --check
must audit compose exec -T php php artisan premier:check-audit-trail
says audit 'Nothing in the audit log was changed or removed'
must scans compose exec -T php php artisan premier:read-scans --check
[ "$(outside -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $TOKEN" "https://$HOST/api/v1/legal/entities")" = 200 ] \
    || { echo '   the legal centre does not answer'; exit 1; }
[ "$(outside -H "Authorization: Bearer $TOKEN" "https://$HOST/api/v1/workforce/center/offices" | jq -c '.data.on')" = false ] \
    || { echo '   the workforce center does not say that it is off'; exit 1; }
[ "$(outside -H "Authorization: Bearer $TOKEN" "https://$HOST/api/v1/enterprise/center" | jq -c '.data.on')" = false ] \
    || { echo '   the connectivity center does not say that it is off'; exit 1; }
[ "$(held)" = "$HELD" ] || { echo "   it began something by itself: before $HELD now $(held)"; exit 1; }
# Named and not refused: its workers read invented records, which no installation holds.
echo "   errors it wrote down since it started: $(ask "select count(*) from platform_error_events where id > $MET")"
ask "select distinct '   ' || g.kind || ': ' || left(g.title, 160) from platform_error_events e
    join platform_error_groups g on g.id = e.platform_error_group_id where e.id > $MET"

# ---------------------------------------------------------------- 7, A. the old release on the new schema

step '7, A: the old release on the new schema'
must stop-for-a compose stop nginx worker scheduler
must aside compose run --rm -T --no-deps php php artisan premier:before-older-release --write \
  --to="$(older_is "$OLD")"
code "$OLD" "$WAS"
must old-on-new compose up -d --no-build
well
[ "$(ask "select count(*) from permissions where key ~ '^($(new_to "$OLD"))[.]'")" = 0 ] || { echo '   the older release was left words it does not know'; exit 1; }

step 'And this release again, which finds nothing to do'
must stop-old compose stop nginx worker scheduler
code "$NEW" "$IS"
must nothing-to-do compose run --rm -T --no-deps migrate php artisan premier:upgrade
[ "$(ask "select count(*) from permissions where key ~ '^($(new_to "$OLD"))[.]'")" != 0 ] && [ "$(ask 'select count(*) from set_aside_by_v7')" = 0 ] \
    || { echo '   not everything that was set aside is back'; exit 1; }
[ "$(ask 'select max(batch) from migrations')" -gt "$BATCH" ] && { echo '   it ran migrations a second time'; exit 1; }
must up-again compose up -d --no-build
well

# ---------------------------------------------------------------- 7, C. the backup

step '7, C: the backup of the day, over the database in use'
must stop-for-c compose stop nginx worker scheduler
must after-restore compose run --rm -T --no-deps php php artisan premier:after-restore --write
export COMPOSE_FILE="$PWD/infrastructure/docker-compose.prod.yml" PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it
must restore bash scripts/restore.sh "$KEPT"/day/premier-*.sql.gz.age "$DB"
says restore 'Restore verified: '
unset COMPOSE_FILE
rows
ask 'delete from personal_access_tokens' >/dev/null
code "$OLD" "$WAS"
must old-restored compose up -d --no-build
sign_in
well

printf '\nFrom %s to %s in containers, and back in each of the three ways.\n' "${OLD:0:8}" "${NEW:0:8}"
