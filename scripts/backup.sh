#!/usr/bin/env bash
#
# Encrypted database backup.
#
# A backup of this database is a complete copy of two companies' financials. It is encrypted
# before it is written, with a public key, so the machine making the backup cannot read the
# backups it has already made. Only the holder of the private key — the owner, offline — can.
#
#   scripts/backup.sh                      # write to infrastructure/backups
#   BACKUP_DIR=/mnt/backup scripts/backup.sh
#
# Set up once, on a machine that is NOT this server:
#   age-keygen -o premier-backup.key          # keep this file offline
#   grep 'public key' premier-backup.key      # put that value in BACKUP_PUBLIC_KEY
#
# Restore:
#   age -d -i premier-backup.key premier-2026-12-13T0300Z.sql.gz.age | gunzip | psql …
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-$(cd "$(dirname "$0")/.." && pwd)/infrastructure/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
COMPOSE_FILE="${COMPOSE_FILE:-infrastructure/docker-compose.prod.yml}"
STAMP="$(date -u +%Y-%m-%dT%H%MZ)"

: "${DB_DATABASE:?set DB_DATABASE, or source .env.prod}"
: "${DB_USERNAME:?set DB_USERNAME, or source .env.prod}"

if [ -z "${BACKUP_PUBLIC_KEY:-}" ]; then
  echo "BACKUP_PUBLIC_KEY is not set." >&2
  echo "Refusing to write an unencrypted copy of the financial database." >&2
  exit 1
fi

command -v age >/dev/null || { echo "age is not installed; see https://age-encryption.org" >&2; exit 1; }

mkdir -p "$BACKUP_DIR"
TARGET="$BACKUP_DIR/premier-$STAMP.sql.gz.age"

echo "Dumping $DB_DATABASE → $TARGET"

# Straight through: dump, compress, encrypt. The plaintext never touches the disk.
docker compose -f "$COMPOSE_FILE" exec -T postgres \
  pg_dump --no-owner --no-privileges -U "$DB_USERNAME" "$DB_DATABASE" \
  | gzip -9 \
  | age -r "$BACKUP_PUBLIC_KEY" -o "$TARGET"

chmod 600 "$TARGET"

SIZE="$(du -h "$TARGET" | cut -f1)"
echo "Wrote $TARGET ($SIZE)"

# A dump that is suspiciously small is a dump that failed quietly.
BYTES="$(stat -c%s "$TARGET")"
if [ "$BYTES" -lt 10240 ]; then
  echo "WARNING: the backup is under 10 KiB. Check that pg_dump actually ran." >&2
  exit 1
fi

echo "Pruning backups older than $RETENTION_DAYS days"
find "$BACKUP_DIR" -name 'premier-*.sql.gz.age' -mtime "+$RETENTION_DAYS" -print -delete

cat <<'NOTE'

Done. Two things this script cannot do for you:

  1. Copy the file off this machine. A backup on the server it backs up is not a backup.
  2. Test the restore. An untested backup is a hope. Restore one into a scratch database
     every quarter with scripts/restore.sh and check the row counts it prints.
NOTE
