#!/usr/bin/env bash
#
# Shared by backup.sh and restore.sh: work out which database we are talking about, and how
# to reach it. Sourced, not run.
#
# The application's own .env is the source of truth for the connection, so a backup cannot
# quietly dump a different database from the one the application uses.
#
# Two ways to reach Postgres, chosen by what is on the machine rather than by a flag:
#   - directly, when psql and pg_dump are installed (a Postgres host, or a dev machine);
#   - through `docker compose exec postgres`, when they are not (the compose deployment).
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
if command -v psql >/dev/null 2>&1 && command -v pg_dump >/dev/null 2>&1; then
    db_mode=direct
    db_where="${db_host}:${db_port}"
else
    db_mode=compose
    db_where="compose service 'postgres'"
fi

# run_psql <database> <psql arguments…>
run_psql() {
    local database="$1"; shift

    if [[ "${db_mode}" == direct ]]; then
        PGPASSWORD="${db_password}" psql -h "${db_host}" -p "${db_port}" -U "${db_user}" \
                  -d "${database}" -v ON_ERROR_STOP=1 "$@"
    else
        docker compose -f "${premier_compose}" exec -T -e PGPASSWORD="${db_password}" postgres \
               psql -U "${db_user}" -d "${database}" -v ON_ERROR_STOP=1 "$@"
    fi
}

# run_pg_dump — the plain-text dump on stdout.
run_pg_dump() {
    if [[ "${db_mode}" == direct ]]; then
        PGPASSWORD="${db_password}" pg_dump --host="${db_host}" --port="${db_port}" \
                  --username="${db_user}" --dbname="${db_name}" \
                  --no-owner --no-privileges --format=plain
    else
        docker compose -f "${premier_compose}" exec -T -e PGPASSWORD="${db_password}" postgres \
               pg_dump --username="${db_user}" --dbname="${db_name}" \
               --no-owner --no-privileges --format=plain
    fi
}

# Exact row counts for every table in the public schema.
#
# Counted one table at a time rather than read from pg_stat_user_tables, because those are
# planner estimates: a table that has not been analysed since it was written reports zero,
# and a manifest that says zero for a full table turns the restore check into a coin toss.
run_table_counts() {
    run_psql "$1" -At -c "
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
