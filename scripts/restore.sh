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
# The scratch copy is dropped when the drill finishes, including on an interrupt. It is a
# complete readable copy of two companies' financials and there is no reason for it to outlive
# the ten seconds it takes to read the last line. Set PREMIER_KEEP_RESTORE_CHECK=1 to keep it —
# for promoting it, or for looking at a row by hand — and drop it yourself afterwards. An
# explicitly named target is never dropped: that is the caller's database, not this script's.
#
# Exit codes:
#   0  restored, and every table in the manifest matched
#   2  usage: no archive, no identity file, age missing, or a refusal to restore over the live
#      database without PREMIER_RESTORE_OVER_LIVE
#   4  checksum mismatch
#   5  row counts differ
#   6  wrong key
#   7  restored, and NOTHING WAS COMPARED — no manifest beside the archive, or a manifest with
#      no table rows in it. The load succeeded and ON_ERROR_STOP would have caught a failure, so
#      the database is restorable; what is unproven is that it holds what was taken. A drill
#      that exits 7 has not verified the backup.
set -euo pipefail

# shellcheck source=scripts/_db.sh  # the path is computed, so say where it is
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_db.sh"

archive="${1:?usage: restore.sh <archive.sql.gz.age> [target-database]}"
target="${2:-${db_name}_restore_check}"
identity="${BACKUP_IDENTITY:-premier-backup.key}"

# Whether this script created the database it is about to fill, and may therefore remove it.
scratch=no
[[ $# -lt 2 && "${PREMIER_KEEP_RESTORE_CHECK:-}" != "1" ]] && scratch=yes

# shellcheck disable=SC2317,SC2329  # reached through the EXIT trap below, not from here.
drop_scratch() {
    [[ "${scratch}" == yes ]] || return 0
    scratch=no    # once, whichever of the trap and the normal path gets here first
    echo "Dropping the scratch copy ${target}…"
    run_psql postgres -q -c "DROP DATABASE IF EXISTS \"${target}\";" >/dev/null 2>&1 || {
        echo "Could not drop ${target}. It holds a full copy of the database — drop it by hand." >&2
    }
}

# EXIT covers a successful run, a `set -e` abort and an interrupt alike, so an operator who
# presses ^C halfway through the comparison does not leave the copy behind either.
trap drop_scratch EXIT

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
    echo "This is NOT a verified restore. Copy the .manifest and .sha256 beside the archive." >&2
    exit 7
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

# Zero mismatches over zero tables is not a match. The manifest's table section was empty — a
# truncated or hand-edited file — and the loop below it read one blank line and skipped it, so
# the counters stayed at their initial values and the sentence underneath used to say the backup
# was verified. "Compared nothing" and "compared and matched" are different outcomes and now have
# different exit codes.
if [[ "${tables}" -eq 0 ]]; then
    echo "Restored into ${target}, but the manifest lists no tables, so nothing was compared." >&2
    echo "This is NOT a verified restore. The manifest is truncated or was edited." >&2
    exit 7
fi

echo "Restore verified: ${tables} tables, every table in the manifest present and populated as expected."
