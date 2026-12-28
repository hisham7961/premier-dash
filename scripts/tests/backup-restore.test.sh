#!/usr/bin/env bash
#
# What the quarterly drill actually does, run end to end.
#
#   scripts/tests/backup-restore.test.sh
#
# Takes a real encrypted backup of a scratch database it creates itself and of a few files beside it,
# then restores it several ways and checks the exit code and the leftovers each time. Nothing outside
# the databases and the working directory this script creates is touched, and both are removed on the
# way out, including on an interrupt.
#
# Two defects this pins, both found in the pre-V4 review:
#
#   * `restore.sh` exited 0 when there was no manifest to compare against and when the manifest
#     listed no tables, and DEPLOYMENT.md's exit-code table defines 0 as "restored and verified
#     against the manifest". A drill whose archive was copied without its manifest reported
#     success. Those two outcomes are exit 7 now.
#
#   * The scratch copy — a complete readable copy of two companies' financials — was dropped at
#     the start of the *next* run and never at the end of its own, so one outlived every drill.
#
# Requires: psql, pg_dump, age, age-keygen, and a Postgres this machine can create databases on.
# Skips with status 0 and a message when any of them is absent, because a developer machine
# without `age` should not fail the suite; CI has all of them.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
scratch_db="premier_restore_drill_$$"
work=""
failures=0
checks=0

for tool in psql pg_dump age age-keygen; do
    command -v "${tool}" >/dev/null 2>&1 || {
        echo "SKIP: ${tool} is not installed; the backup drill cannot be exercised here."
        exit 0
    }
done

# shellcheck disable=SC2317,SC2329  # reached through the EXIT trap below, not from here.
cleanup() {
    [[ -n "${work}" && -d "${work}" ]] && rm -rf "${work}"
    for db in "${scratch_db}" "${scratch_db}_restore_check"; do
        PGPASSWORD="${PGPASSWORD:-}" psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" \
            -d postgres -q -c "DROP DATABASE IF EXISTS \"${db}\";" >/dev/null 2>&1 || true
    done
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

database_exists() {
    local count
    count="$(PGPASSWORD="${PGPASSWORD:-}" psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" \
        -d postgres -At -c "SELECT count(*) FROM pg_database WHERE datname = '$1';")"
    [[ "${count}" == "1" ]] && echo yes || echo no
}

# ---------------------------------------------------------------- the fixture

work="$(mktemp -d)"
export PREMIER_ENV_FILE="${work}/env"
export BACKUP_IDENTITY="${work}/backup.key"
export BACKUP_DIR="${work}/backups"
export PREMIER_STORAGE_DIR="${work}/storage"

cat > "${PREMIER_ENV_FILE}" <<ENV
DB_HOST=${PGHOST:-127.0.0.1}
DB_PORT=${PGPORT:-5432}
DB_DATABASE=${scratch_db}
DB_USERNAME=${PGUSER:-premier}
DB_PASSWORD=${PGPASSWORD:-}
ENV

age-keygen -o "${BACKUP_IDENTITY}" 2>/dev/null
BACKUP_PUBLIC_KEY="$(grep 'public key' "${BACKUP_IDENTITY}" | awk '{print $NF}')"
export BACKUP_PUBLIC_KEY

psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" -d postgres -q \
     -c "DROP DATABASE IF EXISTS \"${scratch_db}\";" -c "CREATE DATABASE \"${scratch_db}\";"

# Enough rows that the dump clears backup.sh's 10 KiB floor, which exists to catch a pg_dump
# that failed quietly and would otherwise make this whole test vacuous.
psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" -d "${scratch_db}" -q <<'SQL'
CREATE TABLE ledger (id bigserial PRIMARY KEY, memo text NOT NULL, amount numeric(20,6) NOT NULL);
INSERT INTO ledger (memo, amount)
SELECT 'entry ' || g || ' ' || repeat('x', 40), (g * 1.125)::numeric(20,6)
FROM generate_series(1, 2000) AS g;
CREATE TABLE ai_attachments (id bigserial PRIMARY KEY, path text);
INSERT INTO ai_attachments (path) VALUES ('legal-documents/7/a paper.pdf'), ('legal-documents/8/another.pdf'), (NULL);
SQL

papers="${PREMIER_STORAGE_DIR}/private/legal-documents"
mkdir -p "${papers}/7" "${papers}/8" "${PREMIER_STORAGE_DIR}/public"
echo "an invented paper" > "${papers}/7/a paper.pdf"
echo "another one" > "${papers}/8/another.pdf"
echo "in no row" > "${papers}/8/left over.pdf"

echo "Taking a backup of ${scratch_db}…"
bash "${root}/scripts/backup.sh" >/dev/null
archive="$(ls -1 "${BACKUP_DIR}"/premier-*.sql.gz.age)"
base="${archive%.sql.gz.age}"

[[ -f "${base}.manifest" ]] || { echo "FAIL: backup.sh wrote no manifest"; exit 1; }
[[ -f "${base}.files.tar.gz.age" ]] || { echo "FAIL: backup.sh took no files"; exit 1; }

# ---------------------------------------------------------------- 1. the intact drill

echo
echo "1. intact archive, manifest beside it"
status=0
bash "${root}/scripts/restore.sh" "${archive}" > "${work}/intact.log" 2>&1 || status=$?

check "exits 0" 0 "${status}"
check "says how many tables it compared" \
      yes "$(grep -qE 'Restore verified: [1-9][0-9]* tables' "${work}/intact.log" && echo yes || echo no)"
check "says how many files it compared" \
      yes "$(grep -q 'and 3 stored files' "${work}/intact.log" && echo yes || echo no)"
check "the manifest names no file" \
      no "$(grep -q 'paper' "${base}.manifest" && echo yes || echo no)"
check "drops the scratch copy when it is done" \
      no "$(database_exists "${scratch_db}_restore_check")"

# ---------------------------------------------------------------- 2. the copy kept on purpose

echo
echo "2. intact archive, PREMIER_KEEP_RESTORE_CHECK=1"
status=0
PREMIER_KEEP_RESTORE_CHECK=1 bash "${root}/scripts/restore.sh" "${archive}" \
    > "${work}/kept.log" 2>&1 || status=$?

check "exits 0" 0 "${status}"
check "keeps the scratch copy when asked to" \
      yes "$(database_exists "${scratch_db}_restore_check")"
check "the copy knows what its tables hold before anybody asks" \
      3 "$(psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" -d "${scratch_db}_restore_check" \
           -At -c "SELECT count(*) FROM pg_stats WHERE tablename = 'ledger';")"
check "says nothing of the tables that are not its own" \
      no "$(grep -qi 'warning' "${work}/kept.log" && echo yes || echo no)"

psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" -d postgres -q \
     -c "DROP DATABASE IF EXISTS \"${scratch_db}_restore_check\";"

# ---------------------------------------------------------------- 3. the manifest never copied

echo
echo "3. archive copied without its manifest"
mv "${base}.manifest" "${work}/manifest.kept"
status=0
bash "${root}/scripts/restore.sh" "${archive}" > "${work}/nomanifest.log" 2>&1 || status=$?

check "does not exit 0 — nothing was compared" 7 "${status}"
check "says so rather than saying verified" \
      no "$(grep -q 'Restore verified' "${work}/nomanifest.log" && echo yes || echo no)"
check "still drops the scratch copy" no "$(database_exists "${scratch_db}_restore_check")"
mv "${work}/manifest.kept" "${base}.manifest"

# ---------------------------------------------------------------- 4. a manifest with no tables

echo
echo "4. manifest truncated at its --- separator"
sed -n '/^---$/q;p' "${base}.manifest" > "${work}/truncated"
echo '---' >> "${work}/truncated"
cp "${base}.manifest" "${work}/manifest.kept"
cp "${work}/truncated" "${base}.manifest"

status=0
bash "${root}/scripts/restore.sh" "${archive}" > "${work}/truncated.log" 2>&1 || status=$?

check "does not exit 0 — zero tables compared is not a match" 7 "${status}"
check "does not claim a verified restore over nought tables" \
      no "$(grep -q 'Restore verified: 0 tables' "${work}/truncated.log" && echo yes || echo no)"
cp "${work}/manifest.kept" "${base}.manifest"

# ---------------------------------------------------------------- 5. the wrong key

echo
echo "5. the wrong identity"
age-keygen -o "${work}/other.key" 2>/dev/null
status=0
BACKUP_IDENTITY="${work}/other.key" bash "${root}/scripts/restore.sh" "${archive}" \
    > "${work}/wrongkey.log" 2>&1 || status=$?

check "exits 6" 6 "${status}"
check "changes nothing" no "$(database_exists "${scratch_db}_restore_check")"

# ---------------------------------------------------------------- 6. refusing the live database

echo
echo "6. restoring over the live database without the override"
status=0
bash "${root}/scripts/restore.sh" "${archive}" "${scratch_db}" > "${work}/live.log" 2>&1 || status=$?

check "exits 2" 2 "${status}"
check "the live database still has its rows" \
      2000 "$(psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" -d "${scratch_db}" \
              -At -c 'SELECT count(*) FROM ledger;')"

cp "${archive}" "${work}/older.sql.gz.age"
status=0
bash "${root}/scripts/restore.sh" "${work}"/older.sql.gz.age "${archive}" > "${work}/two.log" 2>&1 || status=$?

check "two archives, and not one: exits 2" 2 "${status}"
check "no database is named after the second" \
      0 "$(psql -h "${PGHOST:-127.0.0.1}" -U "${PGUSER:-premier}" -d postgres \
           -At -c "SELECT count(*) FROM pg_database WHERE datname LIKE '%/%' OR datname LIKE '%.age';")"

# ---------------------------------------------------------------- 7. the files left behind

echo
echo "7. the archive of files not copied with the rest"
mv "${base}.files.tar.gz.age" "${work}/files.kept"
status=0
bash "${root}/scripts/restore.sh" "${archive}" > "${work}/nofiles.log" 2>&1 || status=$?

check "does not exit 0 — the papers were not compared" 7 "${status}"
check "does not say verified" \
      no "$(grep -q 'Restore verified' "${work}/nofiles.log" && echo yes || echo no)"

echo
echo "8. an archive of files that is not the one that was taken"
head -c 200 "${work}/files.kept" > "${base}.files.tar.gz.age"
status=0
bash "${root}/scripts/restore.sh" "${archive}" > "${work}/tampered.log" 2>&1 || status=$?

check "exits 4" 4 "${status}"
mv "${work}/files.kept" "${base}.files.tar.gz.age"

# ---------------------------------------------------------------- 9. over the live database

echo
echo "9. over the live database, with one paper gone and one changed since"
rm "${papers}/7/a paper.pdf"
echo "changed since" > "${papers}/8/another.pdf"
status=0
PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it bash "${root}/scripts/restore.sh" "${archive}" "${scratch_db}" \
    > "${work}/over.log" 2>&1 || status=$?

check "exits 0" 0 "${status}"
check "the paper that was gone is back" "an invented paper" "$(cat "${papers}/7/a paper.pdf")"
check "the one that is there is left alone" "changed since" "$(cat "${papers}/8/another.pdf")"

# ---------------------------------------------------------------- 10. a backup without its files

echo
echo "10. a storage directory that is not where the files are"
status=0
PREMIER_STORAGE_DIR="${work}/nowhere" BACKUP_DIR="${work}/second" bash "${root}/scripts/backup.sh" \
    > "${work}/nowhere.log" 2>&1 || status=$?

check "exits 3" 3 "${status}"
check "keeps the database it took" \
      1 "$(find "${work}/second" -name '*.sql.gz.age' | wc -l | tr -d ' ')"
check "its manifest does not claim any files" \
      0 "$(grep -c '^files:' "${work}"/second/*.manifest || true)"

# ---------------------------------------------------------------- 11. tools newer than the server

echo
echo "11. a pg_dump newer than the server"
mkdir -p "${work}/newer"
# shellcheck disable=SC2016  # the line is for the stand-in, which reads its own first argument.
printf '#!/bin/sh\n[ "$1" = --version ] && echo "pg_dump (PostgreSQL) 99.1"\n' > "${work}/newer/pg_dump"
chmod +x "${work}/newer/pg_dump"
status=0
PATH="${work}/newer:${PATH}" BACKUP_DIR="${work}/third" bash "${root}/scripts/backup.sh" \
    > "${work}/newer.log" 2>&1 || status=$?

check "exits 3" 3 "${status}"
check "takes nothing that could not be brought back" \
      0 "$(find "${work}/third" -name '*.age' | wc -l | tr -d ' ')"
check "says in its last line which two do not fit" \
      yes "$(grep -q 'pg_dump here is 99 and the server is [0-9]' <<<"$(tail -n 1 "${work}/newer.log")" && echo yes || echo no)"

# ---------------------------------------------------------------- 12. the containers, by their file

echo
echo "12. containers named, on a machine that has tools of its own"
mkdir -p "${work}/docker"
# shellcheck disable=SC2016  # the line is for the stand-in, which writes down its own arguments.
printf '#!/bin/sh\necho "$@" >> "$ASKED_OF_DOCKER"\nexit 1\n' > "${work}/docker/docker"
chmod +x "${work}/docker/docker"
status=0
ASKED_OF_DOCKER="${work}/asked" COMPOSE_FILE="${work}/compose.yml" PATH="${work}/docker:${PATH}" BACKUP_DIR="${work}/fourth" \
    bash "${root}/scripts/backup.sh" > "${work}/docker.log" 2>&1 || status=$?

check "exits 3 where they do not answer" 3 "${status}"
check "asks the containers and not the tools of this machine" \
      yes "$(grep -q "compose -f ${work}/compose.yml .*exec .*psql" "${work}/asked" && echo yes || echo no)"

# ----------------------------------------------------------------

echo
if [[ "${failures}" -eq 0 ]]; then
    echo "${checks} checks, all passed."
    exit 0
fi

echo "${checks} checks, ${failures} failed." >&2
exit 1
