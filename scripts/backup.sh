#!/usr/bin/env bash
#
# Encrypted database backup.
#
#   BACKUP_PUBLIC_KEY=age1… scripts/backup.sh [destination-directory]
#
# A backup of this database is a complete copy of two companies' financials. It is encrypted
# as it is written, with a public key, so the machine making the backup cannot read the
# backups it has already made. Only the holder of the private key — the owner, offline — can.
#
# Set up once, on a machine that is NOT this server:
#   age-keygen -o premier-backup.key          # keep this file offline
#   grep 'public key' premier-backup.key      # put that value in BACKUP_PUBLIC_KEY
#
# Three files per run, in the destination (default infrastructure/backups):
#
#   premier-<stamp>.sql.gz.age     the dump: pg_dump, gzip -9, age
#   premier-<stamp>.sha256         its checksum, so tampering is detectable
#   premier-<stamp>.manifest       what was taken, from where, and every table's row count
#
# The manifest exists so a restore can be checked rather than hoped about: restore.sh
# compares what came back against what was taken, table by table.
set -euo pipefail

# shellcheck source=scripts/_db.sh  # the path is computed, so say where it is
. "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/_db.sh"

destination="${1:-${BACKUP_DIR:-${premier_root}/infrastructure/backups}}"

if [[ -z "${BACKUP_PUBLIC_KEY:-}" ]]; then
    echo "BACKUP_PUBLIC_KEY is not set." >&2
    echo "Refusing to write an unencrypted copy of the financial database." >&2
    exit 2
fi

command -v age >/dev/null || {
    echo "age is not installed; see https://age-encryption.org" >&2
    exit 2
}

mkdir -p "${destination}"
stamp="$(date -u +%Y%m%d-%H%M%SZ)"
base="${destination}/premier-${stamp}"

echo "Backing up ${db_name} on ${db_where} → ${base}.sql.gz.age"

# Counts first, so the manifest describes the database the dump is about to read.
counts="$(run_table_counts "${db_name}")"
version="$(run_psql "${db_name}" -At -c 'SHOW server_version;')"

# Straight through: dump, compress, encrypt. The plaintext never touches the disk, not even
# as a temporary file.
run_pg_dump | gzip -9 | age -r "${BACKUP_PUBLIC_KEY}" -o "${base}.sql.gz.age"
chmod 600 "${base}.sql.gz.age"

bytes="$(stat -c %s "${base}.sql.gz.age")"

# A dump that is suspiciously small is a dump that failed quietly.
if [[ "${bytes}" -lt 10240 ]]; then
    echo "The backup is under 10 KiB. Check that pg_dump actually ran." >&2
    rm -f "${base}.sql.gz.age"
    exit 3
fi

sha256sum "${base}.sql.gz.age" | awk '{print $1}' > "${base}.sha256"

{
    echo "database: ${db_name}"
    echo "source: ${db_where}"
    echo "taken_at: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "postgres: ${version}"
    echo "cipher: age, X25519 recipient"
    echo "sha256: $(cat "${base}.sha256")"
    echo "bytes: ${bytes}"
    echo "---"
    echo "${counts}"
} > "${base}.manifest"

# Retention. Deliberately simple: a rotation scheme nobody can read is how a month of
# backups turns out to be one backup thirty times.
keep="${PREMIER_BACKUP_KEEP:-${RETENTION_COUNT:-14}}"
# shellcheck disable=SC2012  # sorting by mtime is the point, and these are names this
# script wrote itself: premier-<stamp>.sql.gz.age, no spaces and no newlines in any of them.
mapfile -t stale < <(ls -1t "${destination}"/premier-*.sql.gz.age 2>/dev/null | tail -n "+$((keep + 1))" || true)

for file in "${stale[@]:-}"; do
    [[ -n "${file}" ]] || continue
    rm -f "${file}" "${file%.sql.gz.age}.sha256" "${file%.sql.gz.age}.manifest"
    echo "removed ${file} (keeping ${keep})"
done

echo "done: ${bytes} bytes, $(grep -c . <<<"${counts}") tables recorded"

cat <<'NOTE'

Two things this script cannot do for you:

  1. Copy the file off this machine. A backup on the server it backs up is not a backup.
  2. Prove it restores. Run scripts/restore.sh once a quarter and read its last line.
NOTE
