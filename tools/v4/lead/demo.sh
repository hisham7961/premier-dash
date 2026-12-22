#!/usr/bin/env bash
# demo.sh NAME BACKEND_DIR TOKENS_FILE — a fresh copy of the demo mirror with the legal world in it.
set -e
psql -U postgres -h 127.0.0.1 -qc "drop database if exists $1" -c "create database $1 template pd_demo_base owner premier"
cd "$2"; export DB_DATABASE=$1
php artisan migrate --force 2>&1 | grep -E "FAIL|DONE" | tail -3 || true
php ../tools/screens/demo/legal.php > "$3"; head -c 400 "$3"
