#!/bin/bash
# fresh.sh BACKEND_DIR — every migration in order on an empty database; prints what fails.
cd "$1" || exit 1; D=pd_fresh_$$
psql -U postgres -h 127.0.0.1 -qc "create database $D owner premier" || exit 1
psql -U postgres -h 127.0.0.1 -d $D -qc "create extension if not exists pg_trgm" -c "create extension if not exists btree_gist" 2>/dev/null
DB_DATABASE=$D php artisan migrate --force > /tmp/premier-v4/fresh.log 2>&1
grep -E "FAIL|SQLSTATE" /tmp/premier-v4/fresh.log | cut -c1-300 | head -4
psql -U postgres -h 127.0.0.1 -qc "drop database if exists $D with (force)"
