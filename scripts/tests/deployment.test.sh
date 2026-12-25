#!/usr/bin/env bash
#
# A first installation out of the images of this machine, as DEPLOYMENT.md §2 has it, and a backup of
# it that comes back.
#
#   scripts/tests/deployment.test.sh
#
# Needs Docker, the two images of this release (`docker compose … build php nginx`), age, curl, jq and
# openssl, and the ports 80 and 443 of 127.0.0.1. It is for a machine nothing else runs on: the settings, the
# certificate and the owner's account are made up here, the containers belong to a project of their
# own, and all of it is taken away again on the way out, the volumes with it.
#
# What it is for: every container can be right by itself and the installation still not start. The
# compose file was rendered and never started until this, and the scripts for backups had never
# reached a database inside a container.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
work="$(mktemp -d)"
certificate="${root}/infrastructure/nginx/tls"
host=dashboard.example.com
failures=0
checks=0

export COMPOSE_PROJECT_NAME=premier-drill
export COMPOSE_FILE="${root}/infrastructure/docker-compose.prod.yml"
export PREMIER_ENV_FILE="${work}/env"

compose() {
    docker compose -f "${COMPOSE_FILE}" -f "${work}/ports.yml" --env-file "${PREMIER_ENV_FILE}" "$@"
}

# The release takes its two ports on every address of its server. A machine of the pipeline may have something of its
# own on another loopback address, and then no port can be had on all of them: the drill takes them where it asks.
cat > "${work}/ports.yml" <<'YAML'
services:
  nginx:
    ports: !override
      - '127.0.0.1:80:80'
      - '127.0.0.1:443:443'
YAML

if [[ -e "${certificate}" ]]; then
    echo "There is a certificate in ${certificate}, so this machine is somebody's server. Nothing was started." >&2
    exit 2
fi

# shellcheck disable=SC2317,SC2329  # reached through the EXIT trap below, not from here.
cleanup() {
    compose down --volumes --remove-orphans >/dev/null 2>&1 || true
    rm -rf "${work}" "${certificate}"
}
trap cleanup EXIT

check() {
    local what="$1" want="$2" got="$3"
    checks=$((checks + 1))

    if [[ "${want}" == "${got}" ]]; then
        echo "  ok    ${what}"
    else
        echo "  FAIL  ${what}: expected ${want}, got ${got}"
        failures=$((failures + 1))
    fi
}

# ask <arguments of curl…> — from outside, by the name the server is known by.
ask() {
    curl -sk --max-time 30 --resolve "${host}:80:127.0.0.1" --resolve "${host}:443:127.0.0.1" \
         -H 'Accept: application/json' "$@"
}

code() {
    ask -o /dev/null -w '%{http_code}' "$@" || true
}

# ---------------------------------------------------------------- the settings, every blank filled

secret="$(openssl rand -hex 24)"
sed -E -e "s#^APP_KEY=\$#APP_KEY=base64:$(openssl rand -base64 32)#" \
       -e "s#^(DB_PASSWORD|REDIS_PASSWORD|AUDIT_SEAL_KEY|LITELLM_[A-Z_]+)=\$#\1=${secret}#" \
       "${root}/infrastructure/.env.prod.example" > "${PREMIER_ENV_FILE}"

mkdir -p "${certificate}"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=${host}" \
        -keyout "${certificate}/privkey.pem" -out "${certificate}/fullchain.pem" 2>/dev/null

# ---------------------------------------------------------------- 1. it starts

echo "1. up, as DEPLOYMENT.md §2 has it"
status=0
compose up -d --no-build > "${work}/up.log" 2>&1 || status=$?
check "every container is started, the schema before the application" 0 "${status}"

healthy() {
    local service container
    for service in postgres redis php worker scheduler nginx; do
        container="$(compose ps -q "${service}")"
        [[ -n "${container}" ]] || return 1
        [[ "$(docker inspect -f '{{.State.Health.Status}}' "${container}")" == healthy ]] || return 1
    done
}

for ((tries = 0; tries < 60; tries++)); do
    healthy && break
    sleep 5
done

check "each of them says that it is well" yes "$(healthy && echo yes || echo no)"

# ---------------------------------------------------------------- 2. it answers

echo
echo "2. from outside, through the web server"
check "the plain address leads to the encrypted one" 301 "$(code "http://${host}/")"
check "the page opens" 200 "$(code "https://${host}/")"
ask -H 'Accept: text/html' "https://${host}/" > "${work}/page.html" || true
script="$(grep -oE '/build/assets/[^"]+\.js' "${work}/page.html" | head -n 1 || true)"
check "with the code it is made of" 200 "$(code "https://${host}${script:-/no-script-on-the-page}")"
check "a file beside the application is not handed out" 403 "$(code "https://${host}/.env")"
check "nobody is known before signing in" 401 "$(code "https://${host}/api/v1/auth/me")"

password="Drill-7-$(openssl rand -hex 12)"
printf '%s\n%s\n' "${password}" "${password}" \
    | compose exec -T php php artisan premier:create-owner --email=owner@drill.invalid --name='The drill' \
    > "${work}/owner.log" 2>&1 || true
token="$(ask -H 'Content-Type: application/json' \
             --data "{\"email\":\"owner@drill.invalid\",\"password\":\"${password}\",\"device_name\":\"drill\"}" \
             "https://${host}/api/v1/auth/login" | jq -r '.. | .token? // empty' 2>/dev/null | head -n 1 || true)"
check "the owner made on the server signs in" yes "$([[ -n "${token}" ]] && echo yes || echo no)"
check "and is known from then on" 200 "$(code -H "Authorization: Bearer ${token}" "https://${host}/api/v1/auth/me")"

# ---------------------------------------------------------------- 3. a backup, and back

echo
echo "3. a backup through the containers, and what comes back of it"
compose exec -T php sh -c 'mkdir -p storage/app/private/legal-documents \
                           && echo "an invented paper" > storage/app/private/legal-documents/drill.txt'
age-keygen -o "${work}/backup.key" 2>/dev/null
status=0
BACKUP_PUBLIC_KEY="$(grep 'public key' "${work}/backup.key" | awk '{print $NF}')" \
    bash "${root}/scripts/backup.sh" "${work}/backups" > "${work}/backup.log" 2>&1 || status=$?
check "it is taken" 0 "${status}"
check "with the tools of the database's own container" \
      yes "$(grep -q "on compose service 'postgres'" "${work}/backup.log" && echo yes || echo no)"

status=0
mkdir "${work}/papers"
PREMIER_RESTORE_FILES_TO="${work}/papers" BACKUP_IDENTITY="${work}/backup.key" \
    bash "${root}/scripts/restore.sh" "${work}"/backups/premier-*.sql.gz.age > "${work}/restore.log" 2>&1 || status=$?
check "it comes back" 0 "${status}"
check "with every table" \
      yes "$(grep -qE 'Restore verified: [1-9][0-9]+ tables and [1-9][0-9]* stored files' "${work}/restore.log" && echo yes || echo no)"
check "and the paper as it was" \
      "an invented paper" "$(find "${work}/papers" -name drill.txt -exec cat {} + 2>/dev/null || true)"

# ---------------------------------------------------------------- 4. the same release once more

echo
echo "4. the upgrade, where there is nothing left to do"
status=0
compose run --rm -T --no-deps migrate php artisan premier:upgrade > "${work}/again.log" 2>&1 || status=$?
check "answers 0" 0 "${status}"

echo
if [[ "${failures}" -eq 0 ]]; then
    echo "${checks} checks, all passed."
    exit 0
fi

for log in up owner backup restore again; do
    [[ -s "${work}/${log}.log" ]] || continue
    echo "── ${log}"
    tail -n 25 "${work}/${log}.log"
done

compose ps -a
compose logs --no-color --tail 40
echo "── who listens on 80 and 443"
{ sudo -n ss -ltnp || ss -ltnp; } 2>/dev/null | grep -E ':(80|443)[[:space:]]' || echo "nobody now"
echo "${checks} checks, ${failures} failed." >&2
exit 1
