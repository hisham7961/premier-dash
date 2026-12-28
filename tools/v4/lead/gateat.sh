#!/bin/bash
# gateat.sh [COMMIT] : the checking tree wt/gate at this commit (wt/int where nothing is said), its database migrated from pd_int's kept schema. Only checks run there; nobody writes in it.
set -e
S=/tmp/premier-v4; G=$S/wt/gate
git -C $G checkout -qf --detach ${1:-wt/int}; git -C $G clean -fdq docs tools mobile backend
psql -U postgres -h 127.0.0.1 -qAt -c "drop database if exists pd_gate with (force)" -c "create database pd_gate template ${FROM:-pd_int} owner premier" 2>/dev/null
cd $G/backend && DB_DATABASE=pd_gate php artisan migrate --force 2>&1 | tail -1; git -C $G log --oneline -1 | cut -c1-120
