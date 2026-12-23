#!/usr/bin/env bash
#
# Shared by backup.sh and restore.sh: work out which database we are talking about, where the
# stored files are, and how to reach both. Sourced, not run.
#
# The application's own .env is the source of truth for the connection, so a backup cannot
# quietly dump a different database from the one the application uses.
#
# Two ways to reach Postgres:
#   - through `docker compose exec postgres`, where COMPOSE_FILE names the containers or this machine
#     has no psql and pg_dump of its own (the compose deployment);
#   - directly, with the psql and pg_dump that are installed (a Postgres host, or a dev machine).
#
# Nothing here prints the password, the key, or anything derived from them.

premier_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
premier_env_file="${PREMIER_ENV_FILE:-${premier_root}/.env.prod}"
[[ -f "${premier_env_file}" ]] || premier_env_file="${premier_root}/backend/.env"
premier_compose="${COMPOSE_FILE:-${premier_root}/infrastructure/docker-compose.prod.yml}"

premier_read_env() {
    local key="$1" fallback="${2:-}" value="${!1:-}"

    if [[ -z "${value}" && -f "${premier_env_file}" ]]; then
        value="$(grep -E "^${key}=" "${premier_env_file}" | tail -n 1 | cut -d= -f2- | tr -d '"'"'" || true)"
    fi

    printf '%s' "${value:-${fallback}}"
}

db_host="$(premier_read_env DB_HOST 127.0.0.1)"
db_port="$(premier_read_env DB_PORT 5432)"
db_name="$(premier_read_env DB_DATABASE premier_dashboard)"
db_user="$(premier_read_env DB_USERNAME premier)"
db_password="$(premier_read_env DB_PASSWORD)"

# shellcheck disable=SC2034  # db_where is read by backup.sh and restore.sh, which source this.
if [[ -z "${COMPOSE_FILE:-}" ]] && command -v psql >/dev/null 2>&1 && command -v pg_dump >/dev/null 2>&1; then
    db_mode=direct
    db_where="${db_host}:${db_port}"
else
    db_mode=compose
    db_where="compose service 'postgres'"
fi

# The compose file refuses to be read without the settings it is deployed with, so they are named
# every time rather than expected in the shell of whoever runs this.
premier_in_compose() {
    docker compose -f "${premier_compose}" --env-file "${premier_env_file}" "$@"
}

# run_psql <database> <psql arguments…>
run_psql() {
    local database="$1"; shift

    if [[ "${db_mode}" == direct ]]; then
        PGPASSWORD="${db_password}" psql -h "${db_host}" -p "${db_port}" -U "${db_user}" \
                  -d "${database}" -v ON_ERROR_STOP=1 "$@"
    else
        premier_in_compose exec -T -e PGPASSWORD="${db_password}" postgres \
               psql -U "${db_user}" -d "${database}" -v ON_ERROR_STOP=1 "$@"
    fi
}

# run_pg_dump [snapshot] — the plain-text dump on stdout, of the moment the snapshot was taken.
run_pg_dump() {
    local how=(--no-owner --no-privileges --format=plain ${1:+"--snapshot=$1"})

    if [[ "${db_mode}" == direct ]]; then
        PGPASSWORD="${db_password}" pg_dump --host="${db_host}" --port="${db_port}" \
                  --username="${db_user}" --dbname="${db_name}" "${how[@]}"
    else
        premier_in_compose exec -T -e PGPASSWORD="${db_password}" postgres \
               pg_dump --username="${db_user}" --dbname="${db_name}" "${how[@]}"
    fi
}

# run_table_counts <database> [snapshot]
#
# Exact row counts for every table in the public schema.
#
# Counted one table at a time rather than read from pg_stat_user_tables, because those are
# planner estimates: a table that has not been analysed since it was written reports zero,
# and a manifest that says zero for a full table turns the restore check into a coin toss.
run_table_counts() {
    local at=()
    [[ -n "${2:-}" ]] && at=(-c "BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;" -c "SET TRANSACTION SNAPSHOT '$2';")

    run_psql "$1" -q -At "${at[@]}" -c "
        SELECT string_agg(line, E'\n' ORDER BY line)
        FROM (
            SELECT table_name || ' ' || (
                xpath(
                    '/row/count/text()',
                    query_to_xml(format('SELECT COUNT(*) AS count FROM %I.%I', table_schema, table_name), false, true, '')
                )
            )[1]::text::bigint AS line
            FROM information_schema.tables
            WHERE table_schema = 'public' AND table_type = 'BASE TABLE'
        ) AS counted;
    "
}

# ── The stored files ─────────────────────────────────────────────────────────────────────────
#
# Papers, receipts and finished exports are files on the private disk, and the database holds only
# their names. A database without them opens to a list of papers nobody can read.
#
# They are reached the way the database is: directly, or through the image the `php` service runs,
# which has the volume mounted. PREMIER_STORAGE_DIR names the directory where the two are not in
# the same place, a Postgres client on a machine that runs the application in containers.
files_dir="$(premier_read_env PREMIER_STORAGE_DIR)"

# shellcheck disable=SC2034  # files_where is read by backup.sh and restore.sh.
if [[ -n "${files_dir}" || "${db_mode}" == direct ]]; then
    files_mode=direct
    files_dir="${files_dir:-${premier_root}/backend/storage/app}"
    files_where="${files_dir}"
else
    files_mode=compose
    files_where="the app-storage volume"
fi

# run_where_files_are <a line of sh> — in the storage directory, wherever that is.
#
# In a container of its own and without the image's entrypoint: the application may be stopped, and
# what the entrypoint prints would end up inside the archive.
run_where_files_are() {
    if [[ "${files_mode}" == direct ]]; then
        (cd "${files_dir}" && sh -c "$1")
    else
        premier_in_compose run --rm -T --no-deps --entrypoint sh php \
               -c "cd /var/www/html/storage/app && $1"
    fi
}

# files_in_archive < tar — the name of every file in it, one a line, as they lie under the storage
# directory.
files_in_archive() {
    tar -tf - | sed -e 's#^\./##' -e '/\/$/d' -e '/^$/d' | LC_ALL=C sort
}

# files_on_disk — the same, of what is in the storage directory now.
files_on_disk() {
    run_where_files_are 'find . -type f' | sed -e 's#^\./##' | LC_ALL=C sort
}

# how_many <file of lines>
how_many() {
    wc -l < "$1" | tr -d ' '
}

# run_named_files <database> — every stored file the database names, laid out the same way.
#
# What was removed on purpose has no name left in its row, so whatever is here should be there.
run_named_files() {
    local database="$1" from

    for from in "ai_attachments:path" "report_exports:file_path"; do
        if [[ "$(run_psql "${database}" -At -c "SELECT to_regclass('public.${from%%:*}') IS NOT NULL;")" == t ]]; then
            run_psql "${database}" -At -c "SELECT 'private/' || ${from##*:} FROM ${from%%:*} WHERE ${from##*:} IS NOT NULL;"
        fi
    done | LC_ALL=C sort -u
}
