#!/usr/bin/env bash
#
# Restore an encrypted backup into a database.
#
#   scripts/restore.sh premier-2026-12-13T0300Z.sql.gz.age premier_restore_test
#
# The target database is named explicitly and is NOT allowed to be the live one, because the
# command that proves a backup works should not be one keystroke away from destroying the
# thing it was proving.
set -euo pipefail

ARCHIVE="${1:?usage: restore.sh <archive.sql.gz.age> <target-database>}"
TARGET_DB="${2:?usage: restore.sh <archive.sql.gz.age> <target-database>}"
IDENTITY="${BACKUP_IDENTITY:-premier-backup.key}"
COMPOSE_FILE="${COMPOSE_FILE:-infrastructure/docker-compose.prod.yml}"

: "${DB_USERNAME:?set DB_USERNAME, or source .env.prod}"

if [ "$TARGET_DB" = "${DB_DATABASE:-}" ]; then
  echo "Refusing to restore over the live database ($TARGET_DB)." >&2
  echo "Restore into a scratch database and compare, then promote deliberately." >&2
  exit 1
fi

[ -f "$ARCHIVE" ]  || { echo "No such archive: $ARCHIVE" >&2; exit 1; }
[ -f "$IDENTITY" ] || { echo "No identity file at $IDENTITY; set BACKUP_IDENTITY" >&2; exit 1; }

echo "Creating $TARGET_DB"
docker compose -f "$COMPOSE_FILE" exec -T postgres \
  createdb -U "$DB_USERNAME" "$TARGET_DB"

echo "Restoring $ARCHIVE → $TARGET_DB"
age -d -i "$IDENTITY" "$ARCHIVE" \
  | gunzip \
  | docker compose -f "$COMPOSE_FILE" exec -T postgres psql -U "$DB_USERNAME" -d "$TARGET_DB" -q

echo "Restored. Now check it holds what you expect:"
echo "  docker compose -f $COMPOSE_FILE exec -T postgres psql -U $DB_USERNAME -d $TARGET_DB \\"
echo "    -c 'select count(*) from invoices; select max(finished_at) from sync_jobs;'"
