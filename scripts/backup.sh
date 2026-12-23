#!/usr/bin/env bash
#
# Encrypted backup of the database and of the files that belong to it.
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
# Five files per run, in the destination (default infrastructure/backups):
#
#   premier-<stamp>.sql.gz.age         the dump: pg_dump, gzip -9, age
#   premier-<stamp>.sha256             its checksum, so tampering is detectable
#   premier-<stamp>.files.tar.gz.age   the stored files: legal papers, receipts, finished exports
#   premier-<stamp>.files.sha256       their checksum
#   premier-<stamp>.manifest           what was taken, from where, every table's row count, and how
#                                      many files. Never the name of a file
#
# The files go in as they lie on the disk. The application seals each with APP_KEY, so it is sealed
# twice over, and opens only for somebody who has both keys.
#
# The manifest exists so a restore can be checked rather than hoped about: restore.sh
# compares what came back against what was taken, table by table and file by file.
#
# Exit codes:
#   0  the database and the files were taken
#   2  usage: no key, or age is missing
#   3  something was not taken, and the last line says what. Older backups are left alone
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

# The names of the files, while they are compared with what the database names. Never kept.
work="$(mktemp -d)"
trap 'rm -rf "${work}"' EXIT

echo "Backing up ${db_name} on ${db_where} → ${base}.sql.gz.age"

# One moment for the counts and the dump. The platform goes on working while this runs, and a count
# taken a second before the dump would make a sound backup fail its own drill.
coproc moment { run_psql "${db_name}" -q -At; }
moment_out="${moment[0]}"
moment_in="${moment[1]}"
echo "BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY; SELECT pg_export_snapshot();" >&"${moment_in}"
read -r -t 60 -u "${moment_out}" snapshot || true

if [[ ! "${snapshot:-}" =~ ^[0-9A-Fa-f-]+$ ]]; then
    echo "The database did not answer, so nothing was taken. Where it runs in a container, COMPOSE_FILE has to name the file that starts it." >&2
    exit 3
fi

counts="$(run_table_counts "${db_name}" "${snapshot}")"
version="$(run_psql "${db_name}" -At -c 'SHOW server_version;')"

# A dump begins with the settings of the release that wrote it, and an older server ends at the first
# it does not know. Such an archive looks whole and cannot be brought back. Where the database is
# reached through its own container the two are one release.
if [[ "${db_mode}" == direct ]]; then
    writes="$(pg_dump --version | sed -E 's/^[^0-9]*([0-9]+).*/\1/')"

    if [[ "${writes}" -gt "${version%%.*}" ]]; then
        echo "Nothing was taken: pg_dump here is ${writes} and the server is ${version%%.*}, which could not read it back. Put the tools of PostgreSQL ${version%%.*} first in PATH." >&2
        exit 3
    fi
fi

# Straight through: dump, compress, encrypt. The plaintext never touches the disk, not even
# as a temporary file.
run_pg_dump "${snapshot}" | gzip -9 | age -r "${BACKUP_PUBLIC_KEY}" -o "${base}.sql.gz.age"
chmod 600 "${base}.sql.gz.age"

exec {moment_in}>&-
wait

bytes="$(stat -c %s "${base}.sql.gz.age")"

# A dump that is suspiciously small is a dump that failed quietly.
if [[ "${bytes}" -lt 10240 ]]; then
    echo "The backup is under 10 KiB. Check that pg_dump actually ran." >&2
    rm -f "${base}.sql.gz.age"
    exit 3
fi

sha256sum "${base}.sql.gz.age" | awk '{print $1}' > "${base}.sha256"

# ── The files, after the database ────────────────────────────────────────────────────────────
#
# In that order, so that every file the dump names was already on the disk. One that arrives in
# between is in the archive and in no row, which is harmless.
files_archive="${base}.files.tar.gz.age"
files_problem=""
run_named_files "${db_name}" > "${work}/named"
: > "${work}/held"

if run_where_files_are true >/dev/null 2>&1; then
    echo "Backing up the files in ${files_where} → ${files_archive}"
    mkfifo "${work}/listing"
    files_in_archive < "${work}/listing" > "${work}/held" &

    took=(0 0 0 0)
    run_where_files_are 'tar -cf - .' | tee "${work}/listing" | gzip | age -r "${BACKUP_PUBLIC_KEY}" -o "${files_archive}" \
        || took=("${PIPESTATUS[@]}")
    wait

    # 1 is tar's word for a file that changed or went while it was reading, which the comparison
    # below settles. Anything else is an archive nobody should count on.
    if [[ "${took[0]}" -gt 1 || $((took[1] + took[2] + took[3])) -ne 0 ]]; then
        files_problem="The stored files could not be read from ${files_where}."
    fi
else
    files_problem="There are no stored files at ${files_where}."
    # Nothing has been stored yet, which is how an installation starts.
    [[ -s "${work}/named" ]] || files_problem=""
fi

LC_ALL=C comm -23 "${work}/named" "${work}/held" > "${work}/missing"

if [[ -z "${files_problem}" && -s "${work}/named" ]] && cmp -s "${work}/named" "${work}/missing"; then
    files_problem="None of the $(how_many "${work}/named") files the database names is at ${files_where}."
fi

{
    echo "database: ${db_name}"
    echo "source: ${db_where}"
    echo "taken_at: $(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "postgres: ${version}"
    echo "cipher: age, X25519 recipient"
    echo "sha256: $(cat "${base}.sha256")"
    echo "bytes: ${bytes}"

    if [[ -z "${files_problem}" ]]; then
        echo "files: $(how_many "${work}/held")"
        echo "files_named: $(how_many "${work}/named")"
        echo "files_missing: $(how_many "${work}/missing")"
    fi

    echo "---"
    echo "${counts}"
} > "${base}.manifest"

# The database is kept all the same: it is most of a backup, and its manifest says what is not there.
if [[ -n "${files_problem}" ]]; then
    rm -f "${files_archive}"
    echo "The database was backed up and the stored files were NOT." >&2
    echo "${files_problem} Set PREMIER_STORAGE_DIR to the directory that holds 'private'." >&2
    exit 3
fi

if [[ -f "${files_archive}" ]]; then
    chmod 600 "${files_archive}"
    sha256sum "${files_archive}" | awk '{print $1}' > "${base}.files.sha256"
fi

if [[ -s "${work}/missing" ]]; then
    echo "$(how_many "${work}/missing") file(s) the database names are not on the disk. That was so before this backup." >&2
fi

# Retention. Deliberately simple: a rotation scheme nobody can read is how a month of
# backups turns out to be one backup thirty times.
keep="${PREMIER_BACKUP_KEEP:-${RETENTION_COUNT:-14}}"
# shellcheck disable=SC2012  # sorting by mtime is the point, and these are names this
# script wrote itself: premier-<stamp>.sql.gz.age, no spaces and no newlines in any of them.
mapfile -t stale < <(ls -1t "${destination}"/premier-*.sql.gz.age 2>/dev/null | tail -n "+$((keep + 1))" || true)

for file in "${stale[@]:-}"; do
    [[ -n "${file}" ]] || continue
    old="${file%.sql.gz.age}"
    rm -f "${file}" "${old}.sha256" "${old}.files.tar.gz.age" "${old}.files.sha256" "${old}.manifest"
    echo "removed ${old} (keeping ${keep})"
done

echo "done: ${bytes} bytes, $(grep -c . <<<"${counts}") tables and $(how_many "${work}/held") files recorded"

cat <<'NOTE'

Three things this script cannot do for you:

  1. Copy the five files off this machine. A backup on the server it backs up is not a backup.
  2. Prove they restore. Run scripts/restore.sh once a quarter and read its last line.
  3. Keep APP_KEY and AUDIT_SEAL_KEY. Without them the legal papers do not open and the audit
     trail cannot be checked. They are kept away from the backups, and never beside them.
NOTE
