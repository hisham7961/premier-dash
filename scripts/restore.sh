#!/usr/bin/env bash
#
# Restore an encrypted backup, and check that what came back is what was taken.
#
#   BACKUP_IDENTITY=premier-backup.key scripts/restore.sh <archive.sql.gz.age> [target-database]
#
# With no target, it restores into <database>_restore_check — a scratch copy — then compares
# every table against the manifest written beside the archive and says, in one line, whether
# the backup is sound. That is the quarterly drill: run it, read the last line.
#
# It will not restore over the live database unless PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it,
# because the command that proves a backup works should not be one keystroke away from
# destroying the thing it was proving.
#
# Exit codes:   0 verified   4 checksum mismatch   5 row counts differ   6 wrong key
set -euo pipefail

. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_db.sh"

archive="${1:?usage: restore.sh <archive.sql.gz.age> [target-database]}"
target="${2:-${db_name}_restore_check}"
identity="${BACKUP_IDENTITY:-premier-backup.key}"

[[ -f "${archive}" ]]  || { echo "No such archive: ${archive}" >&2; exit 2; }
[[ -f "${identity}" ]] || { echo "No identity file at ${identity}; set BACKUP_IDENTITY" >&2; exit 2; }
command -v age >/dev/null || { echo "age is not installed." >&2; exit 2; }

if [[ "${target}" == "${db_name}" && "${PREMIER_RESTORE_OVER_LIVE:-}" != "yes-i-mean-it" ]]; then
    echo "Refusing to restore over the live database (${target})." >&2
    echo "Restore into a scratch database and compare, then promote deliberately." >&2
    echo "If you really mean to overwrite it: PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it" >&2
    exit 2
fi

checksum_file="${archive%.sql.gz.age}.sha256"
manifest="${archive%.sql.gz.age}.manifest"

if [[ -f "${checksum_file}" ]]; then
    echo "Verifying checksum…"
    if [[ "$(sha256sum "${archive}" | awk '{print $1}')" != "$(cat "${checksum_file}")" ]]; then
        echo "Checksum mismatch. This file is not the backup that was taken." >&2
        exit 4
    fi
else
    echo "No checksum file beside the archive; continuing without that check." >&2
fi

# Decrypt into nothing first. A wrong identity fails here, before the target database has
# been dropped — otherwise the wrong key destroys the database you were protecting and then
# cannot refill it.
#
# pipefail is off inside this subshell on purpose: head closes the pipe once it has its
# kilobyte, which kills gunzip with SIGPIPE, and that is the expected ending, not a failure.
echo "Checking the key…"
probe=$(set +o pipefail
        age -d -i "${identity}" "${archive}" 2>/dev/null | gunzip 2>/dev/null | head -c 1024 || true)

case "${probe}" in
    *"PostgreSQL database dump"*) ;;
    *)  echo "That key does not decrypt this archive — or the archive is not a database dump." >&2
        echo "Nothing has been changed." >&2
        exit 6 ;;
esac

echo "Restoring into ${target} on ${db_where}…"
run_psql postgres -q -c "DROP DATABASE IF EXISTS \"${target}\";" -c "CREATE DATABASE \"${target}\";"

age -d -i "${identity}" "${archive}" \
  | gunzip \
  | run_psql "${target}" -q -o /dev/null

if [[ ! -f "${manifest}" ]]; then
    echo "Restored into ${target}. No manifest beside the archive, so nothing was compared." >&2
    exit 0
fi

echo "Restored. Comparing against the manifest…"

restored="$(run_table_counts "${target}")"
expected="$(sed -n '/^---$/,$p' "${manifest}" | tail -n +2)"
mismatches=0
tables=0

while read -r table want; do
    [[ -n "${table}" ]] || continue
    tables=$((tables + 1))
    got="$(awk -v t="${table}" '$1 == t { print $2 }' <<<"${restored}")"

    if [[ -z "${got}" ]]; then
        echo "  MISSING  ${table}: the backup held ${want} rows, the restore has no such table"
        mismatches=$((mismatches + 1))
    elif [[ "${got}" != "${want}" ]]; then
        echo "  DIFFERS  ${table}: backup held ${want} rows, restore has ${got}"
        mismatches=$((mismatches + 1))
    fi
done <<<"${expected}"

if [[ "${mismatches}" -gt 0 ]]; then
    echo "Restore finished with ${mismatches} mismatch(es) across ${tables} tables." >&2
    exit 5
fi

echo "Restore verified: ${tables} tables, every table in the manifest present and populated as expected."
