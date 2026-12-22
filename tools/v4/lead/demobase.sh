#!/bin/bash
# demobase.sh BACKEND_DIR — build the demonstration mirror afresh and put it in the place of pd_demo_base when it is whole.
S=/tmp/premier-v4; N=pd_demo_base_new; cd "$1" || exit 1
psql -U postgres -h 127.0.0.1 -qc "drop database if exists $N" -c "create database $N owner premier"
export DB_DATABASE=$N CACHE_STORE=array QUEUE_CONNECTION=sync
date; php artisan migrate --force 2>&1 | grep -E "FAIL|SQLSTATE"; php artisan db:seed --force 2>&1 | tail -2; date
php artisan premier:generate-demo 2>&1 | tail -3; date
php artisan odoo:sync --mode=initial 2>&1 | tail -15; code=${PIPESTATUS[0]}; date
psql -U postgres -h 127.0.0.1 -d $N -Atc "select 'invoices', count(*) from invoices union all select 'bank lines', count(*) from bank_statement_lines union all select 'papers', count(*) from document_papers"
echo "ended $code"
